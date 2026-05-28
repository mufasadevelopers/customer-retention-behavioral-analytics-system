<?php
header('Content-Type: application/json');

$code = $_POST['code'] ?? $_GET['code'] ?? '';

if (empty($code)) {
    echo json_encode(['success' => false, 'message' => 'Tracking code required']);
    exit;
}

$code = trim($code);

// Connect to database
$conn = new mysqli("localhost", "root", "", "customer_retention_system");
if ($conn->connect_error) {
    echo json_encode(['success' => false, 'message' => 'DB connection failed']);
    exit;
}

$code = $conn->real_escape_string($code);
$result = $conn->query("SELECT id, status FROM websites WHERE tracking_code = '$code'");

if (!$result || $result->num_rows === 0) {
    echo json_encode(['success' => false, 'message' => 'Invalid tracking code: ' . $code]);
    exit;
}

$website = $result->fetch_assoc();
$websiteId = $website['id'];

$sessionId = 'test_' . bin2hex(random_bytes(8));
$ipAddress = '127.0.0.1';

$conn->query("INSERT INTO customers (website_id, session_id, ip_address, user_agent) VALUES ($websiteId, '$sessionId', '$ipAddress', 'Test')");
$customerId = $conn->insert_id;

$eventData = json_encode(['test' => true]);
$conn->query("INSERT INTO behavior_events (customer_id, website_id, event_type, event_data, page_url) VALUES ($customerId, $websiteId, 'test', '$eventData', 'https://test.com')");

$today = date('Y-m-d');
$check = $conn->query("SELECT id FROM engagement_metrics WHERE customer_id = $customerId AND date = '$today'");
if ($check->num_rows > 0) {
    $conn->query("UPDATE engagement_metrics SET page_views = page_views + 1, sessions = sessions + 1 WHERE customer_id = $customerId AND date = '$today'");
} else {
    $conn->query("INSERT INTO engagement_metrics (customer_id, website_id, date, page_views, sessions, total_duration, avg_duration, churn_risk_score, risk_level) VALUES ($customerId, $websiteId, '$today', 1, 1, 30, 30, 10, 'low')");
}

echo json_encode([
    'success' => true,
    'message' => 'Test event sent!',
    'customer_id' => $customerId,
    'tracking_code' => $code,
    'session_id' => $sessionId
]);

$conn->close();
?>