<?php
/**
 * test_recurring_payments.php
 * Automated verification suite for recurring payment tokenization & dunning.
 */

require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../includes/lib/RecurringPaymentService.php';

echo "=== MK Net ISP: Recurring Payment Tokenization Test Suite ===\n";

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

$service = new RecurringPaymentService($pdo);

// Test 1: Register mandate with masked card
$res1 = $service->registerMandate(
    777,
    'sslcommerz',
    'tok_vault_ref_9876543210',
    '**** **** **** 4242',
    'Visa',
    '12/28',
    ['ip_address' => '103.145.10.5', 'user_agent' => 'Mozilla/5.0 Test']
);
assertTest($res1['status'] === 'active', 'Mandate registered with status=active');
assertTest(strpos($res1['mandate_ref'], 'MND_SSLCOMMERZ_') === 0, 'Mandate reference correctly formatted');

$mandateId = $res1['mandate_id'];

// Test 2: Forbid raw card storage (PCI-DSS ASVS invariant)
$rawCardDetected = false;
try {
    $service->registerMandate(
        777,
        'sslcommerz',
        'tok_invalid',
        '4111111111114242', // raw 16-digit Visa
        'Visa',
        '12/28',
        []
    );
} catch (InvalidArgumentException $e) {
    $rawCardDetected = true;
}
assertTest($rawCardDetected, 'Raw PAN card number strictly rejected with InvalidArgumentException (PCI-DSS compliance)');

// Test 3: Process recurring billing attempt
$billRes1 = $service->processRecurringBilling($mandateId, 5001, 800.00);
assertTest($billRes1['status'] === 'success', 'First recurring billing attempt succeeds');
assertTest(!empty($billRes1['gateway_trx_id']), 'Gateway transaction ID populated');

// Test 4: Duplicate billing attempt for already settled invoice
$billResDup = $service->processRecurringBilling($mandateId, 5001, 800.00);
assertTest($billResDup['status'] === 'already_settled', 'Duplicate charge attempt for settled invoice returns already_settled');

// Test 5: Revoke mandate
$revokeRes = $service->revokeMandate($mandateId, 777, 'User cancelled auto-renewal');
assertTest($revokeRes['status'] === 'revoked', 'Customer successfully revokes active mandate');

// Test 6: Billing against revoked mandate is rejected
$billRevoked = $service->processRecurringBilling($mandateId, 5002, 800.00);
assertTest($billRevoked['status'] === 'failed' && strpos($billRevoked['message'], 'inactive') !== false, 'Billing against revoked mandate is rejected');

// Test 7: Audit log trail
$audStmt = $pdo->prepare("SELECT COUNT(*) FROM admin_audit_logs WHERE target_type = 'recurring_mandates' AND target_id = '777'");
$audStmt->execute();
$audCount = (int)$audStmt->fetchColumn();
assertTest($audCount >= 3, "Audit trail contains {$audCount} recurring mandate logs (expected >= 3)");

// Cleanup test records
$pdo->exec("DELETE FROM recurring_billing_attempts WHERE mandate_id = {$mandateId}");
$pdo->exec("DELETE FROM recurring_payment_mandates WHERE id = {$mandateId}");
$pdo->exec("DELETE FROM admin_audit_logs WHERE target_type = 'recurring_mandates' AND target_id = '777'");

echo "\nSummary: {$passCount} / {$totalCount} assertions passed.\n";
if ($passCount === $totalCount) {
    echo "OVERALL: PASS\n";
    exit(0);
} else {
    echo "OVERALL: FAIL\n";
    exit(1);
}
