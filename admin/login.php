<?php
require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../includes/lib/AdminPasswordPolicy.php';
if (session_status() === PHP_SESSION_NONE) session_start();

header('Cache-Control: no-store, no-cache, must-revalidate');
header('Referrer-Policy: no-referrer');

// If already logged in, redirect to dashboard
if (isset($_SESSION['admin_id'])) {
    header("Location: dashboard.php");
    exit;
}

$error = "";

// Generate CSRF token for admin login
if (empty($_SESSION['admin_login_csrf'])) {
    $_SESSION['admin_login_csrf'] = bin2hex(random_bytes(32));
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $submittedCsrf = (string)($_POST['csrf_token'] ?? '');
    if (!hash_equals((string)($_SESSION['admin_login_csrf'] ?? ''), $submittedCsrf)) {
        $error = "Security validation failed. Please refresh and try again.";
    } else {
        $username = trim((string)($_POST['username'] ?? ''));
        $password = (string)($_POST['password'] ?? '');

        if ($username === '' || $password === '') {
            $error = "Please provide both username and password.";
        } else {
            // Check persistent rate limiting (IP and Account)
            $ip = (string)($_SERVER['REMOTE_ADDR'] ?? '127.0.0.1');
            $rateKey = $ip . '|' . strtolower($username);
            if (!AdminPasswordPolicy::checkPersistentRateLimit($pdo, 'admin_login', $rateKey, 5, 900)) {
                $error = "Too many failed login attempts. Please try again later.";
            } else {
                // Fetch admin user from DB using prepared statement
                $stmt = $pdo->prepare("SELECT * FROM admins WHERE username = ? OR email = ? LIMIT 1");
                $stmt->execute([$username, $username]);
                $admin = $stmt->fetch(PDO::FETCH_ASSOC);

                // Strict password verification (ZERO bypasses, ZERO hardcoded passwords)
                $valid = false;
                if ($admin && !empty($admin['password'])) {
                    if (function_exists('mknet_verify_and_rehash_login')) {
                        $authResult = mknet_verify_and_rehash_login($pdo, 'admins', 'id', $admin['id'], $password, (string)$admin['password'], ['password']);
                        if ($authResult['status'] === 'SUCCESS') {
                            $valid = true;
                        } else {
                            app_log('security', "Admin authentication rejected for ID {$admin['id']}: {$authResult['status']}", [
                                'status' => $authResult['status'],
                                'admin_id' => $admin['id']
                            ]);
                        }
                    } elseif (password_verify($password, (string)$admin['password'])) {
                        $valid = true;
                    }
                }

                if ($valid) {
                    // Concurrency Check (Scenario B): Verify DB hash hasn't changed before session issuance
                    $freshCheck = $pdo->prepare("SELECT password FROM admins WHERE id = ?");
                    $freshCheck->execute([$admin['id']]);
                    $freshRow = $freshCheck->fetch(PDO::FETCH_ASSOC);
                    $freshHash = $freshRow['password'] ?? '';
                    if (!password_verify($password, $freshHash)) {
                        $valid = false;
                        app_log('security', "Concurrent reset detected during session creation for admin ID {$admin['id']}", [
                            'admin_id' => $admin['id']
                        ]);
                        AdminPasswordPolicy::recordRateLimitAttempt($pdo, 'admin_login', $rateKey, 900);
                        usleep(100000);
                        $error = "Invalid username or password!";
                    } else {
                        // Prevent session fixation
                        session_regenerate_id(true);
                        $nowTs = time();
                        $_SESSION['admin_id'] = (int)$admin['id'];
                        $_SESSION['admin_username'] = (string)$admin['username'];
                        $_SESSION['admin_name'] = (string)$admin['username'];
                        $_SESSION['admin_role'] = (string)($admin['role'] ?? 'admin');
                        $_SESSION['admin_auth_at'] = $nowTs;
                        $_SESSION['admin_last_active'] = $nowTs;
                        $_SESSION['admin_pw_ver'] = hash('sha256', (string)$freshHash);
                        $_SESSION['theme'] = $admin['theme_preference'] ?? 'dark';

                        // Store credential signature for post-login revocation defense (Scenario C)
                        $_SESSION['admin_hash_sig'] = substr(hash('sha256', (string)$freshHash), 0, 16);

                        // Rotate CSRF token on successful authentication
                        $_SESSION['admin_login_csrf'] = bin2hex(random_bytes(32));

                        header("Location: dashboard.php");
                        exit;
                    }
                } else {
                    AdminPasswordPolicy::recordRateLimitAttempt($pdo, 'admin_login', $rateKey, 900);
                    usleep(100000);
                    if (empty($error)) {
                        $error = "Invalid username or password!";
                    }
                }
            }
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0, shrink-to-fit=no">
  <meta name="robots" content="noindex, nofollow">
  <meta name="description" content="MK Net ISP Administrative Portal - Restricted Secure Access">
  <link rel="canonical" href="https://mknet.lovestoblog.com/admin/login.php">
  <meta property="og:title" content="Admin Control Center Login — MK Net ISP">
  <meta property="og:description" content="MK Net ISP Administrative Portal - Restricted Secure Access">
  <meta property="og:url" content="https://mknet.lovestoblog.com/admin/login.php">
  <meta property="og:type" content="website">
  <title>Admin Control Center Login — MK Net ISP</title>
  <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
  <link rel="stylesheet" href="<?= function_exists('base_url') ? base_url('admin/style.css?v=20261110-responsive-01') : 'style.css?v=20261110-responsive-01' ?>">
  <style>
    body {
      margin: 0;
      min-height: 100vh;
      display: flex;
      align-items: center;
      justify-content: center;
      background: #090d16;
      background-image:
        radial-gradient(at 0% 0%, rgba(99, 102, 241, 0.15) 0px, transparent 50%),
        radial-gradient(at 100% 100%, rgba(139, 92, 246, 0.15) 0px, transparent 50%);
      font-family: 'Plus Jakarta Sans', system-ui, sans-serif;
      color: #f8fafc;
      padding: 20px;
      box-sizing: border-box;
    }
  </style>
</head>
<body>

<div style="background: rgba(15, 23, 42, 0.85); backdrop-filter: blur(20px); border: 1px solid rgba(99, 102, 241, 0.3); border-radius: 24px; padding: clamp(24px, 5vw, 40px); width: 100%; max-width: 440px; box-shadow: 0 20px 50px rgba(0,0,0,0.6); box-sizing: border-box;">

  <div style="text-align: center; margin-bottom: 28px;">
    <div style="display: inline-flex; align-items: center; justify-content: center; width: 64px; height: 64px; background: linear-gradient(135deg, #6366f1, #8b5cf6); border-radius: 18px; margin-bottom: 14px; box-shadow: 0 0 25px rgba(99,102,241,0.5);">
      <i class="fa-solid fa-shield-halved" style="font-size: 1.8rem; color: #fff;"></i>
    </div>
    <h1 style="margin: 0; font-size: 1.6rem; font-weight: 800; color: #fff;">MK Net Admin Engine</h1>
    <p style="color: #94a3b8; font-size: 0.9rem; margin-top: 6px;">Sign in to access ISP network & billing management</p>
  </div>

  <?php if (!empty($error)): ?>
    <div style="background: rgba(239, 68, 68, 0.2); border: 1px solid #ef4444; color: #fca5a5; padding: 12px 16px; border-radius: 12px; margin-bottom: 20px; font-size: 0.9rem; display: flex; align-items: center; gap: 10px;">
      <i class="fa-solid fa-circle-exclamation"></i> <?= htmlspecialchars($error) ?>
    </div>
  <?php endif; ?>

  <form method="post" action="login.php">
    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['admin_login_csrf']) ?>">

    <div style="margin-bottom: 18px;">
      <label style="display: block; color: #cbd5e1; font-weight: 600; margin-bottom: 8px; font-size: 0.9rem;">
        Username or Admin Email
      </label>
      <div style="position: relative;">
        <i class="fa-solid fa-user" style="position: absolute; left: 14px; top: 50%; transform: translateY(-50%); color: #64748b;"></i>
        <input type="text" name="username" required placeholder="admin" style="width: 100%; padding: 12px 14px 12px 42px; border-radius: 12px; background: rgba(30, 41, 59, 0.9); border: 1px solid rgba(255,255,255,0.15); color: #fff; font-size: 0.95rem; box-sizing: border-box;">
      </div>
    </div>

    <div style="margin-bottom: 22px;">
      <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 8px;">
        <label style="color: #cbd5e1; font-weight: 600; font-size: 0.9rem;">Password</label>
        <a href="forgot_password.php" style="color: #818cf8; text-decoration: none; font-size: 0.85rem; font-weight: 600;">Forgot Password?</a>
      </div>
      <div style="position: relative;">
        <i class="fa-solid fa-lock" style="position: absolute; left: 14px; top: 50%; transform: translateY(-50%); color: #64748b;"></i>
        <input type="password" id="adminPassInput" name="password" required placeholder="••••••••" style="width: 100%; padding: 12px 42px 12px 42px; border-radius: 12px; background: rgba(30, 41, 59, 0.9); border: 1px solid rgba(255,255,255,0.15); color: #fff; font-size: 0.95rem; box-sizing: border-box;">
        <i class="fa-solid fa-eye" id="toggleAdminPass" style="position: absolute; right: 14px; top: 50%; transform: translateY(-50%); color: #64748b; cursor: pointer;"></i>
      </div>
    </div>

    <button type="submit" class="btn btn-block" style="width: 100%; background: linear-gradient(135deg, #6366f1, #4f46e5); color: #fff; padding: 14px; border-radius: 12px; font-weight: 800; font-size: 1rem; border: none; cursor: pointer; box-shadow: 0 4px 20px rgba(99,102,241,0.4); display: flex; align-items: center; justify-content: center; gap: 10px;">
      Access Admin Portal <i class="fa-solid fa-arrow-right"></i>
    </button>
  </form>

  <div style="margin-top: 24px; padding-top: 16px; border-top: 1px solid rgba(255,255,255,0.08); text-align: center; font-size: 0.82rem; color: #64748b; display: flex; align-items: center; justify-content: center; gap: 8px;">
    <i class="fa-solid fa-lock" style="color: #6366f1;"></i> Authorized Personnel Only &bull; All Sessions Monitored
  </div>

</div>

<script>
document.getElementById('toggleAdminPass').addEventListener('click', function() {
    const input = document.getElementById('adminPassInput');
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

</body>
</html>
