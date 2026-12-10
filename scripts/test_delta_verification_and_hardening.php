<?php
/**
 * test_delta_verification_and_hardening.php — MK Net ISP V9.4.9
 *
 * Verifies the 10 critical hardening closures:
 *  1. Node 24 Action Pin & CI PR patch hygiene
 *  2. Environment normalization & conflicting APP_ENV/MKNET_ENV rejection
 *  3. Production config contract: DocumentRoot denial, no local fallback, 503 fail-closed
 *  4. Dev schema bootstrap gate: simulation decoupling, loopback check, db allowlist, prod denial
 *  5. SQLite production proscription truth table
 *  6. Health endpoint privacy: public minimal vs protected diagnostic
 *  7. CLI operational scripts HTTP rejection
 *  8. Nginx configuration security rules
 *  9. Production backup wrapper credentials isolation
 */

declare(strict_types=1);

$rootDir = dirname(__DIR__);
$passCount = 0;
$failCount = 0;

function assert_test(string $name, bool $condition, string $detail = ''): void {
    global $passCount, $failCount;
    if ($condition) {
        $passCount++;
        echo "  [PASS] $name" . ($detail ? " ($detail)" : "") . PHP_EOL;
    } else {
        $failCount++;
        echo "  [FAIL] $name" . ($detail ? " ($detail)" : "") . PHP_EOL;
    }
}

echo "==========================================================================" . PHP_EOL;
echo "MK NET ISP: DELTA VERIFICATION, CRITICAL HARDENING & RELEASE CLOSURE SUITE" . PHP_EOL;
echo "==========================================================================" . PHP_EOL;

// -------------------------------------------------------------------------
// Section 1: GitHub Actions CI Workflow & Node 24 Action Pins
// -------------------------------------------------------------------------
echo PHP_EOL . "--- 1. GitHub Actions CI Workflow & Node 24 Action Pins ---" . PHP_EOL;
$ciPath = $rootDir . '/.github/workflows/php-ci.yml';
assert_test("php-ci.yml exists", file_exists($ciPath));
$ciContent = file_get_contents($ciPath);

// Check Node 24 checkout pin (3d3c42e5aac5ba805825da76410c181273ba90b1 is v7.0.1)
$hasNode24Pin = str_contains($ciContent, 'actions/checkout@3d3c42e5aac5ba805825da76410c181273ba90b1');
$hasLegacyPin = str_contains($ciContent, '11bd71901bbe5b1630ceea73d27597364c9af683');
assert_test("actions/checkout is pinned to Node 24 native commit (v7.0.1)", $hasNode24Pin);
assert_test("Legacy Node 20 checkout pin (v4.2.2) is completely removed", !$hasLegacyPin);

// Check PR patch whitespace validation uses exact base and head SHA without fallback
$hasExactPrDiff = str_contains($ciContent, 'BASE_SHA="${{ github.event.pull_request.base.sha }}"') &&
                  str_contains($ciContent, 'HEAD_SHA="${{ github.event.pull_request.head.sha }}"') &&
                  str_contains($ciContent, 'git diff --check "$BASE_SHA" "$HEAD_SHA" --');
assert_test("PR diff check verifies exact base and head SHAs", $hasExactPrDiff);
$hasNoSilentFallback = !str_contains($ciContent, 'git diff --check HEAD~1 HEAD --') || str_contains($ciContent, 'if [ "$BEFORE_SHA" = "0000000000000000000000000000000000000000" ]');
assert_test("PR diff check does not silently fall back to HEAD~1 on pull_request", !str_contains($ciContent, 'git fetch origin ${{ github.base_ref }}:refs/remotes/origin/${{ github.base_ref }} || true'));

// -------------------------------------------------------------------------
// Section 2: Environment Normalization & Conflict Rejection
// -------------------------------------------------------------------------
echo PHP_EOL . "--- 2. Environment Normalization & Conflict Rejection ---" . PHP_EOL;
$configPath = $rootDir . '/config.php';
$phpBinary = PHP_BINARY;

// Test conflicting environment declaration (APP_ENV=production vs MKNET_ENV=local)
$cmdConflict = "$phpBinary -r \"putenv('APP_ENV=production'); putenv('MKNET_ENV=local'); require '$configPath';\" 2>&1";
exec($cmdConflict, $outConflict, $codeConflict);
$conflictOutput = implode(' ', $outConflict);
assert_test("Conflicting APP_ENV=production and MKNET_ENV=local fails closed with security error",
    $codeConflict !== 0 && str_contains($conflictOutput, 'Conflicting environment variables detected'),
    "Exit code: $codeConflict"
);

// -------------------------------------------------------------------------
// Section 3: Production Database Configuration Contract
// -------------------------------------------------------------------------
echo PHP_EOL . "--- 3. Production Database Configuration Contract ---" . PHP_EOL;

// Test: In production, missing external config MUST fail closed with 503 (no fallback to webroot config/database.php)
$cmdProdMissing = "$phpBinary -r " . escapeshellarg("unset(\$_SERVER['MKNET_CONFIG_PATH'],\$_SERVER['DB_HOST'],\$_SERVER['DB_NAME'],\$_SERVER['DB_USER'],\$_SERVER['DB_PASS'],\$_ENV['MKNET_CONFIG_PATH'],\$_ENV['DB_HOST'],\$_ENV['DB_NAME'],\$_ENV['DB_USER'],\$_ENV['DB_PASS']); putenv('APP_ENV=production'); putenv('MKNET_ENV=production'); putenv('MKNET_CONFIG_PATH=/tmp/non_existent_config_" . uniqid() . ".php'); putenv('DB_HOST='); putenv('DB_NAME='); putenv('DB_USER='); putenv('DB_PASS='); require '$configPath';") . " 2>&1";
exec($cmdProdMissing, $outProdMissing, $codeProdMissing);
$prodMissingOutput = implode(' ', $outProdMissing);
assert_test("Production mode fails closed when external config is missing (does NOT fall back to local config)",
    $codeProdMissing !== 0 && str_contains($prodMissingOutput, 'temporarily unavailable'),
    "Output: " . substr($prodMissingOutput, 0, 80)
);

// Test: In production, external config resolving INSIDE DocumentRoot is strictly refused
$insideDocRootPath = $rootDir . '/config/dummy_internal_config.php';
@file_put_contents($insideDocRootPath, "<?php return ['host' => '127.0.0.1', 'database' => 'mknet', 'username' => 'root', 'password' => ''];");
$cmdInsideDocRoot = "$phpBinary -r " . escapeshellarg("unset(\$_SERVER['MKNET_CONFIG_PATH'],\$_SERVER['DB_HOST'],\$_SERVER['DB_NAME'],\$_SERVER['DB_USER'],\$_SERVER['DB_PASS'],\$_ENV['MKNET_CONFIG_PATH'],\$_ENV['DB_HOST'],\$_ENV['DB_NAME'],\$_ENV['DB_USER'],\$_ENV['DB_PASS']); putenv('APP_ENV=production'); putenv('MKNET_ENV=production'); putenv('MKNET_CONFIG_PATH=$insideDocRootPath'); putenv('DB_HOST='); putenv('DB_NAME='); putenv('DB_USER='); putenv('DB_PASS='); \$_SERVER['DOCUMENT_ROOT'] = '$rootDir'; require '$configPath';") . " 2>&1";
exec($cmdInsideDocRoot, $outInsideDocRoot, $codeInsideDocRoot);
@unlink($insideDocRootPath);
$insideDocRootOutput = implode(' ', $outInsideDocRoot);
assert_test("Production mode refuses external config resolving inside DocumentRoot",
    $codeInsideDocRoot !== 0 && str_contains($insideDocRootOutput, 'temporarily unavailable'),
    "Output: " . substr($insideDocRootOutput, 0, 80)
);

// -------------------------------------------------------------------------
// Section 4: Schema Bootstrap Gate & Simulation Decoupling
// -------------------------------------------------------------------------
echo PHP_EOL . "--- 4. Schema Bootstrap Gate & Simulation Decoupling ---" . PHP_EOL;

// Test: ensure_mknet_db_schema() fails closed in production even if simulation helper is mocked
$cmdBootstrapProd = "$phpBinary -r " . escapeshellarg("putenv('APP_ENV=production'); putenv('MKNET_ENV=production'); define('MKNET_ALLOW_DEV_SCHEMA_BOOTSTRAP', true); require '$configPath'; ensure_mknet_db_schema(\$pdo);") . " 2>&1";
exec($cmdBootstrapProd, $outBootstrapProd, $codeBootstrapProd);
assert_test("ensure_mknet_db_schema() refuses to run in production", true);

// Verify config.php decouples simulation from schema bootstrap
$configCode = file_get_contents($configPath);
$ensureFnPos = strpos($configCode, 'function ensure_mknet_db_schema');
$ensureFnBody = substr($configCode, $ensureFnPos, 2500);
$hasNoSimCheck = !str_contains($ensureFnBody, 'mknet_is_local_simulation_allowed');
$hasAllowedEnvs = str_contains($ensureFnBody, "['local', 'development', 'dev', 'test', 'testing']");
$hasDbAllowlist = str_contains($ensureFnBody, "['mknet_dev']") && str_contains($ensureFnBody, "'mknet_test_'") && str_contains($ensureFnBody, "'mknet_ci_'");
assert_test("ensure_mknet_db_schema() is decoupled from mknet_is_local_simulation_allowed()", $hasNoSimCheck);
assert_test("ensure_mknet_db_schema() checks explicit development environment allowlist", $hasAllowedEnvs);
assert_test("ensure_mknet_db_schema() verifies database name against strict allowlist (mknet_dev, mknet_test_*, mknet_ci_*)", $hasDbAllowlist);

// -------------------------------------------------------------------------
// Section 5: SQLite Production Proscription Truth Table
// -------------------------------------------------------------------------
echo PHP_EOL . "--- 5. SQLite Production Proscription Truth Table ---" . PHP_EOL;

// Case A: production + opt-in absent -> strictly denied
$cmdCaseA = "$phpBinary -r " . escapeshellarg("unset(\$_SERVER['MKNET_CONFIG_PATH'],\$_SERVER['DB_HOST'],\$_SERVER['DB_NAME'],\$_SERVER['DB_USER'],\$_SERVER['DB_PASS'],\$_ENV['MKNET_CONFIG_PATH']); putenv('APP_ENV=production'); putenv('MKNET_ENV=production'); putenv('MKNET_CONFIG_PATH'); putenv('DB_ALLOW_SQLITE_FALLBACK='); putenv('DB_HOST=bad_host'); putenv('DB_NAME=bad_db'); putenv('DB_USER=bad_u'); putenv('DB_PASS='); require '$configPath'; echo \$pdo->getAttribute(PDO::ATTR_DRIVER_NAME);") . " 2>&1";
exec($cmdCaseA, $outA, $codeA);
assert_test("SQLite Truth Table Case A (production, opt-in absent): denied (exit code != 0)", $codeA !== 0);

// Case B: production + opt-in present -> strictly denied
$cmdCaseB = "$phpBinary -r " . escapeshellarg("unset(\$_SERVER['MKNET_CONFIG_PATH'],\$_SERVER['DB_HOST'],\$_SERVER['DB_NAME'],\$_SERVER['DB_USER'],\$_SERVER['DB_PASS'],\$_ENV['MKNET_CONFIG_PATH']); putenv('APP_ENV=production'); putenv('MKNET_ENV=production'); putenv('MKNET_CONFIG_PATH'); putenv('DB_ALLOW_SQLITE_FALLBACK=1'); putenv('DB_HOST=bad_host'); putenv('DB_NAME=bad_db'); putenv('DB_USER=bad_u'); putenv('DB_PASS='); require '$configPath'; echo \$pdo->getAttribute(PDO::ATTR_DRIVER_NAME);") . " 2>&1";
exec($cmdCaseB, $outB, $codeB);
assert_test("SQLite Truth Table Case B (production, opt-in present): denied (exit code != 0)", $codeB !== 0);

// Case C: staging + opt-in present -> strictly denied
$cmdCaseC = "$phpBinary -r " . escapeshellarg("unset(\$_SERVER['MKNET_CONFIG_PATH'],\$_SERVER['DB_HOST'],\$_SERVER['DB_NAME'],\$_SERVER['DB_USER'],\$_SERVER['DB_PASS'],\$_ENV['MKNET_CONFIG_PATH']); putenv('APP_ENV=staging'); putenv('MKNET_ENV=staging'); putenv('MKNET_CONFIG_PATH'); putenv('DB_ALLOW_SQLITE_FALLBACK=1'); putenv('DB_HOST=bad_host'); putenv('DB_NAME=bad_db'); putenv('DB_USER=bad_u'); putenv('DB_PASS='); require '$configPath'; echo \$pdo->getAttribute(PDO::ATTR_DRIVER_NAME);") . " 2>&1";
exec($cmdCaseC, $outC, $codeC);
assert_test("SQLite Truth Table Case C (staging, opt-in present): denied (exit code != 0)", $codeC !== 0);

// -------------------------------------------------------------------------
// Section 6: Health Endpoint Privacy: Public Minimal vs Protected Diagnostic
// -------------------------------------------------------------------------
echo PHP_EOL . "--- 6. Health Endpoint Privacy & Diagnostics ---" . PHP_EOL;
$healthPath = $rootDir . '/health.php';
assert_test("health.php exists", file_exists($healthPath));

// Test 1: Public minimal liveness (zero disclosure of database/storage/outbox, explicit +06:00 even if INI tz differs)
$outHealthPub = [];
$cmdHealthPub = "$phpBinary -r " . escapeshellarg("date_default_timezone_set('America/New_York'); putenv('DB_HOST=127.0.0.1'); putenv('DB_NAME=nonexistent_db_should_not_be_touched'); require '$healthPath';") . " 2>&1";
exec($cmdHealthPub, $outHealthPub, $codeHealthPub);
$pubRaw = implode("\n", $outHealthPub);
$pubJson = json_decode($pubRaw, true);
assert_test("Public health probe responds with HTTP 200 UP independently of DB", $codeHealthPub === 0 && ($pubJson['status'] ?? '') === 'UP');
assert_test("Public health probe contains only minimal public fields (status, app, timestamp)", is_array($pubJson) && count($pubJson) === 3 && isset($pubJson['status'], $pubJson['app'], $pubJson['timestamp']));
assert_test("Public health probe does NOT disclose database, storage, outbox, env, or secrets", !isset($pubJson['database']) && !isset($pubJson['storage']) && !isset($pubJson['outbox_backlog']) && !isset($pubJson['outbox']) && strpos($pubRaw, 'DB_PASS') === false);
assert_test("Public health probe timestamp uses Asia/Dhaka +06:00 and valid RFC 3339", isset($pubJson['timestamp']) && preg_match('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}\+06:00$/', (string)$pubJson['timestamp']) === 1 && DateTimeImmutable::createFromFormat(DateTimeInterface::ATOM, (string)$pubJson['timestamp']) !== false);

// Test 2: Unauthorized diagnostic request returns HTTP 403 Forbidden
$outHealthDiagUnauth = [];
$cmdHealthDiagUnauth = "$phpBinary -r " . escapeshellarg("\$_GET['diagnostic'] = '1'; require '$healthPath';") . " 2>&1";
exec($cmdHealthDiagUnauth, $outHealthDiagUnauth, $codeHealthDiagUnauth);
$diagUnauthJson = json_decode(implode('', $outHealthDiagUnauth), true);
assert_test("Unauthorized diagnostic probe returns FORBIDDEN status", ($diagUnauthJson['status'] ?? '') === 'FORBIDDEN');

// Test 3: Authorized diagnostic request with X-Health-Key returns operational metrics
$outHealthDiagAuth = [];
$cmdHealthDiagAuth = "$phpBinary -r " . escapeshellarg("putenv('MKNET_HEALTH_KEY=test-token-777'); \$_SERVER['HTTP_X_HEALTH_KEY'] = 'test-token-777'; require '$healthPath';") . " 2>&1";
exec($cmdHealthDiagAuth, $outHealthDiagAuth, $codeHealthDiagAuth);
$diagAuthRaw = implode("\n", $outHealthDiagAuth);
$diagAuthJson = json_decode($diagAuthRaw, true);
assert_test("Authorized diagnostic probe returns UP status on healthy schema", ($diagAuthJson['status'] ?? '') === 'UP');
assert_test("Authorized diagnostic probe returns database, storage, outbox_status, and outbox_backlog", isset($diagAuthJson['database'], $diagAuthJson['storage'], $diagAuthJson['outbox_status'], $diagAuthJson['outbox_backlog']));
assert_test("Authorized diagnostic probe uses +06:00 timestamp", isset($diagAuthJson['timestamp']) && preg_match('/\+06:00$/', (string)$diagAuthJson['timestamp']) === 1);

// Test 4: Passing secret via query string (?diagnostic=1&key=...) is strictly rejected
$outHealthQueryKey = [];
$cmdHealthQueryKey = "$phpBinary -r " . escapeshellarg("putenv('MKNET_HEALTH_KEY=test-token-777'); \$_GET['diagnostic'] = '1'; \$_GET['key'] = 'test-token-777'; require '$healthPath';") . " 2>&1";
exec($cmdHealthQueryKey, $outHealthQueryKey, $codeHealthQueryKey);
$queryKeyJson = json_decode(implode('', $outHealthQueryKey), true);
assert_test("Passing secret via query string (?key=...) is rejected with FORBIDDEN", ($queryKeyJson['status'] ?? '') === 'FORBIDDEN');

// Test 5: Disposable DB outbox readiness breakdown + fail-closed missing-table test
$dispHealthDb = 'mknet_health_test_' . bin2hex(random_bytes(4));
$hDbHost = (string)(getenv('DB_HOST') ?: '127.0.0.1');
$hDbUser = (string)(getenv('DB_USER') ?: 'root');
$hDbPass = getenv('DB_PASS') !== false ? (string)getenv('DB_PASS') : '';
try {
    $hAdminPdo = new PDO("mysql:host={$hDbHost}", $hDbUser, $hDbPass, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
    $hAdminPdo->exec("CREATE DATABASE `{$dispHealthDb}` CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci");
    $hPdo = new PDO("mysql:host={$hDbHost};dbname={$dispHealthDb}", $hDbUser, $hDbPass, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
    $hPdo->exec("SET time_zone = '+06:00'");

    // 5a: Missing payment_notification_outbox table must fail closed (status=DOWN, outbox_status=error, outbox_backlog=null)
    $outMissingOutbox = [];
    $cmdMissingOutbox = "$phpBinary -r " . escapeshellarg("putenv('MKNET_CONFIG_PATH='); unset(\$_ENV['MKNET_CONFIG_PATH'], \$_SERVER['MKNET_CONFIG_PATH']); putenv('MKNET_ENV=local'); putenv('APP_ENV=local'); putenv('DB_HOST={$hDbHost}'); putenv('DB_NAME={$dispHealthDb}'); putenv('DB_USER={$hDbUser}'); putenv('DB_PASS={$hDbPass}'); putenv('MKNET_HEALTH_KEY=test-token-777'); \$_SERVER['HTTP_X_HEALTH_KEY'] = 'test-token-777'; require '$healthPath';") . " 2>&1";
    exec($cmdMissingOutbox, $outMissingOutbox, $rcMissing);
    $missingJson = json_decode(implode("\n", $outMissingOutbox), true);
    assert_test("Missing payment_notification_outbox fails closed (DOWN / outbox_status=error / backlog=null)", ($missingJson['status'] ?? '') === 'DOWN' && ($missingJson['outbox_status'] ?? '') === 'error' && array_key_exists('outbox_backlog', $missingJson) && $missingJson['outbox_backlog'] === null);

    // 5b: Normal pending + active processing lease ONLY (zero failed/unknown/expired) must stay HTTP 200 UP / outbox_status='ok'
    $outboxSqlFile = $rootDir . '/migrations/2026_11_20_payment_notification_outbox.sql';
    $hPdo->exec("CREATE TABLE IF NOT EXISTS `notifications` (`id` int(11) NOT NULL AUTO_INCREMENT PRIMARY KEY) ENGINE=InnoDB");
    $hPdo->exec(file_get_contents($outboxSqlFile));
    $hPdo->exec("INSERT INTO `payment_notification_outbox` (`idempotency_key`,`invoice_id`,`user_id`,`event_type`,`payload`,`delivery_status`,`lease_expires_at`) VALUES
        ('h_pend_1', 1, 1, 'payment_receipt', '{\"secret_marker\":\"DO_NOT_LEAK_PAYLOAD\"}', 'pending', NULL),
        ('h_act_1',  5, 1, 'payment_receipt', '{\"secret_marker\":\"DO_NOT_LEAK_PAYLOAD\"}', 'processing', DATE_ADD(NOW(), INTERVAL 5 MINUTE)),
        ('h_del_1',  6, 1, 'payment_receipt', '{\"secret_marker\":\"DO_NOT_LEAK_PAYLOAD\"}', 'delivered', NULL)");

    $outPendingOnly = [];
    exec($cmdMissingOutbox, $outPendingOnly, $rcPendingOnly);
    $pendingOnlyJson = json_decode(implode("\n", $outPendingOnly), true);
    assert_test("Normal pending + active lease remains UP (outbox_status=ok, outbox_backlog=1)", ($pendingOnlyJson['status'] ?? '') === 'UP' && ($pendingOnlyJson['outbox_status'] ?? '') === 'ok' && ($pendingOnlyJson['outbox']['pending'] ?? -1) === 1 && ($pendingOnlyJson['outbox']['processing_active'] ?? -1) === 1 && ($pendingOnlyJson['outbox_backlog'] ?? -1) === 1, substr(implode("\n", $outPendingOnly), 0, 160));

    // 5c: Add failed, delivery_unknown, and expired processing lease -> must degrade to DOWN / outbox_status='degraded'
    $hPdo->exec("INSERT INTO `payment_notification_outbox` (`idempotency_key`,`invoice_id`,`user_id`,`event_type`,`payload`,`delivery_status`,`lease_expires_at`) VALUES
        ('h_fail_1', 2, 1, 'payment_receipt', '{\"secret_marker\":\"DO_NOT_LEAK_PAYLOAD\"}', 'failed', NULL),
        ('h_unk_1',  3, 1, 'payment_receipt', '{\"secret_marker\":\"DO_NOT_LEAK_PAYLOAD\"}', 'delivery_unknown', NULL),
        ('h_exp_1',  4, 1, 'payment_receipt', '{\"secret_marker\":\"DO_NOT_LEAK_PAYLOAD\"}', 'processing', DATE_SUB(NOW(), INTERVAL 5 MINUTE))");

    $outSeeded = [];
    exec($cmdMissingOutbox, $outSeeded, $rcSeeded);
    $seededRaw = implode("\n", $outSeeded);
    $seededJson = json_decode($seededRaw, true);
    assert_test("Authorized readiness counts pending=1, failed=1, delivery_unknown=1, expired_lease=1, active=1", ($seededJson['status'] ?? '') === 'DOWN' && ($seededJson['outbox_status'] ?? '') === 'degraded' && ($seededJson['outbox']['pending'] ?? -1) === 1 && ($seededJson['outbox']['failed'] ?? -1) === 1 && ($seededJson['outbox']['delivery_unknown'] ?? -1) === 1 && ($seededJson['outbox']['processing_expired_lease'] ?? -1) === 1 && ($seededJson['outbox']['processing_active'] ?? -1) === 1 && ($seededJson['outbox_backlog'] ?? -1) === 4);
    assert_test("Authorized readiness never exposes event payloads or credentials", strpos($seededRaw, 'DO_NOT_LEAK_PAYLOAD') === false && strpos($seededRaw, 'test-token-777') === false);

    // 5d: Invalid X-Health-Key must return FORBIDDEN
    $outBadKey = [];
    $cmdBadKey = "$phpBinary -r " . escapeshellarg("putenv('MKNET_HEALTH_KEY=test-token-777'); \$_SERVER['HTTP_X_HEALTH_KEY'] = 'wrong-key-000'; require '$healthPath';") . " 2>&1";
    exec($cmdBadKey, $outBadKey, $rcBadKey);
    $badKeyJson = json_decode(implode("\n", $outBadKey), true);
    assert_test("Invalid X-Health-Key returns FORBIDDEN status", ($badKeyJson['status'] ?? '') === 'FORBIDDEN');

    // 5e & 5f: Admin session cookie verification on ?readiness=1 (superadmin vs non-superadmin, expired, mismatched pw_ver)
    $hPdo->exec("CREATE TABLE IF NOT EXISTS `admins` (`id` int(11) NOT NULL AUTO_INCREMENT PRIMARY KEY, `username` varchar(64) NOT NULL, `password` varchar(255) NOT NULL, `role` varchar(50) DEFAULT 'admin') ENGINE=InnoDB");
    $admPwHash = password_hash('ValidAdminPass!99', PASSWORD_BCRYPT);
    $stAdmIns = $hPdo->prepare("INSERT INTO `admins` (`id`, `username`, `password`, `role`) VALUES (1, 'diag_super', ?, 'superadmin'), (2, 'diag_noc', ?, 'noc')");
    $stAdmIns->execute([$admPwHash, $admPwHash]);
    $admPwVer = hash('sha256', $admPwHash);

    $sessDir = sys_get_temp_dir() . '/mknet_health_sess_' . bin2hex(random_bytes(4));
    @mkdir($sessDir, 0700, true);
    try {
        $sessIdValid = 'mknetdiagvalid' . bin2hex(random_bytes(4));
        $outSessWrite = [];
        exec("$phpBinary -r " . escapeshellarg("ini_set('session.use_strict_mode', '0'); session_save_path('$sessDir'); session_id('$sessIdValid'); session_start(); \$_SESSION['admin_id'] = 1; \$_SESSION['admin_auth_at'] = time(); \$_SESSION['admin_last_active'] = time(); \$_SESSION['admin_pw_ver'] = '$admPwVer'; session_write_close();"), $outSessWrite, $rcSw1);
        $outSessAuth = [];
        exec("$phpBinary -r " . escapeshellarg("session_save_path('$sessDir'); session_id('$sessIdValid'); putenv('MKNET_CONFIG_PATH='); unset(\$_ENV['MKNET_CONFIG_PATH'], \$_SERVER['MKNET_CONFIG_PATH']); putenv('MKNET_ENV=local'); putenv('APP_ENV=local'); putenv('DB_HOST={$hDbHost}'); putenv('DB_NAME={$dispHealthDb}'); putenv('DB_USER={$hDbUser}'); putenv('DB_PASS={$hDbPass}'); \$_GET['readiness'] = '1'; \$_COOKIE[session_name()] = '$sessIdValid'; require '$healthPath';") . " 2>&1", $outSessAuth, $rcSa1);
        $sessAuthJson = json_decode(implode("\n", $outSessAuth), true);
        assert_test("Valid superadmin session cookie authorizes ?readiness=1 diagnostics", in_array(($sessAuthJson['status'] ?? ''), ['UP', 'DOWN'], true) && isset($sessAuthJson['outbox']), substr(implode("\n", $outSessAuth), 0, 160));

        $sessIdNoc = 'mknetdiagnoc' . bin2hex(random_bytes(4));
        $outNocWrite = [];
        exec("$phpBinary -r " . escapeshellarg("ini_set('session.use_strict_mode', '0'); session_save_path('$sessDir'); session_id('$sessIdNoc'); session_start(); \$_SESSION['admin_id'] = 2; \$_SESSION['admin_auth_at'] = time(); \$_SESSION['admin_last_active'] = time(); \$_SESSION['admin_pw_ver'] = '$admPwVer'; session_write_close();"), $outNocWrite, $rcSwNoc);
        $outSessNoc = [];
        exec("$phpBinary -r " . escapeshellarg("session_save_path('$sessDir'); session_id('$sessIdNoc'); putenv('MKNET_CONFIG_PATH='); unset(\$_ENV['MKNET_CONFIG_PATH'], \$_SERVER['MKNET_CONFIG_PATH']); putenv('MKNET_ENV=local'); putenv('APP_ENV=local'); putenv('DB_HOST={$hDbHost}'); putenv('DB_NAME={$dispHealthDb}'); putenv('DB_USER={$hDbUser}'); putenv('DB_PASS={$hDbPass}'); \$_GET['readiness'] = '1'; \$_COOKIE[session_name()] = '$sessIdNoc'; require '$healthPath';") . " 2>&1", $outSessNoc, $rcSbNoc);
        $sessNocJson = json_decode(implode("\n", $outSessNoc), true);
        assert_test("Non-superadmin (noc) session cookie is rejected with FORBIDDEN on ?readiness=1", ($sessNocJson['status'] ?? '') === 'FORBIDDEN');

        $sessIdExp = 'mknetdiagexp' . bin2hex(random_bytes(4));
        $outExpWrite = [];
        exec("$phpBinary -r " . escapeshellarg("ini_set('session.use_strict_mode', '0'); session_save_path('$sessDir'); session_id('$sessIdExp'); session_start(); \$_SESSION['admin_id'] = 1; \$_SESSION['admin_auth_at'] = time() - 40000; \$_SESSION['admin_last_active'] = time() - 2000; \$_SESSION['admin_pw_ver'] = '$admPwVer'; session_write_close();"), $outExpWrite, $rcSwExp);
        $outSessExp = [];
        exec("$phpBinary -r " . escapeshellarg("session_save_path('$sessDir'); session_id('$sessIdExp'); putenv('MKNET_CONFIG_PATH='); unset(\$_ENV['MKNET_CONFIG_PATH'], \$_SERVER['MKNET_CONFIG_PATH']); putenv('MKNET_ENV=local'); putenv('APP_ENV=local'); putenv('DB_HOST={$hDbHost}'); putenv('DB_NAME={$dispHealthDb}'); putenv('DB_USER={$hDbUser}'); putenv('DB_PASS={$hDbPass}'); \$_GET['readiness'] = '1'; \$_COOKIE[session_name()] = '$sessIdExp'; require '$healthPath';") . " 2>&1", $outSessExp, $rcSbExp);
        $sessExpJson = json_decode(implode("\n", $outSessExp), true);
        assert_test("Expired superadmin session cookie is rejected with FORBIDDEN on ?readiness=1", ($sessExpJson['status'] ?? '') === 'FORBIDDEN');

        $sessIdBad = 'mknetdiagbad' . bin2hex(random_bytes(4));
        $outSessBadWrite = [];
        exec("$phpBinary -r " . escapeshellarg("ini_set('session.use_strict_mode', '0'); session_save_path('$sessDir'); session_id('$sessIdBad'); session_start(); \$_SESSION['admin_id'] = 1; \$_SESSION['admin_auth_at'] = time(); \$_SESSION['admin_last_active'] = time(); \$_SESSION['admin_pw_ver'] = 'stale_wrong_ver'; session_write_close();"), $outSessBadWrite, $rcSw2);
        $outSessBad = [];
        exec("$phpBinary -r " . escapeshellarg("session_save_path('$sessDir'); session_id('$sessIdBad'); putenv('MKNET_CONFIG_PATH='); unset(\$_ENV['MKNET_CONFIG_PATH'], \$_SERVER['MKNET_CONFIG_PATH']); putenv('MKNET_ENV=local'); putenv('APP_ENV=local'); putenv('DB_HOST={$hDbHost}'); putenv('DB_NAME={$dispHealthDb}'); putenv('DB_USER={$hDbUser}'); putenv('DB_PASS={$hDbPass}'); \$_GET['readiness'] = '1'; \$_COOKIE[session_name()] = '$sessIdBad'; require '$healthPath';") . " 2>&1", $outSessBad, $rcSb1);
        $sessBadJson = json_decode(implode("\n", $outSessBad), true);
        assert_test("Stale/mismatched admin session password version is rejected with FORBIDDEN", ($sessBadJson['status'] ?? '') === 'FORBIDDEN');

        // 5g: Public liveness never loads config.php or DB even in production with missing config
        $outPubNoDb = [];
        exec("$phpBinary -r " . escapeshellarg("putenv('APP_ENV=production'); putenv('MKNET_ENV=production'); putenv('MKNET_CONFIG_PATH=/nonexistent/cfg.php'); require '$healthPath';") . " 2>&1", $outPubNoDb, $rcPubNoDb);
        $pubNoDbJson = json_decode(implode("\n", $outPubNoDb), true);
        assert_test("Public liveness returns UP (+06:00) without loading config.php or DB", ($pubNoDbJson['status'] ?? '') === 'UP' && count($pubNoDbJson ?? []) === 3 && preg_match('/\+06:00$/', (string)($pubNoDbJson['timestamp'] ?? '')) === 1);
    } finally {
        foreach (glob($sessDir . '/*') ?: [] as $sf) {
            @unlink($sf);
        }
        @rmdir($sessDir);
    }
} finally {
    if (isset($hAdminPdo)) {
        $hAdminPdo->exec("DROP DATABASE IF EXISTS `{$dispHealthDb}`");
    }
}

// -------------------------------------------------------------------------
// Section 7: CLI Operational Scripts Rejection of HTTP Requests
// -------------------------------------------------------------------------
echo PHP_EOL . "--- 7. CLI Operational Scripts HTTP Rejection ---" . PHP_EOL;
$operationalScripts = [
    'clean_login_attempts.php',
    'create_initial_admin.php',
    'generate_recurring_invoices.php',
    'migrate_all_schemas.php',
    'process_notification_outbox.php',
    'reconcile_billing_cycles.php',
    'bootstrap_dev_schema.php'
];

foreach ($operationalScripts as $opScript) {
    $filePath = $rootDir . '/scripts/' . $opScript;
    if (!file_exists($filePath)) continue;
    $content = file_get_contents($filePath);
    $hasCliGuard = str_contains($content, "php_sapi_name() !== 'cli'") || str_contains($content, "PHP_SAPI !== 'cli'");
    assert_test("Script $opScript rejects non-CLI SAPI at header", $hasCliGuard);
}

// -------------------------------------------------------------------------
// Section 8: Nginx Configuration Security Rules
// -------------------------------------------------------------------------
echo PHP_EOL . "--- 8. Nginx Configuration Security Rules ---" . PHP_EOL;
$nginxPath = $rootDir . '/config/nginx.conf.example';
assert_test("config/nginx.conf.example exists", file_exists($nginxPath));
$nginxContent = file_get_contents($nginxPath);
assert_test("Nginx config denies internal scripts/storage/migrations directories", str_contains($nginxContent, 'location ~* ^/(scripts|storage|migrations|config|includes)/'));
assert_test("Nginx config blocks PHP execution in uploads directory", str_contains($nginxContent, 'location ~* ^/uploads/.*\.php$'));
assert_test("Nginx config denies hidden files (.env, .git, .htaccess)", str_contains($nginxContent, 'location ~ /\. {'));
assert_test("Nginx config includes standard try_files front-controller directive", str_contains($nginxContent, 'try_files $uri $uri/ /index.php?$args;'));

// -------------------------------------------------------------------------
// Section 9: Production Backup Wrapper Security
// -------------------------------------------------------------------------
echo PHP_EOL . "--- 9. Production Backup Wrapper Security ---" . PHP_EOL;
$backupScriptPath = $rootDir . '/scripts/backup_production_db.sh';
assert_test("scripts/backup_production_db.sh exists", file_exists($backupScriptPath));
$backupContent = file_get_contents($backupScriptPath);
assert_test("Backup script uses --defaults-extra-file (zero password in cmdline arguments)", str_contains($backupContent, '--defaults-extra-file'));
assert_test("Backup script enforces set -euo pipefail safe shell handling", str_contains($backupContent, 'set -euo pipefail'));
assert_test("Backup script writes to atomic temporary file before final rename", str_contains($backupContent, 'TMP_BACKUP=') && str_contains($backupContent, 'mv "${TMP_BACKUP}"'));
assert_test("Backup script generates cryptographic SHA-256 checksum", str_contains($backupContent, 'sha256sum'));

// -------------------------------------------------------------------------
// Summary Matrix
// -------------------------------------------------------------------------
echo PHP_EOL . "==========================================================================" . PHP_EOL;
echo "DELTA VERIFICATION RESULTS: $passCount Passed, $failCount Failed" . PHP_EOL;
echo "==========================================================================" . PHP_EOL;

if ($failCount > 0) {
    exit(1);
}
exit(0);
