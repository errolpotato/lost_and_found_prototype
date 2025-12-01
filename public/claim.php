<?php
require_once __DIR__ . '/../inc/db.php';
require_once __DIR__ . '/../inc/auth.php';
$success = '';
$err = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $item_id = (int)($_POST['item_id'] ?? 0);
    $claimer = $_POST['claimer_name'] ?? '';
    if ($item_id && $claimer) {
        $pdo->prepare('UPDATE items SET status = "Claimed", claimed_by = ? WHERE id = ?')->execute([$claimer, $item_id]);
        $success = 'Claim submitted. Please coordinate with Campus Security.';
    } else {
        $err = 'Please provide item and your name.';
    }
}
$found_items = $pdo->query('SELECT * FROM items WHERE status = "Found" ORDER BY created_at DESC')->fetchAll();
?>
<!doctype html><html><head><meta charset="utf-8"><title>Claim Item</title><link rel="stylesheet" href="../styles/style.css"></head><body>
  <h2>Claim Found Item</h2>
  <?php if ($success): ?><p class="success"><?=htmlspecialchars($success)?></p><?php endif; ?>
  <?php if ($err): ?><p class="error"><?=htmlspecialchars($err)?></p><?php endif; ?>
  <form method="post">
    <label>Your Name<br><input name="claimer_name" required></label><br>
    <label>Select Item<br>
      <select name="item_id">
        <?php foreach ($found_items as $it): ?>
          <option value="<?= $it['id'] ?>"><?= htmlspecialchars($it['title']) ?> (<?= htmlspecialchars($it['category']) ?>)</option>
        <?php endforeach; ?>
      </select>
    </label><br>
    <button type="submit">Submit Claim</button>
  </form>
</body></html>
