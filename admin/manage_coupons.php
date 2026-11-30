<?php
require_once __DIR__ . '/../config.php';
if (session_status() === PHP_SESSION_NONE) session_start();
if (!isset($_SESSION['admin_id'])) { header("Location: login.php"); exit; }

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['add'])) {
    if (!csrf_verify()) { header("Location: manage_coupons.php"); exit; }
    $code = strtoupper(trim((string)$_POST['code']));
    $type = $_POST['type'] === 'flat' ? 'flat' : 'percent';
    $value = (float)$_POST['value'];
    $minAmount = (float)($_POST['min_amount'] ?? 0);
    $maxUses = $_POST['max_uses'] !== '' ? (int)$_POST['max_uses'] : null;
    $expiresAt = $_POST['expires_at'] !== '' ? $_POST['expires_at'] : null;

    if ($code !== '' && $value > 0) {
        $stmt = $pdo->prepare("INSERT INTO coupons (code, type, value, min_amount, max_uses, expires_at, active) VALUES (?,?,?,?,?,?,1)
                                ON DUPLICATE KEY UPDATE type=VALUES(type), value=VALUES(value), min_amount=VALUES(min_amount), max_uses=VALUES(max_uses), expires_at=VALUES(expires_at)");
        $stmt->execute([$code, $type, $value, $minAmount, $maxUses, $expiresAt]);
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (isset($_POST['toggle_id']) && ctype_digit((string)$_POST['toggle_id'])) {
        if (!csrf_verify()) { http_response_code(403); die('Invalid or expired CSRF token.'); }
        $id = (int)$_POST['toggle_id'];
        $pdo->prepare("UPDATE coupons SET active = 1 - active WHERE id=?")->execute([$id]);
    }
    if (isset($_POST['delete_id']) && ctype_digit((string)$_POST['delete_id'])) {
        if (!csrf_verify()) { http_response_code(403); die('Invalid or expired CSRF token.'); }
        $id = (int)$_POST['delete_id'];
        $pdo->prepare("DELETE FROM coupons WHERE id=?")->execute([$id]);
    }
} elseif (isset($_GET['delete']) || isset($_GET['toggle'])) {
    http_response_code(405);
    die('Destructive actions are prohibited via GET. Please submit via POST with CSRF.');
}

$coupons = [];
try {
  $coupons = $pdo->query("SELECT * FROM coupons ORDER BY id DESC")->fetchAll();
} catch (Throwable $eCoupons) {
  $coupons = [];
}
?>
<?php include __DIR__ . '/header.php'; ?>

<div class="main">
  <h2>Manage Coupons</h2>

  <div class="card">
    <h3>Create Coupon</h3>
    <form method="post">
      <?= csrf_field() ?>
      <input type="text" name="code" placeholder="CODE (e.g. WELCOME10)" required style="text-transform:uppercase;">
      <select name="type">
        <option value="percent">Percent (%)</option>
        <option value="flat">Flat (BDT)</option>
      </select>
      <input type="number" step="0.01" name="value" placeholder="Value" required>
      <input type="number" step="0.01" name="min_amount" placeholder="Min order amount (optional)">
      <input type="number" name="max_uses" placeholder="Max uses (optional)">
      <input type="date" name="expires_at" placeholder="Expires">
      <button type="submit" name="add">Save Coupon</button>
    </form>
  </div>

  <div class="card">
    <h3>All Coupons</h3>
    <table>
      <tr><th>Code</th><th>Type</th><th>Value</th><th>Used</th><th>Max</th><th>Expires</th><th>Status</th><th>Actions</th></tr>
      <?php foreach ($coupons as $c): ?>
      <tr>
        <td><?= h($c['code']) ?></td>
        <td><?= h($c['type']) ?></td>
        <td><?= h($c['value']) ?><?= $c['type'] === 'percent' ? '%' : ' BDT' ?></td>
        <td><?= h($c['used_count']) ?></td>
        <td><?= h($c['max_uses'] ?? '∞') ?></td>
        <td><?= h($c['expires_at'] ?? '—') ?></td>
        <td><?= $c['active'] ? '<span class="badge badge-high">Active</span>' : '<span class="badge badge-low">Inactive</span>' ?></td>
        <td>
          <form method="post" action="manage_coupons.php" style="display:inline;">
            <?= csrf_field() ?>
            <input type="hidden" name="toggle_id" value="<?= (int)$c['id'] ?>">
            <button type="submit" style="background:none;border:none;color:#38bdf8;cursor:pointer;padding:0;text-decoration:underline;"><?= $c['active'] ? 'Deactivate' : 'Activate' ?></button>
          </form> |
          <form method="post" action="manage_coupons.php" style="display:inline;margin-left:4px;" onsubmit="return confirm('Delete this coupon?');">
            <?= csrf_field() ?>
            <input type="hidden" name="delete_id" value="<?= (int)$c['id'] ?>">
            <button type="submit" style="background:none;border:none;color:#ef4444;cursor:pointer;padding:0;text-decoration:underline;">Delete</button>
          </form>
        </td>
      </tr>
      <?php endforeach; ?>
    </table>
  </div>
</div>

<?php include __DIR__ . '/footer.php'; ?>
