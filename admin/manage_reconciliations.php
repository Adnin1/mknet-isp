<?php
/**
 * admin/manage_reconciliations.php — Payment Reconciliations & Duplicate Capture Management
 *
 * Provides a protected administrative interface for reviewing, auditing, and resolving
 * duplicate or late provider payments recorded in the payment_reconciliations ledger.
 *
 * @since V9.4.9
 */

declare(strict_types=1);

require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../includes/lib/PaymentSettlementService.php';

if (session_status() === PHP_SESSION_NONE) session_start();
if (!isset($_SESSION['admin_id'])) {
    header('Location: login.php');
    exit;
}

$adminId = (int)$_SESSION['admin_id'];
$adminRole = strtolower((string)($_SESSION['admin_role'] ?? ''));
$adminUsername = (string)($_SESSION['admin_username'] ?? $_SESSION['admin_name'] ?? 'admin');

// RBAC: superadmin, admin, accountant, manager are authorized to view and resolve
$allowedRoles = ['superadmin', 'super_admin', 'admin', 'accountant', 'manager'];
if (!in_array($adminRole, $allowedRoles, true)) {
    http_response_code(403);
    die('Forbidden: Insufficient privileges to access financial reconciliations.');
}

$canResolve = in_array($adminRole, ['superadmin', 'super_admin', 'admin', 'accountant'], true);

$flashMessage = '';
$flashType = '';

// Handle POST Resolution Action
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    if (!csrf_verify()) {
        http_response_code(403);
        die('CSRF token mismatch. Please reload the page and try again.');
    }

    if (!$canResolve) {
        http_response_code(403);
        die('Forbidden: Your role does not have authorization to resolve financial reconciliation items.');
    }

    $action = (string)$_POST['action'];
    if ($action === 'resolve_reconciliation') {
        $recId = (int)($_POST['reconciliation_id'] ?? 0);
        $resolutionAction = (string)($_POST['resolution_action'] ?? '');
        $adminNotes = (string)($_POST['admin_notes'] ?? '');

        $refundRef = trim((string)($_POST['refund_reference'] ?? ''));
        $creditRef = trim((string)($_POST['credit_reference'] ?? ''));

        if ($recId <= 0) {
            $_SESSION['flash_msg'] = 'Invalid reconciliation record ID.';
            $_SESSION['flash_type'] = 'error';
        } else {
            $res = PaymentSettlementService::resolveReconciliation(
                $pdo,
                $recId,
                $resolutionAction,
                $adminNotes,
                $adminId,
                $adminUsername,
                [
                    'refund_reference' => $refundRef,
                    'credit_reference' => $creditRef
                ]
            );

            if ($res['status'] === 'resolved') {
                $_SESSION['flash_msg'] = $res['message'];
                $_SESSION['flash_type'] = 'success';
            } else {
                $_SESSION['flash_msg'] = $res['message'];
                $_SESSION['flash_type'] = 'error';
            }
        }
    }

    header('Location: manage_reconciliations.php?' . http_build_query(array_filter([
        'status' => $_POST['filter_status'] ?? '',
        'search' => $_POST['filter_search'] ?? '',
        'page' => $_POST['filter_page'] ?? 1
    ])));
    exit;
}

if (!empty($_SESSION['flash_msg'])) {
    $flashMessage = (string)$_SESSION['flash_msg'];
    $flashType = (string)($_SESSION['flash_type'] ?? 'info');
    unset($_SESSION['flash_msg'], $_SESSION['flash_type']);
}

// Search and Filter parameters
$filterStatus = trim((string)($_GET['status'] ?? ''));
$allowedStatuses = ['', 'pending_review', 'refund_pending', 'refunded', 'credit_applied', 'rejected'];
if (!in_array($filterStatus, $allowedStatuses, true)) $filterStatus = '';

$search = trim((string)($_GET['search'] ?? ''));
$page = max(1, (int)($_GET['page'] ?? 1));
$limit = 20;
$offset = ($page - 1) * $limit;

// Ensure table exists safely
$tableExists = false;
try {
    $chk = $pdo->query("SHOW TABLES LIKE 'payment_reconciliations'")->fetch();
    $tableExists = !empty($chk);
} catch (Throwable $e) {}

$records = [];
$totalRecords = 0;
$pendingCount = 0;
$pendingAmount = 0.0;
$resolvedCount = 0;

if ($tableExists) {
    try {
        $pendingCount = (int)$pdo->query("SELECT COUNT(*) FROM payment_reconciliations WHERE reconciliation_status IN ('pending_review', 'refund_pending')")->fetchColumn();
        $pendingAmount = (float)$pdo->query("SELECT COALESCE(SUM(amount), 0) FROM payment_reconciliations WHERE reconciliation_status IN ('pending_review', 'refund_pending')")->fetchColumn();
        $resolvedCount = (int)$pdo->query("SELECT COUNT(*) FROM payment_reconciliations WHERE reconciliation_status IN ('refunded', 'credit_applied', 'rejected')")->fetchColumn();

        $where = [];
        $params = [];

        if ($filterStatus !== '') {
            $where[] = "r.reconciliation_status = ?";
            $params[] = $filterStatus;
        }

        if ($search !== '') {
            $where[] = "(r.gateway_txn_id LIKE ? OR r.invoice_id = ? OR u.email LIKE ? OR u.name LIKE ?)";
            $params[] = "%{$search}%";
            $params[] = ctype_digit($search) ? (int)$search : 0;
            $params[] = "%{$search}%";
            $params[] = "%{$search}%";
        }

        $whereClause = !empty($where) ? "WHERE " . implode(" AND ", $where) : "";

        // Total count for pagination
        $countStmt = $pdo->prepare("SELECT COUNT(*) FROM payment_reconciliations r LEFT JOIN users u ON r.user_id = u.id {$whereClause}");
        $countStmt->execute($params);
        $totalRecords = (int)$countStmt->fetchColumn();

        // Fetch page records
        $dataSql = "
            SELECT r.*, u.name AS user_name, u.email AS user_email, u.phone AS user_phone,
                   a.username AS admin_resolved_name
            FROM payment_reconciliations r
            LEFT JOIN users u ON r.user_id = u.id
            LEFT JOIN admins a ON r.resolved_by_admin_id = a.id
            {$whereClause}
            ORDER BY (r.reconciliation_status = 'pending_review') DESC, r.id DESC
            LIMIT ? OFFSET ?
        ";
        $dataStmt = $pdo->prepare($dataSql);
        $execParams = array_merge($params, [$limit, $offset]);
        // Bind parameters safely for LIMIT/OFFSET
        $bindIdx = 1;
        foreach ($params as $p) {
            $dataStmt->bindValue($bindIdx++, $p);
        }
        $dataStmt->bindValue($bindIdx++, $limit, PDO::PARAM_INT);
        $dataStmt->bindValue($bindIdx++, $offset, PDO::PARAM_INT);
        $dataStmt->execute();
        $records = $dataStmt->fetchAll(PDO::FETCH_ASSOC);
    } catch (Throwable $e) {
        $flashMessage = "Database error querying reconciliations: " . $e->getMessage();
        $flashType = "error";
    }
}

$totalPages = max(1, (int)ceil($totalRecords / $limit));

$pageTitle = "Payment Reconciliations — MK Net Admin";
include __DIR__ . '/header.php';
?>

<div class="main-wrapper" style="display:flex;">
  <?php include __DIR__ . '/sidebar.php'; ?>

  <main class="content-area" style="flex:1; padding:24px; min-width:0;">
    <div style="display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:16px; margin-bottom:24px;">
      <div>
        <h1 style="margin:0; font-size:1.75rem; font-weight:700; color:#0f172a;">Payment Reconciliations</h1>
        <p style="margin:4px 0 0 0; color:#64748b; font-size:0.95rem;">Review and resolve duplicate or late provider payment captures preserved in the financial ledger.</p>
      </div>
      <div>
        <a href="invoices.php" class="btn" style="display:inline-flex; align-items:center; gap:8px; padding:10px 16px; background:#f1f5f9; color:#334155; border-radius:8px; text-decoration:none; font-weight:600; font-size:0.9rem;">
          <i class="fa-solid fa-arrow-left"></i> Back to Invoices
        </a>
      </div>
    </div>

    <?php if (!empty($flashMessage)): ?>
      <div style="padding:14px 18px; border-radius:8px; margin-bottom:20px; font-weight:600; font-size:0.95rem; <?= $flashType === 'success' ? 'background:#dcfce7; color:#166534; border:1px solid #bbf7d0;' : 'background:#fee2e2; color:#991b1b; border:1px solid #fecaca;' ?>">
        <i class="fa-solid <?= $flashType === 'success' ? 'fa-circle-check' : 'fa-triangle-exclamation' ?>"></i>
        <?= htmlspecialchars($flashMessage, ENT_QUOTES, 'UTF-8') ?>
      </div>
    <?php endif; ?>

    <!-- Summary Metrics -->
    <div style="display:grid; grid-template-columns:repeat(auto-fit, minmax(220px, 1fr)); gap:16px; margin-bottom:24px;">
      <div style="background:#fff; padding:18px 20px; border-radius:12px; border:1px solid #e2e8f0; box-shadow:0 1px 3px rgba(0,0,0,0.05);">
        <div style="color:#64748b; font-size:0.85rem; font-weight:700; text-transform:uppercase; letter-spacing:0.5px;">Pending Action</div>
        <div style="font-size:1.85rem; font-weight:800; color:#f59e0b; margin-top:4px;"><?= number_format($pendingCount) ?></div>
        <div style="font-size:0.85rem; color:#64748b; margin-top:4px;">Amount: <strong>৳<?= number_format($pendingAmount, 2) ?></strong></div>
      </div>
      <div style="background:#fff; padding:18px 20px; border-radius:12px; border:1px solid #e2e8f0; box-shadow:0 1px 3px rgba(0,0,0,0.05);">
        <div style="color:#64748b; font-size:0.85rem; font-weight:700; text-transform:uppercase; letter-spacing:0.5px;">Resolved / Closed</div>
        <div style="font-size:1.85rem; font-weight:800; color:#10b981; margin-top:4px;"><?= number_format($resolvedCount) ?></div>
        <div style="font-size:0.85rem; color:#64748b; margin-top:4px;">Audited & processed cases</div>
      </div>
      <div style="background:#fff; padding:18px 20px; border-radius:12px; border:1px solid #e2e8f0; box-shadow:0 1px 3px rgba(0,0,0,0.05);">
        <div style="color:#64748b; font-size:0.85rem; font-weight:700; text-transform:uppercase; letter-spacing:0.5px;">Total Records</div>
        <div style="font-size:1.85rem; font-weight:800; color:#3b82f6; margin-top:4px;"><?= number_format($totalRecords) ?></div>
        <div style="font-size:0.85rem; color:#64748b; margin-top:4px;">100% captured financial trail</div>
      </div>
    </div>

    <!-- Filters and Search -->
    <div style="background:#fff; padding:16px 20px; border-radius:12px; border:1px solid #e2e8f0; margin-bottom:20px;">
      <form method="GET" action="manage_reconciliations.php" style="display:flex; flex-wrap:wrap; gap:12px; align-items:center;">
        <div style="flex:1; min-width:240px;">
          <input type="text" name="search" value="<?= htmlspecialchars($search, ENT_QUOTES, 'UTF-8') ?>" placeholder="Search by TrxID, Invoice ID, Customer..." style="width:100%; padding:10px 14px; border:1px solid #cbd5e1; border-radius:8px; font-size:0.9rem;">
        </div>
        <div>
          <select name="status" style="padding:10px 14px; border:1px solid #cbd5e1; border-radius:8px; font-size:0.9rem; background:#fff;">
            <option value="">All Statuses</option>
            <option value="pending_review" <?= $filterStatus === 'pending_review' ? 'selected' : '' ?>>Pending Review</option>
            <option value="credit_applied" <?= $filterStatus === 'credit_applied' ? 'selected' : '' ?>>Credit Applied</option>
            <option value="refunded" <?= $filterStatus === 'refunded' ? 'selected' : '' ?>>Refunded</option>
            <option value="refund_pending" <?= $filterStatus === 'refund_pending' ? 'selected' : '' ?>>Refund Pending</option>
            <option value="rejected" <?= $filterStatus === 'rejected' ? 'selected' : '' ?>>Rejected / Unmatched</option>
          </select>
        </div>
        <div>
          <button type="submit" style="padding:10px 18px; background:#0284c7; color:#fff; border:none; border-radius:8px; font-weight:600; font-size:0.9rem; cursor:pointer;">
            <i class="fa-solid fa-filter"></i> Filter
          </button>
          <?php if ($search !== '' || $filterStatus !== ''): ?>
            <a href="manage_reconciliations.php" style="margin-left:8px; color:#64748b; text-decoration:none; font-size:0.9rem;">Reset</a>
          <?php endif; ?>
        </div>
      </form>
    </div>

    <!-- Reconciliations Table -->
    <div style="background:#fff; border-radius:12px; border:1px solid #e2e8f0; overflow:hidden; box-shadow:0 1px 3px rgba(0,0,0,0.05);">
      <div style="overflow-x:auto;">
        <table style="width:100%; border-collapse:collapse; text-align:left; font-size:0.9rem;">
          <thead>
            <tr style="background:#f8fafc; border-bottom:1px solid #e2e8f0; color:#475569; font-weight:700;">
              <th style="padding:14px 16px;">ID</th>
              <th style="padding:14px 16px;">Date & Time</th>
              <th style="padding:14px 16px;">Invoice / Customer</th>
              <th style="padding:14px 16px;">Gateway & TrxID</th>
              <th style="padding:14px 16px;">Captured Amount</th>
              <th style="padding:14px 16px;">Status</th>
              <th style="padding:14px 16px;">Audit Notes & Resolution</th>
              <th style="padding:14px 16px; text-align:center;">Action</th>
            </tr>
          </thead>
          <tbody>
            <?php if (empty($records)): ?>
              <tr>
                <td colspan="8" style="padding:36px; text-align:center; color:#94a3b8;">
                  <i class="fa-solid fa-check-circle" style="font-size:2.5rem; margin-bottom:12px; color:#cbd5e1; display:block;"></i>
                  No reconciliation records found matching criteria.
                </td>
              </tr>
            <?php else: ?>
              <?php foreach ($records as $r): ?>
                <?php
                  $st = $r['reconciliation_status'];
                  $badgeBg = '#f1f5f9'; $badgeColor = '#475569';
                  if ($st === 'pending_review') { $badgeBg = '#fef3c7'; $badgeColor = '#b45309'; }
                  elseif ($st === 'credit_applied') { $badgeBg = '#dcfce7'; $badgeColor = '#15803d'; }
                  elseif ($st === 'refunded') { $badgeBg = '#e0f2fe'; $badgeColor = '#0369a1'; }
                  elseif ($st === 'rejected') { $badgeBg = '#fee2e2'; $badgeColor = '#b91c1c'; }
                ?>
                <tr style="border-bottom:1px solid #f1f5f9;">
                  <td style="padding:14px 16px; font-weight:700; color:#334155;">#<?= (int)$r['id'] ?></td>
                  <td style="padding:14px 16px; color:#64748b; white-space:nowrap;">
                    <?= htmlspecialchars(date('M d, Y H:i', strtotime($r['created_at'])), ENT_QUOTES, 'UTF-8') ?>
                  </td>
                  <td style="padding:14px 16px;">
                    <div><a href="invoices.php?search=<?= (int)$r['invoice_id'] ?>" style="font-weight:700; color:#0284c7; text-decoration:none;">Invoice #<?= (int)$r['invoice_id'] ?></a></div>
                    <div style="font-size:0.85rem; color:#475569;"><?= htmlspecialchars((string)($r['user_name'] ?? 'Customer #' . $r['user_id']), ENT_QUOTES, 'UTF-8') ?></div>
                    <div style="font-size:0.8rem; color:#94a3b8;"><?= htmlspecialchars((string)($r['user_email'] ?? $r['user_phone'] ?? ''), ENT_QUOTES, 'UTF-8') ?></div>
                  </td>
                  <td style="padding:14px 16px;">
                    <div style="font-weight:600; text-transform:uppercase; color:#0f172a; font-size:0.85rem;"><?= htmlspecialchars($r['gateway'], ENT_QUOTES, 'UTF-8') ?></div>
                    <code style="font-size:0.8rem; background:#f1f5f9; padding:2px 6px; border-radius:4px; color:#334155;"><?= htmlspecialchars($r['gateway_txn_id'], ENT_QUOTES, 'UTF-8') ?></code>
                  </td>
                  <td style="padding:14px 16px; font-weight:700; color:#0f172a; white-space:nowrap;">
                    ৳<?= number_format((float)$r['amount'], 2) ?> <span style="font-size:0.75rem; color:#64748b;"><?= htmlspecialchars($r['currency'], ENT_QUOTES, 'UTF-8') ?></span>
                  </td>
                  <td style="padding:14px 16px;">
                    <span style="display:inline-block; padding:4px 10px; border-radius:20px; font-size:0.8rem; font-weight:700; background:<?= $badgeBg ?>; color:<?= $badgeColor ?>;">
                      <?= htmlspecialchars(str_replace('_', ' ', strtoupper($st)), ENT_QUOTES, 'UTF-8') ?>
                    </span>
                  </td>
                  <td style="padding:14px 16px; font-size:0.85rem; color:#475569; max-width:260px;">
                    <?php if (!empty($r['admin_notes'])): ?>
                      <div style="white-space:pre-wrap; max-height:80px; overflow-y:auto;"><?= htmlspecialchars($r['admin_notes'], ENT_QUOTES, 'UTF-8') ?></div>
                    <?php else: ?>
                      <span style="color:#94a3b8; font-style:italic;">No notes recorded</span>
                    <?php endif; ?>
                    <?php if (!empty($r['resolved_at'])): ?>
                      <div style="margin-top:4px; font-size:0.75rem; color:#64748b;">Resolved at <?= htmlspecialchars($r['resolved_at'], ENT_QUOTES, 'UTF-8') ?></div>
                    <?php endif; ?>
                  </td>
                  <td style="padding:14px 16px; text-align:center;">
                    <?php if ($canResolve && in_array($st, ['pending_review', 'refund_pending'], true)): ?>
                      <button type="button" onclick="openResolveModal(<?= (int)$r['id'] ?>, <?= (int)$r['invoice_id'] ?>, '<?= htmlspecialchars($r['amount'], ENT_QUOTES, 'UTF-8') ?>', '<?= htmlspecialchars($r['gateway_txn_id'], ENT_QUOTES, 'UTF-8') ?>')" style="padding:8px 14px; background:#0f172a; color:#fff; border:none; border-radius:6px; font-size:0.85rem; font-weight:600; cursor:pointer;">
                        Resolve
                      </button>
                    <?php else: ?>
                      <span style="color:#94a3b8; font-size:0.85rem;"><i class="fa-solid fa-lock"></i> Closed</span>
                    <?php endif; ?>
                  </td>
                </tr>
              <?php endforeach; ?>
            <?php endif; ?>
          </tbody>
        </table>
      </div>

      <!-- Pagination -->
      <?php if ($totalPages > 1): ?>
        <div style="display:flex; justify-content:space-between; align-items:center; padding:14px 20px; background:#f8fafc; border-top:1px solid #e2e8f0; font-size:0.85rem; color:#64748b;">
          <div>Showing page <?= $page ?> of <?= $totalPages ?> (Total <?= $totalRecords ?> items)</div>
          <div style="display:flex; gap:6px;">
            <?php for ($p = 1; $p <= $totalPages; $p++): ?>
              <a href="manage_reconciliations.php?<?= http_build_query(array_merge($_GET, ['page' => $p])) ?>" style="padding:6px 12px; border-radius:6px; text-decoration:none; font-weight:600; <?= $p === $page ? 'background:#0284c7; color:#fff;' : 'background:#fff; color:#334155; border:1px solid #cbd5e1;' ?>">
                <?= $p ?>
              </a>
            <?php endfor; ?>
          </div>
        </div>
      <?php endif; ?>
    </div>
  </main>
</div>

<!-- Resolution Modal -->
<div id="resolveModal" style="display:none; position:fixed; top:0; left:0; width:100%; height:100%; background:rgba(0,0,0,0.5); z-index:9999; align-items:center; justify-content:center;">
  <div style="background:#fff; width:100%; max-width:480px; border-radius:12px; padding:24px; box-shadow:0 10px 25px rgba(0,0,0,0.2); margin:16px;">
    <h3 style="margin:0 0 12px 0; font-size:1.25rem; color:#0f172a;">Resolve Payment Reconciliation</h3>
    <p id="modalDesc" style="color:#64748b; font-size:0.9rem; margin-bottom:18px;"></p>

    <form method="POST" action="manage_reconciliations.php">
      <?= csrf_field() ?>
      <input type="hidden" name="action" value="resolve_reconciliation">
      <input type="hidden" name="reconciliation_id" id="modalRecId" value="">
      <input type="hidden" name="filter_status" value="<?= htmlspecialchars($filterStatus, ENT_QUOTES, 'UTF-8') ?>">
      <input type="hidden" name="filter_search" value="<?= htmlspecialchars($search, ENT_QUOTES, 'UTF-8') ?>">
      <input type="hidden" name="filter_page" value="<?= (int)$page ?>">

      <div style="margin-bottom:16px;">
        <label style="display:block; font-size:0.85rem; font-weight:700; color:#334155; margin-bottom:6px;">Resolution Action</label>
        <select name="resolution_action" id="resolutionActionSelect" required onchange="toggleReferenceFields()" style="width:100%; padding:10px 12px; border:1px solid #cbd5e1; border-radius:8px; font-size:0.9rem; background:#fff;">
          <option value="credit_applied">Apply as Account Credit (Advance ISP Balance)</option>
          <option value="refunded">Manual Offline / Portal Refund Issued</option>
          <option value="refund_pending">Mark Refund Pending Authorization</option>
          <option value="rejected">Reject / Unmatched Transaction</option>
        </select>
      </div>

      <div id="refundRefDiv" style="display:none; margin-bottom:16px;">
        <label style="display:block; font-size:0.85rem; font-weight:700; color:#334155; margin-bottom:6px;">Refund Reference / TrxID (Required for Refunded)</label>
        <input type="text" name="refund_reference" id="refundRefInput" placeholder="e.g. bKash TrxID, Bank Voucher #, or Cash Receipt Ref" style="width:100%; padding:10px 12px; border:1px solid #cbd5e1; border-radius:8px; font-size:0.9rem; box-sizing:border-box;">
      </div>

      <div id="creditRefDiv" style="margin-bottom:16px;">
        <label style="display:block; font-size:0.85rem; font-weight:700; color:#334155; margin-bottom:6px;">Credit Reference / Memo #</label>
        <input type="text" name="credit_reference" id="creditRefInput" placeholder="e.g. Invoice #, Billing Adjustment Slip #" style="width:100%; padding:10px 12px; border:1px solid #cbd5e1; border-radius:8px; font-size:0.9rem; box-sizing:border-box;">
      </div>

      <div style="margin-bottom:20px;">
        <label style="display:block; font-size:0.85rem; font-weight:700; color:#334155; margin-bottom:6px;">Resolution Notes & Audit Rationale (Required)</label>
        <textarea name="admin_notes" required rows="3" placeholder="Provide investigation details, customer support ticket ref, or refund confirmation number..." style="width:100%; padding:10px 12px; border:1px solid #cbd5e1; border-radius:8px; font-size:0.9rem; box-sizing:border-box;"></textarea>
      </div>

      <div style="display:flex; justify-content:flex-end; gap:10px;">
        <button type="button" onclick="closeResolveModal()" style="padding:10px 16px; background:#f1f5f9; color:#475569; border:none; border-radius:8px; font-weight:600; cursor:pointer;">Cancel</button>
        <button type="submit" style="padding:10px 18px; background:#0f172a; color:#fff; border:none; border-radius:8px; font-weight:600; cursor:pointer;">Confirm Resolution</button>
      </div>
    </form>
  </div>
</div>

<script>
function toggleReferenceFields() {
  var action = document.getElementById('resolutionActionSelect').value;
  var refDiv = document.getElementById('refundRefDiv');
  var credDiv = document.getElementById('creditRefDiv');
  if (action === 'refunded') {
    refDiv.style.display = 'block';
    credDiv.style.display = 'none';
  } else if (action === 'credit_applied') {
    refDiv.style.display = 'none';
    credDiv.style.display = 'block';
  } else {
    refDiv.style.display = 'none';
    credDiv.style.display = 'none';
  }
}
function openResolveModal(id, invoiceId, amount, trxId) {
  document.getElementById('modalRecId').value = id;
  document.getElementById('modalDesc').innerText = 'Resolving reconciliation #' + id + ' for Invoice #' + invoiceId + ' (' + amount + ' BDT, Trx: ' + trxId + ').';
  toggleReferenceFields();
  var modal = document.getElementById('resolveModal');
  modal.style.display = 'flex';
}
function closeResolveModal() {
  document.getElementById('resolveModal').style.display = 'none';
}
</script>

<?php include __DIR__ . '/footer.php'; ?>
