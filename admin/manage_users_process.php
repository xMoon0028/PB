<?php
include("../config.php");
checkLogin();
include("../includes/AutoLogger.php");

// Restrict to Admin and Executive Admin
if (!in_array($_SESSION['role'], ['admin', 'executive_admin'])) {
    header("Location: ../auth/login.php");
    exit();
}

$logger = new AutoLogger($conn, $_SESSION['user_id']);

// Only run if the Add User button was clicked
if (!isset($_POST['add_user'])) {
    header("Location: manage_users.php");
    exit();
}

// ---- Get + clean inputs ----
$first_name  = trim($_POST['first_name'] ?? '');
$middle_name = trim($_POST['middle_name'] ?? '');
$last_name   = trim($_POST['last_name'] ?? '');
$email       = trim($_POST['email'] ?? '');
$password    = $_POST['password'] ?? '';
$role        = trim($_POST['role'] ?? '');
$approval_status = trim($_POST['approval_status'] ?? 'pending');

// ---- Basic validation ----
$allowed_roles = ['admin', 'program_admin', 'executive_admin'];

if ($first_name === '' || $last_name === '' || $email === '' || $password === '') {
    die("Missing required fields.");
}
if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
    die("Invalid email.");
}
if (!in_array($role, $allowed_roles, true)) {
    die("Invalid role.");
}

// Force approval status to pending for safety
$approval_status = 'pending';

// ---- Check duplicate email ----
$check = $conn->prepare("SELECT id FROM users WHERE email = ? LIMIT 1");
if (!$check) die("Prepare failed: " . $conn->error);

$check->bind_param("s", $email);
$check->execute();
$check->store_result();

if ($check->num_rows > 0) {
    $check->close();
    header("Location: manage_users.php?msg=" . urlencode("Email already exists."));
    exit();
}
$check->close();

// ---- Hash password ----
$hashed = password_hash($password, PASSWORD_DEFAULT);
if ($hashed === false) {
    die("Password hashing failed.");
}

// ---- Insert user ----
// NOTE: Add/Remove columns here to match your actual DB table columns
$stmt = $conn->prepare("
    INSERT INTO users (first_name, middle_name, last_name, email, password, role, approval_status, created_at)
    VALUES (?, ?, ?, ?, ?, ?, ?, NOW())
");
if (!$stmt) die("Prepare failed: " . $conn->error);

$stmt->bind_param(
    "sssssss",
    $first_name,
    $middle_name,
    $last_name,
    $email,
    $hashed,
    $role,
    $approval_status
);

if (!$stmt->execute()) {
    die("Insert failed: " . $stmt->error);
}

$new_id = $stmt->insert_id;
$stmt->close();

$logger->log("ADD", "Users", $new_id, "Added user {$email} with role {$role} (pending approval)");
header("Location: manage_users.php?msg=added");
exit();
