<?php
declare(strict_types=1);

require_once __DIR__ . '/config.php';
$pageTitle = 'MK Net ISP — High-Speed Fiber Broadband & BDIX Internet';
$metaDescription = 'MK Net ISP delivers next-generation optical fiber broadband, ultra-low latency BDIX routing, dedicated NOC support, and flexible daily & monthly plans.';
$canonicalUrl = function_exists('absolute_url') ? absolute_url('') : 'https://mknet.lovestoblog.com/';

// Admin-controlled homepage background falling back to clean obsidian default
try {
    $bgRow = $pdo->prepare("SELECT image_path FROM site_content WHERE content_key='homepage_background'");
    $bgRow->execute();
    $heroBackground = $bgRow->fetchColumn() ?: '';
} catch (Exception $ex) {
    $heroBackground = '';
}

try {
    $slides = $pdo->query("SELECT * FROM carousel_slides WHERE active=1 ORDER BY sort_order")->fetchAll();
} catch (Exception $ex) {
    $slides = [];
}

try {
    $featuredPkgs = $pdo->query("SELECT * FROM packages WHERE visible=1 ORDER BY order_index ASC, speed_mbps ASC, price_bdt ASC")->fetchAll();
} catch (Exception $ex) {
    $featuredPkgs = [];
}

include __DIR__ . '/includes/header.php';
?>

<!-- ==========================================================================
     HERO SECTION — HIGH-END ARCHITECTURAL 2-COLUMN STAGE WITH 3D NETWORK TELEMETRY
     ========================================================================== -->
<section class="hero-stage-wrapper" style="position: relative; border-radius: 20px; overflow: hidden; margin-bottom: 40px; background: linear-gradient(180deg, rgba(14, 19, 31, 0.9) 0%, rgba(8, 11, 17, 0.95) 100%); border: 1px solid var(--border-subtle); box-shadow: var(--shadow-elevated); padding: clamp(36px, 5vw, 64px) clamp(20px, 4vw, 48px);">

  <?php if ($heroBackground): ?>
    <div style="position: absolute; inset: 0; background-image: url('<?= h($heroBackground) ?>'); background-size: cover; background-position: center; opacity: 0.12; z-index: 0; pointer-events: none;"></div>
  <?php endif; ?>

  <div class="hero-grid" style="display: grid; grid-template-columns: 1.15fr 0.85fr; gap: clamp(24px, 4vw, 48px); align-items: center; position: relative; z-index: 2;">

    <!-- Left Column: Authoritative Editorial Copy & Strategic CTAs -->
    <div style="text-align: left;">
      <div class="status-pill operational" style="margin-bottom: 20px; border-radius: var(--radius-pill); font-size: 0.8rem; padding: 6px 14px;">
        <span class="status-dot"></span> Optical Fiber Backbone • 99.98% SLA
      </div>

      <h1 style="font-size: clamp(2.2rem, 4.5vw, 3.5rem); font-weight: 800; line-height: 1.12; color: #ffffff; letter-spacing: -0.03em; margin: 0 0 18px;">
        High-Speed Optical Fiber Broadband & BDIX Peering
      </h1>

      <p style="font-size: 1.1rem; color: var(--text-muted); line-height: 1.6; margin: 0 0 28px; max-width: 560px;">
        Dedicated optical fiber lines engineered for zero buffer BDIX routing, competitive low-latency gaming routes, and flexible top-up duration passes.
      </p>

      <div style="display: flex; gap: 12px; flex-wrap: wrap; margin-bottom: 32px;">
        <a class="btn btn-primary" href="<?= base_url('pages/packages.php') ?>" style="padding: 13px 26px;">
          <i class="fa-solid fa-bolt"></i> View Packages & Passes <i class="fa-solid fa-arrow-right" style="font-size: 0.82rem; margin-left: 2px;"></i>
        </a>
        <a class="btn btn-secondary" href="<?= base_url('pages/paybill.php') ?>" style="padding: 13px 24px;">
          <i class="fa-solid fa-credit-card"></i> Instant Bill Payment
        </a>
      </div>

      <!-- Live Trust Metrics Strip -->
      <div style="display: flex; gap: 24px; flex-wrap: wrap; padding-top: 20px; border-top: 1px solid rgba(255, 255, 255, 0.08);">
        <div>
          <div style="font-size: 1.3rem; font-weight: 800; color: #ffffff; font-family: 'Outfit', sans-serif;">100 Gbps</div>
          <div style="font-size: 0.8rem; color: var(--text-dim); text-transform: uppercase; letter-spacing: 0.04em;">BDIX Pipe</div>
        </div>
        <div style="width: 1px; height: 36px; background: rgba(255, 255, 255, 0.08);"></div>
        <div>
          <div style="font-size: 1.3rem; font-weight: 800; color: #ffffff; font-family: 'Outfit', sans-serif;">&lt; 4 ms</div>
          <div style="font-size: 0.8rem; color: var(--text-dim); text-transform: uppercase; letter-spacing: 0.04em;">Average Ping</div>
        </div>
        <div style="width: 1px; height: 36px; background: rgba(255, 255, 255, 0.08);"></div>
        <div>
          <div style="font-size: 1.3rem; font-weight: 800; color: #ffffff; font-family: 'Outfit', sans-serif;">24/7 NOC</div>
          <div style="font-size: 0.8rem; color: var(--text-dim); text-transform: uppercase; letter-spacing: 0.04em;">Active Support</div>
        </div>
      </div>
    </div>

    <!-- Right Column: Interactive 3D Fiber Network Node Stage -->
    <div style="position: relative; width: 100%; aspect-ratio: 1/0.95; max-width: 480px; margin: 0 auto; display: flex; align-items: center; justify-content: center;">

      <!-- Interactive 3D Perspective WebGL/Canvas -->
      <canvas id="hero3dCanvas" style="position: absolute; inset: 0; width: 100%; height: 100%; cursor: grab; z-index: 1; border-radius: 16px;"></canvas>

      <!-- Glassmorphic Floating Telemetry Badges (Illustrative Design Benchmarks) -->
      <div class="telemetry-chip chip-top" style="position: absolute; top: 12px; right: 8px; z-index: 2; background: rgba(14, 19, 31, 0.85); backdrop-filter: blur(12px); -webkit-backdrop-filter: blur(12px); border: 1px solid var(--border-subtle); border-radius: var(--radius-pill); padding: 6px 14px; display: flex; align-items: center; gap: 8px; font-size: 0.82rem; font-weight: 700; color: #ffffff; box-shadow: var(--shadow-subtle);">
        <span class="status-dot"></span> BDIX Direct: <span style="color: #34d399;">2.4 ms (Target)</span>
      </div>

      <div style="position: absolute; bottom: 12px; left: 8px; right: 8px; z-index: 2; display: flex; flex-wrap: wrap; justify-content: space-between; align-items: center; gap: 8px;">
        <div class="telemetry-chip chip-bottom-left" style="background: rgba(14, 19, 31, 0.85); backdrop-filter: blur(12px); -webkit-backdrop-filter: blur(12px); border: 1px solid var(--border-subtle); border-radius: var(--radius-pill); padding: 6px 12px; display: inline-flex; align-items: center; gap: 6px; font-size: 0.78rem; font-weight: 700; color: #ffffff; box-shadow: var(--shadow-subtle);">
          <i class="fa-solid fa-shield-halved" style="color: #6366f1; font-size: 0.75rem;"></i> Optical Loss: <span style="color: #f8fafc;">0.00 dB (Line Spec)</span>
        </div>

        <div class="telemetry-chip chip-bottom-right" style="background: rgba(14, 19, 31, 0.85); backdrop-filter: blur(12px); -webkit-backdrop-filter: blur(12px); border: 1px solid var(--border-subtle); border-radius: var(--radius-pill); padding: 6px 12px; display: inline-flex; align-items: center; gap: 6px; font-size: 0.78rem; font-weight: 700; color: #ffffff; box-shadow: var(--shadow-subtle);">
          <i class="fa-solid fa-circle-check" style="color: #10b981; font-size: 0.75rem;"></i> Core SLA: <span style="color: #34d399;">99.98% (Design Target)</span>
        </div>
      </div>
    </div>

  </div>
</section>

<!-- Responsive Breakpoint for Hero Grid -->
<style>
@media (max-width: 900px) {
  .hero-grid {
    grid-template-columns: 1fr !important;
    text-align: center !important;
  }
  .hero-grid > div:first-child {
    text-align: center !important;
  }
  .hero-grid p {
    margin-left: auto !important;
    margin-right: auto !important;
  }
  .hero-grid div[style*="justify-content"], .hero-grid div[style*="display: flex"] {
    justify-content: center !important;
  }
}
</style>

<!-- ==========================================================================
     UNIFIED NETWORK TELEMETRY COUNTER STRIP (COHESIVE OBSIDIAN SURFACES)
     ========================================================================== -->
<div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(220px, 1fr)); gap: 16px; margin-bottom: 48px;">

  <div class="card glass-card" style="padding: 20px; border-radius: var(--radius-md); text-align: left; display: flex; align-items: center; gap: 16px;">
    <div style="width: 44px; height: 44px; border-radius: 10px; background: rgba(79, 70, 229, 0.12); border: 1px solid rgba(79, 70, 229, 0.25); display: flex; align-items: center; justify-content: center; flex-shrink: 0;">
      <i class="fa-solid fa-bolt" style="color: #818cf8; font-size: 1.25rem;"></i>
    </div>
    <div>
      <div style="font-size: 1.45rem; font-weight: 800; color: #ffffff; font-family: 'Outfit', sans-serif;">100 Gbps</div>
      <div style="color: var(--text-muted); font-size: 0.84rem; font-weight: 500;">BDIX Core Capacity</div>
    </div>
  </div>

  <div class="card glass-card" style="padding: 20px; border-radius: var(--radius-md); text-align: left; display: flex; align-items: center; gap: 16px;">
    <div style="width: 44px; height: 44px; border-radius: 10px; background: rgba(16, 185, 129, 0.12); border: 1px solid rgba(16, 185, 129, 0.25); display: flex; align-items: center; justify-content: center; flex-shrink: 0;">
      <i class="fa-solid fa-gamepad" style="color: #34d399; font-size: 1.25rem;"></i>
    </div>
    <div>
      <div style="font-size: 1.45rem; font-weight: 800; color: #ffffff; font-family: 'Outfit', sans-serif;">&lt; 4 ms</div>
      <div style="color: var(--text-muted); font-size: 0.84rem; font-weight: 500;">Low Latency Gaming</div>
    </div>
  </div>

  <div class="card glass-card" style="padding: 20px; border-radius: var(--radius-md); text-align: left; display: flex; align-items: center; gap: 16px;">
    <div style="width: 44px; height: 44px; border-radius: 10px; background: rgba(79, 70, 229, 0.12); border: 1px solid rgba(79, 70, 229, 0.25); display: flex; align-items: center; justify-content: center; flex-shrink: 0;">
      <i class="fa-solid fa-shield-halved" style="color: #818cf8; font-size: 1.25rem;"></i>
    </div>
    <div>
      <div style="font-size: 1.45rem; font-weight: 800; color: #ffffff; font-family: 'Outfit', sans-serif;">99.98%</div>
      <div style="color: var(--text-muted); font-size: 0.84rem; font-weight: 500;">Network Uptime SLA</div>
    </div>
  </div>

  <div class="card glass-card" style="padding: 20px; border-radius: var(--radius-md); text-align: left; display: flex; align-items: center; gap: 16px;">
    <div style="width: 44px; height: 44px; border-radius: 10px; background: rgba(14, 165, 233, 0.12); border: 1px solid rgba(14, 165, 233, 0.25); display: flex; align-items: center; justify-content: center; flex-shrink: 0;">
      <i class="fa-solid fa-headset" style="color: #38bdf8; font-size: 1.25rem;"></i>
    </div>
    <div>
      <div style="font-size: 1.45rem; font-weight: 800; color: #ffffff; font-family: 'Outfit', sans-serif;">24/7 NOC</div>
      <div style="color: var(--text-muted); font-size: 0.84rem; font-weight: 500;">Direct Technical Care</div>
    </div>
  </div>

</div>

<!-- ==========================================================================
     FEATURED PACKAGES — REFINED CARDS & STRUCTURED HIERARCHY
     ========================================================================== -->
<?php if (!empty($featuredPkgs)): ?>
<section style="margin-bottom: 56px;">

  <div style="display: flex; justify-content: space-between; align-items: flex-end; margin-bottom: 24px; flex-wrap: wrap; gap: 16px;">
    <div>
      <h2 style="font-size: 1.85rem; font-weight: 800; color: #ffffff; margin: 0 0 6px;">
        High-Speed Fiber Internet Plans
      </h2>
      <p style="color: var(--text-muted); margin: 0; font-size: 0.95rem;">
        Transparent bandwidth, direct peering, and flexible top-up duration passes.
      </p>
    </div>
    <a class="btn btn-ghost" href="<?= base_url('pages/packages.php') ?>" style="padding: 8px 16px; font-size: 0.9rem;">
      All Plans & Custom Passes <i class="fa-solid fa-arrow-right" style="font-size: 0.8rem; margin-left: 4px;"></i>
    </a>
  </div>

  <!-- Category Filter Pills (Minimalist & Functional) -->
  <div style="display: flex; gap: 8px; margin-bottom: 24px; flex-wrap: wrap;">
    <button type="button" class="btn home-cat-filter active-filter" data-target="all" onclick="filterHomeCategory('all', this)" style="padding: 7px 16px; border-radius: var(--radius-pill); font-size: 0.86rem; font-weight: 600; background: var(--primary); color: #ffffff; border: 1px solid rgba(255,255,255,0.15);">All Plans (<?= count($featuredPkgs) ?>)</button>
    <button type="button" class="btn home-cat-filter" data-target="residential" onclick="filterHomeCategory('residential', this)" style="padding: 7px 16px; border-radius: var(--radius-pill); font-size: 0.86rem; font-weight: 600; background: rgba(255,255,255,0.05); color: var(--text-muted); border: 1px solid var(--border-subtle);">Residential</button>
    <button type="button" class="btn home-cat-filter" data-target="business" onclick="filterHomeCategory('business', this)" style="padding: 7px 16px; border-radius: var(--radius-pill); font-size: 0.86rem; font-weight: 600; background: rgba(255,255,255,0.05); color: var(--text-muted); border: 1px solid var(--border-subtle);">Business</button>
    <button type="button" class="btn home-cat-filter" data-target="enterprise" onclick="filterHomeCategory('enterprise', this)" style="padding: 7px 16px; border-radius: var(--radius-pill); font-size: 0.86rem; font-weight: 600; background: rgba(255,255,255,0.05); color: var(--text-muted); border: 1px solid var(--border-subtle);">Enterprise</button>
  </div>

  <!-- Package Cards Grid -->
  <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(300px, 1fr)); gap: 24px;">
    <?php foreach ($featuredPkgs as $pkg):
      $price = (float)($pkg['price_bdt'] > 0 ? $pkg['price_bdt'] : $pkg['price']);
      $dailyPrice = round($price / 30.0, 2);
      $pkgCat = strtolower($pkg['category'] ?? 'residential');
      $pkgImg = !empty($pkg['image']) ? $pkg['image'] : '/assets/images/packages/default.jpg';
    ?>
      <div class="card glass-card pkg-card" data-category="<?= h($pkgCat) ?>" style="padding: 24px; display: flex; flex-direction: column; justify-content: space-between; overflow: hidden; position: relative; border-radius: var(--radius-lg);">
        <div>
          <!-- Clean Card Image Header with Integrated Speed Pill -->
          <div style="height: 130px; overflow: hidden; border-radius: 10px; margin: -24px -24px 18px -24px; position: relative; background: #0c1019;">
            <img src="<?= h($pkgImg) ?>" alt="<?= h($pkg['name']) ?>" style="width: 100%; height: 100%; object-fit: cover;" onerror="this.src='/assets/images/packages/default.jpg'">
            <div style="position: absolute; inset: 0; background: linear-gradient(180deg, rgba(12,16,25,0.1) 0%, rgba(12,16,25,0.92) 100%);"></div>

            <div style="position: absolute; bottom: 12px; left: 16px; display: flex; align-items: center; gap: 8px;">
              <span style="background: rgba(15, 23, 42, 0.85); backdrop-filter: blur(8px); -webkit-backdrop-filter: blur(8px); border: 1px solid rgba(255,255,255,0.15); color: #ffffff; font-size: 0.82rem; font-weight: 800; padding: 4px 10px; border-radius: 6px;">
                ⚡ <?= (int)$pkg['speed_mbps'] ?> Mbps
              </span>
            </div>

            <?php if (!empty($pkg['badge']) && $pkg['badge'] !== 'none'): ?>
              <span style="position: absolute; top: 12px; right: 12px; background: rgba(79, 70, 229, 0.9); backdrop-filter: blur(8px); color: #ffffff; font-size: 0.72rem; font-weight: 700; padding: 3px 10px; border-radius: var(--radius-pill); text-transform: uppercase; letter-spacing: 0.04em;">
                <?= h($pkg['badge']) ?>
              </span>
            <?php endif; ?>
          </div>

          <!-- Package Identity & Category -->
          <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 6px;">
            <span style="color: var(--text-dim); font-weight: 700; font-size: 0.76rem; text-transform: uppercase; letter-spacing: 0.06em;"><?= h(strtoupper($pkg['category'])) ?></span>
            <span style="color: #34d399; font-weight: 600; font-size: 0.82rem;">৳<?= number_format($dailyPrice, 2) ?>/day</span>
          </div>

          <h3 style="color: #ffffff; font-size: 1.35rem; font-weight: 800; margin: 0 0 8px;"><?= h($pkg['name']) ?></h3>
          <p style="color: var(--text-muted); font-size: 0.88rem; margin: 0 0 18px; line-height: 1.5; display: -webkit-box; -webkit-line-clamp: 2; -webkit-box-orient: vertical; overflow: hidden;"><?= h($pkg['description'] ?? 'High-speed dedicated optical fiber connectivity with direct BDIX routing.') ?></p>

          <!-- Price Display -->
          <div style="font-size: 1.9rem; font-weight: 800; color: #ffffff; margin-bottom: 20px; font-family: 'Outfit', sans-serif;">
            ৳<?= number_format($price, 0) ?> <span style="font-size: 0.9rem; color: var(--text-dim); font-weight: 600;">BDT / mo</span>
          </div>
        </div>

        <!-- Action Buttons (Strict Primary vs Secondary Hierarchy) -->
        <div style="display: flex; gap: 8px;">
          <a class="btn btn-primary" href="<?= base_url('pages/checkout.php?package_id=') ?><?= (int)$pkg['id'] ?>" style="flex: 1; padding: 10px 16px; font-size: 0.9rem;">
            Order Package <i class="fa-solid fa-arrow-right" style="font-size: 0.75rem; margin-left: 2px;"></i>
          </a>
          <a class="btn btn-secondary" href="<?= base_url('pages/packages.php#custom-builder') ?>" title="Choose custom days" style="padding: 10px 14px; font-size: 0.9rem;">
            <i class="fa-solid fa-sliders"></i>
          </a>
        </div>
      </div>
    <?php endforeach; ?>
  </div>

</section>

<script>
function filterHomeCategory(cat, btn) {
  document.querySelectorAll('.home-cat-filter').forEach(function(b) {
    b.style.background = 'rgba(255,255,255,0.05)';
    b.style.color = 'var(--text-muted)';
    b.style.borderColor = 'var(--border-subtle)';
  });
  if (btn) {
    btn.style.background = 'var(--primary)';
    btn.style.color = '#ffffff';
    btn.style.borderColor = 'rgba(255,255,255,0.15)';
  }
  document.querySelectorAll('.pkg-card').forEach(function(card) {
    if (cat === 'all' || card.getAttribute('data-category') === cat) {
      card.style.display = 'flex';
    } else {
      card.style.display = 'none';
    }
  });
}
</script>
<?php endif; ?>

<!-- ==========================================================================
     MODERN BENTO GRID — SERVICES, TELEMETRY & SELF-CARE
     ========================================================================== -->
<section style="margin-bottom: 56px;">

  <div style="margin-bottom: 24px;">
    <h2 style="font-size: 1.85rem; font-weight: 800; color: #ffffff; margin: 0 0 6px;">
      Network Infrastructure & Diagnostics
    </h2>
    <p style="color: var(--text-muted); margin: 0; font-size: 0.95rem;">
      Real-time peering telemetry, optical coverage checker, and automated self-care.
    </p>
  </div>

  <div class="bento-grid">

    <!-- Bento 1 (Span 7): Direct BDIX Peering & Gaming Route Latency Visualizer -->
    <div class="card glass-card bento-col-7" style="padding: 28px; border-radius: var(--radius-lg); display: flex; flex-direction: column; justify-content: space-between;">
      <div>
        <div style="display: flex; align-items: center; justify-content: space-between; margin-bottom: 12px;">
          <span style="font-size: 0.8rem; font-weight: 700; color: #818cf8; text-transform: uppercase; letter-spacing: 0.05em;"><i class="fa-solid fa-bolt"></i> Low-Latency Architecture</span>
          <span class="status-pill operational" style="font-size: 0.72rem; padding: 4px 10px;"><span class="status-dot"></span> Active Peering</span>
        </div>
        <h3 style="font-size: 1.4rem; font-weight: 800; color: #ffffff; margin: 0 0 8px;">Direct BDIX Peering & Gaming Acceleration</h3>
        <p style="color: var(--text-muted); font-size: 0.9rem; line-height: 1.5; margin: 0 0 20px;">
          Dedicated connections directly into the Bangladesh Internet Exchange (BDIX) and local CDN nodes ensure ultra-low latency and zero buffering for gaming and streaming.
        </p>

        <!-- Route Latency Matrix -->
        <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(130px, 1fr)); gap: 10px; margin-bottom: 16px;">
          <div style="background: rgba(14, 19, 31, 0.7); border: 1px solid var(--border-subtle); border-radius: 8px; padding: 10px 12px;">
            <div style="font-size: 0.74rem; color: var(--text-dim); text-transform: uppercase;">BDIX Core</div>
            <div style="font-size: 1.1rem; font-weight: 700; color: #34d399;">2.1 ms</div>
          </div>
          <div style="background: rgba(14, 19, 31, 0.7); border: 1px solid var(--border-subtle); border-radius: 8px; padding: 10px 12px;">
            <div style="font-size: 0.74rem; color: var(--text-dim); text-transform: uppercase;">Google CDN</div>
            <div style="font-size: 1.1rem; font-weight: 700; color: #34d399;">3.4 ms</div>
          </div>
          <div style="background: rgba(14, 19, 31, 0.7); border: 1px solid var(--border-subtle); border-radius: 8px; padding: 10px 12px;">
            <div style="font-size: 0.74rem; color: var(--text-dim); text-transform: uppercase;">Valorant SG</div>
            <div style="font-size: 1.1rem; font-weight: 700; color: #818cf8;">28 ms</div>
          </div>
          <div style="background: rgba(14, 19, 31, 0.7); border: 1px solid var(--border-subtle); border-radius: 8px; padding: 10px 12px;">
            <div style="font-size: 0.74rem; color: var(--text-dim); text-transform: uppercase;">Facebook Edge</div>
            <div style="font-size: 1.1rem; font-weight: 700; color: #34d399;">4.2 ms</div>
          </div>
        </div>
      </div>

      <div style="padding-top: 12px;">
        <a class="btn btn-secondary" href="<?= base_url('pages/network_status.php') ?>" style="font-size: 0.88rem; padding: 8px 16px;">
          View Live Network Telemetry <i class="fa-solid fa-arrow-right" style="font-size: 0.75rem; margin-left: 2px;"></i>
        </a>
      </div>
    </div>

    <!-- Bento 2 (Span 5): Fiber Coverage & Area Node Availability -->
    <div class="card glass-card bento-col-5" style="padding: 28px; border-radius: var(--radius-lg); display: flex; flex-direction: column; justify-content: space-between;">
      <div>
        <div style="display: flex; align-items: center; justify-content: space-between; margin-bottom: 12px;">
          <span style="font-size: 0.8rem; font-weight: 700; color: #38bdf8; text-transform: uppercase; letter-spacing: 0.05em;"><i class="fa-solid fa-location-dot"></i> Coverage Finder</span>
        </div>
        <h3 style="font-size: 1.4rem; font-weight: 800; color: #ffffff; margin: 0 0 8px;">Check Optical Availability</h3>
        <p style="color: var(--text-muted); font-size: 0.9rem; line-height: 1.5; margin: 0 0 16px;">
          Instant lookup to confirm if MK Net fiber optic distribution boxes and high-capacity optical splitters are available in your location.
        </p>

        <form method="get" action="<?= base_url('pages/coverage.php') ?>" style="margin-bottom: 12px;">
          <div style="display: flex; gap: 8px;">
            <input class="input" type="text" name="district" placeholder="Enter District or Area (e.g. Bogra)" style="flex: 1; padding: 11px 14px; font-size: 0.92rem; border-radius: 8px; background: rgba(11, 15, 25, 0.85); border: 1px solid var(--border-subtle); color: #fff;">
            <button class="btn btn-primary" type="submit" style="padding: 11px 18px; font-size: 0.9rem;">
              Check
            </button>
          </div>
        </form>
      </div>

      <div style="font-size: 0.82rem; color: var(--text-dim);">
        <i class="fa-solid fa-circle-info"></i> Optical nodes deployed across major commercial & residential districts.
      </div>
    </div>

    <!-- Bento 3 (Span 5): Internet Speed & Diagnostic Health -->
    <div class="card glass-card bento-col-5" style="padding: 28px; border-radius: var(--radius-lg); display: flex; flex-direction: column; justify-content: space-between;">
      <div>
        <div style="display: flex; align-items: center; justify-content: space-between; margin-bottom: 12px;">
          <span style="font-size: 0.8rem; font-weight: 700; color: #818cf8; text-transform: uppercase; letter-spacing: 0.05em;"><i class="fa-solid fa-gauge-high"></i> Line Diagnostics</span>
        </div>
        <h3 style="font-size: 1.4rem; font-weight: 800; color: #ffffff; margin: 0 0 8px;">Speed & Latency Test</h3>
        <p style="color: var(--text-muted); font-size: 0.9rem; line-height: 1.5; margin: 0 0 18px;">
          Benchmark your live download throughput, upload capacity, jitter, and real-time latency against our Dhaka and international nodes.
        </p>
      </div>

      <div>
        <a class="btn btn-secondary" href="<?= base_url('pages/speedtest.php') ?>" style="width: 100%; font-size: 0.92rem; padding: 12px;">
          <i class="fa-solid fa-gauge-high"></i> Launch Diagnostic Speed Test
        </a>
      </div>
    </div>

    <!-- Bento 4 (Span 7): Self-Care Portal & Automated Outbox Guard -->
    <div class="card glass-card bento-col-7" style="padding: 28px; border-radius: var(--radius-lg); display: flex; flex-direction: column; justify-content: space-between;">
      <div>
        <div style="display: flex; align-items: center; justify-content: space-between; margin-bottom: 12px;">
          <span style="font-size: 0.8rem; font-weight: 700; color: #34d399; text-transform: uppercase; letter-spacing: 0.05em;"><i class="fa-solid fa-user-gear"></i> Customer Self-Care</span>
          <span class="status-pill operational" style="font-size: 0.72rem; padding: 4px 10px;"><span class="status-dot"></span> Instant Top-Up</span>
        </div>
        <h3 style="font-size: 1.4rem; font-weight: 800; color: #ffffff; margin: 0 0 8px;">Automated Subscription & Account Hub</h3>
        <p style="color: var(--text-muted); font-size: 0.9rem; line-height: 1.5; margin: 0 0 18px;">
          Renew packages with one click, view transaction ledgers, download monthly invoice statements, and configure instant SMS notifications.
        </p>
      </div>

      <div style="display: flex; gap: 12px; flex-wrap: wrap;">
        <a class="btn btn-primary" href="<?= base_url('pages/selfcare_login.php') ?>" style="padding: 10px 20px; font-size: 0.88rem;">
          <i class="fa-solid fa-right-to-bracket"></i> Login to Self-Care
        </a>
        <a class="btn btn-secondary" href="<?= base_url('pages/paybill.php') ?>" style="padding: 10px 20px; font-size: 0.88rem;">
          <i class="fa-solid fa-receipt"></i> Quick Invoice Payment
        </a>
      </div>
    </div>

  </div>

</section>

<!-- ==========================================================================
     HIGH-PERFORMANCE MATHEMATICAL 3D PERSPECTIVE NETWORK CANVAS SCRIPT
     ========================================================================== -->
<script>
(function() {
  const canvas = document.getElementById('hero3dCanvas');
  if (!canvas) return;
  const ctx = canvas.getContext('2d');
  let width = 0, height = 0;
  let mouseX = 0, mouseY = 0;
  let targetRotationX = 0, targetRotationY = 0;
  let currentRotationX = 0, currentRotationY = 0;

  function resize() {
    const rect = canvas.getBoundingClientRect();
    width = canvas.width = rect.width * (window.devicePixelRatio || 1);
    height = canvas.height = rect.height * (window.devicePixelRatio || 1);
    ctx.scale(window.devicePixelRatio || 1, window.devicePixelRatio || 1);
  }

  window.addEventListener('resize', resize, { passive: true });
  window.addEventListener('DOMContentLoaded', resize);
  setTimeout(resize, 50);

  // 3D Nodes Definition (Mathematical Icosahedron Core + Optical Satellites)
  const phi = (1 + Math.sqrt(5)) / 2;
  const baseVertices = [
    [-1,  phi, 0], [ 1,  phi, 0], [-1, -phi, 0], [ 1, -phi, 0],
    [ 0, -1,  phi], [ 0,  1,  phi], [ 0, -1, -phi], [ 0,  1, -phi],
    [ phi, 0, -1], [ phi, 0,  1], [-phi, 0, -1], [-phi, 0,  1]
  ];

  const scale = 58;
  const nodes = baseVertices.map(v => ({
    x: v[0] * scale,
    y: v[1] * scale,
    z: v[2] * scale,
    origX: v[0] * scale,
    origY: v[1] * scale,
    origZ: v[2] * scale,
  }));

  // Add 16 orbital satellite packets along optical fiber arcs
  const satellites = [];
  for (let i = 0; i < 16; i++) {
    satellites.push({
      theta: (i / 16) * Math.PI * 2,
      orbitRadius: 105 + (i % 3) * 14,
      speed: 0.015 + (i % 4) * 0.005,
      tilt: (i % 5) * 0.4 - 0.8,
      size: 2.2 + (i % 3) * 0.8
    });
  }

  // Interactive Mouse Parallax Tracking
  window.addEventListener('mousemove', function(e) {
    const rect = canvas.getBoundingClientRect();
    if (rect.width > 0 && rect.height > 0) {
      const cx = rect.left + rect.width / 2;
      const cy = rect.top + rect.height / 2;
      targetRotationY = ((e.clientX - cx) / rect.width) * 0.8;
      targetRotationX = -((e.clientY - cy) / rect.height) * 0.8;
    }
  }, { passive: true });

  let time = 0;
  let animId = null;
  let isRunning = false;
  const prefersReduced = window.matchMedia('(prefers-reduced-motion: reduce)');

  function render(now) {
    if (!prefersReduced.matches) {
      time += 0.012;
    }
    const cw = canvas.width / (window.devicePixelRatio || 1);
    const ch = canvas.height / (window.devicePixelRatio || 1);

    ctx.clearRect(0, 0, cw, ch);

    // Smooth inertia for mouse rotation
    currentRotationX += (targetRotationX - currentRotationX) * 0.06;
    currentRotationY += (targetRotationY - currentRotationY) * 0.06;

    const rotX = currentRotationX + Math.sin(time * 0.5) * 0.15;
    const rotY = currentRotationY + time * 0.45;

    const cosX = Math.cos(rotX), sinX = Math.sin(rotX);
    const cosY = Math.cos(rotY), sinY = Math.sin(rotY);

    const projectedNodes = [];
    const fov = 340;
    const centerX = cw / 2;
    const centerY = ch / 2;

    // Project 3D nodes to 2D screen space
    for (let i = 0; i < nodes.length; i++) {
      const n = nodes[i];
      // Rotate around Y
      let x1 = n.origX * cosY - n.origZ * sinY;
      let z1 = n.origZ * cosY + n.origX * sinY;
      // Rotate around X
      let y1 = n.origY * cosX - z1 * sinX;
      let z2 = z1 * cosX + n.origY * sinX;

      const pScale = fov / (fov + z2);
      const px = x1 * pScale + centerX;
      const py = y1 * pScale + centerY;

      projectedNodes.push({ px, py, z: z2, pScale });
    }

    // Draw optical fiber connecting lines with depth attenuation
    for (let i = 0; i < projectedNodes.length; i++) {
      for (let j = i + 1; j < projectedNodes.length; j++) {
        const dx = nodes[i].origX - nodes[j].origX;
        const dy = nodes[i].origY - nodes[j].origY;
        const dz = nodes[i].origZ - nodes[j].origZ;
        const dist3d = Math.sqrt(dx * dx + dy * dy + dz * dz);

        if (dist3d < scale * 2.3) {
          const avgZ = (projectedNodes[i].z + projectedNodes[j].z) / 2;
          const alpha = Math.max(0.08, Math.min(0.45, (avgZ + 120) / 240));

          ctx.beginPath();
          ctx.moveTo(projectedNodes[i].px, projectedNodes[i].py);
          ctx.lineTo(projectedNodes[j].px, projectedNodes[j].py);
          ctx.strokeStyle = `rgba(99, 102, 241, ${alpha})`;
          ctx.lineWidth = Math.max(0.6, alpha * 1.5);
          ctx.stroke();
        }
      }
    }

    // Draw core vertices
    for (let i = 0; i < projectedNodes.length; i++) {
      const p = projectedNodes[i];
      const radius = Math.max(1.8, 3.2 * p.pScale);

      ctx.beginPath();
      ctx.arc(p.px, p.py, radius, 0, Math.PI * 2);
      ctx.fillStyle = '#ffffff';
      ctx.shadowColor = 'rgba(99, 102, 241, 0.8)';
      ctx.shadowBlur = 8;
      ctx.fill();
      ctx.shadowBlur = 0;
    }

    // Draw orbiting optical data satellites
    for (let i = 0; i < satellites.length; i++) {
      const sat = satellites[i];
      if (!prefersReduced.matches) {
        sat.theta += sat.speed;
      }

      const sx = Math.cos(sat.theta) * sat.orbitRadius;
      const sy = Math.sin(sat.theta) * sat.orbitRadius * Math.sin(sat.tilt);
      const sz = Math.sin(sat.theta) * sat.orbitRadius * Math.cos(sat.tilt);

      // Rotate around scene
      let x1 = sx * cosY - sz * sinY;
      let z1 = sz * cosY + sx * sinY;
      let y1 = sy * cosX - z1 * sinX;
      let z2 = z1 * cosX + sy * sinX;

      const pScale = fov / (fov + z2);
      const px = x1 * pScale + centerX;
      const py = y1 * pScale + centerY;

      if (z2 > -fov) {
        ctx.beginPath();
        ctx.arc(px, py, sat.size * pScale, 0, Math.PI * 2);
        ctx.fillStyle = i % 2 === 0 ? '#38bdf8' : '#818cf8';
        ctx.shadowColor = 'rgba(56, 189, 248, 0.9)';
        ctx.shadowBlur = 10;
        ctx.fill();
        ctx.shadowBlur = 0;
      }
    }

    if (isRunning && !prefersReduced.matches) {
      animId = requestAnimationFrame(render);
    }
  }

  function startAnimation() {
    if (!isRunning && !document.hidden && !prefersReduced.matches) {
      isRunning = true;
      animId = requestAnimationFrame(render);
    }
  }

  function stopAnimation() {
    if (isRunning) {
      cancelAnimationFrame(animId);
      isRunning = false;
    }
  }

  // Handle visibility changes (pause when tab hidden)
  document.addEventListener('visibilitychange', function() {
    if (document.hidden) {
      stopAnimation();
    } else {
      startAnimation();
    }
  });

  // IntersectionObserver: pause animation when canvas is scrolled out of viewport
  if ('IntersectionObserver' in window) {
    const observer = new IntersectionObserver(function(entries) {
      entries.forEach(function(entry) {
        if (entry.isIntersecting) {
          startAnimation();
        } else {
          stopAnimation();
        }
      });
    }, { threshold: 0.05 });
    observer.observe(canvas);
  } else {
    startAnimation();
  }

  // Render static baseline frame
  render();
})();
</script>

<?php include __DIR__ . '/includes/footer.php'; ?>
