<?php
require_once '../../config/database.php';
require_once '../../includes/functions.php';
requireOwner();

$adminId = getAdminId();
$db = new Database();
$conn = $db->getConnection();

$message = '';
$messageType = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = sanitize($_POST['action'] ?? '');
    
    if ($action === 'add_owner') {
        $name = sanitize($_POST['name'] ?? '');
        $email = sanitize($_POST['email'] ?? '');
        $password = $_POST['password'] ?? '';
        $businessName = sanitize($_POST['business_name'] ?? '');
        
        if (empty($name) || empty($email) || empty($password)) {
            $message = 'All fields are required';
            $messageType = 'error';
        } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $message = 'Invalid email format';
            $messageType = 'error';
        } else {
            $stmt = $conn->prepare("SELECT id FROM admins WHERE email = ?");
            $stmt->bind_param("s", $email);
            $stmt->execute();
            if ($stmt->get_result()->num_rows > 0) {
                $message = 'Email already exists';
                $messageType = 'error';
            } else {
                $hashedPassword = hashPassword($password);
                $stmt = $conn->prepare("INSERT INTO admins (name, email, password, business_name, role, status) VALUES (?, ?, ?, ?, 'business_owner', 'active')");
                $stmt->bind_param("ssss", $name, $email, $hashedPassword, $businessName);
                
                if ($stmt->execute()) {
                    $message = 'Business owner added successfully';
                    $messageType = 'success';
                    logAdminActivity($adminId, 'Added business owner', $email);
                }
            }
        }
    } elseif ($action === 'toggle_status') {
        $ownerId = (int)$_POST['owner_id'];
        $newStatus = sanitize($_POST['new_status']);
        
        $stmt = $conn->prepare("UPDATE admins SET status = ? WHERE id = ? AND role = 'business_owner'");
        $stmt->bind_param("si", $newStatus, $ownerId);
        $stmt->execute();
        $message = 'Status updated';
        $messageType = 'success';
    } elseif ($action === 'reset_password') {
        $ownerId = (int)($_POST['owner_id'] ?? 0);
        $newPassword = $_POST['new_password'] ?? '';
        $confirmPassword = $_POST['confirm_password'] ?? '';

        if ($newPassword !== $confirmPassword) {
            $message = 'Passwords do not match';
            $messageType = 'error';
        } elseif (strlen($newPassword) < 6) {
            $message = 'Password must be at least 6 characters';
            $messageType = 'error';
        } else {
            $hashedPassword = hashPassword($newPassword);
            $stmt = $conn->prepare("UPDATE admins SET password = ? WHERE id = ? AND role = 'business_owner'");
            $stmt->bind_param("si", $hashedPassword, $ownerId);
            $stmt->execute();

            if ($stmt->affected_rows > 0) {
                logAdminActivity($adminId, 'Reset business owner password', 'Owner ID: ' . $ownerId);
                $message = 'Business owner password updated';
                $messageType = 'success';
            } else {
                $message = 'Business owner not found';
                $messageType = 'error';
            }
        }
    } elseif ($action === 'delete_owner') {
        $ownerId = (int)$_POST['owner_id'];
        
        $websites = $conn->query("SELECT id FROM websites WHERE admin_id = $ownerId");
        while ($site = $websites->fetch_assoc()) {
            $conn->query("DELETE FROM behavior_events WHERE website_id = " . $site['id']);
            $conn->query("DELETE FROM engagement_metrics WHERE website_id = " . $site['id']);
            $conn->query("DELETE FROM customers WHERE website_id = " . $site['id']);
        }
        $conn->query("DELETE FROM websites WHERE admin_id = $ownerId");
        
        $stmt = $conn->prepare("DELETE FROM admins WHERE id = ? AND role = 'business_owner'");
        $stmt->bind_param("i", $ownerId);
        $stmt->execute();
        
        logAdminActivity($adminId, 'Deleted business owner', 'Owner ID: ' . $ownerId);
        $message = 'Business owner and all associated data deleted';
        $messageType = 'success';
    }
}

$ownersResult = $conn->query("SELECT * FROM admins WHERE role = 'business_owner' ORDER BY created_at DESC");
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Manage Business Owners - Customer Retention System</title>
    <link rel="stylesheet" href="../../assets/css/style.css">
</head>
<body>
    <div class="dashboard">
        <aside class="sidebar">
            <div class="sidebar-brand">CRAS Owner</div>
            <ul class="sidebar-menu">
                <li class="active"><a href="owners.php">Business Owners</a></li>
                <li><a href="settings.php">Settings</a></li>
                <li><a href="logout.php">Logout</a></li>
            </ul>
        </aside>

        <main class="main-content">
            <div class="page-header">
                <h1>Manage Business Owners</h1>
                <button class="btn btn-primary" onclick="document.getElementById('addOwnerModal').classList.add('show')">+ Add Business Owner</button>
            </div>

            <?php if ($message): ?>
                <div class="alert alert-<?php echo $messageType; ?>"><?php echo $message; ?></div>
            <?php endif; ?>

            <div class="stats-grid">
                <?php
                $totalOwners = $conn->query("SELECT COUNT(*) as cnt FROM admins WHERE role = 'business_owner'")->fetch_assoc()['cnt'] ?? 0;
                $activeOwners = $conn->query("SELECT COUNT(*) as cnt FROM admins WHERE role = 'business_owner' AND status = 'active'")->fetch_assoc()['cnt'] ?? 0;
                $totalWebsites = $conn->query("SELECT COUNT(*) as cnt FROM websites w JOIN admins a ON w.admin_id = a.id WHERE a.role = 'business_owner'")->fetch_assoc()['cnt'] ?? 0;
                $totalCustomers = $conn->query("SELECT COUNT(DISTINCT c.id) as cnt FROM customers c JOIN websites w ON c.website_id = w.id JOIN admins a ON w.admin_id = a.id WHERE a.role = 'business_owner'")->fetch_assoc()['cnt'] ?? 0;
                ?>
                <div class="stat-card">
                    <h3>Total Owners</h3>
                    <div class="value"><?php echo $totalOwners; ?></div>
                </div>
                <div class="stat-card">
                    <h3>Active Owners</h3>
                    <div class="value"><?php echo $activeOwners; ?></div>
                </div>
                <div class="stat-card">
                    <h3>Total Websites</h3>
                    <div class="value"><?php echo $totalWebsites; ?></div>
                </div>
                <div class="stat-card">
                    <h3>Tracked Visitors</h3>
                    <div class="value"><?php echo $totalCustomers; ?></div>
                </div>
            </div>

            <div class="card">
                <div class="card-header">
                    <h2>Business Owners List</h2>
                </div>
                <table class="data-table">
                    <thead>
                        <tr>
                            <th>ID</th>
                            <th>Name</th>
                            <th>Email</th>
                            <th>Business Name</th>
                            <th>Websites</th>
                            <th>Status</th>
                            <th>Joined</th>
                            <th>Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php
                        if ($ownersResult && $ownersResult->num_rows > 0) {
                            while ($row = $ownersResult->fetch_assoc()) {
                                $websiteCount = $conn->query("SELECT COUNT(*) as cnt FROM websites WHERE admin_id = " . $row['id'])->fetch_assoc()['cnt'] ?? 0;
                                $statusClass = match($row['status']) {
                                    'active' => 'badge-active',
                                    'inactive' => 'badge-inactive',
                                    'suspended' => 'badge-high',
                                    default => ''
                                };
                                echo '<tr>';
                                echo '<td>' . $row['id'] . '</td>';
                                echo '<td>' . htmlspecialchars($row['name']) . '</td>';
                                echo '<td>' . htmlspecialchars($row['email']) . '</td>';
                                echo '<td>' . htmlspecialchars($row['business_name'] ?? '-') . '</td>';
                                echo '<td>' . $websiteCount . '</td>';
                                echo '<td><span class="badge ' . $statusClass . '">' . ucfirst($row['status']) . '</span></td>';
                                echo '<td>' . date('M d, Y', strtotime($row['created_at'])) . '</td>';
                                echo '<td>';
                                echo '<button type="button" class="btn btn-sm" onclick="openResetPassword(' . $row['id'] . ', \'' . htmlspecialchars(addslashes($row['name']), ENT_QUOTES) . '\')">Reset Password</button> ';
                                echo '<form method="POST" style="display:inline;">';
                                echo '<input type="hidden" name="action" value="toggle_status">';
                                echo '<input type="hidden" name="owner_id" value="' . $row['id'] . '">';
                                echo '<input type="hidden" name="new_status" value="' . ($row['status'] === 'active' ? 'inactive' : 'active') . '">';
                                echo '<button type="submit" class="btn btn-sm">' . ($row['status'] === 'active' ? 'Disable' : 'Enable') . '</button>';
                                echo '</form> ';
                                echo '<form method="POST" style="display:inline;" onsubmit="return confirm(\'Delete this owner?\');">';
                                echo '<input type="hidden" name="action" value="delete_owner">';
                                echo '<input type="hidden" name="owner_id" value="' . $row['id'] . '">';
                                echo '<button type="submit" class="btn btn-danger btn-sm">Delete</button>';
                                echo '</form>';
                                echo '</td>';
                                echo '</tr>';
                            }
                        } else {
                            echo '<tr><td colspan="8" class="empty-state">No business owners added yet</td></tr>';
                        }
                        ?>
                    </tbody>
                </table>
            </div>
        </main>
    </div>

    <div id="addOwnerModal" class="modal">
        <div class="modal-content">
            <div class="modal-header">
                <h2>Add Business Owner</h2>
                <button class="modal-close" onclick="document.getElementById('addOwnerModal').classList.remove('show')">&times;</button>
            </div>
            <form method="POST">
                <input type="hidden" name="action" value="add_owner">
                <div class="form-group">
                    <label for="name">Full Name</label>
                    <input type="text" id="name" name="name" required>
                </div>
                <div class="form-group">
                    <label for="email">Email Address</label>
                    <input type="email" id="email" name="email" required>
                </div>
                <div class="form-group">
                    <label for="business_name">Business Name</label>
                    <input type="text" id="business_name" name="business_name">
                </div>
                <div class="form-group">
                    <label for="password">Password</label>
                    <input type="password" id="password" name="password" required>
                </div>
                <div class="form-actions">
                    <button type="submit" class="btn btn-primary">Add Owner</button>
                    <button type="button" class="btn" onclick="document.getElementById('addOwnerModal').classList.remove('show')">Cancel</button>
                </div>
            </form>
        </div>
    </div>

    <div id="resetPasswordModal" class="modal">
        <div class="modal-content">
            <div class="modal-header">
                <h2>Reset Password</h2>
                <button class="modal-close" onclick="document.getElementById('resetPasswordModal').classList.remove('show')">&times;</button>
            </div>
            <form method="POST">
                <input type="hidden" name="action" value="reset_password">
                <input type="hidden" id="reset_owner_id" name="owner_id">
                <p style="margin-bottom: 15px;">Update password for <strong id="reset_owner_name"></strong>.</p>
                <div class="form-group">
                    <label for="new_password">New Password</label>
                    <input type="password" id="new_password" name="new_password" required minlength="6">
                </div>
                <div class="form-group">
                    <label for="confirm_password">Confirm Password</label>
                    <input type="password" id="confirm_password" name="confirm_password" required minlength="6">
                </div>
                <div class="form-actions">
                    <button type="submit" class="btn btn-primary">Update Password</button>
                    <button type="button" class="btn" onclick="document.getElementById('resetPasswordModal').classList.remove('show')">Cancel</button>
                </div>
            </form>
        </div>
    </div>

    <script>
    function openResetPassword(ownerId, ownerName) {
        document.getElementById('reset_owner_id').value = ownerId;
        document.getElementById('reset_owner_name').textContent = ownerName;
        document.getElementById('new_password').value = '';
        document.getElementById('confirm_password').value = '';
        document.getElementById('resetPasswordModal').classList.add('show');
    }
    </script>
</body>
</html>
