<?php
ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);

session_start();
include("../config.php");
@include_once("../includes/AutoLogger.php");

// ----------------------
// Auth check
// ----------------------
if (!isset($_SESSION['user_id'])) {
    header("Location: ../auth/login.php");
    exit();
}

// ----------------------
// Filename logic (date only, no time)
// ----------------------
$exportDate = date('Ymd'); 
$filename   = "donations_report_{$exportDate}.csv";

// Clear output buffers
if (ob_get_level()) {
    ob_end_clean();
}

// ----------------------
// CSV headers
// ----------------------
header('Content-Type: text/csv; charset=utf-8');
header("Content-Disposition: attachment; filename=\"{$filename}\"; filename*=UTF-8''" . rawurlencode($filename));
header('Pragma: no-cache');
header('Expires: 0');

// ----------------------
// Open stream
// ----------------------
$output = fopen('php://output', 'w');

// UTF-8 BOM for Excel
echo "\xEF\xBB\xBF";

// ----------------------
// Calculate total donations
// ----------------------
$totalQuery = "SELECT SUM(amount) AS total_amount FROM donations";
$totalResult = $conn->query($totalQuery);
$totalAmount = ($totalResult && $totalResult->num_rows > 0) 
    ? (float)$totalResult->fetch_assoc()['total_amount'] 
    : 0;

// Row 1: Total Donations
fputcsv($output, ['Total Donations', number_format($totalAmount, 2)]);

// Row 2: Blank
fputcsv($output, []);

// Row 3: Column headers
fputcsv($output, ['Donor ID', 'Full Name', 'Email', 'Phone', 'Amount', 'Date Donated', 'Champion ID']);

// ----------------------
// Fetch donations
// ----------------------
$query = "
    SELECT dn.donor_id,
           CONCAT(TRIM(CONCAT(dn.firstname, ' ', COALESCE(dn.middlename, ''), ' ', dn.lastname))) AS full_name,
           dn.email,
           dn.phone,
           d.amount,
           d.date_donated,
           d.champion_id
    FROM donations d
    JOIN donors dn ON d.donor_id = dn.donor_id
    ORDER BY d.date_donated DESC
";
$result = $conn->query($query);

$recordCount = 0;

if ($result) {
    while ($row = $result->fetch_assoc()) {
        fputcsv($output, [
            $row['donor_id'] ?? '',
            $row['full_name'] ?? '',
            $row['email'] ?? '',
            $row['phone'] ?? '',
            number_format((float)$row['amount'], 2),
            $row['date_donated'] ?? '',
            $row['champion_id'] ?? '-'
        ]);
        $recordCount++;
    }
} else {
    error_log("Donation export query failed: " . $conn->error);
}

// ----------------------
// Log the export
// ----------------------
if (class_exists('AutoLogger')) {
    try {
        $logger = null;
        try {
            $logger = new AutoLogger($conn, $_SESSION['user_id'] ?? null);
        } catch (ArgumentCountError $e) {
            try {
                $logger = new AutoLogger($conn);
            } catch (Throwable $e2) {
                $logger = null;
            }
        }

        if ($logger) {
            $description = "Exported {$recordCount} donation records with total ₱" 
                         . number_format($totalAmount, 2) 
                         . " ({$filename})";

            if (method_exists($logger, 'logAction')) {
                $logger->logAction($_SESSION['user_id'] ?? null, 'export', $description);
            } elseif (method_exists($logger, 'log')) {
                $logger->log('EXPORT', 'Reports', 'donations_export', $description);
            }
        }
    } catch (Throwable $e) {
        error_log("AutoLogger failed: " . $e->getMessage());
    }
}

// ----------------------
// Done
// ----------------------
fclose($output);
exit();
