<?php
require_once '../../config/database.php';
require_once '../../includes/functions.php';

if (isLoggedIn()) {
    header('Location: ../admin/dashboard.php');
    exit;
}

$db = new Database();
$conn = $db->getConnection();

$ownerExists = $conn->query("SELECT COUNT(*) as cnt FROM admins WHERE role = 'owner'")->fetch_assoc()['cnt'] > 0;

$error = '';
$success = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $name = sanitize($_POST['name'] ?? '');
    $email = sanitize($_POST['email'] ?? '');
    $password = $_POST['password'] ?? '';
    $confirmPassword = $_POST['confirm_password'] ?? '';
    $businessName = sanitize($_POST['business_name'] ?? '');
    
    if ($ownerExists) {
        $error = 'Registration is closed. Please contact system owner for account creation.';
    } elseif (empty($name) || empty($email) || empty($password)) {
        $error = 'All fields are required';
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $error = 'Invalid email format';
    } elseif ($password !== $confirmPassword) {
        $error = 'Passwords do not match';
    } elseif (strlen($password) < 6) {
        $error = 'Password must be at least 6 characters';
    } else {
        $stmt = $conn->prepare("SELECT id FROM admins WHERE email = ?");
        $stmt->bind_param("s", $email);
        $stmt->execute();
        $result = $stmt->get_result();
        
        if ($result->num_rows > 0) {
            $error = 'Email already registered';
        } else {
            $hashedPassword = hashPassword($password);
            $stmt = $conn->prepare("INSERT INTO admins (name, email, password, business_name, role, status) VALUES (?, ?, ?, ?, 'owner', 'active')");
            $stmt->bind_param("ssss", $name, $email, $hashedPassword, $businessName);
            
            if ($stmt->execute()) {
                $success = 'Owner account created! Please login.';
                $ownerExists = true;
            } else {
                $error = 'Registration failed. Please try again.';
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
    <title>Register - Customer Retention System</title>
    <link rel="stylesheet" href="../../assets/css/style.css">
</head>
<body class="auth-page">
    <div class="auth-container">
        <div class="auth-box">
            <?php if ($ownerExists): ?>
            <div class="auth-header">
                <h1>Registration Closed</h1>
                <p>Contact your system owner to create an account.</p>
            </div>
            <?php else: ?>
            <div class="auth-header">
                <h1>System Owner Setup</h1>
                <p>Create the primary owner account (one-time setup)</p>
            </div>
            
            <?php if ($error): ?>
                <div class="alert alert-error"><?php echo $error; ?></div>
            <?php endif; ?>
            
            <?php if ($success): ?>
                <div class="alert alert-success"><?php echo $success; ?></div>
            <?php endif; ?>
            
            <form method="POST" action="" class="auth-form">
                <div class="form-group">
                    <label for="name">Your Name</label>
                    <input type="text" id="name" name="name" required>
                </div>
                
                <div class="form-group">
                    <label for="email">Email Address</label>
                    <input type="email" id="email" name="email" required>
                </div>
                
                <div class="form-group">
                    <label for="business_name">Organization Name</label>
                    <input type="text" id="business_name" name="business_name">
                </div>
                
                <div class="form-group">
                    <label for="password">Password</label>
                    <input type="password" id="password" name="password" required>
                </div>
                
                <div class="form-group">
                    <label for="confirm_password">Confirm Password</label>
                    <input type="password" id="confirm_password" name="confirm_password" required>
                </div>
                
                <button type="submit" class="btn btn-primary btn-block">Create Owner Account</button>
            </form>
            <?php endif; ?>
            
            <?php if ($ownerExists): ?>
            <div class="auth-footer">
                <p>Already have an account? <a href="login.php">Login here</a></p>
            </div>
            <?php endif; ?>
        </div>
    </div>
</body>
</html>