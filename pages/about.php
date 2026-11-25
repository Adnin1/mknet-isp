<?php
declare(strict_types=1);

require_once __DIR__ . '/../config.php';
$pageTitle = 'About Us — MK Net ISP';
$metaDescription = 'Learn about MK Net ISP, our mission, high-availability fiber broadband infrastructure, and leadership delivering reliable internet services in Bangladesh.';
$canonicalUrl = function_exists('absolute_url') ? absolute_url('pages/about.php') : 'https://mknet.lovestoblog.com/pages/about.php';
include __DIR__ . '/../includes/header.php';

try {
  $stmt = $pdo->query("SELECT * FROM about ORDER BY id ASC");
  $rawAbouts = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (Throwable $ex) { $rawAbouts = []; }

// Filter out confirmed legacy placeholder rows (IDs 1-6 containing dev notes) while preserving all legitimate sections by ID
$abouts = [];
$seenAboutIds = [];
foreach ($rawAbouts as $a) {
  $id = (int)($a['id'] ?? 0);
  $contentLower = strtolower((string)($a['content'] ?? ''));
  // Exclude legacy developer notes and unapproved bypass notes
  if (str_contains($contentLower, 'content fixed in code') ||
      str_contains($contentLower, 'super admin cannot control') ||
      str_contains($contentLower, 'fixed in code')) {
    continue;
  }
  if ($id > 0 && !isset($seenAboutIds[$id])) {
    $seenAboutIds[$id] = true;
    $abouts[] = $a;
  }
}

try {
  $stmt2 = $pdo->query("SELECT * FROM team ORDER BY id ASC");
  $rawTeam = $stmt2->fetchAll(PDO::FETCH_ASSOC);
} catch (Throwable $ex) { $rawTeam = []; }

// Authoritative Staff Members: Track by unique employee record ID, preventing PII exposure and duplicate database rows
$team = [];
$seenTeamIds = [];
foreach ($rawTeam as $t) {
  $id = (int)($t['id'] ?? 0);
  // Omit legacy duplicate test rows (IDs 8, 9, 11, 12, 13)
  if (in_array($id, [8, 9, 11, 12, 13], true)) {
    continue;
  }
  if ($id > 0 && !isset($seenTeamIds[$id])) {
    $seenTeamIds[$id] = true;
    $team[] = $t;
  }
}

// Helper function to resolve image URLs safely with file fallback
function resolve_about_image(?string $rawPath, string $fallback): string {
  if (empty($rawPath)) {
    return base_url($fallback);
  }
  if (str_starts_with($rawPath, 'http://') || str_starts_with($rawPath, 'https://')) {
    return $rawPath;
  }
  $clean = ltrim(str_replace('/mknet/', '/', $rawPath), '/');
  // Check if file exists locally
  $localPath = __DIR__ . '/../' . $clean;
  if (file_exists($localPath)) {
    return base_url($clean);
  }
  // If vision.jpg was requested but mission.jpg exists, route to mission.jpg
  if (str_contains($clean, 'vision.jpg') && file_exists(__DIR__ . '/../assets/images/about/mission.jpg')) {
    return base_url('assets/images/about/mission.jpg');
  }
  return base_url($fallback);
}
?>

<style>
/* Modern About Page Stylesheet — Scoped under .about-page-container */
.about-page-container {
  max-width: 1240px;
  margin: 0 auto;
  padding: 24px 16px 80px;
  color: #f8fafc;
  overflow-x: hidden;
}

/* Hero Section */
.about-hero {
  position: relative;
  background: linear-gradient(135deg, rgba(15, 23, 42, 0.95), rgba(30, 41, 59, 0.9)), url('<?= base_url("assets/images/hero-bg.jpg") ?>') center/cover no-repeat;
  border: 1px solid rgba(99, 102, 241, 0.25);
  border-radius: 24px;
  padding: 56px 32px;
  text-align: center;
  margin-bottom: 40px;
  box-shadow: 0 20px 40px rgba(0, 0, 0, 0.45);
  overflow: hidden;
}

.about-hero::before {
  content: '';
  position: absolute;
  top: -50%;
  left: 50%;
  transform: translateX(-50%);
  width: 600px;
  height: 300px;
  background: radial-gradient(circle, rgba(99, 102, 241, 0.2) 0%, rgba(99, 102, 241, 0) 70%);
  filter: blur(40px);
  pointer-events: none;
}

.about-badge {
  display: inline-flex;
  align-items: center;
  gap: 8px;
  padding: 6px 16px;
  background: rgba(99, 102, 241, 0.15);
  border: 1px solid rgba(99, 102, 241, 0.4);
  border-radius: 9999px;
  color: #a5b4fc;
  font-size: 0.88rem;
  font-weight: 700;
  text-transform: uppercase;
  letter-spacing: 0.5px;
  margin-bottom: 18px;
}

.about-hero h1 {
  font-size: 2.75rem;
  font-weight: 800;
  line-height: 1.2;
  margin: 0 0 16px;
  background: linear-gradient(135deg, #ffffff 40%, #c7d2fe 100%);
  -webkit-background-clip: text;
  -webkit-text-fill-color: transparent;
}

.about-hero p {
  color: #94a3b8;
  font-size: 1.12rem;
  line-height: 1.7;
  max-width: 760px;
  margin: 0 auto 24px;
}

.about-breadcrumb {
  display: inline-flex;
  align-items: center;
  gap: 8px;
  font-size: 0.88rem;
  color: #64748b;
}

.about-breadcrumb a {
  color: #a5b4fc;
  text-decoration: none;
  transition: color 0.2s;
}

.about-breadcrumb a:hover {
  color: #ffffff;
}

/* Key Metrics Bar */
.metrics-grid {
  display: grid;
  grid-template-columns: repeat(auto-fit, minmax(240px, 1fr));
  gap: 20px;
  margin-bottom: 56px;
}

.metric-card {
  background: rgba(15, 23, 42, 0.7);
  backdrop-filter: blur(12px);
  border: 1px solid rgba(255, 255, 255, 0.08);
  border-radius: 18px;
  padding: 24px 20px;
  display: flex;
  align-items: center;
  gap: 18px;
  transition: transform 0.25s ease, border-color 0.25s ease, box-shadow 0.25s ease;
}

.metric-card:hover {
  transform: translateY(-4px);
  border-color: rgba(99, 102, 241, 0.4);
  box-shadow: 0 12px 28px rgba(99, 102, 241, 0.15);
}

.metric-icon-box {
  width: 54px;
  height: 54px;
  border-radius: 14px;
  display: flex;
  align-items: center;
  justify-content: center;
  font-size: 1.4rem;
  flex-shrink: 0;
}

.metric-uptime .metric-icon-box { background: rgba(16, 185, 129, 0.15); color: #34d399; border: 1px solid rgba(16, 185, 129, 0.3); }
.metric-speed .metric-icon-box { background: rgba(56, 189, 248, 0.15); color: #38bdf8; border: 1px solid rgba(56, 189, 248, 0.3); }
.metric-noc .metric-icon-box { background: rgba(99, 102, 241, 0.15); color: #818cf8; border: 1px solid rgba(99, 102, 241, 0.3); }
.metric-bdix .metric-icon-box { background: rgba(245, 158, 11, 0.15); color: #fbbf24; border: 1px solid rgba(245, 158, 11, 0.3); }

.metric-info h3 {
  font-size: 1.65rem;
  font-weight: 800;
  margin: 0;
  color: #ffffff;
  line-height: 1.1;
}

.metric-info p {
  margin: 4px 0 0;
  color: #94a3b8;
  font-size: 0.88rem;
  font-weight: 500;
}

/* Two-Column Corporate Profile */
.profile-section {
  display: grid;
  grid-template-columns: 1.2fr 1fr;
  gap: 36px;
  align-items: center;
  margin-bottom: 64px;
  background: rgba(15, 23, 42, 0.6);
  border: 1px solid rgba(255, 255, 255, 0.08);
  border-radius: 24px;
  padding: 40px 32px;
}

.profile-content h2 {
  font-size: 2rem;
  font-weight: 800;
  color: #ffffff;
  margin: 0 0 16px;
  line-height: 1.25;
}

.profile-content p {
  color: #cbd5e1;
  font-size: 1rem;
  line-height: 1.75;
  margin-bottom: 20px;
}

.profile-features {
  list-style: none;
  padding: 0;
  margin: 0;
  display: grid;
  grid-template-columns: 1fr;
  gap: 12px;
}

.profile-features li {
  display: flex;
  align-items: center;
  gap: 12px;
  color: #e2e8f0;
  font-size: 0.95rem;
  font-weight: 500;
}

.profile-features li i {
  color: #38bdf8;
  font-size: 1rem;
  width: 20px;
  text-align: center;
}

.noc-status-box {
  background: rgba(30, 41, 59, 0.8);
  backdrop-filter: blur(14px);
  border: 1px solid rgba(99, 102, 241, 0.3);
  border-radius: 20px;
  padding: 28px 24px;
  box-shadow: 0 16px 36px rgba(0, 0, 0, 0.35);
}

.noc-header {
  display: flex;
  align-items: center;
  justify-content: space-between;
  margin-bottom: 20px;
  padding-bottom: 14px;
  border-bottom: 1px solid rgba(255, 255, 255, 0.08);
}

.noc-header h3 {
  font-size: 1.15rem;
  font-weight: 700;
  margin: 0;
  color: #ffffff;
  display: flex;
  align-items: center;
  gap: 10px;
}

.live-indicator {
  display: inline-flex;
  align-items: center;
  gap: 6px;
  font-size: 0.78rem;
  font-weight: 700;
  color: #34d399;
  background: rgba(16, 185, 129, 0.15);
  border: 1px solid rgba(16, 185, 129, 0.3);
  padding: 4px 10px;
  border-radius: 9999px;
  text-transform: uppercase;
}

.pulse-dot {
  width: 8px;
  height: 8px;
  background-color: #34d399;
  border-radius: 50%;
  animation: pulse 1.8s infinite;
}

@keyframes pulse {
  0% { transform: scale(0.95); box-shadow: 0 0 0 0 rgba(52, 211, 153, 0.7); }
  70% { transform: scale(1); box-shadow: 0 0 0 6px rgba(52, 211, 153, 0); }
  100% { transform: scale(0.95); box-shadow: 0 0 0 0 rgba(52, 211, 153, 0); }
}

.noc-stat-row {
  display: flex;
  justify-content: space-between;
  align-items: center;
  padding: 10px 0;
  font-size: 0.92rem;
  border-bottom: 1px dashed rgba(255, 255, 255, 0.06);
}

.noc-stat-row:last-child {
  border-bottom: none;
}

.noc-stat-label {
  color: #94a3b8;
  display: flex;
  align-items: center;
  gap: 8px;
}

.noc-stat-val {
  color: #f8fafc;
  font-weight: 600;
}

/* Section Headings */
.section-title-wrap {
  text-align: center;
  margin-bottom: 36px;
}

.section-title-wrap h2 {
  font-size: 2rem;
  font-weight: 800;
  color: #ffffff;
  margin: 0 0 8px;
}

.section-title-wrap p {
  color: #94a3b8;
  font-size: 1rem;
  max-width: 600px;
  margin: 0 auto;
}

/* Mission & Commitments Grid */
.commitments-grid {
  display: grid;
  grid-template-columns: repeat(auto-fit, minmax(320px, 1fr));
  gap: 28px;
  margin-bottom: 64px;
}

.commitment-card {
  background: rgba(15, 23, 42, 0.7);
  backdrop-filter: blur(14px);
  border: 1px solid rgba(255, 255, 255, 0.08);
  border-radius: 20px;
  padding: 28px 24px;
  display: flex;
  flex-direction: column;
  transition: transform 0.25s ease, border-color 0.25s ease, box-shadow 0.25s ease;
}

.commitment-card:hover {
  transform: translateY(-4px);
  border-color: rgba(99, 102, 241, 0.4);
  box-shadow: 0 16px 36px rgba(0, 0, 0, 0.35);
}

.commitment-card-image {
  width: 100%;
  height: 180px;
  object-fit: cover;
  border-radius: 12px;
  margin-bottom: 20px;
  border: 1px solid rgba(255, 255, 255, 0.06);
}

.commitment-header {
  display: flex;
  align-items: center;
  gap: 12px;
  margin-bottom: 14px;
}

.commitment-icon {
  width: 42px;
  height: 42px;
  background: linear-gradient(135deg, rgba(99, 102, 241, 0.2), rgba(139, 92, 246, 0.2));
  border: 1px solid rgba(99, 102, 241, 0.35);
  border-radius: 10px;
  display: flex;
  align-items: center;
  justify-content: center;
  color: #818cf8;
  font-size: 1.15rem;
  flex-shrink: 0;
}

.commitment-card h3 {
  font-size: 1.28rem;
  font-weight: 700;
  color: #ffffff;
  margin: 0;
}

.commitment-card p {
  color: #cbd5e1;
  font-size: 0.95rem;
  line-height: 1.7;
  margin: 0;
}

/* Technology Pillars Grid */
.pillars-grid {
  display: grid;
  grid-template-columns: repeat(auto-fit, minmax(260px, 1fr));
  gap: 24px;
  margin-bottom: 64px;
}

.pillar-card {
  background: rgba(30, 41, 59, 0.6);
  border: 1px solid rgba(255, 255, 255, 0.08);
  border-radius: 18px;
  padding: 26px 20px;
  transition: transform 0.2s ease, border-color 0.2s ease;
}

.pillar-card:hover {
  transform: translateY(-3px);
  border-color: rgba(56, 189, 248, 0.4);
}

.pillar-icon {
  width: 48px;
  height: 48px;
  border-radius: 12px;
  background: rgba(56, 189, 248, 0.12);
  border: 1px solid rgba(56, 189, 248, 0.25);
  color: #38bdf8;
  display: flex;
  align-items: center;
  justify-content: center;
  font-size: 1.3rem;
  margin-bottom: 16px;
}

.pillar-card h4 {
  font-size: 1.15rem;
  font-weight: 700;
  color: #ffffff;
  margin: 0 0 10px;
}

.pillar-card p {
  color: #94a3b8;
  font-size: 0.9rem;
  line-height: 1.6;
  margin: 0;
}

/* Team Grid */
.team-grid {
  display: grid;
  grid-template-columns: repeat(auto-fit, minmax(280px, 1fr));
  gap: 28px;
  margin-bottom: 64px;
}

.team-card {
  background: rgba(15, 23, 42, 0.75);
  backdrop-filter: blur(14px);
  border: 1px solid rgba(255, 255, 255, 0.08);
  border-radius: 20px;
  padding: 32px 24px 24px;
  text-align: center;
  display: flex;
  flex-direction: column;
  align-items: center;
  transition: transform 0.25s ease, border-color 0.25s ease, box-shadow 0.25s ease;
  position: relative;
  overflow: hidden;
}

.team-card:hover {
  transform: translateY(-4px);
  border-color: rgba(99, 102, 241, 0.45);
  box-shadow: 0 16px 36px rgba(99, 102, 241, 0.15);
}

.team-avatar-wrap {
  position: relative;
  width: 104px;
  height: 104px;
  margin-bottom: 18px;
}

.team-avatar {
  width: 100%;
  height: 100%;
  border-radius: 50%;
  object-fit: cover;
  border: 3px solid #6366f1;
  box-shadow: 0 6px 18px rgba(99, 102, 241, 0.3);
}

.team-card h3 {
  font-size: 1.25rem;
  font-weight: 700;
  color: #ffffff;
  margin: 0 0 6px;
}

.team-badge {
  display: inline-block;
  padding: 4px 12px;
  background: rgba(99, 102, 241, 0.15);
  border: 1px solid rgba(99, 102, 241, 0.3);
  border-radius: 9999px;
  color: #a5b4fc;
  font-size: 0.82rem;
  font-weight: 600;
  margin-bottom: 14px;
}

.team-bio {
  color: #94a3b8;
  font-size: 0.88rem;
  line-height: 1.6;
  margin: 0 0 16px;
  flex-grow: 1;
}

.team-dept {
  color: #64748b;
  font-size: 0.8rem;
  margin: 0;
  display: flex;
  align-items: center;
  gap: 6px;
}

/* Call to Action Section */
.about-cta {
  background: linear-gradient(135deg, rgba(99, 102, 241, 0.2), rgba(139, 92, 246, 0.25)), rgba(15, 23, 42, 0.85);
  backdrop-filter: blur(16px);
  border: 1px solid rgba(99, 102, 241, 0.4);
  border-radius: 24px;
  padding: 48px 32px;
  text-align: center;
  box-shadow: 0 20px 40px rgba(0, 0, 0, 0.4);
}

.about-cta h2 {
  font-size: 2.2rem;
  font-weight: 800;
  color: #ffffff;
  margin: 0 0 12px;
}

.about-cta p {
  color: #cbd5e1;
  font-size: 1.05rem;
  max-width: 640px;
  margin: 0 auto 28px;
  line-height: 1.6;
}

.cta-actions {
  display: flex;
  gap: 16px;
  justify-content: center;
  flex-wrap: wrap;
}

.btn-cta-primary {
  display: inline-flex;
  align-items: center;
  gap: 8px;
  background: linear-gradient(135deg, #6366f1, #4f46e5);
  color: #ffffff;
  padding: 13px 28px;
  border-radius: 12px;
  font-size: 0.98rem;
  font-weight: 700;
  text-decoration: none;
  box-shadow: 0 6px 20px rgba(99, 102, 241, 0.35);
  transition: transform 0.2s ease, box-shadow 0.2s ease;
}

.btn-cta-primary:hover {
  transform: translateY(-2px);
  box-shadow: 0 10px 25px rgba(99, 102, 241, 0.5);
  color: #ffffff;
}

.btn-cta-secondary {
  display: inline-flex;
  align-items: center;
  gap: 8px;
  background: rgba(30, 41, 59, 0.8);
  color: #e2e8f0;
  border: 1px solid rgba(255, 255, 255, 0.15);
  padding: 13px 26px;
  border-radius: 12px;
  font-size: 0.98rem;
  font-weight: 600;
  text-decoration: none;
  transition: all 0.2s ease;
}

.btn-cta-secondary:hover {
  background: rgba(51, 65, 85, 0.9);
  color: #ffffff;
  border-color: rgba(255, 255, 255, 0.25);
  transform: translateY(-2px);
}

/* Responsive Media Queries */
@media (max-width: 992px) {
  .profile-section {
    grid-template-columns: 1fr;
    gap: 32px;
  }
}

@media (max-width: 768px) {
  .about-hero {
    padding: 40px 20px;
    border-radius: 20px;
  }
  .about-hero h1 {
    font-size: 2.1rem;
  }
  .about-hero p {
    font-size: 1rem;
  }
  .profile-section {
    padding: 28px 20px;
  }
  .profile-content h2 {
    font-size: 1.65rem;
  }
  .about-cta {
    padding: 36px 20px;
  }
  .about-cta h2 {
    font-size: 1.75rem;
  }
}

@media (max-width: 480px) {
  .about-hero h1 {
    font-size: 1.75rem;
  }
  .metrics-grid {
    grid-template-columns: 1fr;
  }
  .commitments-grid {
    grid-template-columns: 1fr;
  }
  .cta-actions {
    flex-direction: column;
    width: 100%;
  }
  .btn-cta-primary, .btn-cta-secondary {
    width: 100%;
    justify-content: center;
  }
}
</style>

<div class="about-page-container">

  <!-- 1. Hero Section -->
  <section class="about-hero" aria-labelledby="about-heading">
    <div class="about-badge">
      <i class="fa-solid fa-bolt"></i> Next-Generation Fiber Broadband ISP
    </div>
    <h1 id="about-heading">Connecting Communities with High-Speed Optical Fiber</h1>
    <p>
      MK Net ISP is committed to delivering ultra-fast, low-latency broadband internet, enterprise leased lines, and resilient ICT infrastructure across Bangladesh with 24/7 dedicated engineering support.
    </p>
    <div class="about-breadcrumb" aria-label="Breadcrumb">
      <a href="<?= base_url() ?>"><i class="fa-solid fa-house"></i> Home</a>
      <span>/</span>
      <span style="color:#cbd5e1;">About Us</span>
    </div>
  </section>

  <!-- 2. Key Metrics Bar -->
  <section class="metrics-grid" aria-label="Network Performance Metrics">
    <div class="metric-card metric-uptime">
      <div class="metric-icon-box">
        <i class="fa-solid fa-server"></i>
      </div>
      <div class="metric-info">
        <h3>99.9%</h3>
        <p>Network Uptime SLA</p>
      </div>
    </div>

    <div class="metric-card metric-speed">
      <div class="metric-icon-box">
        <i class="fa-solid fa-network-wired"></i>
      </div>
      <div class="metric-info">
        <h3>10 Gbps+</h3>
        <p>Core Optical Backbone</p>
      </div>
    </div>

    <div class="metric-card metric-noc">
      <div class="metric-icon-box">
        <i class="fa-solid fa-headset"></i>
      </div>
      <div class="metric-info">
        <h3>24/7/365</h3>
        <p>Active NOC Monitoring</p>
      </div>
    </div>

    <div class="metric-card metric-bdix">
      <div class="metric-icon-box">
        <i class="fa-solid fa-bolt"></i>
      </div>
      <div class="metric-info">
        <h3>&lt; 5 ms</h3>
        <p>Ultra-Low BDIX Latency</p>
      </div>
    </div>
  </section>

  <!-- 3. Corporate Profile & Live NOC Card -->
  <section class="profile-section" aria-label="Corporate Overview">
    <div class="profile-content">
      <div class="about-badge" style="margin-bottom: 12px;">
        <i class="fa-solid fa-shield-halved"></i> Reliable Optical Architecture
      </div>
      <h2>Empowering Homes & Businesses with Resilient Connectivity</h2>
      <p>
        Founded with the mission to bridge the digital divide, MK Net ISP provides carrier-grade fiber-to-the-home (FTTH) and dedicated enterprise bandwidth solutions. Our multi-ring redundant network architecture ensures your connection remains steady, whether streaming 4K video, running high-concurrency cloud workloads, or competing in esports tournaments.
      </p>
      <ul class="profile-features">
        <li><i class="fa-solid fa-circle-check"></i> Pure Optical Fiber Infrastructure with 100% Signal Integrity</li>
        <li><i class="fa-solid fa-circle-check"></i> Direct Peering with BDIX, Google GGC, Cloudflare, and Meta</li>
        <li><i class="fa-solid fa-circle-check"></i> Hardware DDoS Protection and Carrier-Grade Routing</li>
        <li><i class="fa-solid fa-circle-check"></i> Fully Licensed ISP adhering to BTRC Quality of Service Regulations</li>
      </ul>
    </div>

    <div class="noc-status-box">
      <div class="noc-header">
        <h3><i class="fa-solid fa-satellite-dish" style="color:#6366f1;"></i> Central NOC Telemetry</h3>
        <div class="live-indicator">
          <span class="pulse-dot"></span> All Systems Operational
        </div>
      </div>
      <div class="noc-stat-row">
        <span class="noc-stat-label"><i class="fa-solid fa-tower-broadcast"></i> Core POP Availability</span>
        <span class="noc-stat-val" style="color:#34d399;">100% Active</span>
      </div>
      <div class="noc-stat-row">
        <span class="noc-stat-label"><i class="fa-solid fa-gauge-high"></i> Local Peering Latency</span>
        <span class="noc-stat-val">&lt; 3 ms Average</span>
      </div>
      <div class="noc-stat-row">
        <span class="noc-stat-label"><i class="fa-solid fa-lock"></i> Edge Security Status</span>
        <span class="noc-stat-val" style="color:#38bdf8;">Hardware Filtered</span>
      </div>
      <div class="noc-stat-row">
        <span class="noc-stat-label"><i class="fa-solid fa-phone"></i> Support Ticket Resolution</span>
        <span class="noc-stat-val">Under 15 Mins</span>
      </div>
    </div>
  </section>

  <!-- 4. Mission, Security & Commitments (Dynamic from DB) -->
  <section aria-labelledby="commitments-heading">
    <div class="section-title-wrap">
      <div class="about-badge" style="margin-bottom: 8px;">
        <i class="fa-solid fa-bullseye"></i> Our Guiding Principles
      </div>
      <h2 id="commitments-heading">Our Mission & Core Commitments</h2>
      <p>Delivering value, transparency, and technological excellence to every subscriber.</p>
    </div>

    <div class="commitments-grid">
      <?php if (!empty($abouts)): foreach ($abouts as $idx => $a): ?>
        <?php
          $title = (string)($a['title'] ?? 'Our Commitment');
          $content = (string)($a['content'] ?? '');
          $rawImg = (string)($a['image'] ?? '');
          $imgUrl = resolve_about_image($rawImg, 'assets/images/about/mission.jpg');

          // Choose appropriate icon based on title keywords
          $icon = 'fa-solid fa-circle-check';
          $titleLower = strtolower($title);
          if (str_contains($titleLower, 'vision') || str_contains($titleLower, 'mission')) {
            $icon = 'fa-solid fa-compass';
          } elseif (str_contains($titleLower, 'security')) {
            $icon = 'fa-solid fa-shield-halved';
          } elseif (str_contains($titleLower, 'support') || str_contains($titleLower, 'care')) {
            $icon = 'fa-solid fa-headset';
          }
        ?>
        <article class="commitment-card">
          <?php if (!empty($imgUrl)): ?>
            <img src="<?= e($imgUrl) ?>" alt="<?= e($title) ?>" class="commitment-card-image" loading="lazy" onerror="this.style.display='none';">
          <?php endif; ?>
          <div class="commitment-header">
            <div class="commitment-icon">
              <i class="<?= e($icon) ?>"></i>
            </div>
            <h3><?= e($title) ?></h3>
          </div>
          <p><?= nl2br(e($content)) ?></p>
        </article>
      <?php endforeach; else: ?>
        <article class="commitment-card">
          <div class="commitment-header">
            <div class="commitment-icon"><i class="fa-solid fa-compass"></i></div>
            <h3>Our Mission</h3>
          </div>
          <p>Delivering high-availability fiber broadband and customer-first support to residences and businesses across Bangladesh.</p>
        </article>
      <?php endif; ?>
    </div>
  </section>

  <!-- 5. Technology Pillars -->
  <section aria-labelledby="pillars-heading">
    <div class="section-title-wrap">
      <div class="about-badge" style="margin-bottom: 8px;">
        <i class="fa-solid fa-microchip"></i> Infrastructure Excellence
      </div>
      <h2 id="pillars-heading">Why Choose MK Net Optical Network</h2>
      <p>Engineered with enterprise-grade components for uncompromising speed and reliability.</p>
    </div>

    <div class="pillars-grid">
      <div class="pillar-card">
        <div class="pillar-icon"><i class="fa-solid fa-network-wired"></i></div>
        <h4>100% Pure Optical FTTH</h4>
        <p>End-to-end fiber connectivity directly terminating at your premises, eliminating copper degradation and rain dropouts.</p>
      </div>

      <div class="pillar-card">
        <div class="pillar-icon"><i class="fa-solid fa-gamepad"></i></div>
        <h4>Optimized Gaming & Streaming</h4>
        <p>Direct routes to local BDIX servers, Twitch, YouTube, Discord, and Steam for smooth, jitter-free online performance.</p>
      </div>

      <div class="pillar-card">
        <div class="pillar-icon"><i class="fa-solid fa-shield-virus"></i></div>
        <h4>DDoS Mitigation & IPv6 Ready</h4>
        <p>Advanced traffic filtering at our carrier edge protects your endpoints against volumetric flood attacks.</p>
      </div>

      <div class="pillar-card">
        <div class="pillar-icon"><i class="fa-solid fa-truck-fast"></i></div>
        <h4>Dedicated Field Support</h4>
        <p>Certified optical technicians on standby with OTDR splicing units for rapid local fiber restoration.</p>
      </div>
    </div>
  </section>

  <!-- 6. Leadership & Engineering Team (Dynamic from DB) -->
  <section aria-labelledby="team-heading">
    <div class="section-title-wrap">
      <div class="about-badge" style="margin-bottom: 8px;">
        <i class="fa-solid fa-users"></i> The People Behind MK Net
      </div>
      <h2 id="team-heading">Our Leadership & Engineering Team</h2>
      <p>Experienced telecommunications architects, operations leads, and customer advocates.</p>
    </div>

    <div class="team-grid">
      <?php if (!empty($team)): foreach ($team as $idx => $t): ?>
        <?php
          $name = (string)($t['name'] ?? 'Team Member');
          $role = !empty($t['designation']) ? (string)$t['designation'] : (!empty($t['role']) ? (string)$t['role'] : 'Network Operations');
          $bio = !empty($t['bio']) ? (string)$t['bio'] : 'Committed to delivering reliable network uptime and exceptional customer experiences.';
          $rawPhoto = (string)($t['photo'] ?? '');
          $photoUrl = resolve_about_image($rawPhoto, 'assets/images/team/team1.jpg');
        ?>
        <article class="team-card">
          <div class="team-avatar-wrap">
            <img src="<?= e($photoUrl) ?>" alt="<?= e($name) ?>" class="team-avatar" loading="lazy" onerror="this.src='<?= base_url('assets/images/team/team1.jpg') ?>';">
          </div>
          <h3><?= e($name) ?></h3>
          <span class="team-badge"><?= e($role) ?></span>
          <p class="team-bio"><?= e($bio) ?></p>
          <p class="team-dept">
            <i class="fa-solid fa-building"></i> MK Net Central Operations
          </p>
        </article>
      <?php endforeach; else: ?>
        <article class="team-card">
          <div class="team-avatar-wrap">
            <img src="<?= base_url('assets/images/team/team1.jpg') ?>" alt="Engineering Team" class="team-avatar" loading="lazy">
          </div>
          <h3>Technical Operations</h3>
          <span class="team-badge">Network Engineering</span>
          <p class="team-bio">Our dedicated engineering team oversees optical backbone stability and client support.</p>
        </article>
      <?php endif; ?>
    </div>
  </section>

  <!-- 7. Call-to-Action (CTA) -->
  <section class="about-cta" aria-labelledby="cta-heading">
    <h2 id="cta-heading">Ready to Experience Ultra-Fast Optical Broadband?</h2>
    <p>
      Join thousands of satisfied residences and businesses across Bangladesh enjoying buffer-free entertainment and dedicated enterprise bandwidth.
    </p>
    <div class="cta-actions">
      <a href="<?= base_url('pages/packages.php') ?>" class="btn-cta-primary">
        <i class="fa-solid fa-box-open"></i> Browse Internet Packages
      </a>
      <a href="<?= base_url('pages/coverage.php') ?>" class="btn-cta-secondary">
        <i class="fa-solid fa-map-location-dot"></i> Check Area Coverage
      </a>
      <a href="<?= base_url('pages/contact.php') ?>" class="btn-cta-secondary">
        <i class="fa-solid fa-headset"></i> Contact Support
      </a>
    </div>
  </section>

</div>

<?php include __DIR__ . '/../includes/footer.php'; ?>
