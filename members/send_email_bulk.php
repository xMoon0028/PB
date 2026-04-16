<?php
// members/send_email_bulk.php

ini_set('display_errors', 1);
error_reporting(E_ALL);

session_start();
require_once __DIR__ . "/../config.php";
checkLogin();

require_once __DIR__ . "/bulk_filter_builder.php";

// PHPMailer (composer)
require_once __DIR__ . "/../vendor/autoload.php";
use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\Exception;

function parseIds(string $csv): array {
    $ids = array_filter(array_map('trim', explode(',', $csv)));
    $ids = array_map('intval', $ids);
    $ids = array_values(array_filter($ids, fn($x)=>$x>0));
    return array_values(array_unique($ids));
}

$scope   = $_POST['scope'] ?? 'selected';
$subject = trim((string)($_POST['subject'] ?? ''));
$message = trim((string)($_POST['message'] ?? ''));
$ids     = parseIds((string)($_POST['member_ids'] ?? ''));
$filters_qs = (string)($_POST['filters_qs'] ?? '');

if ($subject === '' || $message === '') {
    die("Subject and message are required.");
}

$emails = [];

if ($scope === 'filtered') {
    parse_str($filters_qs, $GET2);

    $params = [];
    $types  = "";
    $whereSql = buildMembersWhereFromArray($GET2, $params, $types);

    // Safety: block sending if no filter at all (optional but recommended)
    if ($whereSql === '') {
        die("Please apply a filter first before sending to ALL members.");
    }

    $sql = "SELECT m.email FROM members m $whereSql AND m.email IS NOT NULL AND m.email<>''";

    $stmt = $conn->prepare($sql);
    if (!$stmt) die("Prepare failed: ".$conn->error);

    if (!empty($params)) $stmt->bind_param($types, ...$params);

    $stmt->execute();
    $res = $stmt->get_result();
    while($r = $res->fetch_assoc()){
        $e = trim((string)$r['email']);
        if ($e !== '') $emails[] = $e;
    }
    $stmt->close();
} else {
    if (count($ids) === 0) die("No selected members.");

    $ph = implode(',', array_fill(0, count($ids), '?'));
    $types = str_repeat('i', count($ids));

    $sql = "SELECT email FROM members WHERE id IN ($ph) AND email IS NOT NULL AND email<>''";
    $stmt = $conn->prepare($sql);
    if (!$stmt) die("Prepare failed: ".$conn->error);

    $stmt->bind_param($types, ...$ids);
    $stmt->execute();
    $res = $stmt->get_result();
    while($r = $res->fetch_assoc()){
        $e = trim((string)$r['email']);
        if ($e !== '') $emails[] = $e;
    }
    $stmt->close();
}

$emails = array_values(array_unique($emails));
if (!$emails) die("No emails found for recipients.");

$mail = new PHPMailer(true);

try {
    // You must define these in config.php
    // SMTP_HOST, SMTP_USER, SMTP_PASS, SMTP_PORT, SMTP_FROM_EMAIL, SMTP_FROM_NAME

    $mail->isSMTP();
    $mail->Host = SMTP_HOST;
    $mail->SMTPAuth = true;
    $mail->Username = SMTP_USER;
    $mail->Password = SMTP_PASS;
    $mail->SMTPSecure = PHPMailer::ENCRYPTION_STARTTLS;
    $mail->Port = SMTP_PORT;

    $mail->setFrom(SMTP_FROM_EMAIL, SMTP_FROM_NAME);
    $mail->Subject = $subject;
    $mail->Body = $message;

    $sent = 0;

    // Send one-by-one (simple + safer)
    foreach($emails as $to){
        $mail->clearAddresses();
        $mail->addAddress($to);
        if ($mail->send()) $sent++;
    }

    header("Location: ".BASE_URL."/members/member_list.php?". $filters_qs . "&sent_email=" . (int)$sent);
    exit();
} catch (Exception $e) {
    die("Email error: " . $mail->ErrorInfo);
}
