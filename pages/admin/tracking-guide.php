<?php
require_once '../../config/database.php';
require_once '../../includes/functions.php';
requireBusinessOwner();

$adminId = getAdminId();
$db = new Database();
$conn = $db->getConnection();

$websitesResult = $conn->query("SELECT * FROM websites WHERE admin_id = $adminId AND status = 'active' ORDER BY created_at DESC");

$selectedWebsite = sanitize($_GET['website'] ?? '');
$websiteData = null;
$trackingCode = '';
$recentEvents = 0;
$lastActivity = null;

if ($selectedWebsite) {
    $stmt = $conn->prepare("SELECT * FROM websites WHERE id = ? AND admin_id = ?");
    $stmt->bind_param("ii", $selectedWebsite, $adminId);
    $stmt->execute();
    $result = $stmt->get_result();
    $websiteData = $result->fetch_assoc();
    
    if ($websiteData) {
        $trackingCode = $websiteData['tracking_code'];
        
        $stmt = $conn->prepare("
            SELECT COUNT(*) as cnt, MAX(created_at) as last 
            FROM behavior_events 
            WHERE website_id = ? AND DATE(created_at) >= DATE_SUB(CURDATE(), INTERVAL 7 DAY)
        ");
        $stmt->bind_param("i", $selectedWebsite);
        $stmt->execute();
        $eventStats = $stmt->get_result()->fetch_assoc();
        $recentEvents = $eventStats['cnt'];
        $lastActivity = $eventStats['last'];
    }
}

$jsCode = $websiteData ? $trackingCode : 'YOUR_TRACKING_CODE';
$apiUrl = $websiteData ? 'https://your-domain.com/tracking/collect.php' : 'http://YOUR_DOMAIN/tracking/collect.php';
$trackingOptions = [
    'track_pageviews' => (int)($websiteData['track_pageviews'] ?? 1),
    'track_clicks' => (int)($websiteData['track_clicks'] ?? 1),
    'track_forms' => (int)($websiteData['track_forms'] ?? 1),
    'track_ecommerce' => (int)($websiteData['track_ecommerce'] ?? 1),
    'capture_email_popup' => (int)($websiteData['capture_email_popup'] ?? 0)
];
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Tracking Setup Guide - Customer Retention System</title>
    <link rel="stylesheet" href="../../assets/css/style.css">
</head>
<body data-theme="<?php echo $_COOKIE['theme'] ?? 'light'; ?>">
    <div class="dashboard">
        <aside class="sidebar">
            <div class="sidebar-brand">CRAS</div>
            <ul class="sidebar-menu">
                <li><a href="dashboard.php">Dashboard</a></li>
                <li><a href="websites.php">Websites</a></li>
                <li><a href="customers.php">Visitors</a></li>
                <li><a href="analytics.php">Analytics</a></li>
                <li><a href="segments.php">Segments</a></li>
                <li><a href="recommendations.php">Recommendations</a></li>
                <li><a href="email-campaigns.php">Retention Outreach</a></li>
                <li><a href="settings.php">Settings</a></li>
                <li><a href="tracking-code.php">Tracking Code</a></li>
                <li class="active"><a href="tracking-guide.php">Setup Guide</a></li>
                <li><a href="logout.php">Logout</a></li>
            </ul>
        </aside>

        <main class="main-content">
            <div class="page-header">
                <h1>📚 Tracking Setup Guide</h1>
            </div>

            <div class="card" style="margin-bottom: 20px;">
                <div class="card-header">
                    <h2>Select Your Website</h2>
                </div>
                <form method="GET">
                    <select name="website" onchange="this.form.submit()">
                        <option value="">-- Select Website --</option>
                        <?php while ($row = $websitesResult->fetch_assoc()): ?>
                            <option value="<?php echo $row['id']; ?>" <?php echo $selectedWebsite == $row['id'] ? 'selected' : ''; ?>>
                                <?php echo htmlspecialchars($row['website_name']); ?>
                            </option>
                        <?php endwhile; ?>
                    </select>
                </form>
            </div>

            <?php if ($websiteData): ?>
            <div class="stats-grid" style="margin-bottom: 20px;">
                <div class="stat-card">
                    <h3>Tracking Status</h3>
                    <div class="value" style="color: <?php echo $recentEvents > 0 ? '#4CAF50' : '#ff9800'; ?>;">
                        <?php echo $recentEvents > 0 ? '✅ Active' : '⚠️ No Data'; ?>
                    </div>
                </div>
                <div class="stat-card">
                    <h3>Events (7 Days)</h3>
                    <div class="value"><?php echo $recentEvents; ?></div>
                </div>
                <div class="stat-card">
                    <h3>Last Activity</h3>
                    <div class="value" style="font-size: 16px;"><?php echo $lastActivity ? date('M d, H:i', strtotime($lastActivity)) : 'Never'; ?></div>
                </div>
            </div>
            <?php endif; ?>

            <div class="card">
                <div class="card-header">
                    <h2>Step 1: Copy Your Tracking Script</h2>
                </div>
                <p style="margin-bottom: 15px;">Copy the script below and add it to your website.</p>
                <pre style="background: #f5f5f5; padding: 15px; border-radius: 5px; overflow-x: auto; font-size: 12px; margin-bottom: 20px;">
&lt;script&gt;
(function() {
    var trackingCode = "<?php echo $trackingCode; ?>";
    // IMPORTANT: Change this to your CRAS system URL (where you installed this system)
    var apiUrl = "http://localhost/fyp/tracking/collect.php";
    var options = <?php echo json_encode($trackingOptions); ?>;
    
    function trackEvent(eventType, eventData) {
        if (eventType === 'pageview' && !options.track_pageviews) return;
        if (eventType === 'click' && !options.track_clicks) return;
        if (eventType === 'form_submit' && !options.track_forms) return;
        if (['add_to_cart', 'checkout_click', 'checkout_view', 'checkout_submit', 'purchase'].indexOf(eventType) !== -1 && !options.track_ecommerce) return;

        var data = {
            code: trackingCode,
            type: eventType,
            data: eventData || {},
            url: window.location.href,
            referrer: document.referrer,
            userAgent: navigator.userAgent,
            screenWidth: screen.width,
            timestamp: new Date().toISOString()
        };

        if (window.CRASCUSTOMER) {
            data.customerEmail = window.CRASCUSTOMER.email || '';
            data.customerName = window.CRASCUSTOMER.name || '';
            data.externalId = window.CRASCUSTOMER.id || '';
        }
        
        data.sessionId = localStorage.getItem('crs_visitor_id');
        
        if (navigator.sendBeacon) {
            navigator.sendBeacon(apiUrl, JSON.stringify(data));
        }
    }
    
    localStorage.setItem('crs_visitor_id', localStorage.getItem('crs_visitor_id') || '<?php echo bin2hex(random_bytes(16)); ?>');

    window.CRAS = window.CRAS || {};
    window.CRAS.identify = function(customer) {
        window.CRASCUSTOMER = customer || {};
        trackEvent('identify', window.CRASCUSTOMER);
    };
    
    document.addEventListener('click', function(e) {
        if (e.target.tagName === 'A' || e.target.tagName === 'BUTTON') {
            var text = (e.target.innerText || '').toLowerCase();
            var eventType = text.indexOf('add to cart') !== -1 ? 'add_to_cart' : (text.indexOf('checkout') !== -1 ? 'checkout_click' : 'click');
            trackEvent(eventType, {element: e.target.tagName, text: e.target.innerText});
        }
    });

    document.addEventListener('submit', function(e) {
        trackEvent(/checkout/i.test(e.target.action || location.href) ? 'checkout_submit' : 'form_submit', {form: e.target.id || e.target.className || 'form'});
    }, true);
    
    document.addEventListener('DOMContentLoaded', function() {
        trackEvent('pageview', {page: window.location.pathname});
    });
    
    window.addEventListener('beforeunload', function() {
        trackEvent('page_exit', {duration: Math.floor(performance.now() / 1000)});
    });
})();
&lt;/script&gt;</pre>
                <button onclick="copyScript()" class="btn btn-primary">📋 Copy Script</button>
            </div>

            <div class="card">
                <div class="card-header">
                    <h2>Step 2: Add to Your Website</h2>
                </div>

                <div style="margin-bottom: 20px;">
                    <h3 style="font-size: 18px;">Blog / Content Website</h3>
                    <ol style="margin-left: 20px;">
                        <li>Add the CRAS tracking script to all blog pages, normally before <code>&lt;/head&gt;</code>.</li>
                        <li>Keep Pageviews, Clicks, and Forms enabled for the website.</li>
                        <li>CRAS will track article views, reading time, scroll depth, site searches, comments, newsletter signups, and short exits.</li>
                        <li>For newsletter or contact forms, make sure the email field uses <code>type="email"</code> or has <code>email</code> in the input name.</li>
                    </ol>
                    <p style="margin: 10px 0;">If your blog has logged-in members or subscribers, identify them after login:</p>
                    <pre style="background: #f5f5f5; padding: 15px; border-radius: 5px; overflow-x: auto; font-size: 12px;">
&lt;script&gt;
window.CRAS.identify({
    id: "BLOG_USER_ID",
    email: "reader@example.com",
    name: "Reader Name"
});
&lt;/script&gt;</pre>
                </div>

                <div style="margin-bottom: 20px;">
                    <h3 style="font-size: 18px;">🟢 WordPress</h3>
                    <ol style="margin-left: 20px;">
                        <li>Login to WordPress Admin</li>
                        <li>Go to <strong>Appearance → Theme File Editor</strong></li>
                        <li>Open <strong>header.php</strong> file</li>
                        <li>Paste the script before <code>&lt;/head&gt;</code> tag</li>
                        <li>Click "Update File"</li>
                    </ol>
                    <p style="color: #666; font-size: 12px; margin-top: 10px;">Or use a plugin like "WPCode" or "Insert Headers and Footers"</p>
                </div>

                <div style="margin-bottom: 20px;">
                    <h3 style="font-size: 18px;">🟢 WooCommerce</h3>
                    <ol style="margin-left: 20px;">
                        <li>Go to <strong>WooCommerce → Settings → Advanced</strong></li>
                        <li>Or use your theme's custom code feature</li>
                        <li>Paste in the head section</li>
                        <li>Save changes</li>
                    </ol>
                    <p style="margin: 10px 0;">To connect tracked sessions with real WooCommerce customers, add this PHP snippet before the CRAS tracking script. It passes the logged-in customer's ID, email, and name to the tracker.</p>
                    <pre style="background: #f5f5f5; padding: 15px; border-radius: 5px; overflow-x: auto; font-size: 12px;">
&lt;?php if (is_user_logged_in()) :
    $user = wp_get_current_user();
?&gt;
&lt;script&gt;
window.CRASCUSTOMER = {
    id: "&lt;?php echo esc_js($user-&gt;ID); ?&gt;",
    email: "&lt;?php echo esc_js($user-&gt;user_email); ?&gt;",
    name: "&lt;?php echo esc_js($user-&gt;display_name); ?&gt;"
};
&lt;/script&gt;
&lt;?php endif; ?&gt;</pre>
                </div>

                <div style="margin-bottom: 20px;">
                    <h3 style="font-size: 18px;">🟢 Shopify</h3>
                    <ol style="margin-left: 20px;">
                        <li>Go to <strong>Online Store → Themes → Actions → Edit code</strong></li>
                        <li>Open <strong>theme.liquid</strong> file</li>
                        <li>Paste before <code>&lt;/head&gt;</code></li>
                        <li>Click Save</li>
                    </ol>
                </div>

                <div style="margin-bottom: 20px;">
                    <h3 style="font-size: 18px;">🟢 Custom HTML Website</h3>
                    <ol style="margin-left: 20px;">
                        <li>Open your HTML file</li>
                        <li>Find the <code>&lt;head&gt;</code> section</li>
                        <li>Paste the script before <code>&lt;/head&gt;</code></li>
                        <li>Save and upload</li>
                    </ol>
                    <p style="margin: 10px 0;">For any blog, LMS, CRM, custom business website, newsletter form, or login system, identify the visitor when your site knows the email address:</p>
                    <pre style="background: #f5f5f5; padding: 15px; border-radius: 5px; overflow-x: auto; font-size: 12px;">
&lt;script&gt;
window.CRAS.identify({
    id: "CUSTOMER_OR_USER_ID",
    email: "customer@example.com",
    name: "Customer Name"
});
&lt;/script&gt;</pre>
                </div>

                <div style="margin-bottom: 20px;">
                    <h3 style="font-size: 18px;">🟢 Wix / Squarespace / Webflow</h3>
                    <ol style="margin-left: 20px;">
                        <li>Go to Settings → Marketing / Custom Code</li>
                        <li>Add new custom code</li>
                        <li>Paste the script</li>
                        <li>Set to add to all pages</li>
                    </ol>
                </div>
            </div>

            <div class="card">
                <div class="card-header">
                    <h2>Step 3: Verify Installation</h2>
                </div>
                <p style="margin-bottom: 15px;">After adding the script, visit your website and check if data appears here.</p>
                
                <table class="data-table">
                    <thead>
                        <tr>
                            <th>Check</th>
                            <th>Status</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr>
                            <td>Script added to website</td>
                            <td id="check-script">Refresh to verify</td>
                        </tr>
                        <tr>
                            <td>Events being sent</td>
                            <td id="check-events"><?php echo $recentEvents > 0 ? '✅ Yes (' . $recentEvents . ' events)' : '⚠️ No data yet'; ?></td>
                        </tr>
                        <tr>
                            <td>Website status</td>
                            <td><?php echo ($websiteData['status'] ?? '') === 'active' ? '✅ Active' : '⚠️ Inactive'; ?></td>
                        </tr>
                        <tr>
                            <td>Tracking Code</td>
                            <td><code style="font-size: 12px;"><?php echo htmlspecialchars(substr($trackingCode, 0, 20)) . '...'; ?></code></td>
                        </tr>
                    </tbody>
                </table>

                <div style="margin-top: 20px;">
                    <button onclick="location.reload()" class="btn">🔄 Refresh Status</button>
                    <a href="customers.php?website=<?php echo $selectedWebsite; ?>" class="btn btn-primary">View Customers</a>
                </div>
            </div>

            <div class="card">
                <div class="card-header">
                    <h2>Test Tracking Now</h2>
                </div>
                <p style="margin-bottom: 15px;">Click the button below to simulate a visitor on your website. This will help verify tracking is working.</p>
                <form method="POST" action="../../tracking/test.php" target="_blank">
                    <input type="hidden" name="code" value="<?php echo $trackingCode; ?>">
                    <input type="hidden" name="type" value="pageview">
                    <input type="hidden" name="url" value="https://test-<?php echo time(); ?>.com">
                    <button type="submit" class="btn btn-success">🧪 Send Test Event</button>
                </form>
            </div>

            <div class="card">
                <div class="card-header">
                    <h2>Troubleshooting</h2>
                </div>
                <div style="margin-bottom: 15px;">
                    <strong>Script not working?</strong>
                    <ul style="margin-left: 20px; margin-top: 10px;">
                        <li>Make sure script is before <code>&lt;/head&gt;</code></li>
                        <li>Check browser console (F12) for errors</li>
                        <li>Clear cache and reload</li>
                        <li>Make sure your server allows POST requests</li>
                    </ul>
                </div>
                <div>
                    <strong>No data appearing?</strong>
                    <ul style="margin-left: 20px; margin-top: 10px;">
                        <li>Wait 5-10 minutes for data to update</li>
                        <li>Visit your website and click around</li>
                        <li>Check if tracking endpoint is accessible</li>
                        <li>Contact support if issue persists</li>
                    </ul>
                </div>
            </div>
        </main>
    </div>

    <script>
    function copyScript() {
        const script = document.querySelector('pre').innerText;
        navigator.clipboard.writeText(script);
        alert('Script copied! Paste it in your website.');
    }
    </script>
</body>
</html>
