<?php
declare(strict_types=1);

require_once __DIR__ . '/../config.php';
$pageTitle = 'Terms & Conditions — MK Net ISP';
$metaDescription = 'Review MK Net ISP terms of service, acceptable internet use policy, bandwidth subscription conditions, and customer billing policies.';
$canonicalUrl = function_exists('absolute_url') ? absolute_url('pages/terms.php') : 'https://mknet.lovestoblog.com/pages/terms.php';
include __DIR__ . '/../includes/header.php';
?>
<div class="card" style="max-width:760px;margin:24px auto;padding:32px 28px;border-radius:16px;background:rgba(30,41,59,0.7);border:1px solid rgba(255,255,255,0.08);">
  <h1 style="color:#fff;font-weight:800;margin-bottom:8px;"><i class="fa-solid fa-file-contract" style="color:#6366f1;margin-right:10px;"></i>Terms & Conditions</h1>
  <p class="small-note" style="color:#94a3b8;margin-bottom:24px;">Last updated: <?= date('F d, Y') ?> | Governing all MK Net subscriptions and services</p>

  <h3 style="color:#f8fafc;font-weight:700;">1. Service Agreement</h3>
  <p style="color:#cbd5e1;line-height:1.7;">By subscribing to an MK Net internet broadband package, you agree to pay the listed subscription fee on a recurring basis according to your chosen billing cycle. Advertised bandwidth speeds reflect maximum available throughput under standard network conditions in accordance with BTRC quality of service guidelines.</p>

  <h3 style="color:#f8fafc;font-weight:700;">2. Billing & Payments</h3>
  <p style="color:#cbd5e1;line-height:1.7;">Invoices are generated at the beginning of each billing cycle. Payments are due within the payment window specified on the invoice. Unpaid balances past the grace period may result in temporary service interruption until settled.</p>

  <h3 style="color:#f8fafc;font-weight:700;">3. Cancellation & Connection Pausing</h3>
  <p style="color:#cbd5e1;line-height:1.7;">Subscribers may request connection pausing through the customer self-care portal or customer support. Paused connections are not billed for the inactive period. Subscriptions can be discontinued upon settling any outstanding balances.</p>

  <h3 style="color:#f8fafc;font-weight:700;">4. Refunds & Adjustments</h3>
  <p style="color:#cbd5e1;line-height:1.7;">Billing disputes and requests for adjustment due to prolonged verified service outages are reviewed on a case-by-case basis through our support ticketing system.</p>

  <h3 style="color:#f8fafc;font-weight:700;">5. Fair Use & Network Integrity</h3>
  <p style="color:#cbd5e1;line-height:1.7;">Subscribers agree to use services lawfully without engaging in spamming, unauthorized network intrusion, or activities that compromise network availability for other subscribers.</p>

  <h3 style="color:#f8fafc;font-weight:700;">6. Amendments</h3>
  <p style="color:#cbd5e1;line-height:1.7;">MK Net reserves the right to adjust service policies to conform with updated regulatory standards or network upgrades. Material policy changes will be announced on the website and self-care portal.</p>

  <div style="margin-top:28px;padding-top:20px;border-top:1px solid rgba(255,255,255,0.1);display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:12px;">
    <p style="margin:0;color:#94a3b8;">Have questions regarding these terms?</p>
    <a href="<?= base_url('pages/contact.php') ?>" class="btn" style="background:#4f46e5;color:#fff;padding:8px 16px;border-radius:8px;text-decoration:none;font-weight:600;">Contact Support →</a>
  </div>
</div>
<?php include __DIR__ . '/../includes/footer.php'; ?>
