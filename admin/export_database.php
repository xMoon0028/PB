<?php
// FILE: /admin/export_database.php
session_start();
require_once __DIR__ . "/../config.php";
checkLogin();

if (!isset($_SESSION['role'])) {
    header("Location: " . BASE_URL . "/auth/login.php");
    exit();
}

// Allow only admin users to download a full database backup.
$role = (string)($_SESSION['role'] ?? '');
if (!in_array($role, ['admin', 'executive_admin'], true)) {
    http_response_code(403);
    exit('Unauthorized.');
}

if (!isset($conn) || !($conn instanceof mysqli)) {
    http_response_code(500);
    exit('Database connection not found.');
}

$conn->set_charset('utf8mb4');

$dbName = 'database';
$dbRes = $conn->query('SELECT DATABASE() AS db_name');
if ($dbRes && ($dbRow = $dbRes->fetch_assoc())) {
    $dbName = preg_replace('/[^a-zA-Z0-9_\-]/', '_', (string)$dbRow['db_name']);
}

$filename = $dbName . '_backup_' . date('Y-m-d_H-i-s') . '.sql';

if (ob_get_length()) {
    ob_end_clean();
}

header('Content-Type: application/sql; charset=UTF-8');
header('Content-Disposition: attachment; filename="' . $filename . '"');
header('Pragma: no-cache');
header('Expires: 0');

echo "-- Database backup\n";
echo "-- Generated: " . date('Y-m-d H:i:s') . "\n";
echo "-- Database: `" . $dbName . "`\n\n";
echo "SET SQL_MODE = \"NO_AUTO_VALUE_ON_ZERO\";\n";
echo "SET time_zone = \"+00:00\";\n";
echo "SET NAMES utf8mb4;\n";
echo "SET FOREIGN_KEY_CHECKS = 0;\n\n";

$tables = [];
$tableRes = $conn->query('SHOW FULL TABLES WHERE Table_type = "BASE TABLE"');
if (!$tableRes) {
    echo "-- Failed to list tables: " . $conn->error . "\n";
    exit();
}

while ($row = $tableRes->fetch_array(MYSQLI_NUM)) {
    $tables[] = $row[0];
}

foreach ($tables as $table) {
    $safeTable = str_replace('`', '``', $table);

    echo "\n-- --------------------------------------------------------\n";
    echo "-- Table structure for table `$safeTable`\n";
    echo "-- --------------------------------------------------------\n\n";

    echo "DROP TABLE IF EXISTS `$safeTable`;\n";

    $createRes = $conn->query("SHOW CREATE TABLE `$safeTable`");
    if (!$createRes) {
        echo "-- Failed to get CREATE TABLE for `$safeTable`: " . $conn->error . "\n";
        continue;
    }

    $createRow = $createRes->fetch_assoc();
    echo ($createRow['Create Table'] ?? '') . ";\n\n";

    echo "-- Dumping data for table `$safeTable`\n\n";

    $dataRes = $conn->query("SELECT * FROM `$safeTable`");
    if (!$dataRes) {
        echo "-- Failed to dump data for `$safeTable`: " . $conn->error . "\n";
        continue;
    }

    if ($dataRes->num_rows === 0) {
        echo "-- No data in `$safeTable`\n";
        continue;
    }

    $fields = $dataRes->fetch_fields();
    $columnNames = array_map(function($field) {
        return '`' . str_replace('`', '``', $field->name) . '`';
    }, $fields);
    $columnList = implode(', ', $columnNames);

    while ($data = $dataRes->fetch_assoc()) {
        $values = [];

        foreach ($fields as $field) {
            $value = $data[$field->name] ?? null;

            if ($value === null) {
                $values[] = 'NULL';
            } else {
                $values[] = "'" . $conn->real_escape_string((string)$value) . "'";
            }
        }

        echo "INSERT INTO `$safeTable` ($columnList) VALUES (" . implode(', ', $values) . ");\n";
    }
}

echo "\nSET FOREIGN_KEY_CHECKS = 1;\n";
exit();
