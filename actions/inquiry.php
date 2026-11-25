<?php
require_once __DIR__ . '/../config.php';
$name = htmlspecialchars($_POST['name'] ?? '', ENT_QUOTES, 'UTF-8');
?>
<!doctype html><html><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1.0"><link rel="stylesheet" href="<?= base_url('assets/style.css') ?>"></head><body class="container">
<div class="card success">
  <h3>Thanks, <?= $name ?: 'Guest' ?>!</h3>
  <p>Your inquiry was received. Our team will contact you within 24 hours.</p>
  <a class="btn" href="<?= base_url() ?>">Back to Home</a>
</div>
</body></html>