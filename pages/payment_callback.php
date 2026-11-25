<?php
declare(strict_types=1);
require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../includes/lib/PaymentSettlementService.php';
if (session_status() === PHP_SESSION_NONE) session_start();

$isJsonClient = str_contains($_SERVER['HTTP_ACCEPT'] ?? '', 'application/json')
             || str_contains($_SERVER['CONTENT_TYPE'] ?? '', 'application/json');

try {
    $requestPayload = array_merge($_GET, $_POST);
    $invoiceId = filter_input(INPUT_GET, 'invoice_id', FILTER_VALIDATE_INT) ?: (int)($requestPayload['invoice_id'] ?? 0);
    if (!$invoiceId) throw new Exception("Missing invoice_id.");

    // Fast check invoice existence
    $stmt = $pdo->prepare("SELECT * FROM invoices WHERE id=? LIMIT 1");
    $stmt->execute([$invoiceId]);
    $invoice = $stmt->fetch(PDO::FETCH_ASSOC);
    if (!$invoice) throw new Exception("Invoice not found.");

    if ($invoice['status'] === 'cancelled') {
        throw new Exception("Cancelled invoices cannot be paid.");
    }

    // Determine authorized viewer: invoice owner or active administrator confirmed in database
    $isAuthorizedViewer = false;
    if (!empty($_SESSION['user_id']) && (int)$_SESSION['user_id'] === (int)$invoice['user_id']) {
        $isAuthorizedViewer = true;
    } elseif (!empty($_SESSION['admin_id'])) {
        try {
            $chkAdmin = $pdo->prepare("SELECT id FROM admins WHERE id = ? LIMIT 1");
            $chkAdmin->execute([(int)$_SESSION['admin_id']]);
            if ($chkAdmin->fetchColumn()) {
                $isAuthorizedViewer = true;
            }
        } catch (Throwable $e) {}
    }

    // If invoice is already paid, inspect if external callback data arrived.
    // If no external transaction data is present (e.g. user refreshed the page or visited manually),
    // short-circuit gracefully to the settled view without re-running payment adapters.
    // BUT if real provider callback data IS present, allow it to be processed through PaymentSettlementService
    // so any genuine late duplicate capture is preserved in the reconciliation ledger rather than dropped.
    $hasExternalCallbackData = !empty($requestPayload['paymentID'])
        || !empty($requestPayload['val_id'])
        || !empty($requestPayload['trans_id'])
        || !empty($requestPayload['trx_id'])
        || !empty($requestPayload['gateway_txn_id'])
        || !empty($requestPayload['status'])
        || !empty($requestPayload['amount']);

    if ($invoice['status'] === 'paid' && !$hasExternalCallbackData) {
        if ($isJsonClient) {
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode(['status' => 'already_settled', 'success' => true, 'message' => 'Invoice was already paid.']);
            exit;
        }

        $pageTitle = 'Payment Settlement — MK Net ISP';
        $metaRobots = 'noindex, nofollow';
        include __DIR__ . '/../includes/header.php';
        ?>
        <main class="container">
        <div class="card" style="max-width:480px;margin:40px auto;text-align:center;padding:24px;">
            <h2 style="color:#0a6;">✅ Payment Already Settled</h2>
            <?php if ($isAuthorizedViewer): ?>
                <p>Invoice #<?= h($invoiceId) ?> has already been paid and settled.</p>
                <?php if (!empty($invoice['user_id'])): ?><p><a class="btn primary" href="/pages/invoice_view.php?id=<?= h($invoiceId) ?>">View Invoice</a></p><?php endif; ?>
                <p><a href="/pages/dashboard.php">Back to Dashboard</a></p>
            <?php else: ?>
                <p>This payment has already been processed and confirmed.</p>
                <p>To view your invoice details, please sign in to your self-care subscriber portal.</p>
                <p><a class="btn primary" href="/pages/selfcare_login.php">Subscriber Login</a></p>
            <?php endif; ?>
        </div>
        </main>
        <?php include __DIR__ . '/../includes/footer.php'; ?>
        <?php
        exit;
    }

    // Which gateway is this callback from? Fail closed on any simulated callback attempt in production
    $rawGateway = (string)($requestPayload['gateway'] ?? '');
    $isSimulatedRequest = str_ends_with($rawGateway, '_sim')
        || !empty($requestPayload['simulate'])
        || !empty($requestPayload['sim'])
        || !empty($requestPayload['test_payment']);

    if ($isSimulatedRequest && (!function_exists('mknet_is_local_simulation_allowed') || !mknet_is_local_simulation_allowed())) {
        throw new Exception("Simulated payments are strictly prohibited in non-local environments.");
    }

    $attemptId = filter_input(INPUT_GET, 'attempt_id', FILTER_VALIDATE_INT) ?: (int)($requestPayload['attempt_id'] ?? 0);
    $gatewayName = preg_replace('/_sim$/', '', $rawGateway) ?: null;
    if (!$gatewayName) {
        if ($attemptId > 0) {
            $tx = $pdo->prepare("SELECT gateway FROM payment_transactions WHERE id=? AND invoice_id=? LIMIT 1");
            $tx->execute([$attemptId, $invoiceId]);
            $gatewayName = $tx->fetchColumn();
        }
        if (!$gatewayName) {
            $tx = $pdo->prepare("SELECT gateway FROM payment_transactions WHERE invoice_id=? AND status IN ('pending', 'initiated') ORDER BY id DESC LIMIT 1");
            $tx->execute([$invoiceId]);
            $gatewayName = $tx->fetchColumn();
        }
        if (!$gatewayName) {
            $tx = $pdo->prepare("SELECT gateway FROM payment_transactions WHERE invoice_id=? ORDER BY id DESC LIMIT 1");
            $tx->execute([$invoiceId]);
            $gatewayName = $tx->fetchColumn() ?: 'manual';
        }
    }

    $adapter = PaymentGatewayFactory::make($gatewayName);
    $result = $adapter->handleCallback($requestPayload);

    // If gateway flagged payment for manual review
    if (!empty($result['held_for_review'])) {
        app_log('payment', "Payment held for risk review on invoice #{$invoiceId}", $result['raw'] ?? []);
        throw new Exception("Payment was received but held for security review by merchant risk rules. Please contact support.");
    }

    // Amount reconciliation
    if (!empty($result['success']) && isset($result['validated_amount']) && $result['validated_amount'] !== null) {
        if (abs((float)$result['validated_amount'] - (float)$invoice['amount']) > 0.01) {
            throw new Exception("Payment amount mismatch: expected {$invoice['amount']} BDT, validated {$result['validated_amount']} BDT.");
        }
    }

    // Execute atomic settlement
    $settlement = PaymentSettlementService::settle($pdo, $invoiceId, $result, $attemptId);
    if ($settlement['status'] === 'error') {
        throw new Exception($settlement['message']);
    }
    if ($settlement['status'] === 'replay_blocked') {
        throw new Exception($settlement['message']);
    }

    $isDuplicateCapture = ($settlement['status'] === 'duplicate_payment_captured');
    $isSettledOrPaid = in_array($settlement['status'], ['settled', 'already_settled', 'duplicate_payment_captured']);

    // Server-to-server or API client receives clean JSON response
    if ($isJsonClient) {
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode([
            'status' => $settlement['status'],
            'success' => $isSettledOrPaid,
            'is_duplicate_capture' => $isDuplicateCapture,
            'reconciliation_id' => $settlement['reconciliation_id'] ?? null,
            'message' => $settlement['message']
        ]);
        exit;
    }

    $pageTitle = 'Payment Settlement — MK Net ISP';
    $metaRobots = 'noindex, nofollow';
    include __DIR__ . '/../includes/header.php';
    ?>
    <main class="container">
    <div class="card" style="max-width:480px;margin:40px auto;text-align:center;padding:24px;">
      <?php if ($isDuplicateCapture): ?>
        <h2 style="color:#f59e0b;">⚠️ Duplicate Payment Captured</h2>
        <p style="color:#cbd5e1;">Invoice #<?= h($invoiceId) ?> was already settled. Your provider payment has been verified and safely logged into our reconciliation ledger (Reference #<?= (int)($settlement['reconciliation_id'] ?? 0) ?>).</p>
        <p style="color:#94a3b8; font-size:0.9rem;">Our billing team will review this transaction to issue a refund or apply an account credit. For assistance, please contact customer support.</p>
        <p><a class="btn primary" href="/pages/dashboard.php">Back to Dashboard</a></p>
      <?php elseif ($isSettledOrPaid): ?>
        <h2 style="color:#0a6;">✅ Payment Successful</h2>
        <?php if ($isAuthorizedViewer): ?>
            <p>Invoice #<?= h($invoiceId) ?> has been <?= ($settlement['status'] === 'already_settled') ? 'settled and confirmed' : 'paid' ?>.</p>
            <?php if (!empty($invoice['user_id'])): ?><p><a class="btn primary" href="/pages/invoice_view.php?id=<?= h($invoiceId) ?>">View Invoice</a></p><?php endif; ?>
            <p><a href="/pages/dashboard.php">Back to Dashboard</a></p>
        <?php else: ?>
            <p>Your payment has been successfully received and confirmed. Thank you!</p>
            <p>To view your detailed invoice, please sign in to your subscriber portal.</p>
            <p><a class="btn primary" href="/pages/selfcare_login.php">Subscriber Login</a></p>
        <?php endif; ?>
      <?php else: ?>
        <h2 style="color:#b00020;">Payment Not Confirmed</h2>
        <p>We couldn't confirm this payment. If money was deducted, please contact support with your invoice number.</p>
        <p><a class="btn" href="/pages/payment_redirect.php?invoice_id=<?= h($invoiceId) ?>">Try Again</a></p>
      <?php endif; ?>
    </div>
    </main>
    <?php include __DIR__ . '/../includes/footer.php'; ?>
    <?php
    exit;

} catch (Throwable $ex) {
    if ($pdo instanceof PDO && $pdo->inTransaction()) {
        $pdo->rollBack();
    }
    app_log('payment_callback', $ex->getMessage());

    $isTransientError = ($ex instanceof PDOException)
        || str_contains($ex->getMessage(), 'Deadlock')
        || str_contains($ex->getMessage(), 'Connection')
        || str_contains($ex->getMessage(), 'server has gone away');

    $httpCode = $isTransientError ? 503 : 400;
    http_response_code($httpCode);

    if ($isJsonClient ?? false) {
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode([
            'status' => 'error',
            'success' => false,
            'retryable' => $isTransientError,
            'message' => 'Payment confirmation failed. Please contact support.'
        ]);
        exit;
    }

    $pageTitle = 'Payment Status — MK Net ISP';
    $metaRobots = 'noindex, nofollow';
    include __DIR__ . '/../includes/header.php';
    $safeErrorMsg = 'We could not confirm your payment request. Please try again or contact support.';
    echo '<main class="container"><div class="card" style="max-width:480px;margin:40px auto;">';
    echo '<h2>Callback Error</h2><p>' . h($safeErrorMsg) . '</p>';
    echo '<p><a href="' . h(base_url('pages/dashboard.php')) . '">Back to Dashboard</a></p></div></main>';
    include __DIR__ . '/../includes/footer.php';
    exit;
}
