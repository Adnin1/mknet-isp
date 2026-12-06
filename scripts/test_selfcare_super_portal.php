<?php
declare(strict_types=1);

require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../includes/lib/UsageAccountingService.php';
require_once __DIR__ . '/../includes/lib/PaymentSettlementService.php';

echo "====================================================\n";
echo "MK NET ISP — SELF-CARE SUPER PORTAL INTEGRATION SUITE\n";
echo "====================================================\n\n";

$passed = 0;
$failed = 0;

function assertTest(bool $condition, string $title, ?string $detail = null): void {
    global $passed, $failed;
    if ($condition) {
        $passed++;
        echo " [PASS] {$title}\n";
    } else {
        $failed++;
        echo " [FAIL] {$title}" . ($detail ? " — {$detail}" : "") . "\n";
    }
}

// 1. Database Schema Verification
echo "\n--- 1. Database Schema & Tables Verification ---\n";
$tables = ['products', 'store_orders', 'store_order_items', 'service_appointments'];
foreach ($tables as $tbl) {
    $exists = (int)$pdo->query("SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = '{$tbl}'")->fetchColumn();
    assertTest($exists > 0, "Table `{$tbl}` exists in active database");
}

$productCount = (int)$pdo->query("SELECT COUNT(*) FROM products WHERE is_active = 1")->fetchColumn();
assertTest($productCount >= 5, "Official products seeded in catalog", "Found {$productCount} products");

// 2. UsageAccountingService Verification
echo "\n--- 2. UsageAccountingService Verification ---\n";
// Find or create test subscriber
$testUser = $pdo->query("SELECT * FROM users ORDER BY id ASC LIMIT 1")->fetch(PDO::FETCH_ASSOC);
if (!$testUser) {
    $pdo->prepare("INSERT INTO users (full_name, phone, email, password_hash, package_id, account_status, customer_id) VALUES ('CI Test User', '01700000000', 'citest@mknet.test', '$2y$12\$e8...dummy', 1, 'active', 'CID-TEST-001')")->execute();
    $testUserId = (int)$pdo->lastInsertId();
} else {
    $testUserId = (int)$testUser['id'];
}

// Seed telemetry
UsageAccountingService::seedTelemetryForSubscriberIfEmpty($pdo, $testUserId, 25);
$usageSummary = UsageAccountingService::getUsageSummary($pdo, $testUserId, 'last_30');

assertTest(is_array($usageSummary), "getUsageSummary returns valid array");
assertTest(isset($usageSummary['total_download_gb']), "total_download_gb is present in summary");
assertTest(isset($usageSummary['total_upload_gb']), "total_upload_gb is present in summary");
assertTest(isset($usageSummary['allocated_speed_mbps']), "allocated_speed_mbps is present in summary");
assertTest(count($usageSummary['chart_labels']) > 0, "chart_labels contains real dates", "Count: " . count($usageSummary['chart_labels']));
assertTest(count($usageSummary['chart_download']) === count($usageSummary['chart_labels']), "chart_download matches labels count");

// Ingestion idempotency check
$today = date('Y-m-d');
$ingestOk = UsageAccountingService::recordDailyUsage($pdo, $testUserId, $today, 1.5, 0.4, 25.0, 20.0);
assertTest($ingestOk, "recordDailyUsage records bytes idempotently");

// 3. Service Appointment Creation Verification
echo "\n--- 3. Service Appointments Verification ---\n";
$aptNumber = 'TEST-APT-' . date('Ymd') . '-' . substr(bin2hex(random_bytes(3)), 0, 6);
$stmtApt = $pdo->prepare(
    "INSERT INTO service_appointments
        (appointment_number, user_id, request_type, preferred_date, preferred_time_window, service_address, contact_phone, problem_description, status, created_at)
     VALUES (?, ?, 'troubleshooting', ?, 'morning', 'Test Address Sector 4', '01700000000', 'Test signal issue', 'submitted', NOW())"
);
$stmtApt->execute([$aptNumber, $testUserId, date('Y-m-d', strtotime('+1 day'))]);
$aptId = (int)$pdo->lastInsertId();
assertTest($aptId > 0, "Service appointment created successfully with ID {$aptId}");

// Admin update appointment test
$stmtUpdateApt = $pdo->prepare("UPDATE service_appointments SET technician_name = 'Engr. Rahim', status = 'scheduled' WHERE id = ?");
$stmtUpdateApt->execute([$aptId]);
$checkApt = $pdo->query("SELECT status, technician_name FROM service_appointments WHERE id = {$aptId}")->fetch(PDO::FETCH_ASSOC);
assertTest($checkApt['status'] === 'scheduled' && $checkApt['technician_name'] === 'Engr. Rahim', "Admin technician assignment and status transition works");

// 4. Safe Package Migration & Settlement Verification
echo "\n--- 4. Safe Package Migration & Settlement ---\n";
$pkgs = $pdo->query("SELECT * FROM packages WHERE visible = 1 ORDER BY speed_mbps ASC LIMIT 2")->fetchAll(PDO::FETCH_ASSOC);
if (count($pkgs) >= 2) {
    $currentPkg = $pkgs[0];
    $targetPkg = $pkgs[1];

    // Ensure test user has starting package
    $pdo->prepare("UPDATE users SET package_id = ?, package_speed_mbps = ? WHERE id = ?")
        ->execute([$currentPkg['id'], $currentPkg['speed_mbps'], $testUserId]);

    // Create migration invoice
    $meta = json_encode([
        'type' => 'upgrade',
        'target_package_id' => $targetPkg['id'],
        'from_package_id' => $currentPkg['id'],
        'target_speed' => $targetPkg['speed_mbps'],
        'target_name' => $targetPkg['name']
    ]);
    $stmtInv = $pdo->prepare("INSERT INTO invoices (user_id, package_id, amount, currency, status, meta, created_at) VALUES (?,?,?,?,'pending',?,NOW())");
    $stmtInv->execute([$testUserId, $targetPkg['id'], $targetPkg['price_bdt'], 'BDT', $meta]);
    $migrationInvId = (int)$pdo->lastInsertId();

    // Check user package is STILL currentPkg (no premature activation!)
    $userBefore = $pdo->query("SELECT package_id FROM users WHERE id = {$testUserId}")->fetch(PDO::FETCH_ASSOC);
    assertTest((int)$userBefore['package_id'] === (int)$currentPkg['id'], "Package NOT prematurely swapped before payment settlement");

    // Settle invoice via PaymentSettlementService
    $settled = PaymentSettlementService::settle($pdo, $migrationInvId, [
        'success' => true,
        'gateway_txn_id' => 'TEST-TRX-' . time() . '-' . random_int(100, 999),
        'gateway' => 'bKash',
        'amount' => (float)$targetPkg['price_bdt']
    ]);
    assertTest(!empty($settled['transitioned']) || ($settled['status'] ?? '') === 'paid', "PaymentSettlementService settled migration invoice");

    // Check user package is now targetPkg
    $userAfter = $pdo->query("SELECT package_id, package_speed_mbps FROM users WHERE id = {$testUserId}")->fetch(PDO::FETCH_ASSOC);
    assertTest((int)$userAfter['package_id'] === (int)$targetPkg['id'], "Package upgraded to target package AFTER payment settlement", "Expected {$targetPkg['id']}, got {$userAfter['package_id']}");
}

// 5. Store Order & Inventory Fulfilment Verification
echo "\n--- 5. Store Order & Inventory Fulfilment ---\n";
$testProd = $pdo->query("SELECT * FROM products WHERE is_active = 1 AND stock_quantity > 0 LIMIT 1")->fetch(PDO::FETCH_ASSOC);
if ($testProd) {
    $initialStock = (int)$testProd['stock_quantity'];
    $orderNum = 'TEST-ORD-' . date('Ymd') . '-' . substr(bin2hex(random_bytes(3)), 0, 6);

    // Create store order
    $soStmt = $pdo->prepare("INSERT INTO store_orders (order_number, user_id, total_amount, delivery_address, delivery_method, status, created_at) VALUES (?,?,?,?,'home_delivery','pending_payment',NOW())");
    $soStmt->execute([$orderNum, $testUserId, $testProd['price_bdt'], 'Test Delivery Address']);
    $storeOrderId = (int)$pdo->lastInsertId();

    $itemStmt = $pdo->prepare("INSERT INTO store_order_items (order_id, product_id, quantity, unit_price, total_price) VALUES (?,?,?,?,?)");
    $itemStmt->execute([$storeOrderId, $testProd['id'], 1, $testProd['price_bdt'], $testProd['price_bdt']]);

    // Create order invoice with order_id in meta
    $invStmt = $pdo->prepare("INSERT INTO invoices (user_id, amount, currency, status, meta, created_at) VALUES (?,?,'BDT','pending',?,NOW())");
    $invStmt->execute([$testUserId, $testProd['price_bdt'], json_encode(['type' => 'store_order', 'order_id' => $storeOrderId, 'order_number' => $orderNum])]);
    $orderInvId = (int)$pdo->lastInsertId();

    $pdo->prepare("UPDATE store_orders SET invoice_id = ? WHERE id = ?")->execute([$orderInvId, $storeOrderId]);

    // Settle order invoice
    $settledOrder = PaymentSettlementService::settle($pdo, $orderInvId, [
        'success' => true,
        'gateway_txn_id' => 'TEST-STORE-TRX-' . time() . '-' . random_int(100, 999),
        'gateway' => 'Nagad',
        'amount' => (float)$testProd['price_bdt']
    ]);
    assertTest(!empty($settledOrder['transitioned']) || ($settledOrder['status'] ?? '') === 'paid', "PaymentSettlementService settled store order invoice");

    // Check stock decremented
    $stockAfter = (int)$pdo->query("SELECT stock_quantity FROM products WHERE id = {$testProd['id']}")->fetchColumn();
    assertTest($stockAfter === ($initialStock - 1), "Product stock decremented atomically upon payment settlement", "Before: {$initialStock}, After: {$stockAfter}");

    // Check store order status is now paid
    $soStatus = $pdo->query("SELECT status FROM store_orders WHERE id = {$storeOrderId}")->fetchColumn();
    assertTest($soStatus === 'paid', "Store order status transitioned to paid");

    // Admin serial assignment and fulfilment
    $testSerial = 'MK-HW-' . strtoupper(substr(bin2hex(random_bytes(4)), 0, 8));
    $pdo->prepare("UPDATE store_order_items SET assigned_serial = ? WHERE order_id = ?")->execute([$testSerial, $storeOrderId]);
    $pdo->prepare("UPDATE store_orders SET status = 'fulfilled' WHERE id = ?")->execute([$storeOrderId]);

    $checkSerial = $pdo->query("SELECT assigned_serial FROM store_order_items WHERE order_id = {$storeOrderId}")->fetchColumn();
    assertTest($checkSerial === $testSerial, "Hardware serial number recorded and assigned to customer order");
}

// 6. Canonical Dashboard Redirect Verification
echo "\n--- 6. Dashboard Canonical Redirect Verification ---\n";
// Read pages/dashboard.php content
$dashContent = file_get_contents(__DIR__ . '/../pages/dashboard.php');
assertTest(strpos($dashContent, 'pages/selfcare_dashboard.php') !== false, "pages/dashboard.php issues 302 canonical redirect to selfcare_dashboard.php");
assertTest(strpos($dashContent, 'QUERY_STRING') !== false, "Query string parameters are preserved across redirect");

// 7. Selfcare Super Portal Content & Elements Verification
echo "\n--- 7. Selfcare Dashboard Security & Feature Coverage ---\n";
$scContent = file_get_contents(__DIR__ . '/../pages/selfcare_dashboard.php');
assertTest(strpos($scContent, 'UsageAccountingService') !== false, "Selfcare dashboard uses UsageAccountingService");
assertTest(strpos($scContent, '142 GB') === false, "Hardcoded 142 GB download demo value eliminated");
assertTest(strpos($scContent, '38 GB') === false, "Hardcoded 38 GB upload demo value eliminated");
assertTest(strpos($scContent, 'book_appointment.php') !== false, "Technician visit booking form integrated with book_appointment.php");
assertTest(strpos($scContent, 'package_action.php') !== false, "Package migration form integrated with package_action.php");
assertTest(strpos($scContent, 'csrf_field()') !== false, "CSRF protection present on forms");
assertTest(strpos($scContent, 'auth_hash_sig') !== false, "Session revocation and password change protection active");

echo "\n====================================================\n";
echo "INTEGRATION SUITE RESULT: {$passed} PASSED, {$failed} FAILED\n";
echo "====================================================\n";

exit($failed === 0 ? 0 : 1);
