<?php
require_once '../../config/database.php';
require_once '../../includes/functions.php';
requireBusinessOwner();

$adminId = getAdminId();
$db = new Database();
$conn = $db->getConnection();

$customerId = (int)($_GET['id'] ?? 0);

if (!$customerId) {
    header('Location: customers.php');
    exit;
}

$query = "
    SELECT c.*, em.churn_risk_score, em.risk_level, em.page_views, em.sessions, em.total_duration, em.avg_duration, em.date as metric_date,
           w.website_name
    FROM customers c
    JOIN websites w ON c.website_id = w.id
    LEFT JOIN engagement_metrics em ON c.id = em.customer_id
    WHERE c.id = $customerId AND w.admin_id = $adminId
";

$result = $conn->query($query);
$customer = $result->fetch_assoc();

if (!$customer) {
    header('Location: customers.php');
    exit;
}

$eventsQuery = "
    SELECT event_type, event_data, page_url, session_duration, created_at
    FROM behavior_events
    WHERE customer_id = $customerId
    ORDER BY created_at DESC
    LIMIT 20
";

$eventsResult = $conn->query($eventsQuery);

$historyQuery = "
    SELECT date, page_views, sessions, avg_duration, churn_risk_score, risk_level
    FROM engagement_metrics
    WHERE customer_id = $customerId
    ORDER BY date DESC
    LIMIT 30
";

$historyResult = $conn->query($historyQuery);
$historyData = [];
while ($row = $historyResult->fetch_assoc()) {
    $historyData[] = $row;
}

$signalsQuery = "
    SELECT event_type, event_data, page_url, session_duration, created_at
    FROM behavior_events
    WHERE customer_id = $customerId
    ORDER BY created_at ASC
";
$signalsResult = $conn->query($signalsQuery);
$signals = [
    'pageviews' => 0,
    'clicks' => 0,
    'add_to_cart' => 0,
    'checkout' => 0,
    'purchase' => 0,
    'short_exits' => 0,
    'long_views' => 0,
    'total_duration' => 0,
    'product_pages' => 0,
    'article_reads' => 0,
    'deep_scrolls' => 0,
    'newsletter_signups' => 0,
    'last_checkout_url' => '',
    'last_product_url' => '',
    'last_article_url' => '',
    'last_event_at' => ''
];

while ($event = $signalsResult->fetch_assoc()) {
    $type = $event['event_type'];
    $url = $event['page_url'] ?? '';
    $payload = json_decode($event['event_data'] ?? '', true);
    $duration = (int)($event['session_duration'] ?? 0);
    if (!$duration && is_array($payload) && isset($payload['duration'])) {
        $duration = (int)$payload['duration'];
    }

    if ($type === 'pageview') $signals['pageviews']++;
    if ($type === 'click') $signals['clicks']++;
    if ($type === 'add_to_cart') $signals['add_to_cart']++;
    if (in_array($type, ['checkout_click', 'checkout_view', 'checkout_submit'], true) || stripos($url, 'checkout') !== false) {
        $signals['checkout']++;
        $signals['last_checkout_url'] = $url;
    }
    if (in_array($type, ['purchase', 'order_complete'], true) || stripos($url, 'order-received') !== false || stripos($url, 'thank-you') !== false) {
        $signals['purchase']++;
    }
    if ($type === 'page_exit') {
        $signals['total_duration'] += $duration;
        if ($duration > 0 && $duration < 15) $signals['short_exits']++;
        if ($duration >= 60) $signals['long_views']++;
    }
    if (stripos($url, '/product/') !== false) {
        $signals['product_pages']++;
        $signals['last_product_url'] = $url;
    }
    if ($type === 'article_read') {
        $signals['article_reads']++;
        $signals['last_article_url'] = $url;
    }
    if ($type === 'scroll_depth' && is_array($payload) && (int)($payload['percent'] ?? 0) >= 75) {
        $signals['deep_scrolls']++;
    }
    if (in_array($type, ['newsletter_signup', 'comment_submit'], true)) {
        $signals['newsletter_signups']++;
    }
    $signals['last_event_at'] = $event['created_at'];
}

$riskDiagnosis = [
    'type' => 'Low Engagement',
    'severity' => 'low',
    'summary' => 'This customer has limited engagement so far.',
    'evidence' => 'No strong abandonment signal has been detected yet.',
    'action' => 'Keep monitoring activity and wait for more behavior data.'
];

if ($signals['checkout'] > 0 && $signals['purchase'] === 0) {
    $riskDiagnosis = [
        'type' => 'Checkout Abandonment',
        'severity' => 'high',
        'summary' => 'Customer reached checkout but left before completing purchase.',
        'evidence' => 'Checkout activity detected at ' . ($signals['last_checkout_url'] ?: 'checkout page') . ' with no purchase event.',
        'action' => 'Send a cart recovery or checkout reminder email with a small incentive.'
    ];
} elseif ($signals['add_to_cart'] > 0 && $signals['purchase'] === 0) {
    $riskDiagnosis = [
        'type' => 'Cart Abandonment',
        'severity' => 'high',
        'summary' => 'Customer added a product to cart but did not purchase.',
        'evidence' => $signals['add_to_cart'] . ' add-to-cart event(s), no purchase event.',
        'action' => 'Send a cart reminder and show related product/discount recommendations.'
    ];
} elseif ($signals['short_exits'] >= 2) {
    $riskDiagnosis = [
        'type' => 'Short Visit / Bounce Risk',
        'severity' => 'medium',
        'summary' => 'Customer is leaving pages quickly.',
        'evidence' => $signals['short_exits'] . ' short page exit(s) under 15 seconds.',
        'action' => 'Improve landing/product page clarity and use a gentle re-engagement offer.'
    ];
} elseif ($signals['product_pages'] >= 2 || $signals['total_duration'] >= 60) {
    $riskDiagnosis = [
        'type' => 'Interested But Undecided',
        'severity' => 'medium',
        'summary' => 'Customer browsed products or spent meaningful time but did not buy.',
        'evidence' => $signals['product_pages'] . ' product interaction(s), total tracked duration ' . $signals['total_duration'] . ' seconds.',
        'action' => 'Send product recommendations, social proof, or a limited-time offer.'
    ];
} elseif (($signals['article_reads'] > 0 || $signals['deep_scrolls'] > 0) && $signals['newsletter_signups'] === 0) {
    $riskDiagnosis = [
        'type' => 'Engaged Blog Reader',
        'severity' => 'medium',
        'summary' => 'Customer is reading content but has not converted into a subscriber or lead.',
        'evidence' => $signals['article_reads'] . ' article read event(s) and ' . $signals['deep_scrolls'] . ' deep scroll event(s).',
        'action' => 'Send a topic-based follow-up or invite the visitor to subscribe for updates.'
    ];
}

$journeyStage = 'Browsing';
if ($signals['purchase'] > 0) {
    $journeyStage = 'Purchased';
} elseif ($signals['checkout'] > 0) {
    $journeyStage = 'Checkout';
} elseif ($signals['add_to_cart'] > 0) {
    $journeyStage = 'Cart';
} elseif ($signals['product_pages'] > 0) {
    $journeyStage = 'Product Interest';
} elseif ($signals['article_reads'] > 0 || $signals['deep_scrolls'] > 0) {
    $journeyStage = 'Blog Reader';
}

$customerName = trim($customer['name'] ?? '') ?: 'Customer';
$businessName = trim($customer['website_name'] ?? '') ?: 'our store';
$retentionSubject = 'A quick follow-up for you, {{name}}';
$retentionMessage = "Hello {{name}},\n\nWe noticed your recent activity on " . $businessName . " and wanted to help you continue from where you left off.\n\nIf you need support or a recommendation, we are here to help.\n\nThank you,\n" . $businessName;

if ($riskDiagnosis['type'] === 'Checkout Abandonment') {
    $retentionSubject = 'Still interested in your order, {{name}}?';
    $retentionMessage = "Hello {{name}},\n\nWe noticed you reached checkout but did not complete your purchase. If anything stopped you, we would be happy to help.\n\nYou can return to complete your order, and we can also offer a small incentive to make the decision easier.\n\nThank you,\n" . $businessName;
} elseif ($riskDiagnosis['type'] === 'Cart Abandonment') {
    $retentionSubject = 'Your cart is still waiting, {{name}}';
    $retentionMessage = "Hello {{name}},\n\nYou added an item to your cart but did not complete the purchase. Your selected item may still be available.\n\nHere is a friendly reminder to return and complete your order. We can also help if you had any question before buying.\n\nThank you,\n" . $businessName;
} elseif ($riskDiagnosis['type'] === 'Interested But Undecided') {
    $retentionSubject = 'Need help choosing, {{name}}?';
    $retentionMessage = "Hello {{name}},\n\nWe noticed you spent time browsing products on " . $businessName . ". That usually means you are comparing options or looking for the right fit.\n\nWe can help with recommendations, product details, or a limited-time offer if you are still interested.\n\nThank you,\n" . $businessName;
} elseif ($riskDiagnosis['type'] === 'Short Visit / Bounce Risk') {
    $retentionSubject = 'Can we help you find what you need, {{name}}?';
    $retentionMessage = "Hello {{name}},\n\nWe noticed your visit was very short, so you may not have found what you needed.\n\nIf you are still interested, we can help you find the right product or share a quick offer to make your next visit easier.\n\nThank you,\n" . $businessName;
} elseif ($riskDiagnosis['type'] === 'Engaged Blog Reader') {
    $retentionSubject = 'More useful reads for you, {{name}}';
    $retentionMessage = "Hello {{name}},\n\nWe noticed you spent time reading our blog content on " . $businessName . ". You may enjoy a few related articles, updates, or helpful resources from us.\n\nYou can subscribe for future posts and recommendations based on your interest.\n\nThank you,\n" . $businessName;
}

$retentionUrl = 'email-campaigns.php?customer_id=' . (int)$customerId
    . '&subject=' . urlencode($retentionSubject)
    . '&message=' . urlencode($retentionMessage);

function describeIpLocation($ip) {
    $ip = trim((string)$ip);
    if ($ip === '' || strtolower($ip) === 'unknown') {
        return ['ip' => 'Unknown', 'location' => 'Unknown', 'type' => 'Unknown'];
    }

    if ($ip === '::1' || $ip === '127.0.0.1') {
        return ['ip' => $ip, 'location' => 'Localhost / same machine', 'type' => 'Local test visitor'];
    }

    if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)) {
        return ['ip' => $ip, 'location' => 'Public IP, country lookup not configured', 'type' => 'Public visitor'];
    }

    return ['ip' => $ip, 'location' => 'Private/local network', 'type' => 'Private visitor'];
}

function eventPresentation($type, $url, $eventData = []) {
    $map = [
        'pageview' => ['label' => 'Page Viewed', 'badge' => 'badge-active', 'detail' => 'Customer opened this page.'],
        'page_exit' => ['label' => 'Page Exit', 'badge' => 'badge-medium', 'detail' => 'Customer left this page.'],
        'click' => ['label' => 'Clicked', 'badge' => 'badge-low', 'detail' => 'Customer clicked an element.'],
        'identify' => ['label' => 'Customer Identified', 'badge' => 'badge-active', 'detail' => 'Email/name identity was captured.'],
        'form_submit' => ['label' => 'Form Submitted', 'badge' => 'badge-active', 'detail' => 'Customer submitted a form.'],
        'newsletter_signup' => ['label' => 'Newsletter Signup', 'badge' => 'badge-active', 'detail' => 'Customer shared an email through a subscription form.'],
        'comment_submit' => ['label' => 'Comment Submitted', 'badge' => 'badge-active', 'detail' => 'Customer commented on blog content.'],
        'site_search' => ['label' => 'Site Search', 'badge' => 'badge-low', 'detail' => 'Customer searched the blog or website.'],
        'scroll_depth' => ['label' => 'Deep Scroll', 'badge' => 'badge-medium', 'detail' => 'Customer scrolled through the content.'],
        'article_read' => ['label' => 'Article Read', 'badge' => 'badge-active', 'detail' => 'Customer spent meaningful time reading an article.'],
        'external_link_click' => ['label' => 'External Link Clicked', 'badge' => 'badge-low', 'detail' => 'Customer clicked a link leaving the site.'],
        'add_to_cart' => ['label' => 'Added To Cart', 'badge' => 'badge-medium', 'detail' => 'Customer showed purchase intent.'],
        'checkout_click' => ['label' => 'Clicked Checkout', 'badge' => 'badge-medium', 'detail' => 'Customer moved toward checkout.'],
        'checkout_view' => ['label' => 'Checkout Viewed', 'badge' => 'badge-high', 'detail' => 'Customer reached checkout page.'],
        'checkout_submit' => ['label' => 'Checkout Submitted', 'badge' => 'badge-high', 'detail' => 'Customer submitted checkout form.'],
        'purchase' => ['label' => 'Purchase Completed', 'badge' => 'badge-active', 'detail' => 'Customer completed purchase.'],
        'order_complete' => ['label' => 'Order Completed', 'badge' => 'badge-active', 'detail' => 'Customer completed order.'],
        'test' => ['label' => 'Test Event', 'badge' => 'badge-low', 'detail' => 'Manual test event.']
    ];

    $presentation = $map[$type] ?? ['label' => ucwords(str_replace('_', ' ', $type)), 'badge' => 'badge-low', 'detail' => 'Tracked customer activity.'];

    if ($type === 'page_exit') {
        $duration = 0;
        if (is_array($eventData) && isset($eventData['duration'])) {
            $duration = (int)$eventData['duration'];
        }
        if ($duration > 0 && $duration < 15) {
            $presentation['label'] = 'Quick Exit';
            $presentation['badge'] = 'badge-high';
            $presentation['detail'] = 'Left quickly, possible bounce risk.';
        } elseif ($duration >= 60) {
            $presentation['label'] = 'Long Visit Ended';
            $presentation['badge'] = 'badge-active';
            $presentation['detail'] = 'Spent meaningful time before leaving.';
        }
    }

    if (stripos($url, '/product/') !== false && $type === 'pageview') {
        $presentation['label'] = 'Product Viewed';
        $presentation['detail'] = 'Customer viewed a product page.';
    }

    return $presentation;
}

function friendlyPageLabel($url) {
    if (!$url) return 'Unknown page';
    $path = parse_url($url, PHP_URL_PATH) ?: $url;
    $path = trim($path, '/');
    if ($path === '' || $path === 'wordpress') return 'Home page';
    $path = preg_replace('/^wordpress\//', '', $path);
    return ucwords(str_replace(['-', '/'], [' ', ' / '], $path));
}

$ipInfo = describeIpLocation($customer['ip_address'] ?? '');
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Visitor Details - Customer Retention System</title>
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
                <li class="active"><a href="customers.php">Visitors</a></li>
                <li><a href="analytics.php">Analytics</a></li>
                <li><a href="settings.php">Settings</a></li>
                <li><a href="tracking-code.php">Tracking Code</a></li>
                <li><a href="logout.php">Logout</a></li>
            </ul>
        </aside>

        <main class="main-content">
            <div class="page-header">
                <h1>Visitor Details</h1>
                <a href="customers.php" class="btn">Back to Visitors</a>
            </div>

            <div class="form-row">
                <div class="stat-card">
                    <h3>Risk Score</h3>
                    <div class="value" style="color: <?php echo ($customer['risk_level'] ?? '') === 'high' ? '#f44336' : (($customer['risk_level'] ?? '') === 'medium' ? '#ff9800' : '#4CAF50'); ?>;">
                        <?php echo $customer['churn_risk_score'] ?? 0; ?>%
                    </div>
                    <span class="badge badge-<?php echo $customer['risk_level'] ?? 'low'; ?>">
                        <?php echo ucfirst($customer['risk_level'] ?? 'low'); ?>
                    </span>
                </div>

                <div class="stat-card">
                    <h3>Page Views</h3>
                    <div class="value"><?php echo $customer['page_views'] ?? 0; ?></div>
                </div>

                <div class="stat-card">
                    <h3>Sessions</h3>
                    <div class="value"><?php echo $customer['sessions'] ?? 0; ?></div>
                </div>

                <div class="stat-card">
                    <h3>Avg Duration</h3>
                    <div class="value"><?php echo $customer['avg_duration'] ?? 0; ?>s</div>
                </div>
            </div>

            <div class="card" style="margin-bottom: 20px; border-left: 5px solid <?php echo $riskDiagnosis['severity'] === 'high' ? '#f44336' : ($riskDiagnosis['severity'] === 'medium' ? '#ff9800' : '#4CAF50'); ?>;">
                <div class="card-header">
                    <h2>Risk Diagnosis</h2>
                    <span class="badge badge-<?php echo htmlspecialchars($riskDiagnosis['severity']); ?>"><?php echo htmlspecialchars($riskDiagnosis['type']); ?></span>
                </div>
                <div class="form-row">
                    <div style="flex: 2;">
                        <p style="font-size: 18px; margin-bottom: 10px;"><strong><?php echo htmlspecialchars($riskDiagnosis['summary']); ?></strong></p>
                        <p><strong>Evidence:</strong> <?php echo htmlspecialchars($riskDiagnosis['evidence']); ?></p>
                        <p><strong>Recommended action:</strong> <?php echo htmlspecialchars($riskDiagnosis['action']); ?></p>
                        <?php if (!empty($customer['email'])): ?>
                            <a href="<?php echo htmlspecialchars($retentionUrl); ?>" class="btn btn-primary" style="margin-top: 12px;">Send Personalized Retention Email</a>
                            <p style="margin-top: 8px;"><small>Email will be prepared for <?php echo htmlspecialchars($customerName); ?> at <?php echo htmlspecialchars($customer['email']); ?>.</small></p>
                        <?php else: ?>
                            <button class="btn" disabled style="margin-top: 12px; opacity: 0.65; cursor: not-allowed;">Email Not Captured Yet</button>
                            <p style="margin-top: 8px;"><small>This visitor must login, checkout, submit a form, or share an email before CRAS can send retention email.</small></p>
                        <?php endif; ?>
                    </div>
                    <div style="flex: 1;">
                        <table class="data-table">
                            <tr><th>Journey Stage</th><td><?php echo htmlspecialchars($journeyStage); ?></td></tr>
                            <tr><th>Product Views</th><td><?php echo (int)$signals['product_pages']; ?></td></tr>
                            <tr><th>Add To Cart</th><td><?php echo (int)$signals['add_to_cart']; ?></td></tr>
                            <tr><th>Checkout Events</th><td><?php echo (int)$signals['checkout']; ?></td></tr>
                            <tr><th>Purchases</th><td><?php echo (int)$signals['purchase']; ?></td></tr>
                            <tr><th>Short Exits</th><td><?php echo (int)$signals['short_exits']; ?></td></tr>
                            <tr><th>Article Reads</th><td><?php echo (int)$signals['article_reads']; ?></td></tr>
                            <tr><th>Newsletter / Comments</th><td><?php echo (int)$signals['newsletter_signups']; ?></td></tr>
                        </table>
                    </div>
                </div>
            </div>

            <div class="form-row">
                <div class="card">
                    <div class="card-header">
                        <h2>Visitor Info</h2>
                    </div>
                    <table class="data-table">
                        <tr>
                            <th>Session ID</th>
                            <td><code><?php echo htmlspecialchars($customer['session_id']); ?></code></td>
                        </tr>
                        <tr>
                            <th>Website</th>
                            <td><?php echo htmlspecialchars($customer['website_name']); ?></td>
                        </tr>
                        <tr>
                            <th>Name</th>
                            <td><?php echo htmlspecialchars($customerName); ?></td>
                        </tr>
                        <tr>
                            <th>Email</th>
                            <td><?php echo !empty($customer['email']) ? htmlspecialchars($customer['email']) : 'Not captured yet'; ?></td>
                        </tr>
                        <tr>
                            <th>IP Address</th>
                            <td>
                                <code><?php echo htmlspecialchars($ipInfo['ip']); ?></code>
                                <br><small><?php echo htmlspecialchars($ipInfo['type']); ?></small>
                            </td>
                        </tr>
                        <tr>
                            <th>Country / Network</th>
                            <td><?php echo htmlspecialchars($ipInfo['location']); ?></td>
                        </tr>
                        <tr>
                            <th>First Seen</th>
                            <td><?php echo date('M d, Y H:i', strtotime($customer['created_at'])); ?></td>
                        </tr>
                        <tr>
                            <th>Last Activity</th>
                            <td><?php echo date('M d, Y H:i', strtotime($customer['last_activity'])); ?></td>
                        </tr>
                    </table>
                </div>

                <div class="card">
                    <div class="card-header">
                        <h2>Engagement History</h2>
                    </div>
                    <canvas id="historyChart" height="200"></canvas>
                </div>
            </div>

            <div class="card">
                <div class="card-header">
                    <h2>Recent Events</h2>
                </div>
                <table class="data-table">
                    <thead>
                        <tr>
                            <th>Activity</th>
                            <th>Page</th>
                            <th>Meaning</th>
                            <th>Duration</th>
                            <th>Time</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php
                        if ($eventsResult && $eventsResult->num_rows > 0) {
                            while ($event = $eventsResult->fetch_assoc()) {
                                $eventData = json_decode($event['event_data'], true);
                                $duration = (int)($event['session_duration'] ?? 0);
                                if (!$duration && is_array($eventData) && isset($eventData['duration'])) {
                                    $duration = (int)$eventData['duration'];
                                }
                                $eventUi = eventPresentation($event['event_type'], $event['page_url'], $eventData);
                                echo '<tr>';
                                echo '<td><span class="badge ' . htmlspecialchars($eventUi['badge']) . '">' . htmlspecialchars($eventUi['label']) . '</span><br><small>' . htmlspecialchars($event['event_type']) . '</small></td>';
                                echo '<td><strong>' . htmlspecialchars(friendlyPageLabel($event['page_url'])) . '</strong><br><small>' . htmlspecialchars($event['page_url']) . '</small></td>';
                                echo '<td>' . htmlspecialchars($eventUi['detail']) . '</td>';
                                echo '<td>' . ($duration ? $duration . 's' : '-') . '</td>';
                                echo '<td>' . date('M d, H:i', strtotime($event['created_at'])) . '</td>';
                                echo '</tr>';
                            }
                        } else {
                            echo '<tr><td colspan="5">No events recorded</td></tr>';
                        }
                        ?>
                    </tbody>
                </table>
            </div>
        </main>
    </div>

    <script>
        const historyData = <?php echo json_encode(array_reverse($historyData)); ?>;

        new Chart(document.getElementById('historyChart'), {
            type: 'line',
            data: {
                labels: historyData.map(d => d.date),
                datasets: [{
                    label: 'Risk Score',
                    data: historyData.map(d => parseFloat(d.churn_risk_score) || 0),
                    borderColor: '#f44336',
                    backgroundColor: 'rgba(244, 67, 54, 0.1)',
                    fill: true,
                    tension: 0.4
                }]
            },
            options: {
                responsive: true,
                plugins: {
                    legend: { display: false }
                },
                scales: {
                    y: { beginAtZero: true, max: 100 }
                }
            }
        });
    </script>
</body>
</html>
