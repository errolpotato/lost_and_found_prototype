<?php
require_once __DIR__ . '/../inc/db.php';
require_once __DIR__ . '/../inc/auth.php';
require_login();

$err = '';
$success = '';
$upload_dir = __DIR__ . '/../uploads/';

// --- Categories and Statuses ---
$categories = ['Clothing', 'Electronics', 'Documents', 'Accessories', 'Others'];
$statuses = ['Lost', 'Found', 'Claimed'];

// Initialize status based on query parameter or default to "Found"
$status = $_GET['status'] ?? 'Found';
if (!in_array($status, $statuses)) {
    $status = 'Found';
}

$title = $desc = $category = $location = $date = '';
$photo = 'N/A';

// --- Handle Form Submission (POST) ---
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // Collect and sanitize POST data
    $status = $_POST['status'] ?? $status;
    $title = trim($_POST['title'] ?? '');
    $category = $_POST['category'] ?? '';
    $desc = trim($_POST['description'] ?? '');
    $location = trim($_POST['location'] ?? '');
    $date = trim($_POST['date'] ?? '');

    // Validation
    if (empty($title) || empty($desc) || empty($category) || empty($location) || empty($date)) {
        $err = 'All fields must be filled out.';
    } elseif (!in_array($status, $statuses)) {
        $err = 'Invalid status selected.';
    } else {
        $photo_path = 'N/A';

        // Handle File Upload
        if (isset($_FILES['photo']) && $_FILES['photo']['error'] === UPLOAD_ERR_OK) {
            $f = $_FILES['photo'];
            $file_ext = strtolower(pathinfo($f['name'], PATHINFO_EXTENSION));
            $allowed_ext = ['jpg', 'jpeg', 'png', 'gif'];

            if (in_array($file_ext, $allowed_ext)) {
                $unique_name = 'uploads/' . time() . '_' . basename($f['name']);
                $target_file = $upload_dir . basename($unique_name);

                if (move_uploaded_file($f['tmp_name'], $target_file)) {
                    $photo_path = $unique_name;
                } else {
                    $err = 'Failed to move uploaded file.';
                }
            } else {
                $err = 'Only JPG, JPEG, PNG, and GIF files are allowed.';
            }
        }

        // Map location/date fields based on status
        $loc_lost = $date_lost = $loc_found = $date_found = NULL;
        if ($status === 'Lost') {
            $loc_lost = $location;
            $date_lost = $date;
        } else { // Found or Claimed
            $loc_found = $location;
            $date_found = $date;
        }

        // Insert into database
        if (!$err) {
            $sql = "INSERT INTO items 
                        (status, title, category, description, photo, location_lost, date_lost, location_found, date_found) 
                    VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)";
            $stmt = $pdo->prepare($sql);
            $stmt->execute([
                $status, $title, $category, $desc, $photo_path,
                $loc_lost, $date_lost, $loc_found, $date_found
            ]);

            $success = 'Item added successfully.';

            // Clear form variables after successful submission
            $title = $desc = $category = $location = $date = '';
        }
    }
}

// Set theme class from cookie or default to light-mode
$theme_class = $_COOKIE['theme_mode'] ?? 'light-mode';
?>

<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>Admin - Add Item</title>
    <link rel="stylesheet" href="../styles/style.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css" 
          integrity="sha512-DTOQO9RWCH3ppGqcWaEA1BIZOC6xxalwEsw9c2QQeAIftl+Vegovlnee1c9QX4TctnWMn13TZye+giMm8e2LwA==" 
          crossorigin="anonymous" referrerpolicy="no-referrer" />
</head>

<body class="<?= htmlspecialchars($theme_class) ?>">
<header class="navbar">
    <div class="header-main-row">
        <h1 class="logo">Admin Add Item</h1>
        <div class="header-utility">
            <a href="admin.php" class="btn-secondary">Back to Admin Panel</a>
            <button id="theme-toggle" class="btn-toggle icon-button" type="button" aria-label="Toggle Dark Mode">
                <i class="fas fa-sun theme-icon"></i>
            </button>
        </div>
    </div>
</header>

<main class="container">
    <h2>Add New Item</h2>

    <?php if ($success): ?>
        <p class="success-message"><?= htmlspecialchars($success) ?></p>
    <?php endif; ?>
    <?php if ($err): ?>
        <p class="error-message"><?= htmlspecialchars($err) ?></p>
    <?php endif; ?>

    <form method="post" enctype="multipart/form-data" class="report-form">
        <h3>Item Details</h3>

        <label>Status</label>
        <select name="status" id="status_select_admin">
            <?php foreach ($statuses as $st): ?>
                <option value="<?= htmlspecialchars($st) ?>" <?= $status === $st ? 'selected' : '' ?>>
                    <?= htmlspecialchars($st) ?>
                </option>
            <?php endforeach; ?>
        </select>

        <label>Item Name</label>
        <input name="title" value="<?= htmlspecialchars($title ?? '') ?>" required>

        <label>Category</label>
        <select name="category" required>
            <?php foreach ($categories as $cat): ?>
                <option value="<?= htmlspecialchars($cat) ?>" <?= $category === $cat ? 'selected' : '' ?>>
                    <?= htmlspecialchars($cat) ?>
                </option>
            <?php endforeach; ?>
        </select>

        <label>Detailed Description</label>
        <textarea name="description" rows="5" required><?= htmlspecialchars($desc ?? '') ?></textarea>

        <label id="location_label">Location (<?= $status === 'Lost' ? 'Lost' : 'Found/Claimed' ?>)</label>
        <input name="location" value="<?= htmlspecialchars($location ?? '') ?>">

        <label id="date_label">Date (<?= $status === 'Lost' ? 'Lost' : 'Found/Claimed' ?>)</label>
        <input type="date" name="date" value="<?= htmlspecialchars($date ?? '') ?>" required>

        <h3>Photo</h3>
        <label>Upload Photo (optional)
            <input type="file" name="photo" accept="image/*">
        </label>

        <button type="submit" class="btn-primary">Add Item</button>
    </form>
</main>

<script src="../js/theme-toggle.js" defer></script>
<script src="../js/form-labels.js" defer></script>
</body>
</html>
