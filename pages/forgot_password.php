<?php
require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../includes/RateLimiter.php';
$pageTitle = 'Forgot Password — MK Net';
if (session_status() === PHP_SESSION_NONE) session_start();

$sent = false;
$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_verify()) {
        $error = "Session expired, please try again.";
    } else {
        $email = trim((string)($_POST['email'] ?? ''));
        $rateCheck = RateLimiter::check($pdo, 'forgot:' . $email);
        if (!$rateCheck['allowed']) {
            $error = $rateCheck['reason'];
        } else {
            RateLimiter::recordFailure($pdo, 'forgot:' . $email);
            $stmt = $pdo->prepare("SELECT id, full_name FROM users WHERE email=?");
            $stmt->execute([$email]);
            $user = $stmt->fetch();

            // Always show the same generic confirmation and NEVER render the reset link in HTML
            if ($user) {
                $rawToken = bin2hex(random_bytes(32));
                $expiresAt = date('Y-m-d H:i:s', time() + 3600);
                $pdo->prepare("DELETE FROM password_resets WHERE username=?")->execute([$email]);
                $pdo->prepare("INSERT INTO password_resets (username, token, expires_at) VALUES (?,?,?)")
                    ->execute([$email, hash('sha256', $rawToken), $expiresAt]);

                $resetUrl = absolute_url("pages/reset_password.php?email=" . urlencode($email) . "&token=" . urlencode($rawToken));
                @Mailer::send($email, $user['full_name'] ?? '', 'Reset your MK Net password',
                    "<p>Hi " . h($user['full_name'] ?? '') . ",</p><p>We received a request to reset your password. This link is valid for 1 hour:</p>" .
                    "<p><a href=\"" . h($resetUrl) . "\">Reset my password</a></p><p>If you didn't request this, you can safely ignore this email.</p>");
            }
            $sent = true;
        }
    }
}

include __DIR__ . '/../includes/header.php';
?>
<main class="container">
<div class="card" style="max-width:420px;margin:40px auto;">
  <h2>Forgot Password</h2>

  <?php if ($sent): ?>
    <p style="color:#0a6;">Password reset request received.</p>
    <p style="color:#94a3b8;">If an account exists for that email, we've sent a password reset link. Please check your inbox.</p>
    <p><a href="selfcare_login.php">Back to login</a></p>
  <?php else: ?>
    <?php if ($error): ?><p style="color:#b00020;"><?= h($error) ?></p><?php endif; ?>
    <p>Enter your account email and we'll send you a link to reset your password.</p>
    <form method="post">
      <?= csrf_field() ?>
      <input type="email" name="email" placeholder="Email" required style="display:block;width:100%;margin:8px 0;padding:8px;">
      <button type="submit" class="btn primary" style="width:100%;">Send Reset Link</button>
    </form>
    <p style="margin-top:12px;"><a href="login.php">Back to login</a></p>
  <?php endif; ?>
</div>
</main>
<?php include __DIR__ . '/../includes/footer.php'; ?>
