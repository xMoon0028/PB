<?php
// members/edit_member.php

declare(strict_types=1);

ini_set('display_errors', '1');
ini_set('display_startup_errors', '1');
error_reporting(E_ALL);

session_start();

require_once __DIR__ . "/../config.php";
require_once __DIR__ . "/../includes/AutoLogger.php";
checkLogin();

if (!isset($_GET['id']) || $_GET['id'] === '') {
    die("Member ID not provided.");
}
$id = (int)$_GET['id'];
if ($id <= 0) {
    die("Invalid Member ID.");
}

// ======================
// Member Type options
// Keep in sync with add_member + list_members filter
// ======================
$MEMBER_TYPES = [
    "Individual",
    "School",
    "Business & Industry",
    "Lipa Clergy and Religious Congregation"
];

// ✅ helper
function h(string $v): string {
    return htmlspecialchars($v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

// Normalize birthday for HTML input date
function normalizeBirthdayForInput($value): string {
    $value = trim((string)$value);
    if ($value === '' || $value === '0000-00-00') return '';
    if (preg_match('/^\d{4}-\d{2}-\d{2}\s/', $value)) return substr($value, 0, 10);
    if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $value)) return $value;
    if (preg_match('/^(\d{2})\/(\d{2})\/(\d{4})$/', $value, $m)) return "{$m[3]}-{$m[2]}-{$m[1]}";
    return '';
}

// Normalize birthday for DB (DATE)
function normalizeBirthdayForDB($value): ?string {
    $value = trim((string)$value);
    if ($value === '') return null;

    if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $value)) return $value;

    if (preg_match('/^(\d{2})\/(\d{2})\/(\d{4})$/', $value, $m)) {
        return "{$m[3]}-{$m[2]}-{$m[1]}";
    }

    $dt = DateTime::createFromFormat('Y-m-d', $value);
    $errs = DateTime::getLastErrors();
    if ($dt && ($errs['warning_count'] ?? 0) === 0 && ($errs['error_count'] ?? 0) === 0) {
        return $dt->format('Y-m-d');
    }
    return null;
}

// Fetch member info
$stmt = $conn->prepare("SELECT * FROM members WHERE id = ? LIMIT 1");
if (!$stmt) die("Prepare failed (member fetch): " . $conn->error);
$stmt->bind_param("i", $id);
$stmt->execute();
$result = $stmt->get_result();
if ($result->num_rows !== 1) die("Member not found.");
$member = $result->fetch_assoc();
$stmt->close();

$message = "";
$messageType = "success";

// For UI subtitle
$currentTypeUI = (string)($member['member_type'] ?? '');
$isInstitutionLikeUI = ($currentTypeUI !== 'Individual');

$subtitleName = '';
if ($isInstitutionLikeUI) {
    $subtitleName = trim((string)($member['institution_name'] ?? ''));
} else {
    $subtitleName = trim((string)(($member['first_name'] ?? '') . ' ' . ($member['last_name'] ?? '')));
}
$birthdayForInput = normalizeBirthdayForInput($member['birthday'] ?? '');

// ✅ For UI: show/hide church section based on saved province
$isBatangasUI = (mb_strtolower(trim((string)($member['province'] ?? ''))) === 'batangas');

// Handle update
if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $member_type = trim((string)($_POST['member_type'] ?? ''));

    // New column
    $institution_name = trim((string)($_POST['institution_name'] ?? ''));

    // Individual fields
    $last_name    = trim((string)($_POST['last_name'] ?? ''));
    $first_name   = trim((string)($_POST['first_name'] ?? ''));
    $middle_name  = trim((string)($_POST['middle_name'] ?? ''));

    $civil_status = trim((string)($_POST['civil_status'] ?? ''));
    $nationality  = trim((string)($_POST['nationality'] ?? ''));
    $birthdayRaw  = (string)($_POST['birthday'] ?? '');
    $birthday     = normalizeBirthdayForDB($birthdayRaw);
    $sex          = trim((string)($_POST['sex'] ?? ''));

    // Common fields
    $email        = trim((string)($_POST['email'] ?? ''));
    $phone        = trim((string)($_POST['phone'] ?? ''));

    $province     = trim((string)($_POST['province'] ?? ''));
    $city         = trim((string)($_POST['city'] ?? ''));
    $barangay     = trim((string)($_POST['barangay'] ?? ''));

    $vicariate    = trim((string)($_POST['vicariate'] ?? ''));
    $parish       = trim((string)($_POST['parish'] ?? ''));

    // ✅ Keep status editable, but restrict it to valid values only
    $status = trim((string)($_POST['status'] ?? 'active'));
    if (!in_array($status, ['active', 'inactive'], true)) {
        $status = 'active';
    }

    // Validate member type
    if ($member_type === '') {
        $message = "Member Type is required.";
        $messageType = "danger";
    } elseif (!in_array($member_type, $MEMBER_TYPES, true)) {
        $message = "Invalid Member Type selected.";
        $messageType = "danger";
    }

    $isIndividual = ($member_type === 'Individual');
    $isInstitutionLike = !$isIndividual;

    // ✅ Address required for all
    if ($message === "" && ($province === '' || $city === '' || $barangay === '')) {
        $message = "Complete address is required (Province, City, Barangay).";
        $messageType = "danger";
    }

    // ✅ Institution-like rules
    if ($message === "" && $isInstitutionLike) {
        if ($institution_name === '') {
            $message = "Institution Name is required for this Member Type.";
            $messageType = "danger";
        } elseif ($email === '') {
            $message = "Email is required for this Member Type.";
            $messageType = "danger";
        } elseif ($phone === '') {
            $message = "Phone is required for this Member Type.";
            $messageType = "danger";
        } else {
            // Clear individual-only fields so they won't be saved
            $last_name = '';
            $first_name = '';
            $middle_name = '';
            $civil_status = '';
            $nationality = '';
            $sex = '';
            $birthday = null;
        }
    }

    // ✅ Individual rules
    if ($message === "" && $isIndividual) {
        // Clear institution_name so it won't be saved
        $institution_name = '';

        if ($last_name === '' || $first_name === '') {
            $message = "Surname and First Name are required.";
            $messageType = "danger";
        } elseif ($civil_status === '' || $nationality === '' || $sex === '') {
            $message = "Civil Status, Nationality, and Sex are required.";
            $messageType = "danger";
        }
        // Email is optional for Individual; validate if provided below
    }

    // Validate email if provided/required
    if ($message === "" && $email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $message = "Invalid email address.";
        $messageType = "danger";
    }

    // ✅ Vicariate/Parish required ONLY if Province is Batangas
    if ($message === "") {
        $isBatangas = (mb_strtolower(trim($province)) === 'batangas');
        if ($isBatangas) {
            if ($vicariate === '' || $parish === '') {
                $message = "Vicariate and Parish are required if Province is Batangas.";
                $messageType = "danger";
            }
        } else {
            // Not Batangas: clear them so they won't be saved
            $vicariate = '';
            $parish = '';
        }
    }

    // Continue only if no validation error
    if ($message === "") {

        // ======================
        // Optional: replace valid ID file (hardened)
        // ======================
        $valid_id_path = $member['valid_id_path'] ?? null;
        $uploadedNewId = false;
        $destAbs = null;

        if (isset($_FILES['valid_id']) && is_array($_FILES['valid_id']) && ($_FILES['valid_id']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {

            if (($_FILES['valid_id']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
                $message = "Valid ID upload failed. Error code: " . (int)($_FILES['valid_id']['error'] ?? -1);
                $messageType = "danger";
            } else {
                $allowedExt  = ['jpg', 'jpeg', 'png', 'pdf'];
                $allowedMime = ['image/jpeg', 'image/png', 'application/pdf'];
                $maxSize     = 5 * 1024 * 1024; // 5MB

                $tmpName  = (string)($_FILES['valid_id']['tmp_name'] ?? '');
                $origName = (string)($_FILES['valid_id']['name'] ?? '');
                $fileSize = (int)($_FILES['valid_id']['size'] ?? 0);

                if ($tmpName === '' || !is_uploaded_file($tmpName)) {
                    $message = "Upload validation failed.";
                    $messageType = "danger";
                } else {
                    $ext = strtolower(pathinfo($origName, PATHINFO_EXTENSION));
                    if (!in_array($ext, $allowedExt, true)) {
                        $message = "Invalid file type. Allowed: JPG, PNG, PDF.";
                        $messageType = "danger";
                    } elseif ($fileSize <= 0 || $fileSize > $maxSize) {
                        $message = "File size must be under 5MB.";
                        $messageType = "danger";
                    } else {
                        $finfo = new finfo(FILEINFO_MIME_TYPE);
                        $mime  = $finfo->file($tmpName) ?: '';
                        if ($mime !== '' && !in_array($mime, $allowedMime, true)) {
                            $message = "Invalid file content type.";
                            $messageType = "danger";
                        } else {
                            $projectRoot = realpath(__DIR__ . "/..");
                            if ($projectRoot === false) {
                                $message = "Upload path error.";
                                $messageType = "danger";
                            } else {
                                $uploadDirAbs = $projectRoot . DIRECTORY_SEPARATOR . "uploads" . DIRECTORY_SEPARATOR . "valid_ids";

                                if (!is_dir($uploadDirAbs)) @mkdir($uploadDirAbs, 0775, true);
                                if (!is_dir($uploadDirAbs) || !is_writable($uploadDirAbs)) {
                                    $message = "Upload folder is not writable: uploads/valid_ids";
                                    $messageType = "danger";
                                } else {

                                    $label = $isInstitutionLike ? $institution_name : ($last_name . "_" . $first_name);
                                    $safeBase = preg_replace('/[^a-zA-Z0-9_\-]/', '_', strtolower($member_type . "_" . $label));
                                    $safeBase = trim((string)$safeBase, '_');
                                    if ($safeBase === '') $safeBase = 'member';

                                    $unique = date("Ymd_His") . "_" . bin2hex(random_bytes(4));
                                    $newFileName = $safeBase . "_" . $unique . "." . $ext;

                                    $destAbs = $uploadDirAbs . DIRECTORY_SEPARATOR . $newFileName;

                                    if (!move_uploaded_file($tmpName, $destAbs)) {
                                        $message = "Failed to upload Valid ID.";
                                        $messageType = "danger";
                                    } else {
                                        $valid_id_path = "uploads/valid_ids/" . $newFileName;
                                        $uploadedNewId = true;
                                    }
                                }
                            }
                        }
                    }
                }
            }
        }

        // If no upload issues, proceed with update
        if ($message === "") {

            $sql = "
                UPDATE members SET
                    member_type = ?,
                    institution_name = ?,
                    last_name = ?,
                    first_name = ?,
                    middle_name = ?,
                    email = ?,
                    phone = ?,
                    province = ?,
                    city = ?,
                    barangay = ?,
                    civil_status = ?,
                    nationality = ?,
                    birthday = ?,
                    sex = ?,
                    vicariate = ?,
                    parish = ?,
                    status = ?,
                    valid_id_path = ?
                WHERE id = ?
            ";

            $update_stmt = $conn->prepare($sql);
            if (!$update_stmt) die("Prepare failed (member update): " . $conn->error);

            $update_stmt->bind_param(
                "ssssssssssssssssssi",
                $member_type,
                $institution_name,
                $last_name,
                $first_name,
                $middle_name,
                $email,
                $phone,
                $province,
                $city,
                $barangay,
                $civil_status,
                $nationality,
                $birthday,
                $sex,
                $vicariate,
                $parish,
                $status,
                $valid_id_path,
                $id
            );

            if ($update_stmt->execute()) {
                $message = "Member updated successfully!";
                $messageType = "success";

                if ($uploadedNewId && !empty($member['valid_id_path'])) {
                    $oldAbs = realpath(__DIR__ . "/..") . DIRECTORY_SEPARATOR . str_replace("/", DIRECTORY_SEPARATOR, (string)$member['valid_id_path']);
                    if ($oldAbs && is_file($oldAbs)) @unlink($oldAbs);
                }

                try {
                    $logger = new AutoLogger($conn, (int)$_SESSION['user_id']);

                    $who = $isInstitutionLike
                        ? $institution_name
                        : trim($first_name . ' ' . $middle_name . ' ' . $last_name);

                    $desc = "Updated member details: ID {$id} ({$member_type}) {$who}";

                    if (method_exists($logger, 'logEvent')) {
                        $logger->logEvent("EDIT", "Members", $desc);
                    } elseif (method_exists($logger, 'log')) {
                        $logger->log("EDIT", "Members", (string)$id, $desc);
                    }
                } catch (Throwable $e) {
                    error_log("AutoLogger failed: " . $e->getMessage());
                }

                // Reload member
                $reload = $conn->prepare("SELECT * FROM members WHERE id = ? LIMIT 1");
                if ($reload) {
                    $reload->bind_param("i", $id);
                    $reload->execute();
                    $member = $reload->get_result()->fetch_assoc() ?: $member;
                    $reload->close();
                }

                // Refresh UI helpers after reload
                $birthdayForInput = normalizeBirthdayForInput($member['birthday'] ?? '');
                $currentTypeUI = (string)($member['member_type'] ?? '');
                $isInstitutionLikeUI = ($currentTypeUI !== 'Individual');
                $subtitleName = $isInstitutionLikeUI
                    ? trim((string)($member['institution_name'] ?? ''))
                    : trim((string)(($member['first_name'] ?? '') . ' ' . ($member['last_name'] ?? '')));
                $isBatangasUI = (mb_strtolower(trim((string)($member['province'] ?? ''))) === 'batangas');

            } else {
                if ($uploadedNewId && $destAbs && is_file($destAbs)) @unlink($destAbs);
                $message = "Error updating member: " . $update_stmt->error;
                $messageType = "danger";
            }

            $update_stmt->close();
        }
    }
}

// UI helpers (if not reloaded)
$birthdayForInput = $birthdayForInput ?? normalizeBirthdayForInput($member['birthday'] ?? '');
$currentTypeUI = $currentTypeUI ?? (string)($member['member_type'] ?? '');
$isInstitutionLikeUI = $isInstitutionLikeUI ?? ($currentTypeUI !== 'Individual');
$subtitleName = $subtitleName ?? ($isInstitutionLikeUI
    ? trim((string)($member['institution_name'] ?? ''))
    : trim((string)(($member['first_name'] ?? '') . ' ' . ($member['last_name'] ?? '')))
);

$isBatangasUI = $isBatangasUI ?? (mb_strtolower(trim((string)($member['province'] ?? ''))) === 'batangas');
?>

<?php include __DIR__ . '/../includes/header.php'; ?>
<?php include __DIR__ . '/../includes/navbar.php'; ?>

<div class="edit-page">
  <div class="container edit-container">

    <div class="edit-shell">

      <!-- HERO HEADER -->
      <div class="edit-hero card shadow-sm">
        <div class="hero-inner">
          <div class="hero-top">
            <div class="hero-text">
              <div class="kicker">Members</div>
              <h2 class="title">Edit Member</h2>
              <div class="sub">
                <strong><?= h($subtitleName !== '' ? $subtitleName : 'Member') ?></strong>
                <span class="dot"></span>
                ID: <strong><?= (int)$id ?></strong>
              </div>
            </div>

            <div class="hero-actions">
              <a href="<?= h(BASE_URL) ?>/members/list_members.php" class="btn btn-outline-light btn-sm">
                <i class="fa fa-arrow-left me-1"></i> Back to Members
              </a>
            </div>
          </div>

          <?php if($message): ?>
            <div class="alert-wrap">
              <div class="alert alert-<?= h((string)$messageType) ?> mb-0">
                <?= h((string)$message) ?>
              </div>
            </div>
          <?php endif; ?>
        </div>
      </div>

      <!-- FORM -->
      <div class="card shadow-sm form-card">
        <div class="card-body p-0">
          <form method="POST" action="" enctype="multipart/form-data">
            <div class="form-sections">

              <!-- SECTION: Basic -->
              <div class="section">
                <div class="section-head">
                  <div class="section-title"><i class="fa fa-user me-2"></i>Basic Information</div>
                  <div class="section-sub text-muted">Update the member profile details.</div>
                </div>

                <div class="section-body">
                  <div class="row g-3">

                    <div class="col-md-4">
                      <label class="form-label">Member Type <span class="text-danger">*</span></label>
                      <select id="member_type" name="member_type" class="form-select" required>
                        <option value="">Select Member Type</option>
                        <?php
                          $currentType = (string)($member['member_type'] ?? '');
                          foreach ($MEMBER_TYPES as $t) {
                              $sel = ($currentType === $t) ? 'selected' : '';
                              echo '<option value="' . h($t) . '" ' . $sel . '>' . h($t) . '</option>';
                          }
                        ?>
                      </select>
                      <div class="text-muted small mt-1">
                        If not <strong>Individual</strong>, the form will use Institution fields.
                      </div>
                    </div>

                    <!-- ✅ Institution Name (shown only if not Individual) -->
                    <div class="col-md-8" id="institutionWrap" style="<?= $isInstitutionLikeUI ? '' : 'display:none;' ?>">
                      <label class="form-label">Institution Name <span class="text-danger">*</span></label>
                      <input
                        type="text"
                        id="institution_name"
                        name="institution_name"
                        class="form-control"
                        value="<?= h((string)($member['institution_name'] ?? '')) ?>"
                        <?= $isInstitutionLikeUI ? 'required' : '' ?>
                      >
                      <div class="text-muted small mt-1">Required for School, Business & Industry, and Lipa Clergy.</div>
                    </div>

                    <!-- ✅ Individual fields (hidden when Institution-like) -->
                    <div id="individualFields" style="<?= $isInstitutionLikeUI ? 'display:none;' : '' ?>">
                      <div class="row g-3">
                        <div class="col-md-4">
                          <label class="form-label">Surname <span class="text-danger">*</span></label>
                          <input type="text" id="last_name" name="last_name" class="form-control"
                                 value="<?= h((string)($member['last_name'] ?? '')) ?>" <?= $isInstitutionLikeUI ? '' : 'required' ?>>
                        </div>

                        <div class="col-md-4">
                          <label class="form-label">First Name <span class="text-danger">*</span></label>
                          <input type="text" id="first_name" name="first_name" class="form-control"
                                 value="<?= h((string)($member['first_name'] ?? '')) ?>" <?= $isInstitutionLikeUI ? '' : 'required' ?>>
                        </div>

                        <div class="col-md-4">
                          <label class="form-label">Middle Name</label>
                          <input type="text" id="middle_name" name="middle_name" class="form-control"
                                 value="<?= h((string)($member['middle_name'] ?? '')) ?>">
                        </div>

                        <div class="col-md-4">
                          <label class="form-label">Civil Status <span class="text-danger">*</span></label>
                          <select id="civil_status" name="civil_status" class="form-select" <?= $isInstitutionLikeUI ? '' : 'required' ?>>
                            <option value="">Select</option>
                            <?php
                              $cs = (string)($member['civil_status'] ?? '');
                              $options = ['Single','Married','Widowed','Separated','Divorced'];
                              foreach ($options as $opt) {
                                  $sel = ($cs === $opt) ? 'selected' : '';
                                  echo '<option value="' . h($opt) . '" ' . $sel . '>' . h($opt) . '</option>';
                              }
                            ?>
                          </select>
                        </div>

                        <div class="col-md-4">
                          <label class="form-label">Nationality <span class="text-danger">*</span></label>
                          <input type="text" id="nationality" name="nationality" class="form-control"
                                 value="<?= h((string)($member['nationality'] ?? 'Filipino')) ?>" <?= $isInstitutionLikeUI ? '' : 'required' ?>>
                        </div>

                        <div class="col-md-4">
                          <label class="form-label">Sex <span class="text-danger">*</span></label>
                          <select id="sex" name="sex" class="form-select" <?= $isInstitutionLikeUI ? '' : 'required' ?>>
                            <option value="">Select</option>
                            <option value="Male" <?= ((string)($member['sex'] ?? '') === 'Male') ? 'selected' : '' ?>>Male</option>
                            <option value="Female" <?= ((string)($member['sex'] ?? '') === 'Female') ? 'selected' : '' ?>>Female</option>
                          </select>
                        </div>

                        <div class="col-md-6">
                          <label class="form-label">Birthday</label>
                          <input type="date" id="birthday" name="birthday" class="form-control" value="<?= h((string)$birthdayForInput) ?>">
                        </div>
                      </div>
                    </div>

                    <!-- ✅ Contact fields (email/phone):
                         - Individual: optional
                         - Institution-like: required -->
                    <div class="col-md-4">
                      <label class="form-label">Email Address <?= $isInstitutionLikeUI ? '<span class="text-danger">*</span>' : '' ?></label>
                      <input type="email" id="email" name="email" class="form-control"
                             value="<?= h((string)($member['email'] ?? '')) ?>" <?= $isInstitutionLikeUI ? 'required' : '' ?>>
                    </div>

                    <div class="col-md-4">
                      <label class="form-label">Phone Number <?= $isInstitutionLikeUI ? '<span class="text-danger">*</span>' : '' ?></label>
                      <input type="text" id="phone" name="phone" class="form-control"
                             value="<?= h((string)($member['phone'] ?? '')) ?>" <?= $isInstitutionLikeUI ? 'required' : '' ?>>
                    </div>

                    <div class="col-md-4">
                      <label class="form-label">Status <span class="text-danger">*</span></label>
                      <select name="status" class="form-select" required>
                        <option value="active" <?= ((string)($member['status'] ?? '') === 'active') ? 'selected' : '' ?>>Active</option>
                        <option value="inactive" <?= ((string)($member['status'] ?? '') === 'inactive') ? 'selected' : '' ?>>Inactive</option>
                      </select>
                    </div>

                  </div>
                </div>
              </div>

              <!-- SECTION: Address -->
              <div class="section">
                <div class="section-head">
                  <div class="section-title"><i class="fa fa-location-dot me-2"></i>Address</div>
                  <div class="section-sub text-muted">Province, City, and Barangay are required.</div>
                </div>

                <div class="section-body">
                  <div class="row g-3">
                    <div class="col-md-4">
                      <label class="form-label">Province <span class="text-danger">*</span></label>
                      <select id="province" name="province" class="form-select" required>
                        <option value="">Select Province</option>
                      </select>
                    </div>

                    <div class="col-md-4">
                      <label class="form-label">City / Municipality <span class="text-danger">*</span></label>
                      <select id="city" name="city" class="form-select" required disabled>
                        <option value="">Select City/Municipality</option>
                      </select>
                    </div>

                    <div class="col-md-4">
                      <label class="form-label">Barangay <span class="text-danger">*</span></label>
                      <select id="barangay" name="barangay" class="form-select" required disabled>
                        <option value="">Select Barangay</option>
                      </select>
                    </div>
                  </div>
                </div>
              </div>

              <!-- SECTION: Church (SHOW ONLY if Batangas) -->
              <div class="section" id="churchSection" style="<?= $isBatangasUI ? '' : 'display:none;' ?>">
                <div class="section-head">
                  <div class="section-title"><i class="fa fa-church me-2"></i>Church Details</div>
                  <div class="section-sub text-muted">Required only if Province is Batangas.</div>
                </div>

                <div class="section-body">
                  <div class="row g-3">
                    <div class="col-md-6">
                      <label class="form-label">Vicariate <span class="text-danger">*</span></label>
                      <input type="text" id="vicariateInput" name="vicariate" class="form-control"
                             value="<?= h((string)($member['vicariate'] ?? '')) ?>" <?= $isBatangasUI ? 'required' : '' ?>>
                    </div>

                    <div class="col-md-6">
                      <label class="form-label">Parish <span class="text-danger">*</span></label>
                      <input type="text" id="parishInput" name="parish" class="form-control"
                             value="<?= h((string)($member['parish'] ?? '')) ?>" <?= $isBatangasUI ? 'required' : '' ?>>
                    </div>
                  </div>
                </div>
              </div>

              <!-- SECTION: Valid ID -->
              <div class="section">
                <div class="section-head">
                  <div class="section-title"><i class="fa fa-id-card me-2"></i>Valid ID</div>
                  <div class="section-sub text-muted">Replace the existing file if needed (JPG/PNG/PDF, max 5MB).</div>
                </div>

                <div class="section-body">
                  <div class="row g-3">
                    <div class="col-12">
                      <label class="form-label">Current File</label>
                      <div class="d-flex align-items-center gap-2 flex-wrap">
                        <?php if (!empty($member['valid_id_path'])): ?>
                          <a class="btn btn-outline-primary btn-sm" target="_blank" rel="noopener"
                             href="<?= h(BASE_URL) ?>/<?= h((string)$member['valid_id_path']) ?>">
                            <i class="fa fa-id-card me-1"></i> View Current
                          </a>
                          <span class="text-muted small"><?= h((string)$member['valid_id_path']) ?></span>
                        <?php else: ?>
                          <span class="text-muted">No ID uploaded.</span>
                        <?php endif; ?>
                      </div>

                      <label class="form-label mt-3">Upload New File</label>
                      <input type="file" name="valid_id" class="form-control" accept=".jpg,.jpeg,.png,.pdf">
                      <div class="help small text-muted mt-1">If you upload a new file, it will replace the current ID.</div>
                    </div>
                  </div>
                </div>
              </div>

              <!-- ACTIONS -->
              <div class="actions-bar">
                <div class="actions-inner">
                  <button type="submit" class="btn btn-primary">
                    <i class="fa fa-save me-1"></i> Update Member
                  </button>
                  <a href="<?= h(BASE_URL) ?>/members/list_members.php" class="btn btn-outline-secondary">
                    Cancel
                  </a>
                </div>
              </div>

            </div><!-- /form-sections -->
          </form>
        </div>
      </div>

    </div><!-- /edit-shell -->
  </div><!-- /container -->
</div><!-- /page -->

<script>
document.addEventListener("DOMContentLoaded", function () {
    const memberTypeSelect = document.getElementById("member_type");

    const institutionWrap = document.getElementById("institutionWrap");
    const institutionInput = document.getElementById("institution_name");

    const individualFields = document.getElementById("individualFields");

    const lastName = document.getElementById("last_name");
    const firstName = document.getElementById("first_name");
    const civilStatus = document.getElementById("civil_status");
    const nationality = document.getElementById("nationality");
    const sex = document.getElementById("sex");

    const email = document.getElementById("email");
    const phone = document.getElementById("phone");

    // Address
    const provinceSelect = document.getElementById("province");
    const citySelect = document.getElementById("city");
    const barangaySelect = document.getElementById("barangay");

    // Church controls
    const churchSection = document.getElementById("churchSection");
    const vicInput = document.getElementById("vicariateInput");
    const parInput = document.getElementById("parishInput");

    const savedProvince = <?= json_encode(trim((string)($member['province'] ?? ''))) ?>;
    const savedCity = <?= json_encode(trim((string)($member['city'] ?? ''))) ?>;
    const savedBarangay = <?= json_encode(trim((string)($member['barangay'] ?? ''))) ?>;

    function isInstitutionLike(type){
        return String(type || '').trim() !== 'Individual';
    }

    function applyMemberTypeUI(){
        const type = memberTypeSelect ? memberTypeSelect.value : '';
        const inst = isInstitutionLike(type);

        // Institution Name show/hide + required
        if (institutionWrap) institutionWrap.style.display = inst ? '' : 'none';
        if (institutionInput) institutionInput.required = inst;

        // Individual fields show/hide + required
        if (individualFields) individualFields.style.display = inst ? 'none' : '';
        if (lastName) lastName.required = !inst;
        if (firstName) firstName.required = !inst;
        if (civilStatus) civilStatus.required = !inst;
        if (nationality) nationality.required = !inst;
        if (sex) sex.required = !inst;

        // Contact fields required for institution
        if (email) email.required = inst;
        if (phone) phone.required = inst;

        // If switched to institution, clear individual inputs (UI only)
        if (inst) {
            if (lastName) lastName.value = '';
            if (firstName) firstName.value = '';
            const mn = document.getElementById("middle_name");
            if (mn) mn.value = '';
            if (civilStatus) civilStatus.value = '';
            if (nationality) nationality.value = '';
            if (sex) sex.value = '';
            const bday = document.getElementById("birthday");
            if (bday) bday.value = '';
        } else {
            // If switched to individual, clear institution name (UI only)
            if (institutionInput) institutionInput.value = '';
        }
    }

    function toggleChurch(provinceName){
        const isBatangas = (String(provinceName || '').trim().toLowerCase() === 'batangas');
        if (isBatangas) {
            if (churchSection) churchSection.style.display = '';
            if (vicInput) vicInput.required = true;
            if (parInput) parInput.required = true;
        } else {
            if (churchSection) churchSection.style.display = 'none';
            if (vicInput) { vicInput.required = false; vicInput.value = ''; }
            if (parInput) { parInput.required = false; parInput.value = ''; }
        }
    }

    // Address dropdowns
    fetch("https://psgc.gitlab.io/api/provinces/")
        .then(res => res.json())
        .then(data => {
            data.sort((a,b)=>a.name.localeCompare(b.name));
            data.forEach(p => {
                let opt = document.createElement("option");
                opt.value = p.name;
                opt.textContent = p.name;
                opt.dataset.code = p.code;
                if (p.name === savedProvince) opt.selected = true;
                provinceSelect.appendChild(opt);
            });

            toggleChurch(savedProvince);

            if (savedProvince) {
                const code = provinceSelect.options[provinceSelect.selectedIndex]?.dataset.code;
                if (code) loadCities(code);
            }
        });

    function loadCities(provinceCode) {
        fetch(`https://psgc.gitlab.io/api/provinces/${provinceCode}/cities-municipalities/`)
            .then(res => res.json())
            .then(data => {
                citySelect.innerHTML = '<option value="">Select City/Municipality</option>';
                data.sort((a,b)=>a.name.localeCompare(b.name));
                data.forEach(c => {
                    let opt = document.createElement("option");
                    opt.value = c.name;
                    opt.textContent = c.name;
                    opt.dataset.code = c.code;
                    if (c.name === savedCity) opt.selected = true;
                    citySelect.appendChild(opt);
                });
                citySelect.disabled = false;

                if (savedCity) {
                    const code = citySelect.options[citySelect.selectedIndex]?.dataset.code;
                    if (code) loadBarangays(code);
                }
            });
    }

    function loadBarangays(cityCode) {
        fetch(`https://psgc.gitlab.io/api/cities-municipalities/${cityCode}/barangays/`)
            .then(res => res.json())
            .then(data => {
                barangaySelect.innerHTML = '<option value="">Select Barangay</option>';
                data.sort((a,b)=>a.name.localeCompare(b.name));
                data.forEach(b => {
                    let opt = document.createElement("option");
                    opt.value = b.name;
                    opt.textContent = b.name;
                    if (b.name === savedBarangay) opt.selected = true;
                    barangaySelect.appendChild(opt);
                });
                barangaySelect.disabled = false;
            });
    }

    provinceSelect.addEventListener("change", function(){
        toggleChurch(this.value);

        citySelect.innerHTML = '<option value="">Select City/Municipality</option>';
        barangaySelect.innerHTML = '<option value="">Select Barangay</option>';
        citySelect.disabled = true;
        barangaySelect.disabled = true;

        const code = this.options[this.selectedIndex]?.dataset.code;
        if (code) loadCities(code);
    });

    citySelect.addEventListener("change", function(){
        barangaySelect.innerHTML = '<option value="">Select Barangay</option>';
        barangaySelect.disabled = true;
        const code = this.options[this.selectedIndex]?.dataset.code;
        if (code) loadBarangays(code);
    });

    // Member type behavior
    if (memberTypeSelect) {
        memberTypeSelect.addEventListener("change", applyMemberTypeUI);
        applyMemberTypeUI(); // initial
    }
});
</script>

<style>
/* -------------------------------------------------------
   FIX BIG GAP ABOVE (same approach as member_profile)
   ------------------------------------------------------- */
html, body{
  margin-top: 0 !important;
  padding-top: 0 !important;
}
main, .main, .content, .content-wrapper, .page-content, .container-fluid{
  margin-top: 0 !important;
  padding-top: 0 !important;
}

/* Page */
.edit-page{
  background: #f6f7fb;
  padding: 6px 0 22px !important;
}
.edit-container{ margin-top: 0 !important; }
.edit-shell{ display:flex; flex-direction:column; gap:14px; }

/* Hero */
.edit-hero{
  border-radius: 18px;
  overflow:hidden;
  border: 1px solid rgba(15,23,42,.10);
  background: linear-gradient(135deg, rgba(37,99,235,1), rgba(29,78,216,1));
  color:#fff;
}
.edit-hero .hero-inner{ padding: 16px 18px; }
.hero-top{
  display:flex;
  align-items:flex-start;
  justify-content:space-between;
  gap:12px;
  flex-wrap:wrap;
}
.kicker{ font-size:.85rem; opacity:.85; }
.title{
  font-weight: 900;
  letter-spacing: -0.02em;
  margin: 0;
}
.sub{ font-size:.92rem; opacity:.92; }
.dot{
  display:inline-block;
  width: 6px; height: 6px;
  border-radius: 999px;
  background: rgba(255,255,255,.7);
  margin: 0 10px;
  transform: translateY(-1px);
}
.hero-actions .btn{ border-radius: 12px; }

/* Alert inside hero */
.alert-wrap{ margin-top: 12px; }
.alert{ border-radius: 14px; }

/* Form card */
.form-card{
  border-radius: 18px;
  overflow:hidden;
  border: 1px solid rgba(15,23,42,.10);
}
.form-sections{
  padding: 14px;
  display:flex;
  flex-direction:column;
  gap: 12px;
}

/* Sections */
.section{
  background: #fff;
  border: 1px solid rgba(15,23,42,.08);
  border-radius: 16px;
  overflow:hidden;
}
.section-head{
  padding: 12px 14px;
  background: rgba(15,23,42,.02);
  border-bottom: 1px solid rgba(15,23,42,.06);
}
.section-title{
  font-weight: 900;
  color: rgba(15,23,42,.88);
  display:flex;
  align-items:center;
}
.section-sub{ font-size:.86rem; margin-top: 2px; }
.section-body{ padding: 14px; }

/* Inputs */
.form-label{ font-weight: 700; color: rgba(15,23,42,.78); }
.form-control, .form-select{
  height: 44px;
  border-radius: 12px;
  border: 1px solid rgba(15,23,42,.12);
  box-shadow: none !important;
}
.form-control:focus, .form-select:focus{
  border-color: rgba(37, 99, 235, .45);
  box-shadow: 0 0 0 .25rem rgba(37, 99, 235, .12) !important;
}
input[type="file"].form-control{
  height: auto;
  padding: 10px 12px;
}
.help{ line-height: 1.25; }

/* Actions bar */
.actions-bar{
  padding: 12px 14px;
  background: rgba(15,23,42,.02);
  border: 1px solid rgba(15,23,42,.08);
  border-radius: 16px;
}
.actions-inner{
  display:flex;
  gap:10px;
  flex-wrap:wrap;
}
.actions-inner .btn{
  border-radius: 12px;
  height: 44px;
  display:inline-flex;
  align-items:center;
}

/* Responsive */
@media (max-width: 992px){
  .actions-inner .btn{ width: 100%; justify-content:center; }
}
</style>

<?php include __DIR__ . '/../includes/footer.php'; ?>