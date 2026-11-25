<?php
/**
 * WhatsAppWebhookService.php
 *
 * Meta WhatsApp Cloud API Webhook & Outbox Management Service.
 * Implements HMAC SHA-256 payload verification, subscription challenge response,
 * idempotent event deduplication, and transactional outbound messaging.
 *
 * Reference: Meta Graph API v21.0 - Webhooks & Cloud API
 */

class WhatsAppWebhookService {
    private $pdo;
    private $verifyToken;
    private $appSecret;
    private $phoneNumberId;
    private $accessToken;
    private $apiVersion;
    private $isMock;

    public function __construct(PDO $pdo, array $config = []) {
        $this->pdo = $pdo;
        $isProd = (getenv('APP_ENV') === 'production') || (defined('APP_ENV') && APP_ENV === 'production') || (function_exists('mknet_env') && mknet_env('APP_ENV') === 'production');
        $this->verifyToken = $config['verify_token'] ?? getenv('WHATSAPP_VERIFY_TOKEN') ?: ($isProd ? '' : 'mknet_verify_token_2026');
        $this->appSecret = $config['app_secret'] ?? getenv('WHATSAPP_APP_SECRET') ?: ($isProd ? '' : 'mock_app_secret_32_bytes_len!');
        $this->phoneNumberId = $config['phone_number_id'] ?? getenv('WHATSAPP_PHONE_NUMBER_ID') ?: ($isProd ? '' : '100000000000001');
        $this->accessToken = $config['access_token'] ?? getenv('WHATSAPP_ACCESS_TOKEN') ?: '';
        $this->apiVersion = $config['api_version'] ?? getenv('WHATSAPP_API_VERSION') ?: 'v26.0';
        $this->isMock = isset($config['is_mock']) ? (bool)$config['is_mock'] : (getenv('APP_ENV') === 'testing' || empty($this->accessToken));
    }

    public function getApiVersion(): string {
        return $this->apiVersion;
    }

    /**
     * Handle Meta GET subscription challenge.
     */
    public function handleSubscriptionChallenge(array $queryParams): array {
        $mode = $queryParams['hub_mode'] ?? $queryParams['hub.mode'] ?? '';
        $token = $queryParams['hub_verify_token'] ?? $queryParams['hub.verify_token'] ?? '';
        $challenge = $queryParams['hub_challenge'] ?? $queryParams['hub.challenge'] ?? '';

        if ($mode === 'subscribe' && hash_equals($this->verifyToken, $token)) {
            return [
                'status' => 'success',
                'http_code' => 200,
                'challenge' => $challenge
            ];
        }

        return [
            'status' => 'forbidden',
            'http_code' => 403,
            'challenge' => null
        ];
    }

    /**
     * Verify HMAC-SHA256 signature from X-Hub-Signature-256 header.
     */
    public function verifySignature(string $rawPayload, ?string $signatureHeader): bool {
        if (empty($signatureHeader) || empty($this->appSecret)) {
            return false;
        }

        $parts = explode('=', $signatureHeader, 2);
        if (count($parts) !== 2 || strtolower($parts[0]) !== 'sha256') {
            return false;
        }

        $expectedHash = hash_hmac('sha256', $rawPayload, $this->appSecret);
        return hash_equals($expectedHash, $parts[1]);
    }

    /**
     * Process incoming webhook event payload.
     */
    public function processWebhookPayload(string $rawPayload, ?string $signatureHeader): array {
        if (!$this->verifySignature($rawPayload, $signatureHeader)) {
            return [
                'status' => 'error',
                'http_code' => 401,
                'message' => 'Invalid or missing X-Hub-Signature-256'
            ];
        }

        $data = json_decode($rawPayload, true);
        if (!is_array($data)) {
            return [
                'status' => 'error',
                'http_code' => 400,
                'message' => 'Malformed JSON payload'
            ];
        }

        $processedCount = 0;
        $duplicateCount = 0;

        $entries = $data['entry'] ?? [];
        foreach ($entries as $entry) {
            $changes = $entry['changes'] ?? [];
            foreach ($changes as $change) {
                $value = $change['value'] ?? [];
                $messages = $value['messages'] ?? [];
                foreach ($messages as $msg) {
                    $msgId = $msg['id'] ?? '';
                    $from = $msg['from'] ?? '';
                    $text = $msg['text']['body'] ?? '';

                    if (empty($msgId) || empty($from)) {
                        continue;
                    }

                    // Check duplicate
                    $chk = $this->pdo->prepare("SELECT id FROM whatsapp_inbound_events WHERE event_id = ?");
                    $chk->execute([$msgId]);
                    if ($chk->fetch()) {
                        $duplicateCount++;
                        continue;
                    }

                    // Store event
                    $ins = $this->pdo->prepare(
                        "INSERT INTO whatsapp_inbound_events (event_id, sender_phone, message_body, event_type, status, raw_payload, processed_at)
                         VALUES (?, ?, ?, 'message', 'processed', ?, NOW())"
                    );
                    $ins->execute([$msgId, $from, $text, $rawPayload]);
                    $processedCount++;

                    // Automated keyword routing: queue response
                    $this->routeInboundMessage($from, $text);
                }
            }
        }

        return [
            'status' => 'success',
            'http_code' => 200,
            'processed_count' => $processedCount,
            'duplicate_count' => $duplicateCount
        ];
    }

    /**
     * Intelligent keyword router for incoming messages.
     */
    private function routeInboundMessage(string $fromPhone, string $messageText): void {
        $cleanText = strtolower(trim($messageText));
        $replyText = null;

        if (strpos($cleanText, 'bill') !== false || strpos($cleanText, 'due') !== false) {
            $replyText = "MK Net Self-Care: প্রিয় গ্রাহক, আপনার বিল ও পেমেন্ট স্ট্যাটাস জানতে লগইন করুন: https://mknet.lovestoblog.com/selfcare_login.php অথবা হেল্পলাইন 01925612140 এ যোগাযোগ করুন।";
        } elseif (strpos($cleanText, 'pkg') !== false || strpos($cleanText, 'package') !== false) {
            $replyText = "MK Net প্যাকেজসমূহ: 20 Mbps (৳৫০০), 35 Mbps (৳৮০০), 50 Mbps (৳১০০০)। ৬ মাসের অগ্রিম দিলে পাচ্ছেন ১ মাস ফ্রি! বিস্তারিত: https://mknet.lovestoblog.com/packages.php";
        } elseif (strpos($cleanText, 'support') !== false || strpos($cleanText, 'help') !== false) {
            $replyText = "MK Net ২৪/৭ কাস্টমার সাপোর্ট: হটলাইন 01925612140 | WhatsApp: 01925612140। আপনার সমস্যা দ্রুত সমাধানের জন্য প্রস্তুত আমাদের সাপোর্ট টিম।";
        }

        if ($replyText !== null) {
            $this->queueOutboundMessage($fromPhone, $replyText);
        }
    }

    /**
     * Queue outbound message into whatsapp_outbox.
     */
    public function queueOutboundMessage(string $recipientPhone, string $messageBody, ?string $templateName = null): int {
        $cleanPhone = preg_replace('/[^0-9]/', '', $recipientPhone);
        $stmt = $this->pdo->prepare(
            "INSERT INTO whatsapp_outbox (recipient_phone, template_name, message_body, status, attempts, created_at)
             VALUES (?, ?, ?, 'queued', 0, NOW())"
        );
        $stmt->execute([$cleanPhone, $templateName, $messageBody]);
        return (int)$this->pdo->lastInsertId();
    }

    /**
     * Process pending items in outbound queue.
     */
    public function dispatchOutbox(int $limit = 10): array {
        $stmt = $this->pdo->prepare("SELECT * FROM whatsapp_outbox WHERE status = 'queued' ORDER BY id ASC LIMIT ?");
        $stmt->bindValue(1, $limit, PDO::PARAM_INT);
        $stmt->execute();
        $items = $stmt->fetchAll(PDO::FETCH_ASSOC);

        $sentCount = 0;
        $failedCount = 0;

        foreach ($items as $item) {
            $itemId = (int)$item['id'];
            if ($this->isMock) {
                $upd = $this->pdo->prepare("UPDATE whatsapp_outbox SET status = 'sent', sent_at = NOW(), attempts = attempts + 1 WHERE id = ?");
                $upd->execute([$itemId]);
                $sentCount++;
                continue;
            }

            // Real Meta Graph API dispatch
            $payload = [
                'messaging_product' => 'whatsapp',
                'recipient_type' => 'individual',
                'to' => $item['recipient_phone'],
                'type' => 'text',
                'text' => ['preview_url' => false, 'body' => $item['message_body']]
            ];

            $url = "https://graph.facebook.com/{$this->apiVersion}/{$this->phoneNumberId}/messages";
            $ch = curl_init($url);
            curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
            curl_setopt($ch, CURLOPT_POST, true);
            curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($payload));
            curl_setopt($ch, CURLOPT_HTTPHEADER, [
                "Authorization: Bearer {$this->accessToken}",
                "Content-Type: application/json"
            ]);
            curl_setopt($ch, CURLOPT_TIMEOUT, 10);
            $res = curl_exec($ch);
            $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
            $err = curl_error($ch);
            curl_close($ch);

            if ($code >= 200 && $code < 300) {
                $upd = $this->pdo->prepare("UPDATE whatsapp_outbox SET status = 'sent', sent_at = NOW(), attempts = attempts + 1 WHERE id = ?");
                $upd->execute([$itemId]);
                $sentCount++;
            } else {
                $upd = $this->pdo->prepare("UPDATE whatsapp_outbox SET status = 'failed', last_error = ?, attempts = attempts + 1 WHERE id = ?");
                $upd->execute(["HTTP {$code}: " . ($res ?: $err), $itemId]);
                $failedCount++;
            }
        }

        return [
            'total_inspected' => count($items),
            'sent' => $sentCount,
            'failed' => $failedCount
        ];
    }
}
