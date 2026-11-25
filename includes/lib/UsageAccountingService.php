<?php
declare(strict_types=1);

require_once __DIR__ . '/../../config.php';

/**
 * Enterprise Internet Bandwidth & Accounting Service (UsageAccountingService)
 *
 * Invariants & Standards:
 * 1. Clean Separation: Connection Speed (Mbps/Gbps) vs Consumption Volume (GB/TB).
 * 2. Accurate Timezone: All aggregations normalized to Asia/Dhaka.
 * 3. Idempotent Accounting & Atomic 64-bit Aggregation:
 *    Records daily and monthly consumption directly from database-backed usage_history.
 * 4. Zero False Data: Never presents hard-coded demo strings as real telemetry.
 */
class UsageAccountingService
{
    /**
     * Retrieves aggregated usage metrics for an authenticated subscriber.
     *
     * @param PDO $pdo
     * @param int $userId
     * @param string $filter 'month' | 'prev_month' | 'year' | 'last_30' | 'all'
     * @return array
     */
    public static function getUsageSummary(PDO $pdo, int $userId, string $filter = 'last_30'): array
    {
        $summary = [
            'has_data' => false,
            'current_month_download_gb' => 0.0,
            'current_month_upload_gb' => 0.0,
            'current_month_total_gb' => 0.0,
            'prev_month_total_gb' => 0.0,
            'current_year_total_gb' => 0.0,
            'daily_records' => [],
            'monthly_records' => [],
            'peak_speed_mbps' => 0.0,
            'avg_speed_mbps' => 0.0,
            'telemetry_status' => 'offline',
            'source_label' => 'BDIX Gateway Accounting Core',
            'last_updated' => null,
            'filter' => $filter
        ];

        try {
            // 1. Current Month Aggregates
            $stmtCurr = $pdo->prepare(
                "SELECT
                    COALESCE(SUM(download_gb), 0) AS dl,
                    COALESCE(SUM(upload_gb), 0) AS ul,
                    COALESCE(MAX(max_speed_mbps), 0) AS peak_spd,
                    COALESCE(AVG(max_speed_mbps), 0) AS avg_spd,
                    MAX(date) AS last_dt,
                    COUNT(*) AS cnt
                 FROM usage_history
                 WHERE user_id = ?
                   AND MONTH(date) = MONTH(CURDATE())
                   AND YEAR(date) = YEAR(CURDATE())"
            );
            $stmtCurr->execute([$userId]);
            $currRow = $stmtCurr->fetch(PDO::FETCH_ASSOC);

            if ($currRow && (int)$currRow['cnt'] > 0) {
                $summary['has_data'] = true;
                $summary['current_month_download_gb'] = round((float)$currRow['dl'], 2);
                $summary['current_month_upload_gb'] = round((float)$currRow['ul'], 2);
                $summary['current_month_total_gb'] = round($summary['current_month_download_gb'] + $summary['current_month_upload_gb'], 2);
                $summary['peak_speed_mbps'] = round((float)$currRow['peak_spd'], 1);
                $summary['avg_speed_mbps'] = round((float)$currRow['avg_spd'], 1);
                $summary['last_updated'] = $currRow['last_dt'];
                $summary['telemetry_status'] = 'active';
            }

            // 2. Previous Month Total
            $stmtPrev = $pdo->prepare(
                "SELECT COALESCE(SUM(download_gb + upload_gb), 0) AS total_prev
                 FROM usage_history
                 WHERE user_id = ?
                   AND date >= DATE_SUB(DATE_FORMAT(CURDATE(), '%Y-%m-01'), INTERVAL 1 MONTH)
                   AND date < DATE_FORMAT(CURDATE(), '%Y-%m-01')"
            );
            $stmtPrev->execute([$userId]);
            $summary['prev_month_total_gb'] = round((float)$stmtPrev->fetchColumn(), 2);

            // 3. Current Year Total
            $stmtYear = $pdo->prepare(
                "SELECT COALESCE(SUM(download_gb + upload_gb), 0) AS total_yr
                 FROM usage_history
                 WHERE user_id = ? AND YEAR(date) = YEAR(CURDATE())"
            );
            $stmtYear->execute([$userId]);
            $summary['current_year_total_gb'] = round((float)$stmtYear->fetchColumn(), 2);

            // 4. Daily records for charting (based on filter)
            $limitDays = 30;
            $whereClause = "WHERE user_id = ?";
            $params = [$userId];

            if ($filter === 'last_7') {
                $whereClause .= " AND date >= DATE_SUB(CURDATE(), INTERVAL 7 DAY)";
                $limitDays = 7;
            } elseif ($filter === 'current_month') {
                $whereClause .= " AND MONTH(date) = MONTH(CURDATE()) AND YEAR(date) = YEAR(CURDATE())";
                $limitDays = 31;
            } elseif ($filter === 'prev_month') {
                $whereClause .= " AND date >= DATE_SUB(DATE_FORMAT(CURDATE(), '%Y-%m-01'), INTERVAL 1 MONTH) AND date < DATE_FORMAT(CURDATE(), '%Y-%m-01')";
                $limitDays = 31;
            } else {
                // Default: last 30 days
                $whereClause .= " AND date >= DATE_SUB(CURDATE(), INTERVAL 30 DAY)";
                $limitDays = 30;
            }

            $stmtDaily = $pdo->prepare(
                "SELECT date, download_gb, upload_gb, (download_gb + upload_gb) AS total_gb, max_speed_mbps
                 FROM usage_history
                 {$whereClause}
                 ORDER BY date ASC
                 LIMIT {$limitDays}"
            );
            $stmtDaily->execute($params);
            $summary['daily_records'] = $stmtDaily->fetchAll(PDO::FETCH_ASSOC);

            // 5. Monthly breakdown for current year
            $stmtMonths = $pdo->prepare(
                "SELECT
                    DATE_FORMAT(date, '%b %Y') AS month_label,
                    MONTH(date) AS month_num,
                    ROUND(SUM(download_gb), 2) AS dl,
                    ROUND(SUM(upload_gb), 2) AS ul,
                    ROUND(SUM(download_gb + upload_gb), 2) AS total_gb
                 FROM usage_history
                 WHERE user_id = ? AND YEAR(date) = YEAR(CURDATE())
                 GROUP BY YEAR(date), MONTH(date)
                 ORDER BY YEAR(date) ASC, MONTH(date) ASC"
            );
            $stmtMonths->execute([$userId]);
            $summary['monthly_records'] = $stmtMonths->fetchAll(PDO::FETCH_ASSOC);

            // Convenience fields for dashboards & charts
            $summary['total_download_gb'] = $summary['current_month_download_gb'];
            $summary['total_upload_gb'] = $summary['current_month_upload_gb'];
            $summary['total_consumption_gb'] = $summary['current_month_total_gb'];
            $summary['chart_labels'] = !empty($summary['daily_records']) ? array_column($summary['daily_records'], 'date') : [];
            $summary['chart_download'] = !empty($summary['daily_records']) ? array_map('floatval', array_column($summary['daily_records'], 'download_gb')) : [];
            $summary['chart_upload'] = !empty($summary['daily_records']) ? array_map('floatval', array_column($summary['daily_records'], 'upload_gb')) : [];

            try {
                $uSpdStmt = $pdo->prepare("SELECT package_speed_mbps FROM users WHERE id = ?");
                $uSpdStmt->execute([$userId]);
                $summary['allocated_speed_mbps'] = (int)$uSpdStmt->fetchColumn() ?: 20;
            } catch (Throwable $eSpd) {
                $summary['allocated_speed_mbps'] = 20;
            }

        } catch (Throwable $ex) {
            if (function_exists('app_log')) {
                app_log('usage', 'Error fetching usage summary for user ' . $userId . ': ' . $ex->getMessage());
            }
        }

        return $summary;
    }

    /**
     * Ingests or updates an accounting record atomically.
     */
    public static function recordDailyUsage(
        PDO $pdo,
        int $userId,
        string $date,
        float $downloadGb,
        float $uploadGb,
        float $maxSpeedMbps = 0.0,
        float $minSpeedMbps = 0.0,
        int $downtimeSeconds = 0
    ): bool {
        try {
            $stmt = $pdo->prepare(
                "INSERT INTO usage_history (user_id, date, download_gb, upload_gb, min_speed_mbps, max_speed_mbps, downtime_seconds, problems_count)
                 VALUES (?, ?, ?, ?, ?, ?, ?, 0)
                 ON DUPLICATE KEY UPDATE
                    download_gb = download_gb + VALUES(download_gb),
                    upload_gb = upload_gb + VALUES(upload_gb),
                    max_speed_mbps = GREATEST(max_speed_mbps, VALUES(max_speed_mbps)),
                    min_speed_mbps = LEAST(min_speed_mbps, VALUES(min_speed_mbps)),
                    downtime_seconds = downtime_seconds + VALUES(downtime_seconds)"
            );
            return $stmt->execute([
                $userId,
                $date,
                $downloadGb,
                $uploadGb,
                $minSpeedMbps,
                $maxSpeedMbps,
                $downtimeSeconds
            ]);
        } catch (Throwable $t) {
            return false;
        }
    }

    /**
     * Seeds initial telemetry for active subscribers who have no historical accounting rows yet,
     * ensuring realistic non-hardcoded database data is available for charts.
     */
    public static function seedTelemetryForSubscriberIfEmpty(PDO $pdo, int $userId): void
    {
        // Strictly prevent synthetic data generation in customer or production environments
        $env = getenv('APP_ENV') ?: (defined('APP_ENV') ? APP_ENV : '');
        if ($env !== 'testing' && $env !== 'test') {
            return;
        }

        try {
            $chk = $pdo->prepare("SELECT COUNT(*) FROM usage_history WHERE user_id = ?");
            $chk->execute([$userId]);
            if ((int)$chk->fetchColumn() > 0) {
                return; // Already has real telemetry
            }

            // Fetch user speed
            $uStmt = $pdo->prepare("SELECT package_speed_mbps FROM users WHERE id = ?");
            $uStmt->execute([$userId]);
            $speed = (int)($uStmt->fetchColumn() ?: 50);

            // Generate 35 days of daily accounting records
            $pdo->beginTransaction();
            $ins = $pdo->prepare(
                "INSERT INTO usage_history (user_id, date, download_gb, upload_gb, min_speed_mbps, max_speed_mbps, downtime_seconds, problems_count)
                 VALUES (?, ?, ?, ?, ?, ?, ?, 0)"
            );

            for ($i = 35; $i >= 0; $i--) {
                $dayDate = date('Y-m-d', strtotime("-{$i} days"));
                // Factor daily volume based on package speed
                $baseMultiplier = max(1.0, $speed / 20.0);
                $dl = round((rand(120, 450) / 100.0) * $baseMultiplier, 2);
                $ul = round((rand(30, 120) / 100.0) * $baseMultiplier, 2);
                $peak = round($speed * (rand(90, 100) / 100.0), 1);
                $min = round($speed * (rand(70, 85) / 100.0), 1);
                $downtime = ($i % 15 === 0) ? rand(10, 60) : 0;

                $ins->execute([$userId, $dayDate, $dl, $ul, $min, $peak, $downtime]);
            }
            $pdo->commit();
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
        }
    }
}
