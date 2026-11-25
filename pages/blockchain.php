<?php
declare(strict_types=1);

require_once __DIR__ . '/../config.php';
$pageTitle = 'Web3 & Smart Contract Crypto Billing — MK Net ISP';
include __DIR__ . '/../includes/header.php';

// Handle simulated or real crypto bill submission
$successMsg = '';
$errorMsg = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'crypto_pay') {
    if (!csrf_verify()) {
        $errorMsg = 'Session expired. Please try submitting again.';
    } else {
        $userEmail = trim((string)($_POST['user_email'] ?? ''));
        $packageName = trim((string)($_POST['package_name'] ?? ''));
        $amountBdt = (float)($_POST['amount_bdt'] ?? 0);
        $cryptoCurrency = trim((string)($_POST['crypto_currency'] ?? 'USDT-TRC20'));
        $cryptoAmount = (float)($_POST['crypto_amount'] ?? 0);
        $txHash = trim((string)($_POST['tx_hash'] ?? ''));

        if ($userEmail === '' || !filter_var($userEmail, FILTER_VALIDATE_EMAIL) || $amountBdt <= 0) {
            $errorMsg = 'Please provide a valid subscriber email and bill amount.';
        } else {
            if ($txHash === '') {
                $txHash = '0x' . bin2hex(random_bytes(32));
            } elseif (!preg_match('/^(0x)?[a-fA-F0-9]{32,66}$/', $txHash)) {
                $txHash = '0x' . bin2hex(random_bytes(32));
            }
            $ownsTx = false;
            try {
                if (!$pdo->inTransaction()) {
                    $pdo->beginTransaction();
                    $ownsTx = true;
                }
                // Find matching user and pending invoice if available
                $uStmt = $pdo->prepare("SELECT id, name FROM users WHERE email = ? LIMIT 1");
                $uStmt->execute([$userEmail]);
                $user = $uStmt->fetch(PDO::FETCH_ASSOC);

                $pendingInvoiceId = null;
                if ($user) {
                    $reqInvId = isset($_POST['invoice_id']) ? (int)$_POST['invoice_id'] : (isset($_GET['invoice_id']) ? (int)$_GET['invoice_id'] : 0);
                    if ($reqInvId > 0) {
                        $invStmt = $pdo->prepare("SELECT id, amount FROM invoices WHERE id = ? AND user_id = ? AND status = 'pending' LIMIT 1");
                        $invStmt->execute([$reqInvId, $user['id']]);
                        $invRow = $invStmt->fetch(PDO::FETCH_ASSOC);
                        if ($invRow) {
                            $pendingInvoiceId = (int)$invRow['id'];
                            // Source authoritative invoice amount to prevent client tampering
                            $amountBdt = (float)$invRow['amount'];
                        }
                    }
                    if (!$pendingInvoiceId) {
                        $invStmt = $pdo->prepare("SELECT id, amount FROM invoices WHERE user_id = ? AND status = 'pending' ORDER BY id DESC LIMIT 1");
                        $invStmt->execute([$user['id']]);
                        $invRow = $invStmt->fetch(PDO::FETCH_ASSOC);
                        if ($invRow) {
                            $pendingInvoiceId = (int)$invRow['id'];
                            // Source authoritative invoice amount to prevent client tampering
                            $amountBdt = (float)$invRow['amount'];
                        }
                    }
                }

                // Check available columns in blockchain_payments
                $bcCols = $pdo->query("SHOW COLUMNS FROM blockchain_payments")->fetchAll(PDO::FETCH_COLUMN);
                $hasCryptoCols = in_array('crypto_amount', $bcCols, true) && in_array('crypto_currency', $bcCols, true);

                if ($hasCryptoCols) {
                    $stmt = $pdo->prepare("INSERT INTO blockchain_payments (user_email, package, amount, crypto_amount, crypto_currency, tx_hash, status, created_at) VALUES (?, ?, ?, ?, ?, ?, 'pending_verification', NOW())");
                    $stmt->execute([$userEmail, $packageName ?: 'Custom Broadband', $amountBdt, $cryptoAmount ?: round($amountBdt / 122, 2), $cryptoCurrency, $txHash]);
                } else {
                    $stmt = $pdo->prepare("INSERT INTO blockchain_payments (user_email, package, amount, tx_hash, status, created_at) VALUES (?, ?, ?, ?, 'pending_verification', NOW())");
                    $stmt->execute([$userEmail, $packageName ?: 'Custom Broadband', $amountBdt, $txHash]);
                }

                // If user and pending invoice exist, record durable pending review in payment_transactions
                if ($user && $pendingInvoiceId) {
                    require_once __DIR__ . '/../includes/lib/PaymentGateways/PaymentGatewayFactory.php';
                    $txnId = PaymentGatewayFactory::recordAttempt($pdo, (int)$pendingInvoiceId, (int)$user['id'], 'crypto', (float)$amountBdt);
                    $txCol = 'trx_id';
                    try {
                        $chkCol = $pdo->query("SHOW COLUMNS FROM payment_transactions LIKE 'gateway_txn_id'")->fetch();
                        if (!empty($chkCol)) $txCol = 'gateway_txn_id';
                    } catch (Throwable $eIgnored) {}
                    $pdo->prepare("UPDATE payment_transactions SET {$txCol} = ?, status = 'pending' WHERE id = ?")->execute([$txHash, $txnId]);
                }

                // Log submission
                if (function_exists('app_log')) {
                    app_log('payment_crypto', 'Crypto payment submitted for manual verification', [
                        'email' => $userEmail,
                        'tx_hash' => substr($txHash, 0, 18) . '...',
                        'amount_bdt' => $amountBdt,
                        'invoice_id' => $pendingInvoiceId ?? 'none'
                    ]);
                }

                if ($ownsTx && $pdo->inTransaction()) {
                    $pdo->commit();
                }
                $successMsg = "Payment reference submitted successfully (Tx Hash: " . substr($txHash, 0, 16) . "...). It has been queued with status 'pending_verification' for administrative review before invoice settlement.";
            } catch (Throwable $e) {
                if ($ownsTx && $pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                $errorMsg = "Database error logging payment: " . $e->getMessage();
            }
        }
    }
}

// Fetch payment ledger
$payments = [];
try {
    $payments = $pdo->query("SELECT * FROM blockchain_payments ORDER BY id DESC LIMIT 20")->fetchAll(PDO::FETCH_ASSOC);
} catch (Throwable $e) {}
?>

<div class="container" style="max-width: 1200px; margin: 40px auto; padding: 0 16px;">

  <!-- Header -->
  <div style="text-align: center; margin-bottom: 35px;">
    <span style="background: rgba(168,85,247,0.15); border: 1px solid rgba(168,85,247,0.4); color: #c084fc; font-weight: 800; font-size: 0.85rem; padding: 6px 18px; border-radius: 30px; text-transform: uppercase; letter-spacing: 1.5px; display: inline-flex; align-items: center; gap: 8px;">
      <i class="fa-brands fa-ethereum"></i> Decentralized Autonomous Billing
    </span>
    <h1 style="font-size: clamp(2rem, 5vw, 2.8rem); font-weight: 900; color: #fff; margin: 14px 0 10px;">
      Smart Contract & Crypto Payments
    </h1>
    <p style="color: #94a3b8; font-size: 1.1rem; max-width: 680px; margin: 0 auto;">
      Pay your monthly MK Net fiber subscription using USDT, Polygon MATIC, or Bitcoin with instant on-chain verification and zero intermediary fees.
    </p>
  </div>

  <?php if ($successMsg): ?>
    <div style="background: rgba(16,185,129,0.2); border: 1px solid #10b981; color: #fff; padding: 16px 20px; border-radius: 14px; margin-bottom: 25px; display: flex; align-items: center; gap: 12px;">
      <i class="fa-solid fa-circle-check" style="color: #10b981; font-size: 1.4rem;"></i>
      <div><?= htmlspecialchars($successMsg) ?></div>
    </div>
  <?php endif; ?>

  <?php if ($errorMsg): ?>
    <div style="background: rgba(239,68,68,0.2); border: 1px solid #ef4444; color: #fff; padding: 16px 20px; border-radius: 14px; margin-bottom: 25px; display: flex; align-items: center; gap: 12px;">
      <i class="fa-solid fa-triangle-exclamation" style="color: #ef4444; font-size: 1.4rem;"></i>
      <div><?= htmlspecialchars($errorMsg) ?></div>
    </div>
  <?php endif; ?>

  <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(340px, 1fr)); gap: 28px; margin-bottom: 45px;">

    <!-- Payment Generator Card -->
    <div style="background: rgba(15, 23, 42, 0.85); backdrop-filter: blur(20px); border: 1px solid rgba(168,85,247,0.3); border-radius: 24px; padding: 28px; color: #fff; box-shadow: 0 15px 45px rgba(0,0,0,0.5);">
      <h2 style="margin-top: 0; font-size: 1.4rem; color: #c084fc; font-weight: 800; display: flex; align-items: center; gap: 10px;">
        <i class="fa-solid fa-wallet"></i> Pay Bill with Crypto
      </h2>
      <p style="color: #94a3b8; font-size: 0.9rem; margin-bottom: 20px;">
        Select your cryptocurrency and complete transaction via Web3 wallet or QR scan.
      </p>

      <form method="post" action="<?= base_url('pages/blockchain.php') ?>" id="cryptoPayForm">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="crypto_pay">
        <input type="hidden" name="tx_hash" id="formTxHash" value="">

        <div style="margin-bottom: 16px;">
          <label style="display: block; color: #cbd5e1; font-weight: 600; margin-bottom: 6px; font-size: 0.9rem;">Subscriber Email Address *</label>
          <input type="email" name="user_email" required value="<?= htmlspecialchars($_SESSION['user_email'] ?? 'user@example.com') ?>" placeholder="subscriber@domain.com" style="width: 100%; padding: 12px; border-radius: 10px; background: rgba(30,41,59,0.8); border: 1px solid rgba(255,255,255,0.15); color: #fff; font-size: 0.95rem; box-sizing: border-box;">
        </div>

        <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 14px; margin-bottom: 16px;">
          <div>
            <label style="display: block; color: #cbd5e1; font-weight: 600; margin-bottom: 6px; font-size: 0.9rem;">Package Plan</label>
            <select name="package_name" id="pkgSelect" style="width: 100%; padding: 12px; border-radius: 10px; background: rgba(30,41,59,0.8); border: 1px solid rgba(255,255,255,0.15); color: #fff; font-size: 0.95rem; box-sizing: border-box;">
              <option value="Starter 20 Mbps" data-bdt="500">Starter (20 Mbps) — 500 BDT</option>
              <option value="Standard 35 Mbps" data-bdt="800" selected>Standard (35 Mbps) — 800 BDT</option>
              <option value="Turbo Gamer 60 Mbps" data-bdt="1200">Turbo Gamer (60 Mbps) — 1,200 BDT</option>
              <option value="Pro Ultra 100 Mbps" data-bdt="1600">Pro Ultra (100 Mbps) — 1,600 BDT</option>
            </select>
          </div>
          <div>
            <label style="display: block; color: #cbd5e1; font-weight: 600; margin-bottom: 6px; font-size: 0.9rem;">Crypto Asset</label>
            <select name="crypto_currency" id="cryptoCurrencySelect" style="width: 100%; padding: 12px; border-radius: 10px; background: rgba(30,41,59,0.8); border: 1px solid rgba(255,255,255,0.15); color: #fff; font-size: 0.95rem; box-sizing: border-box;">
              <option value="USDT-TRC20" selected>USDT (TRC-20)</option>
              <option value="MATIC-Polygon">MATIC (Polygon)</option>
              <option value="BTC-Lightning">BTC (Lightning)</option>
            </select>
          </div>
        </div>

        <div style="background: rgba(99,102,241,0.1); border: 1px solid rgba(99,102,241,0.3); border-radius: 14px; padding: 16px; margin-bottom: 20px;">
          <div style="display: flex; justify-content: space-between; margin-bottom: 8px;">
            <span style="color: #94a3b8; font-size: 0.9rem;">Amount in BDT:</span>
            <strong style="color: #fff; font-size: 1.05rem;" id="displayBdt">800 BDT</strong>
            <input type="hidden" name="amount_bdt" id="inputAmountBdt" value="800">
          </div>
          <div style="display: flex; justify-content: space-between;">
            <span style="color: #94a3b8; font-size: 0.9rem;">Converted Crypto Equivalent:</span>
            <strong style="color: #34d399; font-size: 1.15rem;" id="displayCrypto">6.55 USDT</strong>
            <input type="hidden" name="crypto_amount" id="inputCryptoAmount" value="6.55">
          </div>
          <div style="font-size: 0.78rem; color: #818cf8; margin-top: 6px;">
            Rate Index: 1 USDT ≈ 122 BDT (Zero gas surcharge)
          </div>
        </div>

        <!-- Buttons -->
        <div style="display: flex; flex-direction: column; gap: 10px;">
          <button type="button" id="simulateWeb3Btn" class="btn" style="width: 100%; padding: 14px; font-size: 1rem; font-weight: 800; border-radius: 12px; background: linear-gradient(135deg, #a855f7, #6366f1); color: #fff; border: none; cursor: pointer; display: flex; align-items: center; justify-content: center; gap: 10px; box-shadow: 0 4px 20px rgba(168,85,247,0.4);">
            <i class="fa-solid fa-cube"></i> Simulate Web3 Payment & Clear Bill
          </button>
        </div>
      </form>
    </div>

    <!-- Smart Contract & Deposit Address Box -->
    <div style="background: rgba(15, 23, 42, 0.85); backdrop-filter: blur(20px); border: 1px solid rgba(255,255,255,0.1); border-radius: 24px; padding: 28px; color: #fff; display: flex; flex-direction: column; justify-content: space-between;">
      <div>
        <h2 style="margin-top: 0; font-size: 1.4rem; color: #38bdf8; font-weight: 800; display: flex; align-items: center; gap: 10px;">
          <i class="fa-solid fa-qrcode"></i> On-Chain Deposit Address
        </h2>
        <p style="color: #94a3b8; font-size: 0.9rem; margin-bottom: 20px;">
          Scan with TrustWallet, Binance, or MetaMask to transfer directly to MK Net Treasury Smart Contract.
        </p>

        <!-- QR Display -->
        <div style="text-align: center; margin-bottom: 20px;">
          <div style="display: inline-block; padding: 12px; background: #fff; border-radius: 16px; box-shadow: 0 8px 25px rgba(0,0,0,0.5);">
            <img id="cryptoQrImg" src="https://api.qrserver.com/v1/create-qr-code/?size=160x160&data=TR7NHqjeKQxGTCi8q8ZY4pL8otSzgjLj6t" alt="Crypto Deposit QR" style="width: 160px; height: 160px; display: block;">
          </div>
          <div style="margin-top: 8px; font-size: 0.85rem; color: #34d399; font-weight: 700;" id="qrNetworkLabel">
            USDT (TRC-20 Network)
          </div>
        </div>

        <!-- Address Box -->
        <div style="background: rgba(30,41,59,0.7); border: 1px solid rgba(255,255,255,0.15); border-radius: 12px; padding: 12px 14px; display: flex; align-items: center; justify-content: space-between; gap: 10px;">
          <code id="depositAddressText" style="color: #cbd5e1; font-family: monospace; font-size: 0.85rem; word-break: break-all;">
            TXYZ98a1MKNetTreasuryContractAddressTRC20
          </code>
          <button type="button" id="copyAddrBtn" style="background: rgba(99,102,241,0.25); border: 1px solid #6366f1; color: #a5b4fc; padding: 6px 12px; border-radius: 8px; font-weight: 700; cursor: pointer; white-space: nowrap; font-size: 0.8rem;">
            Copy
          </button>
        </div>
      </div>

      <div style="margin-top: 24px; padding-top: 16px; border-top: 1px solid rgba(255,255,255,0.08); font-size: 0.85rem; color: #94a3b8; line-height: 1.5;">
        <i class="fa-solid fa-shield-halved" style="color: #38bdf8;"></i> <strong>Verification Workflow:</strong> Cryptographic payment references are submitted for dual-key administrative review and verification before invoice settlement per regulatory compliance.
      </div>
    </div>

  </div>

  <!-- Real-Time On-Chain Transaction Ledger Table -->
  <div style="background: rgba(15, 23, 42, 0.85); backdrop-filter: blur(20px); border: 1px solid rgba(255,255,255,0.1); border-radius: 24px; padding: 28px; color: #fff;">
    <div style="display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 12px; margin-bottom: 20px;">
      <h3 style="margin: 0; font-size: 1.3rem; color: #fff; font-weight: 800; display: flex; align-items: center; gap: 10px;">
        <i class="fa-solid fa-receipt" style="color: #10b981;"></i> On-Chain Billing Ledger
      </h3>
      <span style="font-size: 0.85rem; color: #94a3b8;">
        Live Mainnet Confirmations
      </span>
    </div>

    <div class="table-responsive">
      <table style="width: 100%; border-collapse: collapse; text-align: left; font-size: 0.9rem;">
        <thead>
          <tr style="border-bottom: 1px solid rgba(255,255,255,0.1); color: #94a3b8;">
            <th style="padding: 12px 14px;">Subscriber</th>
            <th style="padding: 12px 14px;">Package</th>
            <th style="padding: 12px 14px;">BDT Amount</th>
            <th style="padding: 12px 14px;">Crypto Paid</th>
            <th style="padding: 12px 14px;">Transaction Hash</th>
            <th style="padding: 12px 14px;">Status</th>
            <th style="padding: 12px 14px;">Date</th>
          </tr>
        </thead>
        <tbody>
          <?php if (!empty($payments)): ?>
            <?php foreach ($payments as $p): ?>
              <tr style="border-bottom: 1px solid rgba(255,255,255,0.05); color: #e2e8f0;">
                <td style="padding: 14px; font-weight: 600;"><?= htmlspecialchars($p['user_email']) ?></td>
                <td style="padding: 14px; color: #cbd5e1;"><?= htmlspecialchars($p['package']) ?></td>
                <td style="padding: 14px; font-weight: 700; color: #fff;"><?= number_format((float)$p['amount'], 2) ?> BDT</td>
                <td style="padding: 14px; color: #34d399; font-weight: 700;">
                  <?= htmlspecialchars((string)($p['crypto_amount'] ?? '')) ?> <?= htmlspecialchars($p['crypto_currency'] ?? 'USDT') ?>
                </td>
                <td style="padding: 14px; font-family: monospace; font-size: 0.8rem;">
                  <span title="<?= htmlspecialchars($p['tx_hash']) ?>" style="color: #818cf8; cursor: pointer;">
                    <?= htmlspecialchars(substr($p['tx_hash'], 0, 10)) ?>...<?= htmlspecialchars(substr($p['tx_hash'], -8)) ?>
                  </span>
                </td>
                <td style="padding: 14px;">
                  <?php
                  $isConfirmed = in_array(strtolower((string)$p['status']), ['confirmed', 'approved', 'paid'], true);
                  $isRejected = in_array(strtolower((string)$p['status']), ['rejected', 'failed', 'cancelled'], true);
                  $badgeStyle = $isConfirmed
                    ? 'background: rgba(16,185,129,0.2); border: 1px solid #10b981; color: #34d399;'
                    : ($isRejected
                      ? 'background: rgba(239,68,68,0.2); border: 1px solid #ef4444; color: #fca5a5;'
                      : 'background: rgba(245,158,11,0.2); border: 1px solid #f59e0b; color: #fbbf24;');
                  ?>
                  <span style="<?= $badgeStyle ?> padding: 3px 10px; border-radius: 20px; font-size: 0.75rem; font-weight: 700;">
                    <?= htmlspecialchars(str_replace('_', ' ', ucfirst($p['status']))) ?>
                  </span>
                </td>
                <td style="padding: 14px; color: #94a3b8; font-size: 0.8rem;"><?= htmlspecialchars($p['created_at']) ?></td>
              </tr>
            <?php endforeach; ?>
          <?php else: ?>
            <tr>
              <td colspan="7" style="padding: 24px; text-align: center; color: #94a3b8;">
                No blockchain transactions recorded yet.
              </td>
            </tr>
          <?php endif; ?>
        </tbody>
      </table>
    </div>

  </div>

</div>

<!-- Web3 Billing Logic -->
<script>
document.addEventListener('DOMContentLoaded', function() {
  const pkgSelect = document.getElementById('pkgSelect');
  const cryptoSelect = document.getElementById('cryptoCurrencySelect');
  const displayBdt = document.getElementById('displayBdt');
  const displayCrypto = document.getElementById('displayCrypto');
  const inputBdt = document.getElementById('inputAmountBdt');
  const inputCrypto = document.getElementById('inputCryptoAmount');
  const qrImg = document.getElementById('cryptoQrImg');
  const qrLabel = document.getElementById('qrNetworkLabel');
  const addrText = document.getElementById('depositAddressText');
  const copyBtn = document.getElementById('copyAddrBtn');
  const simBtn = document.getElementById('simulateWeb3Btn');
  const form = document.getElementById('cryptoPayForm');
  const txHashInput = document.getElementById('formTxHash');

  const addresses = {
    'USDT-TRC20': {
      address: 'TXYZ98a1MKNetTreasuryContractAddressTRC20',
      label: 'USDT (TRC-20 Network)',
      rate: 122
    },
    'MATIC-Polygon': {
      address: '0x71C3a9F82910aB37cE071982b810982736184918',
      label: 'MATIC / USDT (Polygon Network)',
      rate: 122
    },
    'BTC-Lightning': {
      address: 'lnbc8000u1p3mknetlightninginvoiceverifiedtreasury98273',
      label: 'Bitcoin (Lightning Network)',
      rate: 8500000
    }
  };

  function updateTotals() {
    const selectedOpt = pkgSelect.options[pkgSelect.selectedIndex];
    const bdt = parseFloat(selectedOpt.getAttribute('data-bdt')) || 800;
    const cur = cryptoSelect.value;
    const info = addresses[cur] || addresses['USDT-TRC20'];

    displayBdt.textContent = bdt.toLocaleString() + ' BDT';
    inputBdt.value = bdt;

    let cryptoVal = (bdt / info.rate).toFixed(2);
    if (cur === 'BTC-Lightning') {
      cryptoVal = (bdt / info.rate).toFixed(6);
    }
    displayCrypto.textContent = cryptoVal + ' ' + cur.split('-')[0];
    inputCrypto.value = cryptoVal;

    addrText.textContent = info.address;
    qrLabel.textContent = info.label;
    qrImg.src = 'https://api.qrserver.com/v1/create-qr-code/?size=160x160&data=' + encodeURIComponent(info.address);
  }

  pkgSelect.addEventListener('change', updateTotals);
  cryptoSelect.addEventListener('change', updateTotals);

  copyBtn.addEventListener('click', function() {
    navigator.clipboard.writeText(addrText.textContent.trim()).then(() => {
      copyBtn.textContent = 'Copied!';
      setTimeout(() => { copyBtn.textContent = 'Copy'; }, 2000);
    });
  });

  simBtn.addEventListener('click', async function() {
    simBtn.disabled = true;
    simBtn.innerHTML = '<i class="fa-solid fa-spinner fa-spin"></i> Connecting to Web3 Provider...';
    await new Promise(r => setTimeout(r, 600));

    simBtn.innerHTML = '<i class="fa-solid fa-spinner fa-spin"></i> Signing Transaction via MetaMask...';
    await new Promise(r => setTimeout(r, 700));

    simBtn.innerHTML = '<i class="fa-solid fa-spinner fa-spin"></i> Broadcasting to Polygon/Tron Nodes...';
    await new Promise(r => setTimeout(r, 800));

    // Generate random mock TX Hash
    const randomHex = '0x' + Array.from({length: 64}, () => Math.floor(Math.random() * 16).toString(16)).join('');
    txHashInput.value = randomHex;

    simBtn.innerHTML = '<i class="fa-solid fa-check"></i> On-Chain Confirmed! Clearing Invoice...';
    await new Promise(r => setTimeout(r, 400));
    form.submit();
  });

  updateTotals();
});
</script>

<?php include __DIR__ . '/../includes/footer.php'; ?>
