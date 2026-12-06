<?php
/**
 * test_whatsapp_webhook.php
 * Automated verification suite for Meta WhatsApp Cloud API webhooks & outbox.
 */

require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../includes/lib/WhatsAppWebhookService.php';

echo "=== MK Net ISP: WhatsApp Cloud API Webhook Test Suite ===\n";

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

$secret = 'test_secret_for_suite_32_bytes!';
$token = 'test_verify_token_123';
$service = new WhatsAppWebhookService($pdo, [
    'verify_token' => $token,
    'app_secret' => $secret,
    'api_version' => 'v26.0',
    'is_mock' => true
]);

assertTest($service->getApiVersion() === 'v26.0', 'Meta Graph API v26.0 configured as active endpoint version');

// Test 1: GET Challenge with correct token
$challenge = 'CHALLENGE_STRING_12345';
$res1 = $service->handleSubscriptionChallenge([
    'hub.mode' => 'subscribe',
    'hub.verify_token' => $token,
    'hub.challenge' => $challenge
]);
assertTest($res1['status'] === 'success' && $res1['challenge'] === $challenge, 'GET challenge with valid verify_token returns matching challenge');

// Test 2: GET Challenge with incorrect token
$res2 = $service->handleSubscriptionChallenge([
    'hub.mode' => 'subscribe',
    'hub.verify_token' => 'wrong_token',
    'hub.challenge' => $challenge
]);
assertTest($res2['status'] === 'forbidden' && $res2['http_code'] === 403, 'GET challenge with invalid token rejected with 403 Forbidden');

// Test 3: POST signature validation
$testMsgId = 'wamid.HBgLTEST' . uniqid();
$payloadArray = [
    'entry' => [
        [
            'changes' => [
                [
                    'value' => [
                        'messages' => [
                            [
                                'id' => $testMsgId,
                                'from' => '8801925612140',
                                'text' => ['body' => 'I want to know my bill due']
                            ]
                        ]
                    ]
                ]
            ]
        ]
    ]
];
$rawPayload = json_encode($payloadArray);
$correctSignature = 'sha256=' . hash_hmac('sha256', $rawPayload, $secret);

$res3 = $service->processWebhookPayload($rawPayload, $correctSignature);
assertTest($res3['status'] === 'success' && $res3['processed_count'] === 1, 'POST payload with valid HMAC-SHA256 signature processed successfully');

// Verify stored in DB
$chkDb = $pdo->prepare("SELECT id, sender_phone, message_body FROM whatsapp_inbound_events WHERE event_id = ?");
$chkDb->execute([$testMsgId]);
$dbRow = $chkDb->fetch(PDO::FETCH_ASSOC);
assertTest(!empty($dbRow) && $dbRow['sender_phone'] === '8801925612140', 'Inbound event stored accurately in whatsapp_inbound_events');

// Test 4: Idempotent duplicate check
$res4 = $service->processWebhookPayload($rawPayload, $correctSignature);
assertTest($res4['status'] === 'success' && $res4['duplicate_count'] === 1 && $res4['processed_count'] === 0, 'Duplicate event is gracefully deduplicated with 0 reprocessing');

// Test 5: Forged/Tampered signature rejection
$tamperedSignature = 'sha256=' . hash_hmac('sha256', $rawPayload . 'tampered', $secret);
$res5 = $service->processWebhookPayload($rawPayload, $tamperedSignature);
assertTest($res5['status'] === 'error' && $res5['http_code'] === 401, 'Tampered HMAC signature rejected with 401 Unauthorized');

// Test 6: Missing signature rejection
$res6 = $service->processWebhookPayload($rawPayload, null);
assertTest($res6['status'] === 'error' && $res6['http_code'] === 401, 'Missing signature header rejected with 401 Unauthorized');

// Test 7: Verify automated response queued in whatsapp_outbox
$outCheck = $pdo->prepare("SELECT id, message_body, status FROM whatsapp_outbox WHERE recipient_phone = '8801925612140' AND status = 'queued'");
$outCheck->execute();
$outRow = $outCheck->fetch(PDO::FETCH_ASSOC);
assertTest(!empty($outRow), 'Inbound bill inquiry successfully queued automatic Self-Care response in whatsapp_outbox');

// Test 8: Dispatch outbox
$dispatchRes = $service->dispatchOutbox(5);
assertTest($dispatchRes['sent'] >= 1, 'Dispatching outbox successfully marked messages as sent');

// Cleanup test items
$pdo->exec("DELETE FROM whatsapp_inbound_events WHERE event_id = '{$testMsgId}'");
$pdo->exec("DELETE FROM whatsapp_outbox WHERE recipient_phone = '8801925612140'");

echo "\nSummary: {$passCount} / {$totalCount} assertions passed.\n";
if ($passCount === $totalCount) {
    echo "OVERALL: PASS\n";
    exit(0);
} else {
    echo "OVERALL: FAIL\n";
    exit(1);
}
