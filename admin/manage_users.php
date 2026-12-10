<?php
require_once __DIR__ . '/../config.php';
if (session_status() === PHP_SESSION_NONE) session_start();
if(!isset($_SESSION['admin_id'])){
  header("Location: login.php");
  exit;
}

$message = '';

// Add User
if($_SERVER['REQUEST_METHOD']=='POST' && isset($_POST['add'])){
  if (!csrf_verify()) { $message = "Session expired, please try again."; }
  else {
    $email = trim((string)$_POST['email']);
    $rawPassword = (string)($_POST['password'] ?? '');
    $passErrors = validate_password_strength($rawPassword);
    if (!empty($passErrors)) {
      $message = $passErrors[0];
    } else {
      $password = mknet_password_hash($rawPassword);
      $speed = (int)$_POST['speed'];
      $name = trim((string)($_POST['full_name'] ?? ''));

      $check = $pdo->prepare("SELECT id FROM users WHERE email=?");
      $check->execute([$email]);
      if ($check->fetch()) {
        $message = "A user with that email already exists.";
      } else {
        $customerCode = 'MK-' . strtoupper(substr(bin2hex(random_bytes(4)), 0, 8));
        $stmt = $pdo->prepare("INSERT INTO users (customer_id, username, full_name, email, password, password_hash, package_speed_mbps, referral_code) VALUES (?,?,?,?,?,?,?,?)");
        $stmt->execute([$customerCode, $customerCode, $name, $email, $password, $password, $speed, strtoupper(substr(bin2hex(random_bytes(4)), 0, 8))]);
        $newUserId = (int)$pdo->lastInsertId();
        $provNote = 'PPPoE/Hotspot provisioning not queued.';
        try {
          require_once __DIR__ . '/../includes/lib/MikrotikProvisioningService.php';
          $mkSvc = new MikrotikProvisioningService($pdo);
          $qRes = $mkSvc->enqueueAction($customerCode, $newUserId, 'create_subscriber', [
            'username' => $customerCode,
            'credential_ref' => 'user_id:' . $newUserId,
            'profile' => $speed . 'M',
            'speed_mbps' => $speed,
          ], 'adm_create_' . $newUserId . '_' . bin2hex(random_bytes(4)));
          $provNote = "PPPoE & paired Hotspot provisioning queued (Queue ID: " . ($qRes['queue_id'] ?? 'N/A') . ", awaiting RouterOS worker).";
        } catch (Throwable $eMkAdd) {
          $provNote = 'Provisioning enqueue failed: ' . $eMkAdd->getMessage();
        }
        $message = "User {$customerCode} created in database. {$provNote}";
      }
    }
  }
}

// Update User
if($_SERVER['REQUEST_METHOD']=='POST' && isset($_POST['update'])){
  if (!csrf_verify()) { $message = "Session expired, please try again."; }
  else {
    $id = (int)$_POST['id'];
    $email = trim((string)$_POST['email']);
    $speed = (int)$_POST['speed'];
    $name = trim((string)($_POST['full_name'] ?? ''));

    if(!empty($_POST['password'])){
      $rawPassword = (string)$_POST['password'];
      $passErrors = validate_password_strength($rawPassword);
      if (!empty($passErrors)) {
        $message = $passErrors[0];
      } else {
        $password = mknet_password_hash($rawPassword);
        $stmt = $pdo->prepare("UPDATE users SET full_name=?, email=?, package_speed_mbps=?, password=? WHERE id=?");
        $stmt->execute([$name, $email, $speed, $password, $id]);
        $message = "User updated successfully.";
      }
    } else {
      $stmt = $pdo->prepare("UPDATE users SET full_name=?, email=?, package_speed_mbps=? WHERE id=?");
      $stmt->execute([$name, $email, $speed, $id]);
      $message = "User updated successfully.";
    }
  }
}

// Handle destructive/mutating actions via POST
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
  if (isset($_POST['toggle_status_id']) && ctype_digit((string)$_POST['toggle_status_id'])) {
    if (!csrf_verify()) { http_response_code(403); die('Invalid or expired CSRF token.'); }
    $id = (int)$_POST['toggle_status_id'];
    $pdo->prepare("UPDATE users SET account_status = CASE WHEN account_status='active' THEN 'paused' ELSE 'active' END WHERE id=?")->execute([$id]);
  }
  if (isset($_POST['toggle_regular_id']) && ctype_digit((string)$_POST['toggle_regular_id'])) {
    if (!csrf_verify()) { http_response_code(403); die('Invalid or expired CSRF token.'); }
    $id = (int)$_POST['toggle_regular_id'];
    $pdo->prepare("UPDATE users SET is_regular = CASE WHEN is_regular=1 THEN 0 ELSE 1 END WHERE id=?")->execute([$id]);
    $message = "User customer tier updated.";
  }
  if (isset($_POST['delete_id']) && ctype_digit((string)$_POST['delete_id'])) {
    if (!csrf_verify()) { http_response_code(403); die('Invalid or expired CSRF token.'); }
    $id = (int)$_POST['delete_id'];
    $pdo->prepare("DELETE FROM users WHERE id=?")->execute([$id]);
    $message = "User deleted.";
  }
} elseif (isset($_GET['delete']) || isset($_GET['toggle_status']) || isset($_GET['toggle_regular'])) {
  http_response_code(405);
  die('Destructive actions are prohibited via GET. Please submit via POST with CSRF.');
}

$editId = filter_input(INPUT_GET, 'edit', FILTER_VALIDATE_INT);
$editUser = null;
if ($editId) {
  $e = $pdo->prepare("SELECT * FROM users WHERE id=?");
  $e->execute([$editId]);
  $editUser = $e->fetch();
}

$search = trim((string)($_GET['q'] ?? ''));
$users = [];
try {
  if ($search !== '') {
    $stmt = $pdo->prepare("SELECT * FROM users WHERE email LIKE ? OR full_name LIKE ? OR phone LIKE ? ORDER BY id DESC");
    $like = "%$search%";
    $stmt->execute([$like, $like, $like]);
  } else {
    $stmt = $pdo->query("SELECT * FROM users ORDER BY id DESC LIMIT 100");
  }
  $users = $stmt->fetchAll();
} catch (Throwable $eUsers) {
  $users = [];
}
?>
<?php include __DIR__ . '/header.php'; ?>

<div class="main">
  <h2>Manage Users</h2>
  <?php if ($message): ?><p style="color:#0a6;"><?= h($message) ?></p><?php endif; ?>

  <div class="card">
    <h3><?= $editUser ? 'Edit User #' . h($editUser['id']) : 'Add New User' ?></h3>
    <form method="post">
      <?= csrf_field() ?>
      <?php if ($editUser): ?><input type="hidden" name="id" value="<?= h($editUser['id']) ?>"><?php endif; ?>
      <input type="text" name="full_name" placeholder="Full Name" value="<?= h($editUser['full_name'] ?? '') ?>">
      <input type="email" name="email" placeholder="Email" value="<?= h($editUser['email'] ?? '') ?>" required>
      <input type="password" name="password" minlength="15" maxlength="128" placeholder="<?= $editUser ? 'New password (leave blank to keep current, min 15 chars)' : 'Password (min 15 chars)' ?>" <?= $editUser ? '' : 'required' ?>>
      <input type="number" name="speed" placeholder="Package Speed (Mbps)" value="<?= h($editUser['package_speed_mbps'] ?? '') ?>" required>
      <button type="submit" name="<?= $editUser ? 'update' : 'add' ?>"><?= $editUser ? 'Update User' : 'Add User' ?></button>
      <?php if ($editUser): ?><a href="manage_users.php" class="btn small">Cancel</a><?php endif; ?>
    </form>
  </div>

  <div class="card">
    <h3>All Users</h3>
    <form method="get" style="margin-bottom:10px;">
      <input type="text" name="q" placeholder="Search by name, email, or phone" value="<?= h($search) ?>">
      <button type="submit">Search</button>
      <?php if ($search): ?><a href="manage_users.php" class="btn small">Clear</a><?php endif; ?>
    </form>
    <table>
      <tr><th>ID</th><th>Customer ID</th><th>Name</th><th>Email</th><th>Phone</th><th>Speed</th><th>Service</th><th>Account</th><th>Actions</th></tr>
      <?php if (empty($users)): ?>
        <tr><td colspan="9">No users found.</td></tr>
      <?php endif; ?>
      <?php foreach($users as $u): ?>
      <tr>
        <td>#<?= h($u['id']) ?></td>
        <td><strong style="color:#38bdf8;"><?= h($u['customer_id'] ?? ('MK-' . str_pad((string)$u['id'], 8, '0', STR_PAD_LEFT))) ?></strong></td>
        <td><?= !empty($u['name']) ? h($u['name']) : (!empty($u['full_name']) ? h($u['full_name']) : '—') ?></td>
        <td><?= h($u['email']) ?></td>
        <td><?= h($u['phone'] ?: '—') ?></td>
        <td><?= h($u['package_speed_mbps']) ?> Mbps</td>
        <td>
          <span class="badge <?= ($u['service_status'] ?? 'pending_activation') === 'active' ? 'badge-high' : 'badge-low' ?>">
            <?= h(str_replace('_', ' ', $u['service_status'] ?? 'pending_activation')) ?>
          </span>
        </td>
        <td><?= ($u['account_status'] ?? 'active') === 'paused' ? '<span class="badge badge-low">Paused</span>' : '<span class="badge badge-high">Active</span>' ?></td>
        <td>
          <a href="customer_control.php?id=<?= (int)$u['id'] ?>" style="color:#34d399;font-weight:700;">360° Control</a> |
          <a href="?edit=<?= h($u['id']) ?>">Edit</a> |
          <form method="post" action="manage_users.php" style="display:inline;margin-left:4px;">
            <?= csrf_field() ?>
            <input type="hidden" name="toggle_status_id" value="<?= (int)$u['id'] ?>">
            <button type="submit" style="background:none;border:none;color:#38bdf8;cursor:pointer;padding:0;text-decoration:underline;"><?= ($u['account_status'] ?? 'active') === 'paused' ? 'Resume' : 'Pause' ?></button>
          </form> |
          <form method="post" action="manage_users.php" style="display:inline;margin-left:4px;" onsubmit="return confirm('Delete this user? This cannot be undone.');">
            <?= csrf_field() ?>
            <input type="hidden" name="delete_id" value="<?= (int)$u['id'] ?>">
            <button type="submit" style="background:none;border:none;color:#ef4444;cursor:pointer;padding:0;text-decoration:underline;">Delete</button>
          </form>
        </td>
      </tr>
      <?php endforeach; ?>
    </table>
  </div>
</div>

<?php include __DIR__ . '/footer.php'; ?>
