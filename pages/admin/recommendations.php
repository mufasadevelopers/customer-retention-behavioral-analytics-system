<?php
require_once '../../config/database.php';
require_once '../../includes/functions.php';
requireBusinessOwner();

$adminId = getAdminId();
$db = new Database();
$conn = $db->getConnection();

$recommendations = [];

$highRiskQuery = "
    SELECT COUNT(*) as cnt, em.risk_level 
    FROM engagement_metrics em
    JOIN websites w ON em.website_id = w.id
    WHERE w.admin_id = $adminId AND em.risk_level = 'high' AND em.date = CURDATE()
    GROUP BY em.risk_level
";
$highRiskResult = $conn->query($highRiskQuery);
$highRiskCount = $highRiskResult->fetch_assoc()['cnt'] ?? 0;

if ($highRiskCount > 0) {
    $recommendations[] = [
        'type' => 'urgent',
        'title' => 'High-Risk Visitors Detected',
        'description' => "You have $highRiskCount visitors at high risk. Consider sending personalized retention outreach or reaching out directly.",
        'action' => 'View High-Risk Visitors',
        'link' => 'customers.php?risk=high'
    ];
}

$lowEngagementQuery = "
    SELECT COUNT(*) as cnt 
    FROM engagement_metrics em
    JOIN websites w ON em.website_id = w.id
    WHERE w.admin_id = $adminId AND em.page_views < 3 AND em.date = CURDATE()
";
$lowEngagementCount = $conn->query($lowEngagementQuery)->fetch_assoc()['cnt'] ?? 0;

if ($lowEngagementCount > 5) {
    $recommendations[] = [
        'type' => 'warning',
        'title' => 'Low Engagement Alert',
        'description' => "$lowEngagementCount visitors have low engagement (less than 3 page views). Consider sending re-engagement outreach.",
        'action' => 'View All Visitors',
        'link' => 'customers.php'
    ];
}

$inactiveQuery = "
    SELECT COUNT(*) as cnt 
    FROM engagement_metrics em
    JOIN websites w ON em.website_id = w.id
    WHERE w.admin_id = $adminId AND DATEDIFF(NOW(), em.last_activity) > 7 AND em.date = CURDATE()
";
$inactiveCount = $conn->query($inactiveQuery)->fetch_assoc()['cnt'] ?? 0;

if ($inactiveCount > 0) {
    $recommendations[] = [
        'type' => 'info',
        'title' => 'Inactive Visitors',
        'description' => "$inactiveCount visitors have not been active for over 7 days. Consider a win-back outreach message.",
        'action' => 'View Analytics',
        'link' => 'analytics.php'
    ];
}

$recentGrowthQuery = "
    SELECT COUNT(DISTINCT c.id) as new_customers
    FROM customers c
    JOIN websites w ON c.website_id = w.id
    WHERE w.admin_id = $adminId AND DATE(c.created_at) = CURDATE()
";
$newCustomers = $conn->query($recentGrowthQuery)->fetch_assoc()['new_customers'] ?? 0;

if ($newCustomers > 0) {
    $recommendations[] = [
        'type' => 'success',
        'title' => 'New Visitors Today',
        'description' => "Great news! $newCustomers new visitors were tracked today. Monitor their engagement closely.",
        'action' => 'View Dashboard',
        'link' => 'dashboard.php'
    ];
}

$avgRiskQuery = "
    SELECT AVG(em.churn_risk_score) as avg_risk
    FROM engagement_metrics em
    JOIN websites w ON em.website_id = w.id
    WHERE w.admin_id = $adminId AND em.date = CURDATE()
";
$avgRisk = $conn->query($avgRiskQuery)->fetch_assoc()['avg_risk'] ?? 0;

if ($avgRisk > 50) {
    $recommendations[] = [
        'type' => 'warning',
        'title' => 'High Average Risk Score',
        'description' => "Your average visitor risk score is " . round($avgRisk, 1) . "%. Review your retention strategies.",
        'action' => 'View Analytics',
        'link' => 'analytics.php'
    ];
}

if (empty($recommendations)) {
    $recommendations[] = [
        'type' => 'success',
        'title' => 'Everything Looks Good!',
        'description' => 'No critical issues detected. Keep monitoring visitor engagement.',
        'action' => 'View Dashboard',
        'link' => 'dashboard.php'
    ];
}

$aiTips = [
    'Implement a loyalty program to reward frequent customers',
    'Use personalized email campaigns based on user behavior',
    'Offer exclusive discounts to at-risk customers',
    'Improve website UX to increase engagement time',
    'Send push notifications for inactive users',
    'Create targeted content based on visitor segments'
];
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>AI Recommendations - Customer Retention System</title>
    <link rel="stylesheet" href="../../assets/css/style.css">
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
                <li class="active"><a href="recommendations.php">Recommendations</a></li>
                <li><a href="email-campaigns.php">Retention Outreach</a></li>
                <li><a href="settings.php">Settings</a></li>
                <li><a href="tracking-code.php">Tracking Code</a></li>
                <li><a href="logout.php">Logout</a></li>
            </ul>
        </aside>

        <main class="main-content">
            <div class="page-header">
                <h1>AI-Powered Recommendations</h1>
            </div>

            <div style="background: linear-gradient(135deg, #2196F3 0%, #1976D2 100%); color: white; padding: 20px; border-radius: 10px; margin-bottom: 30px;">
                <h3>🤖 AI Analysis Summary</h3>
                <p>Based on today's data, our AI has generated <?php echo count($recommendations); ?> recommendations to help improve customer retention.</p>
            </div>

            <h2 style="margin-bottom: 20px;">Priority Actions</h2>
            
            <div class="form-row" style="margin-bottom: 30px;">
                <?php foreach ($recommendations as $rec): ?>
                <div class="card" style="flex: 1; border-left: 4px solid <?php 
                    echo $rec['type'] === 'urgent' ? '#f44336' : (
                        $rec['type'] === 'warning' ? '#ff9800' : (
                            $rec['type'] === 'success' ? '#4CAF50' : '#2196F3'
                        )
                    ); ?>;">
                    <h3 style="color: <?php 
                        echo $rec['type'] === 'urgent' ? '#f44336' : (
                            $rec['type'] === 'warning' ? '#ff9800' : (
                                $rec['type'] === 'success' ? '#4CAF50' : '#2196F3'
                            )
                        ); ?>; margin-bottom: 10px;">
                        <?php if ($rec['type'] === 'urgent'): ?>🚨 <?php elseif ($rec['type'] === 'warning'): ?>⚠️ <?php elseif ($rec['type'] === 'success'): ?>✅ <?php else: ?>ℹ️ <?php endif; ?>
                        <?php echo $rec['title']; ?>
                    </h3>
                    <p style="margin-bottom: 15px; color: var(--text-light);"><?php echo $rec['description']; ?></p>
                    <a href="<?php echo $rec['link']; ?>" class="btn btn-primary"><?php echo $rec['action']; ?></a>
                </div>
                <?php endforeach; ?>
            </div>

            <div class="card">
                <div class="card-header">
                    <h2>💡 AI Tips for Better Retention</h2>
                </div>
                <ul style="list-style: none; padding: 0;">
                    <?php foreach ($aiTips as $tip): ?>
                    <li style="padding: 10px 0; border-bottom: 1px solid var(--border-color);">
                        <span style="margin-right: 10px;">•</span><?php echo $tip; ?>
                    </li>
                    <?php endforeach; ?>
                </ul>
            </div>
        </main>
    </div>
</body>
</html>
