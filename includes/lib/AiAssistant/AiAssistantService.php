<?php
declare(strict_types=1);

namespace MkNet\AiAssistant;

use PDO;
use Services;
use Throwable;

require_once __DIR__ . '/AiProviderInterface.php';
require_once __DIR__ . '/RuleBasedFallback.php';
require_once __DIR__ . '/GeminiProvider.php';
require_once __DIR__ . '/OpenAiCompatProvider.php';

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
            $dbApiKey = $this->getSiteSetting('gemini_api_key');
            $dbModel = $this->getSiteSetting('gemini_model') ?: 'gemini-2.0-flash';
            $envKey = (string)(getenv('GEMINI_API_KEY') ?: '');
            $groqKey = $this->getSiteSetting('groq_api_key') ?: (string)(getenv('GROQ_API_KEY') ?: '');
            $groqModel = $this->getSiteSetting('groq_model') ?: 'llama-3.3-70b-versatile';

            if ($dbApiKey !== '' && !str_starts_with($dbApiKey, 'sk_placeholder')) {
                $this->llmProvider = new GeminiProvider($dbApiKey, $dbModel, 10);
            } elseif ($groqKey !== '' && !str_starts_with($groqKey, 'sk_placeholder')) {
                $this->llmProvider = new OpenAiCompatProvider($groqKey, 'https://api.groq.com/openai/v1/chat/completions', $groqModel, 10);
            } elseif ($providerType === 'gemini' || $envKey !== '') {
                $this->llmProvider = new GeminiProvider($envKey !== '' ? $envKey : null, $dbModel, 10);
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

        // 1. If user specifically asks for confirmation or technical/setup diagnostics, bypass generic DB rules
        $isTicketOrDiagIntent = (bool)preg_match('/\b(confirm ticket|create ticket|open ticket|slow|lag|ping|buffering|los|red light|wifi setup|router setup|setup korbo|password change)\b/i', $cleanMsg) ||
                          (bool)preg_match('/(টিকেট নিশ্চিত|টিকেট তৈরি|স্লো|ধীরগতি|লাল বাতি|সেটআপ)/u', $cleanMsg) ||
                          !empty($context['confirm_ticket']);

        if (!$isTicketOrDiagIntent) {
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

            // 3. If external LLM provider is available, query it with live DB grounding + session history
            if ($this->llmProvider !== null && $this->llmProvider->isAvailable()) {
                try {
                    $llmContext = $context;
                    $llmContext['db_context'] = $this->buildDbContext($userId);
                    $llmContext['google_search_grounding'] = ($this->getSiteSetting('gemini_search_grounding') !== '0');
                    if (session_status() === PHP_SESSION_ACTIVE && isset($_SESSION['mknet_ai_history']) && is_array($_SESSION['mknet_ai_history'])) {
                        $llmContext['history'] = $_SESSION['mknet_ai_history'];
                    }
                    $reply = $this->llmProvider->generateReply($cleanMsg, $userId, $llmContext);
                    if ($reply !== null && trim($reply) !== '') {
                        $this->appendSessionHistory($cleanMsg, $reply);
                        $this->logMessage($userId, $cleanMsg, $reply);
                        return $reply;
                    }
                } catch (Throwable $e) {}
            }
        }

        // 4. Comprehensive offline semantic intelligence engine
        $reply = $this->fallback->generateReply($cleanMsg, $userId, $context) ?? '';

        // 5. Save interaction to session history and conversation log
        $this->appendSessionHistory($cleanMsg, $reply);
        $this->logMessage($userId, $cleanMsg, $reply);

        return $reply;
    }

    private function getSiteSetting(string $key): string
    {
        try {
            $stmt = $this->pdo->prepare("SELECT text_value FROM site_content WHERE content_key = ? LIMIT 1");
            $stmt->execute([$key]);
            return trim((string)($stmt->fetchColumn() ?: ''));
        } catch (Throwable $e) {
            return '';
        }
    }

    private function buildDbContext(?int $userId): string
    {
        $parts = [];
        try {
            $pkgs = $this->pdo->query("SELECT name, speed_mbps, price_bdt, price, category FROM packages WHERE visible = 1 ORDER BY price_bdt ASC LIMIT 8")->fetchAll(PDO::FETCH_ASSOC);
            if ($pkgs) {
                $pList = array_map(static fn($p) => "{$p['name']} ({$p['category']}, {$p['speed_mbps']} Mbps, BDT " . (int)($p['price_bdt'] > 0 ? $p['price_bdt'] : $p['price']) . "/mo)", $pkgs);
                $parts[] = "Packages: " . implode('; ', $pList);
            }
        } catch (Throwable $e) {}
        if ($userId) {
            try {
                $uStmt = $this->pdo->prepare("SELECT u.package_expires_at, p.name AS pkg_name, p.speed_mbps FROM users u LEFT JOIN packages p ON u.package_id = p.id WHERE u.id = ? LIMIT 1");
                $uStmt->execute([$userId]);
                $u = $uStmt->fetch(PDO::FETCH_ASSOC);
                if ($u) {
                    $parts[] = "Logged-in user plan: " . ($u['pkg_name'] ?? 'None') . " (" . (int)($u['speed_mbps'] ?? 0) . " Mbps), expires: " . ($u['package_expires_at'] ?? 'N/A');
                }
            } catch (Throwable $e) {}
        }
        return implode("\n", $parts);
    }

    private function appendSessionHistory(string $userMsg, string $botReply): void
    {
        if (session_status() !== PHP_SESSION_ACTIVE || $userMsg === '') return;
        if (!isset($_SESSION['mknet_ai_history']) || !is_array($_SESSION['mknet_ai_history'])) {
            $_SESSION['mknet_ai_history'] = [];
        }
        $_SESSION['mknet_ai_history'][] = ['role' => 'user', 'text' => mb_substr($userMsg, 0, 400)];
        $_SESSION['mknet_ai_history'][] = ['role' => 'model', 'text' => mb_substr($botReply, 0, 500)];
        if (count($_SESSION['mknet_ai_history']) > 12) {
            $_SESSION['mknet_ai_history'] = array_slice($_SESSION['mknet_ai_history'], -12);
        }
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
