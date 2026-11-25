<?php
require_once __DIR__ . '/../config.php';
if (session_status() === PHP_SESSION_NONE) session_start();
$message = "";
$messageType = "info";
$reset = null;

$token = (string)($_GET['token'] ?? $_POST['token'] ?? '');
if ($token !== '') {
  $tokenHash = hash('sha256', $token);
  $stmt = $pdo->prepare("SELECT * FROM password_resets WHERE token IN (?, ?) LIMIT 1");
  $stmt->execute([$tokenHash, $token]);
  $row = $stmt->fetch(PDO::FETCH_ASSOC);

  if ($row && strtotime((string)$row['expires_at']) > time()) {
    $reset = $row;
    if ($_SERVER['REQUEST_METHOD'] == 'POST') {
      if (!csrf_verify()) {
        $message = "Session expired, please try again.";
        $messageType = "error";
      } else {
        $newpass = (string)($_POST['newpass'] ?? '');
        $strengthErrors = validate_password_strength($newpass);
        if (!empty($strengthErrors)) {
          $message = implode(' ', $strengthErrors);
          $messageType = "error";
        } else {
          $hash = mknet_password_hash($newpass);
          $stmt = $pdo->prepare("UPDATE admins SET password=? WHERE username=?");
          $stmt->execute([$hash, $reset['username']]);
          $pdo->prepare("DELETE FROM password_resets WHERE username=? OR token=?")->execute([$reset['username'], $reset['token']]);
          $reset = null;
          $message = "Password reset successful! You can now login.";
          $messageType = "success";
        }
      }
    }
  } else {
    $message = "Invalid or expired token.";
    $messageType = "error";
  }
}
?>
<link rel="stylesheet" href="style.css">
<div class="main" style="max-width:400px; margin:auto; margin-top:100px;">
  <div class="card">
    <h2>Reset Password</h2>
    <?php if(!empty($message)): ?>
      <p style="color:<?= $messageType === 'error' ? '#ef4444' : '#10b981' ?>;"><?= h($message) ?></p>
    <?php endif; ?>
    <?php if($reset && strtotime((string)$reset['expires_at']) > time()): ?>
      <form method="post">
        <?= csrf_field() ?>
        <input type="hidden" name="token" value="<?= h($token) ?>">
        <label>New Password (min 15 characters, NIST SP 800-63B-4 standard):</label>
        <input type="password" name="newpass" required minlength="15" maxlength="128">
        <button type="submit">Reset Password</button>
      </form>
    <?php endif; ?>
  </div>
</div>
