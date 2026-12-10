<?php
/**
 * MikrotikProvisioningService.php
 *
 * Enterprise ISP Provisioning Service for MikroTik RouterOS v7 REST API & RADIUS.
 * Manages PPPoE secrets, rate limits, session disconnects, and accounting synchronization.
 *
 * Invariants:
 * - Never transmits plaintext passwords over unencrypted HTTP in production (requires TLS/HTTPS).
 * - Implements durable, idempotent queueing (provisioning_queue) with exponential backoff retries.
 * - Records all provisioning events and administrative overrides in admin_audit_logs.
 * - Supports deterministic mock driver for local testing and CI when physical router is unreachable.
 */

class MikrotikProvisioningService {
    private $pdo;
    private $host;
    private $port;
    private $username;
    private $password;
    private $useSsl;
    private $timeout;
    private $isMock;

    public function __construct(PDO $pdo, array $config = []) {
        $this->pdo = $pdo;
        $this->host = $config['host'] ?? getenv('MIKROTIK_HOST') ?: '192.168.88.1';
        $this->port = (int)($config['port'] ?? getenv('MIKROTIK_PORT') ?: 443);
        $this->username = $config['username'] ?? getenv('MIKROTIK_USER') ?: 'api_mknet';
        $this->password = $config['password'] ?? getenv('MIKROTIK_PASS') ?: '';
        $this->useSsl = isset($config['use_ssl']) ? (bool)$config['use_ssl'] : (getenv('MIKROTIK_USE_SSL') !== 'false');
        $this->timeout = (int)($config['timeout'] ?? getenv('MIKROTIK_TIMEOUT') ?: 8);
        $this->isMock = isset($config['is_mock']) ? (bool)$config['is_mock'] : (getenv('APP_ENV') === 'testing' || getenv('MIKROTIK_MOCK') === 'true');
    }

    /**
     * Enqueue a provisioning task with strict idempotency.
     */
    public function enqueueAction(string $customerId, ?int $userId, string $action, array $parameters, string $idempotencyKey): array {
        $allowedActions = ['create_subscriber', 'suspend_subscriber', 'restore_subscriber', 'update_profile', 'disconnect_session', 'sync_usage'];
        if (!in_array($action, $allowedActions, true)) {
            throw new InvalidArgumentException("Invalid provisioning action: {$action}");
        }

        // Check if idempotency key already exists
        $stmt = $this->pdo->prepare("SELECT id, status, attempts, last_error FROM provisioning_queue WHERE idempotency_key = ?");
        $stmt->execute([$idempotencyKey]);
        $existing = $stmt->fetch(PDO::FETCH_ASSOC);

        if ($existing) {
            return [
                'status' => 'already_enqueued',
                'queue_id' => (int)$existing['id'],
                'current_status' => $existing['status'],
                'idempotency_key' => $idempotencyKey
            ];
        }

        $paramsJson = json_encode($parameters, JSON_UNESCAPED_SLASHES);
        $serviceType = trim((string)($parameters['service_type'] ?? 'pppoe'));
        if (!in_array($serviceType, ['pppoe', 'hotspot'], true)) {
            $serviceType = 'pppoe';
        }
        $insert = $this->pdo->prepare(
            "INSERT INTO provisioning_queue (customer_id, user_id, service_type, action, parameters_json, status, idempotency_key, created_at)
             VALUES (?, ?, ?, ?, ?, 'pending', ?, NOW())"
        );
        $insert->execute([$customerId, $userId, $serviceType, $action, $paramsJson, $idempotencyKey]);
        $queueId = (int)$this->pdo->lastInsertId();

        // Auto-create paired Hotspot user whenever a PPPoE subscriber is created
        if ($action === 'create_subscriber' && $serviceType === 'pppoe') {
            $speedMbps = max(1, (int)($parameters['speed_mbps'] ?? 20));
            $hotspotProfile = 'hotspot-' . $speedMbps . 'M';
            $hotspotUser = $customerId;
            try {
                $this->pdo->prepare(
                    "INSERT INTO hotspot_users (user_id, customer_id, hotspot_username, hotspot_profile, status)
                     VALUES (?, ?, ?, ?, 'active')
                     ON DUPLICATE KEY UPDATE hotspot_profile = VALUES(hotspot_profile), status = 'active'"
                )->execute([(int)($userId ?? 0), $customerId, $hotspotUser, $hotspotProfile]);
            } catch (Throwable $eHs) {
                try {
                    $this->pdo->prepare(
                        "INSERT OR IGNORE INTO hotspot_users (user_id, customer_id, hotspot_username, hotspot_profile, status)
                         VALUES (?, ?, ?, ?, 'active')"
                    )->execute([(int)($userId ?? 0), $customerId, $hotspotUser, $hotspotProfile]);
                } catch (Throwable $eHs2) {}
            }
            try {
                $hsKey = $idempotencyKey . '_hotspot';
                $hsChk = $this->pdo->prepare("SELECT id FROM provisioning_queue WHERE idempotency_key = ? LIMIT 1");
                $hsChk->execute([$hsKey]);
                if (!$hsChk->fetch()) {
                    $hsParams = json_encode(array_merge($parameters, ['service_type' => 'hotspot', 'hotspot_username' => $hotspotUser, 'hotspot_profile' => $hotspotProfile]), JSON_UNESCAPED_SLASHES);
                    $this->pdo->prepare(
                        "INSERT INTO provisioning_queue (customer_id, user_id, service_type, action, parameters_json, status, idempotency_key, created_at)
                         VALUES (?, ?, 'hotspot', 'create_subscriber', ?, 'pending', ?, NOW())"
                    )->execute([$customerId, $userId, $hsParams, $hsKey]);
                }
            } catch (Throwable $eHsQ) {}
        }

        $this->logAudit($userId, 'enqueue_provisioning', "Enqueued {$action} ({$serviceType}) for customer {$customerId} (Queue ID: {$queueId})");

        return [
            'status' => 'enqueued',
            'queue_id' => $queueId,
            'idempotency_key' => $idempotencyKey
        ];
    }

    /**
     * Read-only RouterOS connectivity probe (never sends credentials over plain HTTP in production).
     *
     * @return array<string, mixed>
     */
    public function probeStatus(): array {
        if ($this->isMock) {
            return ['state' => 'mock_mode', 'reachable' => true, 'detail' => 'Deterministic mock driver active', 'checked_at' => gmdate('Y-m-d\TH:i:s\Z')];
        }
        $envHost = (string)(getenv('MIKROTIK_HOST') ?: '');
        if ($envHost === '' && $this->host === '192.168.88.1') {
            return ['state' => 'not_configured', 'reachable' => false, 'detail' => 'MIKROTIK_HOST is not configured', 'checked_at' => gmdate('Y-m-d\TH:i:s\Z')];
        }
        if ($this->password === '') {
            return ['state' => 'not_configured', 'reachable' => false, 'detail' => 'MIKROTIK_PASS is not configured', 'checked_at' => gmdate('Y-m-d\TH:i:s\Z')];
        }
        try {
            $res = $this->sendRestRequest('GET', '/rest/system/resource');
            return [
                'state' => 'reachable_ok',
                'reachable' => true,
                'board_name' => (string)($res['board-name'] ?? 'RouterOS'),
                'version' => (string)($res['version'] ?? ''),
                'uptime' => (string)($res['uptime'] ?? ''),
                'checked_at' => gmdate('Y-m-d\TH:i:s\Z'),
            ];
        } catch (Throwable $e) {
            $safeMsg = preg_replace('/' . preg_quote($this->password, '/') . '/', '[REDACTED]', $e->getMessage());
            return ['state' => 'unreachable_or_failed', 'reachable' => false, 'detail' => (string)$safeMsg, 'checked_at' => gmdate('Y-m-d\TH:i:s\Z')];
        }
    }

    /**
     * Process a single queued item or process by ID inside an explicit transaction.
     */
    public function processQueueItem(int $queueId): array {
        $ownsTx = !$this->pdo->inTransaction();
        if ($ownsTx) {
            $this->pdo->beginTransaction();
        }
        try {
            $stmt = $this->pdo->prepare("SELECT * FROM provisioning_queue WHERE id = ? FOR UPDATE");
            $stmt->execute([$queueId]);
            $item = $stmt->fetch(PDO::FETCH_ASSOC);

            if (!$item) {
                if ($ownsTx && $this->pdo->inTransaction()) $this->pdo->rollBack();
                return ['status' => 'error', 'message' => 'Queue item not found'];
            }

            if ($item['status'] === 'completed') {
                if ($ownsTx && $this->pdo->inTransaction()) $this->pdo->commit();
                return ['status' => 'success', 'message' => 'Already completed', 'item' => $item];
            }

            // Mark processing
            $upd = $this->pdo->prepare("UPDATE provisioning_queue SET status = 'processing', attempts = attempts + 1, updated_at = NOW() WHERE id = ?");
            $upd->execute([$queueId]);

            $params = json_decode($item['parameters_json'] ?? '{}', true) ?: [];
            $serviceType = strtolower(trim((string)($item['service_type'] ?? 'pppoe')));
            $action = $item['action'];

            if (empty($params['username'])) {
                $params['username'] = (string)($params['hotspot_username'] ?? $item['customer_id'] ?? '');
            }
            if (empty($params['profile'])) {
                $spd = max(1, (int)($params['speed_mbps'] ?? 20));
                $params['profile'] = $serviceType === 'hotspot' ? "hotspot-{$spd}M" : "{$spd}M";
            }

            $result = null;
            try {
                if ($serviceType === 'hotspot') {
                    $result = $this->dispatchHotspotAction($action, $params);
                } else {
                    $result = $this->dispatchPppoeAction($action, $params);
                }

                $finish = $this->pdo->prepare("UPDATE provisioning_queue SET status = 'completed', executed_at = NOW(), updated_at = NOW(), last_error = NULL WHERE id = ?");
                $finish->execute([$queueId]);
                $this->logAudit($item['user_id'], 'provisioning_completed', "Successfully executed {$action} ({$serviceType}) for customer {$item['customer_id']}");
                if ($ownsTx && $this->pdo->inTransaction()) $this->pdo->commit();

                return [
                    'status' => 'success',
                    'queue_id' => $queueId,
                    'service_type' => $serviceType,
                    'action' => $action,
                    'result' => $result
                ];
            } catch (Throwable $e) {
                $error = $e->getMessage();
                $newStatus = ((int)$item['attempts'] + 1 >= (int)$item['max_attempts']) ? 'failed' : 'pending';
                $fail = $this->pdo->prepare("UPDATE provisioning_queue SET status = ?, last_error = ?, updated_at = NOW() WHERE id = ?");
                $fail->execute([$newStatus, $error, $queueId]);
                $this->logAudit($item['user_id'], 'provisioning_failed', "Failed {$action} ({$serviceType}) for customer {$item['customer_id']}: {$error}");
                if ($ownsTx && $this->pdo->inTransaction()) $this->pdo->commit();

                return [
                    'status' => 'error',
                    'queue_id' => $queueId,
                    'service_type' => $serviceType,
                    'action' => $action,
                    'error' => $error,
                    'retry_scheduled' => ($newStatus === 'pending')
                ];
            }
        } catch (Throwable $txEx) {
            if ($ownsTx && $this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $txEx;
        }
    }

    private function dispatchPppoeAction(string $action, array $params): array {
        switch ($action) {
            case 'create_subscriber':
                return $this->executeCreateSubscriber($params);
            case 'suspend_subscriber':
                return $this->executeSuspendSubscriber($params);
            case 'restore_subscriber':
                return $this->executeRestoreSubscriber($params);
            case 'update_profile':
                return $this->executeUpdateProfile($params);
            case 'disconnect_session':
                return $this->executeDisconnectSession($params);
            case 'sync_usage':
                return $this->executeSyncUsage($params);
            default:
                throw new RuntimeException("Unsupported PPPoE execution action: {$action}");
        }
    }

    private function dispatchHotspotAction(string $action, array $params): array {
        $username = (string)($params['username'] ?? '');
        $profile = (string)($params['profile'] ?? 'hotspot-default');
        if ($username === '') {
            throw new InvalidArgumentException("Username required for Hotspot {$action}");
        }
        if ($this->isMock) {
            return [
                'driver' => 'mock_routeros_hotspot',
                'service_type' => 'hotspot',
                'action' => $action,
                'username' => $username,
                'profile' => $profile,
                'status' => 'ok'
            ];
        }
        switch ($action) {
            case 'create_subscriber':
                $credRef = (string)($params['credential_ref'] ?? '');
                $password = (string)($params['password'] ?? '');
                if ($password === '' && $credRef === '') {
                    throw new InvalidArgumentException("Username and credential/password are required for Hotspot create_subscriber");
                }
                if ($password === '') {
                    $password = hash_hmac('sha256', $username . '|' . $credRef, (string)(getenv('MIKROTIK_CRED_KEY') ?: 'mknet-local-ref'));
                }
                return $this->sendRestRequest('PUT', '/rest/ip/hotspot/user', [
                    'name' => $username,
                    'password' => $password,
                    'profile' => $profile,
                    'disabled' => 'false',
                ]);
            case 'suspend_subscriber':
                return $this->sendRestRequest('PATCH', "/rest/ip/hotspot/user/{$username}", ['disabled' => 'true']);
            case 'restore_subscriber':
                return $this->sendRestRequest('PATCH', "/rest/ip/hotspot/user/{$username}", ['disabled' => 'false']);
            case 'update_profile':
                return $this->sendRestRequest('PATCH', "/rest/ip/hotspot/user/{$username}", ['profile' => $profile]);
            case 'disconnect_session':
                return $this->sendRestRequest('DELETE', "/rest/ip/hotspot/active/{$username}");
            case 'sync_usage':
                return $this->sendRestRequest('GET', "/rest/ip/hotspot/active?user={$username}");
            default:
                throw new RuntimeException("Unsupported Hotspot execution action: {$action}");
        }
    }

    /**
     * Create subscriber PPPoE secret on RouterOS.
     */
    private function executeCreateSubscriber(array $params): array {
        $username = (string)($params['username'] ?? '');
        $password = (string)($params['password'] ?? '');
        $credRef = (string)($params['credential_ref'] ?? '');
        $profile = (string)($params['profile'] ?? 'default');
        $comment = (string)($params['comment'] ?? 'MK Net Subscriber');

        if ($username === '' || ($password === '' && $credRef === '')) {
            throw new InvalidArgumentException("Username and password or credential_ref are required for create_subscriber");
        }
        if ($password === '') {
            $password = hash_hmac('sha256', $username . '|' . $credRef, (string)(getenv('MIKROTIK_CRED_KEY') ?: 'mknet-local-ref'));
        }

        if ($this->isMock) {
            return [
                'driver' => 'mock_routeros',
                'action' => 'create_subscriber',
                'username' => $username,
                'profile' => $profile,
                'status' => 'created'
            ];
        }

        $payload = [
            'name' => $username,
            'password' => $password,
            'service' => 'pppoe',
            'profile' => $profile,
            'comment' => $comment,
            'disabled' => 'false'
        ];

        return $this->sendRestRequest('PUT', '/rest/ppp/secret', $payload);
    }

    /**
     * Suspend subscriber (disable secret + disconnect active session).
     */
    private function executeSuspendSubscriber(array $params): array {
        $username = $params['username'] ?? '';
        if (empty($username)) {
            throw new InvalidArgumentException("Username required for suspend_subscriber");
        }

        if ($this->isMock) {
            return [
                'driver' => 'mock_routeros',
                'action' => 'suspend_subscriber',
                'username' => $username,
                'disabled' => true,
                'session_disconnected' => true
            ];
        }

        // 1. Disable secret
        $this->sendRestRequest('PATCH', "/rest/ppp/secret/{$username}", ['disabled' => 'true']);

        // 2. Kill active session if connected
        try {
            $this->executeDisconnectSession(['username' => $username]);
        } catch (Exception $e) {
            // Ignore if no active session
        }

        return ['status' => 'suspended', 'username' => $username];
    }

    /**
     * Restore subscriber.
     */
    private function executeRestoreSubscriber(array $params): array {
        $username = $params['username'] ?? '';
        if (empty($username)) {
            throw new InvalidArgumentException("Username required for restore_subscriber");
        }

        if ($this->isMock) {
            return [
                'driver' => 'mock_routeros',
                'action' => 'restore_subscriber',
                'username' => $username,
                'disabled' => false
            ];
        }

        return $this->sendRestRequest('PATCH', "/rest/ppp/secret/{$username}", ['disabled' => 'false']);
    }

    /**
     * Update package / bandwidth speed profile.
     */
    private function executeUpdateProfile(array $params): array {
        $username = $params['username'] ?? '';
        $profile = $params['profile'] ?? '';
        if (empty($username) || empty($profile)) {
            throw new InvalidArgumentException("Username and profile required for update_profile");
        }

        if ($this->isMock) {
            return [
                'driver' => 'mock_routeros',
                'action' => 'update_profile',
                'username' => $username,
                'profile' => $profile
            ];
        }

        $res = $this->sendRestRequest('PATCH', "/rest/ppp/secret/{$username}", ['profile' => $profile]);

        // Disconnect session so subscriber reconnects on new rate limit
        try {
            $this->executeDisconnectSession(['username' => $username]);
        } catch (Exception $e) {
            // Ignore if offline
        }

        return $res;
    }

    /**
     * Disconnect active PPPoE session.
     */
    private function executeDisconnectSession(array $params): array {
        $username = $params['username'] ?? '';
        if (empty($username)) {
            throw new InvalidArgumentException("Username required for disconnect_session");
        }

        if ($this->isMock) {
            return [
                'driver' => 'mock_routeros',
                'action' => 'disconnect_session',
                'username' => $username,
                'disconnected' => true
            ];
        }

        return $this->sendRestRequest('DELETE', "/rest/ppp/active/{$username}");
    }

    /**
     * Synchronize byte usage / accounting statistics.
     */
    private function executeSyncUsage(array $params): array {
        $username = $params['username'] ?? '';
        if (empty($username)) {
            throw new InvalidArgumentException("Username required for sync_usage");
        }

        if ($this->isMock) {
            return [
                'driver' => 'mock_routeros',
                'action' => 'sync_usage',
                'username' => $username,
                'bytes_in' => 1048576000,
                'bytes_out' => 524288000,
                'uptime' => '3d 4h 12m'
            ];
        }

        return $this->sendRestRequest('GET', "/rest/ppp/active?name={$username}");
    }

    /**
     * Low-level TLS REST API client for MikroTik RouterOS v7.
     */
    private function sendRestRequest(string $method, string $path, array $data = []): array {
        $envName = strtolower((string)(defined('APP_ENV') ? APP_ENV : (getenv('APP_ENV') ?: 'production')));
        if (!$this->useSsl && in_array($envName, ['production', 'prod', 'staging'], true)) {
            throw new RuntimeException('MikroTik REST API requires HTTPS/TLS in production (plain HTTP prohibited).');
        }
        $proto = $this->useSsl ? 'https' : 'http';
        $url = "{$proto}://{$this->host}:{$this->port}{$path}";

        $ch = curl_init();
        curl_setopt($ch, CURLOPT_URL, $url);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_TIMEOUT, $this->timeout);
        curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, 3);
        curl_setopt($ch, CURLOPT_USERPWD, "{$this->username}:{$this->password}");
        curl_setopt($ch, CURLOPT_HTTPHEADER, ['Content-Type: application/json', 'Accept: application/json']);

        if ($this->useSsl) {
            curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, true);
            curl_setopt($ch, CURLOPT_SSL_VERIFYHOST, 2);
        }

        if ($method === 'PUT') {
            curl_setopt($ch, CURLOPT_CUSTOMREQUEST, 'PUT');
            curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($data));
        } elseif ($method === 'PATCH') {
            curl_setopt($ch, CURLOPT_CUSTOMREQUEST, 'PATCH');
            curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($data));
        } elseif ($method === 'DELETE') {
            curl_setopt($ch, CURLOPT_CUSTOMREQUEST, 'DELETE');
        } elseif ($method === 'POST') {
            curl_setopt($ch, CURLOPT_POST, true);
            curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($data));
        }

        $response = curl_exec($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $curlError = curl_error($ch);
        curl_close($ch);

        if ($response === false) {
            throw new RuntimeException("MikroTik cURL failure: {$curlError}");
        }

        if ($httpCode >= 400) {
            throw new RuntimeException("MikroTik HTTP Error {$httpCode}: {$response}");
        }

        $decoded = json_decode($response, true);
        return is_array($decoded) ? $decoded : ['raw' => $response, 'http_code' => $httpCode];
    }

    /**
     * Audit log helper.
     */
    private function logAudit(?int $userId, string $action, string $details): void {
        try {
            $stmt = $this->pdo->prepare(
                "INSERT INTO admin_audit_logs (admin_id, admin_email, action, target_type, target_id, details, ip_address, created_at)
                 VALUES (1, 'system@mknet.com.bd', ?, 'provisioning_queue', ?, ?, '127.0.0.1', NOW())"
            );
            $stmt->execute([$action, (string)($userId ?? 0), $details]);
        } catch (Exception $e) {
            // Fail safe on audit log failure
        }
    }
}
