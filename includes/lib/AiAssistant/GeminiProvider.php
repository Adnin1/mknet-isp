<?php
declare(strict_types=1);

namespace MkNet\AiAssistant;

use Services;
use Throwable;

class GeminiProvider implements AiProviderInterface
{
    private string $apiKey;
    private string $model;
    private int $timeout;
    private bool $explicitlyEnabled = false;

    public function __construct(?string $apiKey = null, string $model = 'gemini-1.5-flash', int $timeout = 3)
    {
        $cfg = class_exists('Services') ? Services::config('ai') : [];
        $provider = strtolower((string)($cfg['provider'] ?? ''));

        if ($apiKey !== null && $apiKey !== '') {
            $this->apiKey = $apiKey;
            $this->explicitlyEnabled = true;
        } else {
            $key = (string)($cfg['gemini_api_key'] ?? '');
            if ($key === '' && !empty($cfg['use_env_key'])) {
                $key = (string)getenv('GEMINI_API_KEY');
            }
            $this->apiKey = $key;
            $this->explicitlyEnabled = ($provider === 'gemini' || !empty($cfg['gemini_api_key'])) && !empty($this->apiKey);
        }

        $this->model = (string)($cfg['gemini_model'] ?? $model);
        $this->timeout = (int)($cfg['timeout_sec'] ?? $timeout);
        if (empty($this->model)) $this->model = $model;
        if (empty($this->timeout) || $this->timeout <= 0) $this->timeout = 5;
    }

    public function getProviderName(): string
    {
        return 'Gemini (' . $this->model . ')';
    }

    public function isAvailable(): bool
    {
        return $this->explicitlyEnabled && !empty($this->apiKey) && !str_starts_with($this->apiKey, 'sk_placeholder');
    }

    public function generateReply(string $userMessage, ?int $userId = null, array $context = []): ?string
    {
        if (!$this->isAvailable()) {
            return null;
        }

        $cleanMsg = trim($userMessage);
        if ($cleanMsg === '') {
            return null;
        }

        // Safety limit input length to prevent excessive token consumption
        if (mb_strlen($cleanMsg) > 1000) {
            $cleanMsg = mb_substr($cleanMsg, 0, 1000);
        }

        $systemInstruction = "You are the official Virtual AI Assistant for MK Net ISP, a leading optical fiber internet service provider in Bangladesh. " .
            "Provide helpful, concise, and polite answers in the user's language (Bengali, Banglish, or English). " .
            "Help with package inquiries, online bill payment via Paybill (bKash/Nagad), Wi-Fi router setup, and fiber line diagnostics. " .
            "Strict rules: " .
            "1. Never invent fake phone numbers, hotlines, or claims. Official support is available via Online Helpdesk (9:00 AM - 10:00 PM), support tickets at pages/tickets.php, and the contact page at pages/contact.php. " .
            "2. Never claim unverified SLAs or unrealistic speeds. " .
            "3. If the user reports line cuts or LOS red light, advise checking ONU cables, power-cycling, and submitting a ticket if the issue persists.";

        // Google Generative Language REST API using header authentication (x-goog-api-key)
        $url = 'https://generativelanguage.googleapis.com/v1beta/models/' . urlencode($this->model) . ':generateContent';

        $payload = [
            'contents' => [
                [
                    'role' => 'user',
                    'parts' => [
                        ['text' => $systemInstruction . "\n\nUser Question: " . $cleanMsg]
                    ]
                ]
            ],
            'generationConfig' => [
                'temperature' => 0.4,
                'maxOutputTokens' => 500,
            ]
        ];

        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => json_encode($payload),
            CURLOPT_HTTPHEADER => [
                'Content-Type: application/json',
                'x-goog-api-key: ' . $this->apiKey
            ],
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => $this->timeout,
            CURLOPT_CONNECTTIMEOUT => 2,
            CURLOPT_SSL_VERIFYPEER => true,
        ]);

        $response = curl_exec($ch);
        $err = curl_error($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        if ($err !== '' || $httpCode !== 200 || !$response) {
            if (function_exists('app_log')) {
                app_log('ai', 'Gemini API call failed', [
                    'code' => $httpCode,
                    'curl_err' => $err,
                ]);
            }
            return null;
        }

        try {
            $data = json_decode((string)$response, true);
            $candidateText = $data['candidates'][0]['content']['parts'][0]['text'] ?? null;
            if (is_string($candidateText) && trim($candidateText) !== '') {
                return trim($candidateText);
            }
        } catch (Throwable $t) {
            if (function_exists('app_log')) {
                app_log('ai', 'Failed to parse Gemini response', ['error' => $t->getMessage()]);
            }
        }

        return null;
    }
}
