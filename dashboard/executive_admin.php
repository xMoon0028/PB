<?php
require_once __DIR__ . "/../config.php";
checkLogin();

if (!isset($_SESSION['role']) || $_SESSION['role'] !== 'executive_admin') {
    header("Location: " . BASE_URL . "/auth/login.php");
    exit();
}

/**
 * Helpers
 */
function h($v): string {
    return htmlspecialchars((string)($v ?? ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}
function qrow(mysqli $conn, string $sql): array {
    $res = $conn->query($sql);
    if (!$res) return [];
    $row = $res->fetch_assoc();
    return $row ?: [];
}
function qall(mysqli $conn, string $sql): array {
    $res = $conn->query($sql);
    if (!$res) return [];
    $out = [];
    while ($r = $res->fetch_assoc()) $out[] = $r;
    return $out;
}
function tableExists(mysqli $conn, string $table): bool {
    $table = $conn->real_escape_string($table);
    $r = $conn->query("SHOW TABLES LIKE '{$table}'");
    return $r && $r->num_rows > 0;
}
function getColumns(mysqli $conn, string $table): array {
    $table = $conn->real_escape_string($table);
    $res = $conn->query("SHOW COLUMNS FROM `{$table}`");
    if (!$res) return [];
    $cols = [];
    while ($r = $res->fetch_assoc()) $cols[] = $r['Field'];
    return $cols;
}
function pickFirstColumn(array $cols, array $candidates): ?string {
    foreach ($candidates as $c) {
        if (in_array($c, $cols, true)) return $c;
    }
    return null;
}
function formatPeso($n): string {
    $n = (float)$n;
    return "₱ " . number_format($n, 2);
}
function tpl(string $template, string $col): string {
    return str_replace('{col}', $col, $template);
}
function isValidYmd(?string $s): bool {
    if (!$s) return false;
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $s)) return false;
    $t = strtotime($s);
    return $t !== false;
}
function ymd(string $s): string {
    return date('Y-m-d', strtotime($s));
}
function addDays(string $ymd, int $days): string {
    return date('Y-m-d', strtotime($ymd . " {$days} day"));
}
function daysDiffInclusive(string $from, string $to): int {
    $a = strtotime($from);
    $b = strtotime($to);
    if ($a === false || $b === false) return 1;
    $d = (int)floor(($b - $a) / 86400);
    return max(1, $d + 1);
}

/**
 * Dashboard filter
 */
$group_by = $_GET['group_by'] ?? 'month';
if (!in_array($group_by, ['day', 'month', 'year'], true)) $group_by = 'month';

/**
 * Date bucketing templates (for trend charts)
 */
$rangeTitle = "Last 12 months";
$bucketTpl  = "";
$labelTpl   = "";
$whereTpl   = "";

if ($group_by === 'day') {
    $rangeTitle = "Last 30 days";
    $bucketTpl  = "DATE({col})";
    $labelTpl   = "DATE_FORMAT({col}, '%b %d')";
    $whereTpl   = "{col} >= DATE_SUB(CURDATE(), INTERVAL 30 DAY)";
} elseif ($group_by === 'year') {
    $rangeTitle = "Last 5 years";
    $bucketTpl  = "YEAR({col})";
    $labelTpl   = "CAST(YEAR({col}) AS CHAR)";
    $whereTpl   = "{col} >= DATE_SUB(CURDATE(), INTERVAL 5 YEAR)";
} else {
    $rangeTitle = "Last 12 months";
    $bucketTpl  = "DATE_FORMAT({col}, '%Y-%m')";
    $labelTpl   = "DATE_FORMAT({col}, '%b %Y')";
    $whereTpl   = "{col} >= DATE_SUB(CURDATE(), INTERVAL 12 MONTH)";
}

/**
 * Members stats
 */
$total_members     = (int)(qrow($conn, "SELECT COUNT(*) AS cnt FROM members")['cnt'] ?? 0);
$active_members    = (int)(qrow($conn, "SELECT COUNT(*) AS cnt FROM members WHERE status='active'")['cnt'] ?? 0);
$delisted_members  = (int)(qrow($conn, "SELECT COUNT(*) AS cnt FROM members WHERE status='inactive'")['cnt'] ?? 0);

/**
 * Pending users
 */
$total_users_pending = (int)(qrow($conn, "SELECT COUNT(*) AS cnt FROM users WHERE approval_status='pending'")['cnt'] ?? 0);

/**
 * Donations
 */
$donation_total_all = 0.0;
$donation_total_range = 0.0;
$donation_total_prev = 0.0;
$donation_change_pct = null;
$donation_change_dir = "";
$donationChartError = "";
$recentDonations = [];

$donLabels = [];
$donAmounts = [];

$donCompLabels = [];
$donCompCurrent = [];
$donCompPrev = [];

$donDateCol = null;
$donAmountCol = null;

$don_from = $_GET['don_from'] ?? '';
$don_to   = $_GET['don_to'] ?? '';

if (!isValidYmd($don_to))   $don_to = date('Y-m-d');
if (!isValidYmd($don_from)) $don_from = date('Y-m-d', strtotime($don_to . ' -29 day'));

if (strtotime($don_from) > strtotime($don_to)) {
    $tmp = $don_from; $don_from = $don_to; $don_to = $tmp;
}
$don_from = ymd($don_from);
$don_to   = ymd($don_to);

$periodDays = daysDiffInclusive($don_from, $don_to);
$prev_to   = addDays($don_from, -1);
$prev_from = addDays($don_from, -$periodDays);

if (tableExists($conn, "donations")) {
    $donCols = getColumns($conn, "donations");

    $donDateCol = pickFirstColumn($donCols, [
        'donation_date', 'date', 'donated_at', 'donation_time', 'created_at', 'timestamp', 'datetime'
    ]);

    $donAmountCol = pickFirstColumn($donCols, [
        'amount', 'donation_amount', 'donated_amount', 'total_amount', 'value'
    ]);

    if ($donDateCol && $donAmountCol) {
        $dateColSql = "`{$donDateCol}`";
        $amtColSql  = "`{$donAmountCol}`";

        $row = qrow($conn, "SELECT COALESCE(SUM($amtColSql),0) AS total FROM donations");
        $donation_total_all = (float)($row['total'] ?? 0);

        $fromEsc = $conn->real_escape_string($don_from);
        $toEsc   = $conn->real_escape_string($don_to);
        $pFromEsc = $conn->real_escape_string($prev_from);
        $pToEsc   = $conn->real_escape_string($prev_to);

        $rowCur = qrow($conn, "
            SELECT COALESCE(SUM($amtColSql),0) AS total
            FROM donations
            WHERE DATE($dateColSql) BETWEEN '{$fromEsc}' AND '{$toEsc}'
        ");
        $donation_total_range = (float)($rowCur['total'] ?? 0);

        $rowPrev = qrow($conn, "
            SELECT COALESCE(SUM($amtColSql),0) AS total
            FROM donations
            WHERE DATE($dateColSql) BETWEEN '{$pFromEsc}' AND '{$pToEsc}'
        ");
        $donation_total_prev = (float)($rowPrev['total'] ?? 0);

        if ($donation_total_prev > 0) {
            $donation_change_pct = (($donation_total_range - $donation_total_prev) / $donation_total_prev) * 100.0;
        } elseif ($donation_total_range > 0) {
            $donation_change_pct = 100.0;
        } else {
            $donation_change_pct = 0.0;
        }

        if ($donation_total_range > $donation_total_prev) $donation_change_dir = "up";
        elseif ($donation_total_range < $donation_total_prev) $donation_change_dir = "down";
        else $donation_change_dir = "flat";

        $curDaily = qall($conn, "
            SELECT DATE($dateColSql) AS d, COALESCE(SUM($amtColSql),0) AS amt
            FROM donations
            WHERE DATE($dateColSql) BETWEEN '{$fromEsc}' AND '{$toEsc}'
            GROUP BY d
            ORDER BY d ASC
        ");
        $prevDaily = qall($conn, "
            SELECT DATE($dateColSql) AS d, COALESCE(SUM($amtColSql),0) AS amt
            FROM donations
            WHERE DATE($dateColSql) BETWEEN '{$pFromEsc}' AND '{$pToEsc}'
            GROUP BY d
            ORDER BY d ASC
        ");

        $curMap = [];
        foreach ($curDaily as $r) $curMap[(string)$r['d']] = (float)$r['amt'];

        $prevMap = [];
        foreach ($prevDaily as $r) $prevMap[(string)$r['d']] = (float)$r['amt'];

        $startTs = strtotime($don_from);
        $pStartTs = strtotime($prev_from);

        for ($i = 0; $i < $periodDays; $i++) {
            $curDate = date('Y-m-d', $startTs + ($i * 86400));
            $prevDate = date('Y-m-d', $pStartTs + ($i * 86400));

            $donCompLabels[] = date('M d', strtotime($curDate));
            $donCompCurrent[] = (float)($curMap[$curDate] ?? 0);
            $donCompPrev[]    = (float)($prevMap[$prevDate] ?? 0);
        }

        $bucket = tpl($bucketTpl, $dateColSql);
        $label  = tpl($labelTpl,  $dateColSql);
        $where  = tpl($whereTpl,  $dateColSql);

        $chartRows = qall($conn, "
            SELECT
              {$bucket} AS bucket_key,
              {$label}  AS label,
              COALESCE(SUM($amtColSql),0) AS amount
            FROM donations
            WHERE {$where}
            GROUP BY bucket_key, label
            ORDER BY bucket_key ASC
        ");

        foreach ($chartRows as $r) {
            $donLabels[]  = $r['label'];
            $donAmounts[] = (float)$r['amount'];
        }

        $nameCol = pickFirstColumn($donCols, ['donor_name','name','full_name']);
        $memberIdCol = pickFirstColumn($donCols, ['member_id','members_id','donor_id','user_id']);
        $refCol = pickFirstColumn($donCols, ['reference_no','reference','receipt_no','or_no']);

        $recentDonations = qall($conn, "SELECT * FROM donations ORDER BY $dateColSql DESC LIMIT 5");
        foreach ($recentDonations as &$d) {
            $d['_date'] = $d[$donDateCol] ?? '';
            $d['_amount'] = $d[$donAmountCol] ?? 0;
            $d['_ref'] = $refCol ? ($d[$refCol] ?? '') : '';
            $d['_name'] = $nameCol ? ($d[$nameCol] ?? '') : '';
            $d['_member_id'] = $memberIdCol ? ($d[$memberIdCol] ?? '') : '';
        }
        unset($d);
    } else {
        $donationChartError = "Donations table found, but the required columns could not be detected (date and amount).";
    }
} else {
    $donationChartError = "Donations table not found.";
}

/**
 * Member registrations chart
 */
$memLabels = [];
$memAll = [];
$memActive = [];
$memDelisted = [];
$memberChartError = "";

$memCols = getColumns($conn, "members");
$memDateCol = pickFirstColumn($memCols, ['created_at','date_created','registered_at','createdOn','created_date']);

if ($memDateCol) {
    $dateColSql = "`{$memDateCol}`";
    $bucket = tpl($bucketTpl, $dateColSql);
    $label  = tpl($labelTpl,  $dateColSql);
    $where  = tpl($whereTpl,  $dateColSql);

    $rows = qall($conn, "
        SELECT
          {$bucket} AS bucket_key,
          {$label}  AS label,
          status,
          COUNT(*)  AS cnt
        FROM members
        WHERE {$where}
        GROUP BY bucket_key, label, status
        ORDER BY bucket_key ASC
    ");

    $labelsByKey = [];
    $allByKey = [];
    $activeByKey = [];
    $inactiveByKey = [];

    foreach ($rows as $r) {
        $k = (string)($r['bucket_key'] ?? '');
        $labelsByKey[$k] = (string)($r['label'] ?? $k);

        $cnt = (int)($r['cnt'] ?? 0);
        $st  = (string)($r['status'] ?? '');

        $allByKey[$k] = ($allByKey[$k] ?? 0) + $cnt;

        if ($st === 'active') {
            $activeByKey[$k] = ($activeByKey[$k] ?? 0) + $cnt;
        } elseif ($st === 'inactive') {
            $inactiveByKey[$k] = ($inactiveByKey[$k] ?? 0) + $cnt;
        }
    }

    $keys = array_keys($labelsByKey);
    sort($keys);

    foreach ($keys as $k) {
        $memLabels[]    = $labelsByKey[$k];
        $memAll[]       = (int)($allByKey[$k] ?? 0);
        $memActive[]    = (int)($activeByKey[$k] ?? 0);
        $memDelisted[]  = (int)($inactiveByKey[$k] ?? 0);
    }
} else {
    $memberChartError = "Members created date column not found. Add a created_at field to enable the member trend chart.";
}

/**
 * Birthdays
 */
$birthdaysError = "";
$birthdays = ['yesterday' => [], 'today' => [], 'tomorrow' => []];
$hasInstitution = in_array('institution_name', $memCols, true);

$bdayCol = pickFirstColumn($memCols, [
    'birth_date','birthdate','birthday','date_of_birth','dob','bday'
]);

if ($bdayCol) {
    $bdayColSql = "`{$bdayCol}`";

    $mdY = "DATE_FORMAT(DATE_SUB(CURDATE(), INTERVAL 1 DAY), '%m-%d')";
    $mdT = "DATE_FORMAT(CURDATE(), '%m-%d')";
    $mdN = "DATE_FORMAT(DATE_ADD(CURDATE(), INTERVAL 1 DAY), '%m-%d')";

    $rows = qall($conn, "
      SELECT
        id,
        " . ($hasInstitution ? "institution_name," : "") . "
        first_name, middle_name, last_name,
        {$bdayColSql} AS birthdate,
        CASE
          WHEN DATE_FORMAT({$bdayColSql}, '%m-%d') = {$mdY} THEN 'yesterday'
          WHEN DATE_FORMAT({$bdayColSql}, '%m-%d') = {$mdT} THEN 'today'
          WHEN DATE_FORMAT({$bdayColSql}, '%m-%d') = {$mdN} THEN 'tomorrow'
          ELSE ''
        END AS grp
      FROM members
      WHERE
        {$bdayColSql} IS NOT NULL
        AND TRIM({$bdayColSql}) <> ''
        AND DATE_FORMAT({$bdayColSql}, '%m-%d') IN ({$mdY}, {$mdT}, {$mdN})
      ORDER BY last_name ASC, first_name ASC
    ");

    foreach ($rows as $m) {
        $instName = trim((string)($m['institution_name'] ?? ''));
        if ($instName !== '') {
            $name = $instName;
        } else {
            $name = trim(($m['last_name'] ?? '') . ', ' . ($m['first_name'] ?? '') . ' ' . ($m['middle_name'] ?? ''));
        }

        $grp = (string)($m['grp'] ?? '');
        if (!isset($birthdays[$grp])) continue;

        $birthdays[$grp][] = [
            'name' => $name ?: '—',
            'birthdate' => $m['birthdate'] ?? ''
        ];
    }
} else {
    $birthdaysError = "Birthday column not found in members table (birth_date / birthday / dob).";
}

/**
 * Range counters
 */
$newMembersInRange = 0;
if ($memDateCol) {
    $dateColSql = "`{$memDateCol}`";
    $where = tpl($whereTpl, $dateColSql);
    $newMembersInRange = (int)(qrow($conn, "SELECT COUNT(*) AS cnt FROM members WHERE {$where}")['cnt'] ?? 0);
}

$newDonationsInRange = 0;
if (!$donationChartError && $donDateCol) {
    $dateColSql = "`{$donDateCol}`";
    $where = tpl($whereTpl, $dateColSql);
    $newDonationsInRange = (int)(qrow($conn, "SELECT COUNT(*) AS cnt FROM donations WHERE {$where}")['cnt'] ?? 0);
}

/**
 * Analytics
 */
$sexLabels = [];
$sexCounts = [];
$sexError = "";

$civilLabels = [];
$civilCounts = [];
$civilError = "";

$addrMode = $_GET['addr_mode'] ?? 'province';
if (!in_array($addrMode, ['province','city','barangay'], true)) $addrMode = 'province';

$provLabels = [];
$provCounts = [];
$cityLabels = [];
$cityCounts = [];
$brgyLabels = [];
$brgyCounts = [];
$addrError = "";

$memberHasSex = in_array('sex', $memCols, true);
$memberHasCivil = in_array('civil_status', $memCols, true);
$memberHasProv = in_array('province', $memCols, true);
$memberHasCity = in_array('city', $memCols, true);
$memberHasBrgy = in_array('barangay', $memCols, true);

if ($memberHasSex) {
    $rows = qall($conn, "
        SELECT
          COALESCE(NULLIF(TRIM(sex), ''), 'Unknown') AS label,
          COUNT(*) AS cnt
        FROM members
        GROUP BY label
        ORDER BY cnt DESC, label ASC
    ");
    foreach ($rows as $r) {
        $sexLabels[] = (string)$r['label'];
        $sexCounts[] = (int)$r['cnt'];
    }
} else {
    $sexError = "Column 'sex' not found in members table.";
}

if ($memberHasCivil) {
    $rows = qall($conn, "
        SELECT
          COALESCE(NULLIF(TRIM(civil_status), ''), 'Unknown') AS label,
          COUNT(*) AS cnt
        FROM members
        GROUP BY label
        ORDER BY cnt DESC, label ASC
    ");
    foreach ($rows as $r) {
        $civilLabels[] = (string)$r['label'];
        $civilCounts[] = (int)$r['cnt'];
    }
} else {
    $civilError = "Column 'civil_status' not found in members table.";
}

function top10WithOthers(mysqli $conn, string $col): array {
    $colSql = "`" . $conn->real_escape_string($col) . "`";

    $top = qall($conn, "
        SELECT
          COALESCE(NULLIF(TRIM($colSql), ''), 'Unknown') AS label,
          COUNT(*) AS cnt
        FROM members
        GROUP BY label
        ORDER BY cnt DESC, label ASC
        LIMIT 10
    ");

    $labels = [];
    $counts = [];
    $topSum = 0;

    foreach ($top as $r) {
        $labels[] = (string)$r['label'];
        $counts[] = (int)$r['cnt'];
        $topSum  += (int)$r['cnt'];
    }

    $total = (int)(qrow($conn, "SELECT COUNT(*) AS cnt FROM members")['cnt'] ?? 0);
    $others = max(0, $total - $topSum);

    if ($others > 0) {
        $labels[] = "Others";
        $counts[] = $others;
    }

    return [$labels, $counts];
}

if ($memberHasProv)  [$provLabels, $provCounts] = top10WithOthers($conn, "province");
if ($memberHasCity)  [$cityLabels, $cityCounts] = top10WithOthers($conn, "city");
if ($memberHasBrgy)  [$brgyLabels, $brgyCounts] = top10WithOthers($conn, "barangay");
if (!$memberHasProv && !$memberHasCity && !$memberHasBrgy) $addrError = "No address columns found (province/city/barangay).";
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<title>Executive Admin Dashboard</title>
<meta name="viewport" content="width=device-width, initial-scale=1">

<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
<link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css" rel="stylesheet">
<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.1/dist/chart.umd.min.js"></script>

<style>
  :root{
    --green-900:#0f3d2e;
    --green-800:#14532d;
    --green-700:#166534;
    --green-600:#15803d;
    --green-500:#16a34a;
    --green-100:#dcfce7;
    --green-50:#f0fdf4;

    --black:#0b0f0c;
    --text:#111827;
    --muted:#6b7280;
    --muted-2:#9ca3af;

    --white:#ffffff;
    --bg:#f3f4f6;
    --bg-soft:#eef2f0;
    --border:#d1d5db;
    --border-soft:#e5e7eb;

    --shadow-sm:0 6px 18px rgba(0,0,0,.05);
    --shadow-md:0 14px 30px rgba(0,0,0,.08);
    --radius:16px;
    --radius-sm:12px;
  }

  html, body{
    background:
      radial-gradient(circle at top left, rgba(22,163,74,.06), transparent 26%),
      linear-gradient(180deg, #f8fafc 0%, var(--bg) 100%);
    margin:0;
    padding:0;
    color:var(--text);
    font-family: Inter, system-ui, -apple-system, BlinkMacSystemFont, "Segoe UI", sans-serif;
  }

  main.page-main{ padding-top: 4px; }

  .page-shell{
    width:100%;
    padding: 18px 18px 34px;
  }

  .page-wrap{
    width:100%;
    max-width:1600px;
    margin:0 auto;
  }

  .page-head{
    background: linear-gradient(135deg, rgba(255,255,255,.98), rgba(240,253,244,.96));
    border: 1px solid rgba(22,163,74,.14);
    border-left: 6px solid var(--green-500);
    border-radius: calc(var(--radius) + 2px);
    box-shadow: var(--shadow-md);
    padding: 18px;
    position: relative;
    overflow: hidden;
  }

  .page-head::after{
    content:"";
    position:absolute;
    inset:auto -70px -70px auto;
    width:180px;
    height:180px;
    background: radial-gradient(circle, rgba(22,163,74,.12), transparent 70%);
    pointer-events:none;
  }

  .head-row{
    display:flex;
    justify-content:space-between;
    gap:14px;
    flex-wrap:wrap;
    align-items:flex-start;
  }

  .title{
    margin:0;
    font-weight:900;
    color:var(--green-900);
    font-size:1.55rem;
    letter-spacing:-.02em;
  }

  .sub{
    margin-top:8px;
    color:var(--muted);
    font-size:.95rem;
    display:flex;
    gap:10px;
    flex-wrap:wrap;
    align-items:center;
  }

  .sub strong{
    color:var(--green-800);
    font-weight:800;
  }

  .btn{
    border-radius:12px;
    font-weight:700;
    display:inline-flex;
    align-items:center;
    gap:8px;
    white-space:nowrap;
    transition:all .2s ease;
    box-shadow:none !important;
  }

  .btn-primary{
    background:linear-gradient(135deg, var(--green-600), var(--green-500));
    border:none;
    color:#fff;
  }

  .btn-primary:hover{
    background:linear-gradient(135deg, var(--green-700), var(--green-600));
    transform:translateY(-1px);
  }

  .btn-outline-secondary{
    border-color:var(--border);
    color:var(--text);
  }

  .btn-outline-secondary:hover{
    background:var(--black);
    color:#fff;
    border-color:var(--black);
  }

  .summary{
    margin-top:16px;
    display:grid;
    grid-template-columns: repeat(4, minmax(0, 1fr));
    gap:12px;
  }

  .sum-card{
    background:linear-gradient(180deg, #ffffff 0%, #f9fafb 100%);
    border:1px solid var(--border-soft);
    border-radius:14px;
    padding:14px;
    min-height:90px;
    box-shadow:var(--shadow-sm);
    transition:transform .18s ease, box-shadow .18s ease, border-color .18s ease;
    position:relative;
    overflow:hidden;
  }

  .sum-card::before{
    content:"";
    position:absolute;
    left:0;
    top:0;
    bottom:0;
    width:4px;
    background:linear-gradient(180deg, var(--green-500), var(--green-700));
    opacity:.95;
  }

  .sum-card:hover{
    transform:translateY(-3px);
    box-shadow:var(--shadow-md);
    border-color:rgba(22,163,74,.28);
  }

  .sum-k{
    font-size:.78rem;
    color:var(--muted);
    text-transform:uppercase;
    letter-spacing:.06em;
    font-weight:800;
  }

  .sum-v{
    font-weight:900;
    color:var(--green-800);
    margin-top:6px;
    font-size:1.32rem;
    letter-spacing:-.02em;
  }

  .panel{
    margin-top:14px;
    background:rgba(255,255,255,.96);
    border:1px solid rgba(17,24,39,.07);
    border-top:4px solid var(--green-500);
    border-radius:var(--radius);
    box-shadow:var(--shadow-md);
    padding:16px;
    backdrop-filter: blur(6px);
  }

  .section-title{
    margin:0;
    font-weight:900;
    color:var(--green-900);
    display:flex;
    align-items:center;
    gap:10px;
    letter-spacing:-.01em;
  }

  .section-title i{
    color:var(--green-500);
  }

  .section-title small{
    font-weight:700;
    color:var(--muted);
  }

  .chart-grid{
    margin-top:14px;
    display:grid;
    grid-template-columns:1.4fr 1fr;
    gap:14px;
  }

  .chart-grid-3{
    margin-top:14px;
    display:grid;
    grid-template-columns:1fr 1fr 1.2fr;
    gap:14px;
  }

  .chart-card{
    background:linear-gradient(180deg, #ffffff 0%, #fbfcfb 100%);
    border:1px solid var(--border-soft);
    border-radius:var(--radius);
    box-shadow:var(--shadow-sm);
    padding:15px;
    overflow:hidden;
    transition:transform .18s ease, box-shadow .18s ease, border-color .18s ease;
  }

  .chart-card:hover{
    transform:translateY(-2px);
    box-shadow:var(--shadow-md);
    border-color:rgba(22,163,74,.24);
  }

  .chart-head{
    display:flex;
    justify-content:space-between;
    align-items:center;
    gap:12px;
    flex-wrap:wrap;
    margin-bottom:12px;
    padding-bottom:10px;
    border-bottom:1px solid var(--border-soft);
  }

  .chart-title{
    font-weight:900;
    color:var(--text);
    margin:0;
    font-size:1rem;
    letter-spacing:-.01em;
  }

  .chart-sub{
    color:var(--muted);
    font-size:.86rem;
    margin-top:3px;
  }

  .chart-sub strong{
    color:var(--green-800);
  }

  .chart-box{ height:330px; }
  .chart-box-sm{ height:270px; }

  .table-card{
    margin-top:12px;
    overflow:hidden;
    border-radius:var(--radius);
    border:1px solid var(--border-soft);
    background:var(--white);
    box-shadow:var(--shadow-sm);
  }

  .table{ margin:0; }

  .table thead th{
    position:sticky;
    top:0;
    z-index:2;
    background:linear-gradient(135deg, var(--green-900), var(--green-700)) !important;
    color:#fff !important;
    border-color:rgba(255,255,255,.08) !important;
    font-weight:800;
    font-size:.75rem;
    text-transform:uppercase;
    letter-spacing:.08em;
    white-space:nowrap;
    padding-top:14px;
    padding-bottom:14px;
  }

  .table tbody td{
    vertical-align:middle;
    border-color:rgba(17,24,39,.06);
    white-space:normal;
    overflow-wrap:anywhere;
    font-size:.93rem;
    padding-top:13px;
    padding-bottom:13px;
  }

  .table tbody tr{
    transition:background-color .18s ease;
  }

  .table tbody tr:hover{
    background:var(--green-50);
  }

  .form-control,
  .form-select{
    border-radius:12px;
    border:1px solid var(--border);
    min-height:38px;
    color:var(--text);
  }

  .form-control:focus,
  .form-select:focus{
    border-color:rgba(22,163,74,.45);
    box-shadow:0 0 0 .2rem rgba(22,163,74,.14);
  }

  .alert-warning{
    background:#fffbea;
    border:1px solid #fde68a;
    color:#854d0e;
    border-radius:12px;
  }

  .text-muted{
    color:var(--muted) !important;
  }

  ul li{
    margin-bottom:6px;
  }

  .birthday-list{
    list-style:none;
    margin:0;
    padding:0;
  }

  .birthday-list li{
    display:flex;
    align-items:center;
    gap:10px;
    padding:9px 10px;
    border-radius:10px;
    background:#f9fafb;
    border:1px solid var(--border-soft);
    margin-bottom:8px;
  }

  .birthday-dot{
    width:10px;
    height:10px;
    border-radius:999px;
    background:var(--green-500);
    flex:0 0 10px;
  }

  .badge-soft{
    display:inline-flex;
    align-items:center;
    gap:6px;
    padding:6px 10px;
    border-radius:999px;
    background:var(--green-100);
    color:var(--green-900);
    font-size:.78rem;
    font-weight:800;
  }

  .mini-stat{
    background:#f9fafb;
    border:1px solid var(--border-soft);
    border-radius:12px;
    padding:8px 10px;
  }

  @media (max-width: 1200px){
    .chart-grid-3{ grid-template-columns:1fr; }
  }

  @media (max-width: 992px){
    .summary{ grid-template-columns:1fr 1fr; }
    .chart-grid{ grid-template-columns:1fr; }
    .chart-box{ height:300px; }
  }

  @media (max-width: 576px){
    .summary{ grid-template-columns:1fr; }
    .page-shell{ padding:14px 12px 28px; }
    .title{ font-size:1.28rem; }
    .chart-head{ align-items:flex-start; }
  }
</style>
</head>

<body>
<?php include __DIR__ . '/../includes/navbar.php'; ?>

<main class="page-main">
  <div class="page-shell">
    <div class="page-wrap">

      <div class="page-head">
        <div class="head-row">
          <div>
            <h2 class="title">Executive Admin Dashboard</h2>
            <div class="sub">
              <span class="badge-soft"><i class="fa fa-calendar"></i> Reporting Range: <strong><?= h($rangeTitle) ?></strong></span>
              <span class="badge-soft"><i class="fa fa-users"></i> Total Members: <strong><?= number_format((int)$total_members) ?></strong></span>
            </div>
          </div>
        </div>

        <div class="summary">
          <div class="sum-card">
            <div class="sum-k">Donations (<?= h($don_from) ?> to <?= h($don_to) ?>)</div>
            <div class="sum-v"><?= h(formatPeso($donation_total_range)) ?></div>
            <div class="text-muted small mt-2">
              Prev (<?= h($prev_from) ?> to <?= h($prev_to) ?>):
              <strong><?= h(formatPeso($donation_total_prev)) ?></strong>
              <?php if ($donation_change_pct !== null): ?>
                •
                <?php
                  $pct = (float)$donation_change_pct;
                  $arrow = ($donation_change_dir === 'up') ? '↑' : (($donation_change_dir === 'down') ? '↓' : '→');
                ?>
                <strong><?= h($arrow . ' ' . number_format($pct, 1) . '%') ?></strong>
              <?php endif; ?>
            </div>
          </div>

          <div class="sum-card">
            <div class="sum-k">Active Members</div>
            <div class="sum-v"><?= number_format((int)$active_members) ?></div>
          </div>

          <div class="sum-card">
            <div class="sum-k">Delisted Members</div>
            <div class="sum-v"><?= number_format((int)$delisted_members) ?></div>
          </div>

          <div class="sum-card">
            <div class="sum-k">Pending User Approvals</div>
            <div class="sum-v"><?= number_format((int)$total_users_pending) ?></div>
          </div>
        </div>
      </div>

      <div class="panel">
        <div class="d-flex align-items-center justify-content-between flex-wrap gap-2">
          <h5 class="section-title m-0">
            <i class="fa fa-chart-line"></i> Donations and Members
            <small>Trend view</small>
          </h5>

          <form method="get" class="d-flex align-items-center gap-2">
            <input type="hidden" name="don_from" value="<?= h($don_from) ?>">
            <input type="hidden" name="don_to" value="<?= h($don_to) ?>">
            <input type="hidden" name="addr_mode" value="<?= h($addrMode) ?>">

            <div class="text-muted small">Group by</div>
            <select class="form-select form-select-sm" name="group_by" onchange="this.form.submit()" style="min-width: 220px;">
              <option value="day"   <?= $group_by==='day'?'selected':'' ?>>Daily (last 30 days)</option>
              <option value="month" <?= $group_by==='month'?'selected':'' ?>>Monthly (last 12 months)</option>
              <option value="year"  <?= $group_by==='year'?'selected':'' ?>>Yearly (last 5 years)</option>
            </select>
          </form>
        </div>

        <div class="chart-grid">
          <div class="chart-card">
            <div class="chart-head">
              <div>
                <div class="chart-title">Donations (Date to Date)</div>
                <div class="chart-sub">
                  Current: <strong><?= h($don_from) ?></strong> to <strong><?= h($don_to) ?></strong>
                  • Previous: <strong><?= h($prev_from) ?></strong> to <strong><?= h($prev_to) ?></strong>
                </div>
              </div>

              <form method="get" class="d-flex align-items-center gap-2 flex-wrap">
                <input type="hidden" name="group_by" value="<?= h($group_by) ?>">
                <input type="hidden" name="addr_mode" value="<?= h($addrMode) ?>">

                <div class="text-muted small">From</div>
                <input type="date" class="form-control form-control-sm" name="don_from" value="<?= h($don_from) ?>" style="width: 160px;">
                <div class="text-muted small">To</div>
                <input type="date" class="form-control form-control-sm" name="don_to" value="<?= h($don_to) ?>" style="width: 160px;">
                <button class="btn btn-sm btn-primary" type="submit">
                  <i class="fa fa-filter"></i> Apply
                </button>
              </form>
            </div>

            <?php if ($donationChartError): ?>
              <div class="alert alert-warning mb-0">
                <strong>Donations chart unavailable.</strong> <?= h($donationChartError) ?>
              </div>
            <?php else: ?>
              <div class="d-flex flex-wrap gap-3 mb-3">
                <div class="mini-stat text-muted small">
                  Total (Current): <strong><?= h(formatPeso($donation_total_range)) ?></strong>
                </div>
                <div class="mini-stat text-muted small">
                  Total (Previous): <strong><?= h(formatPeso($donation_total_prev)) ?></strong>
                </div>
              </div>
              <div class="chart-box">
                <canvas id="donationCompareChart"></canvas>
              </div>
            <?php endif; ?>
          </div>

          <div class="chart-card">
            <div class="chart-head">
              <div>
                <div class="chart-title">Members Trend</div>
                <div class="chart-sub">Switch view • <?= h($rangeTitle) ?> • New: <strong><?= (int)$newMembersInRange ?></strong></div>
              </div>
              <div class="d-flex align-items-center gap-2">
                <div class="text-muted small">Show</div>
                <select id="memberTrendMode" class="form-select form-select-sm" style="min-width: 190px;">
                  <option value="all">All Registrations</option>
                  <option value="active">Active</option>
                  <option value="delisted">Delisted</option>
                </select>
              </div>
            </div>

            <?php if ($memberChartError): ?>
              <div class="alert alert-warning mb-0">
                <strong>Members chart unavailable.</strong> <?= h($memberChartError) ?>
              </div>
            <?php else: ?>
              <div class="chart-box">
                <canvas id="membersChart"></canvas>
              </div>
            <?php endif; ?>
          </div>
        </div>
      </div>

      <div class="panel">
        <div class="d-flex align-items-center justify-content-between flex-wrap gap-2">
          <h5 class="section-title m-0">
            <i class="fa fa-cake-candles"></i> Birthdays
            <small>Yesterday, Today, Tomorrow</small>
          </h5>
          <div class="text-muted small">
            <?php if (!$birthdaysError): ?>
              Total: <strong><?= count($birthdays['yesterday']) + count($birthdays['today']) + count($birthdays['tomorrow']) ?></strong>
            <?php endif; ?>
          </div>
        </div>

        <?php if ($birthdaysError): ?>
          <div class="alert alert-warning mt-3 mb-0"><?= h($birthdaysError) ?></div>
        <?php else: ?>
          <div class="row g-3 mt-1">
            <div class="col-lg-4">
              <div class="chart-card h-100">
                <div class="chart-head">
                  <div>
                    <div class="chart-title">Yesterday</div>
                    <div class="chart-sub">Count: <strong><?= count($birthdays['yesterday']) ?></strong></div>
                  </div>
                </div>
                <?php if (!$birthdays['yesterday']): ?>
                  <div class="text-muted">No birthdays yesterday.</div>
                <?php else: ?>
                  <ul class="birthday-list">
                    <?php foreach ($birthdays['yesterday'] as $b): ?>
                      <li>
                        <span class="birthday-dot"></span>
                        <span><?= h($b['name']) ?></span>
                      </li>
                    <?php endforeach; ?>
                  </ul>
                <?php endif; ?>
              </div>
            </div>

            <div class="col-lg-4">
              <div class="chart-card h-100">
                <div class="chart-head">
                  <div>
                    <div class="chart-title">Today</div>
                    <div class="chart-sub">Count: <strong><?= count($birthdays['today']) ?></strong></div>
                  </div>
                </div>
                <?php if (!$birthdays['today']): ?>
                  <div class="text-muted">No birthdays today.</div>
                <?php else: ?>
                  <ul class="birthday-list">
                    <?php foreach ($birthdays['today'] as $b): ?>
                      <li>
                        <span class="birthday-dot"></span>
                        <span><?= h($b['name']) ?></span>
                      </li>
                    <?php endforeach; ?>
                  </ul>
                <?php endif; ?>
              </div>
            </div>

            <div class="col-lg-4">
              <div class="chart-card h-100">
                <div class="chart-head">
                  <div>
                    <div class="chart-title">Tomorrow</div>
                    <div class="chart-sub">Count: <strong><?= count($birthdays['tomorrow']) ?></strong></div>
                  </div>
                </div>
                <?php if (!$birthdays['tomorrow']): ?>
                  <div class="text-muted">No birthdays tomorrow.</div>
                <?php else: ?>
                  <ul class="birthday-list">
                    <?php foreach ($birthdays['tomorrow'] as $b): ?>
                      <li>
                        <span class="birthday-dot"></span>
                        <span><?= h($b['name']) ?></span>
                      </li>
                    <?php endforeach; ?>
                  </ul>
                <?php endif; ?>
              </div>
            </div>
          </div>
        <?php endif; ?>
      </div>

      <div class="panel">
        <div class="d-flex align-items-center justify-content-between flex-wrap gap-2">
          <h5 class="section-title m-0">
            <i class="fa fa-chart-pie"></i> Member Analytics
            <small>Sex, Civil Status, Address</small>
          </h5>
          <div class="text-muted small">Address shows Top 10 + Others</div>
        </div>

        <div class="chart-grid-3">
          <div class="chart-card">
            <div class="chart-head">
              <div>
                <div class="chart-title">Sex</div>
                <div class="chart-sub">Distribution</div>
              </div>
            </div>
            <?php if ($sexError): ?>
              <div class="alert alert-warning mb-0"><?= h($sexError) ?></div>
            <?php else: ?>
              <div class="chart-box-sm">
                <canvas id="sexChart"></canvas>
              </div>
            <?php endif; ?>
          </div>

          <div class="chart-card">
            <div class="chart-head">
              <div>
                <div class="chart-title">Civil Status</div>
                <div class="chart-sub">Distribution</div>
              </div>
            </div>
            <?php if ($civilError): ?>
              <div class="alert alert-warning mb-0"><?= h($civilError) ?></div>
            <?php else: ?>
              <div class="chart-box-sm">
                <canvas id="civilChart"></canvas>
              </div>
            <?php endif; ?>
          </div>

          <div class="chart-card">
            <div class="chart-head">
              <div>
                <div class="chart-title">Address</div>
                <div class="chart-sub">Top areas</div>
              </div>
              <div class="d-flex align-items-center gap-2">
                <div class="text-muted small">By</div>
                <select id="addressMode" class="form-select form-select-sm" style="min-width: 160px;">
                  <option value="province" <?= $addrMode==='province'?'selected':'' ?>>Province</option>
                  <option value="city" <?= $addrMode==='city'?'selected':'' ?>>City</option>
                  <option value="barangay" <?= $addrMode==='barangay'?'selected':'' ?>>Barangay</option>
                </select>
              </div>
            </div>

            <?php if ($addrError): ?>
              <div class="alert alert-warning mb-0"><?= h($addrError) ?></div>
            <?php else: ?>
              <div class="chart-box-sm">
                <canvas id="addressChart"></canvas>
              </div>
            <?php endif; ?>
          </div>
        </div>
      </div>

      <div class="panel">
        <div class="d-flex align-items-center justify-content-between flex-wrap gap-2">
          <h5 class="section-title m-0">
            <i class="fa fa-hand-holding-heart"></i> Recent Donations
            <small>Latest records</small>
          </h5>
        </div>

        <div class="table-card">
          <div class="table-responsive">
            <table class="table table-hover align-middle">
              <thead>
                <tr>
                  <th style="width: 170px;">Date</th>
                  <th>Donor / Reference</th>
                  <th style="width: 220px;">Amount</th>
                </tr>
              </thead>
              <tbody>
                <?php if ($donationChartError): ?>
                  <tr><td colspan="3" class="text-muted text-center py-4">Donations data not available.</td></tr>
                <?php elseif (!$recentDonations): ?>
                  <tr><td colspan="3" class="text-muted text-center py-4">No donation records found.</td></tr>
                <?php else: ?>
                  <?php foreach ($recentDonations as $d): ?>
                    <?php
                      $dDate = $d['_date'] ?? '';
                      $dAmt  = (float)($d['_amount'] ?? 0);
                      $ref   = trim((string)($d['_ref'] ?? ''));
                      $name  = trim((string)($d['_name'] ?? ''));
                      $mid   = trim((string)($d['_member_id'] ?? ''));

                      $left = $name !== '' ? $name : ($mid !== '' ? "Member ID: {$mid}" : "Donation");
                      $right = $ref !== '' ? "Ref: {$ref}" : "";
                      $title = trim($left . ($right ? " • {$right}" : ""));
                    ?>
                    <tr>
                      <td><?= h($dDate) ?></td>
                      <td><?= h($title ?: '—') ?></td>
                      <td class="fw-semibold"><?= h(formatPeso($dAmt)) ?></td>
                    </tr>
                  <?php endforeach; ?>
                <?php endif; ?>
              </tbody>
            </table>
          </div>
        </div>
      </div>

    </div>
  </div>
</main>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>

<script>
const donationCompareLabels  = <?= json_encode($donCompLabels) ?>;
const donationCompareCurrent = <?= json_encode($donCompCurrent) ?>;
const donationComparePrev    = <?= json_encode($donCompPrev) ?>;

const memberLabels   = <?= json_encode($memLabels) ?>;
const memberAll      = <?= json_encode($memAll) ?>;
const memberActive   = <?= json_encode($memActive) ?>;
const memberDelisted = <?= json_encode($memDelisted) ?>;

const sexLabels   = <?= json_encode($sexLabels) ?>;
const sexCounts   = <?= json_encode($sexCounts) ?>;

const civilLabels = <?= json_encode($civilLabels) ?>;
const civilCounts = <?= json_encode($civilCounts) ?>;

const provLabels  = <?= json_encode($provLabels) ?>;
const provCounts  = <?= json_encode($provCounts) ?>;
const cityLabels  = <?= json_encode($cityLabels) ?>;
const cityCounts  = <?= json_encode($cityCounts) ?>;
const brgyLabels  = <?= json_encode($brgyLabels) ?>;
const brgyCounts  = <?= json_encode($brgyCounts) ?>;

const chartFontColor = '#111827';
const chartGridColor = 'rgba(17, 24, 39, 0.08)';
const greenMain = '#16a34a';
const greenDark = '#166534';
const greenSoft = 'rgba(22, 163, 74, 0.18)';
const grayLine = '#6b7280';
const graySoft = 'rgba(107, 114, 128, 0.12)';

Chart.defaults.color = chartFontColor;
Chart.defaults.font.family = 'Inter, system-ui, -apple-system, BlinkMacSystemFont, "Segoe UI", sans-serif';

function peso(value){
  return '₱ ' + Number(value || 0).toLocaleString(undefined, {
    minimumFractionDigits: 2,
    maximumFractionDigits: 2
  });
}

// Donations comparison chart
(function(){
  const el = document.getElementById('donationCompareChart');
  if (!el) return;

  const ctx = el.getContext('2d');
  const gradient = ctx.createLinearGradient(0, 0, 0, 320);
  gradient.addColorStop(0, 'rgba(22, 163, 74, 0.28)');
  gradient.addColorStop(1, 'rgba(22, 163, 74, 0.03)');

  new Chart(el, {
    type: 'line',
    data: {
      labels: donationCompareLabels,
      datasets: [
        {
          label: 'Current Period',
          data: donationCompareCurrent,
          borderColor: greenMain,
          backgroundColor: gradient,
          borderWidth: 3,
          tension: 0.35,
          fill: true,
          pointRadius: 3,
          pointHoverRadius: 5,
          pointBackgroundColor: greenMain,
          pointBorderColor: '#ffffff',
          pointBorderWidth: 2
        },
        {
          label: 'Previous Period',
          data: donationComparePrev,
          borderColor: grayLine,
          backgroundColor: graySoft,
          borderWidth: 2,
          tension: 0.35,
          fill: false,
          pointRadius: 2,
          pointHoverRadius: 4,
          pointBackgroundColor: grayLine,
          pointBorderColor: '#ffffff',
          pointBorderWidth: 2,
          borderDash: [6, 5]
        }
      ]
    },
    options: {
      responsive: true,
      maintainAspectRatio: false,
      interaction: { mode: 'index', intersect: false },
      plugins: {
        legend: {
          position: 'bottom',
          labels: {
            usePointStyle: true,
            boxWidth: 10,
            padding: 18
          }
        },
        tooltip: {
          backgroundColor: '#111827',
          titleColor: '#ffffff',
          bodyColor: '#ffffff',
          padding: 12,
          callbacks: {
            label: function(ctx){
              return ` ${ctx.dataset.label}: ${peso(ctx.raw)}`;
            }
          }
        }
      },
      scales: {
        x: {
          grid: { display: false },
          ticks: { color: chartFontColor }
        },
        y: {
          beginAtZero: true,
          grid: { color: chartGridColor },
          ticks: {
            color: chartFontColor,
            callback: function(value){ return '₱ ' + Number(value).toLocaleString(); }
          },
          title: {
            display: true,
            text: 'Amount (₱)',
            color: chartFontColor,
            font: { weight: '700' }
          }
        }
      }
    }
  });
})();

// Members trend chart
(function(){
  const el = document.getElementById('membersChart');
  if (!el) return;

  const modeSel = document.getElementById('memberTrendMode');

  const datasets = {
    all: {
      label: 'All Registrations',
      data: memberAll,
      borderColor: greenMain,
      backgroundColor: 'rgba(22, 163, 74, 0.18)'
    },
    active: {
      label: 'Active Members',
      data: memberActive,
      borderColor: greenDark,
      backgroundColor: 'rgba(22, 163, 74, 0.12)'
    },
    delisted: {
      label: 'Delisted Members',
      data: memberDelisted,
      borderColor: '#111827',
      backgroundColor: 'rgba(17, 24, 39, 0.12)'
    }
  };

  const chart = new Chart(el, {
    type: 'line',
    data: {
      labels: memberLabels,
      datasets: [
        {
          label: datasets.all.label,
          data: datasets.all.data,
          borderColor: datasets.all.borderColor,
          backgroundColor: datasets.all.backgroundColor,
          borderWidth: 3,
          tension: 0.35,
          fill: true,
          pointRadius: 3,
          pointHoverRadius: 5,
          pointBackgroundColor: datasets.all.borderColor,
          pointBorderColor: '#ffffff',
          pointBorderWidth: 2
        }
      ]
    },
    options: {
      responsive: true,
      maintainAspectRatio: false,
      interaction: { mode: 'index', intersect: false },
      plugins: {
        legend: {
          position: 'bottom',
          labels: { usePointStyle: true, boxWidth: 10, padding: 18 }
        },
        tooltip: {
          backgroundColor: '#111827',
          titleColor: '#ffffff',
          bodyColor: '#ffffff',
          padding: 12
        }
      },
      scales: {
        x: {
          grid: { display: false }
        },
        y: {
          beginAtZero: true,
          ticks: { precision: 0 },
          grid: { color: chartGridColor },
          title: {
            display: true,
            text: 'Members',
            color: chartFontColor,
            font: { weight: '700' }
          }
        }
      }
    }
  });

  function applyMode(){
    const mode = (modeSel && modeSel.value) ? modeSel.value : 'all';
    const ds = datasets[mode] || datasets.all;

    chart.data.datasets[0].label = ds.label;
    chart.data.datasets[0].data = ds.data;
    chart.data.datasets[0].borderColor = ds.borderColor;
    chart.data.datasets[0].backgroundColor = ds.backgroundColor;
    chart.data.datasets[0].pointBackgroundColor = ds.borderColor;
    chart.update();
  }

  if (modeSel){
    modeSel.addEventListener('change', applyMode);
    applyMode();
  }
})();

// Sex chart
(function(){
  const el = document.getElementById('sexChart');
  if (!el) return;

  new Chart(el, {
    type: 'doughnut',
    data: {
      labels: sexLabels,
      datasets: [{
        data: sexCounts,
        backgroundColor: ['#16a34a', '#166534', '#6b7280', '#111827', '#dcfce7'],
        borderColor: '#ffffff',
        borderWidth: 3,
        hoverOffset: 6
      }]
    },
    options: {
      responsive: true,
      maintainAspectRatio: false,
      cutout: '62%',
      plugins: {
        legend: {
          position: 'bottom',
          labels: { usePointStyle: true, boxWidth: 10, padding: 16 }
        },
        tooltip: {
          backgroundColor: '#111827',
          titleColor: '#ffffff',
          bodyColor: '#ffffff',
          padding: 12
        }
      }
    }
  });
})();

// Civil status chart
(function(){
  const el = document.getElementById('civilChart');
  if (!el) return;

  new Chart(el, {
    type: 'doughnut',
    data: {
      labels: civilLabels,
      datasets: [{
        data: civilCounts,
        backgroundColor: ['#15803d', '#16a34a', '#6b7280', '#111827', '#dcfce7', '#d1d5db'],
        borderColor: '#ffffff',
        borderWidth: 3,
        hoverOffset: 6
      }]
    },
    options: {
      responsive: true,
      maintainAspectRatio: false,
      cutout: '62%',
      plugins: {
        legend: {
          position: 'bottom',
          labels: { usePointStyle: true, boxWidth: 10, padding: 16 }
        },
        tooltip: {
          backgroundColor: '#111827',
          titleColor: '#ffffff',
          bodyColor: '#ffffff',
          padding: 12
        }
      }
    }
  });
})();

// Address chart
(function(){
  const el = document.getElementById('addressChart');
  if (!el) return;

  const modeSel = document.getElementById('addressMode');

  const sets = {
    province: { labels: provLabels, data: provCounts },
    city:     { labels: cityLabels, data: cityCounts },
    barangay: { labels: brgyLabels, data: brgyCounts }
  };

  function currentMode(){
    const v = (modeSel && modeSel.value) ? modeSel.value : 'province';
    return sets[v] ? v : 'province';
  }

  const init = sets[currentMode()];

  const chart = new Chart(el, {
    type: 'bar',
    data: {
      labels: init.labels,
      datasets: [
        {
          label: 'Members',
          data: init.data,
          backgroundColor: 'rgba(22, 163, 74, 0.78)',
          borderColor: '#166534',
          borderWidth: 1.5,
          borderRadius: 8,
          maxBarThickness: 36
        }
      ]
    },
    options: {
      responsive: true,
      maintainAspectRatio: false,
      plugins: {
        legend: {
          position: 'bottom',
          labels: { usePointStyle: true, boxWidth: 10, padding: 16 }
        },
        tooltip: {
          backgroundColor: '#111827',
          titleColor: '#ffffff',
          bodyColor: '#ffffff',
          padding: 12
        }
      },
      scales: {
        x: {
          grid: { display: false }
        },
        y: {
          beginAtZero: true,
          ticks: { precision: 0 },
          grid: { color: chartGridColor }
        }
      }
    }
  });

  function apply(){
    const s = sets[currentMode()];
    chart.data.labels = s.labels;
    chart.data.datasets[0].data = s.data;
    chart.update();
  }

  if (modeSel){
    modeSel.addEventListener('change', apply);
    apply();
  }
})();
</script>

</body>
</html>