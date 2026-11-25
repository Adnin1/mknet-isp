<?php
require_once __DIR__ . '/../config.php';
if (session_status() === PHP_SESSION_NONE) session_start();

if (empty($_SESSION['user_id'])) {
  header("Location: " . base_url("pages/selfcare_login.php"));
  exit;
}

// Fail closed: legacy unverified GET callback endpoint cannot mark bills paid directly.
app_log('security', 'Blocked unverified payment mark-paid attempt on user/payment_callback.php', [
    'user_id' => $_SESSION['user_id'],
    'orderId' => $_GET['orderId'] ?? null,
]);
http_response_code(403);
$message = "Direct unverified payment confirmation is disabled. Use the official gateway callback via /pages/payment_callback.php.";
?>
<meta name="robots" content="noindex, nofollow">
<link rel="stylesheet" href="../admin/style.css">

<div class="main">
  <h2>Payment Verification Required</h2>
  <p><?= h($message) ?></p>
  <a href="<?= h(base_url('pages/paybill.php')) ?>">Back to My Bills</a>
</div>
