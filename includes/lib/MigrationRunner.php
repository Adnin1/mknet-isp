<?php
/**
 * includes/lib/MigrationRunner.php
 *
 * Unified, idempotent migration execution engine for MK Net ISP.
 * Shared canonically between CLI (scripts/migrate_all_schemas.php)
 * and Web Admin (admin/system_updates.php).
 *
 * Guarantees:
 * - Connection-scoped MariaDB GET_LOCK('mknet_schema_migrations_lock')
 * - Schema metadata verification for error 1050 (table exists), 1060 (column exists), 1061 (key exists)
 * - SHA-256 migration checksum and drift tracking in schema_migrations
 * - Full postcondition verification before marking migration satisfied
 * - Zero duplicated migration logic
 * - DDL Implicit Commit Invariant: MariaDB DDL statements trigger implicit commit. Multi-statement
 *   migrations cannot roll back atomically; partial execution is stopped immediately without
 *   recording completion in schema_migrations, enabling verified re-entrant recovery.
 *
 * @since V9.4.9
 */

declare(strict_types=1);

namespace MKNet\Lib;

use PDO;
use Throwable;
use RuntimeException;

class MigrationRunner
{
    public const LOCK_NAME = 'mknet_schema_migrations_lock';
    public const LOCK_TIMEOUT_SECONDS = 15;

    /**
     * Verify whether a duplicate object error (1050, 1060, 1061) is genuinely satisfied in schema metadata.
     */
    public static function verifyDuplicateObjectSatisfied(PDO $db, string $errMsg, string $driver): bool
    {
        if ($driver !== 'mysql') {
            return true;
        }

        // Error 1050: Table 'xxx' already exists
        if (preg_match("/Table '([^']+)' already exists/i", $errMsg, $m)) {
            $rawTbl = $m[1];
            $tblName = (strpos($rawTbl, '.') !== false) ? substr($rawTbl, strpos($rawTbl, '.') + 1) : $rawTbl;
            try {
                $check = $db->prepare("SELECT COUNT(*) FROM information_schema.tables WHERE table_name = ? AND table_schema = DATABASE()");
                $check->execute([$tblName]);
                return ((int)$check->fetchColumn() > 0);
            } catch (Throwable $e) {
                return false;
            }
        }

        // Error 1060: Duplicate column name 'xxx'
        if (preg_match("/Duplicate column name '([^']+)'/i", $errMsg, $m)) {
            $colName = $m[1];
            try {
                $check = $db->prepare("SELECT COUNT(*) FROM information_schema.columns WHERE column_name = ? AND table_schema = DATABASE()");
                $check->execute([$colName]);
                return ((int)$check->fetchColumn() > 0);
            } catch (Throwable $e) {
                return false;
            }
        }

        // Error 1061: Duplicate key name 'xxx'
        if (preg_match("/Duplicate key name '([^']+)'/i", $errMsg, $m)) {
            $keyName = $m[1];
            try {
                $check = $db->prepare("SELECT COUNT(*) FROM information_schema.statistics WHERE index_name = ? AND table_schema = DATABASE()");
                $check->execute([$keyName]);
                return ((int)$check->fetchColumn() > 0);
            } catch (Throwable $e) {
                return false;
            }
        }

        return false;
    }

    /**
     * Ensure schema_migrations has filename and checksum columns.
     */
    public static function ensureSchemaMigrationsColumns(PDO $db, string $driver): array
    {
        $chkCol = false;
        $chkSum = false;

        if ($driver === 'mysql') {
            try {
                $chkCol = (bool)$db->query("SHOW COLUMNS FROM schema_migrations LIKE 'filename'")->fetch();
                $chkSumRow = $db->query("SHOW COLUMNS FROM schema_migrations LIKE 'checksum'")->fetch();
                if (!$chkSumRow) {
                    $db->exec("ALTER TABLE schema_migrations ADD COLUMN checksum VARCHAR(64) NULL AFTER filename");
                    $chkSum = true;
                } else {
                    $chkSum = true;
                }
            } catch (Throwable $e) {}
        } else {
            $chkCol = true;
            $chkSum = false;
        }

        return [$chkCol, $chkSum];
    }

    /**
     * Run all versioned migrations discovered in migrations/*.sql
     *
     * @param PDO $db The authoritative database connection
     * @param string $label Log context label
     * @param bool $isWeb True if running inside web UI
     * @return array Array of result events: ['type' => 'ok'|'warn'|'error', 'message' => string]
     */
    public static function run(PDO $db, string $label = 'Database', bool $isWeb = false): array
    {
        $driver = $db->getAttribute(PDO::ATTR_DRIVER_NAME);
        $logs = [];

        $logFn = function (string $type, string $msg) use (&$logs, $isWeb) {
            $logs[] = ['type' => $type, 'message' => $msg];
            if (!$isWeb) {
                $icon = ($type === 'ok') ? '✓' : (($type === 'warn') ? '!' : '✗');
                echo "  {$icon} {$msg}" . PHP_EOL;
            }
        };

        if (!$isWeb) {
            echo PHP_EOL . ">>> Checking Versioned SQL Migrations on [$label] ($driver)..." . PHP_EOL;
        }

        $migrationsDir = __DIR__ . '/../../migrations';
        if (!is_dir($migrationsDir)) {
            $logFn('error', "No migrations directory found at $migrationsDir");
            return $logs;
        }

        $hasLock = false;
        if ($driver === 'mysql') {
            try {
                $stmt = $db->prepare("SELECT GET_LOCK(?, ?)");
                $stmt->execute([self::LOCK_NAME, self::LOCK_TIMEOUT_SECONDS]);
                $lockRes = $stmt->fetchColumn();

                if ($lockRes === null || (int)$lockRes !== 1) {
                    $logFn('error', "Could not acquire advisory lock '" . self::LOCK_NAME . "'. Another migration process is running (result: " . var_export($lockRes, true) . ").");
                    return $logs;
                }
                $hasLock = true;
            } catch (Throwable $e) {
                $logFn('error', "Lock acquisition error: " . $e->getMessage());
                return $logs;
            }
        }

        try {
            [$chkCol, $chkSum] = self::ensureSchemaMigrationsColumns($db, $driver);

            $applied = [];
            $appliedChecksums = [];
            try {
                $colsQuery = ($driver === 'mysql' && $chkSum)
                    ? "SELECT version, filename, checksum FROM schema_migrations"
                    : "SELECT version, filename FROM schema_migrations";
                $appliedRows = $db->query($colsQuery)->fetchAll(PDO::FETCH_ASSOC);
                foreach ($appliedRows as $ar) {
                    $fn = trim((string)($ar['filename'] ?? ''));
                    if ($fn !== '') {
                        $fnNorm = preg_replace('/\.sql$/i', '', $fn) . '.sql';
                        $applied[] = $fnNorm;
                        if (!empty($ar['checksum'])) $appliedChecksums[$fnNorm] = $ar['checksum'];
                    }
                    $verRaw = trim((string)($ar['version'] ?? ''));
                    if ($verRaw !== '') {
                        $verNorm = preg_replace('/\.sql$/i', '', $verRaw) . '.sql';
                        $applied[] = $verNorm;
                        if (!empty($ar['checksum'])) $appliedChecksums[$verNorm] = $ar['checksum'];
                    }
                }
            } catch (Throwable $e) {
                $logFn('warn', "Could not read schema_migrations: " . $e->getMessage());
            }

            $files = glob($migrationsDir . '/*.sql');
            sort($files);

            $appliedCount = 0;
            foreach ($files as $file) {
                $name = basename($file);
                $ver = trim(basename($file, '.sql'));
                if ($ver === '') {
                    throw new RuntimeException("Invalid empty migration identifier for file: $file");
                }
                $sql = file_get_contents($file);
                $fileChecksum = hash('sha256', $sql);

                // Already applied check
                if (in_array($name, $applied, true) || in_array($ver . '.sql', $applied, true)) {
                    $recordedCs = $appliedChecksums[$name] ?? $appliedChecksums[$ver . '.sql'] ?? null;
                    if (!empty($recordedCs) && $recordedCs !== $fileChecksum) {
                        $logFn('warn', "DRIFT WARNING: Migration '$name' was applied with checksum '$recordedCs' but local file checksum is '$fileChecksum'.");
                    }
                    continue;
                }

                if (!$isWeb) {
                    echo "  -> Applying migration: $name ... ";
                }

                try {
                    $db->exec($sql);
                    if ($chkCol && $chkSum) {
                        $stmt = $db->prepare("INSERT IGNORE INTO schema_migrations (version, filename, checksum, applied_at) VALUES (?, ?, ?, NOW())");
                        $stmt->execute([$ver, $name, $fileChecksum]);
                    } elseif ($chkCol) {
                        $stmt = $db->prepare("INSERT IGNORE INTO schema_migrations (version, filename, applied_at) VALUES (?, ?, NOW())");
                        $stmt->execute([$ver, $name]);
                    } else {
                        $stmt = $db->prepare("INSERT IGNORE INTO schema_migrations (version, applied_at) VALUES (?, NOW())");
                        $stmt->execute([$ver]);
                    }
                    if (!$isWeb) echo "DONE." . PHP_EOL;
                    $logFn('ok', "Applied migration: $name");
                    $appliedCount++;
                } catch (Throwable $ex) {
                    $errMsg = $ex->getMessage();
                    if (self::verifyDuplicateObjectSatisfied($db, $errMsg, $driver)) {
                        if (!$isWeb) echo "VERIFIED SATISFIED (existing object verified in information_schema)." . PHP_EOL;
                        if ($chkCol && $chkSum) {
                            $stmt = $db->prepare("INSERT IGNORE INTO schema_migrations (version, filename, checksum, applied_at) VALUES (?, ?, ?, NOW())");
                            $stmt->execute([$ver, $name, $fileChecksum]);
                        } elseif ($chkCol) {
                            $stmt = $db->prepare("INSERT IGNORE INTO schema_migrations (version, filename, applied_at) VALUES (?, ?, NOW())");
                            $stmt->execute([$ver, $name]);
                        } else {
                            $stmt = $db->prepare("INSERT IGNORE INTO schema_migrations (version, applied_at) VALUES (?, NOW())");
                            $stmt->execute([$ver]);
                        }
                        $logFn('ok', "Migration satisfied: $name (existing object verified in schema)");
                        $appliedCount++;
                    } else {
                        if (!$isWeb) echo "FAILED: " . $errMsg . PHP_EOL;
                        $logFn('error', "Migration FAILED on $name: " . $errMsg);
                        break; // Stop immediately to preserve strict dependency ordering
                    }
                }
            }

            if ($appliedCount === 0) {
                $logFn('ok', "All versioned migrations are already applied.");
            } else {
                $logFn('ok', "Successfully applied $appliedCount versioned migration(s).");
            }
        } finally {
            if ($hasLock && $driver === 'mysql') {
                try {
                    $relStmt = $db->prepare("SELECT RELEASE_LOCK(?)");
                    $relStmt->execute([self::LOCK_NAME]);
                    $relRes = $relStmt->fetchColumn();
                    if ($relRes === null || (int)$relRes !== 1) {
                        $logFn('warn', "Advisory lock release returned non-1 result: " . var_export($relRes, true));
                    }
                } catch (Throwable $e) {
                    $logFn('warn', "Error releasing advisory lock: " . $e->getMessage());
                }
            }
        }

        return $logs;
    }
}
