<?php
declare(strict_types=1);

require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../includes/lib/AdminAuth.php';
require_once __DIR__ . '/../includes/lib/MikrotikProvisioningService.php';

$currentAdmin = AdminAuth::requireAdmin($pdo);
$adminId = (int)($currentAdmin['id'] ?? $_SESSION['admin_id'] ?? 0);

$userId = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);
if (!$userId && isset($_POST['user_id'])) {
    $userId = filter_var($_POST['user_id'], FILTER_VALIDATE_INT);
}

$message = '';
$error = '';

// Quick audit helper
$auditAction = static function (PDO $pdo, int $adminId, int $targetUserId, string $action, string $details): void {
    try {
        $pdo->prepare("INSERT INTO admin_audit_logs (admin_id, action, target_type, target_id, details, ip_address, created_at) VALUES (?, ?, 'users', ?, ?, ?, NOW())")
            ->execute([$adminId, $action, (string)$targetUserId, $details, $_SERVER['REMOTE_ADDR'] ?? '127.0.0.1']);
    } catch (Throwable $e) {}
};

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $userId) {
    if (!csrf_verify()) {
        $error = 'Security check failed (CSRF). Please refresh and try again.';
    } else {
        $action = trim((string)($_POST['action'] ?? ''));

        if ($action === 'set_status') {
            $newStatus = trim((string)($_POST['account_status'] ?? 'active'));
            if (!in_array($newStatus, ['active', 'paused', 'suspended'], true)) {
                $error = 'Invalid account status.';
            } else {
                $pdo->prepare("UPDATE users SET account_status = ? WHERE id = ?")->execute([$newStatus, $userId]);
                $auditAction($pdo, $adminId, $userId, 'customer_control_status', "Set account_status={$newStatus}");
                $message = "Customer account status updated to {$newStatus}.";
            }
        } elseif ($action === 'extend_expiry') {
            $days = (int)($_POST['extend_days'] ?? 0);
            if ($days < 1 || $days > 365) {
                $error = 'Extension days must be between 1 and 365.';
            } else {
                $stmt = $pdo->prepare("SELECT package_expires_at FROM users WHERE id = ? LIMIT 1");
                $stmt->execute([$userId]);
                $currExp = (string)($stmt->fetchColumn() ?: '');
                $baseTs = ($currExp !== '' && strtotime($currExp) !== false && strtotime($currExp) > time())
                    ? strtotime($currExp)
                    : time();
                $newExp = date('Y-m-d H:i:s', strtotime("+{$days} days", $baseTs));
                $pdo->prepare("UPDATE users SET package_expires_at = ?, account_status = 'active' WHERE id = ?")
                    ->execute([$newExp, $userId]);
                $auditAction($pdo, $adminId, $userId, 'customer_control_extend', "Extended expiry by {$days} days to {$newExp}");
                $message = "Subscription extended by {$days} day(s) until {$newExp}.";
            }
        } elseif ($action === 'update_package_speed') {
            $pkgId = filter_var($_POST['package_id'] ?? null, FILTER_VALIDATE_INT) ?: null;
            $speedMbps = (int)($_POST['package_speed_mbps'] ?? 0);
            if ($speedMbps < 1 || $speedMbps > 10000) {
                $error = 'Speed (Mbps) must be between 1 and 10000.';
            } else {
                $pdo->prepare("UPDATE users SET package_id = ?, package_speed_mbps = ? WHERE id = ?")
                    ->execute([$pkgId, $speedMbps, $userId]);
                $auditAction($pdo, $adminId, $userId, 'customer_control_package', "Updated package_id=" . ($pkgId ?? 'null') . ", speed={$speedMbps}Mbps");
                $message = "Subscriber speed/package updated to {$speedMbps} Mbps.";
            }
        } elseif ($action === 'unlock_account') {
            $pdo->prepare("UPDATE users SET failed_login_attempts = 0, locked_until = NULL WHERE id = ?")->execute([$userId]);
            $auditAction($pdo, $adminId, $userId, 'customer_control_unlock', 'Cleared failed login attempts and lockout');
            $message = 'Customer login lockout cleared.';
        } elseif ($action === 'reset_password') {
            $newPass = (string)($_POST['new_password'] ?? '');
            $pwErrs = validate_password_strength($newPass);
            if (!empty($pwErrs)) {
                $error = $pwErrs[0];
            } else {
                $hash = mknet_password_hash($newPass);
                $pdo->prepare("UPDATE users SET password = ?, password_hash = ?, failed_login_attempts = 0, locked_until = NULL WHERE id = ?")
                    ->execute([$hash, $hash, $userId]);
                $auditAction($pdo, $adminId, $userId, 'customer_control_password_reset', 'Admin reset customer password & cleared lockout');
                $message = 'Customer password reset successfully.';
            }
        } elseif ($action === 'resolve_ticket') {
            $ticketId = filter_var($_POST['ticket_id'] ?? null, FILTER_VALIDATE_INT);
            $replyNote = trim((string)($_POST['admin_reply'] ?? ''));
            $newTixStatus = trim((string)($_POST['ticket_status'] ?? 'resolved'));
            if (!$ticketId || !in_array($newTixStatus, ['in_progress', 'resolved', 'closed'], true)) {
                $error = 'Invalid ticket update request.';
            } else {
                if ($replyNote !== '') {
                    try {
                        $pdo->prepare("INSERT INTO ticket_replies (ticket_id, user_id, is_admin, message, created_at) VALUES (?, ?, 1, ?, NOW())")
                            ->execute([$ticketId, $userId, $replyNote]);
                    } catch (Throwable $e) {}
                }
                $pdo->prepare("UPDATE tickets SET status = ? WHERE id = ? AND user_id = ?")->execute([$newTixStatus, $ticketId, $userId]);
                $auditAction($pdo, $adminId, $userId, 'customer_control_ticket', "Ticket #{$ticketId} set to {$newTixStatus}");
                $message = "Ticket #{$ticketId} updated to {$newTixStatus}.";
            }
        } elseif ($action === 'enqueue_mikrotik') {
            $mkAction = trim((string)($_POST['mikrotik_action'] ?? 'sync_usage'));
            $uRow = $pdo->prepare("SELECT customer_id, package_speed_mbps FROM users WHERE id = ? LIMIT 1");
            $uRow->execute([$userId]);
            $uInfo = $uRow->fetch(PDO::FETCH_ASSOC);
            if ($uInfo) {
                try {
                    $mk = new MikrotikProvisioningService($pdo);
                    $res = $mk->enqueueAction(
                        (string)($uInfo['customer_id'] ?: ('MK-' . $userId)),
                        $userId,
                        $mkAction,
                        ['speed_mbps' => (int)($uInfo['package_speed_mbps'] ?? 0), 'triggered_by_admin' => $adminId],
                        'adm_' . $userId . '_' . $mkAction . '_' . bin2hex(random_bytes(4))
                    );
                    $message = "MikroTik action '{$mkAction}' enqueued (Queue ID: " . ($res['queue_id'] ?? 'N/A') . ").";
                } catch (Throwable $e) {
                    $error = 'MikroTik enqueue error: ' . $e->getMessage();
                }
            }
        }
    }
}

// Fetch user directory for quick switching
$userSearch = trim((string)($_GET['q'] ?? ''));
$directory = [];
try {
    if ($userSearch !== '') {
        $st = $pdo->prepare("SELECT id, customer_id, full_name, name, email, account_status FROM users WHERE email LIKE ? OR full_name LIKE ? OR customer_id LIKE ? ORDER BY id DESC LIMIT 30");
        $lk = "%{$userSearch}%";
        $st->execute([$lk, $lk, $lk]);
    } else {
        $st = $pdo->query("SELECT id, customer_id, full_name, name, email, account_status FROM users ORDER BY id DESC LIMIT 30");
    }
    $directory = $st->fetchAll(PDO::FETCH_ASSOC) ?: [];
} catch (Throwable $e) {}

$customer = null;
$packages = [];
$invoices = [];
$tickets = [];
$equipment = [];
$usageRows = [];
$mkQueue = [];

if ($userId) {
    $st = $pdo->prepare("SELECT u.*, p.name AS pkg_name, p.price_bdt AS pkg_price FROM users u LEFT JOIN packages p ON u.package_id = p.id WHERE u.id = ? LIMIT 1");
    $st->execute([$userId]);
    $customer = $st->fetch(PDO::FETCH_ASSOC) ?: null;

    if ($customer) {
        try { $packages = $pdo->query("SELECT id, name, speed_mbps, price_bdt FROM packages ORDER BY price_bdt ASC")->fetchAll(PDO::FETCH_ASSOC) ?: []; } catch (Throwable $e) {}
        try {
            $s = $pdo->prepare("SELECT id, invoice_number, amount_bdt, status, created_at, paid_at FROM invoices WHERE user_id = ? ORDER BY id DESC LIMIT 10");
            $s->execute([$userId]);
            $invoices = $s->fetchAll(PDO::FETCH_ASSOC) ?: [];
        } catch (Throwable $e) {}
        try {
            $s = $pdo->prepare("SELECT id, subject, status, priority, created_at FROM tickets WHERE user_id = ? ORDER BY id DESC LIMIT 10");
            $s->execute([$userId]);
            $tickets = $s->fetchAll(PDO::FETCH_ASSOC) ?: [];
        } catch (Throwable $e) {}
        try {
            $s = $pdo->prepare("SELECT id, equipment_type, brand_model, serial_number, mac_address, status FROM equipment_inventory WHERE assigned_user_id = ? ORDER BY id DESC");
            $s->execute([$userId]);
            $equipment = $s->fetchAll(PDO::FETCH_ASSOC) ?: [];
        } catch (Throwable $e) {}
        try {
            $s = $pdo->prepare("SELECT download_mb, upload_mb, recorded_at FROM usage_history WHERE user_id = ? ORDER BY recorded_at DESC LIMIT 7");
            $s->execute([$userId]);
            $usageRows = $s->fetchAll(PDO::FETCH_ASSOC) ?: [];
        } catch (Throwable $e) {}
        try {
            $s = $pdo->prepare("SELECT id, action, status, attempts, last_error, created_at FROM provisioning_queue WHERE user_id = ? ORDER BY id DESC LIMIT 8");
            $s->execute([$userId]);
            $mkQueue = $s->fetchAll(PDO::FETCH_ASSOC) ?: [];
        } catch (Throwable $e) {}
    }
}

include __DIR__ . '/header.php';
?>
<div class="main">
  <div style="display:flex;flex-wrap:wrap;justify-content:space-between;align-items:center;gap:12px;margin-bottom:18px;">
    <div>
      <h2 style="margin:0;">🎛️ 360° Customer Dashboard Control & Issue Solver</h2>
      <p style="margin:4px 0 0;color:#94a3b8;font-size:0.9rem;">Inspect subscriber profile, live billing/usage/ONU/tickets, and resolve issues directly.</p>
    </div>
    <div style="display:flex;gap:8px;flex-wrap:wrap;">
      <a href="manage_users.php" class="btn small">All Customers</a>
      <a href="ai_assistant.php" class="btn small" style="background:rgba(236,72,153,0.16);color:#f472b6;border:1px solid rgba(236,72,153,0.35);">AI Copilot</a>
    </div>
  </div>

  <?php if ($message !== ''): ?>
    <div class="card" style="border-color:rgba(16,185,129,0.45);background:rgba(16,185,129,0.12);color:#6ee7b7;margin-bottom:16px;"><?= h($message) ?></div>
  <?php endif; ?>
  <?php if ($error !== ''): ?>
    <div class="card" style="border-color:rgba(239,68,68,0.45);background:rgba(239,68,68,0.12);color:#fca5a5;margin-bottom:16px;"><?= h($error) ?></div>
  <?php endif; ?>

  <!-- Quick Customer Picker -->
  <div class="card" style="margin-bottom:18px;">
    <form method="get" style="display:flex;flex-wrap:wrap;gap:10px;align-items:center;">
      <input type="text" name="q" value="<?= h($userSearch) ?>" placeholder="Search subscriber by name, email, or Customer ID" style="flex:1;min-width:220px;">
      <button type="submit">Find Subscriber</button>
    </form>
    <?php if (!$customer): ?>
      <div style="margin-top:14px;overflow-x:auto;">
        <table>
          <tr><th>Customer ID</th><th>Name</th><th>Email</th><th>Status</th><th>Action</th></tr>
          <?php foreach ($directory as $d): ?>
            <tr>
              <td><strong><?= h((string)($d['customer_id'] ?: '#MK-' . $d['id'])) ?></strong></td>
              <td><?= h((string)($d['full_name'] ?: $d['name'] ?: '—')) ?></td>
              <td><?= h((string)$d['email']) ?></td>
              <td><?= h((string)($d['account_status'] ?? 'active')) ?></td>
              <td><a href="customer_control.php?id=<?= (int)$d['id'] ?>" class="btn small">Open 360° Control</a></td>
            </tr>
          <?php endforeach; ?>
        </table>
      </div>
    <?php endif; ?>
  </div>

  <?php if ($customer): ?>
    <?php $custName = (string)($customer['full_name'] ?: $customer['name'] ?: $customer['email']); ?>
    <!-- Profile & Live Status Header -->
    <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(220px,1fr));gap:14px;margin-bottom:18px;">
      <div class="card" style="margin:0;">
        <div style="color:#94a3b8;font-size:0.78rem;text-transform:uppercase;">Subscriber</div>
        <div style="font-size:1.15rem;font-weight:800;margin:4px 0;"><?= h($custName) ?></div>
        <div style="font-size:0.84rem;color:#38bdf8;"><?= h((string)($customer['customer_id'] ?: '#MK-' . $customer['id'])) ?> · <?= h((string)$customer['email']) ?></div>
      </div>
      <div class="card" style="margin:0;">
        <div style="color:#94a3b8;font-size:0.78rem;text-transform:uppercase;">Plan & Expiry</div>
        <div style="font-size:1.15rem;font-weight:800;color:#34d399;margin:4px 0;"><?= h((string)($customer['pkg_name'] ?: 'Custom')) ?> (<?= (int)$customer['package_speed_mbps'] ?> Mbps)</div>
        <div style="font-size:0.84rem;color:#cbd5e1;">Expires: <?= h((string)($customer['package_expires_at'] ?: 'Not Set')) ?></div>
      </div>
      <div class="card" style="margin:0;">
        <div style="color:#94a3b8;font-size:0.78rem;text-transform:uppercase;">Account & Security</div>
        <div style="font-size:1.15rem;font-weight:800;margin:4px 0;"><?= h(strtoupper((string)($customer['account_status'] ?? 'active'))) ?></div>
        <div style="font-size:0.84rem;color:#94a3b8;">Failed Logins: <?= (int)($customer['failed_login_attempts'] ?? 0) ?> | Lock: <?= h((string)($customer['locked_until'] ?: 'None')) ?></div>
      </div>
    </div>

    <!-- Direct Control Actions Grid -->
    <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(290px,1fr));gap:14px;margin-bottom:18px;">
      <!-- 1. Status & Expiry -->
      <div class="card" style="margin:0;">
        <h4 style="margin-top:0;">⚡ Account Status & Expiry Control</h4>
        <form method="post" style="display:flex;gap:8px;flex-wrap:wrap;margin-bottom:12px;">
          <?= csrf_field() ?>
          <input type="hidden" name="user_id" value="<?= (int)$customer['id'] ?>">
          <input type="hidden" name="action" value="set_status">
          <select name="account_status" style="flex:1;">
            <?php foreach (['active', 'paused', 'suspended'] as $stOpt): ?>
              <option value="<?= $stOpt ?>" <?= ($customer['account_status'] ?? 'active') === $stOpt ? 'selected' : '' ?>><?= ucfirst($stOpt) ?></option>
            <?php endforeach; ?>
          </select>
          <button type="submit">Apply Status</button>
        </form>
        <form method="post" style="display:flex;gap:8px;flex-wrap:wrap;">
          <?= csrf_field() ?>
          <input type="hidden" name="user_id" value="<?= (int)$customer['id'] ?>">
          <input type="hidden" name="action" value="extend_expiry">
          <input type="number" name="extend_days" value="30" min="1" max="365" style="width:90px;">
          <button type="submit">+ Extend Days</button>
        </form>
      </div>

      <!-- 2. Package & Speed -->
      <div class="card" style="margin:0;">
        <h4 style="margin-top:0;">🚀 Package & Speed Override</h4>
        <form method="post" style="display:grid;gap:8px;">
          <?= csrf_field() ?>
          <input type="hidden" name="user_id" value="<?= (int)$customer['id'] ?>">
          <input type="hidden" name="action" value="update_package_speed">
          <select name="package_id">
            <option value="">-- Custom / Unlinked --</option>
            <?php foreach ($packages as $pk): ?>
              <option value="<?= (int)$pk['id'] ?>" <?= (int)($customer['package_id'] ?? 0) === (int)$pk['id'] ? 'selected' : '' ?>>
                <?= h((string)$pk['name']) ?> (<?= (int)$pk['speed_mbps'] ?> Mbps · BDT <?= (int)$pk['price_bdt'] ?>)
              </option>
            <?php endforeach; ?>
          </select>
          <input type="number" name="package_speed_mbps" value="<?= (int)$customer['package_speed_mbps'] ?>" min="1" max="10000" placeholder="Speed Mbps">
          <button type="submit">Update Package / Speed</button>
        </form>
      </div>

      <!-- 3. Security & MikroTik -->
      <div class="card" style="margin:0;">
        <h4 style="margin-top:0;">🔐 Login Recovery & MikroTik Queue</h4>
        <form method="post" style="margin-bottom:10px;">
          <?= csrf_field() ?>
          <input type="hidden" name="user_id" value="<?= (int)$customer['id'] ?>">
          <input type="hidden" name="action" value="unlock_account">
          <button type="submit" class="btn small">Clear Login Lockout</button>
        </form>
        <form method="post" style="display:flex;gap:8px;flex-wrap:wrap;margin-bottom:12px;">
          <?= csrf_field() ?>
          <input type="hidden" name="user_id" value="<?= (int)$customer['id'] ?>">
          <input type="hidden" name="action" value="reset_password">
          <input type="password" name="new_password" minlength="15" maxlength="128" placeholder="New password (min 15 chars)" style="flex:1;">
          <button type="submit">Reset Password</button>
        </form>
        <form method="post" style="display:flex;gap:8px;flex-wrap:wrap;">
          <?= csrf_field() ?>
          <input type="hidden" name="user_id" value="<?= (int)$customer['id'] ?>">
          <input type="hidden" name="action" value="enqueue_mikrotik">
          <select name="mikrotik_action" style="flex:1;">
            <option value="sync_usage">Sync Usage</option>
            <option value="update_profile">Update PPPoE Profile</option>
            <option value="disconnect_session">Disconnect Active Session</option>
            <option value="restore_subscriber">Restore Subscriber</option>
            <option value="suspend_subscriber">Suspend Subscriber</option>
          </select>
          <button type="submit">Enqueue MikroTik</button>
        </form>
      </div>
    </div>

    <!-- Support Tickets & Direct Resolution -->
    <div class="card" style="margin-bottom:18px;">
      <h3 style="margin-top:0;">🎧 Support Tickets & Direct Resolution</h3>
      <?php if (empty($tickets)): ?>
        <p style="color:#94a3b8;margin:0;">No support tickets found for this customer.</p>
      <?php else: ?>
        <table>
          <tr><th>ID</th><th>Subject</th><th>Priority</th><th>Status</th><th>Resolve / Reply</th></tr>
          <?php foreach ($tickets as $t): ?>
            <tr>
              <td>#<?= (int)$t['id'] ?></td>
              <td><?= h((string)$t['subject']) ?></td>
              <td><?= h((string)($t['priority'] ?? 'normal')) ?></td>
              <td><?= h((string)$t['status']) ?></td>
              <td>
                <form method="post" style="display:flex;gap:6px;flex-wrap:wrap;align-items:center;">
                  <?= csrf_field() ?>
                  <input type="hidden" name="user_id" value="<?= (int)$customer['id'] ?>">
                  <input type="hidden" name="action" value="resolve_ticket">
                  <input type="hidden" name="ticket_id" value="<?= (int)$t['id'] ?>">
                  <input type="text" name="admin_reply" placeholder="Resolution note..." style="min-width:150px;">
                  <select name="ticket_status">
                    <option value="resolved">Resolved</option>
                    <option value="in_progress">In Progress</option>
                    <option value="closed">Closed</option>
                  </select>
                  <button type="submit" class="btn small">Apply</button>
                </form>
              </td>
            </tr>
          <?php endforeach; ?>
        </table>
      <?php endif; ?>
    </div>

    <!-- Invoices, Equipment, Usage & Provisioning Queue -->
    <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(320px,1fr));gap:14px;">
      <div class="card" style="margin:0;">
        <h4 style="margin-top:0;">💳 Recent Invoices</h4>
        <table>
          <tr><th>#</th><th>Amount</th><th>Status</th><th>Date</th></tr>
          <?php if (empty($invoices)): ?><tr><td colspan="4">No invoices.</td></tr><?php endif; ?>
          <?php foreach ($invoices as $inv): ?>
            <tr>
              <td><?= h((string)($inv['invoice_number'] ?: '#' . $inv['id'])) ?></td>
              <td>BDT <?= number_format((float)$inv['amount_bdt'], 0) ?></td>
              <td><?= h((string)$inv['status']) ?></td>
              <td><?= h((string)$inv['created_at']) ?></td>
            </tr>
          <?php endforeach; ?>
        </table>
      </div>

      <div class="card" style="margin:0;">
        <h4 style="margin-top:0;">📡 Assigned ONU / Router & Usage</h4>
        <p style="font-size:0.86rem;color:#cbd5e1;margin-top:0;">
          <?php if (empty($equipment)): ?>
            No ONU/Router assigned. <a href="manage_equipment.php" style="color:#38bdf8;">Assign from Inventory →</a>
          <?php else: ?>
            <?php foreach ($equipment as $eq): ?>
              <strong><?= h(strtoupper((string)$eq['equipment_type'])) ?>:</strong> <?= h((string)$eq['brand_model']) ?> (S/N: <?= h((string)$eq['serial_number']) ?> · <?= h((string)$eq['status']) ?>)<br>
            <?php endforeach; ?>
          <?php endif; ?>
        </p>
        <table>
          <tr><th>Recorded</th><th>Down (MB)</th><th>Up (MB)</th></tr>
          <?php if (empty($usageRows)): ?><tr><td colspan="3">No recent usage logs.</td></tr><?php endif; ?>
          <?php foreach ($usageRows as $ur): ?>
            <tr><td><?= h((string)$ur['recorded_at']) ?></td><td><?= (int)$ur['download_mb'] ?></td><td><?= (int)$ur['upload_mb'] ?></td></tr>
          <?php endforeach; ?>
        </table>
      </div>
    </div>
  <?php endif; ?>
</div>
<?php include __DIR__ . '/footer.php'; ?>
