<?php
// FILE: /reports/export_excel_donor.php
session_start();
require_once("../config.php");
checkLogin();

if (!isset($_SESSION['role'])) {
    header("Location: ../auth/login.php");
    exit();
}

$search = trim($_GET['search'] ?? '');
$searchLike = "%{$search}%";

/**
 * Export: latest donation per member + total donations per member
 */
$sql = "
    SELECT
        m.id AS member_id,
        CONCAT_WS(' ', m.first_name, m.middle_name, m.last_name) AS fullname,
        m.email,
        m.phone,
        m.member_type,
        m.status,
        CONCAT_WS(', ', m.barangay, m.city, m.province) AS address,
        d.created_at AS latest_donation_date,
        td.total_donation_amount AS total_donation_amount
    FROM members m

    LEFT JOIN (
        SELECT member_id, MAX(id) AS latest_donation_id
        FROM donations
        GROUP BY member_id
    ) ld ON ld.member_id = m.id

    LEFT JOIN donations d ON d.id = ld.latest_donation_id

    LEFT JOIN (
        SELECT member_id, SUM(amount) AS total_donation_amount
        FROM donations
        GROUP BY member_id
    ) td ON td.member_id = m.id
";

$where = "";
$params = [];
$types  = "";

if ($search !== "") {
    $where = "
        WHERE
            CAST(m.id AS CHAR) LIKE ?
            OR m.first_name LIKE ?
            OR m.middle_name LIKE ?
            OR m.last_name LIKE ?
            OR m.email LIKE ?
            OR m.phone LIKE ?
            OR m.member_type LIKE ?
            OR m.status LIKE ?
            OR m.province LIKE ?
            OR m.city LIKE ?
            OR m.barangay LIKE ?
    ";
    $types  = str_repeat("s", 11);
    $params = array_fill(0, 11, $searchLike);
}

$sql .= $where . " ORDER BY fullname ASC";

$stmt = $conn->prepare($sql);
if (!$stmt) {
    http_response_code(500);
    die("Prepare failed: " . $conn->error);
}

if ($search !== "") {
    $stmt->bind_param($types, ...$params);
}

$stmt->execute();
$result = $stmt->get_result();

// ---- CSV Export Headers ----
$filename = "member_report_" . date("Y-m-d_H-i-s") . ".csv";

// Prevent any prior output
if (ob_get_length()) { ob_end_clean(); }

header('Content-Type: text/csv; charset=UTF-8');
header('Content-Disposition: attachment; filename="' . $filename . '"');
header('Pragma: no-cache');
header('Expires: 0');

// Add UTF-8 BOM so Excel reads UTF-8 correctly
echo "\xEF\xBB\xBF";

$out = fopen('php://output', 'w');

// Column headers
fputcsv($out, [
    'Member ID',
    'Full Name',
    'Email',
    'Phone',
    'Member Type',
    'Status',
    'Address',
    'Latest Donation Date',
    'Total Donation Amount'
]);

while ($row = $result->fetch_assoc()) {
    fputcsv($out, [
        $row['member_id'] ?? '',
        $row['fullname'] ?? '',
        $row['email'] ?? '',
        $row['phone'] ?? '',
        $row['member_type'] ?? '',
        $row['status'] ?? '',
        $row['address'] ?? '',
        $row['latest_donation_date'] ?? '',
        $row['total_donation_amount'] ?? ''
    ]);
}

fclose($out);
$stmt->close();
exit();
