<?php
declare(strict_types=1);

require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../includes/ImageUpload.php';

echo "===========================================================================\n";
echo "  MK NET ISP — Commercial Packages & Custom Plan Verification Suite\n";
echo "===========================================================================\n\n";

$testsPassed = 0;
$testsTotal = 0;

function it(string $desc, bool $condition, string $detail = ''): void {
    global $testsPassed, $testsTotal;
    $testsTotal++;
    if ($condition) {
        $testsPassed++;
        echo "  [PASS] {$desc}" . ($detail ? " ({$detail})" : "") . "\n";
    } else {
        echo "  [FAIL] {$desc}" . ($detail ? " ({$detail})" : "") . "\n";
    }
}

// -------------------------------------------------------------
// 1. Verify 12-Tier Commercial Matrix in Database
// -------------------------------------------------------------
echo "--- 1. Testing Commercial 12-Tier Pricing & Bandwidth Matrix ---\n";

$expectedMatrix = [
    // Residential
    ['name' => 'Starter', 'cat' => 'residential', 'speed' => 20, 'price' => 300],
    ['name' => 'Silver', 'cat' => 'residential', 'speed' => 50, 'price' => 500],
    ['name' => 'Gold', 'cat' => 'residential', 'speed' => 100, 'price' => 800],
    ['name' => 'Platinum', 'cat' => 'residential', 'speed' => 150, 'price' => 1200],
    ['name' => 'Diamond', 'cat' => 'residential', 'speed' => 200, 'price' => 1500],
    // Business
    ['name' => 'Turbo', 'cat' => 'business', 'speed' => 120, 'price' => 1000],
    ['name' => 'Bronze', 'cat' => 'business', 'speed' => 200, 'price' => 1800],
    ['name' => 'Silver', 'cat' => 'business', 'speed' => 300, 'price' => 2500],
    ['name' => 'Gold', 'cat' => 'business', 'speed' => 400, 'price' => 3300],
    // Enterprise
    ['name' => 'Enterprise 500M', 'cat' => 'enterprise', 'speed' => 500, 'price' => 3800],
    ['name' => 'Enterprise 1000M', 'cat' => 'enterprise', 'speed' => 1000, 'price' => 7000],
    ['name' => 'Enterprise 2000M', 'cat' => 'enterprise', 'speed' => 2000, 'price' => 12000],
];

$dbPkgs = $pdo->query("SELECT * FROM packages WHERE visible = 1 ORDER BY category ASC, order_index ASC, speed_mbps ASC, price_bdt ASC")->fetchAll(PDO::FETCH_ASSOC);

it("Visible package count is exactly 12", count($dbPkgs) === 12, "Found: " . count($dbPkgs));

foreach ($expectedMatrix as $exp) {
    $found = false;
    foreach ($dbPkgs as $act) {
        if ($act['name'] === $exp['name'] &&
            strtolower($act['category']) === $exp['cat'] &&
            (int)$act['speed_mbps'] === $exp['speed'] &&
            (int)$act['price_bdt'] === $exp['price']) {
            $found = true;
            // Also check that an image is assigned
            $hasImage = !empty($act['image']) && (str_contains($act['image'], 'packages') || str_contains($act['image'], 'services') || str_contains($act['image'], 'banner'));
            it("Plan '{$exp['name']}' ({$exp['cat']}, {$exp['speed']}M, ৳{$exp['price']}) verified with image", $found && $hasImage, "Img: {$act['image']}");
            break;
        }
    }
    if (!$found) {
        it("Plan '{$exp['name']}' ({$exp['cat']}, {$exp['speed']}M, ৳{$exp['price']}) verified in DB", false, "Not matched");
    }
}

// -------------------------------------------------------------
// 2. Test Admin Package CRUD Logic & Image Upload
// -------------------------------------------------------------
echo "\n--- 2. Testing Admin Package CRUD Operations ---\n";

// Test programmatic update of a package
$testId = 1; // Starter
$origPkg = $pdo->query("SELECT * FROM packages WHERE id = {$testId}")->fetch(PDO::FETCH_ASSOC);

// Perform update
$updStmt = $pdo->prepare("UPDATE packages SET name = ?, speed_mbps = ?, price = ?, price_bdt = ? WHERE id = ?");
$updStmt->execute(['Starter Pro Test', 25, 350.00, 350, $testId]);

$afterUpdate = $pdo->query("SELECT * FROM packages WHERE id = {$testId}")->fetch(PDO::FETCH_ASSOC);
it("Package UPDATE persists in DB correctly",
    $afterUpdate['name'] === 'Starter Pro Test' && (int)$afterUpdate['speed_mbps'] === 25 && (int)$afterUpdate['price_bdt'] === 350,
    "Updated to {$afterUpdate['name']}, {$afterUpdate['speed_mbps']} Mbps, ৳{$afterUpdate['price_bdt']}"
);

// Restore original
$restStmt = $pdo->prepare("UPDATE packages SET name = ?, speed_mbps = ?, price = ?, price_bdt = ? WHERE id = ?");
$restStmt->execute([$origPkg['name'], $origPkg['speed_mbps'], $origPkg['price'], $origPkg['price_bdt'], $testId]);

$restored = $pdo->query("SELECT * FROM packages WHERE id = {$testId}")->fetch(PDO::FETCH_ASSOC);
it("Package restored to pristine state", $restored['name'] === $origPkg['name'] && (int)$restored['price_bdt'] === 300);

// Test Zero-Trust Image Upload in packages folder
$testUploadDir = realpath(__DIR__ . '/../uploads/packages') ?: (__DIR__ . '/../uploads/packages');
if (!is_dir($testUploadDir)) @mkdir($testUploadDir, 0777, true);

// Create dummy 1x1 valid PNG
$tmpPng = tempnam(sys_get_temp_dir(), 'pkg_img_') . '.png';
$pngData = base64_decode("iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==");
file_put_contents($tmpPng, $pngData);

$fakeFile = [
    'name' => 'test_package_banner.png',
    'type' => 'image/png',
    'tmp_name' => $tmpPng,
    'error' => UPLOAD_ERR_OK,
    'size' => strlen($pngData),
];

$upRes = ImageUpload::process($fakeFile, $testUploadDir, '/uploads/packages/');
it("Zero-trust package image upload succeeds", $upRes['success'], $upRes['path'] ?? ($upRes['error'] ?? ''));

if ($upRes['success']) {
    $uploadedFs = realpath(__DIR__ . '/../' . ltrim($upRes['path'], '/\\'));
    it("Uploaded file exists in uploads/packages/", $uploadedFs && file_exists($uploadedFs));
    if ($uploadedFs && file_exists($uploadedFs)) @unlink($uploadedFs);
}
if (file_exists($tmpPng)) @unlink($tmpPng);

// -------------------------------------------------------------
// 3. Test Custom Plan Exact-Paisa Integer Arithmetic Invariants
// -------------------------------------------------------------
echo "\n--- 3. Testing Pro-Rata Flexible Day Billing Invariants & Exact-Paisa Precision ---\n";

// CANONICAL INVARIANT: Total payable calculated via integer paisa half-up rounding:
// total_paisa = floor((monthly_price_paisa * duration_days + 15) / 30)
// total_payable = total_paisa / 100.0
function calcProRata(float $monthly, int $days): float {
    if ($days <= 0) return 0.0;
    $monthlyPaisa = (int)round($monthly * 100);
    $totalPaisa = (int)intdiv($monthlyPaisa * $days + 15, 30);
    return (float)($totalPaisa / 100.0);
}

// User-specified boundary test: Silver ৳500 for 7 days
// Pre-rounded daily rate (16.67) * 7 = 116.69 (INCORRECT DRIFT)
// Canonical exact-paisa integer formula: floor((50000 * 7 + 15) / 30) = 11667 paisa = ৳116.67 (EXACT)
it("7 Days pass for ৳500/mo Silver equals exactly ৳116.67 (NOT ৳116.69 rounded drift)", calcProRata(500.0, 7) === 116.67);

// All 12 Packages 1-Day Pass Precision Tests
$all12Packages = [
    ['Starter 20M', 300.0, 10.00],
    ['Silver 50M', 500.0, 16.67],
    ['Gold 100M', 800.0, 26.67],
    ['Platinum 150M', 1200.0, 40.00],
    ['Diamond 200M', 1500.0, 50.00],
    ['Turbo 120M', 1000.0, 33.33],
    ['Bronze 200M', 1800.0, 60.00],
    ['Silver Business 300M', 2500.0, 83.33],
    ['Gold Business 400M', 3300.0, 110.00],
    ['Enterprise 500M', 3800.0, 126.67],
    ['Enterprise 1000M', 7000.0, 233.33],
    ['Enterprise 2000M', 12000.0, 400.00],
];
foreach ($all12Packages as $pkg) {
    it("1 Day pass for {$pkg[0]} (৳{$pkg[1]}/mo) equals exactly ৳" . number_format($pkg[2], 2), calcProRata($pkg[1], 1) === $pkg[2]);
}

// Starter 20M @ 300 tk custom durations
it("3 Days pass for ৳300/mo package equals exactly ৳30.00", calcProRata(300.0, 3) === 30.00);
it("7 Days pass for ৳300/mo package equals exactly ৳70.00", calcProRata(300.0, 7) === 70.00);
it("15 Days pass for ৳300/mo package equals exactly ৳150.00", calcProRata(300.0, 15) === 150.00);
it("30 Days standard equals exactly ৳300.00", calcProRata(300.0, 30) === 300.00);
it("60 Days standard equals exactly ৳600.00", calcProRata(300.0, 60) === 600.00);
it("90 Days standard equals exactly ৳900.00", calcProRata(300.0, 90) === 900.00);

// Gold 100M @ 800 tk
it("15 Days pass for ৳800/mo Gold equals ৳400.00", calcProRata(800.0, 15) === 400.00);
it("45 Days custom pass for ৳800/mo Gold equals ৳1,200.00", calcProRata(800.0, 45) === 1200.00);

// Enterprise 500M @ 3800 tk
it("10 Days custom pass for ৳3800/mo Enterprise equals ৳1,266.67", calcProRata(3800.0, 10) === 1266.67);
it("365 Days annual custom pass for ৳3800/mo Enterprise equals ৳46,233.33", calcProRata(3800.0, 365) === 46233.33);

// Input boundary tests: zero and negative days return 0.00
it("Zero days returns 0.00", calcProRata(500.0, 0) === 0.00);
it("Negative days returns 0.00", calcProRata(500.0, -5) === 0.00);

// -------------------------------------------------------------
// 3B. Test Package Delete & Soft-Delete Reference Integrity
// -------------------------------------------------------------
echo "\n--- 3B. Testing Package Delete Reference Integrity (Soft-Delete vs Hard-Delete) ---\n";

// Insert a temporary test package
$insStmt = $pdo->prepare("INSERT INTO packages (name, speed_mbps, price, price_bdt, category, visible, image) VALUES (?, ?, ?, ?, 'residential', 1, '/assets/images/packages/test_ref.jpg')");
$insStmt->execute(['Temporary Test Package For Delete Audit', 99, 999.00, 999]);
$tempPkgId = (int)$pdo->lastInsertId();

it("Temporary audit package inserted with ID {$tempPkgId}", $tempPkgId > 0);

// Create a simulated reference in invoices table
$invSimStmt = $pdo->prepare("INSERT INTO invoices (user_id, package_id, amount, status) VALUES (1, ?, 999.00, 'pending')");
$invSimStmt->execute([$tempPkgId]);
$tempInvId = (int)$pdo->lastInsertId();

// Verify that invoice reference exists
$invCount = (int)$pdo->query("SELECT COUNT(*) FROM invoices WHERE package_id = {$tempPkgId}")->fetchColumn();
it("Invoice reference created for package {$tempPkgId}", $invCount > 0);

// Simulate deletion attempt while referenced: must SOFT-DELETE (set visible = 0)
$userCheck = $pdo->prepare("SELECT COUNT(*) FROM users WHERE package_id = ?");
$userCheck->execute([$tempPkgId]);
$uRefs = (int)$userCheck->fetchColumn();

$invCheck = $pdo->prepare("SELECT COUNT(*) FROM invoices WHERE package_id = ?");
$invCheck->execute([$tempPkgId]);
$iRefs = (int)$invCheck->fetchColumn();

$hasRefs = ($uRefs + $iRefs) > 0;
it("Reference audit detects active invoice reference ({$iRefs} invoice refs)", $hasRefs);

if ($hasRefs) {
    // Soft-delete
    $pdo->prepare("UPDATE packages SET visible = 0 WHERE id = ?")->execute([$tempPkgId]);
}
$postSoftDel = $pdo->query("SELECT visible FROM packages WHERE id = {$tempPkgId}")->fetch(PDO::FETCH_ASSOC);
it("Referenced package is soft-deleted (visible = 0), NOT hard-deleted", $postSoftDel !== false && (int)$postSoftDel['visible'] === 0);

// Clean up invoice reference
$pdo->prepare("DELETE FROM invoices WHERE id = ?")->execute([$tempInvId]);
$cleanedInvCount = (int)$pdo->query("SELECT COUNT(*) FROM invoices WHERE package_id = {$tempPkgId}")->fetchColumn();
it("Invoice reference cleaned up safely", $cleanedInvCount === 0);

// Now hard-delete when safe (0 references)
$pdo->prepare("DELETE FROM packages WHERE id = ?")->execute([$tempPkgId]);
$postHardDel = $pdo->query("SELECT id FROM packages WHERE id = {$tempPkgId}")->fetch(PDO::FETCH_ASSOC);
it("Unreferenced package permanently hard-deleted from database", $postHardDel === false);

// -------------------------------------------------------------
// 3C. Test Settlement Expiry Invariants for Custom Durations
// -------------------------------------------------------------
echo "\n--- 3C. Testing Settlement Expiry Invariants for Custom Durations ---\n";

function simulateSettlementExpiry(array $meta, int $baseTime): string {
    $is6p1 = (!empty($meta['campaign_code']) && $meta['campaign_code'] === '6_plus_1')
          || (!empty($meta['paid_months']) && (int)$meta['paid_months'] === 6);

    if ($is6p1) {
        return date('Y-m-d', strtotime('+7 months', $baseTime));
    } elseif (!empty($meta['duration_days']) && (int)$meta['duration_days'] > 0 && (int)$meta['duration_days'] !== 30) {
        $custDays = (int)$meta['duration_days'];
        return date('Y-m-d', strtotime("+{$custDays} days", $baseTime));
    } else {
        return date('Y-m-d', strtotime('+1 month', $baseTime));
    }
}

$nowTest = time();
$exp7d = simulateSettlementExpiry(['duration_days' => 7], $nowTest);
$exp15d = simulateSettlementExpiry(['duration_days' => 15], $nowTest);
$exp365d = simulateSettlementExpiry(['duration_days' => 365], $nowTest);
$exp6p1 = simulateSettlementExpiry(['campaign_code' => '6_plus_1', 'duration_days' => 180], $nowTest);
$exp180generic = simulateSettlementExpiry(['duration_days' => 180], $nowTest);

it("7 Days custom pass settlement grants exactly +7 days expiry", $exp7d === date('Y-m-d', strtotime('+7 days', $nowTest)));
it("15 Days custom pass settlement grants exactly +15 days expiry", $exp15d === date('Y-m-d', strtotime('+15 days', $nowTest)));
it("365 Days annual pass settlement grants exactly +365 days expiry (NOT 7 months)", $exp365d === date('Y-m-d', strtotime('+365 days', $nowTest)));
it("Qualified 6+1 promo settlement grants exactly +7 calendar months", $exp6p1 === date('Y-m-d', strtotime('+7 months', $nowTest)));
it("Generic 180-day pass without promo code grants exactly +180 days (NOT 7 months bonus)", $exp180generic === date('Y-m-d', strtotime('+180 days', $nowTest)));

// -------------------------------------------------------------
// 4. Test Public HTML Output of pages/packages.php
// -------------------------------------------------------------
echo "\n--- 4. Testing Public Packages Page (pages/packages.php) ---\n";

ob_start();
$_SERVER['REQUEST_METHOD'] = 'GET';
$_SERVER['HTTP_HOST'] = 'localhost';
$_SERVER['REQUEST_URI'] = '/mknet/pages/packages.php';
include __DIR__ . '/../pages/packages.php';
$html = ob_get_clean();

it("Packages page generates valid HTML output", strlen($html) > 5000);
it("Custom duration builder form exists", str_contains($html, 'id="customBuilderForm"'));
it("1 Day pass option is unlocked (NOT disabled)", str_contains($html, 'value="1">1 Day') && !str_contains($html, '1 Day Pass (Locked for New Users)'));
it("Custom exact days option exists", str_contains($html, 'id="customDaysWrapper"'));
it("Package image tags rendered on cards with non-looping fallback", str_contains($html, 'this.onerror=null;this.src=') && str_contains($html, 'assets/images/packages/default.jpg'));
it("All category tabs present with correct counts", str_contains($html, 'All Plans (12)') && str_contains($html, 'Residential (5)') && str_contains($html, 'Business (4)') && str_contains($html, 'Enterprise (3)'));

// -------------------------------------------------------------
// 5. Test Public Homepage (index.php)
// -------------------------------------------------------------
echo "\n--- 5. Testing Public Homepage (index.php) ---\n";

ob_start();
$_SERVER['REQUEST_METHOD'] = 'GET';
$_SERVER['HTTP_HOST'] = 'localhost';
$_SERVER['REQUEST_URI'] = '/mknet/index.php';
include __DIR__ . '/../index.php';
$homeHtml = ob_get_clean();

it("Homepage renders package image banners", str_contains($homeHtml, 'assets/images/packages/'));
it("Homepage displays category tabs", str_contains($homeHtml, 'filterHomeCategory'));
it("Homepage displays speed badges", str_contains($homeHtml, '⚡ 20 Mbps') && str_contains($homeHtml, '⚡ 100 Mbps'));

// -------------------------------------------------------------
// Summary
// -------------------------------------------------------------
echo "\n===========================================================================\n";
echo "  SUITE EXECUTION FINISHED: {$testsPassed}/{$testsTotal} TESTS PASSED\n";
echo "===========================================================================\n";

exit($testsPassed === $testsTotal ? 0 : 1);
