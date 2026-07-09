<?php
session_start();
require_once("../config.php");
checkLogin();

if (!isset($_SESSION['role'])) {
    header("Location: ../auth/login.php");
    exit();
}

$search = trim($_GET['search'] ?? '');
$searchLike = "%{$search}%";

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

    WHERE m.member_type = 'Individual'
";

$params = [];
$types = "";

if ($search !== "") {
    $sql .= "
        AND (
            CAST(m.id AS CHAR) LIKE ?
            OR m.first_name LIKE ?
            OR m.middle_name LIKE ?
            OR m.last_name LIKE ?
            OR m.email LIKE ?
            OR m.phone LIKE ?
            OR m.status LIKE ?
            OR m.province LIKE ?
            OR m.city LIKE ?
            OR m.barangay LIKE ?
        )
    ";

    $types = str_repeat("s", 10);
    $params = array_fill(0, 10, $searchLike);
}

$sql .= " ORDER BY fullname ASC";

$stmt = $conn->prepare($sql);
if (!$stmt) {
    http_response_code(500);
    die("Prepare failed: " . $conn->error);
}

if (!empty($params)) {
    $stmt->bind_param($types, ...$params);
}

$stmt->execute();
$result = $stmt->get_result();

$filename = "individual_report_" . date("Y-m-d_H-i-s") . ".csv";

if (ob_get_length()) {
    ob_end_clean();
}

header('Content-Type: text/csv; charset=UTF-8');
header('Content-Disposition: attachment; filename="' . $filename . '"');
header('Pragma: no-cache');
header('Expires: 0');

echo "\xEF\xBB\xBF";

$out = fopen('php://output', 'w');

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