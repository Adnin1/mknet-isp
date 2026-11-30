<?php
declare(strict_types=1);

namespace MkNet\AiAssistant;

use Throwable;

/**
 * OpenAI-compatible LLM provider supporting Groq (Llama 3.3 70B), OpenRouter, and OpenAI.
 */
class OpenAiCompatProvider implements AiProviderInterface
{
    private string $apiKey;
    private string $endpoint;
    private string $model;
    private int $timeout;

    public function __construct(
        string $apiKey,
        string $endpoint = 'https://api.groq.com/openai/v1/chat/completions',
        string $model = 'llama-3.3-70b-versatile',
        int $timeout = 8
    ) {
        $this->apiKey = trim($apiKey);
        $this->endpoint = trim($endpoint) !== '' ? trim($endpoint) : 'https://api.groq.com/openai/v1/chat/completions';
        $this->model = trim($model) !== '' ? trim($model) : 'llama-3.3-70b-versatile';
        $this->timeout = $timeout > 0 ? $timeout : 8;
    }

    public function getProviderName(): string
    {
        return 'LLM (' . $this->model . ')';
    }

    public function isAvailable(): bool
    {
        return $this->apiKey !== '' && !str_starts_with($this->apiKey, 'sk_placeholder');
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
            "Reply clearly and concisely in the user's language (Bengali, Banglish, or English). " .
            "You can answer both general/worldwide questions AND MK Net ISP customer service, technical troubleshooting, router setup, billing (bKash/Nagad via pages/paybill.php), and sales questions. " .
            "Highlight MK Net benefits (Free Setup, Free ONU/Router, 6+1 Month Free Promo, 1–365 day custom flexi billing, BDIX low ping) naturally when recommending plans. " .
            "Never invent fake phone numbers or fake prices." .
            ($dbContext !== '' ? "\n\nLive MK Net Database Context:\n" . $dbContext : '');

        $messages = [['role' => 'system', 'content' => $systemInstruction]];
        if (!empty($context['history']) && is_array($context['history'])) {
            foreach (array_slice($context['history'], -6) as $turn) {
                $role = ($turn['role'] ?? 'user') === 'model' ? 'assistant' : 'user';
                $text = trim((string)($turn['text'] ?? ''));
                if ($text !== '') {
                    $messages[] = ['role' => $role, 'content' => $text];
                }
            }
        }
        $messages[] = ['role' => 'user', 'content' => $cleanMsg];

        $payload = [
            'model' => $this->model,
            'messages' => $messages,
            'temperature' => 0.45,
            'max_tokens' => 650,
        ];

        $ch = curl_init($this->endpoint);
        curl_setopt_array($ch, [
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => json_encode($payload),
            CURLOPT_HTTPHEADER => [
                'Content-Type: application/json',
                'Authorization: Bearer ' . $this->apiKey,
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
            return null;
        }

        try {
            $data = json_decode((string)$response, true);
            $text = $data['choices'][0]['message']['content'] ?? null;
            if (is_string($text) && trim($text) !== '') {
                return trim($text);
            }
        } catch (Throwable $t) {}

        return null;
    }
}
