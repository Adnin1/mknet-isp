<?php
/**
 * test_mikrotik_provisioning.php
 * Automated verification suite for MikroTik RouterOS v7 provisioning adapter.
 */

require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../includes/lib/MikrotikProvisioningService.php';

echo "=== MK Net ISP: MikroTik RouterOS Provisioning Test Suite ===\n";

$passCount = 0;
$totalCount = 0;

function assertTest(bool $condition, string $description) {
    global $passCount, $totalCount;
    $totalCount++;
    if ($condition) {
        $passCount++;
        echo "  [PASS] {$description}\n";
    } else {
        echo "  [FAIL] {$description}\n";
    }
}

// Ensure testing environment
putenv('APP_ENV=testing');
putenv('MIKROTIK_MOCK=true');

$service = new MikrotikProvisioningService($pdo, ['is_mock' => true]);

// Test 1: Enqueue Subscriber Creation
$idemKey1 = 'TEST_PROV_CREATE_' . uniqid();
$res1 = $service->enqueueAction('MK-00010099', 999, 'create_subscriber', [
    'username' => 'mk_test_user_99',
    'password' => 'SecurePass123!',
    'profile' => 'pkg_20mbps',
    'comment' => 'Automated Test Subscriber'
], $idemKey1);

assertTest($res1['status'] === 'enqueued', 'Enqueuing create_subscriber returns status=enqueued');
assertTest($res1['queue_id'] > 0, 'Enqueued task receives positive queue_id');

// Test 2: Idempotent duplicate check
$res1Dup = $service->enqueueAction('MK-00010099', 999, 'create_subscriber', [
    'username' => 'mk_test_user_99',
    'password' => 'SecurePass123!'
], $idemKey1);

assertTest($res1Dup['status'] === 'already_enqueued', 'Duplicate enqueue with identical idempotency key returns already_enqueued');
assertTest($res1Dup['queue_id'] === $res1['queue_id'], 'Duplicate enqueue references identical queue_id');

// Test 3: Process create subscriber
$exec1 = $service->processQueueItem($res1['queue_id']);
assertTest($exec1['status'] === 'success', 'Processing create_subscriber succeeds');
assertTest($exec1['result']['action'] === 'create_subscriber', 'Result action matches create_subscriber');

// Verify queue table status
$qCheck = $pdo->prepare("SELECT status, attempts, executed_at FROM provisioning_queue WHERE id = ?");
$qCheck->execute([$res1['queue_id']]);
$qRow = $qCheck->fetch(PDO::FETCH_ASSOC);
assertTest($qRow['status'] === 'completed', 'Queue row marked status=completed');
assertTest(!empty($qRow['executed_at']), 'Queue row has non-empty executed_at timestamp');

// Test 4: Re-processing completed item is a safe no-op
$exec1Re = $service->processQueueItem($res1['queue_id']);
assertTest($exec1Re['status'] === 'success' && $exec1Re['message'] === 'Already completed', 'Re-processing completed queue item returns early success');

// Test 5: Suspend subscriber workflow
$idemKey2 = 'TEST_PROV_SUSPEND_' . uniqid();
$res2 = $service->enqueueAction('MK-00010099', 999, 'suspend_subscriber', ['username' => 'mk_test_user_99'], $idemKey2);
$exec2 = $service->processQueueItem($res2['queue_id']);
assertTest($exec2['status'] === 'success', 'Processing suspend_subscriber succeeds');
assertTest($exec2['result']['disabled'] === true, 'Subscriber disabled flag set to true');

// Test 6: Restore subscriber workflow
$idemKey3 = 'TEST_PROV_RESTORE_' . uniqid();
$res3 = $service->enqueueAction('MK-00010099', 999, 'restore_subscriber', ['username' => 'mk_test_user_99'], $idemKey3);
$exec3 = $service->processQueueItem($res3['queue_id']);
assertTest($exec3['status'] === 'success', 'Processing restore_subscriber succeeds');
assertTest($exec3['result']['disabled'] === false, 'Subscriber disabled flag set to false');

// Test 7: Update speed profile workflow
$idemKey4 = 'TEST_PROV_UPDATE_' . uniqid();
$res4 = $service->enqueueAction('MK-00010099', 999, 'update_profile', [
    'username' => 'mk_test_user_99',
    'profile' => 'pkg_50mbps'
], $idemKey4);
$exec4 = $service->processQueueItem($res4['queue_id']);
assertTest($exec4['status'] === 'success', 'Processing update_profile succeeds');
assertTest($exec4['result']['profile'] === 'pkg_50mbps', 'Updated profile reflected in result');

// Test 8: Disconnect session workflow
$idemKey5 = 'TEST_PROV_DISC_' . uniqid();
$res5 = $service->enqueueAction('MK-00010099', 999, 'disconnect_session', ['username' => 'mk_test_user_99'], $idemKey5);
$exec5 = $service->processQueueItem($res5['queue_id']);
assertTest($exec5['status'] === 'success', 'Processing disconnect_session succeeds');
assertTest($exec5['result']['disconnected'] === true, 'Session disconnected confirmed');

// Test 9: Accounting / usage sync workflow
$idemKey6 = 'TEST_PROV_USAGE_' . uniqid();
$res6 = $service->enqueueAction('MK-00010099', 999, 'sync_usage', ['username' => 'mk_test_user_99'], $idemKey6);
$exec6 = $service->processQueueItem($res6['queue_id']);
assertTest($exec6['status'] === 'success', 'Processing sync_usage succeeds');
assertTest($exec6['result']['bytes_in'] > 0, 'Bytes in accounting telemetry received');

// Test 10: Invalid action rejection
$invalidThrown = false;
try {
    $service->enqueueAction('MK-00010099', 999, 'malicious_shell_drop', [], 'INVALID_KEY');
} catch (InvalidArgumentException $e) {
    $invalidThrown = true;
}
assertTest($invalidThrown, 'Invalid action name rejected with InvalidArgumentException');

// Test 11: Audit log telemetry
$auditCheck = $pdo->prepare("SELECT COUNT(*) FROM admin_audit_logs WHERE target_type = 'provisioning_queue' AND target_id = '999'");
$auditCheck->execute();
$auditCount = (int)$auditCheck->fetchColumn();
assertTest($auditCount >= 6, "Audit trail contains {$auditCount} provisioning logs (expected >= 6)");

// Cleanup test items
$pdo->exec("DELETE FROM provisioning_queue WHERE customer_id = 'MK-00010099'");
$pdo->exec("DELETE FROM admin_audit_logs WHERE target_type = 'provisioning_queue' AND target_id = '999'");

echo "\nSummary: {$passCount} / {$totalCount} assertions passed.\n";
if ($passCount === $totalCount) {
    echo "OVERALL: PASS\n";
    exit(0);
} else {
    echo "OVERALL: FAIL\n";
    exit(1);
}
