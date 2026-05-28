<?php
require_once '../../config/database.php';
require_once '../../includes/functions.php';
requireBusinessOwner();

$adminId = getAdminId();
$db = new Database();
$conn = $db->getConnection();

$stmt = $conn->prepare("SELECT * FROM admins WHERE id = ?");
$stmt->bind_param("i", $adminId);
$stmt->execute();
$adminResult = $stmt->get_result();
$admin = $adminResult->fetch_assoc();
$userRole = $admin['role'] ?? 'business_owner';

$websitesResult = $conn->query("SELECT COUNT(*) as total FROM websites WHERE admin_id = $adminId");
$websitesCount = $websitesResult->fetch_assoc()['total'] ?? 0;

$customersResult = $conn->query("
    SELECT COUNT(DISTINCT c.id) as total 
    FROM customers c 
    JOIN websites w ON c.website_id = w.id 
    WHERE w.admin_id = $adminId
");
$customersCount = $customersResult->fetch_assoc()['total'] ?? 0;

$eventsResult = $conn->query("
    SELECT COUNT(*) as total 
    FROM behavior_events be 
    JOIN websites w ON be.website_id = w.id 
    WHERE w.admin_id = $adminId AND DATE(be.created_at) = CURDATE()
");
$eventsToday = $eventsResult->fetch_assoc()['total'] ?? 0;

$riskResult = $conn->query("
    SELECT COUNT(*) as high_risk 
    FROM engagement_metrics em 
    JOIN websites w ON em.website_id = w.id 
    WHERE w.admin_id = $adminId AND em.risk_level = 'high' AND em.date = CURDATE()
");
$highRiskCount = $riskResult->fetch_assoc()['high_risk'] ?? 0;

$chartQuery = "
    SELECT DATE(em.date) as date, SUM(em.page_views) as views, COUNT(em.customer_id) as customers
    FROM engagement_metrics em
    JOIN websites w ON em.website_id = w.id
    WHERE w.admin_id = $adminId AND em.date BETWEEN DATE_SUB(CURDATE(), INTERVAL 7 DAY) AND CURDATE()
    GROUP BY DATE(em.date)
    ORDER BY date ASC
";
$chartResult = $conn->query($chartQuery);
$chartData = [];
while ($row = $chartResult->fetch_assoc()) {
    $chartData[] = $row;
}

logAdminActivity($adminId, 'Viewed dashboard');
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Dashboard - Customer Retention System</title>
    <link rel="stylesheet" href="../../assets/css/style.css">
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
    <style>
        .notification-badge {
            position: absolute;
            top: -5px;
            right: -5px;
            background: #f44336;
            color: white;
            border-radius: 50%;
            width: 18px;
            height: 18px;
            font-size: 11px;
            display: flex;
            align-items: center;
            justify-content: center;
        }
        .header-actions {
            display: flex;
            align-items: center;
            gap: 15px;
        }
    </style>
</head>
<body>
    <div class="dashboard">
        <aside class="sidebar">
            <div class="sidebar-brand">CRAS</div>
            <ul class="sidebar-menu">
                <?php if ($userRole === 'owner'): ?>
                <li class="active"><a href="dashboard.php">Dashboard</a></li>
                <li><a href="owners.php">Business Owners</a></li>
                <li><a href="all-websites.php">All Websites</a></li>
                <li><a href="settings.php">Settings</a></li>
                <?php else: ?>
                <li class="active"><a href="dashboard.php">Dashboard</a></li>
                <li><a href="websites.php">Websites</a></li>
                <li><a href="customers.php">Visitors</a></li>
                <li><a href="analytics.php">Analytics</a></li>
                <li><a href="segments.php">Segments</a></li>
                <li><a href="recommendations.php">Recommendations</a></li>
                <li><a href="email-campaigns.php">Retention Outreach</a></li>
                <li><a href="settings.php">Settings</a></li>
                <li><a href="tracking-code.php">Tracking Code</a></li>
                <li><a href="tracking-guide.php">Setup Guide</a></li>
                <?php endif; ?>
                <li><a href="logout.php">Logout</a></li>
            </ul>
            <div class="sidebar-user">
                <p><?php echo htmlspecialchars($admin['name']); ?></p>
                <small><?php echo htmlspecialchars($admin['business_name'] ?? ''); ?></small>
            </div>
        </aside>

        <main class="main-content">
            <div class="page-header">
                <h1>Dashboard</h1>
                <div class="header-actions">
                    <?php if ($highRiskCount > 0): ?>
                    <a href="customers.php?risk=high" style="position: relative;">
                        <span class="notification-badge"><?php echo $highRiskCount; ?></span>
                        <svg width="24" height="24" fill="#666" viewBox="0 0 24 24">
                            <path d="M12 22c1.1 0 2-.9 2-2h-4c0 1.1.9 2 2 2zm6-6v-5c0-3.07-1.63-5.64-4.5-6.32V4c0-.83-.67-1.5-1.5-1.5s-1.5.67-1.5 1.5v.68C7.64 5.36 6 7.92 6 11v5l-2 2v1h16v-1l-2-2z"/>
                        </svg>
                    </a>
                    <?php endif; ?>
                </div>
            </div>

            <div class="stats-grid">
                <div class="stat-card">
                    <h3>Connected Websites</h3>
                    <div class="value" id="stat-websites"><?php echo $websitesCount; ?></div>
                </div>

                <div class="stat-card">
                    <h3>Tracked Visitors</h3>
                    <div class="value" id="stat-customers"><?php echo $customersCount; ?></div>
                </div>

                <div class="stat-card">
                    <h3>Activity Today</h3>
                    <div class="value" id="stat-events"><?php echo $eventsToday; ?></div>
                </div>

                <div class="stat-card">
                    <h3>High Risk Visitors</h3>
                    <div class="value" id="stat-high-risk" style="color: #f44336;"><?php echo $highRiskCount; ?></div>
                </div>
            </div>

            <div class="card" style="margin-bottom: 20px;">
                <div class="card-header">
                    <h2>Real-Time Activity</h2>
                    <span id="live-status" class="badge badge-active">Live</span>
                </div>
                <p>Activities received in the last minute: <strong id="stat-events-minute">0</strong></p>
                <p>Last activity received: <strong id="stat-last-event">Waiting for data</strong></p>
                <p style="color: #666; font-size: 13px;">Dashboard refreshes automatically every 5 seconds.</p>
            </div>

            <div class="chart-container">
                <div class="card-header">
                    <h2>Engagement Trends (Last 7 Days)</h2>
                </div>
                <canvas id="trendChart" height="80"></canvas>
            </div>

            <div class="card">
                <div class="card-header">
                    <h2>Recent High Risk Visitors</h2>
                    <a href="customers.php?risk=high" class="btn btn-primary">View All</a>
                </div>
                <table class="data-table">
                    <thead>
                        <tr>
                            <th>Visitor ID</th>
                            <th>Session ID</th>
                            <th>Risk Score</th>
                            <th>Risk Level</th>
                            <th>Last Activity</th>
                            <th>Action</th>
                        </tr>
                    </thead>
                    <tbody id="high-risk-body">
                        <?php
                        $riskCustomersResult = $conn->query("
                            SELECT em.customer_id, em.churn_risk_score, em.updated_at, c.session_id 
                            FROM engagement_metrics em 
                            JOIN customers c ON em.customer_id = c.id 
                            JOIN websites w ON em.website_id = w.id 
                            WHERE w.admin_id = $adminId AND em.risk_level = 'high' AND em.date = CURDATE()
                            ORDER BY em.churn_risk_score DESC LIMIT 5
                        ");

                        if ($riskCustomersResult && $riskCustomersResult->num_rows > 0) {
                            while ($row = $riskCustomersResult->fetch_assoc()) {
                                echo '<tr>';
                                echo '<td>' . $row['customer_id'] . '</td>';
                                echo '<td><code>' . htmlspecialchars(substr($row['session_id'], 0, 12)) . '...</code></td>';
                                echo '<td>' . $row['churn_risk_score'] . '%</td>';
                                echo '<td><span class="badge badge-high">High</span></td>';
                                echo '<td>' . date('M d, Y H:i', strtotime($row['updated_at'])) . '</td>';
                                echo '<td><a href="customer-detail.php?id=' . $row['customer_id'] . '" class="btn btn-sm">View</a></td>';
                                echo '</tr>';
                            }
                        } else {
                            echo '<tr><td colspan="6" class="empty-state">No high risk visitors found</td></tr>';
                        }
                        ?>
                    </tbody>
                </table>
            </div>
        </main>
    </div>

    <script>
        const chartData = <?php echo json_encode($chartData); ?>;

        const trendChart = new Chart(document.getElementById('trendChart'), {
            type: 'line',
            data: {
                labels: chartData.map(d => d.date),
                datasets: [{
                    label: 'Page Views',
                    data: chartData.map(d => parseInt(d.views) || 0),
                    borderColor: '#2196F3',
                    backgroundColor: 'rgba(33, 150, 243, 0.1)',
                    fill: true,
                    tension: 0.4
                }, {
                    label: 'Visitors',
                    data: chartData.map(d => parseInt(d.customers) || 0),
                    borderColor: '#4CAF50',
                    backgroundColor: 'rgba(76, 175, 80, 0.1)',
                    fill: true,
                    tension: 0.4
                }]
            },
            options: {
                responsive: true,
                plugins: {
                    legend: { position: 'top' }
                },
                scales: {
                    y: { beginAtZero: true }
                }
            }
        });

        function escapeHtml(value) {
            return String(value ?? '').replace(/[&<>"']/g, function(char) {
                return ({'&':'&amp;', '<':'&lt;', '>':'&gt;', '"':'&quot;', "'":'&#039;'})[char];
            });
        }

        function updateText(id, value) {
            const el = document.getElementById(id);
            if (el) el.textContent = value;
        }

        function updateHighRiskRows(rows) {
            const body = document.getElementById('high-risk-body');
            if (!body) return;
            if (!rows || rows.length === 0) {
                body.innerHTML = '<tr><td colspan="6" class="empty-state">No high risk visitors found</td></tr>';
                return;
            }
            body.innerHTML = rows.map(row => `
                <tr>
                    <td>${escapeHtml(row.customer_id)}</td>
                    <td><code>${escapeHtml(String(row.session_id || '').slice(0, 12))}...</code></td>
                    <td>${escapeHtml(row.churn_risk_score)}%</td>
                    <td><span class="badge badge-high">High</span></td>
                    <td>${escapeHtml(row.updated_at || '')}</td>
                    <td><a href="customer-detail.php?id=${encodeURIComponent(row.customer_id)}" class="btn btn-sm">View</a></td>
                </tr>
            `).join('');
        }

        async function refreshDashboard() {
            try {
                const response = await fetch('../../api/realtime.php?action=dashboard', { cache: 'no-store' });
                const payload = await response.json();
                if (!payload.success) return;

                updateText('stat-websites', payload.stats.websites);
                updateText('stat-customers', payload.stats.customers);
                updateText('stat-events', payload.stats.events_today);
                updateText('stat-high-risk', payload.stats.high_risk);
                updateText('stat-events-minute', payload.stats.events_last_minute);
                updateText('stat-last-event', payload.stats.last_event_at || 'Waiting for data');

                trendChart.data.labels = payload.chart.map(d => d.date);
                trendChart.data.datasets[0].data = payload.chart.map(d => parseInt(d.views) || 0);
                trendChart.data.datasets[1].data = payload.chart.map(d => parseInt(d.customers) || 0);
                trendChart.update('none');

                updateHighRiskRows(payload.high_risk_customers);
                const status = document.getElementById('live-status');
                if (status) status.textContent = 'Live ' + payload.generated_at;
            } catch (error) {
                const status = document.getElementById('live-status');
                if (status) status.textContent = 'Offline';
            }
        }

        setInterval(refreshDashboard, 5000);
        refreshDashboard();
    </script>
</body>
</html>
