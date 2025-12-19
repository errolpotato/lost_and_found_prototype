<?php
require_once __DIR__ . '/../inc/db.php';
require_once __DIR__ . '/../inc/auth.php'; // Note: require_login() is intentionally omitted here.

$success = '';
$err = '';
$claim_upload_dir = __DIR__ . '/../uploads/claims/';

// --- Configuration ---
$max_file_size = 5 * 1024 * 1024; // 5 MB

// 1. Determine the item ID from the URL or POST request
$item_id = (int)($_GET['item_id'] ?? ($_POST['item_id'] ?? 0));
$item_to_claim = null;

// Initialize form values to handle sticky form on error
$claimer_name = $_POST['claimer_name'] ?? '';
$claimer_id = $_POST['claimer_id'] ?? '';
$claimer_proof = $_POST['claimer_proof'] ?? '';
// Initialize new contact fields for sticky form
$phone_number = $_POST['phone_number'] ?? ''; // This is now REQUIRED
$facebook_link = $_POST['facebook_link'] ?? '';
$uploaded_proof_path = 'N/A'; 

/**
 * Helper function to update the admin_action_log.
 * Used for logging actions by the public user (Claim Submission).
 */
function update_action_log(PDO $pdo, $itemId, $actionType, $username) {
	// We get a fresh timestamp here to ensure accuracy
	$log_timestamp = date('Y-m-d H:i:s'); 
	// Log message structure is consistent, user is provided by the $username parameter
	$log_message = "[$log_timestamp] $actionType by User: $username\n"; 
	
	// Fetch current log and prepend new message
	$stmt_fetch = $pdo->prepare('SELECT admin_action_log FROM items WHERE id = ?');
	$stmt_fetch->execute([$itemId]);
	$current_log = $stmt_fetch->fetchColumn() ?? '';
	
	$new_log = $log_message . $current_log;
	
	$stmt_update = $pdo->prepare('UPDATE items SET admin_action_log = ? WHERE id = ?');
	$stmt_update->execute([$new_log, $itemId]);
}


if ($item_id) {
    // 2. Fetch the specific item details, ensuring it is still "Found".
    // This query is safe because we use prepared statements.
    $stmt = $pdo->prepare('SELECT id, title, category, location_found, date_found, photo, status, claimer_details FROM items WHERE id = ? AND status = "Found"');
    $stmt->execute([$item_id]);
    $item_to_claim = $stmt->fetch();
    
    // Check if item is valid and *has a pending claim*
    if ($item_to_claim && $item_to_claim['claimer_details'] !== NULL && $item_to_claim['claimer_details'] !== "") {
        // If a claim already exists, set an error and clear the item to prevent form display
        $err = 'This item already has a claim pending review.';
        $item_to_claim = null;
    }
}

// 3. Handle POST submission if an item is available for claim
if ($_SERVER['REQUEST_METHOD'] === 'POST' && $item_to_claim) {
    // Collect all fields from POST
    $claimer_name = trim($_POST['claimer_name'] ?? '');
    $claimer_id = trim($_POST['claimer_id'] ?? '');
    $claimer_proof = trim($_POST['claimer_proof'] ?? '');
    $phone_number = trim($_POST['phone_number'] ?? '');
    $facebook_link = trim($_POST['facebook_link'] ?? '');
    
    // Validate required fields server-side
    // FIX: Added $phone_number to the required field validation
    if (empty($claimer_name) || empty($claimer_id) || empty($claimer_proof) || empty($phone_number)) {
        $err = 'Please provide your full name, ID number, proof of ownership description, and a contact number.';
    }

    // --- File Upload Logic (Optional) ---
    if (empty($err) && isset($_FILES['proof_photo']) && $_FILES['proof_photo']['error'] !== UPLOAD_ERR_NO_FILE) {
        if ($_FILES['proof_photo']['error'] === UPLOAD_ERR_OK) {
            $file_size = $_FILES['proof_photo']['size'];
            $file_tmp = $_FILES['proof_photo']['tmp_name'];
            $file_ext = strtolower(pathinfo($_FILES['proof_photo']['name'], PATHINFO_EXTENSION));
            $allowed = ['jpg','jpeg','png','gif','pdf']; // Allowed file types
            
            if (!in_array($file_ext, $allowed)) {
                $err = 'Invalid file type for proof of ownership. Only images and PDFs are allowed.';
            } elseif ($file_size > $max_file_size) {
                $err = 'File size must not exceed 5MB.';
            } else {
                // Create directory if it doesn't exist
                if (!is_dir($claim_upload_dir)) mkdir($claim_upload_dir, 0777, true);
                $unique_name = uniqid('claim_') . '.' . $file_ext;
                
                if (move_uploaded_file($file_tmp, $claim_upload_dir . $unique_name)) {
                    // Path relative to the site root, NOT __DIR__
                    $uploaded_proof_path = 'uploads/claims/' . $unique_name; 
                } else {
                    $err = 'Error moving uploaded file. Check directory permissions.';
                }
            }
        } else {
            // Handle other file upload errors
            $err = "File upload failed with error code: " . $_FILES['proof_photo']['error'];
        }
    }
    // --- End File Upload Logic ---

    // Final database update
    if (empty($err)) {
        
        // BUILD JSON DATA FOR THE `claimer_details` COLUMN
        $claim_details = json_encode([
            'name' => $claimer_name,
            'id_number' => $claimer_id,
            'phone_number' => $phone_number,
            'facebook_link' => $facebook_link,
            'proof_desc' => $claimer_proof,
            'proof_photo' => $uploaded_proof_path
        ]);
        
        // UPDATE ITEM: Only `claimer_details` is set. The `status` remains "Found".
        $stmt = $pdo->prepare('UPDATE items SET claimer_details = ? WHERE id = ?');
        $stmt->execute([$claim_details, $item_to_claim['id']]);

        // LOGGING STEP: Log the claim submission by the public user
        update_action_log($pdo, $item_to_claim['id'], 'Claim Submitted', $claimer_name);
        
        // SET SUCCESS MESSAGE AND HIDE FORM
        $success = "Your claim for **" . htmlspecialchars($item_to_claim['title']) . "** has been submitted successfully and is pending review by the administrator. Please check back later.";
        
        // Crucially, we clear the item to hide the form and only show the success message.
        $item_to_claim = null;
    }
}

// 4. Handle initial error state if no valid item is found
if (!$item_to_claim && empty($success)) {
    if ($item_id > 0) {
        // This item is unavailable because status is wrong, or claimer_details exists, or ID is invalid.
        $err = $err ?: 'This item is not available for claim (it may have been lost, already claimed, or the ID is invalid).';
    } else {
        $err = 'You must select an item from the main listings page to claim it.';
    }
}

// Set theme class from cookie or default to light-mode
$theme_class = $_COOKIE['theme_mode'] ?? 'light-mode';
?>
<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<title>Claim Found Item</title>

<link rel="stylesheet" href="../styles/style.css">
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css" integrity="sha512-DTOQO9RWCH3ppGqcWaEA1BIZOC6xxalwEsw9c2QQeAIftl+Vegovlnee1c9QX4TctnWMn13TZye+giMm8e2LwA==" crossorigin="anonymous" referrerpolicy="no-referrer" />
</head>
<body class="<?= htmlspecialchars($theme_class) ?>">

<header class="navbar">
    <div class="header-main-row">
        <h1 class="logo"><a href="index.php" class="btn-text">Lost & Found Central</a></h1>
        <div class="header-utility">
             <a href="index.php" class="btn-secondary">Back to Listings</a>
             <button id="theme-toggle" class="btn-toggle icon-button" type="button" aria-label="Toggle Dark Mode">
                 <i class="fas fa-sun theme-icon"></i>
             </button>
        </div>
    </div>
</header>

<main class="container form-page">
    
    <h2>Claim Found Item</h2>
    
    <?php if ($success): ?><p class="success-message" style="font-weight: bold;"><?= $success ?></p><?php endif; ?>
    <?php if ($err): ?><p class="error-message"><?=htmlspecialchars($err)?></p><?php endif; ?>

    <?php if ($item_to_claim): ?>
        <p>Please verify the details below and enter your proof of ownership to submit the claim. All fields marked with * are required.</p>
        
        <div id="item-details-display" style="padding: 25px; margin-top: 15px; text-align: center; border: 1px solid #ddd; border-radius: 8px; box-shadow: 0 4px 8px rgba(0,0,0,0.15); display: block; margin: 15px auto;">
            <h4>Item Details: <?= htmlspecialchars($item_to_claim['title']) ?></h4>
            
            <?php 
            // Check if photo exists and is accessible
            $photo_url = $item_to_claim['photo'] && $item_to_claim['photo'] !== 'N/A' && file_exists(__DIR__ . '/../' . $item_to_claim['photo']) 
                             ? htmlspecialchars('../' . $item_to_claim['photo']) 
                             : '';
            
            if ($photo_url): ?>
                <img src="<?= $photo_url ?>" alt="Item Photo" class="uploaded-photo" style="max-width: 250px; height: auto; margin-bottom: 10px; border-radius: 10px; display: block; margin: 0 auto;">
            <?php else: ?>
                <p>No image uploaded for this item.</p>
            <?php endif; ?>

            <p><strong>Category:</strong> <?= htmlspecialchars($item_to_claim['category']) ?></p>
            <p><strong>Location Found:</strong> <?= htmlspecialchars($item_to_claim['location_found']) ?></p>
            <p><strong>Date Found:</strong> <?= htmlspecialchars($item_to_claim['date_found']) ?></p>
        </div>

        <form method="post" class="report-form" enctype="multipart/form-data">
            
            <input type="hidden" name="item_id" value="<?= htmlspecialchars($item_to_claim['id']) ?>">

            <label>Your Full Name *
                <input name="claimer_name" value="<?= htmlspecialchars($claimer_name) ?>" required>
            </label>
            
            <label>Contact/ID Number (for primary verification) *
                <input name="claimer_id" value="<?= htmlspecialchars($claimer_id) ?>" required>
            </label>

            <label>Contact No. *
                <input name="phone_number" value="<?= htmlspecialchars($phone_number) ?>" required>
            </label>

            <label>Facebook Profile Link (Optional)
                <input name="facebook_link" value="<?= htmlspecialchars($facebook_link) ?>">
            </label>

            <label>Proof of Ownership Description * (e.g., provide a serial number, unique characteristic, or where you purchased it)
                <textarea name="claimer_proof" rows="3" required><?= htmlspecialchars($claimer_proof) ?></textarea>
            </label>
            
            <label>Upload Proof Photo/Document (Optional)
                <input type="file" name="proof_photo" accept=".jpg,.jpeg,.png,.gif,.pdf">
                <small style="display: block; margin-top: 5px; color: #888;">(Max file size limit is 5MB. Accepts JPG, PNG, GIF, PDF.)</small>
            </label>
            
            <button type="submit" class="btn-primary">Submit Claim</button>
        </form>
    <?php endif; ?>
</main>
<script src="../js/theme-toggle.js" defer></script>
</body>
</html>