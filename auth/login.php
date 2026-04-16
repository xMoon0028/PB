<?php
// auth/login.php

ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);

session_start();

require_once __DIR__ . "/../config.php";
require_once __DIR__ . "/../includes/AutoLogger.php";

// ------------------------
// Helpers
// ------------------------
function redirect_with_error(string $message): void {
    header("Location: " . BASE_URL . "/index.php?error=" . urlencode($message));
    exit();
}

function redirect_to_dashboard(string $role): void {
    switch ($role) {
        case 'admin':
            header("Location: " . BASE_URL . "/dashboard/admin.php");
            break;
        case 'program_admin':
            header("Location: " . BASE_URL . "/dashboard/program_admin.php");
            break;
        case 'executive_admin':
            header("Location: " . BASE_URL . "/dashboard/executive_admin.php");
            break;
        default:
            header("Location: " . BASE_URL . "/index.php");
            break;
    }
    exit();
}

// ------------------------
// Initialize logger safely
// ------------------------
$logger = null;
if (isset($conn)) {
    try {
        $logger = new AutoLogger($conn, $_SESSION['user_id'] ?? null);
    } catch (Exception $e) {
        error_log("AutoLogger init failed: " . $e->getMessage());
        $logger = null;
    }
}

// ------------------------
// If already logged in, redirect
// ------------------------
if (!empty($_SESSION['user_id']) && !empty($_SESSION['role'])) {
    if ($logger) $logger->logEvent("LOGIN", "Authentication", "User already logged in: UserID " . $_SESSION['user_id']);
    redirect_to_dashboard($_SESSION['role']);
}

// ------------------------
// Only accept POST
// ------------------------
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header("Location: " . BASE_URL . "/index.php");
    exit();
}

// ------------------------
// Basic rate limiting (session-based)
// ------------------------
$_SESSION['login_attempts'] = $_SESSION['login_attempts'] ?? 0;
$_SESSION['login_locked_until'] = $_SESSION['login_locked_until'] ?? 0;

if (time() < (int)$_SESSION['login_locked_until']) {
    redirect_with_error("Too many attempts. Please try again in a minute.");
}

// Increase attempts for every POST hit
$_SESSION['login_attempts']++;

if ($_SESSION['login_attempts'] >= 8) {
    $_SESSION['login_locked_until'] = time() + 60; // lock 60 seconds
    $_SESSION['login_attempts'] = 0;
    redirect_with_error("Too many attempts. Please try again in a minute.");
}

// ------------------------
// Read input
// ------------------------
$email = trim($_POST['email'] ?? '');
$password = (string)($_POST['password'] ?? '');

if ($email === '' || $password === '') {
    redirect_with_error("Please enter email and password.");
}

if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
    redirect_with_error("Please enter a valid email address.");
}

// ------------------------
// Query user (prepared statement)
// ------------------------
$sql = "SELECT id, email, password, role, approval_status, first_name, last_name
        FROM users
        WHERE email = ?
        LIMIT 1";

$stmt = $conn->prepare($sql);
if (!$stmt) {
    error_log("Prepare failed: " . $conn->error);
    redirect_with_error("System error. Please try again.");
}

$stmt->bind_param("s", $email);
$stmt->execute();

$result = $stmt->get_result();
if (!$result) {
    error_log("Get result failed: " . $stmt->error);
    redirect_with_error("System error. Please try again.");
}

if ($result->num_rows !== 1) {
    if ($logger) $logger->logEvent("LOGIN_FAILED", "Authentication", "User not found for email: " . $email);
    redirect_with_error("Invalid email or password.");
}

$user = $result->fetch_assoc();

// ------------------------
// Verify password
// ------------------------
if (!password_verify($password, $user['password'])) {
    if ($logger) $logger->logEvent("LOGIN_FAILED", "Authentication", "Wrong password for email: " . $email);
    redirect_with_error("Invalid email or password.");
}

// ------------------------
// Approval checks (keep your rule)
// ------------------------
$role = $user['role'] ?? '';
$approval = $user['approval_status'] ?? '';

if (!in_array($role, ['admin', 'executive_admin'], true)) {
    if ($approval === 'pending') {
        if ($logger) $logger->logEvent("LOGIN_BLOCKED", "Authentication", "Pending account tried to log in: UserID " . $user['id']);
        redirect_with_error("Your account is pending approval.");
    }
    if ($approval === 'rejected') {
        if ($logger) $logger->logEvent("LOGIN_BLOCKED", "Authentication", "Rejected account tried to log in: UserID " . $user['id']);
        redirect_with_error("Your account has been rejected. Please contact administrator.");
    }
}

// ------------------------
// Success: set session + regenerate session id
// ------------------------
session_regenerate_id(true);

$_SESSION['user_id'] = (int)$user['id'];
$_SESSION['role']    = $role;
$_SESSION['name']    = trim(($user['first_name'] ?? '') . " " . ($user['last_name'] ?? ''));

// Reset attempts on success
$_SESSION['login_attempts'] = 0;
$_SESSION['login_locked_until'] = 0;

// Re-init logger with correct user_id and log
try {
    $logger = new AutoLogger($conn, $_SESSION['user_id']);
    $logger->logEvent("LOGIN", "Authentication", "User logged in: UserID " . $user['id']);
} catch (Exception $e) {
    error_log("AutoLogger re-init failed: " . $e->getMessage());
}

// Redirect based on role
redirect_to_dashboard($role);
