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
    if (preg_match('/\$default' . 'AdminHash|UPDATE\s+admins\s+SET\s+password\s*=/i', $source)) {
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
$badHost = 'sql301.' . 'infinityfree.com';
$badUser = 'if0_' . '99999999';
$badVar = '$default' . 'AdminHash';
$badSample1 = "\$dbConfigs = [['host' => '{$badHost}', 'user' => '{$badUser}', 'pass' => 'synthetic_secret_123']];";
$badSample2 = "{$badVar} = 'x'; UPDATE admins SET password='x' WHERE username='admin';\nensure_mknet_db_schema(\$pdo);";
$check('Static guard rejects synthetic hardcoded provider DB sample', count($scanSource($badSample1)) >= 3);
$check('Static guard rejects synthetic legacy admin reset & request-time DDL', count($scanSource($badSample2)) >= 2);

// Production fail-closed when DB config is missing (no SQLite or local MySQL fallback)
$phpBin = escapeshellarg(PHP_BINARY);
$outMissing = [];
$rcMissing = 0;
exec("$phpBin -r " . escapeshellarg("unset(\$_ENV['DB_HOST'], \$_ENV['DB_NAME'], \$_ENV['DB_USER'], \$_ENV['DB_PASS'], \$_ENV['MKNET_CONFIG_PATH'], \$_SERVER['DB_HOST'], \$_SERVER['DB_NAME'], \$_SERVER['DB_USER'], \$_SERVER['DB_PASS'], \$_SERVER['MKNET_CONFIG_PATH']); putenv('MKNET_ENV=production'); putenv('APP_ENV=production'); putenv('DB_HOST='); putenv('DB_NAME='); putenv('DB_USER='); putenv('DB_PASS='); putenv('MKNET_CONFIG_PATH='); require '$cfgPath';") . " 2>&1", $outMissing, $rcMissing);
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

// Existing admin password hash is NOT overwritten when config.php loads
$tmpAdmDb = 'mknet_adm_keep_' . bin2hex(random_bytes(3));
$admHashKeep = password_hash('KeepExistingAdminPass!2026', PASSWORD_BCRYPT);
$admPdo = new PDO("mysql:host={$dbHost};charset=utf8mb4", $dbUser, $dbPass, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$admPdo->exec("CREATE DATABASE `{$tmpAdmDb}` CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci");
try {
    $admPdo->exec("USE `{$tmpAdmDb}`");
    $admPdo->exec("CREATE TABLE admins (id INT AUTO_INCREMENT PRIMARY KEY, username VARCHAR(64) NOT NULL, password VARCHAR(255) NOT NULL)");
    $stIns = $admPdo->prepare("INSERT INTO admins (username, password) VALUES ('admin', ?)");
    $stIns->execute([$admHashKeep]);
    $extTmp2 = sys_get_temp_dir() . '/mknet_main_ext_cfg2_' . bin2hex(random_bytes(4)) . '.php';
    file_put_contents($extTmp2, "<?php return " . var_export(['host' => $dbHost, 'db' => $tmpAdmDb, 'user' => $dbUser, 'pass' => $dbPass], true) . ";\n");
    exec("$phpBin -r " . escapeshellarg("putenv('MKNET_ENV=production'); putenv('APP_ENV=production'); putenv('MKNET_CONFIG_PATH=$extTmp2'); require '$cfgPath';") . " 2>&1");
    @unlink($extTmp2);
    $actualHash = (string)$admPdo->query("SELECT password FROM admins WHERE username = 'admin'")->fetchColumn();
    $check('Loading config.php never overwrites existing admin password hashes', hash_equals($admHashKeep, $actualHash));
} finally {
    $admPdo->exec("DROP DATABASE IF EXISTS `{$tmpAdmDb}`");
}

// Web-SAPI refuses ensure_mknet_db_schema() even when MKNET_ALLOW_DEV_SCHEMA_BOOTSTRAP is set
$sock = @stream_socket_server("tcp://127.0.0.1:0", $errno, $errstr);
$webPort = $sock ? (int)explode(':', stream_socket_get_name($sock, false))[1] : 0;
if ($sock) {
    fclose($sock);
}
$webProbeDir = sys_get_temp_dir() . '/mknet_web_ddl_' . bin2hex(random_bytes(4));
@mkdir($webProbeDir, 0700, true);
$webProbeFile = $webProbeDir . '/probe.php';
$webSqlite = $webProbeDir . '/probe.sqlite';
file_put_contents($webProbeFile, "<?php\nputenv('MKNET_ENV=development');\nputenv('APP_ENV=development');\nputenv('DB_ALLOW_SQLITE_FALLBACK=1');\nputenv('MKNET_DEV_SQLITE_PATH=" . addslashes($webSqlite) . "');\ndefine('MKNET_ALLOW_DEV_SCHEMA_BOOTSTRAP', true);\nrequire '" . addslashes($cfgPath) . "';\ntry {\n    ensure_mknet_db_schema(\$pdo);\n    echo 'WEB_DDL_ALLOWED';\n} catch (Throwable \$e) {\n    echo 'WEB_DDL_DENIED';\n}\n");
$webOut = '';
if ($webPort > 0) {
    $desc = [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']];
    $proc = proc_open("$phpBin -S 127.0.0.1:$webPort -t " . escapeshellarg($webProbeDir), $desc, $pipes);
    if (is_resource($proc)) {
        usleep(350000);
        $webOut = (string)@file_get_contents("http://127.0.0.1:$webPort/probe.php");
        proc_terminate($proc);
        foreach ($pipes as $p) {
            if (is_resource($p)) @fclose($p);
        }
        proc_close($proc);
    }
}
@unlink($webProbeFile);
@unlink($webSqlite);
@rmdir($webProbeDir);
$check('Web-SAPI denies ensure_mknet_db_schema() even with dev opt-in', strpos($webOut, 'WEB_DDL_DENIED') !== false, $webOut);

echo "RESULTS: $pass Passed, $fail Failed\n";
exit($fail > 0 ? 1 : 0);
