<?php
require_once __DIR__ . '/../config.php';
if (session_status() === PHP_SESSION_NONE) session_start();
if (!SessionManager::touch($pdo)) { header("Location: login.php"); exit; }

$userId = (int)$_SESSION['user_id'];
$id = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);
if (!$id) { die("Invalid invoice."); }

$stmt = $pdo->prepare(
    "SELECT i.*, u.email, u.full_name, p.name as package_name, b.name as bundle_name
     FROM invoices i
     JOIN users u ON i.user_id = u.id
     LEFT JOIN packages p ON i.package_id = p.id
     LEFT JOIN bundles b ON i.bundle_id = b.id
     WHERE i.id=? AND i.user_id=?"
);
$stmt->execute([$id, $userId]);
$inv = $stmt->fetch();

if (!$inv) { die("Invoice not found."); }

$meta = json_decode((string)($inv['meta'] ?? ''), true) ?: [];
$itemLabel = $inv['package_name'] ?? $inv['bundle_name'] ?? ($meta['type'] ?? 'Service');
?>
<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0, shrink-to-fit=no">
<meta name="robots" content="noindex, nofollow">
<title>Invoice #<?= h($inv['id']) ?> — MK Net ISP</title>
<link rel="stylesheet" href="<?= base_url('assets/style.css') ?>">
<style>
  body { background: #060913; color: #f8fafc; font-family: 'Plus Jakarta Sans', sans-serif; margin: 0; padding: 16px; }
  .invoice-box {
    width: 100%;
    max-width: 640px;
    margin: 24px auto;
    padding: 28px;
    background: rgba(15, 23, 42, 0.85);
    border: 1px solid rgba(255, 255, 255, 0.12);
    border-radius: 16px;
    box-shadow: 0 16px 40px -8px rgba(0, 0, 0, 0.6);
    box-sizing: border-box;
  }
  .invoice-box table { width: 100%; border-collapse: collapse; margin-top: 16px; font-variant-numeric: tabular-nums; }
  .invoice-box th, .invoice-box td { padding: 12px 14px; border-bottom: 1px solid rgba(255, 255, 255, 0.08); text-align: left; }
  .invoice-box th { background: rgba(11, 15, 25, 0.6); color: #94a3b8; font-size: 0.8rem; text-transform: uppercase; letter-spacing: 0.05em; }
  .status-paid { color: #10b981; font-weight: 800; }
  .status-pending { color: #f59e0b; font-weight: 800; }
  .status-cancelled { color: #ef4444; font-weight: 800; }
  .invoice-actions { display: flex; gap: 12px; margin-top: 24px; flex-wrap: wrap; }
  @media (max-width: 480px) {
    .invoice-box { padding: 18px 14px; margin: 12px auto; }
    .invoice-actions .btn { width: 100%; text-align: center; }
  }
  @media print {
    body { background: #fff !important; color: #000 !important; padding: 0 !important; }
    .invoice-box { border: none !important; box-shadow: none !important; max-width: 100% !important; padding: 0 !important; background: transparent !important; }
    .invoice-box th { background: #eee !important; color: #000 !important; }
    .invoice-box td { border-bottom: 1px solid #ccc !important; color: #000 !important; }
    .no-print { display: none !important; }
  }
</style>
</head>
<body>
<div class="invoice-box">
  <div style="display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:12px; margin-bottom:16px;">
    <h2 style="margin:0; font-size:1.4rem;">MK Net — Invoice #<?= h($inv['id']) ?></h2>
    <span class="status-<?= h($inv['status']) ?>" style="padding:4px 12px; border-radius:9999px; background:rgba(255,255,255,0.06); font-size:0.82rem; border:1px solid currentColor;">
      <?= strtoupper(h($inv['status'])) ?>
    </span>
  </div>
  <p style="margin:4px 0; color:#94a3b8; font-size:0.95rem;"><strong>Billed to:</strong> <?= h($inv['full_name'] ?? $inv['email']) ?> (<?= h($inv['email']) ?>)</p>
  <p style="margin:4px 0; color:#94a3b8; font-size:0.95rem;"><strong>Invoice Date:</strong> <?= h($inv['created_at']) ?></p>
  <div style="overflow-x:auto; -webkit-overflow-scrolling:touch; margin-top:16px;">
    <table>
      <thead>
        <tr><th>Item Description</th><th style="text-align:right;">Amount</th></tr>
      </thead>
      <tbody>
        <tr>
          <td><?= h($itemLabel) ?></td>
          <td style="text-align:right; font-weight:700;"><?= h(number_format((float)$inv['amount'], 2)) ?> <?= h($inv['currency'] ?? 'BDT') ?></td>
        </tr>
      </tbody>
    </table>
  </div>
  <div class="no-print invoice-actions">
    <button type="button" onclick="window.print()" class="btn" style="min-height:44px; touch-action:manipulation;"><i class="fa-solid fa-print"></i> 🖨️ Print / Save as PDF</button>
    <a class="btn" href="dashboard.php" style="min-height:44px; touch-action:manipulation;">← Back to Dashboard</a>
  </div>
</div>
</body></html>
