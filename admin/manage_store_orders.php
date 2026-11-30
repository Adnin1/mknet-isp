<?php
declare(strict_types=1);

require_once __DIR__ . '/../config.php';

if (session_status() === PHP_SESSION_NONE) session_start();
if (!isset($_SESSION['admin_id'])) {
    header("Location: login.php");
    exit;
}

$adminRole = strtolower((string)($_SESSION['admin_role'] ?? 'admin'));
if (!in_array($adminRole, ['superadmin', 'super_admin', 'admin', 'billing', 'technician'], true)) {
    http_response_code(403);
    die('Access Denied: You do not have permission to access Hardware Store Orders.');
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

        if ($action === 'fulfill_order') {
            $orderId = filter_input(INPUT_POST, 'order_id', FILTER_VALIDATE_INT);
            $newStatus = trim((string)($_POST['status'] ?? 'fulfilled'));
            $assignedSerial = trim((string)($_POST['assigned_serial'] ?? ''));

            if (!$orderId || !in_array($newStatus, ['processing', 'dispatched', 'delivered', 'fulfilled', 'cancelled'], true)) {
                $error = 'Invalid order ID or status.';
            } else {
                $pdo->beginTransaction();
                try {
                    // Update order status
                    $stmt = $pdo->prepare("UPDATE store_orders SET status = ? WHERE id = ?");
                    $stmt->execute([$newStatus, $orderId]);

                    // If serial assigned, update order items
                    if ($assignedSerial !== '') {
                        $pdo->prepare("UPDATE store_order_items SET assigned_serial = ? WHERE order_id = ? LIMIT 1")
                            ->execute([$assignedSerial, $orderId]);
                    }

                    // Notify customer
                    $oStmt = $pdo->prepare("SELECT user_id, order_number FROM store_orders WHERE id = ?");
                    $oStmt->execute([$orderId]);
                    $ord = $oStmt->fetch(PDO::FETCH_ASSOC);

                    if ($ord) {
                        $notifMsg = "Your hardware order #{$ord['order_number']} is now: " . ucfirst($newStatus);
                        if ($assignedSerial !== '') {
                            $notifMsg .= " (Device Serial: {$assignedSerial})";
                        }
                        Notifier::send($pdo, (int)$ord['user_id'], 'Hardware Order Update', $notifMsg, 'info');
                    }

                    // Audit log
                    $pdo->prepare("INSERT INTO admin_audit_logs (admin_id, action, target_type, target_id, details, ip_address, created_at) VALUES (?, 'fulfill_store_order', 'store_orders', ?, ?, ?, NOW())")
                        ->execute([$adminId, (string)$orderId, "Updated status to {$newStatus}" . ($assignedSerial ? " serial: {$assignedSerial}" : ""), $_SERVER['REMOTE_ADDR'] ?? '127.0.0.1']);

                    $pdo->commit();
                    $message = "Store order #{$orderId} successfully updated to {$newStatus}!";
                } catch (Throwable $e) {
                    $pdo->rollBack();
                    $error = "Error updating order: " . $e->getMessage();
                }
            }
        }
    }
}

// Fetch store orders with items and user details (portable across MariaDB & SQLite)
$orders = [];
try {
    $stmt = $pdo->query(
        "SELECT so.*,
                u.customer_id, u.name AS user_name, u.phone AS user_phone, u.email AS user_email,
                i.amount AS invoice_amount, i.status AS invoice_status
         FROM store_orders so
         JOIN users u ON so.user_id = u.id
         LEFT JOIN invoices i ON so.invoice_id = i.id
         ORDER BY so.id DESC LIMIT 100"
    );
    $orders = $stmt->fetchAll(PDO::FETCH_ASSOC);
    if ($orders) {
        $itemStmt = $pdo->prepare(
            "SELECT soi.quantity, soi.unit_price, soi.assigned_serial, p.name
             FROM store_order_items soi
             JOIN products p ON soi.product_id = p.id
             WHERE soi.order_id = ?"
        );
        foreach ($orders as &$ord) {
            $itemStmt->execute([(int)$ord['id']]);
            $oItems = $itemStmt->fetchAll(PDO::FETCH_ASSOC);
            $descParts = [];
            $serialParts = [];
            foreach ($oItems as $oi) {
                $descParts[] = $oi['name'] . ' (x' . $oi['quantity'] . ' @ ' . $oi['unit_price'] . ' BDT)';
                if (!empty($oi['assigned_serial'])) {
                    $serialParts[] = $oi['assigned_serial'];
                }
            }
            $ord['items_description'] = implode('; ', $descParts);
            $ord['current_serials'] = implode(', ', $serialParts);
        }
        unset($ord);
    }
} catch (Throwable $e) {
    $error = $error ?: ('Store orders table not initialized yet. Run System Updates -> Apply Migrations.');
}

$pageTitle = 'Hardware Store Orders & Fulfilment — MK Net Admin';
include __DIR__ . '/header.php';
?>

<div class="main">
    <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 24px;">
        <div>
            <h2 style="margin: 0;">Hardware Store Orders & Equipment Fulfilment</h2>
            <p style="color: #94a3b8; margin: 4px 0 0; font-size: 0.95rem;">
                Manage customer router, ONU, accessory orders, verify payment settlement, and assign hardware serials.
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

    <div class="card">
        <h3>Customer Hardware Orders (<?= count($orders) ?>)</h3>

        <?php if (empty($orders)): ?>
            <p style="color: #94a3b8;">No customer hardware orders placed yet.</p>
        <?php else: ?>
            <div style="overflow-x: auto;">
                <table style="width: 100%; border-collapse: collapse; font-size: 0.88rem;">
                    <thead>
                        <tr style="border-bottom: 1px solid rgba(255,255,255,0.1); text-align: left; color: #94a3b8;">
                            <th style="padding: 10px;">Order #</th>
                            <th style="padding: 10px;">Customer</th>
                            <th style="padding: 10px;">Items Ordered</th>
                            <th style="padding: 10px;">Delivery Address</th>
                            <th style="padding: 10px;">Total Amount</th>
                            <th style="padding: 10px;">Invoice & Status</th>
                            <th style="padding: 10px;">Assigned Serial</th>
                            <th style="padding: 10px;">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($orders as $o): ?>
                            <tr style="border-bottom: 1px solid rgba(255,255,255,0.05);">
                                <td style="padding: 10px; font-weight: 700; color: #fff;">
                                    <?= h($o['order_number']) ?>
                                    <div style="font-size: 0.75rem; color: #94a3b8; font-weight: normal;"><?= date('d M Y', strtotime($o['created_at'])) ?></div>
                                </td>
                                <td style="padding: 10px;">
                                    <div style="font-weight: 700; color: #38bdf8;"><?= h($o['customer_id'] ?? ('MK-' . $o['user_id'])) ?></div>
                                    <div style="color: #fff;"><?= h($o['user_name'] ?: 'Customer') ?></div>
                                    <div style="color: #94a3b8; font-size: 0.8rem;"><?= h($o['user_phone']) ?></div>
                                </td>
                                <td style="padding: 10px; max-width: 250px;">
                                    <div style="color: #cbd5e1;"><?= h($o['items_description'] ?: 'Hardware item') ?></div>
                                    <div style="color: #818cf8; font-size: 0.78rem;">Method: <?= h(ucwords(str_replace('_', ' ', $o['delivery_method']))) ?></div>
                                </td>
                                <td style="padding: 10px; max-width: 200px; color: #cbd5e1;">
                                    <?= h($o['delivery_address'] ?: 'On file with support') ?>
                                </td>
                                <td style="padding: 10px; font-weight: 700; color: #34d399;">
                                    <?= number_format((float)$o['total_amount'], 2) ?> BDT
                                </td>
                                <td style="padding: 10px;">
                                    <span class="badge <?= in_array($o['status'], ['paid', 'delivered', 'fulfilled']) ? 'badge-high' : 'badge-low' ?>">
                                        <?= h(strtoupper($o['status'])) ?>
                                    </span>
                                    <?php if ($o['invoice_id']): ?>
                                        <div style="font-size: 0.75rem; color: #94a3b8; margin-top: 2px;">
                                            Inv #<?= (int)$o['invoice_id'] ?> (<?= h($o['invoice_status'] ?? 'pending') ?>)
                                        </div>
                                    <?php endif; ?>
                                </td>
                                <td style="padding: 10px;">
                                    <?php if (!empty($o['current_serials'])): ?>
                                        <strong style="color: #34d399; font-size: 0.82rem;"><i class="fa-solid fa-barcode"></i> <?= h($o['current_serials']) ?></strong>
                                    <?php else: ?>
                                        <span style="color: #94a3b8; font-size: 0.8rem;">— Not assigned —</span>
                                    <?php endif; ?>
                                </td>
                                <td style="padding: 10px;">
                                    <details>
                                        <summary style="cursor: pointer; color: #818cf8; font-weight: 600; font-size: 0.82rem;">Fulfill / Serial</summary>
                                        <form method="post" style="margin-top: 8px; background: rgba(15,23,42,0.9); padding: 10px; border-radius: 8px; border: 1px solid rgba(255,255,255,0.1); min-width: 180px;">
                                            <?= csrf_field() ?>
                                            <input type="hidden" name="action" value="fulfill_order">
                                            <input type="hidden" name="order_id" value="<?= (int)$o['id'] ?>">
                                            <input type="text" name="assigned_serial" placeholder="Serial / MAC" value="<?= h($o['current_serials'] ?? '') ?>" style="width: 100%; margin-bottom: 6px; padding: 6px; font-size: 0.8rem;">
                                            <select name="status" style="width: 100%; margin-bottom: 6px; padding: 6px; font-size: 0.8rem; background: #0f172a; color: #fff;">
                                                <option value="processing" <?= $o['status'] === 'processing' ? 'selected' : '' ?>>Processing</option>
                                                <option value="dispatched" <?= $o['status'] === 'dispatched' ? 'selected' : '' ?>>Dispatched</option>
                                                <option value="delivered" <?= $o['status'] === 'delivered' ? 'selected' : '' ?>>Delivered</option>
                                                <option value="fulfilled" <?= $o['status'] === 'fulfilled' ? 'selected' : '' ?>>Fulfilled</option>
                                                <option value="cancelled" <?= $o['status'] === 'cancelled' ? 'selected' : '' ?>>Cancelled</option>
                                            </select>
                                            <button type="submit" style="width: 100%; font-size: 0.8rem; padding: 6px; background: #6366f1; color: #fff; border: none; border-radius: 4px; cursor: pointer;">Save Order</button>
                                        </form>
                                    </details>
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
