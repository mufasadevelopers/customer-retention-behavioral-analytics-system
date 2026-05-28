<?php
header('Content-Type: application/json');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: POST, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type');

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    exit;
}

require_once '../config/database.php';
require_once '../includes/functions.php';

$data = json_decode(file_get_contents('php://input'), true);

if (!$data || !isset($data['code'])) {
    echo json_encode(['success' => false, 'message' => 'Invalid data']);
    exit;
}

$trackingCode = sanitize($data['code']);
$eventType = sanitize($data['type'] ?? 'pageview');
$eventUrl = sanitize($data['url'] ?? '');
$referrer = sanitize($data['referrer'] ?? ($data['ref'] ?? ''));
$userAgent = sanitize($data['userAgent'] ?? ($data['ua'] ?? ($_SERVER['HTTP_USER_AGENT'] ?? '')));
$sessionId = sanitize($data['sessionId'] ?? ($data['sid'] ?? ''));
$timestamp = sanitize($data['timestamp'] ?? ($data['ts'] ?? ''));
$customerEmail = sanitize($data['customerEmail'] ?? ($data['email'] ?? ''));
$customerName = sanitize($data['customerName'] ?? ($data['name'] ?? ''));
$externalId = sanitize($data['externalId'] ?? ($data['customerId'] ?? ''));
$eventPayload = is_array($data['data'] ?? null) ? $data['data'] : [];
$duration = isset($eventPayload['duration']) ? max(0, (int)$eventPayload['duration']) : 0;

$db = new Database();
$conn = $db->getConnection();

$stmt = $conn->prepare("
    SELECT id, admin_id, track_pageviews, track_clicks, track_forms, track_ecommerce
    FROM websites
    WHERE tracking_code = ? AND status = 'active'
");
$stmt->bind_param("s", $trackingCode);
$stmt->execute();
$result = $stmt->get_result();

if ($result->num_rows === 0) {
    echo json_encode(['success' => false, 'message' => 'Invalid tracking code']);
    exit;
}

$website = $result->fetch_assoc();
$websiteId = $website['id'];

$allowedEvents = ['identify', 'page_exit'];
if ((int)($website['track_pageviews'] ?? 1) === 1) {
    $allowedEvents[] = 'pageview';
    $allowedEvents[] = 'scroll_depth';
    $allowedEvents[] = 'article_read';
}
if ((int)($website['track_clicks'] ?? 1) === 1) {
    $allowedEvents[] = 'click';
    $allowedEvents[] = 'external_link_click';
}
if ((int)($website['track_forms'] ?? 1) === 1) {
    $allowedEvents[] = 'form_submit';
    $allowedEvents[] = 'newsletter_signup';
    $allowedEvents[] = 'comment_submit';
    $allowedEvents[] = 'site_search';
}
if ((int)($website['track_ecommerce'] ?? 1) === 1) {
    $allowedEvents = array_merge($allowedEvents, ['add_to_cart', 'checkout_click', 'checkout_view', 'checkout_submit', 'purchase', 'order_complete']);
}

if (!in_array($eventType, $allowedEvents, true)) {
    echo json_encode(['success' => true, 'ignored' => true, 'message' => 'Event disabled for this website']);
    exit;
}

$ipAddress = $_SERVER['REMOTE_ADDR'] ?? 'Unknown';

if ($sessionId) {
    if ($customerEmail && !filter_var($customerEmail, FILTER_VALIDATE_EMAIL)) {
        $customerEmail = '';
    }

    $stmt = $conn->prepare("
        SELECT id FROM customers
        WHERE website_id = ?
          AND (
              session_id = ?
              OR (? <> '' AND external_id = ?)
              OR (? <> '' AND email = ?)
          )
        ORDER BY id ASC
        LIMIT 1
    ");
    $stmt->bind_param("isssss", $websiteId, $sessionId, $externalId, $externalId, $customerEmail, $customerEmail);
    $stmt->execute();
    $result = $stmt->get_result();
    
    if ($result->num_rows > 0) {
        $customer = $result->fetch_assoc();
        $customerId = $customer['id'];
        $stmt = $conn->prepare("
            UPDATE customers
            SET last_activity = NOW(),
                ip_address = ?,
                session_id = ?,
                user_agent = COALESCE(NULLIF(?, ''), user_agent)
            WHERE id = ?
        ");
        $stmt->bind_param("sssi", $ipAddress, $sessionId, $userAgent, $customerId);
        $stmt->execute();
    } else {
        $stmt = $conn->prepare("INSERT INTO customers (website_id, session_id, ip_address, user_agent) VALUES (?, ?, ?, ?)");
        $stmt->bind_param("isss", $websiteId, $sessionId, $ipAddress, $userAgent);
        $stmt->execute();
        $customerId = $stmt->insert_id;
    }
} else {
    echo json_encode(['success' => false, 'message' => 'No session ID']);
    exit;
}

if ($customerEmail || $customerName || $externalId) {
    $stmt = $conn->prepare("
        UPDATE customers
        SET email = COALESCE(NULLIF(?, ''), email),
            name = COALESCE(NULLIF(?, ''), name),
            external_id = COALESCE(NULLIF(?, ''), external_id)
        WHERE id = ?
    ");
    $stmt->bind_param("sssi", $customerEmail, $customerName, $externalId, $customerId);
    $stmt->execute();
}

$eventData = json_encode($eventPayload);
$stmt = $conn->prepare("INSERT INTO behavior_events (customer_id, website_id, event_type, event_data, page_url, session_duration) VALUES (?, ?, ?, ?, ?, ?)");
$stmt->bind_param("iisssi", $customerId, $websiteId, $eventType, $eventData, $eventUrl, $duration);
$stmt->execute();

updateEngagementMetrics($conn, $customerId, $websiteId, $eventType, $duration);

echo json_encode(['success' => true, 'sessionId' => $sessionId]);

function updateEngagementMetrics($conn, $customerId, $websiteId, $eventType, $duration = 0) {
    $today = date('Y-m-d');
    
    $stmt = $conn->prepare("SELECT id, page_views, sessions, total_duration FROM engagement_metrics WHERE customer_id = ? AND date = ?");
    $stmt->bind_param("is", $customerId, $today);
    $stmt->execute();
    $result = $stmt->get_result();
    
    if ($result->num_rows > 0) {
        $metrics = $result->fetch_assoc();
        $newPageViews = $metrics['page_views'] + ($eventType === 'pageview' ? 1 : 0);
        $newSessions = $metrics['sessions'];
        $newDuration = $metrics['total_duration'] + $duration;
        $newSessions = max((int)$newSessions, 1);
        $avgDuration = $newSessions > 0 ? (int)round($newDuration / $newSessions) : 0;
        
        $stmt = $conn->prepare("UPDATE engagement_metrics SET page_views = ?, sessions = ?, total_duration = ?, avg_duration = ?, last_activity = NOW() WHERE id = ?");
        $stmt->bind_param("iiiii", $newPageViews, $newSessions, $newDuration, $avgDuration, $metrics['id']);
        $stmt->execute();
    } else {
        $pageViews = $eventType === 'pageview' ? 1 : 0;
        $avgDuration = $duration;
        $stmt = $conn->prepare("INSERT INTO engagement_metrics (customer_id, website_id, date, page_views, sessions, total_duration, avg_duration, last_activity) VALUES (?, ?, ?, ?, 1, ?, ?, NOW())");
        $stmt->bind_param("iisiii", $customerId, $websiteId, $today, $pageViews, $duration, $avgDuration);
        $stmt->execute();
    }
    
    calculateRiskScore($conn, $customerId, $websiteId);
}

function calculateRiskScore($conn, $customerId, $websiteId) {
    $today = date('Y-m-d');
    $weekAgo = date('Y-m-d', strtotime('-7 days'));
    
    $stmt = $conn->prepare("
        SELECT 
            COUNT(*) as total_days,
            SUM(page_views) as total_views,
            SUM(sessions) as total_sessions,
            AVG(avg_duration) as avg_duration,
            DATEDIFF(NOW(), MAX(last_activity)) as days_inactive
        FROM engagement_metrics 
        WHERE customer_id = ? AND date BETWEEN ? AND ?
    ");
    $stmt->bind_param("iss", $customerId, $weekAgo, $today);
    $stmt->execute();
    $result = $stmt->get_result();
    $metrics = $result->fetch_assoc();
    
    $riskScore = 0;
    
    if ($metrics['days_inactive'] > 7) {
        $riskScore += 40;
    } elseif ($metrics['days_inactive'] > 3) {
        $riskScore += 20;
    }
    
    $avgViewsPerDay = $metrics['total_views'] / max($metrics['total_days'], 1);
    if ($avgViewsPerDay < 1) {
        $riskScore += 30;
    } elseif ($avgViewsPerDay < 3) {
        $riskScore += 15;
    }
    
    $avgSessionsPerDay = $metrics['total_sessions'] / max($metrics['total_days'], 1);
    if ($avgSessionsPerDay < 1) {
        $riskScore += 30;
    } elseif ($avgSessionsPerDay < 2) {
        $riskScore += 15;
    }

    $eventsStmt = $conn->prepare("
        SELECT
            SUM(CASE WHEN event_type = 'page_exit' AND CAST(JSON_UNQUOTE(JSON_EXTRACT(event_data, '$.duration')) AS UNSIGNED) < 15 THEN 1 ELSE 0 END) as short_visits,
            SUM(CASE WHEN event_type = 'add_to_cart' THEN 1 ELSE 0 END) as add_to_cart_events,
            SUM(CASE WHEN event_type IN ('checkout_view', 'checkout_submit') OR page_url LIKE '%checkout%' THEN 1 ELSE 0 END) as checkout_events,
            SUM(CASE WHEN event_type IN ('purchase', 'order_complete') OR page_url LIKE '%order-received%' OR page_url LIKE '%thank-you%' THEN 1 ELSE 0 END) as purchase_events,
            SUM(CASE WHEN event_type = 'article_read' THEN 1 ELSE 0 END) as article_reads,
            SUM(CASE WHEN event_type = 'scroll_depth' AND CAST(JSON_UNQUOTE(JSON_EXTRACT(event_data, '$.percent')) AS UNSIGNED) >= 75 THEN 1 ELSE 0 END) as deep_scrolls,
            SUM(CASE WHEN event_type IN ('newsletter_signup', 'comment_submit') THEN 1 ELSE 0 END) as blog_conversions
        FROM behavior_events
        WHERE customer_id = ? AND website_id = ? AND created_at >= DATE_SUB(NOW(), INTERVAL 7 DAY)
    ");
    $eventsStmt->bind_param("ii", $customerId, $websiteId);
    $eventsStmt->execute();
    $eventSignals = $eventsStmt->get_result()->fetch_assoc();

    $shortVisits = (int)($eventSignals['short_visits'] ?? 0);
    $addToCartEvents = (int)($eventSignals['add_to_cart_events'] ?? 0);
    $checkoutEvents = (int)($eventSignals['checkout_events'] ?? 0);
    $purchaseEvents = (int)($eventSignals['purchase_events'] ?? 0);
    $articleReads = (int)($eventSignals['article_reads'] ?? 0);
    $deepScrolls = (int)($eventSignals['deep_scrolls'] ?? 0);
    $blogConversions = (int)($eventSignals['blog_conversions'] ?? 0);

    if ($shortVisits > 0) {
        $riskScore += 45;
    }

    if ($addToCartEvents > 0 && $purchaseEvents === 0) {
        $riskScore += 35;
    }

    if ($checkoutEvents > 0 && $purchaseEvents === 0) {
        $riskScore += 70;
    }

    if (($articleReads > 0 || $deepScrolls > 0) && $blogConversions === 0 && $purchaseEvents === 0) {
        $riskScore += 20;
    }

    if ($blogConversions > 0 || $purchaseEvents > 0) {
        $riskScore = max(0, $riskScore - 35);
    }
    
    $riskScore = min($riskScore, 100);
    
    $riskLevel = 'low';
    if ($riskScore >= 70) {
        $riskLevel = 'high';
    } elseif ($riskScore >= 40) {
        $riskLevel = 'medium';
    }
    
    $stmt = $conn->prepare("UPDATE engagement_metrics SET churn_risk_score = ?, risk_level = ? WHERE customer_id = ? AND date = ?");
    $stmt->bind_param("dsis", $riskScore, $riskLevel, $customerId, $today);
    $stmt->execute();
}
?>
