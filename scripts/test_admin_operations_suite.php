<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/lib/AdminAiOperationsService.php';

$root = dirname(__DIR__);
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

echo "=== Admin Operations, AI Copilot, 360 Control, OLT & Stock Suite ===\n";

$pages = [
    'admin/ai_assistant.php',
    'admin/customer_control.php',
    'admin/network_monitor.php',
    'admin/stock_accounts.php',
    'admin/hr_management.php',
    'admin/manage_users.php',
    'pages/selfcare_dashboard.php',
    'includes/lib/AdminAiOperationsService.php',
    'includes/lib/MikrotikProvisioningService.php',
];

$phpBin = escapeshellarg(PHP_BINARY);
foreach ($pages as $rel) {
    $full = $root . '/' . $rel;
    $out = [];
    $rc = 0;
    exec("$phpBin -l " . escapeshellarg($full) . " 2>&1", $out, $rc);
    $check("PHP syntax lint clean: $rel", $rc === 0);
    if (str_starts_with($rel, 'admin/')) {
        $src = (string)file_get_contents($full);
        if ($rel !== 'admin/manage_users.php') {
            $check("AdminAuth::requireAdmin enforced in $rel", strpos($src, 'AdminAuth::requireAdmin($pdo)') !== false);
        }
        if (!in_array($rel, ['admin/stock_accounts.php'], true)) {
            $check("CSRF verification enforced in $rel", strpos($src, 'csrf_verify()') !== false);
        }
    }
    if ($rel === 'pages/selfcare_dashboard.php') {
        $scSrc = (string)file_get_contents($full);
        $hasAll = strpos($scSrc, 'PPPoE Username') !== false
            && strpos($scSrc, 'ONU MAC Address') !== false
            && strpos($scSrc, 'Optical Laser RX Power') !== false
            && strpos($scSrc, 'scRunPingBtn') !== false
            && strpos($scSrc, 'scExpiryPopupModal') !== false
            && strpos($scSrc, 'Payment & Laser Ledger History') !== false;
        $check('Selfcare dashboard includes PPPoE, ONU MAC, Optical Laser, Ping Test, Ledger & Expiry Popup', $hasAll);
    }
}

$dbHost = (string)(getenv('DB_HOST') ?: '127.0.0.1');
$dbPort = (string)(getenv('DB_PORT') ?: '3306');
$dbUser = (string)(getenv('DB_USER') ?: 'root');
$dbPass = getenv('DB_PASS') !== false ? (string)getenv('DB_PASS') : '';

$tmpDb = 'mknet_adm_ops_' . bin2hex(random_bytes(4));
$adminPdo = new PDO("mysql:host={$dbHost};port={$dbPort};charset=utf8mb4", $dbUser, $dbPass, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$adminPdo->exec("CREATE DATABASE `{$tmpDb}` CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci");

try {
    $pdo = new PDO("mysql:host={$dbHost};port={$dbPort};dbname={$tmpDb};charset=utf8mb4", $dbUser, $dbPass, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);

    $pdo->exec("CREATE TABLE packages (id INT AUTO_INCREMENT PRIMARY KEY, name VARCHAR(100), speed_mbps INT, price_bdt DECIMAL(10,2), price DECIMAL(10,2), category VARCHAR(50), visible TINYINT DEFAULT 1) ENGINE=InnoDB");
    $pdo->exec("CREATE TABLE users (id INT AUTO_INCREMENT PRIMARY KEY, customer_id VARCHAR(32), full_name VARCHAR(120), name VARCHAR(120), email VARCHAR(120), phone VARCHAR(40), account_status VARCHAR(32) DEFAULT 'active', package_id INT NULL, package_speed_mbps INT DEFAULT 20, package_expires_at DATETIME NULL) ENGINE=InnoDB");
    $pdo->exec("CREATE TABLE invoices (id INT AUTO_INCREMENT PRIMARY KEY, user_id INT, invoice_number VARCHAR(50), amount_bdt DECIMAL(10,2), status VARCHAR(32), paid_at DATETIME NULL, created_at DATETIME DEFAULT CURRENT_TIMESTAMP) ENGINE=InnoDB");
    $pdo->exec("CREATE TABLE tickets (id INT AUTO_INCREMENT PRIMARY KEY, user_id INT, subject VARCHAR(200), status VARCHAR(32), priority VARCHAR(32) DEFAULT 'normal', created_at DATETIME DEFAULT CURRENT_TIMESTAMP) ENGINE=InnoDB");
    $pdo->exec("CREATE TABLE usage_history (id INT AUTO_INCREMENT PRIMARY KEY, user_id INT, download_mb INT, upload_mb INT, recorded_at DATETIME DEFAULT CURRENT_TIMESTAMP) ENGINE=InnoDB");
    $pdo->exec("CREATE TABLE equipment_inventory (id INT AUTO_INCREMENT PRIMARY KEY, equipment_type VARCHAR(32), brand_model VARCHAR(120), serial_number VARCHAR(80), status VARCHAR(32), assigned_user_id INT NULL) ENGINE=InnoDB");
    $pdo->exec("CREATE TABLE provisioning_queue (id INT AUTO_INCREMENT PRIMARY KEY, user_id INT, customer_id VARCHAR(32), service_type VARCHAR(20) DEFAULT 'pppoe', action VARCHAR(50), parameters_json TEXT NULL, status VARCHAR(32), attempts INT DEFAULT 0, idempotency_key VARCHAR(120) NULL, last_error TEXT NULL, created_at DATETIME DEFAULT CURRENT_TIMESTAMP) ENGINE=InnoDB");
    $pdo->exec("CREATE TABLE admin_audit_logs (id INT AUTO_INCREMENT PRIMARY KEY, admin_id INT NULL, action VARCHAR(80), target_type VARCHAR(80), target_id VARCHAR(80), details TEXT NULL, ip_address VARCHAR(64) NULL, created_at DATETIME DEFAULT CURRENT_TIMESTAMP) ENGINE=InnoDB");
    $pdo->exec("CREATE TABLE site_content (content_key VARCHAR(100) PRIMARY KEY, text_value TEXT) ENGINE=InnoDB");

    // Apply HR & Hotspot migration and verify PPPoE -> Auto Hotspot creation
    $hrHsSql = (string)file_get_contents($root . '/migrations/2026_12_10_hr_and_hotspot_schema.sql');
    $pdo->exec($hrHsSql);
    require_once $root . '/includes/lib/MikrotikProvisioningService.php';
    $mkProv = new MikrotikProvisioningService($pdo, ['is_mock' => true]);
    $mkProv->enqueueAction('MK-AUTO-99', 99, 'create_subscriber', ['speed_mbps' => 100], 'test_pppoe_auto_hs_99');
    $hsRow = $pdo->query("SELECT hotspot_username, hotspot_profile, status FROM hotspot_users WHERE user_id = 99 LIMIT 1")->fetch(PDO::FETCH_ASSOC);
    $hsQueueCnt = (int)$pdo->query("SELECT COUNT(*) FROM provisioning_queue WHERE user_id = 99 AND service_type = 'hotspot'")->fetchColumn();
    $check('PPPoE create_subscriber auto-creates paired Hotspot user & queue job', ($hsRow['hotspot_username'] ?? '') === 'MK-AUTO-99' && ($hsRow['hotspot_profile'] ?? '') === 'hotspot-100M' && $hsQueueCnt === 1);

    // Apply new OLT topology migration
    $oltSql = (string)file_get_contents($root . '/migrations/2026_12_10_olt_network_topology.sql');
    $pdo->exec($oltSql);
    $pdo->exec("INSERT INTO olt_devices (name, vendor_model, mgmt_ip, pon_ports, status) VALUES ('OLT-Core-01', 'VSOL V1600G', '10.10.10.2', 8, 'online')");
    $oltId = (int)$pdo->lastInsertId();
    $pdo->exec("INSERT INTO olt_pon_links (olt_id, pon_port, pop_area, user_id, rx_power_dbm, link_status) VALUES ({$oltId}, 'GPON-0/1:1', 'Mirpur-10', 1, -28.40, 'los')");
    $check('OLT topology migration creates olt_devices and olt_pon_links cleanly', $oltId > 0);

    // Seed churn + revenue drop scenario
    $pdo->exec("INSERT INTO packages (id, name, speed_mbps, price_bdt, price) VALUES (1, 'Home 50M', 50, 1200, 1200)");
    $pdo->exec("INSERT INTO users (id, customer_id, full_name, email, phone, account_status, package_id, package_speed_mbps, package_expires_at) VALUES
        (1, 'MK-0001', 'At-Risk Subscriber', 'risk@example.com', '01700000001', 'paused', 1, 50, DATE_SUB(NOW(), INTERVAL 3 DAY)),
        (2, 'MK-0002', 'Healthy Subscriber', 'ok@example.com', '01700000002', 'active', 1, 50, DATE_ADD(NOW(), INTERVAL 25 DAY))");
    $pdo->exec("INSERT INTO usage_history (user_id, download_mb, upload_mb, recorded_at) VALUES (2, 10240, 2048, NOW())");
    $pdo->exec("INSERT INTO invoices (user_id, invoice_number, amount_bdt, status, paid_at, created_at) VALUES
        (1, 'INV-UNPAID-1', 1200, 'unpaid', NULL, NOW()),
        (2, 'INV-PREV-1', 10000, 'paid', DATE_SUB(NOW(), INTERVAL 40 DAY), DATE_SUB(NOW(), INTERVAL 40 DAY)),
        (2, 'INV-CURR-1', 5000, 'paid', DATE_SUB(NOW(), INTERVAL 5 DAY), DATE_SUB(NOW(), INTERVAL 5 DAY))");
    $pdo->exec("INSERT INTO tickets (user_id, subject, status) VALUES (1, 'Frequent LOS red light', 'open'), (1, 'Slow speed at night', 'open')");

    $svc = new \MkNet\AiAssistant\AdminAiOperationsService($pdo);
    $churn = $svc->getChurnRiskSubscribers(10);
    $check('Churn engine flags At-Risk Subscriber as critical', !empty($churn) && (int)$churn[0]['user_id'] === 1 && $churn[0]['risk_level'] === 'critical', json_encode($churn[0] ?? []));
    $check('Churn engine does not flag Healthy Subscriber', count($churn) === 1);

    $rev = $svc->getRevenueDropAlerts();
    $check('Revenue drop engine detects -50% 30d contraction', abs((float)$rev['delta_pct'] - (-50.0)) < 0.1 && (float)$rev['unpaid_total_bdt'] === 1200.0, json_encode($rev['alerts']));

    $ans = $svc->askAdmin('kon customer chole jaoar possibility ache? revenue kothay komche?');
    $check('Admin AI Copilot answers Banglish churn & revenue query from live DB', strpos($ans['reply'], 'At-Risk Subscriber') !== false && strpos($ans['reply'], '1,200') !== false);
} finally {
    $adminPdo->exec("DROP DATABASE IF EXISTS `{$tmpDb}`");
}

echo "ADMIN_OPS_RESULTS: $pass Passed, $fail Failed\n";
exit($fail > 0 ? 1 : 0);
