<?php
// members/send_sms_bulk.php

ini_set('display_errors', 1);
error_reporting(E_ALL);

session_start();
require_once __DIR__ . "/../config.php";
checkLogin();

require_once __DIR__ . "/bulk_filter_builder.php";

function parseIds(string $csv): array {
    $ids = array_filter(array_map('trim', explode(',', $csv)));
    $ids = array_map('intval', $ids);
    $ids = array_values(array_filter($ids, fn($x)=>$x>0));
    return array_values(array_unique($ids));
}

// TODO: Replace this with your SMS provider logic
function sendSms(string $phone, string $message): bool {
    // Example:
    // - call API using curl
    // - return true if success, false if fail
    return true;
}

$scope   = $_POST['scope'] ?? 'selected';
$message = trim((string)($_POST['message'] ?? ''));
$ids     = parseIds((string)($_POST['member_ids'] ?? ''));
$filters_qs = (string)($_POST['filters_qs'] ?? '');

if ($message === '') die("Message is required.");

$phones = [];

if ($scope === 'filtered') {
    parse_str($filters_qs, $GET2);

    $params = [];
    $types  = "";
    $whereSql = buildMembersWhereFromArray($GET2, $params, $types);

    // Safety: block sending if no filter at all
    if ($whereSql === '') {
        die("Please apply a filter first before sending to ALL members.");
    }

    $sql = "SELECT m.phone FROM members m $whereSql AND m.phone IS NOT NULL AND m.phone<>''";
    $stmt = $conn->prepare($sql);
    if (!$stmt) die("Prepare failed: ".$conn->error);

    if (!empty($params)) $stmt->bind_param($types, ...$params);

    $stmt->execute();
    $res = $stmt->get_result();
    while($r = $res->fetch_assoc()){
        $p = trim((string)$r['phone']);
        if ($p !== '') $phones[] = $p;
    }
    $stmt->close();
} else {
    if (count($ids) === 0) die("No selected members.");

    $ph = implode(',', array_fill(0, count($ids), '?'));
    $types = str_repeat('i', count($ids));

    $sql = "SELECT phone FROM members WHERE id IN ($ph) AND phone IS NOT NULL AND phone<>''";
    $stmt = $conn->prepare($sql);
    if (!$stmt) die("Prepare failed: ".$conn->error);

    $stmt->bind_param($types, ...$ids);
    $stmt->execute();
    $res = $stmt->get_result();
    while($r = $res->fetch_assoc()){
        $p = trim((string)$r['phone']);
        if ($p !== '') $phones[] = $p;
    }
    $stmt->close();
}

$phones = array_values(array_unique($phones));
if (!$phones) die("No phone numbers found.");

$sent = 0;
foreach($phones as $p){
    if (sendSms($p, $message)) $sent++;
}

header("Location: ".BASE_URL."/members/member_list.php?". $filters_qs . "&sent_sms=" . (int)$sent);
exit();
