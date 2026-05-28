<?php
header('Content-Type: application/json');
require_once '../config/database.php';
require_once '../includes/functions.php';

$code = sanitize($_GET['code'] ?? '');

if (!$code) {
    echo json_encode(['success' => false, 'message' => 'Tracking code required']);
    exit;
}

$db = new Database();
$conn = $db->getConnection();

$stmt = $conn->prepare("
    SELECT w.id, w.website_name, w.website_url, w.status,
           (SELECT COUNT(*) FROM behavior_events WHERE website_id = w.id AND DATE(created_at) >= DATE_SUB(CURDATE(), INTERVAL 1 DAY)) as today_events,
           (SELECT COUNT(*) FROM customers WHERE website_id = w.id) as total_customers,
           (SELECT MAX(created_at) FROM behavior_events WHERE website_id = w.id) as last_event
    FROM websites w
    WHERE w.tracking_code = ?
");
$stmt->bind_param("s", $code);
$stmt->execute();
$result = $stmt->get_result();

if ($row = $result->fetch_assoc()) {
    echo json_encode([
        'success' => true,
        'website' => $row['website_name'],
        'url' => $row['website_url'],
        'status' => $row['status'],
        'today_events' => $row['today_events'],
        'total_customers' => $row['total_customers'],
        'last_event' => $row['last_event'],
        'tracking_working' => $row['today_events'] > 0
    ]);
} else {
    echo json_encode(['success' => false, 'message' => 'Invalid tracking code']);
}
?>
