<?php
if (!isset($pageTitle) || empty($pageTitle)) {
    $pageTitle = 'MK Net ISP — High Speed Broadband Internet';
}
if (!isset($metaDescription) || empty($metaDescription)) {
    $metaDescription = 'MK Net ISP delivers next-generation ultra-fast fiber optic broadband internet, low latency gaming routes, and 24/7 dedicated customer support.';
}
if (!isset($canonicalUrl) || empty($canonicalUrl)) {
    $requestPath = parse_url($_SERVER['REQUEST_URI'] ?? '', PHP_URL_PATH) ?: '';
    if (function_exists('absolute_url')) {
        $canonicalUrl = absolute_url(ltrim($requestPath, '/'));
    } else {
        $canonicalUrl = base_url(ltrim($requestPath, '/'));
    }
}
if (!isset($ogImage) || empty($ogImage)) {
    if (function_exists('absolute_url')) {
        $ogImage = absolute_url('assets/images/icon-512.png');
    } else {
        $ogImage = 'https://mknet.lovestoblog.com/assets/images/icon-512.png';
    }
}
?>
<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0, shrink-to-fit=no">
<title><?= htmlspecialchars($pageTitle) ?></title>
<meta name="description" content="<?= htmlspecialchars($metaDescription) ?>">
<?php if (!empty($metaRobots)): ?><meta name="robots" content="<?= htmlspecialchars($metaRobots) ?>"><?php endif; ?>
<link rel="canonical" href="<?= htmlspecialchars($canonicalUrl) ?>">
<meta property="og:title" content="<?= htmlspecialchars($pageTitle) ?>">
<meta property="og:description" content="<?= htmlspecialchars($metaDescription) ?>">
<meta property="og:url" content="<?= htmlspecialchars($canonicalUrl) ?>">
<meta property="og:type" content="website">
<meta property="og:image" content="<?= htmlspecialchars($ogImage) ?>">
<meta property="og:image:width" content="512">
<meta property="og:image:height" content="512">
<meta property="og:image:type" content="image/png">
<meta name="twitter:card" content="summary_large_image">
<meta name="twitter:title" content="<?= htmlspecialchars($pageTitle) ?>">
<meta name="twitter:description" content="<?= htmlspecialchars($metaDescription) ?>">
<meta name="twitter:image" content="<?= htmlspecialchars($ogImage) ?>">
<link rel="manifest" href="<?= base_url('manifest.json') ?>">
<meta name="theme-color" content="#0f172a">
<link rel="icon" type="image/png" sizes="192x192" href="<?= base_url('assets/images/icon-192.png') ?>">
<link rel="apple-touch-icon" sizes="192x192" href="<?= base_url('assets/images/icon-192.png') ?>">

<!-- Google Fonts -->
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Outfit:wght@300;400;500;600;700;800;900&family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">

<!-- FontAwesome Icons & Chart.js (Optimized Lightweight Assets) -->
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
<script defer src="https://cdn.jsdelivr.net/npm/chart.js"></script>

<link rel="stylesheet" href="<?= base_url('assets/style.css?v=20261126-04') ?>">
<script>
window.MKNET_BASE_URL = '<?= base_url() ?>';
</script>

<style>
:root {
  --primary-glow: #6366f1;
  --secondary-glow: #8b5cf6;
  --accent-cyan: #06b6d4;
  --accent-emerald: #10b981;
  --bg-dark: #090d16;
  --card-bg: rgba(15, 23, 42, 0.75);
  --border-glass: rgba(255, 255, 255, 0.12);
}

body {
  margin: 0;
  font-family: 'Plus Jakarta Sans', 'Outfit', sans-serif;
  background: var(--bg-dark);
  color: #f8fafc;
  overflow-x: hidden;
}

.site-header {
  background: rgba(9, 13, 22, 0.96);
  border-bottom: 1px solid rgba(255, 255, 255, 0.08);
  padding: 10px 20px;
  position: sticky;
  top: 0;
  z-index: 1000;
  box-shadow: 0 4px 30px rgba(0, 0, 0, 0.4);
}

.site-header nav ul {
  list-style: none;
  display: flex;
  align-items: center;
  gap: 4px;
  padding: 0;
  margin: 0;
  flex-wrap: nowrap;
}

.site-header nav a {
  color: #cbd5e1;
  text-decoration: none;
  font-weight: 600;
  font-size: 0.86rem;
  padding: 6px 9px;
  border-radius: 8px;
  transition: all 0.25s cubic-bezier(0.4, 0, 0.2, 1);
  display: flex;
  align-items: center;
  gap: 5px;
  white-space: nowrap;
}

.site-header nav a:hover {
  background: rgba(99, 102, 241, 0.15);
  color: #a5b4fc;
  transform: none !important;
}

.site-header nav a.active {
  background: linear-gradient(135deg, rgba(99, 102, 241, 0.25), rgba(139, 92, 246, 0.25));
  color: #818cf8;
  border: 1px solid rgba(99, 102, 241, 0.3);
}

.dropdown { position: relative; }
.dropdown-content {
  display: none;
  position: absolute;
  top: 100%;
  right: 0;
  background: rgba(15, 23, 42, 0.98);
  border: 1px solid rgba(255,255,255,0.12);
  border-radius: 14px;
  min-width: 220px;
  box-shadow: 0 15px 35px rgba(0,0,0,0.6);
  z-index: 1001;
  overflow: hidden;
  padding: 8px 0;
  animation: fadeInDown 0.25s ease-out forwards;
}

@keyframes fadeInDown {
  from { opacity: 0; transform: translateY(-8px); }
  to { opacity: 1; transform: translateY(0); }
}

.dropdown-content a {
  padding: 10px 18px;
  display: flex;
  align-items: center;
  gap: 10px;
  font-size: 0.9rem;
  color: #cbd5e1;
  border-radius: 0;
}
.dropdown-content a:hover {
  background: rgba(99, 102, 241, 0.2);
  color: #fff;
}
.dropdown:hover .dropdown-content, .dropdown.active .dropdown-content { display: block !important; }

.logo-brand {
  display: flex;
  align-items: center;
  gap: 10px;
  text-decoration: none;
  color: #fff;
  font-family: 'Outfit', sans-serif;
  font-size: 1.35rem;
  font-weight: 800;
  letter-spacing: -0.5px;
  white-space: nowrap;
}
.logo-badge {
  background: linear-gradient(135deg, #6366f1, #8b5cf6);
  padding: 4px 10px;
  border-radius: 8px;
  box-shadow: 0 0 15px rgba(99,102,241,0.5);
  font-weight: 900;
}

.btn-header-glow {
  background: #4f46e5 !important;
  color: #fff !important;
  font-weight: 600 !important;
  padding: 6px 14px !important;
  border-radius: 8px !important;
  border: 1px solid rgba(255, 255, 255, 0.15) !important;
  box-shadow: 0 1px 3px rgba(0, 0, 0, 0.2), inset 0 1px 0 rgba(255, 255, 255, 0.2) !important;
}
.btn-header-glow:hover {
  background: #4338ca !important;
  box-shadow: 0 4px 14px rgba(79, 70, 229, 0.35) !important;
  transform: translateY(-1px) !important;
  filter: none !important;
}

.mobile-nav-toggle {
  display: none;
  background: rgba(99, 102, 241, 0.2);
  border: 1px solid rgba(99, 102, 241, 0.4);
  color: #fff;
  font-size: 1.25rem;
  padding: 8px 14px;
  border-radius: 10px;
  cursor: pointer;
  align-items: center;
  justify-content: center;
  transition: all 0.2s ease;
}
.mobile-nav-toggle:hover {
  background: rgba(99, 102, 241, 0.35);
}

@media (max-width: 1150px) {
  .site-header { padding: 10px 16px; }
  .site-header > div { flex-wrap: wrap !important; }
  .mobile-nav-toggle { display: inline-flex !important; }
  .site-header nav {
    width: 100%;
    display: none;
    margin-top: 10px;
    padding-top: 10px;
    border-top: 1px solid rgba(255, 255, 255, 0.1);
  }
  .site-header nav.mobile-open {
    display: block !important;
    max-height: 75vh;
    overflow-y: auto;
    -webkit-overflow-scrolling: touch;
    animation: fadeInDown 0.25s ease-out forwards;
  }
  .site-header nav ul {
    flex-direction: column;
    align-items: stretch;
    gap: 8px;
    flex-wrap: wrap !important;
  }
  .site-header nav a {
    padding: 12px 16px;
    font-size: 1rem;
    border-radius: 10px;
    justify-content: flex-start;
    white-space: normal;
  }
  .dropdown-content {
    position: static !important;
    backdrop-filter: none !important;
    box-shadow: none !important;
    border: none !important;
    padding-left: 16px !important;
    background: transparent !important;
  }
  .dropdown-content a {
    padding: 10px 14px !important;
  }
}

/* Global Responsive Fixes */
html, body {
  width: 100%;
  max-width: 100%;
  overflow-x: clip !important;
  overflow-x: hidden !important;
}

img, video, iframe, canvas {
  max-width: 100% !important;
  height: auto;
}

.table-responsive {
  width: 100%;
  overflow-x: auto;
  -webkit-overflow-scrolling: touch;
  margin-bottom: 1rem;
}

@media (max-width: 768px) {
  .container { padding: 12px !important; }
  .grid, .packages-grid, .hero, .footer-grid, .cards-grid, .stats-grid {
    grid-template-columns: 1fr !important;
    gap: 16px !important;
  }
  .modal-content {
    width: 94% !important;
    max-height: 88vh !important;
    overflow-y: auto !important;
    padding: 16px !important;
  }
  button, .btn, input[type="submit"], input[type="button"] {
    min-height: 44px;
  }
}
</style>
</head>
<body>

<?php
try {
    $activeBanner = $pdo->query(
        "SELECT * FROM admin_banners WHERE active=1 AND (starts_at IS NULL OR starts_at <= NOW()) AND (ends_at IS NULL OR ends_at >= NOW()) ORDER BY id DESC LIMIT 1"
    )->fetch();
    if ($activeBanner) {
        echo '<div style="background: linear-gradient(135deg, #6366f1, #8b5cf6); color:#fff; text-align:center; padding:10px 16px; font-weight:700; font-size:14px; letter-spacing:0.5px; box-shadow:0 2px 10px rgba(99,102,241,0.4);">';
        if (!empty($activeBanner['link_url'])) echo '<a href="' . h($activeBanner['link_url']) . '" style="color:#fff;text-decoration:underline;">';
        echo '✨ ' . h($activeBanner['message']);
        if (!empty($activeBanner['link_url'])) echo '</a>';
        echo '</div>';
    }
} catch (Throwable $e) {}
?>

<header class="site-header">
  <div style="display:flex; align-items:center; justify-content:space-between; max-width:1440px; margin:0 auto; width:100%; gap:8px; flex-wrap:nowrap;">
    <!-- Logo -->
    <a class="logo-brand" href="<?= base_url('index.php') ?>">
      <span class="logo-badge">MK</span>
      <span>Net <span style="color:#818cf8; font-weight:400;">ISP</span></span>
    </a>

    <!-- Mobile Menu Hamburger Button -->
    <button type="button" class="mobile-nav-toggle" id="mobileNavToggleBtn" aria-label="Open navigation" aria-controls="siteHeaderNav" aria-expanded="false">
      <i class="fa-solid fa-bars"></i>
    </button>

    <!-- Navigation -->
    <nav id="siteHeaderNav" aria-label="Primary navigation">
      <ul>
        <li><a href="<?= base_url('index.php') ?>"><i class="fa-solid fa-house"></i> Home</a></li>
        <li><a href="<?= base_url('pages/ai_experience.php') ?>" style="background: rgba(99,102,241,0.08); border: 1px solid rgba(99,102,241,0.22); color: #c7d2fe; font-weight: 600;"><i class="fa-solid fa-brain" style="color:#818cf8;"></i> AI Hub</a></li>
        <li><a href="<?= base_url('pages/packages.php') ?>"><i class="fa-solid fa-box-open"></i> Packages</a></li>
        <li><a href="<?= base_url('pages/paybill.php') ?>"><i class="fa-solid fa-credit-card"></i> Pay Bill</a></li>
        <li><a href="<?= base_url('pages/selfcare_login.php') ?>" class="btn-header-glow"><i class="fa-solid fa-user-gear"></i> Self Care Portal</a></li>
        <li><a href="<?= base_url('pages/coverage.php') ?>"><i class="fa-solid fa-network-wired"></i> Coverage</a></li>
        <li><a href="<?= base_url('pages/about.php') ?>"><i class="fa-solid fa-circle-info"></i> About</a></li>
        <li><a href="<?= base_url('pages/contact.php') ?>"><i class="fa-solid fa-headset"></i> Contact</a></li>

        <!-- Services Dropdown -->
        <li class="dropdown">
          <a href="javascript:void(0)" onclick="this.parentNode.classList.toggle('active')"><i class="fa-solid fa-bars"></i> More <i class="fa-solid fa-chevron-down" style="font-size:0.75rem;"></i></a>
          <div class="dropdown-content">
            <a href="<?= base_url('pages/appointment.php') ?>"><i class="fa-solid fa-calendar-check" style="color:#38bdf8;"></i> Book Appointment</a>
            <a href="<?= base_url('pages/network_status.php') ?>"><i class="fa-solid fa-signal" style="color:#10b981;"></i> Network Status</a>
            <a href="<?= base_url('pages/community.php') ?>"><i class="fa-solid fa-users"></i> Community</a>
            <a href="<?= base_url('pages/reviews.php') ?>"><i class="fa-solid fa-star" style="color:#f59e0b;"></i> Customer Reviews</a>
            <a href="<?= base_url('pages/news.php') ?>"><i class="fa-solid fa-newspaper"></i> Latest News</a>
            <a href="<?= base_url('pages/speedtest.php') ?>"><i class="fa-solid fa-gauge-high"></i> Speed Test</a>
            <a href="<?= base_url('pages/voice.php') ?>" onclick="if(window.mknetOpenAssistant){window.mknetOpenAssistant();return false;}"><i class="fa-solid fa-microphone" style="color:#ec4899;"></i> Voice Assistant</a>
            <hr style="border:0; border-top:1px solid rgba(255,255,255,0.08); margin:4px 0;">
            <a href="<?= base_url('admin/login.php') ?>" style="color:#818cf8; font-weight:700;"><i class="fa-solid fa-shield-halved"></i> Admin Login</a>
          </div>
        </li>

        <!-- Light/Dark Mode Toggle Button -->
        <li>
          <button id="siteThemeToggleBtn" type="button" style="background:rgba(255,255,255,0.1); border:1px solid rgba(255,255,255,0.2); color:#cbd5e1; padding:6px 14px; border-radius:10px; font-weight:700; cursor:pointer; font-size:0.88rem; display:flex; align-items:center; gap:6px;">
            <i class="fa-solid fa-moon"></i> <span id="siteThemeBtnText">Dark</span>
          </button>
        </li>
      </ul>
    </nav>
  </div>
</header>

<!-- Ambient Interactive Cursor Glow Follower (ChronicleHQ / ChainGPT Standard - GPU Accelerated) -->
<div id="mknetCursorGlow" style="position: fixed; top: 0; left: 0; width: 450px; height: 450px; border-radius: 50%; pointer-events: none; background: radial-gradient(circle, rgba(99, 102, 241, 0.08) 0%, rgba(6, 182, 212, 0.03) 40%, transparent 70%); transition: opacity 0.3s ease; opacity: 0; z-index: 99998; will-change: transform;"></div>
<script>
(function() {
  if (window.matchMedia('(hover: hover) and (pointer: fine)').matches) {
    var glow = document.getElementById('mknetCursorGlow');
    if (!glow) return;
    var mouseX = -500, mouseY = -500, currentX = -500, currentY = -500;
    var isMoving = false, animId = null;

    function render() {
      var dx = mouseX - currentX;
      var dy = mouseY - currentY;
      currentX += dx * 0.18;
      currentY += dy * 0.18;
      glow.style.transform = 'translate3d(' + (currentX - 225) + 'px, ' + (currentY - 225) + 'px, 0)';
      if (Math.abs(dx) > 0.3 || Math.abs(dy) > 0.3) {
        animId = requestAnimationFrame(render);
      } else {
        animId = null;
      }
    }

    document.addEventListener('mousemove', function(e) {
      mouseX = e.clientX;
      mouseY = e.clientY;
      if (!isMoving) {
        glow.style.opacity = '1';
        isMoving = true;
      }
      if (!animId) {
        animId = requestAnimationFrame(render);
      }
    }, { passive: true });

    document.addEventListener('mouseleave', function() {
      glow.style.opacity = '0';
      isMoving = false;
    });
  }
})();
</script>

<script>
document.addEventListener('DOMContentLoaded', function() {
  var mobileBtn = document.getElementById('mobileNavToggleBtn');
  var headerNav = document.getElementById('siteHeaderNav');
  if (mobileBtn && headerNav) {
    function setMenuOpen(open) {
      headerNav.classList.toggle('mobile-open', open);
      mobileBtn.setAttribute('aria-expanded', open ? 'true' : 'false');
      mobileBtn.setAttribute('aria-label', open ? 'Close navigation' : 'Open navigation');
      var icon = mobileBtn.querySelector('i');
      if (icon) icon.className = open ? 'fa-solid fa-xmark' : 'fa-solid fa-bars';
    }

    mobileBtn.addEventListener('click', function(e) {
      e.stopPropagation();
      setMenuOpen(!headerNav.classList.contains('mobile-open'));
    });

    headerNav.addEventListener('click', function(event) {
      var link = event.target.closest('a');
      if (!link || !window.matchMedia('(max-width: 1150px)').matches) return;
      var href = (link.getAttribute('href') || '').trim().toLowerCase();
      if (href && !href.startsWith('javascript:')) setMenuOpen(false);
    });

    document.addEventListener('click', function(event) {
      if (headerNav.classList.contains('mobile-open') &&
          !headerNav.contains(event.target) && !mobileBtn.contains(event.target)) {
        setMenuOpen(false);
      }
    });

    document.addEventListener('keydown', function(event) {
      if (event.key === 'Escape' && headerNav.classList.contains('mobile-open')) {
        setMenuOpen(false);
        mobileBtn.focus();
      }
    });

    window.addEventListener('resize', function() {
      if (window.innerWidth > 1150) setMenuOpen(false);
    });
  }

  /* Give wide data tables a contained touch-scroll region without changing cells. */
  document.querySelectorAll('table').forEach(function(table) {
    if (table.closest('.table-responsive, .table-scroll, [data-table-scroll]')) return;
    var wrapper = document.createElement('div');
    wrapper.className = 'table-responsive';
    wrapper.setAttribute('role', 'region');
    wrapper.setAttribute('aria-label', 'Scrollable table');
    wrapper.setAttribute('tabindex', '0');
    table.parentNode.insertBefore(wrapper, table);
    wrapper.appendChild(table);
  });
});
</script>

<style>
/* ==========================================================================
   SUPER-PREMIUM ICONIC LIGHT MODE DESIGN SYSTEM
   ========================================================================== */
body.light-mode {
  background: #f8fafc !important;
  background-image: 
    radial-gradient(at 0% 0%, rgba(99, 102, 241, 0.08) 0px, transparent 50%),
    radial-gradient(at 100% 0%, rgba(236, 72, 153, 0.06) 0px, transparent 50%),
    radial-gradient(at 50% 100%, rgba(56, 189, 248, 0.06) 0px, transparent 50%) !important;
  background-attachment: fixed !important;
  color: #0f172a !important;
}

/* Iconic Light Header */
body.light-mode .site-header {
  background: rgba(255, 255, 255, 0.85) !important;
  backdrop-filter: blur(20px) saturate(180%) !important;
  -webkit-backdrop-filter: blur(20px) saturate(180%) !important;
  border-bottom: 1px solid rgba(226, 232, 240, 0.8) !important;
  box-shadow: 0 4px 25px -5px rgba(15, 23, 42, 0.05), 0 1px 3px rgba(0, 0, 0, 0.02) !important;
}

body.light-mode .logo-brand span {
  color: #0f172a !important;
}

body.light-mode .site-header nav a {
  color: #475569 !important;
  font-weight: 600 !important;
}

body.light-mode .site-header nav a:hover {
  background: rgba(99, 102, 241, 0.08) !important;
  color: #4f46e5 !important;
  box-shadow: 0 2px 8px rgba(99, 102, 241, 0.12) !important;
}
body.light-mode .site-header nav a.btn-header-glow,
body.light-mode .site-header nav a.btn-header-glow:hover {
  color: #ffffff !important;
  background: #4f46e5 !important;
}

/* Premium Light Mode Cards, Sections & Panels */
body.light-mode .card,
body.light-mode .form-card,
body.light-mode .glass-card,
body.light-mode .package-card,
body.light-mode .packages-hero-container,
body.light-mode div[style*="background: #1e293b"],
body.light-mode div[style*="background:#1e293b"],
body.light-mode div[style*="background:rgba(30,41,59"],
body.light-mode div[style*="background: rgba(30, 41, 59"],
body.light-mode div[style*="background: #0f172a"],
body.light-mode div[style*="background:#0f172a"],
body.light-mode div[style*="background:rgba(15,23,42"],
body.light-mode div[style*="background: rgba(15,23,42"],
body.light-mode div[style*="background: rgba(15, 23, 42"],
body.light-mode div[style*="background:rgba(11,15,25"],
body.light-mode div[style*="background: rgba(11, 15, 25"],
body.light-mode section[style*="background"],
body.light-mode .pkg-toolbar,
body.light-mode .telemetry-chip,
body.light-mode .modal-content {
  background: rgba(255, 255, 255, 0.96) !important;
  backdrop-filter: blur(16px) !important;
  color: #0f172a !important;
  border: 1px solid rgba(203, 213, 225, 0.9) !important;
  box-shadow: 0 10px 30px -5px rgba(15, 23, 42, 0.07), 0 4px 12px rgba(15, 23, 42, 0.03) !important;
  border-radius: 20px !important;
}

body.light-mode .packages-hero-container {
  border-radius: 0 !important;
  background: linear-gradient(180deg, #eef2ff 0%, #f8fafc 100%) !important;
}

body.light-mode .card:hover {
  transform: none !important;
  border-color: rgba(99, 102, 241, 0.45) !important;
  box-shadow: 0 12px 30px -5px rgba(99, 102, 241, 0.15), 0 4px 12px rgba(15, 23, 42, 0.04) !important;
}

/* Light Mode Typography & Accents — eliminate invisible white-on-white text */
body.light-mode h1,
body.light-mode h2,
body.light-mode h3,
body.light-mode h4,
body.light-mode h5,
body.light-mode h6,
body.light-mode strong,
body.light-mode li,
body.light-mode [style*="color:#fff"]:not(.btn):not(.btn-header-glow):not(.logo-badge):not([style*="linear-gradient"]):not(#mknetAssistantToggle):not(#mknetAssistantHead *):not(.mknet-msg-user):not(.mknet-chat-action-btn),
body.light-mode [style*="color: #fff"]:not(.btn):not(.btn-header-glow):not(.logo-badge):not([style*="linear-gradient"]):not(#mknetAssistantToggle):not(#mknetAssistantHead *):not(.mknet-msg-user):not(.mknet-chat-action-btn),
body.light-mode [style*="color:#ffffff"]:not(.btn):not(.btn-header-glow):not(.logo-badge):not([style*="linear-gradient"]):not(#mknetAssistantToggle):not(#mknetAssistantHead *),
body.light-mode [style*="color: #ffffff"]:not(.btn):not(.btn-header-glow):not(.logo-badge):not([style*="linear-gradient"]):not(#mknetAssistantToggle):not(#mknetAssistantHead *),
body.light-mode [style*="color:#f8fafc"],
body.light-mode [style*="color: #f8fafc"],
body.light-mode [style*="color:#f1f5f9"],
body.light-mode [style*="color: #f1f5f9"],
body.light-mode [style*="color:#e2e8f0"],
body.light-mode [style*="color: #e2e8f0"],
body.light-mode [style*="color:#cbd5e1"],
body.light-mode [style*="color: #cbd5e1"] {
  color: #0f172a !important;
}

body.light-mode p,
body.light-mode label,
body.light-mode small,
body.light-mode [style*="color:#94a3b8"],
body.light-mode [style*="color: #94a3b8"],
body.light-mode [style*="color:#64748b"],
body.light-mode [style*="color: #64748b"] {
  color: #475569 !important;
}

body.light-mode span[style*="color: #a5b4fc"],
body.light-mode div[style*="color: #a5b4fc"],
body.light-mode [style*="color:#a5b4fc"],
body.light-mode [style*="color: #818cf8"],
body.light-mode [style*="color:#818cf8"] {
  color: #4338ca !important;
  font-weight: 700 !important;
}
body.light-mode [style*="color:#34d399"],
body.light-mode [style*="color: #34d399"],
body.light-mode [style*="color:#6ee7b7"],
body.light-mode [style*="color: #6ee7b7"] {
  color: #047857 !important;
}
body.light-mode [style*="color:#38bdf8"],
body.light-mode [style*="color: #38bdf8"] {
  color: #0369a1 !important;
}
body.light-mode [style*="color:#fbbf24"],
body.light-mode [style*="color: #fbbf24"] {
  color: #b45309 !important;
}
body.light-mode [style*="color:#f472b6"],
body.light-mode [style*="color: #f472b6"] {
  color: #be185d !important;
}
body.light-mode [style*="color:#fca5a5"],
body.light-mode [style*="color: #fca5a5"] {
  color: #b91c1c !important;
}

body.light-mode .mobile-nav-toggle {
  background: rgba(99, 102, 241, 0.12) !important;
  border-color: rgba(99, 102, 241, 0.35) !important;
  color: #4338ca !important;
}

body.light-mode footer,
body.light-mode .site-footer {
  background: #ffffff !important;
  color: #475569 !important;
  border-top: 1px solid rgba(203, 213, 225, 0.9) !important;
}

body.light-mode table th,
body.light-mode .table th {
  background: #f1f5f9 !important;
  color: #334155 !important;
  border-bottom-color: #cbd5e1 !important;
}

body.light-mode table td,
body.light-mode .table td {
  color: #1e293b !important;
  border-bottom-color: #e2e8f0 !important;
}

body.light-mode .table-responsive {
  background: #ffffff !important;
  border-color: #cbd5e1 !important;
}

body.light-mode .btn-secondary {
  background: #e2e8f0 !important;
  color: #0f172a !important;
  border: 1px solid #cbd5e1 !important;
}

/* Light Mode Form Elements & Inputs */
body.light-mode input, 
body.light-mode select, 
body.light-mode textarea {
  background: #ffffff !important;
  color: #0f172a !important;
  border: 1.5px solid #cbd5e1 !important;
  box-shadow: 0 2px 6px rgba(15, 23, 42, 0.03) !important;
}

body.light-mode input:focus, 
body.light-mode select:focus, 
body.light-mode textarea:focus {
  border-color: #6366f1 !important;
  box-shadow: 0 0 0 4px rgba(99, 102, 241, 0.15) !important;
}

/* Light Mode Dropdown Menu */
body.light-mode .dropdown-content {
  background: rgba(255, 255, 255, 0.96) !important;
  backdrop-filter: blur(20px) !important;
  border: 1px solid rgba(226, 232, 240, 0.9) !important;
  box-shadow: 0 20px 40px -5px rgba(15, 23, 42, 0.12) !important;
  border-radius: 16px !important;
}

body.light-mode .dropdown-content a {
  color: #334155 !important;
}

body.light-mode .dropdown-content a:hover {
  background: linear-gradient(135deg, rgba(99, 102, 241, 0.08), rgba(139, 92, 246, 0.08)) !important;
  color: #4f46e5 !important;
}

body.light-mode #siteThemeToggleBtn {
  background: rgba(99, 102, 241, 0.1) !important;
  border: 1px solid rgba(99, 102, 241, 0.25) !important;
  color: #4f46e5 !important;
  box-shadow: 0 2px 8px rgba(99, 102, 241, 0.12) !important;
}
</style>

<script>
(function() {
  var btn = document.getElementById('siteThemeToggleBtn');
  var txt = document.getElementById('siteThemeBtnText');
  var icon = btn ? btn.querySelector('i') : null;

  function applyTheme(theme) {
    if (theme === 'light') {
      document.body.classList.add('light-mode');
      if (txt) txt.textContent = 'Light';
      if (icon) icon.className = 'fa-solid fa-sun';
      if (btn) btn.style.color = '#eab308';
    } else {
      document.body.classList.remove('light-mode');
      if (txt) txt.textContent = 'Dark';
      if (icon) icon.className = 'fa-solid fa-moon';
      if (btn) btn.style.color = '#cbd5e1';
    }
  }

  var savedTheme = localStorage.getItem('mknet_theme') || 'dark';
  applyTheme(savedTheme);

  if (btn) {
    btn.addEventListener('click', function() {
      var current = document.body.classList.contains('light-mode') ? 'light' : 'dark';
      var next = current === 'light' ? 'dark' : 'light';
      localStorage.setItem('mknet_theme', next);
      applyTheme(next);
    });
  }
})();
</script>

<main class="container" style="min-height: 80vh;">
