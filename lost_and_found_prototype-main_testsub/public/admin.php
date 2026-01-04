<?php
require_once __DIR__ . '/../inc/db.php';
require_once __DIR__ . '/../inc/auth.php';
require_login();

// --- Status Filter Logic ---
$filter_status = $_GET['status_filter'] ?? 'All';

$where_clause = '';
$params = [];

if ($filter_status === 'All') {
    // FIX: Exclude 'Claimed' AND 'Deleted' items from the 'All' view
    $where_clause = 'WHERE status != "Claimed" AND status != "Deleted"'; 
} elseif ($filter_status === 'Pending') {
    // 1. Pending Claims filter: Found items with claim data, and not deleted
    $where_clause = 'WHERE status = "Found" AND claimer_details IS NOT NULL'; 
} elseif ($filter_status === 'Found') {
    // 2. Found (No Claim) filter: Found items WITHOUT claim data, and not deleted
    $where_clause = 'WHERE status = "Found" AND claimer_details IS NULL';
} elseif ($filter_status === 'Lost') { 
    // Explicitly filter for Lost items
    $where_clause = 'WHERE status = "Lost"';
} elseif ($filter_status === 'Claimed') { 
    // Explicitly filter for Claimed items
    $where_clause = 'WHERE status = "Claimed"';
} elseif ($filter_status === 'History') { 
    // History Log filter - selects all items
    $where_clause = ''; // Select all items (including Deleted)
} elseif ($filter_status === 'Deleted') {
    // Explicitly filter for soft-deleted items
    $where_clause = 'WHERE status = "Deleted"';
} elseif ($filter_status !== 'All') {
    // 3. Simple status filter for any other single status
    $where_clause = 'WHERE status = ?';
    $params[] = $filter_status;
}

// --- Handle Actions: Delete, Approve Claim, Reject Claim, Bulk Delete ---
$action = $_GET['action'] ?? '';
$id = (int)($_GET['id'] ?? 0);
// $current_filter_url is not needed for delete actions anymore as they redirect to History
$admin_id = $_SESSION['user']['id'];
$admin_username = $_SESSION['user']['username'];

// --- Handle Messages from Redirects ---
$message = $_GET['msg'] ?? '';
// Note: $bulk_delete_error is defined below in the POST block, so we check for GET errors first.
$error_message = $_GET['err_msg'] ?? ''; 

/**
 * Helper function to update the admin_action_log
 * NOTE: This assumes you have added an 'admin_action_log' TEXT column to your 'items' table.
 */
function update_action_log(PDO $pdo, $itemId, $actionType, $adminUsername) {
    // We get a fresh timestamp here to ensure accuracy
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

// Single Item Deletion (Changed to Soft Delete)
// MODIFIED: Renamed action from 'delete' to 'delete_item' for clarity.
if ($action === 'delete_item' && $id > 0 && $_SERVER['REQUEST_METHOD'] === 'GET') {
    
    // Check current status for logging clarity
    $stmt_status = $pdo->prepare('SELECT status FROM items WHERE id = ?');
    $stmt_status->execute([$id]);
    $old_status = $stmt_status->fetchColumn() ?? 'Unknown';

    // Log the action first
    update_action_log($pdo, $id, 'Item Soft-Deleted (from ' . $old_status . ')', $admin_username);
    
    // Change status to 'Deleted' instead of deleting the row
    $stmt = $pdo->prepare('UPDATE items SET status = "Deleted", claimer_details = NULL WHERE id = ?');
    $stmt->execute([$id]);
    
    $redirect_url = 'admin.php?status_filter=Deleted';
    $msg = 'Item ' . $id . ' soft-deleted successfully.';
    
    // Check if the row was actually updated
    if ($stmt->rowCount() === 0) {
        $msg = 'ERROR: Item ' . $id . ' not found or status already Deleted.';
        $redirect_url = 'admin.php?status_filter=' . urlencode($filter_status); // Go back to original view
        header('Location: ' . $redirect_url . '&err_msg=' . urlencode($msg));
        exit;
    }

    // Redirect to Deleted Items view after deletion with success message
    header('Location: ' . $redirect_url . '&msg=' . urlencode($msg));
    exit;
}
// Keep the old 'delete' action handler for backward compatibility, pointing it to the new one
// The provided HTML snippet uses 'delete', so this block ensures it works without changing the HTML.
// If you updated the HTML link, you can remove this block.
if ($action === 'delete' && $id > 0 && $_SERVER['REQUEST_METHOD'] === 'GET') {
    // Check current status for logging clarity
    $stmt_status = $pdo->prepare('SELECT status FROM items WHERE id = ?');
    $stmt_status->execute([$id]);
    $old_status = $stmt_status->fetchColumn() ?? 'Unknown';

    update_action_log($pdo, $id, 'Item Soft-Deleted (from ' . $old_status . ')', $admin_username);
    
    $stmt = $pdo->prepare('UPDATE items SET status = "Deleted", claimer_details = NULL WHERE id = ?');
    $stmt->execute([$id]);
    
    $redirect_url = 'admin.php?status_filter=Deleted';
    $msg = 'Item ' . $id . ' soft-deleted successfully.';

    // Check if the row was actually updated
    if ($stmt->rowCount() === 0) {
        $msg = 'ERROR: Item ' . $id . ' not found or status already Deleted.';
        $redirect_url = 'admin.php?status_filter=' . urlencode($filter_status); // Go back to original view
        header('Location: ' . $redirect_url . '&err_msg=' . urlencode($msg));
        exit;
    }

    // Redirect to Deleted Items view after deletion with success message
    header('Location: ' . $redirect_url . '&msg=' . urlencode($msg));
    exit;
}


// Approve Claim Action
if ($action === 'approve_claim' && $id > 0) {
    // Set status to "Claimed" and set the approving admin's ID
    $stmt = $pdo->prepare('UPDATE items SET status = "Claimed", claimed_by = ? WHERE id = ?');
    $stmt->execute([$admin_id, $id]);
    
    // Log the action
    update_action_log($pdo, $id, 'Claim Approved', $admin_username);
    
    // Preserve the current filter on redirect
    $current_filter_url = ($filter_status !== 'All' ? '?status_filter=' . urlencode($filter_status) : '');
    $msg = 'Claim for Item ' . $id . ' approved successfully.';
    header('Location: admin.php' . $current_filter_url . (!empty($current_filter_url) ? '&' : '?') . 'msg=' . urlencode($msg));
    exit;
}

// REJECT CLAIM ACTION
if ($action === 'reject_claim' && $id > 0) {
    // Revert status to 'Found', clear claimed_by and claimer_details
    $stmt = $pdo->prepare('UPDATE items SET status = "Found", claimed_by = NULL, claimer_details = NULL WHERE id = ?');
    $stmt->execute([$id]);
    
    // Log the action
    update_action_log($pdo, $id, 'Claim Rejected', $admin_username);
    
    // Preserve the current filter on redirect
    $current_filter_url = ($filter_status !== 'All' ? '?status_filter=' . urlencode($filter_status) : '');
    $msg = 'Claim for Item ' . $id . ' rejected. Item status reverted to "Found".';
    header('Location: admin.php' . $current_filter_url . (!empty($current_filter_url) ? '&' : '?') . 'msg=' . urlencode($msg));
    exit;
}

// --- NEW ACTION: RESTORE ITEM ---
if ($action === 'restore_item' && $id > 0 && $_SERVER['REQUEST_METHOD'] === 'GET') {
    
    // Log the action first
    update_action_log($pdo, $id, 'Item Restored (from Deleted to Found)', $admin_username);
    
    // Change status from 'Deleted' back to 'Found' (default safe status)
    $stmt = $pdo->prepare('UPDATE items SET status = "Found", claimer_details = NULL WHERE id = ? AND status = "Deleted"');
    $stmt->execute([$id]);
    
    $redirect_url = 'admin.php?status_filter=Deleted'; // Redirect back to Deleted view for confirmation
    $msg = 'Item ' . $id . ' restored successfully to status "Found".';

    if ($stmt->rowCount() === 0) {
        $msg = 'ERROR: Item ' . $id . ' not found or status was not Deleted.';
        $redirect_url = 'admin.php?status_filter=' . urlencode($filter_status); 
        header('Location: ' . $redirect_url . '&err_msg=' . urlencode($msg));
        exit;
    }

    // Redirect to Deleted Items view after restoration with success message
    header('Location: ' . $redirect_url . '&msg=' . urlencode($msg));
    exit;
}
// --- END NEW ACTION ---

// --- NEW ACTION: GENERATE REPORT (EXCEL-COMPATIBLE CSV) ---
if ($action === 'generate_report' && $_SERVER['REQUEST_METHOD'] === 'GET') {
    
    // ----------------------------------------------------------------------------------
    // *** FIX: Corrected BASE_URL for clickable links in the report (404 fix) ***
    // Set this to the URL of your application's root directory, ending with a slash.
    $BASE_URL = 'http://localhost/lost_and_found_prototype-main_testsub/'; 
    // ----------------------------------------------------------------------------------

    /**
     * Helper function to generate a clickable formula for a spreadsheet.
     */
    function generate_hyperlink_formula($path, $text, $BASE_URL) {
        if (empty($path) || $path === 'N/A') {
            return 'N/A';
        }
        // Ensure $path doesn't start with a slash if $BASE_URL ends with one
        $path = ltrim($path, '/'); 

        // Construct the full absolute URL
        $full_url = $BASE_URL . $path; 

        // Escape double quotes inside the path for the formula
        $escaped_url = str_replace('"', '""', $full_url); 

        // Return the formula: =HYPERLINK("full_url", "Link Text")
        return '=HYPERLINK("' . $escaped_url . '", "' . $text . '")';
    }
    
    // Fetch all items based on current filter, including contact fields
    // NOTE: We fetch based on the CURRENT filter, but the summary counts are GLOBAL (excluding Deleted).
    $stmt = $pdo->prepare("SELECT id, title, category, description, location_lost, location_found, date_lost, date_found, photo, status, claimed_by, created_at, claimer_details, admin_action_log, reporter_name, phone_number, facebook_link FROM items $where_clause ORDER BY created_at DESC");
    $stmt->execute($params); 
    $report_items = $stmt->fetchAll(PDO::FETCH_ASSOC);

    // =========================================================================
    // *** CSV REPORT: CALCULATE SUMMARY COUNTS ***
    // =========================================================================
    // Total Reports (Excluding Deleted)
    $stmt_total = $pdo->prepare('SELECT COUNT(*) FROM items WHERE status != "Deleted"');
    $stmt_total->execute();
    $total_reports = $stmt_total->fetchColumn();

    // Total Lost Items
    $stmt_lost = $pdo->prepare('SELECT COUNT(*) FROM items WHERE status = "Lost"');
    $stmt_lost->execute();
    $total_lost = $stmt_lost->fetchColumn();

    // Total Found Items (Unclaimed + Pending Claim)
    $stmt_found = $pdo->prepare('SELECT COUNT(*) FROM items WHERE status = "Found"');
    $stmt_found->execute();
    $total_found = $stmt_found->fetchColumn();

    // Total Claimed Items
    $stmt_claimed = $pdo->prepare('SELECT COUNT(*) FROM items WHERE status = "Claimed"');
    $stmt_claimed->execute();
    $total_claimed = $stmt_claimed->fetchColumn();

    // Total Unclaimed (Found items with no claim details)
    $stmt_unclaimed = $pdo->prepare('SELECT COUNT(*) FROM items WHERE status = "Found" AND claimer_details IS NULL');
    $stmt_unclaimed->execute();
    $total_unclaimed = $stmt_unclaimed->fetchColumn();
    // =========================================================================
    // *** END CSV REPORT CALCULATIONS ***
    // =========================================================================


    // --- MODIFICATION FOR EXCEL OUTPUT (CSV with sep header) ---
    header('Content-Type: text/csv'); 
    // *** FIX: Changed .xls to .csv to resolve file format warning in Excel ***
    header('Content-Disposition: attachment; filename="lost_found_report_' . urlencode($filter_status) . '_' . date('Ymd_His') . '.csv"'); 
    header('Pragma: no-cache');
    header('Expires: 0');

    $output = fopen('php://output', 'w');
    $delimiter = ","; 

    // IMPORTANT: Write the Excel-specific separator line
    fputcsv($output, ['sep=,'], $delimiter); 
    
    // 0. Write the Summary Counts
    fputcsv($output, ['--- SUMMARY REPORT FOR: ' . $filter_status . ' ---']);
    fputcsv($output, ['Report Generation Time', date('Y-m-d H:i:s')]);
    fputcsv($output, ['Total Active Reports (excluding Deleted)', $total_reports]);
    fputcsv($output, ['Total Lost Items', $total_lost]);
    fputcsv($output, ['Total Found Items (All)', $total_found]);
    fputcsv($output, ['Total Claimed Items', $total_claimed]);
    fputcsv($output, ['Total Found & Unclaimed (Requires Review)', $total_unclaimed]);
    fputcsv($output, ['']); // Blank line for separation
    fputcsv($output, ['--- DATA TABLE START ---']);

    // 1. Write the column headers - SIMPLIFIED AND COMBINED HEADERS
    $headers = [
        'ID', 
        'Title', 
        'Category', 
        'Description', 
        'Status',
        'Location (Lost/Found)', // Combined
        'Date (Lost/Found)',     // Combined
        'Reporter Contact Info', // Combined
        'Claimant Contact Info', // Combined
        'Claim Proof Description',
        'Item Photo Link', 
        'Claim Proof Link', 
        'Admin Action Log',      // Moved up
        'Created At',
    ];
    fputcsv($output, $headers, $delimiter);

    // 2. Write the data rows
    foreach ($report_items as $row) {
        // Decode claimer details for report columns
        $claimer_details = json_decode($row['claimer_details'] ?? '{}', true) ?? [];
        
        // --- REPORTER INFO (COMBINED) ---
        $reporter_info = [];
        if (!empty($row['reporter_name'])) $reporter_info[] = 'Name: ' . $row['reporter_name'];
        if (!empty($row['phone_number'])) $reporter_info[] = 'Phone: ' . $row['phone_number'];
        if (!empty($row['facebook_link'])) $reporter_info[] = 'FB: ' . $row['facebook_link'];
        // Replace internal newlines with a common separator for CSV (e.g., pipe |) or just a space, since Excel cells are usually single-line.
        $reporter_contact = empty($reporter_info) ? 'N/A' : implode(" | ", $reporter_info); 

        // --- CLAIMER INFO (COMBINED) ---
        $claimer_info_array = [];
        if (!empty($claimer_details['name'])) $claimer_info_array[] = 'Name: ' . $claimer_details['name'];
        if (!empty($claimer_details['id_number'])) $claimer_info_array[] = 'ID: ' . $claimer_details['id_number'];
        if (!empty($claimer_details['phone'])) $claimer_info_array[] = 'Phone: ' . $claimer_details['phone'];
        if (!empty($claimer_details['facebook_link'])) $claimer_info_array[] = 'FB: ' . $claimer_details['facebook_link'];
        $claimer_contact = empty($claimer_info_array) ? 'N/A' : implode(" | ", $claimer_info_array);


        // Prepare paths and link text for formula
        $item_photo_path = $row['photo'] ?? 'N/A';
        $proof_photo_path = $claimer_details['proof_photo_path'] ?? 'N/A';

        // Clean path: If it starts with '../', remove it, as the path should be relative to the site root for general access.
        $item_photo_path_clean = str_starts_with($item_photo_path, '../') ? substr($item_photo_path, 3) : $item_photo_path;
        $proof_photo_path_clean = str_starts_with($proof_photo_path, '../') ? substr($proof_photo_path, 3) : $proof_photo_path;

        $item_link_text = ($item_photo_path_clean && $item_photo_path_clean !== 'N/A') ? 'View Item Photo' : 'N/A';
        $proof_link_text = 'N/A';
        if ($proof_photo_path_clean && $proof_photo_path_clean !== 'N/A') {
            // Check file extension to set appropriate link text
            $ext = strtolower(pathinfo($proof_photo_path_clean, PATHINFO_EXTENSION));
            $proof_link_text = ($ext === 'pdf') ? 'View Proof PDF' : 'View Proof File';
        }

        $data = [
            $row['id'],
            $row['title'],
            $row['category'],
            // Remove newlines and trim for cleaner export
            str_replace(["\r", "\n"], ' ', trim($row['description'])), 
            $row['status'],
            
            // LOCATION AND DATE (Combined)
            $row['location_lost'] ?: $row['location_found'],
            $row['date_lost'] ?: $row['date_found'],

            // COMBINED CONTACTS
            $reporter_contact,
            $claimer_contact,
            
            // CLAIM PROOF DESCRIPTION
            str_replace(["\r", "\n"], ' ', trim($claimer_details['proof_desc'] ?? '')),
            
            // FILE PATHS (NOW USING HYPERLINK FORMULA with BASE_URL)
            generate_hyperlink_formula($item_photo_path_clean, $item_link_text, $BASE_URL),
            generate_hyperlink_formula($proof_photo_path_clean, $proof_link_text, $BASE_URL),
            
            // ADMIN LOGS/DATES
            str_replace(["\r", "\n"], ' ', trim($row['admin_action_log'])), // Clean and combined log
            $row['created_at'],
        ];
        fputcsv($output, $data, $delimiter);
    }

    fclose($output);
    exit;
}
// --- END NEW ACTION ---


// Bulk Delete (Changed to Soft Delete)
$bulk_delete_error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'bulk_delete') {
    $selected_ids = $_POST['selected_items'] ?? [];
    if (!empty($selected_ids) && is_array($selected_ids)) {
        $safe_ids = array_map('intval', $selected_ids);
        $placeholders = implode(',', array_fill(0, count($safe_ids), '?'));
        
        // Soft delete: Change status to 'Deleted'
        $stmt = $pdo->prepare("UPDATE items SET status = 'Deleted', claimer_details = NULL WHERE id IN ($placeholders)");
        $stmt->execute($safe_ids);
        
        // Log for each item
        foreach ($safe_ids as $item_id) {
            update_action_log($pdo, $item_id, 'Item Bulk Soft-Deleted', $admin_username);
        }
        
        // Redirect to Deleted Items view after bulk deletion with success message
        $deleted_count = count($safe_ids);
        $msg = $deleted_count . ' item(s) bulk soft-deleted successfully.';
        header('Location: admin.php?status_filter=Deleted&msg=' . urlencode($msg));
        exit;
    } else {
        $bulk_delete_error = 'No items selected for deletion.';
        $error_message = $bulk_delete_error; // Assign for display
    }
}

// =========================================================================
// *** DASHBOARD COUNTS (KEPT FOR PENDING CLAIMS COUNT AND CSV REPORT) ***
// =========================================================================

// Total Reports (Excluding Deleted)
$stmt_total = $pdo->prepare('SELECT COUNT(*) FROM items WHERE status != "Deleted"');
$stmt_total->execute();
$total_reports = $stmt_total->fetchColumn();

// Total Lost Items
$stmt_lost = $pdo->prepare('SELECT COUNT(*) FROM items WHERE status = "Lost"');
$stmt_lost->execute();
$total_lost = $stmt_lost->fetchColumn();

// Total Found Items (Unclaimed + Pending Claim)
$stmt_found = $pdo->prepare('SELECT COUNT(*) FROM items WHERE status = "Found"');
$stmt_found->execute();
$total_found = $stmt_found->fetchColumn();

// Total Claimed Items
$stmt_claimed = $pdo->prepare('SELECT COUNT(*) FROM items WHERE status = "Claimed"');
$stmt_claimed->execute();
$total_claimed = $stmt_claimed->fetchColumn();

// Total Unclaimed (Found items with no claim details)
// Note: This is equivalent to our 'Found (No Claim)' filter
$stmt_unclaimed = $pdo->prepare('SELECT COUNT(*) FROM items WHERE status = "Found" AND claimer_details IS NULL');
$stmt_unclaimed->execute();
$total_unclaimed = $stmt_unclaimed->fetchColumn();

// =========================================================================
// *** END DASHBOARD COUNTS ***
// =========================================================================


// MODIFIED: SQL statement to include new contact fields
// Fetch all items based on filter, including claimer_details and admin_action_log
$stmt = $pdo->prepare("SELECT id, title, category, description, location_lost, location_found, date_lost, date_found, photo, status, claimed_by, created_at, claimer_details, admin_action_log, reporter_name, phone_number, facebook_link FROM items $where_clause ORDER BY created_at DESC");
$stmt->execute($params); 
$items = $stmt->fetchAll();

// Count Pending Claim Requests for Notification
// Only count 'Found' items that have claimer_details AND are not deleted
$pending_claims_stmt = $pdo->prepare('SELECT COUNT(*) FROM items WHERE status = "Found" AND claimer_details IS NOT NULL');
$pending_claims_stmt->execute();
$pending_claims_count = $pending_claims_stmt->fetchColumn();

// Fetch usernames for claimed_by (to show which admin approved it)
$claimed_by_users = [];
$user_ids = array_filter(array_column($items, 'claimed_by'));
if (!empty($user_ids)) {
    $placeholders = implode(',', array_fill(0, count($user_ids), '?'));
    $stmt = $pdo->prepare("SELECT id, username FROM users WHERE id IN ($placeholders)");
    $stmt->execute($user_ids);
    $claimed_by_users = array_column($stmt->fetchAll(PDO::FETCH_ASSOC), 'username', 'id');
}

// Determine if we should show the claim columns 
// Claim columns are hidden in the History Log and Deleted view for better log focus
$show_claim_columns = ($filter_status === 'Claimed' || $filter_status === 'All' || $filter_status === 'Found' || $filter_status === 'Pending');

// Set theme class from cookie or default to light-mode
$theme_class = $_COOKIE['theme_mode'] ?? 'light-mode';
?>
<!doctype html>
<html>
<head>
<meta charset="utf-8">
<title>Admin Dashboard <?= $filter_status==='Pending'?' | Pending Claims':'' ?></title>
<link rel="stylesheet" href="../styles/style.css"> 
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css ">
<script src="../js/theme-toggle.js" defer></script> 
<style>
/* Basic Modal Structure */
.modal {
    display: none; 
    position: fixed; 
    z-index: 100; 
    left: 0;
    top: 0;
    width: 100%; 
    height: 100%; 
    overflow: auto; 
    background-color: rgba(0,0,0,0.4); 
}
.modal-content {
    background-color: #fefefe;
    margin: 5% auto; /* Move closer to top */
    padding: 20px;
    border: 1px solid #888;
    width: 90%; 
    max-width: 900px; 
    border-radius: 8px;
}
.close {
    color: #aaa;
    float: right;
    font-size: 28px;
    font-weight: bold;
}
.close:hover,
.close:focus {
    color: black; 
    text-decoration: none;
    cursor: pointer;
}

/* --- Button Styling for Consistency --- */
/* Add fixed width for consistency */
.btn-fixed-width {
    width: 120px; 
    box-sizing: border-box; 
}

/* This block ensures that the anchor tags look like real buttons */
.btn-primary, .btn-danger, .btn-secondary, button.btn-secondary { 
    display: inline-block;
    padding: 10px 15px;
    text-align: center;
    border-radius: 4px;
    cursor: pointer;
    text-decoration: none; 
    font-weight: bold;
    border: 1px solid transparent; 
    transition: background-color 0.2s, border-color 0.2s;
    font-size: 1em; 
}

/* Primary/Approve (Green) */
.btn-primary.approve {
    background-color: #4CAF50; 
    color: white;
}
.btn-primary.approve:hover {
    background-color: #45a049;
}

/* Danger/Reject (Red) */
.btn-danger.reject {
    background-color: #f44336; 
    color: white;
}
.btn-danger.reject:hover {
    background-color: #e53935;
}

/* Secondary/View Proof (Gray Background) */
.btn-secondary {
    background-color: #e0e0e0; 
    color: #333;
    border-color: #a0a0a0; 
}
.btn-secondary:hover {
    background-color: #d0d0d0; 
    border-color: #909090;
}
/* --- End Button Styling --- */

/* --- CLAIM ACTION BUTTON LAYOUT/SPACING --- */
/* UPDATED to use nth-child(11) because a 'Reporter Contact' column was added before it */
.data-table td:nth-child(11) {
    /* Use Flexbox to align content vertically and center horizontally */
    display: flex;
    flex-direction: column; /* Stack the elements vertically */
    align-items: center; /* Center horizontally */
    justify-content: center;
    height: 100%; 
    padding: 10px 0; 
}

/* Reset margins on the top text/name (Claim by: Urvin) */
.data-table td:nth-child(11) p {
    margin: 0 0 10px 0 !important; 
}

/* Style all three buttons to stack and have space between them */
.data-table td:nth-child(11) button, 
.data-table td:nth-child(11) a.btn-fixed-width {
    margin-bottom: 5px; 
    margin-right: 0 !important; 
    margin-left: 0 !important;
}

/* Remove margin from the very last button (Reject) to avoid excess space */
.data-table td:nth-child(11) a.btn-fixed-width:last-child {
    margin-bottom: 0;
}
/* --- END LAYOUT FIX --- */


/* Claim Modal Side-by-Side Comparison Styles */
.comparison-container {
    display: flex;
    gap: 20px;
}
.item-details-panel, .claim-details-panel {
    flex: 1; /* Both panels take equal width */
    padding: 15px;
    border-radius: 6px;
    border: 1px solid #ddd;
    max-height: 600px; 
    overflow-y: auto;
}
.item-details-panel h4, .claim-details-panel h4 {
    margin-top: 0;
    border-bottom: 2px solid #eee;
    padding-bottom: 5px;
    margin-bottom: 10px;
}
.modal-item-photo, .claim-proof-photo {
    /* Style for image in the modal */
    max-width: 100%; 
    max-height: 200px; 
    width: auto;
    height: auto;
    display: block;
    margin: 10px 0;
    border: 1px solid #ddd;
    object-fit: contain; 
}

/* History Log specific styles for visibility */
.action-log {
    font-size: 0.8em;
    white-space: pre-wrap; /* Preserve newlines */
    color: var(--text-secondary-color);
    /* Hide borders in default view */
    border-top: none !important;
}
.data-table tr.row-pending-claim {
    background-color: var(--warning-bg-color, #fff3cd); /* Light yellow background for pending rows */
}
.status-pill.status-deleted {
    background-color: #6c757d; /* Gray color for Deleted */
    color: white;
}
/* Custom style for success message */
.success-message {
    background-color:#d4edda; 
    color:#155724; 
    padding: 10px; 
    border-radius: 5px;
    border: 1px solid #c3e6cb;
    margin-bottom: 15px;
}
</style>
</head>

<body class="<?= htmlspecialchars($theme_class) ?>">
<header class="navbar">
    <div class="header-main-row">
        <h1 class="logo">Lost & Found Central</h1>
        <div class="header-utility">
            <a href="admin_history.php" class="btn-secondary">History</a>
            <a href="logout.php" class="btn-secondary">Logout</a>
            <button id="theme-toggle" class="btn-toggle icon-button" aria-label="Toggle Dark Mode">
                <i class="fas fa-sun theme-icon"></i>
            </button>
        </div>
    </div>
</header>

<main class="container">
<h2>Admin Dashboard <?= $filter_status==='Pending'?' | Pending Claims':'' ?></h2>

<?php if ($message): ?><p class="success-message"><?= htmlspecialchars($message) ?></p><?php endif; ?>

<?php if ($pending_claims_count>0): ?>
    <div class="claim-notification">
        🚨 You have <strong><?= $pending_claims_count ?></strong> new claim requests pending review!
        <a href="admin.php?status_filter=Pending" style="color:#007bff;margin-left:10px;">Review Pending Claims</a>
    </div>
<?php endif; ?>

<?php if ($error_message): ?><p class="error-message"><?= htmlspecialchars($error_message) ?></p><?php endif; ?>

<div class="filter-links">
    <strong>Filter Status:</strong>
    <a href="admin.php" class="<?= $filter_status==='All'?'active':'' ?>">All</a>
    <a href="admin.php?status_filter=Pending" class="<?= $filter_status==='Pending'?'active':'' ?>">Pending Claims (<?= $pending_claims_count ?>)</a>
    <a href="admin.php?status_filter=Found" class="<?= $filter_status==='Found'?'active':'' ?>">Found (No Claim)</a>
    <a href="admin.php?status_filter=Lost" class="<?= $filter_status==='Lost'?'active':'' ?>">Lost</a>
    <a href="admin.php?status_filter=Claimed" class="<?= $filter_status==='Claimed'?'active':'' ?>">Claimed (Processed)</a>
    <a href="admin.php?status_filter=Deleted" class="<?= $filter_status==='Deleted'?'active':'' ?>">Deleted/Archive Items</a>
</div>

<form method="POST" action="admin.php?status_filter=<?= urlencode($filter_status) ?>" id="bulk_delete_form">
<input type="hidden" name="action" value="bulk_delete">
<p style="display:flex;align-items:center;gap:15px;">
    <a href="admin_add_item.php" class="btn-primary">Add Item</a>
    <a href="admin.php?action=generate_report&status_filter=History" class="btn-secondary">
        Generate History Log Report (CSV)
    </a>
    <?php if ($filter_status !== 'Deleted' && $filter_status !== 'History'): ?>
        <button type="button" class="btn-secondary" id="delete_items_toggle">Delete Items</button>
        <button type="submit" class="btn-danger reject" id="bulk_delete_submit" disabled style="display:none;">Delete Selected</button>
    <?php endif; ?>
</p>

<table class="data-table">
<thead>
    <tr>
        <th id="checkbox_header" style="display:none;"><input type="checkbox" id="select_all"></th>
        <th>ID</th>
        <th>Item</th>
        <th>Category</th>
        <th>Reporter Contact</th> <th>Description</th>
        <th>Location</th>
        <th>Date</th>
        <th>Photo</th>
        <th>Status / Activity Log</th>
        <?php if ($show_claim_columns && $filter_status !== 'History'): ?><th>Claim</th><?php endif; ?>
        <th class="action-icons"><?= $filter_status === 'History' || $filter_status === 'Deleted' ? 'Creation Date' : 'Actions' ?></th>
    </tr>
</thead>
<tbody>
<?php foreach ($items as $it):
    
    // --- START FIX: Safer JSON decoding logic ---
    $claim_info = null;
    if (!empty($it['claimer_details'])) {
        $decoded = json_decode($it['claimer_details'], true);
        // Only assign if decoding was successful and resulted in an array
        if (is_array($decoded)) {
            $claim_info = $decoded;
        }
    }
    // --- END FIX ---
    
    $row_class = (is_array($claim_info) && $it['status']==='Found') ? 'row-pending-claim' : '';
?>
    <tr id="item_<?= $it['id'] ?>" class="<?= $row_class ?>">
        <td class="item_checkbox_cell" style="display:none;"><input type="checkbox" name="selected_items[]" value="<?= $it['id'] ?>" class="item_checkbox"></td>
        <td><?= $it['id'] ?></td>
        <td><?= htmlspecialchars($it['title'] ?: 'N/A') ?></td>
        <td><?= htmlspecialchars($it['category'] ?: 'N/A') ?></td>
        
        <td>
            <?php if (!empty($it['reporter_name'])): ?>
                <strong><?= htmlspecialchars($it['reporter_name']) ?></strong><br>
                <small>
                    Phone: <?= htmlspecialchars($it['phone_number'] ?: 'N/A') ?><br>
                    <?php if (!empty($it['facebook_link'])): ?>
                        FB: <a href="<?= htmlspecialchars($it['facebook_link']) ?>" target="_blank">Link</a>
                    <?php endif; ?>
                </small>
            <?php else: ?>
                N/A
            <?php endif; ?>
        </td>
        
        <td><?= nl2br(htmlspecialchars(strlen($it['description'])>40 ? substr($it['description'],0,40).'…' : $it['description'])) ?></td>
        <td><?= htmlspecialchars($it['location_lost'] ?: $it['location_found'] ?: 'N/A') ?></td>
        <td><?= htmlspecialchars($it['date_lost'] ?: $it['date_found'] ?: 'N/A') ?></td>
        <td>
            <?php if (!empty($it['photo']) && $it['photo']!=='N/A'): ?>
                <img src="../<?= htmlspecialchars($it['photo']) ?>" alt="Item Photo" width="100">
            <?php else: ?>N/A<?php endif; ?>
        </td>
        <td>
            <span class="status-pill status-<?= strtolower($it['status']) ?>"><?= htmlspecialchars($it['status']) ?></span>
            <?php if ($it['claimed_by'] && $it['status']==='Claimed'): ?>
                <small style="display:block;">*Approved by: <strong><?= htmlspecialchars($claimed_by_users[$it['claimed_by']] ?? 'N/A') ?></strong></small>
            <?php endif; ?>
            <?php 
            // Show full log in History view, otherwise show a simplified log snippet in other views if present.
            if ($filter_status === 'History' || $filter_status === 'Deleted' || (!empty($it['admin_action_log']) && $filter_status !== 'History')): ?>
                <div class="action-log" style="
                    margin-top: <?= ($filter_status === 'History' || $filter_status === 'Deleted') ? '0' : '10px' ?>; 
                    padding-top: <?= ($filter_status === 'History' || $filter_status === 'Deleted') ? '0' : '10px' ?>; 
                    border-top: <?= ($filter_status === 'History' || $filter_status === 'Deleted') ? 'none' : '1px solid var(--border-color, #eee)' ?>;
                    font-weight: <?= ($filter_status === 'History' || $filter_status === 'Deleted') ? 'normal' : 'bold' ?>;
                ">
                    <strong><?= ($filter_status === 'History' || $filter_status === 'Deleted') ? 'Full Admin Activity Log:' : 'Recent Activity:' ?></strong><br>
                    <?= nl2br(htmlspecialchars($it['admin_action_log'] ?? 'No admin activity recorded.')) ?>
                </div>
            <?php endif; ?>
        </td>
        <?php if ($show_claim_columns && $filter_status !== 'History'): ?>
        <td>
            <?php if ($it['status']==='Claimed'): ?>
                <span style="color:green;font-weight:bold;">CLAIM APPROVED</span>
                <?php if (is_array($claim_info)): // Check if array before accessing ?>
                    <small style="display:block;">Claimed by: <strong><?= htmlspecialchars($claim_info['name'] ?? 'N/A') ?></strong></small>
                <?php endif; ?>
            <?php elseif (is_array($claim_info) && $it['status']==='Found'): // Check if array before proceeding ?>
                <p style="margin:0 0 5px;">Claim by: <strong><?= htmlspecialchars($claim_info['name'] ?? 'N/A') ?></strong></p>
                <button type="button" class="btn-secondary btn-fixed-width" onclick="showClaimDetails(JSON.parse(decodeURIComponent('<?= rawurlencode(json_encode($it)) ?>')))">View Proof</button>
                <a href="admin.php?action=approve_claim&id=<?= $it['id'] ?>&status_filter=<?= urlencode($filter_status) ?>" class="btn-primary approve btn-fixed-width" onclick="return confirm('Approve claim for <?= htmlspecialchars($it['title']) ?>?')">Approve</a>
                <a href="admin.php?action=reject_claim&id=<?= $it['id'] ?>&status_filter=<?= urlencode($filter_status) ?>" class="btn-danger reject btn-fixed-width" onclick="return confirm('Reject claim for <?= htmlspecialchars($it['title']) ?>?')">Reject</a>
            <?php else: ?>N/A<?php endif; ?>
        </td>
        <?php endif; ?>
        <td class="action-icons">
            <?php if ($it['status'] === 'Deleted'): // Show Restore button for deleted items ?>
                <a href="admin.php?action=restore_item&id=<?= $it['id'] ?>&status_filter=<?= urlencode($filter_status) ?>" 
                    onclick="return confirm('Are you sure you want to restore this item? It will be set back to status \"Found\".')"
                    class="btn-secondary" style="margin-bottom: 5px; display: block;">Restore Item</a>
                <a href="admin_edit_item.php?id=<?= $it['id'] ?>">View/Edit Item</a>
            <?php elseif ($filter_status === 'History' || $it['status'] === 'Claimed'): // Only View/Edit for History Log and Claimed (since the item is resolved) ?>
                <a href="admin_edit_item.php?id=<?= $it['id'] ?>">View/Edit Item</a>
            <?php else: // Default active view (All, Pending, Found, Lost) ?>
                <a href="admin_edit_item.php?id=<?= $it['id'] ?>">Edit</a>
                <a href="admin.php?action=delete&id=<?= $it['id'] ?>&status_filter=<?= urlencode($filter_status) ?>" onclick="return confirm('Are you sure you want to soft-delete this item? It will be archived in the Deleted Items list.')">Delete</a>
            <?php endif; ?>
        </td>
    </tr>
<?php endforeach; ?>
</tbody>
</table>
</form>

<div id="claimModal" class="modal">
    <div class="modal-content">
        <span class="close">&times;</span>
        <h3 class="modal-title">Claim Review</h3>
        <div class="comparison-container">
            <div id="item-details-panel" class="item-details-panel">
            </div>
            <div id="claim-details-panel" class="claim-details-panel">
            </div>
        </div>
        <div style="margin-top: 20px; text-align: right;">
            <a id="modal-approve-link" href="#" class="btn-primary approve btn-fixed-width">Approve Claim</a>
            <a id="modal-reject-link" href="#" class="btn-danger reject btn-fixed-width" style="margin-left: 10px;">Reject Claim</a>
        </div>
    </div>
</div>
<script>
    document.addEventListener('DOMContentLoaded', function () {
        const modal = document.getElementById("claimModal");
        const closeModal = document.getElementsByClassName("close")[0];
        const itemDetailPanel = document.getElementById('item-details-panel');
        const claimDetailPanel = document.getElementById('claim-details-panel');
        const modalApproveLink = document.getElementById('modal-approve-link');
        const modalRejectLink = document.getElementById('modal-reject-link');
        
        // Modal functions
        closeModal.onclick = function() { modal.style.display = "none"; }
        window.onclick = function(event) {
            if (event.target === modal) {
                modal.style.display = "none";
            }
        }
        
        // Get the current filter for redirecting after action
        const urlParams = new URLSearchParams(window.location.search);
        const currentFilter = urlParams.get('status_filter') || 'All';


        window.showClaimDetails = function(item) {
            // Added check for parse success
            let claimInfo;
            try {
                // Ensure correct decoding of the URL-encoded string
                const decodedClaimerDetails = decodeURIComponent(item.claimer_details);
                claimInfo = JSON.parse(decodedClaimerDetails);
            } catch (e) {
                console.error("Error parsing claimer_details JSON:", e);
                claimInfo = {}; // Fallback to empty object
            }
            
            // 1. Populate Item Details Panel
            let itemContent = `<h4>Original Item Details (ID: ${item.id})</h4>`;
            itemContent += `<p><strong>Title:</strong> ${item.title}</p>`;
            itemContent += `<p><strong>Category:</strong> ${item.category}</p>`;
            itemContent += `<p><strong>Description:</strong> ${item.description.replace(/\n/g, '<br>')}</p>`;
            
            if (item.status === 'Lost' || item.location_lost) { // Use location_lost as a proxy for initial status
                itemContent += `<p><strong>Location Lost:</strong> ${item.location_lost || 'N/A'}</p>`;
                itemContent += `<p><strong>Date Lost:</strong> ${item.date_lost || 'N/A'}</p>`;
                
                // ADDED: Reporter Contact for comparison (if item is Lost)
                itemContent += `<h5 style="margin-top: 20px; border-bottom: 1px solid #eee; padding-bottom: 5px;">Reporter Contact Info</h5>`;
                itemContent += `<p><strong>Name:</strong> ${item.reporter_name || 'N/A'}</p>`;
                itemContent += `<p><strong>Phone:</strong> ${item.phone_number || 'N/A'}</p>`;
                if (item.facebook_link) {
                    itemContent += `<p><strong>Facebook:</strong> <a href="${item.facebook_link}" target="_blank">Link</a></p>`;
                }

            } else {
                itemContent += `<p><strong>Location Found:</strong> ${item.location_found || 'N/A'}</p>`;
                itemContent += `<p><strong>Date Found:</strong> ${item.date_found || 'N/A'}</p>`;
            }

            if (item.photo && item.photo !== 'N/A') {
                // IMPORTANT: The path in the database is relative to the site root (e.g., 'uploads/file.jpg'). 
                // We need to prepend '../' since the script is in the /admin folder relative to the site root.
                const photoPath = item.photo.startsWith('../') ? item.photo : `../${item.photo}`;

                itemContent += `
                    <h5 style="margin-top: 20px; border-bottom: 1px solid #eee; padding-bottom: 5px;">Item Photo</h5>
                    <a href="${photoPath}" target="_blank">
                        <img src="${photoPath}" alt="Original Item Photo" class="modal-item-photo">
                    </a>
                    <small>Click image to view full size.</small>
                `;
            }
            itemDetailPanel.innerHTML = itemContent;


            // 2. Populate Claim Details Panel
            let claimContent = `<h4>Claimant Details & Proof</h4>`;
            claimContent += `<p><strong>Claimant Name:</strong> ${claimInfo.name || 'N/A'}</p>`;
            claimContent += `<p><strong>Claimant ID/Number:</strong> ${claimInfo.id_number || 'N/A'}</p>`;
            claimContent += `<p><strong>Claimant Phone:</strong> ${claimInfo.phone || 'N/A'}</p>`;
            if (claimInfo.facebook_link) {
                claimContent += `<p><strong>Claimant Facebook:</strong> <a href="${claimInfo.facebook_link}" target="_blank">Link</a></p>`;
            }
            claimContent += `<h5 style="margin-top: 20px; border-bottom: 1px solid #eee; padding-bottom: 5px;">Proof Description</h5>`;
            // Check if proof_desc exists before calling replace, use || 'N/A' for the fallback
            const proofDescText = claimInfo.proof_desc || 'N/A';
            claimContent += `<p>${proofDescText.replace(/\n/g, '<br>')}</p>`;

            let proofPhotoPath = claimInfo.proof_photo_path;
            if (proofPhotoPath && proofPhotoPath !== 'N/A') {
                // Prepend '../' because the path is relative from the admin.php file (which is in /admin)
                proofPhotoPath = proofPhotoPath.startsWith('../') ? proofPhotoPath : `../${proofPhotoPath}`;

                // Check if it's an image file (jpg, png, gif, jpeg)
                if (proofPhotoPath.match(/\.(jpe?g|png|gif)$/i)) {
                    claimContent += `
                        <h5 style="margin-top: 20px; border-bottom: 1px solid #eee; padding-bottom: 5px;">Uploaded Proof Photo/Document</h5>
                        <a href="${proofPhotoPath}" target="_blank">
                            <img src="${proofPhotoPath}" alt="Claim Proof" class="claim-proof-photo">
                        </a>
                        <small>Click image to view full size.</small>
                    `;
                } else if (proofPhotoPath.match(/\.pdf$/i)) {
                    claimContent += `
                        <h5 style="margin-top: 20px; border-bottom: 1px solid #eee; padding-bottom: 5px;">Uploaded Proof Photo/Document</h5>
                        <p><a href="${proofPhotoPath}" target="_blank" style="font-weight: bold;">View Attached PDF Proof</a></p>
                    `;
                } else {
                    claimContent += `<p>Proof file attached: <a href="${proofPhotoPath}" target="_blank">View File</a></p>`;
                }
            } else {
                claimContent += '<p>No proof photo/document uploaded.</p>';
            }
            claimDetailPanel.innerHTML = claimContent;


            // 3. Update action links
            modalApproveLink.href = `admin.php?action=approve_claim&id=${item.id}&status_filter=${currentFilter}`;
            modalApproveLink.onclick = () => confirm(`Approve claim for ${item.title}?`);
            
            modalRejectLink.href = `admin.php?action=reject_claim&id=${item.id}&status_filter=${currentFilter}`;
            modalRejectLink.onclick = () => confirm(`Are you sure you want to REJECT the claim for ${item.title}? This will revert the item status to "Found" and permanently clear all submitted claim information.`);

            // 4. Show modal
            modal.style.display = "block"; 
        }
        
        
        // --- Bulk Delete Checkbox Toggle & Submit Button Logic ---
        const deleteToggle = document.getElementById('delete_items_toggle');
        const bulkDeleteSubmit = document.getElementById('bulk_delete_submit');
        const checkboxHeader = document.getElementById('checkbox_header');
        const itemCheckboxes = document.querySelectorAll('.item_checkbox_cell');
        const selectAll = document.getElementById('select_all');
        const individualCheckboxes = document.querySelectorAll('.item_checkbox');
        // const bulkForm = document.getElementById('bulk_delete_form'); // Not strictly needed

        let isDeleteMode = false;
        
        if (deleteToggle) { // Check if the button exists in the current view
            deleteToggle.addEventListener('click', function() {
                isDeleteMode = !isDeleteMode;
                
                if (isDeleteMode) {
                    // Enter Delete Mode
                    deleteToggle.textContent = 'Cancel Delete';
                    deleteToggle.classList.remove('btn-secondary');
                    deleteToggle.classList.add('btn-primary', 'reject');
                    
                    checkboxHeader.style.display = 'table-cell';
                    itemCheckboxes.forEach(cell => cell.style.display = 'table-cell');
                    bulkDeleteSubmit.style.display = 'inline-block';
                } else {
                    // Exit Delete Mode
                    deleteToggle.textContent = 'Delete Items';
                    deleteToggle.classList.remove('btn-primary', 'reject');
                    deleteToggle.classList.add('btn-secondary');
                    
                    checkboxHeader.style.display = 'none';
                    itemCheckboxes.forEach(cell => cell.style.display = 'none');
                    bulkDeleteSubmit.style.display = 'none';
                    bulkDeleteSubmit.disabled = true;

                    // Uncheck all boxes
                    selectAll.checked = false;
                    individualCheckboxes.forEach(checkbox => checkbox.checked = false);
                }
                updateBulkDeleteButton();
            });
        }
        
        // Select All Logic
        if (selectAll) {
            selectAll.addEventListener('change', function() {
                individualCheckboxes.forEach(checkbox => {
                    checkbox.checked = selectAll.checked;
                });
                updateBulkDeleteButton();
            });
        }
        
        // Individual Checkbox Logic
        individualCheckboxes.forEach(checkbox => {
            checkbox.addEventListener('change', updateBulkDeleteButton);
        });
        
        function updateBulkDeleteButton() {
            const checkedCount = Array.from(individualCheckboxes).filter(cb => cb.checked).length;
            if (bulkDeleteSubmit) { // Check if button exists before trying to modify it
                bulkDeleteSubmit.disabled = checkedCount === 0;
                if (checkedCount > 0) {
                    bulkDeleteSubmit.textContent = `Delete Selected (${checkedCount})`;
                } else {
                    bulkDeleteSubmit.textContent = `Delete Selected`;
                }
            }
        }
    
    }); // End DOMContentLoaded
</script>
</main>
</body>
</html>