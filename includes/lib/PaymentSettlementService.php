<?php
declare(strict_types=1);

require_once __DIR__ . '/PaymentGateways/PaymentGatewayFactory.php';
if (!class_exists('Notifier') && file_exists(__DIR__ . '/Notifier.php')) {
    require_once __DIR__ . '/Notifier.php';
}
if (!class_exists('Coupon') && file_exists(__DIR__ . '/Coupon.php')) {
    require_once __DIR__ . '/Coupon.php';
}

class PaymentSettlementService
{
    /**
     * Dispatches deferred notifications queued during payment settlement.
     * Can be invoked directly by PaymentSettlementService when it owns the transaction ($ownsTx === true, post-commit),
     * or by an external caller that owns the outer transaction (strictly after caller's $pdo->commit() succeeds).
     *
     * Authoritative delivery path: Delegates to PaymentNotificationOutboxService to atomically deliver
     * and mark the outbox event as delivered in the same ACID transaction, eliminating duplicate sends.
     *
     * @param PDO $pdo
     * @param array $queuedNotifications Array of notification items: [['user_id' => int, 'title' => string, 'message' => string, 'type' => string, 'link' => ?string], ...]
     * @param int|null $invoiceId Optional invoice ID to scope outbox drain
     * @return int Number of successfully dispatched notifications
     */
    public static function dispatchDeferredNotifications(PDO $pdo, array $queuedNotifications, ?int $invoiceId = null): int
    {
        if (empty($queuedNotifications)) {
            return 0;
        }

        // Authoritative Outbox Drain Path (V9.4.9)
        if (!class_exists('PaymentNotificationOutboxService') && file_exists(__DIR__ . '/PaymentNotificationOutboxService.php')) {
            require_once __DIR__ . '/PaymentNotificationOutboxService.php';
        }
        if (class_exists('PaymentNotificationOutboxService')) {
            try {
                $drainResult = PaymentNotificationOutboxService::drainPending(
                    $pdo,
                    limit: 10,
                    leaseSeconds: 30,
                    onlyInvoiceId: $invoiceId
                );
                if (($drainResult['status'] ?? '') !== 'table_missing') {
                    return (int)($drainResult['delivered'] ?? 0);
                }
            } catch (Throwable $eDrain) {
                if (function_exists('app_log')) {
                    app_log('error', 'Outbox drain error in dispatchDeferredNotifications: ' . $eDrain->getMessage());
                }
            }
        }

        // Fallback for pre-V9.4.9 or environments without outbox table
        if (!class_exists('Notifier') && file_exists(__DIR__ . '/Notifier.php')) {
            require_once __DIR__ . '/Notifier.php';
        }
        if (!class_exists('Notifier')) {
            if (function_exists('app_log')) {
                app_log('error', 'Cannot dispatch deferred notifications: Notifier class not found.');
            }
            return 0;
        }

        $sentCount = 0;
        foreach ($queuedNotifications as $qn) {
            try {
                Notifier::send(
                    $pdo,
                    (int)($qn['user_id'] ?? 0),
                    (string)($qn['title'] ?? ''),
                    (string)($qn['message'] ?? ''),
                    (string)($qn['type'] ?? 'info'),
                    $qn['link'] ?? null
                );
                $sentCount++;
            } catch (Throwable $eNotif) {
                if (function_exists('app_log')) {
                    app_log('error', 'Deferred notification delivery error: ' . $eNotif->getMessage(), [
                        'user_id' => $qn['user_id'] ?? 0,
                        'title' => $qn['title'] ?? ''
                    ]);
                }
            }
        }
        return $sentCount;
    }

    /**
     * Persist a durable notification event in payment_notification_outbox within
     * the ACTIVE settlement transaction. If the transaction rolls back, the outbox
     * row rolls back with it. If the transaction commits, the event is durable and
     * recoverable by the background worker even after a PHP process crash.
     *
     * Idempotency: uses a deterministic key so duplicate callbacks / settlements
     * never create duplicate logical receipt events.
     *
     * @param PDO $pdo Must be inside an active transaction.
     * @param int $invoiceId
     * @param int $userId
     * @param string $eventType e.g. 'payment_receipt', 'referral_reward', 'package_migration'
     * @param array $notificationPayload ['title'=>string, 'message'=>string, 'type'=>string, 'link'=>?string]
     * @return bool True if inserted, false if duplicate (idempotent skip).
     */
    public static function persistOutboxEvent(
        PDO $pdo,
        int $invoiceId,
        int $userId,
        string $eventType,
        array $notificationPayload
    ): bool {
        if (!class_exists('PaymentNotificationOutboxService') && file_exists(__DIR__ . '/PaymentNotificationOutboxService.php')) {
            require_once __DIR__ . '/PaymentNotificationOutboxService.php';
        }
        if (class_exists('PaymentNotificationOutboxService')) {
            $evtId = PaymentNotificationOutboxService::persistEvent($pdo, $invoiceId, $userId, $eventType, $notificationPayload);
            return ($evtId !== null);
        }

        // Graceful fallback if service class not yet present
        $idempotencyKey = 'NOTIF_' . $eventType . '_INV_' . $invoiceId . '_U_' . $userId;
        if (!empty($notificationPayload['_referrer_user_id'])) {
            $idempotencyKey = 'NOTIF_' . $eventType . '_INV_' . $invoiceId . '_REF_' . (int)$notificationPayload['_referrer_user_id'];
            unset($notificationPayload['_referrer_user_id']);
        }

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
            return false;
        }

        $safePayload = json_encode([
            'user_id' => $userId,
            'title'   => (string)($notificationPayload['title'] ?? ''),
            'message' => (string)($notificationPayload['message'] ?? ''),
            'type'    => (string)($notificationPayload['type'] ?? 'info'),
            'link'    => $notificationPayload['link'] ?? null,
            'metadata'=> $notificationPayload
        ], JSON_UNESCAPED_UNICODE);

        try {
            $stmt = $pdo->prepare(
                "INSERT INTO payment_notification_outbox
                 (idempotency_key, invoice_id, user_id, event_type, payload, delivery_status, delivery_channel, next_attempt_at)
                 VALUES (?, ?, ?, ?, ?, 'pending', 'in_app', NOW())
                 ON DUPLICATE KEY UPDATE id = id"
            );
            $stmt->execute([$idempotencyKey, $invoiceId, $userId, $eventType, $safePayload]);
            return ($stmt->rowCount() > 0);
        } catch (Throwable $e) {
            if (function_exists('app_log')) {
                app_log('error', 'Outbox insert error: ' . $e->getMessage(), [
                    'idempotency_key' => $idempotencyKey
                ]);
            }
            return false;
        }
    }

    /**
     * Atomically and idempotently settle a payment callback for an invoice.
     *
     * Invariants guaranteed:
     * - Row-level locking (SELECT ... FOR UPDATE) inside an ACID transaction.
     * - Concurrent requests serialize: exactly 1 request transitions invoice from pending to paid.
     * - All subsequent concurrent or duplicate requests detect already-paid state and bypass side effects.
     * - Zero downgrade risk: a failed or stale callback never marks an already-paid invoice as failed.
     * - Replay attack prevention: settled gateway transaction IDs cannot be reused across different invoices.
     *
     * @return array [
     *   'status' => 'settled' | 'already_settled' | 'failed' | 'replay_blocked' | 'error',
     *   'transitioned' => bool,
     *   'message' => string
     * ]
     */
    private static function rethrowIfTransactionLost(PDO $pdo, Throwable $e): void
    {
        if (!$pdo->inTransaction() || (string)$e->getCode() === '40001') {
            throw $e;
        }
    }

    public static function settle(PDO $pdo, int $invoiceId, array $result, ?int $attemptId = null): array
    {
        $ownsTx = !$pdo->inTransaction();
        $maxAttempts = $ownsTx ? 3 : 1;

        for ($txAttempt = 1; $txAttempt <= $maxAttempts; $txAttempt++) {
            if ($ownsTx && !$pdo->inTransaction()) {
                $pdo->beginTransaction();
            }
            if (!$pdo->inTransaction()) {
                throw new \LogicException("Cannot execute locking read without active transaction");
            }
            $queuedNotifications = [];
            try {
                // 1. Lock invoice row exclusively
                $stmt = $pdo->prepare("SELECT * FROM invoices WHERE id=? FOR UPDATE");
                $stmt->execute([$invoiceId]);
                $invoice = $stmt->fetch(PDO::FETCH_ASSOC);
                if (!$invoice) {
                    if ($ownsTx && $pdo->inTransaction()) {
                        $pdo->rollBack();
                    }
                    return ['status' => 'error', 'transitioned' => false, 'message' => 'Invoice not found.'];
                }

                // Deterministic lock order: invoices -> users (prevents concurrent settlement deadlocks on same subscriber)
                if (!empty($invoice['user_id'])) {
                    $uLock = $pdo->prepare("SELECT id FROM users WHERE id = ? FOR UPDATE");
                    $uLock->execute([(int)$invoice['user_id']]);
                    if ($uLock->fetchColumn() === false) {
                        throw new RuntimeException('Failed to lock subscriber row for settlement.');
                    }
                }

            // Cancelled invoices cannot be paid
            if ($invoice['status'] === 'cancelled') {
                if ($ownsTx && $pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                return ['status' => 'error', 'transitioned' => false, 'message' => 'Cancelled invoices cannot be paid.'];
            }

            // 2. Replay protection across different invoices (with strict whitespace & empty-string normalization)
            $gtwTxn = null;
            if (isset($result['gateway_txn_id'])) {
                $trimmed = trim((string)$result['gateway_txn_id']);
                if ($trimmed !== '') {
                    $gtwTxn = $trimmed;
                }
            }

            if (!empty($result['success']) && $gtwTxn !== null) {
                $txCol = 'trx_id';
                try {
                    $colCheck = $pdo->query("SHOW COLUMNS FROM payment_transactions LIKE 'gateway_txn_id'")->fetch();
                    if (!empty($colCheck)) {
                        $txCol = 'gateway_txn_id';
                    }
                } catch (Throwable $eIgnored) {}

                $checkDup = $pdo->prepare("SELECT invoice_id FROM payment_transactions WHERE {$txCol}=? AND invoice_id!=? AND status IN ('approved', 'completed', 'success') LIMIT 1");
                $checkDup->execute([$gtwTxn, $invoiceId]);
                if ($dupInv = $checkDup->fetchColumn()) {
                    if ($ownsTx && $pdo->inTransaction()) {
                        $pdo->rollBack();
                    }
                    return [
                        'status' => 'replay_blocked',
                        'transitioned' => false,
                        'message' => "Replay attack detected: Gateway transaction {$gtwTxn} was already settled on invoice #{$dupInv}."
                    ];
                }
            }

            $nowStr = date('Y-m-d H:i:s');
            $isAlreadyPaid = ($invoice['status'] === 'paid');
            $transitioned = false;

            if (!empty($result['success'])) {
                if (!$isAlreadyPaid) {
                    // Check if paid_at exists on invoices table
                    static $hasPaidAt = null;
                    if ($hasPaidAt === null) {
                        try {
                            $chk = $pdo->query("SHOW COLUMNS FROM invoices LIKE 'paid_at'")->fetch();
                            $hasPaidAt = !empty($chk);
                        } catch (Throwable $eIgnored) {
                            $hasPaidAt = false;
                        }
                    }

                    // Atomic transition: pending -> paid
                    if ($hasPaidAt) {
                        $invLockStmt = $pdo->prepare("UPDATE invoices SET status='paid', paid_at=? WHERE id=? AND status='pending'");
                        $invLockStmt->execute([$nowStr, $invoiceId]);
                    } else {
                        $invLockStmt = $pdo->prepare("UPDATE invoices SET status='paid' WHERE id=? AND status='pending'");
                        $invLockStmt->execute([$invoiceId]);
                    }
                    $transitioned = ($invLockStmt->rowCount() > 0);
                }

                // LEVEL 2: Lock transaction row exclusively within active transaction
                $txnId = null;
                if ($attemptId && $attemptId > 0) {
                    $tx = $pdo->prepare("SELECT id FROM payment_transactions WHERE id=? AND invoice_id=? AND status IN ('pending', 'initiated') FOR UPDATE");
                    $tx->execute([$attemptId, $invoiceId]);
                    $txnId = $tx->fetchColumn();
                }
                if (!$txnId) {
                    $tx = $pdo->prepare("SELECT id FROM payment_transactions WHERE invoice_id=? AND gateway != 'manual_admin' AND status IN ('pending', 'initiated') ORDER BY id DESC LIMIT 1 FOR UPDATE");
                    $tx->execute([$invoiceId]);
                    $txnId = $tx->fetchColumn();
                }
                if ($txnId) {
                    PaymentGatewayFactory::recordResult($pdo, (int)$txnId, true, $gtwTxn, $result['raw'] ?? []);
                } elseif ($gtwTxn !== null && $transitioned) {
                    // Auto-record the settling transaction in payment_transactions if none was pre-created
                    $gwName = strtolower(trim((string)($result['gateway'] ?? ($result['raw']['gateway'] ?? ''))));
                    if ($gwName === '') $gwName = 'gateway';
                    $paidAmt = isset($result['validated_amount']) ? (float)$result['validated_amount'] : (float)$invoice['amount'];
                    $rawPayload = json_encode($result['raw'] ?? [], JSON_UNESCAPED_UNICODE);
                    $colTxn = 'trx_id';
                    try {
                        $cChk = $pdo->query("SHOW COLUMNS FROM payment_transactions LIKE 'gateway_txn_id'")->fetch();
                        if (!empty($cChk)) $colTxn = 'gateway_txn_id';
                    } catch (Throwable $eIgnored) {}
                    try {
                        $insTxn = $pdo->prepare("INSERT INTO payment_transactions (invoice_id, user_id, gateway, {$colTxn}, amount, status, raw_response, created_at) VALUES (?, ?, ?, ?, ?, 'approved', ?, NOW())");
                        $insTxn->execute([$invoiceId, (int)($invoice['user_id'] ?? 0), $gwName, $gtwTxn, $paidAmt, $rawPayload]);
                    } catch (Throwable $eIgnored) {
                        self::rethrowIfTransactionLost($pdo, $eIgnored);
                    }
                }
            } else {
                // Failed callback:
                // CRITICAL INVARIANT: NEVER downgrade an already-paid invoice!
                if (!$isAlreadyPaid) {
                    $txnId = null;
                    if ($attemptId && $attemptId > 0) {
                        $tx = $pdo->prepare("SELECT id FROM payment_transactions WHERE id=? AND invoice_id=? AND status IN ('pending', 'initiated') FOR UPDATE");
                        $tx->execute([$attemptId, $invoiceId]);
                        $txnId = $tx->fetchColumn();
                    }
                    if (!$txnId) {
                        $tx = $pdo->prepare("SELECT id FROM payment_transactions WHERE invoice_id=? AND gateway != 'manual_admin' AND status IN ('pending', 'initiated') ORDER BY id DESC LIMIT 1 FOR UPDATE");
                        $tx->execute([$invoiceId]);
                        $txnId = $tx->fetchColumn();
                    }
                    if ($txnId) {
                        PaymentGatewayFactory::recordResult($pdo, (int)$txnId, false, $gtwTxn, $result['raw'] ?? []);
                    }
                }
            }

            // LEVEL 3: Genuine Late Provider Payment Capture Reconciliation (Case D)
            // If the invoice was already settled, but the provider validated that payment was successfully captured,
            // we must NOT double-extend the subscriber's subscription, but we MUST preserve the captured funds in
            // the payment_reconciliations ledger so the financial accounting balances and admin/support can review/refund.
            $isDuplicateCapture = false;
            $duplicateReconcilId = 0;

            if ($isAlreadyPaid && !empty($result['success']) && $gtwTxn !== null) {
                // Determine gateway name
                $gwName = strtolower(trim((string)($result['gateway'] ?? ($result['raw']['gateway'] ?? ''))));
                if ($gwName === '' && $attemptId && $attemptId > 0) {
                    try {
                        $chkGw = $pdo->prepare("SELECT gateway FROM payment_transactions WHERE id=?");
                        $chkGw->execute([$attemptId]);
                        $gwName = strtolower(trim((string)$chkGw->fetchColumn()));
                    } catch (Throwable $eIgnored) {}
                }
                if ($gwName === '') {
                    $gwName = 'gateway';
                }

                // Check 1: Was this gateway transaction already settled/approved on THIS invoice?
                $colTxn = 'trx_id';
                try {
                    $cChk = $pdo->query("SHOW COLUMNS FROM payment_transactions LIKE 'gateway_txn_id'")->fetch();
                    if (!empty($cChk)) $colTxn = 'gateway_txn_id';
                } catch (Throwable $eIgnored) {}

                $checkExistingTx = $pdo->prepare("SELECT id FROM payment_transactions WHERE {$colTxn}=? AND invoice_id=? AND status IN ('approved', 'completed', 'success') LIMIT 1");
                $checkExistingTx->execute([$gtwTxn, $invoiceId]);
                $alreadySettledTxId = $checkExistingTx->fetchColumn();

                // Check 2: Was this gateway txn already recorded in payment_reconciliations?
                $hasReconcilTable = false;
                try {
                    $rChk = $pdo->query("SHOW TABLES LIKE 'payment_reconciliations'")->fetch();
                    $hasReconcilTable = !empty($rChk);
                } catch (Throwable $eIgnored) {}

                $alreadyReconciledId = null;
                if ($hasReconcilTable) {
                    $checkReconcil = $pdo->prepare("SELECT id FROM payment_reconciliations WHERE gateway=? AND gateway_txn_id=? LIMIT 1");
                    $checkReconcil->execute([$gwName, $gtwTxn]);
                    $alreadyReconciledId = $checkReconcil->fetchColumn();
                }

                if (!$alreadySettledTxId && !$alreadyReconciledId && $hasReconcilTable) {
                    // GENUINE DUPLICATE/LATE PAYMENT CAPTURED!
                    // Persist into payment_reconciliations ledger to preserve financial accounting
                    $paidAmount = isset($result['validated_amount']) ? (float)$result['validated_amount'] : (float)$invoice['amount'];
                    $rawPayload = json_encode($result['raw'] ?? [], JSON_UNESCAPED_UNICODE);

                    $insRec = $pdo->prepare(
                        "INSERT INTO payment_reconciliations (invoice_id, user_id, payment_transaction_id, gateway, gateway_txn_id, amount, currency, reconciliation_reason, reconciliation_status, provider_payload, created_at)
                         VALUES (?, ?, ?, ?, ?, ?, 'BDT', 'late_payment_after_settlement', 'pending_review', ?, NOW())"
                    );
                    $insRec->execute([
                        $invoiceId,
                        (int)($invoice['user_id'] ?? 0),
                        ($attemptId && $attemptId > 0) ? $attemptId : null,
                        $gwName,
                        $gtwTxn,
                        $paidAmount,
                        $rawPayload
                    ]);
                    $duplicateReconcilId = (int)$pdo->lastInsertId();
                    $isDuplicateCapture = true;

                    // Update superseded transaction audit note if present
                    if ($attemptId && $attemptId > 0) {
                        try {
                            $updAttempt = $pdo->prepare("UPDATE payment_transactions SET raw_response = CONCAT(COALESCE(raw_response, ''), '\n[LATE VALIDATED PAYMENT CAPTURED - DUPLICATE FUNDS HELD FOR RECONCILIATION #{$duplicateReconcilId}]') WHERE id=?");
                            $updAttempt->execute([$attemptId]);
                        } catch (Throwable $eIgnored) {}
                    }

                    // Enqueue administrative outbox alert
                    $adminAlert = [
                        'invoice_id' => $invoiceId,
                        'user_id' => (int)($invoice['user_id'] ?? 0),
                        'gateway' => $gwName,
                        'gateway_txn_id' => $gtwTxn,
                        'amount' => $paidAmount,
                        'reconciliation_id' => $duplicateReconcilId,
                        'title' => 'Duplicate payment captured on paid invoice',
                        'message' => "Provider captured payment of {$paidAmount} BDT (TrxID: {$gtwTxn}) for already-settled invoice #{$invoiceId}. Preserved in reconciliation ledger for refund or credit review."
                    ];
                    self::persistOutboxEvent($pdo, $invoiceId, (int)($invoice['user_id'] ?? 1), 'admin_duplicate_payment_alert', $adminAlert);
                }
            }

            // 3. Execute side effects ONLY on genuine first transition from pending to paid
            if ($transitioned && !empty($result['success']) && !empty($invoice['user_id'])) {
                $paymentReceiptNotif = [
                    'user_id' => (int)$invoice['user_id'],
                    'title' => 'Payment received',
                    'message' => 'Your payment of ' . number_format((float)$invoice['amount'], 2) . ' BDT has been confirmed. Thank you!',
                    'type' => 'success',
                    'link' => "/pages/invoice_view.php?id=" . $invoiceId
                ];
                $queuedNotifications[] = $paymentReceiptNotif;

                // Durable outbox: persisted INSIDE the settlement transaction
                self::persistOutboxEvent($pdo, $invoiceId, (int)$invoice['user_id'], 'payment_receipt', $paymentReceiptNotif);

                $meta = json_decode((string)($invoice['meta'] ?? ''), true) ?: [];

                // Deferred checkout activation
                if (!empty($meta['deferred_activation'])) {
                    if (!empty($meta['addons']) && is_array($meta['addons'])) {
                        foreach ($meta['addons'] as $a) {
                            if (!empty($a['id'])) {
                                $pdo->prepare("INSERT INTO user_addons (user_id, addon_id, status) VALUES (?,?, 'active')")->execute([$invoice['user_id'], (int)$a['id']]);
                            }
                        }
                    }
                    if (!empty($meta['package_id'])) {
                        $pkgId = (int)$meta['package_id'];
                        $is6p1 = (!empty($meta['campaign_code']) && $meta['campaign_code'] === '6_plus_1')
                              || (!empty($meta['paid_months']) && (int)$meta['paid_months'] === 6);

                        // Early renewal handling: extend from existing expiry date if in future, preserving remaining days
                        // Concurrency Guard: Lock users row with FOR UPDATE to prevent lost updates when concurrent invoices settle
                        $currExp = null;
                        try {
                            $usrExp = $pdo->prepare("SELECT package_expires_at FROM users WHERE id=? FOR UPDATE");
                            $usrExp->execute([$invoice['user_id']]);
                            $currExp = $usrExp->fetchColumn();
                        } catch (Throwable $eTime) {}

                        // Entitlement policy using calendar-day and calendar-month semantics (Asia/Dhaka with EOM clamp):
                        // 1. Qualified 6+1 campaign provides 7 calendar months with End-of-Month clamp (e.g. 31 July -> 28 Feb)
                        // 2. Custom duration provides exact days from baseTime via modify("+{$days} days")
                        // 3. Default standard purchase provides 1 calendar month with End-of-Month clamp (e.g. 31 Jan -> 28 Feb)
                        $durDays = !empty($meta['duration_days']) ? (int)$meta['duration_days'] : (int)($invoice['duration_days'] ?? 30);
                        if (function_exists('mknet_calculate_subscription_expiry')) {
                            $expiryDate = mknet_calculate_subscription_expiry($currExp ? (string)$currExp : null, $is6p1, $durDays);
                        } else {
                            $tz = new DateTimeZone('Asia/Dhaka');
                            $now = new DateTimeImmutable('now', $tz);
                            $baseDt = $now;
                            if (!empty($currExp)) {
                                try {
                                    $expDt = new DateTimeImmutable((string)$currExp, $tz);
                                    if ($expDt > $now) $baseDt = $expDt;
                                } catch (Throwable $e) {}
                            }
                            if ($is6p1) {
                                $origDay = (int)$baseDt->format('j');
                                $fTarget = $baseDt->modify('first day of this month')->modify('+7 months');
                                $daysInT = (int)$fTarget->format('t');
                                $expiryDate = $fTarget->setDate((int)$fTarget->format('Y'), (int)$fTarget->format('m'), min($origDay, $daysInT))->format('Y-m-d');
                            } elseif ($durDays > 0 && $durDays !== 30) {
                                $expiryDate = $baseDt->modify("+{$durDays} days")->format('Y-m-d');
                            } else {
                                $origDay = (int)$baseDt->format('j');
                                $fTarget = $baseDt->modify('first day of this month')->modify('+1 month');
                                $daysInT = (int)$fTarget->format('t');
                                $expiryDate = $fTarget->setDate((int)$fTarget->format('Y'), (int)$fTarget->format('m'), min($origDay, $daysInT))->format('Y-m-d');
                            }
                        }
                        $today = date('Y-m-d');

                        if (defined('FEATURE_RECURRING_BILLING') && FEATURE_RECURRING_BILLING === true) {
                            try {
                                $pdo->prepare(
                                    "INSERT INTO billing_cycles (user_id, package_id, last_billed_at, next_billing_at, auto_renew) VALUES (?,?,?,?,1)
                                     ON DUPLICATE KEY UPDATE package_id=VALUES(package_id), last_billed_at=VALUES(last_billed_at), next_billing_at=VALUES(next_billing_at), auto_renew=1"
                                )->execute([$invoice['user_id'], $pkgId, $today, $expiryDate]);
                            } catch (Throwable $eBc) {
                                if (function_exists('app_log')) {
                                    app_log('billing', 'Billing cycle record error: ' . $eBc->getMessage());
                                }
                            }
                        }

                        // Activate user package, service status, and expiry date
                        try {
                            $pdo->prepare("UPDATE users SET package_id=?, package_expires_at=?, account_status='active', service_status='active' WHERE id=?")
                                ->execute([$pkgId, $expiryDate, $invoice['user_id']]);
                        } catch (Throwable $eUsr) {
                            $pdo->prepare("UPDATE users SET account_status='active' WHERE id=?")->execute([$invoice['user_id']]);
                        }

                        // Mark any pending service orders for this user as paid
                        try {
                            $pdo->prepare("UPDATE service_orders SET status='paid' WHERE user_id=? AND status IN ('submitted', 'pending_payment')")
                                ->execute([$invoice['user_id']]);
                        } catch (Throwable $eOrd) {}

                        // Record 6+1 Campaign Redemption with strict idempotency
                        if ($is6p1) {
                            $campKey = 'CAMP_6P1_INV_' . $invoiceId;
                            try {
                                $pdo->prepare(
                                    "INSERT INTO campaign_redemptions (campaign_code, user_id, invoice_id, paid_months, bonus_months, service_period_start, service_period_end, status, idempotency_key, created_at)
                                     VALUES ('6_plus_1', ?, ?, 6, 1, CURDATE(), ?, 'active', ?, NOW())"
                                )->execute([$invoice['user_id'], $invoiceId, $expiryDate, $campKey]);
                            } catch (Throwable $eCamp) {}
                        }
                    }
                    if (!empty($meta['coupon_id'])) {
                        Coupon::redeem($pdo, (int)$meta['coupon_id']);
                    }

                    // Referral qualification & Tiered Reward Engine
                    try {
                        $rf = $pdo->prepare("SELECT id, referrer_user_id FROM referrals WHERE referred_user_id=? AND status='pending' ORDER BY id DESC LIMIT 1");
                        $rf->execute([$invoice['user_id']]);
                        if ($refRow = $rf->fetch()) {
                            $referrerId = (int)$refRow['referrer_user_id'];
                            $pdo->prepare("UPDATE referrals SET status='completed', qualified_at=?, completed_at=? WHERE id=?")->execute([$nowStr, $nowStr, $refRow['id']]);

                            // Count total qualified referrals by this referrer
                            $countStmt = $pdo->prepare("SELECT COUNT(*) FROM referrals WHERE referrer_user_id=? AND status='completed'");
                            $countStmt->execute([$referrerId]);
                            $qualifiedCount = (int)$countStmt->fetchColumn();

                            // Tier 1: 3-4 qualified referrals -> 1 month Premium Feature Unlock
                            if ($qualifiedCount >= 3 && $qualifiedCount <= 4) {
                                $t1Key = 'REF_REWARD_T1_' . $referrerId . '_' . $qualifiedCount;
                                try {
                                    $pdo->prepare(
                                        "INSERT INTO referral_rewards (referrer_user_id, referred_user_id, reward_tier, duration_days, entitlement_details, status, idempotency_key, granted_at)
                                         VALUES (?, ?, 'tier_1_feature_unlock', 30, '1 Month Premium Feature Unlock (Priority Support & BDIX Turbo)', 'granted', ?, NOW())"
                                    )->execute([$referrerId, $invoice['user_id'], $t1Key]);

                                    $t1Notif = [
                                        'user_id' => $referrerId,
                                        'title' => 'Tier 1 Referral Reward Unlocked!',
                                        'message' => 'Congratulations! You reached ' . $qualifiedCount . ' qualified referrals. 1 Month of Premium Feature Unlock is granted to your account.',
                                        'type' => 'referral',
                                        'link' => null,
                                        '_referrer_user_id' => $referrerId
                                    ];
                                    $queuedNotifications[] = $t1Notif;
                                    self::persistOutboxEvent($pdo, $invoiceId, $referrerId, 'referral_tier1', $t1Notif);
                                } catch (Throwable $eT1) {}
                            }
                            // Tier 2: 5+ qualified referrals — Commercial policy is currently DEFERRED pending executive cost & quota approval.
                            // The milestone is logged with status='pending' so no automatic free subscription credit is issued without owner sign-off.
                            elseif ($qualifiedCount >= 5) {
                                $t2Key = 'REF_REWARD_T2_' . $referrerId . '_' . $qualifiedCount;
                                try {
                                    $pdo->prepare(
                                        "INSERT INTO referral_rewards (referrer_user_id, referred_user_id, reward_tier, duration_days, entitlement_details, status, idempotency_key, granted_at)
                                         VALUES (?, ?, 'tier_2_free_subscription', 60, '2 Months Free Internet Subscription (Pending Executive Policy Sign-off)', 'pending', ?, NOW())"
                                    )->execute([$referrerId, $invoice['user_id'], $t2Key]);

                                    $t2Notif = [
                                        'user_id' => $referrerId,
                                        'title' => 'Tier 2 Referral Milestone Reached!',
                                        'message' => 'Congratulations! You reached ' . $qualifiedCount . ' qualified referrals. Your Tier 2 reward milestone has been submitted for administrative verification.',
                                        'type' => 'referral',
                                        'link' => null,
                                        '_referrer_user_id' => $referrerId
                                    ];
                                    $queuedNotifications[] = $t2Notif;
                                    self::persistOutboxEvent($pdo, $invoiceId, $referrerId, 'referral_tier2', $t2Notif);
                                } catch (Throwable $eT2) {}
                            }
                        }
                    } catch (Throwable $eRef) {}
                }

                // Recharge renewal extension
                if (($meta['type'] ?? '') === 'recharge' && !empty($meta['duration_days'])) {
                    $hasExpiresCol = false;
                    try {
                        $chk = $pdo->query("SHOW COLUMNS FROM users LIKE 'package_expires_at'")->fetch();
                        $hasExpiresCol = !empty($chk);
                    } catch (Throwable $eIgnored) {}

                    if ($hasExpiresCol) {
                        if (!$pdo->inTransaction()) {
                            throw new RuntimeException('Cannot execute subscriber expiry update without active transaction');
                        }
                        $days = (int)$meta['duration_days'];
                        $u = $pdo->prepare("SELECT package_expires_at FROM users WHERE id=? FOR UPDATE");
                        $u->execute([$invoice['user_id']]);
                        $userRow = $u->fetch(PDO::FETCH_ASSOC);
                        if ($userRow === false) {
                            throw new RuntimeException('Failed to lock subscriber row for recharge entitlement update');
                        }
                        $currentExpiry = $userRow['package_expires_at'] ?? null;

                        $tz = new DateTimeZone('Asia/Dhaka');
                        $now = new DateTimeImmutable('now', $tz);
                        $baseDt = $now;
                        if (!empty($currentExpiry)) {
                            try {
                                $expDt = new DateTimeImmutable((string)$currentExpiry, $tz);
                                if ($expDt > $now) $baseDt = $expDt;
                            } catch (Throwable $e) {}
                        }
                        $newExpiry = $baseDt->modify("+{$days} days")->format('Y-m-d');

                        $pdo->prepare("UPDATE users SET package_expires_at = ?, account_status='active' WHERE id=?")
                            ->execute([$newExpiry, $invoice['user_id']]);
                        if (function_exists('app_log')) {
                            app_log('recharge', "User {$invoice['user_id']} recharged {$days} day(s), new expiry {$newExpiry}");
                        }
                    } else {
                        $pdo->prepare("UPDATE users SET account_status='active' WHERE id=?")->execute([$invoice['user_id']]);
                    }
                }

                // Package migration (upgrade / downgrade) post-settlement execution
                if (in_array(($meta['type'] ?? ''), ['upgrade', 'downgrade', 'package_migration'], true) && !empty($meta['target_package_id'])) {
                    $targetPkgId = (int)$meta['target_package_id'];
                    $pkgStmt = $pdo->prepare("SELECT speed_mbps FROM packages WHERE id=?");
                    $pkgStmt->execute([$targetPkgId]);
                    $speed = (int)$pkgStmt->fetchColumn();
                    $pdo->prepare("UPDATE users SET package_id=?, package_speed_mbps=?, account_status='active', service_status='active' WHERE id=?")
                        ->execute([$targetPkgId, $speed, $invoice['user_id']]);
                    if (function_exists('app_log')) {
                        app_log('package', "User {$invoice['user_id']} successfully migrated to package {$targetPkgId} ({$speed} Mbps) post-settlement.");
                    }
                    $pkgMigNotif = [
                        'user_id' => (int)$invoice['user_id'],
                        'title' => 'Package Migration Activated!',
                        'message' => "Your connection has been successfully upgraded to package #{$targetPkgId} ({$speed} Mbps).",
                        'type' => 'success',
                        'link' => null
                    ];
                    $queuedNotifications[] = $pkgMigNotif;
                    self::persistOutboxEvent($pdo, $invoiceId, (int)$invoice['user_id'], 'package_migration', $pkgMigNotif);
                }

                // Store order post-settlement execution
                if (($meta['type'] ?? '') === 'store_order') {
                    $orderId = !empty($meta['order_id']) ? (int)$meta['order_id'] : 0;
                    if (!$orderId && !empty($meta['order_number'])) {
                        $findStmt = $pdo->prepare("SELECT id FROM store_orders WHERE order_number = ? LIMIT 1");
                        $findStmt->execute([$meta['order_number']]);
                        $orderId = (int)$findStmt->fetchColumn();
                    }
                    if ($orderId > 0) {
                        $pdo->prepare("UPDATE store_orders SET status='paid' WHERE id=?")->execute([$orderId]);
                        // Atomically reserve/decrement stock
                        $itemsStmt = $pdo->prepare("SELECT product_id, quantity FROM store_order_items WHERE order_id=?");
                        $itemsStmt->execute([$orderId]);
                        foreach ($itemsStmt->fetchAll(PDO::FETCH_ASSOC) as $it) {
                            $pdo->prepare("UPDATE products SET stock_quantity = GREATEST(0, stock_quantity - ?) WHERE id=?")
                                ->execute([(int)$it['quantity'], (int)$it['product_id']]);
                        }
                        $storeNotif = [
                            'user_id' => (int)$invoice['user_id'],
                            'title' => 'Store Order Confirmed!',
                            'message' => "Your store order #{$orderId} has been confirmed and paid. Hardware assignment is being prepared.",
                            'type' => 'success',
                            'link' => null
                        ];
                        $queuedNotifications[] = $storeNotif;
                        self::persistOutboxEvent($pdo, $invoiceId, (int)$invoice['user_id'], 'store_order', $storeNotif);
                    }
                }
            }

            if ($ownsTx) {
                if (!$pdo->inTransaction()) {
                    throw new RuntimeException('Settlement transaction lost before commit.');
                }
                $pdo->commit();
            }

            // POST-COMMIT NOTIFICATION LIFECYCLE:
            // If the service owns the transaction, $pdo->commit() succeeded above, so we dispatch immediately.
            // If the caller owns the transaction ($ownsTx === false), we MUST NOT dispatch yet!
            // Returning the queued notifications lets the outer owner dispatch them strictly after its commit succeeds.
            $notificationsDispatched = 0;
            if ($ownsTx) {
                $notificationsDispatched = self::dispatchDeferredNotifications($pdo, $queuedNotifications, $invoiceId);
                $remainingQueued = [];
            } else {
                $remainingQueued = $queuedNotifications;
            }

            if ($transitioned) {
                return [
                    'status' => 'settled',
                    'transitioned' => true,
                    'message' => 'Payment settled successfully.',
                    'owns_tx' => $ownsTx,
                    'notifications_dispatched' => $notificationsDispatched,
                    'queued_notifications' => $remainingQueued
                ];
            }
            if (!empty($isDuplicateCapture)) {
                return [
                    'status' => 'duplicate_payment_captured',
                    'transitioned' => false,
                    'is_duplicate_capture' => true,
                    'reconciliation_id' => $duplicateReconcilId,
                    'message' => "Invoice #$invoiceId was already settled. Provider captured duplicate payment ({$gtwTxn}). Preserved in reconciliation ledger for admin refund/credit review.",
                    'owns_tx' => $ownsTx,
                    'notifications_dispatched' => 0,
                    'queued_notifications' => []
                ];
            }
            if ($isAlreadyPaid) {
                return [
                    'status' => 'already_settled',
                    'transitioned' => false,
                    'message' => 'Invoice was already paid.',
                    'owns_tx' => $ownsTx,
                    'notifications_dispatched' => 0,
                    'queued_notifications' => []
                ];
            }
            return [
                'status' => 'failed',
                'transitioned' => false,
                'message' => 'Payment was not confirmed.',
                'owns_tx' => $ownsTx,
                'notifications_dispatched' => 0,
                'queued_notifications' => []
            ];

        } catch (Throwable $e) {
            if ($ownsTx && $pdo->inTransaction()) {
                $pdo->rollBack();
            }
            if ($ownsTx && $txAttempt < $maxAttempts && (string)$e->getCode() === '40001') {
                usleep(random_int(5000, 25000));
                continue;
            }
            throw $e;
        }
        }
        throw new RuntimeException('Payment settlement exhausted transaction retry attempts.');
    }

    /**
     * Atomically approve a payment transaction from Admin verification.
     * Enforces Level 1 (invoices) -> Level 2 (payment_transactions) global lock ordering.
     *
     * @return array [
     *   'status' => 'approved' | 'approved_already_paid' | 'already_processed' | 'error',
     *   'transitioned' => bool,
     *   'message' => string,
     *   'invoice_id' => int
     * ]
     */
    public static function settleAdminManualApproval(PDO $pdo, int $trxId, int $adminId = 1, string $adminUsername = 'admin'): array
    {
        $preCheck = $pdo->prepare("SELECT invoice_id FROM payment_transactions WHERE id = ?");
        $preCheck->execute([$trxId]);
        $invId = (int)$preCheck->fetchColumn();
        if (!$invId) {
            return ['status' => 'error', 'transitioned' => false, 'message' => "Transaction #$trxId not found.", 'invoice_id' => 0];
        }

        $ownsTx = false;
        if (!$pdo->inTransaction()) {
            $pdo->beginTransaction();
            $ownsTx = true;
        }
        if (!$pdo->inTransaction()) {
            throw new \LogicException("Cannot execute locking read without active transaction");
        }
        $queuedNotifications = [];
        try {
            // LEVEL 1: Lock invoice row FIRST
            $invStmt = $pdo->prepare("SELECT * FROM invoices WHERE id = ? FOR UPDATE");
            $invStmt->execute([$invId]);
            $inv = $invStmt->fetch(PDO::FETCH_ASSOC);

            if (!$inv) {
                if ($ownsTx && $pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                return ['status' => 'error', 'transitioned' => false, 'message' => "Invoice #$invId not found.", 'invoice_id' => $invId];
            }
            if ($inv['status'] === 'cancelled') {
                if ($ownsTx && $pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                return ['status' => 'error', 'transitioned' => false, 'message' => "Invoice #$invId is cancelled and cannot be paid.", 'invoice_id' => $invId];
            }

            // LEVEL 2: Lock transaction row SECOND
            $stmt = $pdo->prepare("SELECT * FROM payment_transactions WHERE id = ? FOR UPDATE");
            $stmt->execute([$trxId]);
            $trx = $stmt->fetch(PDO::FETCH_ASSOC);

            if (!$trx) {
                if ($ownsTx && $pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                return ['status' => 'error', 'transitioned' => false, 'message' => "Transaction #$trxId not found.", 'invoice_id' => $invId];
            }

            // Security invariant: Prevent unverified automated provider checkout attempts
            // (e.g. standard bkash, nagad, sslcommerz checkout flows) from being approved via manual approval.
            // Real provider gateway transactions must be verified via signed callbacks or contain manual payment evidence.
            $automatedGateways = ['bkash', 'nagad', 'sslcommerz', 'amarpay', 'shurjopay', 'stripe'];
            $gw = strtolower((string)($trx['gateway'] ?? ''));
            if (in_array($gw, $automatedGateways, true)) {
                $rawMeta = json_decode((string)($trx['raw_response'] ?? ''), true);
                $hasManualEvidence = (!empty($trx['sender_number']) && strlen(trim((string)$trx['sender_number'])) >= 4)
                    || (is_array($rawMeta) && (
                        (isset($rawMeta['approved_via']) && $rawMeta['approved_via'] === 'admin_invoices') ||
                        (!empty($rawMeta['manual_reference']) && strlen(trim((string)$rawMeta['manual_reference'])) >= 4)
                    ));
                if (!$hasManualEvidence) {
                    if ($ownsTx && $pdo->inTransaction()) {
                        $pdo->rollBack();
                    }
                    return [
                        'status' => 'error',
                        'transitioned' => false,
                        'message' => "Manual admin approval cannot approve unverified automated gateway '{$trx['gateway']}' transaction #$trxId. Real provider gateway checkout attempts must be verified via signed callbacks or contain manual payment evidence.",
                        'invoice_id' => $invId
                    ];
                }
            }

            if ($trx['status'] !== 'pending' && $trx['status'] !== 'initiated') {
                if ($ownsTx && $pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                return [
                    'status' => 'already_processed',
                    'transitioned' => false,
                    'message' => "Payment ID #$trxId has already been processed (current status: {$trx['status']}).",
                    'invoice_id' => $invId
                ];
            }

            // Update transaction to approved and stamp administrative provenance
            $currRaw = (string)($trx['raw_response'] ?? '');
            $rawDecoded = json_decode($currRaw, true);
            if (is_array($rawDecoded)) {
                $rawDecoded['settled_by_admin_id'] = $adminId;
                $rawDecoded['settled_by_admin_username'] = $adminUsername;
                $rawDecoded['settled_at'] = date('c');
                $newRaw = json_encode($rawDecoded, JSON_UNESCAPED_UNICODE);
            } else {
                $newRaw = json_encode([
                    'admin_id' => $adminId,
                    'admin_username' => $adminUsername,
                    'approved_via' => 'admin_invoices',
                    'settled_at' => date('c'),
                    'legacy_raw' => $currRaw
                ], JSON_UNESCAPED_UNICODE);
            }
            $updateTrx = $pdo->prepare("UPDATE payment_transactions SET status = 'approved', raw_response = ? WHERE id = ? AND status IN ('pending', 'initiated')");
            $updateTrx->execute([$newRaw, $trxId]);
            if ($updateTrx->rowCount() === 0) {
                if ($ownsTx && $pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                return [
                    'status' => 'already_processed',
                    'transitioned' => false,
                    'message' => "Payment ID #$trxId was already updated by another session.",
                    'invoice_id' => $invId
                ];
            }

            $wasPending = ($inv['status'] === 'pending');
            $nowStr = date('Y-m-d H:i:s');

            if ($wasPending) {
                $hasPaidAt = false;
                try {
                    $chkPaid = $pdo->query("SHOW COLUMNS FROM invoices LIKE 'paid_at'")->fetch();
                    $hasPaidAt = !empty($chkPaid);
                } catch (Throwable $eIgnored) {}

                if ($hasPaidAt) {
                    $pdo->prepare("UPDATE invoices SET status = 'paid', paid_at = ? WHERE id = ? AND status = 'pending'")
                        ->execute([$nowStr, $invId]);
                } else {
                    $pdo->prepare("UPDATE invoices SET status = 'paid' WHERE id = ? AND status = 'pending'")
                        ->execute([$invId]);
                }

                if (!empty($inv['user_id'])) {
                    $meta = json_decode((string)($inv['meta'] ?? ''), true) ?: [];
                    $days = (int)(!empty($meta['duration_days']) ? $meta['duration_days'] : (!empty($inv['duration_days']) ? $inv['duration_days'] : 30));

                    $userStmt = $pdo->prepare("SELECT package_expires_at FROM users WHERE id = ? FOR UPDATE");
                    $userStmt->execute([$inv['user_id']]);
                    $currentExpiry = $userStmt->fetchColumn();

                    $tz = new DateTimeZone('Asia/Dhaka');
                    $now = new DateTimeImmutable('now', $tz);
                    $baseDt = $now;
                    if (!empty($currentExpiry)) {
                        try {
                            $expDt = new DateTimeImmutable((string)$currentExpiry, $tz);
                            if ($expDt > $now) $baseDt = $expDt;
                        } catch (Throwable $e) {}
                    }
                    $newExpiry = $baseDt->modify("+{$days} days")->format('Y-m-d H:i:s');

                    $hasExpiresCol = false;
                    $hasServiceStatusCol = false;
                    try {
                        $chk = $pdo->query("SHOW COLUMNS FROM users LIKE 'package_expires_at'")->fetch();
                        $hasExpiresCol = !empty($chk);
                        $chkSvc = $pdo->query("SHOW COLUMNS FROM users LIKE 'service_status'")->fetch();
                        $hasServiceStatusCol = !empty($chkSvc);
                    } catch (Throwable $eIgnored) {}

                    if ($hasExpiresCol && $hasServiceStatusCol) {
                        $pdo->prepare("UPDATE users SET account_status = 'active', service_status = 'active', package_expires_at = ? WHERE id = ?")
                            ->execute([$newExpiry, $inv['user_id']]);
                    } elseif ($hasExpiresCol) {
                        $pdo->prepare("UPDATE users SET account_status = 'active', package_expires_at = ? WHERE id = ?")
                            ->execute([$newExpiry, $inv['user_id']]);
                    } else {
                        $pdo->prepare("UPDATE users SET account_status = 'active' WHERE id = ?")
                            ->execute([$inv['user_id']]);
                    }

                    if (class_exists('Notifier')) {
                        $adminVerifiedNotif = [
                            'user_id' => (int)$inv['user_id'],
                            'title' => 'Payment Verified',
                            'message' => "Your manual payment of BDT " . number_format((float)$trx['amount'], 2) . " has been verified and approved. Your subscription has been extended by $days days.",
                            'type' => 'success',
                            'link' => '/pages/invoice_view.php?id=' . $invId
                        ];
                        $queuedNotifications[] = $adminVerifiedNotif;
                        self::persistOutboxEvent($pdo, $invId, (int)$inv['user_id'], 'admin_payment_verified', $adminVerifiedNotif);
                    }
                }
            }

            // Synchronize blockchain_payments status if matching transaction hash exists
            try {
                $trxCode = !empty($trx['trx_id']) ? $trx['trx_id'] : (!empty($trx['gateway_txn_id']) ? $trx['gateway_txn_id'] : '');
                if ($trxCode !== '') {
                    $chkBc = $pdo->query("SHOW TABLES LIKE 'blockchain_payments'")->fetch();
                    if (!empty($chkBc)) {
                        $pdo->prepare("UPDATE blockchain_payments SET status = 'confirmed' WHERE tx_hash = ? AND status = 'pending_verification'")
                            ->execute([$trxCode]);
                    }
                }
            } catch (Throwable $eIgnored) {}

            if (function_exists('app_log')) {
                app_log('payment', "Admin #{$adminId} ({$adminUsername}) approved payment #{$trxId} for invoice #{$invId}");
            }

            if ($ownsTx && $pdo->inTransaction()) {
                $pdo->commit();
            }

            // POST-COMMIT NOTIFICATION LIFECYCLE:
            // If the service owns the transaction, $pdo->commit() succeeded above, so we dispatch immediately.
            // If the caller owns the transaction ($ownsTx === false), we MUST NOT dispatch yet!
            // Returning the queued notifications lets the outer owner dispatch them strictly after its commit succeeds.
            $notificationsDispatched = 0;
            if ($ownsTx) {
                $notificationsDispatched = self::dispatchDeferredNotifications($pdo, $queuedNotifications, $invId);
                $remainingQueued = [];
            } else {
                $remainingQueued = $queuedNotifications;
            }

            return [
                'status' => $wasPending ? 'approved' : 'approved_already_paid',
                'transitioned' => $wasPending,
                'message' => "Payment ID #$trxId verified & approved successfully!" . ($wasPending ? " User subscription extended." : " (Invoice was already marked paid)."),
                'invoice_id' => $invId,
                'owns_tx' => $ownsTx,
                'notifications_dispatched' => $notificationsDispatched,
                'queued_notifications' => $remainingQueued
            ];
        } catch (Throwable $e) {
            if ($ownsTx && $pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }
    }

    /**
     * Atomically reject a payment transaction from Admin verification.
     * Enforces Level 1 (invoices) -> Level 2 (payment_transactions) global lock ordering.
     */
    public static function settleAdminManualRejection(PDO $pdo, int $trxId, int $adminId = 1, string $adminUsername = 'admin'): array
    {
        $preCheck = $pdo->prepare("SELECT invoice_id FROM payment_transactions WHERE id = ?");
        $preCheck->execute([$trxId]);
        $invId = (int)$preCheck->fetchColumn();

        $ownsTx = false;
        if (!$pdo->inTransaction()) {
            $pdo->beginTransaction();
            $ownsTx = true;
        }
        if (!$pdo->inTransaction()) {
            throw new \LogicException("Cannot execute locking read without active transaction");
        }
        try {
            if ($invId) {
                // LEVEL 1: Lock invoice row FIRST
                $pdo->prepare("SELECT id FROM invoices WHERE id = ? FOR UPDATE")->execute([$invId]);
            }
            // LEVEL 2: Fetch and update transaction row SECOND
            $trxStmt = $pdo->prepare("SELECT * FROM payment_transactions WHERE id = ? FOR UPDATE");
            $trxStmt->execute([$trxId]);
            $trxRow = $trxStmt->fetch(PDO::FETCH_ASSOC);

            $stmt = $pdo->prepare("UPDATE payment_transactions SET status = 'rejected' WHERE id = ? AND status IN ('pending', 'initiated')");
            $stmt->execute([$trxId]);
            if ($stmt->rowCount() > 0) {
                if ($trxRow) {
                    $trxCode = !empty($trxRow['trx_id']) ? $trxRow['trx_id'] : (!empty($trxRow['gateway_txn_id']) ? $trxRow['gateway_txn_id'] : '');
                    if ($trxCode !== '') {
                        try {
                            $chkBc = $pdo->query("SHOW TABLES LIKE 'blockchain_payments'")->fetch();
                            if (!empty($chkBc)) {
                                $pdo->prepare("UPDATE blockchain_payments SET status = 'rejected' WHERE tx_hash = ? AND status = 'pending_verification'")
                                    ->execute([$trxCode]);
                            }
                        } catch (Throwable $eIgnored) {}
                    }
                }

                if (function_exists('app_log')) {
                    app_log('payment', "Admin #{$adminId} ({$adminUsername}) rejected payment #{$trxId}");
                }
                if ($ownsTx && $pdo->inTransaction()) {
                    $pdo->commit();
                }
                return [
                    'status' => 'rejected',
                    'transitioned' => false,
                    'message' => "Payment ID #$trxId marked as rejected.",
                    'invoice_id' => $invId,
                    'owns_tx' => $ownsTx,
                    'notifications_dispatched' => 0,
                    'queued_notifications' => []
                ];
            } else {
                if ($ownsTx && $pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                return [
                    'status' => 'already_processed',
                    'transitioned' => false,
                    'message' => "Payment ID #$trxId could not be rejected (already processed or not pending).",
                    'invoice_id' => $invId,
                    'owns_tx' => $ownsTx,
                    'notifications_dispatched' => 0,
                    'queued_notifications' => []
                ];
            }
        } catch (Throwable $e) {
            if ($ownsTx && $pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }
    }

    /**
     * Atomically resolve a duplicate payment reconciliation record.
     * Enforces Level 1 (invoices) -> Level 2 (payment_reconciliations) global lock ordering.
     *
     * @param PDO $pdo
     * @param int $reconciliationId
     * @param string $resolutionAction One of: 'credit_applied', 'refund_pending', 'refunded', 'rejected'
     * @param string $adminNotes Mandatory rationale / audit note (min 5 chars)
     * @param int $adminId Authenticated administrator ID
     * @param string $adminUsername Authenticated administrator username
     * @param array $resolutionDetails Optional structured reference ('refund_reference', 'credit_reference')
     * @return array
     */
    public static function resolveReconciliation(
        PDO $pdo,
        int $reconciliationId,
        string $resolutionAction,
        string $adminNotes,
        int $adminId = 1,
        string $adminUsername = 'admin',
        array $resolutionDetails = []
    ): array {
        if ($adminId <= 0) {
            return [
                'status' => 'error',
                'message' => "Invalid administrator ID ($adminId). Identity must be server-side authenticated.",
                'reconciliation_id' => $reconciliationId
            ];
        }

        $allowedActions = ['credit_applied', 'refund_pending', 'refunded', 'rejected'];
        if (!in_array($resolutionAction, $allowedActions, true)) {
            return [
                'status' => 'error',
                'message' => "Invalid resolution action '{$resolutionAction}'. Allowed: " . implode(', ', $allowedActions),
                'reconciliation_id' => $reconciliationId
            ];
        }

        $adminNotes = trim($adminNotes);
        if (strlen($adminNotes) < 5) {
            return [
                'status' => 'error',
                'message' => "Admin resolution notes are required (minimum 5 characters).",
                'reconciliation_id' => $reconciliationId
            ];
        }

        // Financial integrity check: 'refunded' requires verifiable refund reference
        $refundRef = trim((string)($resolutionDetails['refund_reference'] ?? ''));
        if ($resolutionAction === 'refunded' && $refundRef === '' && stripos($adminNotes, 'ref:') === false && stripos($adminNotes, 'voucher') === false && stripos($adminNotes, 'trx:') === false) {
            return [
                'status' => 'error',
                'message' => "A structured refund reference (MFS TrxID, Bank voucher #, or Cash slip #) is mandatory when recording status as 'refunded'.",
                'reconciliation_id' => $reconciliationId
            ];
        }

        $creditRef = trim((string)($resolutionDetails['credit_reference'] ?? ''));

        $ownsTx = false;
        if (!$pdo->inTransaction()) {
            $pdo->beginTransaction();
            $ownsTx = true;
        }
        if (!$pdo->inTransaction()) {
            throw new \LogicException("Cannot execute locking read without active transaction");
        }

        try {
            // Check table exists
            $rChk = $pdo->query("SHOW TABLES LIKE 'payment_reconciliations'")->fetch();
            if (empty($rChk)) {
                if ($ownsTx && $pdo->inTransaction()) $pdo->rollBack();
                return ['status' => 'error', 'message' => "Table payment_reconciliations does not exist.", 'reconciliation_id' => $reconciliationId];
            }

            // Fetch reconciliation row FOR UPDATE
            $recStmt = $pdo->prepare("SELECT * FROM payment_reconciliations WHERE id = ? FOR UPDATE");
            $recStmt->execute([$reconciliationId]);
            $rec = $recStmt->fetch(PDO::FETCH_ASSOC);

            if (!$rec) {
                if ($ownsTx && $pdo->inTransaction()) $pdo->rollBack();
                return ['status' => 'not_found', 'message' => "Reconciliation record #{$reconciliationId} not found.", 'reconciliation_id' => $reconciliationId];
            }

            // Terminal status protection: already resolved/rejected
            if (in_array($rec['reconciliation_status'], ['refunded', 'credit_applied', 'rejected'], true)) {
                if ($ownsTx && $pdo->inTransaction()) $pdo->rollBack();
                return [
                    'status' => 'already_resolved',
                    'message' => "Reconciliation record #{$reconciliationId} is already closed with status '{$rec['reconciliation_status']}'.",
                    'reconciliation_id' => $reconciliationId,
                    'current_status' => $rec['reconciliation_status']
                ];
            }

            // Lock invoice row
            $invId = (int)$rec['invoice_id'];
            if ($invId > 0) {
                $pdo->prepare("SELECT id FROM invoices WHERE id = ? FOR UPDATE")->execute([$invId]);
            }

            // Append structured audit entry to admin_notes
            $refMeta = '';
            if ($refundRef !== '') $refMeta .= " | RefundRef: {$refundRef}";
            if ($creditRef !== '') $refMeta .= " | CreditRef: {$creditRef}";
            if ($resolutionAction === 'credit_applied') {
                $refMeta .= " | Note: No automated wallet ledger in current schema; credit recorded as manual adjustment memo";
            }

            $auditStamp = "\n[" . strtoupper($resolutionAction) . " by admin #{$adminId} ({$adminUsername}) at " . date('Y-m-d H:i:s') . $refMeta . "]: " . $adminNotes;
            $newNotes = trim(($rec['admin_notes'] ?? '') . $auditStamp);

            $updStmt = $pdo->prepare(
                "UPDATE payment_reconciliations
                 SET reconciliation_status = ?,
                     admin_notes = ?,
                     resolved_by_admin_id = ?,
                     resolved_at = NOW(),
                     updated_at = NOW()
                 WHERE id = ?"
            );
            $updStmt->execute([$resolutionAction, $newNotes, $adminId, $reconciliationId]);

            // Enqueue audit outbox event
            $alertPayload = [
                'reconciliation_id' => $reconciliationId,
                'invoice_id' => $invId,
                'user_id' => (int)($rec['user_id'] ?? 0),
                'gateway' => $rec['gateway'],
                'gateway_txn_id' => $rec['gateway_txn_id'],
                'amount' => (float)$rec['amount'],
                'resolution_action' => $resolutionAction,
                'resolved_by_admin_id' => $adminId,
                'resolved_by_admin_username' => $adminUsername,
                'refund_reference' => $refundRef,
                'credit_reference' => $creditRef,
                'ledger_effect' => ($resolutionAction === 'credit_applied') ? 'manual_adjustment_memo' : (($resolutionAction === 'refunded') ? 'offline_refund_disbursed' : 'status_update'),
                'title' => "Payment reconciliation #{$reconciliationId} resolved: {$resolutionAction}",
                'message' => "Reconciliation #{$reconciliationId} for invoice #{$invId} (Amount: {$rec['amount']} BDT, Trx: {$rec['gateway_txn_id']}) resolved as '{$resolutionAction}'."
            ];
            self::persistOutboxEvent($pdo, $invId, (int)($rec['user_id'] ?? 1), 'admin_reconciliation_resolved', $alertPayload);

            if (function_exists('app_log')) {
                app_log('reconciliation', "Admin #{$adminId} ({$adminUsername}) resolved reconciliation #{$reconciliationId} as {$resolutionAction}");
            }

            if ($ownsTx && $pdo->inTransaction()) {
                $pdo->commit();
            }

            return [
                'status' => 'resolved',
                'reconciliation_id' => $reconciliationId,
                'invoice_id' => $invId,
                'resolution_action' => $resolutionAction,
                'message' => "Reconciliation record #{$reconciliationId} successfully transitioned to '{$resolutionAction}'."
            ];
        } catch (Throwable $e) {
            if ($ownsTx && $pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }
    }
}
