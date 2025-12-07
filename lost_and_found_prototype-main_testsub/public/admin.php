<?php
require_once __DIR__ . '/../inc/db.php';
require_once __DIR__ . '/../inc/auth.php';
require_login();

// --- Status Filter Logic ---
$filter_status = $_GET['status_filter'] ?? 'All';

$where_clause = '';
$params = [];

if ($filter_status === 'All') {
    // FIX: Exclude 'Claimed' items from the 'All' view
    $where_clause = 'WHERE status != "Claimed"'; 
} elseif ($filter_status === 'Pending') {
    // 1. Pending Claims filter: Found items with claim data
    $where_clause = 'WHERE status = "Found" AND claimer_details IS NOT NULL'; 
} elseif ($filter_status === 'Found') {
    // 2. Found (No Claim) filter: Found items WITHOUT claim data
    $where_clause = 'WHERE status = "Found" AND claimer_details IS NULL';
} elseif ($filter_status !== 'All') {
    // 3. Simple status filter for Lost and Claimed
    $where_clause = 'WHERE status = ?';
    $params[] = $filter_status;
}

// --- Handle Actions: Delete, Approve Claim, Reject Claim, Bulk Delete ---
$action = $_GET['action'] ?? '';
$id = (int)($_GET['id'] ?? 0);
$current_filter_url = ($filter_status !== 'All' ? '?status_filter=' . urlencode($filter_status) : '');
$admin_id = $_SESSION['user']['id'];
$admin_username = $_SESSION['user']['username'];
$log_timestamp = date('Y-m-d H:i:s');

/**
 * Helper function to update the admin_action_log
 * NOTE: This assumes you have added an 'admin_action_log' TEXT column to your 'items' table.
 */
function update_action_log($pdo, $itemId, $actionType, $adminUsername, $logTimestamp) {
    $log_message = "[$logTimestamp] $actionType by Admin: $adminUsername\n";
    // Fetch current log and prepend new message
    $stmt_fetch = $pdo->prepare('SELECT admin_action_log FROM items WHERE id = ?');
    $stmt_fetch->execute([$itemId]);
    $current_log = $stmt_fetch->fetchColumn() ?? '';
    
    $new_log = $log_message . $current_log;
    
    $stmt_update = $pdo->prepare('UPDATE items SET admin_action_log = ? WHERE id = ?');
    $stmt_update->execute([$new_log, $itemId]);
}

// Single Item Deletion
if ($action === 'delete' && $id > 0 && $_SERVER['REQUEST_METHOD'] === 'GET') {
    $pdo->prepare('DELETE FROM items WHERE id = ?')->execute([$id]);
    header('Location: admin.php' . $current_filter_url);
    exit;
}

// Approve Claim Action
if ($action === 'approve_claim' && $id > 0) {
    // Set status to "Claimed" and set the approving admin's ID
    $stmt = $pdo->prepare('UPDATE items SET status = "Claimed", claimed_by = ? WHERE id = ?');
    $stmt->execute([$admin_id, $id]);
    
    // Log the action
    update_action_log($pdo, $id, 'Claim Approved', $admin_username, $log_timestamp);
    
    header('Location: admin.php' . $current_filter_url);
    exit;
}

// REJECT CLAIM ACTION (NEW)
if ($action === 'reject_claim' && $id > 0) {
    // Revert status to 'Found', clear claimed_by and claimer_details
    $stmt = $pdo->prepare('UPDATE items SET status = "Found", claimed_by = NULL, claimer_details = NULL WHERE id = ?');
    $stmt->execute([$id]);
    
    // Log the action
    update_action_log($pdo, $id, 'Claim Rejected', $admin_username, $log_timestamp);
    
    header('Location: admin.php' . $current_filter_url);
    exit;
}

// Bulk Delete
$bulk_delete_error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'bulk_delete') {
    $selected_ids = $_POST['selected_items'] ?? [];
    if (!empty($selected_ids) && is_array($selected_ids)) {
        $safe_ids = array_map('intval', $selected_ids);
        $placeholders = implode(',', array_fill(0, count($safe_ids), '?'));
        $stmt = $pdo->prepare("DELETE FROM items WHERE id IN ($placeholders)");
        $stmt->execute($safe_ids);
        header('Location: admin.php' . $current_filter_url);
        exit;
    } else {
        $bulk_delete_error = 'No items selected for deletion.';
    }
}

// Fetch all items based on filter, including claimer_details and admin_action_log
$stmt = $pdo->prepare("SELECT id, title, category, description, location_lost, location_found, date_lost, date_found, photo, status, claimed_by, created_at, claimer_details, admin_action_log FROM items $where_clause ORDER BY created_at DESC");
$stmt->execute($params); 
$items = $stmt->fetchAll();

// Count Pending Claim Requests for Notification
// Only count 'Found' items that have claimer_details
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
// Condition updated to include 'Pending' to always show columns when reviewing claims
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
.btn-primary, .btn-danger, .btn-secondary, button.btn-secondary { /* Added button.btn-secondary */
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
.data-table td:nth-child(10) {
    /* NEW: Use Flexbox to align content vertically and center horizontally */
    display: flex;
    flex-direction: column; /* Stack the elements vertically */
    align-items: center; /* Center horizontally */
    justify-content: center;
    height: 100%; 
    padding: 10px 0; 
}

/* 1. Reset margins on the top text/name (Claim by: Urvin) */
.data-table td:nth-child(10) p {
    margin: 0 0 10px 0 !important; 
}

/* 2. Style all three buttons to stack and have space between them */
.data-table td:nth-child(10) button, 
.data-table td:nth-child(10) a.btn-fixed-width {
    margin-bottom: 5px; 
    margin-right: 0 !important; 
    margin-left: 0 !important;
}

/* Remove margin from the very last button (Reject) to avoid excess space */
.data-table td:nth-child(10) a.btn-fixed-width:last-child {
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
</style>
</head>

<body class="<?= htmlspecialchars($theme_class) ?>">
<header class="navbar">
    <div class="header-main-row">
        <h1 class="logo">Lost & Found Central</h1>
        <div class="header-utility">
            <a href="logout.php" class="btn-secondary">Logout</a>
            <button id="theme-toggle" class="btn-toggle icon-button" aria-label="Toggle Dark Mode">
                <i class="fas fa-sun theme-icon"></i>
            </button>
        </div>
    </div>
</header>

<main class="container">
<h2>Admin Dashboard <?= $filter_status==='Pending'?' | Pending Claims':'' ?></h2>

<?php if ($pending_claims_count>0): ?>
    <div class="claim-notification">
        🚨 You have <strong><?= $pending_claims_count ?></strong> new claim requests pending review!
        <a href="admin.php?status_filter=Pending" style="color:#007bff;margin-left:10px;">Review Pending Claims</a>
    </div>
<?php endif; ?>

<?php if ($bulk_delete_error): ?><p class="error-message"><?= htmlspecialchars($bulk_delete_error) ?></p><?php endif; ?>

<div class="filter-links">
    <strong>Filter Status:</strong>
    <a href="admin.php" class="<?= $filter_status==='All'?'active':'' ?>">All (Excluding Claimed)</a>
    <a href="admin.php?status_filter=Pending" class="<?= $filter_status==='Pending'?'active':'' ?>">Pending Claims (<?= $pending_claims_count ?>)</a>
    <a href="admin.php?status_filter=Found" class="<?= $filter_status==='Found'?'active':'' ?>">Found (No Claim)</a>
    <a href="admin.php?status_filter=Lost" class="<?= $filter_status==='Lost'?'active':'' ?>">Lost</a>
    <a href="admin.php?status_filter=Claimed" class="<?= $filter_status==='Claimed'?'active':'' ?>">Claimed (Processed)</a>
</div>

<form method="POST" action="admin.php?status_filter=<?= urlencode($filter_status) ?>" id="bulk_delete_form">
<input type="hidden" name="action" value="bulk_delete">
<p style="display:flex;align-items:center;gap:15px;">
    <a href="admin_add_item.php" class="btn-primary">Add Item</a>
    <button type="button" class="btn-secondary" id="delete_items_toggle">Delete Items</button>
    <button type="submit" class="btn-danger reject" id="bulk_delete_submit" disabled style="display:none;">Delete Selected</button>
</p>

<table class="data-table">
<thead>
  <tr>
    <th id="checkbox_header" style="display:none;"><input type="checkbox" id="select_all"></th>
    <th>ID</th>
    <th>Item</th>
    <th>Category</th>
    <th>Description</th>
    <th>Location</th>
    <th>Date</th>
    <th>Photo</th>
    <th>Status</th>
    <?php if ($show_claim_columns): ?><th>Claim</th><?php endif; ?>
    <th class="action-icons">Actions</th>
  </tr>
</thead>
<tbody>
<?php foreach ($items as $it):
    $claim_info = $it['claimer_details'] ? json_decode($it['claimer_details'],true) : null;
    $row_class  = ($claim_info && $it['status']==='Found') ? 'row-pending-claim' : '';
?>
    <tr id="item_<?= $it['id'] ?>" class="<?= $row_class ?>">
        <td class="item_checkbox_cell" style="display:none;"><input type="checkbox" name="selected_items[]" value="<?= $it['id'] ?>" class="item_checkbox"></td>
        <td><?= $it['id'] ?></td>
        <td><?= htmlspecialchars($it['title'] ?: 'N/A') ?></td>
        <td><?= htmlspecialchars($it['category'] ?: 'N/A') ?></td>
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
            <?php if (!empty($it['admin_action_log'])): ?>
                <div class="action-log"><strong>Log:</strong><br><?= nl2br(htmlspecialchars($it['admin_action_log'])) ?></div>
            <?php endif; ?>
        </td>
        <?php if ($show_claim_columns): ?>
        <td>
            <?php if ($it['status']==='Claimed'): ?>
                <span style="color:green;font-weight:bold;">CLAIM APPROVED</span>
                <?php if ($claim_info): ?>
                    <small style="display:block;">Claimed by: <strong><?= htmlspecialchars($claim_info['name'] ?? 'N/A') ?></strong></small>
                <?php endif; ?>
            <?php elseif ($claim_info && $it['status']==='Found'): ?>
                <p style="margin:0 0 5px;">Claim by: <strong><?= htmlspecialchars($claim_info['name'] ?? 'N/A') ?></strong></p>
                <button type="button" class="btn-secondary btn-fixed-width" onclick="showClaimDetails(<?= htmlspecialchars(json_encode($it), ENT_QUOTES, 'UTF-8') ?>)">View Proof</button>
                <a href="admin.php?action=approve_claim&id=<?= $it['id'] ?>&status_filter=<?= urlencode($filter_status) ?>" class="btn-primary approve btn-fixed-width" onclick="return confirm('Approve claim for <?= htmlspecialchars($it['title']) ?>?')">Approve</a>
                <a href="admin.php?action=reject_claim&id=<?= $it['id'] ?>&status_filter=<?= urlencode($filter_status) ?>" class="btn-danger reject btn-fixed-width" onclick="return confirm('Reject claim for <?= htmlspecialchars($it['title']) ?>?')">Reject</a>
                <?php else: ?>N/A<?php endif; ?>
        </td>
        <?php endif; ?>
        <td class="action-icons">
            <a href="admin_edit_item.php?id=<?= $it['id'] ?>">Edit</a>
            <a href="admin.php?action=delete&id=<?= $it['id'] ?>&status_filter=<?= urlencode($filter_status) ?>" onclick="return confirm('Delete item?')">Delete</a>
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
    // --- Bulk Delete Checkbox Toggle & Submit Button Logic ---
    document.addEventListener('DOMContentLoaded', function() {
        const toggleButton = document.getElementById('delete_items_toggle');
        const bulkDeleteSubmit = document.getElementById('bulk_delete_submit');
        const checkboxHeader = document.getElementById('checkbox_header');
        const checkboxCells = document.querySelectorAll('.item_checkbox_cell');
        const selectAllCheckbox = document.getElementById('select_all');
        const itemCheckboxes = document.querySelectorAll('.item_checkbox');
        let deleteModeActive = false;

        function updateDeleteButtonState() {
            const anyChecked = Array.from(itemCheckboxes).some(cb => cb.checked);
            bulkDeleteSubmit.disabled = !anyChecked;
            // Show the submit button only if delete mode is active AND items are checked
            bulkDeleteSubmit.style.display = deleteModeActive && anyChecked ? 'inline-block' : 'none';
            // Update button text
            bulkDeleteSubmit.textContent = `Delete Selected (${Array.from(itemCheckboxes).filter(cb => cb.checked).length})`;
        }

        toggleButton.addEventListener('click', function() {
            deleteModeActive = !deleteModeActive;
            
            // Determine the display style: 'table-cell' for visible, 'none' for hidden
            const displayStyle = deleteModeActive ? 'table-cell' : 'none';
            
            // Toggle visibility of the checkbox column header and cells
            checkboxHeader.style.display = displayStyle;

            checkboxCells.forEach(cell => {
                cell.style.display = displayStyle;
            });

            // Update the toggle button text and style
            if (deleteModeActive) {
                toggleButton.textContent = 'Cancel Delete';
                toggleButton.classList.remove('btn-secondary');
                toggleButton.classList.add('btn-warning');
            } else {
                toggleButton.textContent = 'Delete Items';
                toggleButton.classList.remove('btn-warning');
                toggleButton.classList.add('btn-secondary');
                
                // Uncheck all boxes and hide the submit button when canceling
                selectAllCheckbox.checked = false;
                itemCheckboxes.forEach(cb => cb.checked = false);
                bulkDeleteSubmit.style.display = 'none';
            }
            
            // Update the submit button state (it will hide itself if deleteModeActive is false)
            updateDeleteButtonState();
        });

        // Event listener for 'select all' checkbox
        selectAllCheckbox.addEventListener('change', function() {
            itemCheckboxes.forEach(cb => cb.checked = selectAllCheckbox.checked);
            updateDeleteButtonState();
        });

        // Event listener for individual item checkboxes
        itemCheckboxes.forEach(cb => {
            cb.addEventListener('change', function() {
                // If any individual box is unchecked, uncheck select all
                if (!this.checked) {
                    selectAllCheckbox.checked = false;
                } 
                // If all are checked, check select all
                if (Array.from(itemCheckboxes).every(c => c.checked)) {
                    selectAllCheckbox.checked = true;
                }

                updateDeleteButtonState();
            });
        });
        
        // Prevent form submission if in delete mode but no items are selected (optional, extra guard)
        document.getElementById('bulk_delete_form').addEventListener('submit', function(e) {
            if (deleteModeActive && bulkDeleteSubmit.disabled) {
                e.preventDefault();
                alert('Please select at least one item to delete.');
            }
            // Add confirmation for bulk delete
            if (deleteModeActive && !bulkDeleteSubmit.disabled) {
                 if (!confirm('Are you sure you want to permanently delete the selected items?')) {
                     e.preventDefault();
                 }
            }
        });

    // --- Claim Modal Logic ---
    const modal = document.getElementById('claimModal');
    const closeButton = document.querySelector('#claimModal .close');
    const itemDetailPanel = document.getElementById('item-details-panel');
    const claimDetailPanel = document.getElementById('claim-details-panel');
    const modalApproveLink = document.getElementById('modal-approve-link');
    const modalRejectLink = document.getElementById('modal-reject-link');
    const currentFilter = '<?= urlencode($filter_status) ?>';

    // Close the modal when the user clicks on (x)
    closeButton.onclick = function() {
        modal.style.display = "none";
    }

    // Close the modal when the user clicks anywhere outside of the modal
    window.onclick = function(event) {
        if (event.target == modal) {
            modal.style.display = "none";
        }
    }

    window.showClaimDetails = function(item) {
        const claimInfo = item.claimer_details ? JSON.parse(item.claimer_details) : {};
        
        // 1. Populate the title
        document.querySelector('#claimModal .modal-title').textContent = 'Claim Review for: ' + item.title;
        
        // --- Left Panel: Found Item Details ---
        let itemContent = `
            <h4>Found Item Details (Item ID: ${item.id})</h4>
            <p><strong>Title:</strong> ${item.title}</p>
            <p><strong>Category:</strong> ${item.category}</p>
            <p><strong>Location Found:</strong> ${item.location_found}</p>
            <p><strong>Date Found:</strong> ${item.date_found}</p>
            <h4>Description:</h4>
            <p>${item.description.replace(/\n/g, '<br>')}</p>
        `;

        if (item.photo && item.photo !== 'N/A') {
            const photoPath = '../' + item.photo;
            itemContent += `
                <h4>Found Item Photo:</h4>
                <a href="${photoPath}" target="_blank">
                    <img src="${photoPath}" alt="Found Item Photo" class="modal-item-photo">
                </a>
            `;
        } else {
            itemContent += '<p>No item photo uploaded.</p>';
        }
        itemDetailPanel.innerHTML = itemContent;

        // --- Right Panel: Claim Proof Details ---
        let claimContent = `
            <h4>Claimer Details</h4>
            <p><strong>Claimer Name:</strong> ${claimInfo.name || 'N/A'}</p>
            <p><strong>Contact/ID:</strong> ${claimInfo.id_number || 'N/A'}</p>
            <h4>Proof of Ownership Description:</h4>
            <p>${claimInfo.proof_desc ? claimInfo.proof_desc.replace(/\n/g, '<br>') : 'No description provided.'}</p>
        `;

        if (claimInfo.proof_photo && claimInfo.proof_photo !== 'N/A') {
            const photoPath = '../' + claimInfo.proof_photo;
            claimContent += `
                <h4>Uploaded Proof Photo/Document:</h4>
                <a href="${photoPath}" target="_blank">
                    <img src="${photoPath}" alt="Claim Proof" class="claim-proof-photo">
                </a>
                <small>Click image to view full size/document.</small>
            `;
        } else {
            claimContent += '<p>No proof photo/document uploaded.</p>';
        }
        claimDetailPanel.innerHTML = claimContent;


        // 3. Update action links
        modalApproveLink.href = `admin.php?action=approve_claim&id=${item.id}&status_filter=${currentFilter}`;
        modalApproveLink.onclick = () => confirm(`Approve claim for ${item.title}?`);
        
        // Ensure the reject button in the modal has the confirmation prompt
        modalRejectLink.href = `admin.php?action=reject_claim&id=${item.id}&status_filter=${currentFilter}`;
        modalRejectLink.onclick = () => confirm(`Are you sure you want to REJECT the claim for ${item.title}? This will revert the item status to "Found" and permanently clear all submitted claim information.`);

        // 4. Show modal
        modal.style.display = "block"; 
    }
    
    }); // End DOMContentLoaded
</script>
</main>
</body>
</html>