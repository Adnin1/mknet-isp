<?php
declare(strict_types=1);

require_once __DIR__ . '/../config.php';

if (session_status() === PHP_SESSION_NONE) session_start();
if (!isset($_SESSION['admin_id'])) {
    header("Location: login.php");
    exit;
}

$adminRole = strtolower((string)($_SESSION['admin_role'] ?? 'admin'));
if (!in_array($adminRole, ['superadmin', 'super_admin', 'admin', 'technician', 'support'], true)) {
    http_response_code(403);
    die('Access Denied: You do not have permission to access Equipment Inventory.');
}

$message = '';
$error = '';
$adminId = (int)$_SESSION['admin_id'];

// Handle POST actions with CSRF check
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_verify()) {
        $error = 'Security check failed - please refresh and try again.';
    } else {
        $action = trim((string)($_POST['action'] ?? ''));

        if ($action === 'add_equipment') {
            $type = trim((string)($_POST['equipment_type'] ?? 'onu'));
            $model = trim((string)($_POST['brand_model'] ?? ''));
            $serial = strtoupper(trim((string)($_POST['serial_number'] ?? '')));
            $mac = strtoupper(trim((string)($_POST['mac_address'] ?? '')));

            if (!in_array($type, ['onu', 'router'], true) || $model === '' || $serial === '') {
                $error = 'Please provide equipment type, model name, and a unique serial number.';
            } else {
                // Check duplicate serial
                $chk = $pdo->prepare("SELECT id FROM equipment_inventory WHERE serial_number = ? LIMIT 1");
                $chk->execute([$serial]);
                if ($chk->fetch()) {
                    $error = "An equipment unit with serial number {$serial} already exists in inventory.";
                } else {
                    $stmt = $pdo->prepare(
                        "INSERT INTO equipment_inventory (equipment_type, brand_model, serial_number, mac_address, status, created_at)
                         VALUES (?, ?, ?, ?, 'in_stock', NOW())"
                    );
                    $stmt->execute([$type, $model, $serial, $mac ?: null]);
                    $newId = (int)$pdo->lastInsertId();

                    // Audit log
                    try {
                        $pdo->prepare("INSERT INTO admin_audit_logs (admin_id, action, target_type, target_id, details, ip_address, created_at) VALUES (?, 'add_equipment', 'equipment_inventory', ?, ?, ?, NOW())")
                            ->execute([$adminId, (string)$newId, "Added {$type} {$model} S/N: {$serial}", $_SERVER['REMOTE_ADDR'] ?? '127.0.0.1']);
                    } catch (Throwable $t) {}

                    $message = "Equipment #{$serial} added to stock successfully.";
                }
            }
        } elseif ($action === 'assign_equipment') {
            $eqId = filter_input(INPUT_POST, 'equipment_id', FILTER_VALIDATE_INT);
            $userId = filter_input(INPUT_POST, 'user_id', FILTER_VALIDATE_INT);

            if (!$eqId || !$userId) {
                $error = 'Please select both an equipment item and a subscriber.';
            } else {
                $chkUser = $pdo->prepare("SELECT id, customer_id, name FROM users WHERE id = ? LIMIT 1");
                $chkUser->execute([$userId]);
                $user = $chkUser->fetch(PDO::FETCH_ASSOC);

                if (!$user) {
                    $error = 'Subscriber not found.';
                } else {
                    $stmt = $pdo->prepare(
                        "UPDATE equipment_inventory
                         SET status = 'assigned', assigned_user_id = ?, assigned_at = NOW()
                         WHERE id = ? AND status IN ('in_stock', 'returned')"
                    );
                    $stmt->execute([$userId, $eqId]);

                    if ($stmt->rowCount() > 0) {
                        try {
                            $pdo->prepare("INSERT INTO admin_audit_logs (admin_id, action, target_type, target_id, details, ip_address, created_at) VALUES (?, 'assign_equipment', 'equipment_inventory', ?, ?, ?, NOW())")
                                ->execute([$adminId, (string)$eqId, "Assigned equipment to customer #{$user['customer_id']}", $_SERVER['REMOTE_ADDR'] ?? '127.0.0.1']);
                        } catch (Throwable $t) {}

                        $message = "Equipment assigned to {$user['customer_id']} ({$user['name']}).";
                    } else {
                        $error = 'This equipment unit is not available in stock.';
                    }
                }
            }
        } elseif ($action === 'update_status') {
            $eqId = filter_input(INPUT_POST, 'equipment_id', FILTER_VALIDATE_INT);
            $newStatus = trim((string)($_POST['status'] ?? ''));
            if ($eqId && in_array($newStatus, ['in_stock', 'assigned', 'installed', 'damaged', 'returned'], true)) {
                $pdo->prepare("UPDATE equipment_inventory SET status = ? WHERE id = ?")->execute([$newStatus, $eqId]);
                $message = "Equipment status updated to {$newStatus}.";
            }
        }
    }
}

// Fetch inventory list safely
$items = [];
$users = [];
try {
    $stmt = $pdo->query(
        "SELECT ei.*, u.customer_id, u.name AS user_name, u.phone AS user_phone
         FROM equipment_inventory ei
         LEFT JOIN users u ON ei.assigned_user_id = u.id
         ORDER BY ei.id DESC LIMIT 100"
    );
    $items = $stmt->fetchAll(PDO::FETCH_ASSOC);
    $users = $pdo->query("SELECT id, customer_id, name, phone FROM users ORDER BY id DESC LIMIT 50")->fetchAll(PDO::FETCH_ASSOC);
} catch (Throwable $e) {
    $error = $error ?: ('Equipment table not initialized yet. Run System Updates -> Apply Migrations.');
}

$pageTitle = 'ONU & Router Equipment Inventory — MK Net Admin';
include __DIR__ . '/header.php';
?>

<div class="main">
    <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 24px;">
        <div>
            <h2 style="margin: 0;">ONU & Wi-Fi Router Inventory Control</h2>
            <p style="color: #94a3b8; margin: 4px 0 0; font-size: 0.95rem;">
                Manage free customer equipment stock, unique serial tracking, warranty, and subscriber assignments.
            </p>
        </div>
    </div>

    <?php if ($message): ?>
        <div style="background: rgba(16,185,129,0.15); border: 1px solid #10b981; color: #6ee7b7; padding: 12px 16px; border-radius: 8px; margin-bottom: 20px;">
            <?= h($message) ?>
        </div>
    <?php endif; ?>

    <?php if ($error): ?>
        <div style="background: rgba(239,68,68,0.15); border: 1px solid #ef4444; color: #fca5a5; padding: 12px 16px; border-radius: 8px; margin-bottom: 20px;">
            <?= h($error) ?>
        </div>
    <?php endif; ?>

    <!-- Add Equipment Card -->
    <div class="card" style="margin-bottom: 24px;">
        <h3>Add Equipment to Stock</h3>
        <form method="post" style="display: grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap: 12px; align-items: end;">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="add_equipment">
            <div>
                <label style="display:block; color:#94a3b8; font-size:0.8rem; margin-bottom:4px;">Type</label>
                <select name="equipment_type" required style="width: 100%; padding: 8px;">
                    <option value="onu">Optical Terminal (ONU)</option>
                    <option value="router">Dual-Band Wi-Fi Router</option>
                </select>
            </div>
            <div>
                <label style="display:block; color:#94a3b8; font-size:0.8rem; margin-bottom:4px;">Brand & Model</label>
                <input type="text" name="brand_model" placeholder="e.g. Huawei HG8145V5" required style="width: 100%; padding: 8px;">
            </div>
            <div>
                <label style="display:block; color:#94a3b8; font-size:0.8rem; margin-bottom:4px;">Serial Number (Unique)</label>
                <input type="text" name="serial_number" placeholder="e.g. 4857544321AB" required style="width: 100%; padding: 8px;">
            </div>
            <div>
                <label style="display:block; color:#94a3b8; font-size:0.8rem; margin-bottom:4px;">MAC Address (Optional)</label>
                <input type="text" name="mac_address" placeholder="e.g. AA:BB:CC:DD:EE:FF" style="width: 100%; padding: 8px;">
            </div>
            <div>
                <button type="submit" style="width: 100%; padding: 10px; background: #6366f1; color: #fff; border: none; border-radius: 6px; font-weight: 700; cursor: pointer;">
                    + Add to Inventory
                </button>
            </div>
        </form>
    </div>

    <!-- Inventory Table Card -->
    <div class="card">
        <h3>Equipment Inventory Units (<?= count($items) ?>)</h3>
        <?php if (empty($items)): ?>
            <p style="color: #94a3b8;">No equipment units in inventory yet. Add stock above.</p>
        <?php else: ?>
            <div style="overflow-x: auto;">
                <table style="width: 100%; border-collapse: collapse; font-size: 0.88rem;">
                    <thead>
                        <tr style="border-bottom: 1px solid rgba(255,255,255,0.1); text-align: left; color: #94a3b8;">
                            <th style="padding: 10px;">ID</th>
                            <th style="padding: 10px;">Type</th>
                            <th style="padding: 10px;">Brand & Model</th>
                            <th style="padding: 10px;">Serial / MAC</th>
                            <th style="padding: 10px;">Status</th>
                            <th style="padding: 10px;">Assigned Subscriber</th>
                            <th style="padding: 10px;">Quick Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($items as $it): ?>
                            <tr style="border-bottom: 1px solid rgba(255,255,255,0.05);">
                                <td style="padding: 10px; color: #94a3b8;">#<?= (int)$it['id'] ?></td>
                                <td style="padding: 10px;">
                                    <span style="font-weight: 700; color: <?= $it['equipment_type']==='onu' ? '#38bdf8' : '#a78bfa' ?>;">
                                        <?= strtoupper($it['equipment_type']) ?>
                                    </span>
                                </td>
                                <td style="padding: 10px; color: #fff; font-weight: 600;">
                                    <?= h($it['brand_model']) ?>
                                </td>
                                <td style="padding: 10px;">
                                    <div style="font-family: monospace; font-weight: 700; color: #34d399;"><?= h($it['serial_number']) ?></div>
                                    <div style="font-size: 0.75rem; color: #94a3b8; font-family: monospace;"><?= h($it['mac_address'] ?: '—') ?></div>
                                </td>
                                <td style="padding: 10px;">
                                    <span class="badge <?= in_array($it['status'], ['assigned', 'installed']) ? 'badge-high' : ($it['status']==='in_stock' ? 'badge-medium' : 'badge-low') ?>">
                                        <?= h(strtoupper(str_replace('_', ' ', $it['status']))) ?>
                                    </span>
                                </td>
                                <td style="padding: 10px;">
                                    <?php if ($it['assigned_user_id']): ?>
                                        <div style="color: #38bdf8; font-weight: 700;"><?= h($it['customer_id'] ?? ('MK-' . $it['assigned_user_id'])) ?></div>
                                        <div style="color: #fff;"><?= h($it['user_name'] ?: 'Customer') ?></div>
                                    <?php else: ?>
                                        <form method="post" style="display: flex; gap: 6px;">
                                            <?= csrf_field() ?>
                                            <input type="hidden" name="action" value="assign_equipment">
                                            <input type="hidden" name="equipment_id" value="<?= (int)$it['id'] ?>">
                                            <select name="user_id" required style="font-size: 0.78rem; padding: 4px;">
                                                <option value="">-- Assign Subscriber --</option>
                                                <?php foreach ($users as $u): ?>
                                                    <option value="<?= (int)$u['id'] ?>">
                                                        <?= h($u['customer_id'] ?? ('MK-' . $u['id'])) ?> — <?= h($u['name'] ?: $u['phone']) ?>
                                                    </option>
                                                <?php endforeach; ?>
                                            </select>
                                            <button type="submit" style="font-size: 0.75rem; padding: 4px 8px; background: #10b981; color: #fff; border: none; border-radius: 4px; cursor: pointer;">Assign</button>
                                        </form>
                                    <?php endif; ?>
                                </td>
                                <td style="padding: 10px;">
                                    <form method="post" style="display: inline;">
                                        <?= csrf_field() ?>
                                        <input type="hidden" name="action" value="update_status">
                                        <input type="hidden" name="equipment_id" value="<?= (int)$it['id'] ?>">
                                        <select name="status" onchange="this.form.submit()" style="font-size: 0.78rem; padding: 4px;">
                                            <option value="in_stock" <?= $it['status']==='in_stock'?'selected':'' ?>>In Stock</option>
                                            <option value="assigned" <?= $it['status']==='assigned'?'selected':'' ?>>Assigned</option>
                                            <option value="installed" <?= $it['status']==='installed'?'selected':'' ?>>Installed</option>
                                            <option value="damaged" <?= $it['status']==='damaged'?'selected':'' ?>>Damaged</option>
                                            <option value="returned" <?= $it['status']==='returned'?'selected':'' ?>>Returned</option>
                                        </select>
                                    </form>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </div>
</div>

<?php include __DIR__ . '/footer.php'; ?>
