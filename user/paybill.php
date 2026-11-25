<?php
declare(strict_types=1);
require_once __DIR__ . '/../config.php';

// Method-preserving redirect: POST requests use HTTP 308 (RFC 7538) to retain method and body; GET uses HTTP 301
$statusCode = (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') ? 308 : 301;
header("Location: " . base_url("pages/paybill.php"), true, $statusCode);
exit;
