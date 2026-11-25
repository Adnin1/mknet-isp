<?php
require_once __DIR__ . '/../config.php';
$pageTitle = 'Checkout — MK Net';
if (session_status() === PHP_SESSION_NONE) session_start();

// Tax rate: Bangladesh broadband/ISP bills have carried a reduced VAT
// (historically 5%) plus, since a Jan-2025 policy change, an additional
// 10% supplementary duty was reported for broadband specifically
// (total ~15.5%). Tax policy is not something this code can verify for
// you in real time - CONFIRM THE CURRENT RATE WITH YOUR ACCOUNTANT OR
// THE NATIONAL BOARD OF REVENUE (NBR) before launch and update the
// figure below. This is the one number in the whole project you should
// not trust blindly from generated code.
if (!defined('TAX_RATE_PERCENT')) {
    define('TAX_RATE_PERCENT', mknet_tax_rate_percent($pdo));
}

if (empty($_SESSION['user_id'])) {
    $_SESSION['post_login_redirect'] = base_url('pages/checkout.php') . '?' . http_build_query($_GET);
    header('Location: ' . base_url('pages/selfcare_login.php') . '?notice=' . urlencode('Please log in to continue checkout.'));
    exit;
}
if (!SessionManager::touch($pdo)) { header("Location: login.php"); exit; }
$userId = (int)$_SESSION['user_id'];

$stmt = $pdo->prepare("SELECT * FROM users WHERE id=?");
$stmt->execute([$userId]);
$user = $stmt->fetch();

// ---- Resolve what's being purchased ----
$packageId = filter_input(INPUT_GET, 'package_id', FILTER_VALIDATE_INT) ?: filter_input(INPUT_POST, 'package_id', FILTER_VALIDATE_INT);
$bundleId = filter_input(INPUT_GET, 'bundle_id', FILTER_VALIDATE_INT) ?: filter_input(INPUT_POST, 'bundle_id', FILTER_VALIDATE_INT);
$durationDays = filter_input(INPUT_GET, 'duration_days', FILTER_VALIDATE_INT);
if ($durationDays === null || $durationDays === false) {
    $durationDays = filter_input(INPUT_POST, 'duration_days', FILTER_VALIDATE_INT);
}
if (!$durationDays || $durationDays < 1 || $durationDays > 365) {
    $durationDays = 30;
}
$promoCode = trim((string)($_GET['promo'] ?? $_POST['promo'] ?? ''));
$is6Plus1Promo = ($durationDays === 180 && $promoCode === '6_plus_1');

$addonIdsRaw = $_GET['addons'] ?? $_POST['addons'] ?? '';
$addonIds = array_filter(array_map('intval', explode(',', (string)$addonIdsRaw)));

if (!$packageId && !$bundleId) {
    header("Location: /pages/packages.php?error=" . urlencode('Please select a package first.'));
    exit;
}

$item = null;
$itemLabel = '';
if ($packageId) {
    $s = $pdo->prepare("SELECT * FROM packages WHERE id=? AND visible=1");
    $s->execute([$packageId]);
    $item = $s->fetch();
    $itemLabel = $item['name'] ?? '';
    if ($is6Plus1Promo) {
        $itemLabel .= ' (Pay 6 Mo, Get 1 Mo FREE Promo)';
    } elseif ($durationDays != 30) {
        $itemLabel .= " ({$durationDays} Days Custom Plan)";
    }
} elseif ($bundleId) {
    $s = $pdo->prepare("SELECT * FROM bundles WHERE id=? AND visible=1");
    $s->execute([$bundleId]);
    $item = $s->fetch();
    $itemLabel = $item['name'] ?? '';
}
if (!$item) {
    header("Location: /pages/packages.php?error=" . urlencode('That package could not be found.'));
    exit;
}

$rawPrice = (string)($item['price_bdt'] ?? $item['price'] ?? '0');
$monthlyPricePaisa = mknet_decimal_to_paisa($rawPrice);

// Promo price (already-active discount on the package itself, if any)
$promoActive = false;
if (!empty($item['promo_price']) && !empty($item['promo_start']) && !empty($item['promo_end'])) {
    if (strtotime($item['promo_start']) <= time() && time() <= strtotime($item['promo_end'])) {
        $promoActive = true;
        $monthlyPricePaisa = mknet_decimal_to_paisa($item['promo_price']);
    }
}

if ($is6Plus1Promo) {
    // Pay for 6 months, service granted for 7 calendar months upon settlement
    $basePaisa = $monthlyPricePaisa * 6;
} elseif ($durationDays > 0 && $durationDays != 30) {
    // Canonical Exact-Paisa Integer Arithmetic (Half-Up Rounding):
    // total_paisa = floor((monthly_price_paisa * duration_days + 15) / 30)
    // Eliminates binary floating-point rounding drift across all pricing tiers & durations
    $basePaisa = mknet_calc_prorata_paisa($monthlyPricePaisa, (int)$durationDays);
} else {
    $basePaisa = $monthlyPricePaisa;
}
$baseAmountStr = mknet_paisa_to_decimal($basePaisa);
$baseAmount = (float)$baseAmountStr;

$selectedAddons = [];
$addonsPaisa = 0;
if ($addonIds) {
    $in = implode(',', array_fill(0, count($addonIds), '?'));
    $s = $pdo->prepare("SELECT * FROM addons WHERE id IN ($in) AND visible=1");
    $s->execute($addonIds);
    $selectedAddons = $s->fetchAll();
    foreach ($selectedAddons as $a) {
        $addonsPaisa += mknet_decimal_to_paisa($a['price'] ?? 0);
    }
}

$subtotalPaisa = $basePaisa + $addonsPaisa;
$subtotalStr = mknet_paisa_to_decimal($subtotalPaisa);
$subtotal = (float)$subtotalStr;

$step = $_POST['step'] ?? 'review';
$error = '';

// ---- Coupon / Referral (stored in session as the checkout "draft") ----
if (!isset($_SESSION['checkout_draft']) || $_SESSION['checkout_draft']['item_key'] !== "{$packageId}-{$bundleId}-{$addonIdsRaw}-{$durationDays}") {
    $_SESSION['checkout_draft'] = ['item_key' => "{$packageId}-{$bundleId}-{$addonIdsRaw}-{$durationDays}", 'coupon_id' => null, 'coupon_discount' => 0, 'referral_discount' => 0, 'agreed_terms' => false, 'otp_verified' => false];
}
$draft = &$_SESSION['checkout_draft'];

if ($_SERVER['REQUEST_METHOD'] === 'POST' && !csrf_verify()) {
    $error = "Session expired, please try again.";
    $step = 'review';
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && csrf_verify()) {

    if (isset($_POST['apply_coupon'])) {
        $result = Coupon::validate($pdo, (string)($_POST['coupon_code'] ?? ''), $subtotal);
        if ($result['valid']) {
            $draft['coupon_id'] = $result['coupon']['id'];
            $draft['coupon_code'] = $result['coupon']['code'];
            $draft['coupon_discount'] = $result['discount'];
        } else {
            $error = $result['message'];
        }
        $step = 'review';
    }

    elseif (isset($_POST['apply_referral'])) {
        $code = strtoupper(trim((string)($_POST['referral_code'] ?? '')));
        $r = $pdo->prepare("SELECT id FROM users WHERE referral_code=? AND id<>?");
        $r->execute([$code, $userId]);
        if ($r->fetch()) {
            $draft['referral_code'] = $code;
            $draft['referral_discount'] = round($subtotal * 0.05, 2); // 5% checkout discount for using a referral code
        } else {
            $error = "Invalid referral code.";
        }
        $step = 'review';
    }

    elseif (isset($_POST['proceed_to_otp'])) {
        if (empty($_POST['agree_terms'])) {
            $error = "Please agree to the Terms & Conditions to continue.";
            $step = 'review';
        } else {
            $draft['agreed_terms'] = true;
            try {
                Otp::issue($pdo, $userId, 'email', 'checkout', $user['email']);
                $step = 'otp';
            } catch (RuntimeException $ex) {
                $error = $ex->getMessage();
                $step = 'review';
            }
        }
    }

    elseif (isset($_POST['resend_otp'])) {
        try {
            Otp::issue($pdo, $userId, 'email', 'checkout', $user['email']);
        } catch (RuntimeException $ex) {
            $error = $ex->getMessage();
        }
        $step = 'otp';
    }

    elseif (isset($_POST['verify_otp'])) {
        $code = trim((string)($_POST['otp_code'] ?? ''));
        if (Otp::verify($pdo, 'checkout', $user['email'], $code)) {
            $draft['otp_verified'] = true;
            $step = 'payment';
        } else {
            $draft['otp_verified'] = false;
            $error = "Invalid or expired code.";
            $step = 'otp';
        }
    }

    elseif (isset($_POST['place_order'])) {
        $gateway = $_POST['gateway'] ?? '';
        if (empty($draft['agreed_terms']) || empty($draft['otp_verified'])) {
            $error = "Please complete terms agreement and OTP verification before placing your order.";
            $step = empty($draft['agreed_terms']) ? 'review' : 'otp';
        } elseif (!isset(PaymentGatewayFactory::GATEWAYS[$gateway])) {
            $error = "Please select a valid payment method.";
            $step = 'payment';
        } else {
            $discountPaisa = mknet_decimal_to_paisa($draft['coupon_discount'] ?? 0) + mknet_decimal_to_paisa($draft['referral_discount'] ?? 0);
            $taxablePaisa = max(0, $subtotalPaisa - $discountPaisa);
            $taxRateBps = (int)round((float)TAX_RATE_PERCENT * 100); // basis points
            $taxPaisa = (int)intdiv($taxablePaisa * $taxRateBps + 5000, 10000);
            $totalPaisa = $taxablePaisa + $taxPaisa;

            $discountStr = mknet_paisa_to_decimal($discountPaisa);
            $taxStr = mknet_paisa_to_decimal($taxPaisa);
            $totalStr = mknet_paisa_to_decimal($totalPaisa);
            $discount = (float)$discountStr;
            $tax = (float)$taxStr;
            $total = (float)$totalStr;

            // Activation (addons, package expiry extension, billing cycle, coupon, referral) stays deferred until payment succeeds!
            $meta = [
                'type' => $packageId ? 'package' : 'bundle',
                'deferred_activation' => true,
                'package_id' => $packageId, 'bundle_id' => $bundleId,
                'duration_days' => $durationDays,
                'campaign_code' => $is6Plus1Promo ? '6_plus_1' : null,
                'paid_months' => $is6Plus1Promo ? 6 : 1,
                'bonus_months' => $is6Plus1Promo ? 1 : 0,
                'service_months' => $is6Plus1Promo ? 7 : 1,
                'addons' => array_map(fn($a) => ['id' => $a['id'], 'name' => $a['name'], 'price' => $a['price']], $selectedAddons),
                'subtotal' => $subtotalStr,
                'coupon_id' => $draft['coupon_id'] ?? null,
                'coupon_code' => $draft['coupon_code'] ?? null,
                'coupon_discount' => $discountStr,
                'referral_code' => $draft['referral_code'] ?? null,
                'referral_discount' => $draft['referral_discount'] ?? '0.00',
                'tax_rate_percent' => TAX_RATE_PERCENT, 'tax_amount' => $taxStr,
            ];

            $durationDaysVal = (int)$durationDays;
            try {
                $ins = $pdo->prepare(
                    "INSERT INTO invoices (user_id, package_id, bundle_id, amount, currency, status, meta, duration_days, created_at) VALUES (?,?,?,?,?,?,?,?,?)"
                );
                $ins->execute([$userId, $packageId ?: null, $bundleId ?: null, $totalStr, 'BDT', 'pending', json_encode($meta), $durationDaysVal, date('Y-m-d H:i:s')]);
            } catch (Throwable $eInv) {
                $ins = $pdo->prepare(
                    "INSERT INTO invoices (user_id, package_id, bundle_id, amount, currency, status, meta, created_at) VALUES (?,?,?,?,?,?,?,?)"
                );
                $ins->execute([$userId, $packageId ?: null, $bundleId ?: null, $totalStr, 'BDT', 'pending', json_encode($meta), date('Y-m-d H:i:s')]);
            }
            $invoiceId = (int)$pdo->lastInsertId();

            unset($_SESSION['checkout_draft']);

            $txnId = PaymentGatewayFactory::recordAttempt($pdo, $invoiceId, $userId, $gateway, $totalStr);
            $gatewayObj = PaymentGatewayFactory::make($gateway);
            try {
                $result = $gatewayObj->initiate([
                    'invoice_id' => $invoiceId,
                    'amount' => $totalStr,
                    'currency' => 'BDT',
                    'tran_id' => 'MKNET-' . $invoiceId . '-' . time(),
                    'success_url' => absolute_url("pages/payment_callback.php?invoice_id=" . $invoiceId . '&gateway=' . $gateway),
                    'fail_url' => absolute_url("pages/payment_redirect.php?invoice_id=" . $invoiceId . '&failed=1'),
                    'cancel_url' => absolute_url("pages/payment_redirect.php?invoice_id=" . $invoiceId),
                    'customer_name' => $user['full_name'] ?? $user['email'],
                    'customer_email' => $user['email'],
                    'customer_phone' => $user['phone'] ?? '',
                    'product_name' => $itemLabel,
                ]);
                header("Location: " . $result['url']);
                exit;
            } catch (RuntimeException $ex) {
                app_log('checkout', "Gateway initiate failed: " . $ex->getMessage());
                header("Location: /pages/payment_redirect.php?invoice_id={$invoiceId}&gateway_error=1");
                exit;
            }
        }
    }
}

$discountPaisa = mknet_decimal_to_paisa($draft['coupon_discount'] ?? 0) + mknet_decimal_to_paisa($draft['referral_discount'] ?? 0);
$taxablePaisa = max(0, $subtotalPaisa - $discountPaisa);
$taxRateBps = (int)round((float)TAX_RATE_PERCENT * 100);
$taxPaisa = (int)intdiv($taxablePaisa * $taxRateBps + 5000, 10000);
$totalPaisa = $taxablePaisa + $taxPaisa;
$discount = (float)mknet_paisa_to_decimal($discountPaisa);
$tax = (float)mknet_paisa_to_decimal($taxPaisa);
$total = (float)mknet_paisa_to_decimal($totalPaisa);

include __DIR__ . '/../includes/header.php';
?>
<main class="container">
<div class="card" style="max-width:560px;margin:24px auto;padding:20px;">
  <h2>Checkout</h2>
  <?php if ($error): ?><p style="color:#b00020;background:#ffe6e6;padding:10px;border-radius:6px;"><?= h($error) ?></p><?php endif; ?>

  <!-- Order Summary (always visible) -->
  <div style="background:rgba(0,0,0,0.03);padding:14px;border-radius:8px;margin-bottom:16px;">
    <h3 style="margin-top:0;">Order Summary</h3>
    <div style="display:flex;justify-content:space-between;"><span><?= h($itemLabel) ?></span><span><?= number_format($baseAmount, 2) ?> BDT</span></div>
    <?php foreach ($selectedAddons as $a): ?>
      <div style="display:flex;justify-content:space-between;color:#666;"><span>+ <?= h($a['name']) ?></span><span><?= number_format((float)$a['price'], 2) ?> BDT</span></div>
    <?php endforeach; ?>
    <hr>
    <div style="display:flex;justify-content:space-between;"><span>Subtotal</span><span><?= number_format($subtotal, 2) ?> BDT</span></div>
    <?php if ($discount > 0): ?>
      <div style="display:flex;justify-content:space-between;color:#0a6;"><span>Discount<?= !empty($draft['coupon_code']) ? ' (' . h($draft['coupon_code']) . ')' : '' ?></span><span>-<?= number_format($discount, 2) ?> BDT</span></div>
    <?php endif; ?>
    <div style="display:flex;justify-content:space-between;"><span>VAT/Tax (<?= TAX_RATE_PERCENT ?>%)</span><span><?= number_format($tax, 2) ?> BDT</span></div>
    <hr>
    <div style="display:flex;justify-content:space-between;font-weight:bold;font-size:18px;"><span>Total</span><span><?= number_format($total, 2) ?> BDT</span></div>
  </div>

  <?php if ($step === 'review'): ?>
    <!-- Coupon -->
    <form method="post" style="margin-bottom:10px;display:flex;gap:6px;">
      <?= csrf_field() ?>
      <input type="hidden" name="package_id" value="<?= h($packageId) ?>">
      <input type="hidden" name="bundle_id" value="<?= h($bundleId) ?>">
      <input type="hidden" name="duration_days" value="<?= (int)$durationDays ?>">
      <input type="hidden" name="promo" value="<?= h($promoCode) ?>">
      <input type="hidden" name="addons" value="<?= h($addonIdsRaw) ?>">
      <input type="text" name="coupon_code" placeholder="Coupon / Promo code" style="flex:1;padding:8px;" value="<?= h($draft['coupon_code'] ?? '') ?>">
      <button type="submit" name="apply_coupon" class="btn">Apply</button>
    </form>

    <!-- Referral -->
    <form method="post" style="margin-bottom:16px;display:flex;gap:6px;">
      <?= csrf_field() ?>
      <input type="hidden" name="package_id" value="<?= h($packageId) ?>">
      <input type="hidden" name="bundle_id" value="<?= h($bundleId) ?>">
      <input type="hidden" name="duration_days" value="<?= (int)$durationDays ?>">
      <input type="hidden" name="promo" value="<?= h($promoCode) ?>">
      <input type="hidden" name="addons" value="<?= h($addonIdsRaw) ?>">
      <input type="text" name="referral_code" placeholder="Referral code (optional)" style="flex:1;padding:8px;" value="<?= h($draft['referral_code'] ?? '') ?>">
      <button type="submit" name="apply_referral" class="btn">Apply</button>
    </form>

    <!-- Terms + proceed -->
    <form method="post">
      <?= csrf_field() ?>
      <input type="hidden" name="package_id" value="<?= h($packageId) ?>">
      <input type="hidden" name="bundle_id" value="<?= h($bundleId) ?>">
      <input type="hidden" name="duration_days" value="<?= (int)$durationDays ?>">
      <input type="hidden" name="promo" value="<?= h($promoCode) ?>">
      <input type="hidden" name="addons" value="<?= h($addonIdsRaw) ?>">
      <label style="display:flex;align-items:start;gap:6px;margin-bottom:12px;">
        <input type="checkbox" name="agree_terms" required style="margin-top:4px;">
        <span>I agree to the <a href="/pages/terms.php" target="_blank">Terms & Conditions</a> and authorize this purchase.</span>
      </label>
      <button type="submit" name="proceed_to_otp" class="btn primary" style="width:100%;">Continue to Verification</button>
    </form>

  <?php elseif ($step === 'otp'): ?>
    <p>We've sent a 6-digit confirmation code to <b><?= h($user['email']) ?></b>.</p>
    <?php if (Services::isDevMode()): ?><p class="small-note">Dev mode: check <code>storage/logs/mail.log</code> for the code.</p><?php endif; ?>
    <form method="post">
      <?= csrf_field() ?>
      <input type="hidden" name="package_id" value="<?= h($packageId) ?>">
      <input type="hidden" name="bundle_id" value="<?= h($bundleId) ?>">
      <input type="hidden" name="duration_days" value="<?= (int)$durationDays ?>">
      <input type="hidden" name="promo" value="<?= h($promoCode) ?>">
      <input type="hidden" name="addons" value="<?= h($addonIdsRaw) ?>">
      <input type="text" name="otp_code" placeholder="123456" required autofocus style="display:block;width:100%;margin:8px 0;padding:10px;font-size:20px;letter-spacing:4px;text-align:center;">
      <button type="submit" name="verify_otp" class="btn primary" style="width:100%;">Verify & Continue</button>
    </form>
    <form method="post" style="margin-top:8px;">
      <?= csrf_field() ?>
      <input type="hidden" name="package_id" value="<?= h($packageId) ?>">
      <input type="hidden" name="bundle_id" value="<?= h($bundleId) ?>">
      <input type="hidden" name="duration_days" value="<?= (int)$durationDays ?>">
      <input type="hidden" name="promo" value="<?= h($promoCode) ?>">
      <input type="hidden" name="addons" value="<?= h($addonIdsRaw) ?>">
      <button type="submit" name="resend_otp" class="btn" style="width:100%;">Resend Code</button>
    </form>

  <?php elseif ($step === 'payment'): ?>
    <h3>Choose Payment Method</h3>
    <form method="post">
      <?= csrf_field() ?>
      <input type="hidden" name="package_id" value="<?= h($packageId) ?>">
      <input type="hidden" name="bundle_id" value="<?= h($bundleId) ?>">
      <input type="hidden" name="duration_days" value="<?= (int)$durationDays ?>">
      <input type="hidden" name="promo" value="<?= h($promoCode) ?>">
      <input type="hidden" name="addons" value="<?= h($addonIdsRaw) ?>">
      <?php foreach (PaymentGatewayFactory::GATEWAYS as $key => $g): ?>
        <label style="display:flex;align-items:center;gap:8px;padding:10px;border:1px solid #ddd;border-radius:6px;margin-bottom:8px;cursor:pointer;">
          <input type="radio" name="gateway" value="<?= h($key) ?>" required>
          <?= h($g['label']) ?>
        </label>
      <?php endforeach; ?>
      <button type="submit" name="place_order" class="btn primary" style="width:100%;margin-top:10px;">Place Order — <?= number_format($total, 2) ?> BDT</button>
    </form>
  <?php endif; ?>
</div>
</main>
<?php include __DIR__ . '/../includes/footer.php'; ?>
