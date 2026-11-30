<?php
declare(strict_types=1);

require_once __DIR__ . '/../config.php';

if (session_status() === PHP_SESSION_NONE) session_start();
if (!isset($_SESSION['admin_id'])) {
    header("Location: login.php");
    exit;
}

$adminRole = strtolower((string)($_SESSION['admin_role'] ?? 'admin'));
if (!in_array($adminRole, ['superadmin', 'super_admin', 'admin', 'billing'], true)) {
    http_response_code(403);
    die('Access Denied: You do not have permission to access Campaign and Referral Management.');
}

$message = '';
$error = '';
$adminId = (int)$_SESSION['admin_id'];

// Handle POST actions with CSRF check
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_verify()) {
        $error = 'Security check failed - please refresh and try again.';
    } else {
        $action = trim((string)($_POST['action'] ?? ''));

        if ($action === 'reverse_campaign') {
            $redemptionId = filter_input(INPUT_POST, 'redemption_id', FILTER_VALIDATE_INT);
            if ($redemptionId) {
                $pdo->prepare("UPDATE campaign_redemptions SET status = 'reversed' WHERE id = ?")->execute([$redemptionId]);
                try {
                    $pdo->prepare("INSERT INTO admin_audit_logs (admin_id, action, target_type, target_id, details, ip_address, created_at) VALUES (?, 'reverse_campaign', 'campaign_redemptions', ?, 'Reversed by admin', ?, NOW())")
                        ->execute([$adminId, (string)$redemptionId, $_SERVER['REMOTE_ADDR'] ?? '127.0.0.1']);
                } catch (Throwable $t) {}
                $message = "Campaign redemption #{$redemptionId} reversed.";
            }
        } elseif ($action === 'update_reward_status') {
            $rewardId = filter_input(INPUT_POST, 'reward_id', FILTER_VALIDATE_INT);
            $newStatus = trim((string)($_POST['status'] ?? ''));
            if ($rewardId && in_array($newStatus, ['qualified', 'approved', 'granted', 'redeemed', 'reversed'], true)) {
                $pdo->prepare("UPDATE referral_rewards SET status = ? WHERE id = ?")->execute([$newStatus, $rewardId]);
                try {
                    $pdo->prepare("INSERT INTO admin_audit_logs (admin_id, action, target_type, target_id, details, ip_address, created_at) VALUES (?, 'update_reward_status', 'referral_rewards', ?, ?, ?, NOW())")
                        ->execute([$adminId, (string)$rewardId, "Status updated to {$newStatus}", $_SERVER['REMOTE_ADDR'] ?? '127.0.0.1']);
                } catch (Throwable $t) {}
                $message = "Referral reward #{$rewardId} updated to {$newStatus}.";
            }
        }
    }
}

// Fetch 6+1 campaign redemptions and referral rewards safely
$campaignRedemptions = [];
$referralRewards = [];
try {
    $stmtCamp = $pdo->query(
        "SELECT cr.*, u.customer_id, u.name AS user_name, u.phone AS user_phone, i.amount AS invoice_amount
         FROM campaign_redemptions cr
         JOIN users u ON cr.user_id = u.id
         LEFT JOIN invoices i ON cr.invoice_id = i.id
         ORDER BY cr.id DESC LIMIT 50"
    );
    $campaignRedemptions = $stmtCamp->fetchAll(PDO::FETCH_ASSOC);

    $stmtRef = $pdo->query(
        "SELECT rr.*,
                u1.customer_id AS referrer_cid, u1.name AS referrer_name,
                u2.customer_id AS referred_cid, u2.name AS referred_name
         FROM referral_rewards rr
         JOIN users u1 ON rr.referrer_user_id = u1.id
         JOIN users u2 ON rr.referred_user_id = u2.id
         ORDER BY rr.id DESC LIMIT 50"
    );
    $referralRewards = $stmtRef->fetchAll(PDO::FETCH_ASSOC);
} catch (Throwable $e) {
    $error = $error ?: ('Campaign tables not initialized yet. Run System Updates -> Apply Migrations.');
}

$pageTitle = 'Campaigns & Referral Rewards Manager — MK Net Admin';
include __DIR__ . '/header.php';
?>

<div class="main">
    <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 24px;">
        <div>
            <h2 style="margin: 0;">Campaigns & Referral Rewards Management</h2>
            <p style="color: #94a3b8; margin: 4px 0 0; font-size: 0.95rem;">
                Audit 6+1 prepaid month entitlements, referral reward tiers, and promotional compliance.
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

    <!-- Section 1: 6+1 Campaign Redemptions -->
    <div class="card" style="margin-bottom: 28px;">
        <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 16px;">
            <h3 style="margin: 0; color: #fbbf24;">
                <i class="fa-solid fa-fire"></i> "Pay 6 Months, Get 1 Month Free" Redemptions (<?= count($campaignRedemptions) ?>)
            </h3>
            <span style="background: rgba(245,158,11,0.2); color: #fbbf24; font-size: 0.8rem; font-weight: 700; padding: 4px 10px; border-radius: 12px;">
                7 Calendar Months Granted
            </span>
        </div>

        <?php if (empty($campaignRedemptions)): ?>
            <p style="color: #94a3b8;">No 6+1 campaign redemptions recorded yet.</p>
        <?php else: ?>
            <div style="overflow-x: auto;">
                <table style="width: 100%; border-collapse: collapse; font-size: 0.88rem;">
                    <thead>
                        <tr style="border-bottom: 1px solid rgba(255,255,255,0.1); text-align: left; color: #94a3b8;">
                            <th style="padding: 10px;">ID</th>
                            <th style="padding: 10px;">Subscriber</th>
                            <th style="padding: 10px;">Invoice #</th>
                            <th style="padding: 10px;">Paid Mo</th>
                            <th style="padding: 10px;">Bonus Mo</th>
                            <th style="padding: 10px;">Service Period (7 Mo)</th>
                            <th style="padding: 10px;">Status</th>
                            <th style="padding: 10px;">Idempotency Key</th>
                            <th style="padding: 10px;">Action</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($campaignRedemptions as $c): ?>
                            <tr style="border-bottom: 1px solid rgba(255,255,255,0.05);">
                                <td style="padding: 10px; color: #94a3b8;">#<?= (int)$c['id'] ?></td>
                                <td style="padding: 10px;">
                                    <div style="font-weight: 700; color: #38bdf8;"><?= h($c['customer_id']) ?></div>
                                    <div style="color: #fff;"><?= h($c['user_name']) ?></div>
                                </td>
                                <td style="padding: 10px;">
                                    <strong style="color: #fff;">#INV-<?= (int)$c['invoice_id'] ?></strong>
                                    <div style="color: #34d399; font-size: 0.8rem;"><?= number_format((float)($c['invoice_amount'] ?? 0), 2) ?> BDT</div>
                                </td>
                                <td style="padding: 10px; font-weight: 700; color: #fff;"><?= (int)$c['paid_months'] ?> Months</td>
                                <td style="padding: 10px; font-weight: 700; color: #34d399;">+<?= (int)$c['bonus_months'] ?> FREE</td>
                                <td style="padding: 10px; color: #cbd5e1;">
                                    <?= date('d M Y', strtotime($c['service_period_start'])) ?> → <strong style="color:#fbbf24;"><?= date('d M Y', strtotime($c['service_period_end'])) ?></strong>
                                </td>
                                <td style="padding: 10px;">
                                    <span class="badge <?= $c['status']==='active' ? 'badge-high' : 'badge-low' ?>">
                                        <?= strtoupper($c['status']) ?>
                                    </span>
                                </td>
                                <td style="padding: 10px; font-family: monospace; font-size: 0.78rem; color: #94a3b8;">
                                    <?= h($c['idempotency_key']) ?>
                                </td>
                                <td style="padding: 10px;">
                                    <?php if ($c['status'] === 'active'): ?>
                                        <form method="post" style="display:inline;" onsubmit="return confirm('Are you sure you want to reverse this bonus month entitlement?');">
                                            <?= csrf_field() ?>
                                            <input type="hidden" name="action" value="reverse_campaign">
                                            <input type="hidden" name="redemption_id" value="<?= (int)$c['id'] ?>">
                                            <button type="submit" style="color:#ef4444; background:none; border:none; cursor:pointer; text-decoration:underline; font-size:0.8rem;">Reverse</button>
                                        </form>
                                    <?php else: ?>
                                        <span style="color: #64748b;">Reversed</span>
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </div>

    <!-- Section 2: Referral Rewards & Tier Engine -->
    <div class="card">
        <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 16px;">
            <h3 style="margin: 0; color: #ec4899;">
                <i class="fa-solid fa-gift"></i> Qualified Referral Rewards (<?= count($referralRewards) ?>)
            </h3>
            <span style="background: rgba(236,72,153,0.2); color: #f472b6; font-size: 0.8rem; font-weight: 700; padding: 4px 10px; border-radius: 12px;">
                Tier 1 (3-4) & Tier 2 (5-8) Rules Enforced
            </span>
        </div>

        <?php if (empty($referralRewards)): ?>
            <p style="color: #94a3b8;">No qualified referral rewards recorded yet.</p>
        <?php else: ?>
            <div style="overflow-x: auto;">
                <table style="width: 100%; border-collapse: collapse; font-size: 0.88rem;">
                    <thead>
                        <tr style="border-bottom: 1px solid rgba(255,255,255,0.1); text-align: left; color: #94a3b8;">
                            <th style="padding: 10px;">ID</th>
                            <th style="padding: 10px;">Referrer Subscriber</th>
                            <th style="padding: 10px;">Referred Customer</th>
                            <th style="padding: 10px;">Reward Tier</th>
                            <th style="padding: 10px;">Entitlement Benefit</th>
                            <th style="padding: 10px;">Duration</th>
                            <th style="padding: 10px;">Status</th>
                            <th style="padding: 10px;">Granted At</th>
                            <th style="padding: 10px;">Manage</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($referralRewards as $r): ?>
                            <tr style="border-bottom: 1px solid rgba(255,255,255,0.05);">
                                <td style="padding: 10px; color: #94a3b8;">#<?= (int)$r['id'] ?></td>
                                <td style="padding: 10px;">
                                    <div style="font-weight: 700; color: #38bdf8;"><?= h($r['referrer_cid']) ?></div>
                                    <div style="color: #fff;"><?= h($r['referrer_name']) ?></div>
                                </td>
                                <td style="padding: 10px;">
                                    <div style="font-weight: 700; color: #a78bfa;"><?= h($r['referred_cid']) ?></div>
                                    <div style="color: #cbd5e1;"><?= h($r['referred_name']) ?></div>
                                </td>
                                <td style="padding: 10px;">
                                    <span style="font-weight: 700; color: <?= $r['reward_tier']==='tier_1_feature_unlock' ? '#38bdf8' : '#34d399' ?>;">
                                        <?= $r['reward_tier']==='tier_1_feature_unlock' ? '⭐ Tier 1' : '🎉 Tier 2' ?>
                                    </span>
                                </td>
                                <td style="padding: 10px; color: #fff;">
                                    <?= h($r['entitlement_details']) ?>
                                </td>
                                <td style="padding: 10px; font-weight: 700; color: #fbbf24;">
                                    <?= (int)$r['duration_days'] ?> Days
                                </td>
                                <td style="padding: 10px;">
                                    <span class="badge <?= in_array($r['status'], ['granted', 'redeemed', 'approved']) ? 'badge-high' : 'badge-low' ?>">
                                        <?= strtoupper($r['status']) ?>
                                    </span>
                                </td>
                                <td style="padding: 10px; color: #94a3b8; font-size: 0.8rem;">
                                    <?= !empty($r['granted_at']) ? date('d M Y, h:i A', strtotime($r['granted_at'])) : '—' ?>
                                </td>
                                <td style="padding: 10px;">
                                    <form method="post" style="display:inline;">
                                        <?= csrf_field() ?>
                                        <input type="hidden" name="action" value="update_reward_status">
                                        <input type="hidden" name="reward_id" value="<?= (int)$r['id'] ?>">
                                        <select name="status" onchange="this.form.submit()" style="font-size: 0.78rem; padding: 4px;">
                                            <option value="qualified" <?= $r['status']==='qualified'?'selected':'' ?>>Qualified</option>
                                            <option value="approved" <?= $r['status']==='approved'?'selected':'' ?>>Approved</option>
                                            <option value="granted" <?= $r['status']==='granted'?'selected':'' ?>>Granted</option>
                                            <option value="redeemed" <?= $r['status']==='redeemed'?'selected':'' ?>>Redeemed</option>
                                            <option value="reversed" <?= $r['status']==='reversed'?'selected':'' ?>>Reversed</option>
                                        </select>
                                    </form>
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
