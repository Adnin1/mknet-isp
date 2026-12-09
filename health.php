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

// Determine Probe Type: Protected Diagnostics vs Public Liveness
$isDiagnosticRequested = isset($_SERVER['HTTP_X_HEALTH_KEY']) || isset($_GET['diagnostic']) || isset($_GET['readiness']);

// Constant-time header key comparison; query parameters are never accepted for secret validation
$isHeaderAuthorized = ($configuredSecret !== '' && $providedHeaderKey !== '' && hash_equals($configuredSecret, $providedHeaderKey));
$isAdminAuth = false;
$preloadedConfig = false;

if ($isDiagnosticRequested && !$isHeaderAuthorized) {
    // Only inspect an existing admin session on protected diagnostic requests (never on public liveness)
    $hasSessionData = (session_status() === PHP_SESSION_ACTIVE);
    if (session_status() === PHP_SESSION_NONE && !empty($_COOKIE[session_name()])) {
        $hasSessionData = @session_start(['read_and_close' => true]);
    }
    if ($hasSessionData && !empty($_SESSION['admin_id'])) {
        $adminId = (int)$_SESSION['admin_id'];
        $now = time();
        $authAt = (int)($_SESSION['admin_auth_at'] ?? 0);
        $lastActive = (int)($_SESSION['admin_last_active'] ?? 0);
        $sessionPwVer = (string)($_SESSION['admin_pw_ver'] ?? '');
        if ($adminId > 0 && $authAt > 0 && ($now - $authAt) <= 28800 && $lastActive > 0 && ($now - $lastActive) <= 1800 && $sessionPwVer !== '') {
            try {
                require_once __DIR__ . '/config.php';
                $preloadedConfig = true;
                if (isset($pdo) && $pdo instanceof PDO) {
                    $stAdm = $pdo->prepare('SELECT password, role FROM admins WHERE id = ? LIMIT 1');
                    $stAdm->execute([$adminId]);
                    $admRow = $stAdm->fetch(PDO::FETCH_ASSOC);
                    $admRole = strtolower(trim((string)($admRow['role'] ?? '')));
                    if ($admRow && $admRole === 'superadmin' && isset($admRow['password']) && hash_equals(hash('sha256', (string)$admRow['password']), $sessionPwVer)) {
                        $isAdminAuth = true;
                    }
                }
            } catch (Throwable $e) {
                $isAdminAuth = false;
            }
        }
    }
}

$isDiagnosticAuthorized = $isHeaderAuthorized || $isAdminAuth;

$dhakaNowIso = static function (): string {
    return (new DateTimeImmutable('now', new DateTimeZone('Asia/Dhaka')))->format(DateTimeInterface::ATOM);
};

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
    // Readiness policy:
    //   - DB connectivity must succeed (SELECT 1 === 1).
    //   - payment_notification_outbox must be queryable; missing table or SQL error fails closed (503).
    //   - Non-zero failed, delivery_unknown, or expired processing leases mark outbox/readiness degraded (503).
    $isReady = true;
    $dbStatus = 'unknown';
    $storageStatus = 'unknown';
    $outboxStatus = 'unknown';
    $outboxBacklog = null;
    $outboxCounts = null;

    // 1. Database Connectivity & Outbox Probe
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

            try {
                $outboxSql = "SELECT
                    COALESCE(SUM(CASE WHEN delivery_status = 'pending' THEN 1 ELSE 0 END), 0) AS pending_count,
                    COALESCE(SUM(CASE WHEN delivery_status = 'processing' AND (lease_expires_at IS NULL OR lease_expires_at > NOW()) THEN 1 ELSE 0 END), 0) AS processing_active_count,
                    COALESCE(SUM(CASE WHEN delivery_status = 'processing' AND lease_expires_at IS NOT NULL AND lease_expires_at <= NOW() THEN 1 ELSE 0 END), 0) AS processing_expired_lease_count,
                    COALESCE(SUM(CASE WHEN delivery_status = 'failed' THEN 1 ELSE 0 END), 0) AS failed_count,
                    COALESCE(SUM(CASE WHEN delivery_status = 'delivery_unknown' THEN 1 ELSE 0 END), 0) AS delivery_unknown_count
                FROM payment_notification_outbox";
                $stOut = $pdo->query($outboxSql);
                $row = $stOut ? $stOut->fetch(PDO::FETCH_ASSOC) : false;
                if (!is_array($row)) {
                    $outboxStatus = 'error';
                    $isReady = false;
                } else {
                    $pending = (int)($row['pending_count'] ?? 0);
                    $procActive = (int)($row['processing_active_count'] ?? 0);
                    $procExpired = (int)($row['processing_expired_lease_count'] ?? 0);
                    $failed = (int)($row['failed_count'] ?? 0);
                    $unknown = (int)($row['delivery_unknown_count'] ?? 0);
                    $outboxCounts = [
                        'pending' => $pending,
                        'processing_active' => $procActive,
                        'processing_expired_lease' => $procExpired,
                        'failed' => $failed,
                        'delivery_unknown' => $unknown,
                    ];
                    $outboxBacklog = $pending + $procExpired + $failed + $unknown;
                    if ($failed > 0 || $unknown > 0 || $procExpired > 0) {
                        $outboxStatus = 'degraded';
                        $isReady = false;
                    } else {
                        $outboxStatus = 'ok';
                    }
                }
            } catch (Throwable $eOut) {
                // Fail closed: missing outbox table or query error must never masquerade as 0 healthy backlog
                $outboxStatus = 'error';
                $outboxBacklog = null;
                $outboxCounts = null;
                $isReady = false;
            }
        } else {
            $dbStatus = 'disconnected';
            $outboxStatus = 'unavailable';
            $isReady = false;
        }
    } catch (Throwable $eDb) {
        $dbStatus = 'down';
        $outboxStatus = 'unavailable';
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
        'timestamp' => $dhakaNowIso(),
        'database' => $dbStatus,
        'storage' => $storageStatus,
        'outbox_status' => $outboxStatus,
        'outbox_backlog' => $outboxBacklog,
        'outbox' => $outboxCounts,
    ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . PHP_EOL;
    exit;
}

// --- Public Minimal Liveness Response ---
// Confirms the HTTP application runtime is alive without exposing internal topology
http_response_code(200);
echo json_encode([
    'status' => 'UP',
    'app' => 'MK Net ISP',
    'timestamp' => $dhakaNowIso(),
], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . PHP_EOL;
