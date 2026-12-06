<?php
declare(strict_types=1);

/**
 * MK Net ISP — Enterprise Tax Engine & Supplementary Duty (SD) Verification Suite
 *
 * Validates Bangladesh VAT & SD Act compliance (Service Code S012.14 broadband):
 *  1. Default Statutory Rate Verification (5% VAT, 0% SD)
 *  2. Default Single-Tier Breakdown (50 BDT on 1000 BDT)
 *  3. Compounded Multi-Tier S012.14 Breakdown (10% SD + 5% VAT on Base+SD = 15.5%)
 *  4. Additive Multi-Tier Breakdown (10% SD + 5% VAT on Base = 15.0%)
 *  5. Odd Cent Half-Up Rounding Verification (999 BDT tier)
 *  6. Zero Taxable Boundary Invariance
 *  7. Batch Invariant: sum(Base) + sum(SD) + sum(VAT) === sum(Gross)
 */

require_once __DIR__ . '/../config.php';

$passCount = 0;
$failCount = 0;

function assert_tax(bool $condition, string $description): void {
    global $passCount, $failCount;
    if ($condition) {
        echo "  [PASS] {$description}\n";
        $passCount++;
    } else {
        echo "  [FAIL] {$description}\n";
        $failCount++;
    }
}

echo "========================================================================\n";
echo "MK NET ISP: TAX ENGINE & SUPPLEMENTARY DUTY (SD) VERIFICATION SUITE\n";
echo "NBR Service Code S012.14 / Act No. 77 of 2026 Reference\n";
echo "========================================================================\n\n";

// Save initial environment
$origTaxEnv = getenv('TAX_RATE_PERCENT');
$origSdEnv = getenv('SD_RATE_PERCENT');

try {
    // --- 1. Default Statutory Rate Verification ---
    echo "--- 1. Default Statutory Rate Verification ---\n";
    putenv('TAX_RATE_PERCENT'); // clear
    putenv('SD_RATE_PERCENT');  // clear
    $defaultVat = mknet_tax_rate_percent($pdo);
    $defaultSd = mknet_sd_rate_percent($pdo);
    assert_tax($defaultVat === 5.0, "Default statutory broadband VAT rate is 5.0% (Third Schedule S012.14)");
    assert_tax($defaultSd === 0.0, "Default Supplementary Duty (SD) is 0.0% pending accountant sign-off");

    // --- 2. Default Single-Tier Breakdown ---
    echo "\n--- 2. Default Single-Tier Breakdown (1000.00 BDT) ---\n";
    $basePaisa = 100000; // 1,000.00 BDT
    $b1 = mknet_calculate_tax_breakdown($basePaisa, $pdo);
    assert_tax($b1['taxable_paisa'] === 100000, "Base taxable is 100,000 paisa (1000.00 BDT)");
    assert_tax($b1['sd_paisa'] === 0, "Default SD is 0 paisa (0.00 BDT)");
    assert_tax($b1['vat_paisa'] === 5000, "Default VAT is 5,000 paisa (50.00 BDT)");
    assert_tax($b1['total_tax_paisa'] === 5000, "Total tax is 5,000 paisa (50.00 BDT)");
    assert_tax($b1['gross_paisa'] === 105000, "Gross total is 105,000 paisa (1,050.00 BDT)");
    assert_tax($b1['effective_tax_rate_percent'] === 5.0, "Effective tax rate is exactly 5.0%");

    // --- 3. Compounded Multi-Tier S012.14 Breakdown (10% SD + 5% VAT) ---
    echo "\n--- 3. Compounded Multi-Tier S012.14 Breakdown (10% SD + 5% VAT on Base+SD) ---\n";
    putenv('SD_RATE_PERCENT=10.0');
    $bComp = mknet_calculate_tax_breakdown($basePaisa, $pdo, true);
    assert_tax($bComp['sd_paisa'] === 10000, "Compounded SD (10%) is 10,000 paisa (100.00 BDT)");
    assert_tax($bComp['vat_paisa'] === 5500, "Compounded VAT (5% on 1100 BDT) is 5,500 paisa (55.00 BDT)");
    assert_tax($bComp['total_tax_paisa'] === 15500, "Compounded total tax is 15,500 paisa (155.00 BDT)");
    assert_tax($bComp['gross_paisa'] === 115500, "Compounded gross is 115,500 paisa (1,155.00 BDT)");
    assert_tax($bComp['effective_tax_rate_percent'] === 15.5, "Effective tax rate is exactly 15.5% (10% SD + 5.5% VAT)");

    // --- 4. Additive Multi-Tier Breakdown (10% SD + 5% VAT flat) ---
    echo "\n--- 4. Additive Multi-Tier Breakdown (10% SD + 5% VAT flat on Base) ---\n";
    $bFlat = mknet_calculate_tax_breakdown($basePaisa, $pdo, false);
    assert_tax($bFlat['sd_paisa'] === 10000, "Flat SD (10%) is 10,000 paisa (100.00 BDT)");
    assert_tax($bFlat['vat_paisa'] === 5000, "Flat VAT (5% on 1000 BDT) is 5,000 paisa (50.00 BDT)");
    assert_tax($bFlat['total_tax_paisa'] === 15000, "Flat total tax is 15,000 paisa (150.00 BDT)");
    assert_tax($bFlat['gross_paisa'] === 115000, "Flat gross is 115,000 paisa (1,150.00 BDT)");
    assert_tax($bFlat['effective_tax_rate_percent'] === 15.0, "Effective tax rate is exactly 15.0%");

    // --- 5. Odd Cent Half-Up Rounding Verification ---
    echo "\n--- 5. Odd Cent Half-Up Rounding (999.00 BDT) ---\n";
    $oddPaisa = 99900; // 999.00 BDT
    $bOdd = mknet_calculate_tax_breakdown($oddPaisa, $pdo, true);
    assert_tax($bOdd['sd_paisa'] === 9990, "999 BDT: SD (10%) is exactly 9,990 paisa (99.90 BDT)");
    assert_tax($bOdd['vat_paisa'] === 5495, "999 BDT: Compounded VAT is exactly 5,495 paisa (54.95 BDT)");
    assert_tax($bOdd['total_tax_paisa'] === 15485, "999 BDT: Total tax is 15,485 paisa (154.85 BDT)");
    assert_tax($bOdd['gross_paisa'] === 115385, "999 BDT: Gross total is 115,385 paisa (1,153.85 BDT)");
    assert_tax($bOdd['gross_paisa'] === $bOdd['taxable_paisa'] + $bOdd['total_tax_paisa'], "Gross equals Taxable + Total Tax strictly");

    // --- 6. Zero Taxable Boundary Invariance ---
    echo "\n--- 6. Zero Taxable Boundary Invariance ---\n";
    $bZero = mknet_calculate_tax_breakdown(0, $pdo, true);
    assert_tax($bZero['taxable_paisa'] === 0, "Zero taxable produces 0 base");
    assert_tax($bZero['sd_paisa'] === 0, "Zero taxable produces 0 SD");
    assert_tax($bZero['vat_paisa'] === 0, "Zero taxable produces 0 VAT");
    assert_tax($bZero['total_tax_paisa'] === 0, "Zero taxable produces 0 total tax");
    assert_tax($bZero['gross_paisa'] === 0, "Zero taxable produces 0 gross");

    // --- 7. Batch Invariant: sum(Base) + sum(SD) + sum(VAT) === sum(Gross) ---
    echo "\n--- 7. Batch Invariant Across 1,000 Simulated Invoice Tiers ---\n";
    $totalBase = 0;
    $totalSd = 0;
    $totalVat = 0;
    $totalGross = 0;
    for ($i = 1; $i <= 1000; $i++) {
        $p = ($i * 73 + 17) % 500000; // random paisa amounts between 0 and 5000 BDT
        $res = mknet_calculate_tax_breakdown($p, $pdo, true);
        $totalBase += $res['taxable_paisa'];
        $totalSd += $res['sd_paisa'];
        $totalVat += $res['vat_paisa'];
        $totalGross += $res['gross_paisa'];
    }
    $balanced = ($totalBase + $totalSd + $totalVat) === $totalGross;
    assert_tax($balanced, "Batch invariant holds: sum(Base: {$totalBase}) + sum(SD: {$totalSd}) + sum(VAT: {$totalVat}) === sum(Gross: {$totalGross})");

    // --- 8. Boundary & Integer Overflow Protection ---
    echo "\n--- 8. Boundary & Integer Overflow Protection ---\n";
    $negativeCaught = false;
    try {
        mknet_calculate_tax_breakdown(-500, $pdo);
    } catch (InvalidArgumentException $e) {
        $negativeCaught = true;
    }
    assert_tax($negativeCaught, "Negative taxable amount strictly rejected with InvalidArgumentException");

    // Extreme safe boundary (100,000,000 BDT = 10,000,000,000 paisa)
    $largeBasePaisa = 10000000000;
    $bLarge = mknet_calculate_tax_breakdown($largeBasePaisa, $pdo, true);
    assert_tax($bLarge['gross_paisa'] === 11550000000, "Large boundary (100M BDT) computes accurately without precision loss");

    // Negative and excessive rate rejection
    $negRateCaught = false;
    putenv('TAX_RATE_PERCENT=-5.0');
    try {
        mknet_calculate_tax_breakdown(10000, $pdo, true);
    } catch (InvalidArgumentException $e) {
        $negRateCaught = true;
    }
    assert_tax($negRateCaught, "Negative tax rate strictly rejected with InvalidArgumentException");

    $excessiveRateCaught = false;
    putenv('TAX_RATE_PERCENT=250.0');
    try {
        mknet_calculate_tax_breakdown(10000, $pdo, true);
    } catch (InvalidArgumentException $e) {
        $excessiveRateCaught = true;
    }
    assert_tax($excessiveRateCaught, "Excessive tax rate (>200%) strictly rejected with InvalidArgumentException");
    putenv('TAX_RATE_PERCENT=5.0'); // restore valid

    // Exact boundary immediately below and above overflow limit for 10% SD (1000 bps)
    $sdRateBps = 1000;
    $safeMaxPaisa = intdiv(PHP_INT_MAX - 10000, $sdRateBps);
    putenv('TAX_RATE_PERCENT=0.0'); // isolate SD
    $belowSafe = mknet_calculate_tax_breakdown($safeMaxPaisa, $pdo, false);
    assert_tax($belowSafe['sd_paisa'] > 0, "Exact boundary immediately below overflow limit computes safely");

    $aboveSafeCaught = false;
    try {
        mknet_calculate_tax_breakdown($safeMaxPaisa + 1, $pdo, false);
    } catch (OverflowException $e) {
        $aboveSafeCaught = true;
    }
    assert_tax($aboveSafeCaught, "Exact boundary immediately above overflow limit strictly triggers OverflowException");
    putenv('TAX_RATE_PERCENT=5.0');

    // Theoretical overflow boundary (PHP_INT_MAX exceeds max safe paisa)
    $overflowCaught = false;
    try {
        mknet_calculate_tax_breakdown(PHP_INT_MAX, $pdo, true);
    } catch (OverflowException $e) {
        $overflowCaught = true;
    }
    assert_tax($overflowCaught, "PHP_INT_MAX taxable amount strictly caught with OverflowException before arithmetic failure");

} finally {
    // Restore environment
    if ($origTaxEnv !== false) putenv("TAX_RATE_PERCENT={$origTaxEnv}"); else putenv('TAX_RATE_PERCENT');
    if ($origSdEnv !== false) putenv("SD_RATE_PERCENT={$origSdEnv}"); else putenv('SD_RATE_PERCENT');
}

echo "\n========================================================================\n";
echo "TAX VERIFICATION RESULTS: {$passCount} Passed, {$failCount} Failed\n";
echo "========================================================================\n";

if ($failCount > 0) {
    exit(1);
}
exit(0);
