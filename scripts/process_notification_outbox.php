<?php
/**
 * process_notification_outbox.php — Durable Payment Notification Outbox Worker
 *
 * Claims pending outbox events, delivers via PaymentNotificationOutboxService,
 * ensuring atomic notification insertion and outbox delivered marking within the
 * same ACID transaction.
 *
 * Usage:  php scripts/process_notification_outbox.php [--limit=50] [--dry-run]
 *
 * @since V9.4.9
 */

declare(strict_types=1);

if (php_sapi_name() !== 'cli') {
    http_response_code(403);
    exit("Access Denied: This operational worker script may only be executed via the CLI interface.\n");
}

$scriptDir = __DIR__;
$rootDir   = dirname($scriptDir);

// Parse CLI arguments
$limit = 50;
$dryRun = false;
$isDaemon = false;
$sleepSeconds = 5;
$maxIterations = 0; // 0 = unlimited in daemon mode

foreach ($argv as $arg) {
    if (preg_match('/^--limit=(\d+)$/', $arg, $m)) {
        $limit = max(1, min(200, (int)$m[1]));
    }
    if ($arg === '--dry-run') {
        $dryRun = true;
    }
    if ($arg === '--daemon') {
        $isDaemon = true;
    }
    if (preg_match('/^--sleep=(\d+)$/', $arg, $m)) {
        $sleepSeconds = max(1, min(60, (int)$m[1]));
    }
    if (preg_match('/^--max-iterations=(\d+)$/', $arg, $m)) {
        $maxIterations = max(1, (int)$m[1]);
    }
}

// Bootstrap database connection
$configPath = $rootDir . '/config.php';
if (!file_exists($configPath)) {
    fwrite(STDERR, json_encode(['error' => 'config.php not found', 'path' => $configPath]) . "\n");
    exit(1);
}
require_once $configPath;

if (!isset($pdo) || !($pdo instanceof PDO)) {
    fwrite(STDERR, json_encode(['error' => '$pdo not available after config.php']) . "\n");
    exit(1);
}

// Load outbox service
$servicePath = $rootDir . '/includes/lib/PaymentNotificationOutboxService.php';
if (!file_exists($servicePath)) {
    fwrite(STDERR, json_encode(['error' => 'PaymentNotificationOutboxService.php not found', 'path' => $servicePath]) . "\n");
    exit(1);
}
require_once $servicePath;

// Dry-run mode: count pending events without processing
if ($dryRun) {
    try {
        $stmt = $pdo->prepare(
            "SELECT COUNT(*) AS cnt FROM payment_notification_outbox
             WHERE (delivery_status = 'pending' AND (next_attempt_at IS NULL OR next_attempt_at <= NOW()))
                OR (delivery_status = 'processing' AND lease_expires_at <= NOW())"
        );
        $stmt->execute();
        $cnt = (int)$stmt->fetchColumn();
        echo json_encode(['dry_run' => true, 'pending_available' => $cnt], JSON_PRETTY_PRINT) . "\n";
        exit(0);
    } catch (Throwable $e) {
        fwrite(STDERR, json_encode(['error' => 'Dry run check failed: ' . $e->getMessage()]) . "\n");
        exit(1);
    }
}

// Execute drain
if (!$isDaemon) {
    // Single-run batch mode (ideal for cron or test runners)
    $stats = PaymentNotificationOutboxService::drainPending($pdo, limit: $limit, leaseSeconds: 60);
    echo json_encode($stats, JSON_PRETTY_PRINT) . "\n";
    exit(0);
}

// Daemon mode: persistent supervisor loop
echo json_encode(['daemon' => true, 'status' => 'started', 'pid' => getmypid(), 'limit' => $limit, 'sleep' => $sleepSeconds], JSON_PRETTY_PRINT) . "\n";

$iteration = 0;
$running = true;

// Graceful termination handling if pcntl is supported
if (function_exists('pcntl_async_signals') && function_exists('pcntl_signal')) {
    pcntl_async_signals(true);
    $sigHandler = function(int $sig) use (&$running) {
        echo json_encode(['daemon' => true, 'status' => 'stopping', 'signal' => $sig]) . "\n";
        $running = false;
    };
    @pcntl_signal(SIGTERM, $sigHandler);
    @pcntl_signal(SIGINT, $sigHandler);
}

while ($running) {
    $iteration++;
    try {
        $stats = PaymentNotificationOutboxService::drainPending($pdo, limit: $limit, leaseSeconds: 60);
        $claimed = (int)($stats['claimed'] ?? 0);
        if ($claimed > 0) {
            echo json_encode(array_merge(['daemon_iteration' => $iteration], $stats), JSON_UNESCAPED_SLASHES) . "\n";
        } else {
            // Queue empty: sleep to prevent CPU spinning
            sleep($sleepSeconds);
        }
    } catch (Throwable $e) {
        fwrite(STDERR, json_encode(['daemon_error' => $e->getMessage(), 'iteration' => $iteration]) . "\n");
        sleep(max(5, $sleepSeconds));
    }

    // Memory protection: exit cleanly if memory exceeds 128MB so process manager restarts fresh
    if (memory_get_usage(true) > 134217728) {
        echo json_encode(['daemon' => true, 'status' => 'recycling_memory', 'memory_bytes' => memory_get_usage(true)]) . "\n";
        break;
    }

    if ($maxIterations > 0 && $iteration >= $maxIterations) {
        echo json_encode(['daemon' => true, 'status' => 'max_iterations_reached', 'iterations' => $iteration]) . "\n";
        break;
    }
}

exit(0);
