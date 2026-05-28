<?php
require_once '../../config/database.php';
require_once '../../includes/functions.php';

if (isLoggedIn()) {
    header('Location: ../admin/dashboard.php');
    exit;
}

$error = '';
$require2fa = false;
$pendingEmail = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $email = sanitize($_POST['email'] ?? '');
    $password = $_POST['password'] ?? '';
    $twofaCode = $_POST['twofa_code'] ?? '';
    
    $db = new Database();
    $conn = $db->getConnection();
    
    if (isset($_POST['step']) && $_POST['step'] === '2fa') {
        $email = $_SESSION['pending_email'] ?? '';
        
        $stmt = $conn->prepare("SELECT * FROM admins WHERE email = ?");
        $stmt->bind_param("s", $email);
        $stmt->execute();
        $result = $stmt->get_result();
        $admin = $result->fetch_assoc();
        
        if ($admin && ($admin['twofa_enabled'] ?? 0) == 1) {
            if (verifyTotpCode($admin['twofa_secret'], $twofaCode)) {
                loginAdmin($admin['id'], $admin['name'], $admin['role']);
                unset($_SESSION['pending_email']);
                header('Location: ../admin/dashboard.php');
                exit;
            }
        }
        $error = 'Invalid 2FA code';
        $require2fa = true;
    } else {
        if (empty($email) || empty($password)) {
            $error = 'Email and password are required';
        } else {
            $stmt = $conn->prepare("SELECT id, name, password, role, status, twofa_enabled FROM admins WHERE email = ?");
            $stmt->bind_param("s", $email);
            $stmt->execute();
            $result = $stmt->get_result();
            
            if ($result->num_rows > 0) {
                $admin = $result->fetch_assoc();
                
                if ($admin['status'] === 'suspended') {
                    $error = 'Your account has been suspended.';
                } elseif ($admin['status'] === 'inactive') {
                    $error = 'Your account is inactive.';
                } elseif (verifyPassword($password, $admin['password'])) {
                    if (($admin['twofa_enabled'] ?? 0) == 1 && !empty($admin['twofa_secret'])) {
                        $_SESSION['pending_email'] = $email;
                        $require2fa = true;
                    } else {
                        loginAdmin($admin['id'], $admin['name'], $admin['role']);
                        header('Location: ../admin/dashboard.php');
                        exit;
                    }
                } else {
                    $error = 'Invalid password';
                }
            } else {
                $error = 'Email not found';
            }
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Login - Customer Retention System</title>
    <link rel="stylesheet" href="../../assets/css/style.css">
</head>
<body class="auth-page">
    <div class="auth-container">
        <div class="auth-box">
            <div class="auth-header">
                <h1>Customer Retention System</h1>
                <p><?php echo $require2fa ? 'Enter 2FA code from app' : 'Sign in to your account'; ?></p>
            </div>
            
            <?php if ($error): ?>
                <div class="alert alert-error"><?php echo $error; ?></div>
            <?php endif; ?>
            
            <form method="POST" action="" class="auth-form">
                <?php if ($require2fa): ?>
                    <input type="hidden" name="step" value="2fa">
                    <div class="form-group">
                        <label>2FA Code (6 digits)</label>
                        <input type="text" name="twofa_code" placeholder="123456" maxlength="6" required autofocus>
                    </div>
                <?php else: ?>
                    <div class="form-group">
                        <label>Email Address</label>
                        <input type="email" name="email" value="<?php echo htmlspecialchars($email ?? ''); ?>" required>
                    </div>
                    <div class="form-group">
                        <label>Password</label>
                        <input type="password" name="password" required>
                    </div>
                <?php endif; ?>
                
                <button type="submit" class="btn btn-primary btn-block"><?php echo $require2fa ? 'Verify Code' : 'Login'; ?></button>
            </form>
            
            <?php if ($require2fa): ?>
                <div class="auth-footer">
                    <a href="login.php">Start Over</a>
                </div>
            <?php else: ?>
                <div class="auth-footer">
                    <p>Contact system owner for account.</p>
                </div>
            <?php endif; ?>
        </div>
    </div>
</body>
</html>
