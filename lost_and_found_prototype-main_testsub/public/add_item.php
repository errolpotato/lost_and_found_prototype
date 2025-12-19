<?php
require_once __DIR__ . '/../inc/db.php';
require_once __DIR__ . '/../inc/auth.php';

$err = '';
$success = false;
$upload_dir = __DIR__ . '/../uploads/';

// --- Categories ---
$categories = ['Clothing','Electronics','Documents','Accessories','Others'];

// Status options (kept for internal validation only)
$statuses = ['Lost','Found'];

// Initialize status ONLY based on query parameter (from URL), defaulting to "Found"
$initial_status = $_GET['status'] ?? 'Found';
if (!in_array($initial_status, $statuses)) {
    $initial_status = 'Found';
}

$title = $desc = $category = $location = $date = ''; // Clear variables for fresh form load
// Initialize new 'Found by' variable
$found_by_name = '';

// Handle form submission
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // STATUS IS NOW READ FROM A HIDDEN FIELD
    $status = $_POST['status_hidden'] ?? 'Found'; 
    $title = trim($_POST['title'] ?? '');
    $desc = trim($_POST['description'] ?? '');
    $category = $_POST['category'] ?? '';
    $location = trim($_POST['location'] ?? '');
    $date = trim($_POST['date'] ?? '');
    $photo = 'N/A';

    // Collect the new 'Found by' field
    $found_by_name = trim($_POST['found_by'] ?? '');

    // Handle file upload (Your existing logic)
    if (isset($_FILES['photo']) && $_FILES['photo']['error'] === UPLOAD_ERR_OK) {
        $f = $_FILES['photo'];
        $file_ext = strtolower(pathinfo($f['name'], PATHINFO_EXTENSION));
        $allowed_ext = ['jpg', 'jpeg', 'png', 'gif'];
        
        if (in_array($file_ext, $allowed_ext)) {
            $unique_name = 'uploads/' . time() . '_' . basename($f['name']);
            $target_file = $upload_dir . basename($unique_name);

            if (move_uploaded_file($f['tmp_name'], $target_file)) {
                $photo = $unique_name;
            } else {
                $err = 'Failed to move uploaded file.';
            }
        } else {
            $err = 'Only JPG, JPEG, PNG, and GIF files are allowed.';
        }
    }
    
    // Validate required fields again (Applies to both Lost and Found)
    if (empty($title) || empty($desc) || empty($category) || empty($location) || empty($date)) {
        $err = 'All required fields must be filled out.';
    }

    // Insert into database
    if (!$err) {
        $loc_lost = $date_lost = $loc_found = $date_found = NULL;
        // Initialize DB field for found_by_name
        $db_found_by_name = NULL;
        
        // Populate fields based on status
        if ($status === 'Lost') {
            $loc_lost = $location;
            $date_lost = $date;
        } else { // Status is 'Found'
            $loc_found = $location;
            $date_found = $date;
            // Assign found_by_name (optional)
            $db_found_by_name = $found_by_name ?: NULL;
        }
        
        // MODIFIED: SQL statement to include only the necessary columns (removed reporter_name, phone_number, facebook_link, added found_by_name)
        $sql = "INSERT INTO items (status, title, category, description, photo, location_lost, date_lost, location_found, date_found, found_by_name) 
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)";
        // MODIFIED: execute array to include only the necessary parameters
        $stmt = $pdo->prepare($sql);
        $stmt->execute([
            $status, 
            $title, 
            $category, 
            $desc, 
            $photo, 
            $loc_lost, 
            $date_lost, 
            $loc_found, 
            $date_found, 
            $db_found_by_name // The only contact-like field remaining
        ]);
        
        $success = true;
        // Clear form variables after successful submission
        $title = $desc = $category = $location = $date = '';
        // Clear 'Found by' variable
        $found_by_name = '';
    }
}

// Set theme class from cookie or default to light-mode
$theme_class = $_COOKIE['theme_mode'] ?? 'light-mode';
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>Report <?= htmlspecialchars($initial_status) ?> Item</title>

    <link rel="stylesheet" href="../styles/style.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css" integrity="sha512-DTOQO9RWCH3ppGqcWaEA1BIZOC6xxalwEsw9c2QQeAIftl+Vegovlnee1c9QX4TctnWMn13TZye+giMm8e2LwA==" crossorigin="anonymous" referrerpolicy="no-referrer" />
</head>

<body class="<?= htmlspecialchars($theme_class) ?>">
<header class="navbar">
    <div class="header-main-row">
        <h1 class="logo">Lost & Found Central</h1>
        <div class="header-utility">
            <a href="index.php" class="btn-secondary">Back to Listings</a>
            <button id="theme-toggle" class="btn-toggle icon-button" type="button" aria-label="Toggle Dark Mode">
                <i class="fas fa-sun theme-icon"></i>
            </button>
        </div>
    </div>
</header>

<main class="container">
    <h2>Report a <?= htmlspecialchars($initial_status) ?> Item</h2>

    <?php if ($success): ?>
        <p class="success-message">Thank you! Your <?= strtolower(htmlspecialchars($initial_status)) ?> item has been submitted.</p>
    <?php endif; ?>
    <?php if ($err): ?>
        <p class="error-message">Error: <?= htmlspecialchars($err) ?></p>
    <?php endif; ?>

    <form method="post" enctype="multipart/form-data" class="report-form">
        
        <input type="hidden" name="status_hidden" value="<?= htmlspecialchars($initial_status) ?>">

        <?php if ($initial_status === 'Found'): ?>
            <h3>Item Information (Found)</h3>
            <label>Name of Finder (Optional)</label>
            <input name="found_by" value="<?= htmlspecialchars($found_by_name ?? '') ?>">
        <?php endif; ?>

        <label>Item Name (e.g., Black iPhone 13, Red Wallet)</label>
        <input name="title" value="<?= htmlspecialchars($title ?? '') ?>" required>
        

        <label>Category</label>
        <select name="category" required>
            <option value="">--Select Category--</option>
            <?php foreach ($categories as $cat): ?>
                <option value="<?= htmlspecialchars($cat) ?>" <?= ($category ?? '') === $cat ? 'selected' : '' ?>><?= htmlspecialchars($cat) ?></option>
            <?php endforeach; ?>
        </select>
        

        <label>Detailed Description (Color, unique marks, contents)</label>
        <textarea name="description" rows="5" required><?= htmlspecialchars($desc ?? '') ?></textarea>
        

        <label id="location_label">Location</label>
        <input name="location" value="<?= htmlspecialchars($location ?? '') ?>" required>
        

        <label id="date_label">Date</label>
        <input type="date" name="date" value="<?= htmlspecialchars($date ?? '') ?>" required>
        

        <label>Upload Photo (Optional)</label>
        <input type="file" name="photo">
        

        <button type="submit" class="btn-primary">Submit Report</button>
    </form>
</main>

<script src="../js/theme-toggle.js" defer></script>
<script src="../js/form-labels.js" defer></script>
</body>
</html>