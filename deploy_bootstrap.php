<?php
declare(strict_types=1);
if (session_status() === PHP_SESSION_NONE) @session_start();
if (PHP_SAPI !== 'cli' && empty($_SESSION['admin_id'])) {
    http_response_code(403);
    header('Content-Type: application/json');
    echo json_encode(['error' => 'Forbidden: CLI or authenticated superadmin required']);
    exit;
}
require_once __DIR__ . '/config.php';

header('Content-Type: application/json');

$results = [
    'timestamp' => date('Y-m-d H:i:s'),
    'db_engine' => $pdo ? $pdo->getAttribute(PDO::ATTR_DRIVER_NAME) : 'none',
    'actions' => []
];

if (!$pdo) {
    echo json_encode(['error' => 'No database connection available', 'details' => $results]);
    exit;
}

try {
    $driver = $pdo->getAttribute(PDO::ATTR_DRIVER_NAME);
    $isMysql = ($driver === 'mysql');

    // 1. Dual-Database Universal Tables Suite
    $tableDDLs = [
        'admins' => $isMysql ? "
            CREATE TABLE IF NOT EXISTS `admins` (
              `id` int(11) NOT NULL AUTO_INCREMENT,
              `username` varchar(50) NOT NULL,
              `password` varchar(255) DEFAULT NULL,
              `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
              `role` varchar(50) DEFAULT 'admin',
              `email` varchar(120) DEFAULT NULL,
              `theme_preference` varchar(30) DEFAULT 'dark',
              PRIMARY KEY (`id`),
              UNIQUE KEY `username` (`username`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
        " : "
            CREATE TABLE IF NOT EXISTS admins (
              id INTEGER PRIMARY KEY AUTOINCREMENT,
              username TEXT NOT NULL UNIQUE,
              password TEXT DEFAULT NULL,
              created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
              role TEXT DEFAULT 'admin',
              email TEXT DEFAULT NULL,
              theme_preference TEXT DEFAULT 'dark'
            );
        ",

        'payments' => $isMysql ? "
            CREATE TABLE IF NOT EXISTS `payments` (
              `id` int(11) NOT NULL AUTO_INCREMENT,
              `user_id` int(11) DEFAULT NULL,
              `amount_bdt` int(11) DEFAULT NULL,
              `package_id` int(11) DEFAULT NULL,
              `txn_ref` varchar(64) DEFAULT NULL,
              `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
              PRIMARY KEY (`id`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
        " : "
            CREATE TABLE IF NOT EXISTS payments (
              id INTEGER PRIMARY KEY AUTOINCREMENT,
              user_id INTEGER DEFAULT NULL,
              amount_bdt INTEGER DEFAULT NULL,
              package_id INTEGER DEFAULT NULL,
              txn_ref TEXT DEFAULT NULL,
              created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
            );
        ",

        'whatsapp_settings' => $isMysql ? "
            CREATE TABLE IF NOT EXISTS `whatsapp_settings` (
              `id` int(11) NOT NULL AUTO_INCREMENT,
              `admin_phone` varchar(32) NOT NULL DEFAULT '+8801700000000',
              `verify_token` varchar(128) NOT NULL DEFAULT '',
              `cloud_api_token` text DEFAULT NULL,
              `phone_number_id` varchar(64) DEFAULT NULL,
              `provider` varchar(32) NOT NULL DEFAULT 'meta_cloud',
              `is_active` tinyint(1) NOT NULL DEFAULT 1,
              `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
              PRIMARY KEY (`id`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
        " : "
            CREATE TABLE IF NOT EXISTS whatsapp_settings (
              id INTEGER PRIMARY KEY AUTOINCREMENT,
              admin_phone TEXT NOT NULL DEFAULT '+8801700000000',
              verify_token TEXT NOT NULL DEFAULT '',
              cloud_api_token TEXT NULL,
              phone_number_id TEXT NULL,
              provider TEXT NOT NULL DEFAULT 'meta_cloud',
              is_active INTEGER NOT NULL DEFAULT 1,
              updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
            );
        ",

        'whatsapp_logs' => $isMysql ? "
            CREATE TABLE IF NOT EXISTS `whatsapp_logs` (
              `id` int(11) NOT NULL AUTO_INCREMENT,
              `sender_phone` varchar(32) NOT NULL,
              `command` text NOT NULL,
              `response` text NOT NULL,
              `status` varchar(32) NOT NULL DEFAULT 'success',
              `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
              PRIMARY KEY (`id`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
        " : "
            CREATE TABLE IF NOT EXISTS whatsapp_logs (
              id INTEGER PRIMARY KEY AUTOINCREMENT,
              sender_phone TEXT NOT NULL,
              command TEXT NOT NULL,
              response TEXT NOT NULL,
              status TEXT NOT NULL DEFAULT 'success',
              created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
            );
        ",

        'coupons' => $isMysql ? "
            CREATE TABLE IF NOT EXISTS `coupons` (
              `id` int(11) NOT NULL AUTO_INCREMENT,
              `code` varchar(64) NOT NULL,
              `type` varchar(20) NOT NULL DEFAULT 'fixed',
              `value` decimal(10,2) NOT NULL DEFAULT 0.00,
              `min_amount` decimal(10,2) NOT NULL DEFAULT 0.00,
              `max_uses` int(11) NOT NULL DEFAULT 100,
              `expires_at` date DEFAULT NULL,
              `active` tinyint(1) NOT NULL DEFAULT 1,
              `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
              PRIMARY KEY (`id`),
              UNIQUE KEY `code` (`code`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
        " : "
            CREATE TABLE IF NOT EXISTS coupons (
              id INTEGER PRIMARY KEY AUTOINCREMENT,
              code TEXT NOT NULL UNIQUE,
              type TEXT NOT NULL DEFAULT 'fixed',
              value REAL NOT NULL DEFAULT 0.0,
              min_amount REAL NOT NULL DEFAULT 0.0,
              max_uses INTEGER NOT NULL DEFAULT 100,
              expires_at TEXT DEFAULT NULL,
              active INTEGER NOT NULL DEFAULT 1,
              created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
            );
        ",

        'notifications' => $isMysql ? "
            CREATE TABLE IF NOT EXISTS `notifications` (
              `id` int(11) NOT NULL AUTO_INCREMENT,
              `user_id` int(11) NOT NULL,
              `title` varchar(255) NOT NULL,
              `message` text NOT NULL,
              `type` varchar(50) NOT NULL DEFAULT 'info',
              `link` varchar(255) DEFAULT NULL,
              `is_read` tinyint(1) NOT NULL DEFAULT 0,
              `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
              PRIMARY KEY (`id`),
              KEY `user_id` (`user_id`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
        " : "
            CREATE TABLE IF NOT EXISTS notifications (
              id INTEGER PRIMARY KEY AUTOINCREMENT,
              user_id INTEGER NOT NULL,
              title TEXT NOT NULL,
              message TEXT NOT NULL,
              type TEXT NOT NULL DEFAULT 'info',
              link TEXT DEFAULT NULL,
              is_read INTEGER NOT NULL DEFAULT 0,
              created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
            );
        ",

        'otp_codes' => $isMysql ? "
            CREATE TABLE IF NOT EXISTS `otp_codes` (
              `id` int(11) NOT NULL AUTO_INCREMENT,
              `user_id` int(11) DEFAULT NULL,
              `channel` varchar(32) NOT NULL DEFAULT 'sms',
              `purpose` varchar(64) NOT NULL,
              `destination` varchar(128) NOT NULL,
              `code_hash` varchar(255) NOT NULL,
              `attempts` int(11) NOT NULL DEFAULT 0,
              `expires_at` datetime NOT NULL,
              `consumed_at` datetime DEFAULT NULL,
              `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
              PRIMARY KEY (`id`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
        " : "
            CREATE TABLE IF NOT EXISTS otp_codes (
              id INTEGER PRIMARY KEY AUTOINCREMENT,
              user_id INTEGER DEFAULT NULL,
              channel TEXT NOT NULL DEFAULT 'sms',
              purpose TEXT NOT NULL,
              destination TEXT NOT NULL,
              code_hash TEXT NOT NULL,
              attempts INTEGER NOT NULL DEFAULT 0,
              expires_at DATETIME NOT NULL,
              consumed_at DATETIME DEFAULT NULL,
              created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
            );
        ",

        'user_sessions' => $isMysql ? "
            CREATE TABLE IF NOT EXISTS `user_sessions` (
              `id` int(11) NOT NULL AUTO_INCREMENT,
              `user_id` int(11) NOT NULL,
              `selector` varchar(64) NOT NULL,
              `token_hash` varchar(255) NOT NULL,
              `php_session_id` varchar(128) DEFAULT NULL,
              `ip_address` varchar(45) DEFAULT NULL,
              `user_agent` text DEFAULT NULL,
              `device_label` varchar(100) DEFAULT NULL,
              `is_remember_me` tinyint(1) NOT NULL DEFAULT 0,
              `last_active_at` datetime DEFAULT NULL,
              `expires_at` datetime NOT NULL,
              `revoked_at` datetime DEFAULT NULL,
              `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
              PRIMARY KEY (`id`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
        " : "
            CREATE TABLE IF NOT EXISTS user_sessions (
              id INTEGER PRIMARY KEY AUTOINCREMENT,
              user_id INTEGER NOT NULL,
              selector TEXT NOT NULL,
              token_hash TEXT NOT NULL,
              php_session_id TEXT DEFAULT NULL,
              ip_address TEXT DEFAULT NULL,
              user_agent TEXT DEFAULT NULL,
              device_label TEXT DEFAULT NULL,
              is_remember_me INTEGER NOT NULL DEFAULT 0,
              last_active_at DATETIME DEFAULT NULL,
              expires_at DATETIME NOT NULL,
              revoked_at DATETIME DEFAULT NULL,
              created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
            );
        ",

        'login_history' => $isMysql ? "
            CREATE TABLE IF NOT EXISTS `login_history` (
              `id` int(11) NOT NULL AUTO_INCREMENT,
              `user_id` int(11) DEFAULT NULL,
              `username_attempted` varchar(120) DEFAULT NULL,
              `status` varchar(32) NOT NULL,
              `ip_address` varchar(45) DEFAULT NULL,
              `user_agent` text DEFAULT NULL,
              `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
              PRIMARY KEY (`id`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
        " : "
            CREATE TABLE IF NOT EXISTS login_history (
              id INTEGER PRIMARY KEY AUTOINCREMENT,
              user_id INTEGER DEFAULT NULL,
              username_attempted TEXT DEFAULT NULL,
              status TEXT NOT NULL,
              ip_address TEXT DEFAULT NULL,
              user_agent TEXT DEFAULT NULL,
              created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
            );
        ",

        'user_2fa' => $isMysql ? "
            CREATE TABLE IF NOT EXISTS `user_2fa` (
              `id` int(11) NOT NULL AUTO_INCREMENT,
              `user_id` int(11) NOT NULL,
              `secret` varchar(128) NOT NULL,
              `enabled_at` datetime DEFAULT NULL,
              `recovery_codes` text DEFAULT NULL,
              `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
              PRIMARY KEY (`id`),
              UNIQUE KEY `user_id` (`user_id`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
        " : "
            CREATE TABLE IF NOT EXISTS user_2fa (
              id INTEGER PRIMARY KEY AUTOINCREMENT,
              user_id INTEGER NOT NULL UNIQUE,
              secret TEXT NOT NULL,
              enabled_at DATETIME DEFAULT NULL,
              recovery_codes TEXT DEFAULT NULL,
              created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
            );
        ",

        'email_verifications' => $isMysql ? "
            CREATE TABLE IF NOT EXISTS `email_verifications` (
              `id` int(11) NOT NULL AUTO_INCREMENT,
              `user_id` int(11) NOT NULL,
              `token_hash` varchar(255) NOT NULL,
              `expires_at` datetime NOT NULL,
              `verified_at` datetime DEFAULT NULL,
              `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
              PRIMARY KEY (`id`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
        " : "
            CREATE TABLE IF NOT EXISTS email_verifications (
              id INTEGER PRIMARY KEY AUTOINCREMENT,
              user_id INTEGER NOT NULL,
              token_hash TEXT NOT NULL,
              expires_at DATETIME NOT NULL,
              verified_at DATETIME DEFAULT NULL,
              created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
            );
        ",

        'schema_migrations' => $isMysql ? "
            CREATE TABLE IF NOT EXISTS `schema_migrations` (
              `id` int(11) NOT NULL AUTO_INCREMENT,
              `filename` varchar(255) NOT NULL,
              `version` varchar(100) DEFAULT NULL,
              `description` varchar(255) DEFAULT NULL,
              `applied_at` timestamp NOT NULL DEFAULT current_timestamp(),
              PRIMARY KEY (`id`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
        " : "
            CREATE TABLE IF NOT EXISTS schema_migrations (
              id INTEGER PRIMARY KEY AUTOINCREMENT,
              filename TEXT NOT NULL,
              version TEXT DEFAULT NULL,
              description TEXT DEFAULT NULL,
              applied_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
            );
        "
    ];

    foreach ($tableDDLs as $tblName => $ddl) {
        try {
            $pdo->exec($ddl);
            $results['actions'][] = "Ensured table $tblName";
        } catch (Exception $e) {
            $results['actions'][] = "Table $tblName note: " . $e->getMessage();
        }
    }

    // 2. Check existing columns in users table
    $existingCols = [];
    if ($isMysql) {
        $colStmt = $pdo->query("SHOW COLUMNS FROM users");
        while ($c = $colStmt->fetch(PDO::FETCH_ASSOC)) {
            $existingCols[strtolower($c['Field'])] = true;
        }
    } else {
        $colStmt = $pdo->query("PRAGMA table_info(users)");
        while ($c = $colStmt->fetch(PDO::FETCH_ASSOC)) {
            $existingCols[strtolower($c['name'])] = true;
        }
    }

    // Add failed_login_attempts if missing
    if (!isset($existingCols['failed_login_attempts'])) {
        try {
            $pdo->exec("ALTER TABLE users ADD COLUMN failed_login_attempts " . ($isMysql ? "INT DEFAULT 0" : "INTEGER DEFAULT 0"));
            $results['actions'][] = "Added failed_login_attempts column to users";
        } catch (Exception $e) {
            $results['actions'][] = "failed_login_attempts note: " . $e->getMessage();
        }
    }

    // Add locked_until if missing
    if (!isset($existingCols['locked_until'])) {
        try {
            $pdo->exec("ALTER TABLE users ADD COLUMN locked_until " . ($isMysql ? "DATETIME NULL" : "TEXT NULL"));
            $results['actions'][] = "Added locked_until column to users";
        } catch (Exception $e) {
            $results['actions'][] = "locked_until note: " . $e->getMessage();
        }
    }

    // Ensure schema_migrations has filename column
    try {
        $pdo->exec("ALTER TABLE schema_migrations ADD COLUMN filename " . ($isMysql ? "VARCHAR(255) NULL" : "TEXT NULL"));
        $results['actions'][] = "Added filename column to schema_migrations";
    } catch (Exception $e) {}
    try {
        $pdo->exec("UPDATE schema_migrations SET filename = version WHERE filename IS NULL AND version IS NOT NULL");
    } catch (Exception $e) {}

    // Clean up test duplicate packages visibility and ensure correct categories
    try {
        $pdo->exec("UPDATE packages SET visible = 0 WHERE id IN (6,7,8,9,10,11,12,13,14)");
        $pdo->exec("UPDATE packages SET category = 'business' WHERE id IN (4, 5)");
        $results['actions'][] = "Normalized package catalogue visibility";
    } catch (Exception $ePkg) {}

    // Never seed default passwords or overwrite accounts during bootstrap
    $results['actions'][] = "Skipped demo credential seeding (zero-default-password policy)";

    // 5. Seed default whatsapp_settings if empty
    try {
        $wStmt = $pdo->query("SELECT COUNT(*) FROM whatsapp_settings");
        if ((int)$wStmt->fetchColumn() === 0) {
            $envWaToken = (string)(getenv('WHATSAPP_VERIFY_TOKEN') ?: '');
            $wIns = $pdo->prepare("INSERT INTO whatsapp_settings (admin_phone, verify_token, is_active) VALUES (?, ?, 1)");
            $wIns->execute(['+8801700000000', $envWaToken]);
            $results['actions'][] = "Initialized whatsapp_settings (environment-supplied token policy)";
        }
    } catch (Exception $e) {
        $results['actions'][] = "WhatsApp seed note: " . $e->getMessage();
    }

    $results['status'] = 'SUCCESS';
} catch (Exception $ex) {
    $results['status'] = 'ERROR';
    $results['error'] = $ex->getMessage();
}

echo json_encode($results, JSON_PRETTY_PRINT);
