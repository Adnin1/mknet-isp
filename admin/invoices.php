<?php
// admin/invoices.php
require_once __DIR__ . '/../config.php';
session_start();
if(!isset($_SESSION['admin_id'])){ header('Location: login.php'); exit; }

$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
if (!in_array($method, ['GET', 'POST'], true)) {
    http_response_code(405);
    header('Allow: GET, POST');
    exit('Method Not Allowed');
}

$adminRole = (string)($_SESSION['admin_role'] ?? '');
$canMutateInvoices = in_array($adminRole, ['superadmin', 'admin', 'manager'], true);

// Strict state mutation via POST with CSRF & RBAC verification (GET is strictly read-only)
if ($method === 'POST' && isset($_POST['action'])) {
    if (!csrf_verify()) {
        http_response_code(403);
        exit('CSRF token mismatch');
    }
    if (empty($_SESSION['admin_id'])) {
        http_response_code(401);
        exit('Unauthorized');
    }
    if (!$canMutateInvoices) {
        if (function_exists('app_log')) {
            app_log('security', "Unauthorized invoice mutation attempt by admin #{$_SESSION['admin_id']} (role: {$adminRole})");
        }
        http_response_code(403);
        exit('Forbidden: Insufficient role privileges for financial mutation');
    }

    $id = (int)($_POST['invoice_id'] ?? 0);
    $action = (string)$_POST['action'];

    if ($id > 0) {
        $targetStatus = null;
        if ($action === 'set_status' && isset($_POST['new_status'])) {
            $allowed = ['pending', 'paid', 'failed', 'cancelled'];
            $cand = (string)$_POST['new_status'];
            if (in_array($cand, $allowed, true)) {
                $targetStatus = $cand;
            }
        } elseif ($action === 'cancel') {
            // Accounting preservation: Soft-cancel invoice, preserving ledger and financial audit history
            $targetStatus = 'cancelled';
        }

        if ($targetStatus !== null) {
            try {
                $pdo->beginTransaction();
                $curStmt = $pdo->prepare("SELECT status, amount, user_id FROM invoices WHERE id=? FOR UPDATE");
                $curStmt->execute([$id]);
                $curRow = $curStmt->fetch(PDO::FETCH_ASSOC);

                $settleRes = null;
                if ($curRow && $curRow['status'] !== $targetStatus) {
                    if ($targetStatus === 'paid') {
                        // Financial invariant: Marking an invoice paid MUST delegate to PaymentSettlementService::settleAdminManualApproval()
                        // to guarantee administrative audit trail, user expiry extension, payment transaction ledgering, and outbox creation.
                        require_once __DIR__ . '/../includes/lib/PaymentSettlementService.php';
                        $adminId = (int)$_SESSION['admin_id'];
                        $adminUser = (string)($_SESSION['admin_username'] ?? 'admin');

                        // 1. Invalidate/supersede any pending online gateway checkout attempts (bkash, nagad, sslcommerz)
                        // so unverified automated checkout attempts are never falsely marked as approved by manual cash/counter collection.
                        $cancelOtherPending = $pdo->prepare("UPDATE payment_transactions SET status = 'failed', raw_response = CONCAT(COALESCE(raw_response, ''), '\n[Admin manual approval superseded online checkout attempt]') WHERE invoice_id = ? AND gateway != 'manual_admin' AND status IN ('pending', 'initiated')");
                        $cancelOtherPending->execute([$id]);

                        // 2. Manual admin approval must strictly reuse only prior manual_admin attempts
                        $findTx = $pdo->prepare("SELECT id FROM payment_transactions WHERE invoice_id = ? AND gateway = 'manual_admin' AND status IN ('pending', 'initiated') ORDER BY id DESC LIMIT 1");
                        $findTx->execute([$id]);
                        $trxId = (int)$findTx->fetchColumn();

                        if (!$trxId) {
                            // 128-bit cryptographic entropy (16 bytes = 32 hex chars) to ensure collision-free generation
                            // Total code length: 'ADMIN_MANUAL_' (13) + id (up to 8) + '_' (1) + time() (10) + '_' (1) + 32 = ~65 chars (fits varchar(100))
                            $maxAttempts = 3;
                            for ($attempt = 1; $attempt <= $maxAttempts; $attempt++) {
                                try {
                                    $entropy = bin2hex(random_bytes(16));
                                    $trxCode = 'ADMIN_MANUAL_' . $id . '_' . time() . '_' . $entropy;
                                    $auditMeta = json_encode([
                                        'admin_id' => $adminId,
                                        'admin_username' => $adminUser,
                                        'admin_role' => $adminRole,
                                        'approved_via' => 'admin_invoices',
                                        'client_ip' => $_SERVER['REMOTE_ADDR'] ?? '127.0.0.1',
                                        'timestamp' => date('c'),
                                        'manual_reference' => substr(trim((string)($_POST['payment_reference'] ?? '')), 0, 100)
                                    ], JSON_UNESCAPED_UNICODE);
                                    $insTx = $pdo->prepare("INSERT INTO payment_transactions (invoice_id, user_id, gateway, trx_id, amount, status, raw_response, created_at) VALUES (?, ?, 'manual_admin', ?, ?, 'pending', ?, NOW())");
                                    $insTx->execute([$id, (int)$curRow['user_id'], $trxCode, (float)$curRow['amount'], $auditMeta]);
                                    $trxId = (int)$pdo->lastInsertId();
                                    break;
                                } catch (PDOException $pe) {
                                    $driverCode = (int)($pe->errorInfo[1] ?? 0);
                                    $msg = $pe->getMessage();
                                    // Bounded retry strictly when collision is on target unique index 'uq_gateway_trx'
                                    $isTargetCollision = ($driverCode === 1062 && (
                                        stripos($msg, 'uq_gateway_trx') !== false ||
                                        (stripos($msg, $trxCode) !== false && stripos($msg, 'PRIMARY') === false)
                                    ));
                                    $isSqliteTarget = ($driverCode === 19 && (
                                        stripos($msg, 'uq_gateway_trx') !== false ||
                                        stripos($msg, 'payment_transactions.trx_id') !== false
                                    ));
                                    if ($attempt < $maxAttempts && ($isTargetCollision || $isSqliteTarget)) {
                                        continue; // Bounded retry strictly on unique transaction collision
                                    }
                                    throw $pe;
                                }
                            }
                        }

                        $settleRes = PaymentSettlementService::settleAdminManualApproval($pdo, $trxId, $adminId, $adminUser);
                        if ($settleRes['status'] === 'error') {
                            throw new Exception($settleRes['message']);
                        }
                    } else {
                        // Paid invoices cannot be downgraded to pending or failed directly
                        if ($curRow['status'] === 'paid') {
                            throw new Exception('Paid invoices cannot be downgraded. Please use standard adjustment or credit procedures.');
                        }
                        $pdo->prepare("UPDATE invoices SET status=? WHERE id=? AND status != 'paid'")->execute([$targetStatus, $id]);
                    }

                    if (function_exists('app_log')) {
                        app_log('invoices', "Admin #{$_SESSION['admin_id']} ({$adminRole}) changed invoice #{$id} ({$curRow['amount']} BDT) status: {$curRow['status']} -> {$targetStatus}");
                    }
                }
                $pdo->commit();

                // Post-commit deferred notification dispatch if queued
                if ($targetStatus === 'paid' && !empty($settleRes['queued_notifications'])) {
                    PaymentSettlementService::dispatchDeferredNotifications($pdo, $settleRes['queued_notifications'], $id);
                }
            } catch (Throwable $e) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                if (function_exists('app_log')) {
                    app_log('invoices_error', "Invoice #{$id} mutation error: " . $e->getMessage());
                }
                http_response_code(500);
                exit('An error occurred while updating invoice status: ' . htmlspecialchars($e->getMessage(), ENT_QUOTES, 'UTF-8'));
            }
        }
    }

    header('Location: invoices.php?' . http_build_query(array_filter([
        'search' => $_POST['search'] ?? '',
        'status' => $_POST['status_filter'] ?? '',
        'page' => $_POST['page'] ?? 1,
    ])));
    exit;
}

// Search / filter / pagination (GET is strictly read-only)
$search = trim((string)($_GET['search'] ?? ''));
$statusFilter = (string)($_GET['status'] ?? '');
$allowedStatus = ['', 'pending', 'paid', 'failed', 'cancelled'];
if (!in_array($statusFilter, $allowedStatus, true)) $statusFilter = '';
$page = max(1, (int)($_GET['page'] ?? 1));
$limit = 20;
$offset = ($page - 1) * $limit;

$where = [];
$params = [];
if ($search !== '') {
    $where[] = "(u.email LIKE ? OR i.id = ?)";
    $params[] = "%{$search}%";
    $params[] = ctype_digit($search) ? (int)$search : 0;
}
if ($statusFilter !== '') {
    $where[] = "i.status = ?";
    $params[] = $statusFilter;
}
$whereSql = $where ? ('WHERE ' . implode(' AND ', $where)) : '';

$countStmt = $pdo->prepare("SELECT COUNT(*) FROM invoices i LEFT JOIN users u ON i.user_id = u.id $whereSql");
$countStmt->execute($params);
$total = (int)$countStmt->fetchColumn();
$totalPages = max(1, (int)ceil($total / $limit));

$sql = "SELECT i.*, u.email AS user_email FROM invoices i LEFT JOIN users u ON i.user_id = u.id $whereSql ORDER BY i.id DESC LIMIT ? OFFSET ?";
$stmt = $pdo->prepare($sql);
$i = 1;
foreach ($params as $p) { $stmt->bindValue($i++, $p); }
$stmt->bindValue($i++, $limit, PDO::PARAM_INT);
$stmt->bindValue($i++, $offset, PDO::PARAM_INT);
$stmt->execute();
$rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
?>
<?php include __DIR__ . '/header.php'; ?>
<div class="main">
  <h2>Invoices (<?= e($total) ?>)</h2>

  <form method="get" style="display:flex; gap:8px; margin-bottom:12px; align-items:center;">
    <input type="text" name="search" placeholder="Search by email or invoice ID" value="<?= e($search) ?>">
    <select name="status">
      <option value="">All statuses</option>
      <option value="pending" <?= $statusFilter==='pending'?'selected':'' ?>>Pending</option>
      <option value="paid" <?= $statusFilter==='paid'?'selected':'' ?>>Paid</option>
      <option value="failed" <?= $statusFilter==='failed'?'selected':'' ?>>Failed</option>
      <option value="cancelled" <?= $statusFilter==='cancelled'?'selected':'' ?>>Cancelled</option>
    </select>
    <button type="submit">Filter</button>
    <?php if ($search !== '' || $statusFilter !== ''): ?><a href="invoices.php">Clear</a><?php endif; ?>
  </form>

  <div class="card">
    <table class="table">
      <thead><tr><th>ID</th><th>User</th><th>Bundle</th><th>Package</th><th>Amount</th><th>Status</th><th>Created</th><th>Actions</th></tr></thead>
      <tbody>
      <?php if (empty($rows)): ?>
        <tr><td colspan="8">No invoices found.</td></tr>
      <?php else: foreach($rows as $r): ?>
        <tr>
          <td><?= e($r['id']) ?></td>
          <td><?= e($r['user_email'] ?? ('user #'.$r['user_id']) ?: '-') ?></td>
          <td><?= e($r['bundle_id'] ?? '-') ?></td>
          <td><?= e($r['package_id'] ?? '-') ?></td>
          <td><?= e(number_format((float)$r['amount'],2)) ?> <?= e($r['currency']) ?></td>
          <td>
            <?php if ($r['status']==='paid'): ?><span class="badge badge-high">Paid</span>
            <?php elseif ($r['status']==='failed'): ?><span class="badge badge-low">Failed</span>
            <?php elseif ($r['status']==='cancelled'): ?><span class="badge" style="background:#fee2e2;color:#991b1b;border:1px solid #fca5a5;">Cancelled</span>
            <?php else: ?><span class="badge badge-low">Pending</span><?php endif; ?>
          </td>
          <td><?= e($r['created_at']) ?></td>
          <td>
            <?php if ($canMutateInvoices): ?>
            <div style="display:inline-flex; gap:6px; align-items:center;">
              <?php if ($r['status'] !== 'paid'): ?>
                <form method="post" style="display:inline; margin:0;" onsubmit="return confirm('Mark invoice #<?= e($r['id']) ?> as paid?');">
                  <?= csrf_field() ?>
                  <input type="hidden" name="action" value="set_status">
                  <input type="hidden" name="invoice_id" value="<?= e($r['id']) ?>">
                  <input type="hidden" name="new_status" value="paid">
                  <input type="hidden" name="search" value="<?= e($search) ?>">
                  <input type="hidden" name="status_filter" value="<?= e($statusFilter) ?>">
                  <input type="hidden" name="page" value="<?= e($page) ?>">
                  <button type="submit" class="btn-link" style="background:none;border:none;color:#0284c7;cursor:pointer;padding:0;text-decoration:underline;font:inherit;">Mark Paid</button>
                </form>
              <?php endif; ?>
              <?php if ($r['status'] !== 'failed'): ?>
                <form method="post" style="display:inline; margin:0;" onsubmit="return confirm('Mark invoice #<?= e($r['id']) ?> as failed?');">
                  <?= csrf_field() ?>
                  <input type="hidden" name="action" value="set_status">
                  <input type="hidden" name="invoice_id" value="<?= e($r['id']) ?>">
                  <input type="hidden" name="new_status" value="failed">
                  <input type="hidden" name="search" value="<?= e($search) ?>">
                  <input type="hidden" name="status_filter" value="<?= e($statusFilter) ?>">
                  <input type="hidden" name="page" value="<?= e($page) ?>">
                  <button type="submit" class="btn-link" style="background:none;border:none;color:#d97706;cursor:pointer;padding:0;text-decoration:underline;font:inherit;">Mark Failed</button>
                </form>
              <?php endif; ?>
              <?php if ($r['status'] !== 'cancelled'): ?>
                <form method="post" style="display:inline; margin:0;" onsubmit="return confirm('Cancel invoice #<?= e($r['id']) ?> (preserves audit history)?');">
                  <?= csrf_field() ?>
                  <input type="hidden" name="action" value="cancel">
                  <input type="hidden" name="invoice_id" value="<?= e($r['id']) ?>">
                  <input type="hidden" name="search" value="<?= e($search) ?>">
                  <input type="hidden" name="status_filter" value="<?= e($statusFilter) ?>">
                  <input type="hidden" name="page" value="<?= e($page) ?>">
                  <button type="submit" class="btn-link" style="background:none;border:none;color:#ef4444;cursor:pointer;padding:0;text-decoration:underline;font:inherit;">Cancel</button>
                </form>
              <?php endif; ?>
            </div>
            <?php else: ?>
              <span style="color:#64748b;font-size:0.85rem;">Read-only</span>
            <?php endif; ?>
          </td>
        </tr>
      <?php endforeach; endif; ?>
      </tbody>
    </table>

    <div style="margin-top:12px;">
      <?php if ($page > 1): ?><a href="?page=<?= $page-1 ?>&search=<?= urlencode($search) ?>&status=<?= urlencode($statusFilter) ?>">⬅ Prev</a><?php endif; ?>
      Page <?= $page ?> of <?= $totalPages ?>
      <?php if ($page < $totalPages): ?><a href="?page=<?= $page+1 ?>&search=<?= urlencode($search) ?>&status=<?= urlencode($statusFilter) ?>">Next ➡</a><?php endif; ?>
    </div>
  </div>
</div>
<?php include __DIR__ . '/footer.php'; ?>
