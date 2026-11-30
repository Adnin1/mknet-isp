<?php
declare(strict_types=1);

require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../includes/RateLimiter.php';

if (session_status() === PHP_SESSION_NONE) session_start();
$pageTitle = 'Register New Connection — MK Net ISP';
$metaDescription = 'Join MK Net ISP with high-speed fiber internet, free standard installation, free ONU and Wi-Fi router, and instant self-care access.';

$errors = [];
$old = [
  'name' => '',
  'email' => '',
  'phone' => '',
  'installation_address' => '',
  'service_area' => '',
  'package' => '',
  'ref' => ''
];

$prefRef = trim((string)($_GET['ref'] ?? ''));
if ($prefRef !== '') {
  $old['ref'] = $prefRef;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
  if (!csrf_verify()) {
    $errors[] = "Security token expired. Please refresh the page and submit again.";
  } else {
    $old['name'] = trim((string)($_POST['name'] ?? ''));
    $old['email'] = strtolower(trim((string)($_POST['email'] ?? '')));
    $rawPhone = trim((string)($_POST['phone'] ?? ''));
    $old['phone'] = preg_replace('/[^0-9+]/', '', $rawPhone);
    $old['installation_address'] = trim((string)($_POST['installation_address'] ?? ''));
    $old['service_area'] = trim((string)($_POST['service_area'] ?? ''));
    $password = (string)($_POST['password'] ?? '');
    $packageId = filter_input(INPUT_POST, 'package', FILTER_VALIDATE_INT);
    $old['package'] = $packageId ? (string)$packageId : '';
    $refCode = strtoupper(trim((string)($_POST['ref'] ?? '')));
    $old['ref'] = $refCode;

    // Rate limiting per IP to prevent spam registrations
    $clientIp = $_SERVER['REMOTE_ADDR'] ?? '127.0.0.1';
    $rateCheck = RateLimiter::check($pdo, 'register:' . $clientIp);
    if (!$rateCheck['allowed']) {
      $errors[] = "Too many registration attempts from your IP. Please try again later.";
    }

    // Name validation
    if ($old['name'] === '' || strlen($old['name']) < 3) {
      $errors[] = "Please enter your full name (minimum 3 characters).";
    }

    // Email validation
    if (!filter_var($old['email'], FILTER_VALIDATE_EMAIL)) {
      $errors[] = "Please enter a valid email address.";
    }

    // Phone normalization and validation
    $normalizedPhone = $old['phone'];
    if (str_starts_with($normalizedPhone, '+880')) {
      $normalizedPhone = '0' . substr($normalizedPhone, 4);
    } elseif (str_starts_with($normalizedPhone, '880')) {
      $normalizedPhone = '0' . substr($normalizedPhone, 3);
    }
    if (!preg_match('/^01[3-9]\d{8}$/', $normalizedPhone)) {
      $errors[] = "Please enter a valid 11-digit Bangladesh mobile number (e.g., 017XXXXXXXX).";
    }

    // Address validation
    if ($old['installation_address'] === '' || strlen($old['installation_address']) < 5) {
      $errors[] = "Please provide your detailed service installation address.";
    }

    // NIST SP 800-63B-4 Section 5.1.1.2 (Single-Factor Passwords):
    $passErrors = validate_password_strength($password);
    foreach ($passErrors as $pe) {
      $errors[] = $pe;
    }

    // Package validation
    if (!$packageId) {
      $errors[] = "Please select an internet package.";
    } else {
      try {
        $chkPkg = $pdo->prepare("SELECT id, name, speed_mbps FROM packages WHERE id=? AND visible=1 LIMIT 1");
        $chkPkg->execute([$packageId]);
        $selectedPackage = $chkPkg->fetch(PDO::FETCH_ASSOC);
        if (!$selectedPackage) {
          $errors[] = "The selected package is currently unavailable. Please choose another.";
        }
      } catch (Throwable $ePkgChk) {
        $errors[] = "Package catalog is temporarily unavailable. Please try again shortly.";
      }
    }

    // Duplicate email and phone checks
    if (empty($errors)) {
      try {
        $chkEmail = $pdo->prepare("SELECT id FROM users WHERE email = ? LIMIT 1");
        $chkEmail->execute([$old['email']]);
        if ($chkEmail->fetch()) {
          $errors[] = "An account with this email address already exists. Please log in instead.";
        }

        $chkPhone = $pdo->prepare("SELECT id FROM users WHERE phone = ? LIMIT 1");
        $chkPhone->execute([$normalizedPhone]);
        if ($chkPhone->fetch()) {
          $errors[] = "An account with this phone number already exists. Please log in instead.";
        }
      } catch (Throwable $eDupChk) {
        $errors[] = "Account verification is temporarily unavailable. Please try again shortly.";
      }
    }

    // Process registration atomically
    if (empty($errors)) {
      $pdo->beginTransaction();
      try {
        $hash = mknet_password_hash($password);
        $myReferralCode = strtoupper(substr(bin2hex(random_bytes(4)), 0, 8));

        // Referral attribution lookup
        $referredBy = null;
        if ($refCode !== '') {
          $r = $pdo->prepare("SELECT id FROM users WHERE referral_code = ? LIMIT 1");
          $r->execute([$refCode]);
          $refUser = $r->fetch(PDO::FETCH_ASSOC);
          if ($refUser) {
            $referredBy = (int)$refUser['id'];
          }
        }

        $speedMbps = (int)($selectedPackage['speed_mbps'] ?? 20);

        // Inspect actual `users` columns so registration succeeds even if live DB schema lags migrations
        $userCols = [];
        try {
          $colStmt = $pdo->query("SHOW COLUMNS FROM users");
          if ($colStmt) {
            foreach ($colStmt->fetchAll(PDO::FETCH_ASSOC) as $colRow) {
              if (!empty($colRow['Field'])) {
                $userCols[(string)$colRow['Field']] = true;
              }
            }
          }
        } catch (Throwable $eCols) {}

        $insertMap = [
          'name'                 => $old['name'],
          'full_name'            => $old['name'],
          'email'                => $old['email'],
          'phone'                => $normalizedPhone,
          'password'             => $hash,
          'password_hash'        => $hash,
          'package_speed_mbps'   => $speedMbps,
          'package_id'           => $packageId,
          'referral_code'        => $myReferralCode,
          'referred_by_user_id'  => $referredBy,
          'account_status'       => 'pending_verification',
          'service_status'       => 'pending_activation',
          'installation_address' => $old['installation_address'],
          'service_area'         => $old['service_area'] ?: 'General Coverage',
        ];
        if ($userCols !== []) {
          $insertMap = array_intersect_key($insertMap, $userCols);
        }
        if (empty($insertMap['email']) || empty($insertMap['password'])) {
          throw new RuntimeException('Core users columns missing.');
        }
        $colNames = array_keys($insertMap);
        $placeholders = implode(',', array_fill(0, count($colNames), '?'));
        $insSql = "INSERT INTO users (" . implode(', ', $colNames) . ", created_at) VALUES ($placeholders, NOW())";
        if ($userCols !== [] && empty($userCols['created_at'])) {
          $insSql = "INSERT INTO users (" . implode(', ', $colNames) . ") VALUES ($placeholders)";
        }
        $insUser = $pdo->prepare($insSql);
        $insUser->execute(array_values($insertMap));

        $userId = (int)$pdo->lastInsertId();

        // Assign stable unique Customer ID: MK-0001XXXX
        $customerId = 'MK-' . str_pad((string)$userId, 8, '0', STR_PAD_LEFT);
        if ($userCols === [] || !empty($userCols['customer_id'])) {
          try {
            $pdo->prepare("UPDATE users SET customer_id = ? WHERE id = ?")->execute([$customerId, $userId]);
          } catch (Throwable $eCid) {}
        }

        $pdo->commit();

        // Auxiliary onboarding records (non-blocking if optional tables are not yet migrated)
        try {
          $orderNumber = 'SO-' . date('Ym') . '-' . str_pad((string)$userId, 5, '0', STR_PAD_LEFT);
          $insOrder = $pdo->prepare(
            "INSERT INTO service_orders (
              order_number, user_id, package_id, status,
              installation_address, service_area,
              welcome_benefits_applied, free_installation, free_equipment, free_package_change
            ) VALUES (?,?,?,'submitted',?,?,1,1,1,1)"
          );
          $insOrder->execute([
            $orderNumber,
            $userId,
            $packageId,
            $old['installation_address'],
            $old['service_area'] ?: 'General Coverage'
          ]);
          $orderId = (int)$pdo->lastInsertId();

          $insJob = $pdo->prepare(
            "INSERT INTO installation_jobs (
              service_order_id, user_id, status, notes
            ) VALUES (?,?,'not_scheduled','Welcome connection requested. Free standard installation and ONU/router assigned.')"
          );
          $insJob->execute([$orderId, $userId]);
        } catch (Throwable $eOrd) {}

        // Referral record
        if ($referredBy) {
          try {
            $insRef = $pdo->prepare(
              "INSERT INTO referrals (referrer_user_id, referred_user_id, code, referral_code, status, reward_amount, created_at)
               VALUES (?,?,?,?,'pending',0.00,NOW())"
            );
            $insRef->execute([$referredBy, $userId, $refCode, $refCode]);

            if (class_exists('Notifier')) {
              Notifier::send(
                $pdo,
                $referredBy,
                'New Referral Registered!',
                $old['name'] . ' joined using your referral code. Reward will qualify upon first invoice payment.',
                'referral'
              );
            }
          } catch (Throwable $eRef) {}
        }

        // Email verification token
        $rawToken = bin2hex(random_bytes(32));
        try {
          $pdo->prepare("INSERT INTO email_verifications (user_id, token_hash, expires_at) VALUES (?,?,?)")
              ->execute([$userId, hash('sha256', $rawToken), date('Y-m-d H:i:s', time() + 86400)]);
        } catch (Throwable $t) {}

        try {
          if (class_exists('Notifier')) {
            Notifier::send(
              $pdo,
              $userId,
              'Welcome to MK Net ISP!',
              'Your Customer ID is ' . $customerId . '. Your installation order has been received.',
              'welcome'
            );
          }
        } catch (Throwable $eNotif) {}

        // Successful registration: establish secure session with regenerated ID
        session_regenerate_id(true);
        $_SESSION['user_id'] = $userId;
        $_SESSION['customer_id'] = $customerId;
        $_SESSION['user_name'] = $old['name'];
        $_SESSION['user_email'] = $old['email'];
        $_SESSION['account_status'] = 'pending_verification';
        $_SESSION['service_status'] = 'pending_activation';
        $_SESSION['auth_hash_sig'] = substr(hash('sha256', (string)$hash), 0, 16);

        header("Location: " . base_url("pages/selfcare_dashboard.php?registered=1"));
        exit;
      } catch (Throwable $ex) {
        if ($pdo->inTransaction()) {
          $pdo->rollBack();
        }
        $errors[] = "An unexpected database error occurred during registration. Please try again.";
        if (function_exists('app_log')) {
          app_log('register', 'Registration failed: ' . $ex->getMessage());
        }
      }
    }
  }
}

include __DIR__ . '/../includes/header.php';

$packages = [];
try {
  $packages = $pdo->query("SELECT id, name, speed_mbps, price_bdt, category FROM packages WHERE visible=1 ORDER BY speed_mbps ASC")->fetchAll(PDO::FETCH_ASSOC);
} catch (Throwable $ePkgs) {
  $packages = [];
}
?>

<main class="container" style="padding: 40px 20px; max-width: 800px; margin: 0 auto;">

  <!-- Header Title & Welcome Benefits Strip -->
  <div style="text-align: center; margin-bottom: 30px;">
    <h1 style="font-size: 2.2rem; font-weight: 800; margin-bottom: 8px;">
      Register New Internet Connection
    </h1>
    <p style="color: #94a3b8; font-size: 1rem;">
      Create your MK Net subscriber account in minutes. Get connected with high-speed optical fiber.
    </p>

    <!-- Welcome Benefits Strip -->
    <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap: 12px; margin-top: 24px; text-align: left;">
      <div style="background: rgba(16,185,129,0.1); border: 1px solid rgba(16,185,129,0.3); border-radius: 12px; padding: 14px 16px; display: flex; align-items: center; gap: 12px;">
        <i class="fa-solid fa-wrench" style="color: #34d399; font-size: 1.4rem;"></i>
        <div>
          <div style="color: #34d399; font-weight: 700; font-size: 0.9rem;">Free Installation</div>
          <div style="color: #cbd5e1; font-size: 0.8rem;">Standard setup fee: ৳০</div>
        </div>
      </div>
      <div style="background: rgba(99,102,241,0.1); border: 1px solid rgba(99,102,241,0.3); border-radius: 12px; padding: 14px 16px; display: flex; align-items: center; gap: 12px;">
        <i class="fa-solid fa-router" style="color: #818cf8; font-size: 1.4rem;"></i>
        <div>
          <div style="color: #818cf8; font-weight: 700; font-size: 0.9rem;">Free ONU & Router</div>
          <div style="color: #cbd5e1; font-size: 0.8rem;">Assigned equipment: ৳০</div>
        </div>
      </div>
      <div style="background: rgba(245,158,11,0.1); border: 1px solid rgba(245,158,11,0.3); border-radius: 12px; padding: 14px 16px; display: flex; align-items: center; gap: 12px;">
        <i class="fa-solid fa-gift" style="color: #fbbf24; font-size: 1.4rem;"></i>
        <div>
          <div style="color: #fbbf24; font-weight: 700; font-size: 0.9rem;">6+1 Month Promo</div>
          <div style="color: #cbd5e1; font-size: 0.8rem;">Pay 6 mo → Get 1 mo free</div>
        </div>
      </div>
    </div>
  </div>

  <div class="card" style="background: rgba(30,41,59,0.85); backdrop-filter: blur(16px); border: 1px solid rgba(255,255,255,0.12); border-radius: 20px; padding: 36px; color: #fff; box-shadow: 0 15px 40px rgba(0,0,0,0.5);">

    <?php if (!empty($errors)): ?>
      <div style="background: rgba(239,68,68,0.15); border: 1px solid #ef4444; color: #fca5a5; padding: 14px 18px; border-radius: 12px; margin-bottom: 24px; font-size: 0.9rem;">
        <div style="font-weight: 700; margin-bottom: 6px;"><i class="fa-solid fa-triangle-exclamation"></i> Please correct the following:</div>
        <ul style="margin: 0; padding-left: 20px;">
          <?php foreach ($errors as $err): ?>
            <li style="margin-bottom: 3px;"><?= h($err) ?></li>
          <?php endforeach; ?>
        </ul>
      </div>
    <?php endif; ?>

    <form method="post" action="<?= base_url('pages/register.php') ?>" id="registrationForm">
      <?= csrf_field() ?>

      <!-- 1. Customer Personal Info -->
      <h3 style="color: #818cf8; font-size: 1.15rem; font-weight: 700; margin-top: 0; margin-bottom: 16px; border-bottom: 1px solid rgba(255,255,255,0.08); padding-bottom: 8px;">
        <i class="fa-solid fa-user"></i> 1. Subscriber Identity
      </h3>

      <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(280px, 1fr)); gap: 16px; margin-bottom: 20px;">
        <div>
          <label style="display: block; color: #cbd5e1; font-weight: 600; font-size: 0.9rem; margin-bottom: 6px;">
            Full Name <span style="color: #ef4444;">*</span>
          </label>
          <input type="text" name="name" value="<?= h($old['name']) ?>" required placeholder="e.g. Mohammad Rahim" style="width: 100%; padding: 12px 14px; border-radius: 10px; background: rgba(15,23,42,0.9); border: 1px solid rgba(255,255,255,0.2); color: #fff; box-sizing: border-box;">
        </div>

        <div>
          <label style="display: block; color: #cbd5e1; font-weight: 600; font-size: 0.9rem; margin-bottom: 6px;">
            Mobile Number (11 Digits) <span style="color: #ef4444;">*</span>
          </label>
          <input type="text" name="phone" value="<?= h($old['phone']) ?>" required placeholder="017XXXXXXXX" style="width: 100%; padding: 12px 14px; border-radius: 10px; background: rgba(15,23,42,0.9); border: 1px solid rgba(255,255,255,0.2); color: #fff; box-sizing: border-box;">
        </div>
      </div>

      <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(280px, 1fr)); gap: 16px; margin-bottom: 24px;">
        <div>
          <label style="display: block; color: #cbd5e1; font-weight: 600; font-size: 0.9rem; margin-bottom: 6px;">
            Email Address <span style="color: #ef4444;">*</span>
          </label>
          <input type="email" name="email" value="<?= h($old['email']) ?>" required placeholder="rahim@example.com" style="width: 100%; padding: 12px 14px; border-radius: 10px; background: rgba(15,23,42,0.9); border: 1px solid rgba(255,255,255,0.2); color: #fff; box-sizing: border-box;">
        </div>

        <div>
          <label style="display: block; color: #cbd5e1; font-weight: 600; font-size: 0.9rem; margin-bottom: 6px;">
            Create Password / Passphrase (min 15 chars) <span style="color: #ef4444;">*</span>
          </label>
          <input type="password" name="password" required minlength="15" maxlength="128" autocomplete="new-password" placeholder="•••••••••••••••" style="width: 100%; padding: 12px 14px; border-radius: 10px; background: rgba(15,23,42,0.9); border: 1px solid rgba(255,255,255,0.2); color: #fff; box-sizing: border-box;">
        </div>
      </div>

      <!-- 2. Installation Location -->
      <h3 style="color: #38bdf8; font-size: 1.15rem; font-weight: 700; margin-bottom: 16px; border-bottom: 1px solid rgba(255,255,255,0.08); padding-bottom: 8px;">
        <i class="fa-solid fa-location-dot"></i> 2. Service Installation Address
      </h3>

      <div style="margin-bottom: 16px;">
        <label style="display: block; color: #cbd5e1; font-weight: 600; font-size: 0.9rem; margin-bottom: 6px;">
          Detailed House / Flat / Road / Landmark Address <span style="color: #ef4444;">*</span>
        </label>
        <textarea name="installation_address" rows="2" required placeholder="House # 12, Road # 4, Block B, Floor 3A..." style="width: 100%; padding: 12px 14px; border-radius: 10px; background: rgba(15,23,42,0.9); border: 1px solid rgba(255,255,255,0.2); color: #fff; box-sizing: border-box;"><?= h($old['installation_address']) ?></textarea>
      </div>

      <div style="margin-bottom: 24px;">
        <label style="display: block; color: #cbd5e1; font-weight: 600; font-size: 0.9rem; margin-bottom: 6px;">
          Area / Coverage POP Location
        </label>
        <input type="text" name="service_area" value="<?= h($old['service_area']) ?>" placeholder="e.g. Dhanmondi, Mirpur, Uttara, Mohammadpur..." style="width: 100%; padding: 12px 14px; border-radius: 10px; background: rgba(15,23,42,0.9); border: 1px solid rgba(255,255,255,0.2); color: #fff; box-sizing: border-box;">
      </div>

      <!-- 3. Package & Referral -->
      <h3 style="color: #34d399; font-size: 1.15rem; font-weight: 700; margin-bottom: 16px; border-bottom: 1px solid rgba(255,255,255,0.08); padding-bottom: 8px;">
        <i class="fa-solid fa-box-open"></i> 3. Internet Package & Welcome Perks
      </h3>

      <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(280px, 1fr)); gap: 16px; margin-bottom: 24px;">
        <div>
          <label style="display: block; color: #cbd5e1; font-weight: 600; font-size: 0.9rem; margin-bottom: 6px;">
            Choose Initial Package <span style="color: #ef4444;">*</span>
          </label>
          <select name="package" required style="width: 100%; padding: 12px 14px; border-radius: 10px; background: rgba(15,23,42,0.9); border: 1px solid rgba(255,255,255,0.2); color: #fff; box-sizing: border-box;">
            <option value="">-- Select an Internet Package --</option>
            <?php foreach ($packages as $p):
              $price = (float)($p['price_bdt'] > 0 ? $p['price_bdt'] : 999);
            ?>
              <option value="<?= (int)$p['id'] ?>" <?= ($old['package'] === (string)$p['id']) ? 'selected' : '' ?>>
                <?= h($p['name']) ?> (<?= (int)$p['speed_mbps'] ?> Mbps) — <?= number_format($price, 0) ?> BDT/mo
              </option>
            <?php endforeach; ?>
          </select>
        </div>

        <div>
          <label style="display: block; color: #cbd5e1; font-weight: 600; font-size: 0.9rem; margin-bottom: 6px;">
            Referral Code (Optional)
          </label>
          <input type="text" name="ref" value="<?= h($old['ref']) ?>" placeholder="e.g. 547A17E8" style="width: 100%; padding: 12px 14px; border-radius: 10px; background: rgba(15,23,42,0.9); border: 1px solid rgba(255,255,255,0.2); color: #fff; box-sizing: border-box;">
        </div>
      </div>

      <div style="background: rgba(15,23,42,0.6); padding: 16px; border-radius: 12px; margin-bottom: 24px; border: 1px solid rgba(255,255,255,0.08); font-size: 0.85rem; color: #94a3b8;">
        <i class="fa-solid fa-circle-info" style="color: #38bdf8;"></i>
        Account registration assigns your unique <strong>Customer ID</strong> and registers your installation order. Internet service is activated following equipment setup and verified invoice payment.
      </div>

      <button type="submit" style="width: 100%; background: linear-gradient(135deg, #10b981, #059669); color: #fff; padding: 16px; border-radius: 12px; font-weight: 800; font-size: 1.05rem; border: none; cursor: pointer; box-shadow: 0 4px 20px rgba(16,185,129,0.4); display: flex; align-items: center; justify-content: center; gap: 10px;">
        Create Account & Register Connection <i class="fa-solid fa-arrow-right"></i>
      </button>
    </form>

    <div style="text-align: center; margin-top: 24px; font-size: 0.92rem; color: #94a3b8;">
      Already an active subscriber? <a href="<?= base_url('pages/selfcare_login.php') ?>" style="color: #818cf8; font-weight: 700; text-decoration: none;">Sign in to Self Care Portal</a>
    </div>

  </div>
</main>

<?php include __DIR__ . '/../includes/footer.php'; ?>
