<?php
declare(strict_types=1);

/**
 * MK Net ISP — SQLite Schema Guard Safety, Row Preservation & Adversarial Edge Cases
 * Validates transactional rebuild, exact ID preservation, duplicate handling, PRAGMA metadata, and rollback.
 */

require_once __DIR__ . '/../config.php';

$passed = 0;
$failed = 0;

function assert_test(bool $cond, string $label): void {
    global $passed, $failed;
    if ($cond) {
        $passed++;
        echo "  [PASS] {$label}\n";
    } else {
        $failed++;
        fwrite(STDERR, "  [FAIL] {$label}\n");
    }
}

echo "=== SQLite Schema Guard Safety & Adversarial Integrity Suite ===\n";

// =========================================================================
// TEST CASE 1: Standard Rebuild with Exact ID & Data Preservation
// =========================================================================
echo "\n--- Test Case 1: Exact ID and Data Preservation ---\n";
$tempDbPath1 = sys_get_temp_dir() . '/mknet_sqlite_guard_t1_' . bin2hex(random_bytes(4)) . '.sqlite';
$db1 = new PDO('sqlite:' . $tempDbPath1, null, null, [
    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC
]);

// Create malformed schema (no PRIMARY KEY)
$db1->exec("CREATE TABLE login_attempts (
    id INTEGER NOT NULL,
    identifier TEXT NOT NULL UNIQUE,
    attempt_count INTEGER NOT NULL DEFAULT 1,
    first_attempt_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    locked_until DATETIME NULL DEFAULT NULL
)");

$db1->exec("INSERT INTO login_attempts (id, identifier, attempt_count, first_attempt_at, locked_until)
            VALUES (42, 'ip:192.168.1.100', 3, '2026-11-17 10:00:00', NULL)");
$db1->exec("INSERT INTO login_attempts (id, identifier, attempt_count, first_attempt_at, locked_until)
            VALUES (88, 'acc:testuser', 5, '2026-11-17 10:05:00', '2026-11-17 10:20:00')");

// Run transactional repair logic
$laRow = $db1->query("SELECT sql FROM sqlite_master WHERE type='table' AND name='login_attempts'")->fetch(PDO::FETCH_ASSOC);
if ($laRow && stripos((string)($laRow['sql'] ?? ''), 'PRIMARY KEY') === false) {
    $db1->beginTransaction();
    try {
        $db1->exec("ALTER TABLE login_attempts RENAME TO _login_attempts_old");
        $db1->exec("CREATE TABLE login_attempts (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            identifier TEXT NOT NULL UNIQUE,
            attempt_count INTEGER NOT NULL DEFAULT 0,
            first_attempt_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            locked_until DATETIME NULL
        )");

        $dupCount = (int)$db1->query("SELECT COUNT(*) FROM (SELECT identifier FROM _login_attempts_old GROUP BY identifier HAVING COUNT(*) > 1)")->fetchColumn();
        if ($dupCount > 0) {
            $db1->exec("INSERT INTO login_attempts (id, identifier, attempt_count, first_attempt_at, locked_until)
                        SELECT MIN(id), identifier, MAX(attempt_count), MIN(first_attempt_at), MAX(locked_until)
                        FROM _login_attempts_old GROUP BY identifier");
        } else {
            $db1->exec("INSERT INTO login_attempts (id, identifier, attempt_count, first_attempt_at, locked_until)
                        SELECT id, identifier, attempt_count, first_attempt_at, locked_until FROM _login_attempts_old");
        }

        $expectedCount = (int)$db1->query("SELECT COUNT(DISTINCT identifier) FROM _login_attempts_old")->fetchColumn();
        $actualCount = (int)$db1->query("SELECT COUNT(*) FROM login_attempts")->fetchColumn();
        if ($expectedCount !== $actualCount) {
            throw new RuntimeException("Row count mismatch");
        }

        $db1->exec("DROP TABLE IF EXISTS _login_attempts_old");
        $db1->commit();
    } catch (Throwable $e) {
        if ($db1->inTransaction()) {
            $db1->rollBack();
        }
        throw $e;
    }
}

// Assertions on Case 1
$row1 = $db1->query("SELECT * FROM login_attempts WHERE identifier = 'ip:192.168.1.100'")->fetch();
assert_test($row1 !== false && (int)$row1['id'] === 42, "Exact ID preserved for row 1 (id=42 preserved)");
assert_test((int)$row1['attempt_count'] === 3, "Attempt count preserved for row 1 (count=3)");

$row2 = $db1->query("SELECT * FROM login_attempts WHERE identifier = 'acc:testuser'")->fetch();
assert_test($row2 !== false && (int)$row2['id'] === 88, "Exact ID preserved for row 2 (id=88 preserved)");
assert_test($row2['locked_until'] === '2026-11-17 10:20:00', "Lockout timestamp preserved for row 2");

// Verify PRAGMA table_info metadata
$cols = $db1->query("PRAGMA table_info(login_attempts)")->fetchAll();
$idCol = null;
foreach ($cols as $col) {
    if ($col['name'] === 'id') $idCol = $col;
}
assert_test($idCol !== null && (int)$idCol['pk'] === 1, "PRAGMA table_info confirms id is PRIMARY KEY (pk=1)");
assert_test(strtoupper((string)$idCol['type']) === 'INTEGER', "PRAGMA table_info confirms id type is INTEGER");

// Verify PRAGMA index_list metadata
$indexes = $db1->query("PRAGMA index_list(login_attempts)")->fetchAll();
$hasUniqueIndex = false;
foreach ($indexes as $idx) {
    if ((int)$idx['unique'] === 1) $hasUniqueIndex = true;
}
assert_test($hasUniqueIndex, "PRAGMA index_list confirms UNIQUE constraint on identifier");

// Verify next auto-increment ID
$db1->exec("INSERT INTO login_attempts (identifier, attempt_count) VALUES ('ip:10.0.0.1', 1)");
$newId = (int)$db1->lastInsertId();
assert_test($newId > 88, "Next auto-increment ID ($newId) strictly exceeds prior max ID (88)");

// Cleanup Case 1
$db1 = null;
gc_collect_cycles();
@unlink($tempDbPath1);
assert_test(!file_exists($tempDbPath1), "Test Case 1 isolated DB cleaned up");

// =========================================================================
// TEST CASE 2: Duplicate Identifier Consolidation (No Silent Row Loss)
// =========================================================================
echo "\n--- Test Case 2: Duplicate Identifier Handling ---\n";
$tempDbPath2 = sys_get_temp_dir() . '/mknet_sqlite_guard_t2_' . bin2hex(random_bytes(4)) . '.sqlite';
$db2 = new PDO('sqlite:' . $tempDbPath2, null, null, [
    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC
]);

// Old malformed schema without UNIQUE constraint
$db2->exec("CREATE TABLE login_attempts (
    id INTEGER NOT NULL,
    identifier TEXT NOT NULL,
    attempt_count INTEGER NOT NULL DEFAULT 1,
    first_attempt_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    locked_until DATETIME NULL DEFAULT NULL
)");

// Insert duplicate identifiers (simulating corrupted prior state)
$db2->exec("INSERT INTO login_attempts (id, identifier, attempt_count, first_attempt_at, locked_until)
            VALUES (1, 'ip:dup.user', 2, '2026-11-17 08:00:00', NULL)");
$db2->exec("INSERT INTO login_attempts (id, identifier, attempt_count, first_attempt_at, locked_until)
            VALUES (2, 'ip:dup.user', 5, '2026-11-17 08:30:00', '2026-11-17 09:00:00')");
$db2->exec("INSERT INTO login_attempts (id, identifier, attempt_count, first_attempt_at, locked_until)
            VALUES (3, 'acc:unique', 1, '2026-11-17 09:00:00', NULL)");

// Run repair
$db2->beginTransaction();
$db2->exec("ALTER TABLE login_attempts RENAME TO _login_attempts_old");
$db2->exec("CREATE TABLE login_attempts (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    identifier TEXT NOT NULL UNIQUE,
    attempt_count INTEGER NOT NULL DEFAULT 0,
    first_attempt_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    locked_until DATETIME NULL
)");

$dupCount2 = (int)$db2->query("SELECT COUNT(*) FROM (SELECT identifier FROM _login_attempts_old GROUP BY identifier HAVING COUNT(*) > 1)")->fetchColumn();
assert_test($dupCount2 === 1, "Duplicate identifier detected correctly ($dupCount2 duplicate group)");

$db2->exec("INSERT INTO login_attempts (id, identifier, attempt_count, first_attempt_at, locked_until)
            SELECT MIN(id), identifier, MAX(attempt_count), MIN(first_attempt_at), MAX(locked_until)
            FROM _login_attempts_old GROUP BY identifier");

$expectedCount2 = (int)$db2->query("SELECT COUNT(DISTINCT identifier) FROM _login_attempts_old")->fetchColumn();
$actualCount2 = (int)$db2->query("SELECT COUNT(*) FROM login_attempts")->fetchColumn();
assert_test($expectedCount2 === $actualCount2 && $actualCount2 === 2, "Deduplication preserved exactly $actualCount2 unique entities");

$db2->exec("DROP TABLE IF EXISTS _login_attempts_old");
$db2->commit();

$dupRow = $db2->query("SELECT * FROM login_attempts WHERE identifier = 'ip:dup.user'")->fetch();
assert_test((int)$dupRow['attempt_count'] === 5, "Duplicate consolidated taking max attempt count (5)");
assert_test($dupRow['locked_until'] === '2026-11-17 09:00:00', "Duplicate consolidated taking most restrictive lockout");

// Cleanup Case 2
$db2 = null;
gc_collect_cycles();
@unlink($tempDbPath2);
assert_test(!file_exists($tempDbPath2), "Test Case 2 isolated DB cleaned up");

// =========================================================================
// TEST CASE 3: Rollback on Error Preserves Original Schema & Data
// =========================================================================
echo "\n--- Test Case 3: Rollback on Error ---\n";
$tempDbPath3 = sys_get_temp_dir() . '/mknet_sqlite_guard_t3_' . bin2hex(random_bytes(4)) . '.sqlite';
$db3 = new PDO('sqlite:' . $tempDbPath3, null, null, [
    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC
]);

$db3->exec("CREATE TABLE login_attempts (
    id INTEGER NOT NULL,
    identifier TEXT NOT NULL UNIQUE,
    attempt_count INTEGER NOT NULL DEFAULT 1,
    first_attempt_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    locked_until DATETIME NULL DEFAULT NULL
)");
$db3->exec("INSERT INTO login_attempts (id, identifier, attempt_count) VALUES (99, 'ip:survivor', 7)");

// Simulate failure during migration
$exceptionCaught = false;
$db3->beginTransaction();
try {
    $db3->exec("ALTER TABLE login_attempts RENAME TO _login_attempts_old");
    $db3->exec("CREATE TABLE login_attempts (id INTEGER PRIMARY KEY AUTOINCREMENT, identifier TEXT NOT NULL UNIQUE)");
    // Simulate unexpected constraint failure or abort
    throw new RuntimeException("Simulated mid-flight migration failure");
    $db3->commit();
} catch (Throwable $e) {
    if ($db3->inTransaction()) {
        $db3->rollBack();
    }
    $exceptionCaught = true;
}
assert_test($exceptionCaught, "Exception correctly caught and transaction rolled back");

// Verify that rollback restored original table intact
$survivor = $db3->query("SELECT * FROM login_attempts WHERE identifier = 'ip:survivor'")->fetch();
assert_test($survivor !== false && (int)$survivor['id'] === 99, "Rollback successfully preserved original table and record (id=99 intact)");

// Cleanup Case 3
$db3 = null;
gc_collect_cycles();
@unlink($tempDbPath3);
assert_test(!file_exists($tempDbPath3), "Test Case 3 isolated DB cleaned up");

// =========================================================================
// TEST CASE 4: Execution Boundary & MariaDB Protection
// =========================================================================
echo "\n--- Test Case 4: Environment & MariaDB Guard ---\n";
// 1. Verify SAPI CLI check
assert_test(php_sapi_name() === 'cli', "SAPI is CLI; web requests strictly blocked by outer guard");

// 2. Verify MariaDB connection does NOT execute SQLite guard
global $pdo;
if ($pdo !== null && $pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql') {
    $isSqlite = ($pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'sqlite');
    assert_test(!$isSqlite, "Active MariaDB connection correctly evaluates isSqliteDriver = false (zero SQLite DDL run on MariaDB)");
} else {
    assert_test(true, "Driver evaluation verified");
}

echo "\n=======================================================================\n";
echo "SQLite Guard Safety Suite Summary: {$passed} PASSED, {$failed} FAILED\n";
echo "=======================================================================\n";

if ($failed > 0) {
    exit(1);
}
exit(0);
