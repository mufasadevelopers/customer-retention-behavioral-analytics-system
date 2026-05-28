<?php
require_once '../../config/database.php';
require_once '../../includes/functions.php';
requireBusinessOwner();

$adminId = getAdminId();
$db = new Database();
$conn = $db->getConnection();

$message = '';
$messageType = '';

function renderCampaignMessage($template, $customer) {
    $name = $customer['name'] ?: 'Customer';
    return str_replace(
        ['{{name}}', '{{email}}', '{{risk_level}}', '{{business_name}}'],
        [$name, $customer['email'], ucfirst($customer['risk_level'] ?? 'low'), $customer['business_name'] ?? 'our store'],
        $template
    );
}

function getReachableCustomer($conn, $customerId, $adminId) {
    $stmt = $conn->prepare("
        SELECT c.id, c.email, c.name, c.session_id, c.last_activity, w.website_name as business_name,
               COALESCE(latest.risk_level, 'low') as risk_level,
               COALESCE(latest.churn_risk_score, 0) as churn_risk_score
        FROM customers c
        JOIN websites w ON c.website_id = w.id
        LEFT JOIN (
            SELECT em1.customer_id, em1.risk_level, em1.churn_risk_score
            FROM engagement_metrics em1
            JOIN (
                SELECT customer_id, MAX(date) as latest_date
                FROM engagement_metrics
                GROUP BY customer_id
            ) em2 ON em1.customer_id = em2.customer_id AND em1.date = em2.latest_date
        ) latest ON c.id = latest.customer_id
        WHERE c.id = ? AND w.admin_id = ? AND c.email IS NOT NULL AND c.email <> ''
        LIMIT 1
    ");
    $stmt->bind_param("ii", $customerId, $adminId);
    $stmt->execute();
    return $stmt->get_result()->fetch_assoc();
}

function sendQueuedEmails($conn, $campaignId, $limit = 100) {
    $ownerStmt = $conn->prepare("SELECT id FROM email_campaigns WHERE id = ? AND admin_id = ?");
    $ownerStmt->bind_param("ii", $campaignId, $GLOBALS['adminId']);
    $ownerStmt->execute();
    if ($ownerStmt->get_result()->num_rows === 0) {
        throw new Exception('Campaign not found.');
    }

    $settingsStmt = $conn->prepare("SELECT * FROM smtp_settings WHERE admin_id = ?");
    $settingsStmt->bind_param("i", $GLOBALS['adminId']);
    $settingsStmt->execute();
    $smtpSettings = $settingsStmt->get_result()->fetch_assoc();
    if (!$smtpSettings) {
        throw new Exception('SMTP is not configured. Save email delivery settings first.');
    }

    $stmt = $conn->prepare("SELECT * FROM email_queue WHERE campaign_id = ? AND status = 'pending' ORDER BY id ASC LIMIT ?");
    $stmt->bind_param("ii", $campaignId, $limit);
    $stmt->execute();
    $result = $stmt->get_result();

    $sent = 0;
    $failed = 0;

    while ($email = $result->fetch_assoc()) {
        try {
            sendSmtpEmail($smtpSettings, $email['email'], $email['subject'], $email['message']);
            $update = $conn->prepare("UPDATE email_queue SET status = 'sent', sent_at = NOW() WHERE id = ?");
            $update->bind_param("i", $email['id']);
            $update->execute();
            $sent++;
        } catch (Exception $e) {
            $error = $e->getMessage();
            $update = $conn->prepare("UPDATE email_queue SET status = 'failed', error_message = ? WHERE id = ?");
            $update->bind_param("si", $error, $email['id']);
            $update->execute();
            $failed++;
        }
    }

    $stmt = $conn->prepare("
        UPDATE email_campaigns
        SET sent_count = sent_count + ?,
            failed_count = failed_count + ?,
            status = CASE
                WHEN (SELECT COUNT(*) FROM email_queue WHERE campaign_id = ? AND status = 'pending') = 0 THEN 'sent'
                ELSE status
            END,
            sent_at = CASE
                WHEN (SELECT COUNT(*) FROM email_queue WHERE campaign_id = ? AND status = 'pending') = 0 THEN NOW()
                ELSE sent_at
            END
        WHERE id = ? AND admin_id = ?
    ");
    $stmt->bind_param("iiiiii", $sent, $failed, $campaignId, $campaignId, $campaignId, $GLOBALS['adminId']);
    $stmt->execute();

    return [$sent, $failed];
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = sanitize($_POST['action'] ?? '');

    if ($action === 'save_smtp') {
        $host = sanitize($_POST['smtp_host'] ?? '');
        $port = (int)($_POST['smtp_port'] ?? 587);
        $encryption = sanitize($_POST['smtp_encryption'] ?? 'tls');
        $username = sanitize($_POST['smtp_username'] ?? '');
        $password = $_POST['smtp_password'] ?? '';
        $fromEmail = sanitize($_POST['from_email'] ?? '');
        $fromName = sanitize($_POST['from_name'] ?? 'Customer Retention System');
        $replyTo = sanitize($_POST['reply_to'] ?? '');

        if (!$host || !$port || !$username || !$fromEmail || !filter_var($fromEmail, FILTER_VALIDATE_EMAIL)) {
            $message = 'SMTP host, port, username, and valid from email are required.';
            $messageType = 'error';
        } else {
            $existing = $conn->prepare("SELECT smtp_password FROM smtp_settings WHERE admin_id = ?");
            $existing->bind_param("i", $adminId);
            $existing->execute();
            $existingSettings = $existing->get_result()->fetch_assoc();
            $storedPassword = $password !== '' ? base64_encode($password) : ($existingSettings['smtp_password'] ?? '');

            $stmt = $conn->prepare("
                INSERT INTO smtp_settings (admin_id, smtp_host, smtp_port, smtp_encryption, smtp_username, smtp_password, from_email, from_name, reply_to)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)
                ON DUPLICATE KEY UPDATE
                    smtp_host = VALUES(smtp_host),
                    smtp_port = VALUES(smtp_port),
                    smtp_encryption = VALUES(smtp_encryption),
                    smtp_username = VALUES(smtp_username),
                    smtp_password = VALUES(smtp_password),
                    from_email = VALUES(from_email),
                    from_name = VALUES(from_name),
                    reply_to = VALUES(reply_to)
            ");
            $stmt->bind_param("isissssss", $adminId, $host, $port, $encryption, $username, $storedPassword, $fromEmail, $fromName, $replyTo);
            $stmt->execute();
            $message = 'SMTP settings saved.';
            $messageType = 'success';
        }
    } elseif ($action === 'send_test_email') {
        $testEmail = sanitize($_POST['test_email'] ?? '');
        $settingsStmt = $conn->prepare("SELECT * FROM smtp_settings WHERE admin_id = ?");
        $settingsStmt->bind_param("i", $adminId);
        $settingsStmt->execute();
        $smtpSettings = $settingsStmt->get_result()->fetch_assoc();

        if (!$smtpSettings) {
            $message = 'Save SMTP settings before sending a test email.';
            $messageType = 'error';
        } elseif (!filter_var($testEmail, FILTER_VALIDATE_EMAIL)) {
            $message = 'Enter a valid test recipient email.';
            $messageType = 'error';
        } else {
            try {
                sendSmtpEmail($smtpSettings, $testEmail, 'CRAS SMTP Test', "SMTP is working for your Customer Retention System.\n\nYou can now send retention outreach messages.");
                $message = 'Test email sent successfully.';
                $messageType = 'success';
            } catch (Exception $e) {
                $message = 'Test email failed: ' . $e->getMessage();
                $messageType = 'error';
            }
        }
    } elseif ($action === 'create_campaign') {
        $name = sanitize($_POST['name'] ?? '');
        $subject = sanitize($_POST['subject'] ?? '');
        $body = trim($_POST['message'] ?? '');
        $segment = sanitize($_POST['segment'] ?? 'high');
        $singleCustomerId = (int)($_POST['customer_id'] ?? 0);

        $allowedSegments = ['all', 'low', 'medium', 'high'];
        if (!in_array($segment, $allowedSegments, true)) {
            $segment = 'high';
        }

        if (!$name || !$subject || !$body) {
            $message = 'Outreach name, subject, and message are required.';
            $messageType = 'error';
        } else {
            $singleCustomer = $singleCustomerId > 0 ? getReachableCustomer($conn, $singleCustomerId, $adminId) : null;
            if ($singleCustomerId > 0 && !$singleCustomer) {
                $message = 'This customer has no captured email address or does not belong to your account.';
                $messageType = 'error';
            } else {
            if ($singleCustomer) {
                $segment = $singleCustomer['risk_level'] ?: 'high';
            }

            $stmt = $conn->prepare("INSERT INTO email_campaigns (admin_id, name, subject, message, target_segment, status) VALUES (?, ?, ?, ?, ?, 'queued')");
            $stmt->bind_param("issss", $adminId, $name, $subject, $body, $segment);
            $stmt->execute();
            $campaignId = $stmt->insert_id;

            if ($singleCustomer) {
                $customers = [$singleCustomer];
            } else {
                $where = "w.admin_id = ? AND c.email IS NOT NULL AND c.email <> ''";
                if ($segment !== 'all') {
                    $where .= " AND latest.risk_level = ?";
                }

                $sql = "
                    SELECT c.id, c.email, c.name, w.website_name as business_name, latest.risk_level
                    FROM customers c
                    JOIN websites w ON c.website_id = w.id
                    JOIN (
                        SELECT em1.customer_id, em1.risk_level
                        FROM engagement_metrics em1
                        JOIN (
                            SELECT customer_id, MAX(date) as latest_date
                            FROM engagement_metrics
                            GROUP BY customer_id
                        ) em2 ON em1.customer_id = em2.customer_id AND em1.date = em2.latest_date
                    ) latest ON c.id = latest.customer_id
                    WHERE $where
                    GROUP BY c.id, c.email, c.name, w.website_name, latest.risk_level
                    ORDER BY c.last_activity DESC
                ";
                $stmt = $conn->prepare($sql);
                if ($segment === 'all') {
                    $stmt->bind_param("i", $adminId);
                } else {
                    $stmt->bind_param("is", $adminId, $segment);
                }
                $stmt->execute();
                $customers = $stmt->get_result();
            }

            $queued = 0;
            foreach ($customers as $customer) {
                $personalized = renderCampaignMessage($body, $customer);
                $queue = $conn->prepare("INSERT INTO email_queue (campaign_id, customer_id, email, subject, message) VALUES (?, ?, ?, ?, ?)");
                $queue->bind_param("iisss", $campaignId, $customer['id'], $customer['email'], $subject, $personalized);
                $queue->execute();
                $queued++;
            }

            $stmt = $conn->prepare("UPDATE email_campaigns SET queued_count = ? WHERE id = ? AND admin_id = ?");
            $stmt->bind_param("iii", $queued, $campaignId, $adminId);
            $stmt->execute();

            if ($queued > 0) {
                try {
                    [$sent, $failed] = sendQueuedEmails($conn, $campaignId, 100);
                    $message = $singleCustomer
                        ? "Personalized retention email prepared for {$singleCustomer['email']}. Sent $sent now, failed $failed."
                        : "Outreach queued for $queued contacts. Sent $sent now, failed $failed.";
                    $messageType = $failed > 0 ? 'error' : 'success';
                } catch (Exception $e) {
                    $message = ($singleCustomer ? "Personalized email queued, but sending failed: " : "Outreach queued for $queued contacts, but sending failed: ") . $e->getMessage();
                    $messageType = 'error';
                }
            } else {
                $message = 'No customers with email addresses matched this segment.';
                $messageType = 'error';
            }
            }
        }
    } elseif ($action === 'send_pending') {
        $campaignId = (int)($_POST['campaign_id'] ?? 0);
        try {
            [$sent, $failed] = sendQueuedEmails($conn, $campaignId, 100);
            $message = "Processed pending queue. Sent $sent, failed $failed.";
            $messageType = $failed > 0 ? 'error' : 'success';
        } catch (Exception $e) {
            $message = 'Sending failed: ' . $e->getMessage();
            $messageType = 'error';
        }
    }
}

$smtpStmt = $conn->prepare("SELECT * FROM smtp_settings WHERE admin_id = ?");
$smtpStmt->bind_param("i", $adminId);
$smtpStmt->execute();
$smtp = $smtpStmt->get_result()->fetch_assoc();

$stats = $conn->query("
    SELECT
        COUNT(DISTINCT c.id) as customers,
        SUM(CASE WHEN c.email IS NOT NULL AND c.email <> '' THEN 1 ELSE 0 END) as reachable,
        SUM(CASE WHEN latest.risk_level = 'high' AND c.email IS NOT NULL AND c.email <> '' THEN 1 ELSE 0 END) as high_risk_reachable
    FROM customers c
    JOIN websites w ON c.website_id = w.id
    LEFT JOIN (
        SELECT em1.customer_id, em1.risk_level
        FROM engagement_metrics em1
        JOIN (
            SELECT customer_id, MAX(date) as latest_date
            FROM engagement_metrics
            GROUP BY customer_id
        ) em2 ON em1.customer_id = em2.customer_id AND em1.date = em2.latest_date
    ) latest ON c.id = latest.customer_id
    WHERE w.admin_id = $adminId
")->fetch_assoc();

$campaigns = $conn->query("SELECT * FROM email_campaigns WHERE admin_id = $adminId ORDER BY created_at DESC LIMIT 20");

$prefillCustomerId = (int)($_GET['customer_id'] ?? 0);
$prefillCustomer = $prefillCustomerId > 0 ? getReachableCustomer($conn, $prefillCustomerId, $adminId) : null;
$prefillSubject = trim($_GET['subject'] ?? '');
$prefillBody = trim($_GET['message'] ?? '');
$defaultCampaignName = $prefillCustomer
    ? 'Personalized retention - ' . ($prefillCustomer['name'] ?: $prefillCustomer['email'])
    : '';
$defaultSubject = $prefillSubject ?: '';
$defaultBody = $prefillBody ?: "Hello {{name}},\n\nWe noticed your recent activity and wanted to share a special retention offer with you.\n\nThank you for staying connected with us.";
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Retention Outreach - Customer Retention System</title>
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
                <li><a href="recommendations.php">Recommendations</a></li>
                <li class="active"><a href="email-campaigns.php">Retention Outreach</a></li>
                <li><a href="settings.php">Settings</a></li>
                <li><a href="tracking-code.php">Tracking Code</a></li>
                <li><a href="logout.php">Logout</a></li>
            </ul>
        </aside>

        <main class="main-content">
            <div class="page-header">
                <h1>Retention Outreach</h1>
            </div>

            <?php if ($message): ?>
                <div class="alert alert-<?php echo $messageType; ?>"><?php echo htmlspecialchars($message); ?></div>
            <?php endif; ?>

            <div class="stats-grid">
                <div class="stat-card">
                    <h3>Tracked Visitors</h3>
                    <div class="value"><?php echo (int)($stats['customers'] ?? 0); ?></div>
                </div>
                <div class="stat-card">
                    <h3>Reachable Contacts</h3>
                    <div class="value"><?php echo (int)($stats['reachable'] ?? 0); ?></div>
                </div>
                <div class="stat-card">
                    <h3>High Risk Contacts</h3>
                    <div class="value" style="color:#f44336;"><?php echo (int)($stats['high_risk_reachable'] ?? 0); ?></div>
                </div>
            </div>

            <div class="card">
                <div class="card-header">
                    <h2>Email Delivery Settings</h2>
                </div>
                <form method="POST">
                    <input type="hidden" name="action" value="save_smtp">
                    <div class="form-row">
                        <div class="form-group">
                            <label>SMTP Host</label>
                            <input type="text" name="smtp_host" value="<?php echo htmlspecialchars($smtp['smtp_host'] ?? 'smtp.gmail.com'); ?>" required>
                        </div>
                        <div class="form-group">
                            <label>Port</label>
                            <input type="number" name="smtp_port" value="<?php echo htmlspecialchars($smtp['smtp_port'] ?? '587'); ?>" required>
                        </div>
                        <div class="form-group">
                            <label>Encryption</label>
                            <select name="smtp_encryption">
                                <?php $enc = $smtp['smtp_encryption'] ?? 'tls'; ?>
                                <option value="tls" <?php echo $enc === 'tls' ? 'selected' : ''; ?>>TLS</option>
                                <option value="ssl" <?php echo $enc === 'ssl' ? 'selected' : ''; ?>>SSL</option>
                                <option value="none" <?php echo $enc === 'none' ? 'selected' : ''; ?>>None</option>
                            </select>
                        </div>
                    </div>
                    <div class="form-row">
                        <div class="form-group">
                            <label>SMTP Username</label>
                            <input type="text" name="smtp_username" value="<?php echo htmlspecialchars($smtp['smtp_username'] ?? ''); ?>" required>
                        </div>
                        <div class="form-group">
                            <label>SMTP Password / App Password</label>
                            <input type="password" name="smtp_password" placeholder="<?php echo $smtp ? 'Leave blank to keep current password' : ''; ?>">
                        </div>
                    </div>
                    <div class="form-row">
                        <div class="form-group">
                            <label>From Email</label>
                            <input type="email" name="from_email" value="<?php echo htmlspecialchars($smtp['from_email'] ?? ''); ?>" required>
                        </div>
                        <div class="form-group">
                            <label>From Name</label>
                            <input type="text" name="from_name" value="<?php echo htmlspecialchars($smtp['from_name'] ?? 'Customer Retention System'); ?>">
                        </div>
                        <div class="form-group">
                            <label>Reply-To Email</label>
                            <input type="email" name="reply_to" value="<?php echo htmlspecialchars($smtp['reply_to'] ?? ''); ?>">
                        </div>
                    </div>
                    <button type="submit" class="btn btn-primary">Save SMTP Settings</button>
                </form>

                <form method="POST" style="margin-top: 20px;">
                    <input type="hidden" name="action" value="send_test_email">
                    <div class="form-row">
                        <div class="form-group">
                            <label>Send Test To</label>
                            <input type="email" name="test_email" placeholder="your-email@example.com" required>
                        </div>
                    </div>
                    <button type="submit" class="btn">Send Test Email</button>
                </form>
            </div>

            <div class="card">
                <div class="card-header">
                    <h2><?php echo $prefillCustomer ? 'Send Personalized Outreach' : 'Create Retention Outreach'; ?></h2>
                </div>
                <?php if ($prefillCustomer): ?>
                    <div class="alert alert-success">
                        Personalized mode: this message will be sent only to
                        <strong><?php echo htmlspecialchars($prefillCustomer['name'] ?: 'Customer'); ?></strong>
                        at <?php echo htmlspecialchars($prefillCustomer['email']); ?>.
                    </div>
                <?php elseif ($prefillCustomerId): ?>
                    <div class="alert alert-error">
                        This visitor cannot receive outreach yet because no valid email address was captured.
                    </div>
                <?php endif; ?>
                <form method="POST">
                    <input type="hidden" name="action" value="create_campaign">
                    <?php if ($prefillCustomer): ?>
                        <input type="hidden" name="customer_id" value="<?php echo (int)$prefillCustomer['id']; ?>">
                        <input type="hidden" name="segment" value="<?php echo htmlspecialchars($prefillCustomer['risk_level'] ?: 'high'); ?>">
                    <?php endif; ?>
                    <div class="form-row">
                        <div class="form-group">
                            <label>Outreach Name</label>
                            <input type="text" name="name" value="<?php echo htmlspecialchars($defaultCampaignName); ?>" required>
                        </div>
                        <div class="form-group">
                            <label>Audience</label>
                            <?php if ($prefillCustomer): ?>
                                <input type="text" value="Single contact - <?php echo ucfirst(htmlspecialchars($prefillCustomer['risk_level'] ?: 'high')); ?> risk" disabled>
                            <?php else: ?>
                                <select name="segment">
                                    <option value="high">High Risk</option>
                                    <option value="medium">Medium Risk</option>
                                    <option value="low">Low Risk</option>
                                    <option value="all">All Reachable Contacts</option>
                                </select>
                            <?php endif; ?>
                        </div>
                    </div>
                    <div class="form-group">
                        <label>Email Subject</label>
                        <input type="text" name="subject" value="<?php echo htmlspecialchars($defaultSubject); ?>" required>
                    </div>
                    <div class="form-group">
                        <label>Message</label>
                        <textarea name="message" rows="8" required><?php echo htmlspecialchars($defaultBody); ?></textarea>
                        <small>Available placeholders: {{name}}, {{email}}, {{risk_level}}, {{business_name}}</small>
                    </div>
                    <button type="submit" class="btn btn-primary">
                        <?php echo $prefillCustomer ? 'Send Personalized Message' : 'Start Outreach'; ?>
                    </button>
                </form>
            </div>

            <div class="card">
                <div class="card-header">
                    <h2>Recent Outreach</h2>
                </div>
                <table class="data-table">
                    <thead>
                        <tr>
                            <th>Name</th>
                            <th>Audience</th>
                            <th>Status</th>
                            <th>Queued</th>
                            <th>Sent</th>
                            <th>Failed</th>
                            <th>Created</th>
                            <th>Action</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if ($campaigns && $campaigns->num_rows > 0): ?>
                            <?php while ($campaign = $campaigns->fetch_assoc()): ?>
                                <tr>
                                    <td><?php echo htmlspecialchars($campaign['name']); ?></td>
                                    <td><?php echo ucfirst($campaign['target_segment']); ?></td>
                                    <td><span class="badge badge-active"><?php echo ucfirst($campaign['status']); ?></span></td>
                                    <td><?php echo (int)$campaign['queued_count']; ?></td>
                                    <td><?php echo (int)$campaign['sent_count']; ?></td>
                                    <td><?php echo (int)$campaign['failed_count']; ?></td>
                                    <td><?php echo date('M d, Y H:i', strtotime($campaign['created_at'])); ?></td>
                                    <td>
                                        <form method="POST">
                                            <input type="hidden" name="action" value="send_pending">
                                            <input type="hidden" name="campaign_id" value="<?php echo (int)$campaign['id']; ?>">
                                            <button type="submit" class="btn btn-sm">Send Next Batch</button>
                                        </form>
                                    </td>
                                </tr>
                            <?php endwhile; ?>
                        <?php else: ?>
                            <tr><td colspan="8" class="empty-state">No outreach created yet</td></tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </main>
    </div>
</body>
</html>
