<?php
declare(strict_types=1);

/**
 * One-time CLI-only initial administrator provisioning.
 * Set MKNET_INITIAL_ADMIN_USERNAME and MKNET_INITIAL_ADMIN_PASSWORD in the
 * shell environment before running this script. It never prints the password.
 */
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require_once __DIR__ . '/../includes/lib/AdminPasswordPolicy.php';

$username = trim((string)(getenv('MKNET_INITIAL_ADMIN_USERNAME') ?: ''));
$password = (string)(getenv('MKNET_INITIAL_ADMIN_PASSWORD') ?: '');

if (!preg_match('/^[a-zA-Z0-9_.-]{3,64}$/', $username)) {
    fwrite(STDERR, "Invalid username. Use 3-64 letters, digits, dot, dash or underscore.\n");
    exit(2);
}
$policyErrors = AdminPasswordPolicy::validate($password, $username);
if ($policyErrors !== []) {
    fwrite(STDERR, $policyErrors[0] . "\n");
    exit(2);
}

require_once __DIR__ . '/../config.php';

try {
    $passwordHash = AdminPasswordPolicy::hash($password);
    $forceReset = in_array(strtolower((string)(getenv('MKNET_FORCE_ADMIN_PASSWORD_RESET') ?: getenv('MKNET_INITIAL_ADMIN_RESET') ?: '0')), ['1', 'true', 'yes'], true);

    $pdo->beginTransaction();
    $checkStmt = $pdo->prepare('SELECT id, username FROM admins WHERE username = ? LIMIT 1');
    $checkStmt->execute([$username]);
    $existingAdmin = $checkStmt->fetch(PDO::FETCH_ASSOC);

    if ($existingAdmin) {
        if (!$forceReset) {
            $pdo->rollBack();
            fwrite(STDERR, "Administrator '{$username}' already exists. To safely rotate password, set MKNET_FORCE_ADMIN_PASSWORD_RESET=1 in environment.\n");
            exit(3);
        }
        $updateStmt = $pdo->prepare('UPDATE admins SET password = ? WHERE id = ?');
        $updateStmt->execute([$passwordHash, $existingAdmin['id']]);
        $pdo->commit();
        fwrite(STDOUT, "Administrator '{$username}' password rotated successfully. The password was not displayed or logged. Remove environment variables now.\n");
    } else {
        $existingCount = (int)$pdo->query('SELECT COUNT(*) FROM admins')->fetchColumn();
        if ($existingCount > 0 && !$forceReset) {
            $pdo->rollBack();
            fwrite(STDERR, "Administrator provisioning refused: admin accounts already exist. Set MKNET_FORCE_ADMIN_PASSWORD_RESET=1 to provision additional administrator.\n");
            exit(3);
        }
        $stmt = $pdo->prepare('INSERT INTO admins (username, password, role) VALUES (?, ?, ?)');
        $stmt->execute([$username, $passwordHash, 'admin']);
        $pdo->commit();
        fwrite(STDOUT, "Initial administrator created. The password was not displayed or logged. Remove the environment variables now.\n");
    }
} catch (Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    fwrite(STDERR, "Administrator provisioning failed. Check the database schema and protected logs.\n");
    exit(1);
} finally {
    $password = '';
}
