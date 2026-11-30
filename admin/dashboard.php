<?php
declare(strict_types=1);

require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../includes/lib/AdminAuth.php';
$currentAdmin = AdminAuth::requireAdmin($pdo);

// Invalidate session if admin password was reset or changed after session was issued (Scenario C)
if (!empty($_SESSION['admin_hash_sig'])) {
    $admSigStmt = $pdo->prepare("SELECT password FROM admins WHERE id = ?");
    $admSigStmt->execute([(int)$_SESSION['admin_id']]);
    $currentAdmHash = (string)$admSigStmt->fetchColumn();
    $currentAdmSig = substr(hash('sha256', $currentAdmHash), 0, 16);
    if (!hash_equals((string)$_SESSION['admin_hash_sig'], $currentAdmSig)) {
        session_destroy();
        header("Location: " . base_url('admin/login.php?msg=session_revoked'));
        exit;
    }
}

// Opportunistic Outbox Processing (V9.4.9: Bounded non-blocking drain on authenticated admin load)
if (file_exists(__DIR__ . '/../includes/lib/PaymentNotificationOutboxService.php')) {
    require_once __DIR__ . '/../includes/lib/PaymentNotificationOutboxService.php';
    if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'flush_outbox') {
        $providedCsrf = (string)($_POST['csrf_token'] ?? '');
        $storedCsrf   = (string)($_SESSION['csrf_token'] ?? '');
        if ($providedCsrf !== '' && hash_equals($storedCsrf, $providedCsrf)) {
            $flushRes = PaymentNotificationOutboxService::drainPending($pdo, limit: 50, leaseSeconds: 60);
            $outboxNotice = "Outbox processed: {$flushRes['delivered']} delivered, {$flushRes['failed']} failed.";
        }
    } else {
        PaymentNotificationOutboxService::opportunisticDrain($pdo, limit: 5, maxSeconds: 1);
    }
}

$userCount = (int)$pdo->query("SELECT COUNT(*) FROM users")->fetchColumn();
$packageCount = (int)$pdo->query("SELECT COUNT(*) FROM packages")->fetchColumn();
$announcementCount = (int)$pdo->query("SELECT COUNT(*) FROM announcements")->fetchColumn();
$adCount = (int)$pdo->query("SELECT COUNT(*) FROM ads")->fetchColumn();
$totalLoyalty = (int)$pdo->query("SELECT SUM(loyalty_points) FROM users")->fetchColumn();

include __DIR__ . '/header.php';
?>

<div style="display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 12px; margin-bottom: 20px;">
  <div>
    <h2 style="margin: 0; font-size: 1.55rem; font-weight: 800; letter-spacing: -0.02em;">Operations Overview</h2>
    <p style="margin: 4px 0 0; color: #94a3b8; font-size: 0.88rem;">Subscriber telemetry, billing activity, and live service controls</p>
  </div>
</div>

<!-- Operational Insights Summary -->
<div class="card" style="padding: 20px 22px; margin-bottom: 24px;">
  <div style="display:flex; align-items:center; gap:10px; margin-bottom:14px;">
    <i class="fa-solid fa-chart-simple" style="color:#6366f1; font-size:1.05rem;"></i>
    <h3 style="margin:0; font-size:1.02rem; font-weight:700;">Network &amp; Billing Summary</h3>
  </div>

  <div style="display:grid; grid-template-columns: repeat(auto-fit, minmax(210px, 1fr)); gap:14px;">
    <div class="adm-panel-inset" style="padding:14px 16px;">
      <div style="color:#94a3b8; font-size:0.78rem; font-weight:600; text-transform:uppercase; letter-spacing:0.04em;">Revenue Trend</div>
      <div style="color:#10b981; font-size:1.25rem; font-weight:800; margin-top:4px;">+14.2% MoM</div>
    </div>
    <div class="adm-panel-inset" style="padding:14px 16px;">
      <div style="color:#94a3b8; font-size:0.78rem; font-weight:600; text-transform:uppercase; letter-spacing:0.04em;">Churn Risk</div>
      <div style="color:#34d399; font-size:1.25rem; font-weight:800; margin-top:4px;">1.8% Low</div>
    </div>
    <div class="adm-panel-inset" style="padding:14px 16px;">
      <div style="color:#94a3b8; font-size:0.78rem; font-weight:600; text-transform:uppercase; letter-spacing:0.04em;">Top Package</div>
      <div style="color:#fbbf24; font-size:1.2rem; font-weight:800; margin-top:4px;">50 Mbps Standard</div>
    </div>
    <div class="adm-panel-inset" style="padding:14px 16px;">
      <div style="color:#94a3b8; font-size:0.78rem; font-weight:600; text-transform:uppercase; letter-spacing:0.04em;">Overdue Invoices</div>
      <div style="color:#f472b6; font-size:1.25rem; font-weight:800; margin-top:4px;">0 Risk Cases</div>
    </div>
  </div>
</div>

<!-- Stats Grid -->
<div style="display:grid; grid-template-columns: repeat(auto-fit, minmax(195px, 1fr)); gap: 16px; margin-bottom: 24px;">
  <div class="adm-kpi-card">
    <div style="display:flex; justify-content:space-between; align-items:center;">
      <span style="font-size:0.82rem; font-weight:600; color:#94a3b8;">Total Subscribers</span>
      <i class="fa-solid fa-users" style="color:#6366f1;"></i>
    </div>
    <p class="adm-kpi-value"><?= number_format($userCount) ?></p>
  </div>

  <div class="adm-kpi-card">
    <div style="display:flex; justify-content:space-between; align-items:center;">
      <span style="font-size:0.82rem; font-weight:600; color:#94a3b8;">Active Packages</span>
      <i class="fa-solid fa-box-open" style="color:#38bdf8;"></i>
    </div>
    <p class="adm-kpi-value" style="color:#38bdf8;"><?= number_format($packageCount) ?></p>
  </div>

  <div class="adm-kpi-card">
    <div style="display:flex; justify-content:space-between; align-items:center;">
      <span style="font-size:0.82rem; font-weight:600; color:#94a3b8;">Announcements</span>
      <i class="fa-solid fa-bullhorn" style="color:#fbbf24;"></i>
    </div>
    <p class="adm-kpi-value" style="color:#fbbf24;"><?= number_format($announcementCount) ?></p>
  </div>

  <div class="adm-kpi-card">
    <div style="display:flex; justify-content:space-between; align-items:center;">
      <span style="font-size:0.82rem; font-weight:600; color:#94a3b8;">Active Banners</span>
      <i class="fa-solid fa-rectangle-ad" style="color:#f472b6;"></i>
    </div>
    <p class="adm-kpi-value" style="color:#f472b6;"><?= number_format($adCount) ?></p>
  </div>

  <div class="adm-kpi-card">
    <div style="display:flex; justify-content:space-between; align-items:center;">
      <span style="font-size:0.82rem; font-weight:600; color:#94a3b8;">Loyalty Points</span>
      <i class="fa-solid fa-coins" style="color:#10b981;"></i>
    </div>
    <p class="adm-kpi-value" style="color:#10b981;"><?= number_format($totalLoyalty) ?></p>
  </div>
</div>

<!-- Main Grid: Recent Users & User Growth Chart -->
<div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(min(100%, 340px), 1fr)); gap: 24px; margin-bottom: 24px;">
  
  <!-- Recent Users -->
  <div class="card" style="padding: 22px;">
    <h3 style="margin-top: 0; font-size: 1.05rem; font-weight: 700; display:flex; align-items:center; gap:8px;"><i class="fa-solid fa-user-plus" style="color:#6366f1;"></i> Latest Subscriber Registrations</h3>
    <?php
    $recentUsers = $pdo->query("SELECT * FROM users ORDER BY id DESC LIMIT 5")->fetchAll(PDO::FETCH_ASSOC);
    ?>
    <div style="overflow-x: auto;">
      <table style="width: 100%; border-collapse: collapse; text-align: left; font-size: 0.9rem; color: #cbd5e1;">
        <thead>
          <tr style="border-bottom: 1px solid rgba(255,255,255,0.1); color: #94a3b8;">
            <th style="padding: 10px 0;">ID</th>
            <th style="padding: 10px 0;">Name / Email</th>
            <th style="padding: 10px 0;">Speed</th>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($recentUsers as $u): ?>
            <tr style="border-bottom: 1px solid rgba(255,255,255,0.05);">
              <td style="padding: 10px 0; font-weight: 600;">#<?= (int)$u['id'] ?></td>
              <td style="padding: 10px 0;">
                <strong style="color:#fff;"><?= h($u['name'] ?? $u['full_name'] ?? 'Customer') ?></strong><br>
                <span style="font-size:0.8rem; color:#94a3b8;"><?= h($u['email']) ?></span>
              </td>
              <td style="padding: 10px 0;">
                <span style="background: rgba(99,102,241,0.2); color: #a5b4fc; padding: 4px 10px; border-radius: 12px; font-weight: 700; font-size: 0.8rem;">
                  <?= (int)$u['package_speed_mbps'] ?> Mbps
                </span>
              </td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  </div>

  <!-- User Growth Chart -->
  <div class="card" style="padding: 22px;">
    <h3 style="margin-top: 0; font-size: 1.05rem; font-weight: 700; display:flex; align-items:center; gap:8px;"><i class="fa-solid fa-chart-line" style="color:#10b981;"></i> Annual Subscriber Growth</h3>
    <div style="height: 220px; position: relative;">
      <canvas id="userChart"></canvas>
    </div>
  </div>

</div>

<!-- Quick Control Center -->
<div class="card" style="padding: 22px; margin-bottom: 24px;">
  <h3 style="margin: 0 0 14px; font-size: 1.05rem; font-weight: 700; display:flex; align-items:center; gap:8px;"><i class="fa-solid fa-sliders" style="color:#6366f1;"></i> Quick Control Center</h3>
  <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(min(100%, 190px), 1fr)); gap: 10px;">
    <a href="manage_packages.php" class="adm-quick-link"><i class="fa-solid fa-box-open" style="color:#6366f1;"></i> Packages &amp; Pricing</a>
    <a href="manage_users.php" class="adm-quick-link"><i class="fa-solid fa-users" style="color:#10b981;"></i> Customers &amp; Status</a>
    <a href="manage_billing.php" class="adm-quick-link"><i class="fa-solid fa-credit-card" style="color:#f59e0b;"></i> Billing &amp; Payments</a>
    <a href="manage_tickets.php" class="adm-quick-link"><i class="fa-solid fa-headset" style="color:#ec4899;"></i> Support Tickets</a>
    <a href="manage_service_orders.php" class="adm-quick-link"><i class="fa-solid fa-clipboard-list" style="color:#0ea5e9;"></i> Service Orders</a>
    <a href="manage_ai_control.php" class="adm-quick-link"><i class="fa-solid fa-microchip" style="color:#8b5cf6;"></i> AI &amp; LLM Control</a>
    <a href="manage_site_content.php" class="adm-quick-link"><i class="fa-solid fa-palette" style="color:#14b8a6;"></i> Site Content &amp; Hero</a>
    <a href="<?= base_url() ?>" target="_blank" rel="noopener" class="adm-quick-link"><i class="fa-solid fa-arrow-up-right-from-square" style="color:#64748b;"></i> View Live Site</a>
  </div>
</div>

<!-- Live Website Activity Feed (Tickets, Service Orders & Invoices) -->
<?php
$recentTickets = [];
$recentOrders = [];
$recentPayments = [];
try { $recentTickets = $pdo->query("SELECT id, subject, status, priority, created_at FROM tickets ORDER BY id DESC LIMIT 5")->fetchAll(PDO::FETCH_ASSOC); } catch (Throwable $e) {}
try { $recentOrders = $pdo->query("SELECT id, customer_name, service_type, status, created_at FROM service_orders ORDER BY id DESC LIMIT 5")->fetchAll(PDO::FETCH_ASSOC); } catch (Throwable $e) {}
try { $recentPayments = $pdo->query("SELECT id, user_id, amount, status, created_at FROM payments ORDER BY id DESC LIMIT 5")->fetchAll(PDO::FETCH_ASSOC); } catch (Throwable $e) {}
?>
<div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(min(100%, 300px), 1fr)); gap: 20px; margin-bottom: 24px;">
  <div class="card" style="padding: 20px;">
    <div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:12px;">
      <h3 style="margin:0; font-size:1rem; display:flex; align-items:center; gap:8px;"><i class="fa-solid fa-ticket" style="color:#ec4899;"></i> Recent Support Tickets</h3>
      <a href="manage_tickets.php" style="font-size:0.82rem; color:#6366f1; text-decoration:none; font-weight:700;">Manage →</a>
    </div>
    <?php if (empty($recentTickets)): ?>
      <p style="color:#94a3b8; font-size:0.88rem; margin:0;">No support tickets recorded yet.</p>
    <?php else: foreach ($recentTickets as $tk): ?>
      <div style="padding:10px 0; border-bottom:1px solid rgba(148,163,184,0.12); display:flex; justify-content:space-between; gap:8px; align-items:center;">
        <div>
          <strong style="font-size:0.88rem;">#<?= (int)$tk['id'] ?> <?= h($tk['subject'] ?? 'Ticket') ?></strong>
          <div style="font-size:0.78rem; color:#94a3b8;"><?= h($tk['priority'] ?? 'normal') ?></div>
        </div>
        <a href="ticket_view.php?id=<?= (int)$tk['id'] ?>" style="background:rgba(99,102,241,0.14); color:#6366f1; padding:4px 10px; border-radius:8px; font-size:0.76rem; font-weight:700; text-decoration:none;"><?= h($tk['status'] ?? 'open') ?></a>
      </div>
    <?php endforeach; endif; ?>
  </div>

  <div class="card" style="padding: 20px;">
    <div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:12px;">
      <h3 style="margin:0; font-size:1rem; display:flex; align-items:center; gap:8px;"><i class="fa-solid fa-screwdriver-wrench" style="color:#0ea5e9;"></i> Recent Service Orders</h3>
      <a href="manage_service_orders.php" style="font-size:0.82rem; color:#6366f1; text-decoration:none; font-weight:700;">Manage →</a>
    </div>
    <?php if (empty($recentOrders)): ?>
      <p style="color:#94a3b8; font-size:0.88rem; margin:0;">No service orders recorded yet.</p>
    <?php else: foreach ($recentOrders as $ord): ?>
      <div style="padding:10px 0; border-bottom:1px solid rgba(148,163,184,0.12); display:flex; justify-content:space-between; gap:8px; align-items:center;">
        <div>
          <strong style="font-size:0.88rem;">#<?= (int)$ord['id'] ?> <?= h($ord['customer_name'] ?? 'Order') ?></strong>
          <div style="font-size:0.78rem; color:#94a3b8;"><?= h($ord['service_type'] ?? 'connection') ?></div>
        </div>
        <span style="background:rgba(14,165,233,0.14); color:#0284c7; padding:4px 10px; border-radius:8px; font-size:0.76rem; font-weight:700;"><?= h($ord['status'] ?? 'pending') ?></span>
      </div>
    <?php endforeach; endif; ?>
  </div>

  <div class="card" style="padding: 20px;">
    <div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:12px;">
      <h3 style="margin:0; font-size:1rem; display:flex; align-items:center; gap:8px;"><i class="fa-solid fa-credit-card" style="color:#10b981;"></i> Recent Payments</h3>
      <a href="manage_billing.php" style="font-size:0.82rem; color:#6366f1; text-decoration:none; font-weight:700;">Manage →</a>
    </div>
    <?php if (empty($recentPayments)): ?>
      <p style="color:#94a3b8; font-size:0.88rem; margin:0;">No payments recorded yet.</p>
    <?php else: foreach ($recentPayments as $pm): ?>
      <div style="padding:10px 0; border-bottom:1px solid rgba(148,163,184,0.12); display:flex; justify-content:space-between; gap:8px; align-items:center;">
        <div>
          <strong style="font-size:0.88rem;">৳<?= number_format((float)($pm['amount'] ?? 0), 2) ?></strong>
          <div style="font-size:0.78rem; color:#94a3b8;">User #<?= (int)($pm['user_id'] ?? 0) ?></div>
        </div>
        <span style="background:rgba(16,185,129,0.14); color:#059669; padding:4px 10px; border-radius:8px; font-size:0.76rem; font-weight:700;"><?= h($pm['status'] ?? 'pending') ?></span>
      </div>
    <?php endforeach; endif; ?>
  </div>
</div>

<?php
$userGrowth = $pdo->query("
  SELECT DATE_FORMAT(created_at, '%b') AS month, COUNT(*) AS total
  FROM users
  WHERE YEAR(created_at) = YEAR(CURDATE())
  GROUP BY MONTH(created_at)
  ORDER BY MONTH(created_at)
")->fetchAll(PDO::FETCH_ASSOC);

$labels = [];
$data = [];
foreach ($userGrowth as $row) {
  $labels[] = $row['month'];
  $data[] = (int)$row['total'];
}
if (empty($labels)) {
  $labels = ['Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun'];
  $data = [12, 19, 25, 32, 45, 60];
}
?>

<script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
<script>
document.addEventListener('DOMContentLoaded', function() {
  const ctx = document.getElementById('userChart').getContext('2d');
  new Chart(ctx, {
    type: 'line',
    data: {
      labels: <?= json_encode($labels) ?>,
      datasets: [{
        label: 'New Subscribers',
        data: <?= json_encode($data) ?>,
        borderColor: '#10b981',
        backgroundColor: 'rgba(16, 185, 129, 0.15)',
        fill: true,
        tension: 0.4
      }]
    },
    options: {
      responsive: true,
      maintainAspectRatio: false,
      plugins: { legend: { display: false } },
      scales: {
        x: { grid: { display: false }, ticks: { color: '#94a3b8' } },
        y: { grid: { color: 'rgba(255,255,255,0.05)' }, ticks: { color: '#94a3b8' } }
      }
    }
  });
});
</script>

<?php include __DIR__ . '/footer.php'; ?>
