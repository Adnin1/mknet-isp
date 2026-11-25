<?php
declare(strict_types=1);

require_once __DIR__ . '/GatewayInterface.php';
require_once __DIR__ . '/SslcommerzGateway.php';
require_once __DIR__ . '/BkashGateway.php';
require_once __DIR__ . '/NagadGateway.php';
require_once __DIR__ . '/RocketGateway.php';
require_once __DIR__ . '/UpayGateway.php';
require_once __DIR__ . '/CardGateway.php';
require_once __DIR__ . '/ManualGateway.php';
require_once __DIR__ . '/StripeGateway.php';
require_once __DIR__ . '/PaypalGateway.php';

class PaymentGatewayFactory
{
    public const GATEWAYS = [
        'sslcommerz' => ['label' => 'SSLCommerz (Cards, Mobile Banking & more)', 'class' => SslcommerzGateway::class],
        'bkash'      => ['label' => 'bKash', 'class' => BkashGateway::class],
        'nagad'      => ['label' => 'Nagad', 'class' => NagadGateway::class],
        'rocket'     => ['label' => 'Rocket', 'class' => RocketGateway::class],
        'upay'       => ['label' => 'Upay', 'class' => UpayGateway::class],
        'card'       => ['label' => 'Visa / Mastercard', 'class' => CardGateway::class],
        'stripe'     => ['label' => 'Stripe (International Cards)', 'class' => StripeGateway::class],
        'paypal'     => ['label' => 'PayPal (International)', 'class' => PaypalGateway::class],
        'manual'     => ['label' => 'Manual Transfer (send + submit Transaction ID)', 'class' => ManualGateway::class],
    ];

    public static function make(string $gateway): GatewayInterface
    {
        if (!isset(self::GATEWAYS[$gateway])) {
            throw new InvalidArgumentException("Unknown payment gateway: $gateway");
        }
        $class = self::GATEWAYS[$gateway]['class'];
        return new $class();
    }

    /** Record a new payment attempt in the gateway-agnostic ledger. Returns the new payment_transactions id. */
    public static function recordAttempt(PDO $pdo, int $invoiceId, ?int $userId, string $gateway, float $amount, string $currency = 'BDT'): int
    {
        try {
            static $hasCurrency = null;
            if ($hasCurrency === null) {
                try {
                    $test = $pdo->query("SHOW COLUMNS FROM payment_transactions LIKE 'currency'")->fetch();
                    $hasCurrency = !empty($test);
                } catch (Throwable $e) {
                    $hasCurrency = false;
                }
            }

            $uid = (int)($userId ?? 0);
            if ($hasCurrency) {
                $stmt = $pdo->prepare("INSERT INTO payment_transactions (invoice_id, user_id, gateway, amount, currency, status) VALUES (?,?,?,?,?, 'pending')");
                $stmt->execute([$invoiceId, $uid, $gateway, $amount, $currency]);
            } else {
                $stmt = $pdo->prepare("INSERT INTO payment_transactions (invoice_id, user_id, gateway, amount, status) VALUES (?,?,?,?, 'pending')");
                $stmt->execute([$invoiceId, $uid, $gateway, $amount]);
            }
            return (int)$pdo->lastInsertId();
        } catch (Throwable $e) {
            if (function_exists('app_log')) {
                app_log('payment', 'Failed to record payment attempt for invoice #' . $invoiceId . ': ' . $e->getMessage());
            }
            throw new RuntimeException("Database error recording payment attempt: " . $e->getMessage(), 0, $e);
        }
    }

    public static function recordResult(PDO $pdo, int $transactionId, bool $success, ?string $gatewayTxnId, array $raw): void
    {
        static $txnCol = null;
        if ($txnCol === null) {
            try {
                $hasGtw = $pdo->query("SHOW COLUMNS FROM payment_transactions LIKE 'gateway_txn_id'")->fetch();
                $txnCol = !empty($hasGtw) ? 'gateway_txn_id' : 'trx_id';
            } catch (Throwable $e) {
                $txnCol = 'trx_id';
            }
        }

        $status = $success ? 'approved' : 'failed';
        $normalizedTxnId = (!empty($gatewayTxnId) && trim((string)$gatewayTxnId) !== '') ? trim((string)$gatewayTxnId) : null;
        $stmt = $pdo->prepare("UPDATE payment_transactions SET status=?, {$txnCol}=?, raw_response=? WHERE id=?");
        $stmt->execute([$status, $normalizedTxnId, json_encode($raw), $transactionId]);
    }
}
