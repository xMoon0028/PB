<?php
// members/get_member.php
// Returns a single member as JSON (safe + prepared statement)

require_once __DIR__ . "/../config.php";

header('Content-Type: application/json; charset=utf-8');

if (!isset($_GET['id']) || $_GET['id'] === '') {
    echo json_encode([]);
    exit;
}

$id = (int)$_GET['id'];

$stmt = $conn->prepare("SELECT * FROM members WHERE id = ? LIMIT 1");
if (!$stmt) {
    // keep it simple for now
    echo json_encode(["error" => "Prepare failed"]);
    exit;
}

$stmt->bind_param("i", $id);
$stmt->execute();
$res = $stmt->get_result();

if ($res && $res->num_rows > 0) {
    $row = $res->fetch_assoc();

    // Optional: hide sensitive/large fields if you want
    // unset($row['valid_id_path']);

    echo json_encode($row);
} else {
    echo json_encode([]);
}

$stmt->close();
$conn->close();
?>
