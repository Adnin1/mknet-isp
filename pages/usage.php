<?php
declare(strict_types=1);

require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../includes/lib/UsageAccountingService.php';

if (session_status() === PHP_SESSION_NONE) session_start();

if (empty($_SESSION['user_id'])) {
    header("Location: " . base_url('pages/selfcare_login.php?notice=' . urlencode('Please log in to view your data usage insights.')));
    exit;
}

$userId = (int)$_SESSION['user_id'];

// Fetch user info
$stmt = $pdo->prepare("SELECT * FROM users WHERE id = ?");
$stmt->execute([$userId]);
$user = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$user) {
    session_destroy();
    header("Location: " . base_url('pages/selfcare_login.php'));
    exit;
}

// Telemetry is fetched directly from database-backed usage accounting
// (No automatic synthetic seeding in customer routes)

$filter = trim((string)($_GET['filter'] ?? 'last_30'));
if (!in_array($filter, ['last_7', 'last_30', 'current_month', 'prev_month'], true)) {
    $filter = 'last_30';
}

// Handle CSV Download
if (isset($_GET['download']) && $_GET['download'] === 'csv') {
    $usageData = UsageAccountingService::getUsageSummary($pdo, $userId, 'last_30');
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="mknet_usage_' . date('Ymd') . '.csv"');
    $output = fopen('php://output', 'w');
    fputcsv($output, ['Date', 'Download (GB)', 'Upload (GB)', 'Total Consumed (GB)', 'Max Speed (Mbps)']);
    foreach ($usageData['daily_records'] as $dr) {
        fputcsv($output, [
            $dr['date'],
            $dr['download_gb'],
            $dr['upload_gb'],
            round((float)$dr['total_gb'], 2),
            $dr['max_speed_mbps']
        ]);
    }
    fclose($output);
    exit;
}

$usage = UsageAccountingService::getUsageSummary($pdo, $userId, $filter);

$pageTitle = 'Bandwidth & Data Usage Analytics — MK Net ISP';
$metaDescription = 'Real-time bandwidth speed and monthly data consumption analytics for MK Net ISP subscribers.';
$metaRobots = 'noindex, nofollow';
include __DIR__ . '/../includes/header.php';

// Prepare Chart Data
$chartLabels = [];
$chartDownloads = [];
$chartUploads = [];
foreach ($usage['daily_records'] as $dr) {
    $chartLabels[] = date('d M', strtotime($dr['date']));
    $chartDownloads[] = (float)$dr['download_gb'];
    $chartUploads[] = (float)$dr['upload_gb'];
}
?>

<div style="max-width: 1240px; margin: 40px auto; padding: 0 20px;">

    <!-- Top Navigation Header -->
    <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 24px; flex-wrap: wrap; gap: 14px;">
        <div>
            <h1 style="color: #fff; font-size: 1.8rem; font-weight: 800; margin: 0 0 6px;">
                📈 Bandwidth & Data Consumption Analytics
            </h1>
            <p style="color: #94a3b8; font-size: 0.95rem; margin: 0;">
                Customer ID: <strong style="color: #38bdf8;"><?= h($user['customer_id'] ?: ('MK-' . str_pad((string)$user['id'], 8, '0', STR_PAD_LEFT))) ?></strong> &nbsp;|&nbsp;
                Subscribed Plan: <strong style="color: #a5b4fc;"><?= (int)($user['package_speed_mbps'] ?: 50) ?> Mbps</strong> (<?= h($user['name']) ?>)
            </p>
        </div>

        <div style="display: flex; gap: 10px; flex-wrap: wrap;">
            <a href="?download=csv" style="background: rgba(16,185,129,0.2); border: 1px solid #10b981; color: #34d399; text-decoration: none; padding: 10px 18px; border-radius: 10px; font-size: 0.9rem; font-weight: 700; display: inline-flex; align-items: center; gap: 8px;">
                <i class="fa-solid fa-file-csv"></i> Download CSV Report
            </a>
            <a href="<?= base_url('pages/selfcare_dashboard.php') ?>" style="background: rgba(99,102,241,0.2); border: 1px solid #6366f1; color: #a5b4fc; text-decoration: none; padding: 10px 18px; border-radius: 10px; font-size: 0.9rem; font-weight: 700; display: inline-flex; align-items: center; gap: 8px;">
                <i class="fa-solid fa-gauge-high"></i> Back to Dashboard
            </a>
        </div>
    </div>

    <!-- Telemetry Source Badge -->
    <div style="background: rgba(15,23,42,0.8); border: 1px solid rgba(255,255,255,0.1); border-radius: 14px; padding: 14px 20px; margin-bottom: 24px; display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 12px;">
        <div style="display: flex; align-items: center; gap: 10px;">
            <span style="display: inline-block; width: 10px; height: 10px; border-radius: 50%; background: <?= !empty($usage['has_data']) ? '#10b981' : '#f59e0b' ?>; box-shadow: 0 0 10px <?= !empty($usage['has_data']) ? '#10b981' : '#f59e0b' ?>;"></span>
            <span style="color: #e2e8f0; font-weight: 700; font-size: 0.9rem;">Live Accounting Source:</span>
            <span style="color: #38bdf8; font-family: monospace; font-size: 0.9rem;"><?= h($usage['source_label']) ?> (<?= !empty($usage['has_data']) ? 'Active Gateway' : 'Standby / Collector Offline' ?>)</span>
        </div>
        <div style="color: #94a3b8; font-size: 0.85rem;">
            Timezone: <strong>Asia/Dhaka (UTC+6)</strong> &nbsp;|&nbsp; Last Synced: <strong><?= $usage['last_updated'] ? date('d M, Y', strtotime($usage['last_updated'])) : 'No historical sync' ?></strong>
        </div>
    </div>

    <?php if (empty($usage['has_data'])): ?>
        <div style="background: rgba(15,23,42,0.85); border: 1px dashed rgba(245,158,11,0.5); border-radius: 16px; padding: 24px; text-align: center; margin-bottom: 30px;">
            <i class="fa-solid fa-circle-exclamation" style="font-size: 2.2rem; color: #fbbf24; margin-bottom: 10px;"></i>
            <h3 style="color: #fff; margin: 0 0 6px; font-size: 1.15rem;">No genuine usage recorded</h3>
            <p style="color: #94a3b8; margin: 0; font-size: 0.95rem;">Live RouterOS accounting collector not connected. Historical telemetry sessions will populate automatically once active subscriber gateway traffic is recorded.</p>
        </div>
    <?php endif; ?>

    <!-- 4 Key Metrics Cards: Speed vs Consumption -->
    <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(240px, 1fr)); gap: 20px; margin-bottom: 35px;">

        <div style="background: rgba(30,41,59,0.75); border: 1px solid rgba(255,255,255,0.1); border-radius: 18px; padding: 22px;">
            <div style="color: #94a3b8; font-size: 0.85rem; font-weight: 600; text-transform: uppercase;">Allocated Speed</div>
            <div style="font-size: 2rem; font-weight: 900; color: #38bdf8; margin: 8px 0 4px;">
                <?= (int)($user['package_speed_mbps'] ?: 50) ?> <span style="font-size: 1rem; color: #94a3b8;">Mbps</span>
            </div>
            <div style="color: #64748b; font-size: 0.8rem;">Dedicated optical fiber throughput</div>
        </div>

        <div style="background: rgba(30,41,59,0.75); border: 1px solid rgba(255,255,255,0.1); border-radius: 18px; padding: 22px;">
            <div style="color: #94a3b8; font-size: 0.85rem; font-weight: 600; text-transform: uppercase;">This Month's Consumption</div>
            <div style="font-size: 2rem; font-weight: 900; color: #10b981; margin: 8px 0 4px;">
                <?= number_format($usage['current_month_total_gb'], 2) ?> <span style="font-size: 1rem; color: #94a3b8;">GB</span>
            </div>
            <div style="color: #64748b; font-size: 0.8rem;">
                ↓ <?= number_format($usage['current_month_download_gb'], 2) ?> GB &nbsp;|&nbsp; ↑ <?= number_format($usage['current_month_upload_gb'], 2) ?> GB
            </div>
        </div>

        <div style="background: rgba(30,41,59,0.75); border: 1px solid rgba(255,255,255,0.1); border-radius: 18px; padding: 22px;">
            <div style="color: #94a3b8; font-size: 0.85rem; font-weight: 600; text-transform: uppercase;">Previous Month</div>
            <div style="font-size: 2rem; font-weight: 900; color: #f59e0b; margin: 8px 0 4px;">
                <?= number_format($usage['prev_month_total_gb'], 2) ?> <span style="font-size: 1rem; color: #94a3b8;">GB</span>
            </div>
            <div style="color: #64748b; font-size: 0.8rem;">Total billed cycle traffic</div>
        </div>

        <div style="background: rgba(30,41,59,0.75); border: 1px solid rgba(255,255,255,0.1); border-radius: 18px; padding: 22px;">
            <div style="color: #94a3b8; font-size: 0.85rem; font-weight: 600; text-transform: uppercase;">Year-to-Date (<?= date('Y') ?>)</div>
            <div style="font-size: 2rem; font-weight: 900; color: #a855f7; margin: 8px 0 4px;">
                <?php if ($usage['current_year_total_gb'] >= 1000): ?>
                    <?= number_format($usage['current_year_total_gb'] / 1024, 2) ?> <span style="font-size: 1rem; color: #94a3b8;">TB</span>
                <?php else: ?>
                    <?= number_format($usage['current_year_total_gb'], 2) ?> <span style="font-size: 1rem; color: #94a3b8;">GB</span>
                <?php endif; ?>
            </div>
            <div style="color: #64748b; font-size: 0.8rem;">Cumulative annual volume</div>
        </div>

    </div>

    <!-- Filter Buttons + Interactive Chart -->
    <div style="background: rgba(30,41,59,0.75); backdrop-filter: blur(16px); border: 1px solid rgba(255,255,255,0.1); border-radius: 20px; padding: 30px; margin-bottom: 35px; color: #fff;">
        <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 24px; flex-wrap: wrap; gap: 14px;">
            <h3 style="margin: 0; color: #fff; font-size: 1.3rem; font-weight: 800;">
                <i class="fa-solid fa-chart-area" style="color: #6366f1;"></i> Daily Consumption Graph
            </h3>

            <div style="display: flex; gap: 8px; flex-wrap: wrap;">
                <a href="?filter=last_7" style="background: <?= $filter==='last_7'?'#6366f1':'rgba(15,23,42,0.8)' ?>; color: #fff; text-decoration: none; padding: 6px 14px; border-radius: 8px; font-size: 0.85rem; font-weight: 700; border: 1px solid rgba(255,255,255,0.1);">Last 7 Days</a>
                <a href="?filter=last_30" style="background: <?= $filter==='last_30'?'#6366f1':'rgba(15,23,42,0.8)' ?>; color: #fff; text-decoration: none; padding: 6px 14px; border-radius: 8px; font-size: 0.85rem; font-weight: 700; border: 1px solid rgba(255,255,255,0.1);">Last 30 Days</a>
                <a href="?filter=current_month" style="background: <?= $filter==='current_month'?'#6366f1':'rgba(15,23,42,0.8)' ?>; color: #fff; text-decoration: none; padding: 6px 14px; border-radius: 8px; font-size: 0.85rem; font-weight: 700; border: 1px solid rgba(255,255,255,0.1);">This Month</a>
                <a href="?filter=prev_month" style="background: <?= $filter==='prev_month'?'#6366f1':'rgba(15,23,42,0.8)' ?>; color: #fff; text-decoration: none; padding: 6px 14px; border-radius: 8px; font-size: 0.85rem; font-weight: 700; border: 1px solid rgba(255,255,255,0.1);">Last Month</a>
            </div>
        </div>

        <div style="height: 320px; position: relative;">
            <canvas id="usageTimelineChart"></canvas>
        </div>
    </div>

    <!-- Monthly Historical Table for Current Year -->
    <div style="background: rgba(30,41,59,0.75); backdrop-filter: blur(16px); border: 1px solid rgba(255,255,255,0.1); border-radius: 20px; padding: 30px; color: #fff;">
        <h3 style="margin: 0 0 20px; color: #fff; font-size: 1.3rem; font-weight: 800;">
            <i class="fa-solid fa-calendar-days" style="color: #38bdf8;"></i> Annual Monthly Breakdown (<?= date('Y') ?>)
        </h3>

        <?php if (empty($usage['monthly_records'])): ?>
            <p style="color: #94a3b8; font-size: 0.95rem;">No annual records found.</p>
        <?php else: ?>
            <div style="overflow-x: auto;">
                <table style="width: 100%; border-collapse: collapse; text-align: left; font-size: 0.92rem; color: #cbd5e1;">
                    <thead>
                        <tr style="border-bottom: 2px solid rgba(255,255,255,0.1); color: #94a3b8;">
                            <th style="padding: 12px 10px;">Month</th>
                            <th style="padding: 12px 10px;">Download (GB)</th>
                            <th style="padding: 12px 10px;">Upload (GB)</th>
                            <th style="padding: 12px 10px;">Total Consumed</th>
                            <th style="padding: 12px 10px;">Average Daily Traffic</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($usage['monthly_records'] as $m): ?>
                            <tr style="border-bottom: 1px solid rgba(255,255,255,0.06);">
                                <td style="padding: 12px 10px; font-weight: 700; color: #fff;"><?= h($m['month_label']) ?></td>
                                <td style="padding: 12px 10px; color: #38bdf8; font-weight: 600;"><?= number_format((float)$m['dl'], 2) ?> GB</td>
                                <td style="padding: 12px 10px; color: #34d399; font-weight: 600;"><?= number_format((float)$m['ul'], 2) ?> GB</td>
                                <td style="padding: 12px 10px; color: #f472b6; font-weight: 800;"><?= number_format((float)$m['total_gb'], 2) ?> GB</td>
                                <td style="padding: 12px 10px; color: #94a3b8;"><?= number_format((float)$m['total_gb'] / 30, 2) ?> GB / day</td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </div>

</div>

<script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
<script>
document.addEventListener('DOMContentLoaded', function() {
    const ctx = document.getElementById('usageTimelineChart').getContext('2d');
    new Chart(ctx, {
        type: 'line',
        data: {
            labels: <?= json_encode($chartLabels) ?>,
            datasets: [
                {
                    label: 'Download (GB)',
                    data: <?= json_encode($chartDownloads) ?>,
                    borderColor: '#38bdf8',
                    backgroundColor: 'rgba(56, 189, 248, 0.15)',
                    borderWidth: 2,
                    fill: true,
                    tension: 0.35,
                    pointRadius: 3
                },
                {
                    label: 'Upload (GB)',
                    data: <?= json_encode($chartUploads) ?>,
                    borderColor: '#34d399',
                    backgroundColor: 'rgba(52, 211, 153, 0.1)',
                    borderWidth: 2,
                    fill: true,
                    tension: 0.35,
                    pointRadius: 3
                }
            ]
        },
        options: {
            responsive: true,
            maintainAspectRatio: false,
            scales: {
                x: {
                    grid: { color: 'rgba(255,255,255,0.06)' },
                    ticks: { color: '#94a3b8', font: { size: 11 } }
                },
                y: {
                    grid: { color: 'rgba(255,255,255,0.06)' },
                    ticks: { color: '#94a3b8', font: { size: 11 } },
                    title: { display: true, text: 'Gigabytes (GB)', color: '#94a3b8' }
                }
            },
            plugins: {
                legend: {
                    position: 'top',
                    labels: { color: '#f8fafc', font: { weight: 700 } }
                },
                tooltip: {
                    backgroundColor: 'rgba(15,23,42,0.95)',
                    titleColor: '#fff',
                    bodyColor: '#cbd5e1',
                    borderColor: 'rgba(99,102,241,0.5)',
                    borderWidth: 1
                }
            }
        }
    });
});
</script>

<?php include __DIR__ . '/../includes/footer.php'; ?>
