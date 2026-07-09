<?php
ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);

session_start();
require_once __DIR__ . "/../config.php";
checkLogin();

$redirect = BASE_URL . "/donation/list_donation.php";

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
  header("Location: {$redirect}");
  exit;
}

$member_id = isset($_POST['member_id']) ? (int)$_POST['member_id'] : 0;

$donation_particulars = trim($_POST['donation_particulars'] ?? '');
$payment_received_particulars = trim($_POST['payment_received_particulars'] ?? '');

$transaction_no = trim($_POST['transaction_no'] ?? '');
$notes = trim($_POST['notes'] ?? '');

$amount = isset($_POST['amount']) ? (float)$_POST['amount'] : 0;
$mode_of_payment = trim($_POST['mode_of_payment'] ?? '');

if (
  $member_id <= 0 ||
  ($donation_particulars === '' && $payment_received_particulars === '') ||
  $mode_of_payment === '' ||
  $amount <= 0
) {
  $_SESSION['error'] = "Please fill in all required donation fields.";
  header("Location: {$redirect}");
  exit;
}

if ($donation_particulars === '') $donation_particulars = null;
if ($payment_received_particulars === '') $payment_received_particulars = null;
if ($transaction_no === '') $transaction_no = null;
if ($notes === '') $notes = null;

$chk = $conn->prepare("SELECT id FROM members WHERE id = ? LIMIT 1");
if (!$chk) {
  $_SESSION['error'] = "Database error: failed to validate member.";
  header("Location: {$redirect}");
  exit;
}

$chk->bind_param("i", $member_id);
$chk->execute();
$chkRes = $chk->get_result();
$exists = $chkRes && $chkRes->num_rows > 0;
$chk->close();

if (!$exists) {
  $_SESSION['error'] = "Selected member not found.";
  header("Location: {$redirect}");
  exit;
}

$sql = "
INSERT INTO donations
(member_id, donation_particulars, payment_received_particulars, amount, mode_of_payment, transaction_no, notes, created_at)
VALUES (?, ?, ?, ?, ?, ?, ?, NOW())
";

$stmt = $conn->prepare($sql);
if (!$stmt) {
  $_SESSION['error'] = "Database error: failed to prepare insert.";
  header("Location: {$redirect}");
  exit;
}

$stmt->bind_param(
  "issdsss",
  $member_id,
  $donation_particulars,
  $payment_received_particulars,
  $amount,
  $mode_of_payment,
  $transaction_no,
  $notes
);

$ok = $stmt->execute();
$stmt->close();

if ($ok) {
  $_SESSION['success'] = "Donation recorded successfully.";
} else {
  $_SESSION['error'] = "Failed to save donation. Please try again.";
}

header("Location: {$redirect}");
exit;