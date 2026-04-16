<?php
include("../config.php");
checkLogin();
include("../includes/AutoLogger.php");

// Restrict to Admin or Executive Admin
if (!in_array($_SESSION['role'], ['admin', 'executive_admin'])) {
    header("Location: ../auth/login.php");
    exit();
}

$logger = new AutoLogger($conn, $_SESSION['user_id']);

// Get user ID
if (!isset($_GET['id']) || empty($_GET['id'])) {
    header("Location: manage_users.php");
    exit();
}

$id = intval($_GET['id']);

// Fetch user data
$stmt = $conn->prepare("SELECT * FROM users WHERE id = ?");
$stmt->bind_param("i", $id);
$stmt->execute();
$result = $stmt->get_result();
$user = $result->fetch_assoc();
$stmt->close();

if (!$user) {
    die("User not found.");
}

$roles = ['admin', 'program_admin', 'executive_admin'];
$statuses = ['pending', 'approved', 'rejected'];

// Handle form submission
if (isset($_POST['edit_user'])) {
    $first_name  = trim($_POST['first_name']);
    $middle_name = trim($_POST['middle_name']);
    $last_name   = trim($_POST['last_name']);
    $email       = trim($_POST['email']);
    $role        = $_POST['role'];
    $approval_status = $user['approval_status']; // default: keep current

    // Executive Admin can update approval_status
    if ($_SESSION['role'] === 'executive_admin' && isset($_POST['approval_status'])) {
        $approval_status = $_POST['approval_status'];
    }

    // Prepare update data
    $update_data = [
        'first_name'      => $first_name,
        'middle_name'     => $middle_name,
        'last_name'       => $last_name,
        'email'           => $email,
        'role'            => $role,
        'approval_status' => $approval_status
    ];

    // Update password if provided
    if (!empty($_POST['password'])) {
        $update_data['password'] = password_hash($_POST['password'], PASSWORD_DEFAULT);
    }

    // Build update query
    $set_parts = [];
    $types = '';
    $values = [];
    foreach ($update_data as $key => $value) {
        $set_parts[] = "$key = ?";
        $types .= 's';
        $values[] = $value;
    }
    $set_clause = implode(", ", $set_parts);
    $values[] = $id;
    $types .= 'i';

    $sql = "UPDATE users SET $set_clause WHERE id = ?";
    $stmt = $conn->prepare($sql);
    $stmt->bind_param($types, ...$values);
    $stmt->execute();
    $stmt->close();

    // Create summary of changes
    $changes = [];
    if ($user['first_name'] !== $first_name) {
        $changes[] = "first_name: '{$user['first_name']}' -> '$first_name'";
    }
    if ($user['middle_name'] !== $middle_name) {
        $changes[] = "middle_name: '{$user['middle_name']}' -> '$middle_name'";
    }
    if ($user['last_name'] !== $last_name) {
        $changes[] = "last_name: '{$user['last_name']}' -> '$last_name'";
    }
    if ($user['email'] !== $email) {
        $changes[] = "email: '{$user['email']}' -> '$email'";
    }
    if ($user['role'] !== $role) {
        $changes[] = "role: '{$user['role']}' -> '$role'";
    }
    if ($user['approval_status'] !== $approval_status) {
        $changes[] = "approval_status: '{$user['approval_status']}' -> '$approval_status'";
    }
    if (!empty($_POST['password'])) {
        $changes[] = "password: updated";
    }

    $summary = empty($changes) ? "No changes made" : "Changes: " . implode(", ", $changes);

    // Log the edit action
    $logger->log("EDIT", "Users", $id, $summary);

    header("Location: manage_users.php?msg=updated");
    exit();
}
?>

<?php include "../includes/header.php"; ?>
<?php include "../includes/navbar.php"; ?>

<div class="container mt-4">
    <h2>Edit User</h2>
    <div class="card mt-3">
        <div class="card-body">
            <form method="POST">
                <div class="mb-3">
                    <label>First Name:</label>
                    <input type="text" name="first_name" class="form-control" value="<?= htmlspecialchars($user['first_name']) ?>" required>
                </div>
                <div class="mb-3">
                    <label>Middle Name:</label>
                    <input type="text" name="middle_name" class="form-control" value="<?= htmlspecialchars($user['middle_name']) ?>">
                </div>
                <div class="mb-3">
                    <label>Last Name:</label>
                    <input type="text" name="last_name" class="form-control" value="<?= htmlspecialchars($user['last_name']) ?>" required>
                </div>
                <div class="mb-3">
                    <label>Email:</label>
                    <input type="email" name="email" class="form-control" value="<?= htmlspecialchars($user['email']) ?>" required>
                </div>
                <div class="mb-3">
                    <label>Password: <small>(Leave blank to keep current password)</small></label>
                    <input type="password" name="password" class="form-control">
                </div>
                <div class="mb-3">
                    <label>Role:</label>
                    <select name="role" class="form-select" required>
                        <?php foreach ($roles as $roleOption): ?>
                            <option value="<?= htmlspecialchars($roleOption) ?>" <?= $roleOption == $user['role'] ? 'selected' : '' ?>>
                                <?= htmlspecialchars($roleOption) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <?php if ($_SESSION['role'] === 'executive_admin'): ?>
                    <div class="mb-3">
                        <label>Approval Status:</label>
                        <select name="approval_status" class="form-select" required>
                            <?php foreach ($statuses as $statusOption): ?>
                                <option value="<?= htmlspecialchars($statusOption) ?>" <?= $statusOption == $user['approval_status'] ? 'selected' : '' ?>>
                                    <?= ucfirst($statusOption) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                <?php else: ?>
                    <input type="hidden" name="approval_status" value="<?= htmlspecialchars($user['approval_status']) ?>">
                <?php endif; ?>

                <div class="mt-3">
                    <button type="submit" name="edit_user" class="btn btn-success">Save Changes</button>
                    <a href="manage_users.php" class="btn btn-secondary">Cancel</a>
                </div>
            </form>
        </div>
    </div>
</div>

<?php include "../includes/footer.php"; ?>
