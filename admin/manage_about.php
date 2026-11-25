<?php
require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../includes/ImageUpload.php';
if (session_status() === PHP_SESSION_NONE) session_start();
if(!isset($_SESSION['admin_id'])){
  header("Location: login.php");
  exit;
}

// Fetch all about entries
$stmt = $pdo->query("SELECT * FROM about ORDER BY id DESC");
$abouts = $stmt->fetchAll();

$message = "";
if($_SERVER['REQUEST_METHOD']=='POST'){
  if (!csrf_verify()) { http_response_code(403); die('Security check failed - please refresh the page and try again.'); }
  // Handle image upload with zero-trust validation
  $imagePath = $_POST['old_image'] ?? "";
  $uploadOk = true;
  if (!empty($_FILES['image']['name'])) {
    $uploadRes = ImageUpload::process($_FILES['image'], __DIR__ . "/../assets/images/about/", "/assets/images/about/");
    if ($uploadRes['success']) {
      $imagePath = $uploadRes['path'];
    } else {
      $uploadOk = false;
      $message = "Upload rejected: " . $uploadRes['error'];
    }
  }

  if($uploadOk && isset($_POST['add'])){
    $stmt = $pdo->prepare("INSERT INTO about (title, content, image) VALUES (?,?,?)");
    $stmt->execute([$_POST['title'], $_POST['content'], $imagePath]);
    $message = "New About section added!";
  }
  if($uploadOk && isset($_POST['update'])){
    $stmt = $pdo->prepare("UPDATE about SET title=?, content=?, image=? WHERE id=?");
    $stmt->execute([$_POST['title'], $_POST['content'], $imagePath, $_POST['id']]);
    $message = "About section updated!";
  }
  if(isset($_POST['delete_id']) && ctype_digit((string)$_POST['delete_id'])){
    $pdo->prepare("DELETE FROM about WHERE id=?")->execute([(int)$_POST['delete_id']]);
    $message = "About section deleted!";
  }
} elseif (isset($_GET['delete'])) {
  http_response_code(405);
  die('Destructive actions are prohibited via GET. Please submit via POST with CSRF.');
}
?>
<?php include __DIR__ . '/header.php'; ?>

<div class="main">
  <h2>Manage About Section</h2>
  <?php if(!empty($message)): ?><p style="color:green;"><?= h($message) ?></p><?php endif; ?>

  <h3>Add New</h3>
  <form method="post" enctype="multipart/form-data">
      <?= csrf_field() ?>
    <input type="text" name="title" placeholder="Title" required>
    <textarea name="content" rows="4" placeholder="Content" required></textarea>
    <input type="file" name="image">
    <button type="submit" name="add">Add</button>
  </form>

  <h3>Existing Sections</h3>
  <table>
    <tr><th>Title</th><th>Content</th><th>Image</th><th>Actions</th></tr>
    <?php foreach($abouts as $a): ?>
    <tr>
      <td><?= h($a['title']) ?></td>
      <td><?= h(substr((string)$a['content'], 0, 50)) ?>...</td>
      <td>
        <?php if(!empty($a['image'])): ?>
          <img src="<?= h($a['image']) ?>" style="width:50px;">
        <?php endif; ?>
      </td>
      <td>
        <form method="post" enctype="multipart/form-data" style="display:inline;">
      <?= csrf_field() ?>
          <input type="hidden" name="id" value="<?= (int)$a['id'] ?>">
          <input type="hidden" name="old_image" value="<?= h($a['image']) ?>">
          <input type="text" name="title" value="<?= h($a['title']) ?>">
          <textarea name="content"><?= h($a['content']) ?></textarea>
          <input type="file" name="image">
          <button type="submit" name="update">Update</button>
        </form>
        <form method="post" action="manage_about.php" style="display:inline;margin-left:8px;" onsubmit="return confirm('Delete this section?');">
          <?= csrf_field() ?>
          <input type="hidden" name="delete_id" value="<?= (int)$a['id'] ?>">
          <button type="submit" style="background:none;border:none;color:#ef4444;cursor:pointer;padding:0;font-size:0.9rem;text-decoration:underline;">Delete</button>
        </form>
      </td>
    </tr>
    <?php endforeach; ?>
  </table>
</div>
<?php include __DIR__ . '/footer.php'; ?>
