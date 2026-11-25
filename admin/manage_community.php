<?php
require_once __DIR__ . '/../config.php';
if (session_status() === PHP_SESSION_NONE) session_start();
if(!isset($_SESSION['admin_id'])){
  header("Location: login.php");
  exit;
}

// Handle destructive actions via POST
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
  if (!csrf_verify()) {
    http_response_code(403);
    die('Invalid or expired CSRF token.');
  }
  // Delete post
  if (isset($_POST['delete_post_id']) && ctype_digit((string)$_POST['delete_post_id'])) {
    $pdo->prepare("DELETE FROM community_posts WHERE id=?")->execute([(int)$_POST['delete_post_id']]);
  }
  // Delete comment
  if (isset($_POST['delete_comment_id']) && ctype_digit((string)$_POST['delete_comment_id'])) {
    $pdo->prepare("DELETE FROM community_comments WHERE id=?")->execute([(int)$_POST['delete_comment_id']]);
  }
} elseif (isset($_GET['delete_post']) || isset($_GET['delete_comment'])) {
  http_response_code(405);
  die('Destructive actions are prohibited via GET. Please submit via POST with CSRF.');
}

$posts = $pdo->query("SELECT * FROM community_posts ORDER BY created_at DESC")->fetchAll();
?>
<?php include __DIR__ . '/header.php'; ?>

<div class="main">
  <h2>Manage Community Posts</h2>
  <?php foreach($posts as $p): ?>
    <div class="card">
      <h3><?= htmlspecialchars($p['title']) ?></h3>
      <p><strong><?= htmlspecialchars($p['user_name']) ?> (<?= htmlspecialchars($p['badge'] ?? 'Member') ?>)</strong> — <?= htmlspecialchars($p['created_at']) ?></p>
      <p><?= nl2br(htmlspecialchars($p['content'])) ?></p>
      <form method="post" action="manage_community.php" style="display:inline;" onsubmit="return confirm('Delete this post?');">
        <?= csrf_field() ?>
        <input type="hidden" name="delete_post_id" value="<?= (int)$p['id'] ?>">
        <button type="submit" style="background:none;border:none;color:#ef4444;cursor:pointer;padding:0;font-size:0.9rem;text-decoration:underline;">Delete Post</button>
      </form>

      <!-- Comments -->
      <?php
      $stmt = $pdo->prepare("SELECT * FROM community_comments WHERE post_id=? ORDER BY created_at ASC");
      $stmt->execute([$p['id']]);
      $comments = $stmt->fetchAll();
      ?>
      <h4>Comments:</h4>
      <?php foreach($comments as $c): ?>
        <p><strong><?= htmlspecialchars($c['user_name']) ?>:</strong> <?= nl2br(htmlspecialchars($c['comment'])) ?> (<?= htmlspecialchars($c['created_at']) ?>)
        <form method="post" action="manage_community.php" style="display:inline;margin-left:8px;" onsubmit="return confirm('Delete this comment?');">
          <?= csrf_field() ?>
          <input type="hidden" name="delete_comment_id" value="<?= (int)$c['id'] ?>">
          <button type="submit" style="background:none;border:none;color:#ef4444;cursor:pointer;padding:0;font-size:0.85rem;text-decoration:underline;">Delete</button>
        </form></p>
      <?php endforeach; ?>
    </div>
    <hr>
  <?php endforeach; ?>
</div>
<?php include __DIR__ . '/footer.php'; ?>
