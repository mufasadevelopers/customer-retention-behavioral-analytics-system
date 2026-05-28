<?php
if (session_status() === PHP_SESSION_NONE) {
    @session_start();
}

function isLoggedIn() {
    return isset($_SESSION['admin_id']) && !empty($_SESSION['admin_id']);
}

function getAppBasePath() {
    $script = str_replace('\\', '/', $_SERVER['SCRIPT_NAME'] ?? '');
    foreach (['/pages/', '/api/', '/tracking/'] as $marker) {
        $pos = strpos($script, $marker);
        if ($pos !== false) {
            return substr($script, 0, $pos);
        }
    }
    return rtrim(dirname($script), '/\\');
}

function appUrl($path = '') {
    return getAppBasePath() . '/' . ltrim($path, '/');
}

function requireLogin() {
    if (!isLoggedIn()) {
        header('Location: ' . appUrl('pages/auth/login.php'));
        exit;
    }
}

function getAdminRole() {
    return $_SESSION['admin_role'] ?? 'business_owner';
}

function isOwner() {
    return getAdminRole() === 'owner';
}

function isBusinessOwner() {
    return getAdminRole() === 'business_owner';
}

function requireOwner() {
    requireLogin();
    if (!isOwner()) {
        header('Location: ' . appUrl('pages/admin/dashboard.php'));
        exit;
    }
}

function requireBusinessOwner() {
    requireLogin();
    if (!isBusinessOwner()) {
        header('Location: ' . appUrl('pages/admin/owners.php'));
        exit;
    }
}

function getAdminId() {
    return $_SESSION['admin_id'] ?? null;
}

function getAdminName() {
    return $_SESSION['admin_name'] ?? null;
}

function loginAdmin($adminId, $adminName, $role = 'business_owner') {
    $_SESSION['admin_id'] = $adminId;
    $_SESSION['admin_name'] = $adminName;
    $_SESSION['admin_role'] = $role;
}

function logoutAdmin() {
    session_destroy();
    header('Location: ' . appUrl('pages/auth/login.php'));
    exit;
}

function generateToken($length = 32) {
    return bin2hex(random_bytes($length));
}

function hashPassword($password) {
    return password_hash($password, PASSWORD_BCRYPT);
}

function verifyPassword($password, $hash) {
    return password_verify($password, $hash);
}

function generateBase32Secret($length = 16) {
    $alphabet = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';
    $secret = '';
    for ($i = 0; $i < $length; $i++) {
        $secret .= $alphabet[random_int(0, strlen($alphabet) - 1)];
    }
    return $secret;
}

function base32Decode($secret) {
    $alphabet = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';
    $secret = strtoupper(preg_replace('/[^A-Z2-7]/', '', $secret));
    $buffer = 0;
    $bitsLeft = 0;
    $output = '';

    for ($i = 0; $i < strlen($secret); $i++) {
        $value = strpos($alphabet, $secret[$i]);
        if ($value === false) {
            continue;
        }
        $buffer = ($buffer << 5) | $value;
        $bitsLeft += 5;
        if ($bitsLeft >= 8) {
            $bitsLeft -= 8;
            $output .= chr(($buffer >> $bitsLeft) & 0xFF);
        }
    }

    return $output;
}

function generateTotpCode($secret, $offset = 0) {
    $key = base32Decode($secret);
    if ($key === '') {
        return '';
    }

    $time = (int)floor(time() / 30) + $offset;
    $counter = pack('N2', 0, $time);
    $hash = hash_hmac('sha1', $counter, $key, true);
    $offset = ord(substr($hash, -1)) & 0x0F;
    $value = unpack('N', substr($hash, $offset, 4))[1] & 0x7FFFFFFF;

    return str_pad((string)($value % 1000000), 6, '0', STR_PAD_LEFT);
}

function verifyTotpCode($secret, $code, $window = 1) {
    $code = preg_replace('/\D/', '', (string)$code);
    if (strlen($code) !== 6) {
        return false;
    }

    for ($offset = -$window; $offset <= $window; $offset++) {
        if (hash_equals(generateTotpCode($secret, $offset), $code)) {
            return true;
        }
    }

    return false;
}

function sanitize($data) {
    if (is_array($data)) {
        return array_map('sanitize', $data);
    }
    return htmlspecialchars(strip_tags(trim($data)), ENT_QUOTES, 'UTF-8');
}

function respond($success, $message, $data = null) {
    header('Content-Type: application/json');
    echo json_encode([
        'success' => $success,
        'message' => $message,
        'data' => $data
    ]);
    exit;
}

function getClientIP() {
    if (!empty($_SERVER['HTTP_CLIENT_IP'])) {
        return $_SERVER['HTTP_CLIENT_IP'];
    } elseif (!empty($_SERVER['HTTP_X_FORWARDED_FOR'])) {
        return $_SERVER['HTTP_X_FORWARDED_FOR'];
    } else {
        return $_SERVER['REMOTE_ADDR'] ?? 'Unknown';
    }
}

function logAdminActivity($adminId, $action, $details = null) {
    require_once __DIR__ . '/../config/database.php';
    $db = new Database();
    $conn = $db->getConnection();
    $ip = getClientIP();
    $stmt = $conn->prepare("INSERT INTO admin_logs (admin_id, action, details, ip_address) VALUES (?, ?, ?, ?)");
    $stmt->bind_param("isss", $adminId, $action, $details, $ip);
    $stmt->execute();
}

function getNotificationCount($adminId) {
    require_once __DIR__ . '/../config/database.php';
    $db = new Database();
    $conn = $db->getConnection();
    $stmt = $conn->prepare("
        SELECT COUNT(*) as count FROM engagement_metrics em
        JOIN websites w ON em.website_id = w.id
        WHERE w.admin_id = ? AND em.risk_level = 'high' AND em.date = CURDATE()
    ");
    $stmt->bind_param("i", $adminId);
    $stmt->execute();
    $result = $stmt->get_result();
    return $result->fetch_assoc()['count'] ?? 0;
}

function smtpRead($socket) {
    $response = '';
    while (($line = fgets($socket, 515)) !== false) {
        $response .= $line;
        if (strlen($line) >= 4 && $line[3] === ' ') {
            break;
        }
    }
    return $response;
}

function smtpCommand($socket, $command, $expectedCodes) {
    if ($command !== null) {
        fwrite($socket, $command . "\r\n");
    }
    $response = smtpRead($socket);
    $code = (int)substr($response, 0, 3);
    if (!in_array($code, (array)$expectedCodes, true)) {
        throw new Exception(trim($response));
    }
    return $response;
}

function encodeMailHeader($value) {
    return '=?UTF-8?B?' . base64_encode($value) . '?=';
}

function sendSmtpEmail($settings, $toEmail, $subject, $body) {
    if (!filter_var($toEmail, FILTER_VALIDATE_EMAIL)) {
        throw new Exception('Invalid recipient email.');
    }

    $host = $settings['smtp_host'];
    $port = (int)$settings['smtp_port'];
    $encryption = $settings['smtp_encryption'] ?? 'tls';
    $username = $settings['smtp_username'];
    $password = base64_decode($settings['smtp_password'], true);
    if ($password === false) {
        $password = $settings['smtp_password'];
    }
    $fromEmail = $settings['from_email'];
    $fromName = $settings['from_name'] ?: 'Customer Retention System';
    $replyTo = $settings['reply_to'] ?: $fromEmail;

    $target = ($encryption === 'ssl' ? 'ssl://' : '') . $host;
    $socket = stream_socket_client($target . ':' . $port, $errno, $errstr, 20, STREAM_CLIENT_CONNECT);
    if (!$socket) {
        throw new Exception("SMTP connection failed: $errstr");
    }
    stream_set_timeout($socket, 20);

    try {
        smtpCommand($socket, null, [220]);
        smtpCommand($socket, 'EHLO localhost', [250]);

        if ($encryption === 'tls') {
            smtpCommand($socket, 'STARTTLS', [220]);
            if (!stream_socket_enable_crypto($socket, true, STREAM_CRYPTO_METHOD_TLS_CLIENT)) {
                throw new Exception('Could not start TLS encryption.');
            }
            smtpCommand($socket, 'EHLO localhost', [250]);
        }

        smtpCommand($socket, 'AUTH LOGIN', [334]);
        smtpCommand($socket, base64_encode($username), [334]);
        smtpCommand($socket, base64_encode($password), [235]);
        smtpCommand($socket, 'MAIL FROM:<' . $fromEmail . '>', [250]);
        smtpCommand($socket, 'RCPT TO:<' . $toEmail . '>', [250, 251]);
        smtpCommand($socket, 'DATA', [354]);

        $headers = [
            'From: ' . encodeMailHeader($fromName) . ' <' . $fromEmail . '>',
            'Reply-To: ' . $replyTo,
            'To: <' . $toEmail . '>',
            'Subject: ' . encodeMailHeader($subject),
            'MIME-Version: 1.0',
            'Content-Type: text/plain; charset=UTF-8',
            'Content-Transfer-Encoding: 8bit'
        ];
        $message = implode("\r\n", $headers) . "\r\n\r\n" . str_replace(["\r\n.", "\n."], ["\r\n..", "\n.."], $body);
        fwrite($socket, $message . "\r\n.\r\n");
        smtpCommand($socket, null, [250]);
        smtpCommand($socket, 'QUIT', [221]);
    } finally {
        fclose($socket);
    }
}
?>
