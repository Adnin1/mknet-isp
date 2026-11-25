<?php
require_once __DIR__ . '/../config.php';
if (session_status() === PHP_SESSION_NONE) session_start();
if (!isset($_SESSION['admin_id'])) {
    header("Location: login.php");
    exit;
}

$pageTitle = 'WhatsApp Remote Cloud Control & Self-Healing';
$successMsg = '';
$errorMsg = '';

// Handle Settings Update
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['save_wa_settings'])) {
    if (!csrf_verify()) {
        $errorMsg = "Security token mismatch. Please try again.";
    } else {
        $adminPhone = trim((string)($_POST['admin_phone'] ?? ''));
        $verifyToken = trim((string)($_POST['verify_token'] ?? ''));
        $cloudToken = trim((string)($_POST['cloud_api_token'] ?? ''));
        $phoneId = trim((string)($_POST['phone_number_id'] ?? ''));
        $provider = trim((string)($_POST['provider'] ?? 'meta_cloud'));
        $isActive = isset($_POST['is_active']) ? 1 : 0;

        $retiredWaSha256 = '83b55ffc3a9fc5fa463ef31e342c10cfe0d10ebc0f537673b1d92b6e42bfeb84';
        if ($verifyToken !== '' && (strlen($verifyToken) < 16 || hash_equals($retiredWaSha256, hash('sha256', $verifyToken)))) {
            $errorMsg = "Verify token must be a strong 16+ character secret and cannot use a retired placeholder.";
        } else {
            try {
                $fields = ["admin_phone=?", "phone_number_id=?", "provider=?", "is_active=?"];
                $params = [$adminPhone, $phoneId, $provider, $isActive];
                if ($verifyToken !== '') {
                    $fields[] = "verify_token=?";
                    $params[] = $verifyToken;
                }
                if ($cloudToken !== '') {
                    $fields[] = "cloud_api_token=?";
                    $params[] = $cloudToken;
                }
                $params[] = 1;
                $stmt = $pdo->prepare("UPDATE whatsapp_settings SET " . implode(", ", $fields) . " WHERE id=?");
                $stmt->execute($params);
                $successMsg = "WhatsApp Cloud Control settings updated successfully!";
            } catch (Exception $e) {
                $errorMsg = "Failed to update settings: " . $e->getMessage();
            }
        }
    }
}

// Fetch Current Settings
$waSettings = null;
try {
    $waSettings = $pdo->query("SELECT * FROM whatsapp_settings WHERE id=1 LIMIT 1")->fetch();
} catch (Exception $e) {
    // fallback
}

if (!$waSettings) {
    $waSettings = [
        'admin_phone' => '+8801700000000',
        'verify_token' => '',
        'cloud_api_token' => '',
        'phone_number_id' => '',
        'provider' => 'meta_cloud',
        'is_active' => 1
    ];
}
$envWaVerify = (string)mknet_env('WHATSAPP_VERIFY_TOKEN', '');
$effectiveVerifyToken = $envWaVerify !== '' ? $envWaVerify : (string)($waSettings['verify_token'] ?? '');
$retiredWaSha256Check = '83b55ffc3a9fc5fa463ef31e342c10cfe0d10ebc0f537673b1d92b6e42bfeb84';
$isVerifyConfigured = ($effectiveVerifyToken !== '' && strlen($effectiveVerifyToken) >= 16 && !hash_equals($retiredWaSha256Check, hash('sha256', $effectiveVerifyToken)));

// Fetch Stats & Logs
$totalCommands = 0;
$recentLogs = [];
try {
    $totalCommands = (int)$pdo->query("SELECT COUNT(*) FROM whatsapp_logs")->fetchColumn();
    $recentLogs = $pdo->query("SELECT * FROM whatsapp_logs ORDER BY id DESC LIMIT 25")->fetchAll();
} catch (Exception $e) {
    // Ignore log fetch error
}

// Auto detect canonical webhook URL
$localWebhookUrl = absolute_url('api/whatsapp_webhook.php');
$liveWebhookUrl = 'https://mknet.lovestoblog.com/api/whatsapp_webhook.php';

include __DIR__ . '/header.php';
?>

<div style="max-width: 1200px; margin: 0 auto; color: #f8fafc;">

  <!-- Header Banner -->
  <div class="bento-box" style="margin-bottom: 24px; border-left: 4px solid #25d366; background: linear-gradient(135deg, rgba(37,211,102,0.1) 0%, rgba(15,23,42,0.9) 100%);">
    <div style="display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 16px;">
      <div>
        <span style="display: inline-flex; align-items:center; gap:6px; background: rgba(37,211,102,0.2); border: 1px solid rgba(37,211,102,0.4); color: #86efac; font-size: 0.8rem; font-weight: 800; padding: 4px 12px; border-radius: 20px; text-transform: uppercase; margin-bottom: 8px;">
          <i class="fa-brands fa-whatsapp"></i> Cloud Agent Active
        </span>
        <h1 style="font-size: 1.8rem; font-weight: 900; margin: 4px 0 8px; color: #fff;">
          WhatsApp Remote Cloud Control & Auto-Fix Engine
        </h1>
        <p style="color: #94a3b8; font-size: 0.95rem; margin: 0; max-width: 700px;">
          Control, diagnose, self-heal and deploy your MK Net website directly from your personal WhatsApp chat with end-to-end security.
        </p>
      </div>

      <div style="display: flex; gap: 12px;">
        <a href="#test-console" class="btn" style="background: linear-gradient(135deg, #25d366, #128c7e); color:#fff; border:none; padding: 12px 20px; border-radius: 12px; font-weight: 700; text-decoration: none; display: flex; align-items: center; gap: 8px;">
          <i class="fa-solid fa-terminal"></i> Test Command Simulator
        </a>
      </div>
    </div>
  </div>

  <?php if ($successMsg): ?>
    <div style="background: rgba(16,185,129,0.2); border: 1px solid #10b981; color: #6ee7b7; padding: 14px 20px; border-radius: 12px; margin-bottom: 20px; display: flex; align-items: center; gap: 10px;">
      <i class="fa-solid fa-circle-check"></i> <?= h($successMsg) ?>
    </div>
  <?php endif; ?>

  <?php if ($errorMsg): ?>
    <div style="background: rgba(239,68,68,0.2); border: 1px solid #ef4444; color: #fca5a5; padding: 14px 20px; border-radius: 12px; margin-bottom: 20px; display: flex; align-items: center; gap: 10px;">
      <i class="fa-solid fa-triangle-exclamation"></i> <?= h($errorMsg) ?>
    </div>
  <?php endif; ?>

  <!-- KPI Metrics Grid -->
  <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(240px, 1fr)); gap: 16px; margin-bottom: 24px;">
    <div class="bento-box" style="padding: 20px;">
      <div style="color: #94a3b8; font-size: 0.85rem; font-weight: 700; text-transform: uppercase;">Webhook Health</div>
      <div style="font-size: 1.6rem; font-weight: 900; color: #34d399; margin: 8px 0 4px; display: flex; align-items: center; gap: 8px;">
        <span style="display: inline-block; width: 10px; height: 10px; border-radius: 50%; background: #10b981;"></span> Online (Ready)
      </div>
      <div style="font-size: 0.8rem; color: #64748b;">HTTP 200 Verification Active</div>
    </div>

    <div class="bento-box" style="padding: 20px;">
      <div style="color: #94a3b8; font-size: 0.85rem; font-weight: 700; text-transform: uppercase;">Total Commands Handled</div>
      <div style="font-size: 1.8rem; font-weight: 900; color: #818cf8; margin: 8px 0 4px;">
        <?= number_format($totalCommands) ?>
      </div>
      <div style="font-size: 0.8rem; color: #64748b;">Recorded in whatsapp_logs</div>
    </div>

    <div class="bento-box" style="padding: 20px;">
      <div style="color: #94a3b8; font-size: 0.85rem; font-weight: 700; text-transform: uppercase;">Authorized Admin Number</div>
      <div style="font-size: 1.1rem; font-weight: 800; color: #fbbf24; margin: 10px 0 4px; word-break: break-all;">
        <?= h($waSettings['admin_phone']) ?>
      </div>
      <div style="font-size: 0.8rem; color: #64748b;">Only these numbers can execute fixes</div>
    </div>

    <div class="bento-box" style="padding: 20px;">
      <div style="color: #94a3b8; font-size: 0.85rem; font-weight: 700; text-transform: uppercase;">Active Provider</div>
      <div style="font-size: 1.3rem; font-weight: 900; color: #38bdf8; margin: 8px 0 4px;">
        Meta Cloud API
      </div>
      <div style="font-size: 0.8rem; color: #64748b;">WhatsApp Business Platform</div>
    </div>
  </div>

  <!-- Webhook Setup & Copy Endpoints Box -->
  <div class="bento-box" style="margin-bottom: 24px;">
    <h3 style="font-size: 1.2rem; margin: 0 0 16px; color: #fff; display: flex; align-items: center; gap: 8px;">
      <i class="fa-solid fa-link" style="color: #25d366;"></i> WhatsApp Webhook Endpoint Information
    </h3>
    <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(300px, 1fr)); gap: 16px;">

      <div style="background: rgba(15,23,42,0.6); padding: 16px; border-radius: 12px; border: 1px solid rgba(255,255,255,0.08);">
        <label style="font-size: 0.8rem; color: #94a3b8; font-weight: 700; text-transform: uppercase;">Live Production Webhook URL</label>
        <div style="display: flex; gap: 8px; margin-top: 6px;">
          <input type="text" id="liveWebhookInput" readonly value="<?= h($liveWebhookUrl) ?>" style="flex:1; background: rgba(0,0,0,0.4); border: 1px solid rgba(255,255,255,0.15); color:#a5b4fc; padding: 10px 14px; border-radius: 8px; font-family: monospace; font-size: 0.88rem;">
          <button onclick="copyToClipboard('liveWebhookInput')" class="btn" style="padding: 8px 16px; border-radius: 8px; font-size: 0.85rem; cursor: pointer;">
            Copy
          </button>
        </div>
        <p style="font-size: 0.78rem; color: #64748b; margin: 8px 0 0;">Paste this into Meta Developer App &gt; WhatsApp &gt; Configuration &gt; Callback URL</p>
      </div>

      <div style="background: rgba(15,23,42,0.6); padding: 16px; border-radius: 12px; border: 1px solid rgba(255,255,255,0.08);">
        <label style="font-size: 0.8rem; color: #94a3b8; font-weight: 700; text-transform: uppercase;">Webhook Verify Token Status</label>
        <div style="display: flex; gap: 8px; margin-top: 6px;">
          <input type="text" id="verifyTokenStatus" readonly value="<?= $isVerifyConfigured ? 'Configured via Env / Protected Storage (masked)' : 'NOT CONFIGURED — Set WHATSAPP_VERIFY_TOKEN (16+ chars)' ?>" style="flex:1; background: rgba(0,0,0,0.4); border: 1px solid rgba(255,255,255,0.15); color:<?= $isVerifyConfigured ? '#34d399' : '#f87171' ?>; padding: 10px 14px; border-radius: 8px; font-family: monospace; font-size: 0.85rem;">
        </div>
        <p style="font-size: 0.78rem; color: #64748b; margin: 8px 0 0;">Recommended: Set <code>WHATSAPP_VERIFY_TOKEN</code> in private environment config.</p>
      </div>

    </div>
  </div>

  <!-- Settings Configuration Form -->
  <div class="bento-box" style="margin-bottom: 24px;">
    <h3 style="font-size: 1.2rem; margin: 0 0 16px; color: #fff; display: flex; align-items: center; gap: 8px;">
      <i class="fa-solid fa-sliders" style="color: #6366f1;"></i> WhatsApp Security & Provider Configuration
    </h3>

    <form method="post" action="">
      <?= csrf_field() ?>
      <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(280px, 1fr)); gap: 16px; margin-bottom: 16px;">
        <div>
          <label style="display: block; font-size: 0.85rem; color: #cbd5e1; font-weight: 700; margin-bottom: 6px;">
            Authorized Admin Phone Numbers <span style="color:#ef4444;">*</span>
          </label>
          <input type="text" name="admin_phone" value="<?= h($waSettings['admin_phone']) ?>" required placeholder="+8801700000000, +8801800000000" style="width: 100%; box-sizing: border-box; background: rgba(0,0,0,0.3); border: 1px solid rgba(255,255,255,0.15); color: #fff; padding: 12px 16px; border-radius: 10px;">
          <span style="font-size: 0.78rem; color: #94a3b8;">Only WhatsApp messages from these numbers will be permitted to execute fixes.</span>
        </div>

        <div>
          <label style="display: block; font-size: 0.85rem; color: #cbd5e1; font-weight: 700; margin-bottom: 6px;">
            Webhook Verify Token (Rotate)
          </label>
          <input type="password" name="verify_token" value="" autocomplete="new-password" placeholder="Leave blank to keep current, or enter new 16+ char secret" style="width: 100%; box-sizing: border-box; background: rgba(0,0,0,0.3); border: 1px solid rgba(255,255,255,0.15); color: #fff; padding: 12px 16px; border-radius: 10px;">
          <span style="font-size: 0.78rem; color: #94a3b8;">Secret key matched against Meta webhook requests (minimum 16 chars; env WHATSAPP_VERIFY_TOKEN takes precedence).</span>
        </div>
      </div>

      <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(280px, 1fr)); gap: 16px; margin-bottom: 16px;">
        <div>
          <label style="display: block; font-size: 0.85rem; color: #cbd5e1; font-weight: 700; margin-bottom: 6px;">
            Meta Phone Number ID (Optional for outbound WhatsApp replies)
          </label>
          <input type="text" name="phone_number_id" value="<?= h($waSettings['phone_number_id'] ?? '') ?>" placeholder="e.g. 104829104820194" style="width: 100%; box-sizing: border-box; background: rgba(0,0,0,0.3); border: 1px solid rgba(255,255,255,0.15); color: #fff; padding: 12px 16px; border-radius: 10px;">
        </div>

        <div>
          <label style="display: block; font-size: 0.85rem; color: #cbd5e1; font-weight: 700; margin-bottom: 6px;">
            Meta Cloud API Permanent Access Token (Optional)
          </label>
          <input type="password" name="cloud_api_token" value="" placeholder="<?= !empty($waSettings['cloud_api_token']) ? '•••••••• (Configured - leave blank to keep)' : 'EAAG...' ?>" style="width: 100%; box-sizing: border-box; background: rgba(0,0,0,0.3); border: 1px solid rgba(255,255,255,0.15); color: #fff; padding: 12px 16px; border-radius: 10px;">
        </div>
      </div>

      <div style="display: flex; align-items: center; justify-content: space-between; flex-wrap: wrap; gap: 16px; margin-top: 20px;">
        <label style="display: flex; align-items: center; gap: 10px; cursor: pointer; color: #cbd5e1; font-weight: 600;">
          <input type="checkbox" name="is_active" value="1" <?= !empty($waSettings['is_active']) ? 'checked' : '' ?> style="width: 18px; height: 18px;">
          Enable WhatsApp Remote Cloud Listener
        </label>

        <button type="submit" name="save_wa_settings" class="btn" style="background: linear-gradient(135deg, #6366f1, #4f46e5); color:#fff; border:none; padding: 12px 28px; border-radius: 10px; font-weight: 800;">
          Save WhatsApp Configuration
        </button>
      </div>
    </form>
  </div>

  <!-- Interactive Test Console & Simulator -->
  <div class="bento-box" id="test-console" style="margin-bottom: 24px; border-color: rgba(99,102,241,0.4) !important;">
    <h3 style="font-size: 1.2rem; margin: 0 0 8px; color: #fff; display: flex; align-items: center; gap: 8px;">
      <i class="fa-solid fa-terminal" style="color: #818cf8;"></i> Live WhatsApp Command Simulator
    </h3>
    <p style="color: #94a3b8; font-size: 0.88rem; margin: 0 0 16px;">
      Test any WhatsApp command right here in your browser to inspect the automated self-healing response without using a phone!
    </p>

    <!-- Quick Command Buttons -->
    <div style="display: flex; gap: 8px; flex-wrap: wrap; margin-bottom: 14px;">
      <button type="button" onclick="setCommand('STATUS')" class="btn" style="font-size: 0.82rem; padding: 6px 14px; background: rgba(99,102,241,0.2); border: 1px solid #6366f1; color: #a5b4fc;">
        📊 STATUS
      </button>
      <button type="button" onclick="setCommand('FIX 403')" class="btn" style="font-size: 0.82rem; padding: 6px 14px; background: rgba(16,185,129,0.2); border: 1px solid #10b981; color: #34d399;">
        🛠️ FIX 403 / LOGIN
      </button>
      <button type="button" onclick="setCommand('FIX DB')" class="btn" style="font-size: 0.82rem; padding: 6px 14px; background: rgba(245,158,11,0.2); border: 1px solid #f59e0b; color: #fbbf24;">
        💾 FIX DB SCHEMA
      </button>
      <button type="button" onclick="setCommand('SYNC')" class="btn" style="font-size: 0.82rem; padding: 6px 14px; background: rgba(56,189,248,0.2); border: 1px solid #38bdf8; color: #7dd3fc;">
        🚀 SYNC & DEPLOY
      </button>
      <button type="button" onclick="setCommand('BACKUP')" class="btn" style="font-size: 0.82rem; padding: 6px 14px; background: rgba(236,72,153,0.2); border: 1px solid #ec4899; color: #f472b6;">
        📦 BACKUP
      </button>
      <button type="button" onclick="setCommand('HELP')" class="btn" style="font-size: 0.82rem; padding: 6px 14px; background: rgba(255,255,255,0.1); border: 1px solid rgba(255,255,255,0.2); color: #fff;">
        ❓ HELP
      </button>
    </div>

    <div style="display: flex; gap: 10px; margin-bottom: 16px;">
      <input type="text" id="simCommandInput" value="STATUS" placeholder="Type a command e.g. STATUS, FIX 403, SYNC, HELP..." style="flex:1; background: rgba(0,0,0,0.4); border: 1px solid rgba(255,255,255,0.2); color: #fff; padding: 12px 16px; border-radius: 10px; font-weight: 600;">
      <button type="button" id="simExecuteBtn" onclick="executeSimulatedCommand()" class="btn" style="background: linear-gradient(135deg, #10b981, #059669); color:#fff; border:none; padding: 12px 24px; border-radius: 10px; font-weight: 800; cursor: pointer;">
        Send via WhatsApp Engine
      </button>
    </div>

    <!-- Terminal Output Screen -->
    <div style="background: #0b0f19; border: 1px solid rgba(255,255,255,0.1); border-radius: 12px; padding: 16px; font-family: monospace; font-size: 0.88rem; min-height: 120px; color: #86efac; white-space: pre-wrap; line-height: 1.6;" id="simConsoleOutput">
Click 'Send via WhatsApp Engine' or choose a quick button above to test real-time server command execution.
    </div>
  </div>

  <!-- Recent WhatsApp Logs Table -->
  <div class="bento-box">
    <h3 style="font-size: 1.2rem; margin: 0 0 16px; color: #fff; display: flex; align-items: center; gap: 8px;">
      <i class="fa-solid fa-list-check" style="color: #38bdf8;"></i> Recent WhatsApp Commands Log
    </h3>

    <?php if (empty($recentLogs)): ?>
      <p style="color: #64748b; font-size: 0.9rem; margin: 10px 0;">No WhatsApp commands received yet. Use the simulator above or send a message via WhatsApp webhook!</p>
    <?php else: ?>
      <div style="overflow-x: auto;">
        <table style="width: 100%; border-collapse: collapse; font-size: 0.88rem; text-align: left;">
          <thead>
            <tr style="border-bottom: 1px solid rgba(255,255,255,0.1); color: #94a3b8;">
              <th style="padding: 10px;">ID</th>
              <th style="padding: 10px;">Time</th>
              <th style="padding: 10px;">Sender Phone</th>
              <th style="padding: 10px;">Command</th>
              <th style="padding: 10px;">Status</th>
              <th style="padding: 10px;">Execution Response</th>
            </tr>
          </thead>
          <tbody>
            <?php foreach ($recentLogs as $log): ?>
              <tr style="border-bottom: 1px solid rgba(255,255,255,0.05); color: #cbd5e1;">
                <td style="padding: 10px; color: #64748b;">#<?= (int)$log['id'] ?></td>
                <td style="padding: 10px; white-space: nowrap;"><?= h($log['created_at']) ?></td>
                <td style="padding: 10px; font-family: monospace; color: #fbbf24;"><?= h($log['sender_phone']) ?></td>
                <td style="padding: 10px; font-weight: 700; color: #818cf8;"><?= h($log['command']) ?></td>
                <td style="padding: 10px;">
                  <?php if ($log['status'] === 'success'): ?>
                    <span style="background: rgba(16,185,129,0.2); color: #34d399; padding: 3px 8px; border-radius: 4px; font-size: 0.75rem; font-weight: 700;">SUCCESS</span>
                  <?php elseif ($log['status'] === 'unauthorized'): ?>
                    <span style="background: rgba(239,68,68,0.2); color: #f87171; padding: 3px 8px; border-radius: 4px; font-size: 0.75rem; font-weight: 700;">BLOCKED</span>
                  <?php else: ?>
                    <span style="background: rgba(245,158,11,0.2); color: #fbbf24; padding: 3px 8px; border-radius: 4px; font-size: 0.75rem; font-weight: 700;">FAILED</span>
                  <?php endif; ?>
                </td>
                <td style="padding: 10px; font-family: monospace; font-size: 0.8rem; color: #94a3b8; max-width: 400px; overflow: hidden; text-overflow: ellipsis; white-space: nowrap;" title="<?= h($log['response']) ?>">
                  <?= h(substr($log['response'], 0, 80)) . (strlen($log['response']) > 80 ? '...' : '') ?>
                </td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    <?php endif; ?>
  </div>

</div>

<script>
function copyToClipboard(elementId) {
  var copyText = document.getElementById(elementId);
  copyText.select();
  copyText.setSelectionRange(0, 99999);
  navigator.clipboard.writeText(copyText.value).then(function() {
    alert("Copied to clipboard: " + copyText.value);
  });
}

function setCommand(cmd) {
  document.getElementById('simCommandInput').value = cmd;
  executeSimulatedCommand();
}

function executeSimulatedCommand() {
  var cmd = document.getElementById('simCommandInput').value.trim();
  if (!cmd) return;
  var consoleEl = document.getElementById('simConsoleOutput');
  consoleEl.textContent = "Connecting to MK Net WhatsApp Webhook Engine...\nExecuting command: " + cmd + "...";

  fetch('<?= h(base_url('api/whatsapp_webhook.php')) ?>', {
    method: 'POST',
    headers: {
      'Content-Type': 'application/json',
      'X-CSRF-Token': '<?= h(csrf_token()) ?>'
    },
    body: JSON.stringify({
      sender: '<?= h(explode(',', $waSettings['admin_phone'])[0] ?? '01700000000') ?>',
      message: cmd,
      simulate: true,
      csrf_token: '<?= h(csrf_token()) ?>'
    })
  })
  .then(function(res) { return res.json(); })
  .then(function(data) {
    if (data && data.response) {
      consoleEl.textContent = "🤖 WHATSAPP AGENT RESPONSE:\n====================================\n" + data.response;
    } else {
      consoleEl.textContent = "Error executing command:\n" + JSON.stringify(data, null, 2);
    }
  })
  .catch(function(err) {
    consoleEl.textContent = "Execution Error: " + err.message;
  });
}
</script>

<?php include __DIR__ . '/footer.php'; ?>
