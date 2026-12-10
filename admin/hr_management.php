<?php
declare(strict_types=1);

require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../includes/lib/AdminAuth.php';

$currentAdmin = AdminAuth::requireAdmin($pdo);
$adminRole = strtolower((string)($currentAdmin['role'] ?? 'support'));
if (!in_array($adminRole, ['superadmin', 'admin'], true)) {
    http_response_code(403);
    die('Access Denied: HR & Payroll management is restricted to superadmin and admin roles.');
}

$message = '';
$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_verify()) {
        $error = 'Security check failed (CSRF).';
    } else {
        $action = trim((string)($_POST['action'] ?? ''));

        if ($action === 'add_employee') {
            $name = trim((string)($_POST['full_name'] ?? ''));
            $role = trim((string)($_POST['role_title'] ?? 'Field Technician'));
            $dept = trim((string)($_POST['department'] ?? 'NOC & Fiber'));
            $phone = trim((string)($_POST['phone'] ?? ''));
            $email = trim((string)($_POST['email'] ?? ''));
            $salary = max(0, (float)($_POST['monthly_salary_bdt'] ?? 0));

            if ($name === '') {
                $error = 'Employee name is required.';
            } else {
                try {
                    $pdo->prepare("INSERT INTO hr_employees (full_name, role_title, department, phone, email, monthly_salary_bdt, joined_at) VALUES (?, ?, ?, ?, ?, ?, CURDATE())")
                        ->execute([$name, $role, $dept, $phone, $email, $salary]);
                    $message = "Staff member '{$name}' added to HR directory.";
                } catch (Throwable $e) {
                    $error = 'Could not add employee: ' . $e->getMessage();
                }
            }
        } elseif ($action === 'set_attendance') {
            $empId = filter_var($_POST['employee_id'] ?? null, FILTER_VALIDATE_INT);
            $att = trim((string)($_POST['attendance_status'] ?? 'present'));
            if ($empId && in_array($att, ['present', 'absent', 'on_leave'], true)) {
                $pdo->prepare("UPDATE hr_employees SET attendance_status = ? WHERE id = ?")->execute([$att, $empId]);
                $message = "Attendance updated to {$att}.";
            }
        } elseif ($action === 'record_payroll') {
            $empId = filter_var($_POST['employee_id'] ?? null, FILTER_VALIDATE_INT);
            $month = trim((string)($_POST['pay_month'] ?? date('Y-m')));
            $amount = max(0, (float)($_POST['amount_bdt'] ?? 0));
            $disbRef = trim((string)($_POST['disbursement_ref'] ?? ''));
            $note = trim((string)($_POST['note'] ?? 'Monthly salary'));
            if ($empId && $amount > 0) {
                $dupChk = $pdo->prepare("SELECT id FROM hr_payroll_logs WHERE employee_id = ? AND pay_month = ? LIMIT 1");
                $dupChk->execute([$empId, $month]);
                if ($dupChk->fetch()) {
                    $error = "Payroll entry for employee #{$empId} in {$month} already exists (duplicate prevented).";
                } else {
                    $payStatus = $disbRef !== '' ? 'paid' : 'pending';
                    $fullNote = $disbRef !== '' ? ($note . ' [Ref: ' . $disbRef . ']') : ($note . ' [Recorded - Pending Disbursement Ref]');
                    $pdo->prepare("INSERT INTO hr_payroll_logs (employee_id, pay_month, amount_bdt, status, note) VALUES (?, ?, ?, ?, ?)")
                        ->execute([$empId, $month, $amount, $payStatus, $fullNote]);
                    $message = $disbRef !== ''
                        ? ("Payroll of BDT " . number_format($amount, 0) . " recorded as PAID (Ref: {$disbRef}).")
                        : ("Payroll of BDT " . number_format($amount, 0) . " recorded as PENDING (no disbursement reference provided).");
                }
            }
        }
    }
}

$employees = [];
$payrollLogs = [];
$totalPayroll = 0.0;

try { $employees = $pdo->query("SELECT * FROM hr_employees ORDER BY id DESC")->fetchAll(PDO::FETCH_ASSOC) ?: []; } catch (Throwable $e) {}
try {
    $payrollLogs = $pdo->query("SELECT l.*, e.full_name, e.role_title FROM hr_payroll_logs l LEFT JOIN hr_employees e ON l.employee_id = e.id ORDER BY l.id DESC LIMIT 20")->fetchAll(PDO::FETCH_ASSOC) ?: [];
    $totalPayroll = (float)($pdo->query("SELECT COALESCE(SUM(monthly_salary_bdt), 0) FROM hr_employees WHERE status = 'active'")->fetchColumn() ?: 0);
} catch (Throwable $e) {}

include __DIR__ . '/header.php';
?>
<div class="main">
  <div style="display:flex;flex-wrap:wrap;justify-content:space-between;align-items:center;gap:12px;margin-bottom:18px;">
    <div>
      <h2 style="margin:0;">👥 HR, Staff Attendance & Payroll Management</h2>
      <p style="margin:4px 0 0;color:#94a3b8;font-size:0.9rem;">Manage ISP technicians, NOC staff, attendance, and monthly salary disbursal.</p>
    </div>
    <div style="display:flex;gap:8px;">
      <a href="stock_accounts.php" class="btn small">Stock & Accounts</a>
      <a href="ai_assistant.php" class="btn small">AI Copilot</a>
    </div>
  </div>

  <?php if ($message !== ''): ?><div class="card" style="border-color:rgba(16,185,129,0.45);background:rgba(16,185,129,0.12);color:#6ee7b7;margin-bottom:16px;"><?= h($message) ?></div><?php endif; ?>
  <?php if ($error !== ''): ?><div class="card" style="border-color:rgba(239,68,68,0.45);background:rgba(239,68,68,0.12);color:#fca5a5;margin-bottom:16px;"><?= h($error) ?></div><?php endif; ?>

  <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(200px,1fr));gap:14px;margin-bottom:18px;">
    <div class="card" style="margin:0;">
      <div style="color:#94a3b8;font-size:0.78rem;text-transform:uppercase;">Active Staff</div>
      <div style="font-size:1.55rem;font-weight:800;color:#38bdf8;margin:6px 0;"><?= count($employees) ?></div>
    </div>
    <div class="card" style="margin:0;">
      <div style="color:#94a3b8;font-size:0.78rem;text-transform:uppercase;">Monthly Payroll Commitment</div>
      <div style="font-size:1.55rem;font-weight:800;color:#34d399;margin:6px 0;">BDT <?= number_format($totalPayroll, 0) ?></div>
    </div>
  </div>

  <div class="card" style="margin-bottom:18px;">
    <h3 style="margin-top:0;">➕ Add Staff Member</h3>
    <form method="post" style="display:grid;grid-template-columns:repeat(auto-fit,minmax(180px,1fr));gap:10px;">
      <?= csrf_field() ?>
      <input type="hidden" name="action" value="add_employee">
      <input type="text" name="full_name" placeholder="Full Name" required>
      <input type="text" name="role_title" placeholder="Role (e.g. NOC Engineer)" value="Field Technician">
      <input type="text" name="department" placeholder="Department" value="NOC & Fiber">
      <input type="text" name="phone" placeholder="Phone">
      <input type="email" name="email" placeholder="Email">
      <input type="number" name="monthly_salary_bdt" placeholder="Monthly Salary (BDT)" min="0" step="100" required>
      <button type="submit">Add Employee</button>
    </form>
  </div>

  <div class="card" style="margin-bottom:18px;">
    <h3 style="margin-top:0;">📋 Staff Directory, Attendance & Quick Salary Pay</h3>
    <div style="overflow-x:auto;">
      <table>
        <tr><th>Name</th><th>Role & Dept</th><th>Contact</th><th>Salary</th><th>Attendance</th><th>Pay Salary</th></tr>
        <?php if (empty($employees)): ?><tr><td colspan="6">No staff added yet.</td></tr><?php endif; ?>
        <?php foreach ($employees as $emp): ?>
          <tr>
            <td><strong><?= h((string)$emp['full_name']) ?></strong></td>
            <td><?= h((string)$emp['role_title']) ?> · <?= h((string)$emp['department']) ?></td>
            <td><?= h((string)($emp['phone'] ?: $emp['email'] ?: '—')) ?></td>
            <td>BDT <?= number_format((float)$emp['monthly_salary_bdt'], 0) ?></td>
            <td>
              <form method="post" style="display:flex;gap:6px;">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="set_attendance">
                <input type="hidden" name="employee_id" value="<?= (int)$emp['id'] ?>">
                <select name="attendance_status">
                  <?php foreach (['present', 'absent', 'on_leave'] as $att): ?>
                    <option value="<?= $att ?>" <?= $emp['attendance_status'] === $att ? 'selected' : '' ?>><?= ucfirst(str_replace('_', ' ', $att)) ?></option>
                  <?php endforeach; ?>
                </select>
                <button type="submit" class="btn small">Save</button>
              </form>
            </td>
            <td>
              <form method="post" style="display:flex;gap:6px;">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="record_payroll">
                <input type="hidden" name="employee_id" value="<?= (int)$emp['id'] ?>">
                <input type="hidden" name="pay_month" value="<?= date('Y-m') ?>">
                <input type="hidden" name="amount_bdt" value="<?= (float)$emp['monthly_salary_bdt'] ?>">
                <button type="submit" class="btn small">Pay <?= date('M') ?></button>
              </form>
            </td>
          </tr>
        <?php endforeach; ?>
      </table>
    </div>
  </div>

  <div class="card">
    <h3 style="margin-top:0;">💵 Recent Payroll Disbursals</h3>
    <div style="overflow-x:auto;">
      <table>
        <tr><th>Employee</th><th>Role</th><th>Month</th><th>Amount</th><th>Status</th><th>Paid At</th></tr>
        <?php if (empty($payrollLogs)): ?><tr><td colspan="6">No payroll payments recorded yet.</td></tr><?php endif; ?>
        <?php foreach ($payrollLogs as $pl): ?>
          <tr>
            <td><?= h((string)$pl['full_name']) ?></td>
            <td><?= h((string)$pl['role_title']) ?></td>
            <td><?= h((string)$pl['pay_month']) ?></td>
            <td>BDT <?= number_format((float)$pl['amount_bdt'], 0) ?></td>
            <td><?= h(strtoupper((string)$pl['status'])) ?></td>
            <td><?= h((string)$pl['paid_at']) ?></td>
          </tr>
        <?php endforeach; ?>
      </table>
    </div>
  </div>
</div>
<?php include __DIR__ . '/footer.php'; ?>
