<?php
declare(strict_types=1);

require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../includes/lib/AdminAuth.php';
require_once __DIR__ . '/../includes/lib/MikrotikProvisioningService.php';
require_once __DIR__ . '/../includes/lib/OltAdapter.php';

$currentAdmin = AdminAuth::requireAdmin($pdo);
$adminId = (int)($currentAdmin['id'] ?? $_SESSION['admin_id'] ?? 0);

$message = '';
$error = '';

$mkSvc = new MikrotikProvisioningService($pdo);
$mkProbe = $mkSvc->probeStatus();
$mkModeLabel = match ($mkProbe['state'] ?? 'not_configured') {
    'reachable_ok' => 'Live RouterOS Connected (' . ($mkProbe['board_name'] ?? 'RouterOS') . ')',
    'mock_mode' => 'Mock / CI Simulation Mode',
    'unreachable_or_failed' => 'Configured but Unreachable: ' . ($mkProbe['detail'] ?? 'Connection failed'),
    default => 'Not Configured (Queue-Only / BLOCKED_EXTERNAL)',
};
$oltAdapter = new \MkNet\Network\UnconfiguredOltAdapter();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_verify()) {
        $error = 'Security check failed (CSRF).';
    } else {
        $action = trim((string)($_POST['action'] ?? ''));

        if ($action === 'add_olt') {
            $name = trim((string)($_POST['name'] ?? ''));
            $model = trim((string)($_POST['vendor_model'] ?? 'BDCOM/VSOL EPON/GPON'));
            $ip = trim((string)($_POST['mgmt_ip'] ?? ''));
            $pop = trim((string)($_POST['pop_location'] ?? ''));
            $ports = max(1, min(64, (int)($_POST['pon_ports'] ?? 8)));
            $status = in_array($_POST['status'] ?? 'online', ['online', 'degraded', 'offline'], true) ? (string)$_POST['status'] : 'online';
            if ($name === '') {
                $error = 'OLT name is required.';
            } else {
                try {
                    $pdo->prepare("INSERT INTO olt_devices (name, vendor_model, mgmt_ip, pop_location, pon_ports, status) VALUES (?, ?, ?, ?, ?, ?)")
                        ->execute([$name, $model, $ip, $pop, $ports, $status]);
                    $message = "OLT '{$name}' added to topology.";
                } catch (Throwable $e) {
                    $error = 'Could not add OLT: ' . $e->getMessage();
                }
            }
        } elseif ($action === 'add_pon_link') {
            $oltId = filter_var($_POST['olt_id'] ?? null, FILTER_VALIDATE_INT);
            $ponPort = trim((string)($_POST['pon_port'] ?? 'PON-1'));
            $popArea = trim((string)($_POST['pop_area'] ?? ''));
            $userId = filter_var($_POST['user_id'] ?? null, FILTER_VALIDATE_INT) ?: null;
            $rxPower = $_POST['rx_power_dbm'] !== '' ? (float)$_POST['rx_power_dbm'] : null;
            $linkStatus = in_array($_POST['link_status'] ?? 'online', ['online', 'los', 'degraded', 'offline'], true) ? (string)$_POST['link_status'] : 'online';

            if (!$oltId || $ponPort === '') {
                $error = 'Select an OLT and specify a PON port.';
            } else {
                try {
                    $pdo->prepare("INSERT INTO olt_pon_links (olt_id, pon_port, pop_area, user_id, rx_power_dbm, link_status) VALUES (?, ?, ?, ?, ?, ?)")
                        ->execute([$oltId, $ponPort, $popArea, $userId, $rxPower, $linkStatus]);
                    $message = "PON link {$ponPort} recorded.";
                } catch (Throwable $e) {
                    $error = 'Could not add PON link: ' . $e->getMessage();
                }
            }
        } elseif ($action === 'update_pon_status') {
            $linkId = filter_var($_POST['link_id'] ?? null, FILTER_VALIDATE_INT);
            $newStatus = trim((string)($_POST['link_status'] ?? 'online'));
            if ($linkId && in_array($newStatus, ['online', 'los', 'degraded', 'offline'], true)) {
                $pdo->prepare("UPDATE olt_pon_links SET link_status = ? WHERE id = ?")->execute([$newStatus, $linkId]);
                $message = "PON link #{$linkId} status updated to {$newStatus}.";
            }
        } elseif ($action === 'retry_mk_queue') {
            $qId = filter_var($_POST['queue_id'] ?? null, FILTER_VALIDATE_INT);
            if ($qId) {
                $pdo->prepare("UPDATE provisioning_queue SET status = 'pending', updated_at = NOW() WHERE id = ? AND status IN ('failed', 'processing')")->execute([$qId]);
                $message = "MikroTik queue item #{$qId} scheduled for retry.";
            }
        }
    }
}

$olts = [];
$ponLinks = [];
$mkQueue = [];
$usersList = [];

try { $olts = $pdo->query("SELECT * FROM olt_devices ORDER BY id ASC")->fetchAll(PDO::FETCH_ASSOC) ?: []; } catch (Throwable $e) {}
try {
    $ponLinks = $pdo->query("SELECT l.*, o.name AS olt_name, u.customer_id, u.full_name, u.name AS u_name FROM olt_pon_links l LEFT JOIN olt_devices o ON l.olt_id = o.id LEFT JOIN users u ON l.user_id = u.id ORDER BY l.id DESC LIMIT 60")->fetchAll(PDO::FETCH_ASSOC) ?: [];
} catch (Throwable $e) {}
try {
    $mkQueue = $pdo->query("SELECT q.*, u.email FROM provisioning_queue q LEFT JOIN users u ON q.user_id = u.id ORDER BY q.id DESC LIMIT 25")->fetchAll(PDO::FETCH_ASSOC) ?: [];
} catch (Throwable $e) {}
try {
    $usersList = $pdo->query("SELECT id, customer_id, full_name, name, email FROM users ORDER BY id DESC LIMIT 100")->fetchAll(PDO::FETCH_ASSOC) ?: [];
} catch (Throwable $e) {}

include __DIR__ . '/header.php';
?>
<div class="main">
  <div style="display:flex;flex-wrap:wrap;justify-content:space-between;align-items:center;gap:12px;margin-bottom:18px;">
    <div>
      <h2 style="margin:0;">🌐 OLT Topology & Realtime MikroTik Monitor</h2>
      <p style="margin:4px 0 0;color:#94a3b8;font-size:0.9rem;">
        Driver Mode: <strong style="color:#38bdf8;"><?= h($mkModeLabel) ?></strong>
      </p>
    </div>
    <div style="display:flex;gap:8px;">
      <a href="ai_assistant.php" class="btn small">AI Copilot</a>
      <a href="manage_equipment.php" class="btn small">ONU Inventory</a>
    </div>
  </div>

  <?php if ($message !== ''): ?>
    <div class="card" style="border-color:rgba(16,185,129,0.45);background:rgba(16,185,129,0.12);color:#6ee7b7;margin-bottom:16px;"><?= h($message) ?></div>
  <?php endif; ?>
  <?php if ($error !== ''): ?>
    <div class="card" style="border-color:rgba(239,68,68,0.45);background:rgba(239,68,68,0.12);color:#fca5a5;margin-bottom:16px;"><?= h($error) ?></div>
  <?php endif; ?>

  <!-- Manual Topology Inventory Diagram (Distinct from Live OLT Poller) -->
  <div class="card" style="margin-bottom:18px;">
    <h3 style="margin-top:0;">🗺️ Manual Network Topology Inventory (Operator-Entered)</h3>
    <p style="margin:0 0 12px;color:#fbbf24;font-size:0.84rem;">
      Note: OLT &amp; PON optical values below are manual inventory entries until a live vendor OLT SNMP/API adapter is connected (No live device connection).
    </p>
    <div style="padding:18px;border-radius:12px;background:rgba(15,23,42,0.85);border:1px solid rgba(148,163,184,0.2);overflow-x:auto;">
      <div style="display:flex;flex-direction:column;align-items:center;gap:18px;min-width:560px;">
        <div style="padding:10px 20px;border-radius:10px;background:rgba(56,189,248,0.16);border:2px solid #38bdf8;font-weight:800;text-align:center;">
          Core MikroTik CCR / BRAS<br>
          <span style="font-size:0.78rem;font-weight:500;color:#cbd5e1;"><?= h($mkModeLabel) ?></span>
        </div>

        <?php if (empty($olts)): ?>
          <div style="color:#94a3b8;font-size:0.9rem;">No OLT devices registered yet. Add an OLT below to populate the live PON topology tree.</div>
        <?php else: ?>
          <div style="display:flex;flex-wrap:wrap;justify-content:center;gap:18px;width:100%;">
            <?php foreach ($olts as $olt): ?>
              <?php
                $oltColor = $olt['status'] === 'online' ? '#34d399' : ($olt['status'] === 'degraded' ? '#fbbf24' : '#f87171');
                $childLinks = array_filter($ponLinks, static fn(array $l): bool => (int)$l['olt_id'] === (int)$olt['id']);
              ?>
              <div style="min-width:240px;max-width:340px;flex:1;padding:12px;border-radius:10px;background:rgba(30,41,59,0.8);border:1px solid <?= $oltColor ?>;">
                <div style="font-weight:800;color:<?= $oltColor ?>;">📡 <?= h((string)$olt['name']) ?> (<?= h(strtoupper((string)$olt['status'])) ?>)</div>
                <div style="font-size:0.8rem;color:#94a3b8;margin-bottom:8px;">
                  <?= h((string)$olt['vendor_model']) ?> · IP: <?= h((string)($olt['mgmt_ip'] ?: 'N/A')) ?> · <?= (int)$olt['pon_ports'] ?> PON
                </div>
                <?php if (empty($childLinks)): ?>
                  <div style="font-size:0.78rem;color:#64748b;">No PON links mapped yet.</div>
                <?php else: ?>
                  <div style="display:grid;gap:6px;">
                    <?php foreach (array_slice($childLinks, 0, 8) as $cl): ?>
                      <?php $lc = $cl['link_status'] === 'online' ? '#34d399' : ($cl['link_status'] === 'degraded' ? '#fbbf24' : '#f87171'); ?>
                      <div style="padding:6px 8px;border-radius:6px;background:rgba(15,23,42,0.75);border-left:3px solid <?= $lc ?>;font-size:0.8rem;">
                        <strong><?= h((string)$cl['pon_port']) ?></strong> → <?= h((string)($cl['full_name'] ?: $cl['u_name'] ?: $cl['pop_area'] ?: 'Unassigned')) ?>
                        <span style="float:right;color:<?= $lc ?>;"><?= h(strtoupper((string)$cl['link_status'])) ?><?= $cl['rx_power_dbm'] !== null ? ' (' . h((string)$cl['rx_power_dbm']) . ' dBm)' : '' ?></span>
                      </div>
                    <?php endforeach; ?>
                  </div>
                <?php endif; ?>
              </div>
            <?php endforeach; ?>
          </div>
        <?php endif; ?>
      </div>
    </div>
  </div>

  <!-- Add OLT & Bind PON Link -->
  <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(300px,1fr));gap:14px;margin-bottom:18px;">
    <div class="card" style="margin:0;">
      <h4 style="margin-top:0;">➕ Register OLT Device</h4>
      <form method="post" style="display:grid;gap:8px;">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="add_olt">
        <input type="text" name="name" placeholder="OLT Name (e.g. OLT-Mirpur-01)" required>
        <input type="text" name="vendor_model" placeholder="Vendor/Model (e.g. VSOL V1600G)" value="VSOL GPON">
        <input type="text" name="mgmt_ip" placeholder="Management IP (e.g. 10.10.10.2)">
        <input type="text" name="pop_location" placeholder="POP Location">
        <input type="number" name="pon_ports" value="8" min="1" max="64" placeholder="PON Ports">
        <select name="status">
          <option value="online">Online</option>
          <option value="degraded">Degraded</option>
          <option value="offline">Offline</option>
        </select>
        <button type="submit">Add OLT Device</button>
      </form>
    </div>

    <div class="card" style="margin:0;">
      <h4 style="margin-top:0;">🔗 Map PON Port / Optical Signal</h4>
      <form method="post" style="display:grid;gap:8px;">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="add_pon_link">
        <select name="olt_id" required>
          <option value="">-- Select OLT --</option>
          <?php foreach ($olts as $o): ?>
            <option value="<?= (int)$o['id'] ?>"><?= h((string)$o['name']) ?></option>
          <?php endforeach; ?>
        </select>
        <input type="text" name="pon_port" placeholder="PON Port (e.g. GPON-0/1:12)" required>
        <input type="text" name="pop_area" placeholder="POP / Sub-Area">
        <select name="user_id">
          <option value="">-- Optional Subscriber --</option>
          <?php foreach ($usersList as $ul): ?>
            <option value="<?= (int)$ul['id'] ?>"><?= h((string)($ul['customer_id'] ?: '#MK-' . $ul['id'])) ?> · <?= h((string)($ul['full_name'] ?: $ul['name'] ?: $ul['email'])) ?></option>
          <?php endforeach; ?>
        </select>
        <input type="number" step="0.01" name="rx_power_dbm" placeholder="ONU RX Power dBm (e.g. -19.50)">
        <select name="link_status">
          <option value="online">Online</option>
          <option value="los">LOS (Red Light)</option>
          <option value="degraded">Degraded Signal</option>
          <option value="offline">Offline</option>
        </select>
        <button type="submit">Save PON Link</button>
      </form>
    </div>
  </div>

  <!-- PON Links Table -->
  <div class="card" style="margin-bottom:18px;">
    <h3 style="margin-top:0;">📶 Registered PON Links & Optical Health</h3>
    <div style="overflow-x:auto;">
      <table>
        <tr><th>OLT</th><th>PON Port</th><th>Subscriber / POP</th><th>RX dBm</th><th>Status</th><th>Update</th></tr>
        <?php if (empty($ponLinks)): ?><tr><td colspan="6">No PON links mapped yet.</td></tr><?php endif; ?>
        <?php foreach ($ponLinks as $pl): ?>
          <tr>
            <td><?= h((string)$pl['olt_name']) ?></td>
            <td><?= h((string)$pl['pon_port']) ?></td>
            <td><?= h((string)($pl['full_name'] ?: $pl['u_name'] ?: $pl['pop_area'] ?: 'Unassigned')) ?></td>
            <td><?= $pl['rx_power_dbm'] !== null ? h((string)$pl['rx_power_dbm']) . ' dBm' : '—' ?></td>
            <td><?= h(strtoupper((string)$pl['link_status'])) ?></td>
            <td>
              <form method="post" style="display:flex;gap:6px;">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="update_pon_status">
                <input type="hidden" name="link_id" value="<?= (int)$pl['id'] ?>">
                <select name="link_status">
                  <?php foreach (['online', 'los', 'degraded', 'offline'] as $ls): ?>
                    <option value="<?= $ls ?>" <?= $pl['link_status'] === $ls ? 'selected' : '' ?>><?= strtoupper($ls) ?></option>
                  <?php endforeach; ?>
                </select>
                <button type="submit" class="btn small">Set</button>
              </form>
            </td>
          </tr>
        <?php endforeach; ?>
      </table>
    </div>
  </div>

  <!-- MikroTik Provisioning Queue Monitor -->
  <div class="card">
    <h3 style="margin-top:0;">⚙️ MikroTik RouterOS Provisioning Queue</h3>
    <div style="overflow-x:auto;">
      <table>
        <tr><th>ID</th><th>Customer</th><th>Action</th><th>Status</th><th>Attempts</th><th>Last Error</th><th>Retry</th></tr>
        <?php if (empty($mkQueue)): ?><tr><td colspan="7">Provisioning queue is empty.</td></tr><?php endif; ?>
        <?php foreach ($mkQueue as $mq): ?>
          <tr>
            <td>#<?= (int)$mq['id'] ?></td>
            <td><?= h((string)($mq['customer_id'] ?: $mq['email'] ?: 'N/A')) ?></td>
            <td><?= h((string)$mq['action']) ?></td>
            <td><?= h((string)$mq['status']) ?></td>
            <td><?= (int)$mq['attempts'] ?></td>
            <td style="font-size:0.82rem;color:#fca5a5;"><?= h((string)($mq['last_error'] ?: '—')) ?></td>
            <td>
              <?php if (in_array($mq['status'], ['failed', 'retrying'], true)): ?>
                <form method="post">
                  <?= csrf_field() ?>
                  <input type="hidden" name="action" value="retry_mk_queue">
                  <input type="hidden" name="queue_id" value="<?= (int)$mq['id'] ?>">
                  <button type="submit" class="btn small">Retry</button>
                </form>
              <?php else: ?>—<?php endif; ?>
            </td>
          </tr>
        <?php endforeach; ?>
      </table>
    </div>
  </div>
</div>
<?php include __DIR__ . '/footer.php'; ?>
