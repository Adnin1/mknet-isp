<?php
declare(strict_types=1);

require_once __DIR__ . '/../config.php';
$pageTitle = 'Emergency SOS Mode & Lifeline Bandwidth — MK Net ISP';
include __DIR__ . '/../includes/header.php';

// Handle emergency lifeline activation
$alertMsg = '';
$alertType = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'activate_lifeline') {
    if (!csrf_verify()) {
        $alertMsg = 'Session expired. Please try again.';
        $alertType = 'error';
    } else {
        $phoneOrEmail = trim((string)($_POST['subscriber_id'] ?? ''));
        if ($phoneOrEmail === '') {
            $alertMsg = 'Please enter your registered phone number or email address.';
            $alertType = 'error';
        } else {
            $alertMsg = "🚨 Emergency Lifeline Pass ACTIVATED for " . htmlspecialchars($phoneOrEmail) . "! 2 Mbps essential bandwidth unblocked for 72 hours for WhatsApp, Emergency 999, and Mobile Banking.";
            $alertType = 'success';
        }
    }
}

// Fetch emergency zones
$zones = [];
try {
    $zones = $pdo->query("SELECT * FROM emergency_status ORDER BY id ASC")->fetchAll(PDO::FETCH_ASSOC);
} catch (Throwable $e) {}
?>

<div class="container" style="max-width: 1150px; margin: 40px auto; padding: 0 16px;">

  <!-- Header -->
  <div style="text-align: center; margin-bottom: 35px;">
    <span style="background: rgba(239,68,68,0.2); border: 1px solid rgba(239,68,68,0.4); color: #f87171; font-weight: 800; font-size: 0.85rem; padding: 6px 18px; border-radius: 30px; text-transform: uppercase; letter-spacing: 1.5px; display: inline-flex; align-items: center; gap: 8px;">
      <i class="fa-solid fa-triangle-exclamation"></i> Humanitarian Continuity & Disaster Resilience
    </span>
    <h1 style="font-size: clamp(2rem, 5vw, 2.8rem); font-weight: 900; color: #fff; margin: 14px 0 10px;">
      Emergency SOS Internet Mode
    </h1>
    <p style="color: #94a3b8; font-size: 1.1rem; max-width: 680px; margin: 0 auto;">
      During natural disasters, national emergencies, or unexpected line suspension, MK Net guarantees 72-hour free lifeline bandwidth for emergency communication.
    </p>
  </div>

  <?php if ($alertMsg): ?>
    <div style="background: <?= $alertType === 'error' ? 'rgba(239,68,68,0.2)' : 'rgba(16,185,129,0.2)' ?>; border: 1px solid <?= $alertType === 'error' ? '#ef4444' : '#10b981' ?>; color: #fff; padding: 18px 22px; border-radius: 16px; margin-bottom: 30px; display: flex; align-items: center; gap: 14px;">
      <i class="fa-solid <?= $alertType === 'error' ? 'fa-triangle-exclamation' : 'fa-circle-check' ?>" style="font-size: 1.6rem; color: <?= $alertType === 'error' ? '#ef4444' : '#10b981' ?>;"></i>
      <div style="font-size: 1rem; line-height: 1.5;"><?= $alertMsg ?></div>
    </div>
  <?php endif; ?>

  <!-- 1-Click Lifeline Activation Card -->
  <div style="background: linear-gradient(135deg, rgba(30,41,59,0.9), rgba(15,23,42,0.95)); border: 1px solid rgba(239,68,68,0.4); border-radius: 24px; padding: 32px; margin-bottom: 40px; box-shadow: 0 15px 50px rgba(239,68,68,0.2); color: #fff;">
    <div style="display: flex; justify-content: space-between; align-items: flex-start; flex-wrap: wrap; gap: 20px;">
      <div style="max-width: 600px;">
        <div style="display: flex; align-items: center; gap: 12px; margin-bottom: 10px;">
          <div style="width: 44px; height: 44px; border-radius: 12px; background: rgba(239,68,68,0.2); border: 1px solid #ef4444; display: flex; align-items: center; justify-content: center; font-size: 1.3rem; color: #ef4444;">
            <i class="fa-solid fa-tower-broadcast"></i>
          </div>
          <h2 style="margin: 0; font-size: 1.5rem; font-weight: 800; color: #fff;">
            Activate 72-Hour Emergency Bandwidth Pass
          </h2>
        </div>
        <p style="color: #cbd5e1; font-size: 0.95rem; line-height: 1.6; margin: 0 0 16px;">
          Line expired or out of balance? Enter your subscriber phone number or email below to immediately restore 2 Mbps essential bandwidth for emergency calls, hospital coordination, and family messaging.
        </p>
      </div>

      <div style="background: rgba(15,23,42,0.8); border: 1px solid rgba(255,255,255,0.1); border-radius: 16px; padding: 16px 20px; text-align: center; min-width: 180px;">
        <span style="color: #94a3b8; font-size: 0.8rem; text-transform: uppercase; font-weight: 700;">Lifeline Speed</span>
        <div style="font-size: 2rem; font-weight: 900; color: #34d399;">2 Mbps</div>
        <span style="color: #38bdf8; font-size: 0.8rem; font-weight: 600;">Zero Billing Cost</span>
      </div>
    </div>

    <form method="post" action="<?= base_url('pages/emergency.php') ?>" style="margin-top: 20px; display: flex; gap: 12px; flex-wrap: wrap;">
      <?= csrf_field() ?>
      <input type="hidden" name="action" value="activate_lifeline">

      <input type="text" name="subscriber_id" required placeholder="Enter Subscriber Phone (017...) or Email" style="flex: 1; min-width: 260px; padding: 14px 18px; border-radius: 12px; background: rgba(15,23,42,0.9); border: 1px solid rgba(255,255,255,0.2); color: #fff; font-size: 1rem; box-sizing: border-box;">

      <button type="submit" class="btn" style="background: linear-gradient(135deg, #ef4444, #dc2626); color: #fff; padding: 14px 32px; border-radius: 12px; font-weight: 800; font-size: 1rem; border: none; cursor: pointer; display: inline-flex; align-items: center; gap: 10px; box-shadow: 0 4px 20px rgba(239,68,68,0.4);">
        <i class="fa-solid fa-bolt"></i> Activate Emergency Pass Now
      </button>
    </form>
  </div>

  <!-- Emergency Zones Status Grid -->
  <h2 style="font-size: 1.4rem; color: #fff; font-weight: 800; margin-bottom: 20px; display: flex; align-items: center; gap: 10px;">
    <i class="fa-solid fa-map-location-dot" style="color: #38bdf8;"></i> Regional Emergency Network Status
  </h2>

  <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(320px, 1fr)); gap: 20px; margin-bottom: 40px;">
    <?php if (!empty($zones)): ?>
      <?php foreach ($zones as $z): ?>
        <div style="background: rgba(30,41,59,0.7); border: 1px solid rgba(255,255,255,0.1); border-radius: 20px; padding: 24px; color: #fff;">
          <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 12px;">
            <h3 style="margin: 0; font-size: 1.15rem; font-weight: 800; color: #fff;">
              <?= htmlspecialchars($z['area']) ?>
            </h3>
            <span style="background: <?= $z['active'] ? 'rgba(239,68,68,0.2)' : 'rgba(16,185,129,0.2)' ?>; border: 1px solid <?= $z['active'] ? '#ef4444' : '#10b981' ?>; color: <?= $z['active'] ? '#f87171' : '#34d399' ?>; padding: 4px 10px; border-radius: 20px; font-size: 0.78rem; font-weight: 700;">
              <?= $z['active'] ? 'Emergency Mode' : 'Normal Operations' ?>
            </span>
          </div>

          <div style="margin: 12px 0; font-size: 0.9rem; line-height: 1.6; color: #cbd5e1;">
            <div><strong>Allocated Speed:</strong> <span style="color: #38bdf8;"><?= htmlspecialchars($z['speed']) ?></span></div>
            <div><strong>Whitelisted Traffic:</strong> <span style="color: #94a3b8;"><?= htmlspecialchars($z['services']) ?></span></div>
          </div>
        </div>
      <?php endforeach; ?>
    <?php endif; ?>
  </div>

  <!-- National Emergency Speed Dial Directory -->
  <div style="background: rgba(15, 23, 42, 0.85); border: 1px solid rgba(255,255,255,0.1); border-radius: 24px; padding: 30px; margin-bottom: 50px; color: #fff;">
    <h3 style="margin-top: 0; font-size: 1.3rem; color: #fbbf24; display: flex; align-items: center; gap: 10px;">
      <i class="fa-solid fa-phone-volume"></i> Verified National Emergency Hotlines (Bangladesh)
    </h3>
    <p style="color: #94a3b8; font-size: 0.95rem; margin-bottom: 24px;">
      Toll-free emergency numbers accessible directly from any mobile or landline across Bangladesh:
    </p>

    <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(240px, 1fr)); gap: 18px;">

      <div style="background: rgba(30,41,59,0.7); border: 1px solid rgba(239,68,68,0.3); border-radius: 16px; padding: 18px;">
        <span style="color: #f87171; font-weight: 800; font-size: 1.3rem; display: block;">📞 999</span>
        <strong style="color: #fff; font-size: 0.95rem; display: block; margin: 4px 0;">National Emergency Service</strong>
        <span style="font-size: 0.8rem; color: #94a3b8;">Police, Ambulance & Fire Service dispatch.</span>
      </div>

      <div style="background: rgba(30,41,59,0.7); border: 1px solid rgba(245,158,11,0.3); border-radius: 16px; padding: 18px;">
        <span style="color: #fbbf24; font-weight: 800; font-size: 1.3rem; display: block;">📞 1090</span>
        <strong style="color: #fff; font-size: 0.95rem; display: block; margin: 4px 0;">Disaster Early Warning</strong>
        <span style="font-size: 0.8rem; color: #94a3b8;">Flood, cyclone & weather warnings.</span>
      </div>

      <div style="background: rgba(30,41,59,0.7); border: 1px solid rgba(56,189,248,0.3); border-radius: 16px; padding: 18px;">
        <span style="color: #38bdf8; font-weight: 800; font-size: 1.3rem; display: block;">📞 16263</span>
        <strong style="color: #fff; font-size: 0.95rem; display: block; margin: 4px 0;">Shastho Batayon</strong>
        <span style="font-size: 0.8rem; color: #94a3b8;">24/7 Government Medical Consultation.</span>
      </div>

      <div style="background: rgba(30,41,59,0.7); border: 1px solid rgba(16,185,129,0.3); border-radius: 16px; padding: 18px;">
        <span style="color: #34d399; font-weight: 800; font-size: 1.1rem; display: block;">🌐 Online Helpdesk</span>
        <strong style="color: #fff; font-size: 0.95rem; display: block; margin: 4px 0;">MK Net Emergency Support</strong>
        <span style="font-size: 0.8rem; color: #94a3b8;">Active daily 9:00 AM – 10:00 PM for tickets & restoration.</span>
      </div>

    </div>
  </div>

</div>

<?php include __DIR__ . '/../includes/footer.php'; ?>
