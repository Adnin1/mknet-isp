<?php
/**
 * api/whatsapp_webhook.php
 * Meta WhatsApp Cloud API Webhook Entrypoint.
 */

require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../includes/lib/WhatsAppWebhookService.php';

header('Content-Type: application/json; charset=utf-8');

$service = new WhatsAppWebhookService($pdo);

if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    $res = $service->handleSubscriptionChallenge($_GET);
    http_response_code($res['http_code']);
    if ($res['status'] === 'success') {
        echo $res['challenge'];
    } else {
        echo json_encode(['error' => 'Verification failed']);
    }
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $rawPayload = file_get_contents('php://input');
    $sigHeader = $_SERVER['HTTP_X_HUB_SIGNATURE_256'] ?? null;

    $res = $service->processWebhookPayload($rawPayload, $sigHeader);
    http_response_code($res['http_code']);
    echo json_encode($res);
    exit;
}

http_response_code(405);
echo json_encode(['error' => 'Method not allowed']);
exit;
