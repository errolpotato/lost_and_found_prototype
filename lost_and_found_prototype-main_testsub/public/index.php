<?php
require_once __DIR__ . '/../inc/db.php';
require_once __DIR__ . '/../inc/auth.php';

// --- Search Filter Logic (RESTORED & IMPROVED) ---
$search_term = $_GET['search'] ?? '';

// Start the base filter to exclude 'Deleted' items from the public listing
$where_conditions = ['status != "Deleted"'];
$params = [];

if (!empty($search_term)) {
    $search_pattern = '%' . $search_term . '%';
    // Search across title, description, category, and location fields
    $search_conditions = 'title LIKE ? OR description LIKE ? OR category LIKE ? OR location_found LIKE ? OR location_lost LIKE ?';
    
    // Add search conditions, wrapped in parentheses for proper SQL logic
    $where_conditions[] = '(' . $search_conditions . ')';
    
    // Add parameters for the search conditions
    $params = [$search_pattern, $search_pattern, $search_pattern, $search_pattern, $search_pattern];
}

// Combine all conditions: e.g., 'WHERE status != "Deleted" AND (title LIKE ? OR ...)'
$where_clause = 'WHERE ' . implode(' AND ', $where_conditions);

// Fetch all items, ordered by most recent first, applying search filter
$sql = 'SELECT * FROM items ' . $where_clause . ' ORDER BY created_at DESC';
$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$items = $stmt->fetchAll();

// NEW CODE START: Quarterly Report Function and Call

/**
 * Fetches the count of Lost, Found, and CLAIMED items, grouped by year and quarter.
 * * @param PDO $pdo The PDO database connection object.
 * @return array The quarterly report data.
 */
function get_quarterly_item_reports(PDO $pdo): array {
    // The CEIL(MONTH(created_at) / 3) formula calculates the quarter number (1, 2, 3, or 4).
    $sql = "
        SELECT
            YEAR(created_at) AS report_year,
            CEIL(MONTH(created_at) / 3) AS report_quarter,
            COUNT(id) AS total_reports,
            -- Count reports based on which location field was initially populated
            SUM(CASE WHEN location_lost IS NOT NULL AND location_lost != '' THEN 1 ELSE 0 END) AS lost_reports,
            SUM(CASE WHEN location_found IS NOT NULL AND location_found != '' THEN 1 ELSE 0 END) AS found_reports,
            -- NEW: Count reports where the item status is 'Claimed'
            SUM(CASE WHEN status = 'Claimed' THEN 1 ELSE 0 END) AS claimed_reports
        FROM 
            items
        -- Removed WHERE status != 'Deleted' so the activity log includes all submitted reports
        GROUP BY 
            report_year, report_quarter
        ORDER BY 
            report_year DESC, report_quarter DESC
    ";

    $stmt = $pdo->prepare($sql);
    $stmt->execute();
    return $stmt->fetchAll(PDO::FETCH_ASSOC);
}

// Generate the report data
$quarterly_data = get_quarterly_item_reports($pdo);

// NEW CODE END: Quarterly Report Function and Call

// Set theme class from cookie or default to light-mode
$theme_class = $_COOKIE['theme_mode'] ?? 'light-mode';
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>Lost & Found Central</title>

    <link rel="stylesheet" href="../styles/style.css">
    
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css " integrity="sha512-DTOQO9RWCH3ppGqcWaEA1BIZOC6xxalwEsw9c2QQeAIftl+Vegovlnee1c9QX4TctnWMn13TZye+giMm8e2LwA==" crossorigin="anonymous" referrerpolicy="no-referrer" />

    <link rel="icon" href="favicon.ico">
    <link rel="manifest" href="manifest.json">
    <meta name="theme-color" content="#1e88e5">

    <script src="../js/theme-toggle.js" defer></script>
</head>
<body class="<?= htmlspecialchars($theme_class) ?>">
    
    <header class="navbar">
        
        <div class="header-main-row">
            <h1 class="logo">Lost & Found Central</h1>
            
            <form action="index.php" method="GET" class="search-form-container">
                <input type="text" name="search" placeholder="Search for items..." value="<?= htmlspecialchars($search_term) ?>" class="search-input">
                <button type="submit" class="btn-primary search-button">Search</button>
            </form>
            
            <div class="header-utility">
                
                <?php if (is_logged_in()): ?>
                    <a href="admin.php" class="btn-secondary">Admin Dashboard</a>
                    <a href="logout.php" class="btn-secondary">Logout</a>
                <?php else: ?>
                    <a href="login.php" class="btn-secondary">Admin Login</a>
                <?php endif; ?>
                
                <button id="theme-toggle" class="btn-toggle icon-button" type="button" aria-label="Toggle Dark Mode">
                    <i class="fas fa-sun theme-icon"></i>
                </button>
            </div>
        </div>
        
    </header>
    
    <main class="container">
        
        <section style="margin-bottom: 30px; padding: 20px; border: 1px solid #ccc; border-radius: 5px; background-color: var(--card-bg-color);">
            <h2 style="margin-top: 0; border-bottom: 2px solid var(--primary-color); padding-bottom: 10px;">Activity Report</h2>
            
            <?php if (empty($quarterly_data)): ?>
                <p>No item reports found in the database yet.</p>
            <?php else: ?>
                <table style="width: 100%; border-collapse: collapse; text-align: left; margin-top: 15px;">
                    <thead>
                        <tr style="background-color: var(--secondary-color); color: white;">
                            <th style="padding: 10px; border: 1px solid #ddd; color: #000000ff">Period Date Range</th> 
                            <th style="padding: 10px; border: 1px solid #ddd; color: #000000ff">Total Reports</th>
                            <th style="padding: 10px; border: 1px solid #ddd; color: #a90707ff;">Lost Items</th>
                            <th style="padding: 10px; border: 1px solid #ddd; color: #1ea606ff;">Found Items</th>
                            <th style="padding: 10px; border: 1px solid #ddd; color: #3333ffff;">Claimed Items</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($quarterly_data as $row): ?>
                            <?php
                                // NEW CODE: Calculate start and end dates from Year and Quarter
                                $quarter = (int)$row['report_quarter'];
                                $year = (int)$row['report_year'];
                                
                                // Calculate the starting month of the quarter (1, 4, 7, or 10)
                                $start_month = (($quarter - 1) * 3) + 1;
                                
                                // Create DateTime object for the start of the quarter
                                // Use 'Y-n-j' format (Year-Month-Day)
                                $start_date = DateTime::createFromFormat('Y-n-j', "$year-$start_month-1");
                                
                                // Clone the start date to calculate the end date
                                $end_date = clone $start_date;
                                // Add 3 months, then subtract 1 day to get the last day of the quarter
                                $end_date->modify('+3 months -1 day');
                                
                                // Format the date range for display
                                $date_range_display = $start_date->format('M j, Y') . ' - ' . $end_date->format('M j, Y');
                            ?>
                            <tr style="border-bottom: 1px solid #eee;">
                                <td style="padding: 10px; border: 1px solid #ddd; font-weight: bold;">
                                    <?= $date_range_display ?>
                                </td>
                                <td style="padding: 10px; border: 1px solid #ddd;">
                                    <?= htmlspecialchars($row['total_reports']) ?>
                                </td>
                                <td style="padding: 10px; border: 1px solid #ddd; color: var(--danger-color); font-weight: 600;">
                                    <?= htmlspecialchars($row['lost_reports']) ?>
                                </td>
                                <td style="padding: 10px; border: 1px solid #ddd; color: var(--success-color); font-weight: 600;">
                                    <?= htmlspecialchars($row['found_reports']) ?>
                                </td>
                                <td style="padding: 10px; border: 1px solid #ddd; color: #3333ffff; font-weight: 600;">
                                    <?= htmlspecialchars($row['claimed_reports']) ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            <?php endif; ?>
            <p style="margin-top: 15px; font-size: 0.9em; color: var(--text-secondary-color);">
        </section>
        <div class="cta-buttons">
            <a href="add_item.php?status=Lost" class="btn-primary btn-cta">Report LOST Item</a>
            <a href="add_item.php?status=Found" class="btn-secondary btn-cta">Report FOUND Item</a>
        </div>
        
        <h2>
            <?php if (!empty($search_term)): ?>
                Search Results for "<?= htmlspecialchars($search_term) ?>"
            <?php else: ?>
                Recently Reported Items
            <?php endif; ?>
        </h2>

        <?php if (count($items) === 0): ?>
            <div class="empty">
                <svg width="120" height="120" viewBox="0 0 24 24" fill="none" stroke="var(--color-primary)" stroke-width="2">
                    <circle cx="12" cy="12" r="10"></circle>
                    <path d="M12 7v5l3 3"></path>
                    <line x1="12" y1="2" x2="12" y2="7"></line>
                </svg>
                <p>
                    <?php if (!empty($search_term)): ?>
                        No items found matching your search.
                    <?php else: ?>
                        No items recorded yet – be the first to report!
                    <?php endif; ?>
                </p>
            </div>
        <?php else: ?>
            
            <div class="item-grid">
                <?php foreach ($items as $it): ?>
                    
                    <div class="item-card card"> 
                        
                        <?php 
                        // Show uploaded photo if exists
                        if ($it['photo'] && $it['photo'] !== 'N/A' && file_exists(__DIR__ . '/../' . $it['photo'])): ?>
                            <img src="<?=htmlspecialchars('../' . $it['photo'])?>" alt="<?=htmlspecialchars($it['title'])?>" class="item-photo" loading="lazy">
                        <?php else: ?>
                            <div class="item-photo placeholder-photo">No Image</div>
                        <?php endif; ?>

                        <div class="item-details">
                            <h3 class="item-title"><?=htmlspecialchars($it['title'])?></h3>
                            
                            <span class="tag tag-category"><?=htmlspecialchars($it['category'])?></span>
                            <span class="tag status-<?= strtolower($it['status']) ?>"><?=htmlspecialchars($it['status'])?></span>
                            
                            <div class="item-meta">
                                <p class="description"><?=nl2br(htmlspecialchars(substr($it['description'], 0, 70) . (strlen($it['description']) > 70 ? '...' : '')))?></p>
                                
                                <?php if ($it['status'] === 'Lost'): ?>
                                    <p>Location Lost: <strong><?=htmlspecialchars($it['location_lost'])?></strong></p>
                                    <p class="date">Date Lost: <?=htmlspecialchars($it['date_lost'])?></p>
                                <?php else: ?>
                                    <p>Location Found: <strong><?=htmlspecialchars($it['location_found'])?></strong></p>
                                    <p class="date">Date Found: <?=htmlspecialchars($it['date_found'])?></p>
                                <?php endif; ?>
                            </div>

                            <?php if ($it['status'] === 'Found'): ?>
                                <a href="claim.php?item_id=<?= $it['id'] ?>" class="btn-primary btn-small item-claim-btn">Claim This Item</a>
                            <?php else: ?>
                                <p class="contact-info">Contact Admin for Lost Item details.</p>
                            <?php endif; ?>

                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </main>

    <button id="backToTop" aria-label="Back to top">↑</button>
    <script src="../js/theme-toggle.js" defer></script>
</body>
</html>