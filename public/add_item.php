<?php
require_once __DIR__ . '/../inc/db.php';
require_once __DIR__ . '/../inc/auth.php';
require_login();
$err = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $title = $_POST['title'] ?? '';
    $desc = $_POST['description'] ?? '';
    $category = $_POST['category'] ?? '';
    $location = $_POST['location_found'] ?? '';
    $date_found = $_POST['date_found'] ?? null;
    $photo = '';
    if (!empty($_POST['photo_url'])) $photo = $_POST['photo_url'];
    $pdo->prepare('INSERT INTO items (title, description, category, location_found, date_found, photo) VALUES (?, ?, ?, ?, ?, ?)')
        ->execute([$title, $desc, $category, $location, $date_found, $photo]);
    header('Location: admin.php');
    exit;
}
?>
<!doctype html><html><head><meta charset="utf-8"><title>Add Item</title><link rel="stylesheet" href="../styles/style.css"></head><body>
  <h2>Add Found Item</h2>
  <form method="post">
    <label>Title<br><input name="title" required></label><br>
    <label>Category<br><input name="category"></label><br>
    <label>Description<br><textarea name="description"></textarea></label><br>
    <label>Location Found<br><input name="location_found"></label><br>
    <label>Date Found<br><input type="date" name="date_found"></label><br>
    <label>Photo URL (optional)<br><input name="photo_url"></label><br>
    <button type="submit">Save</button>
  </form>
</body></html>
