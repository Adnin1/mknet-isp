<?php
declare(strict_types=1);

require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../includes/lib/AdminAuth.php';
$currentAdmin = AdminAuth::requireAdmin($pdo);

$chats = [];
$loadError = '';
try {
    $chats = $pdo->query("SELECT * FROM chatbot_messages ORDER BY created_at DESC LIMIT 100")->fetchAll(PDO::FETCH_ASSOC);
} catch (Throwable $e) {
    $loadError = 'Conversation log table is not initialized yet.';
}

include __DIR__ . '/header.php';
?>

<div class="main-content" style="padding: 24px;">
  <div style="display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:12px; margin-bottom:20px;">
    <h2 style="margin:0;">AI Assistant Conversation Logs</h2>
    <div style="display:flex; gap:10px; flex-wrap:wrap;">
      <a href="export_chatbot.php" class="btn" style="background:rgba(99,102,241,0.2); border:1px solid rgba(99,102,241,0.4); color:#a5b4fc; padding:8px 14px; border-radius:8px; text-decoration:none; font-weight:700;">⬇ Export CSV</a>
      <a href="export_chatbot_excel.php" class="btn" style="background:rgba(16,185,129,0.2); border:1px solid rgba(16,185,129,0.4); color:#34d399; padding:8px 14px; border-radius:8px; text-decoration:none; font-weight:700;">⬇ Export Excel</a>
    </div>
  </div>

  <?php if ($loadError !== ''): ?>
    <div class="card" style="padding:16px; color:#fbbf24; margin-bottom:16px;"><?= h($loadError) ?></div>
  <?php endif; ?>

  <div class="card" style="padding:20px;">
    <?php if (empty($chats)): ?>
      <p style="color:#94a3b8; margin:0;">No assistant conversations logged yet.</p>
    <?php else: ?>
      <div class="table-responsive">
        <table style="width:100%; border-collapse:collapse;">
          <thead>
            <tr><th>User Message</th><th>Assistant Reply</th><th>Time</th></tr>
          </thead>
          <tbody>
            <?php foreach ($chats as $chat): ?>
              <tr>
                <td><?= h($chat['user_message'] ?? '') ?></td>
                <td><?= h($chat['bot_reply'] ?? '') ?></td>
                <td><?= h($chat['created_at'] ?? '') ?></td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    <?php endif; ?>
  </div>
</div>

<?php include __DIR__ . '/footer.php'; ?>
