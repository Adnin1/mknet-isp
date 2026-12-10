<?php
declare(strict_types=1);

namespace MkNet\AiAssistant;

use PDO;
use Throwable;

/**
 * AdminAiOperationsService
 *
 * Deterministic Rule-Based ISP Operations Analytics for MK Net Admin Panel:
 * - Rule-based churn risk indicator across the full eligible subscriber population
 * - Revenue contraction & unpaid leakage early warning using canonical billing schema
 * - Explicit query-health reporting (distinguishes genuine zeros from failed/unavailable queries)
 * - Bilingual (English + Banglish/Bangla) operational Q&A grounded strictly in measured DB rows
 */
class AdminAiOperationsService
{
    private PDO $pdo;

    /** @var array<int, string> */
    private array $queryErrors = [];

    public function __construct(PDO $pdo)
    {
        $this->pdo = $pdo;
    }

    /**
     * @return array<int, string>
     */
    public function getQueryErrors(): array
    {
        return $this->queryErrors;
    }

    /**
     * Compute rule-based churn risk indicators across ALL eligible subscribers.
     *
     * @return array<string, mixed>
     */
    public function getChurnRiskReport(int $limit = 25): array
    {
        $limit = max(1, min(500, $limit));
        $this->queryErrors = [];

        try {
            $sql = "SELECT u.id, u.customer_id, u.full_name, u.name, u.email, u.phone,
                           u.account_status, u.package_id, u.package_speed_mbps, u.package_expires_at,
                           p.name AS package_name, p.price_bdt
                    FROM users u
                    LEFT JOIN packages p ON u.package_id = p.id
                    ORDER BY u.id DESC";
            $users = $this->pdo->query($sql)->fetchAll(PDO::FETCH_ASSOC) ?: [];
        } catch (Throwable $e) {
            $this->queryErrors[] = 'users_query_failed';
            return [
                'data_status' => 'failed',
                'total_evaluated' => 0,
                'usage_collector_active' => false,
                'items' => [],
                'errors' => $this->queryErrors,
            ];
        }

        if (empty($users)) {
            return [
                'data_status' => 'measured',
                'total_evaluated' => 0,
                'usage_collector_active' => false,
                'items' => [],
                'errors' => [],
            ];
        }

        $unpaidByUser = $this->fetchCountMap(
            "SELECT user_id, COUNT(*) AS cnt, COALESCE(SUM(amount), 0) AS amt FROM invoices WHERE status IN ('unpaid', 'pending', 'overdue') GROUP BY user_id",
            'amt',
            'invoices_unpaid_query_failed'
        );
        $ticketsByUser = $this->fetchCountMap(
            "SELECT user_id, COUNT(*) AS cnt FROM tickets WHERE status IN ('open', 'in_progress', 'pending') GROUP BY user_id",
            null,
            'tickets_open_query_failed'
        );

        $usageCollectorActive = false;
        $recentUsageByUser = [];
        $totalUsageRows = $this->scalarInt("SELECT COUNT(*) FROM usage_history", 'usage_count_query_failed');
        if ($totalUsageRows !== null && $totalUsageRows > 0) {
            $usageCollectorActive = true;
            $recentUsageByUser = $this->fetchCountMap(
                "SELECT user_id, COUNT(*) AS cnt FROM usage_history WHERE `date` >= DATE_SUB(CURDATE(), INTERVAL 14 DAY) GROUP BY user_id",
                null,
                'usage_recent_query_failed'
            );
        }

        $nowTs = time();
        $scored = [];

        foreach ($users as $u) {
            $uid = (int)$u['id'];
            $score = 0;
            $reasons = [];

            $status = strtolower(trim((string)($u['account_status'] ?? 'active')));
            if ($status === 'paused' || $status === 'suspended') {
                $score += 20;
                $reasons[] = "Account status is {$status}";
            }

            $expRaw = trim((string)($u['package_expires_at'] ?? ''));
            if ($expRaw !== '') {
                $expTs = strtotime($expRaw);
                if ($expTs !== false) {
                    $daysLeft = (int)floor(($expTs - $nowTs) / 86400);
                    if ($daysLeft < 0) {
                        $score += 40;
                        $reasons[] = "Plan expired " . abs($daysLeft) . " day(s) ago";
                    } elseif ($daysLeft <= 7) {
                        $score += 25;
                        $reasons[] = "Plan expires in {$daysLeft} day(s)";
                    }
                }
            } else {
                $score += 10;
                $reasons[] = "No active expiry date set";
            }

            $unpaid = $unpaidByUser[$uid] ?? ['cnt' => 0, 'extra' => 0.0];
            if ($unpaid['cnt'] > 0) {
                $score += 25;
                $reasons[] = "{$unpaid['cnt']} unpaid invoice(s) (BDT " . number_format((float)$unpaid['extra'], 0) . ")";
            }

            $openTix = (int)($ticketsByUser[$uid]['cnt'] ?? 0);
            if ($openTix >= 2) {
                $score += 25;
                $reasons[] = "{$openTix} unresolved support tickets";
            } elseif ($openTix === 1) {
                $score += 15;
                $reasons[] = "1 unresolved support ticket";
            }

            // Only penalize zero usage when usage collector actually has data in DB
            if ($usageCollectorActive && $status === 'active') {
                $recentUsage = (int)($recentUsageByUser[$uid]['cnt'] ?? 0);
                if ($recentUsage === 0) {
                    $score += 10;
                    $reasons[] = "Zero recorded usage in last 14 days";
                }
            }

            if ($score < 20) {
                continue;
            }

            $score = min(100, $score);
            $level = $score >= 65 ? 'critical' : ($score >= 40 ? 'high' : 'medium');
            $displayName = trim((string)($u['full_name'] ?: $u['name'] ?: $u['email']));

            $scored[] = [
                'user_id' => $uid,
                'customer_id' => (string)($u['customer_id'] ?? ('#MK-' . $uid)),
                'name' => $displayName,
                'email' => (string)($u['email'] ?? ''),
                'phone' => (string)($u['phone'] ?? ''),
                'package_name' => (string)($u['package_name'] ?? 'Custom'),
                'price_bdt' => (float)($u['price_bdt'] ?? 0),
                'account_status' => $status,
                'package_expires_at' => $expRaw,
                'risk_score' => $score,
                'risk_level' => $level,
                'indicator_type' => 'Rule-based churn indicator',
                'reasons' => $reasons,
                'recommended_action' => $this->recommendRetentionAction($score, $openTix, (int)$unpaid['cnt'], $expRaw),
            ];
        }

        usort($scored, static fn(array $a, array $b): int => $b['risk_score'] <=> $a['risk_score']);

        return [
            'data_status' => empty($this->queryErrors) ? 'measured' : 'partial_failure',
            'total_evaluated' => count($users),
            'usage_collector_active' => $usageCollectorActive,
            'items' => array_slice($scored, 0, $limit),
            'errors' => $this->queryErrors,
        ];
    }

    /**
     * Backward-compatible wrapper returning the scored items list.
     *
     * @return array<int, array<string, mixed>>
     */
    public function getChurnRiskSubscribers(int $limit = 25): array
    {
        $report = $this->getChurnRiskReport($limit);
        return $report['items'];
    }

    /**
     * Compute early-warning revenue contraction & leakage indicators from canonical billing schema.
     *
     * @return array<string, mixed>
     */
    public function getRevenueDropAlerts(): array
    {
        $errors = [];

        $current30d = $this->scalarFloat(
            "SELECT COALESCE(SUM(amount), 0) FROM invoices WHERE status = 'paid' AND created_at >= DATE_SUB(NOW(), INTERVAL 30 DAY)",
            'rev_current_30d_failed',
            $errors
        );
        $previous30d = $this->scalarFloat(
            "SELECT COALESCE(SUM(amount), 0) FROM invoices WHERE status = 'paid' AND created_at >= DATE_SUB(NOW(), INTERVAL 60 DAY) AND created_at < DATE_SUB(NOW(), INTERVAL 30 DAY)",
            'rev_previous_30d_failed',
            $errors
        );

        $deltaBdt = ($current30d !== null && $previous30d !== null) ? ($current30d - $previous30d) : null;
        $deltaPct = null;
        if ($current30d !== null && $previous30d !== null && $previous30d > 0) {
            $deltaPct = round((($current30d - $previous30d) / $previous30d) * 100, 1);
        }

        $unpaidTotal = $this->scalarFloat(
            "SELECT COALESCE(SUM(amount), 0) FROM invoices WHERE status IN ('unpaid', 'pending', 'overdue')",
            'rev_unpaid_total_failed',
            $errors
        );
        $unpaidCount = $this->scalarInt(
            "SELECT COUNT(*) FROM invoices WHERE status IN ('unpaid', 'pending', 'overdue')",
            'rev_unpaid_count_failed',
            $errors
        );
        $failedPayments = $this->scalarInt(
            "SELECT COUNT(*) FROM payment_transactions WHERE status IN ('failed', 'rejected')",
            'rev_failed_tx_query_failed',
            $errors
        );

        $expiring7dCount = $this->scalarInt(
            "SELECT COUNT(*) FROM users WHERE account_status = 'active' AND package_expires_at IS NOT NULL AND package_expires_at BETWEEN CURDATE() AND DATE_ADD(CURDATE(), INTERVAL 7 DAY)",
            'rev_expiring_7d_count_failed',
            $errors
        );
        $expiring7dRevenue = $this->scalarFloat(
            "SELECT COALESCE(SUM(COALESCE(p.price_bdt, 0)), 0) FROM users u LEFT JOIN packages p ON u.package_id = p.id WHERE u.account_status = 'active' AND u.package_expires_at IS NOT NULL AND u.package_expires_at BETWEEN CURDATE() AND DATE_ADD(CURDATE(), INTERVAL 7 DAY)",
            'rev_expiring_7d_sum_failed',
            $errors
        );
        $pausedCount = $this->scalarInt(
            "SELECT COUNT(*) FROM users WHERE account_status IN ('paused', 'suspended')",
            'rev_paused_count_failed',
            $errors
        );

        $packageLeakage = [];
        try {
            $pkgSql = "SELECT COALESCE(p.name, 'Unassigned') AS package_name,
                              COUNT(i.id) AS unpaid_invoices,
                              COALESCE(SUM(i.amount), 0) AS unpaid_bdt
                       FROM invoices i
                       LEFT JOIN users u ON i.user_id = u.id
                       LEFT JOIN packages p ON u.package_id = p.id
                       WHERE i.status IN ('unpaid', 'pending', 'overdue')
                       GROUP BY COALESCE(p.name, 'Unassigned')
                       ORDER BY unpaid_bdt DESC
                       LIMIT 5";
            $packageLeakage = $this->pdo->query($pkgSql)->fetchAll(PDO::FETCH_ASSOC) ?: [];
        } catch (Throwable $e) {
            $errors[] = 'rev_package_leakage_failed';
        }

        $alerts = [];
        if (!empty($errors)) {
            $alerts[] = [
                'severity' => 'critical',
                'title' => 'Billing Query Failure Detected',
                'detail' => 'One or more billing queries failed (' . implode(', ', $errors) . '). Totals below omit failed sources.',
            ];
        }
        if ($deltaPct !== null && $deltaPct <= -10.0) {
            $alerts[] = [
                'severity' => 'critical',
                'title' => "30-Day Paid Revenue Dropped {$deltaPct}%",
                'detail' => "Last 30d: BDT " . number_format((float)$current30d, 0) . " vs Prior 30d: BDT " . number_format((float)$previous30d, 0) . " (Δ BDT " . number_format((float)$deltaBdt, 0) . ")",
            ];
        } elseif ($previous30d === 0.0 && $current30d !== null) {
            $alerts[] = [
                'severity' => 'info',
                'title' => 'No Prior 30-Day Revenue Baseline',
                'detail' => "Last 30d paid revenue: BDT " . number_format((float)$current30d, 0) . " (prior 30d was BDT 0).",
            ];
        }
        if ($unpaidCount !== null && $unpaidCount > 0) {
            $alerts[] = [
                'severity' => ($unpaidTotal ?? 0) >= 5000 ? 'high' : 'medium',
                'title' => "Unpaid Invoice Leakage: BDT " . number_format((float)$unpaidTotal, 0),
                'detail' => "{$unpaidCount} unpaid/pending/overdue invoices waiting for collection.",
            ];
        }
        if ($expiring7dCount !== null && $expiring7dCount > 0) {
            $alerts[] = [
                'severity' => 'high',
                'title' => "{$expiring7dCount} Active Plans Expiring in 7 Days",
                'detail' => "Estimated renewal revenue at risk: BDT " . number_format((float)$expiring7dRevenue, 0),
            ];
        }
        if ($failedPayments !== null && $failedPayments > 0) {
            $alerts[] = [
                'severity' => 'medium',
                'title' => "{$failedPayments} Failed / Rejected Gateway Transactions",
                'detail' => 'Review payment reconciliations for potential retry or customer follow-up.',
            ];
        }
        if ($pausedCount !== null && $pausedCount > 0) {
            $alerts[] = [
                'severity' => 'medium',
                'title' => "{$pausedCount} Paused / Suspended Subscribers",
                'detail' => 'Inactive accounts reduce recurring MRR until reactivated.',
            ];
        }
        if (empty($alerts)) {
            $alerts[] = [
                'severity' => 'info',
                'title' => 'No Critical Revenue Contraction Detected',
                'detail' => "30-day revenue BDT " . number_format((float)($current30d ?? 0), 0) . " with zero overdue leakage.",
            ];
        }

        return [
            'data_status' => empty($errors) ? 'measured' : 'partial_failure',
            'errors' => $errors,
            'current_30d_bdt' => $current30d,
            'previous_30d_bdt' => $previous30d,
            'delta_bdt' => $deltaBdt,
            'delta_pct' => $deltaPct,
            'unpaid_total_bdt' => $unpaidTotal,
            'unpaid_count' => $unpaidCount,
            'failed_payments' => $failedPayments,
            'expiring_7d_count' => $expiring7dCount,
            'expiring_7d_bdt' => $expiring7dRevenue,
            'paused_count' => $pausedCount,
            'package_leakage' => $packageLeakage,
            'alerts' => $alerts,
            'evaluated_at' => gmdate('Y-m-d\TH:i:s\Z'),
        ];
    }

    /**
     * Compact snapshot of stock, tickets, OLT links, and MikroTik provisioning queue.
     *
     * @return array<string, mixed>
     */
    public function getOperationsSnapshot(): array
    {
        $errors = [];
        $snap = [
            'total_users' => $this->scalarInt("SELECT COUNT(*) FROM users", 'ops_total_users_failed', $errors),
            'active_users' => $this->scalarInt("SELECT COUNT(*) FROM users WHERE account_status = 'active'", 'ops_active_users_failed', $errors),
            'open_tickets' => $this->scalarInt("SELECT COUNT(*) FROM tickets WHERE status IN ('open', 'in_progress', 'pending')", 'ops_open_tickets_failed', $errors),
            'stock_in_stock' => $this->scalarInt("SELECT COUNT(*) FROM equipment_inventory WHERE status = 'in_stock'", 'ops_stock_in_failed', $errors),
            'stock_assigned' => $this->scalarInt("SELECT COUNT(*) FROM equipment_inventory WHERE status IN ('assigned', 'installed')", 'ops_stock_assigned_failed', $errors),
            'stock_damaged' => $this->scalarInt("SELECT COUNT(*) FROM equipment_inventory WHERE status = 'damaged'", 'ops_stock_damaged_failed', $errors),
            'mikrotik_pending' => $this->scalarInt("SELECT COUNT(*) FROM provisioning_queue WHERE status IN ('pending', 'processing')", 'ops_mk_pending_failed', $errors),
            'mikrotik_failed' => $this->scalarInt("SELECT COUNT(*) FROM provisioning_queue WHERE status = 'failed'", 'ops_mk_failed_failed', $errors),
            'olt_count' => $this->scalarInt("SELECT COUNT(*) FROM olt_devices", 'ops_olt_count_failed', $errors),
            'olt_los_links' => $this->scalarInt("SELECT COUNT(*) FROM olt_pon_links WHERE link_status IN ('los', 'offline')", 'ops_olt_los_failed', $errors),
        ];
        $snap['data_status'] = empty($errors) ? 'measured' : 'partial_failure';
        $snap['errors'] = $errors;
        return $snap;
    }

    /**
     * Answer an admin operational question in English, Bangla, or Banglish using measured DB telemetry.
     *
     * @return array<string, mixed>
     */
    public function askAdmin(string $question): array
    {
        $q = trim($question);
        $lower = mb_strtolower($q);
        $churnReport = $this->getChurnRiskReport(10);
        $churn = $churnReport['items'];
        $rev = $this->getRevenueDropAlerts();
        $ops = $this->getOperationsSnapshot();

        $isChurnQuery = (bool)preg_match('/(churn|leave|chole|jaoar|drop|risk|cancel|expire|চলে|ঝুঁকি|মেয়াদ)/ui', $lower);
        $isRevQuery = (bool)preg_match('/(revenue|income|money|taka|komche|leak|unpaid|bill|invoice|আয়|রেভিনিউ|বকেয়া|বিল)/ui', $lower);
        $isNetQuery = (bool)preg_match('/(olt|mikrotik|pon|los|area|network|router|signal|queue|অল্ট|মাইক্রোটিক|এরিয়া)/ui', $lower);
        $isStockQuery = (bool)preg_match('/(stock|inventory|onu|router|equipment|account|স্টক|রাউটার)/ui', $lower);

        $sections = [];

        if ($isChurnQuery || (!$isRevQuery && !$isNetQuery && !$isStockQuery)) {
            if ($churnReport['data_status'] === 'failed') {
                $sections[] = "⚠️ **Rule-Based Churn Indicator:** Database query failed (" . implode(', ', $churnReport['errors']) . ").";
            } elseif (!empty($churn)) {
                $lines = array_map(
                    static fn(array $c): string => "• {$c['name']} ({$c['customer_id']}) — Score {$c['risk_score']}/100 [{$c['risk_level']}]: " . implode('; ', $c['reasons']),
                    array_slice($churn, 0, 5)
                );
                $sections[] = "📉 **Rule-Based Churn Indicator (" . count($churn) . " flagged out of {$churnReport['total_evaluated']} subscribers):**\n" . implode("\n", $lines);
            } else {
                $sections[] = "📉 **Rule-Based Churn Indicator:** 0 high-risk subscribers flagged out of {$churnReport['total_evaluated']} subscribers.";
            }
        }

        if ($isRevQuery || (!$isChurnQuery && !$isNetQuery && !$isStockQuery)) {
            $alertLines = array_map(
                static fn(array $a): string => "• [{$a['severity']}] {$a['title']} — {$a['detail']}",
                $rev['alerts']
            );
            $revVal = $rev['current_30d_bdt'] !== null ? 'BDT ' . number_format((float)$rev['current_30d_bdt'], 0) : 'UNAVAILABLE';
            $deltaLabel = $rev['delta_pct'] !== null ? "Δ {$rev['delta_pct']}%" : 'no prior baseline';
            $sections[] = "💰 **Revenue & Leakage Early Warning (30d: {$revVal}, {$deltaLabel}):**\n" . implode("\n", $alertLines);
        }

        if ($isNetQuery || (!$isChurnQuery && !$isRevQuery && !$isStockQuery)) {
            $oltCnt = $ops['olt_count'] ?? 'UNAVAILABLE';
            $losCnt = $ops['olt_los_links'] ?? 'UNAVAILABLE';
            $mkPend = $ops['mikrotik_pending'] ?? 'UNAVAILABLE';
            $mkFail = $ops['mikrotik_failed'] ?? 'UNAVAILABLE';
            $sections[] = "🌐 **OLT & MikroTik Queue Status (DB Telemetry):** OLTs: {$oltCnt} | LOS/Offline PON Links: {$losCnt} | MikroTik Queue Pending: {$mkPend}, Failed: {$mkFail}";
        }

        if ($isStockQuery || (!$isChurnQuery && !$isRevQuery && !$isNetQuery)) {
            $sIn = $ops['stock_in_stock'] ?? 'UNAVAILABLE';
            $sAs = $ops['stock_assigned'] ?? 'UNAVAILABLE';
            $sDm = $ops['stock_damaged'] ?? 'UNAVAILABLE';
            $tix = $ops['open_tickets'] ?? 'UNAVAILABLE';
            $sections[] = "📦 **Stock & Support:** In-Stock ONU/Routers: {$sIn} | Assigned: {$sAs} | Damaged: {$sDm} | Open Tickets: {$tix}";
        }

        return [
            'reply' => implode("\n\n", $sections),
            'churn_report' => $churnReport,
            'churn' => $churn,
            'revenue' => $rev,
            'operations' => $ops,
            'provider' => 'deterministic_db_engine',
        ];
    }

    private function recommendRetentionAction(int $score, int $openTickets, int $unpaidCount, string $expRaw): string
    {
        if ($openTickets > 0) {
            return 'Open 360° Customer Control & resolve support ticket immediately';
        }
        if ($unpaidCount > 0) {
            return 'Send payment reminder / reconcile pending invoice';
        }
        if ($expRaw !== '' && strtotime($expRaw) !== false && strtotime($expRaw) < time()) {
            return 'Call subscriber & offer renewal / 3-day grace extension';
        }
        if ($score >= 65) {
            return 'Assign retention follow-up & check PON signal / speed';
        }
        return 'Send proactive renewal notice before expiry';
    }

    private function fetchCountMap(string $sql, ?string $extraCol = null, string $errTag = 'query_failed'): array
    {
        $map = [];
        try {
            $rows = $this->pdo->query($sql)->fetchAll(PDO::FETCH_ASSOC) ?: [];
            foreach ($rows as $r) {
                $uid = (int)($r['user_id'] ?? 0);
                if ($uid <= 0) {
                    continue;
                }
                $map[$uid] = [
                    'cnt' => (int)($r['cnt'] ?? 0),
                    'extra' => $extraCol !== null ? (float)($r[$extraCol] ?? 0) : 0.0,
                ];
            }
        } catch (Throwable $e) {
            $this->queryErrors[] = $errTag;
            return [];
        }
        return $map;
    }

    private function scalarInt(string $sql, string $errTag = 'query_failed', ?array &$errOut = null): ?int
    {
        try {
            return (int)($this->pdo->query($sql)->fetchColumn() ?: 0);
        } catch (Throwable $e) {
            if ($errOut !== null) {
                $errOut[] = $errTag;
            } else {
                $this->queryErrors[] = $errTag;
            }
            return null;
        }
    }

    private function scalarFloat(string $sql, string $errTag = 'query_failed', ?array &$errOut = null): ?float
    {
        try {
            return (float)($this->pdo->query($sql)->fetchColumn() ?: 0.0);
        } catch (Throwable $e) {
            if ($errOut !== null) {
                $errOut[] = $errTag;
            } else {
                $this->queryErrors[] = $errTag;
            }
            return null;
        }
    }
}
