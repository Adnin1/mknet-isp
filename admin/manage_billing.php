<?php
require_once __DIR__ . '/../config.php';
session_start();
if(!isset($_SESSION['admin_id'])){
  header("Location: login.php");
  exit;
}

// Add Bill
if($_SERVER['REQUEST_METHOD']=='POST' && isset($_POST['add'])){
  if (!csrf_verify()) { http_response_code(403); die('Invalid or expired CSRF token.'); }
  $user_id = (int)$_POST['user_id'];
  $amount = (float)$_POST['amount'];
  $due_date = $_POST['due_date'];
  $auto_renew = isset($_POST['auto_renew']) ? 1 : 0;

  $stmt = $pdo->prepare("INSERT INTO billing (user_id, amount, due_date, status, auto_renew) VALUES (?,?,?,'pending',?)");
  $stmt->execute([$user_id,$amount,$due_date,$auto_renew]);
}

// Mark Paid / Delete Bill via POST
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
  if (isset($_POST['pay_id']) && ctype_digit((string)$_POST['pay_id'])) {
    if (!csrf_verify()) { http_response_code(403); die('Invalid or expired CSRF token.'); }
    $id = (int)$_POST['pay_id'];
    $pdo->prepare("UPDATE billing SET status='paid', paid_date=? WHERE id=?")->execute([date('Y-m-d H:i:s'), $id]);

    // Fetch user info (parameterized)
    $billStmt = $pdo->prepare("SELECT b.user_id, u.email FROM billing b JOIN users u ON b.user_id=u.id WHERE b.id=?");
    $billStmt->execute([$id]);
    $bill = $billStmt->fetch();

    if ($bill) {
      // Loyalty points update
      $pdo->prepare("UPDATE users SET loyalty_points = loyalty_points + 10 WHERE id=?")->execute([$bill['user_id']]);

      // Email notification (simple PHP mail)
      if(function_exists('mail')){
        @mail($bill['email'], "Payment Confirmation", "Your payment has been received successfully!", "From: no-reply@yourdomain.com");
      }
    }
  }

  // Delete Bill
  if (isset($_POST['delete_id']) && ctype_digit((string)$_POST['delete_id'])) {
    if (!csrf_verify()) {
      http_response_code(403);
      die('Invalid or expired CSRF token.');
    }
    $id = (int)$_POST['delete_id'];
    $pdo->prepare("DELETE FROM billing WHERE id=?")->execute([$id]);
  }
} elseif (isset($_GET['delete']) || isset($_GET['pay'])) {
  http_response_code(405);
  die('Destructive actions are prohibited via GET. Please submit via POST with CSRF.');
}

$bills = $pdo->query("SELECT b.*, u.email FROM billing b JOIN users u ON b.user_id=u.id ORDER BY b.id DESC")->fetchAll();
$users = $pdo->query("SELECT * FROM users")->fetchAll();
?>
<?php include __DIR__ . '/header.php'; ?>

<div class="main">
  <h2>Manage Billing</h2>

  <!-- Add Bill -->
  <div class="card">
    <h3>Create New Bill</h3>
    <form method="post">
      <?= csrf_field() ?>
      <select name="user_id" required>
        <option value="">Select User</option>
        <?php foreach($users as $u): ?>
          <option value="<?= $u['id'] ?>"><?= h($u['email']) ?></option>
        <?php endforeach; ?>
      </select>
      <input type="number" step="0.01" name="amount" placeholder="Amount" required>
      <input type="date" name="due_date" required>
      <label><input type="checkbox" name="auto_renew"> Auto-Renew</label>
      <button type="submit" name="add">Add Bill</button>
    </form>
  </div>

  <!-- Bills List -->
  <div class="card">
    <h3>All Bills</h3>
    <table>
      <tr><th>ID</th><th>User</th><th>Amount</th><th>Status</th><th>Due Date</th><th>Paid Date</th><th>Auto-Renew</th><th>Actions</th></tr>
      <?php foreach($bills as $b): ?>
      <tr>
        <td><?= $b['id'] ?></td>
        <td><?= h($b['email']) ?></td>
        <td><?= h($b['amount']) ?></td>
        <td>
          <?php if($b['status']=='pending'): ?>
            <span class="badge badge-low">Pending</span>
          <?php else: ?>
            <span class="badge badge-high">Paid</span>
          <?php endif; ?>
        </td>
        <td><?= h($b['due_date']) ?></td>
        <td><?= h($b['paid_date']) ?></td>
        <td>
          <?= isset($b['auto_renew']) ? ($b['auto_renew'] ? "✅" : "❌") : "-" ?>
        </td>
        <td>
          <?php if($b['status']=='pending'): ?>
            <form method="post" action="manage_billing.php" style="display:inline;margin-right:8px;">
              <?= csrf_field() ?>
              <input type="hidden" name="pay_id" value="<?= (int)$b['id'] ?>">
              <button type="submit" style="background:none;border:none;color:#38bdf8;cursor:pointer;padding:0;font-size:0.9rem;text-decoration:underline;">Mark Paid</button>
            </form>
          <?php endif; ?>
          <form method="post" action="manage_billing.php" style="display:inline;margin-left:8px;" onsubmit="return confirm('Delete this bill?');">
            <?= csrf_field() ?>
            <input type="hidden" name="delete_id" value="<?= (int)$b['id'] ?>">
            <button type="submit" style="background:none;border:none;color:#ef4444;cursor:pointer;padding:0;font-size:0.9rem;text-decoration:underline;">Delete</button>
          </form>
        </td>
      </tr>
      <?php endforeach; ?>
    </table>
  </div>
</div>

<?php include __DIR__ . '/footer.php'; ?>
