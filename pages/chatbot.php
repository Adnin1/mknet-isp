<?php
declare(strict_types=1);

// Prevent PHP notices/warnings from breaking AJAX response text
error_reporting(E_ALL & ~E_NOTICE & ~E_WARNING & ~E_DEPRECATED);
ini_set('display_errors', '0');

require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../includes/lib/AiAssistant/AiAssistantService.php';

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

if (!headers_sent()) {
    header('Access-Control-Allow-Origin: *');
    header('Access-Control-Allow-Methods: GET, POST, OPTIONS');
    header('Access-Control-Allow-Headers: Content-Type, X-Requested-With');
    header('Content-Type: text/plain; charset=utf-8');
}

if (isset($_SERVER['REQUEST_METHOD']) && strtoupper($_SERVER['REQUEST_METHOD']) === 'OPTIONS') {
    http_response_code(200);
    exit;
}

$userMessage = trim((string)($_POST['message'] ?? $_GET['message'] ?? ''));
if ($userMessage === '') {
    $rawInput = file_get_contents('php://input');
    if ($rawInput) {
        $json = json_decode($rawInput, true);
        if (is_array($json) && isset($json['message'])) {
            $userMessage = trim((string)$json['message']);
        }
    }
}

$confirmTicket = !empty($_POST['confirm_ticket']) || !empty($_GET['confirm_ticket']);
$loggedInUserId = isset($_SESSION['user_id']) ? (int)$_SESSION['user_id'] : null;

if (!function_exists('chatbot_money')) {
    function chatbot_money($v): string {
        return number_format((float)$v, 0);
    }
}

if (!function_exists('isBengaliInput')) {
    function isBengaliInput(string $text): bool {
        return \MkNet\AiAssistant\RuleBasedFallback::isBengali($text);
    }
}

/**
 * Backward compatibility wrapper for direct callers
 */
if (!function_exists('solveAiQuery')) {
    function solveAiQuery(PDO $pdo, string $msg, ?int $userId): ?string {
        $fallback = new \MkNet\AiAssistant\RuleBasedFallback($pdo);
        return $fallback->generateReply($msg, $userId);
    }
}

try {
    $service = new \MkNet\AiAssistant\AiAssistantService($pdo);
    $botReply = $service->ask($userMessage, $loggedInUserId, ['confirm_ticket' => $confirmTicket]);
    echo $botReply;
} catch (Throwable $e) {
    echo "Hello! I am MK Net AI Assistant. How can I assist you with your internet packages, bill payment, or fiber line support today?";
}
