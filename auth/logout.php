<?php
session_start();
include("../config.php");
include("../includes/AutoLogger.php");

// Attempt logging, but don’t break logout if it fails
if (isset($_SESSION['user_id']) && isset($conn)) {
    try {
        $user_id = $_SESSION['user_id'];
        $logger = new AutoLogger($conn, $user_id);
        $logger->logEvent("LOGOUT", "Authentication", "User logged out");
    } catch (Exception $e) {
        // Optional: log error to file instead of DB
        error_log("Logout logging failed: " . $e->getMessage());
    }
}

// Destroy session
session_unset();
session_destroy();

// Redirect to login page
header("Location: ../index.php");
exit();
