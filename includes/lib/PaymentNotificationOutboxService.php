<?php
/**
 * PaymentNotificationOutboxService.php
 *
 * Durable Payment Notification Outbox & Deduplication Engine (V9.4.9).
 * Guarantees atomic, exactly-once in-app notification delivery across PHP crashes,
 * multi-process worker races, and web-request opportunistic drains.
 *
 * Fully compatible with MariaDB 10.4.32+, 10.11 LTS, and 11.4 LTS.
 *
 * @since V9.4.9
 */

declare(strict_types=1);

class PaymentNotificationOutboxService
{
    /**
     * Persists a notification event atomically INSIDE the settlement transaction.
     *
     * @param PDO $pdo Active PDO connection with active transaction
     * @param int $invoiceId Target invoice ID
     * @param int $userId Target user ID
     * @param string $eventType Notification event type
     * @param array $payload Notification payload data
     * @return int|null Inserted/existing outbox ID, or null if table missing
     */
    public static function persistEvent(
        PDO $pdo,
        int $invoiceId,
        int $userId,
        string $eventType,
        array $payload
    ): ?int {
        static $hasOutboxTable = null;
        if ($hasOutboxTable === null) {
            try {
                $chk = $pdo->query("SHOW TABLES LIKE 'payment_notification_outbox'")->fetch();
                $hasOutboxTable = !empty($chk);
            } catch (Throwable $e) {
                $hasOutboxTable = false;
            }
        }
        if (!$hasOutboxTable) {
            return null;
        }

        $idempotencyKey = 'NOTIF_' . $eventType . '_INV_' . $invoiceId . '_U_' . $userId;
        if (!empty($payload['_referrer_user_id'])) {
            $idempotencyKey = 'NOTIF_' . $eventType . '_INV_' . $invoiceId . '_REF_' . (int)$payload['_referrer_user_id'];
            unset($payload['_referrer_user_id']);
        }

        $safePayload = json_encode([
            'user_id' => $userId,
            'title'   => (string)($payload['title'] ?? ''),
            'message' => (string)($payload['message'] ?? ''),
            'type'    => (string)($payload['type'] ?? 'info'),
            'link'    => $payload['link'] ?? null,
        ], JSON_UNESCAPED_UNICODE);

        try {
            $stmt = $pdo->prepare(
                "INSERT INTO payment_notification_outbox
                 (idempotency_key, invoice_id, user_id, event_type, payload, delivery_status, delivery_channel, next_attempt_at)
                 VALUES (?, ?, ?, ?, ?, 'pending', 'in_app', NOW())
                 ON DUPLICATE KEY UPDATE id = LAST_INSERT_ID(id)"
            );
            $stmt->execute([$idempotencyKey, $invoiceId, $userId, $eventType, $safePayload]);
            $insertedId = (int)$pdo->lastInsertId();
            return $insertedId > 0 ? $insertedId : null;
        } catch (Throwable $e) {
            if (!$pdo->inTransaction() || (string)$e->getCode() === '40001') {
                throw $e;
            }
            if (function_exists('app_log')) {
                app_log('error', 'Outbox persist error: ' . $e->getMessage(), ['key' => $idempotencyKey]);
            }
            return null;
        }
    }

    /**
     * Claims and drains pending outbox events.
     * Guarantees atomic in-app notification insertion and outbox delivered marking
     * within the SAME PDO transaction.
     *
     * @param PDO $pdo Database connection
     * @param int $limit Maximum number of events to process
     * @param int $leaseSeconds Lease duration in seconds before an abandoned claim can be recovered
     * @param int|null $onlyInvoiceId Scope drain strictly to a single invoice (e.g., immediate post-commit drain)
     * @param string|null $workerToken Unique claim token (defaults to random 32-char hex)
     * @param int $maxDurationSeconds Safety execution time limit
     * @return array Telemetry summary
     */
    public static function drainPending(
        PDO $pdo,
        int $limit = 50,
        int $leaseSeconds = 60,
        ?int $onlyInvoiceId = null,
        ?string $workerToken = null,
        int $maxDurationSeconds = 10
    ): array {
        $startTime = microtime(true);
        $token = $workerToken ?? bin2hex(random_bytes(16));
        $pid = getmypid() ?: 0;

        $stats = [
            'worker_token'     => $token,
            'worker_pid'       => $pid,
            'limit'            => $limit,
            'only_invoice_id'  => $onlyInvoiceId,
            'claimed'          => 0,
            'delivered'        => 0,
            'failed'           => 0,
            'delivery_unknown' => 0,
            'skipped'          => 0,
            'errors'           => [],
        ];

        // Verify outbox table exists
        try {
            $chk = $pdo->query("SHOW TABLES LIKE 'payment_notification_outbox'")->fetch();
            if (empty($chk)) {
                $stats['status'] = 'table_missing';
                return $stats;
            }
        } catch (Throwable $e) {
            $stats['status'] = 'error';
            $stats['errors'][] = $e->getMessage();
            return $stats;
        }

        // Check if notifications table has outbox_event_id column
        static $hasOutboxCol = null;
        if ($hasOutboxCol === null) {
            try {
                $chkCol = $pdo->query("SHOW COLUMNS FROM notifications LIKE 'outbox_event_id'")->fetch();
                $hasOutboxCol = !empty($chkCol);
            } catch (Throwable $e) {
                $hasOutboxCol = false;
            }
        }

        // Step 1: Select candidate event IDs (compatible with MariaDB 10.4+, no SKIP LOCKED)
        $whereSql = "(
            (delivery_status = 'pending' AND (next_attempt_at IS NULL OR next_attempt_at <= NOW()))
            OR
            (delivery_status = 'processing' AND lease_expires_at <= NOW())
        ) AND attempts < max_attempts";

        $params = [];
        if ($onlyInvoiceId !== null && $onlyInvoiceId > 0) {
            $whereSql .= " AND invoice_id = :only_inv";
            $params[':only_inv'] = $onlyInvoiceId;
        }

        $selectSql = "SELECT id FROM payment_notification_outbox
                      WHERE $whereSql
                      ORDER BY next_attempt_at ASC, id ASC
                      LIMIT " . (int)$limit;

        try {
            $selStmt = $pdo->prepare($selectSql);
            $selStmt->execute($params);
            $candidateIds = $selStmt->fetchAll(PDO::FETCH_COLUMN);
        } catch (Throwable $e) {
            $stats['status'] = 'select_failed';
            $stats['errors'][] = $e->getMessage();
            return $stats;
        }

        if (empty($candidateIds)) {
            $stats['status'] = 'idle';
            return $stats;
        }

        // Step 2: Process candidates one by one with atomic per-row claim
        $claimSql = "UPDATE payment_notification_outbox
                     SET delivery_status  = 'processing',
                         claim_token      = :token,
                         claimed_by_pid   = :pid,
                         claimed_at       = NOW(),
                         lease_expires_at = DATE_ADD(NOW(), INTERVAL :lease SECOND)
                     WHERE id = :id
                       AND (
                           delivery_status = 'pending'
                           OR (delivery_status = 'processing' AND lease_expires_at <= NOW())
                       )";
        $claimStmt = $pdo->prepare($claimSql);

        foreach ($candidateIds as $candidateId) {
            // Safety timeout check
            if ((microtime(true) - $startTime) > $maxDurationSeconds) {
                $stats['skipped'] += (count($candidateIds) - $stats['claimed']);
                break;
            }

            $evtId = (int)$candidateId;

            // Atomic per-row claim attempt
            try {
                $claimStmt->execute([
                    ':token' => $token,
                    ':pid'   => $pid,
                    ':lease' => $leaseSeconds,
                    ':id'    => $evtId,
                ]);
                if ($claimStmt->rowCount() === 0) {
                    // Raced with another worker that claimed this row first; skip safely
                    $stats['skipped']++;
                    continue;
                }
            } catch (Throwable $e) {
                $stats['errors'][] = ['event_id' => $evtId, 'error' => 'Claim failed: ' . $e->getMessage()];
                continue;
            }

            $stats['claimed']++;

            // Step 3: Atomic Delivery inside dedicated transaction
            try {
                // Fetch the claimed record
                $fetchStmt = $pdo->prepare(
                    "SELECT id, idempotency_key, invoice_id, user_id, event_type, payload, attempts, max_attempts
                     FROM payment_notification_outbox
                     WHERE id = ? AND claim_token = ?"
                );
                $fetchStmt->execute([$evtId, $token]);
                $evt = $fetchStmt->fetch(PDO::FETCH_ASSOC);

                if (!$evt) {
                    // Lease lost before processing began
                    continue;
                }

                $attempts = (int)$evt['attempts'] + 1;
                $maxAttempts = (int)$evt['max_attempts'];

                $payload = json_decode($evt['payload'], true);
                if (!is_array($payload)) {
                    throw new RuntimeException("Malformed payload for outbox event #{$evtId}");
                }

                $userId  = (int)($payload['user_id'] ?? $evt['user_id']);
                $title   = (string)($payload['title'] ?? 'Notification');
                $message = (string)($payload['message'] ?? '');
                $type    = (string)($payload['type'] ?? 'info');
                $link    = $payload['link'] ?? null;

                if ($userId <= 0 || $message === '') {
                    throw new RuntimeException("Missing required notification data for outbox event #{$evtId}");
                }

                // BEGIN ATOMIC TRANSACTION: (Notification INSERT + Outbox DELIVERED UPDATE)
                $pdo->beginTransaction();

                // Deduplication check: verify notification with this outbox_event_id does not already exist
                $alreadyExists = false;
                if ($hasOutboxCol) {
                    $chkDup = $pdo->prepare("SELECT id FROM notifications WHERE outbox_event_id = ?");
                    $chkDup->execute([$evtId]);
                    if ($chkDup->fetchColumn()) {
                        $alreadyExists = true;
                    }
                }

                if (!$alreadyExists) {
                    if ($hasOutboxCol) {
                        $insStmt = $pdo->prepare(
                            "INSERT INTO notifications (user_id, title, message, type, link, outbox_event_id)
                             VALUES (?, ?, ?, ?, ?, ?)"
                        );
                        $insStmt->execute([$userId, $title, $message, $type, $link, $evtId]);
                    } else {
                        // Standard fallback using Notifier::send
                        if (class_exists('Notifier')) {
                            Notifier::send($pdo, $userId, $title, $message, $type, $link);
                        } else {
                            $pdo->prepare("INSERT INTO notifications (user_id, title, message, type, link) VALUES (?, ?, ?, ?, ?)")
                                ->execute([$userId, $title, $message, $type, $link]);
                        }
                    }
                }

                // Mark outbox delivered strictly inside the SAME transaction
                $updStmt = $pdo->prepare(
                    "UPDATE payment_notification_outbox
                     SET delivery_status  = 'delivered',
                         delivered_at     = NOW(),
                         attempts         = :att,
                         last_attempt_at  = NOW(),
                         lease_expires_at = NULL
                     WHERE id = :id AND claim_token = :token"
                );
                $updStmt->execute([
                    ':att'   => $attempts,
                    ':id'    => $evtId,
                    ':token' => $token,
                ]);

                $pdo->commit();
                $stats['delivered']++;

            } catch (Throwable $e) {
                if ($pdo->inTransaction()) {
                    try { $pdo->rollBack(); } catch (Throwable $rbErr) {}
                }

                $errMsg = mb_substr($e->getMessage(), 0, 500);
                $stats['errors'][] = ['event_id' => $evtId, 'error' => $errMsg];

                self::recordFailure($pdo, $evtId, $token, $attempts ?? 1, $maxAttempts ?? 5, $errMsg, $stats);
            }
        }

        $stats['elapsed_ms'] = round((microtime(true) - $startTime) * 1000, 2);
        $stats['status'] = 'completed';
        return $stats;
    }

    /**
     * Opportunistic drain intended for web request lifecycles.
     * Bounded execution (at most $limit events or $maxSeconds) to avoid delaying users.
     */
    public static function opportunisticDrain(PDO $pdo, int $limit = 5, int $maxSeconds = 2): array
    {
        try {
            return self::drainPending(
                $pdo,
                limit: $limit,
                leaseSeconds: 30,
                onlyInvoiceId: null,
                workerToken: null,
                maxDurationSeconds: $maxSeconds
            );
        } catch (Throwable $e) {
            return ['status' => 'exception', 'error' => $e->getMessage()];
        }
    }

    /**
     * Handles failed delivery attempts with exponential backoff and terminal state tracking.
     */
    private static function recordFailure(
        PDO $pdo,
        int $evtId,
        string $token,
        int $attempts,
        int $maxAttempts,
        string $errorMsg,
        array &$stats
    ): void {
        $isAmbiguous = (
            stripos($errorMsg, 'timeout') !== false ||
            stripos($errorMsg, 'timed out') !== false ||
            stripos($errorMsg, 'connection reset') !== false
        );

        if ($isAmbiguous) {
            $newStatus = 'delivery_unknown';
            $stats['delivery_unknown']++;
        } elseif ($attempts >= $maxAttempts) {
            $newStatus = 'failed';
            $stats['failed']++;
        } else {
            $newStatus = 'pending';
            $stats['failed']++;
        }

        // Bounded exponential backoff: 2^attempts minutes, capped at 1440 min (24h)
        $backoffMinutes = min(pow(2, $attempts), 1440);

        $sql = "UPDATE payment_notification_outbox
                SET delivery_status  = :status,
                    attempts         = :att,
                    last_attempt_at  = NOW(),
                    last_error       = :err,
                    claim_token      = NULL,
                    claimed_by_pid   = NULL,
                    claimed_at       = NULL,
                    lease_expires_at = NULL"
                . ($newStatus === 'pending'
                    ? ", next_attempt_at = DATE_ADD(NOW(), INTERVAL :backoff MINUTE)"
                    : "")
                . " WHERE id = :id AND claim_token = :token";

        try {
            $stmt = $pdo->prepare($sql);
            $params = [
                ':status' => $newStatus,
                ':att'    => $attempts,
                ':err'    => $errorMsg,
                ':id'     => $evtId,
                ':token'  => $token,
            ];
            if ($newStatus === 'pending') {
                $params[':backoff'] = (int)$backoffMinutes;
            }
            $stmt->execute($params);
        } catch (Throwable $e) {
            $stats['errors'][] = ['event_id' => $evtId, 'failure_record_error' => $e->getMessage()];
        }
    }
}
