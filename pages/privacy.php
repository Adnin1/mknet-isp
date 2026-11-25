<?php
declare(strict_types=1);

require_once __DIR__ . '/../config.php';
$pageTitle = 'Privacy Policy — MK Net ISP';
$metaDescription = 'Read the MK Net ISP Privacy Policy regarding subscriber data protection, network telemetry, billing confidentiality, and customer privacy standards.';
$canonicalUrl = function_exists('absolute_url') ? absolute_url('pages/privacy.php') : 'https://mknet.lovestoblog.com/pages/privacy.php';
include __DIR__ . '/../includes/header.php';
?>
<div style="padding-top: 24px; padding-bottom: 48px;">
  <div class="card" style="max-width: 860px; margin: 0 auto; padding: 36px 32px; border-radius: 16px; background: rgba(30, 41, 59, 0.7); backdrop-filter: blur(16px); border: 1px solid rgba(255, 255, 255, 0.08);">

    <div style="border-bottom: 1px solid rgba(255, 255, 255, 0.1); padding-bottom: 20px; margin-bottom: 28px;">
      <h1 style="font-size: 2rem; font-weight: 800; margin-bottom: 8px; color: #fff;">
        <i class="fa-solid fa-shield-halved" style="color: #6366f1; margin-right: 10px;"></i>Privacy Policy
      </h1>
      <p class="small-note" style="color: #94a3b8; margin: 0; font-size: 0.95rem;">
        Last updated: <?= date('F d, Y') ?> | Effective for all MK Net subscribers and visitors
      </p>
    </div>

    <section style="margin-bottom: 28px;">
      <h2 style="font-size: 1.25rem; font-weight: 700; color: #f8fafc; margin-bottom: 12px;">1. Introduction & Scope</h2>
      <p style="color: #cbd5e1; line-height: 1.7; font-size: 0.98rem;">
        MK Net ISP ("MK Net", "we", "us", or "our") respects your privacy and is dedicated to protecting your personal information. This Privacy Policy details how we collect, process, retain, and safeguard your data when you visit our website, subscribe to our high-speed internet broadband packages, or utilize our customer self-care portal.
      </p>
    </section>

    <section style="margin-bottom: 28px;">
      <h2 style="font-size: 1.25rem; font-weight: 700; color: #f8fafc; margin-bottom: 12px;">2. Information We Collect</h2>
      <p style="color: #cbd5e1; line-height: 1.7; font-size: 0.98rem;">
        We collect only the minimum required information necessary to provision reliable broadband connectivity, generate accurate billing, and provide technical support:
      </p>
      <ul style="color: #cbd5e1; line-height: 1.8; font-size: 0.95rem; padding-left: 24px; margin-top: 10px;">
        <li><strong>Account & Contact Information:</strong> Name, national identification details where required by BTRC guidelines, installation address, primary mobile phone number, and email address.</li>
        <li><strong>Billing & Transaction Records:</strong> Invoices, payment confirmations, transaction IDs, payment methods (e.g., bKash, Nagad, bank transfer), and billing cycles. We do <em>not</em> store full payment card details or mobile wallet PINs on our servers.</li>
        <li><strong>Technical & Network Operational Data:</strong> Assigned IP address, MAC address, bandwidth usage logs, session timestamps, and connection status strictly for network quality assurance and regulatory compliance.</li>
        <li><strong>Customer Support & Inquiries:</strong> Support ticket histories, chat messages with customer care, and connection inquiry requests.</li>
      </ul>
    </section>

    <section style="margin-bottom: 28px;">
      <h2 style="font-size: 1.25rem; font-weight: 700; color: #f8fafc; margin-bottom: 12px;">3. Privacy Masking & Public Data Protection</h2>
      <p style="color: #cbd5e1; line-height: 1.7; font-size: 0.98rem;">
        We actively protect customer privacy across public search and lookup interfaces. On our public Quick Bill Pay and Account Lookup tools, sensitive Personally Identifiable Information (PII)—including phone numbers, email addresses, and detailed home addresses—is masked by default (e.g., <code>017****1234</code>, <code>u***@gmail.com</code>) to prevent unauthorized data enumeration or scraping.
      </p>
    </section>

    <section style="margin-bottom: 28px;">
      <h2 style="font-size: 1.25rem; font-weight: 700; color: #f8fafc; margin-bottom: 12px;">4. How We Use Your Information</h2>
      <p style="color: #cbd5e1; line-height: 1.7; font-size: 0.98rem;">
        Your information is used strictly for legitimate operational purposes:
      </p>
      <ul style="color: #cbd5e1; line-height: 1.8; font-size: 0.95rem; padding-left: 24px; margin-top: 10px;">
        <li>Provisioning, activating, and routing high-speed fiber broadband services.</li>
        <li>Generating accurate monthly invoices, tax documentation, and receipts.</li>
        <li>Sending critical service notifications (e.g., maintenance schedules, billing reminders, security alerts).</li>
        <li>Diagnosing latency, jitter, or optical fiber routing issues.</li>
        <li>Complying with lawful directives from Bangladesh Telecommunication Regulatory Commission (BTRC) and national legal frameworks.</li>
      </ul>
    </section>

    <section style="margin-bottom: 28px;">
      <h2 style="font-size: 1.25rem; font-weight: 700; color: #f8fafc; margin-bottom: 12px;">5. Zero Third-Party Advertising & Data Sales</h2>
      <p style="color: #cbd5e1; line-height: 1.7; font-size: 0.98rem;">
        <strong>MK Net does not sell, rent, monetize, or lease customer personal information to third-party advertisers or data brokers.</strong> Operational data is shared only with authorized service partners (such as mobile financial service providers and SMS gateways) strictly to process billing and deliver service alerts.
      </p>
    </section>

    <section style="margin-bottom: 28px;">
      <h2 style="font-size: 1.25rem; font-weight: 700; color: #f8fafc; margin-bottom: 12px;">6. Security & Data Protection Standards</h2>
      <p style="color: #cbd5e1; line-height: 1.7; font-size: 0.98rem;">
        We enforce defense-in-depth security measures to protect your information against unauthorized access, loss, or misuse:
      </p>
      <ul style="color: #cbd5e1; line-height: 1.8; font-size: 0.95rem; padding-left: 24px; margin-top: 10px;">
        <li><strong>Transport Security:</strong> Web communication is served over HTTPS encryption.</li>
        <li><strong>Password Hashing:</strong> Customer and administrative credentials are secured using modern cryptographic hashing (salted bcrypt). Plaintext passwords are never stored.</li>
        <li><strong>Access Controls:</strong> Role-based access controls and brute-force rate limiters prevent unauthorized portal logins.</li>
        <li><strong>Database Protection:</strong> Production databases are shielded behind access controls with direct public access denied.</li>
      </ul>
    </section>

    <section style="margin-bottom: 28px;">
      <h2 style="font-size: 1.25rem; font-weight: 700; color: #f8fafc; margin-bottom: 12px;">7. Cookies & Progressive Web App (PWA) Storage</h2>
      <p style="color: #cbd5e1; line-height: 1.7; font-size: 0.98rem;">
        We use essential cookies strictly to maintain secure login sessions and protect against Cross-Site Request Forgery (CSRF). Our Progressive Web App (PWA) uses a Service Worker to cache static stylesheets, fonts, and icons locally on your device for fast offline navigation. We do not use third-party tracking or behavioral profiling cookies.
      </p>
    </section>

    <section style="margin-bottom: 28px;">
      <h2 style="font-size: 1.25rem; font-weight: 700; color: #f8fafc; margin-bottom: 12px;">8. Your Rights & Data Retention</h2>
      <p style="color: #cbd5e1; line-height: 1.7; font-size: 0.98rem;">
        You have the right to inspect your account profile, review billing history, update contact details, and request service pausing or account cancellation. Upon contract termination, operational data is archived in accordance with statutory tax and regulatory retention periods and securely purged thereafter.
      </p>
    </section>

    <section style="margin-top: 36px; padding-top: 24px; border-top: 1px solid rgba(255, 255, 255, 0.1); display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 16px;">
      <div>
        <p style="margin: 0; color: #94a3b8; font-size: 0.9rem;">Questions about your data or privacy rights?</p>
        <p style="margin: 4px 0 0; color: #cbd5e1; font-weight: 600;">MK Net Customer Support & Compliance</p>
      </div>
      <div style="display: flex; gap: 12px;">
        <a href="<?= base_url('pages/contact.php') ?>" class="btn" style="background: #4f46e5; color: #fff; padding: 10px 20px; border-radius: 8px; text-decoration: none; font-weight: 600; display: inline-flex; align-items: center; gap: 8px;">
          <i class="fa-solid fa-headset"></i> Contact Support
        </a>
        <a href="<?= base_url('pages/terms.php') ?>" class="btn" style="background: rgba(255, 255, 255, 0.08); color: #fff; padding: 10px 20px; border-radius: 8px; text-decoration: none; font-weight: 600;">
          Terms of Service
        </a>
      </div>
    </section>

  </div>
</div>
<?php include __DIR__ . '/../includes/footer.php'; ?>
