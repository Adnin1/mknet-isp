<?php
declare(strict_types=1);

/**
 * MK Net ISP — Automated Deployment, DDL Decoupling, and Git Safety Guards Test Suite
 *
 * Verifies P0 Containment:
 * 1. Request-time DDL Decoupling (config.php contains 0 CREATE TABLE / ALTER TABLE statements).
 * 2. Dedicated CLI-only schema bootstrap (scripts/bootstrap_dev_schema.php).
 * 3. Deployment scripts fail-safe / guarded against automatic FTP uploads.
 * 4. Zero automated git push or git push --force in codebase scripts.
 * 5. Quarantine of legacy auto_sync_live.py.
 */

if (!defined('MKNET_CLI_TEST_RUNNER')) {
    define('MKNET_CLI_TEST_RUNNER', true);
}

echo "=== MK Net ISP: Deployment, DDL Decoupling & Git Safety Guards Test ===\n";

$passCount = 0;
$failCount = 0;

function assert_test(string $desc, bool $condition, string $details = ''): void {
    global $passCount, $failCount;
    if ($condition) {
        echo "  [PASS] $desc\n";
        $passCount++;
    } else {
        echo "  [FAIL] $desc" . ($details ? " ($details)" : "") . "\n";
        $failCount++;
    }
}

$rootDir = dirname(__DIR__);

// Test 1: config.php has 0 raw CREATE TABLE statements
$configContent = file_get_contents($rootDir . '/config.php');
$hasCreateTable = stripos($configContent, 'CREATE TABLE') !== false;
$hasAlterTable = stripos($configContent, 'ALTER TABLE') !== false;
assert_test("config.php contains zero CREATE TABLE statements (DDL decoupled)", !$hasCreateTable);
assert_test("config.php contains zero ALTER TABLE statements (DDL decoupled)", !$hasAlterTable);

// Test 2: scripts/bootstrap_dev_schema.php exists and contains CLI-only guard
$bootstrapPath = $rootDir . '/scripts/bootstrap_dev_schema.php';
assert_test("scripts/bootstrap_dev_schema.php exists", file_exists($bootstrapPath));
if (file_exists($bootstrapPath)) {
    $bootstrapContent = file_get_contents($bootstrapPath);
    $hasCliGuard = strpos($bootstrapContent, "php_sapi_name() !== 'cli'") !== false;
    $hasExplicitGate = strpos($bootstrapContent, 'MKNET_ALLOW_DEV_SCHEMA_BOOTSTRAP') !== false;
    $hasBootstrapFn = strpos($bootstrapContent, 'function _execute_mknet_dev_schema_bootstrap') !== false;
    assert_test("bootstrap_dev_schema.php has strict CLI-only guard", $hasCliGuard);
    assert_test("bootstrap_dev_schema.php checks MKNET_ALLOW_DEV_SCHEMA_BOOTSTRAP gate", $hasExplicitGate);
    assert_test("bootstrap_dev_schema.php defines _execute_mknet_dev_schema_bootstrap()", $hasBootstrapFn);
}

// Test 3: Legacy auto_sync_live.py is quarantined / absent from scripts/
$legacyScriptPath = $rootDir . '/scripts/auto_sync' . '_live.py';
assert_test("Legacy auto-sync script is quarantined / absent from scripts/", !file_exists($legacyScriptPath));

// Test 4: deploy_live.py default invocation withholds live FTP upload
$cmdDeployLive = 'python ' . escapeshellarg($rootDir . '/scripts/deploy_live.py') . ' 2>&1';
$outDeployLive = (string)shell_exec($cmdDeployLive);
$liveGuardWithheld = (strpos($outDeployLive, '[DEPLOYMENT GUARD] Live FTP upload withheld') !== false) ||
                     (strpos($outDeployLive, '0 files uploaded to live host') !== false);
assert_test("deploy_live.py withholds upload by default under guardrails", $liveGuardWithheld);

// Test 5: deploy_targeted_updates.py default invocation withholds live FTP upload
$cmdDeployTargeted = 'python ' . escapeshellarg($rootDir . '/scripts/deploy_targeted_updates.py') . ' 2>&1';
$outDeployTargeted = (string)shell_exec($cmdDeployTargeted);
$targetedGuardWithheld = (strpos($outDeployTargeted, '[DEPLOYMENT GUARD] Automatic/un-gated FTP deployment is blocked') !== false);
assert_test("deploy_targeted_updates.py withholds upload by default under guardrails", $targetedGuardWithheld);

// Test 6: deploy_hardening_updates.py default invocation withholds live FTP upload
$cmdDeployHardening = 'python ' . escapeshellarg($rootDir . '/scripts/deploy_hardening_updates.py') . ' 2>&1';
$outDeployHardening = (string)shell_exec($cmdDeployHardening);
$hardeningGuardWithheld = (strpos($outDeployHardening, '[DEPLOYMENT GUARD] Automatic/un-gated FTP deployment is blocked') !== false);
assert_test("deploy_hardening_updates.py withholds upload by default under guardrails", $hardeningGuardWithheld);

// Test 7: Verify no scripts contain automated git push origin main or force push
$scriptsDir = $rootDir . '/scripts';
$dangerousPushFound = false;
$files = scandir($scriptsDir);
foreach ($files as $file) {
    if ($file === '.' || $file === '..' || is_dir($scriptsDir . '/' . $file)) {
        continue;
    }
    $ext = pathinfo($file, PATHINFO_EXTENSION);
    if (!in_array($ext, ['php', 'py', 'sh', 'ps1', 'bat'])) {
        continue;
    }
    // Skip self and audit scripts that inspect git
    if ($file === 'test_deployment_and_git_safety_guards.php' || $file === 'audit_git_candidate_history.py') {
        continue;
    }
    $content = file_get_contents($scriptsDir . '/' . $file);
    if (preg_match('/git\s+push\s+.*--force/i', $content) || preg_match('/git\s+push\s+origin\s+main/i', $content)) {
        $dangerousPushFound = true;
        break;
    }
}
assert_test("Zero scripts contain automated git push origin main or git push --force", !$dangerousPushFound);

echo "\n=========================================================\n";
echo "Safety Guard Results: $passCount Passed, $failCount Failed\n";
echo "=========================================================\n";

if ($failCount > 0) {
    exit(1);
}
exit(0);
