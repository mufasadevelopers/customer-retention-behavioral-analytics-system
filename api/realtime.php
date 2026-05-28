<?php
require_once '../config/database.php';
require_once '../includes/functions.php';

header('Content-Type: application/json');

if (!isLoggedIn() || !isBusinessOwner()) {
    echo json_encode(['success' => false, 'message' => 'Unauthorized']);
    exit;
}

$adminId = getAdminId();
$db = new Database();
$conn = $db->getConnection();
$action = sanitize($_GET['action'] ?? 'dashboard');

function intValue($value) {
    return (int)($value ?? 0);
}

function floatValue($value) {
    return round((float)($value ?? 0), 1);
}

function buildWebsiteFilter($adminId, $websiteId = 0) {
    $where = "WHERE w.admin_id = " . (int)$adminId;
    if ($websiteId > 0) {
        $where .= " AND w.id = " . (int)$websiteId;
    }
    return $where;
}

if ($action === 'dashboard') {
    $websites = $conn->query("SELECT COUNT(*) as total FROM websites WHERE admin_id = $adminId")->fetch_assoc();

    $customers = $conn->query("
        SELECT COUNT(DISTINCT c.id) as total
        FROM customers c
        JOIN websites w ON c.website_id = w.id
        WHERE w.admin_id = $adminId
    ")->fetch_assoc();

    $events = $conn->query("
        SELECT COUNT(*) as total
        FROM behavior_events be
        JOIN websites w ON be.website_id = w.id
        WHERE w.admin_id = $adminId AND DATE(be.created_at) = CURDATE()
    ")->fetch_assoc();

    $highRisk = $conn->query("
        SELECT COUNT(*) as total
        FROM engagement_metrics em
        JOIN websites w ON em.website_id = w.id
        WHERE w.admin_id = $adminId AND em.risk_level = 'high' AND em.date = CURDATE()
    ")->fetch_assoc();

    $chartResult = $conn->query("
        SELECT DATE(em.date) as date, SUM(em.page_views) as views, COUNT(em.customer_id) as customers
        FROM engagement_metrics em
        JOIN websites w ON em.website_id = w.id
        WHERE w.admin_id = $adminId AND em.date BETWEEN DATE_SUB(CURDATE(), INTERVAL 7 DAY) AND CURDATE()
        GROUP BY DATE(em.date)
        ORDER BY date ASC
    ");
    $chart = [];
    while ($row = $chartResult->fetch_assoc()) {
        $chart[] = [
            'date' => $row['date'],
            'views' => intValue($row['views']),
            'customers' => intValue($row['customers'])
        ];
    }

    $riskResult = $conn->query("
        SELECT em.customer_id, em.churn_risk_score, em.updated_at, c.session_id
        FROM engagement_metrics em
        JOIN customers c ON em.customer_id = c.id
        JOIN websites w ON em.website_id = w.id
        WHERE w.admin_id = $adminId AND em.risk_level = 'high' AND em.date = CURDATE()
        ORDER BY em.churn_risk_score DESC LIMIT 5
    ");
    $riskCustomers = [];
    while ($row = $riskResult->fetch_assoc()) {
        $riskCustomers[] = $row;
    }

    $processing = $conn->query("
        SELECT
            COUNT(*) as events_last_minute,
            MAX(be.created_at) as last_event_at
        FROM behavior_events be
        JOIN websites w ON be.website_id = w.id
        WHERE w.admin_id = $adminId AND be.created_at >= DATE_SUB(NOW(), INTERVAL 1 MINUTE)
    ")->fetch_assoc();

    echo json_encode([
        'success' => true,
        'generated_at' => date('Y-m-d H:i:s'),
        'stats' => [
            'websites' => intValue($websites['total'] ?? 0),
            'customers' => intValue($customers['total'] ?? 0),
            'events_today' => intValue($events['total'] ?? 0),
            'high_risk' => intValue($highRisk['total'] ?? 0),
            'events_last_minute' => intValue($processing['events_last_minute'] ?? 0),
            'last_event_at' => $processing['last_event_at'] ?? null
        ],
        'chart' => $chart,
        'high_risk_customers' => $riskCustomers
    ]);
    exit;
}

if ($action === 'analytics') {
    $website = (int)($_GET['website'] ?? 0);
    $dateRange = (int)($_GET['range'] ?? 7);
    if (!in_array($dateRange, [7, 14, 30, 90], true)) {
        $dateRange = 7;
    }

    $whereClause = buildWebsiteFilter($adminId, $website);
    $startDate = date('Y-m-d', strtotime("-{$dateRange} days"));

    $summary = $conn->query("
        SELECT
            COUNT(DISTINCT em.customer_id) as total_customers,
            SUM(em.page_views) as total_views,
            SUM(em.sessions) as total_sessions,
            AVG(em.churn_risk_score) as avg_risk_score,
            SUM(CASE WHEN em.risk_level = 'high' THEN 1 ELSE 0 END) as high_risk,
            SUM(CASE WHEN em.risk_level = 'medium' THEN 1 ELSE 0 END) as medium_risk,
            SUM(CASE WHEN em.risk_level = 'low' THEN 1 ELSE 0 END) as low_risk
        FROM engagement_metrics em
        JOIN websites w ON em.website_id = w.id
        $whereClause AND em.date BETWEEN '$startDate' AND CURDATE()
    ")->fetch_assoc();

    $timelineResult = $conn->query("
        SELECT
            DATE(em.date) as date,
            COUNT(em.customer_id) as total_customers,
            SUM(em.page_views) as total_views,
            AVG(em.churn_risk_score) as avg_risk_score
        FROM engagement_metrics em
        JOIN websites w ON em.website_id = w.id
        $whereClause AND em.date BETWEEN '$startDate' AND CURDATE()
        GROUP BY DATE(em.date)
        ORDER BY date ASC
    ");
    $timeline = [];
    while ($row = $timelineResult->fetch_assoc()) {
        $timeline[] = [
            'date' => $row['date'],
            'total_customers' => intValue($row['total_customers']),
            'total_views' => intValue($row['total_views']),
            'avg_risk_score' => floatValue($row['avg_risk_score'])
        ];
    }

    echo json_encode([
        'success' => true,
        'generated_at' => date('Y-m-d H:i:s'),
        'summary' => [
            'total_customers' => intValue($summary['total_customers'] ?? 0),
            'total_views' => intValue($summary['total_views'] ?? 0),
            'total_sessions' => intValue($summary['total_sessions'] ?? 0),
            'avg_risk_score' => floatValue($summary['avg_risk_score'] ?? 0),
            'high_risk' => intValue($summary['high_risk'] ?? 0),
            'medium_risk' => intValue($summary['medium_risk'] ?? 0),
            'low_risk' => intValue($summary['low_risk'] ?? 0)
        ],
        'timeline' => $timeline
    ]);
    exit;
}

echo json_encode(['success' => false, 'message' => 'Invalid action']);
?>
