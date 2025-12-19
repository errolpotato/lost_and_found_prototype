<?php
require_once __DIR__ . '/../inc/db.php';
require_once __DIR__ . '/../inc/auth.php';
require_login();

$err = '';
$success = '';
$upload_dir = __DIR__ . '/../uploads/';

// --- Admin ID and Username for Logging ---
$admin_id = $_SESSION['user']['id'];
$admin_username = $_SESSION['user']['username'];

// --- Categories and Statuses ---
$categories = ['Clothing', 'Electronics', 'Documents', 'Accessories', 'Others'];
$statuses = ['Lost', 'Found', 'Claimed'];

// Initialize status based on query parameter or default to "Found"
$status = $_GET['status'] ?? 'Found';
if (!in_array($status, $statuses)) {
    $status = 'Found';
}

$title = $desc = $category = $location = $date = $reporter_name = $phone_number = $facebook_link = ''; 
$photo = 'N/A';

/**
 * Helper function to update the admin_action_log.
 * Used for logging admin actions (Creation, Edit, Claim Approve/Reject).
 */
function update_action_log(PDO $pdo, $itemId, $actionType, $adminUsername) {
    $log_timestamp = date('Y-m-d H:i:s');
    $log_message = "[$log_timestamp] $actionType by Admin: $adminUsername\n";
    
    // Fetch current log and prepend new message
    $stmt_fetch = $pdo->prepare('SELECT admin_action_log FROM items WHERE id = ?');
    $stmt_fetch->execute([$itemId]);
    $current_log = $stmt_fetch->fetchColumn() ?? '';
    
    $new_log = $log_message . $current_log;
    
    $stmt_update = $pdo->prepare('UPDATE items SET admin_action_log = ? WHERE id = ?');
    $stmt_update->execute([$new_log, $itemId]);
}


// --- Handle Form Submission (POST) ---
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // Collect and sanitize POST data
    $status = $_POST['status'] ?? $status;
    $title = trim($_POST['title'] ?? '');
    $category = $_POST['category'] ?? '';
    $desc = trim($_POST['description'] ?? '');
    $location = trim($_POST['location'] ?? '');
    $date = trim($_POST['date'] ?? '');

    // NEW FIELDS COLLECTION
    $reporter_name = trim($_POST['reporter_name'] ?? '');
    $phone_number = trim($_POST['phone_number'] ?? '');
    $facebook_link = trim($_POST['facebook_link'] ?? '');

    // Validation
    if (empty($title) || empty($desc) || empty($category) || empty($date)) {
        $err = 'The Item Name, Description, Category, and Date fields must be filled out.';
    } elseif (!in_array($category, $categories)) {
        $err = 'Invalid category selected.';
    } elseif (!in_array($status, $statuses)) {
        $err = 'Invalid status selected.';
    }

    // Handle file upload
    if (isset($_FILES['photo']) && $_FILES['photo']['error'] === UPLOAD_ERR_OK) {
        $file_tmp = $_FILES['photo']['tmp_name'];
        $file_name = uniqid('photo_') . '_' . basename($_FILES['photo']['name']);
        $destination = $upload_dir . $file_name;

        if (!is_dir($upload_dir)) {
            mkdir($upload_dir, 0777, true);
        }

        if (move_uploaded_file($file_tmp, $destination)) {
            $photo = 'uploads/' . $file_name;
        } else {
            $err .= ' Failed to move uploaded file.';
        }
    } elseif (isset($_FILES['photo']) && $_FILES['photo']['error'] !== UPLOAD_ERR_NO_FILE) {
          $err .= ' File upload error.';
    }
    
    if ($err === '') {
        // Determine which location/date field to use
        $loc_field = ($status === 'Lost' ? 'lost' : 'found');
        $date_field = ($status === 'Lost' ? 'lost' : 'found');

        // Set claimed_by only if status is 'Claimed'
        $claimed_by = ($status === 'Claimed' ? $admin_id : NULL); 

        // Prepare SQL - UPDATED to include reporter_name, phone_number, facebook_link
        $sql = "INSERT INTO items (title, category, description, location_{$loc_field}, date_{$date_field}, photo, status, claimed_by, created_at, reporter_name, phone_number, facebook_link)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, NOW(), ?, ?, ?)";
        
        $stmt = $pdo->prepare($sql);

        if ($stmt->execute([
            $title, 
            $category, 
            $desc, 
            $location, 
            $date, 
            $photo, 
            $status, 
            $claimed_by,
            $reporter_name, // NEW
            $phone_number,  // NEW
            $facebook_link  // NEW
        ])) {
            $success = 'Item added successfully!';
            
            // LOGGING STEP: Use the helper function
            $new_item_id = $pdo->lastInsertId();
            update_action_log($pdo, $new_item_id, 'Item Created (Status: ' . $status . ')', $admin_username);

            // Clear form variables on success
            $title = $desc = $category = $location = $date = $photo = '';
            $photo = 'N/A'; // Reset photo placeholder
            $reporter_name = $phone_number = $facebook_link = ''; // CLEAR NEW FIELDS
        } else {
            $err = 'A database error occurred during insertion.';
        }
    }
}

// Update labels based on current status
$location_label = $status === 'Lost' ? 'Location Lost' : 'Location Found';
$date_label = $status === 'Lost' ? 'Date Lost' : 'Date Found';

// Set theme class from cookie or default to light-mode
$theme_class = $_COOKIE['theme_mode'] ?? 'light-mode';
?>
<!doctype html>
<html>
<head>
    <meta charset="utf-8">
    <title>Add Item | Admin</title>
    <link rel="stylesheet" href="../styles/style.css"> 
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css ">
    <script src="../js/theme-toggle.js" defer></script> 
    <style>
        .report-form { max-width: 600px; margin: 20px auto; }
        .report-form label { font-weight: bold; margin-top: 10px; display: block; }
        .report-form input[type="text"], .report-form select, .report-form textarea, .report-form input[type="date"] {
            width: 100%; padding: 10px; margin-top: 5px; border: 1px solid #ccc; border-radius: 4px; box-sizing: border-box;
        }
    </style>
</head>
<body class="<?= htmlspecialchars($theme_class) ?>">
    <header class="navbar">
        <div class="header-main-row">
            <h1 class="logo">Lost & Found Central</h1>
            <div class="header-utility">
                <a href="admin.php" class="btn-secondary">Back to Dashboard</a>
                <a href="logout.php" class="btn-secondary">Logout</a>
                <button id="theme-toggle" class="btn-toggle icon-button" aria-label="Toggle Dark Mode">
                    <i class="fas fa-sun theme-icon"></i>
                </button>
            </div>
        </div>
    </header>

<main class="container">
    <h2 style="text-align: center;">Add New Item</h2>
    
    <?php if ($success): ?>
        <div class="success-message">
            <?= htmlspecialchars($success) ?>
            <p><a href="admin.php">Go back to the dashboard.</a></p>
        </div>
    <?php endif; ?>
    
    <?php if ($err): ?>
        <p class="error-message"><?= htmlspecialchars($err) ?></p>
    <?php endif; ?>

    <?php if (!$success): ?>
    <form method="post" class="report-form" enctype="multipart/form-data">

        <label>Status</label>
        <select name="status" required onchange="updateLabels(this.value); updateContactFields(this.value);">
            <?php foreach ($statuses as $st): ?>
                <option value="<?= htmlspecialchars($st) ?>" <?= $status === $st ? 'selected' : '' ?>>
                    <?= htmlspecialchars($st) ?>
                </option>
            <?php endforeach; ?>
        </select>
        
        <div id="contact-fields" style="display: <?= $status === 'Lost' ? 'block' : 'none' ?>;">
            <hr>
            <h3>Reporter Contact Details (Required for Lost Items)</h3>
            <label>Reporter Name *</label>
            <input name="reporter_name" value="<?= htmlspecialchars($reporter_name ?? '') ?>">
            
            <label>Reporter Phone Number *</label>
            <input name="phone_number" type="tel" value="<?= htmlspecialchars($phone_number ?? '') ?>">

            <label>Reporter Facebook Link (Optional)</label>
            <input name="facebook_link" value="<?= htmlspecialchars($facebook_link ?? '') ?>">
            <hr>
        </div>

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
    <?php endif; ?>
</main>

<script>
    function updateLabels(newStatus) {
        const locationLabel = document.getElementById('location_label');
        const dateLabel = document.getElementById('date_label');
        
        if (locationLabel && dateLabel) {
            if (newStatus === 'Lost') {
                locationLabel.textContent = 'Location (Lost)';
                dateLabel.textContent = 'Date (Lost)';
            } else {
                locationLabel.textContent = 'Location (Found/Claimed)';
                dateLabel.textContent = 'Date (Found/Claimed)';
            }
        }
    }
    
    function updateContactFields(newStatus) {
        const contactDiv = document.getElementById('contact-fields');
        if (contactDiv) {
            contactDiv.style.display = (newStatus === 'Lost' ? 'block' : 'none');
        }
    }

    // Call on load to ensure labels are correct if page loaded with a status filter
    document.addEventListener('DOMContentLoaded', function() {
        const statusSelect = document.querySelector('select[name="status"]');
        if (statusSelect) {
            updateLabels(statusSelect.value);
            updateContactFields(statusSelect.value);
        }
    });
</script>
</body>
</html>