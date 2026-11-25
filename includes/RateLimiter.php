<?php
declare(strict_types=1);

/**
 * MK Net ISP — Enterprise Rate Limiter & Brute-Force Defense Engine
 * Enforces persistent DB-backed attempt tracking by IP and Account identifier.
 */
class RateLimiter {
    public const MAX_ACCOUNT_ATTEMPTS = 5;
    public const MAX_IP_ATTEMPTS = 15;
    public const LOCKOUT_SECONDS = 900; // 15 minutes cooldown

    /**
     * Get the real client IP address safely
     */
    public static function getClientIp(): string {
        $ip = $_SERVER['REMOTE_ADDR'] ?? '127.0.0.1';
        if (!filter_var($ip, FILTER_VALIDATE_IP)) {
            $ip = '127.0.0.1';
        }
        return $ip;
    }

    /**
     * Check if an IP or Account identifier is currently locked out
     *
     * @return array{allowed: bool, retry_after: int, reason: string}
     */
    public static function check(PDO $pdo, string $accountIdentifier): array {
        $ip = self::getClientIp();
        $ipKey = 'ip:' . $ip;
        $accKey = 'acc:' . strtolower(trim($accountIdentifier));
        $nowStr = date('Y-m-d H:i:s');
        $nowTs = time();

        try {
            $stmt = $pdo->prepare("
                SELECT identifier, attempt_count, locked_until
                FROM login_attempts
                WHERE identifier IN (?, ?) AND locked_until IS NOT NULL AND locked_until > ?
            ");
            $stmt->execute([$ipKey, $accKey, $nowStr]);
            $locks = $stmt->fetchAll(PDO::FETCH_ASSOC);

            foreach ($locks as $lock) {
                $lockedTs = strtotime((string)($lock['locked_until'] ?? ''));
                $diff = $lockedTs !== false ? ($lockedTs - $nowTs) : 0;
                if ($diff > 0) {
                    $isIp = (strpos($lock['identifier'], 'ip:') === 0);
                    return [
                        'allowed' => false,
                        'retry_after' => $diff,
                        'reason' => $isIp
                            ? "Too many failed login attempts from this IP address. Please wait " . ceil($diff / 60) . " minute(s)."
                            : "Account is temporarily locked due to multiple failed login attempts. Please try again in " . ceil($diff / 60) . " minute(s)."
                    ];
                }
            }
        } catch (Exception $e) {
            error_log("RateLimiter check error: " . $e->getMessage());
        }

        return ['allowed' => true, 'retry_after' => 0, 'reason' => ''];
    }

    /**
     * Record a failed login attempt for both IP and Account identifier
     */
    public static function recordFailure(PDO $pdo, string $accountIdentifier): void {
        $ip = self::getClientIp();
        $ipKey = 'ip:' . $ip;
        $accKey = 'acc:' . strtolower(trim($accountIdentifier));

        self::incrementKey($pdo, $ipKey, self::MAX_IP_ATTEMPTS);
        if ($accountIdentifier !== '') {
            self::incrementKey($pdo, $accKey, self::MAX_ACCOUNT_ATTEMPTS);
        }
    }

    /**
     * Clear failed attempts on successful authentication
     */
    public static function clear(PDO $pdo, string $accountIdentifier): void {
        $ip = self::getClientIp();
        $ipKey = 'ip:' . $ip;
        $accKey = 'acc:' . strtolower(trim($accountIdentifier));

        try {
            $stmt = $pdo->prepare("DELETE FROM login_attempts WHERE identifier IN (?, ?)");
            $stmt->execute([$ipKey, $accKey]);
        } catch (Exception $e) {
            error_log("RateLimiter clear error: " . $e->getMessage());
        }
    }

    /**
     * Internal atomic increment and lockout trigger
     */
    private static function incrementKey(PDO $pdo, string $key, int $maxAttempts): void {
        $nowTs = time();
        $nowStr = date('Y-m-d H:i:s', $nowTs);
        try {
            $stmt = $pdo->prepare("SELECT id, attempt_count, first_attempt_at, locked_until FROM login_attempts WHERE identifier = ?");
            $stmt->execute([$key]);
            $record = $stmt->fetch(PDO::FETCH_ASSOC);

            if (!$record) {
                $ins = $pdo->prepare("
                    INSERT INTO login_attempts (identifier, attempt_count, first_attempt_at, locked_until)
                    VALUES (?, 1, ?, NULL)
                ");
                $ins->execute([$key, $nowStr]);
            } else {
                $firstTs = strtotime((string)($record['first_attempt_at'] ?? '')) ?: 0;
                $lockedTs = !empty($record['locked_until']) ? (strtotime((string)$record['locked_until']) ?: 0) : 0;
                // Reset counter if previous lockout expired or tracking window elapsed
                if (($lockedTs > 0 && $lockedTs <= $nowTs) || ($firstTs > 0 && ($nowTs - $firstTs) > self::LOCKOUT_SECONDS && $lockedTs <= $nowTs)) {
                    $upd = $pdo->prepare("
                        UPDATE login_attempts
                        SET attempt_count = 1, first_attempt_at = ?, locked_until = NULL
                        WHERE id = ?
                    ");
                    $upd->execute([$nowStr, $record['id']]);
                    return;
                }

                $count = (int)$record['attempt_count'] + 1;

                if ($count >= $maxAttempts) {
                    $lockUntil = date('Y-m-d H:i:s', $nowTs + self::LOCKOUT_SECONDS);
                    $upd = $pdo->prepare("
                        UPDATE login_attempts
                        SET attempt_count = ?, locked_until = ?
                        WHERE id = ?
                    ");
                    $upd->execute([$count, $lockUntil, $record['id']]);
                } else {
                    $upd = $pdo->prepare("
                        UPDATE login_attempts
                        SET attempt_count = ?
                        WHERE id = ?
                    ");
                    $upd->execute([$count, $record['id']]);
                }
            }
        } catch (Exception $e) {
            error_log("RateLimiter increment error: " . $e->getMessage());
        }
    }
}
