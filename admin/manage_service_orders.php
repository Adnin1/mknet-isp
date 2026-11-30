<?php
declare(strict_types=1);

require_once __DIR__ . '/../config.php';

if (session_status() === PHP_SESSION_NONE) session_start();
if (!isset($_SESSION['admin_id'])) {
    header("Location: login.php");
    exit;
}

$adminRole = strtolower((string)($_SESSION['admin_role'] ?? 'admin'));
if (!in_array($adminRole, ['superadmin', 'super_admin', 'admin', 'technician', 'support'], true)) {
    http_response_code(403);
    die('Access Denied: You do not have permission to access Service Orders.');
}

$message = '';
$error = '';
$adminId = (int)$_SESSION['admin_id'];

// Handle POST actions with strict CSRF verification
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_verify()) {
        $error = 'Security check failed - please refresh and try again.';
    } else {
        $action = trim((string)($_POST['action'] ?? ''));

        if ($action === 'schedule_job') {
            $jobId = filter_input(INPUT_POST, 'job_id', FILTER_VALIDATE_INT);
            $technician = trim((string)($_POST['technician_name'] ?? ''));
            $schedDate = trim((string)($_POST['scheduled_at'] ?? ''));

            if (!$jobId || $technician === '' || $schedDate === '') {
                $error = 'Please provide technician name and scheduled date/time.';
            } else {
                $stmt = $pdo->prepare(
                    "UPDATE installation_jobs
                     SET technician_name = ?, scheduled_at = ?, status = 'scheduled'
                     WHERE id = ?"
                );
                $stmt->execute([$technician, $schedDate, $jobId]);

                // Audit log
                try {
                    $pdo->prepare("INSERT INTO admin_audit_logs (admin_id, action, target_type, target_id, details, ip_address, created_at) VALUES (?, 'schedule_job', 'installation_jobs', ?, ?, ?, NOW())")
                        ->execute([$adminId, (string)$jobId, "Scheduled tech {$technician} on {$schedDate}", $_SERVER['REMOTE_ADDR'] ?? '127.0.0.1']);
                } catch (Throwable $t) {}

                $message = "Installation job #{$jobId} successfully scheduled.";
            }
        } elseif ($action === 'complete_job') {
            $jobId = filter_input(INPUT_POST, 'job_id', FILTER_VALIDATE_INT);
            $orderId = filter_input(INPUT_POST, 'order_id', FILTER_VALIDATE_INT);
            $userId = filter_input(INPUT_POST, 'user_id', FILTER_VALIDATE_INT);
            $onuSerial = trim((string)($_POST['onu_serial'] ?? ''));
            $routerSerial = trim((string)($_POST['router_serial'] ?? ''));

            if (!$jobId || !$orderId || !$userId) {
                $error = 'Invalid job or order ID.';
            } else {
                $pdo->beginTransaction();
                try {
                    $pdo->prepare(
                        "UPDATE installation_jobs
                         SET status = 'installed', completed_at = NOW(), onu_serial = ?, router_serial = ?
                         WHERE id = ?"
                    )->execute([$onuSerial ?: null, $routerSerial ?: null, $jobId]);

                    $pdo->prepare("UPDATE service_orders SET status = 'fulfilled' WHERE id = ?")->execute([$orderId]);
                    $pdo->prepare("UPDATE users SET service_status = 'active', account_status = 'active' WHERE id = ?")->execute([$userId]);

                    // If equipment assigned, update inventory status
                    if ($onuSerial !== '') {
                        $pdo->prepare("UPDATE equipment_inventory SET status = 'installed', assigned_user_id = ?, assigned_job_id = ? WHERE serial_number = ?")
                            ->execute([$userId, $jobId, $onuSerial]);
                    }
                    if ($routerSerial !== '') {
                        $pdo->prepare("UPDATE equipment_inventory SET status = 'installed', assigned_user_id = ?, assigned_job_id = ? WHERE serial_number = ?")
                            ->execute([$userId, $jobId, $routerSerial]);
                    }

                    // Audit log
                    $pdo->prepare("INSERT INTO admin_audit_logs (admin_id, action, target_type, target_id, details, ip_address, created_at) VALUES (?, 'complete_job', 'installation_jobs', ?, ?, ?, NOW())")
                        ->execute([$adminId, (string)$jobId, "Completed installation for order #{$orderId}, customer #{$userId}", $_SERVER['REMOTE_ADDR'] ?? '127.0.0.1']);

                    $pdo->commit();
                    $message = "Installation completed and customer #{$userId} service activated!";
                } catch (Throwable $e) {
                    $pdo->rollBack();
                    $error = "Error completing installation: " . $e->getMessage();
                }
            }
        } elseif ($action === 'cancel_order') {
            $orderId = filter_input(INPUT_POST, 'order_id', FILTER_VALIDATE_INT);
            if ($orderId) {
                $pdo->prepare("UPDATE service_orders SET status = 'cancelled' WHERE id = ?")->execute([$orderId]);
                $pdo->prepare("UPDATE installation_jobs SET status = 'cancelled' WHERE service_order_id = ?")->execute([$orderId]);

                try {
                    $pdo->prepare("INSERT INTO admin_audit_logs (admin_id, action, target_type, target_id, details, ip_address, created_at) VALUES (?, 'cancel_order', 'service_orders', ?, 'Cancelled by admin', ?, NOW())")
                        ->execute([$adminId, (string)$orderId, $_SERVER['REMOTE_ADDR'] ?? '127.0.0.1']);
                } catch (Throwable $t) {}

                $message = "Service order #{$orderId} has been cancelled.";
            }
        } elseif ($action === 'update_appointment') {
            $aptId = filter_input(INPUT_POST, 'appointment_id', FILTER_VALIDATE_INT);
            $techName = trim((string)($_POST['technician_name'] ?? ''));
            $schedDate = trim((string)($_POST['scheduled_date'] ?? ''));
            $status = trim((string)($_POST['status'] ?? 'under_review'));

            if ($aptId) {
                $stmt = $pdo->prepare(
                    "UPDATE service_appointments
                     SET technician_name = ?, scheduled_date = ?, status = ?
                     WHERE id = ?"
                );
                $stmt->execute([$techName ?: null, $schedDate ?: null, $status, $aptId]);

                // Notify user
                try {
                    $uStmt = $pdo->prepare("SELECT user_id, appointment_number, request_type FROM service_appointments WHERE id = ?");
                    $uStmt->execute([$aptId]);
                    $aptData = $uStmt->fetch(PDO::FETCH_ASSOC);
                    if ($aptData) {
                        Notifier::send(
                            $pdo,
                            (int)$aptData['user_id'],
                            "Appointment Update #{$aptData['appointment_number']}",
                            "Your service request status is now: " . ucfirst($status) . ($techName ? " (Technician: {$techName})" : ""),
                            'info'
                        );
                    }
                } catch (Throwable $tNotif) {}

                $message = "Service appointment #{$aptId} successfully updated to {$status}.";
            }
        }
    }
}

// Fetch all orders with user and job details
$orders = [];
try {
    $stmt = $pdo->query(
        "SELECT so.*,
                u.customer_id, u.name AS user_name, u.phone AS user_phone, u.email AS user_email, u.service_status AS user_service_status,
                p.name AS package_name, p.speed_mbps,
                ij.id AS job_id, ij.technician_name, ij.scheduled_at, ij.completed_at, ij.status AS job_status, ij.onu_serial, ij.router_serial
         FROM service_orders so
         JOIN users u ON so.user_id = u.id
         LEFT JOIN packages p ON so.package_id = p.id
         LEFT JOIN installation_jobs ij ON ij.service_order_id = so.id
         ORDER BY so.id DESC LIMIT 100"
    );
    $orders = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (Throwable $eOrd) {
    $error = $error ?: 'Service orders / installation tables are not initialized in the database yet.';
}

// Fetch subscriber appointments
$appointments = [];
try {
    $stmtApt = $pdo->query(
        "SELECT sa.*, u.customer_id, u.name AS user_name, u.phone AS user_phone, u.email AS user_email
         FROM service_appointments sa
         JOIN users u ON sa.user_id = u.id
         ORDER BY sa.id DESC LIMIT 100"
    );
    $appointments = $stmtApt->fetchAll(PDO::FETCH_ASSOC);
} catch (Throwable $eApt) {}

$pageTitle = 'Service Orders & Installation Management — MK Net Admin';
include __DIR__ . '/header.php';
?>

<div class="main">
    <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 24px;">
        <div>
            <h2 style="margin: 0;">Service Orders & Installation Workflow</h2>
            <p style="color: #94a3b8; margin: 4px 0 0; font-size: 0.95rem;">
                Track public customer onboarding, technician dispatch, equipment assignment, and activation.
            </p>
        </div>
    </div>

    <?php if ($message): ?>
        <div style="background: rgba(16,185,129,0.15); border: 1px solid #10b981; color: #6ee7b7; padding: 12px 16px; border-radius: 8px; margin-bottom: 20px;">
            <?= h($message) ?>
        </div>
    <?php endif; ?>

    <?php if ($error): ?>
        <div style="background: rgba(239,68,68,0.15); border: 1px solid #ef4444; color: #fca5a5; padding: 12px 16px; border-radius: 8px; margin-bottom: 20px;">
            <?= h($error) ?>
        </div>
    <?php endif; ?>

    <div class="card">
        <h3>All Service Orders (<?= count($orders) ?>)</h3>

        <?php if (empty($orders)): ?>
            <p style="color: #94a3b8;">No service orders recorded yet.</p>
        <?php else: ?>
            <div style="overflow-x: auto;">
                <table style="width: 100%; border-collapse: collapse; font-size: 0.88rem;">
                    <thead>
                        <tr style="border-bottom: 1px solid rgba(255,255,255,0.1); text-align: left; color: #94a3b8;">
                            <th style="padding: 10px;">Order #</th>
                            <th style="padding: 10px;">Customer</th>
                            <th style="padding: 10px;">Package</th>
                            <th style="padding: 10px;">Address / Area</th>
                            <th style="padding: 10px;">Order Status</th>
                            <th style="padding: 10px;">Installation</th>
                            <th style="padding: 10px;">Technician / Schedule</th>
                            <th style="padding: 10px;">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($orders as $o): ?>
                            <tr style="border-bottom: 1px solid rgba(255,255,255,0.05);">
                                <td style="padding: 10px; font-weight: 700; color: #fff;">
                                    <?= h($o['order_number']) ?>
                                    <div style="font-size: 0.75rem; color: #94a3b8; font-weight: normal;"><?= date('d M Y', strtotime($o['created_at'])) ?></div>
                                </td>
                                <td style="padding: 10px;">
                                    <div style="font-weight: 700; color: #38bdf8;"><?= h($o['customer_id'] ?? ('MK-' . $o['user_id'])) ?></div>
                                    <div style="color: #fff;"><?= h($o['user_name'] ?: 'Customer') ?></div>
                                    <div style="color: #94a3b8; font-size: 0.8rem;"><?= h($o['user_phone']) ?></div>
                                </td>
                                <td style="padding: 10px;">
                                    <strong style="color: #fff;"><?= h($o['package_name'] ?? 'Custom') ?></strong>
                                    <div style="color: #34d399; font-size: 0.8rem;"><?= (int)($o['speed_mbps'] ?? 20) ?> Mbps</div>
                                </td>
                                <td style="padding: 10px; max-width: 220px;">
                                    <div style="color: #cbd5e1;"><?= h($o['installation_address']) ?></div>
                                    <div style="color: #818cf8; font-size: 0.78rem; font-weight: 600;"><?= h($o['service_area'] ?: 'General Area') ?></div>
                                </td>
                                <td style="padding: 10px;">
                                    <span class="badge <?= in_array($o['status'], ['paid', 'fulfilled']) ? 'badge-high' : 'badge-low' ?>">
                                        <?= h(strtoupper($o['status'])) ?>
                                    </span>
                                </td>
                                <td style="padding: 10px;">
                                    <span class="badge <?= ($o['job_status'] ?? '') === 'installed' ? 'badge-high' : 'badge-low' ?>">
                                        <?= h(str_replace('_', ' ', strtoupper($o['job_status'] ?? 'not_scheduled'))) ?>
                                    </span>
                                </td>
                                <td style="padding: 10px;">
                                    <div style="color: #fff; font-weight: 600;"><?= h($o['technician_name'] ?: '— Unassigned —') ?></div>
                                    <div style="color: #94a3b8; font-size: 0.78rem;">
                                        <?= !empty($o['scheduled_at']) ? date('d M Y, h:i A', strtotime($o['scheduled_at'])) : 'No date set' ?>
                                    </div>
                                </td>
                                <td style="padding: 10px;">
                                    <?php if ($o['job_id'] && ($o['job_status'] ?? '') !== 'installed' && $o['status'] !== 'cancelled'): ?>
                                        <!-- Schedule Modal / Inline Action -->
                                        <details style="margin-bottom: 6px;">
                                            <summary style="cursor: pointer; color: #818cf8; font-weight: 600; font-size: 0.82rem;">Schedule Tech</summary>
                                            <form method="post" style="margin-top: 8px; background: rgba(15,23,42,0.9); padding: 10px; border-radius: 8px; border: 1px solid rgba(255,255,255,0.1);">
                                                <?= csrf_field() ?>
                                                <input type="hidden" name="action" value="schedule_job">
                                                <input type="hidden" name="job_id" value="<?= (int)$o['job_id'] ?>">
                                                <input type="text" name="technician_name" placeholder="Technician Name" value="<?= h($o['technician_name'] ?? '') ?>" required style="width: 100%; margin-bottom: 6px; padding: 6px; font-size: 0.8rem;">
                                                <input type="datetime-local" name="scheduled_at" required style="width: 100%; margin-bottom: 6px; padding: 6px; font-size: 0.8rem;">
                                                <button type="submit" style="width: 100%; font-size: 0.8rem; padding: 6px; background: #6366f1; color: #fff; border: none; border-radius: 4px; cursor: pointer;">Save Schedule</button>
                                            </form>
                                        </details>

                                        <!-- Mark Installed & Complete Action -->
                                        <details>
                                            <summary style="cursor: pointer; color: #34d399; font-weight: 600; font-size: 0.82rem;">Complete Setup</summary>
                                            <form method="post" style="margin-top: 8px; background: rgba(15,23,42,0.9); padding: 10px; border-radius: 8px; border: 1px solid rgba(255,255,255,0.1);">
                                                <?= csrf_field() ?>
                                                <input type="hidden" name="action" value="complete_job">
                                                <input type="hidden" name="job_id" value="<?= (int)$o['job_id'] ?>">
                                                <input type="hidden" name="order_id" value="<?= (int)$o['id'] ?>">
                                                <input type="hidden" name="user_id" value="<?= (int)$o['user_id'] ?>">
                                                <input type="text" name="onu_serial" placeholder="ONU Serial #" style="width: 100%; margin-bottom: 6px; padding: 6px; font-size: 0.8rem;">
                                                <input type="text" name="router_serial" placeholder="Router Serial #" style="width: 100%; margin-bottom: 6px; padding: 6px; font-size: 0.8rem;">
                                                <button type="submit" style="width: 100%; font-size: 0.8rem; padding: 6px; background: #10b981; color: #fff; border: none; border-radius: 4px; cursor: pointer;">Mark Installed & Active</button>
                                            </form>
                                        </details>
                                    <?php else: ?>
                                        <span style="color: #94a3b8; font-size: 0.8rem;">Setup Complete</span>
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </div>

    <!-- Subscriber Service & Troubleshooting Appointments -->
    <div class="card" style="margin-top: 24px;">
        <h3>Customer Service & Troubleshooting Appointments (<?= count($appointments) ?>)</h3>

        <?php if (empty($appointments)): ?>
            <p style="color: #94a3b8;">No service appointment requests from subscribers yet.</p>
        <?php else: ?>
            <div style="overflow-x: auto;">
                <table style="width: 100%; border-collapse: collapse; font-size: 0.88rem;">
                    <thead>
                        <tr style="border-bottom: 1px solid rgba(255,255,255,0.1); text-align: left; color: #94a3b8;">
                            <th style="padding: 10px;">Appt #</th>
                            <th style="padding: 10px;">Customer</th>
                            <th style="padding: 10px;">Request Type</th>
                            <th style="padding: 10px;">Preferred Time</th>
                            <th style="padding: 10px;">Address & Notes</th>
                            <th style="padding: 10px;">Status</th>
                            <th style="padding: 10px;">Assigned Tech</th>
                            <th style="padding: 10px;">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($appointments as $apt): ?>
                            <tr style="border-bottom: 1px solid rgba(255,255,255,0.05);">
                                <td style="padding: 10px; font-weight: 700; color: #fff;">
                                    <?= h($apt['appointment_number']) ?>
                                    <div style="font-size: 0.75rem; color: #94a3b8; font-weight: normal;"><?= date('d M Y', strtotime($apt['created_at'])) ?></div>
                                </td>
                                <td style="padding: 10px;">
                                    <div style="font-weight: 700; color: #38bdf8;"><?= h($apt['customer_id'] ?? ('MK-' . $apt['user_id'])) ?></div>
                                    <div style="color: #fff;"><?= h($apt['user_name'] ?: 'Customer') ?></div>
                                    <div style="color: #94a3b8; font-size: 0.8rem;"><?= h($apt['contact_phone']) ?></div>
                                </td>
                                <td style="padding: 10px;">
                                    <strong style="color: #a855f7;"><?= h(str_replace('_', ' ', ucfirst($apt['request_type']))) ?></strong>
                                </td>
                                <td style="padding: 10px;">
                                    <div style="color: #fff; font-weight: 600;"><?= date('d M Y', strtotime($apt['preferred_date'])) ?></div>
                                    <div style="color: #94a3b8; font-size: 0.8rem;"><?= h(ucfirst($apt['preferred_time_window'])) ?></div>
                                </td>
                                <td style="padding: 10px; max-width: 200px;">
                                    <div style="color: #cbd5e1; font-size: 0.82rem;"><?= h($apt['service_address']) ?></div>
                                    <?php if (!empty($apt['problem_description'])): ?>
                                        <div style="color: #94a3b8; font-size: 0.78rem; font-style: italic; margin-top: 2px;">"<?= h($apt['problem_description']) ?>"</div>
                                    <?php endif; ?>
                                </td>
                                <td style="padding: 10px;">
                                    <span class="badge <?= in_array($apt['status'], ['completed', 'scheduled']) ? 'badge-high' : 'badge-low' ?>">
                                        <?= h(strtoupper($apt['status'])) ?>
                                    </span>
                                </td>
                                <td style="padding: 10px;">
                                    <div style="color: #fff; font-weight: 600;"><?= h($apt['technician_name'] ?: '— Unassigned —') ?></div>
                                    <div style="color: #94a3b8; font-size: 0.78rem;">
                                        <?= !empty($apt['scheduled_date']) ? date('d M Y', strtotime($apt['scheduled_date'])) : 'No date set' ?>
                                    </div>
                                </td>
                                <td style="padding: 10px;">
                                    <details>
                                        <summary style="cursor: pointer; color: #818cf8; font-weight: 600; font-size: 0.82rem;">Update / Assign</summary>
                                        <form method="post" style="margin-top: 8px; background: rgba(15,23,42,0.9); padding: 10px; border-radius: 8px; border: 1px solid rgba(255,255,255,0.1); min-width: 180px;">
                                            <?= csrf_field() ?>
                                            <input type="hidden" name="action" value="update_appointment">
                                            <input type="hidden" name="appointment_id" value="<?= (int)$apt['id'] ?>">
                                            <input type="text" name="technician_name" placeholder="Tech Name" value="<?= h($apt['technician_name'] ?? '') ?>" style="width: 100%; margin-bottom: 6px; padding: 6px; font-size: 0.8rem;">
                                            <input type="date" name="scheduled_date" value="<?= h($apt['scheduled_date'] ?? $apt['preferred_date']) ?>" style="width: 100%; margin-bottom: 6px; padding: 6px; font-size: 0.8rem;">
                                            <select name="status" style="width: 100%; margin-bottom: 6px; padding: 6px; font-size: 0.8rem; background: #0f172a; color: #fff;">
                                                <option value="submitted" <?= $apt['status'] === 'submitted' ? 'selected' : '' ?>>Submitted</option>
                                                <option value="under_review" <?= $apt['status'] === 'under_review' ? 'selected' : '' ?>>Under Review</option>
                                                <option value="scheduled" <?= $apt['status'] === 'scheduled' ? 'selected' : '' ?>>Scheduled</option>
                                                <option value="in_progress" <?= $apt['status'] === 'in_progress' ? 'selected' : '' ?>>In Progress</option>
                                                <option value="completed" <?= $apt['status'] === 'completed' ? 'selected' : '' ?>>Completed</option>
                                                <option value="cancelled" <?= $apt['status'] === 'cancelled' ? 'selected' : '' ?>>Cancelled</option>
                                            </select>
                                            <button type="submit" style="width: 100%; font-size: 0.8rem; padding: 6px; background: #6366f1; color: #fff; border: none; border-radius: 4px; cursor: pointer;">Save Changes</button>
                                        </form>
                                    </details>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </div>
</div>

<?php include __DIR__ . '/footer.php'; ?>
