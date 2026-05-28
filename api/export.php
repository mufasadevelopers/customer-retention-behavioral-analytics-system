<?php
require_once '../config/database.php';
require_once '../includes/functions.php';

if (!isLoggedIn()) {
    header('Location: ../pages/auth/login.php');
    exit;
}

if (!isBusinessOwner()) {
    http_response_code(403);
    exit('Forbidden');
}

$adminId = getAdminId();
$db = new Database();
$conn = $db->getConnection();

$type = sanitize($_GET['type'] ?? 'customers');
$format = strtolower(sanitize($_GET['format'] ?? 'csv'));

function cleanData($data) {
    return preg_replace('/[\x00-\x1F\x7F]/', '', $data);
}

function pdfEscape($text) {
    return str_replace(['\\', '(', ')'], ['\\\\', '\\(', '\\)'], cleanData((string)$text));
}

function outputSimplePdf($filename, $title, $headers, $rows) {
    $lines = [$title, 'Generated: ' . date('Y-m-d H:i')];
    $lines[] = implode(' | ', $headers);
    foreach ($rows as $row) {
        $lines[] = implode(' | ', array_map('cleanData', $row));
    }

    $content = "BT\n/F1 10 Tf\n50 790 Td\n14 TL\n";
    foreach ($lines as $line) {
        $content .= '(' . pdfEscape(substr($line, 0, 120)) . ") Tj\nT*\n";
    }
    $content .= "ET";

    $objects = [];
    $objects[] = "<< /Type /Catalog /Pages 2 0 R >>";
    $objects[] = "<< /Type /Pages /Kids [3 0 R] /Count 1 >>";
    $objects[] = "<< /Type /Page /Parent 2 0 R /MediaBox [0 0 612 842] /Resources << /Font << /F1 4 0 R >> >> /Contents 5 0 R >>";
    $objects[] = "<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica >>";
    $objects[] = "<< /Length " . strlen($content) . " >>\nstream\n$content\nendstream";

    $pdf = "%PDF-1.4\n";
    $offsets = [0];
    foreach ($objects as $index => $object) {
        $offsets[] = strlen($pdf);
        $pdf .= ($index + 1) . " 0 obj\n$object\nendobj\n";
    }
    $xref = strlen($pdf);
    $pdf .= "xref\n0 " . (count($objects) + 1) . "\n0000000000 65535 f \n";
    for ($i = 1; $i <= count($objects); $i++) {
        $pdf .= str_pad((string)$offsets[$i], 10, '0', STR_PAD_LEFT) . " 00000 n \n";
    }
    $pdf .= "trailer\n<< /Size " . (count($objects) + 1) . " /Root 1 0 R >>\nstartxref\n$xref\n%%EOF";

    header('Content-Type: application/pdf');
    header('Content-Disposition: attachment; filename=' . $filename . '_' . date('Y-m-d') . '.pdf');
    echo $pdf;
    exit;
}

switch ($type) {
    case 'customers':
        $headers = ['ID', 'Name', 'Email', 'Session ID', 'Website', 'Page Views', 'Sessions', 'Risk Score', 'Risk Level', 'Last Activity'];
        
        $query = "
            SELECT c.id, c.name, c.email, c.session_id, w.website_name, em.page_views, em.sessions, 
                   em.churn_risk_score, em.risk_level, em.last_activity
            FROM customers c
            JOIN websites w ON c.website_id = w.id
            LEFT JOIN (
                SELECT customer_id, MAX(date) as latest_date
                FROM engagement_metrics
                GROUP BY customer_id
            ) latest ON c.id = latest.customer_id
            LEFT JOIN engagement_metrics em ON em.customer_id = latest.customer_id AND em.date = latest.latest_date
            WHERE w.admin_id = $adminId
            ORDER BY em.risk_level DESC, c.last_activity DESC
        ";
        
        $result = $conn->query($query);
        $rows = [];
        while ($row = $result->fetch_assoc()) {
            $rows[] = [
                $row['id'],
                cleanData($row['name'] ?: 'Anonymous'),
                cleanData($row['email'] ?: ''),
                cleanData($row['session_id']),
                cleanData($row['website_name']),
                $row['page_views'] ?? 0,
                $row['sessions'] ?? 0,
                $row['churn_risk_score'] ?? 0,
                $row['risk_level'] ?? 'low',
                $row['last_activity'] ?? ''
            ];
        }

        if ($format === 'pdf') {
            outputSimplePdf('customers', 'Customer Retention Customers Report', $headers, $rows);
        }
        
        header('Content-Type: text/csv');
        header('Content-Disposition: attachment; filename=customers_' . date('Y-m-d') . '.csv');
        
        $output = fopen('php://output', 'w');
        fputcsv($output, $headers);
        
        foreach ($rows as $row) {
            fputcsv($output, $row);
        }
        
        fclose($output);
        break;
        
    case 'analytics':
        $dateRange = (int)($_GET['range'] ?? 7);
        if (!in_array($dateRange, [7, 14, 30, 90], true)) {
            $dateRange = 7;
        }
        $startDate = date('Y-m-d', strtotime("-{$dateRange} days"));
        
        $headers = ['Date', 'Total Customers', 'Page Views', 'Avg Risk Score', 'High Risk', 'Medium Risk', 'Low Risk'];
        
        $query = "
            SELECT DATE(em.date) as date,
                   COUNT(em.customer_id) as customers,
                   SUM(em.page_views) as page_views,
                   AVG(em.churn_risk_score) as avg_risk,
                   SUM(CASE WHEN em.risk_level = 'high' THEN 1 ELSE 0 END) as high_risk,
                   SUM(CASE WHEN em.risk_level = 'medium' THEN 1 ELSE 0 END) as medium_risk,
                   SUM(CASE WHEN em.risk_level = 'low' THEN 1 ELSE 0 END) as low_risk
            FROM engagement_metrics em
            JOIN websites w ON em.website_id = w.id
            WHERE w.admin_id = $adminId AND em.date BETWEEN '$startDate' AND CURDATE()
            GROUP BY DATE(em.date)
            ORDER BY date ASC
        ";
        
        $result = $conn->query($query);
        $rows = [];
        while ($row = $result->fetch_assoc()) {
            $rows[] = [
                $row['date'],
                $row['customers'],
                $row['page_views'],
                round($row['avg_risk'], 2),
                $row['high_risk'],
                $row['medium_risk'],
                $row['low_risk']
            ];
        }

        if ($format === 'pdf') {
            outputSimplePdf('analytics', 'Customer Retention Analytics Report', $headers, $rows);
        }
        
        header('Content-Type: text/csv');
        header('Content-Disposition: attachment; filename=analytics_' . date('Y-m-d') . '.csv');
        
        $output = fopen('php://output', 'w');
        fputcsv($output, $headers);
        
        foreach ($rows as $row) {
            fputcsv($output, $row);
        }
        
        fclose($output);
        break;
        
    case 'websites':
        $headers = ['ID', 'Website Name', 'Website URL', 'Tracking Code', 'Status', 'Created'];
        
        $query = "SELECT * FROM websites WHERE admin_id = $adminId ORDER BY created_at DESC";
        $result = $conn->query($query);
        $rows = [];
        while ($row = $result->fetch_assoc()) {
            $rows[] = [
                $row['id'],
                cleanData($row['website_name']),
                cleanData($row['website_url']),
                $row['tracking_code'],
                $row['status'],
                $row['created_at']
            ];
        }

        if ($format === 'pdf') {
            outputSimplePdf('websites', 'Customer Retention Websites Report', $headers, $rows);
        }
        
        header('Content-Type: text/csv');
        header('Content-Disposition: attachment; filename=websites_' . date('Y-m-d') . '.csv');
        
        $output = fopen('php://output', 'w');
        fputcsv($output, $headers);
        
        foreach ($rows as $row) {
            fputcsv($output, $row);
        }
        
        fclose($output);
        break;
        
    default:
        header('Location: ../pages/admin/customers.php');
}

exit;
?>
