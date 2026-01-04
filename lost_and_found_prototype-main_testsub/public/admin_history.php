<?php
require_once __DIR__ . '/../inc/db.php';
require_once __DIR__ . '/../inc/auth.php';
require_login();

// Fetch all items including history/logs
$stmt = $pdo->prepare("
    SELECT id, title, category, description, location_lost, date_lost, location_found, date_found, photo, status, admin_action_log, created_at, found_by_name, reporter_name
    FROM items
    ORDER BY created_at DESC
");
$stmt->execute();
$items = $stmt->fetchAll(PDO::FETCH_ASSOC);

$theme_class = $_COOKIE['theme_mode'] ?? 'light-mode';
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>History Log</title>
    <link rel="stylesheet" href="../styles/style.css">
    <style>
        table { width: 100%; border-collapse: collapse; }
        th, td { border: 1px solid #ddd; padding: 8px; vertical-align: top; }
        th { background-color: #f2f2f2; text-align: left; }
        img { max-width: 100px; height: auto; }
        .nowrap { white-space: nowrap; }
    </style>
</head>
<body class="<?= htmlspecialchars($theme_class) ?>">
<header class="navbar">
    <div class="header-main-row">
        <h1 class="logo">Lost & Found Central - History</h1>
        <div class="header-utility">
            <a href="admin.php" class="btn-secondary">Back to Dashboard</a>
        </div>
    </div>
</header>

<main class="container">
    <h2>History of Activities</h2>

    <?php if (empty($items)): ?>
        <p>No activity history available.</p>
    <?php else: ?>
        <table>
            <thead>
                <tr>
                    <th>ID</th>
                    <th>Item Name</th>
                    <th>Category</th>
                    <th>Description</th>
                    <th>Location & Date</th>
                    <th>Finder / Reporter</th>
                    <th>Photo</th>
                    <th>Status</th>
                    <th>Admin Actions</th>
                    <th class="nowrap">Date Added / Edited</th>
                    <th class="nowrap">Date Deleted / Restored</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($items as $item): ?>
                    <?php
                    // Initialize deleted/restored timestamps
                    $deleted_at = '-';
                    $restored_at = '-';

                    $logs = explode("\n", $item['admin_action_log'] ?? '');
                    $admin_actions_display = '';
                    foreach ($logs as $log_line) {
                        $log_line = trim($log_line);
                        if (empty($log_line)) continue;

                        // Check for Deleted / Restored action in log line
                        if (strpos($log_line, 'Item Deleted') !== false) {
                            $deleted_at = htmlspecialchars(substr($log_line, 1, 19));
                        }
                        if (strpos($log_line, 'Item Restored') !== false) {
                            $restored_at = htmlspecialchars(substr($log_line, 1, 19));
                        }

                        $admin_actions_display .= htmlspecialchars($log_line) . '<br>';
                    }

                    // Determine location & date
                    $location_date = '';
                    if ($item['status'] === 'Lost') {
                        $location_date = "Lost at: " . htmlspecialchars($item['location_lost']) . "<br>Date: " . htmlspecialchars($item['date_lost']);
                    } elseif ($item['status'] === 'Found') {
                        $location_date = "Found at: " . htmlspecialchars($item['location_found']) . "<br>Date: " . htmlspecialchars($item['date_found']);
                    }
                    ?>
                    <tr>
                        <td><?= htmlspecialchars($item['id']) ?></td>
                        <td><?= htmlspecialchars($item['title']) ?></td>
                        <td><?= htmlspecialchars($item['category']) ?></td>
                        <td><?= nl2br(htmlspecialchars($item['description'])) ?></td>
                        <td><?= $location_date ?></td>
                        <td>
                            <?= htmlspecialchars($item['found_by_name'] ?? '-') ?>
                            <?php if ($item['reporter_name'] ?? false): ?>
                                <br>Reporter: <?= htmlspecialchars($item['reporter_name']) ?>
                            <?php endif; ?>
                        </td>
                        <td>
                            <?php if (!empty($item['photo']) && file_exists(__DIR__ . '/../' . $item['photo'])): ?>
                                <img src="../<?= htmlspecialchars($item['photo']) ?>" alt="Item Photo">
                            <?php else: ?>
                                N/A
                            <?php endif; ?>
                        </td>
                        <td><?= htmlspecialchars($item['status']) ?></td>
                        <td><?= $admin_actions_display ?></td>
                        <td class="nowrap"><?= htmlspecialchars($item['created_at']) ?></td>
                        <td class="nowrap"><?= $deleted_at ?> / <?= $restored_at ?></td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    <?php endif; ?>
</main>
</body>
</html>
