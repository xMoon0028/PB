<?php
session_start();
include("../config.php");
include("../includes/AutoLogger.php");
checkLogin();

// Restrict to Admin only
if ($_SESSION['role'] !== 'admin') {
    header("Location: login.php");
    exit();
}

$logger = new AutoLogger($conn, $_SESSION['user_id']); // initialize autologger

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $name = trim($_POST['name']);
    $email = trim($_POST['email']);
    $password = password_hash($_POST['password'], PASSWORD_DEFAULT);
    $role = $_POST['role'];

    // Check for duplicate email
    $stmt = $conn->prepare("SELECT id FROM users WHERE email = ?");
    $stmt->bind_param("s", $email);
    $stmt->execute();
    $check = $stmt->get_result();

    if ($check->num_rows > 0) {
        $error = "Email already registered!";

        // ❌ Log failed attempt (duplicate email)
        $logger->add("User Management", "users", [
            "action" => "Register failed - duplicate email",
            "email"  => $email,
            "by"     => $_SESSION['name'] . " (" . $_SESSION['role'] . ")"
        ]);
    } else {
        $stmt = $conn->prepare("INSERT INTO users (name, email, password, role) VALUES (?, ?, ?, ?)");
        $stmt->bind_param("ssss", $name, $email, $password, $role);

        if ($stmt->execute()) {
            $success = "User registered successfully!";

            // ✅ Log successful registration
            $logger->add("User Management", "users", [
                "action" => "User registered",
                "name"   => $name,
                "email"  => $email,
                "role"   => $role,
                "by"     => $_SESSION['name'] . " (" . $_SESSION['role'] . ")"
            ]);
        } else {
            $error = "Error: " . $conn->error;

            // ❌ Log DB error
            $logger->add("User Management", "users", [
                "action" => "Register failed - DB error",
                "email"  => $email,
                "error"  => $conn->error,
                "by"     => $_SESSION['name'] . " (" . $_SESSION['role'] . ")"
            ]);
        }
    }
}
?>
<!DOCTYPE html>
<html>
<head>
    <title>Register User</title>
</head>
<body>
    <h2>Register New User</h2>
    <?php if (isset($error)) echo "<p style='color:red;'>$error</p>"; ?>
    <?php if (isset($success)) echo "<p style='color:green;'>$success</p>"; ?>

    <form method="post">
        <label>Name:</label><br>
        <input type="text" name="name" required><br><br>

        <label>Email:</label><br>
        <input type="email" name="email" required><br><br>

        <label>Password:</label><br>
        <input type="password" name="password" required><br><br>

        <label>Role:</label><br>
        <select name="role" required>
            <option value="admin">Admin</option>
            <option value="program_admin">Program Admin</option>
            <option value="viewer">Viewer</option>
        </select><br><br>

        <button type="submit">Register</button>
    </form>

    <p><a href="../dashboard/admin.php">Back to Dashboard</a></p>
</body>
</html>
