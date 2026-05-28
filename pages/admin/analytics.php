<?php
require_once '../../config/database.php';
require_once '../../includes/functions.php';
requireBusinessOwner();

$adminId = getAdminId();
$db = new Database();
$conn = $db->getConnection();

$filterWebsite = sanitize($_GET['website'] ?? '');
$dateRange = sanitize($_GET['range'] ?? '7');

$whereClause = "WHERE w.admin_id = $adminId";
if ($filterWebsite) {
    $whereClause .= " AND w.id = " . (int)$filterWebsite;
}

$websitesResult = $conn->query("SELECT id, website_name FROM websites WHERE admin_id = $adminId");

$startDate = date('Y-m-d', strtotime("-{$dateRange} days"));

$analyticsQuery = "
    SELECT 
        DATE(em.date) as date,
        COUNT(em.customer_id) as total_customers,
        SUM(em.page_views) as total_views,
        AVG(em.churn_risk_score) as avg_risk_score,
        SUM(CASE WHEN em.risk_level = 'high' THEN 1 ELSE 0 END) as high_risk_count,
        SUM(CASE WHEN em.risk_level = 'medium' THEN 1 ELSE 0 END) as medium_risk_count,
        SUM(CASE WHEN em.risk_level = 'low' THEN 1 ELSE 0 END) as low_risk_count
    FROM engagement_metrics em
    JOIN websites w ON em.website_id = w.id
    $whereClause AND em.date BETWEEN '$startDate' AND CURDATE()
    GROUP BY DATE(em.date)
    ORDER BY date ASC
";

$analyticsResult = $conn->query($analyticsQuery);
$chartData = [];
while ($row = $analyticsResult->fetch_assoc()) {
    $chartData[] = $row;
}

$summaryQuery = "
    SELECT 
        COUNT(DISTINCT em.customer_id) as total_customers,
        SUM(em.page_views) as total_views,
        AVG(em.churn_risk_score) as avg_risk_score,
        SUM(CASE WHEN em.risk_level = 'high' THEN 1 ELSE 0 END) as high_risk,
        SUM(CASE WHEN em.risk_level = 'medium' THEN 1 ELSE 0 END) as medium_risk,
        SUM(CASE WHEN em.risk_level = 'low' THEN 1 ELSE 0 END) as low_risk
    FROM engagement_metrics em
    JOIN websites w ON em.website_id = w.id
    $whereClause AND em.date BETWEEN '$startDate' AND CURDATE()
";

$summaryResult = $conn->query($summaryQuery);
$summary = $summaryResult->fetch_assoc();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Analytics - Customer Retention System</title>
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
                <li class="active"><a href="analytics.php">Analytics</a></li>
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
                <h1>Analytics</h1>
                <a href="../../api/export.php?type=analytics" class="btn btn-primary" target="_blank">Export CSV</a>
            </div>

            <div class="card">
                <div class="card-header">
                    <h2>Filters</h2>
                </div>
                <form method="GET" class="form-row">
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
                    <div class="form-group">
                        <label>Date Range</label>
                        <select name="range" onchange="this.form.submit()">
                            <option value="7" <?php echo ($dateRange === '7') ? 'selected' : ''; ?>>Last 7 Days</option>
                            <option value="14" <?php echo ($dateRange === '14') ? 'selected' : ''; ?>>Last 14 Days</option>
                            <option value="30" <?php echo ($dateRange === '30') ? 'selected' : ''; ?>>Last 30 Days</option>
                        </select>
                    </div>
                </form>
            </div>

            <div class="stats-grid">
                <div class="stat-card">
                    <h3>Tracked Visitors</h3>
                    <div class="value" id="analytics-customers"><?php echo $summary['total_customers'] ?? 0; ?></div>
                </div>

                <div class="stat-card">
                    <h3>Total Page Views</h3>
                    <div class="value" id="analytics-views"><?php echo $summary['total_views'] ?? 0; ?></div>
                </div>

                <div class="stat-card">
                    <h3>Avg Risk Score</h3>
                    <div class="value" id="analytics-risk"><?php echo round($summary['avg_risk_score'] ?? 0, 1); ?>%</div>
                </div>

                <div class="stat-card">
                    <h3>High Risk</h3>
                    <div class="value" id="analytics-high" style="color: #f44336;"><?php echo $summary['high_risk'] ?? 0; ?></div>
                </div>
            </div>

            <div class="chart-container">
                <div class="card-header">
                    <h2>Engagement Over Time</h2>
                </div>
                <canvas id="engagementChart" height="100"></canvas>
            </div>

            <div class="form-row">
                <div class="card">
                    <div class="card-header">
                        <h2>Risk Distribution</h2>
                    </div>
                    <canvas id="riskChart" height="200"></canvas>
                </div>

                <div class="card">
                    <div class="card-header">
                        <h2>Risk Details</h2>
                    </div>
                    <table class="data-table">
                        <thead>
                            <tr>
                                <th>Risk Level</th>
                                <th>Count</th>
                                <th>Percentage</th>
                            </tr>
                        </thead>
                        <tbody id="risk-details-body">
                            <?php
                            $total = ($summary['high_risk'] ?? 0) + ($summary['medium_risk'] ?? 0) + ($summary['low_risk'] ?? 0);
                            $total = $total ?: 1;

                            $highPct = round(($summary['high_risk'] ?? 0) / $total * 100, 1);
                            $mediumPct = round(($summary['medium_risk'] ?? 0) / $total * 100, 1);
                            $lowPct = round(($summary['low_risk'] ?? 0) / $total * 100, 1);
                            ?>
                            <tr>
                                <td><span class="badge badge-high">High Risk</span></td>
                                <td><?php echo $summary['high_risk'] ?? 0; ?></td>
                                <td><?php echo $highPct; ?>%</td>
                            </tr>
                            <tr>
                                <td><span class="badge badge-medium">Medium Risk</span></td>
                                <td><?php echo $summary['medium_risk'] ?? 0; ?></td>
                                <td><?php echo $mediumPct; ?>%</td>
                            </tr>
                            <tr>
                                <td><span class="badge badge-low">Low Risk</span></td>
                                <td><?php echo $summary['low_risk'] ?? 0; ?></td>
                                <td><?php echo $lowPct; ?>%</td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </div>
        </main>
    </div>

    <script>
        const chartData = <?php echo json_encode($chartData); ?>;

        const dates = chartData.map(d => d.date);
        const pageViews = chartData.map(d => parseInt(d.total_views) || 0);
        const customers = chartData.map(d => parseInt(d.total_customers) || 0);
        const riskScores = chartData.map(d => parseFloat(d.avg_risk_score) || 0);

        const engagementChart = new Chart(document.getElementById('engagementChart'), {
            type: 'line',
            data: {
                labels: dates,
                datasets: [
                    {
                        label: 'Page Views',
                        data: pageViews,
                        borderColor: '#2196F3',
                        backgroundColor: 'rgba(33, 150, 243, 0.1)',
                        fill: true,
                        tension: 0.4
                    },
                    {
                        label: 'Visitors',
                        data: customers,
                        borderColor: '#4CAF50',
                        backgroundColor: 'rgba(76, 175, 80, 0.1)',
                        fill: true,
                        tension: 0.4
                    },
                    {
                        label: 'Risk Score %',
                        data: riskScores,
                        borderColor: '#f44336',
                        backgroundColor: 'rgba(244, 67, 54, 0.1)',
                        fill: true,
                        tension: 0.4,
                        yAxisID: 'y1'
                    }
                ]
            },
            options: {
                responsive: true,
                plugins: {
                    legend: { position: 'top' }
                },
                scales: {
                    y: { beginAtZero: true },
                    y1: {
                        position: 'right',
                        beginAtZero: true,
                        max: 100,
                        grid: { drawOnChartArea: false }
                    }
                }
            }
        });

        const riskChart = new Chart(document.getElementById('riskChart'), {
            type: 'doughnut',
            data: {
                labels: ['Low Risk', 'Medium Risk', 'High Risk'],
                datasets: [{
                    data: [<?php echo $summary['low_risk'] ?? 0; ?>, <?php echo $summary['medium_risk'] ?? 0; ?>, <?php echo $summary['high_risk'] ?? 0; ?>],
                    backgroundColor: ['#4CAF50', '#ff9800', '#f44336']
                }]
            },
            options: {
                responsive: true,
                plugins: {
                    legend: { position: 'bottom' }
                }
            }
        });

        function setText(id, value) {
            const el = document.getElementById(id);
            if (el) el.textContent = value;
        }

        function updateRiskTable(summary) {
            const total = Math.max((summary.high_risk || 0) + (summary.medium_risk || 0) + (summary.low_risk || 0), 1);
            const highPct = ((summary.high_risk || 0) / total * 100).toFixed(1);
            const mediumPct = ((summary.medium_risk || 0) / total * 100).toFixed(1);
            const lowPct = ((summary.low_risk || 0) / total * 100).toFixed(1);
            const body = document.getElementById('risk-details-body');
            if (!body) return;
            body.innerHTML = `
                <tr><td><span class="badge badge-high">High Risk</span></td><td>${summary.high_risk || 0}</td><td>${highPct}%</td></tr>
                <tr><td><span class="badge badge-medium">Medium Risk</span></td><td>${summary.medium_risk || 0}</td><td>${mediumPct}%</td></tr>
                <tr><td><span class="badge badge-low">Low Risk</span></td><td>${summary.low_risk || 0}</td><td>${lowPct}%</td></tr>
            `;
        }

        async function refreshAnalytics() {
            const params = new URLSearchParams(window.location.search);
            params.set('action', 'analytics');
            try {
                const response = await fetch('../../api/realtime.php?' + params.toString(), { cache: 'no-store' });
                const payload = await response.json();
                if (!payload.success) return;

                const summary = payload.summary;
                setText('analytics-customers', summary.total_customers);
                setText('analytics-views', summary.total_views);
                setText('analytics-risk', summary.avg_risk_score + '%');
                setText('analytics-high', summary.high_risk);

                engagementChart.data.labels = payload.timeline.map(d => d.date);
                engagementChart.data.datasets[0].data = payload.timeline.map(d => parseInt(d.total_views) || 0);
                engagementChart.data.datasets[1].data = payload.timeline.map(d => parseInt(d.total_customers) || 0);
                engagementChart.data.datasets[2].data = payload.timeline.map(d => parseFloat(d.avg_risk_score) || 0);
                engagementChart.update('none');

                riskChart.data.datasets[0].data = [summary.low_risk, summary.medium_risk, summary.high_risk];
                riskChart.update('none');
                updateRiskTable(summary);
            } catch (error) {
                // Keep the last visible values if the background refresh fails.
            }
        }

        setInterval(refreshAnalytics, 5000);
        refreshAnalytics();
    </script>
</body>
</html>
