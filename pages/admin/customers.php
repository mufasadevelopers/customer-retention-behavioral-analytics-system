<?php
require_once '../../config/database.php';
require_once '../../includes/functions.php';
requireBusinessOwner();

$adminId = getAdminId();
$db = new Database();
$conn = $db->getConnection();

$filterRisk = sanitize($_GET['risk'] ?? '');
$filterWebsite = sanitize($_GET['website'] ?? '');
if (!in_array($filterRisk, ['', 'low', 'medium', 'high'], true)) {
    $filterRisk = '';
}

$whereClause = "WHERE w.admin_id = $adminId";
if ($filterRisk) {
    $whereClause .= " AND em.risk_level = '$filterRisk'";
}
if ($filterWebsite) {
    $whereClause .= " AND w.id = " . (int)$filterWebsite;
}

$query = "
    SELECT DISTINCT c.*, em.churn_risk_score, em.risk_level, em.page_views, em.sessions, em.last_activity, w.website_name
    FROM customers c
    JOIN websites w ON c.website_id = w.id
    JOIN engagement_metrics em ON c.id = em.customer_id
    JOIN (
        SELECT customer_id, MAX(date) as latest_date
        FROM engagement_metrics
        GROUP BY customer_id
    ) latest ON em.customer_id = latest.customer_id AND em.date = latest.latest_date
    $whereClause
    ORDER BY em.churn_risk_score DESC, c.last_activity DESC
    LIMIT 50
";

$customersResult = $conn->query($query);
$websitesResult = $conn->query("SELECT id, website_name FROM websites WHERE admin_id = $adminId");
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Visitors - Customer Retention System</title>
    <link rel="stylesheet" href="../../assets/css/style.css">
</head>
<body>
    <div class="dashboard">
        <aside class="sidebar">
            <div class="sidebar-brand">CRAS</div>
            <ul class="sidebar-menu">
                <li><a href="dashboard.php">Dashboard</a></li>
                <li><a href="websites.php">Websites</a></li>
                <li class="active"><a href="customers.php">Visitors</a></li>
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
            <div class="page-header">
                <h1>Visitors</h1>
                <a href="../../api/export.php?type=customers" class="btn btn-primary" target="_blank">Export CSV</a>
            </div>
            
            <div class="card">
                <div class="card-header">
                    <h2>Filters</h2>
                </div>
                <form method="GET" class="form-row">
                    <div class="form-group">
                        <label>Risk Level</label>
                        <select name="risk" onchange="this.form.submit()">
                            <option value="">All</option>
                            <option value="high" <?php echo ($filterRisk === 'high') ? 'selected' : ''; ?>>High Risk</option>
                            <option value="medium" <?php echo ($filterRisk === 'medium') ? 'selected' : ''; ?>>Medium Risk</option>
                            <option value="low" <?php echo ($filterRisk === 'low') ? 'selected' : ''; ?>>Low Risk</option>
                        </select>
                    </div>
                    <div class="form-group">
                        <label>Website</label>
                        <select name="website" onchange="this.form.submit()">
                            <option value="">All Websites</option>
                            <?php
                            while ($row = $websitesResult->fetch_assoc()) {
                                $selected = ($filterWebsite == $row['id']) ? 'selected' : '';
                                echo '<option value="' . $row['id'] . '" ' . $selected . '>' . htmlspecialchars($row['website_name']) . '</option>';
                            }
                            ?>
                        </select>
                    </div>
                </form>
            </div>
            
            <div class="card">
                <table class="data-table">
                    <thead>
                        <tr>
                            <th>Visitor ID</th>
                            <th>Visitor</th>
                            <th>Email</th>
                            <th>Session ID</th>
                            <th>Website</th>
                            <th>Page Views</th>
                            <th>Risk Level</th>
                            <th>Action</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php
                        if ($customersResult && $customersResult->num_rows > 0) {
                            while ($row = $customersResult->fetch_assoc()) {
                                $riskBadge = match($row['risk_level']) {
                                    'high' => 'badge-high',
                                    'medium' => 'badge-medium',
                                    default => 'badge-low'
                                };
                                echo '<tr>';
                                echo '<td>' . $row['id'] . '</td>';
                                echo '<td>' . htmlspecialchars($row['name'] ?: 'Anonymous') . '</td>';
                                echo '<td>' . htmlspecialchars($row['email'] ?: '-') . '</td>';
                                echo '<td><code>' . htmlspecialchars(substr($row['session_id'], 0, 16)) . '...</code></td>';
                                echo '<td>' . htmlspecialchars($row['website_name']) . '</td>';
                                echo '<td>' . ($row['page_views'] ?? 0) . '</td>';
                                echo '<td><span class="badge ' . $riskBadge . '">' . ucfirst($row['risk_level'] ?? 'low') . '</span></td>';
                                echo '<td><a href="customer-detail.php?id=' . $row['id'] . '" class="btn btn-sm">View</a></td>';
                                echo '</tr>';
                            }
                        } else {
                            echo '<tr><td colspan="8" class="empty-state">No visitors found</td></tr>';
                        }
                        ?>
                    </tbody>
                </table>
            </div>
        </main>
    </div>
</body>
</html>
