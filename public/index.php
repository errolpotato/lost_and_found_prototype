<?php
require_once __DIR__ . '/../inc/db.php';
require_once __DIR__ . '/../inc/auth.php';
$stmt = $pdo->prepare('SELECT * FROM items WHERE status = "Found" ORDER BY created_at DESC');
$stmt->execute();
$items = $stmt->fetchAll();
?>
<!doctype html>
<html>
<head>
  <meta charset="utf-8">
  <title>Lost & Found - Found Items</title>
  <link rel="stylesheet" href="../styles/style.css">
</head>
<body>
  <header><h1>Lost & Found - Found Items</h1></header>
  <nav>
    <?php if (is_logged_in()): ?>
      <a href="admin.php">Dashboard</a> | <a href="logout.php">Logout</a>
    <?php else: ?>
      <a href="login.php">Admin Login</a>
    <?php endif; ?>
    | <a href="claim.php">Claim Item</a>
  </nav>
  <main>
    <?php if (count($items) === 0): ?>
      <p>No found items recorded.</p>
    <?php else: ?>
      <ul class="items">
        <?php foreach ($items as $it): ?>
          <li>
            <strong><?=htmlspecialchars($it['title'])?></strong> - <?=htmlspecialchars($it['category'])?><br>
            <?=nl2br(htmlspecialchars($it['description']))?><br>
            Location: <?=htmlspecialchars($it['location_found'])?> | Date: <?=htmlspecialchars($it['date_found'])?><br>
            <?php if ($it['photo']): ?>
              <img src="<?=htmlspecialchars($it['photo'])?>" alt="photo" class="thumb">
            <?php endif; ?>
            <p>Status: <?=htmlspecialchars($it['status'])?></p>
          </li>
        <?php endforeach; ?>
      </ul>
    <?php endif; ?>
  </main>
</body>
</html>
