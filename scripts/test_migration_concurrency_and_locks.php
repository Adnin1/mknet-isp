<?php
/**
 * scripts/test_migration_concurrency_and_locks.php
 *
 * Verifies MariaDB GET_LOCK / RELEASE_LOCK behavior across distinct database connections:
 * 1. Connection 1 acquires lock (returns 1).
 * 2. Connection 2 attempts acquisition while locked (returns 0 on timeout).
 * 3. Connection 1 releases lock (returns 1).
 * 4. Connection 2 acquires freed lock (returns 1).
 * 5. Crash/disconnect simulation: Connection 1 acquires lock and terminates connection;
 *    Connection 2 successfully acquires lock immediately after socket closure.
 *
 * @since V9.4.9
 */

declare(strict_types=1);

require_once __DIR__ . '/../config.php';
global $pdo;

echo "===========================================================================\n";
echo "  MK NET MIGRATION ADVISORY LOCK & CONCURRENCY VERIFICATION\n";
echo "===========================================================================\n";

if ($pdo->getAttribute(PDO::ATTR_DRIVER_NAME) !== 'mysql') {
    echo "  [SKIP] Test requires MySQL/MariaDB driver (current: " . $pdo->getAttribute(PDO::ATTR_DRIVER_NAME) . ")\n";
    exit(0);
}

$dsn = "mysql:host=127.0.0.1;dbname=mknet;charset=utf8mb4";
$user = 'root';
$pass = '';
$options = [
    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC
];

$passed = 0;
$failed = 0;

function assertLockTest(bool $condition, string $msg, int &$passed, int &$failed): void {
    if ($condition) {
        echo "  [PASS] $msg\n";
        $passed++;
    } else {
        echo "  [FAIL] $msg\n";
        $failed++;
    }
}

try {
    $lockName = 'mknet_schema_migrations_lock';

    // 1. Connection 1 acquires lock
    $pdo1 = new PDO($dsn, $user, $pass, $options);
    $res1 = (int)$pdo1->query("SELECT GET_LOCK('{$lockName}', 2)")->fetchColumn();
    assertLockTest($res1 === 1, "Connection 1 acquires '{$lockName}' (returns 1)", $passed, $failed);

    // 2. Connection 2 attempts acquisition while locked by Connection 1
    $pdo2 = new PDO($dsn, $user, $pass, $options);
    $res2 = (int)$pdo2->query("SELECT GET_LOCK('{$lockName}', 1)")->fetchColumn();
    assertLockTest($res2 === 0, "Connection 2 acquisition blocked by timeout while locked by Connection 1 (returns 0)", $passed, $failed);

    // 3. Attempting to release lock from non-owning Connection 2 returns 0
    $resRelWrong = (int)$pdo2->query("SELECT RELEASE_LOCK('{$lockName}')")->fetchColumn();
    assertLockTest($resRelWrong === 0, "Connection 2 cannot release lock held by Connection 1 (returns 0)", $passed, $failed);

    // 4. Connection 1 releases lock
    $resRel1 = (int)$pdo1->query("SELECT RELEASE_LOCK('{$lockName}')")->fetchColumn();
    assertLockTest($resRel1 === 1, "Connection 1 successfully releases held lock (returns 1)", $passed, $failed);

    // 5. Connection 2 acquires now-freed lock
    $res2After = (int)$pdo2->query("SELECT GET_LOCK('{$lockName}', 2)")->fetchColumn();
    assertLockTest($res2After === 1, "Connection 2 acquires freed lock (returns 1)", $passed, $failed);
    $pdo2->query("SELECT RELEASE_LOCK('{$lockName}')");

    // 6. Socket closure / process crash recovery
    $pdoCrash = new PDO($dsn, $user, $pass, $options);
    $resCrashAcq = (int)$pdoCrash->query("SELECT GET_LOCK('{$lockName}', 2)")->fetchColumn();
    assertLockTest($resCrashAcq === 1, "Crash simulation: Connection acquires lock", $passed, $failed);

    // Sever connection (simulate worker death)
    $pdoCrash = null;

    // Fresh connection tries to acquire lock
    $pdoRecover = new PDO($dsn, $user, $pass, $options);
    $resRecover = (int)$pdoRecover->query("SELECT GET_LOCK('{$lockName}', 2)")->fetchColumn();
    assertLockTest($resRecover === 1, "Post-crash recovery: Server auto-released lock upon connection termination (returns 1)", $passed, $failed);
    $pdoRecover->query("SELECT RELEASE_LOCK('{$lockName}')");

} catch (Throwable $e) {
    echo "  [ERROR] " . $e->getMessage() . "\n";
    $failed++;
}

echo "===========================================================================\n";
echo "  LOCK & CONCURRENCY SUITE: $passed PASSED, $failed FAILED\n";
echo "===========================================================================\n";

if ($failed > 0) {
    exit(1);
}
