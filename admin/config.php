<?php
declare(strict_types=1);

/**
 * MK Net ISP - Legacy Admin Config Delegation Shim
 *
 * This file exists solely for backward compatibility with legacy scripts.
 * All database credentials and connection management are centrally handled
 * by root config.php via get_db_connection(). Hardcoded credentials and
 * loose code outside PHP tags are strictly prohibited.
 */

require_once __DIR__ . '/../config.php';

if (!isset($pdo)) {
    try {
        $pdo = get_db_connection();
    } catch (\Throwable $e) {
        $pdo = null;
    }
}

if (!function_exists('sendNotification')) {
    function sendNotification(string $email, string $message): bool {
        return @mail($email, "Payment Confirmation", $message, "From: no-reply@yourdomain.com");
    }
}
