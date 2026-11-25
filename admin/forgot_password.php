<?php
require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../includes/RateLimiter.php';
if (session_status() === PHP_SESSION_NONE) session_start();
$message = "";
$messageType = "info";

if($_SERVER['REQUEST_METHOD'] == 'POST'){
  if (!csrf_verify()) {
    $message = "Session expired, please refresh and try again.";
    $messageType = "error";
  } else {
    $username = trim((string)($_POST['username'] ?? ''));
    $rateCheck = RateLimiter::check($pdo, 'admin_forgot:' . $username);
    if (!$rateCheck['allowed']) {
      $message = $rateCheck['reason'];
      $messageType = "error";
    } else {
      RateLimiter::recordFailure($pdo, 'admin_forgot:' . $username);
      $stmt = $pdo->prepare("SELECT * FROM admins WHERE username=? LIMIT 1");
      $stmt->execute([$username]);
      $admin = $stmt->fetch(PDO::FETCH_ASSOC);

      if($admin && !empty($admin['email'])){
        $rawToken = bin2hex(random_bytes(32));
        $tokenHash = hash('sha256', $rawToken);
        $expires = date("Y-m-d H:i:s", time() + 900);

        $pdo->prepare("DELETE FROM password_resets WHERE username=?")->execute([$username]);
        $stmt = $pdo->prepare("INSERT INTO password_resets (username, token, expires_at) VALUES (?, ?, ?)");
        $stmt->execute([$username, $tokenHash, $expires]);

        $resetLink = absolute_url("admin/reset_password.php?token=" . urlencode($rawToken));
        if (class_exists('Mailer')) {
          @Mailer::send($admin['email'], $admin['username'], "Admin Password Reset", "Click here to reset your admin password (valid for 15 minutes): $resetLink");
        } else {
          @mail($admin['email'], "Admin Password Reset", "Click here to reset: $resetLink");
        }
      }
      // Generic response prevents username enumeration and never leaks reset tokens on screen
      $message = "If the specified admin account has a configured email address, password reset instructions have been sent.";
      $messageType = "success";
    }
  }
}
?>
<link rel="stylesheet" href="style.css">
<div class="main" style="max-width:400px; margin:auto; margin-top:100px;">
  <div class="card">
    <h2>Forgot Password</h2>
    <?php if(!empty($message)): ?>
      <p style="color:<?= $messageType === 'error' ? '#ef4444' : '#10b981' ?>;"><?= h($message) ?></p>
    <?php endif; ?>
    <form method="post">
      <?= csrf_field() ?>
      <label>Username:</label>
      <input type="text" name="username" required>
      <button type="submit">Send Reset Link</button>
    </form>
  </div>
</div>
