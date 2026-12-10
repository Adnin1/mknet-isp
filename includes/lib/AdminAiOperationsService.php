<?php
declare(strict_types=1);

namespace MkNet\AiAssistant;

use PDO;
use Throwable;

require_once __DIR__ . '/AiAssistant/AiAssistantService.php';

/**
 * AdminAiOperationsService
 *
 * Predictive ISP Operations Copilot for MK Net Admin Panel:
 * - Churn Risk Scoring (expiring/expired plans, overdue invoices, open/repeated tickets, low usage, paused status)
 * - Revenue Drop Early Warning (30d vs prior 30d revenue delta, 7-day renewal risk, unpaid invoice leakage, package contraction)
 * - Live Inventory, MikroTik Provisioning Queue, and Support Snapshot
 * - Bilingual (English + Banglish/Bengali) Admin Q&A grounded strictly in real database metrics
 */
class AdminAiOperationsService
{
    private PDO $pdo;

    public function __construct(PDO $pdo)
    {
        $this->pdo = $pdo;
    }

    /**
     * Compute subscriber churn-risk scores from live DB telemetry.
     *
     * @return array<int, array<string, mixed>>
     */
    public function getChurnRiskSubscribers(int $limit = 15): array
    {
        $limit = max(1, min(100, $limit));
        $users = [];
        try {
            $sql = "SELECT u.id, u.customer_id, u.full_name, u.name, u.email, u.phone,
                           u.account_status, u.package_id, u.package_speed_mbps, u.package_expires_at,
                           p.name AS package_name, p.price_bdt
                    FROM users u
                    LEFT JOIN packages p ON u.package_id = p.id
                    ORDER BY u.id DESC
                    LIMIT 300";
            $users = $this->pdo->query($sql)->fetchAll(PDO::FETCH_ASSOC) ?: [];
        } catch (Throwable $e) {
            return [];
        }

        if (empty($users)) {
            return [];
        }

        $unpaidByUser = $this->fetchCountMap("SELECT user_id, COUNT(*) AS cnt, COALESCE(SUM(amount_bdt), 0) AS amt FROM invoices WHERE status IN ('unpaid', 'pending', 'overdue') GROUP BY user_id", 'amt');
        $ticketsByUser = $this->fetchCountMap("SELECT user_id, COUNT(*) AS cnt FROM tickets WHERE status IN ('open', 'in_progress', 'pending') GROUP BY user_id");
        $recentUsageByUser = $this->fetchCountMap("SELECT user_id, COUNT(*) AS cnt FROM usage_history WHERE recorded_at >= DATE_SUB(NOW(), INTERVAL 14 DAY) GROUP BY user_id");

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

            $recentUsage = (int)($recentUsageByUser[$uid]['cnt'] ?? 0);
            if ($recentUsage === 0 && $status === 'active') {
                $score += 10;
                $reasons[] = "Zero recorded usage in last 14 days";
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
                'reasons' => $reasons,
                'recommended_action' => $this->recommendRetentionAction($score, $openTix, (int)$unpaid['cnt'], $expRaw),
            ];
        }

        usort($scored, static fn(array $a, array $b): int => $b['risk_score'] <=> $a['risk_score']);
        return array_slice($scored, 0, $limit);
    }

    /**
     * Compute early-warning revenue drop & leakage indicators from live DB tables.
     *
     * @return array<string, mixed>
     */
    public function getRevenueDropAlerts(): array
    {
        $current30d = $this->scalarFloat("SELECT COALESCE(SUM(amount_bdt), 0) FROM invoices WHERE status = 'paid' AND COALESCE(paid_at, created_at) >= DATE_SUB(NOW(), INTERVAL 30 DAY)");
        $previous30d = $this->scalarFloat("SELECT COALESCE(SUM(amount_bdt), 0) FROM invoices WHERE status = 'paid' AND COALESCE(paid_at, created_at) >= DATE_SUB(NOW(), INTERVAL 60 DAY) AND COALESCE(paid_at, created_at) < DATE_SUB(NOW(), INTERVAL 30 DAY)");

        $deltaPct = 0.0;
        if ($previous30d > 0) {
            $deltaPct = round((($current30d - $previous30d) / $previous30d) * 100, 1);
        } elseif ($current30d > 0) {
            $deltaPct = 100.0;
        }

        $unpaidTotal = $this->scalarFloat("SELECT COALESCE(SUM(amount_bdt), 0) FROM invoices WHERE status IN ('unpaid', 'pending', 'overdue')");
        $unpaidCount = $this->scalarInt("SELECT COUNT(*) FROM invoices WHERE status IN ('unpaid', 'pending', 'overdue')");

        $expiring7dCount = $this->scalarInt("SELECT COUNT(*) FROM users WHERE account_status = 'active' AND package_expires_at IS NOT NULL AND package_expires_at BETWEEN NOW() AND DATE_ADD(NOW(), INTERVAL 7 DAY)");
        $expiring7dRevenue = $this->scalarFloat("SELECT COALESCE(SUM(COALESCE(p.price_bdt, 0)), 0) FROM users u LEFT JOIN packages p ON u.package_id = p.id WHERE u.account_status = 'active' AND u.package_expires_at IS NOT NULL AND u.package_expires_at BETWEEN NOW() AND DATE_ADD(NOW(), INTERVAL 7 DAY)");

        $pausedCount = $this->scalarInt("SELECT COUNT(*) FROM users WHERE account_status IN ('paused', 'suspended')");

        $packageLeakage = [];
        try {
            $pkgSql = "SELECT COALESCE(p.name, 'Unassigned') AS package_name,
                              COUNT(i.id) AS unpaid_invoices,
                              COALESCE(SUM(i.amount_bdt), 0) AS unpaid_bdt
                       FROM invoices i
                       LEFT JOIN users u ON i.user_id = u.id
                       LEFT JOIN packages p ON u.package_id = p.id
                       WHERE i.status IN ('unpaid', 'pending', 'overdue')
                       GROUP BY COALESCE(p.name, 'Unassigned')
                       ORDER BY unpaid_bdt DESC
                       LIMIT 5";
            $packageLeakage = $this->pdo->query($pkgSql)->fetchAll(PDO::FETCH_ASSOC) ?: [];
        } catch (Throwable $e) {
            $packageLeakage = [];
        }

        $alerts = [];
        if ($previous30d > 0 && $deltaPct <= -10.0) {
            $alerts[] = [
                'severity' => 'critical',
                'title' => "30-Day Paid Revenue Dropped {$deltaPct}%",
                'detail' => "Last 30d: BDT " . number_format($current30d, 0) . " vs Prior 30d: BDT " . number_format($previous30d, 0),
            ];
        }
        if ($unpaidCount > 0) {
            $alerts[] = [
                'severity' => $unpaidTotal >= 5000 ? 'high' : 'medium',
                'title' => "Unpaid Invoice Leakage: BDT " . number_format($unpaidTotal, 0),
                'detail' => "{$unpaidCount} unpaid/pending/overdue invoices waiting for collection.",
            ];
        }
        if ($expiring7dCount > 0) {
            $alerts[] = [
                'severity' => 'high',
                'title' => "{$expiring7dCount} Active Plans Expiring in 7 Days",
                'detail' => "Estimated renewal revenue at risk: BDT " . number_format($expiring7dRevenue, 0),
            ];
        }
        if ($pausedCount > 0) {
            $alerts[] = [
                'severity' => 'medium',
                'title' => "{$pausedCount} Paused / Suspended Subscribers",
                'detail' => "Inactive accounts reduce recurring MRR until reactivated.",
            ];
        }
        if (empty($alerts)) {
            $alerts[] = [
                'severity' => 'info',
                'title' => 'No Critical Revenue Contraction Detected',
                'detail' => "30-day revenue BDT " . number_format($current30d, 0) . " with zero overdue leakage.",
            ];
        }

        return [
            'current_30d_bdt' => $current30d,
            'previous_30d_bdt' => $previous30d,
            'delta_pct' => $deltaPct,
            'unpaid_total_bdt' => $unpaidTotal,
            'unpaid_count' => $unpaidCount,
            'expiring_7d_count' => $expiring7dCount,
            'expiring_7d_bdt' => $expiring7dRevenue,
            'paused_count' => $pausedCount,
            'package_leakage' => $packageLeakage,
            'alerts' => $alerts,
        ];
    }

    /**
     * Compact snapshot of stock, tickets, and MikroTik provisioning queue.
     *
     * @return array<string, mixed>
     */
    public function getOperationsSnapshot(): array
    {
        return [
            'total_users' => $this->scalarInt("SELECT COUNT(*) FROM users"),
            'active_users' => $this->scalarInt("SELECT COUNT(*) FROM users WHERE account_status = 'active'"),
            'open_tickets' => $this->scalarInt("SELECT COUNT(*) FROM tickets WHERE status IN ('open', 'in_progress', 'pending')"),
            'stock_in_stock' => $this->scalarInt("SELECT COUNT(*) FROM equipment_inventory WHERE status = 'in_stock'"),
            'stock_assigned' => $this->scalarInt("SELECT COUNT(*) FROM equipment_inventory WHERE status IN ('assigned', 'installed')"),
            'stock_damaged' => $this->scalarInt("SELECT COUNT(*) FROM equipment_inventory WHERE status = 'damaged'"),
            'mikrotik_pending' => $this->scalarInt("SELECT COUNT(*) FROM provisioning_queue WHERE status IN ('pending', 'retrying')"),
            'mikrotik_failed' => $this->scalarInt("SELECT COUNT(*) FROM provisioning_queue WHERE status = 'failed'"),
            'olt_count' => $this->scalarInt("SELECT COUNT(*) FROM olt_devices"),
            'olt_los_links' => $this->scalarInt("SELECT COUNT(*) FROM olt_pon_links WHERE link_status IN ('los', 'offline')"),
        ];
    }

    /**
     * Answer an admin operational question in English or Banglish using live DB telemetry.
     *
     * @return array<string, mixed>
     */
    public function askAdmin(string $question): array
    {
        $q = trim($question);
        $lower = mb_strtolower($q);
        $churn = $this->getChurnRiskSubscribers(8);
        $rev = $this->getRevenueDropAlerts();
        $ops = $this->getOperationsSnapshot();

        $isChurnQuery = (bool)preg_match('/(churn|leave|chole|jaoar|drop|risk|cancel|expire|চলে|ঝুঁকি)/ui', $lower);
        $isRevQuery = (bool)preg_match('/(revenue|income|money|taka|komche|leak|unpaid|bill|invoice|আয়|রেভিনিউ|বকেয়া)/ui', $lower);
        $isNetQuery = (bool)preg_match('/(olt|mikrotik|pon|los|network|router|signal|queue|অল্ট|মাইক্রোটিক)/ui', $lower);
        $isStockQuery = (bool)preg_match('/(stock|inventory|onu|router|equipment|account|স্টক|রাউটার)/ui', $lower);

        $sections = [];

        if ($isChurnQuery || (!$isRevQuery && !$isNetQuery && !$isStockQuery)) {
            if (!empty($churn)) {
                $lines = array_map(
                    static fn(array $c): string => "• {$c['name']} ({$c['customer_id']}) — Risk {$c['risk_score']}/100 [{$c['risk_level']}]: " . implode('; ', $c['reasons']),
                    array_slice($churn, 0, 5)
                );
                $sections[] = "📉 **High Churn-Risk Customers (" . count($churn) . " flagged):**\n" . implode("\n", $lines);
            } else {
                $sections[] = "📉 **Churn Risk:** No high-risk subscribers flagged right now.";
            }
        }

        if ($isRevQuery || (!$isChurnQuery && !$isNetQuery && !$isStockQuery)) {
            $alertLines = array_map(
                static fn(array $a): string => "• [{$a['severity']}] {$a['title']} — {$a['detail']}",
                $rev['alerts']
            );
            $sections[] = "💰 **Revenue & Leakage Early Warning (30d: BDT " . number_format((float)$rev['current_30d_bdt'], 0) . ", Δ {$rev['delta_pct']}%):**\n" . implode("\n", $alertLines);
        }

        if ($isNetQuery || (!$isChurnQuery && !$isRevQuery && !$isStockQuery)) {
            $sections[] = "🌐 **OLT & MikroTik Status:** OLTs: {$ops['olt_count']} | LOS/Offline PON Links: {$ops['olt_los_links']} | MikroTik Queue Pending: {$ops['mikrotik_pending']}, Failed: {$ops['mikrotik_failed']}";
        }

        if ($isStockQuery || (!$isChurnQuery && !$isRevQuery && !$isNetQuery)) {
            $sections[] = "📦 **Stock & Support:** In-Stock ONU/Routers: {$ops['stock_in_stock']} | Assigned: {$ops['stock_assigned']} | Damaged: {$ops['stock_damaged']} | Open Tickets: {$ops['open_tickets']}";
        }

        return [
            'reply' => implode("\n\n", $sections),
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

    private function fetchCountMap(string $sql, ?string $extraCol = null): array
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
            return [];
        }
        return $map;
    }

    private function scalarInt(string $sql): int
    {
        try {
            return (int)($this->pdo->query($sql)->fetchColumn() ?: 0);
        } catch (Throwable $e) {
            return 0;
        }
    }

    private function scalarFloat(string $sql): float
    {
        try {
            return (float)($this->pdo->query($sql)->fetchColumn() ?: 0.0);
        } catch (Throwable $e) {
            return 0.0;
        }
    }
}
