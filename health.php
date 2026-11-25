<?php
declare(strict_types=1);

/**
 * MK Net ISP — Enterprise Uptime, Liveness & Diagnostics Endpoint
 *
 * Architecture:
 *  - Public Liveness Probe: Minimal zero-disclosure JSON (status, app, timestamp).
 *    Confirms that the PHP application runtime is responsive and accepting HTTP traffic.
 *    Zero internal subsystem disclosure (no database, storage, or outbox details).
 *  - Protected Readiness / Diagnostics Probe:
 *    Requires custom HTTP request header `X-Health-Key` validated via constant-time `hash_equals`
 *    against `MKNET_HEALTH_KEY` / `HEALTH_CHECK_SECRET`, or an authenticated administrator session.
 *    Secrets passed via query string (e.g. `?key=...`) are strictly PROHIBITED to prevent
 *    leakage into browser history, access logs, proxy logs, and Referer headers.
 *    Unauthorized requests for diagnostics return HTTP 403 Forbidden.
 */

header('Content-Type: application/json; charset=UTF-8');
header('Cache-Control: no-cache, no-store, must-revalidate');
header('Pragma: no-cache');
header('Expires: 0');
header('X-Content-Type-Options: nosniff');

$configuredSecret = (string)(
    getenv('MKNET_HEALTH_KEY') ?:
    getenv('HEALTH_CHECK_SECRET') ?:
    ($_SERVER['MKNET_HEALTH_KEY'] ?? '') ?:
    ($_SERVER['REDIRECT_MKNET_HEALTH_KEY'] ?? '') ?:
    ($_SERVER['HEALTH_CHECK_SECRET'] ?? '') ?:
    ($_SERVER['REDIRECT_HEALTH_CHECK_SECRET'] ?? '')
);
$providedHeaderKey = (string)($_SERVER['HTTP_X_HEALTH_KEY'] ?? '');
$isAdminAuth = (session_status() === PHP_SESSION_ACTIVE && !empty($_SESSION['admin_id']));

// Constant-time header key comparison; query parameters are never accepted for secret validation
$isDiagnosticAuthorized = ($configuredSecret !== '' && $providedHeaderKey !== '' && hash_equals($configuredSecret, $providedHeaderKey)) || $isAdminAuth;

// Determine Probe Type: Protected Diagnostics vs Public Liveness
$isDiagnosticRequested = isset($_SERVER['HTTP_X_HEALTH_KEY']) || isset($_GET['diagnostic']) || isset($_GET['readiness']);

if ($isDiagnosticRequested) {
    if (!$isDiagnosticAuthorized) {
        http_response_code(403);
        echo json_encode([
            'status' => 'FORBIDDEN',
            'error' => 'Protected diagnostics require valid X-Health-Key header authentication.'
        ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . PHP_EOL;
        exit;
    }

    // --- Subsystem Readiness & Diagnostic Evaluation ---
    $isReady = true;
    $dbStatus = 'unknown';
    $storageStatus = 'unknown';
    $outboxBacklog = 0;

    // 1. Database Connectivity Probe
    try {
        require_once __DIR__ . '/config.php';
        if (isset($pdo) && $pdo instanceof PDO) {
            $stmt = $pdo->query("SELECT 1");
            if ($stmt && (int)$stmt->fetchColumn() === 1) {
                $dbStatus = 'ok';
            } else {
                $dbStatus = 'degraded';
                $isReady = false;
            }

            // Probe notification outbox backlog
            try {
                $stOut = $pdo->query("SELECT count(*) FROM notification_outbox WHERE status = 'pending'");
                if ($stOut) {
                    $outboxBacklog = (int)$stOut->fetchColumn();
                }
            } catch (Throwable $eOut) {
                // Table absent or not queried is non-fatal
            }
        } else {
            $dbStatus = 'disconnected';
            $isReady = false;
        }
    } catch (Throwable $eDb) {
        $dbStatus = 'down';
        $isReady = false;
    }

    // 2. Storage Writable Check
    $storageDir = __DIR__ . '/storage/logs';
    if (is_dir($storageDir) && is_writable($storageDir)) {
        $storageStatus = 'ok';
    } else {
        $storageStatus = 'readonly';
    }

    if (!$isReady) {
        http_response_code(503);
    } else {
        http_response_code(200);
    }

    echo json_encode([
        'status' => $isReady ? 'UP' : 'DOWN',
        'app' => 'MK Net ISP',
        'version' => '9.4.9-reconciled-v2',
        'timestamp' => date('c'),
        'database' => $dbStatus,
        'storage' => $storageStatus,
        'outbox_backlog' => $outboxBacklog
    ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . PHP_EOL;
    exit;
}

// --- Public Minimal Liveness Response ---
// Confirms the HTTP application runtime is alive without exposing internal topology
http_response_code(200);
echo json_encode([
    'status' => 'UP',
    'app' => 'MK Net ISP',
    'timestamp' => date('c')
], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . PHP_EOL;
