<?php
require_once '../../config/database.php';
require_once '../../includes/functions.php';
requireBusinessOwner();

$adminId = getAdminId();
$db = new Database();
$conn = $db->getConnection();

$segmentsQuery = "
    SELECT 
        CASE 
            WHEN em.churn_risk_score >= 70 THEN 'At Risk'
            WHEN em.churn_risk_score >= 40 THEN 'Moderate'
            ELSE 'Loyal'
        END as segment,
        COUNT(*) as count,
        AVG(em.churn_risk_score) as avg_risk,
        SUM(em.page_views) as total_views,
        AVG(em.sessions) as avg_sessions
    FROM engagement_metrics em
    JOIN websites w ON em.website_id = w.id
    WHERE w.admin_id = $adminId AND em.date = CURDATE()
    GROUP BY segment
";

$segmentsResult = $conn->query($segmentsQuery);

$segmentCustomersQuery = "
    SELECT c.id, c.session_id, em.churn_risk_score, em.risk_level, em.page_views, em.sessions,
           CASE 
               WHEN em.churn_risk_score >= 70 THEN 'At Risk'
               WHEN em.churn_risk_score >= 40 THEN 'Moderate'
               ELSE 'Loyal'
           END as segment
    FROM customers c
    JOIN websites w ON c.website_id = w.id
    JOIN engagement_metrics em ON c.id = em.customer_id
    WHERE w.admin_id = $adminId AND em.date = CURDATE()
    ORDER BY em.churn_risk_score DESC
";

$segmentCustomersResult = $conn->query($segmentCustomersQuery);

$filterSegment = sanitize($_GET['segment'] ?? '');
$whereClause = "WHERE w.admin_id = $adminId AND em.date = CURDATE()";
if ($filterSegment) {
    if ($filterSegment === 'At Risk') {
        $whereClause .= " AND em.churn_risk_score >= 70";
    } elseif ($filterSegment === 'Moderate') {
        $whereClause .= " AND em.churn_risk_score >= 40 AND em.churn_risk_score < 70";
    } else {
        $whereClause .= " AND em.churn_risk_score < 40";
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Customer Segments - Customer Retention System</title>
    <link rel="stylesheet" href="../../assets/css/style.css">
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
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
                <li class="active"><a href="segments.php">Segments</a></li>
                <li><a href="recommendations.php">Recommendations</a></li>
                <li><a href="email-campaigns.php">Retention Outreach</a></li>
                <li><a href="settings.php">Settings</a></li>
                <li><a href="tracking-code.php">Tracking Code</a></li>
                <li><a href="logout.php">Logout</a></li>
            </ul>
        </aside>

        <main class="main-content">
            <div class="page-header">
                <h1>Customer Segments</h1>
            </div>

            <div class="form-row" style="margin-bottom: 20px;">
                <div class="card" style="flex: 1;">
                    <div class="card-header">
                        <h2>Segment Distribution</h2>
                    </div>
                    <canvas id="segmentChart" height="150"></canvas>
                </div>

                <div class="card" style="flex: 1;">
                    <div class="card-header">
                        <h2>Segment Details</h2>
                    </div>
                    <table class="data-table">
                        <thead>
                            <tr>
                                <th>Segment</th>
                                <th>Count</th>
                                <th>Avg Risk</th>
                                <th>Avg Sessions</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php
                            $segmentCounts = ['At Risk' => 0, 'Moderate' => 0, 'Loyal' => 0];
                            if ($segmentsResult && $segmentsResult->num_rows > 0) {
                                while ($row = $segmentsResult->fetch_assoc()) {
                                    $segmentCounts[$row['segment']] = $row['count'];
                                    echo '<tr>';
                                    echo '<td><span class="badge badge-' . (strtolower($row['segment']) === 'at risk' ? 'high' : (strtolower($row['segment']) === 'moderate' ? 'medium' : 'low')) . '">' . $row['segment'] . '</span></td>';
                                    echo '<td>' . $row['count'] . '</td>';
                                    echo '<td>' . round($row['avg_risk'], 1) . '%</td>';
                                    echo '<td>' . round($row['avg_sessions'], 1) . '</td>';
                                    echo '</tr>';
                                }
                            } else {
                                echo '<tr><td colspan="4">No segment data available</td></tr>';
                            }
                            ?>
                        </tbody>
                    </table>
                </div>
            </div>

            <div class="card">
                <div class="card-header">
                    <h2>Segment Visitors</h2>
                    <form method="GET" style="display: flex; gap: 10px;">
                        <select name="segment" onchange="this.form.submit()">
                            <option value="">All Segments</option>
                            <option value="At Risk" <?php echo ($filterSegment === 'At Risk') ? 'selected' : ''; ?>>At Risk</option>
                            <option value="Moderate" <?php echo ($filterSegment === 'Moderate') ? 'selected' : ''; ?>>Moderate</option>
                            <option value="Loyal" <?php echo ($filterSegment === 'Loyal') ? 'selected' : ''; ?>>Loyal</option>
                        </select>
                    </form>
                </div>
                <table class="data-table">
                    <thead>
                        <tr>
                            <th>ID</th>
                            <th>Session ID</th>
                            <th>Segment</th>
                            <th>Risk Score</th>
                            <th>Page Views</th>
                            <th>Sessions</th>
                            <th>Action</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php
                        if ($segmentCustomersResult && $segmentCustomersResult->num_rows > 0) {
                            while ($row = $segmentCustomersResult->fetch_assoc()) {
                                $showRow = true;
                                if ($filterSegment && $row['segment'] !== $filterSegment) {
                                    $showRow = false;
                                }
                                if ($showRow) {
                                    $badgeClass = strtolower($row['segment']) === 'at risk' ? 'badge-high' : (strtolower($row['segment']) === 'moderate' ? 'badge-medium' : 'badge-low');
                                    echo '<tr>';
                                    echo '<td>' . $row['id'] . '</td>';
                                    echo '<td><code>' . substr($row['session_id'], 0, 12) . '...</code></td>';
                                    echo '<td><span class="badge ' . $badgeClass . '">' . $row['segment'] . '</span></td>';
                                    echo '<td>' . $row['churn_risk_score'] . '%</td>';
                                    echo '<td>' . $row['page_views'] . '</td>';
                                    echo '<td>' . $row['sessions'] . '</td>';
                                    echo '<td><a href="customer-detail.php?id=' . $row['id'] . '" class="btn btn-sm">View</a></td>';
                                    echo '</tr>';
                                }
                            }
                        } else {
                            echo '<tr><td colspan="7">No visitors found</td></tr>';
                        }
                        ?>
                    </tbody>
                </table>
            </div>
        </main>
    </div>

    <script>
        new Chart(document.getElementById('segmentChart'), {
            type: 'doughnut',
            data: {
                labels: ['At Risk', 'Moderate', 'Loyal'],
                datasets: [{
                    data: [<?php echo $segmentCounts['At Risk']; ?>, <?php echo $segmentCounts['Moderate']; ?>, <?php echo $segmentCounts['Loyal']; ?>],
                    backgroundColor: ['#f44336', '#ff9800', '#4CAF50']
                }]
            },
            options: {
                responsive: true,
                plugins: { legend: { position: 'bottom' } }
            }
        });
    </script>
</body>
</html>
