<?php
declare(strict_types=1);

// Ensure deterministic Asia/Dhaka (+06:00) timezone parity across application & database
date_default_timezone_set('Asia/Dhaka');

// Suppress PHP warnings and notices on screen
ini_set('display_errors', '0');
error_reporting(E_ALL & ~E_NOTICE & ~E_WARNING & ~E_DEPRECATED);

if (!function_exists('mknet_env')) {
    function mknet_env(string $key, ?string $default = null): ?string {
        $v = getenv($key);
        if ($v !== false && $v !== '') return (string)$v;
        if (array_key_exists($key, $_ENV) && $_ENV[$key] !== '') return (string)$_ENV[$key];
        if (array_key_exists($key, $_SERVER) && is_string($_SERVER[$key]) && $_SERVER[$key] !== '') return (string)$_SERVER[$key];
        if (array_key_exists('REDIRECT_' . $key, $_SERVER) && is_string($_SERVER['REDIRECT_' . $key]) && $_SERVER['REDIRECT_' . $key] !== '') return (string)$_SERVER['REDIRECT_' . $key];
        return $default;
    }
}

// Explicit environment detection: normalize APP_ENV & MKNET_ENV; detect and fail safely on conflicting values
$rawAppEnv = mknet_env('APP_ENV');
$rawMknetEnv = mknet_env('MKNET_ENV');

if ($rawAppEnv !== null && $rawMknetEnv !== null && strtolower(trim($rawAppEnv)) !== strtolower(trim($rawMknetEnv))) {
    $norm1 = in_array(strtolower(trim($rawAppEnv)), ['local', 'development', 'dev', 'test', 'testing'], true) ? 'dev' : 'prod';
    $norm2 = in_array(strtolower(trim($rawMknetEnv)), ['local', 'development', 'dev', 'test', 'testing'], true) ? 'dev' : 'prod';
    if ($norm1 !== $norm2) {
        http_response_code(500);
        fwrite(STDERR, "Security Error: Conflicting environment variables detected (APP_ENV={$rawAppEnv} vs MKNET_ENV={$rawMknetEnv}). System halted.\n");
        exit(1);
    }
}

$chosenRaw = strtolower(trim((string)($rawAppEnv ?? $rawMknetEnv ?? '')));
$isExplicitLocalDev = in_array($chosenRaw, ['local', 'development', 'dev', 'test', 'testing'], true);
if (in_array($chosenRaw, ['local', 'development', 'dev'], true)) {
    $appEnv = 'local';
} elseif (in_array($chosenRaw, ['test', 'testing'], true)) {
    $appEnv = 'testing';
} else {
    // Unset or unrecognized MKNET_ENV/APP_ENV fails closed (treats as non-local / production).
    $appEnv = 'production';
}
if (!defined('APP_ENV')) define('APP_ENV', $appEnv);
if (!defined('MKNET_ENV')) define('MKNET_ENV', $appEnv);
$isProductionEnv = !$isExplicitLocalDev;

$rawDebug = strtolower((string)mknet_env('APP_DEBUG', 'false'));
$isDebug = ($rawDebug === 'true' || $rawDebug === '1') && !$isProductionEnv;
if (!defined('APP_DEBUG')) define('APP_DEBUG', $isDebug);
define('FEATURE_RECURRING_BILLING', false); // Recurring billing automation deferred until scheduled maintenance & external cron commissioning

if (!function_exists('mknet_is_local_simulation_allowed')) {
    function mknet_is_local_simulation_allowed(): bool {
        // 1. APP_DEBUG must be explicitly enabled
        if (!defined('APP_DEBUG') || !APP_DEBUG) {
            return false;
        }

        // 2. Fail-closed: APP_ENV must be defined and strictly in the local/test allowlist
        if (!defined('APP_ENV')) {
            return false;
        }
        $allowedEnvs = ['local', 'development', 'dev', 'test', 'testing'];
        $currentAppEnv = strtolower((string)APP_ENV);
        if (!in_array($currentAppEnv, $allowedEnvs, true)) {
            return false;
        }

        // 3. Environment variable (MKNET_ENV / APP_ENV) must also be explicitly local/test
        $explicitEnv = strtolower((string)(mknet_env('MKNET_ENV') ?: mknet_env('APP_ENV', '')));
        if ($explicitEnv === '' || !in_array($explicitEnv, $allowedEnvs, true)) {
            return false;
        }

        // 4. In CLI mode: require explicitly allowed local/test environment (test runner flag can NEVER bypass a non-local env)
        if (php_sapi_name() === 'cli') {
            return in_array($explicitEnv, ['local', 'development', 'dev', 'test', 'testing'], true);
        }

        // 5. In Web mode: request MUST originate from loopback address
        $remoteIp = (string)($_SERVER['REMOTE_ADDR'] ?? '');
        if (!in_array($remoteIp, ['127.0.0.1', '::1'], true)) {
            return false;
        }

        return true;
    }
}

// ---------------------------------------------------------------------
// Session hardening. Must run BEFORE any session_start() call, so this
// has to stay at the very top of config.php since every page requires
// this file first.
// ---------------------------------------------------------------------
if (session_status() === PHP_SESSION_NONE) {
    $trustedProxyHttps = (getenv('MKNET_TRUSTED_PROXY_HTTPS') === '1')
        && strtolower((string)($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '')) === 'https';
    $isHttpsRequest = (!empty($_SERVER['HTTPS']) && strtolower((string)$_SERVER['HTTPS']) !== 'off')
        || ((string)($_SERVER['SERVER_PORT'] ?? '') === '443')
        || $trustedProxyHttps;

    ini_set('session.use_strict_mode', '1');
    ini_set('session.use_only_cookies', '1');
    ini_set('session.cookie_httponly', '1');
    ini_set('session.cookie_samesite', 'Lax');
    if ($isProductionEnv || $isHttpsRequest) {
        ini_set('session.cookie_secure', '1');
    }
}

// ---------------------------------------------------------------------
// Enterprise Security Headers (Zero Trust Architecture)
// ---------------------------------------------------------------------
if (!headers_sent()) {
    header('X-Content-Type-Options: nosniff');
    header('X-Frame-Options: SAMEORIGIN');
    header('X-XSS-Protection: 1; mode=block');
    header('Referrer-Policy: strict-origin-when-cross-origin');
    header('Permissions-Policy: camera=(), microphone=(self), geolocation=()');
    if (isset($_SERVER['HTTPS']) && ($_SERVER['HTTPS'] === 'on' || $_SERVER['HTTPS'] === '1')) {
        header('Strict-Transport-Security: max-age=31536000; includeSubDomains; preload');
    }
}

if (!function_exists('mknet_sanitize_log_data')) {
  function mknet_sanitize_log_data($data) {
    if (is_array($data)) {
      $clean = [];
      foreach ($data as $k => $v) {
        $cleanK = preg_replace('/[\r\n\x00-\x1F\x7F]+/', '', (string)$k);
        $lowerKey = strtolower($cleanK);
        if (preg_match('/(pass|pwd|secret|token|auth|cookie|card|cvv|pin|api_key|credential|bearer|nid|national_id|ssn|account_num|session_id)/i', $lowerKey)) {
          $clean[$cleanK] = '[REDACTED]';
        } else {
          $clean[$cleanK] = mknet_sanitize_log_data($v);
        }
      }
      return $clean;
    } elseif (is_string($data)) {
      $str = preg_replace('/[\r\n\x00-\x1F\x7F]+/', ' ', $data);
      $str = preg_replace('/(Bearer\s+)[A-Za-z0-9_\-\.]{15,}/i', '$1[REDACTED]', $str);
      $str = preg_replace('/(password|token|secret|api_key|credential|auth)=[^&\s]+/i', '$1=[REDACTED]', $str);
      if (strlen($str) > 500) {
        $str = substr($str, 0, 497) . '...';
      }
      return $str;
    }
    return $data;
  }
}

/**
 * Shared structured logger. Writes one line per entry to
 * storage/logs/{channel}.log and auto-rotates a file once it exceeds
 * ~2MB (renames it to {channel}.log.1, keeping just one backup).
 * Automatically redacts sensitive fields (passwords, tokens, credentials).
 */
if (!function_exists('app_log')) {
  function app_log(string $channel, string $message, array $context = []): void {
    $dir = __DIR__ . '/storage/logs';
    if (!is_dir($dir)) @mkdir($dir, 0777, true);
    $file = $dir . '/' . preg_replace('/[^a-zA-Z0-9_\-]/', '', $channel) . '.log';

    if (is_file($file) && filesize($file) > 2 * 1024 * 1024) {
      @rename($file, $file . '.1');
    }

    $safeMsg = preg_replace('/[\r\n\x00-\x1F\x7F]+/', ' ', $message);
    $safeMsg = mknet_sanitize_log_data($safeMsg);
    $cleanContext = !empty($context) ? mknet_sanitize_log_data($context) : [];
    $line = '[' . date('Y-m-d H:i:s') . '] ' . $safeMsg;
    if (!empty($cleanContext)) {
      $line .= ' ' . json_encode($cleanContext, JSON_UNESCAPED_SLASHES);
    }
    @file_put_contents($file, $line . PHP_EOL, FILE_APPEND | LOCK_EX);
  }
}

// ---------------------------------------------------------------------
// Web Application Firewall (WAF) & Real-time Threat Defense
// Logs only safe bounded metadata; raw payloads are strictly excluded.
// ---------------------------------------------------------------------
if (!function_exists('waf_inspect_request')) {
    function waf_inspect_request(): void {
        $rules = [
            'SQLI_UNION_SELECT'      => ['cat' => 'SQLi', 'pattern' => '/union\s+select/i'],
            'SQLI_INFO_SCHEMA'       => ['cat' => 'SQLi', 'pattern' => '/select\s+.*\s+from\s+information_schema/i'],
            'SQLI_INSERT_VALUES'     => ['cat' => 'SQLi', 'pattern' => '/insert\s+into\s+.*values/i'],
            'SQLI_DELETE_ADMINS'     => ['cat' => 'SQLi', 'pattern' => '/delete\s+from\s+admins/i'],
            'SQLI_DROP_TABLE'        => ['cat' => 'SQLi', 'pattern' => '/drop\s+table/i'],
            'SQLI_BENCHMARK'         => ['cat' => 'SQLi', 'pattern' => '/benchmark\s*\(/i'],
            'SQLI_SLEEP'             => ['cat' => 'SQLi', 'pattern' => '/sleep\s*\(\s*[0-9]+\s*\)/i'],
            'XSS_SCRIPT_TAG'         => ['cat' => 'XSS',  'pattern' => '/<script\b[^>]*>(.*?)<\/script>/i'],
            'XSS_JS_PSEUDO'          => ['cat' => 'XSS',  'pattern' => '/javascript\s*:/i'],
            'RCE_BASE64_DECODE'      => ['cat' => 'RCE',  'pattern' => '/base64_decode\s*\(/i'],
            'PATH_TRAVERSAL'         => ['cat' => 'Path', 'pattern' => '/\.\.\/\.\.\//i'],
        ];

        $inspect = function($data, string $source) use (&$inspect, $rules) {
            foreach ($data as $k => $v) {
                if (is_array($v)) {
                    $inspect($v, $source);
                } elseif (is_string($v)) {
                    foreach ($rules as $ruleId => $ruleDef) {
                        if (preg_match($ruleDef['pattern'], $v)) {
                            $corrId = 'WAF-' . bin2hex(random_bytes(6));
                            $method = preg_replace('/[^A-Z]/', '', $_SERVER['REQUEST_METHOD'] ?? 'GET');
                            $route = substr(parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/', 0, 80);
                            $ip = $_SERVER['REMOTE_ADDR'] ?? 'unknown';

                            // Safe bounded metadata: ruleId, category, param, source, length. Zero raw payload.
                            app_log('security', "WAF Threat Blocked [$ruleId]", [
                                'correlation_id' => $corrId,
                                'rule_id' => $ruleId,
                                'category' => $ruleDef['cat'],
                                'source' => $source,
                                'param' => substr(preg_replace('/[^a-zA-Z0-9_\-\.]/', '', (string)$k), 0, 32),
                                'method' => $method,
                                'route' => $route,
                                'payload_len' => strlen($v),
                                'ip' => $ip
                            ]);
                            http_response_code(403);
                            die('<div style="font-family:system-ui,sans-serif; text-align:center; padding:60px 20px; background:#0f172a; color:#ef4444;">
                                <h1 style="font-size:2rem; margin-bottom:10px;">Threat Blocked</h1>
                                <p style="color:#f8fafc; font-size:1.1rem;">Malicious payload pattern detected and blocked by MK Net Threat Defense System.</p>
                                <p style="color:#64748b; font-size:0.85rem;">Incident Ref: ' . htmlspecialchars($corrId) . ' | IP: ' . htmlspecialchars($ip) . '</p>
                            </div>');
                        }
                    }
                }
            }
        };
        $inspect($_GET, 'GET');
        $inspect($_POST, 'POST');
        $inspect($_COOKIE, 'COOKIE');
    }
}
waf_inspect_request();

// ---------------------------------------------------------------------
// Rate Limiting & Brute-Force Defense
// ---------------------------------------------------------------------
if (!function_exists('check_rate_limit')) {
    function check_rate_limit(string $action = 'login', int $maxAttempts = 5, int $decaySeconds = 600): bool {
        if (session_status() === PHP_SESSION_NONE) session_start();
        $ip = $_SERVER['REMOTE_ADDR'] ?? '127.0.0.1';
        $key = 'rate_' . $action . '_' . md5($ip);
        $data = $_SESSION[$key] ?? ['attempts' => 0, 'first_attempt' => time()];
        if (time() - $data['first_attempt'] > $decaySeconds) {
            $data = ['attempts' => 0, 'first_attempt' => time()];
        }
        return $data['attempts'] < $maxAttempts;
    }

    function increment_rate_limit(string $action = 'login'): void {
        if (session_status() === PHP_SESSION_NONE) session_start();
        $ip = $_SERVER['REMOTE_ADDR'] ?? '127.0.0.1';
        $key = 'rate_' . $action . '_' . md5($ip);
        $data = $_SESSION[$key] ?? ['attempts' => 0, 'first_attempt' => time()];
        $data['attempts']++;
        $_SESSION[$key] = $data;
    }

    function reset_rate_limit(string $action = 'login'): void {
        if (session_status() === PHP_SESSION_NONE) session_start();
        $ip = $_SERVER['REMOTE_ADDR'] ?? '127.0.0.1';
        $key = 'rate_' . $action . '_' . md5($ip);
        unset($_SESSION[$key]);
    }
}

// ---------------------------------------------------------------------
// Unicode NFC Normalization Helper (NIST SP 800-63B-4 Guidance)
// Normalizes Unicode strings to Canonical Composition (NFC) when ext-intl
// Normalizer is present; safely preserves UTF-8 as-is when unavailable.
// ---------------------------------------------------------------------
if (!function_exists('mknet_normalize_unicode')) {
    function mknet_normalize_unicode(string $str): string {
        if (class_exists('Normalizer')) {
            $norm = Normalizer::normalize($str, Normalizer::FORM_C);
            if ($norm !== false) {
                return $norm;
            }
        }
        require_once __DIR__ . '/includes/lib/UnicodeNfc.php';
        return UnicodeNfc::normalize($str);
    }
}

// ---------------------------------------------------------------------
// NIST SP 800-63B-4 Password Policy Validator (Single-Factor Standard)
// Supports optional context-specific checks (e.g. username, email, phone).
// ---------------------------------------------------------------------
if (!function_exists('validate_password_strength')) {
    function validate_password_strength(string $pass, array $context = []): array {
        $errors = [];
        if (!mb_check_encoding($pass, 'UTF-8')) {
            $errors[] = "Password contains invalid character encoding. Only valid UTF-8 is permitted.";
            return $errors;
        }
        $normPass = mknet_normalize_unicode($pass);
        $commonPasswords = [
            'password', '12345678', '123456789', '1234567890', 'qwertyuiop',
            'mk'.'net123', 'admin123', 'password123', 'welcome123', 'administrator',
            'letmein123', 'changeme123', 'iloveyou123', 'mknetadmin2026',
            'password1234567', '123456789012345', 'passwordpassword',
            'mknetbroadband2026', 'internet123456', 'bangladesh12345',
            'adminpassword123', 'superadmin2026', 'ispbilling12345'
        ];
        $len = mb_strlen($normPass, 'UTF-8');
        if ($len < 15) {
            $errors[] = "Password must be at least 15 characters long (NIST SP 800-63B-4 single-factor requirement).";
        } elseif ($len > 128) {
            $errors[] = "Password cannot exceed 128 characters.";
        } else {
            $lowerNorm = strtolower(trim($normPass));
            if (in_array($lowerNorm, $commonPasswords, true)) {
                $errors[] = "This password is too common or easily guessable. Please choose a more secure passphrase.";
            }
            foreach ($context as $ctxVal) {
                if (is_string($ctxVal) && mb_strlen($ctxVal, 'UTF-8') >= 3) {
                    if (str_contains($lowerNorm, strtolower(trim($ctxVal)))) {
                        $errors[] = "Password cannot contain personal or account identifier information.";
                        break;
                    }
                }
            }
        }
        return $errors;
    }
}

// ---------------------------------------------------------------------
// OWASP & NIST SP 800-63B-4 Hardened Password Hashing Engine
// Standardizes on Argon2id (OWASP recommended) to eliminate Bcrypt 72-byte truncation.
// Supports full length up to 128 characters and multi-byte UTF-8 without silent truncation.
// Automatically normalizes to Unicode NFC before generating the hash.
// ---------------------------------------------------------------------
if (!function_exists('mknet_password_hash')) {
    function mknet_password_hash(string $password): string {
        $normPassword = mknet_normalize_unicode($password);
        if (defined('PASSWORD_ARGON2ID') && in_array('argon2id', password_algos(), true)) {
            return password_hash($normPassword, PASSWORD_ARGON2ID, [
                'memory_cost' => 65536,
                'time_cost' => 4,
                'threads' => 1
            ]);
        }
        return password_hash($normPassword, PASSWORD_DEFAULT);
    }
}

if (!function_exists('mknet_password_needs_rehash')) {
    function mknet_password_needs_rehash(string $hash): bool {
        if (defined('PASSWORD_ARGON2ID') && in_array('argon2id', password_algos(), true)) {
            return password_needs_rehash($hash, PASSWORD_ARGON2ID, [
                'memory_cost' => 65536,
                'time_cost' => 4,
                'threads' => 1
            ]);
        }
        return password_needs_rehash($hash, PASSWORD_DEFAULT);
    }
}

if (!function_exists('mknet_safe_rehash_login')) {
    /**
     * Safely performs transparent login-time password rehash to Argon2id.
     *
     * Safety invariants:
     * 1. Checks mknet_password_needs_rehash($storedHash).
     * 2. Crucial Bcrypt edge case: If the stored hash is legacy bcrypt ($2y$, $2a$, $2b$, or PASSWORD_BCRYPT),
     *    bcrypt ONLY verified the first 72 bytes. If strlen($password) > 72, the suffix was NEVER verified.
     *    In this case, we DO NOT automatically rehash to Argon2id, because rehashing would freeze an unverified suffix!
     *    Instead, we leave the hash as-is until the user updates or resets their password via a verified reset flow.
     * 3. Atomic conditional update: Enforces WHERE id = :id AND primary_col = :storedHash to prevent
     *    overwriting a concurrent password reset.
     */
    function mknet_safe_rehash_login(PDO $pdo, string $table, string $idCol, $idVal, string $password, string $storedHash, array $hashColumns = ['password']): bool {
        if (!function_exists('mknet_password_needs_rehash') || !mknet_password_needs_rehash($storedHash)) {
            return false;
        }

        // Check if stored hash is legacy bcrypt
        $info = password_get_info($storedHash);
        $isBcrypt = ($info['algo'] === PASSWORD_BCRYPT || preg_match('/^\$2[ayb]\$/', $storedHash));

        // P0: Legacy Bcrypt credentials with strlen > 72 bytes cannot be auto-rehashed
        // because Bcrypt silently truncated input at 72 bytes. Suffix was never verified.
        // For passwords <= 72 bytes, Bcrypt verified the full password, so rehash is safe.
        if ($isBcrypt && strlen($password) > 72) {
            return false;
        }

        $newHash = mknet_password_hash($password);
        if (empty($newHash)) {
            return false;
        }

        // Build atomic conditional update
        $setClauses = [];
        $params = [];
        foreach ($hashColumns as $col) {
            $setClauses[] = "`$col` = ?";
            $params[] = $newHash;
        }
        $params[] = $idVal;
        $params[] = $storedHash;

        $firstCol = $hashColumns[0];
        $sql = "UPDATE `$table` SET " . implode(', ', $setClauses) . " WHERE `$idCol` = ? AND `$firstCol` = ?";
        try {
            $stmt = $pdo->prepare($sql);
            return $stmt->execute($params);
        } catch (Exception $e) {
            return false;
        }
    }
}

if (!function_exists('mknet_verify_and_rehash_login')) {
    /**
     * Verifies a login attempt with full cryptographic boundary checks and concurrency protection.
     *
     * Invariants:
     * 1. If stored hash is empty or password_verify() fails, returns INVALID_PASSWORD.
     * 2. P0 Legacy Bcrypt Boundary: If stored hash is legacy bcrypt ($2y$, $2a$, $2b$, or PASSWORD_BCRYPT)
     *    AND raw strlen($password) > 72:
     *    Bcrypt ONLY verified the first 72 bytes. Suffix bytes > 72 were NEVER checked by bcrypt.
     *    Therefore, we MUST NOT issue an authenticated session, as this would allow suffix bypass.
     *    Returns LEGACY_TRUNCATION_HOLD requiring the user to reset password to complete security upgrade.
     * 3. Transparent Rehash: If hash needs rehash and strlen($password) <= 72 (full password verified by bcrypt),
     *    performs optimistic atomic update WHERE id = ? AND primary_col = :storedHash.
     * 4. Concurrency Race Check: If optimistic update affects 0 rows, reloads the fresh hash from the database.
     *    If password verifies against the fresh hash (e.g. concurrent login already rehashed), returns SUCCESS.
     *    If password FAILS against the fresh hash (e.g. concurrent password reset changed the credential),
     *    STRICTLY DENIES session creation and returns CONCURRENT_RESET_DETECTED.
     */
    function mknet_verify_and_rehash_login(PDO $pdo, string $table, string $idCol, $idVal, string $password, string $storedHash, array $hashColumns = ['password']): array {
        $verified = (!empty($storedHash) && password_verify($password, $storedHash));
        if (!$verified && !empty($storedHash)) {
            $normPassword = mknet_normalize_unicode($password);
            if ($normPassword !== $password && password_verify($normPassword, $storedHash)) {
                $verified = true;
                $password = $normPassword;
            }
        }
        if (!$verified) {
            return ['status' => 'INVALID_PASSWORD', 'error' => 'Invalid username or password.'];
        }

        $info = password_get_info($storedHash);
        $isBcrypt = ($info['algo'] === PASSWORD_BCRYPT || preg_match('/^\$2[ayb]\$/', $storedHash));

        // P0: Legacy Bcrypt Truncation & Prefix Hijack Guard
        // Bcrypt has an inherent 72-byte truncation boundary. If raw strlen($password) > 72 bytes,
        // bcrypt only verified the first 72 bytes! The suffix was NEVER checked by bcrypt.
        // Therefore, we MUST NOT issue a normal session or auto-rehash, as this could lock in an unverified suffix.
        if ($isBcrypt && strlen($password) > 72) {
            return [
                'status' => 'LEGACY_TRUNCATION_HOLD',
                'error' => 'Your password exceeds the legacy system length. For security, please reset your password via email or SMS verification.'
            ];
        }

        // Check if rehash is needed
        if (!function_exists('mknet_password_needs_rehash') || !mknet_password_needs_rehash($storedHash)) {
            return ['status' => 'SUCCESS', 'rehashed' => false];
        }

        $newHash = mknet_password_hash($password);
        if (empty($newHash)) {
            return ['status' => 'SUCCESS', 'rehashed' => false];
        }

        // Build atomic conditional update
        $setClauses = [];
        $params = [];
        foreach ($hashColumns as $col) {
            $setClauses[] = "`$col` = ?";
            $params[] = $newHash;
        }
        $params[] = $idVal;
        $params[] = $storedHash;

        $firstCol = $hashColumns[0];
        $sql = "UPDATE `$table` SET " . implode(', ', $setClauses) . " WHERE `$idCol` = ? AND `$firstCol` = ?";

        try {
            $stmt = $pdo->prepare($sql);
            $stmt->execute($params);
            $rowsAffected = $stmt->rowCount();

            if ($rowsAffected > 0) {
                return ['status' => 'SUCCESS', 'rehashed' => true];
            }

            // RACE CONDITION RESOLUTION:
            // Conditional update matched 0 rows. A concurrent request updated this user's row.
            // Reload fresh hash from database:
            $freshStmt = $pdo->prepare("SELECT `$firstCol` FROM `$table` WHERE `$idCol` = ?");
            $freshStmt->execute([$idVal]);
            $freshHash = (string)$freshStmt->fetchColumn();

            if (!empty($freshHash) && password_verify($password, $freshHash)) {
                // Another concurrent login already rehashed to Argon2id with the same password!
                return ['status' => 'SUCCESS', 'rehashed' => true];
            }

            // Fresh hash did NOT verify! A concurrent password reset took place during login!
            return [
                'status' => 'CONCURRENT_RESET_DETECTED',
                'error' => 'Your password was changed concurrently. Please log in with your new password.'
            ];
        } catch (Exception $e) {
            // Fallback safe: if DB error occurs during rehash, do not lock out user if original verification passed
            return ['status' => 'SUCCESS', 'rehashed' => false];
        }
    }
}

$host = '127.0.0.1';
$db   = 'mknet';
$user = 'root';
$pass = '';
$charset = 'utf8mb4';

// ---------------------------------------------------------------------
// Helper functions (এখানেই একবার থাকবে — অন্য কোনো ফাইলে e()/h() আবার
// declare করবে না, করলে "Cannot redeclare" fatal error হবে)
// ---------------------------------------------------------------------
if (!function_exists('h')) {
  function h($s){ return htmlspecialchars((string)($s ?? ''), ENT_QUOTES, 'UTF-8'); }
}
if (!function_exists('base_url')) {
  function base_url(string $path = ''): string {
    static $base = null;
    if ($base === null) {
      $docRoot = str_replace('\\', '/', realpath($_SERVER['DOCUMENT_ROOT'] ?? '') ?: ($_SERVER['DOCUMENT_ROOT'] ?? ''));
      $dirNorm = str_replace('\\', '/', realpath(__DIR__) ?: __DIR__);
      if ($docRoot !== '' && strpos($dirNorm, $docRoot) === 0) {
        $base = substr($dirNorm, strlen($docRoot));
      } else {
        $base = '';
      }
      $base = '/' . trim($base, '/');
      if ($base === '/') $base = '';
    }
    $path = ltrim($path, '/');
    return $path === '' ? ($base ?: '/') : ($base . '/' . $path);
  }
}

if (!function_exists('absolute_url')) {
  function absolute_url(string $path = ''): string {
    static $canonicalOrigin = 'https://mknet.lovestoblog.com';
    $rawHost = (string)($_SERVER['HTTP_HOST'] ?? '');
    // Strip port if present for hostname allowlist validation
    $hostOnly = strtolower(explode(':', $rawHost)[0]);

    // Strictly whitelist allowed hosts to prevent Host Header Poisoning
    if ($hostOnly === 'localhost' || $hostOnly === '127.0.0.1' || str_starts_with($hostOnly, '127.')) {
      $scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
      $origin = $scheme . '://' . $rawHost;
    } elseif ($hostOnly === 'mknet.lovestoblog.com') {
      $origin = 'https://mknet.lovestoblog.com';
    } else {
      // Untrusted / spoofed host header - FAIL SAFE to verified canonical production host
      $origin = $canonicalOrigin;
    }

    // Normalize path to prevent protocol-relative URL injection (//evil.com)
    $path = ltrim($path, "/\\");
    $rel = base_url($path);
    return rtrim($origin, '/') . '/' . ltrim($rel, '/');
  }
}

if (!function_exists('e')) {
  function e($v){ return htmlspecialchars((string)($v ?? ''), ENT_QUOTES, 'UTF-8'); }
}

if (!function_exists('mknet_tax_rate_percent')) {
  function mknet_tax_rate_percent(?PDO $pdo = null): float {
    $envRate = getenv('TAX_RATE_PERCENT');
    if ($envRate !== false && is_numeric($envRate)) {
      return (float)$envRate;
    }
    if ($pdo instanceof PDO) {
      try {
        $st = $pdo->query("SELECT tax_rate_percent FROM settings WHERE id = 1 LIMIT 1");
        $val = $st ? $st->fetchColumn() : false;
        if ($val !== false && is_numeric($val)) {
          return (float)$val;
        }
      } catch (Throwable $e) {}
    }
    return 5.0; // Statutory NBR Third Schedule VAT rate for ISP broadband S012.14
  }
}

if (!function_exists('mknet_sd_rate_percent')) {
  function mknet_sd_rate_percent(?PDO $pdo = null): float {
    $envSd = getenv('SD_RATE_PERCENT');
    if ($envSd !== false && is_numeric($envSd)) {
      return (float)$envSd;
    }
    if ($pdo instanceof PDO) {
      try {
        $st = $pdo->query("SELECT sd_rate_percent FROM settings WHERE id = 1 LIMIT 1");
        $val = $st ? $st->fetchColumn() : false;
        if ($val !== false && is_numeric($val)) {
          return (float)$val;
        }
      } catch (Throwable $e) {}
    }
    return 0.0; // Statutory Supplementary Duty: Second Schedule Table 3 lists 10% for S012.14, but applicability depends on provider BIN & accountant sign-off
  }
}

if (!function_exists('mknet_tax_is_inclusive')) {
  function mknet_tax_is_inclusive(?PDO $pdo = null): bool {
    $envInc = getenv('TAX_INCLUSIVE');
    if ($envInc !== false) {
      return in_array(strtolower((string)$envInc), ['1', 'true', 'yes'], true);
    }
    if ($pdo instanceof PDO) {
      try {
        $st = $pdo->query("SELECT is_tax_inclusive FROM settings WHERE id = 1 LIMIT 1");
        $val = $st ? $st->fetchColumn() : false;
        if ($val !== false) {
          return (bool)$val;
        }
      } catch (Throwable $e) {}
    }
    return false; // Default: catalog prices are tax-exclusive unless accountant approves inclusive extraction
  }
}

if (!function_exists('mknet_calculate_tax_breakdown')) {
  /**
   * Enterprise Tax Breakdown Engine (Bangladesh VAT & SD Act - Service Code S012.14)
   * Calculates distinct VAT and Supplementary Duty (SD) in integer paisa using half-up rounding.
   *
   * @param int $taxablePaisa Base taxable amount in integer paisa
   * @param PDO|null $pdo Database connection for runtime settings
   * @param bool $compoundSd If true, VAT applies on (Base + SD) per standard NBR formula: Total = Base + SD + (Base + SD)*VAT%
   * @return array{
   *   taxable_paisa: int,
   *   sd_rate_percent: float,
   *   sd_paisa: int,
   *   vat_rate_percent: float,
   *   vat_paisa: int,
   *   total_tax_paisa: int,
   *   gross_paisa: int,
   *   effective_tax_rate_percent: float
   * }
   */
  function mknet_calculate_tax_breakdown(int $taxablePaisa, ?PDO $pdo = null, bool $compoundSd = true): array {
    if ($taxablePaisa < 0) {
      throw new InvalidArgumentException("Taxable amount cannot be negative: {$taxablePaisa}");
    }
    $vatRate = mknet_tax_rate_percent($pdo);
    $sdRate = mknet_sd_rate_percent($pdo);

    if ($vatRate < 0.0 || $sdRate < 0.0) {
      throw new InvalidArgumentException("Tax rates cannot be negative (VAT: {$vatRate}%, SD: {$sdRate}%)");
    }
    if ($vatRate > 200.0 || $sdRate > 200.0) {
      throw new InvalidArgumentException("Tax rate exceeds maximum permitted statutory threshold of 200% (VAT: {$vatRate}%, SD: {$sdRate}%)");
    }

    // 1. Calculate Supplementary Duty (SD) with integer overflow guard
    $sdRateBps = (int)round($sdRate * 100);
    if ($sdRateBps > 0 && $taxablePaisa > intdiv(PHP_INT_MAX - 10000, $sdRateBps)) {
      throw new OverflowException("Taxable amount {$taxablePaisa} paisa exceeds 64-bit integer calculation boundary for SD rate {$sdRateBps} bps.");
    }
    $sdPaisa = $sdRateBps > 0 ? (int)intdiv($taxablePaisa * $sdRateBps + 5000, 10000) : 0;

    // 2. Calculate VAT base (compounded on Base + SD or flat on Base) with integer overflow guard
    if ($compoundSd && $sdPaisa > 0 && $taxablePaisa > (PHP_INT_MAX - $sdPaisa)) {
      throw new OverflowException("Taxable base plus SD exceeds integer representation limit.");
    }
    $vatBasePaisa = $compoundSd ? ($taxablePaisa + $sdPaisa) : $taxablePaisa;
    $vatRateBps = (int)round($vatRate * 100);
    if ($vatRateBps > 0 && $vatBasePaisa > intdiv(PHP_INT_MAX - 10000, $vatRateBps)) {
      throw new OverflowException("VAT base amount {$vatBasePaisa} paisa exceeds 64-bit integer calculation boundary for VAT rate {$vatRateBps} bps.");
    }
    $vatPaisa = $vatRateBps > 0 ? (int)intdiv($vatBasePaisa * $vatRateBps + 5000, 10000) : 0;

    if ($sdPaisa > (PHP_INT_MAX - $vatPaisa)) {
      throw new OverflowException("Total tax sum exceeds integer representation limit.");
    }
    $totalTaxPaisa = $sdPaisa + $vatPaisa;
    if ($taxablePaisa > (PHP_INT_MAX - $totalTaxPaisa)) {
      throw new OverflowException("Gross invoice sum exceeds integer representation limit.");
    }
    $grossPaisa = $taxablePaisa + $totalTaxPaisa;
    $effRate = $taxablePaisa > 0 ? round(($totalTaxPaisa / $taxablePaisa) * 100, 2) : 0.0;

    return [
      'taxable_paisa' => (int)$taxablePaisa,
      'sd_rate_percent' => (float)$sdRate,
      'sd_paisa' => (int)$sdPaisa,
      'vat_rate_percent' => (float)$vatRate,
      'vat_paisa' => (int)$vatPaisa,
      'total_tax_paisa' => (int)$totalTaxPaisa,
      'gross_paisa' => (int)$grossPaisa,
      'effective_tax_rate_percent' => (float)$effRate,
    ];
  }
}

/**
 * CSRF helpers. Call csrf_field() inside any <form>, and csrf_verify()
 * at the top of the handler that processes that form's POST.
 */
if (!function_exists('csrf_token')) {
  function csrf_token(): string {
    if (session_status() === PHP_SESSION_NONE) session_start();
    if (empty($_SESSION['csrf_token'])) {
      $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
  }
}
if (!function_exists('csrf_field')) {
  function csrf_field(): string {
    return '<input type="hidden" name="csrf_token" value="' . h(csrf_token()) . '">';
  }
}
if (!function_exists('csrf_verify')) {
  function csrf_verify(): bool {
    if (session_status() === PHP_SESSION_NONE) session_start();
    $sent = $_POST['csrf_token'] ?? '';
    $real = $_SESSION['csrf_token'] ?? '';
    return $sent !== '' && $real !== '' && hash_equals($real, $sent);
  }
}

if (!function_exists('mknet_decimal_to_paisa')) {
  /**
   * Parse a monetary BDT string or number into exact integer paisa without binary float conversion.
   */
  function mknet_decimal_to_paisa(string|int|float $amount): int {
    $str = trim((string)$amount);
    $neg = str_starts_with($str, '-');
    if ($neg) $str = substr($str, 1);
    if (str_contains($str, '.')) {
      [$w, $f] = explode('.', $str, 2);
      $paisa = (int)$w * 100 + (int)substr(str_pad(rtrim($f, " \t\n\r\0\x0B"), 2, '0'), 0, 2);
    } else {
      $paisa = (int)$str * 100;
    }
    return $neg ? -$paisa : $paisa;
  }
}

if (!function_exists('mknet_paisa_to_decimal')) {
  /**
   * Convert integer paisa into exact fixed-point DECIMAL(10,2) string without binary float conversion.
   */
  function mknet_paisa_to_decimal(int $paisa): string {
    $neg = $paisa < 0;
    $p = abs($paisa);
    $taka = intdiv($p, 100);
    $poisha = $p % 100;
    return ($neg ? '-' : '') . $taka . '.' . str_pad((string)$poisha, 2, '0', STR_PAD_LEFT);
  }
}

if (!function_exists('mknet_calc_prorata_paisa')) {
  /**
   * Canonical Integer-Paisa Pro-Rata Formula (Half-Up Rounding):
   * total_paisa = floor((monthly_price_paisa * duration_days + 15) / 30)
   */
  function mknet_calc_prorata_paisa(int $monthlyPricePaisa, int $durationDays): int {
    if ($durationDays <= 0) return 0;
    return (int)intdiv($monthlyPricePaisa * $durationDays + 15, 30);
  }
}

if (!function_exists('mknet_add_calendar_months_clamped')) {
  /**
   * Add N calendar months to a DateTimeImmutable with End-Of-Month (EOM) clamp:
   * Prevents PHP DateTime overflow (e.g. 31 Jan + 1 month -> 28/29 Feb, 31 July + 7 months -> 28 Feb).
   */
  function mknet_add_calendar_months_clamped(DateTimeImmutable $dt, int $months): DateTimeImmutable {
    $origDay = (int)$dt->format('j');
    $firstOfTarget = $dt->modify('first day of this month')->modify("+{$months} months");
    $daysInTarget = (int)$firstOfTarget->format('t');
    $targetDay = min($origDay, $daysInTarget);
    return $firstOfTarget->setDate(
      (int)$firstOfTarget->format('Y'),
      (int)$firstOfTarget->format('m'),
      $targetDay
    );
  }
}

if (!function_exists('mknet_calculate_subscription_expiry')) {
  /**
   * Canonical Subscription Expiry Calculation in Asia/Dhaka:
   * - If early renewal (existing expiry in future), base from existing expiry; otherwise base from now.
   * - 6+1 campaign (is6p1 = true): adds 7 calendar months with EOM clamp.
   * - Custom days (duration_days > 0 && != 30): adds exact calendar days via modify("+{$days} days").
   * - Standard monthly (default): adds 1 calendar month with EOM clamp.
   */
  function mknet_calculate_subscription_expiry(?string $currentExpiry, bool $is6p1, int $durationDays = 30): string {
    $tz = new DateTimeZone('Asia/Dhaka');
    $now = new DateTimeImmutable('now', $tz);
    $baseDt = $now;

    if (!empty($currentExpiry)) {
      try {
        $expDt = new DateTimeImmutable((string)$currentExpiry, $tz);
        if ($expDt > $now) {
          $baseDt = $expDt;
        }
      } catch (Throwable $e) {}
    }

    if ($is6p1) {
      return mknet_add_calendar_months_clamped($baseDt, 7)->format('Y-m-d');
    }

    if ($durationDays > 0 && $durationDays !== 30) {
      return $baseDt->modify("+{$durationDays} days")->format('Y-m-d');
    }

    return mknet_add_calendar_months_clamped($baseDt, 1)->format('Y-m-d');
  }
}

// ---------------------------------------------------------------------
// Feature-upgrade libraries (auth, sessions, OTP, 2FA, coupons,
// notifications, payment gateways). Purely additive - nothing above
// this line changes behavior for pages that don't use them.
// ---------------------------------------------------------------------
require_once __DIR__ . '/includes/lib/Services.php';
require_once __DIR__ . '/includes/lib/Mailer.php';
require_once __DIR__ . '/includes/lib/Sms.php';
require_once __DIR__ . '/includes/lib/Otp.php';
require_once __DIR__ . '/includes/lib/TwoFactor.php';
require_once __DIR__ . '/includes/lib/SessionManager.php';
require_once __DIR__ . '/includes/lib/Coupon.php';
require_once __DIR__ . '/includes/lib/Notifier.php';
require_once __DIR__ . '/includes/lib/PaymentGateways/PaymentGatewayFactory.php';

$options = [
  PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
  PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
  PDO::ATTR_EMULATE_PREPARES => false,
  PDO::ATTR_TIMEOUT => 2,
];

// ---------------------------------------------------------------------
// Load Environment Variables (.env) if present
// ---------------------------------------------------------------------
if (file_exists(__DIR__ . '/.env')) {
    $envLines = @file(__DIR__ . '/.env', FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
    if ($envLines) {
        foreach ($envLines as $line) {
            $line = trim($line);
            if ($line === '' || str_starts_with($line, '#')) continue;
            if (str_contains($line, '=')) {
                list($envKey, $envVal) = explode('=', $line, 2);
                $envKey = trim($envKey);
                $envVal = trim($envVal, " \t\n\r\"'");
                if (!array_key_exists($envKey, $_SERVER) && !array_key_exists($envKey, $_ENV)) {
                    putenv("{$envKey}={$envVal}");
                    $_ENV[$envKey] = $envVal;
                    $_SERVER[$envKey] = $envVal;
                }
            }
        }
    }
}

// ---------------------------------------------------------------------
// Database connection — secrets come ONLY from server-side environment / .env
// (never hardcoded). Production fails closed; SQLite is a local-dev-only option.
// ---------------------------------------------------------------------

$envHost = mknet_env('DB_HOST');
$envName = mknet_env('DB_NAME');
$envUser = mknet_env('DB_USER');
$envPass = mknet_env('DB_PASS', '');

$pdo = null;
$lastError = '';
$dbConfigs = [];

$externalConfig = mknet_env('MKNET_CONFIG_PATH') ?: mknet_env('DB_CONFIG_PATH') ?: '/var/www/mknet-config/database.php';
$docRoot = realpath($_SERVER['DOCUMENT_ROOT'] ?? '') ?: '';

$privateDbFile = null;
if (is_file($externalConfig)) {
    $realExt = realpath($externalConfig);
    // In production, external config MUST NOT resolve inside DocumentRoot
    if ($isProductionEnv && $docRoot !== '' && $realExt !== false && str_starts_with($realExt, $docRoot)) {
        app_log('security', 'CRITICAL: External config path resides inside DocumentRoot in production: ' . $realExt);
        $lastError = 'Production configuration path is invalid (must reside outside DocumentRoot).';
    } else {
        $privateDbFile = $externalConfig;
    }
} elseif (!$isProductionEnv && is_file(__DIR__ . '/config/database.php')) {
    // Webroot fallback is strictly restricted to non-production environments
    $privateDbFile = __DIR__ . '/config/database.php';
}

if ($privateDbFile && is_file($privateDbFile)) {
    try {
        $loadedConfigs = include $privateDbFile;
        if (is_array($loadedConfigs)) {
            // Universal loader: supports single associative array (runbook) AND list of profiles (PR #2)
            $isSingleProfile = isset($loadedConfigs['host']) || isset($loadedConfigs['driver']) || isset($loadedConfigs['database']) || isset($loadedConfigs['db']);
            $profileList = $isSingleProfile ? [$loadedConfigs] : $loadedConfigs;

            foreach ($profileList as $lc) {
                if (is_array($lc)) {
                    $h = (string)($lc['host'] ?? '');
                    $d = (string)($lc['db'] ?? $lc['database'] ?? $lc['dbname'] ?? '');
                    $u = (string)($lc['user'] ?? $lc['username'] ?? '');
                    $p = (string)($lc['pass'] ?? $lc['password'] ?? '');
                    $port = !empty($lc['port']) ? (int)$lc['port'] : null;
                    $charset = (string)($lc['charset'] ?? 'utf8mb4');

                    if ($h !== '' && $d !== '' && $u !== '') {
                        $dbConfigs[] = [
                            'host' => $h,
                            'db'   => $d,
                            'user' => $u,
                            'pass' => $p,
                            'port' => $port,
                            'charset' => $charset
                        ];
                    }
                }
            }
        }
    } catch (Throwable $eCfg) {
        $lastError = 'Failed to load private database configuration: ' . $eCfg->getMessage();
    }
}

if (empty($dbConfigs) && $envHost && $envName && $envUser) {
    $hosts = array_merge([$envHost], array_filter(array_map('trim', explode(',', (string)mknet_env('DB_HOST_FALLBACKS', '')))));
    foreach (array_unique($hosts) as $h) {
        $dbConfigs[] = ['host' => $h, 'db' => $envName, 'user' => $envUser, 'pass' => (string)$envPass, 'port' => null, 'charset' => 'utf8mb4'];
    }
} elseif (empty($dbConfigs) && !$isProductionEnv) {
    // Local XAMPP development defaults (no secrets, local only)
    $dbConfigs[] = ['host' => '127.0.0.1', 'db' => 'mknet', 'user' => 'root', 'pass' => '', 'port' => null, 'charset' => 'utf8mb4'];
    $dbConfigs[] = ['host' => 'localhost', 'db' => 'mknet', 'user' => 'root', 'pass' => '', 'port' => null, 'charset' => 'utf8mb4'];
} elseif (empty($dbConfigs)) {
    $lastError = 'Production database configuration is missing. Must provide external configuration at MKNET_CONFIG_PATH or /var/www/mknet-config/database.php outside DocumentRoot, or explicit DB_* environment variables.';
}

foreach ($dbConfigs as $cfg) {
    try {
        $portPart = !empty($cfg['port']) ? ";port={$cfg['port']}" : "";
        $charset = !empty($cfg['charset']) ? $cfg['charset'] : "utf8mb4";
        $dsn = "mysql:host={$cfg['host']}{$portPart};dbname={$cfg['db']};charset={$charset}";
        $pdo = new PDO($dsn, $cfg['user'], $cfg['pass'], $options);
        @$pdo->exec("SET time_zone = '+06:00'");
        break;
    } catch (PDOException $ex) {
        $lastError = $ex->getMessage();
    }
}

// SQLite fallback: local development/test ONLY. Never in production
// (prevents a silent split-brain where live writes go to a different database).
if (!$pdo && !$isProductionEnv && mknet_env('DB_ALLOW_SQLITE_FALLBACK', '1') === '1') {
    $customDevSqlite = mknet_env('MKNET_DEV_SQLITE_PATH');
    $sqlitePath = ($customDevSqlite !== '' && $customDevSqlite !== null)
        ? (string)$customDevSqlite
        : (__DIR__ . '/storage/database/mknet.sqlite');
    if (file_exists($sqlitePath) && extension_loaded('pdo_sqlite')) {
        try {
            $pdo = new PDO("sqlite:" . $sqlitePath, null, null, $options);
            @$pdo->exec("PRAGMA journal_mode=WAL;");
            @$pdo->exec("PRAGMA synchronous=NORMAL;");
        } catch (PDOException $ex) {
            $lastError = $ex->getMessage();
        }
    }
}

if (!$pdo) {
  app_log('db', 'Connection failed: ' . $lastError);
  if (APP_DEBUG) {
    fwrite(STDERR, "DB connection failed: " . $lastError . "\n");
    exit(1);
  }
  http_response_code(500);
  if (!headers_sent()) {
    header('Retry-After: 60');
  }
  echo "Sorry, the service is temporarily unavailable. Please try again shortly.\n";
  exit(1);
}

// Centralized pre-handler session timeout, DB account, and password-reset revocation enforcement
// for all protected admin routes (executes before any page-specific GET/POST handler runs).
if (PHP_SAPI !== 'cli') {
    $scriptPath = str_replace('\\', '/', (string)($_SERVER['SCRIPT_FILENAME'] ?? $_SERVER['SCRIPT_NAME'] ?? ''));
    if ($scriptPath !== '' && preg_match('#/admin/(?!login\.php$|logout\.php$|forgot_password\.php$|reset_password\.php$|accept_invite\.php$).+\.php$#i', $scriptPath)) {
        require_once __DIR__ . '/includes/lib/AdminAuth.php';
        $currentAdmin = AdminAuth::requireAdmin($pdo);
    }
}

// Central Session Revocation Guard (Scenario C: Zero-Trust Post-Login Integrity)
if (!function_exists('mknet_validate_active_session')) {
    function mknet_validate_active_session(?PDO $pdo = null): bool {
        if (session_status() === PHP_SESSION_NONE) {
            return true;
        }
        if (!$pdo) {
            global $pdo;
        }
        if (!$pdo) {
            return true;
        }

        // Customer session validation
        if (!empty($_SESSION['user_id']) && !empty($_SESSION['auth_hash_sig'])) {
            try {
                $stmt = $pdo->prepare("SELECT password, password_hash FROM users WHERE id = ? LIMIT 1");
                $stmt->execute([(int)$_SESSION['user_id']]);
                $user = $stmt->fetch(PDO::FETCH_ASSOC);
                if (!$user) {
                    session_destroy();
                    return false;
                }
                $currentHash = !empty($user['password_hash']) ? (string)$user['password_hash'] : (string)($user['password'] ?? '');
                $currentSig = substr(hash('sha256', $currentHash), 0, 16);
                if (!hash_equals((string)$_SESSION['auth_hash_sig'], $currentSig)) {
                    session_destroy();
                    return false;
                }
            } catch (Throwable $e) {}
        }

        // Admin session validation
        if (!empty($_SESSION['admin_id']) && !empty($_SESSION['admin_hash_sig'])) {
            try {
                $stmt = $pdo->prepare("SELECT password FROM admins WHERE id = ? LIMIT 1");
                $stmt->execute([(int)$_SESSION['admin_id']]);
                $admHash = (string)$stmt->fetchColumn();
                $currentAdmSig = substr(hash('sha256', $admHash), 0, 16);
                if (!hash_equals((string)$_SESSION['admin_hash_sig'], $currentAdmSig)) {
                    session_destroy();
                    return false;
                }
            } catch (Throwable $e) {}
        }

        return true;
    }
}

if (session_status() === PHP_SESSION_ACTIVE) {
    mknet_validate_active_session($pdo);
}

// Enterprise Architectural Invariant: Schema migrations must be applied through
// explicit versioned migrations (migrations/*.sql) or developer CLI tools,
// NEVER dynamically during normal web requests in any environment.

/**
 * Developer & CI CLI DB Schema Bootstrapper (CI/Isolated Test Runner Only)
 * Offloaded to scripts/bootstrap_dev_schema.php to guarantee zero request-time DDL definition.
 *
 * CRITICAL PRODUCTION INVARIANT:
 * This legacy bootstrapper requires an explicit, command-scoped opt-in constant:
 * define('MKNET_ALLOW_DEV_SCHEMA_BOOTSTRAP', true);
 * Ordinary CLI commands (cron, migration runner, admin creation, worker) and web requests
 * MUST NEVER execute legacy dynamic DDL or seed operations.
 */
function ensure_mknet_db_schema(PDO $pdo): void {
  // CRITICAL INVARIANT 1: SAPI must strictly be CLI (never via web request)
  if (php_sapi_name() !== 'cli') {
    if (function_exists('app_log')) {
      app_log('security', 'Blocked runtime DDL call from non-CLI SAPI: ' . ($_SERVER['REQUEST_URI'] ?? ''));
    }
    return;
  }

  // CRITICAL INVARIANT 2: Command-scoped explicit opt-in constant required
  if (!defined('MKNET_ALLOW_DEV_SCHEMA_BOOTSTRAP') || MKNET_ALLOW_DEV_SCHEMA_BOOTSTRAP !== true) {
    if (function_exists('app_log')) {
      app_log('security', 'Blocked ensure_mknet_db_schema: MKNET_ALLOW_DEV_SCHEMA_BOOTSTRAP flag not asserted.');
    }
    return;
  }

  // CRITICAL INVARIANT 3: Hard-deny in production, staging, and live environments (decoupled from simulation)
  $env = defined('APP_ENV') ? strtolower((string)APP_ENV) : 'production';
  $allowedEnvs = ['local', 'development', 'dev', 'test', 'testing'];
  if (!in_array($env, $allowedEnvs, true)) {
    if (function_exists('app_log')) {
      app_log('security', "Blocked ensure_mknet_db_schema: attempted in non-development environment '{$env}'.");
    }
    return;
  }

  // CRITICAL INVARIANT 4: Database host & schema allowlist verification
  $driver = $pdo->getAttribute(PDO::ATTR_DRIVER_NAME);
  if ($driver === 'mysql') {
    try {
      $hostQuery = (string)$pdo->query("SELECT SUBSTRING_INDEX(USER(), '@', -1)")->fetchColumn();
      $allowedHosts = ['localhost', '127.0.0.1', '::1'];
      if (!in_array($hostQuery, $allowedHosts, true) && !str_starts_with($hostQuery, '127.')) {
        if (function_exists('app_log')) {
          app_log('security', "Blocked ensure_mknet_db_schema on non-local database host user: {$hostQuery}");
        }
        return;
      }
      $dbName = (string)$pdo->query("SELECT DATABASE()")->fetchColumn();
      $allowedDbs = ['mknet_dev'];
      $isAllowedDb = in_array(strtolower($dbName), $allowedDbs, true)
        || str_starts_with(strtolower($dbName), 'mknet_test_')
        || str_starts_with(strtolower($dbName), 'mknet_ci_');
      if (!$isAllowedDb) {
        if (function_exists('app_log')) {
          app_log('security', "Blocked ensure_mknet_db_schema on unapproved database name: {$dbName}");
        }
        return;
      }
    } catch (Throwable $eDbCheck) {
      if (function_exists('app_log')) {
        app_log('security', 'Blocked ensure_mknet_db_schema: DB identity check failed: ' . $eDbCheck->getMessage());
      }
      return;
    }
  }

  $bootstrapFile = __DIR__ . '/scripts/bootstrap_dev_schema.php';
  if (file_exists($bootstrapFile)) {
    require_once $bootstrapFile;
    if (function_exists('_execute_mknet_dev_schema_bootstrap')) {
      _execute_mknet_dev_schema_bootstrap($pdo);
    }
  }
}
