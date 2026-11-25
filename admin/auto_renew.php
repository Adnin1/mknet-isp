<?php
declare(strict_types=1);

require_once __DIR__ . '/../config.php';
if (session_status() === PHP_SESSION_NONE) session_start();

$isCli = (php_sapi_name() === 'cli');
$isAdmin = !empty($_SESSION['admin_id']);

if (!$isCli && !$isAdmin) {
    http_response_code(403);
    die('Access denied: Authentication or CLI execution required.');
}

try {
    $today = date('Y-m-d');
    $stmtSelect = $pdo->prepare("SELECT * FROM billing WHERE auto_renew = 1 AND due_date = ? AND status = 'paid'");
    $stmtSelect->execute([$today]);
    $bills = $stmtSelect->fetchAll(PDO::FETCH_ASSOC);

    $stmtInsert = $pdo->prepare("INSERT INTO billing (user_id, amount, due_date, status, auto_renew, created_at) VALUES (?, ?, ?, 'pending', 1, NOW())");
    $nextDue = date('Y-m-d', strtotime('+30 days'));

    foreach ($bills as $b) {
        $stmtInsert->execute([$b['user_id'], $b['amount'], $nextDue]);
    }
} catch (Throwable $e) {
    if (function_exists('app_log')) {
        app_log('cron', 'Auto renew execution error: ' . $e->getMessage());
    }
}
