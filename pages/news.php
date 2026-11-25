<?php
declare(strict_types=1);
require_once __DIR__ . '/../config.php';
$pageTitle = 'News & Events';
include __DIR__ . '/../includes/header.php';

// 1. Strict Category Whitelist
$allowedCategories = ['Announcements', 'Offers', 'Community', 'General'];
$rawCategory = is_scalar($_GET['category'] ?? null) ? trim((string)$_GET['category']) : '';
$category = in_array($rawCategory, $allowedCategories, true) ? $rawCategory : '';

// 2. Strict Search Sanitization & Length Bound
$rawSearch = is_scalar($_GET['search'] ?? null) ? trim((string)$_GET['search']) : '';
$search = mb_substr($rawSearch, 0, 100);

// 3. Pagination Configuration
$page = max(1, filter_var($_GET['page'] ?? 1, FILTER_VALIDATE_INT) ?: 1);
$limit = 12;
$offset = ($page - 1) * $limit;

// 4. Query Construction with Prepared Statements
$where = ['1=1'];
$params = [];

if ($category !== '') {
    $where[] = 'category = ?';
    $params[] = $category;
}

if ($search !== '') {
    // Escape LIKE wildcards using portable '!' escape character (works on MySQL & SQLite)
    $escapedLike = str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $search);
    $where[] = "(title LIKE ? ESCAPE '!' OR content LIKE ? ESCAPE '!')";
    $params[] = "%{$escapedLike}%";
    $params[] = "%{$escapedLike}%";
}

$whereSql = implode(' AND ', $where);

try {
    // Total count for pagination
    $countStmt = $pdo->prepare("SELECT COUNT(*) FROM news_events WHERE {$whereSql}");
    $countStmt->execute($params);
    $totalRows = (int)$countStmt->fetchColumn();
    $totalPages = max(1, (int)ceil($totalRows / $limit));
    $page = min($page, $totalPages);
    $offset = ($page - 1) * $limit;

    // Data fetch with bound limits
    $dataSql = "SELECT * FROM news_events WHERE {$whereSql} ORDER BY event_date DESC, id DESC LIMIT ? OFFSET ?";
    $stmt = $pdo->prepare($dataSql);
    $bindIdx = 1;
    foreach ($params as $p) {
        $stmt->bindValue($bindIdx++, $p, PDO::PARAM_STR);
    }
    $stmt->bindValue($bindIdx++, $limit, PDO::PARAM_INT);
    $stmt->bindValue($bindIdx++, $offset, PDO::PARAM_INT);
    $stmt->execute();
    $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (Throwable $e) {
    if (function_exists('app_log')) {
        app_log('news_error', 'News query exception: ' . $e->getMessage());
    }
    $rows = [];
    $totalRows = 0;
    $totalPages = 1;
}
?>

<div class="container" style="max-width:1200px; margin:0 auto; padding:20px 15px;">
  <div style="display:flex; flex-wrap:wrap; justify-content:space-between; align-items:center; gap:16px; margin-bottom:24px;">
    <div>
      <h1 style="font-size:28px; margin:0 0 6px 0; color:#0f172a;">News & Announcements</h1>
      <p style="color:#64748b; margin:0;">Stay updated with latest maintenance, speed upgrades, and community events.</p>
    </div>

    <!-- Search Form -->
    <form method="get" action="news.php" style="display:flex; gap:8px; width:100%; max-width:380px;">
      <?php if ($category !== ''): ?>
        <input type="hidden" name="category" value="<?= htmlspecialchars($category, ENT_QUOTES, 'UTF-8') ?>">
      <?php endif; ?>
      <input type="text" name="search" placeholder="Search news..."
             value="<?= htmlspecialchars($search, ENT_QUOTES, 'UTF-8') ?>"
             maxlength="100"
             style="flex:1; padding:10px 14px; border:1px solid #cbd5e1; border-radius:8px; font-size:14px;">
      <button type="submit" style="padding:10px 18px; background:#0284c7; color:#fff; border:none; border-radius:8px; font-weight:600; cursor:pointer;">Search</button>
      <?php if ($search !== '' || $category !== ''): ?>
        <a href="news.php" style="padding:10px 14px; background:#f1f5f9; color:#475569; border-radius:8px; text-decoration:none; font-size:14px; display:inline-flex; align-items:center;">Clear</a>
      <?php endif; ?>
    </form>
  </div>

  <!-- Category Filter Pills -->
  <div style="display:flex; flex-wrap:wrap; gap:8px; margin-bottom:24px;">
    <a href="news.php<?= $search !== '' ? '?search=' . urlencode($search) : '' ?>"
       style="padding:8px 16px; border-radius:20px; text-decoration:none; font-size:14px; font-weight:500; <?= $category === '' ? 'background:#0284c7; color:#fff;' : 'background:#f1f5f9; color:#475569;' ?>">All News</a>
    <?php foreach ($allowedCategories as $cat): ?>
      <?php
        $queryArr = ['category' => $cat];
        if ($search !== '') $queryArr['search'] = $search;
        $catUrl = 'news.php?' . http_build_query($queryArr);
        $isActive = ($category === $cat);
      ?>
      <a href="<?= htmlspecialchars($catUrl, ENT_QUOTES, 'UTF-8') ?>"
         style="padding:8px 16px; border-radius:20px; text-decoration:none; font-size:14px; font-weight:500; <?= $isActive ? 'background:#0284c7; color:#fff;' : 'background:#f1f5f9; color:#475569;' ?>">
        <?= htmlspecialchars($cat, ENT_QUOTES, 'UTF-8') ?>
      </a>
    <?php endforeach; ?>
  </div>

  <!-- News Cards Grid -->
  <div style="display:grid; grid-template-columns:repeat(auto-fill, minmax(320px, 1fr)); gap:24px; margin-bottom:32px;">
    <?php if (!empty($rows)): ?>
      <?php foreach ($rows as $n): ?>
        <?php
          $rawImg = trim((string)($n['image'] ?? ''));
          $normalizedImg = str_replace('/mknet/', '/', $rawImg);
          $safeImgScheme = ($normalizedImg !== '' && !str_contains($normalizedImg, '..') && preg_match('#^(?:https?://|/|uploads/|assets/)#i', $normalizedImg));
          $img = $safeImgScheme ? htmlspecialchars($normalizedImg, ENT_QUOTES, 'UTF-8') : '/assets/images/hero-bg.jpg';
          $cardTitle = htmlspecialchars((string)($n['title'] ?? ''), ENT_QUOTES, 'UTF-8');
          $cardCategory = htmlspecialchars((string)($n['category'] ?? 'General'), ENT_QUOTES, 'UTF-8');
          $cardDate = htmlspecialchars((string)($n['event_date'] ?? date('Y-m-d')), ENT_QUOTES, 'UTF-8');
          $cardContent = nl2br(htmlspecialchars((string)($n['content'] ?? ''), ENT_QUOTES, 'UTF-8'));
        ?>
        <article class="card" style="background:#fff; border:1px solid #e2e8f0; border-radius:12px; overflow:hidden; display:flex; flex-direction:column; box-shadow:0 1px 3px rgba(0,0,0,0.05);">
          <div style="height:180px; overflow:hidden; background:#f8fafc;">
            <img src="<?= $img ?>" alt="<?= $cardTitle ?>" loading="lazy" style="width:100%; height:100%; object-fit:cover;" onerror="this.onerror=null;this.src='/assets/images/hero-bg.jpg';">
          </div>
          <div style="padding:20px; flex:1; display:flex; flex-direction:column;">
            <div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:10px;">
              <span style="background:#e0f2fe; color:#0369a1; font-size:12px; font-weight:600; padding:3px 10px; border-radius:12px;"><?= $cardCategory ?></span>
              <time datetime="<?= $cardDate ?>" style="font-size:12px; color:#94a3b8;"><?= $cardDate ?></time>
            </div>
            <h2 style="font-size:18px; margin:0 0 10px 0; color:#0f172a; line-height:1.4;"><?= $cardTitle ?></h2>
            <div style="color:#475569; font-size:14px; line-height:1.6; flex:1;"><?= $cardContent ?></div>
          </div>
        </article>
      <?php endforeach; ?>
    <?php else: ?>
      <div style="grid-column:1 / -1; padding:48px 24px; text-align:center; background:#f8fafc; border:1px dashed #cbd5e1; border-radius:12px;">
        <p style="font-size:16px; color:#64748b; margin:0 0 12px 0;">No news articles found matching your criteria.</p>
        <?php if ($search !== '' || $category !== ''): ?>
          <a href="news.php" style="color:#0284c7; font-weight:600; text-decoration:none;">View all news &rarr;</a>
        <?php endif; ?>
      </div>
    <?php endif; ?>
  </div>

  <!-- Pagination Controls -->
  <?php if ($totalPages > 1): ?>
    <div style="display:flex; justify-content:center; align-items:center; gap:8px; margin-top:24px;">
      <?php if ($page > 1): ?>
        <?php
          $prevQuery = array_filter(['page' => $page - 1, 'category' => $category, 'search' => $search]);
        ?>
        <a href="news.php?<?= htmlspecialchars(http_build_query($prevQuery), ENT_QUOTES, 'UTF-8') ?>"
           style="padding:8px 14px; background:#fff; border:1px solid #cbd5e1; border-radius:6px; color:#334155; text-decoration:none;">&larr; Prev</a>
      <?php endif; ?>

      <span style="font-size:14px; color:#64748b; padding:0 8px;">Page <?= $page ?> of <?= $totalPages ?></span>

      <?php if ($page < $totalPages): ?>
        <?php
          $nextQuery = array_filter(['page' => $page + 1, 'category' => $category, 'search' => $search]);
        ?>
        <a href="news.php?<?= htmlspecialchars(http_build_query($nextQuery), ENT_QUOTES, 'UTF-8') ?>"
           style="padding:8px 14px; background:#fff; border:1px solid #cbd5e1; border-radius:6px; color:#334155; text-decoration:none;">Next &rarr;</a>
      <?php endif; ?>
    </div>
  <?php endif; ?>
</div>

<?php include __DIR__ . '/../includes/footer.php'; ?>
