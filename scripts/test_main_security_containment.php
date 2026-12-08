<?php
declare(strict_types=1);

/**
 * Synthetic Security Regression Suite for Remediated Default Branch (main)
 */

$root = dirname(__DIR__);
$cfgPath = $root . '/config.php';
$pass = 0;
$fail = 0;

$check = static function (string $name, bool $cond, string $detail = '') use (&$pass, &$fail): void {
    if ($cond) {
        echo "  [PASS] $name" . ($detail !== '' ? " ($detail)" : '') . "\n";
        $pass++;
    } else {
        echo "  [FAIL] $name" . ($detail !== '' ? " ($detail)" : '') . "\n";
        $fail++;
    }
};

$scanSource = static function (string $source): array {
    $violations = [];
    if (preg_match('/sql\d+\.infinityfree\.com/i', $source)) {
        $violations[] = 'provider_host';
    }
    if (preg_match('/\bif0_\d+\b/i', $source)) {
        $violations[] = 'provider_user';
    }
    if (preg_match('/[\'"]pass[\'"]\s*=>\s*[\'"][^\'"]+[\'"]/', $source)) {
        $violations[] = 'nonempty_db_pass_array';
    }
    if (preg_match('/\$defaultAdminHash|UPDATE\s+admins\s+SET\s+password\s*=/i', $source)) {
        $violations[] = 'legacy_admin_password_reset';
    }
    if (preg_match('/^\s*ensure_mknet_db_schema\s*\(\s*\$pdo\s*\)\s*;/m', $source)) {
        $violations[] = 'unconditional_request_time_ddl';
    }
    return $violations;
};

echo "=== Main Branch P0 Security Containment Regression Suite ===\n";

$cfgSrc = (string)file_get_contents($cfgPath);
$check('config.php passes static credential & DDL guard', $scanSource($cfgSrc) === []);

// Synthetic negative cases (must be rejected by static guard)
$badSample1 = "\$dbConfigs = [['host' => 'sql301.infinityfree.com', 'user' => 'if0_99999999', 'pass' => 'synthetic_secret_123']];";
$badSample2 = "\$defaultAdminHash = 'x'; UPDATE admins SET password='x' WHERE username='admin';\nensure_mknet_db_schema(\$pdo);";
$check('Static guard rejects synthetic hardcoded provider DB sample', count($scanSource($badSample1)) >= 3);
$check('Static guard rejects synthetic legacy admin reset & request-time DDL', count($scanSource($badSample2)) >= 2);

// Production fail-closed when DB config is missing (no SQLite or local MySQL fallback)
$phpBin = escapeshellarg(PHP_BINARY);
$outMissing = [];
$rcMissing = 0;
exec("$phpBin -r " . escapeshellarg("putenv('MKNET_ENV=production'); putenv('APP_ENV=production'); putenv('DB_HOST='); putenv('DB_NAME='); putenv('DB_USER='); putenv('MKNET_CONFIG_PATH='); require '$cfgPath';") . " 2>&1", $outMissing, $rcMissing);
$txtMissing = implode("\n", $outMissing);
$check('Production fails closed when DB env/config missing', stripos($txtMissing, 'temporarily unavailable') !== false);

// Production refuses external config inside DocumentRoot
$tmpInside = $root . '/_tmp_docroot_cfg.php';
file_put_contents($tmpInside, "<?php return ['host'=>'127.0.0.1','db'=>'mknet','user'=>'root','pass'=>''];\n");
$outDocRoot = [];
exec("$phpBin -r " . escapeshellarg("putenv('MKNET_ENV=production'); putenv('APP_ENV=production'); putenv('MKNET_CONFIG_PATH=$tmpInside'); require '$cfgPath';") . " 2>&1", $outDocRoot);
@unlink($tmpInside);
$check('Production refuses DB config inside DocumentRoot', stripos(implode("\n", $outDocRoot), 'temporarily unavailable') !== false);

// Conflicting MKNET_ENV vs APP_ENV fails closed
$outConflict = [];
exec("$phpBin -r " . escapeshellarg("putenv('MKNET_ENV=local'); putenv('APP_ENV=production'); require '$cfgPath';") . " 2>&1", $outConflict);
$check('Conflicting MKNET_ENV vs APP_ENV fails closed', stripos(implode("\n", $outConflict), 'temporarily unavailable') !== false);

// Disposable external DB config outside DocumentRoot succeeds cleanly + ensure_mknet_db_schema refuses unguarded call
$dbHost = (string)(getenv('DB_HOST') ?: '127.0.0.1');
$dbName = (string)(getenv('DB_NAME') ?: 'mknet');
$dbUser = (string)(getenv('DB_USER') ?: 'root');
$dbPass = getenv('DB_PASS') !== false ? (string)getenv('DB_PASS') : '';
$extTmp = sys_get_temp_dir() . '/mknet_main_ext_cfg_' . bin2hex(random_bytes(4)) . '.php';
file_put_contents($extTmp, "<?php return " . var_export(['host' => $dbHost, 'db' => $dbName, 'user' => $dbUser, 'pass' => $dbPass], true) . ";\n");
$outExt = [];
$rcExt = 0;
exec("$phpBin -r " . escapeshellarg("putenv('MKNET_ENV=production'); putenv('APP_ENV=production'); putenv('MKNET_CONFIG_PATH=$extTmp'); require '$cfgPath'; echo (\$pdo instanceof PDO ? 'PDO_OK' : 'NO_PDO') . '|'; try { ensure_mknet_db_schema(\$pdo); echo 'DDL_ALLOWED'; } catch (RuntimeException \$e) { echo 'DDL_DENIED'; }") . " 2>&1", $outExt, $rcExt);
@unlink($extTmp);
$txtExt = implode("\n", $outExt);
$check('Production connects via external config outside DocumentRoot and denies ensure_mknet_db_schema()', strpos($txtExt, 'PDO_OK|DDL_DENIED') !== false, $txtExt);

echo "RESULTS: $pass Passed, $fail Failed\n";
exit($fail > 0 ? 1 : 0);
