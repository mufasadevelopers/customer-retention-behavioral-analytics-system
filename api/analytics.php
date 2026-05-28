<?php
require_once '../config/database.php';
require_once '../includes/functions.php';

header('Content-Type: application/json');

if (!isLoggedIn()) {
    echo json_encode(['success' => false, 'message' => 'Unauthorized']);
    exit;
}

if (!isBusinessOwner()) {
    echo json_encode(['success' => false, 'message' => 'Forbidden']);
    exit;
}

$adminId = getAdminId();
$db = new Database();
$conn = $db->getConnection();

$action = sanitize($_GET['action'] ?? 'summary');

switch ($action) {
    case 'summary':
        $website = (int)$_GET['website'] ?? 0;
        $dateRange = (int)($_GET['range'] ?? 7);
        if (!in_array($dateRange, [7, 14, 30, 90], true)) {
            $dateRange = 7;
        }
        
        $whereClause = "WHERE w.admin_id = $adminId";
        if ($website) $whereClause .= " AND w.id = $website";
        
        $startDate = date('Y-m-d', strtotime("-{$dateRange} days"));
        
        $query = "
            SELECT 
                COUNT(DISTINCT em.customer_id) as total_customers,
                SUM(em.page_views) as total_page_views,
                SUM(em.sessions) as total_sessions,
                AVG(em.churn_risk_score) as avg_risk_score,
                SUM(CASE WHEN em.risk_level = 'high' THEN 1 ELSE 0 END) as high_risk,
                SUM(CASE WHEN em.risk_level = 'medium' THEN 1 ELSE 0 END) as medium_risk,
                SUM(CASE WHEN em.risk_level = 'low' THEN 1 ELSE 0 END) as low_risk
            FROM engagement_metrics em
            JOIN websites w ON em.website_id = w.id
            $whereClause AND em.date BETWEEN '$startDate' AND CURDATE()
        ";
        
        $result = $conn->query($query);
        $data = $result->fetch_assoc();
        
        echo json_encode(['success' => true, 'data' => $data]);
        break;
        
    case 'timeline':
        $website = (int)$_GET['website'] ?? 0;
        $dateRange = (int)($_GET['range'] ?? 7);
        if (!in_array($dateRange, [7, 14, 30, 90], true)) {
            $dateRange = 7;
        }
        
        $whereClause = "WHERE w.admin_id = $adminId";
        if ($website) $whereClause .= " AND w.id = $website";
        
        $startDate = date('Y-m-d', strtotime("-{$dateRange} days"));
        
        $query = "
            SELECT 
                DATE(em.date) as date,
                COUNT(em.customer_id) as customers,
                SUM(em.page_views) as page_views,
                SUM(em.sessions) as sessions,
                AVG(em.churn_risk_score) as avg_risk_score,
                SUM(CASE WHEN em.risk_level = 'high' THEN 1 ELSE 0 END) as high_risk,
                SUM(CASE WHEN em.risk_level = 'medium' THEN 1 ELSE 0 END) as medium_risk,
                SUM(CASE WHEN em.risk_level = 'low' THEN 1 ELSE 0 END) as low_risk
            FROM engagement_metrics em
            JOIN websites w ON em.website_id = w.id
            $whereClause AND em.date BETWEEN '$startDate' AND CURDATE()
            GROUP BY DATE(em.date)
            ORDER BY date ASC
        ";
        
        $result = $conn->query($query);
        $data = [];
        
        while ($row = $result->fetch_assoc()) {
            $data[] = $row;
        }
        
        echo json_encode(['success' => true, 'data' => $data]);
        break;
        
    case 'risk_distribution':
        $website = (int)$_GET['website'] ?? 0;
        
        $whereClause = "WHERE w.admin_id = $adminId";
        if ($website) $whereClause .= " AND w.id = $website";
        
        $query = "
            SELECT 
                em.risk_level,
                COUNT(*) as count,
                ROUND(COUNT(*) * 100.0 / (SELECT COUNT(*) FROM engagement_metrics em2 JOIN websites w2 ON em2.website_id = w2.id WHERE w2.admin_id = $adminId), 1) as percentage
            FROM engagement_metrics em
            JOIN websites w ON em.website_id = w.id
            $whereClause AND em.date = CURDATE()
            GROUP BY em.risk_level
        ";
        
        $result = $conn->query($query);
        $data = [];
        
        while ($row = $result->fetch_assoc()) {
            $data[] = $row;
        }
        
        echo json_encode(['success' => true, 'data' => $data]);
        break;
        
    default:
        echo json_encode(['success' => false, 'message' => 'Invalid action']);
}
?>
