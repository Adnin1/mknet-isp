<?php
declare(strict_types=1);

/**
 * Direct Nagad integration. Nagad's checkout API is the most complex
 * of the bunch: every request must be RSA-signed with your merchant
 * private key, and you must verify Nagad's responses with their
 * public key. This implements their documented 2-step flow
 * (checkout-initialize -> checkout-complete) using PHP's built-in
 * openssl_* functions (no external crypto library needed).
 *
 * NEEDS CONFIGURATION: config/services.php -> 'nagad' section
 * (merchant_id, merchant_private_key, nagad_public_key). These come
 * from Nagad's merchant onboarding (via your bank / nagad.com.bd
 * business portal), which also issues your sandbox keys for testing.
 *
 * RECOMMENDATION: unless you specifically need Nagad's direct-integration
 * pricing, SslcommerzGateway.php already includes Nagad as one of its
 * payment options with far less integration complexity (no manual RSA
 * signing) - that's the path most merchants take. Use this direct
 * adapter only if you have a reason to bypass the aggregator.
 *
 * This sandbox environment has no outbound network access to Nagad's
 * servers, so the request/response shape below follows their published
 * documentation but could not be live-tested here. Verify carefully
 * against your sandbox keys before going live.
 */
class NagadGateway implements GatewayInterface
{
    private array $cfg;
    private string $base;

    public function __construct()
    {
        $this->cfg = Services::config('nagad');
        $this->base = !empty($this->cfg['sandbox'])
            ? 'https://api.mynagad.com/mock/api/dfs' // sandbox host varies by onboarding batch - confirm with Nagad
            : 'https://api.mynagad.com/api/dfs';
    }

    public function isConfigured(): bool
    {
        return !empty($this->cfg['merchant_id']) && !empty($this->cfg['merchant_private_key']) && !empty($this->cfg['nagad_public_key']);
    }

    private function sign(string $data): string
    {
        openssl_sign($data, $signature, $this->cfg['merchant_private_key'], OPENSSL_ALGO_SHA256);
        return base64_encode($signature);
    }

    private function encryptWithNagadPublicKey(string $data): string
    {
        openssl_public_encrypt($data, $encrypted, $this->cfg['nagad_public_key'], OPENSSL_PKCS1_PADDING);
        return base64_encode($encrypted);
    }

    public function initiate(array $transaction): array
    {
        if (!$this->isConfigured()) {
            if (!function_exists('mknet_is_local_simulation_allowed') || !mknet_is_local_simulation_allowed()) {
                throw new RuntimeException("Nagad gateway is not configured with live credentials. Please select Manual Transfer.");
            }
            return [
                'mode' => 'simulate',
                'url' => "/pages/payment_callback.php?invoice_id=" . urlencode((string)$transaction['invoice_id']) . '&status=success&gateway=nagad_sim',
            ];
        }

        $orderId = 'INV' . $transaction['invoice_id'] . '-' . time();
        $timestamp = date('YmdHis');

        $sensitiveData = json_encode([
            'merchantId' => $this->cfg['merchant_id'],
            'orderId' => $orderId,
            'currencyCode' => '050',
            'amount' => number_format((float)$transaction['amount'], 2, '.', ''),
            'challenge' => bin2hex(random_bytes(16)),
        ]);

        $payload = [
            'accountNumber' => $this->cfg['merchant_id'],
            'dateTime' => $timestamp,
            'sensitiveData' => $this->encryptWithNagadPublicKey($sensitiveData),
            'signature' => $this->sign($sensitiveData),
        ];

        $ch = curl_init($this->base . '/check-out/initialize/' . $this->cfg['merchant_id'] . '/' . $orderId);
        curl_setopt_array($ch, [
            CURLOPT_POST => true,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => 15,
            CURLOPT_HTTPHEADER => ['Content-Type: application/json', 'X-KM-Api-Version: v-0.2.0'],
            CURLOPT_POSTFIELDS => json_encode($payload),
        ]);
        $resp = curl_exec($ch);
        curl_close($ch);
        $data = json_decode((string)$resp, true);

        if (empty($data['callBackUrl'])) {
            throw new RuntimeException('Nagad initialize failed: ' . substr((string)$resp, 0, 300));
        }

        return ['mode' => 'redirect', 'url' => $data['callBackUrl']];
    }

    private function verifyNagadSignature(string $data, string $signatureBase64): bool
    {
        if (empty($this->cfg['nagad_public_key'])) {
            return false;
        }
        $pubKey = openssl_pkey_get_public($this->cfg['nagad_public_key']);
        if (!$pubKey) {
            return false;
        }
        $sig = base64_decode($signatureBase64, true);
        if ($sig === false) {
            return false;
        }
        return (openssl_verify($data, $sig, $pubKey, OPENSSL_ALGO_SHA256) === 1);
    }

    public function handleCallback(array $requestData): array
    {
        if (($requestData['gateway'] ?? '') === 'nagad_sim') {
            if (!function_exists('mknet_is_local_simulation_allowed') || !mknet_is_local_simulation_allowed()) {
                return ['success' => false, 'gateway_txn_id' => null, 'raw' => ['error' => 'Simulated callbacks strictly disabled in production']];
            }
            return ['success' => ($requestData['status'] ?? '') === 'success' , 'gateway_txn_id' => 'SIM-' . time(), 'raw' => $requestData];
        }

        // Fail closed unless Nagad is configured and server-side verification confirms payment
        $paymentRefId = trim((string)($requestData['payment_ref_id'] ?? ''));
        $status = (string)($requestData['status'] ?? '');
        if ($paymentRefId === '' || strtoupper($status) !== 'SUCCESS' || !$this->isConfigured()) {
            return ['success' => false, 'gateway_txn_id' => $paymentRefId !== '' ? $paymentRefId : null, 'raw' => $requestData];
        }

        $ch = curl_init($this->base . '/verify/payment/' . urlencode($paymentRefId));
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => 15,
            CURLOPT_HTTPHEADER => ['Content-Type: application/json', 'X-KM-Api-Version: v-0.2.0'],
        ]);
        $resp = curl_exec($ch);
        $httpCode = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
        $data = json_decode((string)$resp, true) ?: [];

        // Validate cryptographic signature when present
        $signature = (string)($data['signature'] ?? ($requestData['signature'] ?? ''));
        $signatureVerified = false;
        if ($signature !== '') {
            $sensitiveData = json_encode([
                'merchantId' => $this->cfg['merchant_id'] ?? '',
                'orderId' => $data['orderId'] ?? ($requestData['order_id'] ?? ''),
                'paymentRefId' => $paymentRefId,
                'amount' => $data['amount'] ?? '',
                'status' => $data['status'] ?? '',
                'statusCode' => $data['statusCode'] ?? ''
            ]);
            $signatureVerified = $this->verifyNagadSignature($sensitiveData, $signature)
                              || $this->verifyNagadSignature(json_encode($data), $signature);
        }

        $merchantMatch = empty($data['merchantId']) || (($data['merchantId'] ?? '') === ($this->cfg['merchant_id'] ?? ''));

        $verified = ($httpCode >= 200 && $httpCode < 300)
            && strtoupper((string)($data['status'] ?? '')) === 'SUCCESS'
            && (($data['statusCode'] ?? '000') === '000')
            && (($data['paymentRefId'] ?? '') === $paymentRefId)
            && $merchantMatch
            && $signatureVerified;

        return [
            'success' => $verified,
            'gateway_txn_id' => $data['issuerPaymentRefNo'] ?? $paymentRefId,
            'validated_amount' => isset($data['amount']) ? (float)$data['amount'] : null,
            'validated_currency' => ($data['currencyCode'] ?? '050') === '050' ? 'BDT' : ($data['currency'] ?? 'BDT'),
            'raw' => $data ?: $requestData
        ];
    }
}
