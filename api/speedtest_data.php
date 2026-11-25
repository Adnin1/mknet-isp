<?php
declare(strict_types=1);

// Prevent output buffering interference and disable caching
if (ob_get_level()) ob_end_clean();
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
header('Pragma: no-cache');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: GET, POST, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type');

if (isset($_SERVER['REQUEST_METHOD']) && strtoupper($_SERVER['REQUEST_METHOD']) === 'OPTIONS') {
    http_response_code(200);
    exit;
}

// 1. Instant Ping Probe
if (isset($_GET['ping'])) {
    header('Content-Type: application/json');
    echo json_encode([
        'status' => 'ok',
        'server_time' => microtime(true),
        'server' => 'MK Net Fiber Core Node — Dhaka'
    ]);
    exit;
}

// 2. Download Speed Test Data Stream
if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    // Default size 1MB (1,048,576 bytes), max 10MB per burst
    $size = isset($_GET['size']) ? (int)$_GET['size'] : 1048576;
    if ($size < 1024) $size = 1024;
    if ($size > 10485760) $size = 10485760;

    header('Content-Type: application/octet-stream');
    header('Content-Length: ' . $size);

    // Send data in 64KB blocks for high throughput measurement
    $chunkSize = 65536;
    $chunk = str_repeat('X', $chunkSize);
    $sent = 0;

    while ($sent < $size) {
        $toSend = min($chunkSize, $size - $sent);
        if ($toSend < $chunkSize) {
            echo substr($chunk, 0, $toSend);
        } else {
            echo $chunk;
        }
        $sent += $toSend;
        if (connection_aborted()) break;
    }
    exit;
}

// 3. Upload Speed Test Ingestion
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $bytesReceived = 0;
    $input = fopen('php://input', 'rb');
    if ($input) {
        while (!feof($input)) {
            $buffer = fread($input, 65536);
            if ($buffer !== false) {
                $bytesReceived += strlen($buffer);
            }
        }
        fclose($input);
    }

    header('Content-Type: application/json');
    echo json_encode([
        'status' => 'ok',
        'bytes_received' => $bytesReceived,
        'server_time' => microtime(true)
    ]);
    exit;
}
