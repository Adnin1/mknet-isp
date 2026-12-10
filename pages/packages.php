<?php
declare(strict_types=1);

require_once __DIR__ . '/../config.php';
$pageTitle = 'Internet Packages & Custom Duration Plans — MK Net ISP';
$metaDescription = 'Explore ultra-fast broadband internet packages, unlimited fiber plans, and flexible custom duration plans (1, 3, 7, 15, 30 days or custom days) for residential, business, and enterprise subscribers from MK Net ISP.';
$canonicalUrl = function_exists('absolute_url') ? absolute_url('pages/packages.php') : 'https://mknet.lovestoblog.com/pages/packages.php';
include __DIR__ . '/../includes/header.php';

// Helpers
function money($v){ return number_format((float)$v, 2); }

// Category selected via ?category=residential|business|enterprise
$allowedCategories = ['residential','business','enterprise'];
$categoryInput = filter_input(INPUT_GET, 'category', FILTER_SANITIZE_FULL_SPECIAL_CHARS);
$activeCategory = in_array($categoryInput, $allowedCategories, true) ? $categoryInput : '';

// Build query
$where = ["visible = 1"];
$params = [];
if ($activeCategory !== '') { $where[] = "category = ?"; $params[] = $activeCategory; }
$whereSql = implode(' AND ', $where);

$packagesLoadError = false;
try {
  $sql = "SELECT * FROM packages WHERE {$whereSql} ORDER BY category ASC, order_index ASC, speed_mbps ASC, price_bdt ASC";
  $stmt = $pdo->prepare($sql);
  $stmt->execute($params);
  $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (Throwable $ex) {
  $rows = [];
  $packagesLoadError = true;
  if (function_exists('app_log')) {
    app_log('error', 'Failed to load packages catalog: ' . $ex->getMessage());
  }
}

// Category counts
try {
  $catCounts = $pdo->query("SELECT category, COUNT(*) as c FROM packages WHERE visible=1 GROUP BY category")->fetchAll(PDO::FETCH_KEY_PAIR);
} catch (Exception $ex) { $catCounts = []; }
$totalVisiblePkgs = array_sum($catCounts);

$isLoggedIn = !empty($_SESSION['user_id'] ?? null);
$hasActivePackage = false;
if ($isLoggedIn) {
  try {
    $chk = $pdo->prepare("SELECT package_id FROM users WHERE id=?");
    $chk->execute([(int)$_SESSION['user_id']]);
    $hasActivePackage = (bool)$chk->fetchColumn();
  } catch (Exception $ex) { $hasActivePackage = false; }
}
?>

<div class="packages-hero-container" style="background: linear-gradient(180deg, rgba(14, 19, 31, 0.95) 0%, rgba(8, 11, 17, 0.95) 100%); padding: 48px 20px; color: #fff; text-align: center; border-bottom: 1px solid var(--border-subtle); position: relative; overflow: hidden;">
  <div class="container" style="max-width: 1100px; margin: 0 auto; position: relative; z-index: 2;">
    <h1 style="font-size: clamp(2rem, 4vw, 3rem); font-weight: 800; margin-bottom: 12px; color: #ffffff; letter-spacing: -0.03em;">Internet Packages & Flexible Custom Duration Plans</h1>
    <p style="font-size: 1.05rem; color: var(--text-muted); max-width: 720px; margin: 0 auto 24px; line-height: 1.6;">Ultra-fast fiber optic broadband plans with pro-rated flexible day billing. Choose any package and pay only for the exact days you use.</p>

    <!-- Category Tabs: All / Residential / Business / Enterprise -->
    <div style="display: flex; justify-content: center; gap: 8px; margin-bottom: 10px; flex-wrap: wrap;">
      <a href="<?= base_url('pages/packages.php') ?>" class="btn <?= $activeCategory==='' ? 'btn-primary' : 'btn-secondary' ?>" style="padding: 8px 18px; border-radius: var(--radius-pill); font-size: 0.88rem;">All Plans (<?= (int)$totalVisiblePkgs ?>)</a>
      <a href="<?= base_url('pages/packages.php') ?>?category=residential" class="btn <?= $activeCategory==='residential' ? 'btn-primary' : 'btn-secondary' ?>" style="padding: 8px 18px; border-radius: var(--radius-pill); font-size: 0.88rem;">Residential (<?= (int)($catCounts['residential'] ?? 0) ?>)</a>
      <a href="<?= base_url('pages/packages.php') ?>?category=business" class="btn <?= $activeCategory==='business' ? 'btn-primary' : 'btn-secondary' ?>" style="padding: 8px 18px; border-radius: var(--radius-pill); font-size: 0.88rem;">Business (<?= (int)($catCounts['business'] ?? 0) ?>)</a>
      <a href="<?= base_url('pages/packages.php') ?>?category=enterprise" class="btn <?= $activeCategory==='enterprise' ? 'btn-primary' : 'btn-secondary' ?>" style="padding: 8px 18px; border-radius: var(--radius-pill); font-size: 0.88rem;">Enterprise (<?= (int)($catCounts['enterprise'] ?? 0) ?>)</a>
    </div>
  </div>
</div>

<div class="container" style="max-width: 1200px; margin: 40px auto; padding: 0 20px;">

  <!-- Welcome Benefits & 6+1 Campaign Highlight Bar -->
  <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(260px, 1fr)); gap: 16px; margin-bottom: 32px;">
    <div class="card glass-card" style="padding: 20px; border-radius: var(--radius-md);">
      <div style="display: flex; align-items: center; gap: 12px; margin-bottom: 8px;">
        <div style="width: 38px; height: 38px; border-radius: 8px; background: rgba(16,185,129,0.12); border: 1px solid rgba(16,185,129,0.25); display: flex; align-items: center; justify-content: center; color: #34d399; font-size: 1.1rem;">
          <i class="fa-solid fa-wrench"></i>
        </div>
        <h3 style="margin: 0; font-size: 1.05rem; font-weight: 700; color: #ffffff;">Free Standard Setup</h3>
      </div>
      <p style="margin: 0; color: var(--text-muted); font-size: 0.86rem; line-height: 1.5;">
        Standard installation charge is waived (৳০) for all newly registered residential fiber subscribers.
      </p>
    </div>

    <div class="card glass-card" style="padding: 20px; border-radius: var(--radius-md);">
      <div style="display: flex; align-items: center; gap: 12px; margin-bottom: 8px;">
        <div style="width: 38px; height: 38px; border-radius: 8px; background: rgba(79,70,229,0.12); border: 1px solid rgba(79,70,229,0.25); display: flex; align-items: center; justify-content: center; color: #818cf8; font-size: 1.1rem;">
          <i class="fa-solid fa-router"></i>
        </div>
        <h3 style="margin: 0; font-size: 1.05rem; font-weight: 700; color: #ffffff;">Free ONU & Wi-Fi Router</h3>
      </div>
      <p style="margin: 0; color: var(--text-muted); font-size: 0.86rem; line-height: 1.5;">
        Dual-band optical terminal and Wi-Fi router assigned with zero equipment charge (৳০) upon connection.
      </p>
    </div>

    <div class="card glass-card" style="padding: 20px; border-radius: var(--radius-md);">
      <div style="display: flex; align-items: center; gap: 12px; margin-bottom: 8px;">
        <div style="width: 38px; height: 38px; border-radius: 8px; background: rgba(245,158,11,0.12); border: 1px solid rgba(245,158,11,0.25); display: flex; align-items: center; justify-content: center; color: #fbbf24; font-size: 1.1rem;">
          <i class="fa-solid fa-fire"></i>
        </div>
        <h3 style="margin: 0; font-size: 1.05rem; font-weight: 700; color: #ffffff;">Pay 6 Mo, Get 1 Mo Free</h3>
      </div>
      <p style="margin: 0; color: var(--text-muted); font-size: 0.86rem; line-height: 1.5;">
        Prepay 6 months to receive <strong>7 full calendar months</strong> of service entitlement automatically upon settlement.
      </p>
    </div>
  </div>

  <!-- ========================================================= -->
  <!-- 🎛️ CUSTOM DURATION & FLEXIBLE PLAN BUILDER (UNLOCKED FOR ALL) -->
  <!-- ========================================================= -->
  <div id="custom-builder" class="card" style="background: var(--bg-card); backdrop-filter: blur(14px); -webkit-backdrop-filter: blur(14px); border: 1px solid var(--border-glow); border-radius: var(--radius-lg); padding: clamp(20px, 4vw, 32px); margin-bottom: 40px; color: #fff; box-shadow: var(--shadow-elevated);">

    <div style="display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 16px; margin-bottom: 24px; border-bottom: 1px solid rgba(255,255,255,0.1); padding-bottom: 16px;">
      <div>
        <h2 style="margin: 0; color: #fff; font-size: 1.6rem; font-weight: 800; display: flex; align-items: center; gap: 10px;">
          <i class="fa-solid fa-sliders" style="color: #818cf8;"></i> Interactive Custom Duration & Plan Builder
        </h2>
        <p style="color: #94a3b8; margin: 6px 0 0; font-size: 0.95rem;">
          <span style="color: #34d399; font-weight: 700;">✓ Fully Unlocked:</span> Select any bandwidth package and choose any duration — <strong>1 day, 3 days, 7 days, 15 days, 30 days, or custom days</strong>. Pay pro-rated bill only for the exact days of usage!
        </p>
      </div>
      <span style="background: rgba(16,185,129,0.2); color: #34d399; font-weight: 700; padding: 6px 14px; border-radius: 20px; font-size: 0.85rem; display: inline-flex; align-items: center; gap: 6px;">
        <i class="fa-solid fa-lock-open"></i> Pro-Rata Daily Billing Active
      </span>
    </div>

    <form method="get" action="<?= base_url('pages/checkout.php') ?>" id="customBuilderForm">
      <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(280px, 1fr)); gap: 24px; margin-bottom: 24px;">

        <!-- Step 1: Select Package / Bandwidth -->
        <div>
          <label for="builderPackage" style="display: block; color: #818cf8; font-weight: 700; margin-bottom: 10px; font-size: 0.95rem;">
            1. Select Base Speed / Bandwidth Tier
          </label>
          <select name="package_id" id="builderPackage" required style="width: 100%; padding: 12px; border-radius: 10px; background: rgba(15,23,42,0.9); border: 1px solid rgba(255,255,255,0.2); color: #fff; font-weight: 600; font-size: 0.95rem;">
            <?php foreach ($rows as $p):
              $pPrice = (float)($p['price_bdt'] > 0 ? $p['price_bdt'] : ($p['price'] > 0 ? $p['price'] : 300));
              $pDaily = round($pPrice / 30.0, 2);
              $catLabel = ucfirst($p['category'] ?? 'residential');
            ?>
              <option value="<?= (int)$p['id'] ?>" data-price="<?= $pPrice ?>" data-speed="<?= (int)$p['speed_mbps'] ?>" data-name="<?= h($p['name']) ?>" data-daily="<?= $pDaily ?>">
                [<?= $catLabel ?>] <?= h($p['name']) ?> (<?= (int)$p['speed_mbps'] ?> Mbps) — ৳<?= number_format($pPrice, 0) ?>/mo (৳<?= number_format($pDaily, 2) ?>/day)
              </option>
            <?php endforeach; ?>
          </select>
        </div>

        <!-- Step 2: Choose Duration (1, 3, 7, 15, 30 Days or Custom Days) -->
        <div>
          <label for="builderDurationSelect" style="display: block; color: #818cf8; font-weight: 700; margin-bottom: 10px; font-size: 0.95rem;">
            2. Choose Duration or Top-Up Days
          </label>
          <select id="builderDurationSelect" style="width: 100%; padding: 12px; border-radius: 10px; background: rgba(15,23,42,0.9); border: 1px solid rgba(255,255,255,0.2); color: #fff; font-weight: 600; font-size: 0.95rem;">
            <option value="1">1 Day (Emergency Daily Pass)</option>
            <option value="3">3 Days (Weekend Pass)</option>
            <option value="7">7 Days (Weekly Top-Up)</option>
            <option value="15">15 Days (Half-Month Plan)</option>
            <option value="30" selected>30 Days (Standard 1 Month)</option>
            <option value="60">60 Days (2 Months Plan)</option>
            <option value="90">90 Days (Quarterly Plan)</option>
            <option value="180">🔥 180 Days (Pay 6 Mo, Get 1 Mo FREE Promo)</option>
            <option value="custom">⚡ Custom Exact Days (Enter Any Days)...</option>
          </select>

          <!-- Hidden inputs that submit to checkout.php -->
          <input type="hidden" name="duration_days" id="builderDurationInput" value="30">
          <input type="hidden" name="promo" id="builderPromoInput" value="">

          <!-- Custom Days Input Field (Visible when 'custom' is selected) -->
          <div id="customDaysWrapper" style="display: none; margin-top: 12px; background: rgba(15,23,42,0.6); padding: 12px; border-radius: 8px; border: 1px dashed #6366f1;">
            <label for="customDaysNumber" style="display: block; color: #a5b4fc; font-weight: 700; font-size: 0.85rem; margin-bottom: 6px;">
              Enter exact number of days (1 to 365):
            </label>
            <div style="display: flex; gap: 8px; align-items: center;">
              <input type="number" id="customDaysNumber" min="1" max="365" value="10" style="flex: 1; padding: 10px; border-radius: 6px; background: rgba(0,0,0,0.4); border: 1px solid rgba(255,255,255,0.2); color: #fff; font-weight: 700; font-size: 1rem;">
              <span style="color: #cbd5e1; font-weight: 600;">Days</span>
            </div>
          </div>
        </div>
      </div>

      <!-- Real-Time Price Calculation Banner -->
      <div style="background: rgba(15,23,42,0.8); border: 1px solid rgba(99,102,241,0.3); border-radius: 14px; padding: 22px; display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 20px;">
        <div style="min-width: 0; max-width: 100%; flex: 1 1 260px;">
          <div style="color: #94a3b8; font-size: 0.88rem; margin-bottom: 4px; overflow-wrap: anywhere;">
            Selected: <strong id="selectedPkgName" style="color: #fff;">Starter (20 Mbps)</strong>
            • Daily Pro-Rata Rate: <strong id="dailyRateDisplay" style="color: #34d399;">৳10.00 / day</strong>
          </div>
          <div style="display: flex; align-items: baseline; flex-wrap: wrap; gap: 8px;">
            <span style="color: #94a3b8; font-size: 0.95rem;">Total Payable:</span>
            <span id="calculatedPriceDisplay" style="font-size: 2.4rem; font-weight: 800; color: #10b981;">300.00</span>
            <span style="color: #34d399; font-weight: 700; font-size: 1.2rem;"> BDT</span>
            <span id="durationLabelDisplay" style="color: #a5b4fc; font-size: 0.9rem; font-weight: 600; margin-left: 8px;">(30 Days)</span>
          </div>
        </div>

        <button type="submit" class="btn" style="background: linear-gradient(135deg, #10b981, #059669); color: #fff; padding: 14px 32px; border-radius: 10px; font-weight: 800; font-size: 1.05rem; border: none; cursor: pointer; box-shadow: 0 4px 18px rgba(16,185,129,0.4); display: inline-flex; align-items: center; gap: 10px;">
          Proceed to Order →
        </button>
      </div>
    </form>
  </div>

  <!-- Standard Packages Catalog -->
  <div style="display: flex; justify-content: space-between; align-items: baseline; flex-wrap: wrap; gap: 12px; margin-bottom: 16px;">
    <div>
      <h2 style="color: #fff; font-size: 1.8rem; font-weight: 800; margin: 0 0 6px;">
        High-Speed Internet Plans (<?= count($rows) ?> Available)
      </h2>
      <p style="color: #94a3b8; margin: 0; font-size: 0.95rem;">
        Standard monthly packages and instant custom duration top-ups. Filter by name, price, or speed below.
      </p>
    </div>
  </div>

  <!-- Live Search, Price Slider & Speed Filter Toolbar -->
  <div class="pkg-toolbar" style="display: flex; flex-wrap: wrap; gap: 14px; align-items: center; margin-bottom: 24px; padding: 16px; background: rgba(30,41,59,0.65); border: 1px solid rgba(255,255,255,0.1); border-radius: 14px;">
    <input type="search" id="pkgSearch" placeholder="Search package (e.g. Starter, Gold, 100)..." aria-label="Search packages" style="flex: 1 1 220px; min-width: 180px;">
    <div style="display: flex; flex-direction: column; gap: 4px; flex: 1 1 180px;">
      <label for="pkgMaxPrice" style="font-size: 0.82rem; font-weight: 700; color: #94a3b8;">Max Price: <strong id="pkgMaxPriceLabel" style="color: #34d399;">Any</strong></label>
      <input type="range" id="pkgMaxPrice" min="200" max="15000" step="100" value="15000" style="width: 100%; accent-color: #6366f1;">
    </div>
    <select id="pkgSpeedFilter" aria-label="Minimum speed filter" style="flex: 0 1 190px; min-width: 150px;">
      <option value="0">All Speeds</option>
      <option value="20">20+ Mbps</option>
      <option value="50">50+ Mbps</option>
      <option value="100">100+ Mbps</option>
      <option value="200">200+ Mbps</option>
      <option value="500">500+ Mbps</option>
    </select>
  </div>

  <div id="pkgNoResults" class="card" style="display: none; padding: 32px; text-align: center; color: #94a3b8; margin-bottom: 24px;">
    No packages match your current search or filter criteria. Try clearing the search box or increasing the max price.
  </div>

  <!-- Packages Grid -->
  <div class="packages-grid" style="display: grid; grid-template-columns: repeat(auto-fit, minmax(min(100%, 300px), 1fr)); gap: 24px;">
    <?php if (!empty($packagesLoadError)): ?>
      <div class="card" role="alert" style="grid-column: 1/-1; padding: 32px; text-align: center; color: #fca5a5; border: 1px solid rgba(239,68,68,0.4);">
        <strong>Unable to load internet packages right now.</strong> Please refresh the page or contact MK Net support if the issue persists.
      </div>
    <?php elseif (empty($rows)): ?>
      <div class="card" style="grid-column: 1/-1; padding: 40px; text-align: center; color: #94a3b8;">
        No packages found in this category.
      </div>
    <?php else: foreach ($rows as $p):
      $pkgPrice = (float)($p['price_bdt'] > 0 ? $p['price_bdt'] : ($p['price'] > 0 ? $p['price'] : 300));
      $dailyRate = round($pkgPrice / 30.0, 2);
      $features = !empty($p['features']) ? (json_decode($p['features'], true) ?: []) : ['Unlimited Data', 'BDIX Speed Boost', '24/7 Support'];
      $rawImg = trim((string)($p['image'] ?? ''));
      $defaultImgRel = 'assets/images/packages/default.jpg';
      if ($rawImg !== '' && preg_match('#^(https?://|data:)#i', $rawImg)) {
        $pkgImage = $rawImg;
      } else {
        $relImg = ltrim($rawImg, '/');
        if ($relImg === '' || !is_file(__DIR__ . '/../' . $relImg)) {
          $relImg = $defaultImgRel;
        }
        $pkgImage = base_url($relImg);
      }
      $fallbackImage = base_url($defaultImgRel);
      $customBadge = !empty($p['badge']) && $p['badge'] !== 'none' ? $p['badge'] : '';
      $catName = strtolower($p['category'] ?? 'residential');
    ?>
      <div class="card package-card" data-id="<?= (int)$p['id'] ?>" data-name="<?= h(strtolower($p['name'])) ?>" data-price="<?= $pkgPrice ?>" data-speed="<?= (int)$p['speed_mbps'] ?>" style="background: rgba(30,41,59,0.7); backdrop-filter: blur(12px); border: 1px solid rgba(255,255,255,0.1); border-radius: 18px; padding: 28px; display: flex; flex-direction: column; justify-content: space-between; transition: transform 0.3s ease, border-color 0.3s ease; position: relative; overflow: hidden;">

        <div>
          <!-- Package Image Banner -->
          <div style="height: 160px; overflow: hidden; border-radius: 14px 14px 0 0; margin: -28px -28px 18px -28px; position: relative; background: #0f172a;">
            <img src="<?= h($pkgImage) ?>" alt="<?= h($p['name']) ?>" decoding="async" style="width: 100%; height: 100%; object-fit: cover; display: block; transform: translateZ(0);" onerror="this.onerror=null;this.src='<?= h($fallbackImage) ?>'">
            <div style="position: absolute; inset: 0; background: linear-gradient(180deg, rgba(15,23,42,0.1) 0%, rgba(15,23,42,0.9) 100%);"></div>

            <span class="speed" style="position: absolute; bottom: 12px; left: 16px; background: rgba(99,102,241,0.9); backdrop-filter: blur(8px); color: #fff; font-size: 0.8rem; font-weight: 800; padding: 4px 10px; border-radius: 6px; text-transform: uppercase;">
              ⚡ <?= (int)$p['speed_mbps'] ?> Mbps
            </span>

            <?php if (!empty($customBadge)): ?>
              <span style="position: absolute; top: 12px; right: 12px; background: linear-gradient(135deg, #ec4899, #8b5cf6); color: #fff; font-size: 0.75rem; font-weight: 800; padding: 4px 12px; border-radius: 20px; text-transform: uppercase;">
                <?= h($customBadge) ?>
              </span>
            <?php endif; ?>
          </div>

          <div style="font-size: 0.82rem; color: #818cf8; font-weight: 700; text-transform: uppercase; letter-spacing: 1px; margin-bottom: 4px;">
            <?= h(strtoupper($p['category'] ?? 'residential')) ?>
          </div>
          <h3 style="font-size: 1.6rem; color: #fff; font-weight: 800; margin-bottom: 8px;"><?= h($p['name']) ?></h3>
          <p style="color: #94a3b8; font-size: 0.92rem; margin-bottom: 18px; line-height: 1.5;"><?= h($p['description'] ?? '') ?></p>

          <!-- Price & Daily Rate Box -->
          <div style="background: rgba(15,23,42,0.6); padding: 16px; border-radius: 12px; margin-bottom: 20px; border: 1px solid rgba(255,255,255,0.06);">
            <div style="display: flex; justify-content: space-between; align-items: baseline;">
              <div>
                <span class="price-now" style="font-size: 2.2rem; font-weight: 800; color: #fff;">৳<?= number_format($pkgPrice, 0) ?></span>
                <span style="color: #818cf8; font-weight: 700; font-size: 1rem;"> BDT</span>
                <span style="color: #94a3b8; font-size: 0.85rem;"> / month</span>
              </div>
              <div style="text-align: right;">
                <span style="color: #34d399; font-weight: 700; font-size: 0.95rem; display: block;">৳<?= number_format($dailyRate, 2) ?></span>
                <span style="color: #94a3b8; font-size: 0.75rem;">pro-rata / day</span>
              </div>
            </div>
          </div>

          <!-- Feature List -->
          <ul style="list-style: none; padding: 0; margin: 0 0 24px; color: #e2e8f0; font-size: 0.92rem;">
            <?php foreach ($features as $feat): ?>
              <li style="margin-bottom: 10px; display: flex; align-items: center; gap: 8px;">
                <span style="color: #10b981; font-weight: 800;">✓</span> <?= h($feat) ?>
              </li>
            <?php endforeach; ?>
          </ul>
        </div>

        <div>
          <!-- Subscribe & Custom Day Buttons -->
          <div style="display: flex; flex-direction: column; gap: 10px;">
            <a href="<?= base_url('pages/checkout.php?package_id=') ?><?= (int)$p['id'] ?>&duration_days=30" class="btn" style="display: block; width: 100%; text-align: center; background: linear-gradient(135deg, #6366f1, #4f46e5); color: #fff; padding: 12px; border-radius: 10px; font-weight: 700; text-decoration: none; box-shadow: 0 4px 14px rgba(99,102,241,0.3);">
              Subscribe Standard (30 Days) →
            </a>
            <button type="button" onclick="selectPackageForCustomPlan(<?= (int)$p['id'] ?>)" class="btn" style="display: block; width: 100%; text-align: center; background: rgba(99,102,241,0.15); border: 1px solid rgba(99,102,241,0.4); color: #a5b4fc; padding: 10px; border-radius: 10px; font-weight: 700; cursor: pointer;">
              ⚡ Customize Days (1, 3, 7, 15, or Custom)
            </button>
            <button type="button" class="btn compare-btn" data-id="<?= (int)$p['id'] ?>" style="display: block; width: 100%; text-align: center; background: rgba(148,163,184,0.12); border: 1px solid rgba(148,163,184,0.3); color: #cbd5e1; padding: 8px; border-radius: 10px; font-weight: 600; cursor: pointer;">
              Compare Plan
            </button>
          </div>
        </div>
      </div>
    <?php endforeach; endif; ?>
  </div>

</div>

<!-- Side-by-Side Package Comparison Modal -->
<div id="compareModal" class="modal" role="dialog" aria-modal="true" aria-label="Compare Internet Packages" aria-hidden="true" style="position:fixed;inset:0;background:rgba(0,0,0,0.65);display:none;align-items:center;justify-content:center;z-index:9999;padding:16px;">
  <div class="modal-content" style="position:relative;background:#0f172a;color:#f8fafc;border:1px solid rgba(255,255,255,0.15);border-radius:16px;padding:24px;max-width:860px;width:100%;">
    <button type="button" class="modal-close" aria-label="Close comparison" style="position:absolute;right:14px;top:10px;background:transparent;border:none;color:#94a3b8;font-size:24px;cursor:pointer;">×</button>
    <h3 style="margin-top:0;margin-bottom:14px;">Side-by-Side Package Comparison</h3>
    <div id="compareArea"></div>
  </div>
</div>
<style>
#compareModal[aria-hidden="false"] { display: flex !important; }
</style>
<script src="<?= base_url('assets/js/packages.js?v=20261126-01') ?>"></script>

<!-- Real-time Custom Plan Builder Calculator Script -->
<script>
(function() {
  const pkgSelect = document.getElementById('builderPackage');
  const durSelect = document.getElementById('builderDurationSelect');
  const durInput = document.getElementById('builderDurationInput');
  const promoInput = document.getElementById('builderPromoInput');
  const customWrapper = document.getElementById('customDaysWrapper');
  const customNumber = document.getElementById('customDaysNumber');
  const priceDisplay = document.getElementById('calculatedPriceDisplay');
  const labelDisplay = document.getElementById('durationLabelDisplay');
  const nameDisplay = document.getElementById('selectedPkgName');
  const dailyDisplay = document.getElementById('dailyRateDisplay');

  function calculate() {
    if (!pkgSelect || !durSelect || !priceDisplay) return;
    const selectedPkg = pkgSelect.options[pkgSelect.selectedIndex];
    if (!selectedPkg) return;

    const monthlyPrice = parseFloat(selectedPkg.dataset.price || 300);
    const pkgName = selectedPkg.dataset.name || 'Selected Package';
    const pkgSpeed = selectedPkg.dataset.speed || '';

    let days = 30;
    if (durSelect.value === 'custom') {
      customWrapper.style.display = 'block';
      days = parseInt(customNumber.value, 10);
      if (isNaN(days) || days < 1) days = 1;
      if (days > 365) days = 365;
    } else {
      customWrapper.style.display = 'none';
      days = parseInt(durSelect.value, 10) || 30;
    }

    durInput.value = days;

    // Calculation: 180 days promo is 6 months price; other durations are exact prorated in paisa
    let totalPrice = 0;
    const isPromo180 = (durSelect.value === '180');
    const monthlyPaisa = Math.round(monthlyPrice * 100);
    if (isPromo180) {
      const totalPaisa = monthlyPaisa * 6; // Pay 6 months, get 7 months
      totalPrice = totalPaisa / 100.0;
      if (promoInput) promoInput.value = '6_plus_1';
    } else {
      // Canonical Exact-Paisa Integer Arithmetic (Half-Up Rounding):
      // total_paisa = Math.floor((monthly_price_paisa * days + 15) / 30)
      const totalPaisa = Math.floor((monthlyPaisa * days + 15) / 30);
      totalPrice = totalPaisa / 100.0;
      if (promoInput) promoInput.value = '';
    }

    const displayDailyPaisa = Math.floor((monthlyPaisa + 15) / 30);
    const displayDailyRate = displayDailyPaisa / 100.0;
    priceDisplay.textContent = totalPrice.toFixed(2);
    dailyDisplay.textContent = '৳' + displayDailyRate.toFixed(2) + ' / day';
    nameDisplay.textContent = pkgName + (pkgSpeed ? ' (' + pkgSpeed + ' Mbps)' : '');
    labelDisplay.textContent = '(' + days + ' Day' + (days > 1 ? 's' : '') + (isPromo180 ? ' - 6+1 Promo' : '') + ')';
  }

  if (pkgSelect) pkgSelect.addEventListener('change', calculate);
  if (durSelect) durSelect.addEventListener('change', calculate);
  if (customNumber) customNumber.addEventListener('input', calculate);

  calculate();

  // Expose global helper for card buttons
  window.selectPackageForCustomPlan = function(pkgId) {
    if (pkgSelect) {
      pkgSelect.value = pkgId;
      calculate();
      const el = document.getElementById('custom-builder');
      if (el) el.scrollIntoView({ behavior: 'smooth' });
    }
  };
})();
</script>

<?php include __DIR__ . '/../includes/footer.php'; ?>
