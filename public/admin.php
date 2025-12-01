<?php
require_once __DIR__ . '/../inc/db.php';
require_once __DIR__ . '/../inc/auth.php';
require_login();
$action = $_GET['action'] ?? '';
if ($action === 'delete' && isset($_GET['id'])) {
    $id = (int)$_GET['id'];
    $pdo->prepare('DELETE FROM items WHERE id = ?')->execute([$id]);
    header('Location: admin.php');
    exit;
}
$items = $pdo->query('SELECT * FROM items ORDER BY created_at DESC')->fetchAll();
?>
<!doctype html><html><head><meta charset="utf-8"><title>Admin Dashboard</title><link rel="stylesheet" href="../styles/style.css"></head>
<body>
  <h2>Admin Dashboard</h2>
  <p>Welcome, <?=htmlspecialchars($_SESSION['user']['username'])?> | <a href="logout.php">Logout</a></p>
  <p><a href="add_item.php">Add Found Item</a></p>
  <table class="items-table">
    <tr><th>ID</th><th>Title</th><th>Category</th><th>Status</th><th>Actions</th></tr>
    <?php foreach ($items as $it): ?>
      <tr>
        <td><?= $it['id'] ?></td>
        <td><?= htmlspecialchars($it['title']) ?></td>
        <td><?= htmlspecialchars($it['category']) ?></td>
        <td><?= $it['status'] ?></td>
        <td>
          <a href="admin.php?action=delete&id=<?= $it['id'] ?>" onclick="return confirm('Delete item?')">Delete</a>
        </td>
      </tr>
    <?php endforeach; ?>
  </table>
</body></html>
