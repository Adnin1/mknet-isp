<?php
declare(strict_types=1);

require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../includes/lib/AdminAuth.php';
require_once __DIR__ . '/../includes/lib/AdminAiOperationsService.php';

$currentAdmin = AdminAuth::requireAdmin($pdo);
$opsAi = new \MkNet\AiAssistant\AdminAiOperationsService($pdo);

$answerData = null;
$questionText = '';
$errorMsg = '';

// Handle POST question (supports both standard form submit & JSON AJAX)
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $isJson = stripos((string)($_SERVER['HTTP_ACCEPT'] ?? ''), 'application/json') !== false
        || isset($_POST['ajax']);

    if (!csrf_verify()) {
        if ($isJson) {
            header('Content-Type: application/json; charset=UTF-8');
            http_response_code(403);
            echo json_encode(['ok' => false, 'error' => 'Invalid CSRF token']);
            exit;
        }
        $errorMsg = 'Security token expired. Please refresh and try again.';
    } else {
        $questionText = trim((string)($_POST['question'] ?? ''));
        if ($questionText === '') {
            $questionText = 'Give me a full churn risk and revenue drop briefing';
        }
        $answerData = $opsAi->askAdmin($questionText);
        if ($isJson) {
            header('Content-Type: application/json; charset=UTF-8');
            echo json_encode(['ok' => true, 'data' => $answerData], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
            exit;
        }
    }
}

$churnReport = $opsAi->getChurnRiskReport(25);
$churnList = $churnReport['items'];
$revenueAlerts = $opsAi->getRevenueDropAlerts();
$opsSnapshot = $opsAi->getOperationsSnapshot();
$allQueryErrors = array_values(array_unique(array_merge(
    $churnReport['errors'] ?? [],
    $revenueAlerts['errors'] ?? [],
    $opsSnapshot['errors'] ?? []
)));

include __DIR__ . '/header.php';
?>
<div class="main">
  <div style="display:flex;flex-wrap:wrap;justify-content:space-between;align-items:center;gap:12px;margin-bottom:20px;">
    <div>
      <h2 style="margin:0;">🤖 AI Operations & Predictive Copilot</h2>
      <p style="margin:4px 0 0;color:#94a3b8;font-size:0.9rem;">
        Live Churn Prediction, Revenue Drop Early Warning, and Bilingual (EN/Banglish) Admin Assistant
      </p>
    </div>
    <div style="display:flex;gap:8px;flex-wrap:wrap;">
      <a href="manage_ai_control.php" class="btn small" style="background:rgba(236,72,153,0.16);color:#f472b6;border:1px solid rgba(236,72,153,0.35);">Public Bot Settings</a>
      <a href="network_monitor.php" class="btn small" style="background:rgba(56,189,248,0.16);color:#38bdf8;border:1px solid rgba(56,189,248,0.35);">OLT & MikroTik Monitor</a>
      <a href="stock_accounts.php" class="btn small" style="background:rgba(52,211,153,0.16);color:#34d399;border:1px solid rgba(52,211,153,0.35);">Stock & Accounts</a>
    </div>
  </div>

  <?php if ($errorMsg !== ''): ?>
    <div class="card" style="border-color:rgba(239,68,68,0.5);background:rgba(239,68,68,0.12);color:#fca5a5;margin-bottom:16px;">
      <?= h($errorMsg) ?>
    </div>
  <?php endif; ?>

  <?php if (!empty($allQueryErrors)): ?>
    <div class="card" style="border-color:rgba(245,158,11,0.55);background:rgba(245,158,11,0.12);color:#fde68a;margin-bottom:16px;">
      <strong>Diagnostic Notice (Partial Query Failure):</strong> Some telemetry queries failed (<?= h(implode(', ', $allQueryErrors)) ?>). Unavailable metrics are not reported as zero.
    </div>
  <?php endif; ?>

  <!-- Top KPI Grid -->
  <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(210px,1fr));gap:14px;margin-bottom:20px;">
    <div class="card" style="margin:0;">
      <div style="color:#94a3b8;font-size:0.8rem;text-transform:uppercase;">30d Paid Revenue</div>
      <div style="font-size:1.55rem;font-weight:800;color:#34d399;margin:6px 0;">
        <?= $revenueAlerts['current_30d_bdt'] !== null ? ('BDT ' . number_format((float)$revenueAlerts['current_30d_bdt'], 0)) : 'UNAVAILABLE' ?>
      </div>
      <div style="font-size:0.82rem;color:<?= ($revenueAlerts['delta_pct'] !== null && $revenueAlerts['delta_pct'] < 0) ? '#f87171' : '#94a3b8' ?>;">
        vs prior 30d: <?= $revenueAlerts['delta_pct'] !== null ? (($revenueAlerts['delta_pct'] >= 0 ? '+' : '') . h((string)$revenueAlerts['delta_pct']) . '%') : 'No prior baseline' ?>
      </div>
    </div>
    <div class="card" style="margin:0;">
      <div style="color:#94a3b8;font-size:0.8rem;text-transform:uppercase;">Unpaid Leakage</div>
      <div style="font-size:1.55rem;font-weight:800;color:#fbbf24;margin:6px 0;">
        <?= $revenueAlerts['unpaid_total_bdt'] !== null ? ('BDT ' . number_format((float)$revenueAlerts['unpaid_total_bdt'], 0)) : 'UNAVAILABLE' ?>
      </div>
      <div style="font-size:0.82rem;color:#94a3b8;"><?= $revenueAlerts['unpaid_count'] !== null ? ((int)$revenueAlerts['unpaid_count'] . ' unpaid/overdue invoices') : 'Query failed' ?></div>
    </div>
    <div class="card" style="margin:0;">
      <div style="color:#94a3b8;font-size:0.8rem;text-transform:uppercase;">7-Day Renewal Risk</div>
      <div style="font-size:1.55rem;font-weight:800;color:#f472b6;margin:6px 0;"><?= $revenueAlerts['expiring_7d_count'] !== null ? ((int)$revenueAlerts['expiring_7d_count'] . ' Users') : 'UNAVAILABLE' ?></div>
      <div style="font-size:0.82rem;color:#94a3b8;">Est. <?= $revenueAlerts['expiring_7d_bdt'] !== null ? ('BDT ' . number_format((float)$revenueAlerts['expiring_7d_bdt'], 0)) : 'N/A' ?> at risk</div>
    </div>
    <div class="card" style="margin:0;">
      <div style="color:#94a3b8;font-size:0.8rem;text-transform:uppercase;">Rule-Based Churn Flagged</div>
      <div style="font-size:1.55rem;font-weight:800;color:#f87171;margin:6px 0;"><?= count($churnList) ?> / <?= (int)$churnReport['total_evaluated'] ?></div>
      <div style="font-size:0.82rem;color:#94a3b8;">Open Tickets: <?= $opsSnapshot['open_tickets'] ?? 'N/A' ?> | Usage Collector: <?= $churnReport['usage_collector_active'] ? 'Active' : 'Not Connected' ?></div>
    </div>
  </div>

  <!-- Interactive AI Copilot -->
  <div class="card" style="margin-bottom:20px;">
    <h3 style="margin-top:0;">💬 Ask Admin AI Copilot (English / Banglish)</h3>
    <form method="post" style="display:flex;flex-wrap:wrap;gap:10px;align-items:center;">
      <?= csrf_field() ?>
      <input type="text" name="question" value="<?= h($questionText) ?>" placeholder="e.g. kon customer chole jaoar possibility ache? / revenue kothay komche? / olt mikrotik status" style="flex:1;min-width:240px;">
      <button type="submit">Ask AI Copilot</button>
    </form>
    <div style="display:flex;flex-wrap:wrap;gap:8px;margin-top:10px;">
      <?php
        $quickPrompts = [
            'kon customer chole jaoar possibility ache?',
            'revenue kothay komche & unpaid leakage?',
            'olt mikrotik & stock status ki?'
        ];
        foreach ($quickPrompts as $qp):
      ?>
      <form method="post" style="display:inline;">
        <?= csrf_field() ?>
        <input type="hidden" name="question" value="<?= h($qp) ?>">
        <button type="submit" class="btn small" style="background:rgba(148,163,184,0.14);color:#e2e8f0;border:1px solid rgba(148,163,184,0.28);"><?= h($qp) ?></button>
      </form>
      <?php endforeach; ?>
    </div>

    <?php if ($answerData !== null): ?>
      <div style="margin-top:16px;padding:14px 16px;border-radius:10px;background:rgba(15,23,42,0.85);border:1px solid rgba(56,189,248,0.35);white-space:pre-wrap;line-height:1.55;color:#e2e8f0;">
        <div style="font-size:0.75rem;color:#38bdf8;font-weight:700;margin-bottom:6px;text-transform:uppercase;">
          AI Copilot Response (Engine: <?= h((string)$answerData['provider']) ?>)
        </div>
        <?= h((string)$answerData['reply']) ?>
      </div>
    <?php endif; ?>
  </div>

  <!-- Revenue Drop Early Warning Alerts -->
  <div class="card" style="margin-bottom:20px;">
    <h3 style="margin-top:0;">📉 Early Warning: Revenue Drop & Leakage</h3>
    <div style="display:grid;gap:10px;">
      <?php foreach ($revenueAlerts['alerts'] as $al): ?>
        <?php
          $sev = (string)$al['severity'];
          $bg = $sev === 'critical' ? 'rgba(239,68,68,0.14)' : ($sev === 'high' ? 'rgba(245,158,11,0.14)' : 'rgba(56,189,248,0.10)');
          $bd = $sev === 'critical' ? 'rgba(239,68,68,0.4)' : ($sev === 'high' ? 'rgba(245,158,11,0.4)' : 'rgba(56,189,248,0.3)');
        ?>
        <div style="padding:12px 14px;border-radius:10px;background:<?= $bg ?>;border:1px solid <?= $bd ?>;">
          <strong style="text-transform:uppercase;font-size:0.75rem;letter-spacing:0.5px;">[<?= h($sev) ?>]</strong>
          <strong> <?= h((string)$al['title']) ?></strong>
          <div style="color:#cbd5e1;font-size:0.88rem;margin-top:3px;"><?= h((string)$al['detail']) ?></div>
        </div>
      <?php endforeach; ?>
    </div>

    <?php if (!empty($revenueAlerts['package_leakage'])): ?>
      <h4 style="margin:18px 0 8px;">Unpaid Leakage by Package</h4>
      <div style="overflow-x:auto;">
        <table>
          <tr><th>Package</th><th>Unpaid Invoices</th><th>Amount (BDT)</th></tr>
          <?php foreach ($revenueAlerts['package_leakage'] as $pl): ?>
            <tr>
              <td><?= h((string)$pl['package_name']) ?></td>
              <td><?= (int)$pl['unpaid_invoices'] ?></td>
              <td>BDT <?= number_format((float)$pl['unpaid_bdt'], 0) ?></td>
            </tr>
          <?php endforeach; ?>
        </table>
      </div>
    <?php endif; ?>
  </div>

  <!-- Predictive Churn Risk Table -->
  <div class="card">
    <h3 style="margin-top:0;">🚨 Customers at Risk of Leaving (Churn Prediction)</h3>
    <div style="overflow-x:auto;">
      <table>
        <tr>
          <th>Subscriber</th>
          <th>Plan</th>
          <th>Risk Score</th>
          <th>Reasons</th>
          <th>Recommended Action</th>
          <th>Control</th>
        </tr>
        <?php if (empty($churnList)): ?>
          <tr><td colspan="6" style="color:#94a3b8;">No high churn-risk subscribers detected right now.</td></tr>
        <?php else: ?>
          <?php foreach ($churnList as $c): ?>
            <tr>
              <td>
                <strong><?= h((string)$c['name']) ?></strong><br>
                <span style="font-size:0.8rem;color:#38bdf8;"><?= h((string)$c['customer_id']) ?></span>
                <?php if ($c['phone'] !== ''): ?><br><span style="font-size:0.78rem;color:#94a3b8;"><?= h((string)$c['phone']) ?></span><?php endif; ?>
              </td>
              <td><?= h((string)$c['package_name']) ?></td>
              <td>
                <span class="badge <?= $c['risk_level'] === 'critical' ? 'badge-low' : 'badge-high' ?>">
                  <?= (int)$c['risk_score'] ?>/100 (<?= h(strtoupper((string)$c['risk_level'])) ?>)
                </span>
              </td>
              <td style="font-size:0.84rem;"><?= h(implode(' · ', $c['reasons'])) ?></td>
              <td style="font-size:0.84rem;color:#cbd5e1;"><?= h((string)$c['recommended_action']) ?></td>
              <td>
                <a href="customer_control.php?id=<?= (int)$c['user_id'] ?>" class="btn small">360° Control & Solve</a>
              </td>
            </tr>
          <?php endforeach; ?>
        <?php endif; ?>
      </table>
    </div>
  </div>
</div>
<?php include __DIR__ . '/footer.php'; ?>
