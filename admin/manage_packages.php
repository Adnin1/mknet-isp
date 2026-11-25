<?php
declare(strict_types=1);
require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../includes/ImageUpload.php';

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
if (!isset($_SESSION['admin_id'])) {
    header('Location: login.php');
    exit;
}

// Logging helper
$logFile = __DIR__ . '/../storage/logs/manage_packages.log';
if (!is_dir(dirname($logFile))) @mkdir(dirname($logFile), 0777, true);
function log_pkg_event(string $m): void {
    global $logFile;
    @file_put_contents($logFile, "[" . date('Y-m-d H:i:s') . "] " . $m . PHP_EOL, FILE_APPEND | LOCK_EX);
}

// Upload directory setup
$uploadDirFs = realpath(__DIR__ . "/../uploads/packages") ?: (__DIR__ . "/../uploads/packages");
if (!is_dir($uploadDirFs)) @mkdir($uploadDirFs, 0777, true);

// Safe POST getter
function post_str(string $k, string $default = ''): string {
    return isset($_POST[$k]) ? trim((string)$_POST[$k]) : $default;
}

$message = '';
$errors = [];

// Handle URL query flash messages
if (isset($_GET['msg'])) {
    if ($_GET['msg'] === 'added') $message = 'New package created successfully.';
    elseif ($_GET['msg'] === 'updated') $message = 'Package updated successfully.';
    elseif ($_GET['msg'] === 'deleted') $message = 'Package deleted successfully.';
}

// -------------------------------------------------------------
// POST Handling: Delete Package
// -------------------------------------------------------------
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['delete_id']) && ctype_digit((string)$_POST['delete_id'])) {
    if (!csrf_verify()) {
        http_response_code(403);
        die('Security token verification failed. Please refresh and try again.');
    }
    try {
        $id = (int)$_POST['delete_id'];
        $row = $pdo->prepare("SELECT name, image FROM packages WHERE id = ?");
        $row->execute([$id]);
        $pkgToDelete = $row->fetch(PDO::FETCH_ASSOC);

        if ($pkgToDelete) {
            // Check if package is referenced in users OR invoices (preserving historical and billing integrity)
            $userCheck = $pdo->prepare("SELECT COUNT(*) FROM users WHERE package_id = ?");
            $userCheck->execute([$id]);
            $userRefs = (int)$userCheck->fetchColumn();

            $invCheck = $pdo->prepare("SELECT COUNT(*) FROM invoices WHERE package_id = ?");
            $invCheck->execute([$id]);
            $invRefs = (int)$invCheck->fetchColumn();

            $totalRefs = $userRefs + $invRefs;

            if ($totalRefs > 0) {
                // Soft-delete to preserve subscriber and invoice billing integrity; do NOT delete image!
                $pdo->prepare("UPDATE packages SET visible = 0 WHERE id = ?")->execute([$id]);
                log_pkg_event("Package ID {$id} ({$pkgToDelete['name']}) soft-deleted (hidden) due to {$userRefs} user and {$invRefs} invoice references.");
            } else {
                // Hard-delete when safe (zero user or invoice references)
                // Only unlink image if no other package references it
                if (!empty($pkgToDelete['image'])) {
                    $otherImgCheck = $pdo->prepare("SELECT COUNT(*) FROM packages WHERE image = ? AND id != ?");
                    $otherImgCheck->execute([$pkgToDelete['image'], $id]);
                    $otherImgRefs = (int)$otherImgCheck->fetchColumn();

                    if ($otherImgRefs === 0) {
                        $uploadsRoot = realpath(__DIR__ . '/../uploads/packages');
                        $targetFile = realpath(__DIR__ . '/../' . ltrim((string)$pkgToDelete['image'], '/\\'));
                        if ($uploadsRoot && $targetFile && str_starts_with($targetFile, $uploadsRoot . DIRECTORY_SEPARATOR) && is_file($targetFile)) {
                            @unlink($targetFile);
                        }
                    }
                }
                $pdo->prepare("DELETE FROM packages WHERE id = ?")->execute([$id]);
                log_pkg_event("Package ID {$id} ({$pkgToDelete['name']}) permanently removed.");
            }
            header('Location: manage_packages.php?msg=deleted');
            exit;
        }
    } catch (Throwable $ex) {
        $errors[] = 'Failed to delete package due to a system error. Please contact technical support.';
        log_pkg_event('Delete package exception: ' . $ex->getMessage());
    }
} elseif (isset($_GET['delete'])) {
    http_response_code(405);
    die('Destructive mutations via GET are strictly prohibited. Please submit via POST with CSRF.');
}

// -------------------------------------------------------------
// POST Handling: Add / Update Package
// -------------------------------------------------------------
if ($_SERVER['REQUEST_METHOD'] === 'POST' && (isset($_POST['add']) || isset($_POST['update']))) {
    if (!csrf_verify()) {
        $errors[] = 'Security token validation failed. Please refresh and try again.';
    } else {
        try {
            $name = post_str('name');
            if ($name === '') {
                $errors[] = 'Package name is required.';
            }

            $slug = post_str('slug');
            if ($slug === '') {
                $slug = strtolower(trim((string)preg_replace('/[^a-z0-9]+/i', '-', $name), '-'));
            }

            $speed = (int)post_str('speed', '0');
            $price = (float)post_str('price', '0');
            $priceBdt = (int)round($price);
            $cap = post_str('cap') !== '' ? (int)post_str('cap') : 0;
            $desc = post_str('description');

            // Features list: split newline lines into JSON array
            $featuresRaw = post_str('features');
            $featureLines = array_filter(array_map('trim', explode("\n", $featuresRaw)));
            $featuresJson = !empty($featureLines) ? json_encode(array_values($featureLines), JSON_UNESCAPED_UNICODE) : null;

            $region = post_str('region', 'All Zones');
            $billing = post_str('billing_cycle', 'Monthly');
            $trial = post_str('trial_days') !== '' ? (int)post_str('trial_days') : null;
            $category = in_array(post_str('category'), ['residential', 'business', 'enterprise'], true) ? post_str('category') : 'residential';
            $badge = post_str('badge', 'none');
            $visible = isset($_POST['visible']) ? 1 : 0;
            $featured = isset($_POST['featured']) ? 1 : 0;
            $orderIndex = (int)post_str('order_index', '0');
            $promoPrice = post_str('promo_price') !== '' ? (float)post_str('promo_price') : null;
            $promoStart = post_str('promo_start') ?: null;
            $promoEnd = post_str('promo_end') ?: null;

            // Image handling with zero-trust validation
            $imageWeb = post_str('old_image', '');

            // Explicit remove image checkbox
            if (isset($_POST['remove_image']) && $_POST['remove_image'] === '1') {
                if (!empty($imageWeb)) {
                    $uploadsRoot = realpath(__DIR__ . '/../uploads/packages');
                    $oldFs = realpath(__DIR__ . '/../' . ltrim($imageWeb, '/\\'));
                    if ($uploadsRoot && $oldFs && str_starts_with($oldFs, $uploadsRoot . DIRECTORY_SEPARATOR) && is_file($oldFs)) {
                        @unlink($oldFs);
                    }
                }
                $imageWeb = null;
            }

            // New file upload
            if (!empty($_FILES['image']['name'])) {
                $uploadRes = ImageUpload::process($_FILES['image'], $uploadDirFs, '/uploads/packages/');
                if ($uploadRes['success']) {
                    // Clean up previous custom uploaded file
                    if (!empty($imageWeb)) {
                        $uploadsRoot = realpath(__DIR__ . '/../uploads/packages');
                        $oldFs = realpath(__DIR__ . '/../' . ltrim($imageWeb, '/\\'));
                        if ($uploadsRoot && $oldFs && str_starts_with($oldFs, $uploadsRoot . DIRECTORY_SEPARATOR) && is_file($oldFs)) {
                            @unlink($oldFs);
                        }
                    }
                    $imageWeb = $uploadRes['path'];
                } else {
                    $errors[] = 'Image upload error: ' . $uploadRes['error'];
                    log_pkg_event("Package image rejected: " . $uploadRes['error']);
                }
            }

            // Execute Database Mutation
            if (empty($errors)) {
                if (isset($_POST['add'])) {
                    $stmt = $pdo->prepare(
                        "INSERT INTO packages (name, slug, speed_mbps, price, price_bdt, data_cap, description, features, image, region, billing_cycle, trial_days, visible, featured, order_index, promo_price, promo_start, promo_end, category, badge)
                         VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)"
                    );
                    $stmt->execute([
                        $name, $slug, $speed, $price, $priceBdt, $cap, $desc, $featuresJson, $imageWeb,
                        $region, $billing, $trial, $visible, $featured, $orderIndex, $promoPrice, $promoStart, $promoEnd, $category, $badge
                    ]);
                    log_pkg_event("Created new package '{$name}' with speed {$speed} Mbps @ {$price} BDT.");
                    header('Location: manage_packages.php?msg=added');
                    exit;
                } elseif (isset($_POST['update']) && !empty($_POST['id']) && ctype_digit((string)$_POST['id'])) {
                    $id = (int)$_POST['id'];
                    $stmt = $pdo->prepare(
                        "UPDATE packages SET
                            name = ?, slug = ?, speed_mbps = ?, price = ?, price_bdt = ?, data_cap = ?,
                            description = ?, features = ?, image = ?, region = ?, billing_cycle = ?, trial_days = ?,
                            visible = ?, featured = ?, order_index = ?, promo_price = ?, promo_start = ?, promo_end = ?, category = ?, badge = ?
                         WHERE id = ?"
                    );
                    $stmt->execute([
                        $name, $slug, $speed, $price, $priceBdt, $cap,
                        $desc, $featuresJson, $imageWeb, $region, $billing, $trial,
                        $visible, $featured, $orderIndex, $promoPrice, $promoStart, $promoEnd, $category, $badge,
                        $id
                    ]);
                    log_pkg_event("Updated package ID {$id} ('{$name}') successfully.");
                    header('Location: manage_packages.php?msg=updated');
                    exit;
                }
            }
        } catch (Throwable $ex) {
            $errors[] = 'Server error processing package: ' . $ex->getMessage();
            log_pkg_event('Package Add/Update error: ' . $ex->getMessage());
        }
    }
}

// -------------------------------------------------------------
// Resolve Edit Mode Item (if ?edit=ID is passed)
// -------------------------------------------------------------
$editPkg = null;
$editId = filter_input(INPUT_GET, 'edit', FILTER_VALIDATE_INT);
if ($editId) {
    try {
        $st = $pdo->prepare("SELECT * FROM packages WHERE id = ?");
        $st->execute([$editId]);
        $editPkg = $st->fetch(PDO::FETCH_ASSOC);
    } catch (Throwable $e) {
        $editPkg = null;
    }
}

// -------------------------------------------------------------
// Fetch All Packages for Catalog Table
// -------------------------------------------------------------
try {
    $packages = $pdo->query("SELECT * FROM packages ORDER BY category ASC, order_index ASC, speed_mbps ASC, id ASC")->fetchAll(PDO::FETCH_ASSOC);
} catch (Throwable $ex) {
    $packages = [];
    log_pkg_event('Fetch packages failed: ' . $ex->getMessage());
}

// Category breakdown counts
$catCounts = ['residential' => 0, 'business' => 0, 'enterprise' => 0];
$visibleCount = 0;
foreach ($packages as $p) {
    $cat = strtolower($p['category'] ?? 'residential');
    if (isset($catCounts[$cat])) $catCounts[$cat]++;
    if (!empty($p['visible'])) $visibleCount++;
}

include __DIR__ . '/header.php';
?>

<div style="max-width: 1400px; margin: 0 auto;">

  <!-- Page Header & Action Bar -->
  <div style="display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 16px; margin-bottom: 24px;">
    <div>
      <h2 style="font-size: 1.8rem; font-weight: 800; color: #fff; margin: 0 0 6px; display: flex; align-items: center; gap: 10px;">
        <i class="fa-solid fa-box-open" style="color: #818cf8;"></i> Internet Packages Management
      </h2>
      <p style="color: #94a3b8; margin: 0; font-size: 0.95rem;">
        Configure broadband speeds, official commercial pricing, package image banners, custom duration flexi rates, and category visibility.
      </p>
    </div>
    <div style="display: flex; gap: 10px;">
      <a href="<?= base_url('pages/packages.php') ?>" target="_blank" class="btn" style="background: rgba(99,102,241,0.15); border: 1px solid #6366f1; color: #a5b4fc; padding: 10px 18px; border-radius: 8px; font-weight: 700; text-decoration: none; display: inline-flex; align-items: center; gap: 8px;">
        <i class="fa-solid fa-arrow-up-right-from-square"></i> View Public Packages
      </a>
      <?php if ($editPkg): ?>
        <a href="manage_packages.php#package-form" class="btn" style="background: #10b981; color: #fff; padding: 10px 18px; border-radius: 8px; font-weight: 700; text-decoration: none; display: inline-flex; align-items: center; gap: 8px;">
          <i class="fa-solid fa-plus"></i> Add New Package
        </a>
      <?php endif; ?>
    </div>
  </div>

  <!-- Metric Badges -->
  <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap: 16px; margin-bottom: 24px;">
    <div style="background: rgba(30,41,59,0.7); border: 1px solid rgba(255,255,255,0.1); border-radius: 12px; padding: 16px 20px;">
      <span style="color: #94a3b8; font-size: 0.85rem; font-weight: 600; text-transform: uppercase;">Total Active Packages</span>
      <div style="font-size: 1.8rem; font-weight: 800; color: #fff; margin-top: 4px;"><?= (int)$visibleCount ?> / <?= count($packages) ?></div>
    </div>
    <div style="background: rgba(30,41,59,0.7); border: 1px solid rgba(99,102,241,0.3); border-radius: 12px; padding: 16px 20px;">
      <span style="color: #818cf8; font-size: 0.85rem; font-weight: 600; text-transform: uppercase;">🏠 Residential Plans</span>
      <div style="font-size: 1.8rem; font-weight: 800; color: #a5b4fc; margin-top: 4px;"><?= (int)$catCounts['residential'] ?> Tiers</div>
    </div>
    <div style="background: rgba(30,41,59,0.7); border: 1px solid rgba(16,185,129,0.3); border-radius: 12px; padding: 16px 20px;">
      <span style="color: #34d399; font-size: 0.85rem; font-weight: 600; text-transform: uppercase;">💼 Business Plans</span>
      <div style="font-size: 1.8rem; font-weight: 800; color: #6ee7b7; margin-top: 4px;"><?= (int)$catCounts['business'] ?> Tiers</div>
    </div>
    <div style="background: rgba(30,41,59,0.7); border: 1px solid rgba(245,158,11,0.3); border-radius: 12px; padding: 16px 20px;">
      <span style="color: #fbbf24; font-size: 0.85rem; font-weight: 600; text-transform: uppercase;">🏢 Enterprise Deals</span>
      <div style="font-size: 1.8rem; font-weight: 800; color: #fde68a; margin-top: 4px;"><?= (int)$catCounts['enterprise'] ?> Tiers</div>
    </div>
  </div>

  <!-- Notifications -->
  <?php if (!empty($message)): ?>
    <div style="background: rgba(16,185,129,0.15); border: 1px solid #10b981; color: #34d399; padding: 14px 20px; border-radius: 10px; margin-bottom: 24px; font-weight: 600; display: flex; align-items: center; gap: 10px;">
      <i class="fa-solid fa-circle-check" style="font-size: 1.2rem;"></i> <?= h($message) ?>
    </div>
  <?php endif; ?>

  <?php if (!empty($errors)): ?>
    <div style="background: rgba(239,68,68,0.15); border: 1px solid #ef4444; color: #fca5a5; padding: 14px 20px; border-radius: 10px; margin-bottom: 24px;">
      <div style="font-weight: 700; margin-bottom: 6px; display: flex; align-items: center; gap: 8px;">
        <i class="fa-solid fa-circle-exclamation"></i> Action Could Not Be Completed:
      </div>
      <ul style="margin: 0; padding-left: 20px;">
        <?php foreach ($errors as $er): ?>
          <li><?= h($er) ?></li>
        <?php endforeach; ?>
      </ul>
    </div>
  <?php endif; ?>

  <!-- ========================================================= -->
  <!-- ADD / EDIT PACKAGE FORM CARD                              -->
  <!-- ========================================================= -->
  <div id="package-form" class="card" style="background: rgba(30,41,59,0.75); backdrop-filter: blur(14px); border: 1px solid <?= $editPkg ? '#818cf8' : 'rgba(255,255,255,0.12)' ?>; border-radius: 16px; padding: 28px; margin-bottom: 32px; box-shadow: 0 10px 30px rgba(0,0,0,0.4);">

    <div style="display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 12px; margin-bottom: 20px; border-bottom: 1px solid rgba(255,255,255,0.1); padding-bottom: 16px;">
      <div>
        <h3 style="margin: 0; font-size: 1.4rem; color: #fff; font-weight: 800; display: flex; align-items: center; gap: 10px;">
          <?php if ($editPkg): ?>
            <span style="color: #818cf8;">✏️ Edit Package:</span> <?= h($editPkg['name']) ?> <span style="font-size: 0.9rem; color: #94a3b8; font-weight: 600;">(ID #<?= (int)$editPkg['id'] ?>)</span>
          <?php else: ?>
            <span style="color: #34d399;">➕ Add New Internet Package</span>
          <?php endif; ?>
        </h3>
        <p style="color: #94a3b8; margin: 4px 0 0; font-size: 0.88rem;">
          <?= $editPkg ? 'Modify pricing, bandwidth, image banner, or features for this package.' : 'Enter details below to create and publish a new fiber broadband package.' ?>
        </p>
      </div>
      <?php if ($editPkg): ?>
        <a href="manage_packages.php" style="background: rgba(255,255,255,0.1); color: #cbd5e1; padding: 8px 16px; border-radius: 8px; font-size: 0.85rem; font-weight: 600; text-decoration: none;">
          ✕ Cancel Edit Mode
        </a>
      <?php endif; ?>
    </div>

    <form method="post" enctype="multipart/form-data" action="manage_packages.php">
      <?= csrf_field() ?>
      <?php if ($editPkg): ?>
        <input type="hidden" name="id" value="<?= (int)$editPkg['id'] ?>">
        <input type="hidden" name="old_image" value="<?= h($editPkg['image'] ?? '') ?>">
      <?php endif; ?>

      <!-- Form Grid -->
      <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(240px, 1fr)); gap: 18px; margin-bottom: 20px;">

        <div>
          <label style="display: block; color: #cbd5e1; font-weight: 700; font-size: 0.85rem; margin-bottom: 6px;">Package Name *</label>
          <input type="text" name="name" required value="<?= h($editPkg['name'] ?? '') ?>" placeholder="e.g. Starter, Gold, Turbo" style="width: 100%; padding: 10px 14px; border-radius: 8px; background: rgba(15,23,42,0.8); border: 1px solid rgba(255,255,255,0.15); color: #fff; font-weight: 600;">
        </div>

        <div>
          <label style="display: block; color: #cbd5e1; font-weight: 700; font-size: 0.85rem; margin-bottom: 6px;">Category Tier *</label>
          <select name="category" required style="width: 100%; padding: 10px 14px; border-radius: 8px; background: rgba(15,23,42,0.8); border: 1px solid rgba(255,255,255,0.15); color: #fff; font-weight: 600;">
            <option value="residential" <?= (($editPkg['category'] ?? 'residential') === 'residential') ? 'selected' : '' ?>>🏠 Residential Plan</option>
            <option value="business" <?= (($editPkg['category'] ?? '') === 'business') ? 'selected' : '' ?>>💼 Business Plan</option>
            <option value="enterprise" <?= (($editPkg['category'] ?? '') === 'enterprise') ? 'selected' : '' ?>>🏢 Enterprise Deal</option>
          </select>
        </div>

        <div>
          <label style="display: block; color: #cbd5e1; font-weight: 700; font-size: 0.85rem; margin-bottom: 6px;">Speed (Mbps) *</label>
          <input type="number" name="speed" required min="1" max="10000" value="<?= (int)($editPkg['speed_mbps'] ?? 20) ?>" placeholder="e.g. 20, 50, 100" style="width: 100%; padding: 10px 14px; border-radius: 8px; background: rgba(15,23,42,0.8); border: 1px solid rgba(255,255,255,0.15); color: #fff; font-weight: 600;">
        </div>

        <div>
          <label style="display: block; color: #cbd5e1; font-weight: 700; font-size: 0.85rem; margin-bottom: 6px;">Monthly Price (BDT) *</label>
          <input type="number" step="0.01" name="price" required min="0" value="<?= (float)($editPkg['price_bdt'] ?? $editPkg['price'] ?? 300) ?>" placeholder="e.g. 300, 500, 800" style="width: 100%; padding: 10px 14px; border-radius: 8px; background: rgba(15,23,42,0.8); border: 1px solid rgba(255,255,255,0.15); color: #fff; font-weight: 600;">
        </div>

        <div>
          <label style="display: block; color: #cbd5e1; font-weight: 700; font-size: 0.85rem; margin-bottom: 6px;">Slug (URL Identifier)</label>
          <input type="text" name="slug" value="<?= h($editPkg['slug'] ?? '') ?>" placeholder="auto-generated from name if blank" style="width: 100%; padding: 10px 14px; border-radius: 8px; background: rgba(15,23,42,0.8); border: 1px solid rgba(255,255,255,0.15); color: #fff;">
        </div>

        <div>
          <label style="display: block; color: #cbd5e1; font-weight: 700; font-size: 0.85rem; margin-bottom: 6px;">Data Cap (GB)</label>
          <input type="number" name="cap" value="<?= (int)($editPkg['data_cap'] ?? 0) ?>" placeholder="0 = Unlimited Unlimited Data" style="width: 100%; padding: 10px 14px; border-radius: 8px; background: rgba(15,23,42,0.8); border: 1px solid rgba(255,255,255,0.15); color: #fff;">
        </div>

        <div>
          <label style="display: block; color: #cbd5e1; font-weight: 700; font-size: 0.85rem; margin-bottom: 6px;">Badge / Ribbon</label>
          <input type="text" name="badge" value="<?= h($editPkg['badge'] ?? 'none') ?>" placeholder="e.g. Popular, Best Value, none" style="width: 100%; padding: 10px 14px; border-radius: 8px; background: rgba(15,23,42,0.8); border: 1px solid rgba(255,255,255,0.15); color: #fff;">
        </div>

        <div>
          <label style="display: block; color: #cbd5e1; font-weight: 700; font-size: 0.85rem; margin-bottom: 6px;">Display Order Index</label>
          <input type="number" name="order_index" value="<?= (int)($editPkg['order_index'] ?? 0) ?>" style="width: 100%; padding: 10px 14px; border-radius: 8px; background: rgba(15,23,42,0.8); border: 1px solid rgba(255,255,255,0.15); color: #fff;">
        </div>

      </div>

      <!-- Features & Description -->
      <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(320px, 1fr)); gap: 18px; margin-bottom: 20px;">
        <div>
          <label style="display: block; color: #cbd5e1; font-weight: 700; font-size: 0.85rem; margin-bottom: 6px;">
            Features List (One feature per line)
          </label>
          <?php
            $featuresText = '';
            if (!empty($editPkg['features'])) {
                $decoded = json_decode((string)$editPkg['features'], true);
                if (is_array($decoded)) $featuresText = implode("\n", $decoded);
            }
          ?>
          <textarea name="features" rows="5" placeholder="20 Mbps Fiber Speed&#10;Unlimited Data Cap&#10;BDIX 100 Mbps Boost&#10;24/7 Phone Support" style="width: 100%; padding: 10px 14px; border-radius: 8px; background: rgba(15,23,42,0.8); border: 1px solid rgba(255,255,255,0.15); color: #fff; font-family: monospace; font-size: 0.9rem; line-height: 1.5;"><?= h($featuresText) ?></textarea>
        </div>

        <div>
          <label style="display: block; color: #cbd5e1; font-weight: 700; font-size: 0.85rem; margin-bottom: 6px;">Package Description / Summary</label>
          <textarea name="description" rows="5" placeholder="Short description explaining the target user, reliability, and benefits of this plan..." style="width: 100%; padding: 10px 14px; border-radius: 8px; background: rgba(15,23,42,0.8); border: 1px solid rgba(255,255,255,0.15); color: #fff; font-size: 0.9rem; line-height: 1.5;"><?= h($editPkg['description'] ?? '') ?></textarea>
        </div>
      </div>

      <!-- Image Upload & Preview Section -->
      <div style="background: rgba(15,23,42,0.6); border: 1px solid rgba(255,255,255,0.1); border-radius: 12px; padding: 20px; margin-bottom: 20px;">
        <label style="display: block; color: #818cf8; font-weight: 700; font-size: 0.95rem; margin-bottom: 10px;">
          <i class="fa-solid fa-image"></i> Package Image Banner / Thumbnail
        </label>

        <div style="display: flex; gap: 20px; align-items: center; flex-wrap: wrap;">
          <!-- Preview Box -->
          <div style="width: 160px; height: 100px; border-radius: 8px; border: 1px dashed rgba(255,255,255,0.25); background: rgba(0,0,0,0.3); display: flex; align-items: center; justify-content: center; overflow: hidden; position: relative;">
            <?php
              $previewRel = ltrim((string)($editPkg['image'] ?? ''), '/');
              $previewUrl = ($previewRel !== '' && is_file(__DIR__ . '/../' . $previewRel))
                ? base_url($previewRel)
                : base_url('assets/images/packages/default.jpg');
            ?>
              <img id="pkgImagePreview" src="<?= h($previewUrl) ?>" alt="Package Image" style="width: 100%; height: 100%; object-fit: cover;">
          </div>

          <!-- File Input & Controls -->
          <div style="flex: 1; min-width: 250px;">
            <input type="file" name="image" id="pkgImageInput" accept="image/jpeg,image/png,image/webp" style="display: block; width: 100%; color: #cbd5e1; font-size: 0.88rem; margin-bottom: 8px;">
            <p style="margin: 0 0 10px; color: #94a3b8; font-size: 0.82rem;">
              Supported formats: JPG, PNG, WebP (Max 5MB). High-resolution fiber or modern graphic recommended.
            </p>
            <?php if (!empty($editPkg['image'])): ?>
              <label style="display: inline-flex; align-items: center; gap: 8px; color: #fca5a5; font-size: 0.85rem; cursor: pointer;">
                <input type="checkbox" name="remove_image" value="1">
                <span>Remove current image and revert to default</span>
              </label>
            <?php endif; ?>
          </div>
        </div>
      </div>

      <!-- Visibility and Options -->
      <div style="display: flex; gap: 24px; flex-wrap: wrap; align-items: center; margin-bottom: 24px; background: rgba(15,23,42,0.4); padding: 14px 18px; border-radius: 8px;">
        <label style="display: inline-flex; align-items: center; gap: 8px; color: #fff; font-weight: 700; cursor: pointer;">
          <input type="checkbox" name="visible" value="1" <?= (!isset($editPkg) || !empty($editPkg['visible'])) ? 'checked' : '' ?> style="width: 18px; height: 18px;">
          <span>Visible (Show on Public Website & Store)</span>
        </label>

        <label style="display: inline-flex; align-items: center; gap: 8px; color: #fff; font-weight: 700; cursor: pointer;">
          <input type="checkbox" name="featured" value="1" <?= (!empty($editPkg['featured'])) ? 'checked' : '' ?> style="width: 18px; height: 18px;">
          <span>Featured (Highlight in Promo Banners)</span>
        </label>
      </div>

      <!-- Submit Actions -->
      <div style="display: flex; gap: 12px; align-items: center;">
        <?php if ($editPkg): ?>
          <button type="submit" name="update" class="btn" style="background: linear-gradient(135deg, #6366f1, #4f46e5); color: #fff; padding: 12px 28px; border-radius: 8px; font-weight: 800; border: none; cursor: pointer; font-size: 1rem; box-shadow: 0 4px 14px rgba(99,102,241,0.4);">
            <i class="fa-solid fa-floppy-disk"></i> Update Package
          </button>
          <a href="manage_packages.php" class="btn" style="background: rgba(255,255,255,0.1); color: #cbd5e1; padding: 12px 20px; border-radius: 8px; font-weight: 600; text-decoration: none;">
            Cancel
          </a>
        <?php else: ?>
          <button type="submit" name="add" class="btn" style="background: linear-gradient(135deg, #10b981, #059669); color: #fff; padding: 12px 28px; border-radius: 8px; font-weight: 800; border: none; cursor: pointer; font-size: 1rem; box-shadow: 0 4px 14px rgba(16,185,129,0.4);">
            <i class="fa-solid fa-plus"></i> Create & Publish Package
          </button>
        <?php endif; ?>
      </div>

    </form>
  </div>

  <!-- ========================================================= -->
  <!-- PACKAGES CATALOG TABLE CARD                               -->
  <!-- ========================================================= -->
  <div class="card" style="background: rgba(30,41,59,0.7); backdrop-filter: blur(14px); border: 1px solid rgba(255,255,255,0.1); border-radius: 16px; padding: 24px;">

    <div style="display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 12px; margin-bottom: 20px;">
      <h3 style="margin: 0; font-size: 1.3rem; color: #fff; font-weight: 800;">
        Active Packages Catalog (<?= count($packages) ?> Total)
      </h3>
      <div style="color: #94a3b8; font-size: 0.85rem;">
        Click <strong>Edit</strong> on any package to update its parameters or upload a custom image.
      </div>
    </div>

    <div style="overflow-x: auto;">
      <table style="width: 100%; border-collapse: collapse; text-align: left; font-size: 0.92rem;">
        <thead>
          <tr style="border-bottom: 1px solid rgba(255,255,255,0.15); color: #94a3b8; font-size: 0.82rem; text-transform: uppercase;">
            <th style="padding: 12px 10px;">ID</th>
            <th style="padding: 12px 10px;">Banner</th>
            <th style="padding: 12px 10px;">Name</th>
            <th style="padding: 12px 10px;">Category</th>
            <th style="padding: 12px 10px;">Speed</th>
            <th style="padding: 12px 10px;">Monthly Price</th>
            <th style="padding: 12px 10px;">Pro-Rata / Day</th>
            <th style="padding: 12px 10px;">Live Status</th>
            <th style="padding: 12px 10px;">Order</th>
            <th style="padding: 12px 10px; text-align: right;">Actions</th>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($packages as $p):
            $cat = strtolower($p['category'] ?? 'residential');
            $pPrice = (float)($p['price_bdt'] > 0 ? $p['price_bdt'] : ($p['price'] > 0 ? $p['price'] : 0));
            $dailyRate = round($pPrice / 30.0, 2);
            $rawPkgImg = trim((string)($p['image'] ?? ''));
            $defaultPkgRel = 'assets/images/packages/default.jpg';
            if ($rawPkgImg !== '' && preg_match('#^(https?://|data:)#i', $rawPkgImg)) {
              $imgSrc = $rawPkgImg;
            } else {
              $relPkgImg = ltrim($rawPkgImg, '/');
              if ($relPkgImg === '' || !is_file(__DIR__ . '/../' . $relPkgImg)) {
                $relPkgImg = $defaultPkgRel;
              }
              $imgSrc = base_url($relPkgImg);
            }
            $fallbackPkgImg = base_url($defaultPkgRel);
          ?>
            <tr style="border-bottom: 1px solid rgba(255,255,255,0.06); <?= ($editPkg && (int)$editPkg['id'] === (int)$p['id']) ? 'background: rgba(99,102,241,0.12);' : '' ?>">

              <!-- ID -->
              <td style="padding: 12px 10px; color: #94a3b8; font-family: monospace; font-weight: 700;">
                #<?= (int)$p['id'] ?>
              </td>

              <!-- Image Thumbnail -->
              <td style="padding: 12px 10px;">
                <div style="width: 70px; height: 44px; border-radius: 6px; overflow: hidden; background: #0f172a; border: 1px solid rgba(255,255,255,0.1);">
                  <img src="<?= h($imgSrc) ?>" alt="<?= h($p['name']) ?>" decoding="async" style="width: 100%; height: 100%; object-fit: cover;" onerror="this.onerror=null;this.src='<?= h($fallbackPkgImg) ?>'">
                </div>
              </td>

              <!-- Name & Badge -->
              <td style="padding: 12px 10px;">
                <strong style="color: #fff; font-size: 1rem;"><?= h($p['name']) ?></strong>
                <?php if (!empty($p['badge']) && $p['badge'] !== 'none'): ?>
                  <span style="display: inline-block; margin-left: 6px; font-size: 0.72rem; padding: 2px 6px; border-radius: 4px; background: rgba(236,72,153,0.2); color: #f472b6; font-weight: 700;">
                    <?= h($p['badge']) ?>
                  </span>
                <?php endif; ?>
                <div style="color: #64748b; font-size: 0.8rem;"><?= h($p['slug'] ?? '') ?></div>
              </td>

              <!-- Category -->
              <td style="padding: 12px 10px;">
                <?php if ($cat === 'residential'): ?>
                  <span style="background: rgba(99,102,241,0.18); color: #a5b4fc; padding: 4px 10px; border-radius: 20px; font-weight: 700; font-size: 0.8rem;">🏠 Residential</span>
                <?php elseif ($cat === 'business'): ?>
                  <span style="background: rgba(16,185,129,0.18); color: #34d399; padding: 4px 10px; border-radius: 20px; font-weight: 700; font-size: 0.8rem;">💼 Business</span>
                <?php else: ?>
                  <span style="background: rgba(245,158,11,0.18); color: #fbbf24; padding: 4px 10px; border-radius: 20px; font-weight: 700; font-size: 0.8rem;">🏢 Enterprise</span>
                <?php endif; ?>
              </td>

              <!-- Speed -->
              <td style="padding: 12px 10px;">
                <span style="background: rgba(255,255,255,0.08); padding: 4px 8px; border-radius: 6px; font-weight: 700; color: #fff;">
                  ⚡ <?= (int)$p['speed_mbps'] ?> Mbps
                </span>
              </td>

              <!-- Price -->
              <td style="padding: 12px 10px; color: #fff; font-weight: 700;">
                ৳<?= number_format($pPrice, 0) ?>
              </td>

              <!-- Pro-rata / Day -->
              <td style="padding: 12px 10px; color: #34d399; font-weight: 600;">
                ৳<?= number_format($dailyRate, 2) ?>/day
              </td>

              <!-- Live Status -->
              <td style="padding: 12px 10px;">
                <?php if (!empty($p['visible'])): ?>
                  <span style="color: #10b981; font-weight: 700; display: inline-flex; align-items: center; gap: 4px;">
                    <i class="fa-solid fa-circle" style="font-size: 0.55rem;"></i> Live
                  </span>
                <?php else: ?>
                  <span style="color: #ef4444; font-weight: 700; display: inline-flex; align-items: center; gap: 4px;">
                    <i class="fa-solid fa-circle" style="font-size: 0.55rem;"></i> Hidden
                  </span>
                <?php endif; ?>
              </td>

              <!-- Order Index -->
              <td style="padding: 12px 10px; color: #94a3b8;">
                <?= (int)$p['order_index'] ?>
              </td>

              <!-- Actions -->
              <td style="padding: 12px 10px; text-align: right; white-space: nowrap;">
                <a href="manage_packages.php?edit=<?= (int)$p['id'] ?>#package-form" class="btn" style="background: #6366f1; color: #fff; padding: 6px 12px; border-radius: 6px; font-weight: 700; font-size: 0.82rem; text-decoration: none; display: inline-flex; align-items: center; gap: 6px;">
                  <i class="fa-solid fa-pen-to-square"></i> Edit
                </a>

                <form method="post" action="manage_packages.php" style="display: inline-block; margin-left: 6px;" onsubmit="return confirm('Are you sure you want to delete package \'<?= e($p['name']) ?>\'?');">
                  <?= csrf_field() ?>
                  <input type="hidden" name="delete_id" value="<?= (int)$p['id'] ?>">
                  <button type="submit" class="btn" style="background: rgba(239,68,68,0.2); border: 1px solid rgba(239,68,68,0.4); color: #fca5a5; padding: 6px 12px; border-radius: 6px; font-weight: 700; font-size: 0.82rem; cursor: pointer; display: inline-flex; align-items: center; gap: 6px;">
                    <i class="fa-solid fa-trash"></i> Delete
                  </button>
                </form>
              </td>

            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>

  </div>

</div>

<!-- Client-side image upload instant preview script -->
<script>
(function() {
  var fileInput = document.getElementById('pkgImageInput');
  var previewImg = document.getElementById('pkgImagePreview');
  if (fileInput && previewImg) {
    fileInput.addEventListener('change', function() {
      if (this.files && this.files[0]) {
        var reader = new FileReader();
        reader.onload = function(e) {
          previewImg.src = e.target.result;
        };
        reader.readAsDataURL(this.files[0]);
      }
    });
  }
})();
</script>

<?php include __DIR__ . '/footer.php'; ?>
