<?php
// config.php

// Start session
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// Set timezone to Manila
date_default_timezone_set('Asia/Manila');

// ---- LOCALHOST / XAMPP SETTINGS ----
// If your project is inside htdocs like: C:\xampp\htdocs\dms\
// then your base URL is: /dms
// If it's directly in htdocs root, use: ""
define('BASE_URL', '/pb'); // <-- change to "" if your project is at http://localhost/

$host = "127.0.0.1";  // better than "localhost" on some setups
$user = "root";
$pass = "";
$db   = "donation_db";
$port = 3306; // change to 3307 if your XAMPP uses 3307

$conn = new mysqli($host, $user, $pass, $db, $port);

if ($conn->connect_error) {
    die("Connection failed: " . $conn->connect_error);
}


// Recommended: set charset
$conn->set_charset("utf8mb4");

// Set MySQL session timezone to Manila (UTC+8)
$conn->query("SET time_zone = '+08:00'");

// Function to check if user is logged in
function checkLogin() {
    if (!isset($_SESSION['user_id'])) {
        header("Location: " . BASE_URL . "/auth/login.php");
        exit();
    }
}
?>
