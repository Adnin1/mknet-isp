<?php
if (php_sapi_name() !== 'cli') {
    http_response_code(403);
    exit("Access Denied: This operational script may only be executed via the CLI interface.\n");
}
require_once __DIR__ . '/../config.php';
$pdo->exec("TRUNCATE TABLE login_attempts");
echo "login_attempts table truncated cleanly.\n";
