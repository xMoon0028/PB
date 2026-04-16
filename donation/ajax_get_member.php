<?php
ini_set('display_errors', 1);
error_reporting(E_ALL);

session_start();
require_once __DIR__ . "/../config.php";
checkLogin();

header('Content-Type: application/json');

$id = isset($_GET['id']) ? (int)$_GET['id'] : 0;
if ($id <= 0) {
  echo json_encode(["success" => false, "message" => "Invalid member id"]);
  exit;
}

$sql = "SELECT province, city, barangay FROM members WHERE id = ? LIMIT 1";
$stmt = $conn->prepare($sql);
if (!$stmt) {
  echo json_encode(["success" => false, "message" => "Prepare failed"]);
  exit;
}

$stmt->bind_param("i", $id);
$stmt->execute();
$res = $stmt->get_result();
$row = $res ? $res->fetch_assoc() : null;
$stmt->close();

if (!$row) {
  echo json_encode(["success" => false, "message" => "Member not found"]);
  exit;
}

echo json_encode([
  "success" => true,
  "province" => $row["province"] ?? "",
  "city" => $row["city"] ?? "",
  "barangay" => $row["barangay"] ?? ""
]);
