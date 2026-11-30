<?php
require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../includes/lib/AdminAuth.php';
error_reporting(E_ALL & ~E_NOTICE & ~E_WARNING & ~E_DEPRECATED);
ini_set('display_errors', '0');

$currentAdmin = $currentAdmin ?? AdminAuth::requireAdmin($pdo);

// Invalidate session if admin password was reset or changed after session was issued (Scenario C)
if (!empty($_SESSION['admin_id']) && !empty($_SESSION['admin_hash_sig'])) {
    try {
        $admSigStmt = $pdo->prepare("SELECT password FROM admins WHERE id = ?");
        $admSigStmt->execute([(int)$_SESSION['admin_id']]);
        $currentAdmHash = (string)$admSigStmt->fetchColumn();
        $currentAdmSig = substr(hash('sha256', $currentAdmHash), 0, 16);
        if (!hash_equals((string)$_SESSION['admin_hash_sig'], $currentAdmSig)) {
            session_destroy();
            header("Location: " . base_url('admin/login.php?msg=session_revoked'));
            exit;
        }
    } catch (Throwable $eSig) {}
}

$adminName = (string)($currentAdmin['username'] ?? ($_SESSION['admin_name'] ?? $_SESSION['admin_user'] ?? 'Admin'));
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0, shrink-to-fit=no">
  <meta name="robots" content="noindex, nofollow">
  <meta name="description" content="MK Net ISP Administrative Portal - Internal Control Center">
  <title>MK Net ISP — Admin Panel Control Center</title>
  <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
  <link rel="stylesheet" href="<?= base_url('admin/style.css?v=20261126-05') ?>">
  <style>
    /* Critical layout shell */
    body { margin: 0; background: #0b0f17; color: #f1f5f9; font-family: 'Plus Jakarta Sans', system-ui, -apple-system, sans-serif; display: flex; min-height: 100vh; }
    .admin-layout { display: flex; width: 100%; min-height: 100vh; }
    .admin-main-wrapper { flex: 1; margin-left: 260px; display: flex; flex-direction: column; min-height: 100vh; transition: margin-left 0.2s ease; }
    @media (max-width: 992px) {
      .admin-main-wrapper { margin-left: 0; width: 100%; max-width: 100%; }
      .sidebar { transform: translateX(-100%); }
      .sidebar.active { transform: translateX(0); }
    }
    .top-navbar { height: 64px; background: #111827; border-bottom: 1px solid rgba(255, 255, 255, 0.08); display: flex; align-items: center; justify-content: space-between; padding: 0 24px; position: sticky; top: 0; z-index: 90; }
  </style>
</head>
<body>

<div class="admin-layout">

<?php include __DIR__ . '/sidebar.php'; ?>
  <button class="sidebar-backdrop" id="sidebarBackdrop" type="button" aria-label="Close navigation" tabindex="-1"></button>

<div class="admin-main-wrapper">
  <!-- Top Navigation Header -->
  <header class="top-navbar">
    <div style="display: flex; align-items: center; gap: 14px;">
      <button id="menuBtn" type="button" aria-controls="mknetAdminSidebar" aria-expanded="false" class="adm-nav-btn">
        <i class="fa-solid fa-bars"></i> <span>Menu</span>
      </button>
      <div style="display: flex; align-items: center; gap: 10px;">
        <h2 style="margin: 0; font-size: 1.05rem; font-weight: 700; letter-spacing: -0.01em;">MK Net Console</h2>
        <span class="adm-env-pill">NOC</span>
      </div>
    </div>

    <div style="display: flex; align-items: center; gap: 10px;">
      <button id="darkModeBtn" type="button" class="adm-nav-btn">
        <i class="fa-solid fa-moon"></i> <span>Dark</span>
      </button>

      <div class="adm-user-chip">
        <div class="adm-user-avatar">
          <?= strtoupper(substr($adminName, 0, 1)) ?>
        </div>
        <span style="font-weight: 600; font-size: 0.85rem;"><?= h($adminName) ?></span>
      </div>

      <a href="logout.php" class="adm-logout-btn" title="Logout" aria-label="Logout">
        <i class="fa-solid fa-arrow-right-from-bracket"></i>
      </a>
    </div>
  </header>

  <main style="flex: 1; padding: 24px;">

<script>
(function() {
  var darkBtn = document.getElementById('darkModeBtn');
  var menuBtn = document.getElementById('menuBtn');
  var sidebar = document.querySelector('.sidebar');
  var backdrop = document.getElementById('sidebarBackdrop');

  function setSidebarOpen(open) {
    if (!sidebar) return;
    var isMobile = window.matchMedia('(max-width: 992px)').matches;
    if (isMobile) {
      sidebar.classList.toggle('active', open);
      document.body.classList.toggle('sidebar-open', open);
    } else {
      document.body.classList.toggle('sidebar-collapsed', !open);
    }
    if (menuBtn) menuBtn.setAttribute('aria-expanded', open ? 'true' : 'false');
  }

  if (menuBtn && sidebar) {
    menuBtn.addEventListener('click', function() {
      var isMobile = window.matchMedia('(max-width: 992px)').matches;
      var currentlyOpen = isMobile
        ? sidebar.classList.contains('active')
        : !document.body.classList.contains('sidebar-collapsed');
      setSidebarOpen(!currentlyOpen);
    });
    if (backdrop) backdrop.addEventListener('click', function() { setSidebarOpen(false); });
    sidebar.addEventListener('click', function(event) {
      if (event.target.closest('a')) setSidebarOpen(false);
    });
    document.addEventListener('keydown', function(event) {
      if (event.key === 'Escape') setSidebarOpen(false);
    });
    window.addEventListener('resize', function() {
      if (window.innerWidth > 992) {
        sidebar.classList.remove('active');
        document.body.classList.remove('sidebar-open');
        menuBtn.setAttribute('aria-expanded', 'false');
      }
    });
  }

  function setAdminTheme(theme) {
    if (theme === 'light') {
      document.body.classList.add('light-mode');
      if (darkBtn) darkBtn.innerHTML = '<i class="fa-solid fa-sun"></i> <span>Light</span>';
    } else {
      document.body.classList.remove('light-mode');
      if (darkBtn) darkBtn.innerHTML = '<i class="fa-solid fa-moon"></i> <span>Dark</span>';
    }
  }

  var saved = localStorage.getItem('mknet_admin_theme') || 'dark';
  setAdminTheme(saved);

  if (darkBtn) {
    darkBtn.addEventListener('click', function() {
      var isLight = document.body.classList.contains('light-mode');
      var next = isLight ? 'dark' : 'light';
      setAdminTheme(next);
      localStorage.setItem('mknet_admin_theme', next);
    });
  }
})();
</script>
