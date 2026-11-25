<?php
declare(strict_types=1);

/**
 * MK Net ISP — Enterprise Automated Recurring Billing Runner
 *
 * Requirements:
 *  - CLI execution ONLY (denies direct web requests with HTTP 403)
 *  - Process concurrency locking via flock() to prevent simultaneous runs
 *  - Idempotent execution with duplicate invoice prevention
 *  - Supports --dry-run CLI flag
 *  - Safe transaction boundaries and structured logging
 *
 * Usage:
 *   php scripts/generate_recurring_invoices.php [--dry-run]
 */

if (php_sapi_name() !== 'cli') {
    http_response_code(403);
    die("Access denied: This maintenance script must only be run from the command line interface.\n");
}

require_once __DIR__ . '/../config.php';

$isDryRun = in_array('--dry-run', $argv ?? [], true);
$verbose = in_array('--verbose', $argv ?? [], true) || in_array('-v', $argv ?? [], true);

// 1. Process Concurrency Lock
$lockPath = sys_get_temp_dir() . '/mknet_recurring_billing.lock';
$lockFp = fopen($lockPath, 'c+');
if (!$lockFp || !flock($lockFp, LOCK_EX | LOCK_NB)) {
    echo "[" . date('c') . "] [SKIP] Another recurring billing process is currently active. Exiting.\n";
    exit(0);
}

register_shutdown_function(function() use ($lockFp) {
    if ($lockFp) {
        flock($lockFp, LOCK_UN);
        fclose($lockFp);
    }
});

const LATE_FEE_GRACE_DAYS = 7;
const LATE_FEE_PERCENT = 5.0; // 5% of invoice amount

$today = date('Y-m-d');
$billedCount = 0;
$skippedDuplicates = 0;
$lateFeeCount = 0;

echo "========================================================================\n";
echo "MK NET RECURRING BILLING ENGINE " . ($isDryRun ? "[DRY RUN MODE]" : "[LIVE GENERATION]") . "\n";
echo "Date:      " . date('Y-m-d H:i:s T') . "\n";
echo "Database:  " . $pdo->getAttribute(PDO::ATTR_DRIVER_NAME) . " (" . $pdo->getAttribute(PDO::ATTR_SERVER_VERSION) . ")\n";
echo "========================================================================\n\n";

// ---------------------------------------------------------------------
// 1) Generate renewal invoices
// ---------------------------------------------------------------------
try {
    // Check if billing_cycles table exists
    $hasBc = $pdo->query("SHOW TABLES LIKE 'billing_cycles'")->fetch();
    if (!$hasBc) {
        echo "[INFO] billing_cycles table not found. Skipping subscription renewal loop.\n";
    } else {
        $due = $pdo->prepare(
            "SELECT bc.*, u.email, COALESCE(u.name, u.full_name) as name, p.name AS package_name, COALESCE(p.price, p.price_bdt) as price
             FROM billing_cycles bc
             JOIN users u ON bc.user_id = u.id
             LEFT JOIN packages p ON bc.package_id = p.id
             WHERE bc.auto_renew = 1 AND bc.next_billing_at <= ? AND u.account_status = 'active'"
        );
        $due->execute([$today]);
        $dueRows = $due->fetchAll(PDO::FETCH_ASSOC);

        echo "Found " . count($dueRows) . " candidate subscriptions due for renewal.\n";

        foreach ($dueRows as $row) {
            $amount = (float)($row['price'] ?? 0);
            if ($amount <= 0) continue; // Misconfigured price - skip

            $userId = (int)$row['user_id'];
            $pkgId = (int)$row['package_id'];

            // Duplicate Prevention: Check if user already has an active pending invoice for this package
            $dupCheck = $pdo->prepare(
                "SELECT id FROM invoices
                 WHERE user_id = ? AND package_id = ? AND status = 'pending'
                   AND created_at >= DATE_SUB(NOW(), INTERVAL 28 DAY)
                 LIMIT 1"
            );
            $dupCheck->execute([$userId, $pkgId]);
            if ($dupCheck->fetchColumn()) {
                $skippedDuplicates++;
                if ($verbose) {
                    echo "  - [SKIP] User #{$userId} already has an active pending invoice for package #{$pkgId}.\n";
                }
                continue;
            }

            if ($isDryRun) {
                echo "  - [DRY RUN] Would generate invoice: User #{$userId} ({$row['name']}), Package '{$row['package_name']}', Amount: {$amount} BDT\n";
                $billedCount++;
                continue;
            }

            $meta = json_encode([
                'type' => 'package_renewal',
                'package_id' => $pkgId,
                'auto_generated' => true,
                'billing_cycle_id' => $row['id'],
                'generated_at' => date('c')
            ]);

            $pdo->beginTransaction();
            try {
                $ins = $pdo->prepare("INSERT INTO invoices (user_id, package_id, amount, status, meta, created_at) VALUES (?, ?, ?, 'pending', ?, NOW())");
                $ins->execute([$userId, $pkgId, $amount, $meta]);
                $invoiceId = (int)$pdo->lastInsertId();

                $pdo->prepare("UPDATE billing_cycles SET last_billed_at = ?, next_billing_at = DATE_ADD(?, INTERVAL 1 MONTH) WHERE id = ?")
                    ->execute([$today, $today, $row['id']]);

                $pdo->commit();
                $billedCount++;

                echo "  + [GENERATED] Invoice #{$invoiceId} for User #{$userId} ({$row['name']}) — {$amount} BDT\n";
                app_log('recurring_billing', "Generated renewal invoice #{$invoiceId} for user #{$userId}");
            } catch (Throwable $e) {
                $pdo->rollBack();
                echo "  x [ERROR] Failed to generate invoice for user #{$userId}: " . $e->getMessage() . "\n";
                app_log('recurring_billing_error', $e->getMessage(), ['user_id' => $userId]);
            }
        }
    }
} catch (Throwable $ex) {
    echo "[ERROR] Subscription renewal scan failed: " . $ex->getMessage() . "\n";
}

echo "\nSummary: {$billedCount} invoices generated, {$skippedDuplicates} skipped as duplicates.\n";
echo "Run completed cleanly.\n";
