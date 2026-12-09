<?php
declare(strict_types=1);

/**
 * scripts/bootstrap_ci_test_db.php
 *
 * Self-contained, deterministic CLI-only database schema & synthetic fixture bootstrapper
 * for isolated local/CI 30-suite execution.
 *
 * STRICT INVARIANT:
 * - CLI SAPI only (HTTP returns 403).
 * - Non-production environments only (local, development, dev, test, testing, ci).
 * - Localhost / 127.0.0.1 / ::1 and approved test DB names only.
 * - Zero production SQL dumps or real customer/admin credentials.
 */

if (php_sapi_name() !== 'cli' && PHP_SAPI !== 'cli') {
    http_response_code(403);
    die('Forbidden: CLI execution only.');
}

$env = strtolower((string)(getenv('APP_ENV') ?: getenv('MKNET_ENV') ?: ''));
$allowedEnvs = ['local', 'development', 'dev', 'test', 'testing', 'ci'];
if (!in_array($env, $allowedEnvs, true)) {
    fwrite(STDERR, "Refusing CI DB bootstrap in non-test environment: '{$env}'\n");
    exit(1);
}

$dbHost = (string)(getenv('DB_HOST') ?: '127.0.0.1');
$dbPort = (string)(getenv('DB_PORT') ?: '3306');
$dbName = (string)(getenv('DB_NAME') ?: 'mknet');
$dbUser = (string)(getenv('DB_USER') ?: 'root');
$dbPass = (string)(getenv('DB_PASS') !== false ? getenv('DB_PASS') : '');

$allowedHosts = ['127.0.0.1', 'localhost', '::1'];
if (!in_array(strtolower($dbHost), $allowedHosts, true)) {
    fwrite(STDERR, "Refusing CI DB bootstrap on non-local host: '{$dbHost}'\n");
    exit(1);
}

$lowerDb = strtolower($dbName);
$isAllowedDb = in_array($lowerDb, ['mknet', 'mknet_dev'], true)
    || str_starts_with($lowerDb, 'mknet_test_')
    || str_starts_with($lowerDb, 'mknet_ci_');
if (!$isAllowedDb) {
    fwrite(STDERR, "Refusing CI DB bootstrap on unapproved DB name: '{$dbName}'\n");
    exit(1);
}

$resetDb = in_array('--reset', $argv ?? [], true);

$dsnServer = "mysql:host={$dbHost};port={$dbPort};charset=utf8mb4";
$pdo = new PDO($dsnServer, $dbUser, $dbPass, [
    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
]);

if ($resetDb) {
    $pdo->exec("DROP DATABASE IF EXISTS `{$dbName}`");
    $pdo->exec("CREATE DATABASE `{$dbName}` CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci");
} else {
    $pdo->exec("CREATE DATABASE IF NOT EXISTS `{$dbName}` CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci");
}
$pdo->exec("USE `{$dbName}`");

// Base schema tables required prior to running migrations/*.sql
$baseDdls = [
    "CREATE TABLE IF NOT EXISTS `users` (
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
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
    "CREATE TABLE IF NOT EXISTS `bundles` (
      `id` int(11) NOT NULL AUTO_INCREMENT,
      `name` varchar(255) NOT NULL,
      `description` text DEFAULT NULL,
      `items` longtext NOT NULL,
      `price` decimal(10,2) DEFAULT NULL,
      `discount_percent` int(11) DEFAULT NULL,
      `visible` tinyint(1) NOT NULL DEFAULT 1,
      `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
      PRIMARY KEY (`id`)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
    "CREATE TABLE IF NOT EXISTS `site_menu` (
      `id` int(11) NOT NULL AUTO_INCREMENT,
      `title` varchar(100) DEFAULT NULL,
      `link` varchar(200) DEFAULT NULL,
      PRIMARY KEY (`id`)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
    "CREATE TABLE IF NOT EXISTS `admins` (
      `id` int(11) NOT NULL AUTO_INCREMENT,
      `username` varchar(50) NOT NULL,
      `password` varchar(255) DEFAULT NULL,
      `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
      `role` varchar(50) DEFAULT 'admin',
      `email` varchar(120) DEFAULT NULL,
      PRIMARY KEY (`id`)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
    "CREATE TABLE IF NOT EXISTS `employees` (
      `id` int(11) NOT NULL AUTO_INCREMENT,
      `name` varchar(100) DEFAULT NULL,
      `role` varchar(100) DEFAULT NULL,
      `email` varchar(120) DEFAULT NULL,
      `photo` varchar(200) DEFAULT NULL,
      PRIMARY KEY (`id`)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
    "CREATE TABLE IF NOT EXISTS `about` (
      `id` int(11) NOT NULL AUTO_INCREMENT,
      `title` varchar(255) DEFAULT NULL,
      `content` text DEFAULT NULL,
      PRIMARY KEY (`id`)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
    "CREATE TABLE IF NOT EXISTS `ads` (
      `id` int(11) NOT NULL AUTO_INCREMENT,
      `title` varchar(200) DEFAULT NULL,
      `image` varchar(255) DEFAULT NULL,
      `link` varchar(255) DEFAULT NULL,
      `active` tinyint(1) NOT NULL DEFAULT 1,
      PRIMARY KEY (`id`)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
    "CREATE TABLE IF NOT EXISTS `coverage` (
      `id` int(11) NOT NULL AUTO_INCREMENT,
      `area` varchar(100) DEFAULT NULL,
      `details` text DEFAULT NULL,
      PRIMARY KEY (`id`)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
    "CREATE TABLE IF NOT EXISTS `coverage_areas` (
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
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
    "CREATE TABLE IF NOT EXISTS `events` (
      `id` int(11) NOT NULL AUTO_INCREMENT,
      `title` varchar(200) DEFAULT NULL,
      `description` text DEFAULT NULL,
      `event_date` date DEFAULT NULL,
      PRIMARY KEY (`id`)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
    "CREATE TABLE IF NOT EXISTS `network_status` (
      `id` int(11) NOT NULL AUTO_INCREMENT,
      `node_name` varchar(100) DEFAULT NULL,
      `status` varchar(50) DEFAULT 'operational',
      `latency_ms` int(11) DEFAULT 5,
      `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
      PRIMARY KEY (`id`)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
    "CREATE TABLE IF NOT EXISTS `news` (
      `id` int(11) NOT NULL AUTO_INCREMENT,
      `title` varchar(200) DEFAULT NULL,
      `body` text DEFAULT NULL,
      `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
      PRIMARY KEY (`id`)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
    "CREATE TABLE IF NOT EXISTS `news_events` (
      `id` int(11) NOT NULL AUTO_INCREMENT,
      `title` varchar(200) DEFAULT NULL,
      `content` text DEFAULT NULL,
      `published_at` timestamp NOT NULL DEFAULT current_timestamp(),
      PRIMARY KEY (`id`)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
    "CREATE TABLE IF NOT EXISTS `reviews` (
      `id` int(11) NOT NULL AUTO_INCREMENT,
      `author_name` varchar(100) DEFAULT NULL,
      `rating` int(11) DEFAULT 5,
      `comment` text DEFAULT NULL,
      `avatar` varchar(255) DEFAULT NULL,
      `approved` tinyint(1) NOT NULL DEFAULT 1,
      PRIMARY KEY (`id`)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
    "CREATE TABLE IF NOT EXISTS `settings` (
      `id` INT AUTO_INCREMENT PRIMARY KEY,
      `site_name` VARCHAR(100) NOT NULL DEFAULT 'MK Net ISP',
      `hotline` VARCHAR(50) DEFAULT 'Online Helpdesk (9 AM - 10 PM)',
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
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
    "CREATE TABLE IF NOT EXISTS `team` (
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
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
    "CREATE TABLE IF NOT EXISTS `chatbot_rules` (
      `id` int(11) NOT NULL AUTO_INCREMENT,
      `keyword` varchar(100) DEFAULT NULL,
      `reply` text DEFAULT NULL,
      `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
      PRIMARY KEY (`id`)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
    "CREATE TABLE IF NOT EXISTS `usage_history` (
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
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
    "CREATE TABLE IF NOT EXISTS `packages` (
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
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
    "CREATE TABLE IF NOT EXISTS `invoices` (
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
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
    "CREATE TABLE IF NOT EXISTS `schema_migrations` (
      `id` int(11) NOT NULL AUTO_INCREMENT,
      `filename` varchar(255) NOT NULL,
      `version` varchar(100) DEFAULT NULL,
      `description` varchar(255) DEFAULT NULL,
      `applied_at` timestamp NOT NULL DEFAULT current_timestamp(),
      PRIMARY KEY (`id`),
      UNIQUE KEY `uniq_sm_filename` (`filename`)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
    "CREATE TABLE IF NOT EXISTS `tickets` (
      `id` int(11) NOT NULL AUTO_INCREMENT,
      `user_id` int(11) DEFAULT NULL,
      `subject` varchar(200) DEFAULT NULL,
      `status` varchar(50) DEFAULT 'open',
      `priority` varchar(30) DEFAULT 'normal',
      `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
      PRIMARY KEY (`id`)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
    "CREATE TABLE IF NOT EXISTS `ticket_messages` (
      `id` int(11) NOT NULL AUTO_INCREMENT,
      `ticket_id` int(11) NOT NULL,
      `sender_type` varchar(20) DEFAULT 'user',
      `message` text NOT NULL,
      `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
      PRIMARY KEY (`id`)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
    "CREATE TABLE IF NOT EXISTS `notifications` (
      `id` int(11) NOT NULL AUTO_INCREMENT,
      `user_id` int(11) DEFAULT NULL,
      `title` varchar(200) DEFAULT NULL,
      `message` text DEFAULT NULL,
      `is_read` tinyint(1) NOT NULL DEFAULT 0,
      `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
      PRIMARY KEY (`id`)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
    "CREATE TABLE IF NOT EXISTS `payment_gateways` (
      `id` int(11) NOT NULL AUTO_INCREMENT,
      `name` varchar(50) NOT NULL,
      `enabled` tinyint(1) NOT NULL DEFAULT 0,
      `config` longtext DEFAULT NULL,
      PRIMARY KEY (`id`),
      UNIQUE KEY `uniq_pg_name` (`name`)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
    "CREATE TABLE IF NOT EXISTS `audit_logs` (
      `id` int(11) NOT NULL AUTO_INCREMENT,
      `actor_type` varchar(30) DEFAULT NULL,
      `actor_id` int(11) DEFAULT NULL,
      `action` varchar(100) NOT NULL,
      `details` text DEFAULT NULL,
      `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
      PRIMARY KEY (`id`)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
    "CREATE TABLE IF NOT EXISTS `login_attempts` (
      `id` INT AUTO_INCREMENT PRIMARY KEY,
      `identifier` VARCHAR(191) NOT NULL UNIQUE,
      `attempt_count` INT NOT NULL DEFAULT 0,
      `first_attempt_at` DATETIME DEFAULT CURRENT_TIMESTAMP,
      `locked_until` DATETIME NULL
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
    "CREATE TABLE IF NOT EXISTS `payment_transactions` (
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
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
    "CREATE TABLE IF NOT EXISTS `addons` (
      `id` int(11) NOT NULL AUTO_INCREMENT,
      `name` varchar(120) NOT NULL,
      `description` text DEFAULT NULL,
      `price` decimal(10,2) NOT NULL DEFAULT 0.00,
      `active` tinyint(1) NOT NULL DEFAULT 1,
      `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
      PRIMARY KEY (`id`)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
    "CREATE TABLE IF NOT EXISTS `loyalty_points` (
      `id` INT AUTO_INCREMENT PRIMARY KEY,
      `user_id` INT NOT NULL UNIQUE,
      `points` INT NOT NULL DEFAULT 100,
      `tier` ENUM('Bronze','Silver','Gold','Platinum') NOT NULL DEFAULT 'Bronze',
      `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
    "CREATE TABLE IF NOT EXISTS `referrals` (
      `id` INT AUTO_INCREMENT PRIMARY KEY,
      `referrer_user_id` INT NOT NULL,
      `referred_email` VARCHAR(150) NOT NULL,
      `referral_code` VARCHAR(50) NOT NULL,
      `status` ENUM('pending','completed') NOT NULL DEFAULT 'pending',
      `reward_points` INT NOT NULL DEFAULT 500,
      `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
    "CREATE TABLE IF NOT EXISTS `network_incidents` (
      `id` INT AUTO_INCREMENT PRIMARY KEY,
      `pop_name` VARCHAR(100) NOT NULL,
      `region` VARCHAR(100) NOT NULL,
      `incident_type` ENUM('maintenance','fiber_cut','hardware','operational') NOT NULL DEFAULT 'operational',
      `status` ENUM('operational','degraded','outage','scheduled') NOT NULL DEFAULT 'operational',
      `estimated_recovery` VARCHAR(100) NULL DEFAULT 'Operational',
      `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
    "CREATE TABLE IF NOT EXISTS `blockchain_payments` (
      `id` int(11) NOT NULL AUTO_INCREMENT,
      `user_email` varchar(150) NOT NULL,
      `package` varchar(150) DEFAULT NULL,
      `amount` decimal(12,2) NOT NULL DEFAULT 0.00,
      `crypto_amount` decimal(18,8) DEFAULT NULL,
      `crypto_currency` varchar(30) DEFAULT NULL,
      `tx_hash` varchar(150) NOT NULL,
      `status` varchar(50) NOT NULL DEFAULT 'pending_verification',
      `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
      PRIMARY KEY (`id`)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
];

foreach ($baseDdls as $ddl) {
    $pdo->exec($ddl);
}

// Run all repository SQL migrations via canonical MigrationRunner
require_once __DIR__ . '/../includes/lib/MigrationRunner.php';
$migLogs = \MKNet\Lib\MigrationRunner::run($pdo, 'CI Test Database', false);
$migErrors = array_values(array_filter($migLogs, static fn(array $l): bool => ($l['type'] ?? '') === 'err'));
if (!empty($migErrors)) {
    fwrite(STDERR, "Migration errors during CI bootstrap: " . json_encode($migErrors) . "\n");
    exit(1);
}

// Seed deterministic synthetic fixtures for self-care & suite tests
$pkgCount = (int)$pdo->query("SELECT COUNT(*) FROM packages")->fetchColumn();
if ($pkgCount === 0) {
    $pdo->exec("INSERT INTO packages (name, speed_mbps, price, price_bdt, duration_days, speed, description, visible, category) VALUES
        ('Starter 20 Mbps', 20, 500.00, 500, 30, '20Mbps', 'Synthetic CI starter plan', 1, 'residential'),
        ('Standard 35 Mbps', 35, 800.00, 800, 30, '35Mbps', 'Synthetic CI standard plan', 1, 'residential'),
        ('Turbo 50 Mbps', 50, 1200.00, 1200, 30, '50Mbps', 'Synthetic CI turbo plan', 1, 'residential')");
}

$userCount = (int)$pdo->query("SELECT COUNT(*) FROM users")->fetchColumn();
if ($userCount === 0) {
    $pkgId = (int)$pdo->query("SELECT id FROM packages ORDER BY id ASC LIMIT 1")->fetchColumn();
    $synthHash = password_hash('SyntheticCiUserPass!2026', PASSWORD_BCRYPT);
    $stUser = $pdo->prepare("INSERT INTO users (full_name, phone, email, username, password, package_id, package_expires_at, account_status, service_status) VALUES (?, ?, ?, ?, ?, ?, DATE_ADD(CURDATE(), INTERVAL 15 DAY), 'active', 'active')");
    $stUser->execute(['CI Synthetic Subscriber', '01700000001', 'ci-subscriber@mknet.test', 'ci_subscriber', $synthHash, $pkgId]);
    $userId = (int)$pdo->lastInsertId();

    $stUsage = $pdo->prepare("INSERT INTO usage_history (user_id, date, download_gb, upload_gb, min_speed_mbps, max_speed_mbps, downtime_seconds, problems_count) VALUES (?, DATE_SUB(CURDATE(), INTERVAL ? DAY), 12.5, 3.2, 18.0, 20.0, 0, 0)");
    for ($d = 1; $d <= 7; $d++) {
        $stUsage->execute([$userId, $d]);
    }
}

echo "CI_TEST_DB_BOOTSTRAPPED: db={$dbName} logs=" . count($migLogs) . "\n";
exit(0);
