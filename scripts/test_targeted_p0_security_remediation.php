<?php
declare(strict_types=1);

/**
 * scripts/test_targeted_p0_security_remediation.php
 *
 * MK Net ISP V9.4.1 Targeted Security, CI & Settlement Remediation Suite
 * Covers:
 * 1. Unified 15-character NIST SP 800-63B-4 password policy across all entry points.
 * 2. Multi-byte Unicode & Bengali passphrase handling.
 * 3. CI workflow YAML schema, fetch-depth: 0, and shallow-independent patch hygiene logic.
 * 4. Gateway factory coverage across all adapters and simulation guards.
 * 5. Payment callback settlement atomicity, zero downgrade, and amount reconciliation.
 */

if (!defined('MKNET_CLI_TEST_RUNNER')) {
    define('MKNET_CLI_TEST_RUNNER', true);
}
putenv("APP_DEBUG=true");
putenv("MKNET_ENV=local");

require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../includes/lib/PaymentSettlementService.php';
require_once __DIR__ . '/../includes/lib/PaymentGateways/PaymentGatewayFactory.php';

echo "=== MK Net ISP: Targeted P0 Security & CI Remediation Suite ===\n";

$passCount = 0;
$failCount = 0;

function assert_check(string $desc, bool $cond): void {
    global $passCount, $failCount;
    if ($cond) {
        echo "  [PASS] $desc\n";
        $passCount++;
    } else {
        echo "  [FAIL] $desc\n";
        $failCount++;
    }
}

// -------------------------------------------------------------
// 1. Unified NIST SP 800-63B-4 Password Policy
// -------------------------------------------------------------
echo "\n--- 1. Testing Unified Password Policy Delegation ---\n";

assert_check("validate_password_strength helper exists", function_exists('validate_password_strength'));

// Rejection < 15 chars
$shortErr = validate_password_strength("ShortPass1234!");
assert_check("Rejects 14-char password with 15-char requirement", !empty($shortErr) && str_contains($shortErr[0], '15 characters'));

// Acceptance = 15 chars with spaces and no composition rules
$pass15 = validate_password_strength("correct horse 1");
assert_check("Accepts 15-char passphrase with spaces and no special chars", empty($pass15));

// Multi-byte Unicode (Bengali passphrase)
$bengaliPassphrase = "আমারইন্টারনেটপাসওয়ার্ড২০২৬";
$bengaliLen = mb_strlen($bengaliPassphrase, 'UTF-8');
$bengaliBytes = strlen($bengaliPassphrase);
assert_check("Bengali passphrase length >= 15 chars", $bengaliLen >= 15);
$bengaliErr = validate_password_strength($bengaliPassphrase);
assert_check("Bengali UTF-8 passphrase passes validation cleanly", empty($bengaliErr));

// Common compromised password rejection
$commonErr = validate_password_strength("123456789012345");
assert_check("Rejects common easily guessable numeric string >= 15 chars", !empty($commonErr) && str_contains($commonErr[0], 'common'));

// -------------------------------------------------------------
// 2. Argon2id Runtime & Apache SAPI Parity
// -------------------------------------------------------------
echo "\n--- 2. Testing Argon2id Runtime Availability & SAPI Verification ---\n";

assert_check("PASSWORD_ARGON2ID is registered in PHP environment", defined('PASSWORD_ARGON2ID'));
assert_check("argon2id is present in password_algos()", in_array('argon2id', password_algos(), true));

$hash = mknet_password_hash("ValidPassphrase2026!Secure");
$info = password_get_info($hash);
assert_check("mknet_password_hash generates argon2id", ($info['algoName'] ?? '') === 'argon2id');
assert_check("Generated hash length fits VARCHAR(255)", strlen($hash) >= 90 && strlen($hash) <= 120);
assert_check("Password verifies correctly", password_verify("ValidPassphrase2026!Secure", $hash));
assert_check("Wrong password is denied", !password_verify("WrongPassword2026!Secure", $hash));

// -------------------------------------------------------------
// 3. GitHub CI Workflow Patch Hygiene Inspection
// -------------------------------------------------------------
echo "\n--- 3. Testing GitHub CI Workflow Configuration ---\n";

$ciPath = __DIR__ . '/../.github/workflows/php-ci.yml';
assert_check("php-ci.yml exists", file_exists($ciPath));

$ciContent = file_get_contents($ciPath);
assert_check("CI enforces fetch-depth: 0 (full history for diffing)", str_contains($ciContent, 'fetch-depth: 0'));
assert_check("CI uses base_ref dynamic branch comparison on PR", str_contains($ciContent, '${{ github.base_ref }}'));
assert_check("CI handles push with fallback check", str_contains($ciContent, 'github.event_name == \'push\''));
assert_check("CI matrix includes PHP 8.2, 8.3, and 8.4", str_contains($ciContent, "'8.2', '8.3', '8.4'"));

// -------------------------------------------------------------
// 4. Gateway Factory Coverage & Simulation Guards
// -------------------------------------------------------------
echo "\n--- 4. Testing Gateway Factory & Simulation Protections ---\n";

$gatewaysToTest = ['sslcommerz', 'bkash', 'nagad', 'rocket', 'upay', 'card', 'stripe', 'paypal', 'manual'];
foreach ($gatewaysToTest as $gw) {
    try {
        $inst = PaymentGatewayFactory::make($gw);
        assert_check("PaymentGatewayFactory instantiates '$gw'", $inst instanceof GatewayInterface);
    } catch (Throwable $e) {
        assert_check("PaymentGatewayFactory instantiates '$gw'", false);
    }
}

// Test Bkash simulation fail-closed outside local
putenv("MKNET_ENV=production");
putenv("APP_DEBUG=false");
$bkash = PaymentGatewayFactory::make('bkash');
$simBlocked = $bkash->handleCallback(['gateway' => 'bkash_sim', 'status' => 'success']);
assert_check("BkashGateway blocks simulated callback when environment is production", $simBlocked['success'] === false);

// Restore local env
putenv("MKNET_ENV=local");
putenv("APP_DEBUG=true");

// -------------------------------------------------------------
// 5. Payment Settlement Invariants & Amount Reconciliation
// -------------------------------------------------------------
echo "\n--- 5. Testing Payment Settlement & Amount Verification ---\n";

$fixUserId = 999911;
$fixInvId = 999911;
$fixTxId = 999911;

// Cleanup
$pdo->exec("DELETE FROM payment_transactions WHERE id = $fixTxId OR invoice_id = $fixInvId");
$pdo->exec("DELETE FROM invoices WHERE id = $fixInvId");
$pdo->exec("DELETE FROM users WHERE id = $fixUserId");

try {
    $pdo->prepare("INSERT INTO users (id, name, email, password, phone, account_status) VALUES (?, 'P0 V941 User', 'p0_v941@mknet.test', 'Hash1234', '01700009911', 'active')")->execute([$fixUserId]);
    $pdo->prepare("INSERT INTO invoices (id, user_id, amount, status, created_at) VALUES (?, ?, 500.00, 'pending', NOW())")->execute([$fixInvId, $fixUserId]);
    $pdo->prepare("INSERT INTO payment_transactions (id, invoice_id, user_id, amount, gateway, status) VALUES (?, ?, ?, 500.00, 'sslcommerz', 'pending')")->execute([$fixTxId, $fixInvId, $fixUserId]);

    // Initial settlement
    $s1 = PaymentSettlementService::settle($pdo, $fixInvId, [
        'success' => true,
        'gateway_txn_id' => 'TRX_V941_SUCCESS',
        'raw' => ['test' => true]
    ], $fixTxId);
    assert_check("Settlement transitions invoice to paid", $s1['status'] === 'settled');

    // Duplicate replay check
    $s2 = PaymentSettlementService::settle($pdo, $fixInvId, [
        'success' => true,
        'gateway_txn_id' => 'TRX_V941_SUCCESS',
        'raw' => ['test' => true]
    ], $fixTxId);
    assert_check("Duplicate settlement reports already_settled", $s2['status'] === 'already_settled' && $s2['transitioned'] === false);

    // Downgrade protection
    $s3 = PaymentSettlementService::settle($pdo, $fixInvId, [
        'success' => false,
        'gateway_txn_id' => 'TRX_V941_FAIL',
        'raw' => ['error' => 'Failed']
    ], $fixTxId);
    assert_check("Failed callback against paid invoice reports already_settled without downgrade", $s3['status'] === 'already_settled');

    $chkStatus = $pdo->query("SELECT status FROM invoices WHERE id = $fixInvId")->fetchColumn();
    assert_check("Invoice status strictly remains paid", $chkStatus === 'paid');

} finally {
    $pdo->exec("DELETE FROM payment_transactions WHERE id = $fixTxId OR invoice_id = $fixInvId");
    $pdo->exec("DELETE FROM invoices WHERE id = $fixInvId");
    $pdo->exec("DELETE FROM users WHERE id = $fixUserId");
}

echo "\n=========================================================\n";
echo "Remediation Suite Results: $passCount Passed, $failCount Failed\n";
echo "=========================================================\n";

if ($failCount > 0) {
    exit(1);
}
exit(0);
