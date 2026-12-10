<?php
declare(strict_types=1);

require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../includes/lib/UsageAccountingService.php';

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

if (empty($_SESSION['user_id'])) {
    header("Location: " . base_url('pages/selfcare_login.php'));
    exit;
}

$userId = (int)$_SESSION['user_id'];

// Fetch User Info
$stmt = $pdo->prepare("SELECT * FROM users WHERE id = ?");
$stmt->execute([$userId]);
$user = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$user) {
    session_destroy();
    header("Location: " . base_url('pages/selfcare_login.php'));
    exit;
}

// Invalidate session if password was reset or changed after session was issued
if (!empty($_SESSION['auth_hash_sig'])) {
    $currentHash = !empty($user['password_hash']) ? (string)$user['password_hash'] : (string)($user['password'] ?? '');
    $currentSig = substr(hash('sha256', $currentHash), 0, 16);
    if (!hash_equals((string)$_SESSION['auth_hash_sig'], $currentSig)) {
        session_destroy();
        header("Location: " . base_url('pages/selfcare_login.php?msg=session_revoked'));
        exit;
    }
}

// Ensure Referral Code exists
if (empty($user['referral_code'])) {
    try {
        $newCode = strtoupper(substr(bin2hex(random_bytes(4)), 0, 8));
        $pdo->prepare("UPDATE users SET referral_code = ? WHERE id = ?")->execute([$newCode, $userId]);
        $user['referral_code'] = $newCode;
    } catch (Throwable $eRefCode) {
        $user['referral_code'] = 'MK' . str_pad((string)$userId, 6, '0', STR_PAD_LEFT);
    }
}

// Fetch Package Info
$package = null;
if (!empty($user['package_id'])) {
    try {
        $pkgStmt = $pdo->prepare("SELECT * FROM packages WHERE id = ?");
        $pkgStmt->execute([(int)$user['package_id']]);
        $package = $pkgStmt->fetch(PDO::FETCH_ASSOC);
    } catch (Throwable $ePkgInfo) {}
}

// Remaining Days and Grace Period Calculation
$remainingDays = null;
$isGracePeriod = false;
$isExpired = false;
if (!empty($user['package_expires_at'])) {
    $diffSec = strtotime($user['package_expires_at']) - time();
    $remainingDays = (int)ceil($diffSec / 86400);
    if ($remainingDays < 0 && $remainingDays >= -7) {
        $isGracePeriod = true;
    } elseif ($remainingDays < -7) {
        $isExpired = true;
    }
}

// Current / Pending Due Invoice & Invoices List
$pendingInvoice = null;
$invoices = [];
try {
    $dueStmt = $pdo->prepare("SELECT * FROM invoices WHERE user_id = ? AND status = 'pending' ORDER BY id DESC LIMIT 1");
    $dueStmt->execute([$userId]);
    $pendingInvoice = $dueStmt->fetch(PDO::FETCH_ASSOC);

    $invStmt = $pdo->prepare("SELECT * FROM invoices WHERE user_id = ? ORDER BY id DESC LIMIT 8");
    $invStmt->execute([$userId]);
    $invoices = $invStmt->fetchAll(PDO::FETCH_ASSOC);
} catch (Throwable $eInv) {}

// Real Bandwidth Usage via UsageAccountingService
try {
    $usageSummary = UsageAccountingService::getUsageSummary($pdo, $userId, 'last_30');
} catch (Throwable $eUsage) {
    $usageSummary = [
        'total_download_gb' => 0.0,
        'total_upload_gb' => 0.0,
        'total_consumption_gb' => 0.0,
        'allocated_speed_mbps' => (int)($package['speed_mbps'] ?? 20),
        'peak_speed_mbps' => 0,
        'avg_speed_mbps' => 0,
        'chart_labels' => [],
        'chart_download' => [],
        'chart_upload' => [],
        'source' => 'unavailable'
    ];
}

// Packages for Upgrade/Downgrade Picker
$allPackages = [];
try {
    $allPackages = $pdo->query("SELECT * FROM packages WHERE visible = 1 ORDER BY speed_mbps ASC")->fetchAll(PDO::FETCH_ASSOC);
} catch (Throwable $ePkg) {}

// Loyalty Points & Tenure Loyalty Discount Calculation (race-safe & idempotent)
try {
    $ptsStmt = $pdo->prepare("SELECT points, tier FROM loyalty_points WHERE user_id = ? LIMIT 1");
    $ptsStmt->execute([$userId]);
    $loyalty = $ptsStmt->fetch(PDO::FETCH_ASSOC);
    if (!$loyalty) {
        $driver = $pdo->getAttribute(PDO::ATTR_DRIVER_NAME);
        if ($driver === 'mysql') {
            $pdo->prepare("INSERT IGNORE INTO loyalty_points (user_id, points, tier) VALUES (?, 150, 'Bronze')")->execute([$userId]);
        } else {
            $pdo->prepare("INSERT OR IGNORE INTO loyalty_points (user_id, points, tier) VALUES (?, 150, 'Bronze')")->execute([$userId]);
        }
        $ptsStmt->execute([$userId]);
        $loyalty = $ptsStmt->fetch(PDO::FETCH_ASSOC) ?: ['points' => 150, 'tier' => 'Bronze'];
    }
} catch (Throwable $e) {
    $loyalty = ['points' => 150, 'tier' => 'Bronze'];
}

$serviceActivationTs = null;
try {
    $firstPaidStmt = $pdo->prepare("SELECT MIN(created_at) FROM invoices WHERE user_id = ? AND status = 'paid'");
    $firstPaidStmt->execute([$userId]);
    $firstPaidDate = $firstPaidStmt->fetchColumn();
    if (!empty($firstPaidDate)) {
        $serviceActivationTs = strtotime((string)$firstPaidDate);
    }
} catch (Throwable $eFirstPaid) {}

if (!$serviceActivationTs && !empty($user['created_at'])) {
    $serviceActivationTs = strtotime((string)$user['created_at']);
}
$serviceActivationTs = $serviceActivationTs ?: time();

$activationDt = new DateTime();
$activationDt->setTimestamp($serviceActivationTs);
$nowDt = new DateTime('now', new DateTimeZone('Asia/Dhaka'));
$tenureDiff = $activationDt->diff($nowDt);
$tenureYears = round($tenureDiff->y + ($tenureDiff->m / 12), 1);
$isTenureDiscountEligible = ($tenureDiff->y >= 2 && $tenureDiff->y < 4); // Exact calendar anniversary 2-4 years bracket

// Referrals Stats
$totalInvited = 0;
$totalQualified = 0;
try {
    $rTot = $pdo->prepare("SELECT COUNT(*) FROM referrals WHERE referrer_user_id = ?");
    $rTot->execute([$userId]);
    $totalInvited = (int)$rTot->fetchColumn();

    $rQual = $pdo->prepare("SELECT COUNT(*) FROM referrals WHERE referrer_user_id = ? AND status = 'completed'");
    $rQual->execute([$userId]);
    $totalQualified = (int)$rQual->fetchColumn();
} catch (Throwable $eRef) {}

// Service Appointments & Installation Jobs
$serviceAppointments = [];
$latestJob = null;
try {
    $aptStmt = $pdo->prepare("SELECT * FROM service_appointments WHERE user_id = ? ORDER BY id DESC LIMIT 5");
    $aptStmt->execute([$userId]);
    $serviceAppointments = $aptStmt->fetchAll(PDO::FETCH_ASSOC);

    $jobStmt = $pdo->prepare("SELECT * FROM installation_jobs WHERE user_id = ? ORDER BY id DESC LIMIT 1");
    $jobStmt->execute([$userId]);
    $latestJob = $jobStmt->fetch(PDO::FETCH_ASSOC);
} catch (Throwable $eApt) {}

// Hardware Store Orders
$storeOrders = [];
try {
    $soStmt = $pdo->prepare(
        "SELECT o.*,
                (SELECT GROUP_CONCAT(CONCAT(p.name, ' (x', i.quantity, ')') SEPARATOR ', ')
                 FROM store_order_items i
                 JOIN products p ON i.product_id = p.id
                 WHERE i.order_id = o.id) AS item_names,
                (SELECT GROUP_CONCAT(i.assigned_serial SEPARATOR ', ')
                 FROM store_order_items i
                 WHERE i.order_id = o.id AND i.assigned_serial IS NOT NULL) AS serials
         FROM store_orders o
         WHERE o.user_id = ?
         ORDER BY o.id DESC LIMIT 5"
    );
    $soStmt->execute([$userId]);
    $storeOrders = $soStmt->fetchAll(PDO::FETCH_ASSOC);
} catch (Throwable $eStore) {}

// Active Addons
$activeAddons = [];
try {
    $addonStmt = $pdo->prepare(
        "SELECT ua.id as ua_id, a.* FROM user_addons ua
         JOIN addons a ON ua.addon_id = a.id
         WHERE ua.user_id = ? AND ua.status = 'active' ORDER BY ua.added_at DESC"
    );
    $addonStmt->execute([$userId]);
    $activeAddons = $addonStmt->fetchAll(PDO::FETCH_ASSOC);
} catch (Throwable $eAddons) {}

// Support Tickets
$tickets = [];
$openTicketCount = 0;
try {
    $tktStmt = $pdo->prepare("SELECT * FROM tickets WHERE user_id = ? ORDER BY id DESC LIMIT 5");
    $tktStmt->execute([$userId]);
    $tickets = $tktStmt->fetchAll(PDO::FETCH_ASSOC);

    $cntStmt = $pdo->prepare("SELECT COUNT(*) FROM tickets WHERE user_id = ? AND status NOT IN ('resolved', 'closed')");
    $cntStmt->execute([$userId]);
    $openTicketCount = (int)$cntStmt->fetchColumn();
} catch (Throwable $eTkt) {}

// Notifications
$notifications = [];
$unreadCount = 0;
try {
    $notifications = Notifier::listForUser($pdo, $userId, 6);
    $unreadCount = Notifier::unreadCount($pdo, $userId);
} catch (Throwable $eNotif) {}

$customerId = $user['customer_id'] ?: ('MK-' . str_pad((string)$user['id'], 8, '0', STR_PAD_LEFT));
$serviceStatus = $user['service_status'] ?? 'pending_activation';
$accountStatus = $user['account_status'] ?? 'active';

// All-in-One Technical Telemetry: Assigned ONU/MAC, Optical Laser/OLT PON, Hotspot, Active Session & Ledger
$assignedOnu = null;
try {
    $onuStmt = $pdo->prepare("SELECT equipment_type, brand_model, serial_number, mac_address, status, assigned_at FROM equipment_inventory WHERE assigned_user_id = ? ORDER BY FIELD(equipment_type, 'onu', 'router'), id DESC LIMIT 1");
    $onuStmt->execute([$userId]);
    $assignedOnu = $onuStmt->fetch(PDO::FETCH_ASSOC) ?: null;
} catch (Throwable $eOnu) {}

$ponLink = null;
try {
    $ponStmt = $pdo->prepare("SELECT l.pon_port, l.pop_area, l.rx_power_dbm, l.link_status, l.updated_at, o.name AS olt_name FROM olt_pon_links l LEFT JOIN olt_devices o ON l.olt_id = o.id WHERE l.user_id = ? ORDER BY l.id DESC LIMIT 1");
    $ponStmt->execute([$userId]);
    $ponLink = $ponStmt->fetch(PDO::FETCH_ASSOC) ?: null;
} catch (Throwable $ePon) {}

$pairedHotspot = null;
try {
    $hsStmt = $pdo->prepare("SELECT hotspot_username, hotspot_profile, status, created_at FROM hotspot_users WHERE user_id = ? LIMIT 1");
    $hsStmt->execute([$userId]);
    $pairedHotspot = $hsStmt->fetch(PDO::FETCH_ASSOC) ?: null;
} catch (Throwable $eHs) {}

$latestProvisioning = null;
try {
    $pqStmt = $pdo->prepare("SELECT service_type, action, status, updated_at, created_at FROM provisioning_queue WHERE user_id = ? ORDER BY id DESC LIMIT 1");
    $pqStmt->execute([$userId]);
    $latestProvisioning = $pqStmt->fetch(PDO::FETCH_ASSOC) ?: null;
} catch (Throwable $ePq) {}

$paymentLedger = [];
try {
    $plStmt = $pdo->prepare("SELECT gateway, trx_id, amount, status, created_at FROM payment_transactions WHERE user_id = ? ORDER BY id DESC LIMIT 6");
    $plStmt->execute([$userId]);
    $paymentLedger = $plStmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
} catch (Throwable $ePl) {}

$outboxAlerts = [];
try {
    $obStmt = $pdo->prepare("SELECT event_type, delivery_channel, delivery_status, created_at, delivered_at FROM payment_notification_outbox WHERE user_id = ? ORDER BY id DESC LIMIT 6");
    $obStmt->execute([$userId]);
    $outboxAlerts = $obStmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
} catch (Throwable $eOb) {}

$showExpiryPopup = ($isExpired || $isGracePeriod || ($remainingDays !== null && $remainingDays <= 3) || !empty($pendingInvoice));

$notice = $_GET['notice'] ?? '';
$error = $_GET['error'] ?? '';

$pageTitle = 'Self Care Super App — MK Net ISP';
$metaDescription = 'MK Net subscriber self-care dashboard: manage connection, bandwidth usage, billing, store orders, and technician appointments.';
$metaRobots = 'noindex, nofollow';
include __DIR__ . '/../includes/header.php';
?>

<!-- Custom CSS for Super Portal -->
<style>
.sc-portal-wrap {
    max-width: 1240px;
    margin: 30px auto;
    padding: 0 16px;
    font-family: system-ui, -apple-system, "Segoe UI", Roboto, sans-serif;
    color: #f1f5f9;
}
.sc-card {
    background: rgba(30, 41, 59, 0.75);
    backdrop-filter: blur(16px);
    -webkit-backdrop-filter: blur(16px);
    border: 1px solid rgba(255, 255, 255, 0.08);
    border-radius: 18px;
    padding: 24px;
    box-shadow: 0 10px 30px rgba(0,0,0,0.3);
    position: relative;
    overflow: hidden;
}
.sc-quick-pills {
    display: flex;
    gap: 10px;
    flex-wrap: wrap;
    margin-bottom: 24px;
}
.sc-pill {
    background: rgba(15, 23, 42, 0.8);
    border: 1px solid rgba(255, 255, 255, 0.12);
    color: #e2e8f0;
    padding: 8px 16px;
    border-radius: 12px;
    font-size: 0.88rem;
    font-weight: 600;
    text-decoration: none;
    display: inline-flex;
    align-items: center;
    gap: 8px;
    transition: all 0.2s ease;
}
.sc-pill:hover {
    background: #4f46e5;
    color: #fff;
    border-color: #6366f1;
    transform: translateY(-1px);
}
.sc-grid-2 {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(320px, 1fr));
    gap: 24px;
    margin-bottom: 24px;
}
.sc-grid-3 {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(280px, 1fr));
    gap: 20px;
    margin-bottom: 24px;
}
.sc-grid-4 {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(220px, 1fr));
    gap: 16px;
    margin-bottom: 24px;
}
.badge-status {
    padding: 3px 10px;
    border-radius: 20px;
    font-size: 0.78rem;
    font-weight: 700;
    text-transform: uppercase;
    display: inline-block;
}
.badge-active { background: rgba(16, 185, 129, 0.2); color: #34d399; }
.badge-warning { background: rgba(245, 158, 11, 0.2); color: #fbbf24; }
.badge-danger { background: rgba(239, 68, 68, 0.2); color: #f87171; }
.badge-info { background: rgba(56, 189, 248, 0.2); color: #38bdf8; }
.badge-purple { background: rgba(168, 85, 247, 0.2); color: #c084fc; }

.sc-btn {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: 8px;
    padding: 10px 18px;
    border-radius: 10px;
    font-weight: 700;
    font-size: 0.9rem;
    text-decoration: none;
    border: none;
    cursor: pointer;
    transition: all 0.2s ease;
}
.sc-btn-primary { background: linear-gradient(135deg, #4f46e5, #6366f1); color: #fff; box-shadow: 0 4px 15px rgba(99,102,241,0.4); }
.sc-btn-success { background: linear-gradient(135deg, #059669, #10b981); color: #fff; box-shadow: 0 4px 15px rgba(16,185,129,0.4); }
.sc-btn-warning { background: linear-gradient(135deg, #d97706, #f59e0b); color: #fff; }
.sc-btn-outline { background: rgba(255,255,255,0.06); border: 1px solid rgba(255,255,255,0.2); color: #f1f5f9; }
.sc-btn:hover { opacity: 0.95; transform: translateY(-1px); }

.sc-table {
    width: 100%;
    border-collapse: collapse;
    font-size: 0.88rem;
    color: #cbd5e1;
}
.sc-table th {
    padding: 10px 8px;
    text-align: left;
    color: #94a3b8;
    font-weight: 600;
    border-bottom: 1px solid rgba(255,255,255,0.1);
}
.sc-table td {
    padding: 12px 8px;
    border-bottom: 1px solid rgba(255,255,255,0.05);
}
</style>

<div class="sc-portal-wrap">

    <?php if ($notice): ?>
        <div style="background: rgba(16,185,129,0.2); border: 1px solid #10b981; color: #a7f3d0; padding: 14px 18px; border-radius: 12px; margin-bottom: 20px; display: flex; align-items: center; gap: 12px;">
            <i class="fa-solid fa-circle-check" style="font-size: 1.2rem;"></i>
            <span><?= h($notice) ?></span>
        </div>
    <?php endif; ?>

    <?php if ($error): ?>
        <div style="background: rgba(239,68,68,0.2); border: 1px solid #ef4444; color: #fecaca; padding: 14px 18px; border-radius: 12px; margin-bottom: 20px; display: flex; align-items: center; gap: 12px;">
            <i class="fa-solid fa-triangle-exclamation" style="font-size: 1.2rem;"></i>
            <span><?= h($error) ?></span>
        </div>
    <?php endif; ?>

    <!-- Top Super Portal Welcome Banner -->
    <div class="sc-card" style="background: linear-gradient(135deg, #1e1b4b, #0f172a); border: 1px solid rgba(99,102,241,0.3); margin-bottom: 24px; padding: 26px;">
        <div style="display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 20px;">
            <div style="display: flex; align-items: center; gap: 18px;">
                <div style="width: 64px; height: 64px; border-radius: 50%; background: linear-gradient(135deg, #6366f1, #8b5cf6); display: flex; align-items: center; justify-content: center; font-size: 1.8rem; font-weight: 800; color: #fff; box-shadow: 0 0 20px rgba(99,102,241,0.6);">
                    <?= strtoupper(substr($user['name'] ?? $user['username'] ?? 'U', 0, 1)) ?>
                </div>
                <div>
                    <h1 style="margin: 0; font-size: 1.7rem; font-weight: 800; color: #fff;">
                        Welcome back, <?= h($user['name'] ?? $user['username']) ?>!
                    </h1>
                    <div style="margin-top: 6px; display: flex; flex-wrap: wrap; gap: 8px; align-items: center; font-size: 0.85rem; color: #94a3b8;">
                        <span>ID: <strong style="color: #38bdf8;"><?= h($customerId) ?></strong></span>
                        <span>•</span>
                        <span>Service: <span class="badge-status <?= $serviceStatus === 'active' ? 'badge-active' : 'badge-warning' ?>"><?= h(str_replace('_', ' ', $serviceStatus)) ?></span></span>
                        <span>•</span>
                        <span>Connection: <span class="badge-status <?= $accountStatus === 'active' ? 'badge-active' : 'badge-danger' ?>"><?= h($accountStatus) ?></span></span>
                        <span>•</span>
                        <span>Tier: <span class="badge-status badge-warning">🏆 <?= h($loyalty['tier']) ?> (<?= (int)$loyalty['points'] ?> pts)</span></span>
                    </div>
                </div>
            </div>

            <!-- Header Action Controls -->
            <div style="display: flex; gap: 10px; flex-wrap: wrap;">
                <a href="<?= base_url('pages/paybill.php') ?>" class="sc-btn sc-btn-success">
                    <i class="fa-solid fa-credit-card"></i> Pay Bill
                </a>
                <a href="<?= base_url('pages/store.php') ?>" class="sc-btn sc-btn-primary">
                    <i class="fa-solid fa-cart-shopping"></i> Hardware Store
                </a>
                <a href="<?= base_url('pages/logout.php') ?>" class="sc-btn sc-btn-outline" style="border-color: rgba(239,68,68,0.4); color: #fca5a5;">
                    <i class="fa-solid fa-power-off"></i> Logout
                </a>
            </div>
        </div>
    </div>

    <!-- Quick Action Navigation Pills -->
    <div class="sc-quick-pills">
        <a href="#connectionSection" class="sc-pill"><i class="fa-solid fa-signal" style="color:#38bdf8;"></i> Connection & Package</a>
        <a href="#technicalSection" class="sc-pill"><i class="fa-solid fa-microchip" style="color:#22d3ee;"></i> PPPoE, ONU & Laser</a>
        <a href="#usageSection" class="sc-pill"><i class="fa-solid fa-chart-line" style="color:#34d399;"></i> Real Bandwidth Usage</a>
        <a href="#billingSection" class="sc-pill"><i class="fa-solid fa-receipt" style="color:#fbbf24;"></i> Invoices & Billing</a>
        <a href="#appointmentSection" class="sc-pill"><i class="fa-solid fa-calendar-check" style="color:#a855f7;"></i> Book Technician</a>
        <a href="#campaignSection" class="sc-pill"><i class="fa-solid fa-gift" style="color:#f472b6;"></i> Offers & 6+1 Promo</a>
        <a href="#referralSection" class="sc-pill"><i class="fa-solid fa-users-gear" style="color:#ec4899;"></i> Referrals (<?= $totalQualified ?>)</a>
        <a href="<?= base_url('pages/tickets.php') ?>" class="sc-pill"><i class="fa-solid fa-headset" style="color:#60a5fa;"></i> Support Tickets <?= $openTicketCount ? "($openTicketCount)" : '' ?></a>
        <a href="<?= base_url('pages/speedtest.php') ?>" class="sc-pill"><i class="fa-solid fa-bolt" style="color:#facc15;"></i> Speed Test</a>
    </div>

    <!-- Outstanding Bill / Grace Period Alert Banner -->
    <?php if ($pendingInvoice): ?>
        <div style="background: linear-gradient(135deg, rgba(239,68,68,0.2), rgba(15,23,42,0.9)); border: 1px solid #ef4444; border-radius: 16px; padding: 20px; margin-bottom: 24px; display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 16px;">
            <div style="display: flex; align-items: center; gap: 14px;">
                <i class="fa-solid fa-circle-exclamation" style="font-size: 2rem; color: #f87171;"></i>
                <div>
                    <h3 style="margin: 0; color: #fff; font-size: 1.15rem; font-weight: 700;">Outstanding Invoice #INV-<?= (int)$pendingInvoice['id'] ?> (<?= number_format((float)$pendingInvoice['amount'], 2) ?> BDT)</h3>
                    <p style="margin: 4px 0 0; color: #cbd5e1; font-size: 0.88rem;">
                        Due Date: <strong style="color: #f87171;"><?= h($pendingInvoice['due_date'] ?? 'Immediate') ?></strong>
                        <?php if ($isGracePeriod): ?>
                            &nbsp;|&nbsp; <span style="color: #fde047; font-weight: 700;">⚠️ 7-Day Grace Period Active. Please pay to prevent disconnection.</span>
                        <?php endif; ?>
                    </p>
                </div>
            </div>
            <a href="<?= base_url('pages/payment_redirect.php?invoice_id=' . (int)$pendingInvoice['id']) ?>" class="sc-btn sc-btn-success" style="font-size: 1rem; padding: 12px 24px;">
                <i class="fa-solid fa-lock"></i> Pay Now (Instant Settlement)
            </a>
        </div>
    <?php endif; ?>

    <!-- Row 1: Connection Overview & Real Bandwidth Telemetry -->
    <div class="sc-grid-2" id="connectionSection">

        <!-- Connection & Package Details Card -->
        <div class="sc-card">
            <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 20px;">
                <h3 style="margin: 0; font-size: 1.2rem; font-weight: 700; color: #38bdf8;">
                    <i class="fa-solid fa-wifi"></i> Active Internet Package
                </h3>
                <span class="badge-status <?= $package ? 'badge-active' : 'badge-warning' ?>">
                    <?= $package ? h($package['name']) : 'No Package Assigned' ?>
                </span>
            </div>

            <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 16px; margin-bottom: 20px;">
                <div style="background: rgba(15,23,42,0.6); padding: 14px; border-radius: 12px; border: 1px solid rgba(255,255,255,0.05);">
                    <div style="color: #94a3b8; font-size: 0.8rem;">Allocated Speed</div>
                    <div style="font-size: 1.6rem; font-weight: 800; color: #38bdf8;">
                        <?= (int)($package['speed_mbps'] ?? 20) ?> <span style="font-size: 0.9rem; font-weight: 600; color: #94a3b8;">Mbps</span>
                    </div>
                    <div style="color: #64748b; font-size: 0.75rem;">Optical FTTH Dedicated</div>
                </div>

                <div style="background: rgba(15,23,42,0.6); padding: 14px; border-radius: 12px; border: 1px solid rgba(255,255,255,0.05);">
                    <div style="color: #94a3b8; font-size: 0.8rem;">Monthly Fee</div>
                    <div style="font-size: 1.6rem; font-weight: 800; color: #34d399;">
                        <?= number_format((float)($package['price_bdt'] ?? 0), 2) ?> <span style="font-size: 0.85rem; font-weight: 600; color: #94a3b8;">BDT</span>
                    </div>
                    <div style="color: #64748b; font-size: 0.75rem;">BDIX Peering Included</div>
                </div>

                <div style="background: rgba(15,23,42,0.6); padding: 14px; border-radius: 12px; border: 1px solid rgba(255,255,255,0.05);">
                    <div style="color: #94a3b8; font-size: 0.8rem;">Validity Expiry</div>
                    <div style="font-size: 1.1rem; font-weight: 700; color: #fff;">
                        <?= !empty($user['package_expires_at']) ? date('d M Y', strtotime($user['package_expires_at'])) : 'Ongoing' ?>
                    </div>
                    <div style="color: <?= ($remainingDays !== null && $remainingDays <= 3) ? '#f87171' : '#38bdf8' ?>; font-size: 0.78rem; font-weight: 600;">
                        <?= $remainingDays !== null ? ($remainingDays >= 0 ? "{$remainingDays} day(s) remaining" : ($isGracePeriod ? "Grace period (7 days)" : "Expired")) : 'No expiry set' ?>
                    </div>
                </div>

                <div style="background: rgba(15,23,42,0.6); padding: 14px; border-radius: 12px; border: 1px solid rgba(255,255,255,0.05);">
                    <div style="color: #94a3b8; font-size: 0.8rem;">Connection Control</div>
                    <div style="margin-top: 6px;">
                        <form method="post" action="<?= base_url('pages/package_action.php') ?>" style="display:inline;">
                            <?= csrf_field() ?>
                            <?php if ($accountStatus === 'paused'): ?>
                                <button type="submit" name="resume_connection" class="sc-btn sc-btn-success" style="padding: 6px 12px; font-size: 0.8rem;">
                                    <i class="fa-solid fa-play"></i> Resume
                                </button>
                            <?php else: ?>
                                <button type="submit" name="pause_connection" class="sc-btn sc-btn-outline" style="padding: 6px 12px; font-size: 0.8rem; border-color: #f59e0b; color: #fbbf24;" onclick="return confirm('Temporarily pause your connection? You can resume anytime.');">
                                    <i class="fa-solid fa-pause"></i> Pause
                                </button>
                            <?php endif; ?>
                        </form>
                    </div>
                </div>
            </div>

            <!-- Safe Package Migration Dropdown -->
            <div style="background: rgba(15,23,42,0.8); border: 1px solid rgba(255,255,255,0.08); border-radius: 14px; padding: 16px;">
                <h4 style="margin: 0 0 8px; color: #f1f5f9; font-size: 0.95rem; font-weight: 700;">
                    <i class="fa-solid fa-arrow-up-right-dots" style="color: #818cf8;"></i> Anytime Package Upgrade / Downgrade
                </h4>
                <p style="margin: 0 0 12px; color: #94a3b8; font-size: 0.82rem;">
                    Select any package to calculate migration invoice. Activation occurs automatically upon payment settlement.
                </p>
                <form method="post" action="<?= base_url('pages/package_action.php') ?>" style="display: flex; gap: 10px; flex-wrap: wrap;">
                    <?= csrf_field() ?>
                    <select name="package_id" required style="flex: 1; min-width: 200px; background: #0f172a; border: 1px solid rgba(255,255,255,0.2); color: #fff; padding: 10px 14px; border-radius: 10px; font-size: 0.88rem;">
                        <option value="">-- Choose New Package --</option>
                        <?php foreach ($allPackages as $p): ?>
                            <option value="<?= (int)$p['id'] ?>" <?= ((int)$p['id'] === (int)($user['package_id'] ?? 0)) ? 'disabled' : '' ?>>
                                <?= h($p['name']) ?> (<?= (int)$p['speed_mbps'] ?> Mbps) — <?= number_format((float)$p['price_bdt'], 2) ?> BDT/mo
                                <?= ((int)$p['id'] === (int)($user['package_id'] ?? 0)) ? ' [Current Package]' : '' ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                    <button type="submit" name="change_package" class="sc-btn sc-btn-primary" onclick="return confirm('Confirm package change? A migration invoice will be generated.');">
                        Apply Migration
                    </button>
                </form>
            </div>
        </div>

        <!-- Real Bandwidth Usage Card -->
        <div class="sc-card" id="usageSection">
            <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 16px;">
                <h3 style="margin: 0; font-size: 1.2rem; font-weight: 700; color: #34d399;">
                    <i class="fa-solid fa-chart-area"></i> Real-Time Bandwidth & Data Usage
                </h3>
                <span style="font-size: 0.78rem; color: #94a3b8; background: rgba(255,255,255,0.06); padding: 4px 10px; border-radius: 12px;">
                    Last 30 Days Accounting
                </span>
            </div>

            <?php if (empty($usageSummary['has_data'])): ?>
                <div style="background: rgba(15,23,42,0.8); border: 1px dashed rgba(245,158,11,0.4); border-radius: 12px; padding: 24px 16px; text-align: center; margin-bottom: 16px;">
                    <i class="fa-solid fa-circle-exclamation" style="font-size: 2rem; color: #fbbf24; margin-bottom: 8px;"></i>
                    <div style="color: #f8fafc; font-weight: 700; font-size: 1rem; margin-bottom: 4px;">No genuine usage recorded</div>
                    <div style="color: #94a3b8; font-size: 0.85rem; max-width: 480px; margin: 0 auto;">Live RouterOS accounting collector not connected. Accounting sessions will record automatically once active traffic flows through the gateway.</div>
                </div>
            <?php else: ?>
                <!-- Volume Statistics Metric Pills -->
                <div style="display: grid; grid-template-columns: repeat(3, 1fr); gap: 10px; text-align: center; margin-bottom: 16px;">
                    <div style="background: rgba(15,23,42,0.7); padding: 10px; border-radius: 10px; border: 1px solid rgba(99,102,241,0.2);">
                        <div style="font-size: 0.75rem; color: #818cf8; font-weight: 700;">TOTAL DOWNLOAD</div>
                        <div style="font-size: 1.25rem; font-weight: 800; color: #fff; margin-top: 2px;">
                            <?= number_format($usageSummary['total_download_gb'], 2) ?> <span style="font-size: 0.75rem; color: #94a3b8;">GB</span>
                        </div>
                    </div>

                    <div style="background: rgba(15,23,42,0.7); padding: 10px; border-radius: 10px; border: 1px solid rgba(16,185,129,0.2);">
                        <div style="font-size: 0.75rem; color: #34d399; font-weight: 700;">TOTAL UPLOAD</div>
                        <div style="font-size: 1.25rem; font-weight: 800; color: #fff; margin-top: 2px;">
                            <?= number_format($usageSummary['total_upload_gb'], 2) ?> <span style="font-size: 0.75rem; color: #94a3b8;">GB</span>
                        </div>
                    </div>

                    <div style="background: rgba(15,23,42,0.7); padding: 10px; border-radius: 10px; border: 1px solid rgba(236,72,153,0.2);">
                        <div style="font-size: 0.75rem; color: #f472b6; font-weight: 700;">CONSUMPTION</div>
                        <div style="font-size: 1.25rem; font-weight: 800; color: #fff; margin-top: 2px;">
                            <?= number_format($usageSummary['total_consumption_gb'], 2) ?> <span style="font-size: 0.75rem; color: #94a3b8;">GB</span>
                        </div>
                    </div>
                </div>

                <!-- Chart.js Canvas -->
                <div style="height: 175px; position: relative;">
                    <canvas id="liveUsageChart"></canvas>
                </div>
            <?php endif; ?>

            <div style="display: flex; justify-content: space-between; align-items: center; margin-top: 14px; font-size: 0.82rem; color: #94a3b8; flex-wrap: wrap; gap: 8px;">
                <div>
                    <span style="color: #6366f1; font-weight: 800;">●</span> Down &nbsp;|&nbsp;
                    <span style="color: #10b981; font-weight: 800;">●</span> Up &nbsp;|&nbsp;
                    <span>BDIX: <strong style="color: #38bdf8;">Sub-5ms</strong></span>
                </div>
                <a href="<?= base_url('pages/usage.php') ?>" style="color: #38bdf8; text-decoration: none; font-weight: 700;">
                    Full Analytics & CSV Download →
                </a>
            </div>
        </div>

    </div>

    <!-- Row 2: Invoices & Billing Center + Hardware Store & Addons -->
    <div class="sc-grid-2" id="billingSection">

        <!-- Billing & Invoices Card -->
        <div class="sc-card">
            <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 18px;">
                <h3 style="margin: 0; font-size: 1.2rem; font-weight: 700; color: #fbbf24;">
                    <i class="fa-solid fa-file-invoice-dollar"></i> Recent Invoices & Billing
                </h3>
                <a href="<?= base_url('pages/paybill.php') ?>" class="sc-btn sc-btn-outline" style="padding: 6px 12px; font-size: 0.8rem;">
                    Pay Bill Portal
                </a>
            </div>

            <?php if (empty($invoices)): ?>
                <div style="text-align: center; padding: 30px; color: #94a3b8;">
                    <i class="fa-solid fa-receipt" style="font-size: 2.5rem; opacity: 0.3; margin-bottom: 10px; display: block;"></i>
                    No billing history on record.
                </div>
            <?php else: ?>
                <div style="overflow-x: auto;">
                    <table class="sc-table">
                        <thead>
                            <tr>
                                <th>Invoice #</th>
                                <th>Date</th>
                                <th>Amount</th>
                                <th>Status</th>
                                <th>Action</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($invoices as $inv): ?>
                                <tr>
                                    <td style="font-weight: 700; color: #fff;">#INV-<?= (int)$inv['id'] ?></td>
                                    <td><?= date('d M Y', strtotime($inv['created_at'])) ?></td>
                                    <td style="font-weight: 700; color: #fff;"><?= number_format((float)$inv['amount'], 2) ?> BDT</td>
                                    <td>
                                        <span class="badge-status <?= $inv['status'] === 'paid' ? 'badge-active' : 'badge-warning' ?>">
                                            <?= h($inv['status']) ?>
                                        </span>
                                    </td>
                                    <td>
                                        <?php if ($inv['status'] === 'pending'): ?>
                                            <a href="<?= base_url('pages/payment_redirect.php?invoice_id=' . (int)$inv['id']) ?>" class="sc-btn sc-btn-success" style="padding: 4px 10px; font-size: 0.75rem;">
                                                Pay Now
                                            </a>
                                        <?php else: ?>
                                            <span style="color: #34d399; font-weight: 600; font-size: 0.8rem;">✓ Settled</span>
                                        <?php endif; ?>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        </div>

        <!-- Hardware Orders & Add-ons -->
        <div class="sc-card">
            <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 18px;">
                <h3 style="margin: 0; font-size: 1.2rem; font-weight: 700; color: #38bdf8;">
                    <i class="fa-solid fa-boxes-stacked"></i> My Equipment & Store Orders
                </h3>
                <a href="<?= base_url('pages/store.php') ?>" class="sc-btn sc-btn-primary" style="padding: 6px 12px; font-size: 0.8rem;">
                    Store Catalog
                </a>
            </div>

            <!-- Active Add-ons Section -->
            <div style="margin-bottom: 20px;">
                <h4 style="margin: 0 0 10px; color: #cbd5e1; font-size: 0.88rem; font-weight: 700;">Active Subscribed Add-ons:</h4>
                <?php if (empty($activeAddons)): ?>
                    <p style="margin: 0; color: #94a3b8; font-size: 0.82rem;">No active add-ons. Available: Static IP, Gaming Booster, Wi-Fi 6 Routers.</p>
                <?php else: ?>
                    <div style="display: flex; gap: 8px; flex-wrap: wrap;">
                        <?php foreach ($activeAddons as $ad): ?>
                            <span style="background: rgba(99,102,241,0.2); border: 1px solid #6366f1; color: #a5b4fc; padding: 4px 10px; border-radius: 8px; font-size: 0.8rem; font-weight: 700;">
                                <?= h($ad['name']) ?> (<?= number_format((float)$ad['price'], 2) ?> BDT)
                            </span>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </div>

            <!-- Recent Store Orders -->
            <h4 style="margin: 0 0 10px; color: #cbd5e1; font-size: 0.88rem; font-weight: 700;">Hardware Orders & Device Tracking:</h4>
            <?php if (empty($storeOrders)): ?>
                <div style="background: rgba(15,23,42,0.6); padding: 14px; border-radius: 12px; border: 1px solid rgba(255,255,255,0.05); color: #94a3b8; font-size: 0.85rem;">
                    No hardware orders placed yet. Need a high-performance Gigabit Router or Optical ONU? Visit the <a href="<?= base_url('pages/store.php') ?>" style="color: #38bdf8; font-weight: 700;">MK Net Hardware Store</a>.
                </div>
            <?php else: ?>
                <div style="display: flex; flex-direction: column; gap: 10px;">
                    <?php foreach ($storeOrders as $so): ?>
                        <div style="background: rgba(15,23,42,0.7); border: 1px solid rgba(255,255,255,0.06); border-radius: 10px; padding: 12px; display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 8px;">
                            <div>
                                <div style="font-weight: 700; color: #fff; font-size: 0.88rem;">Order <?= h($so['order_number']) ?></div>
                                <div style="color: #94a3b8; font-size: 0.78rem;"><?= h($so['item_names'] ?: 'Hardware Item') ?></div>
                                <?php if (!empty($so['serials'])): ?>
                                    <div style="color: #34d399; font-size: 0.75rem; margin-top: 2px;">
                                        <i class="fa-solid fa-barcode"></i> Serial: <strong><?= h($so['serials']) ?></strong>
                                    </div>
                                <?php endif; ?>
                            </div>
                            <div style="text-align: right;">
                                <div style="font-weight: 700; color: #fff; font-size: 0.9rem;"><?= number_format((float)$so['total_amount'], 2) ?> BDT</div>
                                <span class="badge-status <?= $so['status'] === 'paid' ? 'badge-active' : 'badge-warning' ?>" style="font-size: 0.7rem;">
                                    <?= h($so['status']) ?>
                                </span>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </div>

    </div>

    <!-- Row 3: Campaigns, 6+1 Offer, 7-Day Grace, 20% Tenure & Referrals -->
    <div class="sc-grid-2" id="campaignSection">

        <!-- Special Campaigns & Guarantees -->
        <div class="sc-card">
            <h3 style="margin: 0 0 16px; font-size: 1.2rem; font-weight: 700; color: #f472b6;">
                <i class="fa-solid fa-bullhorn"></i> Special Business Campaigns & Benefits
            </h3>

            <!-- 6+1 Advance Payment Banner -->
            <div style="background: linear-gradient(135deg, rgba(236,72,153,0.15), rgba(99,102,241,0.15)); border: 1px solid rgba(236,72,153,0.4); border-radius: 14px; padding: 16px; margin-bottom: 14px;">
                <div style="display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 8px;">
                    <div>
                        <strong style="color: #fff; font-size: 1rem; display: block;">🎉 6 Months Advance = 1 Month FREE!</strong>
                        <span style="color: #cbd5e1; font-size: 0.82rem;">Pay 6 months subscription in advance, and receive +7 full calendar months validity automatically!</span>
                    </div>
                    <a href="<?= base_url('pages/packages.php') ?>" class="sc-btn sc-btn-primary" style="padding: 6px 14px; font-size: 0.8rem;">
                        Recharge 6 Mo
                    </a>
                </div>
            </div>

            <!-- 7-Day Grace Period Guarantee -->
            <div style="background: rgba(15,23,42,0.6); border: 1px solid rgba(255,255,255,0.06); border-radius: 12px; padding: 12px 16px; margin-bottom: 12px; display: flex; align-items: center; gap: 12px;">
                <i class="fa-solid fa-shield-halved" style="font-size: 1.5rem; color: #38bdf8;"></i>
                <div>
                    <strong style="color: #fff; font-size: 0.9rem;">7-Day Grace Period Guarantee</strong>
                    <div style="color: #94a3b8; font-size: 0.8rem;">Enjoy 7 continuous calendar days of uninterrupted service after bill due date to complete your payment comfortably.</div>
                </div>
            </div>

            <!-- 20% Tenure Loyalty Discount -->
            <div style="background: rgba(15,23,42,0.6); border: 1px solid rgba(255,255,255,0.06); border-radius: 12px; padding: 12px 16px; display: flex; align-items: center; gap: 12px;">
                <i class="fa-solid fa-award" style="font-size: 1.5rem; color: #fbbf24;"></i>
                <div>
                    <strong style="color: #fff; font-size: 0.9rem;">20% Loyalty Tenure Discount (2-4 Years)</strong>
                    <div style="color: #94a3b8; font-size: 0.8rem;">
                        Your Tenure: <strong style="color: #fbbf24;"><?= $tenureYears ?> Year(s)</strong>
                        <?php if ($isTenureDiscountEligible): ?>
                            — <span style="color: #34d399; font-weight: 700;">✓ Congratulations! You are eligible for 20% loyalty discount!</span>
                        <?php elseif ($tenureDays > 1460): ?>
                            — <span style="color: #38bdf8; font-weight: 700;">★ Senior VIP Member (4+ years): Contact support for dedicated VIP tenure perks.</span>
                        <?php else: ?>
                            — <span>Keep your connection active to unlock 20% discount during your 2–4 year tenure milestone!</span>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        </div>

        <!-- Referral Rewards & Affiliate Hub -->
        <div class="sc-card" id="referralSection">
            <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 16px;">
                <h3 style="margin: 0; font-size: 1.2rem; font-weight: 700; color: #ec4899;">
                    <i class="fa-solid fa-gift"></i> Refer a Friend & Earn Perks
                </h3>
                <span class="badge-status badge-purple"><?= $totalQualified ?> / 8 Qualified</span>
            </div>

            <!-- Referral Code Box -->
            <div style="background: rgba(15,23,42,0.8); padding: 14px; border-radius: 12px; margin-bottom: 16px; border: 1px solid rgba(255,255,255,0.08);">
                <div style="color: #94a3b8; font-size: 0.8rem; margin-bottom: 4px;">Your Personal Referral Code:</div>
                <div style="display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 8px;">
                    <span style="font-size: 1.4rem; font-weight: 900; letter-spacing: 2px; color: #f472b6;"><?= h($user['referral_code']) ?></span>
                    <button type="button" onclick="navigator.clipboard.writeText('<?= base_url('pages/register.php?ref=' . urlencode($user['referral_code'])) ?>'); alert('Referral link copied to clipboard!');" class="sc-btn sc-btn-outline" style="padding: 6px 12px; font-size: 0.8rem; color: #f472b6; border-color: #ec4899;">
                        <i class="fa-solid fa-copy"></i> Copy Link
                    </button>
                </div>
            </div>

            <!-- Tier Progression Bar -->
            <div style="margin-bottom: 16px;">
                <div style="display: flex; justify-content: space-between; font-size: 0.82rem; color: #cbd5e1; margin-bottom: 6px;">
                    <span>Tier 1: 3 Referrals (1 Mo Premium)</span>
                    <span>Tier 2: 5+ Referrals (Pending Policy Approval)</span>
                </div>
                <div style="width: 100%; height: 8px; background: rgba(255,255,255,0.1); border-radius: 4px; overflow: hidden;">
                    <div style="width: <?= min(100, round(($totalQualified / 8) * 100)) ?>%; height: 100%; background: linear-gradient(90deg, #ec4899, #8b5cf6);"></div>
                </div>
            </div>

            <!-- Tier Status Message -->
            <div style="background: rgba(15,23,42,0.6); padding: 12px 14px; border-radius: 10px; font-size: 0.85rem; color: #94a3b8;">
                <?php if ($totalQualified >= 5): ?>
                    <span style="color: #38bdf8; font-weight: 700;">★ Tier 2 Milestone:</span> Submitted for executive verification & promotional policy approval.
                <?php elseif ($totalQualified >= 3): ?>
                    <span style="color: #34d399; font-weight: 700;">⭐ Tier 1 Active:</span> 1 Month of Premium Speed Unlocked!
                <?php else: ?>
                    <span>Invite <?= max(0, 3 - $totalQualified) ?> more friend(s) to complete their registration and first payment to unlock <strong>Tier 1 Premium Perks</strong>!</span>
                <?php endif; ?>
            </div>
        </div>

    </div>

    <!-- Row 4: Service Appointments Booking + Support Tickets -->
    <div class="sc-grid-2" id="appointmentSection">

        <!-- Service Appointments & Technician Booking -->
        <div class="sc-card">
            <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 16px;">
                <h3 style="margin: 0; font-size: 1.2rem; font-weight: 700; color: #a855f7;">
                    <i class="fa-solid fa-screwdriver-wrench"></i> Technician & Service Booking
                </h3>
            </div>

            <!-- Existing Appointments List -->
            <?php if (!empty($serviceAppointments)): ?>
                <div style="margin-bottom: 18px;">
                    <h4 style="margin: 0 0 10px; color: #cbd5e1; font-size: 0.88rem; font-weight: 700;">Active Appointment Requests:</h4>
                    <div style="display: flex; flex-direction: column; gap: 8px;">
                        <?php foreach ($serviceAppointments as $apt): ?>
                            <div style="background: rgba(15,23,42,0.7); border: 1px solid rgba(255,255,255,0.06); border-radius: 10px; padding: 12px; display: flex; justify-content: space-between; align-items: center;">
                                <div>
                                    <div style="font-weight: 700; color: #fff; font-size: 0.88rem;"><?= h($apt['appointment_number']) ?> — <?= h(str_replace('_', ' ', ucfirst($apt['request_type']))) ?></div>
                                    <div style="color: #94a3b8; font-size: 0.78rem;">
                                        Preferred: <?= date('d M Y', strtotime($apt['preferred_date'])) ?> (<?= h(ucfirst($apt['preferred_time_window'])) ?>)
                                        <?php if (!empty($apt['technician_name'])): ?>
                                            &nbsp;|&nbsp; Tech: <strong style="color: #34d399;"><?= h($apt['technician_name']) ?></strong>
                                        <?php endif; ?>
                                    </div>
                                </div>
                                <span class="badge-status <?= $apt['status'] === 'completed' ? 'badge-active' : 'badge-info' ?>">
                                    <?= h($apt['status']) ?>
                                </span>
                            </div>
                        <?php endforeach; ?>
                    </div>
                </div>
            <?php endif; ?>

            <!-- Book a New Appointment Form -->
            <div style="background: rgba(15,23,42,0.8); border: 1px solid rgba(255,255,255,0.08); border-radius: 14px; padding: 16px;">
                <h4 style="margin: 0 0 12px; color: #fff; font-size: 0.95rem; font-weight: 700;">
                    <i class="fa-solid fa-calendar-plus" style="color: #a855f7;"></i> Request Field Technician Visit
                </h4>
                <form method="post" action="<?= base_url('pages/book_appointment.php') ?>">
                    <?= csrf_field() ?>
                    <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 12px; margin-bottom: 10px;">
                        <div>
                            <label style="display: block; font-size: 0.8rem; color: #94a3b8; margin-bottom: 4px;">Service Type</label>
                            <select name="request_type" required style="width: 100%; background: #0f172a; border: 1px solid rgba(255,255,255,0.2); color: #fff; padding: 8px; border-radius: 8px; font-size: 0.85rem;">
                                <option value="troubleshooting">Optical Fiber Issue / Signal Loss</option>
                                <option value="router_setup">Wi-Fi Router Setup & Configuration</option>
                                <option value="router_replacement">Router / ONU Hardware Replacement</option>
                                <option value="address_shift">Connection Shifting to New Address</option>
                                <option value="new_installation">New Connection & Wiring</option>
                                <option value="physical_support">General Physical Support Visit</option>
                            </select>
                        </div>
                        <div>
                            <label style="display: block; font-size: 0.8rem; color: #94a3b8; margin-bottom: 4px;">Preferred Date</label>
                            <input type="date" name="preferred_date" min="<?= date('Y-m-d') ?>" value="<?= date('Y-m-d', strtotime('+1 day')) ?>" required style="width: 100%; background: #0f172a; border: 1px solid rgba(255,255,255,0.2); color: #fff; padding: 8px; border-radius: 8px; font-size: 0.85rem;">
                        </div>
                    </div>

                    <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 12px; margin-bottom: 10px;">
                        <div>
                            <label style="display: block; font-size: 0.8rem; color: #94a3b8; margin-bottom: 4px;">Time Window</label>
                            <select name="preferred_time_window" style="width: 100%; background: #0f172a; border: 1px solid rgba(255,255,255,0.2); color: #fff; padding: 8px; border-radius: 8px; font-size: 0.85rem;">
                                <option value="morning">Morning (09:00 AM - 12:00 PM)</option>
                                <option value="afternoon">Afternoon (12:00 PM - 04:00 PM)</option>
                                <option value="evening">Evening (04:00 PM - 08:00 PM)</option>
                            </select>
                        </div>
                        <div>
                            <label style="display: block; font-size: 0.8rem; color: #94a3b8; margin-bottom: 4px;">Contact Phone</label>
                            <input type="text" name="contact_phone" value="<?= h($user['phone'] ?? '') ?>" required style="width: 100%; background: #0f172a; border: 1px solid rgba(255,255,255,0.2); color: #fff; padding: 8px; border-radius: 8px; font-size: 0.85rem;">
                        </div>
                    </div>

                    <div style="margin-bottom: 12px;">
                        <label style="display: block; font-size: 0.8rem; color: #94a3b8; margin-bottom: 4px;">Issue Description / Notes</label>
                        <textarea name="problem_description" rows="2" placeholder="Explain your problem or special requirements..." style="width: 100%; background: #0f172a; border: 1px solid rgba(255,255,255,0.2); color: #fff; padding: 8px; border-radius: 8px; font-size: 0.85rem;"></textarea>
                    </div>

                    <button type="submit" class="sc-btn sc-btn-primary" style="width: 100%;">
                        <i class="fa-solid fa-paper-plane"></i> Book Appointment
                    </button>
                </form>
            </div>
        </div>

        <!-- Support Center & AI Assistant -->
        <div class="sc-card">
            <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 16px;">
                <h3 style="margin: 0; font-size: 1.2rem; font-weight: 700; color: #60a5fa;">
                    <i class="fa-solid fa-headset"></i> Support Center & AI Helpdesk
                </h3>
                <a href="<?= base_url('pages/tickets.php') ?>" class="sc-btn sc-btn-primary" style="padding: 6px 12px; font-size: 0.8rem;">
                    + New Ticket
                </a>
            </div>

            <!-- Support Availability Schedule -->
            <div style="background: rgba(15,23,42,0.6); border: 1px solid rgba(255,255,255,0.06); border-radius: 12px; padding: 12px 16px; margin-bottom: 16px; font-size: 0.82rem; color: #cbd5e1;">
                <div style="display: flex; justify-content: space-between; margin-bottom: 4px;">
                    <span><i class="fa-solid fa-robot" style="color: #38bdf8;"></i> AI Automated Assistant:</span>
                    <strong style="color: #34d399;">24/7 Operational</strong>
                </div>
                <div style="display: flex; justify-content: space-between;">
                    <span><i class="fa-solid fa-user-tie" style="color: #fbbf24;"></i> Physical NOC Engineer Desk:</span>
                    <strong style="color: #f1f5f9;">08:00 AM – 12:00 PM (Asia/Dhaka)</strong>
                </div>
            </div>

            <!-- Recent Support Tickets -->
            <h4 style="margin: 0 0 10px; color: #cbd5e1; font-size: 0.88rem; font-weight: 700;">Recent Support Tickets:</h4>
            <?php if (empty($tickets)): ?>
                <div style="background: rgba(15,23,42,0.6); padding: 14px; border-radius: 12px; border: 1px solid rgba(255,255,255,0.05); color: #94a3b8; font-size: 0.85rem;">
                    No support tickets open. Everything is running smoothly!
                </div>
            <?php else: ?>
                <div style="display: flex; flex-direction: column; gap: 10px;">
                    <?php foreach ($tickets as $t): ?>
                        <div style="background: rgba(15,23,42,0.7); border: 1px solid rgba(255,255,255,0.06); border-radius: 10px; padding: 12px; display: flex; justify-content: space-between; align-items: center;">
                            <div>
                                <div style="font-weight: 700; color: #fff; font-size: 0.88rem;"><?= h($t['subject']) ?></div>
                                <div style="color: #94a3b8; font-size: 0.78rem;">Dept: <?= h($t['department'] ?? 'General') ?> &nbsp;•&nbsp; <?= date('d M Y', strtotime($t['created_at'])) ?></div>
                            </div>
                            <span class="badge-status <?= $t['status'] === 'resolved' ? 'badge-active' : 'badge-warning' ?>">
                                <?= h($t['status']) ?>
                            </span>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </div>

    </div>

    <!-- Row 5: Notifications Center -->
    <div class="sc-card" style="margin-top: 24px;">
        <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 16px;">
            <h3 style="margin: 0; font-size: 1.2rem; font-weight: 700; color: #fff;">
                <i class="fa-solid fa-bell" style="color: #facc15;"></i> Notifications & Activity Feed
                <?php if ($unreadCount > 0): ?>
                    <span style="background: #ef4444; color: #fff; font-size: 0.75rem; padding: 2px 8px; border-radius: 12px; vertical-align: middle; margin-left: 6px;"><?= $unreadCount ?> new</span>
                <?php endif; ?>
            </h3>
        </div>

        <?php if (empty($notifications)): ?>
            <p style="color: #94a3b8; font-size: 0.88rem; margin: 0;">No new notifications.</p>
        <?php else: ?>
            <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(280px, 1fr)); gap: 12px;">
                <?php foreach ($notifications as $n): ?>
                    <div style="background: rgba(15,23,42,0.6); padding: 12px 14px; border-radius: 10px; border: 1px solid rgba(255,255,255,0.05); <?= $n['is_read'] ? 'opacity: 0.7;' : '' ?>">
                        <div style="font-weight: 700; color: #fff; font-size: 0.88rem; margin-bottom: 2px;"><?= h($n['title']) ?></div>
                        <div style="color: #cbd5e1; font-size: 0.82rem; margin-bottom: 4px;"><?= h($n['message']) ?></div>
                        <div style="color: #64748b; font-size: 0.75rem;"><?= date('d M Y, h:i A', strtotime($n['created_at'])) ?></div>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </div>

    <!-- All-in-One Technical Telemetry: PPPoE Info, Active Session, ONU & MAC, Optical Laser & Ping Test -->
    <div class="sc-grid-2" id="technicalSection" style="margin-top: 24px;">
        <div class="sc-card">
            <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:16px;">
                <h3 style="margin:0;font-size:1.15rem;font-weight:700;color:#22d3ee;">
                    <i class="fa-solid fa-network-wired"></i> PPPoE, Active Session & Hotspot
                </h3>
                <span class="badge-status <?= $accountStatus === 'active' ? 'badge-active' : 'badge-warning' ?>">
                    <?= h(strtoupper($accountStatus)) ?>
                </span>
            </div>
            <div style="display:grid;grid-template-columns:1fr 1fr;gap:12px;">
                <div style="background:rgba(15,23,42,0.6);padding:12px;border-radius:10px;border:1px solid rgba(255,255,255,0.06);">
                    <div style="color:#94a3b8;font-size:0.76rem;">PPPoE Username</div>
                    <div style="font-weight:700;color:#fff;margin-top:2px;"><?= h($customerId) ?></div>
                    <div style="color:#64748b;font-size:0.74rem;">MTU 1492 · <?= (int)($package['speed_mbps'] ?? $user['package_speed_mbps'] ?? 20) ?> Mbps Profile</div>
                </div>
                <div style="background:rgba(15,23,42,0.6);padding:12px;border-radius:10px;border:1px solid rgba(255,255,255,0.06);">
                    <div style="color:#94a3b8;font-size:0.76rem;">Active RouterOS Session</div>
                    <div style="font-weight:700;color:#fbbf24;margin-top:2px;">
                        Not Connected
                    </div>
                    <div style="color:#64748b;font-size:0.74rem;">
                        <?= $latestProvisioning ? ('Queue: ' . h((string)$latestProvisioning['action']) . ' (' . h((string)$latestProvisioning['status']) . ')') : 'No live RouterOS session probe' ?>
                    </div>
                </div>
                <div style="background:rgba(15,23,42,0.6);padding:12px;border-radius:10px;border:1px solid rgba(255,255,255,0.06);">
                    <div style="color:#94a3b8;font-size:0.76rem;">Paired Hotspot DB Record</div>
                    <div style="font-weight:700;color:#38bdf8;margin-top:2px;">
                        <?= $pairedHotspot ? h((string)$pairedHotspot['hotspot_username']) : h($customerId) ?>
                    </div>
                    <div style="color:#64748b;font-size:0.74rem;">
                        <?= $pairedHotspot ? (h((string)$pairedHotspot['hotspot_profile']) . ' · DB: ' . h((string)$pairedHotspot['status'])) : 'Pending provisioning' ?>
                    </div>
                </div>
                <div style="background:rgba(15,23,42,0.6);padding:12px;border-radius:10px;border:1px solid rgba(255,255,255,0.06);">
                    <div style="color:#94a3b8;font-size:0.76rem;">Website Reachability / HTTP Latency</div>
                    <div id="scPingResult" style="font-weight:700;color:#facc15;margin-top:2px;">Ready</div>
                    <button type="button" id="scRunPingBtn" class="sc-btn sc-btn-outline" style="padding:4px 10px;font-size:0.76rem;margin-top:6px;">
                        <i class="fa-solid fa-wave-square"></i> Check HTTP Latency
                    </button>
                </div>
            </div>
        </div>

        <div class="sc-card">
            <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:16px;">
                <h3 style="margin:0;font-size:1.15rem;font-weight:700;color:#a78bfa;">
                    <i class="fa-solid fa-satellite-dish"></i> ONU Info, MAC & Optical Laser
                </h3>
                <?php
                    $rxVal = ($ponLink && $ponLink['rx_power_dbm'] !== null) ? (float)$ponLink['rx_power_dbm'] : null;
                    $laserLabel = $ponLink ? strtoupper((string)$ponLink['link_status']) : 'NOT MAPPED';
                ?>
                <span class="badge-status <?= ($ponLink && $ponLink['link_status'] === 'online') ? 'badge-active' : 'badge-warning' ?>">
                    <?= h($laserLabel) ?>
                </span>
            </div>
            <div style="display:grid;grid-template-columns:1fr 1fr;gap:12px;">
                <div style="background:rgba(15,23,42,0.6);padding:12px;border-radius:10px;border:1px solid rgba(255,255,255,0.06);">
                    <div style="color:#94a3b8;font-size:0.76rem;">ONU Model & Serial</div>
                    <div style="font-weight:700;color:#fff;margin-top:2px;"><?= $assignedOnu ? h((string)$assignedOnu['brand_model']) : 'Not Assigned' ?></div>
                    <div style="color:#64748b;font-size:0.74rem;">S/N: <?= $assignedOnu ? h((string)$assignedOnu['serial_number']) : '—' ?></div>
                </div>
                <div style="background:rgba(15,23,42,0.6);padding:12px;border-radius:10px;border:1px solid rgba(255,255,255,0.06);">
                    <div style="color:#94a3b8;font-size:0.76rem;">ONU MAC Address</div>
                    <div style="font-weight:700;color:#38bdf8;margin-top:2px;font-family:monospace;"><?= ($assignedOnu && !empty($assignedOnu['mac_address'])) ? h((string)$assignedOnu['mac_address']) : 'Pending Sync' ?></div>
                    <div style="color:#64748b;font-size:0.74rem;">Hardware Status: <?= $assignedOnu ? h((string)$assignedOnu['status']) : '—' ?></div>
                </div>
                <div style="background:rgba(15,23,42,0.6);padding:12px;border-radius:10px;border:1px solid rgba(255,255,255,0.06);">
                    <div style="color:#94a3b8;font-size:0.76rem;">Optical Laser RX Power</div>
                    <div style="font-weight:700;color:<?= ($rxVal !== null && $rxVal >= -25.0) ? '#34d399' : '#fbbf24' ?>;margin-top:2px;">
                        <?= $rxVal !== null ? h(number_format($rxVal, 2)) . ' dBm' : 'Awaiting OLT Telemetry' ?>
                    </div>
                    <div style="color:#64748b;font-size:0.74rem;">Optimal Range: -14 to -25 dBm</div>
                </div>
                <div style="background:rgba(15,23,42,0.6);padding:12px;border-radius:10px;border:1px solid rgba(255,255,255,0.06);">
                    <div style="color:#94a3b8;font-size:0.76rem;">OLT & PON Port</div>
                    <div style="font-weight:700;color:#fff;margin-top:2px;"><?= $ponLink ? h((string)($ponLink['olt_name'] ?: 'OLT')) : 'Not Linked' ?></div>
                    <div style="color:#64748b;font-size:0.74rem;">Port: <?= $ponLink ? h((string)$ponLink['pon_port']) : '—' ?></div>
                </div>
            </div>
        </div>
    </div>

    <!-- Payment Ledger & Automatic SMS / Voice Notification History -->
    <div class="sc-grid-2" id="alertsSection" style="margin-top: 24px;">
        <div class="sc-card">
            <h3 style="margin:0 0 14px;font-size:1.15rem;font-weight:700;color:#fbbf24;">
                <i class="fa-solid fa-book"></i> Payment & Laser Ledger History
            </h3>
            <?php if (empty($paymentLedger)): ?>
                <p style="color:#94a3b8;font-size:0.86rem;margin:0;">No gateway payment transactions recorded yet.</p>
            <?php else: ?>
                <div style="overflow-x:auto;">
                    <table class="sc-table">
                        <tr><th>Gateway</th><th>Tx ID</th><th>Amount</th><th>Status</th></tr>
                        <?php foreach ($paymentLedger as $pl): ?>
                            <tr>
                                <td><?= h(strtoupper((string)$pl['gateway'])) ?></td>
                                <td style="font-family:monospace;font-size:0.78rem;"><?= h((string)($pl['trx_id'] ?: '—')) ?></td>
                                <td>BDT <?= number_format((float)$pl['amount'], 0) ?></td>
                                <td><?= h(strtoupper((string)$pl['status'])) ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </table>
                </div>
            <?php endif; ?>
        </div>

        <div class="sc-card">
            <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:14px;">
                <h3 style="margin:0;font-size:1.15rem;font-weight:700;color:#f472b6;">
                    <i class="fa-solid fa-bell"></i> In-App Outbox &amp; Browser Voice Reminder
                </h3>
                <button type="button" id="scPlayVoiceAlertBtn" class="sc-btn sc-btn-outline" style="padding:5px 10px;font-size:0.76rem;">
                    <i class="fa-solid fa-volume-high"></i> Play Voice Reminder in Browser
                </button>
            </div>
            <?php if (empty($outboxAlerts) && empty($notifications)): ?>
                <p style="color:#94a3b8;font-size:0.86rem;margin:0;">No in-app notifications queued yet. External SMS gateway requires provider credentials.</p>
            <?php else: ?>
                <div style="display:grid;gap:8px;font-size:0.84rem;">
                    <?php foreach ($outboxAlerts as $oa): ?>
                        <div style="padding:10px;border-radius:8px;background:rgba(15,23,42,0.6);border:1px solid rgba(255,255,255,0.06);">
                            <strong><?= h(strtoupper((string)$oa['event_type'])) ?></strong> (<?= h((string)$oa['delivery_channel']) ?>)
                            <span style="float:right;color:#34d399;"><?= h(strtoupper((string)$oa['delivery_status'])) ?></span>
                            <div style="color:#64748b;font-size:0.75rem;margin-top:2px;"><?= h((string)$oa['created_at']) ?></div>
                        </div>
                    <?php endforeach; ?>
                    <?php foreach ($notifications as $nf): ?>
                        <div style="padding:10px;border-radius:8px;background:rgba(15,23,42,0.6);border:1px solid rgba(255,255,255,0.06);">
                            <strong><?= h((string)($nf['title'] ?? 'Alert')) ?></strong>
                            <div style="color:#cbd5e1;font-size:0.8rem;margin-top:2px;"><?= h((string)($nf['message'] ?? '')) ?></div>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </div>
    </div>

</div>

<?php if ($showExpiryPopup): ?>
<div id="scExpiryPopupModal" role="dialog" aria-modal="true" aria-labelledby="scExpiryPopupTitle" style="position:fixed;inset:0;background:rgba(2,6,23,0.78);z-index:9999;display:flex;align-items:center;justify-content:center;padding:16px;">
    <div style="max-width:460px;width:100%;background:#0f172a;border:1px solid rgba(248,113,113,0.55);border-radius:18px;padding:24px;box-shadow:0 24px 60px rgba(0,0,0,0.6);">
        <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:10px;">
            <h3 id="scExpiryPopupTitle" style="margin:0;color:#f87171;font-size:1.2rem;"><i class="fa-solid fa-triangle-exclamation"></i> Expiry & Renewal Alert</h3>
            <button type="button" onclick="document.getElementById('scExpiryPopupModal').style.display='none'" style="background:none;border:none;color:#94a3b8;font-size:1.2rem;cursor:pointer;">&times;</button>
        </div>
        <p style="color:#e2e8f0;font-size:0.92rem;line-height:1.5;margin:0 0 16px;">
            <?= $isExpired ? 'Your internet plan has expired.' : ($isGracePeriod ? 'Your connection is in the 7-day grace period.' : ($pendingInvoice ? 'You have a pending invoice awaiting payment.' : 'Your internet plan expires in ' . (int)$remainingDays . ' day(s).')) ?>
            Renew now to avoid automatic disconnection and receive instant SMS confirmation.
        </p>
        <div style="display:flex;gap:10px;flex-wrap:wrap;">
            <?php if ($pendingInvoice): ?>
                <a href="<?= base_url('pages/payment_redirect.php?invoice_id=' . (int)$pendingInvoice['id']) ?>" class="sc-btn sc-btn-primary">Pay Now</a>
            <?php else: ?>
                <a href="#connectionSection" onclick="document.getElementById('scExpiryPopupModal').style.display='none'" class="sc-btn sc-btn-primary">Renew Plan</a>
            <?php endif; ?>
            <button type="button" id="scModalVoiceBtn" class="sc-btn sc-btn-outline"><i class="fa-solid fa-volume-high"></i> Play Voice Alert</button>
            <button type="button" onclick="document.getElementById('scExpiryPopupModal').style.display='none'" class="sc-btn sc-btn-outline">Dismiss</button>
        </div>
    </div>
</div>
<?php endif; ?>

<!-- Real Chart.js Bandwidth Script -->
<script>
document.addEventListener('DOMContentLoaded', function() {
    const ctx = document.getElementById('liveUsageChart');
    if (!ctx) return;

    const labels = <?= json_encode($usageSummary['chart_labels']) ?>;
    const downloadData = <?= json_encode($usageSummary['chart_download']) ?>;
    const uploadData = <?= json_encode($usageSummary['chart_upload']) ?>;

    new Chart(ctx.getContext('2d'), {
        type: 'line',
        data: {
            labels: labels,
            datasets: [
                {
                    label: 'Download (GB)',
                    data: downloadData,
                    borderColor: '#6366f1',
                    backgroundColor: 'rgba(99, 102, 241, 0.15)',
                    fill: true,
                    tension: 0.35,
                    borderWidth: 2,
                    pointRadius: labels.length > 15 ? 1 : 3
                },
                {
                    label: 'Upload (GB)',
                    data: uploadData,
                    borderColor: '#10b981',
                    backgroundColor: 'rgba(16, 185, 129, 0.1)',
                    fill: true,
                    tension: 0.35,
                    borderWidth: 2,
                    pointRadius: labels.length > 15 ? 1 : 3
                }
            ]
        },
        options: {
            responsive: true,
            maintainAspectRatio: false,
            plugins: {
                legend: { display: false }
            },
            scales: {
                x: {
                    grid: { display: false },
                    ticks: { color: '#94a3b8', maxTicksLimit: 7, font: { size: 10 } }
                },
                y: {
                    grid: { color: 'rgba(255,255,255,0.05)' },
                    ticks: { color: '#94a3b8', font: { size: 10 } }
                }
            }
        }
    });

    // Built-in Live Ping Test
    const pingBtn = document.getElementById('scRunPingBtn');
    const pingRes = document.getElementById('scPingResult');
    if (pingBtn && pingRes) {
        pingBtn.addEventListener('click', async function() {
            pingBtn.disabled = true;
            pingRes.textContent = 'Pinging...';
            const times = [];
            for (let i = 0; i < 4; i++) {
                const t0 = performance.now();
                try {
                    await fetch('<?= base_url('health.php') ?>?t=' + Date.now(), { cache: 'no-store' });
                    times.push(Math.round(performance.now() - t0));
                } catch (e) {}
            }
            if (times.length > 0) {
                const avg = Math.round(times.reduce((a, b) => a + b, 0) / times.length);
                const min = Math.min(...times);
                const max = Math.max(...times);
                pingRes.textContent = avg + ' ms avg (' + min + '-' + max + ' ms, ' + (4 - times.length) + ' loss)';
            } else {
                pingRes.textContent = 'Unreachable';
            }
            pingBtn.disabled = false;
        });
    }

    // Automatic Voice Alert (Web Speech Synthesis)
    function speakStatusAlert() {
        if (!('speechSynthesis' in window)) return;
        const msg = new SpeechSynthesisUtterance(<?= json_encode(
            'MK Net Alert for ' . $customerId . '. '
            . ($isExpired ? 'Your internet package has expired. Please renew now.'
                : ($remainingDays !== null && $remainingDays <= 3 ? "Your internet package expires in {$remainingDays} days."
                : 'Your internet connection is active.'))
        ) ?>);
        msg.rate = 1.0;
        window.speechSynthesis.cancel();
        window.speechSynthesis.speak(msg);
    }
    const expModal = document.getElementById('scExpiryPopupModal');
    if (expModal) {
        if (sessionStorage.getItem('mknet_expiry_dismissed') === '1') {
            expModal.style.display = 'none';
        }
        expModal.querySelectorAll('button').forEach((btn) => {
            if (btn.textContent.includes('Dismiss') || btn.textContent.trim() === '×') {
                btn.addEventListener('click', () => sessionStorage.setItem('mknet_expiry_dismissed', '1'));
            }
        });
    }
    const vBtn1 = document.getElementById('scPlayVoiceAlertBtn');
    const vBtn2 = document.getElementById('scModalVoiceBtn');
    if (vBtn1) vBtn1.addEventListener('click', speakStatusAlert);
    if (vBtn2) vBtn2.addEventListener('click', speakStatusAlert);
});
</script>

<?php include __DIR__ . '/../includes/footer.php'; ?>
