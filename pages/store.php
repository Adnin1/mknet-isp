<?php
declare(strict_types=1);

require_once __DIR__ . '/../config.php';
if (session_status() === PHP_SESSION_NONE) session_start();

$message = '';
$messageType = '';
$userId = (int)($_SESSION['user_id'] ?? 0);

// Fetch user info if logged in
$user = null;
if ($userId > 0) {
    $uStmt = $pdo->prepare("SELECT * FROM users WHERE id = ?");
    $uStmt->execute([$userId]);
    $user = $uStmt->fetch(PDO::FETCH_ASSOC);
}

// Handle Order Placement with Strict Server-Side Price & Stock Verification
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['buy_product'])) {
    if (!csrf_verify()) {
        $message = "Security session expired. Please refresh the page and try again.";
        $messageType = "error";
    } elseif ($userId <= 0) {
        $message = "Please log in to your Self Care account to purchase hardware or digital add-ons.";
        $messageType = "error";
    } else {
        $productId = filter_input(INPUT_POST, 'product_id', FILTER_VALIDATE_INT);
        $deliveryMethod = trim((string)($_POST['delivery_method'] ?? 'home_delivery'));
        $deliveryAddress = trim((string)($_POST['delivery_address'] ?? ($user['installation_address'] ?? '')));

        if (!$productId || $productId <= 0) {
            $message = "Please select a valid product.";
            $messageType = "error";
        } else {
            // Fetch product directly from authoritative database (Zero Client Price Trust)
            $pStmt = $pdo->prepare("SELECT * FROM products WHERE id = ? AND is_active = 1 LIMIT 1");
            $pStmt->execute([$productId]);
            $product = $pStmt->fetch(PDO::FETCH_ASSOC);

            if (!$product) {
                $message = "The selected product is currently unavailable.";
                $messageType = "error";
            } elseif ((int)$product['stock_quantity'] <= 0) {
                $message = "Sorry, {$product['name']} is currently out of stock. Please check back later.";
                $messageType = "error";
            } else {
                $unitPrice = (float)$product['price_bdt'];
                $totalAmount = $unitPrice;
                $orderNumber = 'SO-ORD-' . date('Ymd') . '-' . strtoupper(substr(bin2hex(random_bytes(3)), 0, 6));

                $pdo->beginTransaction();
                try {
                    // 1. Create store order
                    $insOrder = $pdo->prepare(
                        "INSERT INTO store_orders (order_number, user_id, total_amount, delivery_address, delivery_method, status, created_at)
                         VALUES (?, ?, ?, ?, ?, 'pending_payment', NOW())"
                    );
                    $insOrder->execute([
                        $orderNumber,
                        $userId,
                        $totalAmount,
                        $deliveryAddress ?: ($user['installation_address'] ?? 'Customer Address on File'),
                        $deliveryMethod
                    ]);
                    $orderId = (int)$pdo->lastInsertId();

                    // 2. Create order item
                    $insItem = $pdo->prepare(
                        "INSERT INTO store_order_items (order_id, product_id, quantity, unit_price, total_price)
                         VALUES (?, ?, 1, ?, ?)"
                    );
                    $insItem->execute([$orderId, $productId, $unitPrice, $totalAmount]);

                    // 3. Create invoice for payment settlement
                    $meta = json_encode([
                        'type' => 'store_order',
                        'order_id' => $orderId,
                        'order_number' => $orderNumber,
                        'product_id' => $productId,
                        'product_name' => $product['name'],
                        'due_date' => date('Y-m-d', strtotime('+3 days'))
                    ]);
                    $insInv = $pdo->prepare(
                        "INSERT INTO invoices (user_id, amount, currency, status, meta, created_at)
                         VALUES (?, ?, 'BDT', 'pending', ?, NOW())"
                    );
                    $insInv->execute([$userId, $totalAmount, $meta]);
                    $invoiceId = (int)$pdo->lastInsertId();

                    // Link invoice to store order
                    $pdo->prepare("UPDATE store_orders SET invoice_id = ? WHERE id = ?")->execute([$invoiceId, $orderId]);

                    $pdo->commit();

                    header("Location: " . base_url("pages/payment_redirect.php?invoice_id={$invoiceId}"));
                    exit;
                } catch (Throwable $e) {
                    if ($pdo->inTransaction()) {
                        $pdo->rollBack();
                    }
                    $message = "An error occurred while creating your order. Please try again.";
                    $messageType = "error";
                }
            }
        }
    }
}

// Fetch all active products
$products = [];
try {
    $products = $pdo->query("SELECT * FROM products WHERE is_active = 1 ORDER BY FIELD(category, 'router', 'onu', 'addon', 'accessory'), price_bdt ASC")->fetchAll(PDO::FETCH_ASSOC);
} catch (Throwable $e) {}

// Fetch user's existing store orders if logged in
$myOrders = [];
if ($userId > 0) {
    try {
        $stmtOrd = $pdo->prepare(
            "SELECT so.*, soi.product_id, soi.assigned_serial, p.name AS product_name, p.category
             FROM store_orders so
             JOIN store_order_items soi ON so.id = soi.order_id
             JOIN products p ON soi.product_id = p.id
             WHERE so.user_id = ?
             ORDER BY so.id DESC LIMIT 10"
        );
        $stmtOrd->execute([$userId]);
        $myOrders = $stmtOrd->fetchAll(PDO::FETCH_ASSOC);
    } catch (Throwable $e) {}
}

$pageTitle = 'Hardware & Add-on Store — MK Net ISP';
$metaDescription = 'Official MK Net ISP hardware store: High-performance dual-band Wi-Fi 6 routers, optical fiber ONUs, dedicated static IPs, and gaming boosters.';
include __DIR__ . '/../includes/header.php';
?>

<div style="max-width: 1240px; margin: 40px auto; padding: 0 20px;">

    <!-- Store Hero Banner -->
    <div style="background: linear-gradient(135deg, #1e1b4b, #0f172a); border: 1px solid rgba(99,102,241,0.3); border-radius: 24px; padding: 36px; margin-bottom: 35px; color: #fff; box-shadow: 0 15px 40px rgba(0,0,0,0.5); text-align: center;">
        <span style="background: rgba(99,102,241,0.2); border: 1px solid rgba(129,140,248,0.4); color: #a5b4fc; font-weight: 800; font-size: 0.85rem; padding: 6px 18px; border-radius: 30px; text-transform: uppercase; letter-spacing: 1.5px; display: inline-block; margin-bottom: 12px;">
            🛒 MK Net Official Subscriber Store
        </span>
        <h1 style="font-size: clamp(1.8rem, 4vw, 2.6rem); font-weight: 900; color: #fff; margin: 0 0 10px;">Hardware, Routers & Digital Add-ons</h1>
        <p style="color: #94a3b8; font-size: 1.05rem; max-width: 650px; margin: 0 auto;">Official hardware tested and certified for MK Net gigabit fiber backbone, BDIX turbo routes, and seamless smart home coverage.</p>

        <?php if ($userId > 0): ?>
            <div style="margin-top: 18px;">
                <a href="#my-orders" style="background: rgba(255,255,255,0.08); border: 1px solid rgba(255,255,255,0.2); color: #e2e8f0; text-decoration: none; padding: 8px 18px; border-radius: 20px; font-size: 0.88rem; font-weight: 700; display: inline-flex; align-items: center; gap: 8px;">
                    <i class="fa-solid fa-box-open"></i> View My Orders (<?= count($myOrders) ?>)
                </a>
            </div>
        <?php endif; ?>
    </div>

    <?php if ($message): ?>
        <div style="padding: 16px 20px; border-radius: 14px; margin-bottom: 30px; background: <?= $messageType==='error'?'rgba(239,68,68,0.2)':'rgba(16,185,129,0.2)' ?>; border: 1px solid <?= $messageType==='error'?'#ef4444':'#10b981' ?>; color: #fff; display: flex; align-items: center; gap: 12px;">
            <i class="fa-solid <?= $messageType==='error'?'fa-triangle-exclamation':'fa-circle-check' ?>" style="font-size: 1.2rem;"></i>
            <?= h($message) ?>
        </div>
    <?php endif; ?>

    <!-- Product Catalog Grid -->
    <h2 style="color: #fff; font-size: 1.5rem; font-weight: 800; margin-bottom: 24px; display: flex; align-items: center; gap: 10px;">
        <i class="fa-solid fa-microchip" style="color: #6366f1;"></i> Available Devices & Services
    </h2>

    <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(320px, 1fr)); gap: 28px; margin-bottom: 50px;">
        <?php foreach ($products as $p): ?>
            <div style="background: rgba(30,41,59,0.75); backdrop-filter: blur(16px); border: 1px solid rgba(255,255,255,0.1); border-radius: 20px; padding: 28px; display: flex; flex-direction: column; justify-content: space-between; box-shadow: 0 10px 30px rgba(0,0,0,0.4);">
                <div>
                    <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 14px;">
                        <span style="background: rgba(99,102,241,0.2); color: #a5b4fc; font-size: 0.75rem; font-weight: 800; padding: 4px 10px; border-radius: 20px; text-transform: uppercase;">
                            <?= h($p['category']) ?>
                        </span>
                        <span style="color: <?= (int)$p['stock_quantity'] > 0 ? '#34d399' : '#ef4444' ?>; font-size: 0.8rem; font-weight: 700;">
                            <?= (int)$p['stock_quantity'] > 0 ? '● In Stock (' . (int)$p['stock_quantity'] . ')' : '● Out of Stock' ?>
                        </span>
                    </div>

                    <div style="font-size: 2.2rem; margin-bottom: 8px;">
                        <?php if ($p['category'] === 'router'): ?>📡<?php elseif ($p['category'] === 'onu'): ?>⚡<?php elseif ($p['category'] === 'addon'): ?>🌐<?php else: ?>🔌<?php endif; ?>
                    </div>

                    <h3 style="color: #fff; font-size: 1.3rem; font-weight: 800; margin: 0 0 10px;">
                        <?= h($p['name']) ?>
                    </h3>

                    <p style="color: #94a3b8; font-size: 0.9rem; line-height: 1.5; margin-bottom: 20px; min-height: 50px;">
                        <?= h($p['description']) ?>
                    </p>

                    <div style="font-size: 2rem; font-weight: 900; color: #10b981; margin-bottom: 20px;">
                        <?= number_format((float)$p['price_bdt'], 2) ?> <span style="font-size: 0.9rem; color: #94a3b8;">BDT</span>
                    </div>
                </div>

                <form method="post" style="margin: 0;">
                    <?= csrf_field() ?>
                    <input type="hidden" name="buy_product" value="1">
                    <input type="hidden" name="product_id" value="<?= (int)$p['id'] ?>">

                    <?php if ($userId > 0): ?>
                        <div style="margin-bottom: 14px;">
                            <label style="display: block; color: #94a3b8; font-size: 0.8rem; margin-bottom: 4px; font-weight: 600;">Delivery Address</label>
                            <input type="text" name="delivery_address" value="<?= h($user['installation_address'] ?? '') ?>" placeholder="Installation address" style="width: 100%; padding: 10px; border-radius: 8px; background: rgba(15,23,42,0.8); border: 1px solid rgba(255,255,255,0.15); color: #fff; font-size: 0.85rem; box-sizing: border-box;" required>
                        </div>
                        <button type="submit" <?= (int)$p['stock_quantity'] <= 0 ? 'disabled' : '' ?> style="width: 100%; background: <?= (int)$p['stock_quantity'] > 0 ? 'linear-gradient(135deg, #6366f1, #4f46e5)' : '#475569' ?>; color: #fff; padding: 12px; border-radius: 10px; font-weight: 700; border: none; cursor: <?= (int)$p['stock_quantity'] > 0 ? 'pointer' : 'not-allowed' ?>; display: flex; align-items: center; justify-content: center; gap: 8px;">
                            <i class="fa-solid fa-bolt"></i> Order & Proceed to Payment
                        </button>
                    <?php else: ?>
                        <a href="<?= base_url('pages/selfcare_login.php') ?>" style="width: 100%; background: rgba(99,102,241,0.2); border: 1px solid #6366f1; color: #a5b4fc; text-decoration: none; padding: 12px; border-radius: 10px; font-weight: 700; display: block; text-align: center; box-sizing: border-box;">
                            Login to Purchase →
                        </a>
                    <?php endif; ?>
                </form>
            </div>
        <?php endforeach; ?>
    </div>

    <!-- Subscriber Order History -->
    <?php if ($userId > 0): ?>
        <div id="my-orders" style="background: rgba(30,41,59,0.75); backdrop-filter: blur(16px); border: 1px solid rgba(255,255,255,0.1); border-radius: 20px; padding: 32px; color: #fff; margin-top: 40px;">
            <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 24px; flex-wrap: wrap; gap: 12px;">
                <h2 style="margin: 0; font-size: 1.4rem; font-weight: 800; color: #fff; display: flex; align-items: center; gap: 10px;">
                    <i class="fa-solid fa-boxes-packing" style="color: #38bdf8;"></i> My Hardware Orders & Assignments
                </h2>
                <a href="<?= base_url('pages/selfcare_dashboard.php') ?>" style="color: #818cf8; text-decoration: none; font-size: 0.9rem; font-weight: 700;">Back to Dashboard →</a>
            </div>

            <?php if (empty($myOrders)): ?>
                <div style="text-align: center; padding: 40px 20px; color: #94a3b8;">
                    <i class="fa-solid fa-cart-arrow-down" style="font-size: 3rem; margin-bottom: 12px; color: #475569;"></i>
                    <p style="margin: 0; font-size: 1rem;">You have not placed any hardware orders yet.</p>
                </div>
            <?php else: ?>
                <div style="overflow-x: auto;">
                    <table style="width: 100%; border-collapse: collapse; text-align: left; font-size: 0.9rem; color: #cbd5e1;">
                        <thead>
                            <tr style="border-bottom: 1px solid rgba(255,255,255,0.1); color: #94a3b8;">
                                <th style="padding: 12px 10px;">Order #</th>
                                <th style="padding: 12px 10px;">Product Name</th>
                                <th style="padding: 12px 10px;">Amount</th>
                                <th style="padding: 12px 10px;">Status</th>
                                <th style="padding: 12px 10px;">Assigned Serial / MAC</th>
                                <th style="padding: 12px 10px;">Date</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($myOrders as $ord): ?>
                                <tr style="border-bottom: 1px solid rgba(255,255,255,0.05);">
                                    <td style="padding: 12px 10px; font-weight: 700; color: #38bdf8;"><?= h($ord['order_number']) ?></td>
                                    <td style="padding: 12px 10px; font-weight: 600; color: #fff;"><?= h($ord['product_name']) ?></td>
                                    <td style="padding: 12px 10px; font-weight: 700; color: #10b981;"><?= number_format((float)$ord['total_amount'], 2) ?> BDT</td>
                                    <td style="padding: 12px 10px;">
                                        <span style="background: <?= $ord['status']==='paid' ? 'rgba(16,185,129,0.2)' : ($ord['status']==='delivered' ? 'rgba(56,189,248,0.2)' : 'rgba(245,158,11,0.2)') ?>; color: <?= $ord['status']==='paid' ? '#34d399' : ($ord['status']==='delivered' ? '#38bdf8' : '#fbbf24') ?>; padding: 4px 10px; border-radius: 12px; font-size: 0.75rem; font-weight: 800; text-transform: uppercase;">
                                            <?= h(str_replace('_', ' ', $ord['status'])) ?>
                                        </span>
                                    </td>
                                    <td style="padding: 12px 10px; font-family: monospace; color: #a5b4fc;">
                                        <?= !empty($ord['assigned_serial']) ? h($ord['assigned_serial']) : '<span style="color:#64748b;">Pending Deployment</span>' ?>
                                    </td>
                                    <td style="padding: 12px 10px; color: #94a3b8;"><?= date('d M, Y', strtotime($ord['created_at'])) ?></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        </div>
    <?php endif; ?>

</div>

<?php include __DIR__ . '/../includes/footer.php'; ?>
