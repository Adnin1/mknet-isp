<?php
declare(strict_types=1);

require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../includes/lib/AdminAuth.php';
require_once __DIR__ . '/../includes/lib/MikrotikProvisioningService.php';

$currentAdmin = AdminAuth::requireAdmin($pdo);
$adminId = (int)($currentAdmin['id'] ?? $_SESSION['admin_id'] ?? 0);
$adminRole = strtolower(trim((string)($currentAdmin['role'] ?? 'support')));

$canWriteBilling = in_array($adminRole, ['superadmin', 'admin', 'manager'], true);
$canResetPassword = in_array($adminRole, ['superadmin', 'admin'], true);
$canMikrotikOps = in_array($adminRole, ['superadmin', 'admin', 'manager'], true);
$canTicketOps = in_array($adminRole, ['superadmin', 'admin', 'manager', 'support'], true);

$userId = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);
if (!$userId && isset($_POST['user_id'])) {
    $userId = filter_var($_POST['user_id'], FILTER_VALIDATE_INT);
}

$message = '';
$error = '';

/**
 * Atomic audit log writer: throws on failure so sensitive mutations roll back cleanly.
 */
$writeAuditOrFail = static function (PDO $pdo, int $adminId, int $targetUserId, string $action, string $details): void {
    $st = $pdo->prepare("INSERT INTO admin_audit_logs (admin_id, action, target_type, target_id, details, ip_address, created_at) VALUES (?, ?, 'users', ?, ?, ?, NOW())");
    $st->execute([$adminId, $action, (string)$targetUserId, $details, $_SERVER['REMOTE_ADDR'] ?? '127.0.0.1']);
};

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $userId) {
    if (!csrf_verify()) {
        $error = 'Security check failed (CSRF). Please refresh and try again.';
    } else {
        $action = trim((string)($_POST['action'] ?? ''));
        $reason = trim((string)($_POST['reason'] ?? ''));

        if ($action === 'set_status') {
            if (!$canWriteBilling) {
                http_response_code(403);
                $error = 'Forbidden: your role cannot suspend or change subscriber status.';
            } else {
                $newStatus = trim((string)($_POST['account_status'] ?? 'active'));
                if (!in_array($newStatus, ['active', 'paused', 'suspended'], true)) {
                    $error = 'Invalid account status.';
                } else {
                    try {
                        $pdo->beginTransaction();
                        $stBefore = $pdo->prepare("SELECT account_status FROM users WHERE id = ? FOR UPDATE");
                        $stBefore->execute([$userId]);
                        $before = $stBefore->fetchColumn();
                        if ($before === false) {
                            throw new RuntimeException('Subscriber not found.');
                        }
                        $pdo->prepare("UPDATE users SET account_status = ? WHERE id = ?")->execute([$newStatus, $userId]);
                        $writeAuditOrFail($pdo, $adminId, $userId, 'customer_control_status', "Status {$before} -> {$newStatus}" . ($reason !== '' ? " | Reason: {$reason}" : ''));
                        $pdo->commit();
                        $message = "Customer account status updated to {$newStatus}.";
                    } catch (Throwable $e) {
                        if ($pdo->inTransaction()) $pdo->rollBack();
                        $error = 'Could not update status (transaction rolled back): ' . $e->getMessage();
                    }
                }
            }
        } elseif ($action === 'extend_expiry') {
            if (!$canWriteBilling) {
                http_response_code(403);
                $error = 'Forbidden: your role cannot extend subscription expiry.';
            } else {
                $days = (int)($_POST['extend_days'] ?? 0);
                if ($days < 1 || $days > 365) {
                    $error = 'Extension days must be between 1 and 365.';
                } else {
                    try {
                        $pdo->beginTransaction();
                        $stmt = $pdo->prepare("SELECT package_expires_at FROM users WHERE id = ? FOR UPDATE");
                        $stmt->execute([$userId]);
                        $currExp = $stmt->fetchColumn();
                        if ($currExp === false) {
                            throw new RuntimeException('Subscriber not found.');
                        }
                        $currStr = (string)($currExp ?: '');
                        $baseTs = ($currStr !== '' && strtotime($currStr) !== false && strtotime($currStr) > time())
                            ? strtotime($currStr)
                            : time();
                        $newExp = date('Y-m-d', strtotime("+{$days} days", $baseTs));
                        $pdo->prepare("UPDATE users SET package_expires_at = ?, account_status = 'active' WHERE id = ?")
                            ->execute([$newExp, $userId]);
                        $writeAuditOrFail($pdo, $adminId, $userId, 'customer_control_extend', "Extended expiry {$currStr} -> {$newExp} (+{$days}d)" . ($reason !== '' ? " | Reason: {$reason}" : ''));
                        $pdo->commit();
                        $message = "Subscription extended by {$days} day(s) until {$newExp}.";
                    } catch (Throwable $e) {
                        if ($pdo->inTransaction()) $pdo->rollBack();
                        $error = 'Could not extend expiry (transaction rolled back): ' . $e->getMessage();
                    }
                }
            }
        } elseif ($action === 'update_package_speed') {
            if (!$canWriteBilling) {
                http_response_code(403);
                $error = 'Forbidden: your role cannot modify package or speed.';
            } else {
                $pkgId = filter_var($_POST['package_id'] ?? null, FILTER_VALIDATE_INT) ?: null;
                $speedMbps = (int)($_POST['package_speed_mbps'] ?? 0);
                if ($speedMbps < 1 || $speedMbps > 10000) {
                    $error = 'Speed (Mbps) must be between 1 and 10000.';
                } else {
                    try {
                        $pdo->beginTransaction();
                        $stBefore = $pdo->prepare("SELECT package_id, package_speed_mbps FROM users WHERE id = ? FOR UPDATE");
                        $stBefore->execute([$userId]);
                        $before = $stBefore->fetch(PDO::FETCH_ASSOC);
                        if (!$before) {
                            throw new RuntimeException('Subscriber not found.');
                        }
                        $pdo->prepare("UPDATE users SET package_id = ?, package_speed_mbps = ? WHERE id = ?")
                            ->execute([$pkgId, $speedMbps, $userId]);
                        $writeAuditOrFail($pdo, $adminId, $userId, 'customer_control_package', "pkg {$before['package_id']}->" . ($pkgId ?? 'null') . ", speed {$before['package_speed_mbps']}->{$speedMbps}Mbps");
                        $pdo->commit();
                        $message = "Subscriber speed/package updated to {$speedMbps} Mbps.";
                    } catch (Throwable $e) {
                        if ($pdo->inTransaction()) $pdo->rollBack();
                        $error = 'Package update rolled back: ' . $e->getMessage();
                    }
                }
            }
        } elseif ($action === 'unlock_account') {
            if (!$canTicketOps) {
                http_response_code(403);
                $error = 'Forbidden: insufficient role permissions.';
            } else {
                try {
                    $pdo->beginTransaction();
                    $pdo->prepare("UPDATE users SET failed_login_attempts = 0, locked_until = NULL WHERE id = ?")->execute([$userId]);
                    $writeAuditOrFail($pdo, $adminId, $userId, 'customer_control_unlock', 'Cleared failed login attempts and lockout');
                    $pdo->commit();
                    $message = 'Customer login lockout cleared.';
                } catch (Throwable $e) {
                    if ($pdo->inTransaction()) $pdo->rollBack();
                    $error = 'Unlock failed (rolled back): ' . $e->getMessage();
                }
            }
        } elseif ($action === 'reset_password') {
            if (!$canResetPassword) {
                http_response_code(403);
                $error = 'Forbidden: only admin or superadmin can reset customer passwords.';
            } else {
                $newPass = (string)($_POST['new_password'] ?? '');
                $pwErrs = validate_password_strength($newPass);
                if (!empty($pwErrs)) {
                    $error = $pwErrs[0];
                } else {
                    try {
                        $hash = mknet_password_hash($newPass);
                        $pdo->beginTransaction();
                        $pdo->prepare("UPDATE users SET password = ?, password_hash = ?, failed_login_attempts = 0, locked_until = NULL WHERE id = ?")
                            ->execute([$hash, $hash, $userId]);
                        $writeAuditOrFail($pdo, $adminId, $userId, 'customer_control_password_reset', 'Admin reset customer password & invalidated prior auth_hash_sig sessions');
                        $pdo->commit();
                        $message = 'Customer password reset successfully. Active customer sessions will be invalidated on next request.';
                    } catch (Throwable $e) {
                        if ($pdo->inTransaction()) $pdo->rollBack();
                        $error = 'Password reset failed (rolled back): ' . $e->getMessage();
                    }
                }
            }
        } elseif ($action === 'resolve_ticket') {
            if (!$canTicketOps) {
                http_response_code(403);
                $error = 'Forbidden: insufficient role permissions.';
            } else {
                $ticketId = filter_var($_POST['ticket_id'] ?? null, FILTER_VALIDATE_INT);
                $replyNote = trim((string)($_POST['admin_reply'] ?? ''));
                $newTixStatus = trim((string)($_POST['ticket_status'] ?? 'resolved'));
                if (!$ticketId || !in_array($newTixStatus, ['in_progress', 'resolved', 'closed'], true)) {
                    $error = 'Invalid ticket update request.';
                } else {
                    try {
                        $pdo->beginTransaction();
                        $ownChk = $pdo->prepare("SELECT id FROM tickets WHERE id = ? AND user_id = ? FOR UPDATE");
                        $ownChk->execute([$ticketId, $userId]);
                        if (!$ownChk->fetch()) {
                            throw new RuntimeException('Ticket not found for this customer.');
                        }
                        if ($replyNote !== '') {
                            $pdo->prepare("INSERT INTO ticket_replies (ticket_id, user_id, is_admin, message, created_at) VALUES (?, ?, 1, ?, NOW())")
                                ->execute([$ticketId, $userId, $replyNote]);
                        }
                        $pdo->prepare("UPDATE tickets SET status = ? WHERE id = ? AND user_id = ?")->execute([$newTixStatus, $ticketId, $userId]);
                        $writeAuditOrFail($pdo, $adminId, $userId, 'customer_control_ticket', "Ticket #{$ticketId} set to {$newTixStatus}");
                        $pdo->commit();
                        $message = "Ticket #{$ticketId} updated to {$newTixStatus}.";
                    } catch (Throwable $e) {
                        if ($pdo->inTransaction()) $pdo->rollBack();
                        $error = 'Ticket update rolled back: ' . $e->getMessage();
                    }
                }
            }
        } elseif ($action === 'enqueue_mikrotik') {
            if (!$canMikrotikOps) {
                http_response_code(403);
                $error = 'Forbidden: your role cannot enqueue MikroTik network operations.';
            } else {
                $mkAction = trim((string)($_POST['mikrotik_action'] ?? 'sync_usage'));
                $uRow = $pdo->prepare("SELECT customer_id, username, package_speed_mbps FROM users WHERE id = ? LIMIT 1");
                $uRow->execute([$userId]);
                $uInfo = $uRow->fetch(PDO::FETCH_ASSOC);
                if ($uInfo) {
                    try {
                        $mkUsername = trim((string)($uInfo['customer_id'] ?: $uInfo['username'] ?: ('MK-' . $userId)));
                        $mk = new MikrotikProvisioningService($pdo);
                        $res = $mk->enqueueAction(
                            $mkUsername,
                            $userId,
                            $mkAction,
                            ['username' => $mkUsername, 'speed_mbps' => (int)($uInfo['package_speed_mbps'] ?? 20), 'triggered_by_admin' => $adminId],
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
}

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
$ponLink = null;
$hotspotRow = null;
$queryWarnings = [];

if ($userId) {
    $st = $pdo->prepare("SELECT u.*, p.name AS pkg_name, p.price_bdt AS pkg_price FROM users u LEFT JOIN packages p ON u.package_id = p.id WHERE u.id = ? LIMIT 1");
    $st->execute([$userId]);
    $customer = $st->fetch(PDO::FETCH_ASSOC) ?: null;

    if ($customer) {
        try { $packages = $pdo->query("SELECT id, name, speed_mbps, price_bdt FROM packages ORDER BY price_bdt ASC")->fetchAll(PDO::FETCH_ASSOC) ?: []; } catch (Throwable $e) { $queryWarnings[] = 'packages'; }
        try {
            $s = $pdo->prepare("SELECT id, amount, status, payment_method, created_at FROM invoices WHERE user_id = ? ORDER BY id DESC LIMIT 10");
            $s->execute([$userId]);
            $invoices = $s->fetchAll(PDO::FETCH_ASSOC) ?: [];
        } catch (Throwable $e) { $queryWarnings[] = 'invoices'; }
        try {
            $s = $pdo->prepare("SELECT id, subject, status, priority, created_at FROM tickets WHERE user_id = ? ORDER BY id DESC LIMIT 10");
            $s->execute([$userId]);
            $tickets = $s->fetchAll(PDO::FETCH_ASSOC) ?: [];
        } catch (Throwable $e) { $queryWarnings[] = 'tickets'; }
        try {
            $s = $pdo->prepare("SELECT id, equipment_type, brand_model, serial_number, mac_address, status FROM equipment_inventory WHERE assigned_user_id = ? ORDER BY id DESC");
            $s->execute([$userId]);
            $equipment = $s->fetchAll(PDO::FETCH_ASSOC) ?: [];
        } catch (Throwable $e) { $queryWarnings[] = 'equipment_inventory'; }
        try {
            $s = $pdo->prepare("SELECT `date`, download_gb, upload_gb, min_speed_mbps, max_speed_mbps FROM usage_history WHERE user_id = ? ORDER BY `date` DESC LIMIT 7");
            $s->execute([$userId]);
            $usageRows = $s->fetchAll(PDO::FETCH_ASSOC) ?: [];
        } catch (Throwable $e) { $queryWarnings[] = 'usage_history'; }
        try {
            $s = $pdo->prepare("SELECT id, service_type, action, status, attempts, last_error, created_at FROM provisioning_queue WHERE user_id = ? ORDER BY id DESC LIMIT 8");
            $s->execute([$userId]);
            $mkQueue = $s->fetchAll(PDO::FETCH_ASSOC) ?: [];
        } catch (Throwable $e) { $queryWarnings[] = 'provisioning_queue'; }
        try {
            $s = $pdo->prepare("SELECT l.pon_port, l.rx_power_dbm, l.link_status, l.updated_at, o.name AS olt_name FROM olt_pon_links l LEFT JOIN olt_devices o ON l.olt_id = o.id WHERE l.user_id = ? ORDER BY l.id DESC LIMIT 1");
            $s->execute([$userId]);
            $ponLink = $s->fetch(PDO::FETCH_ASSOC) ?: null;
        } catch (Throwable $e) {}
        try {
            $s = $pdo->prepare("SELECT hotspot_username, hotspot_profile, status FROM hotspot_users WHERE user_id = ? LIMIT 1");
            $s->execute([$userId]);
            $hotspotRow = $s->fetch(PDO::FETCH_ASSOC) ?: null;
        } catch (Throwable $e) {}
    }
}

include __DIR__ . '/header.php';
?>
<div class="main">
  <div style="display:flex;flex-wrap:wrap;justify-content:space-between;align-items:center;gap:12px;margin-bottom:18px;">
    <div>
      <h2 style="margin:0;">🎛️ 360° Customer Dashboard Control & Issue Solver</h2>
      <p style="margin:4px 0 0;color:#94a3b8;font-size:0.9rem;">Role: <strong><?= h(strtoupper($adminRole)) ?></strong> · Atomic audited actions on canonical schema.</p>
    </div>
    <div style="display:flex;gap:8px;flex-wrap:wrap;">
      <a href="manage_users.php" class="btn small">All Customers</a>
      <a href="ai_assistant.php" class="btn small" style="background:rgba(236,72,153,0.16);color:#f472b6;border:1px solid rgba(236,72,153,0.35);">AI Copilot</a>
    </div>
  </div>

  <?php if ($message !== ''): ?><div class="card" style="border-color:rgba(16,185,129,0.45);background:rgba(16,185,129,0.12);color:#6ee7b7;margin-bottom:16px;"><?= h($message) ?></div><?php endif; ?>
  <?php if ($error !== ''): ?><div class="card" style="border-color:rgba(239,68,68,0.45);background:rgba(239,68,68,0.12);color:#fca5a5;margin-bottom:16px;"><?= h($error) ?></div><?php endif; ?>
  <?php if (!empty($queryWarnings)): ?><div class="card" style="border-color:rgba(245,158,11,0.45);background:rgba(245,158,11,0.12);color:#fde68a;margin-bottom:16px;">Some tables were unavailable: <?= h(implode(', ', $queryWarnings)) ?></div><?php endif; ?>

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
    <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(220px,1fr));gap:14px;margin-bottom:18px;">
      <div class="card" style="margin:0;">
        <div style="color:#94a3b8;font-size:0.78rem;text-transform:uppercase;">Subscriber & PPPoE</div>
        <div style="font-size:1.15rem;font-weight:800;margin:4px 0;"><?= h($custName) ?></div>
        <div style="font-size:0.84rem;color:#38bdf8;">PPPoE: <?= h((string)($customer['customer_id'] ?: $customer['username'] ?: '#MK-' . $customer['id'])) ?> · <?= h((string)$customer['email']) ?></div>
        <div style="font-size:0.78rem;color:#94a3b8;margin-top:2px;">Hotspot DB: <?= $hotspotRow ? h((string)$hotspotRow['hotspot_username'] . ' (' . $hotspotRow['status'] . ')') : 'Not created' ?></div>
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

    <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(290px,1fr));gap:14px;margin-bottom:18px;">
      <?php if ($canWriteBilling): ?>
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
          <input type="text" name="reason" placeholder="Reason (audit)" style="flex:1;min-width:110px;">
          <button type="submit">+ Extend Days</button>
        </form>
      </div>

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
      <?php endif; ?>

      <div class="card" style="margin:0;">
        <h4 style="margin-top:0;">🔐 Login Recovery & MikroTik Queue</h4>
        <form method="post" style="margin-bottom:10px;">
          <?= csrf_field() ?>
          <input type="hidden" name="user_id" value="<?= (int)$customer['id'] ?>">
          <input type="hidden" name="action" value="unlock_account">
          <button type="submit" class="btn small">Clear Login Lockout</button>
        </form>
        <?php if ($canResetPassword): ?>
        <form method="post" style="display:flex;gap:8px;flex-wrap:wrap;margin-bottom:12px;">
          <?= csrf_field() ?>
          <input type="hidden" name="user_id" value="<?= (int)$customer['id'] ?>">
          <input type="hidden" name="action" value="reset_password">
          <input type="password" name="new_password" minlength="15" maxlength="128" placeholder="New password (min 15 chars)" style="flex:1;">
          <button type="submit">Reset Password</button>
        </form>
        <?php endif; ?>
        <?php if ($canMikrotikOps): ?>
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
        <?php endif; ?>
      </div>
    </div>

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

    <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(320px,1fr));gap:14px;">
      <div class="card" style="margin:0;">
        <h4 style="margin-top:0;">💳 Recent Invoices</h4>
        <table>
          <tr><th>#</th><th>Amount</th><th>Status</th><th>Date</th></tr>
          <?php if (empty($invoices)): ?><tr><td colspan="4">No invoices.</td></tr><?php endif; ?>
          <?php foreach ($invoices as $inv): ?>
            <tr>
              <td>#<?= (int)$inv['id'] ?></td>
              <td>BDT <?= number_format((float)$inv['amount'], 0) ?></td>
              <td><?= h((string)$inv['status']) ?></td>
              <td><?= h((string)$inv['created_at']) ?></td>
            </tr>
          <?php endforeach; ?>
        </table>
      </div>

      <div class="card" style="margin:0;">
        <h4 style="margin-top:0;">📡 Assigned ONU / Router, Optical & Usage</h4>
        <p style="font-size:0.86rem;color:#cbd5e1;margin-top:0;">
          <?php if (empty($equipment)): ?>
            No ONU/Router assigned. <a href="manage_equipment.php" style="color:#38bdf8;">Assign from Inventory →</a>
          <?php else: ?>
            <?php foreach ($equipment as $eq): ?>
              <strong><?= h(strtoupper((string)$eq['equipment_type'])) ?>:</strong> <?= h((string)$eq['brand_model']) ?> (S/N: <?= h((string)$eq['serial_number']) ?> · MAC: <?= h((string)($eq['mac_address'] ?: 'N/A')) ?> · <?= h((string)$eq['status']) ?>)<br>
            <?php endforeach; ?>
          <?php endif; ?>
          <?php if ($ponLink): ?>
            <strong>OLT/PON (Manual Entry):</strong> <?= h((string)($ponLink['olt_name'] ?: 'OLT')) ?> / <?= h((string)$ponLink['pon_port']) ?> · RX: <?= $ponLink['rx_power_dbm'] !== null ? h((string)$ponLink['rx_power_dbm']) . ' dBm' : 'N/A' ?> (<?= h((string)$ponLink['link_status']) ?>)
          <?php endif; ?>
        </p>
        <table>
          <tr><th>Date</th><th>Down (GB)</th><th>Up (GB)</th></tr>
          <?php if (empty($usageRows)): ?><tr><td colspan="3">No usage collector records.</td></tr><?php endif; ?>
          <?php foreach ($usageRows as $ur): ?>
            <tr><td><?= h((string)$ur['date']) ?></td><td><?= number_format((float)$ur['download_gb'], 2) ?></td><td><?= number_format((float)$ur['upload_gb'], 2) ?></td></tr>
          <?php endforeach; ?>
        </table>
      </div>
    </div>
  <?php endif; ?>
</div>
<?php include __DIR__ . '/footer.php'; ?>
