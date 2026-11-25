<?php
declare(strict_types=1);

require_once __DIR__ . '/../config.php';
if (session_status() === PHP_SESSION_NONE) session_start();

if (!isset($_SESSION['admin_id'])) {
  header("Location: login.php");
  exit;
}
if (!in_array(strtolower((string)($_SESSION['admin_role'] ?? '')), ['superadmin', 'super_admin', 'admin'], true)) {
  http_response_code(403);
  die('Forbidden: Administrator role required to export backups.');
}

$pageTitle = 'Automated Database Backup Engine — Admin Center';
$error = '';

if (($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['download'] ?? '') === 'sql') || (isset($_GET['download']) && $_GET['download'] === 'sql')) {
    $providedCsrf = (string)($_POST['csrf_token'] ?? $_GET['csrf_token'] ?? '');
    if ($providedCsrf === '' || !hash_equals(csrf_token(), $providedCsrf)) {
        http_response_code(403);
        die('Invalid or expired CSRF token.');
    }
    try {
        $driver = $pdo->getAttribute(PDO::ATTR_DRIVER_NAME);
        if ($driver === 'sqlite') {
            $tables = $pdo->query("SELECT name FROM sqlite_master WHERE type='table' AND name NOT LIKE 'sqlite_%'")->fetchAll(PDO::FETCH_COLUMN);
        } else {
            $tables = $pdo->query("SHOW TABLES")->fetchAll(PDO::FETCH_COLUMN);
        }
        $dump = "-- MK Net ISP Database Backup\n";
        $dump .= "-- Generated on " . date('Y-m-d H:i:s') . "\n";
        $dump .= "-- Driver: " . $driver . "\n\n";

        foreach ($tables as $table) {
            if ($driver === 'sqlite') {
                $stmtC = $pdo->prepare("SELECT sql FROM sqlite_master WHERE type='table' AND name=?");
                $stmtC->execute([$table]);
                $createSql = (string)$stmtC->fetchColumn();
            } else {
                $createTable = $pdo->query("SHOW CREATE TABLE `$table`")->fetch(PDO::FETCH_ASSOC);
                $createSql = $createTable['Create Table'] ?? '';
            }
            $dump .= "DROP TABLE IF EXISTS `$table`;\n";
            $dump .= $createSql . ";\n\n";

            $rows = $pdo->query("SELECT * FROM `$table`")->fetchAll(PDO::FETCH_ASSOC);
            foreach ($rows as $row) {
                $cols = array_map(function($val) use ($pdo) {
                    if ($val === null) return 'NULL';
                    return $pdo->quote((string)$val);
                }, array_values($row));
                $dump .= "INSERT INTO `$table` VALUES (" . implode(", ", $cols) . ");\n";
            }
            $dump .= "\n";
        }

        app_log('security', 'Admin exported SQL backup', ['admin_id' => $_SESSION['admin_id']]);
        header('Content-Type: application/sql');
        header('Content-Disposition: attachment; filename="mknet_db_backup_' . date('Y_m_d_His') . '.sql"');
        header('Content-Length: ' . strlen($dump));
        echo $dump;
        exit;
    } catch (Throwable $ex) {
        $error = "Backup Generation Failed: " . $ex->getMessage();
    }
}

include __DIR__ . '/header.php';
?>

<div style="max-width: 900px; margin: 20px auto;">
  <div style="display: flex; align-items: center; justify-content: space-between; margin-bottom: 24px;">
    <h2 style="margin: 0; color: #fff; font-size: 1.8rem;">💾 Enterprise Database Backup Engine</h2>
    <form method="post" style="margin:0;">
      <?= csrf_field() ?>
      <input type="hidden" name="download" value="sql">
      <button type="submit" style="background: linear-gradient(135deg, #10b981, #059669); color: #fff; padding: 12px 24px; border-radius: 12px; font-weight: 800; border:none; cursor:pointer; display: inline-flex; align-items: center; gap: 8px; box-shadow: 0 4px 15px rgba(16,185,129,0.3);">
        <i class="fa-solid fa-download"></i> Download SQL Backup Now
      </button>
    </form>
  </div>

  <?php if ($error): ?>
    <div style="padding:12px; border-radius:8px; background:rgba(239,68,68,0.2); border:1px solid #ef4444; color:#fca5a5; margin-bottom:16px;"><?= h($error) ?></div>
  <?php endif; ?>

  <div style="background: rgba(30,41,59,0.8); border: 1px solid rgba(16,185,129,0.3); border-radius: 20px; padding: 30px; color: #fff; box-shadow: 0 10px 30px rgba(0,0,0,0.5);">
    <h3 style="margin-top:0; color:#34d399; font-size:1.3rem;">🛡️ Data Export & Offline Protection Notice</h3>
    <p style="color:#94a3b8; line-height:1.6;">Downloads a plain SQL dump over HTTPS. Store exported files securely off-host and encrypt with AES-256 (GPG / OpenSSL) before archiving.</p>
    
    <div style="display:grid; grid-template-columns: repeat(auto-fit, minmax(220px, 1fr)); gap:16px; margin-top:20px;">
      <div style="background:rgba(15,23,42,0.8); padding:16px; border-radius:12px; border:1px solid #334155;">
        <div style="color:#94a3b8; font-size:0.85em;">Export Encryption</div>
        <div style="color:#fbbf24; font-size:1.1em; font-weight:800; margin-top:4px;">Unencrypted .SQL (Encrypt Off-Host)</div>
      </div>
      <div style="background:rgba(15,23,42,0.8); padding:16px; border-radius:12px; border:1px solid #334155;">
        <div style="color:#94a3b8; font-size:0.85em;">Last Backup Engine Check</div>
        <div style="color:#10b981; font-size:1.2em; font-weight:800; margin-top:4px;">Active & Ready</div>
      </div>
      <div style="background:rgba(15,23,42,0.8); padding:16px; border-radius:12px; border:1px solid #334155;">
        <div style="color:#94a3b8; font-size:0.85em;">SQL Dump Format</div>
        <div style="color:#fbbf24; font-size:1.2em; font-weight:800; margin-top:4px;">Standard .SQL</div>
      </div>
    </div>
  </div>
</div>
<?php include __DIR__ . '/footer.php'; ?>
