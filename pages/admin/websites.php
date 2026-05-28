<?php
require_once '../../config/database.php';
require_once '../../includes/functions.php';
requireBusinessOwner();

$adminId = getAdminId();
$db = new Database();
$conn = $db->getConnection();

$message = '';
$messageType = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = sanitize($_POST['action'] ?? '');
    
    if ($action === 'add_website') {
        $websiteName = sanitize($_POST['website_name'] ?? '');
        $websiteUrl = sanitize($_POST['website_url'] ?? '');
        $trackPageviews = isset($_POST['track_pageviews']) ? 1 : 0;
        $trackClicks = isset($_POST['track_clicks']) ? 1 : 0;
        $trackForms = isset($_POST['track_forms']) ? 1 : 0;
        $trackEcommerce = isset($_POST['track_ecommerce']) ? 1 : 0;
        $captureEmailPopup = isset($_POST['capture_email_popup']) ? 1 : 0;
        
        if (empty($websiteName) || empty($websiteUrl)) {
            $message = 'Website name and URL are required';
            $messageType = 'error';
        } else {
            $trackingCode = generateToken(16);
            $stmt = $conn->prepare("
                INSERT INTO websites
                    (admin_id, website_name, website_url, tracking_code, track_pageviews, track_clicks, track_forms, track_ecommerce, capture_email_popup)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)
            ");
            $stmt->bind_param("isssiiiii", $adminId, $websiteName, $websiteUrl, $trackingCode, $trackPageviews, $trackClicks, $trackForms, $trackEcommerce, $captureEmailPopup);
            
            if ($stmt->execute()) {
                $message = 'Website added successfully';
                $messageType = 'success';
            } else {
                $message = 'Failed to add website';
                $messageType = 'error';
            }
        }
    } elseif ($action === 'delete_website') {
        $websiteId = (int)$_POST['website_id'];
        $stmt = $conn->prepare("DELETE FROM websites WHERE id = ? AND admin_id = ?");
        $stmt->bind_param("ii", $websiteId, $adminId);
        
        if ($stmt->execute()) {
            $message = 'Website deleted successfully';
            $messageType = 'success';
        }
    } elseif ($action === 'toggle_status') {
        $websiteId = (int)$_POST['website_id'];
        $currentStatus = sanitize($_POST['current_status']);
        $newStatus = $currentStatus === 'active' ? 'inactive' : 'active';
        
        $stmt = $conn->prepare("UPDATE websites SET status = ? WHERE id = ? AND admin_id = ?");
        $stmt->bind_param("sii", $newStatus, $websiteId, $adminId);
        $stmt->execute();
    } elseif ($action === 'update_tracking') {
        $websiteId = (int)$_POST['website_id'];
        $trackPageviews = isset($_POST['track_pageviews']) ? 1 : 0;
        $trackClicks = isset($_POST['track_clicks']) ? 1 : 0;
        $trackForms = isset($_POST['track_forms']) ? 1 : 0;
        $trackEcommerce = isset($_POST['track_ecommerce']) ? 1 : 0;
        $captureEmailPopup = isset($_POST['capture_email_popup']) ? 1 : 0;

        $stmt = $conn->prepare("
            UPDATE websites
            SET track_pageviews = ?, track_clicks = ?, track_forms = ?, track_ecommerce = ?, capture_email_popup = ?
            WHERE id = ? AND admin_id = ?
        ");
        $stmt->bind_param("iiiiiii", $trackPageviews, $trackClicks, $trackForms, $trackEcommerce, $captureEmailPopup, $websiteId, $adminId);
        if ($stmt->execute()) {
            $message = 'Tracking preferences updated';
            $messageType = 'success';
        }
    }
}

$websitesResult = $conn->query("
    SELECT
        w.*,
        COUNT(DISTINCT c.id) as customers_count,
        COUNT(be.id) as total_events,
        SUM(CASE WHEN DATE(be.created_at) = CURDATE() THEN 1 ELSE 0 END) as events_today,
        MAX(be.created_at) as last_event_at
    FROM websites w
    LEFT JOIN customers c ON w.id = c.website_id
    LEFT JOIN behavior_events be ON w.id = be.website_id
    WHERE w.admin_id = $adminId
    GROUP BY w.id
    ORDER BY w.created_at DESC
");
$websites = [];
$summary = [
    'total' => 0,
    'active' => 0,
    'customers' => 0,
    'events_today' => 0
];
while ($row = $websitesResult->fetch_assoc()) {
    $websites[] = $row;
    $summary['total']++;
    if ($row['status'] === 'active') $summary['active']++;
    $summary['customers'] += (int)$row['customers_count'];
    $summary['events_today'] += (int)$row['events_today'];
}
$trackingModals = '';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Websites - Customer Retention System</title>
    <link rel="stylesheet" href="../../assets/css/style.css">
    <style>
        .websites-toolbar {
            display: flex;
            justify-content: space-between;
            align-items: flex-start;
            gap: 20px;
            margin-bottom: 24px;
        }
        .page-kicker {
            color: #666;
            margin-top: 6px;
        }
        .website-table-wrap {
            overflow-x: auto;
        }
        .website-name {
            font-weight: 700;
            margin-bottom: 6px;
        }
        .website-id {
            color: #777;
            font-size: 12px;
        }
        .tracking-code-wrap {
            display: flex;
            align-items: center;
            gap: 8px;
        }
        .tracking-code-wrap code {
            background: #f4f7fb;
            border: 1px solid #e4e8ef;
            border-radius: 6px;
            color: #263238;
            display: inline-block;
            max-width: 190px;
            overflow: hidden;
            padding: 8px 10px;
            text-overflow: ellipsis;
            white-space: nowrap;
        }
        .icon-btn {
            border: 1px solid #d8dee8;
            background: #fff;
            border-radius: 6px;
            color: #263238;
            cursor: pointer;
            min-width: 34px;
            height: 34px;
            padding: 0 10px;
        }
        .tracking-chips {
            display: flex;
            flex-wrap: wrap;
            gap: 6px;
            max-width: 280px;
        }
        .tracking-chip {
            background: #eef6ff;
            border: 1px solid #d7eaff;
            border-radius: 999px;
            color: #0d5ea8;
            font-size: 12px;
            font-weight: 600;
            padding: 5px 9px;
            white-space: nowrap;
        }
        .tracking-chip-muted {
            background: #f4f4f4;
            border-color: #e1e1e1;
            color: #666;
        }
        .website-meta {
            color: #666;
            font-size: 13px;
            margin-top: 5px;
        }
        .action-group {
            display: flex;
            flex-wrap: wrap;
            gap: 8px;
            min-width: 260px;
        }
        .action-group form {
            display: inline;
        }
        .action-group .btn {
            margin: 0;
        }
        .status-stack {
            min-width: 120px;
        }
        .status-stack small {
            color: #777;
            display: block;
            margin-top: 8px;
        }
        .stats-grid.compact {
            margin-bottom: 24px;
        }
        .stats-grid.compact .stat-card {
            min-height: 110px;
        }
        .url-link {
            word-break: break-word;
        }
        @media (max-width: 900px) {
            .websites-toolbar {
                flex-direction: column;
            }
            .action-group {
                min-width: 220px;
            }
        }
    </style>
</head>
<body>
    <div class="dashboard">
        <aside class="sidebar">
            <div class="sidebar-brand">CRAS</div>
            <ul class="sidebar-menu">
                <li><a href="dashboard.php">Dashboard</a></li>
                <li><a href="websites.php">Websites</a></li>
                <li><a href="customers.php">Visitors</a></li>
                <li><a href="analytics.php">Analytics</a></li>
                <li><a href="segments.php">Segments</a></li>
                <li><a href="recommendations.php">Recommendations</a></li>
                <li><a href="email-campaigns.php">Retention Outreach</a></li>
                <li><a href="settings.php">Settings</a></li>
                <li><a href="tracking-code.php">Tracking Code</a></li>
                <li><a href="tracking-guide.php">Setup Guide</a></li>
                <li><a href="logout.php">Logout</a></li>
            </ul>
        </aside>
        
        <main class="main-content">
            <div class="websites-toolbar">
                <div>
                    <h1>Manage Websites</h1>
                    <p class="page-kicker">Connect websites, manage tracking preferences, and copy the installation script.</p>
                </div>
                <button class="btn btn-primary" onclick="document.getElementById('addWebsiteModal').classList.add('show')">+ Add Website</button>
            </div>
            
            <?php if ($message): ?>
                <div class="alert alert-<?php echo $messageType; ?>"><?php echo $message; ?></div>
            <?php endif; ?>

            <div class="stats-grid compact">
                <div class="stat-card">
                    <h3>Total Websites</h3>
                    <div class="value"><?php echo (int)$summary['total']; ?></div>
                </div>
                <div class="stat-card">
                    <h3>Active Websites</h3>
                    <div class="value" style="color:#4CAF50;"><?php echo (int)$summary['active']; ?></div>
                </div>
                <div class="stat-card">
                    <h3>Tracked Customers</h3>
                    <div class="value"><?php echo (int)$summary['customers']; ?></div>
                </div>
                <div class="stat-card">
                    <h3>Events Today</h3>
                    <div class="value"><?php echo (int)$summary['events_today']; ?></div>
                </div>
            </div>
            
            <div class="card">
                <div class="card-header">
                    <h2>Connected Websites</h2>
                </div>
                <div class="website-table-wrap">
                <table class="data-table">
                    <thead>
                        <tr>
                            <th>Website</th>
                            <th>URL</th>
                            <th>Tracking Settings</th>
                            <th>Status</th>
                            <th>Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php
                        if (!empty($websites)) {
                            foreach ($websites as $row) {
                                echo '<tr>';
                                echo '<td><div class="website-name">' . htmlspecialchars($row['website_name']) . '</div><div class="website-id">ID #' . (int)$row['id'] . '</div></td>';
                                echo '<td><a class="url-link" href="' . htmlspecialchars($row['website_url']) . '" target="_blank">' . htmlspecialchars($row['website_url']) . '</a></td>';
                                $enabled = [];
                                if ((int)($row['track_pageviews'] ?? 1) === 1) $enabled[] = 'Pageviews';
                                if ((int)($row['track_clicks'] ?? 1) === 1) $enabled[] = 'Clicks';
                                if ((int)($row['track_forms'] ?? 1) === 1) $enabled[] = 'Forms';
                                if ((int)($row['track_ecommerce'] ?? 1) === 1) $enabled[] = 'E-commerce';
                                if ((int)($row['capture_email_popup'] ?? 0) === 1) $enabled[] = 'Email popup';
                                echo '<td><div class="tracking-chips">';
                                if (!empty($enabled)) {
                                    foreach ($enabled as $item) {
                                        echo '<span class="tracking-chip">' . htmlspecialchars($item) . '</span>';
                                    }
                                } else {
                                    echo '<span class="tracking-chip tracking-chip-muted">Identity only</span>';
                                }
                                echo '</div></td>';
                                $statusClass = $row['status'] === 'active' ? 'badge-active' : 'badge-inactive';
                                echo '<td><div class="status-stack"><span class="badge ' . $statusClass . '">' . ucfirst($row['status']) . '</span><small>Added ' . date('M d, Y', strtotime($row['created_at'])) . '</small></div></td>';
                                echo '<td><div class="action-group">';
                                echo '<form method="POST">';
                                echo '<input type="hidden" name="action" value="toggle_status">';
                                echo '<input type="hidden" name="website_id" value="' . $row['id'] . '">';
                                echo '<input type="hidden" name="current_status" value="' . $row['status'] . '">';
                                echo '<button type="submit" class="btn btn-sm">' . ($row['status'] === 'active' ? 'Disable' : 'Enable') . '</button>';
                                echo '</form>';
                                echo '<button type="button" class="btn btn-sm" onclick="document.getElementById(\'trackingModal' . $row['id'] . '\').classList.add(\'show\')">Configure</button>';
                                echo '<a href="tracking-code.php?id=' . $row['id'] . '" class="btn btn-sm">Code</a> ';
                                echo '<form method="POST" onsubmit="return confirm(\'Are you sure?\')">';
                                echo '<input type="hidden" name="action" value="delete_website">';
                                echo '<input type="hidden" name="website_id" value="' . $row['id'] . '">';
                                echo '<button type="submit" class="btn btn-danger btn-sm">Delete</button>';
                                echo '</form>';
                                echo '</div></td>';
                                echo '</tr>';
                                $trackingModals .= '<div id="trackingModal' . $row['id'] . '" class="modal">';
                                $trackingModals .= '<div class="modal-content">';
                                $trackingModals .= '<div class="modal-header"><h2>Tracking Preferences</h2><button class="modal-close" onclick="document.getElementById(\'trackingModal' . $row['id'] . '\').classList.remove(\'show\')">&times;</button></div>';
                                $trackingModals .= '<form method="POST">';
                                $trackingModals .= '<input type="hidden" name="action" value="update_tracking">';
                                $trackingModals .= '<input type="hidden" name="website_id" value="' . $row['id'] . '">';
                                $trackingModals .= '<label><input type="checkbox" name="track_pageviews" ' . ((int)($row['track_pageviews'] ?? 1) === 1 ? 'checked' : '') . '> Track page views and visits</label><br>';
                                $trackingModals .= '<label><input type="checkbox" name="track_clicks" ' . ((int)($row['track_clicks'] ?? 1) === 1 ? 'checked' : '') . '> Track clicks</label><br>';
                                $trackingModals .= '<label><input type="checkbox" name="track_forms" ' . ((int)($row['track_forms'] ?? 1) === 1 ? 'checked' : '') . '> Track forms and email captures</label><br>';
                                $trackingModals .= '<label><input type="checkbox" name="track_ecommerce" ' . ((int)($row['track_ecommerce'] ?? 1) === 1 ? 'checked' : '') . '> Track WooCommerce/e-commerce signals</label><br>';
                                $trackingModals .= '<label><input type="checkbox" name="capture_email_popup" ' . ((int)($row['capture_email_popup'] ?? 0) === 1 ? 'checked' : '') . '> Show optional email capture popup</label>';
                                $trackingModals .= '<div class="form-actions" style="margin-top: 20px;"><button type="submit" class="btn btn-primary">Save Preferences</button><button type="button" class="btn" onclick="document.getElementById(\'trackingModal' . $row['id'] . '\').classList.remove(\'show\')">Cancel</button></div>';
                                $trackingModals .= '</form></div></div>';
                            }
                        } else {
                            echo '<tr><td colspan="5" class="empty-state">No websites added yet</td></tr>';
                        }
                        ?>
                    </tbody>
                </table>
                </div>
            </div>
        </main>
    </div>
    <?php echo $trackingModals; ?>
    
    <div id="addWebsiteModal" class="modal">
        <div class="modal-content">
            <div class="modal-header">
                <h2>Add New Website</h2>
                <button class="modal-close" onclick="document.getElementById('addWebsiteModal').classList.remove('show')">&times;</button>
            </div>
            <form method="POST">
                <input type="hidden" name="action" value="add_website">
                <div class="form-group">
                    <label for="website_name">Website Name</label>
                    <input type="text" id="website_name" name="website_name" required>
                </div>
                <div class="form-group">
                    <label for="website_url">Website URL</label>
                    <input type="url" id="website_url" name="website_url" placeholder="https://example.com" required>
                </div>
                <div class="form-group">
                    <label>Tracking Preferences</label>
                    <label><input type="checkbox" name="track_pageviews" checked> Page views and visits</label><br>
                    <label><input type="checkbox" name="track_clicks" checked> Clicks</label><br>
                    <label><input type="checkbox" name="track_forms" checked> Forms and email captures</label><br>
                    <label><input type="checkbox" name="track_ecommerce" checked> WooCommerce/e-commerce signals</label><br>
                    <label><input type="checkbox" name="capture_email_popup"> Optional email capture popup</label>
                </div>
                <div class="form-actions">
                    <button type="submit" class="btn btn-primary">Add Website</button>
                    <button type="button" class="btn" onclick="document.getElementById('addWebsiteModal').classList.remove('show')">Cancel</button>
                </div>
            </form>
        </div>
    </div>
</body>
</html>
