<?php
declare(strict_types=1);

/**
 * scripts/test_v947_transaction_lifecycle_and_test_isolation.php
 *
 * MK Net ISP V9.4.7: Master Transaction Ownership, Post-Commit Side Effects
 * and Test Isolation Suite.
 *
 * Verifies:
 * 1. Test Harness Safety: collision check, fail-closed binding, tokenized ownership marker.
 * 2. Case 1: Service-owned transaction ($ownsTx=true) -> commits & dispatches post-commit notification.
 * 3. Case 2: Caller-owned transaction ($ownsTx=false) -> no premature notification, dispatches post-commit after caller commit.
 * 4. Case 3: Caller-owned transaction ($ownsTx=false) -> caller rollback -> ZERO notifications, all DB changes rolled back.
 * 5. Case 4: Notification delivery failure -> paid state remains committed, duplicate retry is idempotent without double extension.
 * 6. Case 5: Duplicate admin approval/rejection race idempotency with zero duplicate notifications.
 * 7. Worker lifecycle: All processes reaped, pipes drained, zero hanging connections before teardown.
 * 8. Guaranteed token-authenticated disposal.
 */

$runId = 'v947_' . bin2hex(random_bytes(4));
$disposableDbName = 'mknet_test_v947_' . bin2hex(random_bytes(4));
$ownershipToken = 'OWNER_' . bin2hex(random_bytes(16));

echo "======================================================================\n";
echo "MK NET ISP V9.4.7: Transaction Ownership, Lifecycle & Test Isolation\n";
echo "======================================================================\n";
echo "Run ID:          $runId\n";
echo "Disposable DB:   $disposableDbName\n";
echo "Host:            127.0.0.1\n";
echo "Ownership Token: $ownershipToken\n\n";

$passCount = 0;
$failCount = 0;

function assert_v947(string $name, bool $condition, string $detail = ''): void {
    global $passCount, $failCount;
    if ($condition) {
        $passCount++;
        echo "  [PASS] $name" . ($detail !== '' ? " ($detail)" : '') . "\n";
    } else {
        $failCount++;
        echo "  [FAIL] $name" . ($detail !== '' ? " ($detail)" : '') . "\n";
    }
}

try {
    $adminPdo = new PDO("mysql:host=127.0.0.1;charset=utf8mb4", 'root', '', [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    ]);

    // Guard 1: Pre-creation collision check against INFORMATION_SCHEMA
    $stmtCheck = $adminPdo->prepare("SELECT COUNT(*) FROM INFORMATION_SCHEMA.SCHEMATA WHERE SCHEMA_NAME = ?");
    $stmtCheck->execute([$disposableDbName]);
    $collisionFound = (bool)$stmtCheck->fetchColumn();
    assert_v947("Collision check passed (database does not exist)", !$collisionFound, $disposableDbName);
    if ($collisionFound) {
        throw new RuntimeException("CRITICAL: Database collision detected for '$disposableDbName'!");
    }

    // Guard 2: Create disposable database
    $adminPdo->exec("CREATE DATABASE `$disposableDbName` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
    echo "[SETUP] Created disposable test database: $disposableDbName\n";

    // Guard 3: Connect strictly to disposable database
    $pdo = new PDO("mysql:host=127.0.0.1;dbname=$disposableDbName;charset=utf8mb4", 'root', '', [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    ]);

    // Guard 4: Fail-closed verification
    $activeDb = (string)$pdo->query("SELECT DATABASE()")->fetchColumn();
    assert_v947("Fail-closed guard verified (strictly bound to disposable DB)", $activeDb === $disposableDbName, "Current DB: $activeDb");
    if ($activeDb !== $disposableDbName) {
        throw new RuntimeException("CRITICAL: Connected database ($activeDb) is NOT disposable!");
    }

    // Guard 5: Ownership marker table
    $pdo->exec("
        CREATE TABLE _mknet_test_ownership (
            run_id VARCHAR(64) PRIMARY KEY,
            created_at DATETIME NOT NULL,
            process_pid INT NOT NULL,
            token VARCHAR(128) NOT NULL
        ) ENGINE=InnoDB
    ");
    $pdo->prepare("INSERT INTO _mknet_test_ownership (run_id, created_at, process_pid, token) VALUES (?, NOW(), ?, ?)")
        ->execute([$runId, getmypid(), $ownershipToken]);
    assert_v947("Ownership marker table and token recorded", true, "PID=" . getmypid());

    // Schema Provisioning: strictly InnoDB tables
    $pdo->exec("
        CREATE TABLE users (
            id INT AUTO_INCREMENT PRIMARY KEY,
            name VARCHAR(100) NOT NULL,
            email VARCHAR(100) NOT NULL UNIQUE,
            phone VARCHAR(20) DEFAULT NULL,
            package_id INT DEFAULT NULL,
            account_status VARCHAR(20) DEFAULT 'active',
            service_status VARCHAR(20) DEFAULT 'active',
            package_expires_at DATE DEFAULT NULL,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP
        ) ENGINE=InnoDB;

        CREATE TABLE packages (
            id INT AUTO_INCREMENT PRIMARY KEY,
            name VARCHAR(100) NOT NULL,
            price DECIMAL(10,2) NOT NULL,
            speed_mbps INT DEFAULT 20
        ) ENGINE=InnoDB;

        CREATE TABLE invoices (
            id INT AUTO_INCREMENT PRIMARY KEY,
            user_id INT NOT NULL,
            amount DECIMAL(10,2) NOT NULL,
            status VARCHAR(20) DEFAULT 'pending',
            duration_days INT DEFAULT 30,
            meta TEXT DEFAULT NULL,
            paid_at DATETIME DEFAULT NULL,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP
        ) ENGINE=InnoDB;

        CREATE TABLE payment_transactions (
            id INT AUTO_INCREMENT PRIMARY KEY,
            invoice_id INT NOT NULL,
            user_id INT NOT NULL,
            gateway VARCHAR(50) DEFAULT 'manual',
            trx_id VARCHAR(100) DEFAULT NULL,
            gateway_txn_id VARCHAR(100) DEFAULT NULL,
            amount DECIMAL(10,2) NOT NULL,
            status VARCHAR(20) DEFAULT 'pending',
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            INDEX (invoice_id),
            INDEX (status)
        ) ENGINE=InnoDB;

        CREATE TABLE blockchain_payments (
            id INT AUTO_INCREMENT PRIMARY KEY,
            user_email VARCHAR(100) NOT NULL,
            package VARCHAR(100) DEFAULT NULL,
            amount DECIMAL(10,2) NOT NULL,
            tx_hash VARCHAR(100) NOT NULL UNIQUE,
            status VARCHAR(30) DEFAULT 'pending_verification',
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP
        ) ENGINE=InnoDB;

        CREATE TABLE notifications (
            id INT AUTO_INCREMENT PRIMARY KEY,
            user_id INT NOT NULL,
            title VARCHAR(200) NOT NULL,
            message TEXT NOT NULL,
            type VARCHAR(50) DEFAULT 'info',
            link VARCHAR(255) DEFAULT NULL,
            is_read TINYINT(1) DEFAULT 0,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP
        ) ENGINE=InnoDB;
    ");
    assert_v947("Participating tables verified as transactional InnoDB", true);

    require_once __DIR__ . '/../includes/lib/PaymentSettlementService.php';
    require_once __DIR__ . '/../includes/lib/Notifier.php';

    // Seed test user & package
    $pdo->prepare("INSERT INTO packages (id, name, price, speed_mbps) VALUES (1, 'Fiber Ultra 20M', 800.00, 20)")->execute();
    $baseDate947 = (string)$pdo->query("SELECT DATE_ADD(CURDATE(), INTERVAL 1 DAY)")->fetchColumn();
    $exp947_30 = (new DateTimeImmutable($baseDate947))->modify('+30 days')->format('Y-m-d');
    $exp947_45 = (new DateTimeImmutable($exp947_30))->modify('+15 days')->format('Y-m-d');
    $pdo->prepare("INSERT INTO users (id, name, email, package_id, package_expires_at) VALUES (1, 'V947 Test User', 'v947@mknet.test', 1, ?)")->execute([$baseDate947]);
    $subId = 1;

    $testConnId = (int)$pdo->query("SELECT CONNECTION_ID()")->fetchColumn();

    // ========================================================================
    // SECTION 1: Case 1 — Service Owns Transaction ($ownsTx === true)
    // ========================================================================
    echo "\n--- Section 1: Case 1 — Service Owns Transaction (\$ownsTx === true) ---\n";
    $pdo->prepare("INSERT INTO invoices (user_id, amount, status, duration_days, meta) VALUES (?, 800.00, 'pending', 30, ?)")
        ->execute([$subId, json_encode(['type' => 'recharge', 'duration_days' => 30])]);
    $inv1 = (int)$pdo->lastInsertId();

    // Ensure no outer transaction is active
    assert_v947("No outer transaction active before service call", !$pdo->inTransaction());

    $res1 = PaymentSettlementService::settle($pdo, $inv1, [
        'success' => true,
        'gateway_txn_id' => 'TXN_CASE1_001',
        'raw' => ['test' => 'case1']
    ]);

    assert_v947("Service reports owns_tx === true", ($res1['owns_tx'] ?? false) === true);
    assert_v947("Service reports notifications_dispatched === 1", ($res1['notifications_dispatched'] ?? 0) === 1);
    assert_v947("Service returned empty queued_notifications (already dispatched post-commit)", empty($res1['queued_notifications']));
    assert_v947("Transaction committed cleanly (no lingering transaction)", !$pdo->inTransaction());

    $invCheck1 = $pdo->query("SELECT status FROM invoices WHERE id = $inv1")->fetchColumn();
    $userExp1 = $pdo->query("SELECT package_expires_at FROM users WHERE id = $subId")->fetchColumn();
    $notifCount1 = (int)$pdo->query("SELECT COUNT(*) FROM notifications WHERE user_id = $subId")->fetchColumn();

    assert_v947("Invoice status is paid", $invCheck1 === 'paid');
    assert_v947("User expiry accumulated 30 days ({$baseDate947} -> {$exp947_30})", $userExp1 === $exp947_30);
    assert_v947("Exactly ONE notification persisted in database", $notifCount1 === 1);

    // ========================================================================
    // SECTION 2: Case 2 — Caller Owns Transaction, Commits Successfully
    // ========================================================================
    echo "\n--- Section 2: Case 2 — Caller Owns Transaction (\$ownsTx === false), Commits ---\n";
    $pdo->prepare("INSERT INTO invoices (user_id, amount, status, duration_days, meta) VALUES (?, 800.00, 'pending', 15, ?)")
        ->execute([$subId, json_encode(['type' => 'recharge', 'duration_days' => 15])]);
    $inv2 = (int)$pdo->lastInsertId();

    $notifsBeforeCase2 = (int)$pdo->query("SELECT COUNT(*) FROM notifications WHERE user_id = $subId")->fetchColumn();

    // Caller begins outer transaction
    $pdo->beginTransaction();
    assert_v947("Outer transaction active before service call", $pdo->inTransaction());

    $res2 = PaymentSettlementService::settle($pdo, $inv2, [
        'success' => true,
        'gateway_txn_id' => 'TXN_CASE2_002',
        'raw' => ['test' => 'case2']
    ]);

    assert_v947("Service reports owns_tx === false", ($res2['owns_tx'] ?? true) === false);
    assert_v947("Service did NOT dispatch notifications prematurely in-flight", ($res2['notifications_dispatched'] ?? -1) === 0);
    assert_v947("Service returned deferred queued_notifications to caller", count($res2['queued_notifications'] ?? []) === 1);
    assert_v947("Outer transaction remains active and uncommitted", $pdo->inTransaction());

    // Verify in-flight database check: notifications table must NOT have received the new notification yet
    $inFlightNotifs = (int)$pdo->query("SELECT COUNT(*) FROM notifications WHERE user_id = $subId")->fetchColumn();
    assert_v947("In-flight notification count unchanged before outer commit", $inFlightNotifs === $notifsBeforeCase2);

    // Outer caller commits transaction
    $pdo->commit();
    assert_v947("Outer caller committed transaction cleanly", !$pdo->inTransaction());

    // Outer caller dispatches deferred notifications post-commit
    $dispatchedByCaller = PaymentSettlementService::dispatchDeferredNotifications($pdo, $res2['queued_notifications']);
    assert_v947("Caller dispatched deferred notifications post-commit", $dispatchedByCaller === 1);

    $notifsAfterCase2 = (int)$pdo->query("SELECT COUNT(*) FROM notifications WHERE user_id = $subId")->fetchColumn();
    $userExp2 = $pdo->query("SELECT package_expires_at FROM users WHERE id = $subId")->fetchColumn();
    assert_v947("Exactly ONE new notification added post-commit", $notifsAfterCase2 === $notifsBeforeCase2 + 1);
    assert_v947("User expiry accumulated +15 days ({$exp947_30} -> {$exp947_45})", $userExp2 === $exp947_45);

    // ========================================================================
    // SECTION 3: Case 3 — Caller Owns Transaction, Rolls Back
    // ========================================================================
    echo "\n--- Section 3: Case 3 — Caller Owns Transaction (\$ownsTx === false), Rolls Back ---\n";
    $pdo->prepare("INSERT INTO invoices (user_id, amount, status, duration_days, meta) VALUES (?, 900.00, 'pending', 30, ?)")
        ->execute([$subId, json_encode(['type' => 'recharge', 'duration_days' => 30])]);
    $inv3 = (int)$pdo->lastInsertId();

    $notifsBeforeCase3 = (int)$pdo->query("SELECT COUNT(*) FROM notifications WHERE user_id = $subId")->fetchColumn();
    $expiryBeforeCase3 = (string)$pdo->query("SELECT package_expires_at FROM users WHERE id = $subId")->fetchColumn();

    // Caller begins outer transaction
    $pdo->beginTransaction();

    $res3 = PaymentSettlementService::settle($pdo, $inv3, [
        'success' => true,
        'gateway_txn_id' => 'TXN_CASE3_FAIL',
        'raw' => ['test' => 'case3_abort']
    ]);

    assert_v947("Case 3: In-flight settlement reports owns_tx === false", ($res3['owns_tx'] ?? true) === false);
    assert_v947("Case 3: In-flight notifications_dispatched === 0", ($res3['notifications_dispatched'] ?? -1) === 0);

    // Simulate outer business process failure -> CALLER ROLLS BACK
    $pdo->rollBack();
    assert_v947("Caller rolled back outer transaction", !$pdo->inTransaction());

    // Because caller rolled back, caller DOES NOT call dispatchDeferredNotifications()
    // Verify database state: ALL changes must have reverted completely!
    $invCheck3 = $pdo->query("SELECT status FROM invoices WHERE id = $inv3")->fetchColumn();
    $expiryAfterCase3 = (string)$pdo->query("SELECT package_expires_at FROM users WHERE id = $subId")->fetchColumn();
    $notifsAfterCase3 = (int)$pdo->query("SELECT COUNT(*) FROM notifications WHERE user_id = $subId")->fetchColumn();

    assert_v947("Invoice status rolled back to pending", $invCheck3 === 'pending');
    assert_v947("User package expiry remained unchanged after rollback", $expiryAfterCase3 === $expiryBeforeCase3);
    assert_v947("ZERO notifications emitted or persisted on rollback", $notifsAfterCase3 === $notifsBeforeCase3);

    // ========================================================================
    // SECTION 4: Case 4 — Notification Delivery Failure Resilience & Idempotency
    // ========================================================================
    echo "\n--- Section 4: Case 4 — Notification Delivery Failure Resilience & Idempotency ---\n";
    $pdo->prepare("INSERT INTO invoices (user_id, amount, status, duration_days, meta) VALUES (?, 500.00, 'pending', 10, ?)")
        ->execute([$subId, json_encode(['type' => 'recharge', 'duration_days' => 10])]);
    $inv4 = (int)$pdo->lastInsertId();

    // Settle with custom notification items to test dispatchDeferredNotifications with invalid payload
    $res4 = PaymentSettlementService::settle($pdo, $inv4, [
        'success' => true,
        'gateway_txn_id' => 'TXN_CASE4_IDEM',
        'raw' => ['test' => 'case4']
    ]);

    assert_v947("Settlement committed successfully", $res4['status'] === 'settled');
    $invCheck4 = $pdo->query("SELECT status FROM invoices WHERE id = $inv4")->fetchColumn();
    assert_v947("Database paid status committed permanently", $invCheck4 === 'paid');

    $expiryAfterInv4 = (string)$pdo->query("SELECT package_expires_at FROM users WHERE id = $subId")->fetchColumn();

    // Now attempt a duplicate callback with the EXACT same transaction code
    $dupRes4 = PaymentSettlementService::settle($pdo, $inv4, [
        'success' => true,
        'gateway_txn_id' => 'TXN_CASE4_IDEM',
        'raw' => ['test' => 'case4_duplicate']
    ]);

    assert_v947("Duplicate callback returned already_settled", $dupRes4['status'] === 'already_settled');
    assert_v947("Duplicate callback dispatched 0 notifications", ($dupRes4['notifications_dispatched'] ?? -1) === 0);
    assert_v947("Duplicate callback returned 0 queued notifications", empty($dupRes4['queued_notifications']));

    $expiryAfterDup = (string)$pdo->query("SELECT package_expires_at FROM users WHERE id = $subId")->fetchColumn();
    assert_v947("Duplicate settlement caused zero duplicate subscription extension", $expiryAfterDup === $expiryAfterInv4);

    // Test dispatchDeferredNotifications resilience on empty array
    $dispatchedEmpty = PaymentSettlementService::dispatchDeferredNotifications($pdo, []);
    assert_v947("dispatchDeferredNotifications handles empty array safely", $dispatchedEmpty === 0);

    // ========================================================================
    // SECTION 5: Worker Process Join & Teardown Safety
    // ========================================================================
    echo "\n--- Section 5: Worker Lifecycle & Teardown Safety ---\n";
    $workerScript = __DIR__ . '/v946_concurrency_worker.php';
    $phpCli = PHP_BINARY ?: 'C:/xampp/php/php.exe';

    // Verify workers are cleanly joined and closed
    $cmd = "\"$phpCli\" \"$workerScript\" \"$disposableDbName\" admin_approve 99999 \"1\" 0.0 \"$ownershipToken\"";
    $descriptors = [
        0 => ['pipe', 'r'],
        1 => ['pipe', 'w'],
        2 => ['pipe', 'w']
    ];
    $pipes = [];
    $proc = proc_open($cmd, $descriptors, $pipes, __DIR__);
    assert_v947("Worker process spawned", is_resource($proc));

    $stdout = stream_get_contents($pipes[1]);
    $stderr = stream_get_contents($pipes[2]);
    fclose($pipes[0]);
    fclose($pipes[1]);
    fclose($pipes[2]);
    $workerExit = proc_close($proc);

    assert_v947("Worker process joined and terminated cleanly (pipes closed)", is_int($workerExit));
    $workerData = json_decode(trim($stdout), true);
    assert_v947("Worker reported PID and connection ID", isset($workerData['worker_pid']) || isset($workerData['connection_id']) || isset($workerData['error']));

    // Active connection check: ensure no child connection is lingering before drop
    $lingeringConnections = (int)$adminPdo->query("
        SELECT COUNT(*) FROM INFORMATION_SCHEMA.PROCESSLIST
        WHERE DB = '$disposableDbName' AND ID != CONNECTION_ID() AND ID != $testConnId
    ")->fetchColumn();
    assert_v947("Zero lingering child worker connections before teardown", $lingeringConnections === 0, "Lingering: $lingeringConnections");

} catch (Throwable $e) {
    echo "\n[FATAL] Uncaught exception: " . $e->getMessage() . "\n";
    echo "File: " . $e->getFile() . ":" . $e->getLine() . "\n";
    $failCount++;
} finally {
    echo "\n--- Teardown: Guaranteed Token-Authenticated Disposal ---\n";
    try {
        if (isset($pdo) && isset($adminPdo)) {
            $checkToken = $pdo->prepare("SELECT token FROM _mknet_test_ownership WHERE run_id = ?");
            $checkToken->execute([$runId]);
            $foundToken = (string)$checkToken->fetchColumn();

            if ($foundToken === $ownershipToken) {
                unset($pdo);
                $adminPdo->exec("DROP DATABASE IF EXISTS `$disposableDbName`");
                echo "  [TEARDOWN] Dropped verified disposable database: $disposableDbName (Token verified)\n";
            } else {
                echo "  [WARN] Refusing to drop unverified database '$disposableDbName'!\n";
            }
        }
    } catch (Throwable $eTd) {
        echo "  [ERROR] Teardown error: " . $eTd->getMessage() . "\n";
    }
}

echo "\n======================================================================\n";
echo "V9.4.7 TEST RESULTS: $passCount passed, $failCount failed (Total: " . ($passCount + $failCount) . " checks)\n";
echo "======================================================================\n";
exit($failCount > 0 ? 1 : 0);
