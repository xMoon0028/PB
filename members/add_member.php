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

if (!isset($_SESSION['user_id'])) {
    header("Location: " . BASE_URL . "/auth/login.php");
    exit();
}

function redirect_with_error(string $msg): void {
    header("Location: " . BASE_URL . "/members/list_members.php?error=" . urlencode($msg) . "&open_modal=add_member");
    exit();
}

function redirect_success(string $msg): void {
    header("Location: " . BASE_URL . "/members/list_members.php?success=" . urlencode($msg));
    exit();
}

function post_str(string $key, string $default = ''): string {
    return trim((string)($_POST[$key] ?? $default));
}

function clean_spaces(string $value): string {
    return preg_replace('/\s+/', ' ', trim($value)) ?? trim($value);
}

function upload_error_message(int $code): string {
    return match ($code) {
        UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE => 'Valid ID file is too large. Maximum size is 5MB.',
        UPLOAD_ERR_PARTIAL => 'Valid ID was only partially uploaded. Please try again.',
        UPLOAD_ERR_NO_FILE => 'Valid ID upload is required.',
        UPLOAD_ERR_NO_TMP_DIR => 'Server upload error: missing temporary folder.',
        UPLOAD_ERR_CANT_WRITE => 'Server upload error: failed to write file.',
        UPLOAD_ERR_EXTENSION => 'Server upload error: upload blocked by extension.',
        default => 'Valid ID upload failed. Please try again.',
    };
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header("Location: " . BASE_URL . "/members/list_members.php");
    exit();
}

$MEMBER_TYPES = [
    'Individual',
    'Institution',
];

$member_type = clean_spaces(post_str('member_type'));

$institution_name = clean_spaces(post_str('institution_name'));

$last_name    = clean_spaces(post_str('last_name'));
$first_name   = clean_spaces(post_str('first_name'));
$middle_name  = clean_spaces(post_str('middle_name'));
$civil_status = clean_spaces(post_str('civil_status'));
$nationality  = clean_spaces(post_str('nationality'));
$birthday     = post_str('birthday');
$sex          = clean_spaces(post_str('sex'));

$email    = clean_spaces(post_str('email'));
$phone    = clean_spaces(post_str('phone'));
$province = clean_spaces(post_str('province'));
$city     = clean_spaces(post_str('city'));
$barangay = clean_spaces(post_str('barangay'));

$vicariate = clean_spaces(post_str('vicariate'));
$parish    = clean_spaces(post_str('parish'));

$status = 'active';

if ($member_type === '') {
    redirect_with_error('Member Type is required.');
}

if (!in_array($member_type, $MEMBER_TYPES, true)) {
    redirect_with_error('Invalid Member Type selected.');
}

$isIndividual = ($member_type === 'Individual');
$isInstitution = ($member_type === 'Institution');

if ($province === '' || $city === '' || $barangay === '') {
    redirect_with_error('Complete address is required.');
}

if ($isInstitution) {
    if ($institution_name === '') {
        redirect_with_error('Institution Name is required.');
    }

    if ($email === '') {
        redirect_with_error('Email is required for Institution.');
    }

    if ($phone === '') {
        redirect_with_error('Phone is required for Institution.');
    }

    $last_name = '';
    $first_name = '';
    $middle_name = '';
    $civil_status = '';
    $nationality = '';
    $birthday = '';
    $sex = '';
}

if ($isIndividual) {
    if ($last_name === '' || $first_name === '') {
        redirect_with_error('Surname and First Name are required.');
    }

    if ($civil_status === '') {
        redirect_with_error('Civil Status is required.');
    }

    if ($nationality === '') {
        redirect_with_error('Nationality is required.');
    }

    if ($sex === '') {
        redirect_with_error('Sex is required.');
    }

    $institution_name = '';
}

if ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
    redirect_with_error('Invalid email address.');
}

$isBatangas = (strtolower(trim($province)) === 'batangas');

if ($isBatangas) {
    if ($vicariate === '' || $parish === '') {
        redirect_with_error('Vicariate and Parish are required if Province is Batangas.');
    }
} else {
    $vicariate = '';
    $parish = '';
}

$birthday_db = null;

if ($birthday !== '') {
    $dt = DateTime::createFromFormat('Y-m-d', $birthday);
    $errs = DateTime::getLastErrors();

    $warningCount = is_array($errs) ? (int)($errs['warning_count'] ?? 0) : 0;
    $errorCount = is_array($errs) ? (int)($errs['error_count'] ?? 0) : 0;

    if (!$dt || $warningCount > 0 || $errorCount > 0 || $dt->format('Y-m-d') !== $birthday) {
        redirect_with_error('Invalid birthday format.');
    }

    $birthday_db = $dt->format('Y-m-d');
}

/*
|--------------------------------------------------------------------------
| Duplicate check
|--------------------------------------------------------------------------
*/
if ($isIndividual) {
    if ($birthday_db !== null) {
        $dup = $conn->prepare("
            SELECT id
            FROM members
            WHERE member_type = ?
              AND LOWER(TRIM(first_name)) = LOWER(TRIM(?))
              AND LOWER(TRIM(last_name)) = LOWER(TRIM(?))
              AND birthday = ?
            LIMIT 1
        ");

        if (!$dup) {
            redirect_with_error('System error: duplicate check failed.');
        }

        $dup->bind_param('ssss', $member_type, $first_name, $last_name, $birthday_db);
    } else {
        $dup = $conn->prepare("
            SELECT id
            FROM members
            WHERE member_type = ?
              AND LOWER(TRIM(first_name)) = LOWER(TRIM(?))
              AND LOWER(TRIM(last_name)) = LOWER(TRIM(?))
            LIMIT 1
        ");

        if (!$dup) {
            redirect_with_error('System error: duplicate check failed.');
        }

        $dup->bind_param('sss', $member_type, $first_name, $last_name);
    }

    $dup->execute();
    $dupRes = $dup->get_result();

    if ($dupRes && $dupRes->num_rows > 0) {
        $dup->close();
        redirect_with_error('Member already exists.');
    }

    $dup->close();
}

if ($isInstitution) {
    $dup = $conn->prepare("
        SELECT id
        FROM members
        WHERE member_type = ?
          AND LOWER(TRIM(institution_name)) = LOWER(TRIM(?))
        LIMIT 1
    ");

    if (!$dup) {
        redirect_with_error('System error: duplicate check failed.');
    }

    $dup->bind_param('ss', $member_type, $institution_name);
    $dup->execute();
    $dupRes = $dup->get_result();

    if ($dupRes && $dupRes->num_rows > 0) {
        $dup->close();
        redirect_with_error('Institution already exists.');
    }

    $dup->close();
}

/*
|--------------------------------------------------------------------------
| Valid ID upload
|--------------------------------------------------------------------------
*/
if (!isset($_FILES['valid_id']) || !is_array($_FILES['valid_id'])) {
    redirect_with_error('Valid ID upload is required.');
}

$uploadError = (int)($_FILES['valid_id']['error'] ?? UPLOAD_ERR_NO_FILE);

if ($uploadError !== UPLOAD_ERR_OK) {
    redirect_with_error(upload_error_message($uploadError));
}

$allowedExt  = ['jpg', 'jpeg', 'png', 'pdf'];
$allowedMime = ['image/jpeg', 'image/png', 'application/pdf'];
$maxSize     = 5 * 1024 * 1024;

$tmpName  = (string)($_FILES['valid_id']['tmp_name'] ?? '');
$origName = (string)($_FILES['valid_id']['name'] ?? '');
$fileSize = (int)($_FILES['valid_id']['size'] ?? 0);

if ($tmpName === '' || !is_uploaded_file($tmpName)) {
    redirect_with_error('Upload validation failed. Please upload the Valid ID again.');
}

$ext = strtolower(pathinfo($origName, PATHINFO_EXTENSION));

if (!in_array($ext, $allowedExt, true)) {
    redirect_with_error('Invalid file type. Allowed: JPG, JPEG, PNG, PDF.');
}

if ($fileSize <= 0 || $fileSize > $maxSize) {
    redirect_with_error('File size must be under 5MB.');
}

$finfo = new finfo(FILEINFO_MIME_TYPE);
$mime = $finfo->file($tmpName) ?: '';

if (!in_array($mime, $allowedMime, true)) {
    redirect_with_error('Invalid file content type. Please upload a real JPG, PNG, or PDF file.');
}

$projectRoot = realpath(__DIR__ . '/..');

if ($projectRoot === false) {
    redirect_with_error('Upload path error.');
}

$uploadDirAbs = $projectRoot . DIRECTORY_SEPARATOR . 'uploads' . DIRECTORY_SEPARATOR . 'valid_ids';

if (!is_dir($uploadDirAbs)) {
    if (!mkdir($uploadDirAbs, 0775, true) && !is_dir($uploadDirAbs)) {
        redirect_with_error('Failed to create upload folder: uploads/valid_ids');
    }
}

if (!is_writable($uploadDirAbs)) {
    redirect_with_error('Upload folder is not writable: uploads/valid_ids');
}

$baseLabel = $isInstitution ? $institution_name : ($last_name . '_' . $first_name);
$safeBase = preg_replace('/[^a-zA-Z0-9_\-]/', '_', strtolower($member_type . '_' . $baseLabel));
$safeBase = trim((string)$safeBase, '_');

if ($safeBase === '') {
    $safeBase = 'member';
}

try {
    $unique = date('Ymd_His') . '_' . bin2hex(random_bytes(4));
} catch (Throwable $e) {
    $unique = date('Ymd_His') . '_' . uniqid('', true);
    $unique = preg_replace('/[^a-zA-Z0-9_\-]/', '_', $unique) ?: date('Ymd_His');
}

$newFileName = $safeBase . '_' . $unique . '.' . $ext;
$destAbs = $uploadDirAbs . DIRECTORY_SEPARATOR . $newFileName;

if (!move_uploaded_file($tmpName, $destAbs)) {
    redirect_with_error('Failed to upload Valid ID.');
}

$valid_id_path = 'uploads/valid_ids/' . $newFileName;

/*
|--------------------------------------------------------------------------
| Insert member
|--------------------------------------------------------------------------
*/
$stmt = $conn->prepare("
    INSERT INTO members
    (
        member_type,
        institution_name,
        last_name,
        first_name,
        middle_name,
        email,
        phone,
        province,
        city,
        barangay,
        civil_status,
        nationality,
        birthday,
        sex,
        vicariate,
        parish,
        status,
        valid_id_path,
        created_at
    )
    VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NOW())
");

if (!$stmt) {
    @unlink($destAbs);
    redirect_with_error('System error: prepare insert failed. ' . $conn->error);
}

$stmt->bind_param(
    'ssssssssssssssssss',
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
    $birthday_db,
    $sex,
    $vicariate,
    $parish,
    $status,
    $valid_id_path
);

if (!$stmt->execute()) {
    @unlink($destAbs);
    redirect_with_error('Insert failed: ' . $stmt->error);
}

$newMemberId = (int)$stmt->insert_id;
$stmt->close();

/*
|--------------------------------------------------------------------------
| Log action
|--------------------------------------------------------------------------
*/
try {
    $logger = new AutoLogger($conn, (int)$_SESSION['user_id']);

    $who = $isInstitution
        ? $institution_name
        : trim($first_name . ' ' . $last_name);

    $desc = "Added new member: ID {$newMemberId} ({$member_type}) {$who}";

    if (method_exists($logger, 'logEvent')) {
        $logger->logEvent('ADD', 'Members', $desc);
    } elseif (method_exists($logger, 'log')) {
        $logger->log('ADD', 'Members', (string)$newMemberId, $desc);
    }
} catch (Throwable $e) {
    error_log('AutoLogger failed: ' . $e->getMessage());
}

$conn->close();

redirect_success('Member added successfully! ID: ' . $newMemberId);
