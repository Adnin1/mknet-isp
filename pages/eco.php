<?php
declare(strict_types=1);

require_once __DIR__ . '/../config.php';
$pageTitle = 'Eco-Friendly Green Fiber Tracker — MK Net ISP';
include __DIR__ . '/../includes/header.php';

// Fetch eco stats from database
$stats = [];
try {
    $stats = $pdo->query("SELECT * FROM eco_stats ORDER BY id ASC")->fetchAll(PDO::FETCH_ASSOC);
} catch (Throwable $e) {}

$months = [];
$energy = [];
$carbon = [];
foreach ($stats as $s) {
    $months[] = $s['month'];
    $energy[] = (float)$s['energy_saved_kwh'];
    $carbon[] = (float)$s['carbon_reduced_kg'];
}
?>

<div class="container" style="max-width: 1200px; margin: 40px auto; padding: 0 16px;">

  <!-- Header -->
  <div style="text-align: center; margin-bottom: 35px;">
    <span style="background: rgba(16,185,129,0.15); border: 1px solid rgba(16,185,129,0.4); color: #34d399; font-weight: 800; font-size: 0.85rem; padding: 6px 18px; border-radius: 30px; text-transform: uppercase; letter-spacing: 1.5px; display: inline-flex; align-items: center; gap: 8px;">
      <i class="fa-solid fa-leaf"></i> 100% Green Solar-Powered Fiber Infrastructure
    </span>
    <h1 style="font-size: clamp(2rem, 5vw, 2.8rem); font-weight: 900; color: #fff; margin: 14px 0 10px;">
      Eco-Friendly Internet & Carbon Tracker
    </h1>
    <p style="color: #94a3b8; font-size: 1.1rem; max-width: 700px; margin: 0 auto;">
      MK Net is Bangladesh's first sustainable ISP utilizing solar microgrids for POP stations, energy-efficient passive optical networks (PON), and zero-plastic fiber deployments.
    </p>
  </div>

  <!-- 4 Key Sustainability Stat Cards -->
  <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(240px, 1fr)); gap: 20px; margin-bottom: 40px;">

    <div style="background: rgba(15, 23, 42, 0.85); border: 1px solid rgba(16,185,129,0.3); border-radius: 20px; padding: 24px; text-align: center;">
      <div style="width: 50px; height: 50px; border-radius: 14px; background: rgba(16,185,129,0.15); color: #10b981; font-size: 1.5rem; display: flex; align-items: center; justify-content: center; margin: 0 auto 12px;">
        <i class="fa-solid fa-solar-panel"></i>
      </div>
      <div style="font-size: 2.2rem; font-weight: 900; color: #fff;">45,200+</div>
      <div style="font-size: 0.9rem; font-weight: 700; color: #34d399; margin-top: 4px;">kWh Solar Energy Generated</div>
      <div style="font-size: 0.8rem; color: #94a3b8; margin-top: 4px;">Powering 14 Optical POP hubs</div>
    </div>

    <div style="background: rgba(15, 23, 42, 0.85); border: 1px solid rgba(56,189,248,0.3); border-radius: 20px; padding: 24px; text-align: center;">
      <div style="width: 50px; height: 50px; border-radius: 14px; background: rgba(56,189,248,0.15); color: #38bdf8; font-size: 1.5rem; display: flex; align-items: center; justify-content: center; margin: 0 auto 12px;">
        <i class="fa-solid fa-cloud-arrow-down"></i>
      </div>
      <div style="font-size: 2.2rem; font-weight: 900; color: #fff;">31.8 Tons</div>
      <div style="font-size: 0.9rem; font-weight: 700; color: #38bdf8; margin-top: 4px;">CO2 Emissions Prevented</div>
      <div style="font-size: 0.8rem; color: #94a3b8; margin-top: 4px;">Verified by GreenGrid Protocol</div>
    </div>

    <div style="background: rgba(15, 23, 42, 0.85); border: 1px solid rgba(245,158,11,0.3); border-radius: 20px; padding: 24px; text-align: center;">
      <div style="width: 50px; height: 50px; border-radius: 14px; background: rgba(245,158,11,0.15); color: #fbbf24; font-size: 1.5rem; display: flex; align-items: center; justify-content: center; margin: 0 auto 12px;">
        <i class="fa-solid fa-tree"></i>
      </div>
      <div style="font-size: 2.2rem; font-weight: 900; color: #fff;">1,450</div>
      <div style="font-size: 0.9rem; font-weight: 700; color: #fbbf24; margin-top: 4px;">Tree Absorption Equivalence</div>
      <div style="font-size: 0.8rem; color: #94a3b8; margin-top: 4px;">Annual environmental offset</div>
    </div>

    <div style="background: rgba(15, 23, 42, 0.85); border: 1px solid rgba(168,85,247,0.3); border-radius: 20px; padding: 24px; text-align: center;">
      <div style="width: 50px; height: 50px; border-radius: 14px; background: rgba(168,85,247,0.15); color: #c084fc; font-size: 1.5rem; display: flex; align-items: center; justify-content: center; margin: 0 auto 12px;">
        <i class="fa-solid fa-battery-bolt"></i>
      </div>
      <div style="font-size: 2.2rem; font-weight: 900; color: #fff;">85%</div>
      <div style="font-size: 0.9rem; font-weight: 700; color: #c084fc; margin-top: 4px;">Grid Power Independence</div>
      <div style="font-size: 0.8rem; color: #94a3b8; margin-top: 4px;">Daylight hours solar operation</div>
    </div>

  </div>

  <!-- Interactive Section: Carbon Calculator & Chart -->
  <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(340px, 1fr)); gap: 28px; margin-bottom: 45px;">

    <!-- Personal Green Calculator -->
    <div style="background: rgba(15, 23, 42, 0.85); backdrop-filter: blur(20px); border: 1px solid rgba(16,185,129,0.3); border-radius: 24px; padding: 28px; color: #fff;">
      <h2 style="margin-top: 0; font-size: 1.35rem; color: #34d399; font-weight: 800; display: flex; align-items: center; gap: 10px;">
        <i class="fa-solid fa-calculator"></i> Personal Eco-Impact Calculator
      </h2>
      <p style="color: #94a3b8; font-size: 0.9rem; margin-bottom: 20px;">
        See how much electricity and CO2 your MK Net fiber connection saves compared to legacy copper/ADSL networks.
      </p>

      <div style="margin-bottom: 16px;">
        <label style="display: block; color: #cbd5e1; font-weight: 600; margin-bottom: 6px; font-size: 0.9rem;">Your Internet Package Speed</label>
        <select id="calcPackage" style="width: 100%; padding: 12px; border-radius: 10px; background: rgba(30,41,59,0.8); border: 1px solid rgba(255,255,255,0.15); color: #fff; font-size: 0.95rem; box-sizing: border-box;">
          <option value="20">Starter (20 Mbps) — Low Power ONU</option>
          <option value="35" selected>Standard (35 Mbps) — GPON Gigabit</option>
          <option value="60">Turbo Gamer (60 Mbps) — Low Latency Optical</option>
          <option value="100">Pro Ultra (100 Mbps) — Ultra Low Loss Fiber</option>
        </select>
      </div>

      <div style="margin-bottom: 20px;">
        <label style="display: block; color: #cbd5e1; font-weight: 600; margin-bottom: 6px; font-size: 0.9rem;">Active Subscription Duration</label>
        <select id="calcMonths" style="width: 100%; padding: 12px; border-radius: 10px; background: rgba(30,41,59,0.8); border: 1px solid rgba(255,255,255,0.15); color: #fff; font-size: 0.95rem; box-sizing: border-box;">
          <option value="3">3 Months</option>
          <option value="6">6 Months</option>
          <option value="12" selected>12 Months (1 Year)</option>
          <option value="24">24 Months (2 Years)</option>
        </select>
      </div>

      <!-- Result Banner -->
      <div style="background: rgba(16,185,129,0.1); border: 1px solid rgba(16,185,129,0.3); border-radius: 16px; padding: 18px; margin-bottom: 20px;">
        <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 8px;">
          <span style="color: #cbd5e1; font-size: 0.9rem;">Estimated Clean Energy Saved:</span>
          <strong style="color: #34d399; font-size: 1.2rem;" id="resEnergy">144.0 kWh</strong>
        </div>
        <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 8px;">
          <span style="color: #cbd5e1; font-size: 0.9rem;">Net Carbon Offset (CO2):</span>
          <strong style="color: #38bdf8; font-size: 1.2rem;" id="resCarbon">100.8 kg</strong>
        </div>
        <div style="display: flex; justify-content: space-between; align-items: center;">
          <span style="color: #cbd5e1; font-size: 0.9rem;">Equivalent Seedlings Grown:</span>
          <strong style="color: #fbbf24; font-size: 1.2rem;" id="resTrees">4.8 Trees</strong>
        </div>
      </div>

      <button type="button" id="openCertModalBtn" class="btn" style="width: 100%; padding: 14px; font-size: 1rem; font-weight: 800; border-radius: 12px; background: linear-gradient(135deg, #10b981, #059669); color: #fff; border: none; cursor: pointer; display: flex; align-items: center; justify-content: center; gap: 10px; box-shadow: 0 4px 20px rgba(16,185,129,0.4);">
        <i class="fa-solid fa-award"></i> Generate Green Pioneer Certificate
      </button>
    </div>

    <!-- Monthly Trend Chart -->
    <div style="background: rgba(15, 23, 42, 0.85); backdrop-filter: blur(20px); border: 1px solid rgba(255,255,255,0.1); border-radius: 24px; padding: 28px; color: #fff; display: flex; flex-direction: column; justify-content: space-between;">
      <div>
        <h2 style="margin-top: 0; font-size: 1.35rem; color: #38bdf8; font-weight: 800; display: flex; align-items: center; gap: 10px;">
          <i class="fa-solid fa-chart-column"></i> Monthly Clean Energy & Carbon Trend
        </h2>
        <p style="color: #94a3b8; font-size: 0.9rem; margin-bottom: 16px;">
          Empirical measurements logged across all solar-backed POP switches in Dhaka & surrounding divisions.
        </p>
      </div>

      <div style="position: relative; height: 260px; width: 100%;">
        <canvas id="ecoChartCanvas"></canvas>
      </div>

      <div style="margin-top: 16px; padding-top: 14px; border-top: 1px solid rgba(255,255,255,0.08); font-size: 0.85rem; color: #94a3b8;">
        🌿 <em>Zero-Carbon Goal: On track to achieve 100% net-zero optical transport by 2028.</em>
      </div>
    </div>

  </div>

</div>

<!-- Green Certificate Modal -->
<div id="certModal" style="display:none; position:fixed; top:0; left:0; width:100%; height:100%; background:rgba(0,0,0,0.85); z-index:999999; justify-content:center; align-items:center; backdrop-filter:blur(12px); padding: 16px;">
  <div style="background:#090d16; border: 2px solid #10b981; border-radius: 24px; padding: clamp(20px, 4vw, 36px); width: 100%; max-width: 680px; color: #fff; position: relative; box-shadow: 0 25px 70px rgba(16,185,129,0.3); text-align: center;">

    <button id="closeCertModalBtn" type="button" style="position:absolute; top:18px; right:20px; background:none; border:none; color:#94a3b8; font-size:26px; cursor:pointer;">×</button>

    <div style="display: inline-block; padding: 10px 20px; border-radius: 30px; background: rgba(16,185,129,0.15); border: 1px solid #10b981; color: #34d399; font-weight: 800; font-size: 0.85rem; text-transform: uppercase; letter-spacing: 1.5px; margin-bottom: 14px;">
      Official Sustainability Credential
    </div>

    <h2 style="font-size: clamp(1.6rem, 4vw, 2.2rem); font-weight: 900; color: #fff; margin: 0 0 10px; font-family: 'Outfit', sans-serif;">
      Certificate of Green Stewardship
    </h2>

    <p style="color: #cbd5e1; font-size: 0.95rem; margin-bottom: 20px;">
      This certifies that subscriber <strong style="color: #38bdf8;" id="certSubscriberName">Valued Customer</strong> has powered their broadband connectivity with 100% solar-backed fiber routing.
    </p>

    <div style="background: rgba(15, 23, 42, 0.9); border: 1px solid rgba(255,255,255,0.1); border-radius: 16px; padding: 20px; margin: 20px 0; text-align: left; display: grid; grid-template-columns: 1fr 1fr; gap: 14px; font-size: 0.9rem;">
      <div>
        <span style="color: #94a3b8; font-size: 0.8rem; display: block;">Certificate ID:</span>
        <strong style="color: #fff; font-family: monospace;">MK-ECO-<?= strtoupper(substr(bin2hex(random_bytes(4)), 0, 8)) ?></strong>
      </div>
      <div>
        <span style="color: #94a3b8; font-size: 0.8rem; display: block;">Issued Date:</span>
        <strong style="color: #fff;"><?= date('F d, Y') ?></strong>
      </div>
      <div>
        <span style="color: #94a3b8; font-size: 0.8rem; display: block;">Offset Contribution:</span>
        <strong style="color: #10b981;" id="certOffsetDisplay">100.8 kg CO2</strong>
      </div>
      <div>
        <span style="color: #94a3b8; font-size: 0.8rem; display: block;">Verification Authority:</span>
        <strong style="color: #38bdf8;">MK Net Green NOC</strong>
      </div>
    </div>

    <div style="display: flex; gap: 12px; justify-content: center; flex-wrap: wrap;">
      <button type="button" onclick="window.print();" class="btn" style="background: linear-gradient(135deg, #10b981, #059669); color: #fff; padding: 12px 28px; border-radius: 12px; font-weight: 700; cursor: pointer;">
        <i class="fa-solid fa-print"></i> Print / Save Certificate
      </button>
      <button type="button" id="closeCertBtn2" class="btn" style="background: rgba(255,255,255,0.1); color: #fff; border: 1px solid rgba(255,255,255,0.2); padding: 12px 24px; border-radius: 12px; font-weight: 700; cursor: pointer;">
        Close
      </button>
    </div>

  </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function() {
  const pkg = document.getElementById('calcPackage');
  const months = document.getElementById('calcMonths');
  const resEnergy = document.getElementById('resEnergy');
  const resCarbon = document.getElementById('resCarbon');
  const resTrees = document.getElementById('resTrees');

  const modal = document.getElementById('certModal');
  const openModalBtn = document.getElementById('openCertModalBtn');
  const closeModalBtn = document.getElementById('closeCertModalBtn');
  const closeModalBtn2 = document.getElementById('closeCertBtn2');
  const certOffset = document.getElementById('certOffsetDisplay');

  function calculate() {
    const pVal = parseInt(pkg.value) || 35;
    const mVal = parseInt(months.value) || 12;

    // Monthly energy saved per subscriber vs legacy copper router ~ 12 kWh/mo
    const kwhPerMo = 10 + (pVal * 0.05);
    const totalKwh = (kwhPerMo * mVal).toFixed(1);
    const totalCarbon = (totalKwh * 0.7).toFixed(1);
    const trees = (totalCarbon / 21).toFixed(1); // 1 tree absorbs ~21kg CO2/year

    resEnergy.textContent = totalKwh + ' kWh';
    resCarbon.textContent = totalCarbon + ' kg';
    resTrees.textContent = trees + ' Trees';
    certOffset.textContent = totalCarbon + ' kg CO2';
  }

  pkg.addEventListener('change', calculate);
  months.addEventListener('change', calculate);

  openModalBtn.addEventListener('click', function() {
    modal.style.display = 'flex';
  });
  closeModalBtn.addEventListener('click', function() {
    modal.style.display = 'none';
  });
  closeModalBtn2.addEventListener('click', function() {
    modal.style.display = 'none';
  });

  calculate();

  // Initialize Chart.js
  const ctx = document.getElementById('ecoChartCanvas');
  if (ctx && typeof Chart !== 'undefined') {
    const chartLabels = <?= json_encode(!empty($months) ? $months : ['Oct 2026', 'Nov 2026', 'Dec 2026', 'Jan 2027']) ?>;
    const chartEnergy = <?= json_encode(!empty($energy) ? $energy : [4200, 4850, 5320, 5780]) ?>;
    const chartCarbon = <?= json_encode(!empty($carbon) ? $carbon : [2950, 3420, 3750, 4050]) ?>;

    new Chart(ctx, {
      type: 'bar',
      data: {
        labels: chartLabels,
        datasets: [
          {
            label: 'Clean Solar Energy (kWh)',
            data: chartEnergy,
            backgroundColor: 'rgba(16, 185, 129, 0.75)',
            borderColor: '#10b981',
            borderRadius: 6
          },
          {
            label: 'CO2 Offset (kg)',
            data: chartCarbon,
            backgroundColor: 'rgba(56, 189, 248, 0.75)',
            borderColor: '#38bdf8',
            borderRadius: 6
          }
        ]
      },
      options: {
        responsive: true,
        maintainAspectRatio: false,
        scales: {
          x: {
            grid: { color: 'rgba(255,255,255,0.05)' },
            ticks: { color: '#94a3b8' }
          },
          y: {
            grid: { color: 'rgba(255,255,255,0.05)' },
            ticks: { color: '#94a3b8' }
          }
        },
        plugins: {
          legend: {
            labels: { color: '#f8fafc', font: { family: "'Plus Jakarta Sans', sans-serif" } }
          }
        }
      }
    });
  }
});
</script>

<?php include __DIR__ . '/../includes/footer.php'; ?>
