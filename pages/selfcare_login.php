<?php
declare(strict_types=1);

require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../includes/RateLimiter.php';

if (session_status() === PHP_SESSION_NONE) session_start();

// If already logged in, redirect to selfcare dashboard
if (!empty($_SESSION['user_id'])) {
    header("Location: " . base_url('pages/selfcare_dashboard.php'));
    exit;
}

$error = '';
$notice = filter_input(INPUT_GET, 'notice', FILTER_SANITIZE_FULL_SPECIAL_CHARS) ?: '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_verify()) {
        $error = "Session expired. Please refresh and try again.";
    } else {
        $rawInput = trim((string)($_POST['login_input'] ?? $_POST['identifier'] ?? $_POST['email'] ?? ''));
        $password = (string)($_POST['password'] ?? '');
        $remember = !empty($_POST['remember']);

        if ($rawInput === '' || $password === '') {
            $error = "Please provide both your Customer ID / Phone / Email and Password.";
        } else {
            // Normalize identifier
            $normalizedPhone = preg_replace('/[^0-9+]/', '', $rawInput);
            if (str_starts_with($normalizedPhone, '+880')) {
                $normalizedPhone = '0' . substr($normalizedPhone, 4);
            } elseif (str_starts_with($normalizedPhone, '880')) {
                $normalizedPhone = '0' . substr($normalizedPhone, 3);
            }

            // Check rate limiting
            $rateCheck = RateLimiter::check($pdo, $rawInput);
            if (!$rateCheck['allowed']) {
                $error = $rateCheck['reason'];
            } else {
                try {
                    // Search by Customer ID, normalized phone, email, or legacy numeric ID
                    $stmt = $pdo->prepare(
                        "SELECT * FROM users
                         WHERE UPPER(customer_id) = UPPER(?)
                            OR email = ?
                            OR phone = ?
                            OR phone = ?
                            OR (id = ? AND ? > 0)
                         LIMIT 1"
                    );
                    $numericId = ctype_digit($rawInput) ? (int)$rawInput : 0;
                    $stmt->execute([$rawInput, strtolower($rawInput), $normalizedPhone, $rawInput, $numericId, $numericId]);
                    $user = $stmt->fetch(PDO::FETCH_ASSOC);

                    $storedHash = !empty($user['password_hash']) ? (string)$user['password_hash'] : (!empty($user['password']) ? (string)$user['password'] : '');
                    $validPassword = false;

                    if ($user && !empty($storedHash)) {
                        if (function_exists('mknet_verify_and_rehash_login')) {
                            $primaryCol = !empty($user['password_hash']) ? 'password_hash' : 'password';
                            $otherCol = ($primaryCol === 'password_hash') ? 'password' : 'password_hash';
                            $authResult = mknet_verify_and_rehash_login($pdo, 'users', 'id', $user['id'], $password, $storedHash, [$primaryCol, $otherCol]);
                            if ($authResult['status'] === 'SUCCESS') {
                                $validPassword = true;
                            } else {
                                // Record internal security audit log without leaking reason code to unauthenticated user
                                app_log('security', "Authentication rejected for user ID {$user['id']}: {$authResult['status']}", [
                                    'status' => $authResult['status'],
                                    'user_id' => $user['id']
                                ]);
                            }
                        } elseif (password_verify($password, $storedHash)) {
                            $validPassword = true;
                        }
                    }

                    // Account lock check
                    if ($user && !empty($user['locked_until']) && strtotime($user['locked_until']) > time()) {
                        $mins = ceil((strtotime($user['locked_until']) - time()) / 60);
                        $error = "Account is temporarily locked due to failed attempts. Please retry in {$mins} minute(s).";
                    } elseif ($user && $validPassword) {
                        if (($user['account_status'] ?? 'active') === 'suspended') {
                            $error = "Your account is currently suspended. Please contact customer support.";
                        } else {
                            // Concurrency Check (Scenario B): Verify DB hash hasn't changed before session issuance
                            $freshCheck = $pdo->prepare("SELECT password_hash, password FROM users WHERE id = ?");
                            $freshCheck->execute([$user['id']]);
                            $freshRow = $freshCheck->fetch(PDO::FETCH_ASSOC);
                            $freshHash = !empty($freshRow['password_hash']) ? (string)$freshRow['password_hash'] : (string)($freshRow['password'] ?? '');
                            if (!password_verify($password, $freshHash)) {
                                $validPassword = false;
                                app_log('security', "Concurrent reset detected during session creation for user ID {$user['id']}", [
                                    'user_id' => $user['id']
                                ]);
                                RateLimiter::recordFailure($pdo, $rawInput);
                                usleep(100000);
                                $error = "Invalid Customer ID, Mobile Number, Email, or Password.";
                            } else {
                                // Successful authentication
                                RateLimiter::clear($pdo, $rawInput);
                                try {
                                    $pdo->prepare("UPDATE users SET failed_login_attempts = 0, locked_until = NULL WHERE id = ?")->execute([$user['id']]);
                                } catch (Throwable $eAtt) {}

                                // Record login history
                                try {
                                    $ip = $_SERVER['REMOTE_ADDR'] ?? '127.0.0.1';
                                    $pdo->prepare("INSERT INTO login_history (user_id, ip_address, status, created_at) VALUES (?, ?, 'success', NOW())")->execute([$user['id'], $ip]);
                                } catch (Throwable $eHist) {}

                                // Session fixation defense
                                session_regenerate_id(true);

                                $cid = $user['customer_id'] ?? ('MK-' . str_pad((string)$user['id'], 8, '0', STR_PAD_LEFT));
                                $_SESSION['user_id'] = (int)$user['id'];
                                $_SESSION['customer_id'] = $cid;
                                $_SESSION['user_name'] = $user['name'] ?? $user['full_name'] ?? 'Valued Customer';
                                $_SESSION['user_email'] = $user['email'];
                                $_SESSION['account_status'] = $user['account_status'] ?? 'active';
                                $_SESSION['service_status'] = $user['service_status'] ?? 'pending_activation';
                                // Store credential signature for post-login revocation defense (Scenario C)
                                $_SESSION['auth_hash_sig'] = substr(hash('sha256', (string)$freshHash), 0, 16);

                                $redirect = $_SESSION['post_login_redirect'] ?? base_url('pages/selfcare_dashboard.php');
                                unset($_SESSION['post_login_redirect']);
                                header("Location: " . $redirect);
                                exit;
                            }
                        }
                    } else {
                        RateLimiter::recordFailure($pdo, $rawInput);
                        usleep(100000); // 100ms timing jitter

                        // Increment failed attempts on known user
                        if ($user) {
                            try {
                                $attempts = (int)($user['failed_login_attempts'] ?? 0) + 1;
                                $lockUntil = $attempts >= 5 ? date('Y-m-d H:i:s', time() + 15 * 60) : null;
                                $pdo->prepare("UPDATE users SET failed_login_attempts = ?, locked_until = ? WHERE id = ?")->execute([$attempts, $lockUntil, $user['id']]);
                            } catch (Throwable $eLock) {}
                        }

                        if (empty($error)) {
                            $error = "Invalid Customer ID, Mobile Number, Email, or Password.";
                        }
                    }
                } catch (Throwable $ex) {
                    $error = "An unexpected error occurred. Please try again.";
                }
            }
        }
    }
}

$pageTitle = 'Self Care Portal Login — MK Net ISP';
$metaDescription = 'Secure subscriber portal for MK Net ISP customers. Manage high-speed internet, recharge packages, track installations and view invoices.';
include __DIR__ . '/../includes/header.php';
?>

<div style="min-height: 75vh; display: flex; align-items: center; justify-content: center; padding: 40px 20px;">
    <div style="background: rgba(15, 23, 42, 0.85); backdrop-filter: blur(20px); border: 1px solid rgba(99, 102, 241, 0.3); border-radius: 24px; padding: 40px; width: 100%; max-width: 460px; box-shadow: 0 20px 50px rgba(0,0,0,0.6); color: #fff;">

        <div style="text-align: center; margin-bottom: 30px;">
            <div style="display: inline-flex; align-items: center; justify-content: center; width: 64px; height: 64px; background: linear-gradient(135deg, #6366f1, #8b5cf6); border-radius: 18px; margin-bottom: 16px; box-shadow: 0 0 25px rgba(99,102,241,0.5);">
                <i class="fa-solid fa-user-shield" style="font-size: 1.8rem; color: #fff;"></i>
            </div>
            <h1 style="margin: 0; font-size: 1.8rem; font-weight: 800; color: #fff;">Subscriber Self Care</h1>
            <p style="color: #94a3b8; font-size: 0.95rem; margin-top: 6px;">Sign in with your Customer ID, Mobile, or Email</p>
        </div>

        <?php if ($notice): ?>
            <div style="background: rgba(16, 185, 129, 0.15); border: 1px solid #10b981; color: #6ee7b7; padding: 12px 16px; border-radius: 12px; margin-bottom: 20px; font-size: 0.9rem;">
                <?= h($notice) ?>
            </div>
        <?php endif; ?>

        <?php if ($error): ?>
            <div style="background: rgba(239, 68, 68, 0.2); border: 1px solid #ef4444; color: #fca5a5; padding: 12px 16px; border-radius: 12px; margin-bottom: 20px; font-size: 0.9rem; display: flex; align-items: center; gap: 10px;">
                <i class="fa-solid fa-triangle-exclamation"></i> <?= h($error) ?>
            </div>
        <?php endif; ?>

        <form method="post" action="<?= base_url('pages/selfcare_login.php') ?>">
            <?= csrf_field() ?>

            <div style="margin-bottom: 20px;">
                <label style="display: block; color: #cbd5e1; font-weight: 600; margin-bottom: 8px; font-size: 0.9rem;">
                    Customer ID / Mobile / Email
                </label>
                <div style="position: relative;">
                    <i class="fa-solid fa-id-card" style="position: absolute; left: 14px; top: 50%; transform: translateY(-50%); color: #64748b;"></i>
                    <input type="text" name="login_input" required placeholder="MK-00012345 or 017XXXXXXXX" style="width: 100%; padding: 12px 14px 12px 42px; border-radius: 12px; background: rgba(30, 41, 59, 0.9); border: 1px solid rgba(255,255,255,0.15); color: #fff; font-size: 0.95rem; box-sizing: border-box;">
                </div>
            </div>

            <div style="margin-bottom: 20px;">
                <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 8px;">
                    <label style="color: #cbd5e1; font-weight: 600; font-size: 0.9rem;">Password</label>
                    <a href="<?= base_url('pages/forgot_password.php') ?>" style="color: #818cf8; text-decoration: none; font-size: 0.85rem; font-weight: 600;">Forgot?</a>
                </div>
                <div style="position: relative;">
                    <i class="fa-solid fa-lock" style="position: absolute; left: 14px; top: 50%; transform: translateY(-50%); color: #64748b;"></i>
                    <input type="password" id="selfcarePassInput" name="password" required placeholder="••••••••" style="width: 100%; padding: 12px 42px 12px 42px; border-radius: 12px; background: rgba(30, 41, 59, 0.9); border: 1px solid rgba(255,255,255,0.15); color: #fff; font-size: 0.95rem; box-sizing: border-box;">
                    <i class="fa-solid fa-eye" id="toggleSelfcarePass" style="position: absolute; right: 14px; top: 50%; transform: translateY(-50%); color: #64748b; cursor: pointer;"></i>
                </div>
            </div>

            <div style="display:flex; justify-content:space-between; align-items:center; margin-bottom: 24px;">
                <label style="color: #cbd5e1; font-size: 0.9rem; display: flex; align-items: center; gap: 8px;">
                    <input type="checkbox" name="remember" value="1" style="accent-color: #6366f1;"> Keep me logged in
                </label>
                <a href="<?= base_url('pages/forgot_password.php') ?>" style="color: #818cf8; font-weight: 700; font-size: 0.85rem; text-decoration: none;">Forgot Password?</a>
            </div>

            <button type="submit" style="width: 100%; background: linear-gradient(135deg, #6366f1, #4f46e5); color: #fff; padding: 14px; border-radius: 12px; font-weight: 800; font-size: 1rem; border: none; cursor: pointer; box-shadow: 0 4px 20px rgba(99,102,241,0.4); display: flex; align-items: center; justify-content: center; gap: 10px;">
                Log In to Self Care Portal <i class="fa-solid fa-right-to-bracket"></i>
            </button>
        </form>

        <div style="text-align: center; margin-top: 24px; font-size: 0.9rem; color: #94a3b8;">
            Don't have an account? <a href="<?= base_url('pages/register.php') ?>" style="color: #34d399; font-weight: 700; text-decoration: none;">Register New Connection</a>
        </div>

        <div style="margin-top: 24px; padding-top: 16px; border-top: 1px solid rgba(255,255,255,0.08); text-align: center; font-size: 0.82rem; color: #64748b; display: flex; align-items: center; justify-content: center; gap: 8px;">
            <i class="fa-solid fa-shield-halved" style="color: #10b981;"></i> 256-bit Encrypted Customer Portal &bull; Official MK Net ISP
        </div>
    </div>
</div>

<script>
document.getElementById('toggleSelfcarePass')?.addEventListener('click', function() {
    const input = document.getElementById('selfcarePassInput');
    if (!input) return;
    if (input.type === 'password') {
        input.type = 'text';
        this.classList.remove('fa-eye');
        this.classList.add('fa-eye-slash');
    } else {
        input.type = 'password';
        this.classList.remove('fa-eye-slash');
        this.classList.add('fa-eye');
    }
});
</script>

<?php include __DIR__ . '/../includes/footer.php'; ?>
