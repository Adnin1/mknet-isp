<?php
declare(strict_types=1);

namespace MkNet\AiAssistant;

use PDO;
use Services;
use Throwable;

require_once __DIR__ . '/AiProviderInterface.php';
require_once __DIR__ . '/RuleBasedFallback.php';
require_once __DIR__ . '/GeminiProvider.php';

class AiAssistantService
{
    private PDO $pdo;
    private RuleBasedFallback $fallback;
    private ?AiProviderInterface $llmProvider;

    public function __construct(PDO $pdo, ?AiProviderInterface $llmProvider = null)
    {
        $this->pdo = $pdo;
        $this->fallback = new RuleBasedFallback($pdo);

        if ($llmProvider !== null) {
            $this->llmProvider = $llmProvider;
        } else {
            $cfg = class_exists('Services') ? Services::config('ai') : [];
            $providerType = strtolower((string)($cfg['provider'] ?? ''));

            if ($providerType === 'gemini') {
                $this->llmProvider = new GeminiProvider();
            } else {
                $this->llmProvider = null;
            }
        }
    }

    public function getActiveProviderName(): string
    {
        if ($this->llmProvider !== null && $this->llmProvider->isAvailable()) {
            return $this->llmProvider->getProviderName();
        }
        return $this->fallback->getProviderName();
    }

    public function isLlmActive(): bool
    {
        return $this->llmProvider !== null && $this->llmProvider->isAvailable();
    }

    /**
     * Process a user query and return a verified, safe reply.
     */
    public function ask(string $message, ?int $userId = null, array $context = []): string
    {
        $cleanMsg = trim($message);
        if ($cleanMsg === '') {
            return $this->fallback->generateReply('', $userId, $context) ?? '';
        }

        // 1. If user specifically asks for confirmation or technical commands, route to Rule engine directly
        $isTicketIntent = (bool)preg_match('/\b(confirm ticket|create ticket|open ticket)\b/i', $cleanMsg) ||
                          (bool)preg_match('/(টিকেট নিশ্চিত|টিকেট তৈরি)/u', $cleanMsg) ||
                          !empty($context['confirm_ticket']);

        if (!$isTicketIntent) {
            // 2. Check custom admin-configured keyword rules in database
            // Note: Multi-word rules match on phrase; single short generic words only match on exact equality
            try {
                $stmt = $this->pdo->query("SELECT keyword, reply FROM chatbot_rules ORDER BY LENGTH(keyword) DESC");
                $rules = $stmt->fetchAll(PDO::FETCH_ASSOC);
                $lowerMsg = mb_strtolower($cleanMsg);
                foreach ($rules as $rule) {
                    $kw = trim((string)($rule['keyword'] ?? ''));
                    if ($kw === '') continue;
                    $lowerKw = mb_strtolower($kw);

                    $isExactMatch = ($lowerMsg === $lowerKw);
                    $isSpecificPhrase = (str_contains($kw, ' ') || mb_strlen($kw) >= 10) && (mb_stripos($lowerMsg, $lowerKw) !== false);

                    if ($isExactMatch || $isSpecificPhrase) {
                        $reply = (string)$rule['reply'];
                        $this->logMessage($userId, $cleanMsg, $reply);
                        return $reply;
                    }
                }
            } catch (Throwable $e) {}

            // 3. If external LLM provider is available, query it
            if ($this->llmProvider !== null && $this->llmProvider->isAvailable()) {
                try {
                    $reply = $this->llmProvider->generateReply($cleanMsg, $userId, $context);
                    if ($reply !== null && trim($reply) !== '') {
                        $this->logMessage($userId, $cleanMsg, $reply);
                        return $reply;
                    }
                } catch (Throwable $e) {}
            }
        }

        // 4. Comprehensive offline semantic intelligence engine
        $reply = $this->fallback->generateReply($cleanMsg, $userId, $context) ?? '';

        // 5. Save interaction to conversation history
        $this->logMessage($userId, $cleanMsg, $reply);

        return $reply;
    }

    private function logMessage(?int $userId, string $msg, string $reply): void
    {
        if ($msg === '') return;
        try {
            $stmt = $this->pdo->prepare("INSERT INTO chatbot_messages (user_id, user_message, bot_reply, created_at) VALUES (?, ?, ?, NOW())");
            $stmt->execute([$userId, $msg, $reply]);
        } catch (Throwable $e) {}
    }
}
