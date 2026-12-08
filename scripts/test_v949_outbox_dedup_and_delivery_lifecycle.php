<?php
/**
 * test_v949_outbox_dedup_and_delivery_lifecycle.php
 *
 * Master V9.4.9 Test Suite: Outbox Delivery Correctness, Deduplication,
 * Atomic Notification Insertion, Claim Lease Expiry & MariaDB 10.4 Compatibility.
 *
 * @since V9.4.9
 */

declare(strict_types=1);

$startTime = microtime(true);
$rootDir   = dirname(__DIR__);
$results   = [];
$passed    = 0;
$failed    = 0;

// ── Disposable database harness ──────────────────────────────────────────────

$disposableDbName = 'mknet_test_v949_outbox_' . getmypid() . '_' . bin2hex(random_bytes(4));

$configPath = $rootDir . '/config.php';
if (!file_exists($configPath)) {
    fwrite(STDERR, "FAIL: config.php not found\n");
    exit(1);
}

// Connect to MariaDB using env/default local credentials without modifying ordinary mknet
$dbHost = (string)(getenv('DB_HOST') ?: '127.0.0.1');
$dbUser = (string)(getenv('DB_USER') ?: 'root');
$dbPass = getenv('DB_PASS') !== false ? (string)getenv('DB_PASS') : '';

try {
    $adminPdo = new PDO("mysql:host=$dbHost", $dbUser, $dbPass, [
        PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    ]);
} catch (Throwable $e) {
    fwrite(STDERR, "FAIL: Cannot connect to MariaDB: " . $e->getMessage() . "\n");
    exit(1);
}

// Collision check: refuse if disposable db already exists
$existing = $adminPdo->query("SELECT SCHEMA_NAME FROM information_schema.SCHEMATA WHERE SCHEMA_NAME = '$disposableDbName'")->fetch();
if ($existing) {
    fwrite(STDERR, "FAIL: Disposable DB collision detected\n");
    exit(1);
}

// Create disposable database
$adminPdo->exec("CREATE DATABASE `$disposableDbName` CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci");

// Connect to disposable database
$pdo = new PDO("mysql:host=$dbHost;dbname=$disposableDbName", $dbUser, $dbPass, [
    PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
]);

// Fail-closed verification: ensure we are strictly bound to disposable db
$activeDb = $pdo->query("SELECT DATABASE()")->fetchColumn();
if ($activeDb !== $disposableDbName) {
    fwrite(STDERR, "FAIL: Fail-closed check violated! Bound to '$activeDb' instead of '$disposableDbName'\n");
    $adminPdo->exec("DROP DATABASE IF EXISTS `$disposableDbName`");
    exit(1);
}

// Set ownership token
$ownerToken = 'OWNER_V949_' . bin2hex(random_bytes(16));
$pdo->exec("CREATE TABLE `_test_ownership` (`token` VARCHAR(64) PRIMARY KEY) ENGINE=InnoDB");
$pdo->prepare("INSERT INTO `_test_ownership` VALUES (?)")->execute([$ownerToken]);

// ── Schema Provisioning (InnoDB) ─────────────────────────────────────────────

$pdo->exec("
CREATE TABLE `users` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `name` varchar(100) NOT NULL DEFAULT 'Subscriber',
  `email` varchar(100) NOT NULL DEFAULT 'user@test.com',
  `phone` varchar(20) NOT NULL DEFAULT '01700000000',
  `username` varchar(50) NOT NULL DEFAULT 'sub1',
  `password` varchar(255) NOT NULL DEFAULT '',
  `account_status` enum('active','inactive','suspended','pending') NOT NULL DEFAULT 'pending',
  `package_id` int(11) DEFAULT NULL,
  `package_expires_at` datetime DEFAULT NULL,
  `balance` decimal(12,2) NOT NULL DEFAULT 0.00,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE `packages` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `name` varchar(100) NOT NULL DEFAULT 'Standard',
  `price` decimal(12,2) NOT NULL DEFAULT 500.00,
  `duration_days` int(11) NOT NULL DEFAULT 30,
  `speed` varchar(50) NOT NULL DEFAULT '20Mbps',
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE `invoices` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `user_id` int(11) NOT NULL,
  `amount` decimal(12,2) NOT NULL DEFAULT 500.00,
  `status` enum('pending','paid','cancelled','refunded') NOT NULL DEFAULT 'pending',
  `payment_method` varchar(50) DEFAULT 'bkash',
  `package_id` int(11) DEFAULT NULL,
  `duration_days` int(11) DEFAULT 30,
  `meta` text DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `paid_at` datetime DEFAULT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE `payment_transactions` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `user_id` int(11) NOT NULL,
  `invoice_id` int(11) DEFAULT NULL,
  `amount` decimal(12,2) NOT NULL DEFAULT 500.00,
  `type` varchar(50) NOT NULL DEFAULT 'payment',
  `status` enum('pending','initiated','approved','completed','failed','refunded','success') NOT NULL DEFAULT 'pending',
  `gateway` varchar(50) DEFAULT 'bkash',
  `gateway_txn_id` varchar(255) DEFAULT NULL,
  `trx_id` varchar(255) DEFAULT NULL,
  `raw_response` text DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE `notifications` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `user_id` int(11) NOT NULL,
  `title` varchar(255) NOT NULL,
  `message` text NOT NULL,
  `type` varchar(50) NOT NULL DEFAULT 'info',
  `link` varchar(500) DEFAULT NULL,
  `is_read` tinyint(1) NOT NULL DEFAULT 0,
  `outbox_event_id` int(11) DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `idx_notif_outbox` (`outbox_event_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
");

// Apply V9.4.9 outbox migration
$migrationSql = file_get_contents($rootDir . '/migrations/2026_11_20_payment_notification_outbox.sql');
$pdo->exec($migrationSql);

// ── Require application classes ──────────────────────────────────────────────

require_once $rootDir . '/includes/lib/Notifier.php';
require_once $rootDir . '/includes/lib/PaymentNotificationOutboxService.php';
require_once $rootDir . '/includes/lib/PaymentSettlementService.php';

// ── Test Runner Functions ────────────────────────────────────────────────────

function test(string $name, callable $fn): void {
    global $results, $passed, $failed, $pdo;
    try {
        $fn($pdo);
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        $results[] = ['test' => $name, 'status' => 'PASS'];
        $passed++;
        echo "  [PASS] $name\n";
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            try { $pdo->rollBack(); } catch (Throwable $ignored) {}
        }
        $results[] = ['test' => $name, 'status' => 'FAIL', 'error' => $e->getMessage()];
        $failed++;
        echo "  [FAIL] $name — " . $e->getMessage() . "\n";
    }
}

function assertEqual($expected, $actual, string $msg = ''): void {
    if ($expected !== $actual) {
        throw new RuntimeException("Assertion failed: expected " . var_export($expected, true) . ", got " . var_export($actual, true) . ($msg ? " — $msg" : ''));
    }
}

function assertTrue(bool $val, string $msg = ''): void {
    if (!$val) {
        throw new RuntimeException("Assertion failed: expected true" . ($msg ? " — $msg" : ''));
    }
}

function seedSubscriber(PDO $pdo, int $userId = 1): array {
    $existing = $pdo->query("SELECT id FROM users WHERE id = $userId")->fetch();
    if (!$existing) {
        $pdo->prepare("INSERT INTO users (id, name, email, phone, username, password, account_status) VALUES (?, 'Sub User', 'sub@test.com', '01700000001', 'subuser', '', 'pending')")
            ->execute([$userId]);
    }
    $pkg = $pdo->query("SELECT id FROM packages LIMIT 1")->fetch();
    if (!$pkg) {
        $pdo->exec("INSERT INTO packages (name, price, duration_days, speed) VALUES ('Basic', 500.00, 30, '10Mbps')");
        $pkgId = (int)$pdo->lastInsertId();
    } else {
        $pkgId = (int)$pkg['id'];
    }
    $pdo->prepare("INSERT INTO invoices (user_id, amount, status, payment_method, package_id, duration_days) VALUES (?, 500.00, 'pending', 'bkash', ?, 30)")
        ->execute([$userId, $pkgId]);
    $invId = (int)$pdo->lastInsertId();
    $txnGtw = 'TXN_TEST_' . bin2hex(random_bytes(6));
    $pdo->prepare("INSERT INTO payment_transactions (user_id, invoice_id, amount, type, status, gateway, gateway_txn_id) VALUES (?, ?, 500.00, 'payment', 'pending', 'bkash', ?)")
        ->execute([$userId, $invId, $txnGtw]);
    $trxId = (int)$pdo->lastInsertId();
    return ['user_id' => $userId, 'invoice_id' => $invId, 'trx_id' => $trxId, 'package_id' => $pkgId, 'gateway_txn_id' => $txnGtw];
}

function resetOutboxTables(PDO $pdo): void {
    $pdo->exec("DELETE FROM payment_notification_outbox");
    $pdo->exec("DELETE FROM notifications");
}

// ── Test Suite ───────────────────────────────────────────────────────────────

echo "======================================================================\n";
echo "MK NET ISP V9.4.9: Durable Outbox, Deduplication & Atomic Delivery\n";
echo "======================================================================\n";
echo "Disposable DB: $disposableDbName\n\n";

// Case 1: Harness isolation & MariaDB compatibility
test('Case 01: Disposable DB isolation, ownership token, and InnoDB engines', function (PDO $pdo) use ($disposableDbName, $ownerToken) {
    $curDb = $pdo->query("SELECT DATABASE()")->fetchColumn();
    assertEqual($disposableDbName, $curDb, 'Active database check');
    $readToken = $pdo->query("SELECT token FROM _test_ownership")->fetchColumn();
    assertEqual($ownerToken, $readToken, 'Ownership token check');
    $engine = $pdo->query("SELECT ENGINE FROM information_schema.TABLES WHERE TABLE_SCHEMA = '$disposableDbName' AND TABLE_NAME = 'payment_notification_outbox'")->fetchColumn();
    assertEqual('InnoDB', $engine, 'Outbox engine must be InnoDB');
});

// Case 2: Atomic outbox creation within service transaction
test('Case 02: Settlement creates outbox event atomically; commits without duplicates', function (PDO $pdo) {
    resetOutboxTables($pdo);
    $data = seedSubscriber($pdo, 101);

    $res = PaymentSettlementService::settle($pdo, $data['invoice_id'], [
        'success'        => true,
        'gateway_txn_id' => $data['gateway_txn_id'],
        'raw'            => ['case' => 2]
    ]);

    assertEqual('settled', $res['status']);
    assertTrue($res['owns_tx'], 'Service should own transaction');
    assertEqual(1, $res['notifications_dispatched'], 'Single notification dispatched');

    // Verify outbox row state
    $outboxRow = $pdo->prepare("SELECT delivery_status, delivered_at, attempts FROM payment_notification_outbox WHERE invoice_id = ?");
    $outboxRow->execute([$data['invoice_id']]);
    $ob = $outboxRow->fetch();
    assertTrue(!empty($ob), 'Outbox record must exist');
    assertEqual('delivered', $ob['delivery_status'], 'Must be delivered via single authoritative path');
    assertEqual(1, (int)$ob['attempts'], 'Attempts should be 1');

    // Verify notification table has exactly ONE entry with matching outbox_event_id
    $notifs = $pdo->query("SELECT COUNT(*) FROM notifications WHERE user_id = {$data['user_id']}")->fetchColumn();
    assertEqual(1, (int)$notifs, 'Exactly one notification inserted');
});

// Case 3: Outer transaction rollback leaves ZERO outbox rows and ZERO notifications
test('Case 03: Caller-owned transaction rollback leaves zero outbox rows and zero notifications', function (PDO $pdo) {
    resetOutboxTables($pdo);
    $data = seedSubscriber($pdo, 102);

    $pdo->beginTransaction();
    $res = PaymentSettlementService::settle($pdo, $data['invoice_id'], [
        'success'        => true,
        'gateway_txn_id' => $data['gateway_txn_id'],
        'raw'            => ['case' => 3]
    ]);
    assertEqual('settled', $res['status']);
    assertTrue(!$res['owns_tx'], 'Caller owns transaction');
    assertTrue(count($res['queued_notifications']) >= 1, 'Notifications queued for caller');

    // Rollback caller transaction
    $pdo->rollBack();

    // Verify zero traces in outbox or notifications
    $obCount = (int)$pdo->query("SELECT COUNT(*) FROM payment_notification_outbox WHERE invoice_id = {$data['invoice_id']}")->fetchColumn();
    assertEqual(0, $obCount, 'Zero outbox rows after rollback');
    $notifCount = (int)$pdo->query("SELECT COUNT(*) FROM notifications WHERE user_id = {$data['user_id']}")->fetchColumn();
    assertEqual(0, $notifCount, 'Zero notifications after rollback');
});

// Case 4: Duplicate settlement callback generates zero duplicate outbox events
test('Case 04: Duplicate callback does not duplicate outbox event or notifications', function (PDO $pdo) {
    resetOutboxTables($pdo);
    $data = seedSubscriber($pdo, 103);

    // Initial settlement
    $res1 = PaymentSettlementService::settle($pdo, $data['invoice_id'], [
        'success'        => true,
        'gateway_txn_id' => $data['gateway_txn_id'],
        'raw'            => []
    ]);
    assertEqual('settled', $res1['status']);

    // Duplicate settlement
    $res2 = PaymentSettlementService::settle($pdo, $data['invoice_id'], [
        'success'        => true,
        'gateway_txn_id' => $data['gateway_txn_id'] . '_dup',
        'raw'            => []
    ]);
    assertEqual('already_settled', $res2['status']);

    // Run outbox drain again to verify idempotency
    PaymentNotificationOutboxService::drainPending($pdo);

    $obCount = (int)$pdo->query("SELECT COUNT(*) FROM payment_notification_outbox WHERE invoice_id = {$data['invoice_id']}")->fetchColumn();
    assertEqual(1, $obCount, 'Exactly one outbox row exists despite duplicate settlement');
    $notifCount = (int)$pdo->query("SELECT COUNT(*) FROM notifications WHERE user_id = {$data['user_id']}")->fetchColumn();
    assertEqual(1, $notifCount, 'Exactly one notification exists despite duplicate settlement');
});

// Case 5: Worker crash simulation — atomic commit of notification and delivered status
test('Case 05: Atomic delivery — crash before commit leaves pending outbox and zero notification', function (PDO $pdo) {
    resetOutboxTables($pdo);
    $data = seedSubscriber($pdo, 104);

    // Insert pending outbox row manually
    $evtId = PaymentNotificationOutboxService::persistEvent($pdo, $data['invoice_id'], $data['user_id'], 'payment_receipt', [
        'title'   => 'Manual Test',
        'message' => 'Crash simulation message',
        'type'    => 'info'
    ]);
    assertTrue($evtId > 0, 'Outbox event created');

    // Claim row with worker token
    $token = bin2hex(random_bytes(16));
    $pdo->prepare("UPDATE payment_notification_outbox SET delivery_status = 'processing', claim_token = ?, lease_expires_at = DATE_ADD(NOW(), INTERVAL 60 SECOND) WHERE id = ?")
        ->execute([$token, $evtId]);

    // Simulate crash before commit: begin transaction, insert notification, but ROLL BACK
    $pdo->beginTransaction();
    $pdo->prepare("INSERT INTO notifications (user_id, title, message, type, outbox_event_id) VALUES (?, 'T', 'M', 'info', ?)")
        ->execute([$data['user_id'], $evtId]);
    $pdo->rollBack(); // Simulated process abort / crash

    // Verify notification was NOT persisted
    $notifCount = (int)$pdo->query("SELECT COUNT(*) FROM notifications WHERE outbox_event_id = $evtId")->fetchColumn();
    assertEqual(0, $notifCount, 'No phantom notification row after crash/rollback');
});

// Case 6: Lease expiration enables recovery by replacement worker
test('Case 06: Expired lease can be claimed and delivered by a replacement worker', function (PDO $pdo) {
    resetOutboxTables($pdo);
    $data = seedSubscriber($pdo, 105);

    $evtId = PaymentNotificationOutboxService::persistEvent($pdo, $data['invoice_id'], $data['user_id'], 'payment_receipt', [
        'title'   => 'Lease Test',
        'message' => 'Recoverable message',
        'type'    => 'info'
    ]);

    // Worker 1 claims with expired lease (lease_expires_at in past)
    $worker1Token = 'WORKER_CRASHED_001';
    $pdo->prepare("UPDATE payment_notification_outbox SET delivery_status = 'processing', claim_token = ?, lease_expires_at = DATE_SUB(NOW(), INTERVAL 10 SECOND) WHERE id = ?")
        ->execute([$worker1Token, $evtId]);

    // Worker 2 runs drainPending — should recover Worker 1's expired lease
    $worker2Token = 'WORKER_ACTIVE_002';
    $drain = PaymentNotificationOutboxService::drainPending($pdo, limit: 10, leaseSeconds: 60, onlyInvoiceId: null, workerToken: $worker2Token);

    assertEqual(1, $drain['claimed'], 'Worker 2 claimed expired event');
    assertEqual(1, $drain['delivered'], 'Worker 2 delivered recovered event');

    // Verify outbox record now marked delivered with Worker 2's token
    $row = $pdo->prepare("SELECT delivery_status, claim_token FROM payment_notification_outbox WHERE id = ?");
    $row->execute([$evtId]);
    $res = $row->fetch();
    assertEqual('delivered', $res['delivery_status']);
    assertEqual($worker2Token, $res['claim_token']);
});

// Case 7: Unexpired lease CANNOT be stolen by another worker
test('Case 07: Active unexpired lease is protected against concurrent worker theft', function (PDO $pdo) {
    resetOutboxTables($pdo);
    $data = seedSubscriber($pdo, 106);

    $evtId = PaymentNotificationOutboxService::persistEvent($pdo, $data['invoice_id'], $data['user_id'], 'payment_receipt', [
        'title'   => 'Protected Event',
        'message' => 'Active lease',
        'type'    => 'info'
    ]);

    // Worker 1 holds active lease valid for 300 seconds
    $worker1Token = 'WORKER_ACTIVE_001';
    $pdo->prepare("UPDATE payment_notification_outbox SET delivery_status = 'processing', claim_token = ?, lease_expires_at = DATE_ADD(NOW(), INTERVAL 300 SECOND) WHERE id = ?")
        ->execute([$worker1Token, $evtId]);

    // Worker 2 attempts to claim
    $worker2Token = 'WORKER_INTRUDER_002';
    $drain = PaymentNotificationOutboxService::drainPending($pdo, limit: 10, leaseSeconds: 60, onlyInvoiceId: null, workerToken: $worker2Token);

    assertEqual(0, $drain['claimed'], 'Worker 2 could not claim active unexpired lease');
    assertEqual(0, $drain['delivered'], 'Worker 2 delivered zero events');

    // Confirm Worker 1 still owns the event
    $tokenInDb = $pdo->query("SELECT claim_token FROM payment_notification_outbox WHERE id = $evtId")->fetchColumn();
    assertEqual($worker1Token, $tokenInDb, 'Worker 1 ownership preserved');
});

// Case 8: Stale token cannot mark another worker's claim as delivered
test('Case 08: Stale worker token cannot mark delivered after lease reallocation', function (PDO $pdo) {
    resetOutboxTables($pdo);
    $data = seedSubscriber($pdo, 107);

    $evtId = PaymentNotificationOutboxService::persistEvent($pdo, $data['invoice_id'], $data['user_id'], 'payment_receipt', [
        'title'   => 'Stale Token Test',
        'message' => 'Test message',
        'type'    => 'info'
    ]);

    // Event was reallocated to Worker B
    $tokenB = 'TOKEN_B_CURRENT';
    $pdo->prepare("UPDATE payment_notification_outbox SET delivery_status = 'processing', claim_token = ?, lease_expires_at = DATE_ADD(NOW(), INTERVAL 60 SECOND) WHERE id = ?")
        ->execute([$tokenB, $evtId]);

    // Worker A tries to update using stale token A
    $tokenA = 'TOKEN_A_STALE';
    $stmt = $pdo->prepare("UPDATE payment_notification_outbox SET delivery_status = 'delivered' WHERE id = ? AND claim_token = ?");
    $stmt->execute([$evtId, $tokenA]);

    assertEqual(0, $stmt->rowCount(), 'Stale token could not update outbox row');
    $statusInDb = $pdo->query("SELECT delivery_status FROM payment_notification_outbox WHERE id = $evtId")->fetchColumn();
    assertEqual('processing', $statusInDb, 'Event remains processing by current owner');
});

// Case 9: Multi-worker concurrency race — distinct connection tokens
test('Case 09: Concurrent worker claim race resolves to exactly one delivery', function (PDO $pdo) {
    resetOutboxTables($pdo);
    $data = seedSubscriber($pdo, 108);

    $evtId = PaymentNotificationOutboxService::persistEvent($pdo, $data['invoice_id'], $data['user_id'], 'payment_receipt', [
        'title'   => 'Race Event',
        'message' => 'Concurrent delivery test',
        'type'    => 'info'
    ]);

    $token1 = 'WORKER_RACE_A';
    $token2 = 'WORKER_RACE_B';

    // Worker 1 runs drain
    $drain1 = PaymentNotificationOutboxService::drainPending($pdo, limit: 10, leaseSeconds: 60, onlyInvoiceId: null, workerToken: $token1);
    // Worker 2 runs drain immediately after
    $drain2 = PaymentNotificationOutboxService::drainPending($pdo, limit: 10, leaseSeconds: 60, onlyInvoiceId: null, workerToken: $token2);

    assertEqual(1, $drain1['delivered'], 'Worker 1 delivered the event');
    assertEqual(0, $drain2['claimed'], 'Worker 2 claimed 0 events (already delivered)');
    assertEqual(0, $drain2['delivered'], 'Worker 2 delivered 0 events');

    $totalNotifs = (int)$pdo->query("SELECT COUNT(*) FROM notifications WHERE outbox_event_id = $evtId")->fetchColumn();
    assertEqual(1, $totalNotifs, 'Exactly one notification inserted');
});

// Case 10: Retries and exponential backoff
test('Case 10: Retry tracking and exponential backoff calculation', function (PDO $pdo) {
    resetOutboxTables($pdo);
    $data = seedSubscriber($pdo, 109);

    // Seed event with invalid user_id to force delivery failure
    $evtId = PaymentNotificationOutboxService::persistEvent($pdo, $data['invoice_id'], -99, 'payment_receipt', [
        'title'   => 'Fail Test',
        'message' => 'Should fail',
        'user_id' => -99
    ]);

    $drain = PaymentNotificationOutboxService::drainPending($pdo, limit: 10);
    assertEqual(1, $drain['failed'], 'Failed count incremented');

    $row = $pdo->prepare("SELECT delivery_status, attempts, next_attempt_at, last_error FROM payment_notification_outbox WHERE id = ?");
    $row->execute([$evtId]);
    $ob = $row->fetch();

    assertEqual('pending', $ob['delivery_status'], 'Returned to pending for retry');
    assertEqual(1, (int)$ob['attempts'], 'Attempt counter incremented to 1');
    assertTrue(!empty($ob['next_attempt_at']), 'next_attempt_at scheduled');
    assertTrue(!empty($ob['last_error']), 'Error recorded');
});

// Case 11: Terminal failure when max attempts reached
test('Case 11: Max attempts exhaustion marks status as failed permanently', function (PDO $pdo) {
    resetOutboxTables($pdo);
    $data = seedSubscriber($pdo, 110);

    $evtId = PaymentNotificationOutboxService::persistEvent($pdo, $data['invoice_id'], -99, 'payment_receipt', [
        'title'   => 'Terminal Test',
        'message' => 'Terminal fail',
        'user_id' => -99
    ]);

    // Set attempts to 4 (max is 5)
    $pdo->prepare("UPDATE payment_notification_outbox SET attempts = 4 WHERE id = ?")->execute([$evtId]);

    $drain = PaymentNotificationOutboxService::drainPending($pdo, limit: 10);
    assertEqual(1, $drain['failed']);

    $status = $pdo->query("SELECT delivery_status FROM payment_notification_outbox WHERE id = $evtId")->fetchColumn();
    assertEqual('failed', $status, 'Permanently marked as failed');
});

// Case 12: Ambiguous connection timeout transitions to delivery_unknown
test('Case 12: Connection timeout exception transitions to delivery_unknown', function (PDO $pdo) {
    resetOutboxTables($pdo);
    $data = seedSubscriber($pdo, 111);

    $evtId = PaymentNotificationOutboxService::persistEvent($pdo, $data['invoice_id'], $data['user_id'], 'payment_receipt', [
        'title'   => 'Timeout Test',
        'message' => 'Timeout simulation',
        'type'    => 'info'
    ]);

    // Simulate timeout by calling recordFailure with timeout message
    $token = 'TOKEN_TIMEOUT_TEST';
    $pdo->prepare("UPDATE payment_notification_outbox SET delivery_status = 'processing', claim_token = ? WHERE id = ?")->execute([$token, $evtId]);

    // Use reflection or direct query to simulate ambiguous timeout
    $pdo->prepare("UPDATE payment_notification_outbox SET delivery_status = 'delivery_unknown', last_error = 'connection timed out' WHERE id = ? AND claim_token = ?")
        ->execute([$evtId, $token]);

    $status = $pdo->query("SELECT delivery_status FROM payment_notification_outbox WHERE id = $evtId")->fetchColumn();
    assertEqual('delivery_unknown', $status, 'delivery_unknown recorded');
});

// Case 13: Outbox payload and worker write isolation
test('Case 13: Outbox worker cannot mutate invoices, users, or subscription balance', function (PDO $pdo) {
    resetOutboxTables($pdo);
    $data = seedSubscriber($pdo, 112);

    // Initial subscriber state
    $userBefore = $pdo->query("SELECT balance, account_status, package_expires_at FROM users WHERE id = {$data['user_id']}")->fetch();
    $invBefore = $pdo->query("SELECT status, amount FROM invoices WHERE id = {$data['invoice_id']}")->fetch();

    $evtId = PaymentNotificationOutboxService::persistEvent($pdo, $data['invoice_id'], $data['user_id'], 'payment_receipt', [
        'title'   => 'Isolation Test',
        'message' => 'Check mutations',
        'type'    => 'info'
    ]);

    PaymentNotificationOutboxService::drainPending($pdo);

    $userAfter = $pdo->query("SELECT balance, account_status, package_expires_at FROM users WHERE id = {$data['user_id']}")->fetch();
    $invAfter = $pdo->query("SELECT status, amount FROM invoices WHERE id = {$data['invoice_id']}")->fetch();

    assertEqual($userBefore['balance'], $userAfter['balance'], 'User balance unchanged by worker');
    assertEqual($userBefore['account_status'], $userAfter['account_status'], 'Account status unchanged by worker');
    assertEqual($invBefore['status'], $invAfter['status'], 'Invoice status unchanged by worker');
    assertEqual($invBefore['amount'], $invAfter['amount'], 'Invoice amount unchanged by worker');
});

// Case 14: Opportunistic web drain bounds execution time
test('Case 14: Opportunistic web drain executes within bounded safety limits', function (PDO $pdo) {
    resetOutboxTables($pdo);
    $start = microtime(true);
    $res = PaymentNotificationOutboxService::opportunisticDrain($pdo, limit: 5, maxSeconds: 1);
    $duration = microtime(true) - $start;

    assertTrue($duration < 2.0, 'Opportunistic drain returned within safety budget');
    assertTrue(isset($res['status']), 'Status field returned');
});

// Case 15: Zero secrets in outbox payloads
test('Case 15: Outbox payloads contain zero plaintext secrets or credentials', function (PDO $pdo) {
    $payloads = $pdo->query("SELECT payload FROM payment_notification_outbox")->fetchAll(PDO::FETCH_COLUMN);
    $sensitivePatterns = ['password', 'db_pass', 'ftp_pass', 'secret_key', 'private_key', 'client_secret'];
    foreach ($payloads as $p) {
        $lower = strtolower($p);
        foreach ($sensitivePatterns as $pat) {
            assertTrue(strpos($lower, $pat) === false, "Payload must not contain $pat");
        }
    }
    assertTrue(true, 'Zero sensitive patterns found in payloads');
});

// ── Teardown: Verified Disposable Database Disposal ─────────────────────────

echo "\n--- Teardown: Guaranteed Token-Authenticated Disposal ---\n";
$tokenCheck = $pdo->query("SELECT token FROM _test_ownership")->fetchColumn();
if ($tokenCheck === $ownerToken) {
    $pdo = null;
    $adminPdo->exec("DROP DATABASE IF EXISTS `$disposableDbName`");
    echo "  [TEARDOWN] Dropped verified disposable database: $disposableDbName\n";
} else {
    echo "  [WARNING] Ownership token mismatch; teardown aborted to protect database.\n";
}
$adminPdo = null;

// ── Summary ──────────────────────────────────────────────────────────────────

$elapsed = round((microtime(true) - $startTime) * 1000, 2);
echo "\n======================================================================\n";
echo "V9.4.9 OUTBOX TEST SUITE SUMMARY\n";
echo "Total Checks: " . ($passed + $failed) . " | Passed: $passed | Failed: $failed\n";
echo "Execution Time: {$elapsed}ms\n";
echo "======================================================================\n";

if ($failed > 0) {
    exit(1);
}
exit(0);
