<?php
declare(strict_types=1);

/**
 * scripts/v946_concurrency_worker.php
 *
 * Dedicated worker process for MK Net ISP V9.4.6 multi-process concurrency testing.
 *
 * Usage:
 *   php v946_concurrency_worker.php <db_name> <action> <param1> <param2> <barrier_timestamp> <auth_token>
 */

$dbName = (string)($argv[1] ?? '');
$action = (string)($argv[2] ?? '');
$param1 = (int)($argv[3] ?? 0);
$param2 = (string)($argv[4] ?? '');
$barrierTime = (float)($argv[5] ?? 0.0);
$authToken = (string)($argv[6] ?? '');

// Validate database name against strict test prefix
if (!preg_match('/^mknet_test_v946_[0-9a-f]{8}$/', $dbName)) {
    echo json_encode(['error' => "Invalid test database name: $dbName"]);
    exit(1);
}

if (!defined('MKNET_CLI_TEST_RUNNER')) {
    define('MKNET_CLI_TEST_RUNNER', true);
}
putenv("APP_DEBUG=true");
putenv("MKNET_ENV=local");
putenv("MKNET_TEST_MODE=1");

require_once __DIR__ . '/../includes/lib/PaymentSettlementService.php';
require_once __DIR__ . '/../includes/lib/PaymentGateways/PaymentGatewayFactory.php';

try {
    $pdo = new PDO("mysql:host=127.0.0.1;dbname=$dbName;charset=utf8mb4", 'root', '', [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    ]);

    // Verify database connection is strictly the disposable test database
    $currentDb = (string)$pdo->query("SELECT DATABASE()")->fetchColumn();
    if ($currentDb !== $dbName) {
        echo json_encode(['error' => "Connected database ($currentDb) does not match expected test database ($dbName)"]);
        exit(1);
    }

    // Authorization verification: Validate auth token against _mknet_test_ownership
    $tokenCheck = $pdo->prepare("SELECT token FROM _mknet_test_ownership LIMIT 1");
    $tokenCheck->execute();
    $expectedToken = (string)$tokenCheck->fetchColumn();
    if ($authToken === '' || $authToken !== $expectedToken) {
        echo json_encode(['error' => 'Unauthorized worker execution: invalid or missing auth token']);
        exit(1);
    }

    $pid = getmypid();
    $connId = (int)$pdo->query("SELECT CONNECTION_ID()")->fetchColumn();

    // Synchronization barrier: Busy-wait until barrier timestamp to align race execution
    if ($barrierTime > 0.0) {
        $now = microtime(true);
        if ($barrierTime > $now) {
            $waitMicroseconds = (int)(($barrierTime - $now) * 1000000);
            if ($waitMicroseconds > 0 && $waitMicroseconds < 5000000) { // Max 5s wait
                usleep($waitMicroseconds);
            }
        }
    }

    $startTime = microtime(true);
    $result = [];

    switch ($action) {
        case 'admin_approve':
            $adminId = (int)$param2 ?: 1;
            $result = PaymentSettlementService::settleAdminManualApproval($pdo, $param1, $adminId, "admin_$adminId");
            break;

        case 'admin_reject':
            $adminId = (int)$param2 ?: 1;
            $result = PaymentSettlementService::settleAdminManualRejection($pdo, $param1, $adminId, "admin_$adminId");
            break;

        case 'settle_callback':
        case 'settle_recharge':
            $trxCode = $param2 !== '' ? $param2 : ('TXN_' . bin2hex(random_bytes(4)));
            $result = PaymentSettlementService::settle($pdo, $param1, [
                'success' => true,
                'gateway_txn_id' => $trxCode,
                'raw' => ['simulated_worker' => true, 'pid' => $pid, 'time' => time()]
            ]);
            break;

        default:
            echo json_encode(['error' => "Unknown action: $action"]);
            exit(1);
    }

    $endTime = microtime(true);
    $durationMs = round(($endTime - $startTime) * 1000, 2);

    echo json_encode([
        'worker_pid' => $pid,
        'connection_id' => $connId,
        'action' => $action,
        'start_time' => $startTime,
        'end_time' => $endTime,
        'duration_ms' => $durationMs,
        'result' => $result
    ]);
    exit(0);

} catch (Throwable $e) {
    echo json_encode([
        'worker_pid' => getmypid(),
        'connection_id' => isset($connId) ? $connId : 0,
        'action' => $action,
        'error' => $e->getMessage(),
        'exception_class' => get_class($e)
    ]);
    exit(1);
}
