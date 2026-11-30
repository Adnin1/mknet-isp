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

    public function __construct(?string $apiKey = null, string $model = 'gemini-2.0-flash', int $timeout = 8)
    {
        $cfg = class_exists('Services') ? Services::config('ai') : [];
        $provider = strtolower((string)($cfg['provider'] ?? ''));

        if ($apiKey !== null && $apiKey !== '') {
            $this->apiKey = $apiKey;
            $this->explicitlyEnabled = true;
        } else {
            $key = (string)($cfg['gemini_api_key'] ?? '');
            if ($key === '') {
                $key = (string)(getenv('GEMINI_API_KEY') ?: '');
            }
            $this->apiKey = $key;
            $this->explicitlyEnabled = ($provider === 'gemini' || !empty($this->apiKey)) && !empty($this->apiKey);
        }

        $this->model = (string)($cfg['gemini_model'] ?? $model);
        $this->timeout = (int)($cfg['timeout_sec'] ?? $timeout);
        if (empty($this->model)) $this->model = $model;
        if (empty($this->timeout) || $this->timeout <= 0) $this->timeout = 8;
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

        if (mb_strlen($cleanMsg) > 1200) {
            $cleanMsg = mb_substr($cleanMsg, 0, 1200);
        }

        $dbContext = trim((string)($context['db_context'] ?? ''));
        $systemInstruction = "You are MK Net ISP's intelligent, persuasive AI Assistant. " .
            "Reply concisely (2–4 sentences unless step-by-step troubleshooting is needed) in the user's language (Bengali, Banglish, or English). " .
            "You can answer both general/worldwide questions AND MK Net ISP customer service, technical troubleshooting, router setup, billing (bKash/Nagad via pages/paybill.php), and sales questions. " .
            "Be warm, helpful, and naturally highlight MK Net benefits (Free Setup, Free ONU/Router, 6+1 Month Free Promo, 1–365 day custom flexi billing, BDIX low ping) when recommending plans. " .
            "Never invent fake phone numbers or fake prices. Official support: Helpdesk 9 AM–10 PM, Tickets at pages/tickets.php, Contact at pages/contact.php." .
            ($dbContext !== '' ? "\n\nLive MK Net Database Context:\n" . $dbContext : '');

        $contents = [];
        if (!empty($context['history']) && is_array($context['history'])) {
            foreach (array_slice($context['history'], -6) as $turn) {
                $role = ($turn['role'] ?? 'user') === 'model' ? 'model' : 'user';
                $text = trim((string)($turn['text'] ?? ''));
                if ($text !== '') {
                    $contents[] = ['role' => $role, 'parts' => [['text' => $text]]];
                }
            }
        }
        $contents[] = ['role' => 'user', 'parts' => [['text' => $cleanMsg]]];

        $url = 'https://generativelanguage.googleapis.com/v1beta/models/' . urlencode($this->model) . ':generateContent';

        $payload = [
            'systemInstruction' => [
                'parts' => [['text' => $systemInstruction]]
            ],
            'contents' => $contents,
            'generationConfig' => [
                'temperature' => 0.45,
                'maxOutputTokens' => 700,
            ]
        ];
        if (!empty($context['google_search_grounding'])) {
            $payload['tools'] = [['google_search' => new \stdClass()]];
        }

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
            CURLOPT_CONNECTTIMEOUT => 4,
            CURLOPT_SSL_VERIFYPEER => true,
        ]);

        $response = curl_exec($ch);
        $err = curl_error($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        if ($err !== '' || $httpCode !== 200 || !$response) {
            if (function_exists('app_log')) {
                app_log('ai', 'Gemini API call failed', ['code' => $httpCode, 'curl_err' => $err]);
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
