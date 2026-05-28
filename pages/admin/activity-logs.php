<?php
require_once '../../config/database.php';
require_once '../../includes/functions.php';
requireOwner();

$adminId = getAdminId();
$db = new Database();
$conn = $db->getConnection();

$stmt = $conn->prepare("SELECT role FROM admins WHERE id = ?");
$stmt->bind_param("i", $adminId);
$stmt->execute();
$adminResult = $stmt->get_result();
$currentAdmin = $adminResult->fetch_assoc();

$logsQuery = "SELECT l.*, a.name as admin_name FROM admin_logs l JOIN admins a ON l.admin_id = a.id ORDER BY l.created_at DESC LIMIT 100";
$logsResult = $conn->query($logsQuery);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Activity Logs - Customer Retention System</title>
    <link rel="stylesheet" href="../../assets/css/style.css">
</head>
<body>
    <div class="dashboard">
        <aside class="sidebar">
            <div class="sidebar-brand">CRAS Owner</div>
            <ul class="sidebar-menu">
                <?php if ($currentAdmin['role'] === 'owner'): ?>
                <li><a href="dashboard.php">Dashboard</a></li>
                <li><a href="owners.php">Business Owners</a></li>
                <li><a href="all-websites.php">All Websites</a></li>
                <li class="active"><a href="activity-logs.php">Activity Logs</a></li>
                <li><a href="settings.php">Settings</a></li>
                <?php else: ?>
                <li><a href="dashboard.php">Dashboard</a></li>
                <li><a href="websites.php">Websites</a></li>
                <li><a href="customers.php">Customers</a></li>
                <li><a href="analytics.php">Analytics</a></li>
                <li><a href="settings.php">Settings</a></li>
                <li><a href="tracking-code.php">Tracking Code</a></li>
                <?php endif; ?>
                <li><a href="logout.php">Logout</a></li>
            </ul>
        </aside>

        <main class="main-content">
            <div class="page-header">
                <h1>Activity Logs</h1>
                <a href="../../api/export.php?type=logs" class="btn btn-primary" target="_blank">Export Logs</a>
            </div>

            <div class="card">
                <table class="data-table">
                    <thead>
                        <tr>
                            <th>ID</th>
                            <th>Admin</th>
                            <th>Action</th>
                            <th>Details</th>
                            <th>IP Address</th>
                            <th>Time</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php
                        if ($logsResult && $logsResult->num_rows > 0) {
                            while ($row = $logsResult->fetch_assoc()) {
                                echo '<tr>';
                                echo '<td>' . $row['id'] . '</td>';
                                echo '<td>' . htmlspecialchars($row['admin_name']) . '</td>';
                                echo '<td>' . htmlspecialchars($row['action']) . '</td>';
                                echo '<td>' . htmlspecialchars($row['details'] ?? '-') . '</td>';
                                echo '<td>' . htmlspecialchars($row['ip_address'] ?? '-') . '</td>';
                                echo '<td>' . date('M d, Y H:i:s', strtotime($row['created_at'])) . '</td>';
                                echo '</tr>';
                            }
                        } else {
                            echo '<tr><td colspan="6" class="empty-state">No activity logs found</td></tr>';
                        }
                        ?>
                    </tbody>
                </table>
            </div>
        </main>
    </div>
</body>
</html>
