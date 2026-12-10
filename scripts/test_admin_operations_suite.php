<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/lib/AdminAiOperationsService.php';
require_once __DIR__ . '/../includes/lib/MikrotikProvisioningService.php';
require_once __DIR__ . '/../includes/lib/OltAdapter.php';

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

echo "=== Admin Operations, Canonical Schema, AI Copilot, MikroTik & OLT Integration Suite ===\n";

$files = [
    'admin/ai_assistant.php',
    'admin/customer_control.php',
    'admin/network_monitor.php',
    'admin/stock_accounts.php',
    'admin/hr_management.php',
    'admin/manage_users.php',
    'pages/selfcare_dashboard.php',
    'includes/lib/AdminAiOperationsService.php',
    'includes/lib/MikrotikProvisioningService.php',
    'includes/lib/OltAdapter.php',
    'scripts/process_mikrotik_queue.php',
];

$phpBin = escapeshellarg(PHP_BINARY);
foreach ($files as $rel) {
    $full = $root . '/' . $rel;
    $out = [];
    $rc = 0;
    exec("$phpBin -l " . escapeshellarg($full) . " 2>&1", $out, $rc);
    $check("PHP syntax lint clean: $rel", $rc === 0);
}

// Verify process_mikrotik_queue.php blocks non-CLI SAPI at header
$workerSrc = (string)file_get_contents($root . '/scripts/process_mikrotik_queue.php');
$check('CLI provisioning worker enforces php_sapi_name() === cli', strpos($workerSrc, "php_sapi_name() !== 'cli'") !== false);

// Verify Self-Care truthful labels
$scSrc = (string)file_get_contents($root . '/pages/selfcare_dashboard.php');
$check(
    'Self-Care uses truthful labels (HTTP Latency, Browser Voice, Not Connected RouterOS)',
    strpos($scSrc, 'Website Reachability / HTTP Latency') !== false
    && strpos($scSrc, 'Play Voice Reminder in Browser') !== false
    && strpos($scSrc, 'Active RouterOS Session') !== false
    && strpos($scSrc, 'delivery_channel') !== false
    && strpos($scSrc, 'gateway_tx_id') === false
    && strpos($scSrc, 'amount_bdt') === false
);

// Use canonical DB (seeded by bootstrap_ci_test_db.php or dedicated disposable DB with full migration chain)
$dbHost = (string)(getenv('DB_HOST') ?: '127.0.0.1');
$dbPort = (string)(getenv('DB_PORT') ?: '3306');
$dbUser = (string)(getenv('DB_USER') ?: 'root');
$dbPass = getenv('DB_PASS') !== false ? (string)getenv('DB_PASS') : '';

$tmpDb = 'mknet_test_ops_' . bin2hex(random_bytes(4));
$adminPdo = new PDO("mysql:host={$dbHost};port={$dbPort};charset=utf8mb4", $dbUser, $dbPass, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$adminPdo->exec("CREATE DATABASE `{$tmpDb}` CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci");

try {
    // Bootstrap canonical schema + all 20 migrations into disposable DB
    $tmpCfg = sys_get_temp_dir() . '/mknet_canon_cfg_' . bin2hex(random_bytes(4)) . '.php';
    file_put_contents($tmpCfg, "<?php return " . var_export(['host' => $dbHost, 'port' => $dbPort, 'db' => $tmpDb, 'user' => $dbUser, 'pass' => $dbPass], true) . ";\n");
    $bootOut = [];
    $bootRc = 0;
    $bootScript = $root . '/scripts/bootstrap_ci_test_db.php';
    exec("$phpBin -r " . escapeshellarg("putenv('MKNET_ENV=local'); putenv('APP_ENV=local'); putenv('DB_HOST=$dbHost'); putenv('DB_PORT=$dbPort'); putenv('DB_NAME=$tmpDb'); putenv('DB_USER=$dbUser'); putenv('DB_PASS=$dbPass'); putenv('MKNET_CONFIG_PATH=$tmpCfg'); \$argv=['bootstrap_ci_test_db.php','--reset']; require '$bootScript';") . " 2>&1", $bootOut, $bootRc);
    @unlink($tmpCfg);
    $check('Canonical bootstrap + 20 migrations succeed on disposable DB', $bootRc === 0, implode(' | ', array_slice($bootOut, -3)));

    $pdo = new PDO("mysql:host={$dbHost};port={$dbPort};dbname={$tmpDb};charset=utf8mb4", $dbUser, $dbPass, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);

    // Seed 305 users (proves churn scoring evaluates beyond 300-user cap)
    $pdo->exec("DELETE FROM tickets");
    $pdo->exec("DELETE FROM invoices");
    $pdo->exec("DELETE FROM usage_history");
    $pdo->exec("DELETE FROM users");
    $pdo->exec("INSERT INTO packages (id, name, speed_mbps, price_bdt, price) VALUES (901, 'Home 50M', 50, 1200, 1200) ON DUPLICATE KEY UPDATE name='Home 50M'");

    $insU = $pdo->prepare("INSERT INTO users (id, customer_id, full_name, email, account_status, package_id, package_speed_mbps, package_expires_at) VALUES (?, ?, ?, ?, ?, 901, 50, ?)");
    // User 1: expired & paused & unpaid & 2 open tickets
    $insU->execute([1, 'MK-RISK-01', 'At-Risk Subscriber', 'risk1@example.com', 'paused', date('Y-m-d', strtotime('-4 days'))]);
    for ($i = 2; $i <= 304; $i++) {
        $insU->execute([$i, "MK-OK-{$i}", "Healthy User {$i}", "ok{$i}@example.com", 'active', date('Y-m-d', strtotime('+25 days'))]);
    }
    // User 305: also expired + unpaid (would be missed if LIMIT 300 existed)
    $insU->execute([305, 'MK-RISK-305', 'User 305 Risk', 'risk305@example.com', 'paused', date('Y-m-d', strtotime('-2 days'))]);

    $pdo->exec("INSERT INTO invoices (user_id, amount, status, created_at) VALUES
        (1, 1200.00, 'unpaid', NOW()),
        (305, 1200.00, 'pending', NOW()),
        (2, 10000.00, 'paid', DATE_SUB(NOW(), INTERVAL 40 DAY)),
        (2, 5000.00, 'paid', DATE_SUB(NOW(), INTERVAL 5 DAY))");
    $pdo->exec("INSERT INTO tickets (user_id, subject, status) VALUES (1, 'LOS light', 'open'), (1, 'Slow speed', 'open')");

    $aiSvc = new \MkNet\AiAssistant\AdminAiOperationsService($pdo);
    $churnReport = $aiSvc->getChurnRiskReport(50);
    $flaggedIds = array_column($churnReport['items'], 'user_id');
    $check('Churn scoring evaluates all 305 subscribers (no 300-user cap)', (int)$churnReport['total_evaluated'] === 305 && in_array(1, $flaggedIds, true) && in_array(305, $flaggedIds, true));
    $check('Churn scoring does not flag healthy active users when usage_history is empty', !in_array(2, $flaggedIds, true) && $churnReport['usage_collector_active'] === false);

    $rev = $aiSvc->getRevenueDropAlerts();
    $check('Revenue engine uses canonical invoices.amount and detects -50% drop', $rev['data_status'] === 'measured' && abs((float)$rev['delta_pct'] - (-50.0)) < 0.1 && (float)$rev['unpaid_total_bdt'] === 2400.0);

    $ans = $aiSvc->askAdmin('kon customer chole jaoar possibility ache? kothay revenue komche?');
    $check('Admin AI Copilot answers Banglish query with deterministic_db_engine', $ans['provider'] === 'deterministic_db_engine' && strpos($ans['reply'], 'At-Risk Subscriber') !== false && strpos($ans['reply'], '2,400') !== false);

    // Verify MikroTik PPPoE + paired Hotspot dispatch & transaction handling
    $mkSvc = new MikrotikProvisioningService($pdo, ['is_mock' => true]);
    $qRes = $mkSvc->enqueueAction('MK-RISK-01', 1, 'create_subscriber', ['username' => 'MK-RISK-01', 'credential_ref' => 'user_id:1', 'speed_mbps' => 50], 'canon_test_1');
    $pppoeRes = $mkSvc->processQueueItem((int)$qRes['queue_id']);
    $hsQid = (int)$pdo->query("SELECT id FROM provisioning_queue WHERE idempotency_key = 'canon_test_1_hotspot' LIMIT 1")->fetchColumn();
    $hsRes = $mkSvc->processQueueItem($hsQid);
    $check(
        'MikroTik processQueueItem dispatches PPPoE and Hotspot separately',
        ($pppoeRes['service_type'] ?? '') === 'pppoe'
        && ($pppoeRes['result']['driver'] ?? '') === 'mock_routeros'
        && ($hsRes['service_type'] ?? '') === 'hotspot'
        && ($hsRes['result']['driver'] ?? '') === 'mock_routeros_hotspot'
    );

    // Verify missing credentials fail closed in queue worker
    $badQ = $mkSvc->enqueueAction('MK-NOCRED', 2, 'create_subscriber', ['username' => 'MK-NOCRED'], 'canon_test_nocred');
    $badRes = $mkSvc->processQueueItem((int)$badQ['queue_id']);
    $check('MikroTik create_subscriber without password or credential_ref fails closed', ($badRes['status'] ?? '') === 'error');

    // Verify OLT adapter never fabricates live telemetry
    $olt = new \MkNet\Network\UnconfiguredOltAdapter();
    $oltRes = $olt->pollDevice(['name' => 'OLT-1', 'mgmt_ip' => '10.10.10.2']);
    $check('Unconfigured OLT adapter reports no_live_device_connection', $oltRes['state'] === 'no_live_device_connection' && $oltRes['source'] === 'manual_inventory_only' && empty($oltRes['pon_readings']));

    // Verify query failure visibility (never fake zero)
    $pdo->exec("DROP TABLE invoices");
    $revBroken = $aiSvc->getRevenueDropAlerts();
    $check('Broken invoices query fails visibly (partial_failure / null revenue, never fake zero)', $revBroken['data_status'] === 'partial_failure' && $revBroken['current_30d_bdt'] === null && !empty($revBroken['errors']));
} finally {
    $adminPdo->exec("DROP DATABASE IF EXISTS `{$tmpDb}`");
}

echo "ADMIN_OPS_RESULTS: $pass Passed, $fail Failed\n";
exit($fail > 0 ? 1 : 0);
