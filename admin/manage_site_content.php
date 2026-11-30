<?php
require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../includes/ImageUpload.php';
if (session_status() === PHP_SESSION_NONE) session_start();
if(!isset($_SESSION['admin_id'])){ header("Location: login.php"); exit; }

$message = '';
$uploadDir = __DIR__ . '/../assets/images/uploads/';
if (!is_dir($uploadDir)) @mkdir($uploadDir, 0755, true);
$uploadUrlBase = "/assets/images/uploads/";

function handleImageUpload(string $fieldName, string $uploadDir, string $uploadUrlBase): ?string {
    if (empty($_FILES[$fieldName]['name'])) return null;
    $res = ImageUpload::process($_FILES[$fieldName], $uploadDir, $uploadUrlBase);
    if (!$res['success']) {
        throw new RuntimeException((string)$res['error']);
    }
    return $res['path'];
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_verify()) {
        $message = "Session expired, please try again.";
    } else {
        try {
            // --- Homepage / page background ---
            if (isset($_POST['set_background'])) {
                $key = trim($_POST['content_key']);
                $path = handleImageUpload('background_image', $uploadDir, $uploadUrlBase);
                if ($path) {
                    $pdo->prepare("INSERT INTO site_content (content_key, image_path) VALUES (?,?) ON DUPLICATE KEY UPDATE image_path=VALUES(image_path)")
                        ->execute([$key, $path]);
                    $message = "Background updated for: " . h($key);
                } else {
                    $message = "Please choose an image to upload.";
                }
            }

            // --- Carousel slide add ---
            if (isset($_POST['add_slide'])) {
                $path = handleImageUpload('slide_image', $uploadDir, $uploadUrlBase);
                if (!$path) throw new RuntimeException("Please choose a slide image.");
                $pdo->prepare("INSERT INTO carousel_slides (title, subtitle, image_path, link_url, sort_order) VALUES (?,?,?,?,?)")
                    ->execute([$_POST['title'], $_POST['subtitle'], $path, $_POST['link_url'], (int)($_POST['sort_order'] ?: 0)]);
                $message = "Slide added.";
            }

            // --- Banner add ---
            if (isset($_POST['add_banner'])) {
                $pdo->prepare("INSERT INTO admin_banners (message, type, link_url, starts_at, ends_at) VALUES (?,?,?,?,?)")
                    ->execute([$_POST['message'], $_POST['type'], $_POST['link_url'] ?: null, $_POST['starts_at'] ?: null, $_POST['ends_at'] ?: null]);
                $message = "Banner added.";
            }
        } catch (Throwable $ex) {
            $message = $ex->getMessage();
        }
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (isset($_POST['toggle_slide_id']) && ctype_digit((string)$_POST['toggle_slide_id'])) {
        if (!csrf_verify()) { http_response_code(403); die('Invalid CSRF token.'); }
        $pdo->prepare("UPDATE carousel_slides SET active = CASE WHEN active=1 THEN 0 ELSE 1 END WHERE id=?")->execute([(int)$_POST['toggle_slide_id']]);
    }
    if (isset($_POST['delete_slide_id']) && ctype_digit((string)$_POST['delete_slide_id'])) {
        if (!csrf_verify()) { http_response_code(403); die('Invalid CSRF token.'); }
        $pdo->prepare("DELETE FROM carousel_slides WHERE id=?")->execute([(int)$_POST['delete_slide_id']]);
    }
    if (isset($_POST['toggle_banner_id']) && ctype_digit((string)$_POST['toggle_banner_id'])) {
        if (!csrf_verify()) { http_response_code(403); die('Invalid CSRF token.'); }
        $pdo->prepare("UPDATE admin_banners SET active = CASE WHEN active=1 THEN 0 ELSE 1 END WHERE id=?")->execute([(int)$_POST['toggle_banner_id']]);
    }
    if (isset($_POST['delete_banner_id']) && ctype_digit((string)$_POST['delete_banner_id'])) {
        if (!csrf_verify()) { http_response_code(403); die('Invalid CSRF token.'); }
        $pdo->prepare("DELETE FROM admin_banners WHERE id=?")->execute([(int)$_POST['delete_banner_id']]);
    }
} elseif (isset($_GET['toggle_slide']) || isset($_GET['delete_slide']) || isset($_GET['toggle_banner']) || isset($_GET['delete_banner'])) {
    http_response_code(405);
    die('Destructive actions are prohibited via GET. Please submit via POST with CSRF.');
}

$backgrounds = [];
$backgroundsByKey = [];
$slides = [];
$banners = [];
try {
    $backgrounds = $pdo->query("SELECT * FROM site_content")->fetchAll(PDO::FETCH_ASSOC);
    $backgroundsByKey = array_column($backgrounds, null, 'content_key');
} catch (Throwable $e) {
    $message = $message ?: 'site_content table not initialized yet. Run System Updates -> Apply Migrations.';
}
try {
    $slides = $pdo->query("SELECT * FROM carousel_slides ORDER BY sort_order")->fetchAll();
} catch (Throwable $e) {}
try {
    $banners = $pdo->query("SELECT * FROM admin_banners ORDER BY id DESC")->fetchAll();
} catch (Throwable $e) {}
?>
<?php include __DIR__ . '/header.php'; ?>

<div class="main">
  <h2>Site Content &amp; Visuals</h2>
  <?php if ($message): ?><p style="color:#0a6;"><?= h($message) ?></p><?php endif; ?>

  <div class="card" style="padding:16px;margin-bottom:16px;">
    <h3>Page Backgrounds</h3>
    <p class="small-note">Upload a background image for any page. Falls back to the site default if none is set.</p>
    <?php foreach (['homepage_background' => 'Homepage', 'dashboard_background' => 'Customer Dashboard', 'packages_background' => 'Packages Page', 'login_background' => 'Login Page'] as $key => $label): ?>
      <form method="post" enctype="multipart/form-data" style="display:flex;gap:8px;align-items:center;margin-bottom:8px;">
        <?= csrf_field() ?>
        <input type="hidden" name="content_key" value="<?= h($key) ?>">
        <b style="width:160px;"><?= h($label) ?>:</b>
        <?php
          $bgRel = ltrim((string)($backgroundsByKey[$key]['image_path'] ?? ''), '/');
          if ($bgRel !== '' && is_file(__DIR__ . '/../' . $bgRel)):
        ?>
          <img src="<?= h(base_url($bgRel)) ?>" style="height:40px;border-radius:4px;" alt="<?= h($label) ?>">
        <?php endif; ?>
        <input type="file" name="background_image" accept="image/*">
        <button type="submit" name="set_background" class="btn small">Upload</button>
      </form>
    <?php endforeach; ?>
  </div>

  <div class="card" style="padding:16px;margin-bottom:16px;">
    <h3>Homepage Carousel</h3>
    <form method="post" enctype="multipart/form-data" style="margin-bottom:14px;">
      <?= csrf_field() ?>
      <input type="text" name="title" placeholder="Slide title">
      <input type="text" name="subtitle" placeholder="Subtitle">
      <input type="text" name="link_url" placeholder="Link URL (optional)">
      <input type="number" name="sort_order" placeholder="Order" value="0" style="width:70px;">
      <input type="file" name="slide_image" accept="image/*" required>
      <button type="submit" name="add_slide" class="btn small">Add Slide</button>
    </form>
    <table>
      <tr><th>Preview</th><th>Title</th><th>Status</th><th>Actions</th></tr>
      <?php foreach ($slides as $s): ?>
      <tr>
        <?php $sRel = ltrim((string)($s['image_path'] ?? ''), '/'); ?>
        <td><?php if ($sRel !== '' && is_file(__DIR__ . '/../' . $sRel)): ?><img src="<?= h(base_url($sRel)) ?>" style="height:40px;border-radius:4px;" alt="Slide"><?php endif; ?></td>
        <td><?= h($s['title']) ?></td>
        <td><?= $s['active'] ? '✅ Active' : '⛔ Disabled' ?></td>
        <td>
          <form method="post" action="manage_site_content.php" style="display:inline;">
            <?= csrf_field() ?>
            <input type="hidden" name="toggle_slide_id" value="<?= (int)$s['id'] ?>">
            <button type="submit" style="background:none;border:none;color:#38bdf8;cursor:pointer;padding:0;text-decoration:underline;"><?= $s['active'] ? 'Disable' : 'Enable' ?></button>
          </form> |
          <form method="post" action="manage_site_content.php" style="display:inline;margin-left:4px;" onsubmit="return confirm('Delete this slide?');">
            <?= csrf_field() ?>
            <input type="hidden" name="delete_slide_id" value="<?= (int)$s['id'] ?>">
            <button type="submit" style="background:none;border:none;color:#ef4444;cursor:pointer;padding:0;text-decoration:underline;">Delete</button>
          </form>
        </td>
      </tr>
      <?php endforeach; ?>
    </table>
  </div>

  <div class="card" style="padding:16px;">
    <h3>Site Banners</h3>
    <p class="small-note">Shows as a bar at the top of every page (e.g. Festival Offer, Maintenance Notice).</p>
    <form method="post" style="margin-bottom:14px;">
      <?= csrf_field() ?>
      <input type="text" name="message" placeholder="Banner message" required style="width:300px;">
      <select name="type">
        <option value="offer">Offer</option>
        <option value="maintenance">Maintenance</option>
        <option value="info">Info</option>
        <option value="urgent">Urgent</option>
      </select>
      <input type="text" name="link_url" placeholder="Link URL (optional)">
      <label>From: <input type="datetime-local" name="starts_at"></label>
      <label>To: <input type="datetime-local" name="ends_at"></label>
      <button type="submit" name="add_banner" class="btn small">Add Banner</button>
    </form>
    <table>
      <tr><th>Message</th><th>Type</th><th>Window</th><th>Status</th><th>Actions</th></tr>
      <?php foreach ($banners as $b): ?>
      <tr>
        <td><?= h($b['message']) ?></td>
        <td><?= h($b['type']) ?></td>
        <td><?= h($b['starts_at'] ?: '—') ?> → <?= h($b['ends_at'] ?: '—') ?></td>
        <td><?= $b['active'] ? '✅ Active' : '⛔ Disabled' ?></td>
        <td>
          <form method="post" action="manage_site_content.php" style="display:inline;">
            <?= csrf_field() ?>
            <input type="hidden" name="toggle_banner_id" value="<?= (int)$b['id'] ?>">
            <button type="submit" style="background:none;border:none;color:#38bdf8;cursor:pointer;padding:0;text-decoration:underline;"><?= $b['active'] ? 'Disable' : 'Enable' ?></button>
          </form> |
          <form method="post" action="manage_site_content.php" style="display:inline;margin-left:4px;" onsubmit="return confirm('Delete this banner?');">
            <?= csrf_field() ?>
            <input type="hidden" name="delete_banner_id" value="<?= (int)$b['id'] ?>">
            <button type="submit" style="background:none;border:none;color:#ef4444;cursor:pointer;padding:0;text-decoration:underline;">Delete</button>
          </form>
        </td>
      </tr>
      <?php endforeach; ?>
    </table>
  </div>
</div>
<?php include __DIR__ . '/footer.php'; ?>
