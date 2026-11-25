<?php $pageTitle='Client Reviews'; require __DIR__.'/../config.php'; include __DIR__.'/../includes/header.php';
try {
  $rows=$pdo->query("SELECT * FROM reviews ORDER BY created_at DESC")->fetchAll();
} catch (Throwable $e) { $rows = []; }
?>
<h2>Client Reviews</h2>
<div class="grid">
<?php if(!empty($rows)): foreach($rows as $r): ?>
  <div class="card">
    <?php
      $uName = trim((string)($r['user_name'] ?? 'User'));
      $firstSlug = preg_replace('/[^a-z0-9_-]/', '', strtolower(explode(" ", $uName)[0]));
      $avatarRel = "assets/images/avatars/" . ($firstSlug !== '' ? $firstSlug : 'default') . ".jpg";
      if (is_file(__DIR__ . '/../' . $avatarRel)) {
        $avatar = base_url($avatarRel);
      } else {
        $initial = strtoupper(substr($uName !== '' ? $uName : 'U', 0, 1));
        $svg = '<svg xmlns="http://www.w3.org/2000/svg" width="64" height="64" viewBox="0 0 64 64"><rect width="64" height="64" rx="32" fill="#6366f1"/><text x="50%" y="54%" dominant-baseline="middle" text-anchor="middle" fill="#ffffff" font-family="Arial,sans-serif" font-size="26" font-weight="700">' . htmlspecialchars($initial, ENT_QUOTES, 'UTF-8') . '</text></svg>';
        $avatar = 'data:image/svg+xml;base64,' . base64_encode($svg);
      }
    ?>
<img src="<?=h($avatar)?>" alt="<?=h($uName)?>" decoding="async" style="width:64px;height:64px;border-radius:50%;object-fit:cover;margin-bottom:8px" onerror="this.onerror=null;this.src='<?=h(base_url('assets/images/favicon.png'))?>';">
    <h3><?=h($r['user_name'])?></h3>
    <p><b>Rating:</b> <?=h($r['rating'])?>/5</p>
    <p><?=h($r['comment'])?></p>
    <p class="tiny"><?=h($r['created_at'])?></p>
  </div>
<?php endforeach; else: ?>
  <p>No customer reviews available yet.</p>
<?php endif; ?>
</div>
<?php include __DIR__.'/../includes/footer.php'; ?>