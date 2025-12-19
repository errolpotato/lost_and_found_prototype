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

// Get admin username for logging
$admin_username = $_SESSION['user']['username'] ?? 'System';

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


// 2. Fetch Item Data (before form submission or after successful submission)
function fetch_item_data(PDO $pdo, $id) {
    $stmt = $pdo->prepare('SELECT * FROM items WHERE id = ?');
    $stmt->execute([$id]);
    return $stmt->fetch(PDO::FETCH_ASSOC);
}

$item = fetch_item_data($pdo, $id);

if (!$item) {
    header('Location: admin.php');
    exit;
}

// Assign fetched values for form pre-population
$status        = $item['status'];
$title         = $item['title'];
$category      = $item['category'];
$desc          = $item['description'];
$location      = $item['location_lost'] ?: $item['location_found'];
$date          = $item['date_lost'] ?: $item['date_found'];
$photo         = $item['photo'];
$reporter_name = $item['reporter_name'] ?? '';
$phone_number  = $item['phone_number'] ?? '';
$facebook_link = $item['facebook_link'] ?? '';


// --- Handle Form Submission (POST) ---
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // Collect and sanitize POST data
    $status = $_POST['status'] ?? $status;
    $title = trim($_POST['title'] ?? '');
    $category = $_POST['category'] ?? '';
    $desc = trim($_POST['description'] ?? '');
    $location = trim($_POST['location'] ?? '');
    $date = trim($_POST['date'] ?? '');
    $delete_photo = isset($_POST['delete_photo']);
    
    // Collect new contact fields from POST
    $reporter_name = trim($_POST['reporter_name'] ?? '');
    $phone_number = trim($_POST['phone_number'] ?? '');
    $facebook_link = trim($_POST['facebook_link'] ?? '');

    // Validation
    if (empty($title) || empty($desc) || empty($category) || empty($location) || empty($date)) {
        $err = 'All fields must be filled out.';
    } elseif (!in_array($status, $statuses)) {
        $err = 'Invalid status selected.';
    }
    
    // Validation for required contact fields (Required for Lost)
    if (!$err && $status === 'Lost') {
        if (empty($reporter_name)) {
            $err = 'Reporter Name is required for Lost item reports.';
        }
        if (!$err && empty($phone_number)) {
             $err = 'Phone No. is required for Lost item reports.';
        }
    }

    // Handle photo deletion
    if ($delete_photo && $photo && $photo !== 'N/A') {
        @unlink(__DIR__ . '/../' . $photo); // Attempt to delete file
        $photo = 'N/A'; // Clear database reference
    }

    // Handle new photo upload
    if (isset($_FILES['photo']) && $_FILES['photo']['error'] === UPLOAD_ERR_OK) {
        // If there was an old photo, delete it first
        if ($item['photo'] && $item['photo'] !== 'N/A' && !$delete_photo) {
             @unlink(__DIR__ . '/../' . $item['photo']); 
        }

        $file_name = $_FILES['photo']['name'];
        $file_ext = strtolower(pathinfo($file_name, PATHINFO_EXTENSION));
        $unique_name = time() . '-' . uniqid() . '.' . $file_ext;
        $file_target = $upload_dir . $unique_name;
        $public_path = 'uploads/' . $unique_name;

        if (move_uploaded_file($_FILES['photo']['tmp_name'], $file_target)) {
            $photo = $public_path;
        } else {
            $err = 'Failed to upload new photo.';
        }
    } elseif (isset($_FILES['photo']) && $_FILES['photo']['error'] !== UPLOAD_ERR_NO_FILE) {
        $err = 'An error occurred during photo upload.';
    }

    // Final database update
    if (!$err) {
        // Determine which location/date fields to fill based on status
        $location_lost = ($status === 'Lost') ? $location : NULL;
        $location_found = ($status === 'Found' || $status === 'Claimed') ? $location : NULL;
        $date_lost = ($status === 'Lost') ? $date : NULL;
        $date_found = ($status === 'Found' || $status === 'Claimed') ? $date : NULL;
        
        // Prepare new contact details (set to NULL if empty)
        $db_reporter_name = $reporter_name ?: NULL;
        $db_phone_number = $phone_number ?: NULL;
        $db_facebook_link = $facebook_link ?: NULL;
        
        // Update SQL to include all columns
        $stmt = $pdo->prepare('
            UPDATE items 
            SET title = ?, category = ?, description = ?, location_lost = ?, location_found = ?, 
                date_lost = ?, date_found = ?, photo = ?, status = ?,
                reporter_name = ?, phone_number = ?, facebook_link = ? 
            WHERE id = ?
        ');
        $stmt->execute([
            $title, $category, $desc, $location_lost, $location_found, $date_lost, $date_found, 
            $photo, $status,
            $db_reporter_name, $db_phone_number, $db_facebook_link, 
            $id
        ]);
        
        // LOGGING STEP: Log item update
        update_action_log($pdo, $id, 'Item Updated (' . $status . ')', $admin_username);

        $success = 'Item "' . htmlspecialchars($title) . '" successfully updated!';
        
        // Re-fetch the item to update form with latest data 
        $item = fetch_item_data($pdo, $id);
        
        // Re-assign variables for form pre-population
        $status        = $item['status'];
        $title         = $item['title'];
        $category      = $item['category'];
        $desc          = $item['description'];
        $location      = $item['location_lost'] ?: $item['location_found'];
        $date          = $item['date_lost'] ?: $item['date_found'];
        $photo         = $item['photo'];
        $reporter_name = $item['reporter_name'] ?? '';
        $phone_number  = $item['phone_number'] ?? '';
        $facebook_link = $item['facebook_link'] ?? '';
    }
}

// Set theme class from cookie or default to light-mode
$theme_class = $_COOKIE['theme_mode'] ?? 'light-mode';
?>
<!doctype html>
<html>
<head>
<meta charset="utf-8">
<title>Admin Edit Item</title>
<link rel="stylesheet" href="../styles/style.css"> 
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css ">
<style>
/* Add any specific styles for the edit page here */
.report-form { max-width: 600px; margin: 20px auto; }
.report-form label { font-weight: bold; margin-top: 10px; display: block; }
.report-form input[type="text"], .report-form select, .report-form textarea, .report-form input[type="date"], .report-form input[type="tel"] {
    width: 100%; padding: 10px; margin-top: 5px; border: 1px solid var(--border-color); border-radius: 4px; box-sizing: border-box; background-color: var(--input-bg-color); color: var(--text-color);
}
.uploaded-photo {
    border: 1px solid var(--border-color);
}
</style>
</head>

<body class="<?= htmlspecialchars($theme_class) ?>">
<header class="navbar">
    <div class="header-main-row">
        <h1 class="logo">Admin Dashboard</h1>
        <div class="header-utility">
            <a href="admin.php" class="btn-secondary">Back to Dashboard</a>
            <button id="theme-toggle" class="btn-toggle icon-button" aria-label="Toggle Dark Mode">
                <i class="fas fa-sun theme-icon"></i>
            </button>
        </div>
    </div>
</header>

<main class="container">
    <h2>Edit Item: <?= htmlspecialchars($item['title']) ?> (ID: <?= $id ?>)</h2>

    <?php if ($err): ?><p class="error-message"><?= htmlspecialchars($err) ?></p><?php endif; ?>
    <?php if ($success): ?><p class="success-message"><?= htmlspecialchars($success) ?></p><?php endif; ?>

    <form method="post" class="report-form" enctype="multipart/form-data">
        <label>Status</label>
        <select name="status" onchange="updateLabels(this.value); updateContactFields(this.value);">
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
<script>
    function updateContactFields(newStatus) {
        const contactDiv = document.getElementById('contact-fields');
        if (contactDiv) {
            contactDiv.style.display = (newStatus === 'Lost' ? 'block' : 'none');
        }
    }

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
    
    document.addEventListener('DOMContentLoaded', function() {
        const statusSelect = document.querySelector('select[name="status"]');
        
        if (statusSelect) {
            // Attach listener to handle status change
            statusSelect.addEventListener('change', function() {
                updateLabels(this.value);
                updateContactFields(this.value);
            });
            
            // Initial calls on load
            updateLabels(statusSelect.value);
            updateContactFields(statusSelect.value);
        }
    });
</script>
</body>
</html>