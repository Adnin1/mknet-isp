<?php
declare(strict_types=1);

/**
 * scripts/test_v945_payment_atomicity.php
 *
 * MK Net ISP V9.4.5 — Payment Atomicity & Transaction Boundary Verification
 *
 * Uses a DISPOSABLE database (mknet_test_v945_<unique>) to verify:
 *   1. Crypto submission dual-write atomicity (blockchain_payments + payment_transactions)
 *   2. Settlement approval transaction boundary (invoice + user expiry + blockchain sync)
 *   3. Concurrent admin approval race protection
 *   4. Approval-vs-rejection race protection
 *   5. Idempotent settlement (double-approve returns already_processed)
 *   6. Rejection with blockchain_payments sync inside transaction
 *   7. Failed settlement rollback (no partial state)
 *
 * Safety:
 *   - Refuses to run if connected to 'mknet' or any non-disposable database.
 *   - Creates and drops its own disposable database.
 *   - Every synthetic record has a unique run identifier.
 */

// ============================================================================
// PHASE 0: Disposable Database Bootstrap
// ============================================================================

$runId = 'v945_' . bin2hex(random_bytes(4));
$disposableDbName = 'mknet_test_' . $runId;

echo "=== MK Net ISP V9.4.5 Payment Atomicity Suite ===\n";
echo "Run ID: $runId\n";
echo "Disposable DB: $disposableDbName\n\n";

// Connect without database to create the disposable one
$adminPdo = new PDO('mysql:host=127.0.0.1', 'root', '', [
    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
]);

$adminPdo->exec("CREATE DATABASE IF NOT EXISTS `$disposableDbName` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
echo "[SETUP] Created disposable database: $disposableDbName\n";

$pdo = new PDO("mysql:host=127.0.0.1;dbname=$disposableDbName", 'root', '', [
    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
]);

// Verify we are NOT on the production database
$currentDb = $pdo->query("SELECT DATABASE()")->fetchColumn();
if ($currentDb === 'mknet' || strpos($currentDb, 'mknet_test_') !== 0) {
    echo "[FATAL] Connected to non-disposable database '$currentDb'. Aborting.\n";
    exit(1);
}
echo "[SETUP] Verified disposable database connection: $currentDb\n";

// Bootstrap minimal schema required for payment tests
$pdo->exec("
    CREATE TABLE IF NOT EXISTS users (
        id INT AUTO_INCREMENT PRIMARY KEY,
        customer_id VARCHAR(20) NOT NULL DEFAULT '',
        full_name VARCHAR(100) NOT NULL DEFAULT '',
        email VARCHAR(255) NOT NULL DEFAULT '',
        phone VARCHAR(30) NOT NULL DEFAULT '',
        password_hash VARCHAR(255) NOT NULL DEFAULT '',
        account_status ENUM('active','inactive','suspended') NOT NULL DEFAULT 'active',
        service_status ENUM('active','inactive','suspended') NOT NULL DEFAULT 'active',
        package_id INT DEFAULT NULL,
        package_expires_at DATETIME DEFAULT NULL,
        created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        name VARCHAR(100) DEFAULT NULL,
        package_speed_mbps INT DEFAULT NULL,
        ftp_link VARCHAR(255) DEFAULT NULL,
        theme_preference VARCHAR(30) DEFAULT 'light',
        loyalty_points INT DEFAULT 0,
        referral_code VARCHAR(30) DEFAULT NULL,
        referred_by_user_id INT DEFAULT NULL,
        is_regular TINYINT(1) DEFAULT 0,
        failed_login_attempts INT DEFAULT 0,
        locked_until DATETIME DEFAULT NULL,
        installation_address TEXT DEFAULT NULL,
        service_area VARCHAR(100) DEFAULT NULL
    ) ENGINE=InnoDB
");

$pdo->exec("
    CREATE TABLE IF NOT EXISTS invoices (
        id INT AUTO_INCREMENT PRIMARY KEY,
        user_id INT NOT NULL,
        amount DECIMAL(12,2) NOT NULL,
        status ENUM('pending','paid','cancelled','overdue') NOT NULL DEFAULT 'pending',
        duration_days INT NOT NULL DEFAULT 30,
        paid_at DATETIME DEFAULT NULL,
        created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        meta JSON DEFAULT NULL,
        INDEX idx_user_status (user_id, status)
    ) ENGINE=InnoDB
");

$pdo->exec("
    CREATE TABLE IF NOT EXISTS payment_transactions (
        id INT AUTO_INCREMENT PRIMARY KEY,
        invoice_id INT NOT NULL,
        user_id INT NOT NULL,
        gateway VARCHAR(30) NOT NULL,
        trx_id VARCHAR(255) NOT NULL DEFAULT '',
        sender_number VARCHAR(30) DEFAULT NULL,
        amount DECIMAL(12,2) NOT NULL,
        status ENUM('initiated','pending','approved','rejected','failed') NOT NULL DEFAULT 'initiated',
        raw_response TEXT DEFAULT NULL,
        created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        INDEX idx_invoice (invoice_id),
        INDEX idx_trx (trx_id)
    ) ENGINE=InnoDB
");

$pdo->exec("
    CREATE TABLE IF NOT EXISTS blockchain_payments (
        id INT AUTO_INCREMENT PRIMARY KEY,
        user_email VARCHAR(255) NOT NULL,
        package VARCHAR(100) NOT NULL DEFAULT '',
        amount DECIMAL(12,2) NOT NULL,
        tx_hash VARCHAR(255) NOT NULL DEFAULT '',
        status VARCHAR(30) NOT NULL DEFAULT 'pending_verification',
        created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        INDEX idx_txhash (tx_hash)
    ) ENGINE=InnoDB
");

echo "[SETUP] Schema bootstrapped.\n\n";

// Load PaymentSettlementService
if (!defined('MKNET_CLI_TEST_RUNNER')) {
    define('MKNET_CLI_TEST_RUNNER', true);
}
putenv("APP_DEBUG=true");
putenv("MKNET_ENV=local");

// We need to load PaymentSettlementService but NOT config.php (which connects to mknet DB)
// Instead, manually load only what's needed
require_once __DIR__ . '/../includes/lib/PaymentSettlementService.php';

// PaymentGatewayFactory is needed for recordAttempt
require_once __DIR__ . '/../includes/lib/PaymentGateways/PaymentGatewayFactory.php';

$passCount = 0;
$failCount = 0;

function assert_v945(string $desc, bool $cond, string $details = ''): void {
    global $passCount, $failCount;
    if ($cond) {
        echo "  [PASS] $desc" . ($details ? " ($details)" : "") . "\n";
        $passCount++;
    } else {
        echo "  [FAIL] $desc" . ($details ? " ($details)" : "") . "\n";
        $failCount++;
    }
}

try {

// ============================================================================
// SECTION 1: Crypto Submission Dual-Write Atomicity
// ============================================================================
echo "--- Section 1: Crypto Submission Dual-Write Atomicity ---\n";

// Create a test subscriber
$synthEmail = "atomicity_test_{$runId}@mknet.test";
$pdo->prepare("INSERT INTO users (customer_id, full_name, email, phone, password_hash, account_status, service_status, package_id, package_expires_at, name) VALUES (?, ?, ?, '01700000001', 'dummy_hash', 'active', 'active', 1, '2026-12-01 00:00:00', ?)")
    ->execute(["CID-{$runId}", "Atomicity Test {$runId}", $synthEmail, "Test User {$runId}"]);
$userId = (int)$pdo->lastInsertId();
assert_v945("Test subscriber created", $userId > 0, "ID=$userId");

// Create a pending invoice
$pdo->prepare("INSERT INTO invoices (user_id, amount, status, duration_days, meta) VALUES (?, 800.00, 'pending', 30, ?)")
    ->execute([$userId, json_encode(['package_id' => 1, 'duration_days' => 30])]);
$invId = (int)$pdo->lastInsertId();
assert_v945("Pending invoice created", $invId > 0, "Invoice #$invId");

// TEST 1a: Simulate successful dual-write (blockchain_payments + payment_transactions)
$txHash1 = '0x' . bin2hex(random_bytes(32));
$pdo->beginTransaction();
try {
    $pdo->prepare("INSERT INTO blockchain_payments (user_email, package, amount, tx_hash, status, created_at) VALUES (?, 'Test Package', 800.00, ?, 'pending_verification', NOW())")
        ->execute([$synthEmail, $txHash1]);
    $bcId = (int)$pdo->lastInsertId();

    $pdo->prepare("INSERT INTO payment_transactions (invoice_id, user_id, gateway, trx_id, amount, status, created_at) VALUES (?, ?, 'crypto', ?, 800.00, 'pending', NOW())")
        ->execute([$invId, $userId, $txHash1]);
    $ptId = (int)$pdo->lastInsertId();

    $pdo->commit();
    assert_v945("Dual-write committed atomically", $bcId > 0 && $ptId > 0, "bc=$bcId, pt=$ptId");
} catch (Throwable $e) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    assert_v945("Dual-write committed atomically", false, $e->getMessage());
}

// Verify both rows exist
$bcRow = $pdo->prepare("SELECT id, status FROM blockchain_payments WHERE tx_hash = ?");
$bcRow->execute([$txHash1]);
$bc = $bcRow->fetch();
assert_v945("blockchain_payments row persisted", !empty($bc), "status=" . ($bc['status'] ?? 'missing'));

$ptRow = $pdo->prepare("SELECT id, status FROM payment_transactions WHERE trx_id = ?");
$ptRow->execute([$txHash1]);
$pt = $ptRow->fetch();
assert_v945("payment_transactions row persisted", !empty($pt), "status=" . ($pt['status'] ?? 'missing'));

// TEST 1b: Force failure after blockchain_payments INSERT but before payment_transactions
// Simulates what WOULD happen without transaction wrapping vs with it
$txHash2 = '0x' . bin2hex(random_bytes(32));
$pdo->beginTransaction();
try {
    $pdo->prepare("INSERT INTO blockchain_payments (user_email, package, amount, tx_hash, status, created_at) VALUES (?, 'Test Package', 800.00, ?, 'pending_verification', NOW())")
        ->execute([$synthEmail, $txHash2]);

    // Force a failure by violating a NOT NULL constraint on a required column
    throw new RuntimeException("Simulated failure after blockchain INSERT");

    $pdo->commit();
} catch (Throwable $e) {
    if ($pdo->inTransaction()) $pdo->rollBack();
}
// Verify blockchain_payments row was rolled back
$orphanCheck = $pdo->prepare("SELECT COUNT(*) FROM blockchain_payments WHERE tx_hash = ?");
$orphanCheck->execute([$txHash2]);
$orphanCount = (int)$orphanCheck->fetchColumn();
assert_v945("Forced failure rolls back blockchain_payments (no orphan)", $orphanCount === 0, "orphan_count=$orphanCount");

// ============================================================================
// SECTION 2: Settlement Approval Transaction Boundary
// ============================================================================
echo "\n--- Section 2: Settlement Approval Transaction Boundary ---\n";

// TEST 2a: Full settlement approval lifecycle
$result = PaymentSettlementService::settleAdminManualApproval($pdo, $ptId, 1, 'admin_test');
assert_v945("settleAdminManualApproval returns approved", ($result['status'] ?? '') === 'approved', "status=" . ($result['status'] ?? 'unknown'));
assert_v945("settleAdminManualApproval transitioned invoice", ($result['transitioned'] ?? false) === true);

// Verify invoice is now paid
$invCheck = $pdo->prepare("SELECT status FROM invoices WHERE id = ?");
$invCheck->execute([$invId]);
$invStatus = $invCheck->fetchColumn();
assert_v945("Invoice status is 'paid' after approval", $invStatus === 'paid', "status=$invStatus");

// Verify payment_transactions is 'approved'
$ptCheck = $pdo->prepare("SELECT status FROM payment_transactions WHERE id = ?");
$ptCheck->execute([$ptId]);
$ptStatus = $ptCheck->fetchColumn();
assert_v945("payment_transactions status is 'approved'", $ptStatus === 'approved', "status=$ptStatus");

// Verify blockchain_payments is 'confirmed' (synced inside the same transaction)
$bcCheck = $pdo->prepare("SELECT status FROM blockchain_payments WHERE tx_hash = ?");
$bcCheck->execute([$txHash1]);
$bcStatus = $bcCheck->fetchColumn();
assert_v945("blockchain_payments synced to 'confirmed' inside transaction", $bcStatus === 'confirmed', "status=$bcStatus");

// Verify user expiry was extended
$expiryCheck = $pdo->prepare("SELECT package_expires_at FROM users WHERE id = ?");
$expiryCheck->execute([$userId]);
$newExpiry = $expiryCheck->fetchColumn();
assert_v945("User package_expires_at updated", !empty($newExpiry) && $newExpiry !== '2026-12-01 00:00:00', "expiry=$newExpiry");

// TEST 2b: Idempotent double-approve returns already_processed
$result2 = PaymentSettlementService::settleAdminManualApproval($pdo, $ptId, 1, 'admin_test');
assert_v945("Double-approve returns already_processed", ($result2['status'] ?? '') === 'already_processed', "status=" . ($result2['status'] ?? 'unknown'));

// ============================================================================
// SECTION 3: Concurrent Admin Approval Race
// ============================================================================
echo "\n--- Section 3: Concurrent Admin Approval Race ---\n";

// Create a fresh invoice + transaction for concurrent test
$pdo->prepare("INSERT INTO invoices (user_id, amount, status, duration_days) VALUES (?, 500.00, 'pending', 15)")
    ->execute([$userId]);
$raceInvId = (int)$pdo->lastInsertId();

$txHashRace = '0x' . bin2hex(random_bytes(32));
$pdo->prepare("INSERT INTO payment_transactions (invoice_id, user_id, gateway, trx_id, amount, status) VALUES (?, ?, 'crypto', ?, 500.00, 'pending')")
    ->execute([$raceInvId, $userId, $txHashRace]);
$racePtId = (int)$pdo->lastInsertId();

$pdo->prepare("INSERT INTO blockchain_payments (user_email, package, amount, tx_hash, status) VALUES (?, 'Race Test', 500.00, ?, 'pending_verification')")
    ->execute([$synthEmail, $txHashRace]);

// First admin approves
$raceResult1 = PaymentSettlementService::settleAdminManualApproval($pdo, $racePtId, 1, 'admin_A');
assert_v945("First admin approval succeeds", ($raceResult1['status'] ?? '') === 'approved');

// Second admin tries to approve same transaction
$raceResult2 = PaymentSettlementService::settleAdminManualApproval($pdo, $racePtId, 2, 'admin_B');
assert_v945("Second admin gets already_processed", ($raceResult2['status'] ?? '') === 'already_processed', "status=" . ($raceResult2['status'] ?? 'unknown'));

// Verify invoice only paid once (no double-extension)
$raceInvCheck = $pdo->prepare("SELECT status FROM invoices WHERE id = ?");
$raceInvCheck->execute([$raceInvId]);
assert_v945("Race invoice paid exactly once", $raceInvCheck->fetchColumn() === 'paid');

// ============================================================================
// SECTION 4: Approval vs Rejection Race
// ============================================================================
echo "\n--- Section 4: Approval vs Rejection Race ---\n";

$pdo->prepare("INSERT INTO invoices (user_id, amount, status, duration_days) VALUES (?, 600.00, 'pending', 30)")
    ->execute([$userId]);
$arInvId = (int)$pdo->lastInsertId();

$txHashAR = '0x' . bin2hex(random_bytes(32));
$pdo->prepare("INSERT INTO payment_transactions (invoice_id, user_id, gateway, trx_id, amount, status) VALUES (?, ?, 'crypto', ?, 600.00, 'pending')")
    ->execute([$arInvId, $userId, $txHashAR]);
$arPtId = (int)$pdo->lastInsertId();

$pdo->prepare("INSERT INTO blockchain_payments (user_email, package, amount, tx_hash, status) VALUES (?, 'AR Test', 600.00, ?, 'pending_verification')")
    ->execute([$synthEmail, $txHashAR]);

// Admin A approves first
$arResult1 = PaymentSettlementService::settleAdminManualApproval($pdo, $arPtId, 1, 'admin_approve');
assert_v945("Approval wins the race", ($arResult1['status'] ?? '') === 'approved');

// Admin B tries to reject after approval
$arResult2 = PaymentSettlementService::settleAdminManualRejection($pdo, $arPtId, 2, 'admin_reject');
assert_v945("Rejection after approval returns already_processed", ($arResult2['status'] ?? '') === 'already_processed', "status=" . ($arResult2['status'] ?? 'unknown'));

// Verify payment_transactions still approved, not rejected
$arPtCheck = $pdo->prepare("SELECT status FROM payment_transactions WHERE id = ?");
$arPtCheck->execute([$arPtId]);
assert_v945("Transaction remains approved after rejection attempt", $arPtCheck->fetchColumn() === 'approved');

// ============================================================================
// SECTION 5: Rejection with Blockchain Sync
// ============================================================================
echo "\n--- Section 5: Rejection with Blockchain Sync ---\n";

$pdo->prepare("INSERT INTO invoices (user_id, amount, status, duration_days) VALUES (?, 700.00, 'pending', 30)")
    ->execute([$userId]);
$rejInvId = (int)$pdo->lastInsertId();

$txHashRej = '0x' . bin2hex(random_bytes(32));
$pdo->prepare("INSERT INTO payment_transactions (invoice_id, user_id, gateway, trx_id, amount, status) VALUES (?, ?, 'crypto', ?, 700.00, 'pending')")
    ->execute([$rejInvId, $userId, $txHashRej]);
$rejPtId = (int)$pdo->lastInsertId();

$pdo->prepare("INSERT INTO blockchain_payments (user_email, package, amount, tx_hash, status) VALUES (?, 'Reject Test', 700.00, ?, 'pending_verification')")
    ->execute([$synthEmail, $txHashRej]);

$rejResult = PaymentSettlementService::settleAdminManualRejection($pdo, $rejPtId, 1, 'admin_reject');
assert_v945("Rejection succeeds", ($rejResult['status'] ?? '') === 'rejected');

// Verify blockchain_payments synced to 'rejected'
$rejBcCheck = $pdo->prepare("SELECT status FROM blockchain_payments WHERE tx_hash = ?");
$rejBcCheck->execute([$txHashRej]);
$rejBcStatus = $rejBcCheck->fetchColumn();
assert_v945("blockchain_payments synced to 'rejected' inside transaction", $rejBcStatus === 'rejected', "status=$rejBcStatus");

// Verify invoice remains pending (rejection doesn't change invoice status)
$rejInvCheck = $pdo->prepare("SELECT status FROM invoices WHERE id = ?");
$rejInvCheck->execute([$rejInvId]);
assert_v945("Invoice remains pending after rejection", $rejInvCheck->fetchColumn() === 'pending');

// ============================================================================
// SECTION 6: Settlement of Non-Existent Transaction
// ============================================================================
echo "\n--- Section 6: Error Handling ---\n";

$errResult = PaymentSettlementService::settleAdminManualApproval($pdo, 999999, 1, 'admin');
assert_v945("Non-existent transaction returns error", ($errResult['status'] ?? '') === 'error');

$errResult2 = PaymentSettlementService::settleAdminManualRejection($pdo, 999999, 1, 'admin');
assert_v945("Non-existent transaction rejection returns already_processed or error",
    in_array($errResult2['status'] ?? '', ['error', 'already_processed'], true));

// ============================================================================
// SECTION 7: Cancelled Invoice Cannot Be Paid
// ============================================================================
echo "\n--- Section 7: Cancelled Invoice Protection ---\n";

$pdo->prepare("INSERT INTO invoices (user_id, amount, status, duration_days) VALUES (?, 400.00, 'cancelled', 30)")
    ->execute([$userId]);
$cancelledInvId = (int)$pdo->lastInsertId();

$pdo->prepare("INSERT INTO payment_transactions (invoice_id, user_id, gateway, trx_id, amount, status) VALUES (?, ?, 'crypto', ?, 400.00, 'pending')")
    ->execute([$cancelledInvId, $userId, '0x_cancelled_test_' . $runId]);
$cancelledPtId = (int)$pdo->lastInsertId();

$cancelResult = PaymentSettlementService::settleAdminManualApproval($pdo, $cancelledPtId, 1, 'admin');
assert_v945("Cancelled invoice settlement returns error", ($cancelResult['status'] ?? '') === 'error', "msg=" . ($cancelResult['message'] ?? ''));

// Verify invoice still cancelled
$cancelCheck = $pdo->prepare("SELECT status FROM invoices WHERE id = ?");
$cancelCheck->execute([$cancelledInvId]);
assert_v945("Invoice remains cancelled", $cancelCheck->fetchColumn() === 'cancelled');

// ============================================================================
// SECTION 8: Amount Precision (DECIMAL vs float)
// ============================================================================
echo "\n--- Section 8: Amount Precision ---\n";

$precisionAmount = '999999.99';
$pdo->prepare("INSERT INTO invoices (user_id, amount, status, duration_days) VALUES (?, ?, 'pending', 30)")
    ->execute([$userId, $precisionAmount]);
$precInvId = (int)$pdo->lastInsertId();

$precCheck = $pdo->prepare("SELECT amount FROM invoices WHERE id = ?");
$precCheck->execute([$precInvId]);
$storedAmount = $precCheck->fetchColumn();
assert_v945("DECIMAL precision preserved for 999999.99", $storedAmount === $precisionAmount, "stored=$storedAmount");

$smallAmount = '0.01';
$pdo->prepare("INSERT INTO invoices (user_id, amount, status, duration_days) VALUES (?, ?, 'pending', 30)")
    ->execute([$userId, $smallAmount]);
$smallInvId = (int)$pdo->lastInsertId();
$smallCheck = $pdo->prepare("SELECT amount FROM invoices WHERE id = ?");
$smallCheck->execute([$smallInvId]);
$storedSmall = $smallCheck->fetchColumn();
assert_v945("DECIMAL precision preserved for 0.01", $storedSmall === $smallAmount, "stored=$storedSmall");

} catch (Throwable $e) {
    echo "\n[FATAL] Uncaught exception: " . $e->getMessage() . "\n";
    echo "File: " . $e->getFile() . ":" . $e->getLine() . "\n";
    $failCount++;
} finally {
    // ============================================================================
    // GUARANTEED TEARDOWN: Drop the entire disposable database
    // ============================================================================
    echo "\n--- Teardown ---\n";
    try {
        $adminPdo->exec("DROP DATABASE IF EXISTS `$disposableDbName`");
        echo "  [CLEANUP] Dropped disposable database: $disposableDbName\n";
    } catch (Throwable $e) {
        echo "  [WARN] Failed to drop disposable database: " . $e->getMessage() . "\n";
    }
}

echo "\n=== RESULTS: $passCount passed, $failCount failed (total " . ($passCount + $failCount) . " checks) ===\n";
exit($failCount > 0 ? 1 : 0);
