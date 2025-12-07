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

// 1. Get Item ID from URL
$id = (int)($_GET['id'] ?? 0);
if ($id === 0) {
    header('Location: admin.php');
    exit;
}

// 2. Fetch Item Data
$stmt = $pdo->prepare('SELECT * FROM items WHERE id = ?');
$stmt->execute([$id]);
$item = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$item) {
    header('Location: admin.php');
    exit;
}

// Assign fetched values for form pre-population
$status   = $item['status'];
$title    = $item['title'];
$category = $item['category'];
$desc     = $item['description'];
$location = $item['location_lost'] ?: $item['location_found'];
$date     = $item['date_lost'] ?: $item['date_found'];
$photo    = $item['photo'];

// --- Handle Form Submission (POST) ---
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $new_status   = $_POST['status'] ?? $status;
    $new_title    = trim($_POST['title'] ?? '');
    $new_category = $_POST['category'] ?? '';
    $new_desc     = trim($_POST['description'] ?? '');
    $new_location = trim($_POST['location'] ?? '');
    $new_date     = trim($_POST['date'] ?? '');
    $delete_photo = isset($_POST['delete_photo']);

    // Validation
    if (empty($new_title) || empty($new_desc) || empty($new_category) || empty($new_location) || empty($new_date)) {
        $err = 'All fields must be filled out.';
    } elseif (!in_array($new_status, $statuses)) {
        $err = 'Invalid status selected.';
    } else {
        $photo_path = $photo;

        // Handle Photo Deletion
        if ($delete_photo && $photo !== 'N/A' && file_exists(__DIR__ . '/../' . $photo)) {
            unlink(__DIR__ . '/../' . $photo);
            $photo_path = 'N/A';
        }

        // Handle New File Upload
        if (isset($_FILES['photo']) && $_FILES['photo']['error'] === UPLOAD_ERR_OK) {
            $f = $_FILES['photo'];
            $file_ext = strtolower(pathinfo($f['name'], PATHINFO_EXTENSION));
            $allowed_ext = ['jpg', 'jpeg', 'png', 'gif'];

            if (in_array($file_ext, $allowed_ext)) {
                $unique_name = 'uploads/' . time() . '_' . basename($f['name']);
                $target_file = $upload_dir . basename($unique_name);

                if (move_uploaded_file($f['tmp_name'], $target_file)) {
                    if ($photo !== 'N/A' && file_exists(__DIR__ . '/../' . $photo)) {
                        unlink(__DIR__ . '/../' . $photo);
                    }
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
        if ($new_status === 'Lost') {
            $loc_lost  = $new_location;
            $date_lost = $new_date;
        } else {
            $loc_found  = $new_location;
            $date_found = $new_date;
        }

        // Keep existing claimer details if status is 'Claimed'
        $claimer_details_data = $new_status === 'Claimed' ? ($item['claimer_details'] ?? NULL) : NULL;
        $claimed_by_data      = $new_status === 'Claimed' ? ($item['claimed_by'] ?? NULL) : NULL;

        // Update database
        if (!$err) {
            $sql = "UPDATE items SET 
                        status = ?, title = ?, category = ?, description = ?, photo = ?, 
                        location_lost = ?, date_lost = ?, location_found = ?, date_found = ?,
                        claimer_details = ?, claimed_by = ?
                    WHERE id = ?";
            $stmt = $pdo->prepare($sql);
            $stmt->execute([
                $new_status, $new_title, $new_category, $new_desc, $photo_path,
                $loc_lost, $date_lost, $loc_found, $date_found,
                $claimer_details_data, $claimed_by_data,
                $id
            ]);

            $success = 'Item updated successfully.';

            // Re-fetch item data for updated form display
            $stmt = $pdo->prepare('SELECT * FROM items WHERE id = ?');
            $stmt->execute([$id]);
            $item = $stmt->fetch(PDO::FETCH_ASSOC);

            $status   = $item['status'];
            $title    = $item['title'];
            $category = $item['category'];
            $desc     = $item['description'];
            $location = $item['location_lost'] ?: $item['location_found'];
            $date     = $item['date_lost'] ?: $item['date_found'];
            $photo    = $item['photo'];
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
    <title>Admin - Edit Item <?= htmlspecialchars($id) ?></title>
    <link rel="stylesheet" href="../styles/style.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css" 
          integrity="sha512-DTOQO9RWCH3ppGqcWaEA1BIZOC6xxalwEsw9c2QQeAIftl+Vegovlnee1c9QX4TctnWMn13TZye+giMm8e2LwA==" 
          crossorigin="anonymous" referrerpolicy="no-referrer" />
</head>

<body class="<?= htmlspecialchars($theme_class) ?>">
<header class="navbar">
    <div class="header-main-row">
        <h1 class="logo">Admin Edit Item</h1>
        <div class="header-utility">
            <a href="admin.php" class="btn-secondary">Back to Admin Panel</a>
            <button id="theme-toggle" class="btn-toggle icon-button" type="button" aria-label="Toggle Dark Mode">
                <i class="fas fa-sun theme-icon"></i>
            </button>
        </div>
    </div>
</header>

<main class="container">
    <h2>Editing Item ID: <?= htmlspecialchars($id) ?></h2>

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
        <?php if ($photo && $photo !== 'N/A'): ?>
            <p>Current Photo: <img src="../<?= htmlspecialchars($photo) ?>" alt="Current Item Photo" width="150" class="uploaded-photo"></p>
            <label><input type="checkbox" name="delete_photo"> Delete Current Photo</label>
        <?php endif; ?>
        <label>Upload New Photo (optional)
            <input type="file" name="photo" accept="image/*">
        </label>

        <button type="submit" class="btn-primary">Update Item</button>
    </form>
</main>

<script src="../js/theme-toggle.js" defer></script>
<script src="../js/form-labels.js" defer></script>
</body>
</html>
