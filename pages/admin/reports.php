<?php
require_once '../../config/database.php';
require_once '../../includes/functions.php';
requireBusinessOwner();

$adminId = getAdminId();
$db = new Database();
$conn = $db->getConnection();

$filterWebsite = sanitize($_GET['website'] ?? '');
$dateRange = sanitize($_GET['range'] ?? '30');
if (!in_array($dateRange, ['7', '14', '30', '90'], true)) {
    $dateRange = '30';
}

$whereClause = "WHERE w.admin_id = $adminId";
if ($filterWebsite) $whereClause .= " AND w.id = " . (int)$filterWebsite;

$websitesResult = $conn->query("SELECT id, website_name FROM websites WHERE admin_id = $adminId");

$startDate = date('Y-m-d', strtotime("-{$dateRange} days"));

$reportQuery = "
    SELECT 
        COUNT(DISTINCT c.id) as total_customers,
        SUM(em.page_views) as total_page_views,
        SUM(em.sessions) as total_sessions,
        AVG(em.churn_risk_score) as avg_risk_score,
        SUM(CASE WHEN em.risk_level = 'high' THEN 1 ELSE 0 END) as high_risk,
        SUM(CASE WHEN em.risk_level = 'medium' THEN 1 ELSE 0 END) as medium_risk,
        SUM(CASE WHEN em.risk_level = 'low' THEN 1 ELSE 0 END) as low_risk,
        MIN(em.date) as start_date,
        MAX(em.date) as end_date
    FROM engagement_metrics em
    JOIN websites w ON em.website_id = w.id
    $whereClause AND em.date BETWEEN '$startDate' AND CURDATE()
";

$reportResult = $conn->query($reportQuery);
$report = $reportResult->fetch_assoc();

$dailyQuery = "
    SELECT DATE(em.date) as date,
           COUNT(em.customer_id) as customers,
           SUM(em.page_views) as page_views,
           AVG(em.churn_risk_score) as avg_risk
    FROM engagement_metrics em
    JOIN websites w ON em.website_id = w.id
    $whereClause AND em.date BETWEEN '$startDate' AND CURDATE()
    GROUP BY DATE(em.date)
    ORDER BY date DESC
";
$dailyResult = $conn->query($dailyQuery);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Reports - Customer Retention System</title>
    <link rel="stylesheet" href="../../assets/css/style.css">
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
</head>
<body data-theme="<?php echo $_COOKIE['theme'] ?? 'light'; ?>">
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
                <li class="active"><a href="reports.php">Reports</a></li>
                <li><a href="settings.php">Settings</a></li>
                <li><a href="tracking-code.php">Tracking Code</a></li>
                <li><a href="logout.php">Logout</a></li>
            </ul>
        </aside>

        <main class="main-content">
            <div class="page-header">
                <h1>Reports</h1>
                <div>
                    <a href="../../api/export.php?type=analytics&range=<?php echo $dateRange; ?>&format=csv" class="btn" target="_blank">Export CSV</a>
                    <a href="../../api/export.php?type=analytics&range=<?php echo $dateRange; ?>&format=pdf" class="btn btn-primary" target="_blank">Export PDF</a>
                </div>
            </div>

            <div class="card" style="margin-bottom: 20px;">
                <form method="GET" class="form-row">
                    <div class="form-group">
                        <label>Website</label>
                        <select name="website" onchange="this.form.submit()">
                            <option value="">All Websites</option>
                            <?php while ($row = $websitesResult->fetch_assoc()): ?>
                                <option value="<?php echo $row['id']; ?>" <?php echo $filterWebsite == $row['id'] ? 'selected' : ''; ?>><?php echo htmlspecialchars($row['website_name']); ?></option>
                            <?php endwhile; ?>
                        </select>
                    </div>
                    <div class="form-group">
                        <label>Date Range</label>
                        <select name="range" onchange="this.form.submit()">
                            <option value="7" <?php echo $dateRange === '7' ? 'selected' : ''; ?>>Last 7 Days</option>
                            <option value="14" <?php echo $dateRange === '14' ? 'selected' : ''; ?>>Last 14 Days</option>
                            <option value="30" <?php echo $dateRange === '30' ? 'selected' : ''; ?>>Last 30 Days</option>
                            <option value="90" <?php echo $dateRange === '90' ? 'selected' : ''; ?>>Last 90 Days</option>
                        </select>
                    </div>
                </form>
            </div>

            <div style="background: white; padding: 20px; border-radius: 10px; margin-bottom: 20px; box-shadow: var(--shadow);">
                <h2 style="margin-bottom: 20px;">📋 Executive Summary Report</h2>
                <p><strong>Period:</strong> <?php echo date('M d, Y', strtotime($report['start_date'] ?? date('Y-m-d'))); ?> - <?php echo date('M d, Y', strtotime($report['end_date'] ?? date('Y-m-d'))); ?></p>
            </div>

            <div class="stats-grid">
                <div class="stat-card">
                    <h3>Tracked Visitors</h3>
                    <div class="value"><?php echo $report['total_customers'] ?? 0; ?></div>
                </div>
                <div class="stat-card">
                    <h3>Total Page Views</h3>
                    <div class="value"><?php echo $report['total_page_views'] ?? 0; ?></div>
                </div>
                <div class="stat-card">
                    <h3>Total Sessions</h3>
                    <div class="value"><?php echo $report['total_sessions'] ?? 0; ?></div>
                </div>
                <div class="stat-card">
                    <h3>Avg Risk Score</h3>
                    <div class="value"><?php echo round($report['avg_risk_score'] ?? 0, 1); ?>%</div>
                </div>
            </div>

            <div class="stats-grid">
                <div class="stat-card" style="border-left: 4px solid #f44336;">
                    <h3>High Risk</h3>
                    <div class="value" style="color: #f44336;"><?php echo $report['high_risk'] ?? 0; ?></div>
                </div>
                <div class="stat-card" style="border-left: 4px solid #ff9800;">
                    <h3>Medium Risk</h3>
                    <div class="value" style="color: #ff9800;"><?php echo $report['medium_risk'] ?? 0; ?></div>
                </div>
                <div class="stat-card" style="border-left: 4px solid #4CAF50;">
                    <h3>Low Risk</h3>
                    <div class="value" style="color: #4CAF50;"><?php echo $report['low_risk'] ?? 0; ?></div>
                </div>
                <div class="stat-card">
                    <h3>Retention Rate</h3>
                    <?php $retention = 100 - ($report['avg_risk_score'] ?? 0); ?>
                    <div class="value" style="color: <?php echo $retention > 70 ? '#4CAF50' : '#f44336'; ?>;"><?php echo round($retention, 1); ?>%</div>
                </div>
            </div>

            <div class="chart-container">
                <div class="card-header">
                    <h2>Daily Trend</h2>
                </div>
                <canvas id="reportChart" height="80"></canvas>
            </div>

            <div class="card">
                <div class="card-header">
                    <h2>Detailed Report</h2>
                </div>
                <table class="data-table">
                    <thead>
                        <tr>
                            <th>Date</th>
                            <th>Visitors</th>
                            <th>Page Views</th>
                            <th>Avg Risk Score</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php while ($row = $dailyResult->fetch_assoc()): ?>
                        <tr>
                            <td><?php echo date('M d, Y', strtotime($row['date'])); ?></td>
                            <td><?php echo $row['customers']; ?></td>
                            <td><?php echo $row['page_views']; ?></td>
                            <td><?php echo round($row['avg_risk'], 1); ?>%</td>
                        </tr>
                        <?php endwhile; ?>
                    </tbody>
                </table>
            </div>
        </main>
    </div>

    <script>
    const dailyData = <?php 
        $dailyResult2 = $conn->query($dailyQuery);
        $data = [];
        while ($row = $dailyResult2->fetch_assoc()) $data[] = $row;
        echo json_encode(array_reverse($data));
    ?>;
    
    new Chart(document.getElementById('reportChart'), {
        type: 'line',
        data: {
            labels: dailyData.map(d => d.date),
            datasets: [{
                label: 'Page Views',
                data: dailyData.map(d => d.page_views),
                borderColor: '#2196F3',
                backgroundColor: 'rgba(33, 150, 243, 0.1)',
                fill: true,
                tension: 0.4
            }, {
                label: 'Risk Score %',
                data: dailyData.map(d => d.avg_risk),
                borderColor: '#f44336',
                backgroundColor: 'rgba(244, 67, 54, 0.1)',
                fill: true,
                tension: 0.4,
                yAxisID: 'y1'
            }]
        },
        options: {
            responsive: true,
            scales: {
                y: { beginAtZero: true },
                y1: { position: 'right', beginAtZero: true, max: 100, grid: { drawOnChartArea: false } }
            }
        }
    });
    </script>
</body>
</html>
