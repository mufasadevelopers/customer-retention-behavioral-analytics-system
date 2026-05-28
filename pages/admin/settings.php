<?php
require_once '../../config/database.php';
require_once '../../includes/functions.php';
requireLogin();

$adminId = getAdminId();
$db = new Database();
$conn = $db->getConnection();

$stmt = $conn->prepare("SELECT * FROM admins WHERE id = ?");
$stmt->bind_param("i", $adminId);
$stmt->execute();
$adminResult = $stmt->get_result();
$admin = $adminResult->fetch_assoc();

$message = '';
$messageType = '';
$showSecret = false;
$currentSecret = '';

if (isset($_POST['action'])) {
    $action = $_POST['action'];
    
    if ($action === 'update_profile') {
        $name = sanitize($_POST['name'] ?? '');
        $businessName = sanitize($_POST['business_name'] ?? '');
        
        $stmt = $conn->prepare("UPDATE admins SET name = ?, business_name = ? WHERE id = ?");
        $stmt->bind_param("ssi", $name, $businessName, $adminId);
        $stmt->execute();
        
        $_SESSION['admin_name'] = $name;
        $message = 'Profile updated successfully';
        $messageType = 'success';
    } elseif ($action === 'change_password') {
        $currentPassword = $_POST['current_password'] ?? '';
        $newPassword = $_POST['new_password'] ?? '';
        $confirmPassword = $_POST['confirm_password'] ?? '';
        
        if (!verifyPassword($currentPassword, $admin['password'])) {
            $message = 'Current password is incorrect';
            $messageType = 'error';
        } elseif ($newPassword !== $confirmPassword) {
            $message = 'New passwords do not match';
            $messageType = 'error';
        } elseif (strlen($newPassword) < 6) {
            $message = 'Password must be at least 6 characters';
            $messageType = 'error';
        } else {
            $hashedPassword = hashPassword($newPassword);
            $stmt = $conn->prepare("UPDATE admins SET password = ? WHERE id = ?");
            $stmt->bind_param("si", $hashedPassword, $adminId);
            $stmt->execute();
            $message = 'Password changed successfully';
            $messageType = 'success';
        }
    } elseif ($action === 'enable_2fa_setup') {
        $_SESSION['2fa_pending'] = true;
        $_SESSION['2fa_secret'] = generateBase32Secret();
        $currentSecret = $_SESSION['2fa_secret'];
        $showSecret = true;
    } elseif ($action === 'enable_2fa') {
        $secret = strtoupper(preg_replace('/[^A-Z2-7]/', '', $_POST['secret'] ?? ''));
        $code = $_POST['code'] ?? '';

        if (!verifyTotpCode($secret, $code)) {
            $message = 'Invalid 2FA code. Please check your authenticator app and try again.';
            $messageType = 'error';
            $_SESSION['2fa_pending'] = true;
            $_SESSION['2fa_secret'] = $secret;
            $currentSecret = $secret;
            $showSecret = true;
        } else {
            $stmt = $conn->prepare("UPDATE admins SET twofa_secret = ?, twofa_enabled = 1 WHERE id = ?");
            $stmt->bind_param("si", $secret, $adminId);
            $stmt->execute();
            
            $message = 'Two-factor authentication enabled!';
            $messageType = 'success';
            logAdminActivity($adminId, 'Enabled 2FA');
            
            unset($_SESSION['2fa_pending']);
            unset($_SESSION['2fa_secret']);
        }
    } elseif ($action === 'disable_2fa') {
        $stmt = $conn->prepare("UPDATE admins SET twofa_secret = NULL, twofa_enabled = 0 WHERE id = ?");
        $stmt->bind_param("i", $adminId);
        $stmt->execute();
        $message = 'Two-factor authentication disabled';
        $messageType = 'success';
        logAdminActivity($adminId, 'Disabled 2FA');
    }
    
    $stmt = $conn->prepare("SELECT * FROM admins WHERE id = ?");
    $stmt->bind_param("i", $adminId);
    $stmt->execute();
    $adminResult = $stmt->get_result();
    $admin = $adminResult->fetch_assoc();
}

if (($_SESSION['2fa_pending'] ?? false) && ($_SESSION['2fa_secret'] ?? '')) {
    $showSecret = true;
    $currentSecret = $_SESSION['2fa_secret'];
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Settings - Customer Retention System</title>
    <link rel="stylesheet" href="../../assets/css/style.css">
</head>
<body data-theme="<?php echo $_COOKIE['theme'] ?? 'light'; ?>">
    <div class="dashboard">
        <aside class="sidebar">
            <div class="sidebar-brand"><?php echo ($admin['role'] ?? 'business_owner') === 'owner' ? 'CRAS Owner' : 'CRAS'; ?></div>
            <ul class="sidebar-menu">
                <?php if (($admin['role'] ?? 'business_owner') === 'owner'): ?>
                <li><a href="owners.php">Business Owners</a></li>
                <li class="active"><a href="settings.php">Settings</a></li>
                <?php else: ?>
                <li><a href="dashboard.php">Dashboard</a></li>
                <li><a href="websites.php">Websites</a></li>
                <li><a href="customers.php">Visitors</a></li>
                <li><a href="analytics.php">Analytics</a></li>
                <li><a href="segments.php">Segments</a></li>
                <li><a href="recommendations.php">Recommendations</a></li>
                <li class="active"><a href="settings.php">Settings</a></li>
                <li><a href="tracking-code.php">Tracking Code</a></li>
                <?php endif; ?>
                <li><a href="logout.php">Logout</a></li>
            </ul>
        </aside>

        <main class="main-content">
            <div class="page-header">
                <h1>Settings</h1>
                <button class="btn" onclick="toggleTheme()" style="background: var(--primary-color); color: white;">
                    <?php echo (($_COOKIE['theme'] ?? 'light') === 'dark') ? '☀️ Light' : '🌙 Dark'; ?>
                </button>
            </div>
            
            <?php if ($message): ?>
                <div class="alert alert-<?php echo $messageType; ?>" style="margin-bottom: 20px;"><?php echo $message; ?></div>
            <?php endif; ?>
            
            <div class="form-row">
                <div class="card">
                    <div class="card-header">
                        <h2>Profile Settings</h2>
                    </div>
                    <form method="POST">
                        <input type="hidden" name="action" value="update_profile">
                        <div class="form-group">
                            <label>Full Name</label>
                            <input type="text" name="name" value="<?php echo htmlspecialchars($admin['name']); ?>" required>
                        </div>
                        <div class="form-group">
                            <label>Email Address</label>
                            <input type="email" value="<?php echo htmlspecialchars($admin['email']); ?>" disabled>
                        </div>
                        <div class="form-group">
                            <label>Business Name</label>
                            <input type="text" name="business_name" value="<?php echo htmlspecialchars($admin['business_name'] ?? ''); ?>">
                        </div>
                        <button type="submit" class="btn btn-primary">Update Profile</button>
                    </form>
                </div>
                
                <div class="card">
                    <div class="card-header">
                        <h2>Change Password</h2>
                    </div>
                    <form method="POST">
                        <input type="hidden" name="action" value="change_password">
                        <div class="form-group">
                            <label>Current Password</label>
                            <input type="password" name="current_password" required>
                        </div>
                        <div class="form-group">
                            <label>New Password</label>
                            <input type="password" name="new_password" required>
                        </div>
                        <div class="form-group">
                            <label>Confirm Password</label>
                            <input type="password" name="confirm_password" required>
                        </div>
                        <button type="submit" class="btn btn-primary">Change Password</button>
                    </form>
                </div>
            </div>
            
            <div class="form-row">
                <div class="card">
                    <div class="card-header">
                        <h2>🔐 Two-Factor Authentication</h2>
                    </div>
                    <?php if (($admin['twofa_enabled'] ?? 0) == 1): ?>
                        <div class="alert alert-success">
                            <strong>✅ 2FA is enabled!</strong>
                        </div>
                        <form method="POST">
                            <input type="hidden" name="action" value="disable_2fa">
                            <button type="submit" class="btn btn-danger">Disable 2FA</button>
                        </form>
                    <?php elseif ($showSecret && $currentSecret): ?>
                        <div class="form-group">
                            <label><strong>Your Secret Key:</strong></label>
                            <input type="text" value="<?php echo $currentSecret; ?>" readonly style="font-family: monospace; font-size: 18px; letter-spacing: 2px; padding: 10px;">
                        </div>
                        <p style="margin: 10px 0; color: #666;">
                            1. Copy the key above<br>
                            2. Open Google Authenticator app<br>
                            3. Add account > Enter this key<br>
                            4. Enter the 6-digit code below
                        </p>
                        <form method="POST">
                            <input type="hidden" name="action" value="enable_2fa">
                            <input type="hidden" name="secret" value="<?php echo $currentSecret; ?>">
                            <div class="form-group">
                                <label>Enter 6-digit code:</label>
                                <input type="text" name="code" placeholder="123456" maxlength="6" required style="font-size: 20px; padding: 10px; text-align: center;">
                            </div>
                            <button type="submit" class="btn btn-primary">Enable 2FA</button>
                        </form>
                    <?php else: ?>
                        <p style="margin-bottom: 15px;">Secure your account with 2FA using Google Authenticator.</p>
                        <form method="POST">
                            <input type="hidden" name="action" value="enable_2fa_setup">
                            <button type="submit" class="btn btn-primary">Setup 2FA</button>
                        </form>
                    <?php endif; ?>
                </div>
                
                <div class="card">
                    <div class="card-header">
                        <h2>📊 Account Info</h2>
                    </div>
                    <table class="data-table">
                        <tr><th>Account Type</th><td><?php echo ucfirst($admin['role']); ?></td></tr>
                        <tr><th>Status</th><td><span class="badge badge-active"><?php echo ucfirst($admin['status']); ?></span></td></tr>
                        <tr><th>Member Since</th><td><?php echo date('M d, Y', strtotime($admin['created_at'])); ?></td></tr>
                        <tr><th>2FA</th><td><?php echo ($admin['twofa_enabled'] ?? 0) ? '✅ Enabled' : '❌ Disabled'; ?></td></tr>
                    </table>
                </div>
            </div>
        </main>
    </div>

    <script>
    function toggleTheme() {
        const current = document.body.getAttribute('data-theme') || 'light';
        const next = current === 'dark' ? 'light' : 'dark';
        document.body.setAttribute('data-theme', next);
        document.cookie = 'theme=' + next + ';path=/';
        location.reload();
    }
    </script>
</body>
</html>
