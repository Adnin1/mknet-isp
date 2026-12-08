<?php
declare(strict_types=1);

/**
 * MK Net ISP — Developer & CI CLI Database Schema Bootstrapper
 *
 * STRICT ARCHITECTURAL INVARIANT:
 * This script is intended SOLELY for isolated local development, unit tests, and CI pipelines via PHP CLI.
 * It must NEVER be executed from public HTTP requests or in production environments.
 */

if (php_sapi_name() !== 'cli') {
    http_response_code(403);
    die('Forbidden: Schema bootstrap is strictly prohibited via HTTP web requests.');
}

function _execute_mknet_dev_schema_bootstrap(PDO $pdo): void {
    if (php_sapi_name() !== 'cli') {
        if (function_exists('app_log')) {
            app_log('security', 'Blocked runtime DDL call from non-CLI SAPI: ' . ($_SERVER['REQUEST_URI'] ?? ''));
        }
        return;
    }

    if (!defined('MKNET_ALLOW_DEV_SCHEMA_BOOTSTRAP') || MKNET_ALLOW_DEV_SCHEMA_BOOTSTRAP !== true) {
        if (function_exists('app_log')) {
            app_log('security', 'Blocked _execute_mknet_dev_schema_bootstrap: MKNET_ALLOW_DEV_SCHEMA_BOOTSTRAP not asserted.');
        }
        return;
    }

    $env = defined('APP_ENV') ? strtolower((string)APP_ENV) : 'production';
    $allowedEnvs = ['local', 'development', 'dev', 'test', 'testing'];
    if (!in_array($env, $allowedEnvs, true)) {
        if (function_exists('app_log')) {
            app_log('security', "Blocked _execute_mknet_dev_schema_bootstrap in non-dev environment: {$env}");
        }
        return;
    }

    // Host & Database Name Allowlist Verification
    $driver = $pdo->getAttribute(PDO::ATTR_DRIVER_NAME);
    if ($driver === 'mysql') {
        try {
            $hostQuery = (string)$pdo->query("SELECT SUBSTRING_INDEX(USER(), '@', -1)")->fetchColumn();
            $allowedHosts = ['localhost', '127.0.0.1', '::1'];
            $isPrivateCiIp = ($env === 'testing' && filter_var($hostQuery, FILTER_VALIDATE_IP) !== false && filter_var($hostQuery, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) === false);
            if (!in_array($hostQuery, $allowedHosts, true) && !str_starts_with($hostQuery, '127.') && !$isPrivateCiIp) {
                $msg = "Blocked _execute_mknet_dev_schema_bootstrap on non-local database host user: {$hostQuery}";
                if (function_exists('app_log')) {
                    app_log('security', $msg);
                }
                if (basename(__FILE__) === basename($_SERVER['SCRIPT_FILENAME'] ?? '')) {
                    fwrite(STDERR, $msg . "\n");
                    exit(1);
                }
                return;
            }
            $dbName = (string)$pdo->query("SELECT DATABASE()")->fetchColumn();
            $allowedDbs = ['mknet_dev'];
            $isAllowedDb = in_array(strtolower($dbName), $allowedDbs, true)
                || str_starts_with(strtolower($dbName), 'mknet_test_')
                || str_starts_with(strtolower($dbName), 'mknet_ci_');
            if (!$isAllowedDb) {
                $msg = "Blocked _execute_mknet_dev_schema_bootstrap on unapproved database name: {$dbName}";
                if (function_exists('app_log')) {
                    app_log('security', $msg);
                }
                if (basename(__FILE__) === basename($_SERVER['SCRIPT_FILENAME'] ?? '')) {
                    fwrite(STDERR, $msg . "\n");
                    exit(1);
                }
                return;
            }
        } catch (Throwable $eDbCheck) {
            if (function_exists('app_log')) {
                app_log('security', 'Blocked _execute_mknet_dev_schema_bootstrap: DB identity check failed: ' . $eDbCheck->getMessage());
            }
            return;
        }
    }

    static $bootstrapped = false;
    if ($bootstrapped) return;
    $bootstrapped = true;

    try {
        // 1. site_content
        $pdo->exec("CREATE TABLE IF NOT EXISTS `site_content` (
          `id` INT AUTO_INCREMENT PRIMARY KEY,
          `content_key` VARCHAR(100) NOT NULL UNIQUE,
          `image_path` VARCHAR(255) NULL,
          `text_value` TEXT NULL,
          `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

        // 2. carousel_slides
        $pdo->exec("CREATE TABLE IF NOT EXISTS `carousel_slides` (
          `id` INT AUTO_INCREMENT PRIMARY KEY,
          `title` VARCHAR(150) NULL,
          `subtitle` VARCHAR(255) NULL,
          `image_path` VARCHAR(255) NOT NULL,
          `link_url` VARCHAR(255) NULL,
          `sort_order` INT NOT NULL DEFAULT 0,
          `active` TINYINT(1) NOT NULL DEFAULT 1,
          `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

        // 3. duration_plans
        $pdo->exec("CREATE TABLE IF NOT EXISTS `duration_plans` (
          `id` INT AUTO_INCREMENT PRIMARY KEY,
          `label` VARCHAR(50) NOT NULL,
          `days` INT NULL,
          `is_custom` TINYINT(1) NOT NULL DEFAULT 0,
          `min_custom_days` INT NOT NULL DEFAULT 1,
          `max_custom_days` INT NOT NULL DEFAULT 365,
          `discount_percent` DECIMAL(5,2) NOT NULL DEFAULT 0,
          `active` TINYINT(1) NOT NULL DEFAULT 1,
          `sort_order` INT NOT NULL DEFAULT 0,
          `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

        // 3b. Base users, packages, invoices, and schema_migrations tables for clean CI/dev databases
        $pdo->exec("CREATE TABLE IF NOT EXISTS `users` (
          `id` int(11) NOT NULL AUTO_INCREMENT,
          `full_name` varchar(100) DEFAULT NULL,
          `phone` varchar(20) DEFAULT NULL,
          `email` varchar(100) DEFAULT NULL,
          `username` varchar(50) DEFAULT NULL,
          `password` varchar(255) DEFAULT NULL,
          `package_id` int(11) DEFAULT NULL,
          `package_expires_at` date DEFAULT NULL,
          `package_speed_mbps` int(11) DEFAULT NULL,
          `ftp_link` varchar(255) DEFAULT NULL,
          `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
          `theme_preference` varchar(10) NOT NULL DEFAULT 'light',
          `loyalty_points` int(11) DEFAULT 0,
          `is_regular` tinyint(1) NOT NULL DEFAULT 0,
          `name` varchar(100) DEFAULT NULL,
          `account_status` varchar(20) NOT NULL DEFAULT 'active',
          `service_status` varchar(20) NOT NULL DEFAULT 'active',
          `balance` decimal(12,2) NOT NULL DEFAULT 0.00,
          `failed_login_attempts` int(11) DEFAULT 0,
          `locked_until` datetime DEFAULT NULL,
          PRIMARY KEY (`id`),
          UNIQUE KEY `email` (`email`),
          UNIQUE KEY `email_2` (`email`),
          UNIQUE KEY `email_3` (`email`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

        $pdo->exec("CREATE TABLE IF NOT EXISTS `bundles` (
          `id` int(11) NOT NULL AUTO_INCREMENT,
          `name` varchar(255) NOT NULL,
          `description` text DEFAULT NULL,
          `items` longtext NOT NULL,
          `price` decimal(10,2) DEFAULT NULL,
          `discount_percent` int(11) DEFAULT NULL,
          `visible` tinyint(1) NOT NULL DEFAULT 1,
          `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
          PRIMARY KEY (`id`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

        $pdo->exec("CREATE TABLE IF NOT EXISTS `site_menu` (
          `id` int(11) NOT NULL AUTO_INCREMENT,
          `title` varchar(100) DEFAULT NULL,
          `link` varchar(200) DEFAULT NULL,
          PRIMARY KEY (`id`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

        $pdo->exec("CREATE TABLE IF NOT EXISTS `admins` (
          `id` int(11) NOT NULL AUTO_INCREMENT,
          `username` varchar(50) NOT NULL,
          `password` varchar(255) DEFAULT NULL,
          `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
          `role` varchar(50) DEFAULT 'admin',
          `email` varchar(120) DEFAULT NULL,
          PRIMARY KEY (`id`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

        $pdo->exec("CREATE TABLE IF NOT EXISTS `employees` (
          `id` int(11) NOT NULL AUTO_INCREMENT,
          `name` varchar(100) DEFAULT NULL,
          `role` varchar(100) DEFAULT NULL,
          `email` varchar(120) DEFAULT NULL,
          `photo` varchar(200) DEFAULT NULL,
          PRIMARY KEY (`id`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

        $pdo->exec("CREATE TABLE IF NOT EXISTS `about` (
          `id` int(11) NOT NULL AUTO_INCREMENT,
          `title` varchar(255) DEFAULT NULL,
          `content` text DEFAULT NULL,
          `image` varchar(255) DEFAULT NULL,
          `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
          PRIMARY KEY (`id`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

        $pdo->exec("CREATE TABLE IF NOT EXISTS `ads` (
          `id` int(11) NOT NULL AUTO_INCREMENT,
          `title` varchar(255) DEFAULT NULL,
          `image` varchar(255) DEFAULT NULL,
          PRIMARY KEY (`id`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

        $pdo->exec("CREATE TABLE IF NOT EXISTS `coverage` (
          `id` int(11) NOT NULL AUTO_INCREMENT,
          `area` varchar(100) DEFAULT NULL,
          PRIMARY KEY (`id`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

        $pdo->exec("CREATE TABLE IF NOT EXISTS `coverage_areas` (
          `id` int(11) NOT NULL AUTO_INCREMENT,
          `district` varchar(100) DEFAULT NULL,
          `upazila` varchar(100) DEFAULT NULL,
          `status` varchar(50) NOT NULL DEFAULT 'active',
          `latitude` decimal(9,6) DEFAULT NULL,
          `longitude` decimal(9,6) DEFAULT NULL,
          `customers` int(11) DEFAULT 0,
          `upcoming_targets` text DEFAULT NULL,
          `sectors` int(11) DEFAULT 0,
          `homes` int(11) DEFAULT 0,
          `offices` int(11) DEFAULT 0,
          `present_status` text DEFAULT NULL,
          `updates` text DEFAULT NULL,
          `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
          PRIMARY KEY (`id`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

        $pdo->exec("CREATE TABLE IF NOT EXISTS `events` (
          `id` int(11) NOT NULL AUTO_INCREMENT,
          `event_name` varchar(100) DEFAULT NULL,
          `payload` longtext DEFAULT NULL,
          `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
          PRIMARY KEY (`id`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

        $pdo->exec("CREATE TABLE IF NOT EXISTS `network_status` (
          `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT,
          `area` varchar(100) NOT NULL,
          `uptime_percent` decimal(5,2) NOT NULL DEFAULT 99.90,
          `bandwidth_usage` int(10) UNSIGNED NOT NULL DEFAULT 0,
          `last_update` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
          PRIMARY KEY (`id`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

        $pdo->exec("CREATE TABLE IF NOT EXISTS `news` (
          `id` int(11) NOT NULL AUTO_INCREMENT,
          `title` varchar(255) NOT NULL,
          `content` text NOT NULL,
          `image` varchar(255) DEFAULT NULL,
          `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
          PRIMARY KEY (`id`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

        $pdo->exec("CREATE TABLE IF NOT EXISTS `news_events` (
          `id` int(11) NOT NULL AUTO_INCREMENT,
          `title` varchar(200) DEFAULT NULL,
          `content` text DEFAULT NULL,
          `event_date` date DEFAULT NULL,
          `image` varchar(255) DEFAULT NULL,
          `category` varchar(100) DEFAULT 'General',
          `location` varchar(255) DEFAULT NULL,
          PRIMARY KEY (`id`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

        $pdo->exec("CREATE TABLE IF NOT EXISTS `reviews` (
          `id` int(11) NOT NULL AUTO_INCREMENT,
          `user_name` varchar(100) DEFAULT NULL,
          `rating` int(11) DEFAULT NULL,
          `comment` text DEFAULT NULL,
          `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
          `package_id` int(11) DEFAULT NULL,
          `status` enum('pending','approved','rejected') NOT NULL DEFAULT 'pending',
          PRIMARY KEY (`id`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

        $pdo->exec("CREATE TABLE IF NOT EXISTS `settings` (
          `id` int(11) NOT NULL AUTO_INCREMENT,
          `sitename` varchar(255) DEFAULT NULL,
          `footer` varchar(255) DEFAULT NULL,
          `contact` varchar(255) DEFAULT NULL,
          `logo` varchar(255) DEFAULT NULL,
          `theme` varchar(50) DEFAULT NULL,
          `support_phone` varchar(20) DEFAULT NULL,
          `hotline` varchar(50) DEFAULT '16335 / 09678-123123',
          `bkash_number` varchar(30) DEFAULT '01700000000',
          `nagad_number` varchar(30) DEFAULT '01700000000',
          `active_theme` varchar(50) DEFAULT 'cyber_dark',
          `custom_css` text DEFAULT NULL,
          `logo_path` varchar(255) DEFAULT NULL,
          `favicon_path` varchar(255) DEFAULT NULL,
          `address` varchar(255) DEFAULT 'Police Plaza Concord, Gulshan 1, Dhaka',
          PRIMARY KEY (`id`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

        $pdo->exec("CREATE TABLE IF NOT EXISTS `team` (
          `id` int(11) NOT NULL AUTO_INCREMENT,
          `name` varchar(100) DEFAULT NULL,
          `role` varchar(100) DEFAULT NULL,
          `photo` varchar(255) DEFAULT NULL,
          `bio` text DEFAULT NULL,
          `designation` varchar(100) DEFAULT NULL,
          `linkedin` varchar(255) DEFAULT NULL,
          `facebook` varchar(255) DEFAULT NULL,
          `email` varchar(255) DEFAULT NULL,
          `phone` varchar(50) DEFAULT NULL,
          `join_date` timestamp NOT NULL DEFAULT current_timestamp(),
          `trainer` varchar(100) DEFAULT NULL,
          `twitter` varchar(255) DEFAULT NULL,
          PRIMARY KEY (`id`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

        $pdo->exec("CREATE TABLE IF NOT EXISTS `chatbot_rules` (
          `id` int(11) NOT NULL AUTO_INCREMENT,
          `keyword` varchar(100) DEFAULT NULL,
          `reply` text DEFAULT NULL,
          `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
          PRIMARY KEY (`id`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

        $pdo->exec("CREATE TABLE IF NOT EXISTS `usage_history` (
          `id` int(11) NOT NULL AUTO_INCREMENT,
          `user_id` int(11) DEFAULT NULL,
          `date` date DEFAULT NULL,
          `download_gb` float DEFAULT NULL,
          `upload_gb` float DEFAULT NULL,
          `min_speed_mbps` float DEFAULT NULL,
          `max_speed_mbps` float DEFAULT NULL,
          `downtime_seconds` int(11) DEFAULT NULL,
          `problems_count` int(11) DEFAULT NULL,
          PRIMARY KEY (`id`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

        $pdo->exec("CREATE TABLE IF NOT EXISTS `packages` (
          `id` int(11) NOT NULL AUTO_INCREMENT,
          `name` varchar(100) NOT NULL DEFAULT 'Standard',
          `speed_mbps` int(11) NOT NULL DEFAULT 20,
          `price` decimal(10,2) DEFAULT NULL,
          `price_bdt` int(11) NOT NULL DEFAULT 500,
          `duration_days` int(11) NOT NULL DEFAULT 30,
          `speed` varchar(50) NOT NULL DEFAULT '20Mbps',
          `description` text DEFAULT NULL,
          `data_cap` int(11) DEFAULT 0,
          `best_value` tinyint(1) DEFAULT 0,
          `slug` varchar(150) DEFAULT NULL,
          `image` varchar(255) DEFAULT NULL,
          `features` longtext DEFAULT NULL,
          `visible` tinyint(1) NOT NULL DEFAULT 1,
          `featured` tinyint(1) DEFAULT 0,
          `promo_price` decimal(10,2) DEFAULT NULL,
          `promo_start` datetime DEFAULT NULL,
          `promo_end` datetime DEFAULT NULL,
          `region` varchar(100) DEFAULT NULL,
          `billing_cycle` varchar(50) DEFAULT NULL,
          `trial_days` int(11) DEFAULT NULL,
          `order_index` int(11) NOT NULL DEFAULT 0,
          `category` enum('residential','business','enterprise') NOT NULL DEFAULT 'residential',
          `badge` varchar(30) NOT NULL DEFAULT 'none',
          PRIMARY KEY (`id`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

        $pdo->exec("CREATE TABLE IF NOT EXISTS `invoices` (
          `id` int(11) NOT NULL AUTO_INCREMENT,
          `user_id` int(11) DEFAULT NULL,
          `bundle_id` int(11) DEFAULT NULL,
          `package_id` int(11) DEFAULT NULL,
          `addons` longtext DEFAULT NULL,
          `amount` decimal(10,2) NOT NULL DEFAULT 500.00,
          `currency` varchar(10) DEFAULT 'BDT',
          `status` varchar(50) DEFAULT 'pending',
          `payment_method` varchar(50) DEFAULT 'manual_admin',
          `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
          `meta` longtext DEFAULT NULL,
          `duration_days` int(11) NOT NULL DEFAULT 30,
          PRIMARY KEY (`id`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

        $pdo->exec("CREATE TABLE IF NOT EXISTS `schema_migrations` (
          `id` int(11) NOT NULL AUTO_INCREMENT,
          `filename` varchar(255) NOT NULL,
          `version` varchar(100) DEFAULT NULL,
          `description` varchar(255) DEFAULT NULL,
          `applied_at` timestamp NOT NULL DEFAULT current_timestamp(),
          PRIMARY KEY (`id`),
          UNIQUE KEY `uniq_sm_filename` (`filename`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

        // 4. Ensure `packages` columns exist
        $cols = $pdo->query("SHOW COLUMNS FROM `packages`")->fetchAll(PDO::FETCH_COLUMN);
        if (!in_array('category', $cols)) {
            $pdo->exec("ALTER TABLE `packages` ADD COLUMN `category` ENUM('residential','business','enterprise') NOT NULL DEFAULT 'residential'");
        }
        if (!in_array('price_bdt', $cols)) {
            $pdo->exec("ALTER TABLE `packages` ADD COLUMN `price_bdt` INT UNSIGNED NOT NULL DEFAULT 0");
        }
        if (!in_array('price', $cols)) {
            $pdo->exec("ALTER TABLE `packages` ADD COLUMN `price` DECIMAL(10,2) NOT NULL DEFAULT 0.00");
        }
        if (!in_array('visible', $cols)) {
            $pdo->exec("ALTER TABLE `packages` ADD COLUMN `visible` TINYINT(1) NOT NULL DEFAULT 1");
        }
        if (!in_array('features', $cols)) {
            $pdo->exec("ALTER TABLE `packages` ADD COLUMN `features` LONGTEXT NULL");
        }
        if (!in_array('badge', $cols)) {
            $pdo->exec("ALTER TABLE `packages` ADD COLUMN `badge` VARCHAR(30) NOT NULL DEFAULT 'none'");
        }

        // 5. Ensure tickets and ticket_messages exist
        $pdo->exec("CREATE TABLE IF NOT EXISTS `tickets` (
          `id` INT AUTO_INCREMENT PRIMARY KEY,
          `user_id` INT NOT NULL,
          `subject` VARCHAR(200) NOT NULL,
          `department` ENUM('technical','billing','sales','general') NOT NULL DEFAULT 'general',
          `priority` ENUM('low','medium','high','urgent') NOT NULL DEFAULT 'medium',
          `status` ENUM('open','in_progress','waiting_customer','resolved','closed') NOT NULL DEFAULT 'open',
          `assigned_admin_id` INT NULL,
          `sla_due_at` DATETIME NULL,
          `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
          `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
          `closed_at` DATETIME NULL
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

        $pdo->exec("CREATE TABLE IF NOT EXISTS `ticket_messages` (
          `id` INT AUTO_INCREMENT PRIMARY KEY,
          `ticket_id` INT NOT NULL,
          `sender_type` ENUM('customer','admin') NOT NULL,
          `sender_id` INT NOT NULL,
          `message` TEXT NOT NULL,
          `is_internal_note` TINYINT(1) NOT NULL DEFAULT 0,
          `attachment_path` VARCHAR(255) NULL,
          `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

        // 6. Ensure `invoices` table and duration_days exist
        $pdo->exec("CREATE TABLE IF NOT EXISTS `invoices` (
          `id` INT AUTO_INCREMENT PRIMARY KEY,
          `user_id` INT NOT NULL,
          `package_id` INT NULL,
          `bundle_id` INT NULL,
          `duration_days` INT NULL DEFAULT 30,
          `amount` DECIMAL(10,2) NOT NULL,
          `currency` VARCHAR(10) NOT NULL DEFAULT 'BDT',
          `status` ENUM('pending','paid','cancelled','failed') NOT NULL DEFAULT 'pending',
          `payment_method` VARCHAR(50) NULL,
          `trx_id` VARCHAR(100) NULL,
          `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

        // 7. Loyalty Points
        $pdo->exec("CREATE TABLE IF NOT EXISTS `loyalty_points` (
          `id` INT AUTO_INCREMENT PRIMARY KEY,
          `user_id` INT NOT NULL UNIQUE,
          `points` INT NOT NULL DEFAULT 100,
          `tier` ENUM('Bronze','Silver','Gold','Platinum') NOT NULL DEFAULT 'Bronze',
          `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

        // 8. Referrals Engine
        $pdo->exec("CREATE TABLE IF NOT EXISTS `referrals` (
          `id` INT AUTO_INCREMENT PRIMARY KEY,
          `referrer_user_id` INT NOT NULL,
          `referred_email` VARCHAR(150) NOT NULL,
          `referral_code` VARCHAR(50) NOT NULL,
          `status` ENUM('pending','completed') NOT NULL DEFAULT 'pending',
          `reward_points` INT NOT NULL DEFAULT 500,
          `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

        // 9. Network Incidents
        $pdo->exec("CREATE TABLE IF NOT EXISTS `network_incidents` (
          `id` INT AUTO_INCREMENT PRIMARY KEY,
          `pop_name` VARCHAR(100) NOT NULL,
          `region` VARCHAR(100) NOT NULL,
          `incident_type` ENUM('maintenance','fiber_cut','hardware','operational') NOT NULL DEFAULT 'operational',
          `status` ENUM('operational','degraded','outage','scheduled') NOT NULL DEFAULT 'operational',
          `estimated_recovery` VARCHAR(100) NULL DEFAULT 'Operational',
          `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

        // 10. Chatbot rules
        $pdo->exec("CREATE TABLE IF NOT EXISTS `chatbot_rules` (
          `id` INT AUTO_INCREMENT PRIMARY KEY,
          `trigger_keywords` VARCHAR(255) NOT NULL,
          `bot_response` TEXT NOT NULL,
          `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

        // 11. Addons
        $pdo->exec("CREATE TABLE IF NOT EXISTS `addons` (
          `id` INT AUTO_INCREMENT PRIMARY KEY,
          `name` VARCHAR(100) NOT NULL,
          `price` DECIMAL(10,2) NOT NULL,
          `description` VARCHAR(255) NULL,
          `icon` VARCHAR(50) DEFAULT 'box',
          `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

        // 12. Payment transactions
        $pdo->exec("CREATE TABLE IF NOT EXISTS `payment_transactions` (
          `id` INT AUTO_INCREMENT PRIMARY KEY,
          `invoice_id` INT NOT NULL,
          `user_id` INT NOT NULL,
          `gateway` VARCHAR(50) NOT NULL,
          `trx_id` VARCHAR(100) NULL,
          `sender_number` VARCHAR(30) NULL,
          `amount` DECIMAL(10,2) NOT NULL,
          `status` ENUM('pending','approved','rejected','failed') NOT NULL DEFAULT 'pending',
          `raw_response` TEXT NULL,
          `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

        // 13. Settings
        $pdo->exec("CREATE TABLE IF NOT EXISTS `settings` (
          `id` INT AUTO_INCREMENT PRIMARY KEY,
          `site_name` VARCHAR(100) NOT NULL DEFAULT 'MK Net ISP',
          `hotline` VARCHAR(50) DEFAULT 'Online Helpdesk (9 AM – 10 PM)',
          `email` VARCHAR(120) DEFAULT 'support@mknet.lovestoblog.com',
          `address` VARCHAR(255) DEFAULT 'Dhaka, Bangladesh',
          `bkash_number` VARCHAR(30) DEFAULT '01700000000',
          `nagad_number` VARCHAR(30) DEFAULT '01700000000',
          `active_theme` VARCHAR(50) DEFAULT 'cyber_dark',
          `custom_css` TEXT NULL,
          `logo_path` VARCHAR(255) NULL,
          `favicon_path` VARCHAR(255) NULL,
          `bg_image_path` VARCHAR(255) NULL,
          `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

        // 14. Login attempts (RateLimiter)
        $isSqliteDriver = ($pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'sqlite');
        if ($isSqliteDriver) {
            $pdo->exec("CREATE TABLE IF NOT EXISTS login_attempts (
              id INTEGER PRIMARY KEY AUTOINCREMENT,
              identifier TEXT NOT NULL UNIQUE,
              attempt_count INTEGER NOT NULL DEFAULT 0,
              first_attempt_at DATETIME DEFAULT CURRENT_TIMESTAMP,
              locked_until DATETIME NULL
            )");
        } else {
            $pdo->exec("CREATE TABLE IF NOT EXISTS `login_attempts` (
              `id` INT AUTO_INCREMENT PRIMARY KEY,
              `identifier` VARCHAR(191) NOT NULL UNIQUE,
              `attempt_count` INT NOT NULL DEFAULT 0,
              `first_attempt_at` DATETIME DEFAULT CURRENT_TIMESTAMP,
              `locked_until` DATETIME NULL
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
        }

    } catch (Throwable $t) {
        if (function_exists('app_log')) {
            app_log('db_schema', 'Auto schema bootstrap error: ' . $t->getMessage());
        }
        if (basename(__FILE__) === basename($_SERVER['SCRIPT_FILENAME'] ?? '')) {
            fwrite(STDERR, 'Bootstrap SQL error: ' . $t->getMessage() . "\n");
            exit(1);
        }
    }
}

if (php_sapi_name() === 'cli' && basename(__FILE__) === basename($_SERVER['SCRIPT_FILENAME'] ?? '')) {
    if (!defined('MKNET_ALLOW_DEV_SCHEMA_BOOTSTRAP')) {
        define('MKNET_ALLOW_DEV_SCHEMA_BOOTSTRAP', true);
    }
    require_once __DIR__ . '/../config.php';
    echo "Executing developer CLI schema bootstrap...\n";
    _execute_mknet_dev_schema_bootstrap($pdo);
    echo "Bootstrap completed successfully.\n";
}
