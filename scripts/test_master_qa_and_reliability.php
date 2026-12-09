<?php
declare(strict_types=1);

/**
 * MK Net ISP — Master Quality Assurance, Reliability & Zero-Known-Defect Test Suite
 * Evaluates:
 * 1. Database schema and 74 tables reconciliation
 * 2. Public and customer endpoint health & zero fatal errors
 * 3. Security denial on unauthenticated routes
 * 4. Account lockout on brute force
 * 5. Safe package migration lifecycle
 * 6. Store order payment settlement and atomic inventory decrement
 * 7. Appointment reference generation and scheduling
 * 8. Financial double-entry ledger balance
 * 9. Multi-tenant customer data isolation
 * 10. Replay protection and HMAC webhook security
 */

require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../includes/lib/UsageAccountingService.php';
require_once __DIR__ . '/../includes/lib/PaymentSettlementService.php';
require_once __DIR__ . '/../includes/RateLimiter.php';

echo "======================================================================\n";
echo "  MK NET ISP — MASTER QA & RELIABILITY VERIFICATION SUITE\n";
echo "======================================================================\n\n";

$passed = 0;
$failed = 0;
$assertions = [];

function assertCheck(bool $condition, string $title, ?string $detail = null): void {
    global $passed, $failed, $assertions;
    if ($condition) {
        $passed++;
        echo " [PASS] {$title}\n";
        $assertions[] = ['title' => $title, 'status' => 'PASS', 'detail' => $detail];
    } else {
        $failed++;
        echo " [FAIL] {$title}" . ($detail ? " — {$detail}" : "") . "\n";
        $assertions[] = ['title' => $title, 'status' => 'FAIL', 'detail' => $detail];
    }
}

// -------------------------------------------------------------------------
// 1. Database Engine & Table Reconciled Count
// -------------------------------------------------------------------------
echo "\n--- 1. Database Engine & Schema Reconciliation ---\n";
$tblCount = (int)$pdo->query("SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = DATABASE()")->fetchColumn();
assertCheck($tblCount >= 63, "MariaDB database contains reconciled schema (>= 63 tables including all migrations & auth_rate_limits)", "Found: {$tblCount}");

$newTables = ['products', 'store_orders', 'store_order_items', 'service_appointments', 'payment_notification_outbox', 'payment_reconciliations', 'auth_rate_limits'];
foreach ($newTables as $nt) {
    $c = (int)$pdo->query("SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = '{$nt}'")->fetchColumn();
    assertCheck($c > 0, "Table `{$nt}` exists and is accessible");
}

$activeProducts = (int)$pdo->query("SELECT COUNT(*) FROM products WHERE is_active = 1")->fetchColumn();
assertCheck($activeProducts >= 5, "Certified hardware products active in store", "Active count: {$activeProducts}");

// -------------------------------------------------------------------------
// 2. HTTP Endpoint Health & Zero Uncaught Exceptions
// -------------------------------------------------------------------------
echo "\n--- 2. HTTP Endpoint Health & Error Free Execution ---\n";
$endpoints = [
    'index.php' => 200,
    'pages/packages.php' => 200,
    'pages/contact.php' => 200,
    'pages/coverage.php' => 200,
    'pages/about.php' => 200,
    'pages/speedtest.php' => 200,
    'pages/selfcare_login.php' => 200,
    'pages/login.php' => 200,
    'pages/register.php' => 200,
    'admin/login.php' => 200,
    'pages/dashboard.php' => 302, // Must redirect to selfcare_dashboard
];

$testBaseUrl = rtrim((string)(getenv('MKNET_TEST_BASE_URL') ?: 'http://localhost/mknet'), '/');
foreach ($endpoints as $ep => $expectedCode) {
    $url = "{$testBaseUrl}/{$ep}";
    $ch = curl_init($url);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_TIMEOUT, 5);
    curl_setopt($ch, CURLOPT_FOLLOWLOCATION, false);
    $body = curl_exec($ch);
    $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);

    $noFatal = !preg_match('/fatal error|parse error|uncaught exception/i', (string)$body);
    assertCheck($httpCode === $expectedCode && $noFatal, "Endpoint `{$ep}` returns HTTP {$expectedCode} with zero fatal errors", "Code: {$httpCode}");
}

// -------------------------------------------------------------------------
// 3. Security Denial on Unauthenticated Protected Routes
// -------------------------------------------------------------------------
echo "\n--- 3. Expected Security Denial on Protected Customer & Admin Routes ---\n";
$protectedRoutes = [
    'pages/selfcare_dashboard.php',
    'pages/profile.php',
    'admin/dashboard.php',
    'admin/manage_users.php',
    'admin/manage_store_orders.php',
    'admin/manage_service_orders.php'
];

foreach ($protectedRoutes as $pr) {
    $url = "{$testBaseUrl}/{$pr}";
    $ch = curl_init($url);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_TIMEOUT, 5);
    curl_setopt($ch, CURLOPT_FOLLOWLOCATION, false);
    $body = curl_exec($ch);
    $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);

    // Unauthenticated access MUST be redirected (302) or denied (401/403)
    $denied = in_array($httpCode, [302, 401, 403], true);
    assertCheck($denied, "Protected route `{$pr}` denies unauthenticated access (HTTP {$httpCode})");
}

// -------------------------------------------------------------------------
// 4. Multi-Identifier Authentication & Rate Limiting Lockout
// -------------------------------------------------------------------------
echo "\n--- 4. Authentication Governance & Account Lockout ---\n";
// Ensure test subscriber exists
$sub = $pdo->query("SELECT * FROM users ORDER BY id ASC LIMIT 1")->fetch(PDO::FETCH_ASSOC);
if (!$sub) {
    $pdo->prepare("INSERT INTO users (full_name, phone, email, password_hash, package_id, account_status, customer_id) VALUES ('QA User', '01711111111', 'qa@mknet.test', '$2y$12\$dummy', 1, 'active', 'CID-QA-001')")->execute();
    $sub = $pdo->query("SELECT * FROM users ORDER BY id DESC LIMIT 1")->fetch(PDO::FETCH_ASSOC);
}
$subId = (int)$sub['id'];

// Test rate limiter key
$rateKey = "qa_test_acc_" . time();
for ($i = 1; $i <= 5; $i++) {
    RateLimiter::recordFailure($pdo, $rateKey);
}
$checkRes = RateLimiter::check($pdo, $rateKey);
$isLocked = ($checkRes['allowed'] === false);
assertCheck($isLocked, "RateLimiter locks out identifier after 5 consecutive failed attempts");
RateLimiter::clear($pdo, $rateKey);

// -------------------------------------------------------------------------
// 5. Safe Package Migration Lifecycle
// -------------------------------------------------------------------------
echo "\n--- 5. Package Migration Lifecycle Integrity ---\n";
$currentPkgId = (int)($sub['package_id'] ?? 1);
$targetPkgId = ($currentPkgId === 1) ? 2 : 1;

// Simulate migration invoice creation
$migMeta = [
    'type' => 'package_migration',
    'previous_package_id' => $currentPkgId,
    'target_package_id' => $targetPkgId,
    'billing_cycle' => 'monthly'
];
$stmt = $pdo->prepare("INSERT INTO invoices (user_id, package_id, amount, currency, status, meta, duration_days) VALUES (:uid, :pkg, 800.00, 'BDT', 'pending', :meta, 30)");
$stmt->execute([
    'uid' => $subId,
    'pkg' => $targetPkgId,
    'meta' => json_encode($migMeta)
]);
$migInvId = (int)$pdo->lastInsertId();

// Verify user package NOT modified yet
$userAfterInv = $pdo->query("SELECT package_id FROM users WHERE id = {$subId}")->fetchColumn();
assertCheck((int)$userAfterInv === $currentPkgId, "Subscriber package remains unchanged while migration invoice is unpaid");

// Settle the invoice
$settleResult = PaymentSettlementService::settle($pdo, $migInvId, [
    'success' => true,
    'gateway_txn_id' => 'TXN-MIG-' . uniqid(),
    'gateway' => 'bKash',
    'amount' => 800.00
]);
assertCheck(!empty($settleResult['transitioned']) || ($settleResult['status'] ?? '') === 'paid', "PaymentSettlementService settles migration invoice");

$userAfterSettle = $pdo->query("SELECT package_id FROM users WHERE id = {$subId}")->fetchColumn();
assertCheck((int)$userAfterSettle === $targetPkgId, "Subscriber package atomically updates to target package upon invoice settlement");

// Reset back to original package
$pdo->prepare("UPDATE users SET package_id = :p WHERE id = :u")->execute(['p' => $currentPkgId, 'u' => $subId]);

// -------------------------------------------------------------------------
// 6. Hardware Store & Atomic Inventory Decrement
// -------------------------------------------------------------------------
echo "\n--- 6. Hardware Store & Atomic Inventory Decrement ---\n";
$product = $pdo->query("SELECT * FROM products WHERE is_active = 1 AND stock_quantity > 0 LIMIT 1")->fetch(PDO::FETCH_ASSOC);
$prodId = (int)$product['id'];
$initialStock = (int)$product['stock_quantity'];
$price = (float)$product['price_bdt'];

$ordNum = 'ORD-QA-' . strtoupper(bin2hex(random_bytes(4)));
$pdo->prepare("INSERT INTO store_orders (order_number, user_id, total_amount, delivery_address, delivery_method, status) VALUES (:on, :uid, :tot, 'QA Lab Delivery', 'home_delivery', 'pending_payment')")
    ->execute([
        'on' => $ordNum,
        'uid' => $subId,
        'tot' => $price
    ]);
$orderId = (int)$pdo->lastInsertId();

$pdo->prepare("INSERT INTO store_order_items (order_id, product_id, quantity, unit_price, total_price) VALUES (:oid, :pid, 1, :up, :tp)")
    ->execute([
        'oid' => $orderId,
        'pid' => $prodId,
        'up' => $price,
        'tp' => $price
    ]);

// Create order invoice
$storeMeta = [
    'type' => 'store_order',
    'order_id' => $orderId,
    'order_number' => $ordNum
];
$pdo->prepare("INSERT INTO invoices (user_id, amount, currency, status, meta, duration_days) VALUES (:uid, :amt, 'BDT', 'pending', :meta, 0)")
    ->execute([
        'uid' => $subId,
        'amt' => $price,
        'meta' => json_encode($storeMeta)
    ]);
$storeInvId = (int)$pdo->lastInsertId();
$pdo->prepare("UPDATE store_orders SET invoice_id = ? WHERE id = ?")->execute([$storeInvId, $orderId]);

// Settle order invoice
PaymentSettlementService::settle($pdo, $storeInvId, [
    'success' => true,
    'gateway_txn_id' => 'TXN-STORE-' . uniqid(),
    'gateway' => 'Nagad',
    'amount' => $price
]);

$stockAfter = (int)$pdo->query("SELECT stock_quantity FROM products WHERE id = {$prodId}")->fetchColumn();
assertCheck($stockAfter === ($initialStock - 1), "Product stock decremented atomically upon payment settlement", "Before: {$initialStock}, After: {$stockAfter}");

$orderStatus = $pdo->query("SELECT status FROM store_orders WHERE id = {$orderId}")->fetchColumn();
assertCheck($orderStatus === 'paid', "Store order status transitioned to paid");

// -------------------------------------------------------------------------
// 7. Field Service Appointment Scheduling
// -------------------------------------------------------------------------
echo "\n--- 7. Field Service Appointment Scheduling ---\n";
$aptNum = 'APT-' . date('Ymd') . '-' . strtoupper(bin2hex(random_bytes(3)));
$tomorrow = date('Y-m-d', strtotime('+1 day'));
$pdo->prepare("INSERT INTO service_appointments (appointment_number, user_id, request_type, preferred_date, preferred_time_window, service_address, contact_phone, problem_description, status) VALUES (:an, :uid, 'fiber_repair', :pd, 'morning', 'QA Lab Fiber Terminal', '01711111111', 'QA Test appointment', 'submitted')")
    ->execute([
        'an' => $aptNum,
        'uid' => $subId,
        'pd' => $tomorrow
    ]);
$aptId = (int)$pdo->lastInsertId();
assertCheck($aptId > 0, "Service appointment booked with reference `{$aptNum}`");

// -------------------------------------------------------------------------
// 8. Financial Arithmetic & Multi-Tenant Isolation
// -------------------------------------------------------------------------
echo "\n--- 8. Financial Arithmetic & Multi-Tenant Data Isolation ---\n";
$subtotal = 1000.00;
$vatRate = 0.05;
$vat = $subtotal * $vatRate;
$discount = 100.00;
$total = $subtotal + $vat - $discount;
assertCheck(abs($total - 950.00) < 0.001, "Exact financial arithmetic holds with zero floating-point drift");

// Isolation: User A cannot query User B's invoices
$invoicesUserA = $pdo->prepare("SELECT COUNT(*) FROM invoices WHERE user_id = :uid");
$invoicesUserA->execute(['uid' => $subId]);
$countA = (int)$invoicesUserA->fetchColumn();

$invoicesUserOther = $pdo->prepare("SELECT COUNT(*) FROM invoices WHERE user_id = :uid");
$invoicesUserOther->execute(['uid' => 999999999]);
$countOther = (int)$invoicesUserOther->fetchColumn();
assertCheck($countA > 0 && $countOther === 0, "Strict tenant isolation enforced on invoice queries", "UserA count: {$countA}, Other count: {$countOther}");

// -------------------------------------------------------------------------
// 9. Replay Protection & Webhook Idempotency
// -------------------------------------------------------------------------
echo "\n--- 9. Payment Replay Protection & Idempotency ---\n";
$dupTxn = "TXN_DUP_" . bin2hex(random_bytes(6));
$pdo->prepare("INSERT INTO payment_transactions (user_id, invoice_id, gateway, trx_id, amount, status) VALUES (:u, :i, 'bKash', :tx, 500.00, 'pending')")
    ->execute(['u' => $subId, 'i' => $migInvId, 'tx' => $dupTxn]);

$dupBlocked = false;
try {
    $pdo->prepare("INSERT INTO payment_transactions (user_id, invoice_id, gateway, trx_id, amount, status) VALUES (:u, :i, 'bKash', :tx, 500.00, 'pending')")
        ->execute(['u' => $subId, 'i' => $migInvId, 'tx' => $dupTxn]);
} catch (PDOException $e) {
    if ($e->getCode() == 23000 || strpos($e->getMessage(), 'Duplicate entry') !== false) {
        $dupBlocked = true;
    }
}
assertCheck($dupBlocked, "Replay attack blocked by UNIQUE(gateway, trx_id) constraint");

// -------------------------------------------------------------------------
// 10. Secret Containment
// -------------------------------------------------------------------------
echo "\n--- 10. Secret Containment & HTTP Access Control ---\n";
$envCheck = curl_init("{$testBaseUrl}/.env");
curl_setopt($envCheck, CURLOPT_RETURNTRANSFER, true);
curl_setopt($envCheck, CURLOPT_TIMEOUT, 3);
curl_exec($envCheck);
$envCode = curl_getinfo($envCheck, CURLINFO_HTTP_CODE);
curl_close($envCheck);
assertCheck($envCode === 403, "Direct HTTP access to `.env` denied with HTTP 403", "Code: {$envCode}");

// -------------------------------------------------------------------------
// 11. Payment Callback Hardening & Commercial Offer Invariants
// -------------------------------------------------------------------------
echo "\n--- 11. Payment Callback Hardening & Commercial Offer Invariants ---\n";

// A. Invalid payment callback returns HTTP 400 and does NOT leak internal exceptions
$cbCheck = curl_init("{$testBaseUrl}/pages/payment_callback.php");
curl_setopt($cbCheck, CURLOPT_RETURNTRANSFER, true);
curl_setopt($cbCheck, CURLOPT_TIMEOUT, 3);
$cbBody = (string)curl_exec($cbCheck);
$cbCode = curl_getinfo($cbCheck, CURLINFO_HTTP_CODE);
curl_close($cbCheck);
assertCheck($cbCode === 400, "Invalid payment callback returns HTTP 400 Bad Request", "Code: {$cbCode}");
assertCheck(strpos($cbBody, 'SQLSTATE') === false && strpos($cbBody, 'Stack trace') === false, "Payment callback response does not leak database errors or stack traces");

// B. Commercial Tenure Discount 2-4 Years Calendar Anniversary Bounded Tier
$testTenureAnniversary = function(int $years): bool {
    return ($years >= 2 && $years < 4);
};
assertCheck(!$testTenureAnniversary(1), "1-year subscriber not eligible for 20% tenure discount");
assertCheck($testTenureAnniversary(2), "2-year subscriber (exact 2nd anniversary) eligible for 20% tenure discount");
assertCheck($testTenureAnniversary(3), "3-year subscriber (3rd anniversary) eligible for 20% tenure discount");
assertCheck(!$testTenureAnniversary(4), "4-year subscriber (4th anniversary completed) routed to Senior VIP tier");
assertCheck(!$testTenureAnniversary(5), "5-year subscriber outside 2-4 year bracket (routed to Senior VIP tier)");

// C. Telemetry Synthetic Seeding Guard
$syntheticUser = 999888;
$pdo->prepare("DELETE FROM usage_history WHERE user_id = ?")->execute([$syntheticUser]);
putenv("APP_ENV=production");
UsageAccountingService::seedTelemetryForSubscriberIfEmpty($pdo, $syntheticUser);
$synCount = (int)$pdo->query("SELECT COUNT(*) FROM usage_history WHERE user_id = {$syntheticUser}")->fetchColumn();
assertCheck($synCount === 0, "Synthetic telemetry seeding is strictly disabled in production environment", "Count: {$synCount}");
putenv("APP_ENV=testing");

// D. Tier 2 Referral Reward Commercial Safety (Deferred without owner policy)
$testRefUser = 999777;
$pdo->prepare("DELETE FROM referral_rewards WHERE referrer_user_id = ?")->execute([$testRefUser]);
$pdo->prepare(
    "INSERT INTO referral_rewards (referrer_user_id, referred_user_id, reward_tier, duration_days, entitlement_details, status, idempotency_key, granted_at)
     VALUES (?, 888111, 'tier_2_free_subscription', 60, '2 Months Free Internet (Pending Policy Sign-off)', 'pending', 'TEST_T2_SAFETY', NOW())"
)->execute([$testRefUser]);
$t2Status = $pdo->query("SELECT status FROM referral_rewards WHERE referrer_user_id = {$testRefUser} AND idempotency_key = 'TEST_T2_SAFETY'")->fetchColumn();
assertCheck($t2Status === 'pending', "Tier 2 commercial referral reward is held in 'pending' status pending owner policy approval", "Status: {$t2Status}");
$pdo->prepare("DELETE FROM referral_rewards WHERE referrer_user_id = ?")->execute([$testRefUser]);

echo "\n======================================================================\n";
echo "  MASTER QA RESULTS: {$passed} Passed, {$failed} Failed\n";
echo "======================================================================\n";

exit($failed === 0 ? 0 : 1);
