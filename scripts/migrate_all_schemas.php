<?php
declare(strict_types=1);

if (php_sapi_name() !== 'cli') {
    http_response_code(403);
    exit("Access Denied: This operational schema synchronization script may only be executed via the CLI interface.\n");
}

require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../includes/lib/MigrationRunner.php';
global $pdo;

use MKNet\Lib\MigrationRunner;

echo "=========================================================" . PHP_EOL;
echo "  MK NET COMPREHENSIVE DUAL-DATABASE SCHEMA SYNCHRONIZER " . PHP_EOL;
echo "=========================================================" . PHP_EOL;

function run_ddl_suite(PDO $db, string $label) {
    $driver = $db->getAttribute(PDO::ATTR_DRIVER_NAME);
    $isMysql = ($driver === 'mysql');
    echo PHP_EOL . ">>> Running Schema Synchronization on [$label] ($driver)..." . PHP_EOL;

    $tables = [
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
              PRIMARY KEY (`id`),
              KEY `dest_purpose` (`destination`, `purpose`)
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
              PRIMARY KEY (`id`),
              KEY `selector` (`selector`),
              KEY `user_id` (`user_id`)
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
              PRIMARY KEY (`id`),
              KEY `user_id` (`user_id`)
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
              PRIMARY KEY (`id`),
              KEY `user_id` (`user_id`)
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
              `version` varchar(100) NOT NULL,
              `description` varchar(255) DEFAULT NULL,
              `applied_at` timestamp NOT NULL DEFAULT current_timestamp(),
              PRIMARY KEY (`id`),
              UNIQUE KEY `version` (`version`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
        " : "
            CREATE TABLE IF NOT EXISTS schema_migrations (
              id INTEGER PRIMARY KEY AUTOINCREMENT,
              version TEXT NOT NULL UNIQUE,
              description TEXT DEFAULT NULL,
              applied_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
            );
        ",

        'admins' => $isMysql ? "
            CREATE TABLE IF NOT EXISTS `admins` (
              `id` int(11) NOT NULL AUTO_INCREMENT,
              `username` varchar(50) NOT NULL,
              `password` varchar(255) DEFAULT NULL,
              `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
              `role` varchar(50) DEFAULT 'admin',
              `email` varchar(120) DEFAULT NULL,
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
              email TEXT DEFAULT NULL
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

        'loyalty_points' => $isMysql ? "
            CREATE TABLE IF NOT EXISTS `loyalty_points` (
              `id` int(11) NOT NULL AUTO_INCREMENT,
              `user_id` int(11) NOT NULL,
              `points` int(11) NOT NULL DEFAULT 0,
              `last_updated` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
              PRIMARY KEY (`id`),
              UNIQUE KEY `user_id` (`user_id`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
        " : "
            CREATE TABLE IF NOT EXISTS loyalty_points (
              id INTEGER PRIMARY KEY AUTOINCREMENT,
              user_id INTEGER NOT NULL UNIQUE,
              points INTEGER NOT NULL DEFAULT 0,
              last_updated TIMESTAMP DEFAULT CURRENT_TIMESTAMP
            );
        ",

        'network_incidents' => $isMysql ? "
            CREATE TABLE IF NOT EXISTS `network_incidents` (
              `id` int(11) NOT NULL AUTO_INCREMENT,
              `title` varchar(255) NOT NULL,
              `description` text DEFAULT NULL,
              `status` varchar(50) NOT NULL DEFAULT 'investigating',
              `impact_level` varchar(50) NOT NULL DEFAULT 'minor',
              `area` varchar(120) DEFAULT 'Dhaka Backbone',
              `started_at` datetime NOT NULL DEFAULT current_timestamp(),
              `resolved_at` datetime DEFAULT NULL,
              PRIMARY KEY (`id`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
        " : "
            CREATE TABLE IF NOT EXISTS network_incidents (
              id INTEGER PRIMARY KEY AUTOINCREMENT,
              title TEXT NOT NULL,
              description TEXT DEFAULT NULL,
              status TEXT NOT NULL DEFAULT 'investigating',
              impact_level TEXT NOT NULL DEFAULT 'minor',
              area TEXT DEFAULT 'Dhaka Backbone',
              started_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
              resolved_at DATETIME DEFAULT NULL
            );
        ",

        'addons' => $isMysql ? "
            CREATE TABLE IF NOT EXISTS `addons` (
              `id` int(11) NOT NULL AUTO_INCREMENT,
              `name` varchar(100) NOT NULL,
              `price_bdt` int(11) NOT NULL,
              `description` text DEFAULT NULL,
              `active` tinyint(1) NOT NULL DEFAULT 1,
              PRIMARY KEY (`id`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
        " : "
            CREATE TABLE IF NOT EXISTS addons (
              id INTEGER PRIMARY KEY AUTOINCREMENT,
              name TEXT NOT NULL,
              price_bdt INTEGER NOT NULL,
              description TEXT DEFAULT NULL,
              active INTEGER NOT NULL DEFAULT 1
            );
        ",

        'user_addons' => $isMysql ? "
            CREATE TABLE IF NOT EXISTS `user_addons` (
              `id` int(11) NOT NULL AUTO_INCREMENT,
              `user_id` int(11) NOT NULL,
              `addon_id` int(11) NOT NULL,
              `activated_at` timestamp NOT NULL DEFAULT current_timestamp(),
              PRIMARY KEY (`id`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
        " : "
            CREATE TABLE IF NOT EXISTS user_addons (
              id INTEGER PRIMARY KEY AUTOINCREMENT,
              user_id INTEGER NOT NULL,
              addon_id INTEGER NOT NULL,
              activated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
            );
        ",

        'community_posts' => $isMysql ? "
            CREATE TABLE IF NOT EXISTS `community_posts` (
              `id` int(11) NOT NULL AUTO_INCREMENT,
              `user_id` int(11) NOT NULL,
              `title` varchar(255) NOT NULL,
              `content` text NOT NULL,
              `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
              PRIMARY KEY (`id`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
        " : "
            CREATE TABLE IF NOT EXISTS community_posts (
              id INTEGER PRIMARY KEY AUTOINCREMENT,
              user_id INTEGER NOT NULL,
              title TEXT NOT NULL,
              content TEXT NOT NULL,
              created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
            );
        ",

        'community_comments' => $isMysql ? "
            CREATE TABLE IF NOT EXISTS `community_comments` (
              `id` int(11) NOT NULL AUTO_INCREMENT,
              `post_id` int(11) NOT NULL,
              `user_id` int(11) NOT NULL,
              `comment` text NOT NULL,
              `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
              PRIMARY KEY (`id`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
        " : "
            CREATE TABLE IF NOT EXISTS community_comments (
              id INTEGER PRIMARY KEY AUTOINCREMENT,
              post_id INTEGER NOT NULL,
              user_id INTEGER NOT NULL,
              comment TEXT NOT NULL,
              created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
            );
        ",

        'ticket_messages' => $isMysql ? "
            CREATE TABLE IF NOT EXISTS `ticket_messages` (
              `id` int(11) NOT NULL AUTO_INCREMENT,
              `ticket_id` int(11) NOT NULL,
              `sender_type` varchar(20) NOT NULL DEFAULT 'user',
              `sender_id` int(11) NOT NULL,
              `message` text NOT NULL,
              `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
              PRIMARY KEY (`id`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
        " : "
            CREATE TABLE IF NOT EXISTS ticket_messages (
              id INTEGER PRIMARY KEY AUTOINCREMENT,
              ticket_id INTEGER NOT NULL,
              sender_type TEXT NOT NULL DEFAULT 'user',
              sender_id INTEGER NOT NULL,
              message TEXT NOT NULL,
              created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
            );
        ",

        'payment_reconciliations' => $isMysql ? "
            CREATE TABLE IF NOT EXISTS `payment_reconciliations` (
              `id` int(11) NOT NULL AUTO_INCREMENT,
              `invoice_id` int(11) NOT NULL,
              `user_id` int(11) NOT NULL,
              `payment_transaction_id` int(11) DEFAULT NULL,
              `gateway` varchar(50) NOT NULL,
              `gateway_txn_id` varchar(100) NOT NULL,
              `amount` decimal(12,2) NOT NULL,
              `currency` varchar(10) NOT NULL DEFAULT 'BDT',
              `reconciliation_reason` varchar(100) NOT NULL DEFAULT 'late_payment_after_settlement',
              `reconciliation_status` enum('pending_review','refund_pending','refunded','credit_applied','rejected') NOT NULL DEFAULT 'pending_review',
              `provider_payload` longtext DEFAULT NULL,
              `admin_notes` text DEFAULT NULL,
              `resolved_by_admin_id` int(11) DEFAULT NULL,
              `resolved_at` datetime DEFAULT NULL,
              `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
              `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
              PRIMARY KEY (`id`),
              UNIQUE KEY `uq_reconcil_gw_trx` (`gateway`, `gateway_txn_id`),
              KEY `idx_reconcil_invoice` (`invoice_id`),
              KEY `idx_reconcil_user` (`user_id`),
              KEY `idx_reconcil_status` (`reconciliation_status`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
        " : "
            CREATE TABLE IF NOT EXISTS payment_reconciliations (
              id INTEGER PRIMARY KEY AUTOINCREMENT,
              invoice_id INTEGER NOT NULL,
              user_id INTEGER NOT NULL,
              payment_transaction_id INTEGER DEFAULT NULL,
              gateway TEXT NOT NULL,
              gateway_txn_id TEXT NOT NULL,
              amount REAL NOT NULL,
              currency TEXT NOT NULL DEFAULT 'BDT',
              reconciliation_reason TEXT NOT NULL DEFAULT 'late_payment_after_settlement',
              reconciliation_status TEXT NOT NULL DEFAULT 'pending_review',
              provider_payload TEXT DEFAULT NULL,
              admin_notes TEXT DEFAULT NULL,
              resolved_by_admin_id INTEGER DEFAULT NULL,
              resolved_at DATETIME DEFAULT NULL,
              created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
              updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
              UNIQUE(gateway, gateway_txn_id)
            );
        "
    ];

    foreach ($tables as $name => $ddl) {
        try {
            $db->exec($ddl);
            echo "  ✓ Table '$name' synchronized." . PHP_EOL;
        } catch (Exception $e) {
            echo "  ✗ Error creating table '$name': " . $e->getMessage() . PHP_EOL;
        }
    }

    // Preserve existing admin accounts; never overwrite or seed default passwords
    echo "  ✓ Admin accounts preserved (zero-default-password policy)." . PHP_EOL;

    // Seed default whatsapp_settings if empty
    try {
        $wStmt = $db->query("SELECT COUNT(*) FROM whatsapp_settings");
        if ((int)$wStmt->fetchColumn() === 0) {
            $envWaToken = (string)(getenv('WHATSAPP_VERIFY_TOKEN') ?: '');
            $wIns = $db->prepare("INSERT INTO whatsapp_settings (admin_phone, verify_token, is_active) VALUES (?, ?, 1)");
            $wIns->execute(['+8801700000000', $envWaToken]);
            echo "  ✓ Initialized whatsapp_settings (no hardcoded default token)." . PHP_EOL;
        }
    } catch (Exception $e) {
        echo "  ! WhatsApp settings seed note: " . $e->getMessage() . PHP_EOL;
    }

    // Seed sample coupon if empty
    try {
        $cStmt = $db->query("SELECT COUNT(*) FROM coupons");
        if ((int)$cStmt->fetchColumn() === 0) {
            $db->exec("INSERT INTO coupons (code, type, value, min_amount, max_uses, active) VALUES ('MKFIBER20', 'percentage', 20.0, 500.0, 500, 1)");
            echo "  ✓ Seeded sample coupon MKFIBER20." . PHP_EOL;
        }
    } catch (Exception $e) {
        echo "  ! Coupons seed note: " . $e->getMessage() . PHP_EOL;
    }
}

function run_versioned_migrations(PDO $db, string $label): void {
    MigrationRunner::run($db, $label, false);
}

// 1. Run on Active Connection (MySQL)
run_ddl_suite($pdo, "Active Primary Database (" . $pdo->getAttribute(PDO::ATTR_DRIVER_NAME) . ")");
run_versioned_migrations($pdo, "Active Primary Database (" . $pdo->getAttribute(PDO::ATTR_DRIVER_NAME) . ")");

// 2. Standalone SQLite (Local Development & Test Lane Only — Strictly Disabled in Production)
if ((!defined('APP_ENV') || APP_ENV !== 'production') && mknet_env('DB_ALLOW_SQLITE_FALLBACK') === '1' && extension_loaded('pdo_sqlite')) {
    $sqliteFile = __DIR__ . '/../storage/database/mknet.sqlite';
    $sqliteDir = dirname($sqliteFile);
    if (!is_dir($sqliteDir)) @mkdir($sqliteDir, 0777, true);
    try {
        $sPdo = new PDO("sqlite:" . $sqliteFile, null, null, [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC
        ]);
        run_ddl_suite($sPdo, "Standalone SQLite ($sqliteFile)");
        echo PHP_EOL . "  ✓ SQLite local development schema synchronized." . PHP_EOL;
    } catch (Throwable $eSqlite) {
        echo PHP_EOL . "  ! SQLite local sync note: " . $eSqlite->getMessage() . PHP_EOL;
    }
}

echo PHP_EOL . "=========================================================" . PHP_EOL;
echo "  ✓ SCHEMA SYNCHRONIZATION AND MIGRATIONS COMPLETED!" . PHP_EOL;
echo "=========================================================" . PHP_EOL;
