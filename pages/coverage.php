<?php
declare(strict_types=1);

require_once __DIR__ . '/../config.php';
$pageTitle = 'Network Coverage & POP Availability — MK Net ISP';
$metaDescription = 'Explore MK Net ISP broadband coverage zones, optical fiber points of presence (POPs), and verified service availability across districts in Bangladesh.';
$canonicalUrl = function_exists('absolute_url') ? absolute_url('pages/coverage.php') : 'https://mknet.lovestoblog.com/pages/coverage.php';
include __DIR__ . '/../includes/header.php';

try {
  if (!empty($_GET['district']) || !empty($_GET['upazila'])) {
    $district = trim($_GET['district'] ?? '');
    $upazila = trim($_GET['upazila'] ?? '');
    $stmt = $pdo->prepare("SELECT * FROM coverage_areas WHERE district LIKE ? AND upazila LIKE ? ORDER BY district ASC, upazila ASC");
    $stmt->execute(["%$district%", "%$upazila%"]);
    $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
  } else {
    $rows = $pdo->query("SELECT * FROM coverage_areas ORDER BY district ASC, upazila ASC")->fetchAll(PDO::FETCH_ASSOC);
  }
} catch (Exception $e) {
  $rows = [];
}
?>

<!-- Leaflet CSS & JS -->
<link rel="stylesheet" href="https://unpkg.com/leaflet@1.9.4/dist/leaflet.css" />
<script src="https://unpkg.com/leaflet@1.9.4/dist/leaflet.js"></script>

<div class="mk-container" style="padding-top: 30px; padding-bottom: 60px;">

  <!-- Hero Header -->
  <div style="background: linear-gradient(135deg, rgba(30,41,59,0.9), rgba(15,23,42,0.95)), url('<?= base_url("assets/images/coverage.jpg") ?>') center/cover; padding: 40px 30px; border-radius: 16px; border: 1px solid rgba(99,102,241,0.3); color: white; text-align: center; margin-bottom: 30px; box-shadow: 0 10px 30px rgba(0,0,0,0.5);">
    <span style="display:inline-block; padding:4px 12px; background:rgba(56,189,248,0.15); border:1px solid #38bdf8; border-radius:20px; color:#38bdf8; font-size:0.85em; font-weight:600; text-transform:uppercase; margin-bottom:12px;">🗺️ OpenStreetMap Coverage Network</span>
    <h1 style="font-size: 2.4em; font-weight: 800; margin-bottom: 10px;">Coverage Zone & Service Point Inquiry</h1>
    <p style="color: #94a3b8; max-width: 650px; margin: 0 auto 20px;">Search your district and thana below to review verified fiber optic point-of-presence (POP) distribution and network readiness.</p>
  </div>

  <!-- OpenStreetMap Leaflet Canvas -->
  <div style="background: #1e293b; border-radius: 16px; padding: 15px; border: 1px solid rgba(255,255,255,0.1); margin-bottom: 20px; box-shadow: 0 10px 25px rgba(0,0,0,0.4);">
    <div id="mknetCoverageMap" style="height: 450px; width: 100%; border-radius: 12px; z-index: 1;"></div>
  </div>

  <div style="background: rgba(15,23,42,0.7); border: 1px solid rgba(99,102,241,0.2); border-radius: 12px; padding: 14px 20px; margin-bottom: 30px; color: #94a3b8; font-size: 0.88rem; line-height: 1.6; text-align: center;">
    <i class="fa-solid fa-circle-info" style="color: #38bdf8; margin-right: 6px;"></i> <strong>Feasibility Notice:</strong> Listed network points reflect general service zones. Individual building or premise connection feasibility requires physical optical line terminal (OLT/TJ box) verification and on-site line survey.
  </div>

  <!-- Search & Filter Card -->
  <div style="background: #1e293b; border-radius: 16px; padding: 25px; border: 1px solid rgba(255,255,255,0.1); margin-bottom: 30px; max-width: 800px; margin-left: auto; margin-right: auto;">
    <h3 style="margin-top:0; color:#f8fafc; font-size:1.2em; margin-bottom:15px;">🔎 Search Coverage by District & Thana</h3>
    <form method="get" action="" style="display: flex; gap: 15px; flex-wrap: wrap;">
      <div style="flex: 1; min-width: 200px;">
        <label style="color:#94a3b8; font-size:0.85em; display:block; margin-bottom:5px;">District</label>
        <input class="input" type="text" name="district" placeholder="e.g. Dhaka, Bogra, Sylhet" value="<?= h($_GET['district'] ?? '') ?>" style="width:100%; padding:10px 14px; background:#0f172a; border:1px solid #334155; border-radius:8px; color:#fff;">
      </div>
      <div style="flex: 1; min-width: 200px;">
        <label style="color:#94a3b8; font-size:0.85em; display:block; margin-bottom:5px;">Upazila / Thana</label>
        <input class="input" type="text" name="upazila" placeholder="e.g. Gulshan, Sadar" value="<?= h($_GET['upazila'] ?? '') ?>" style="width:100%; padding:10px 14px; background:#0f172a; border:1px solid #334155; border-radius:8px; color:#fff;">
      </div>
      <div style="display:flex; align-items:flex-end;">
        <button class="btn" style="background:linear-gradient(135deg, #6366f1, #4f46e5); color:#fff; padding:10px 24px; border:none; border-radius:8px; font-weight:600; cursor:pointer;">Filter Locations</button>
      </div>
    </form>
  </div>

  <!-- Results Table -->
  <div style="background: #1e293b; border-radius: 16px; padding: 20px; border: 1px solid rgba(255,255,255,0.1); overflow-x: auto;">
    <h3 style="color:#f8fafc; margin-top:0; margin-bottom:15px;">Network Status Directory</h3>
    <table style="width:100%; border-collapse:collapse; text-align:left; color:#f8fafc; font-size:0.9em;">
      <thead>
        <tr style="background:#0f172a; border-bottom:2px solid #334155;">
          <th style="padding:12px;">District</th>
          <th style="padding:12px;">Upazila / Thana</th>
          <th style="padding:12px;">Network Readiness</th>
          <th style="padding:12px;">Infrastructure</th>
          <th style="padding:12px;">Connection Inquiries</th>
        </tr>
      </thead>
      <tbody>
        <?php if (!empty($rows)): ?>
          <?php foreach ($rows as $r): ?>
            <tr style="border-bottom:1px solid #334155;">
              <td style="padding:12px; font-weight:600;"><?= h($r['district']) ?></td>
              <td style="padding:12px;"><?= h($r['upazila']) ?></td>
              <td style="padding:12px;">
                <?php if (in_array(strtolower(trim($r['status'] ?? '')), ['available', 'covered', 'live'], true)): ?>
                  <span style="display:inline-block; padding:3px 10px; background:rgba(16,185,129,0.15); border:1px solid #10b981; border-radius:12px; color:#10b981; font-weight:600; font-size:0.85em;">Operational Node 🟢</span>
                <?php else: ?>
                  <span style="display:inline-block; padding:3px 10px; background:rgba(245,158,11,0.15); border:1px solid #f59e0b; border-radius:12px; color:#fbbf24; font-weight:600; font-size:0.85em;">Expansion Planning 🟠</span>
                <?php endif; ?>
              </td>
              <td style="padding:12px; color:#a5b4fc;"><i class="fa-solid fa-network-wired" style="margin-right:6px;"></i> Optical Distribution</td>
              <td style="padding:12px;"><a href="<?= base_url('pages/contact.php') ?>" style="color:#38bdf8; text-decoration:none; font-weight:600;">Request Survey →</a></td>
            </tr>
          <?php endforeach; ?>
        <?php else: ?>
          <tr><td colspan="5" style="padding:20px; text-align:center; color:#94a3b8;">No coverage records found.</td></tr>
        <?php endif; ?>
      </tbody>
    </table>
  </div>
</div>

<script>
document.addEventListener("DOMContentLoaded", function() {
  // Initialize Leaflet Map centered on Bangladesh
  var map = L.map('mknetCoverageMap').setView([23.8103, 90.4125], 7);

  L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
    maxZoom: 19,
    attribution: '© OpenStreetMap contributors | MK Net Network Nodes'
  }).addTo(map);

  // Key Coverage Hub Markers
  var locations = [
    { name: "Dhaka Central Point (Gulshan 1)", lat: 23.7788, lng: 90.4172, status: "Active Node" },
    { name: "Dhaka North Point (Uttara)", lat: 23.8759, lng: 90.3795, status: "Active Node" },
    { name: "Bogra Network Node (Sadar)", lat: 24.8481, lng: 89.3730, status: "Active Node" },
    { name: "Chattogram Hub (Agrabad)", lat: 22.3240, lng: 91.8130, status: "Active Node" },
    { name: "Sylhet Network Point (Zindabazar)", lat: 24.8949, lng: 91.8687, status: "Active Node" },
    { name: "Rajshahi Service Node (Shaheb Bazar)", lat: 24.3745, lng: 88.6042, status: "Active Node" }
  ];

  locations.forEach(function(loc) {
    var marker = L.marker([loc.lat, loc.lng]).addTo(map);
    marker.bindPopup("<div style='font-family:sans-serif; color:#0f172a;'><b>" + loc.name + "</b><br>Status: " + loc.status + "<br><small style='color:#64748b;'>Premises feasibility confirmed by physical survey</small></div>");
  });
});
</script>

<?php include __DIR__ . '/../includes/footer.php'; ?>
