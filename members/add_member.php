<?php
// members/add_member.php

declare(strict_types=1);

ini_set('display_errors', '1');
ini_set('display_startup_errors', '1');
error_reporting(E_ALL);

session_start();

require_once __DIR__ . "/../config.php";
require_once __DIR__ . "/../includes/AutoLogger.php";

checkLogin();

// Must be logged in
if (!isset($_SESSION['user_id'])) {
    header("Location: " . BASE_URL . "/auth/login.php");
    exit();
}

/**
 * Redirect helpers
 */
function redirect_with_error(string $msg): void {
    header("Location: " . BASE_URL . "/members/list_members.php?error=" . urlencode($msg) . "&open_modal=add_member");
    exit();
}
function redirect_success(string $msg): void {
    header("Location: " . BASE_URL . "/members/list_members.php?success=" . urlencode($msg));
    exit();
}

/**
 * Safe string getter
 */
function post_str(string $key, string $default = ''): string {
    return trim((string)($_POST[$key] ?? $default));
}

if ($_SERVER["REQUEST_METHOD"] !== "POST") {
    header("Location: " . BASE_URL . "/members/list_members.php");
    exit();
}

// ======================
// Member Type options
// Keep these in sync with your UI select
// ======================
$MEMBER_TYPES = [
    "Individual",
    "School",
    "Business & Industry",
    "Lipa Clergy and Religious Congregation"
];

// ======================
// Collect Member Info
// ======================
$member_type      = post_str('member_type');

// ✅ New column
$institution_name = post_str('institution_name');

// Individual fields
$last_name    = post_str('last_name');
$first_name   = post_str('first_name');
$middle_name  = post_str('middle_name');
$civil_status = post_str('civil_status');
$nationality  = post_str('nationality');
$birthday     = post_str('birthday'); // may be empty
$sex          = post_str('sex');

// Common/contact/address fields (Institution requires email+phone+address)
$email        = post_str('email');
$phone        = post_str('phone');
$province     = post_str('province');
$city         = post_str('city');
$barangay     = post_str('barangay');

// Church fields
$vicariate    = post_str('vicariate');
$parish       = post_str('parish');

// ✅ FORCE DEFAULT STATUS (do not take from POST)
$status = 'active';

// ======================
// Validation: Member Type
// ======================
if ($member_type === '') {
    redirect_with_error("Member Type is required.");
}
if (!in_array($member_type, $MEMBER_TYPES, true)) {
    redirect_with_error("Invalid Member Type selected.");
}

// ✅ Treat anything NOT Individual as "Institution-like"
$isIndividual = ($member_type === 'Individual');
$isInstitutionLike = !$isIndividual;

// ======================
// Validation: Address (always required)
// ======================
if ($province === '' || $city === '' || $barangay === '') {
    redirect_with_error("Complete address is required (Province, City, Barangay).");
}

// ======================
// Validation: Institution rules
// ======================
if ($isInstitutionLike) {
    if ($institution_name === '') {
        redirect_with_error("Institution Name is required for this Member Type.");
    }
    if ($email === '') {
        redirect_with_error("Email is required for this Member Type.");
    }
    if ($phone === '') {
        redirect_with_error("Phone is required for this Member Type.");
    }

    // For Institution-like: clear individual-only fields (so they won't be saved)
    $last_name = '';
    $first_name = '';
    $middle_name = '';
    $civil_status = '';
    $nationality = '';
    $sex = '';
    $birthday = '';
}

// ======================
// Validation: Individual rules
// ======================
if ($isIndividual) {
    if ($last_name === '' || $first_name === '') {
        redirect_with_error("Surname and First Name are required.");
    }
    if ($civil_status === '') {
        redirect_with_error("Civil Status is required.");
    }
    if ($nationality === '') {
        redirect_with_error("Nationality is required.");
    }
    if ($sex === '') {
        redirect_with_error("Sex is required.");
    }

    // For Individual: institution_name should not be saved
    $institution_name = '';
}

// Validate email if provided (or required)
if ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
    redirect_with_error("Invalid email address.");
}

// ✅ Vicariate/Parish required ONLY if Province is Batangas
$isBatangas = (mb_strtolower(trim($province)) === 'batangas');
if ($isBatangas) {
    if ($vicariate === '' || $parish === '') {
        redirect_with_error("Vicariate and Parish are required if Province is Batangas.");
    }
} else {
    $vicariate = '';
    $parish = '';
}

// Normalize birthday
// If empty => store NULL rather than empty string
$birthday_db = null;
if ($birthday !== '') {
    $dt = DateTime::createFromFormat('Y-m-d', $birthday);
    $errs = DateTime::getLastErrors();
    if (!$dt || ($errs['warning_count'] ?? 0) > 0 || ($errs['error_count'] ?? 0) > 0) {
        redirect_with_error("Invalid birthday format.");
    }
    $birthday_db = $dt->format('Y-m-d');
}

// ======================
// Duplicate check
// Individual: same type + name + birthday
// Institution-like: same type + institution_name
// ======================
if ($isIndividual && $birthday_db !== null) {
    $dup = $conn->prepare("
        SELECT id
        FROM members
        WHERE LOWER(TRIM(first_name)) = LOWER(TRIM(?))
          AND LOWER(TRIM(last_name))  = LOWER(TRIM(?))
          AND member_type = ?
          AND birthday = ?
        LIMIT 1
    ");
    if (!$dup) {
        redirect_with_error("System error (duplicate check).");
    }

    $dup->bind_param("ssss", $first_name, $last_name, $member_type, $birthday_db);
    $dup->execute();
    $dupRes = $dup->get_result();

    if ($dupRes && $dupRes->num_rows > 0) {
        $dup->close();
        redirect_with_error("Member already exists (same name, birthday, and member type).");
    }
    $dup->close();
}

if ($isInstitutionLike) {
    $dup = $conn->prepare("
        SELECT id
        FROM members
        WHERE member_type = ?
          AND LOWER(TRIM(institution_name)) = LOWER(TRIM(?))
        LIMIT 1
    ");
    if (!$dup) {
        redirect_with_error("System error (duplicate check).");
    }

    $dup->bind_param("ss", $member_type, $institution_name);
    $dup->execute();
    $dupRes = $dup->get_result();

    if ($dupRes && $dupRes->num_rows > 0) {
        $dup->close();
        redirect_with_error("Institution already exists for this Member Type.");
    }
    $dup->close();
}

// ======================
// Handle Valid ID Upload (hardened)
// ======================
if (!isset($_FILES['valid_id']) || !is_array($_FILES['valid_id'])) {
    redirect_with_error("Valid ID upload is required.");
}
if (($_FILES['valid_id']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
    redirect_with_error("Valid ID upload is required.");
}

$allowedExt  = ['jpg', 'jpeg', 'png', 'pdf'];
$allowedMime = ['image/jpeg', 'image/png', 'application/pdf'];
$maxSize     = 5 * 1024 * 1024; // 5MB

$tmpName  = (string)($_FILES['valid_id']['tmp_name'] ?? '');
$origName = (string)($_FILES['valid_id']['name'] ?? '');
$fileSize = (int)($_FILES['valid_id']['size'] ?? 0);

if ($tmpName === '' || !is_uploaded_file($tmpName)) {
    redirect_with_error("Upload validation failed.");
}

$ext = strtolower(pathinfo($origName, PATHINFO_EXTENSION));
if (!in_array($ext, $allowedExt, true)) {
    redirect_with_error("Invalid file type. Allowed: JPG, PNG, PDF.");
}
if ($fileSize <= 0 || $fileSize > $maxSize) {
    redirect_with_error("File size must be under 5MB.");
}

// MIME check (best effort)
$finfo = new finfo(FILEINFO_MIME_TYPE);
$mime  = $finfo->file($tmpName) ?: '';
if ($mime !== '' && !in_array($mime, $allowedMime, true)) {
    redirect_with_error("Invalid file content type.");
}

// Create upload folder if not exists
$projectRoot = realpath(__DIR__ . "/..");
if ($projectRoot === false) {
    redirect_with_error("Upload path error.");
}

$uploadDirAbs = $projectRoot . DIRECTORY_SEPARATOR . "uploads" . DIRECTORY_SEPARATOR . "valid_ids";
if (!is_dir($uploadDirAbs)) {
    @mkdir($uploadDirAbs, 0775, true);
}
if (!is_dir($uploadDirAbs) || !is_writable($uploadDirAbs)) {
    redirect_with_error("Upload folder is not writable: uploads/valid_ids");
}

// Build safe filename
$baseLabel = $isInstitutionLike ? $institution_name : ($last_name . "_" . $first_name);
$safeBase = preg_replace('/[^a-zA-Z0-9_\-]/', '_', strtolower($member_type . "_" . $baseLabel));
$safeBase = trim((string)$safeBase, '_');
if ($safeBase === '') {
    $safeBase = 'member';
}

$unique = date("Ymd_His") . "_" . bin2hex(random_bytes(4));
$newFileName = $safeBase . "_" . $unique . "." . $ext;

$destAbs = $uploadDirAbs . DIRECTORY_SEPARATOR . $newFileName;

// Move file
if (!move_uploaded_file($tmpName, $destAbs)) {
    redirect_with_error("Failed to upload Valid ID.");
}

// Save relative path (for links)
$valid_id_path = "uploads/valid_ids/" . $newFileName;

// ======================
// Insert Member (✅ includes institution_name)
// status is forced to 'active'
// ======================
$stmt = $conn->prepare("
    INSERT INTO members
    (member_type, institution_name, last_name, first_name, middle_name, email, phone, province, city, barangay, civil_status, nationality, birthday, sex, vicariate, parish, status, valid_id_path, created_at)
    VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NOW())
");

if (!$stmt) {
    @unlink($destAbs);
    redirect_with_error("System error (prepare insert).");
}

$stmt->bind_param(
    "ssssssssssssssssss",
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
    $birthday_db,     // can be null
    $sex,
    $vicariate,       // blank if not Batangas
    $parish,          // blank if not Batangas
    $status,          // always active
    $valid_id_path
);

if (!$stmt->execute()) {
    @unlink($destAbs);
    redirect_with_error("Insert failed: " . $stmt->error);
}

$newMemberId = (int)$stmt->insert_id;
$stmt->close();

// ======================
// Log action
// ======================
try {
    $logger = new AutoLogger($conn, (int)$_SESSION['user_id']);

    $who = $isInstitutionLike
        ? $institution_name
        : trim($first_name . " " . $last_name);

    $desc = "Added new member: ID {$newMemberId} ({$member_type}) {$who}";

    if (method_exists($logger, 'logEvent')) {
        $logger->logEvent("ADD", "Members", $desc);
    } elseif (method_exists($logger, 'log')) {
        $logger->log("ADD", "Members", (string)$newMemberId, $desc);
    }
} catch (Throwable $e) {
    error_log("AutoLogger failed: " . $e->getMessage());
}

$conn->close();

redirect_success("Member added successfully! ID: " . $newMemberId);