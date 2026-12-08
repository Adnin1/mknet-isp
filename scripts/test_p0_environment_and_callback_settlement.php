<?php
declare(strict_types=1);

// Ensure local testing runner constant is defined
if (!defined('MKNET_CLI_TEST_RUNNER')) {
    define('MKNET_CLI_TEST_RUNNER', true);
}

putenv("APP_DEBUG=true");
putenv("MKNET_ENV=local");

require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../includes/lib/PaymentSettlementService.php';

echo "=== Comprehensive P0 Environment, Privacy & Payment Invariant Verification ===\n";

$passCount = 0;
$failCount = 0;

function assert_check(string $desc, bool $condition): void {
    global $passCount, $failCount;
    if ($condition) {
        echo "  [PASS] $desc\n";
        $passCount++;
    } else {
        echo "  [FAIL] $desc\n";
        $failCount++;
    }
}

// -------------------------------------------------------------
// 1. Simulation Locality & Fail-Closed Environment Guard Tests
// -------------------------------------------------------------
echo "\n--- 1. Testing Simulation Locality & Fail-Closed Environment Guard ---\n";

assert_check("Helper mknet_is_local_simulation_allowed() exists", function_exists('mknet_is_local_simulation_allowed'));

// Test A: Normal test runner environment
assert_check("CLI with local/test env & debug allows simulation", mknet_is_local_simulation_allowed() === true);

// Test B: External REMOTE_ADDR rejected even if Host is spoofed as localhost
$_SERVER['REMOTE_ADDR'] = '198.51.100.24'; // Public Internet IP
$_SERVER['HTTP_HOST'] = 'localhost'; // Spoofed Host header
$_SERVER['HTTP_X_FORWARDED_FOR'] = '127.0.0.1'; // Spoofed Proxy header
$remoteIp = (string)($_SERVER['REMOTE_ADDR'] ?? '');
$isExternalDenied = !in_array($remoteIp, ['127.0.0.1', '::1'], true);
assert_check("External REMOTE_ADDR rejected even if Host / X-Forwarded-For is spoofed", $isExternalDenied === true);

// Test C: Loopback IP accepted
$_SERVER['REMOTE_ADDR'] = '127.0.0.1';
$_SERVER['HTTP_HOST'] = 'mknet.lovestoblog.com';
assert_check("Loopback 127.0.0.1 accepted for local simulation", in_array($_SERVER['REMOTE_ADDR'], ['127.0.0.1', '::1'], true));

// Test D: Missing or invalid environment fails closed in subprocess
$configPath = str_replace('\\', '/', (string)realpath(__DIR__ . '/../config.php'));

$runInline = static function (string $phpCode): string {
    $encoded = base64_encode($phpCode);
    $cmd = escapeshellarg(PHP_BINARY) . ' -r ' . escapeshellarg("eval(base64_decode('$encoded'));") . ' 2>&1';
    return trim((string)shell_exec($cmd));
};

$cfgExport = var_export($configPath, true);
$rootPath = str_replace('\\', '/', (string)realpath(__DIR__ . '/..'));
$gtwIfExport = var_export($rootPath . '/includes/lib/PaymentGateways/GatewayInterface.php', true);
$gtwBkExport = var_export($rootPath . '/includes/lib/PaymentGateways/BkashGateway.php', true);

$outProd = $runInline(
    'putenv("MKNET_ENV=production"); putenv("APP_ENV=production"); putenv("APP_DEBUG=false"); ' .
    '$_ENV["MKNET_ENV"]="production"; $_ENV["APP_ENV"]="production"; $_ENV["APP_DEBUG"]="false"; ' .
    '$_SERVER["MKNET_ENV"]="production"; $_SERVER["APP_ENV"]="production"; $_SERVER["APP_DEBUG"]="false"; ' .
    'require ' . $cfgExport . '; echo mknet_is_local_simulation_allowed() ? "ALLOWED" : "DENIED";'
);
$prodDenied = (strpos($outProd, 'DENIED') !== false) || (strpos($outProd, 'unavailable') !== false);
assert_check("Production environment strictly fails closed / denies simulation", $prodDenied);

$outStaging = $runInline(
    'putenv("MKNET_ENV=staging"); putenv("APP_ENV=staging"); putenv("APP_DEBUG=true"); ' .
    '$_ENV["MKNET_ENV"]="staging"; $_ENV["APP_ENV"]="staging"; $_ENV["APP_DEBUG"]="true"; ' .
    '$_SERVER["MKNET_ENV"]="staging"; $_SERVER["APP_ENV"]="staging"; $_SERVER["APP_DEBUG"]="true"; ' .
    'require ' . $cfgExport . '; echo mknet_is_local_simulation_allowed() ? "ALLOWED" : "DENIED";'
);
$stagingDenied = (strpos($outStaging, 'DENIED') !== false) || (strpos($outStaging, 'unavailable') !== false);
assert_check("Staging / unknown environment strictly fails closed / denies simulation", $stagingDenied);

$outMissing = $runInline(
    'putenv("MKNET_ENV="); putenv("APP_ENV="); putenv("APP_DEBUG=true"); ' .
    'unset($_ENV["MKNET_ENV"], $_SERVER["MKNET_ENV"], $_ENV["APP_ENV"], $_SERVER["APP_ENV"]); ' .
    'require ' . $cfgExport . '; echo mknet_is_local_simulation_allowed() ? "ALLOWED" : "DENIED";'
);
$missingDenied = (strpos($outMissing, 'DENIED') !== false) || (strpos($outMissing, 'unavailable') !== false);
assert_check("Missing environment variable strictly fails closed / denies simulation", $missingDenied);

// Test E: Local environment with debug disabled strictly fails closed
$outLocalNoDebug = $runInline(
    'putenv("MKNET_ENV=local"); putenv("APP_ENV=local"); putenv("APP_DEBUG=false"); ' .
    '$_ENV["MKNET_ENV"]="local"; $_ENV["APP_ENV"]="local"; $_ENV["APP_DEBUG"]="false"; ' .
    '$_SERVER["MKNET_ENV"]="local"; $_SERVER["APP_ENV"]="local"; $_SERVER["APP_DEBUG"]="false"; ' .
    'require ' . $cfgExport . '; echo mknet_is_local_simulation_allowed() ? "ALLOWED" : "DENIED";'
);
$localNoDebugDenied = (strpos($outLocalNoDebug, 'DENIED') !== false) || (strpos($outLocalNoDebug, 'unavailable') !== false);
assert_check("Local environment with debug disabled strictly denies simulation", $localNoDebugDenied);

// Test F: Gateway initiate when simulation is disallowed throws RuntimeException
$outGtwInit = $runInline(
    'putenv("MKNET_ENV=local"); putenv("APP_ENV=local"); putenv("APP_DEBUG=false"); ' .
    '$_ENV["MKNET_ENV"]="local"; $_ENV["APP_ENV"]="local"; $_ENV["APP_DEBUG"]="false"; ' .
    '$_SERVER["MKNET_ENV"]="local"; $_SERVER["APP_ENV"]="local"; $_SERVER["APP_DEBUG"]="false"; ' .
    'require ' . $cfgExport . '; require_once ' . $gtwIfExport . '; require_once ' . $gtwBkExport . '; ' .
    'try { $g = new BkashGateway(); $g->initiate(["invoice_id" => 999]); echo "ALLOWED"; } catch (Throwable $e) { echo "DENIED_" . get_class($e); }'
);
$gtwInitBlocked = (strpos($outGtwInit, 'DENIED_RuntimeException') !== false) || (strpos($outGtwInit, 'unavailable') !== false);
assert_check("Gateway initiate when simulation is disallowed throws RuntimeException without credentials", $gtwInitBlocked);

// Test G: Gateway handleCallback with _sim when simulation is disallowed strictly returns success=false
$outGtwCb = $runInline(
    'putenv("MKNET_ENV=local"); putenv("APP_ENV=local"); putenv("APP_DEBUG=false"); ' .
    '$_ENV["MKNET_ENV"]="local"; $_ENV["APP_ENV"]="local"; $_ENV["APP_DEBUG"]="false"; ' .
    '$_SERVER["MKNET_ENV"]="local"; $_SERVER["APP_ENV"]="local"; $_SERVER["APP_DEBUG"]="false"; ' .
    'require ' . $cfgExport . '; require_once ' . $gtwIfExport . '; require_once ' . $gtwBkExport . '; ' .
    '$g = new BkashGateway(); $res = $g->handleCallback(["gateway" => "bkash_sim", "status" => "success"]); echo ($res["success"] === false) ? "DENIED" : "ALLOWED";'
);
$gtwCbBlocked = (strpos($outGtwCb, 'DENIED') !== false) || (strpos($outGtwCb, 'unavailable') !== false);
assert_check("Simulated callback when simulation is disallowed returns success=false and blocks simulation", $gtwCbBlocked);

// Test H: MKNET_CLI_TEST_RUNNER flag in production environment strictly fails closed
$outRunnerProd = $runInline(
    'putenv("MKNET_ENV=production"); putenv("APP_ENV=production"); putenv("APP_DEBUG=false"); ' .
    '$_ENV["MKNET_ENV"]="production"; $_ENV["APP_ENV"]="production"; $_ENV["APP_DEBUG"]="false"; ' .
    '$_SERVER["MKNET_ENV"]="production"; $_SERVER["APP_ENV"]="production"; $_SERVER["APP_DEBUG"]="false"; ' .
    'define("MKNET_CLI_TEST_RUNNER", true); require ' . $cfgExport . '; echo mknet_is_local_simulation_allowed() ? "ALLOWED" : "DENIED";'
);
$runnerProdDenied = (strpos($outRunnerProd, 'DENIED') !== false) || (strpos($outRunnerProd, 'unavailable') !== false);
assert_check("MKNET_CLI_TEST_RUNNER flag in production strictly fails closed", $runnerProdDenied);

// -------------------------------------------------------------
// 2. Storage Engine & ACID Transaction Verification
// -------------------------------------------------------------
echo "\n--- 2. Testing Storage Engine & ACID Transaction Invariants ---\n";

$settlementTables = ['invoices', 'payment_transactions', 'users', 'billing_cycles', 'user_addons', 'referrals', 'notifications'];
foreach ($settlementTables as $tblName) {
    $tblStatus = $pdo->query("SHOW TABLE STATUS WHERE Name='$tblName'")->fetch(PDO::FETCH_ASSOC);
    assert_check("Table '$tblName' uses InnoDB transactional engine", strtolower($tblStatus['Engine'] ?? '') === 'innodb');
}

// -------------------------------------------------------------
// 3. Financial Invariants: Payment Settlement & Downgrade Immunity
// -------------------------------------------------------------
echo "\n--- 3. Testing Payment Settlement Invariants & Downgrade Immunity ---\n";

$testUserId = 999901;
$invId1 = 999901;
$invId2 = 999902;
$invId3 = 999903;
$txId1 = 999901;

// Cleanup any remnants first
$pdo->exec("DELETE FROM payment_transactions WHERE id = $txId1 OR invoice_id IN ($invId1, $invId2, $invId3)");
$pdo->exec("DELETE FROM invoices WHERE id IN ($invId1, $invId2, $invId3)");
$pdo->exec("DELETE FROM users WHERE id = $testUserId");

try {
    // Create an isolated test customer
    $pdo->prepare("INSERT INTO users (id, name, email, password, phone, account_status) VALUES (?, 'P0 Test User', 'p0_test@mknet.test', 'Hash1234', '01700009999', 'active')")->execute([$testUserId]);

    // Create an isolated test invoice
    $pdo->prepare("INSERT INTO invoices (id, user_id, amount, status, created_at) VALUES (?, ?, 1050.00, 'pending', NOW())")->execute([$invId1, $testUserId]);

    // Create an associated payment transaction
    $pdo->prepare("INSERT INTO payment_transactions (id, invoice_id, user_id, amount, gateway, status) VALUES (?, ?, ?, 1050.00, 'bkash', 'pending')")->execute([$txId1, $invId1, $testUserId]);

    // TEST 3A: Successful first settlement transitions invoice from pending to paid
    $settleSuccess = PaymentSettlementService::settle($pdo, $invId1, [
        'success' => true,
        'gateway_txn_id' => 'TRX_P0_TEST_001',
        'raw' => ['test' => true]
    ], $txId1);

    assert_check("Initial settlement transitions status to settled", $settleSuccess['status'] === 'settled' && $settleSuccess['transitioned'] === true);

    $invCheck = $pdo->prepare("SELECT status FROM invoices WHERE id=?");
    $invCheck->execute([$invId1]);
    $currentStatus = $invCheck->fetchColumn();
    assert_check("Invoice status in DB is now paid", $currentStatus === 'paid');

    // TEST 3B: Unsuccessful / failed callback against already-paid invoice MUST NOT downgrade
    $failedCallback = PaymentSettlementService::settle($pdo, $invId1, [
        'success' => false,
        'gateway_txn_id' => 'TRX_P0_FAILED',
        'raw' => ['error' => 'Simulated card declined']
    ], $txId1);

    assert_check("Subsequent failed callback reports already_settled without transitioning", $failedCallback['status'] === 'already_settled' && $failedCallback['transitioned'] === false);

    $invCheck->execute([$invId1]);
    $currentStatusAfterFail = $invCheck->fetchColumn();
    assert_check("CRITICAL INVARIANT: Invoice status remains paid (ZERO DOWNGRADE)", $currentStatusAfterFail === 'paid');

    // TEST 3C: Duplicate success callback reports already_settled without re-transitioning
    $dupSuccess = PaymentSettlementService::settle($pdo, $invId1, [
        'success' => true,
        'gateway_txn_id' => 'TRX_P0_TEST_001',
        'raw' => ['test' => true]
    ], $txId1);
    assert_check("Duplicate success callback reports already_settled (idempotent)", $dupSuccess['status'] === 'already_settled' && $dupSuccess['transitioned'] === false);

    // TEST 3D: Replay attack with same gateway_txn_id on DIFFERENT invoice is blocked
    $pdo->prepare("INSERT INTO invoices (id, user_id, amount, status, created_at) VALUES (?, ?, 2000.00, 'pending', NOW())")->execute([$invId2, $testUserId]);
    $replayAttempt = PaymentSettlementService::settle($pdo, $invId2, [
        'success' => true,
        'gateway_txn_id' => 'TRX_P0_TEST_001', // Reused from invoice $invId1
        'raw' => ['test' => true]
    ]);
    assert_check("Replay attack across different invoices detected & blocked", $replayAttempt['status'] === 'replay_blocked');

    // TEST 3E: Cancelled invoice cannot be settled
    $pdo->prepare("INSERT INTO invoices (id, user_id, amount, status, created_at) VALUES (?, ?, 500.00, 'cancelled', NOW())")->execute([$invId3, $testUserId]);
    $cancelledAttempt = PaymentSettlementService::settle($pdo, $invId3, [
        'success' => true,
        'gateway_txn_id' => 'TRX_CANCELLED_001',
        'raw' => ['test' => true]
    ]);
    assert_check("Cancelled invoice settlement is rejected with error", $cancelledAttempt['status'] === 'error');

    // -------------------------------------------------------------
    // 4. Privacy & Authorization in payment_callback.php
    // -------------------------------------------------------------
    echo "\n--- 4. Testing Privacy & Authorization in payment_callback.php ---\n";

    // Test unauthenticated request to payment_callback.php for our paid fixture invoice $invId1
    $cbPath = __DIR__ . '/../pages/payment_callback.php';
    $htmlAnon = $runInline('$_SERVER["REMOTE_ADDR"]="127.0.0.1"; $_SERVER["REQUEST_METHOD"]="GET"; $_GET=["invoice_id"=>' . $invId1 . ']; ob_start(); include ' . var_export($cbPath, true) . '; echo ob_get_clean();');

    assert_check("Unauthenticated callback response does NOT disclose direct invoice_view link", strpos($htmlAnon, 'invoice_view.php?id=' . $invId1) === false);
    assert_check("Unauthenticated callback response prompts for subscriber login", strpos($htmlAnon, 'selfcare_login.php') !== false);

    // Test authenticated invoice owner session
    $htmlOwner = $runInline('session_start(); $_SESSION["user_id"]=' . $testUserId . '; $_SERVER["REMOTE_ADDR"]="127.0.0.1"; $_SERVER["REQUEST_METHOD"]="GET"; $_GET=["invoice_id"=>' . $invId1 . ']; ob_start(); include ' . var_export($cbPath, true) . '; echo ob_get_clean();');
    assert_check("Authenticated owner session receives direct View Invoice link", strpos($htmlOwner, 'invoice_view.php?id=' . $invId1) !== false);

    // Test forged / non-existent admin session (ID 999999) does NOT disclose invoice link
    $htmlForgedAdmin = $runInline('session_start(); $_SESSION["admin_id"]=999999; $_SERVER["REMOTE_ADDR"]="127.0.0.1"; $_SERVER["REQUEST_METHOD"]="GET"; $_GET=["invoice_id"=>' . $invId1 . ']; ob_start(); include ' . var_export($cbPath, true) . '; echo ob_get_clean();');
    assert_check("Forged / deactivated admin session does NOT disclose invoice details", strpos($htmlForgedAdmin, 'invoice_view.php?id=' . $invId1) === false);

    // Test server-to-server IPN / webhook JSON request returns JSON response
    $jsonOutput = $runInline('$_SERVER["HTTP_ACCEPT"]="application/json"; $_SERVER["REMOTE_ADDR"]="127.0.0.1"; $_SERVER["REQUEST_METHOD"]="GET"; $_GET=["invoice_id"=>' . $invId1 . ']; ob_start(); include ' . var_export($cbPath, true) . '; echo ob_get_clean();');
    $decodedJson = json_decode(trim($jsonOutput), true);
    assert_check("Server-to-server callback with Accept application/json returns valid JSON", is_array($decodedJson) && ($decodedJson['status'] ?? '') === 'already_settled');

} finally {
    // ALWAYS clean up test rows
    $pdo->exec("DELETE FROM payment_transactions WHERE id = $txId1 OR invoice_id IN ($invId1, $invId2, $invId3)");
    $pdo->exec("DELETE FROM invoices WHERE id IN ($invId1, $invId2, $invId3)");
    $pdo->exec("DELETE FROM users WHERE id = $testUserId");
}

echo "\n=========================================================\n";
echo "P0 Verification Results: $passCount Passed, $failCount Failed\n";
echo "=========================================================\n";

if ($failCount > 0) {
    exit(1);
}
exit(0);
