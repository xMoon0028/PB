<?php
declare(strict_types=1);

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once __DIR__ . '/../config.php';

/**
 * admin/profile_page.php (MySQLi)
 * UI improved version
 *
 * Notes:
 * - NO helper functions are declared here to avoid "Cannot redeclare e()"
 *   because your includes/navbar.php already defines e() (and maybe others).
 * - Requires mysqli connection from config.php as $conn OR $mysqli OR $db.
 * - Uses session user_id.
 */

// -------------------------
// Auth guard
// -------------------------
$base = rtrim((string)BASE_URL, '/');

if (!isset($_SESSION['user_id'])) {
    header('Location: ' . $base . '/auth/login.php');
    exit;
}

$userId = (int)$_SESSION['user_id'];

// -------------------------
// CSRF token
// -------------------------
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}
$csrf = (string)$_SESSION['csrf_token'];

// -------------------------
// Get mysqli connection from config.php
// -------------------------
$DB_CONN_VAR = null;

if (isset($conn) && $conn instanceof mysqli) {
    $DB_CONN_VAR = $conn;
} elseif (isset($mysqli) && $mysqli instanceof mysqli) {
    $DB_CONN_VAR = $mysqli;
} elseif (isset($db) && $db instanceof mysqli) {
    $DB_CONN_VAR = $db;
}

if (!$DB_CONN_VAR) {
    http_response_code(500);
    echo "Database connection is not available. Your config.php does not provide mysqli as \$conn/\$mysqli/\$db.";
    exit;
}

$conn = $DB_CONN_VAR;

// -------------------------
// Local helper closures (avoid redeclare)
// -------------------------
$role_label = static function (string $role): string {
    return match ($role) {
        'admin' => 'Admin',
        'executive_admin' => 'Executive Admin',
        'program_admin' => 'Program Admin',
        default => 'User',
    };
};

$role_badge_class = static function (string $role): string {
    return match ($role) {
        'admin' => 'bg-primary',
        'executive_admin' => 'bg-dark',
        'program_admin' => 'bg-success',
        default => 'bg-secondary',
    };
};

$approval_badge_class = static function (string $status): string {
    return match ($status) {
        'approved' => 'bg-success',
        'rejected' => 'bg-danger',
        default => 'bg-warning text-dark',
    };
};

// -------------------------
// Fetch user
// -------------------------
$stmt = $conn->prepare("
    SELECT id, first_name, middle_name, last_name, email, role, created_at, approval_status
    FROM users
    WHERE id = ?
    LIMIT 1
");
$stmt->bind_param("i", $userId);
$stmt->execute();
$res  = $stmt->get_result();
$user = $res->fetch_assoc();
$stmt->close();

if (!$user) {
    http_response_code(404);
    echo "User not found.";
    exit;
}

// Current values
$firstName  = (string)($user['first_name'] ?? '');
$middleName = (string)($user['middle_name'] ?? '');
$lastName   = (string)($user['last_name'] ?? '');
$email      = (string)($user['email'] ?? '');
$role       = (string)($user['role'] ?? '');
$createdAt  = (string)($user['created_at'] ?? '');
$approval   = (string)($user['approval_status'] ?? 'pending');

// -------------------------
// Handle update
// -------------------------
$errors = [];
$success = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $postedCsrf = (string)($_POST['csrf_token'] ?? '');

    if (!hash_equals($csrf, $postedCsrf)) {
        $errors[] = 'Invalid session token. Please refresh and try again.';
    } else {
        $newFirst  = trim((string)($_POST['first_name'] ?? ''));
        $newMiddle = trim((string)($_POST['middle_name'] ?? ''));
        $newLast   = trim((string)($_POST['last_name'] ?? ''));
        $newEmail  = trim((string)($_POST['email'] ?? ''));

        $newPassword = (string)($_POST['new_password'] ?? '');
        $confirmPass = (string)($_POST['confirm_password'] ?? '');

        if ($newFirst === '') $errors[] = 'First name is required.';
        if ($newLast === '')  $errors[] = 'Last name is required.';
        if ($newEmail === '' || !filter_var($newEmail, FILTER_VALIDATE_EMAIL)) {
            $errors[] = 'Please enter a valid email.';
        }

        $changePassword = ($newPassword !== '' || $confirmPass !== '');
        if ($changePassword) {
            if (strlen($newPassword) < 8) $errors[] = 'New password must be at least 8 characters.';
            if ($newPassword !== $confirmPass) $errors[] = 'Passwords do not match.';
        }

        // Email uniqueness check (exclude self)
        if (!$errors) {
            $chk = $conn->prepare("SELECT id FROM users WHERE email = ? AND id <> ? LIMIT 1");
            $chk->bind_param("si", $newEmail, $userId);
            $chk->execute();
            $chkRes = $chk->get_result();
            if ($chkRes->fetch_assoc()) {
                $errors[] = 'That email is already in use.';
            }
            $chk->close();
        }

        if (!$errors) {
            // middle_name can be NULL
            $middleForDb = ($newMiddle === '') ? null : $newMiddle;

            if ($changePassword) {
                $hash = password_hash($newPassword, PASSWORD_DEFAULT);

                $upd = $conn->prepare("
                    UPDATE users
                    SET first_name = ?, middle_name = ?, last_name = ?, email = ?, password = ?
                    WHERE id = ?
                    LIMIT 1
                ");
                $upd->bind_param("sssssi", $newFirst, $middleForDb, $newLast, $newEmail, $hash, $userId);
                $upd->execute();
                $upd->close();
            } else {
                $upd = $conn->prepare("
                    UPDATE users
                    SET first_name = ?, middle_name = ?, last_name = ?, email = ?
                    WHERE id = ?
                    LIMIT 1
                ");
                $upd->bind_param("ssssi", $newFirst, $middleForDb, $newLast, $newEmail, $userId);
                $upd->execute();
                $upd->close();
            }

            // Re-fetch updated user
            $stmt = $conn->prepare("
                SELECT id, first_name, middle_name, last_name, email, role, created_at, approval_status
                FROM users
                WHERE id = ?
                LIMIT 1
            ");
            $stmt->bind_param("i", $userId);
            $stmt->execute();
            $res  = $stmt->get_result();
            $user = $res->fetch_assoc() ?: $user;
            $stmt->close();

            $firstName  = (string)($user['first_name'] ?? '');
            $middleName = (string)($user['middle_name'] ?? '');
            $lastName   = (string)($user['last_name'] ?? '');
            $email      = (string)($user['email'] ?? '');

            // Update session display name used in your sidebar
            $_SESSION['name'] = trim($firstName . ' ' . ($middleName !== '' ? $middleName . ' ' : '') . $lastName);
            $_SESSION['role'] = (string)($user['role'] ?? $_SESSION['role'] ?? '');

            $success = 'Profile updated successfully.';
        }
    }
}

$fullName = trim($firstName . ' ' . ($middleName !== '' ? $middleName . ' ' : '') . $lastName);
$avatarText = mb_strtoupper(
    (mb_substr($firstName ?: 'U', 0, 1, 'UTF-8') . mb_substr($lastName ?: '', 0, 1, 'UTF-8')),
    'UTF-8'
);

// -------------------------
// Layout includes (navbar.php defines e())
// -------------------------
include __DIR__ . '/../includes/header.php';
include __DIR__ . '/../includes/navbar.php';
?>

<style>
  :root{
    --card-radius: 18px;
    --soft-border: 1px solid rgba(15,23,42,.08);
    --soft-shadow: 0 10px 30px rgba(15,23,42,.08);
    --muted: rgba(15, 23, 42, .70);
  }

  .page-wrap{ padding: 22px 6px 28px; }

  .page-title{ font-weight: 800; letter-spacing: -.02em; margin: 0; }
  .page-subtitle{ color: var(--muted); margin-top: 2px; }

  .card-modern{
    border: var(--soft-border);
    border-radius: var(--card-radius);
    box-shadow: var(--soft-shadow);
    background: rgba(255,255,255,.92);
    backdrop-filter: blur(10px);
    -webkit-backdrop-filter: blur(10px);
  }

  .section-title{ font-weight: 800; letter-spacing: -.01em; }

  .profile-hero{ display:flex; align-items:center; gap: 14px; }

  .avatar-ring{
    width: 58px;
    height: 58px;
    border-radius: 999px;
    padding: 3px;
    background: linear-gradient(135deg, rgba(13,110,253,.35), rgba(124,77,255,.35));
    flex: 0 0 auto;
  }
  .avatar-core{
    width: 100%;
    height: 100%;
    border-radius: 999px;
    display:grid;
    place-items:center;
    font-weight: 900;
    color:#0d6efd;
    background: rgba(13,110,253,.08);
    border: 1px solid rgba(13,110,253,.18);
    letter-spacing:.04em;
  }

  .chip-row{ display:flex; gap:8px; flex-wrap: wrap; margin-top: 6px; }

  .info-grid{ display:grid; grid-template-columns: 1fr; gap: 14px; margin-top: 14px; }
  .info-item .label{ font-size: .78rem; color: rgba(15,23,42,.58); margin-bottom: 3px; }
  .info-item .value{ font-weight: 700; color: rgba(15,23,42,.92); }

  .divider{ height: 1px; background: rgba(15,23,42,.08); margin: 14px 0; }

  .form-label{ font-size: .86rem; font-weight: 700; color: rgba(15,23,42,.78); }

  .form-control{
    border-radius: 12px;
    border: 1px solid rgba(15,23,42,.12);
    padding: .62rem .75rem;
  }
  .form-control:focus{
    box-shadow: 0 0 0 .2rem rgba(13,110,253,.12);
    border-color: rgba(13,110,253,.35);
  }

  .form-section{
    border: 1px solid rgba(15,23,42,.08);
    border-radius: 14px;
    padding: 14px;
    background: rgba(15,23,42,.02);
  }

  .btn-rounded{
    border-radius: 999px !important;
    padding-left: 14px;
    padding-right: 14px;
  }

  .actions{
    display:flex;
    gap: 10px;
    flex-wrap: wrap;
    justify-content: flex-end;
    margin-top: 14px;
  }

  @media (min-width: 992px){
    .page-header{
      display:flex;
      align-items:flex-start;
      justify-content: space-between;
      gap: 16px;
      margin-bottom: 14px;
    }
  }
</style>

<div class="container page-wrap">
  <div class="page-header">
    <div>
      <h2 class="page-title">My Profile</h2>
      <div class="page-subtitle">View and update your information</div>
    </div>

    <div class="d-flex gap-2">
      <a class="btn btn-outline-secondary btn-rounded" href="<?= e($base) ?>/index.php">
        <i class="fa-solid fa-arrow-left me-2"></i> Back
      </a>
    </div>
  </div>

  <?php if (!empty($success)): ?>
    <div class="alert alert-success card-modern"><?= e($success) ?></div>
  <?php endif; ?>

  <?php if (!empty($errors)): ?>
    <div class="alert alert-danger card-modern">
      <div class="fw-semibold mb-1">Please fix the following:</div>
      <ul class="mb-0">
        <?php foreach ($errors as $err): ?>
          <li><?= e($err) ?></li>
        <?php endforeach; ?>
      </ul>
    </div>
  <?php endif; ?>

  <div class="row g-3">
    <!-- Left: Profile card -->
    <div class="col-lg-4">
      <div class="card-modern p-3">
        <div class="profile-hero">
          <div class="avatar-ring" aria-hidden="true">
            <div class="avatar-core"><?= e($avatarText !== '' ? $avatarText : 'U') ?></div>
          </div>

          <div class="flex-grow-1">
            <div class="fw-bold" style="font-size:1.1rem;"><?= e($fullName !== '' ? $fullName : 'User') ?></div>

            <div class="chip-row">
              <span class="badge <?= e($role_badge_class($role)) ?>"><?= e($role_label($role)) ?></span>
              <span class="badge <?= e($approval_badge_class($approval)) ?>"><?= e($approval) ?></span>
            </div>
          </div>
        </div>

        <div class="divider"></div>

        <div class="info-grid">
          <div class="info-item">
            <div class="label">Email</div>
            <div class="value"><?= e($email) ?></div>
          </div>

          <div class="info-item">
            <div class="label">Created At</div>
            <div class="value"><?= e($createdAt) ?></div>
          </div>

          <div class="info-item">
            <div class="label">User ID</div>
            <div class="value"><?= e((string)$userId) ?></div>
          </div>
        </div>
      </div>
    </div>

    <!-- Right: Form card -->
    <div class="col-lg-8">
      <div class="card-modern p-3 p-md-4">
        <div class="d-flex align-items-center justify-content-between flex-wrap gap-2 mb-2">
          <div>
            <div class="section-title" style="font-size:1.05rem;">Update Profile</div>
            <div class="page-subtitle" style="font-size:.9rem;">Keep your details up to date</div>
          </div>
        </div>

        <form method="post" autocomplete="off">
          <input type="hidden" name="csrf_token" value="<?= e($csrf) ?>">

          <div class="form-section mb-3">
            <div class="fw-bold mb-2">Basic Information</div>

            <div class="row g-3">
              <div class="col-md-4">
                <label class="form-label">First Name</label>
                <input class="form-control" name="first_name" value="<?= e($firstName) ?>" required>
              </div>

              <div class="col-md-4">
                <label class="form-label">Middle Name (optional)</label>
                <input class="form-control" name="middle_name" value="<?= e($middleName) ?>">
              </div>

              <div class="col-md-4">
                <label class="form-label">Last Name</label>
                <input class="form-control" name="last_name" value="<?= e($lastName) ?>" required>
              </div>

              <div class="col-12">
                <label class="form-label">Email</label>
                <input class="form-control" type="email" name="email" value="<?= e($email) ?>" required>
              </div>
            </div>
          </div>

          <div class="form-section">
            <div class="fw-bold mb-2">Change Password <span class="text-muted fw-normal">(optional)</span></div>

            <div class="row g-3">
              <div class="col-md-6">
                <label class="form-label">New Password</label>
                <input class="form-control" type="password" name="new_password" minlength="8" placeholder="At least 8 characters">
              </div>

              <div class="col-md-6">
                <label class="form-label">Confirm Password</label>
                <input class="form-control" type="password" name="confirm_password" minlength="8" placeholder="Repeat password">
              </div>

              <div class="col-12">
                <div class="form-text">Leave password fields empty if you don’t want to change it.</div>
              </div>
            </div>
          </div>

          <div class="actions">
            <a class="btn btn-outline-secondary btn-rounded" href="<?= e($base) ?>/auth/logout.php">
              <i class="fa-solid fa-right-from-bracket me-2"></i> Logout
            </a>
            <button class="btn btn-primary btn-rounded" type="submit">
              <i class="fa-solid fa-floppy-disk me-2"></i> Save Changes
            </button>
          </div>
        </form>
      </div>
    </div>
  </div>
</div>

<?php include __DIR__ . '/../includes/footer.php'; ?>
