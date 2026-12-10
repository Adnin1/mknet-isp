<?php
declare(strict_types=1);

require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../includes/lib/AdminAuth.php';

$currentAdmin = AdminAuth::requireAdmin($pdo);

$scalar = static function (PDO $pdo, string $sql): float {
    try {
        return (float)($pdo->query($sql)->fetchColumn() ?: 0);
    } catch (Throwable $e) {
        return 0.0;
    }
};

$stockSummary = [
    'in_stock' => (int)$scalar($pdo, "SELECT COUNT(*) FROM equipment_inventory WHERE status = 'in_stock'"),
    'assigned' => (int)$scalar($pdo, "SELECT COUNT(*) FROM equipment_inventory WHERE status IN ('assigned', 'installed')"),
    'damaged'  => (int)$scalar($pdo, "SELECT COUNT(*) FROM equipment_inventory WHERE status = 'damaged'"),
    'returned' => (int)$scalar($pdo, "SELECT COUNT(*) FROM equipment_inventory WHERE status = 'returned'"),
];

$accountsSummary = [
    'paid_total'       => $scalar($pdo, "SELECT COALESCE(SUM(amount_bdt), 0) FROM invoices WHERE status = 'paid'"),
    'paid_30d'         => $scalar($pdo, "SELECT COALESCE(SUM(amount_bdt), 0) FROM invoices WHERE status = 'paid' AND COALESCE(paid_at, created_at) >= DATE_SUB(NOW(), INTERVAL 30 DAY)"),
    'unpaid_total'     => $scalar($pdo, "SELECT COALESCE(SUM(amount_bdt), 0) FROM invoices WHERE status IN ('unpaid', 'pending', 'overdue')"),
    'tx_settled_count' => (int)$scalar($pdo, "SELECT COUNT(*) FROM payment_transactions WHERE status = 'settled'"),
    'tx_failed_count'  => (int)$scalar($pdo, "SELECT COUNT(*) FROM payment_transactions WHERE status = 'failed'"),
];

$recentStock = [];
$recentInvoices = [];
try {
    $recentStock = $pdo->query("SELECT e.*, u.customer_id, u.full_name FROM equipment_inventory e LEFT JOIN users u ON e.assigned_user_id = u.id ORDER BY e.id DESC LIMIT 20")->fetchAll(PDO::FETCH_ASSOC) ?: [];
} catch (Throwable $e) {}
try {
    $recentInvoices = $pdo->query("SELECT i.*, u.customer_id, u.email FROM invoices i LEFT JOIN users u ON i.user_id = u.id ORDER BY i.id DESC LIMIT 20")->fetchAll(PDO::FETCH_ASSOC) ?: [];
} catch (Throwable $e) {}

include __DIR__ . '/header.php';
?>
<div class="main">
  <div style="display:flex;flex-wrap:wrap;justify-content:space-between;align-items:center;gap:12px;margin-bottom:18px;">
    <div>
      <h2 style="margin:0;">📦 Stock & Accounts Ledger</h2>
      <p style="margin:4px 0 0;color:#94a3b8;font-size:0.9rem;">Unified ONU/Router inventory position alongside billing & payment accounts.</p>
    </div>
    <div style="display:flex;gap:8px;flex-wrap:wrap;">
      <a href="manage_equipment.php" class="btn small">Manage Inventory</a>
      <a href="manage_billing.php" class="btn small">Payments & Billing</a>
      <a href="invoices.php" class="btn small">All Invoices</a>
      <a href="manage_reconciliations.php" class="btn small">Reconciliations</a>
    </div>
  </div>

  <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(200px,1fr));gap:14px;margin-bottom:18px;">
    <div class="card" style="margin:0;">
      <div style="color:#94a3b8;font-size:0.78rem;text-transform:uppercase;">In-Stock ONU/Routers</div>
      <div style="font-size:1.55rem;font-weight:800;color:#34d399;margin:6px 0;"><?= $stockSummary['in_stock'] ?></div>
      <div style="font-size:0.8rem;color:#94a3b8;">Assigned: <?= $stockSummary['assigned'] ?> | Damaged: <?= $stockSummary['damaged'] ?></div>
    </div>
    <div class="card" style="margin:0;">
      <div style="color:#94a3b8;font-size:0.78rem;text-transform:uppercase;">Total Paid Revenue</div>
      <div style="font-size:1.55rem;font-weight:800;color:#38bdf8;margin:6px 0;">BDT <?= number_format($accountsSummary['paid_total'], 0) ?></div>
      <div style="font-size:0.8rem;color:#94a3b8;">Last 30d: BDT <?= number_format($accountsSummary['paid_30d'], 0) ?></div>
    </div>
    <div class="card" style="margin:0;">
      <div style="color:#94a3b8;font-size:0.78rem;text-transform:uppercase;">Pending Receivables</div>
      <div style="font-size:1.55rem;font-weight:800;color:#fbbf24;margin:6px 0;">BDT <?= number_format($accountsSummary['unpaid_total'], 0) ?></div>
      <div style="font-size:0.8rem;color:#94a3b8;">Unpaid / pending / overdue invoices</div>
    </div>
    <div class="card" style="margin:0;">
      <div style="color:#94a3b8;font-size:0.78rem;text-transform:uppercase;">Payment Transactions</div>
      <div style="font-size:1.55rem;font-weight:800;color:#f472b6;margin:6px 0;"><?= $accountsSummary['tx_settled_count'] ?> Settled</div>
      <div style="font-size:0.8rem;color:#94a3b8;">Failed: <?= $accountsSummary['tx_failed_count'] ?></div>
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
      <h3 style="margin-top:0;">💰 Recent Invoice Ledger</h3>
      <div style="overflow-x:auto;">
        <table>
          <tr><th>Invoice</th><th>Subscriber</th><th>Amount</th><th>Status</th></tr>
          <?php if (empty($recentInvoices)): ?><tr><td colspan="4">No invoices recorded.</td></tr><?php endif; ?>
          <?php foreach ($recentInvoices as $inv): ?>
            <tr>
              <td><?= h((string)($inv['invoice_number'] ?: '#' . $inv['id'])) ?></td>
              <td><?= h((string)($inv['customer_id'] ?: $inv['email'] ?: '—')) ?></td>
              <td>BDT <?= number_format((float)$inv['amount_bdt'], 0) ?></td>
              <td><?= h((string)$inv['status']) ?></td>
            </tr>
          <?php endforeach; ?>
        </table>
      </div>
    </div>
  </div>
</div>
<?php include __DIR__ . '/footer.php'; ?>
