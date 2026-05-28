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

$action = sanitize($_GET['action'] ?? 'list');

switch ($action) {
    case 'list':
        $page = (int)($_GET['page'] ?? 1);
        $limit = (int)($_GET['limit'] ?? 20);
        $offset = ($page - 1) * $limit;
        $risk = sanitize($_GET['risk'] ?? '');
        $website = sanitize($_GET['website'] ?? '');
        
        $whereClause = "WHERE w.admin_id = $adminId";
        if ($risk) $whereClause .= " AND em.risk_level = '$risk'";
        if ($website) $whereClause .= " AND w.id = " . (int)$website;
        
        $query = "
            SELECT DISTINCT c.id, c.session_id, c.ip_address, c.created_at, c.last_activity,
                   em.churn_risk_score, em.risk_level, em.page_views, em.sessions, em.last_activity as metric_updated,
                   w.website_name
            FROM customers c
            JOIN websites w ON c.website_id = w.id
            JOIN engagement_metrics em ON c.id = em.customer_id
            $whereClause
            ORDER BY em.risk_level DESC, c.last_activity DESC
            LIMIT $limit OFFSET $offset
        ";
        
        $result = $conn->query($query);
        $customers = [];
        
        while ($row = $result->fetch_assoc()) {
            $customers[] = $row;
        }
        
        echo json_encode(['success' => true, 'data' => $customers]);
        break;
        
    case 'get':
        $customerId = (int)$_GET['id'] ?? 0;
        
        $query = "
            SELECT c.*, em.churn_risk_score, em.risk_level, em.page_views, em.sessions, em.total_duration,
                   w.website_name
            FROM customers c
            JOIN websites w ON c.website_id = w.id
            JOIN engagement_metrics em ON c.id = em.customer_id
            WHERE c.id = $customerId AND w.admin_id = $adminId
        ";
        
        $result = $conn->query($query);
        
        if ($row = $result->fetch_assoc()) {
            $eventsQuery = "
                SELECT event_type, event_data, page_url, created_at
                FROM behavior_events
                WHERE customer_id = $customerId
                ORDER BY created_at DESC
                LIMIT 50
            ";
            
            $eventsResult = $conn->query($eventsQuery);
            $events = [];
            while ($event = $eventsResult->fetch_assoc()) {
                $events[] = $event;
            }
            
            $row['events'] = $events;
            echo json_encode(['success' => true, 'data' => $row]);
        } else {
            echo json_encode(['success' => false, 'message' => 'Customer not found']);
        }
        break;
        
    default:
        echo json_encode(['success' => false, 'message' => 'Invalid action']);
}
?>
