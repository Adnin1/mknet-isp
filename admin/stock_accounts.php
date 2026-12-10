<?php
declare(strict_types=1);

require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../includes/lib/AdminAuth.php';

$currentAdmin = AdminAuth::requireAdmin($pdo);
$queryErrors = [];

$scalar = static function (PDO $pdo, string $sql, string $tag) use (&$queryErrors): ?float {
    try {
        return (float)($pdo->query($sql)->fetchColumn() ?: 0);
    } catch (Throwable $e) {
        $queryErrors[] = $tag;
        return null;
    }
};

$stockSummary = [
    'in_stock' => $scalar($pdo, "SELECT COUNT(*) FROM equipment_inventory WHERE status = 'in_stock'", 'stock_in_stock'),
    'assigned' => $scalar($pdo, "SELECT COUNT(*) FROM equipment_inventory WHERE status IN ('assigned', 'installed')", 'stock_assigned'),
    'damaged'  => $scalar($pdo, "SELECT COUNT(*) FROM equipment_inventory WHERE status = 'damaged'", 'stock_damaged'),
    'returned' => $scalar($pdo, "SELECT COUNT(*) FROM equipment_inventory WHERE status = 'returned'", 'stock_returned'),
];

$accountsSummary = [
    'paid_total'       => $scalar($pdo, "SELECT COALESCE(SUM(amount), 0) FROM invoices WHERE status = 'paid'", 'inv_paid_total'),
    'paid_30d'         => $scalar($pdo, "SELECT COALESCE(SUM(amount), 0) FROM invoices WHERE status = 'paid' AND created_at >= DATE_SUB(NOW(), INTERVAL 30 DAY)", 'inv_paid_30d'),
    'unpaid_total'     => $scalar($pdo, "SELECT COALESCE(SUM(amount), 0) FROM invoices WHERE status IN ('unpaid', 'pending', 'overdue')", 'inv_unpaid_total'),
    'tx_approved_cnt'  => $scalar($pdo, "SELECT COUNT(*) FROM payment_transactions WHERE status = 'approved'", 'tx_approved'),
    'tx_pending_cnt'   => $scalar($pdo, "SELECT COUNT(*) FROM payment_transactions WHERE status = 'pending'", 'tx_pending'),
    'tx_failed_cnt'    => $scalar($pdo, "SELECT COUNT(*) FROM payment_transactions WHERE status IN ('failed', 'rejected')", 'tx_failed'),
    'recon_open_cnt'   => $scalar($pdo, "SELECT COUNT(*) FROM payment_reconciliations WHERE status = 'pending_review'", 'recon_open'),
];

$recentStock = [];
$recentInvoices = [];
try {
    $recentStock = $pdo->query("SELECT e.*, u.customer_id, u.full_name FROM equipment_inventory e LEFT JOIN users u ON e.assigned_user_id = u.id ORDER BY e.id DESC LIMIT 20")->fetchAll(PDO::FETCH_ASSOC) ?: [];
} catch (Throwable $e) {
    $queryErrors[] = 'recent_stock';
}
try {
    $recentInvoices = $pdo->query("SELECT i.id, i.amount, i.status, i.payment_method, i.created_at, u.customer_id, u.email FROM invoices i LEFT JOIN users u ON i.user_id = u.id ORDER BY i.id DESC LIMIT 20")->fetchAll(PDO::FETCH_ASSOC) ?: [];
} catch (Throwable $e) {
    $queryErrors[] = 'recent_invoices';
}

$fmtVal = static fn(?float $v, string $prefix = ''): string => $v === null ? 'UNAVAILABLE' : ($prefix . number_format($v, 0));

include __DIR__ . '/header.php';
?>
<div class="main">
  <div style="display:flex;flex-wrap:wrap;justify-content:space-between;align-items:center;gap:12px;margin-bottom:18px;">
    <div>
      <h2 style="margin:0;">📦 Stock & Accounts Summary</h2>
      <p style="margin:4px 0 0;color:#94a3b8;font-size:0.9rem;">Canonical ONU/Router stock position alongside issued invoices, gateway transactions, and pending reconciliations.</p>
    </div>
    <div style="display:flex;gap:8px;flex-wrap:wrap;">
      <a href="manage_equipment.php" class="btn small">Manage Inventory</a>
      <a href="manage_billing.php" class="btn small">Payments & Billing</a>
      <a href="invoices.php" class="btn small">All Invoices</a>
      <a href="manage_reconciliations.php" class="btn small">Reconciliations</a>
    </div>
  </div>

  <?php if (!empty($queryErrors)): ?>
    <div class="card" style="border-color:rgba(245,158,11,0.5);background:rgba(245,158,11,0.12);color:#fde68a;margin-bottom:16px;">
      Some queries could not be read (<?= h(implode(', ', $queryErrors)) ?>). Failed metrics are shown as UNAVAILABLE rather than 0.
    </div>
  <?php endif; ?>

  <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(200px,1fr));gap:14px;margin-bottom:18px;">
    <div class="card" style="margin:0;">
      <div style="color:#94a3b8;font-size:0.78rem;text-transform:uppercase;">In-Stock ONU/Routers</div>
      <div style="font-size:1.55rem;font-weight:800;color:#34d399;margin:6px 0;"><?= $fmtVal($stockSummary['in_stock']) ?></div>
      <div style="font-size:0.8rem;color:#94a3b8;">Assigned: <?= $fmtVal($stockSummary['assigned']) ?> | Damaged: <?= $fmtVal($stockSummary['damaged']) ?> | Returned: <?= $fmtVal($stockSummary['returned']) ?></div>
    </div>
    <div class="card" style="margin:0;">
      <div style="color:#94a3b8;font-size:0.78rem;text-transform:uppercase;">Invoices Paid (Total)</div>
      <div style="font-size:1.55rem;font-weight:800;color:#38bdf8;margin:6px 0;"><?= $fmtVal($accountsSummary['paid_total'], 'BDT ') ?></div>
      <div style="font-size:0.8rem;color:#94a3b8;">Last 30d: <?= $fmtVal($accountsSummary['paid_30d'], 'BDT ') ?></div>
    </div>
    <div class="card" style="margin:0;">
      <div style="color:#94a3b8;font-size:0.78rem;text-transform:uppercase;">Pending Receivables</div>
      <div style="font-size:1.55rem;font-weight:800;color:#fbbf24;margin:6px 0;"><?= $fmtVal($accountsSummary['unpaid_total'], 'BDT ') ?></div>
      <div style="font-size:0.8rem;color:#94a3b8;">Unpaid / pending / overdue invoices</div>
    </div>
    <div class="card" style="margin:0;">
      <div style="color:#94a3b8;font-size:0.78rem;text-transform:uppercase;">Gateway Transactions</div>
      <div style="font-size:1.55rem;font-weight:800;color:#f472b6;margin:6px 0;"><?= $fmtVal($accountsSummary['tx_approved_cnt']) ?> Approved</div>
      <div style="font-size:0.8rem;color:#94a3b8;">Pending: <?= $fmtVal($accountsSummary['tx_pending_cnt']) ?> | Failed/Rej: <?= $fmtVal($accountsSummary['tx_failed_cnt']) ?> | Recon Open: <?= $fmtVal($accountsSummary['recon_open_cnt']) ?></div>
    </div>
  </div>

  <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(340px,1fr));gap:14px;">
    <div class="card" style="margin:0;">
      <h3 style="margin-top:0;">📡 Recent Equipment Stock</h3>
      <div style="overflow-x:auto;">
        <table>
          <tr><th>Type</th><th>Model</th><th>Serial</th><th>Status</th><th>Assigned To</th></tr>
          <?php if (empty($recentStock)): ?><tr><td colspan="5">No inventory items yet.</td></tr><?php endif; ?>
          <?php foreach ($recentStock as $eq): ?>
            <tr>
              <td><?= h(strtoupper((string)$eq['equipment_type'])) ?></td>
              <td><?= h((string)$eq['brand_model']) ?></td>
              <td><?= h((string)$eq['serial_number']) ?></td>
              <td><?= h((string)$eq['status']) ?></td>
              <td><?= h((string)($eq['full_name'] ?: $eq['customer_id'] ?: 'In Stock')) ?></td>
            </tr>
          <?php endforeach; ?>
        </table>
      </div>
    </div>

    <div class="card" style="margin:0;">
      <h3 style="margin-top:0;">💰 Recent Invoice Records</h3>
      <div style="overflow-x:auto;">
        <table>
          <tr><th>Invoice</th><th>Subscriber</th><th>Amount</th><th>Status</th></tr>
          <?php if (empty($recentInvoices)): ?><tr><td colspan="4">No invoices recorded.</td></tr><?php endif; ?>
          <?php foreach ($recentInvoices as $inv): ?>
            <tr>
              <td>#<?= (int)$inv['id'] ?></td>
              <td><?= h((string)($inv['customer_id'] ?: $inv['email'] ?: '—')) ?></td>
              <td>BDT <?= number_format((float)$inv['amount'], 0) ?></td>
              <td><?= h((string)$inv['status']) ?></td>
            </tr>
          <?php endforeach; ?>
        </table>
      </div>
    </div>
  </div>
</div>
<?php include __DIR__ . '/footer.php'; ?>
