<?php
include("../config.php");
checkLogin();

// Restrict to Program Admin only
if (($_SESSION['role'] ?? '') !== 'program_admin') {
    header("Location: ../auth/login.php");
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
    $t = $conn->real_escape_string($table);
    $r = $conn->query("SHOW TABLES LIKE '{$t}'");
    return $r && $r->num_rows > 0;
}
function getColumns(mysqli $conn, string $table): array {
    $t = $conn->real_escape_string($table);
    $res = $conn->query("SHOW COLUMNS FROM `{$t}`");
    if (!$res) return [];
    $cols = [];
    while ($r = $res->fetch_assoc()) $cols[] = $r['Field'];
    return $cols;
}
function pickFirstColumn(array $cols, array $candidates): ?string {
    foreach ($candidates as $c) if (in_array($c, $cols, true)) return $c;
    return null;
}
function formatPeso($n): string {
    return "₱ " . number_format((float)$n, 2);
}
/** Safe template replace (avoids sprintf issues with % in DATE_FORMAT) */
function tpl(string $template, string $col): string {
    return str_replace('{col}', $col, $template);
}
function top10WithOthers(mysqli $conn, string $col): array {
    $colEsc = $conn->real_escape_string($col);
    $colSql = "`{$colEsc}`";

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
    $sumTop = 0;

    foreach ($top as $r) {
        $labels[] = (string)($r['label'] ?? 'Unknown');
        $counts[] = (int)($r['cnt'] ?? 0);
        $sumTop  += (int)($r['cnt'] ?? 0);
    }

    $total = (int)(qrow($conn, "SELECT COUNT(*) AS cnt FROM members")['cnt'] ?? 0);
    $others = max(0, $total - $sumTop);

    if ($others > 0) {
        $labels[] = "Others";
        $counts[] = $others;
    }

    return [$labels, $counts];
}
function isValidYmd(?string $s): bool {
    if (!$s) return false;
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $s)) return false;
    return strtotime($s) !== false;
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
 * Chart filter: day / month / year (for members + other charts)
 */
$group_by = $_GET['group_by'] ?? 'month';
if (!in_array($group_by, ['day', 'month', 'year'], true)) $group_by = 'month';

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
 * ================== FETCH DATA ==================
 */

/**
 * ✅ Donations:
 * - How much (date-to-date)
 * - Comparison data (graph): current period vs previous same-length period
 */
$total_donations = 0.0;          // lifetime total (still used in summary if you want)
$donRangeTotal = 0.0;            // current date-to-date total
$donPrevTotal  = 0.0;            // previous period total
$donChangePct  = null;           // % change (vs prev)
$donChangeDir  = "";             // up/down/flat

$donationChartError = "";

// Comparison chart arrays (daily)
$donCompLabels  = [];
$donCompCurrent = [];
$donCompPrev    = [];

// (optional) keep old trend arrays if you still want (not shown by default here)
$donLabels = [];
$donAmounts = [];

$donDateCol = null;
$donAmountCol = null;

// Date range inputs (defaults to last 30 days)
$don_from = $_GET['don_from'] ?? '';
$don_to   = $_GET['don_to'] ?? '';

if (!isValidYmd($don_to))   $don_to = date('Y-m-d');
if (!isValidYmd($don_from)) $don_from = date('Y-m-d', strtotime($don_to . ' -29 day'));

// normalize order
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
    $donAmountCol = pickFirstColumn($donCols, ['amount','donation_amount','donated_amount','total_amount','value']);
    $donDateCol   = pickFirstColumn($donCols, ['donation_date','date','donated_at','donation_time','created_at','timestamp','datetime']);

    if ($donAmountCol && $donDateCol) {
        $dateColSql = "`{$donDateCol}`";
        $amtColSql  = "`{$donAmountCol}`";

        // lifetime total (optional)
        $row = qrow($conn, "SELECT COALESCE(SUM($amtColSql),0) AS total FROM donations");
        $total_donations = (float)($row['total'] ?? 0);

        $fromEsc = $conn->real_escape_string($don_from);
        $toEsc   = $conn->real_escape_string($don_to);
        $pFromEsc = $conn->real_escape_string($prev_from);
        $pToEsc   = $conn->real_escape_string($prev_to);

        // ✅ Date-to-date total
        $rowCur = qrow($conn, "
            SELECT COALESCE(SUM($amtColSql),0) AS total
            FROM donations
            WHERE DATE($dateColSql) BETWEEN '{$fromEsc}' AND '{$toEsc}'
        ");
        $donRangeTotal = (float)($rowCur['total'] ?? 0);

        // ✅ Previous same-length period total
        $rowPrev = qrow($conn, "
            SELECT COALESCE(SUM($amtColSql),0) AS total
            FROM donations
            WHERE DATE($dateColSql) BETWEEN '{$pFromEsc}' AND '{$pToEsc}'
        ");
        $donPrevTotal = (float)($rowPrev['total'] ?? 0);

        if ($donPrevTotal > 0) {
            $donChangePct = (($donRangeTotal - $donPrevTotal) / $donPrevTotal) * 100.0;
        } elseif ($donRangeTotal > 0) {
            $donChangePct = 100.0;
        } else {
            $donChangePct = 0.0;
        }

        if ($donRangeTotal > $donPrevTotal) $donChangeDir = "up";
        elseif ($donRangeTotal < $donPrevTotal) $donChangeDir = "down";
        else $donChangeDir = "flat";

        // ✅ Daily comparison series: current vs previous (aligned by day index)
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

        $startTs  = strtotime($don_from);
        $pStartTs = strtotime($prev_from);

        for ($i = 0; $i < $periodDays; $i++) {
            $curDate  = date('Y-m-d', $startTs + ($i * 86400));
            $prevDate = date('Y-m-d', $pStartTs + ($i * 86400));

            $donCompLabels[]  = date('M d', strtotime($curDate));
            $donCompCurrent[] = (float)($curMap[$curDate] ?? 0);
            $donCompPrev[]    = (float)($prevMap[$prevDate] ?? 0);
        }

        // (optional) old trend chart based on group_by and rangeTitle (kept safe)
        $bucket = tpl($bucketTpl, $dateColSql);
        $label  = tpl($labelTpl,  $dateColSql);
        $where  = tpl($whereTpl,  $dateColSql);

        $rows = qall($conn, "
            SELECT
              {$bucket} AS bucket_key,
              {$label}  AS label,
              COALESCE(SUM({$amtColSql}),0) AS amount
            FROM donations
            WHERE {$where}
            GROUP BY bucket_key, label
            ORDER BY bucket_key ASC
        ");
        foreach ($rows as $r) {
            $donLabels[]  = $r['label'];
            $donAmounts[] = (float)$r['amount'];
        }
    } elseif (!$donationChartError) {
        $donationChartError = "Donations chart unavailable: required columns not found (date + amount).";
    }
} else {
    $donationChartError = "Donations chart unavailable: donations table not found.";
}

/** Members stats + switchable members trend + analytics */
$total_members = 0;
$active_members = 0;
$delisted_members = 0;

$memberChartError = "";
$memLabels = [];
$memAll = [];
$memActive = [];
$memDelisted = [];

$memCols = [];
$memDateCol = null;

if (tableExists($conn, "members")) {
    $total_members    = (int)(qrow($conn, "SELECT COUNT(*) AS cnt FROM members")['cnt'] ?? 0);
    $active_members   = (int)(qrow($conn, "SELECT COUNT(*) AS cnt FROM members WHERE status='active'")['cnt'] ?? 0);
    $delisted_members = (int)(qrow($conn, "SELECT COUNT(*) AS cnt FROM members WHERE status='inactive'")['cnt'] ?? 0);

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
            $memLabels[]   = $labelsByKey[$k];
            $memAll[]      = (int)($allByKey[$k] ?? 0);
            $memActive[]   = (int)($activeByKey[$k] ?? 0);
            $memDelisted[] = (int)($inactiveByKey[$k] ?? 0);
        }
    } else {
        $memberChartError = "Member trend chart unavailable: created date column not found in members table.";
    }
} else {
    $memberChartError = "Member trend chart unavailable: members table not found.";
}

/** ✅ Birthdays: Yesterday / Today / Tomorrow */
$birthdaysError = "";
$birthdays = ['yesterday' => [], 'today' => [], 'tomorrow' => []];

$hasInstitution = !empty($memCols) && in_array('institution_name', $memCols, true);
$bdayCol = !empty($memCols) ? pickFirstColumn($memCols, ['birth_date','birthdate','birthday','date_of_birth','dob','bday']) : null;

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
        $name = ($instName !== '')
            ? $instName
            : trim(($m['last_name'] ?? '') . ', ' . ($m['first_name'] ?? '') . ' ' . ($m['middle_name'] ?? ''));

        $grp = (string)($m['grp'] ?? '');
        if (!isset($birthdays[$grp])) continue;

        $birthdays[$grp][] = [
            'name' => $name ?: '—',
            'birthdate' => $m['birthdate'] ?? ''
        ];
    }
} elseif (!empty($memCols)) {
    $birthdaysError = "Birthday column not found in members table (birth_date / birthday / dob).";
}

/** Analytics: Sex, Civil Status, Address */
$sexLabels = [];
$sexCounts = [];
$sexError = "";

$civilLabels = [];
$civilCounts = [];
$civilError = "";

$addrMode = $_GET['addr_mode'] ?? 'province';
if (!in_array($addrMode, ['province','city','barangay'], true)) $addrMode = 'province';

$provLabels = []; $provCounts = [];
$cityLabels = []; $cityCounts = [];
$brgyLabels = []; $brgyCounts = [];
$addrError = "";

if (!empty($memCols)) {
    $hasSex = in_array('sex', $memCols, true);
    $hasCivil = in_array('civil_status', $memCols, true);
    $hasProv = in_array('province', $memCols, true);
    $hasCity = in_array('city', $memCols, true);
    $hasBrgy = in_array('barangay', $memCols, true);

    if ($hasSex) {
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

    if ($hasCivil) {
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

    if ($hasProv) [$provLabels, $provCounts] = top10WithOthers($conn, 'province');
    if ($hasCity) [$cityLabels, $cityCounts] = top10WithOthers($conn, 'city');
    if ($hasBrgy) [$brgyLabels, $brgyCounts] = top10WithOthers($conn, 'barangay');

    if (!$hasProv && !$hasCity && !$hasBrgy) $addrError = "No address columns found (province/city/barangay).";
}

$hasChampions = tableExists($conn, "champions");
$total_champions = 0; $active_champions = 0; $inactive_champions = 0;
$champion_vicariate = []; $champion_parish = [];

if ($hasChampions) {
    $total_champions   = (int)(qrow($conn, "SELECT COUNT(*) AS cnt FROM champions")['cnt'] ?? 0);
    $active_champions  = (int)(qrow($conn, "SELECT COUNT(*) AS cnt FROM champions WHERE status='active'")['cnt'] ?? 0);
    $inactive_champions= (int)(qrow($conn, "SELECT COUNT(*) AS cnt FROM champions WHERE status='inactive'")['cnt'] ?? 0);

    $champion_vicariate = qall($conn, "
        SELECT COALESCE(NULLIF(TRIM(vicariate),''),'Unknown') AS vicariate, COUNT(*) AS cnt
        FROM champions
        GROUP BY vicariate
        ORDER BY cnt DESC, vicariate ASC
        LIMIT 3
    ");
    $champion_parish = qall($conn, "
        SELECT COALESCE(NULLIF(TRIM(parish),''),'Unknown') AS parish, COUNT(*) AS cnt
        FROM champions
        GROUP BY parish
        ORDER BY cnt DESC, parish ASC
        LIMIT 3
    ");
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<title>Program Admin Dashboard</title>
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
    --ink:#111827;
    --muted:#6b7280;
    --line:#e5e7eb;
    --line-dark:#d1d5db;
    --card:#ffffff;
    --bg:#f6f8f7;
    --shadow-sm:0 6px 18px rgba(15,23,42,.05);
    --shadow-md:0 16px 34px rgba(15,23,42,.08);
    --radius:18px;
    --radius-sm:14px;
  }

  html,body{
    margin:0;
    padding:0;
    color:var(--ink);
    font-family:Inter,system-ui,-apple-system,BlinkMacSystemFont,"Segoe UI",sans-serif;
    background:
      radial-gradient(circle at top left, rgba(22,163,74,.08), transparent 28%),
      linear-gradient(180deg,#fbfdfc 0%,var(--bg) 100%);
  }

  main.page-main{padding-top:4px;}
  .page-shell{width:100%;padding:18px 18px 34px;}
  .page-wrap{width:100%;max-width:1600px;margin:0 auto;}

  .page-head,.panel,.chart-card,.sum-card{
    background:rgba(255,255,255,.96);
    border:1px solid rgba(17,24,39,.08);
    box-shadow:var(--shadow-sm);
  }

  .page-head{
    border-radius:20px;
    border-left:6px solid var(--green-500);
    padding:18px;
    position:relative;
    overflow:hidden;
  }
  .page-head:after{
    content:"";
    position:absolute;
    right:-70px;
    bottom:-80px;
    width:220px;
    height:220px;
    background:radial-gradient(circle,rgba(22,163,74,.12),transparent 68%);
    pointer-events:none;
  }

  .head-row,.panel-head,.chart-head{
    display:flex;
    justify-content:space-between;
    align-items:flex-start;
    gap:14px;
    flex-wrap:wrap;
  }

  .title{margin:0;font-size:1.5rem;font-weight:900;letter-spacing:-.025em;color:var(--green-900);}
  .sub{margin-top:9px;color:var(--muted);font-size:.92rem;display:flex;gap:10px;flex-wrap:wrap;align-items:center;}
  .sub strong{color:var(--green-800);}

  .range-chip,.metric-chip{
    display:inline-flex;
    align-items:center;
    gap:7px;
    padding:6px 10px;
    border-radius:999px;
    background:var(--green-50);
    border:1px solid rgba(22,163,74,.18);
    color:var(--green-900);
    font-size:.78rem;
    font-weight:800;
    white-space:nowrap;
  }

  .summary{margin-top:16px;display:grid;grid-template-columns:repeat(4,minmax(0,1fr));gap:12px;}
  .sum-card{border-radius:var(--radius-sm);padding:14px 14px 13px;min-height:92px;position:relative;overflow:hidden;transition:.18s ease;}
  .sum-card:before{content:"";position:absolute;left:0;top:0;bottom:0;width:4px;background:linear-gradient(180deg,var(--green-500),var(--green-700));}
  .sum-card:hover,.chart-card:hover{transform:translateY(-2px);box-shadow:var(--shadow-md);border-color:rgba(22,163,74,.24);}
  .sum-k{font-size:.75rem;color:var(--muted);text-transform:uppercase;letter-spacing:.06em;font-weight:800;}
  .sum-v{font-weight:900;color:var(--green-800);margin-top:6px;font-size:1.28rem;letter-spacing:-.02em;}

  .panel{margin-top:14px;border-radius:var(--radius);padding:16px;border-top:4px solid var(--green-500);box-shadow:var(--shadow-md);}
  .panel-head{margin-bottom:14px;align-items:center;}
  .panel-title{margin:0;font-weight:900;color:var(--green-900);display:flex;align-items:center;gap:10px;letter-spacing:-.01em;}
  .panel-title i{color:var(--green-500);}
  .panel-title small{font-weight:700;color:var(--muted);}

  .chart-grid{display:grid;grid-template-columns:1.4fr 1fr;gap:14px;}
  .chart-grid-3{display:grid;grid-template-columns:1fr 1fr 1.2fr;gap:14px;margin-top:14px;}
  .chart-card{border-radius:var(--radius);padding:15px;overflow:hidden;transition:.18s ease;}
  .chart-head{margin-bottom:12px;padding-bottom:10px;border-bottom:1px solid var(--line);align-items:center;}
  .chart-title{font-weight:900;color:var(--ink);margin:0;font-size:1rem;letter-spacing:-.01em;}
  .chart-sub{color:var(--muted);font-size:.86rem;margin-top:4px;display:flex;gap:8px;flex-wrap:wrap;align-items:center;}
  .chart-box{height:325px;}
  .chart-box-sm{height:265px;}

  .btn{border-radius:12px;font-weight:800;display:inline-flex;align-items:center;gap:8px;white-space:nowrap;box-shadow:none!important;}
  .btn-primary{background:linear-gradient(135deg,var(--green-600),var(--green-500));border:none;color:#fff;}
  .btn-primary:hover{background:linear-gradient(135deg,var(--green-700),var(--green-600));transform:translateY(-1px);}
  .form-control,.form-select{border-radius:12px;border:1px solid var(--line-dark);min-height:38px;color:var(--ink);box-shadow:none!important;}
  .form-control:focus,.form-select:focus{border-color:rgba(22,163,74,.5);box-shadow:0 0 0 .2rem rgba(22,163,74,.14)!important;}
  .form-select{background-color:#fff;background-image:var(--bs-form-select-bg-img);background-repeat:no-repeat;background-position:right .75rem center;background-size:16px 12px;padding-right:2.25rem;}
  .alert-warning{background:#fffbea;border:1px solid #fde68a;color:#854d0e;border-radius:12px;}
  .text-muted{color:var(--muted)!important;}

  .birthday-card{background:#f9fafb;border:1px solid var(--line);border-radius:14px;padding:12px;height:100%;}
  .birthday-list{list-style:none;margin:0;padding:0;}
  .birthday-list li{display:flex;align-items:center;gap:10px;padding:9px 10px;border-radius:10px;background:#fff;border:1px solid var(--line);margin-bottom:8px;}
  .birthday-dot{width:10px;height:10px;border-radius:50%;background:var(--green-500);flex:0 0 10px;}
  .simple-list{list-style:none;margin:0;padding:0;}
  .simple-list li{display:flex;justify-content:space-between;gap:12px;padding:10px 0;border-bottom:1px solid var(--line);}
  .simple-list li:last-child{border-bottom:0;}

  @media (max-width:1200px){.chart-grid-3{grid-template-columns:1fr;}}
  @media (max-width:992px){.summary{grid-template-columns:1fr 1fr;}.chart-grid{grid-template-columns:1fr;}.chart-box{height:300px;}}
  @media (max-width:576px){.page-shell{padding:14px 12px 28px;}.summary{grid-template-columns:1fr;}.title{font-size:1.3rem;}.chart-head{align-items:flex-start;}.d-flex[method],form.d-flex{width:100%;}.form-control[style],.form-select[style]{width:100%!important;min-width:0!important;}}
/* Mobile responsiveness fixes */
img,
canvas,
table {
  max-width: 100%;
}

.page-shell {
  overflow-x: hidden;
}

.chart-card,
.panel,
.sum-card {
  min-width: 0;
}

.chart-head,
.head-row,
.panel > .d-flex {
  min-width: 0;
}

.chart-head > div,
.head-row > div {
  min-width: 0;
}

.chart-grid,
.chart-grid-3 {
  grid-template-columns: minmax(0, 1fr);
}

.table-card {
  overflow-x: auto;
}

.table-responsive {
  width: 100%;
  overflow-x: auto;
  -webkit-overflow-scrolling: touch;
}

@media (max-width: 992px) {
  .chart-grid,
  .chart-grid-3 {
    grid-template-columns: 1fr;
  }

  .summary {
    grid-template-columns: repeat(2, minmax(0, 1fr));
  }

  .chart-head {
    flex-direction: column;
    align-items: stretch;
  }

  .chart-head form,
  .chart-head .d-flex {
    width: 100%;
  }
}

@media (max-width: 768px) {
  .page-shell {
    padding: 12px 10px 24px;
  }

  .page-head,
  .panel {
    padding: 13px;
    border-radius: 16px;
  }

  .summary {
    grid-template-columns: 1fr;
  }

  .title {
    font-size: 1.35rem;
  }

  .sub {
    display: grid;
    grid-template-columns: 1fr;
    width: 100%;
  }

  .badge-soft {
    width: 100%;
    justify-content: center;
    text-align: center;
  }

  .section-title {
    font-size: .95rem;
  }

  .chart-head form {
    display: grid !important;
    grid-template-columns: 1fr;
  }

  .chart-head form .form-control,
  .chart-head form .form-select,
  .chart-head form .btn,
  .chart-head select,
  #memberTrendMode,
  #addressMode {
    width: 100% !important;
    min-width: 0 !important;
  }

  .chart-box {
    height: 260px;
  }

  .chart-box-sm {
    height: 235px;
  }

  .birthday-list li {
    align-items: flex-start;
  }

  .table {
    min-width: 620px;
  }
}

@media (max-width: 480px) {
  .page-shell {
    padding-left: 8px;
    padding-right: 8px;
  }

  .page-head,
  .panel,
  .chart-card {
    padding: 11px;
  }

  .sum-v {
    font-size: 1.35rem;
  }

  .sum-k {
    font-size: .68rem;
  }

  .chart-title {
    font-size: .92rem;
  }

  .chart-sub {
    font-size: .78rem;
  }

  .chart-box {
    height: 240px;
  }

  .chart-box-sm {
    height: 220px;
  }

  .mini-stat {
    width: 100%;
    border-radius: 12px;
  }

  .btn,
  .form-control,
  .form-select {
    font-size: .85rem;
  }

  .table thead th,
  .table tbody td {
    padding: 10px;
    font-size: .84rem;
  }
}
</style>
</head>

<body>
<?php include '../includes/navbar.php'; ?>

<main class="page-main">
  <div class="page-shell">
    <div class="page-wrap">

      <div class="page-head">
        <div class="head-row">
          <div>
            <h2 class="title">Program Admin Dashboard</h2>
            <div class="sub">
              <span class="metric-chip"><i class="fa fa-calendar"></i> Reporting Range: <strong><?= h($rangeTitle) ?></strong></span>
              <span class="metric-chip"><i class="fa fa-users"></i> Total Members: <strong><?= number_format((int)$total_members) ?></strong></span>
            </div>
          </div>
        </div>

        <!-- ✅ Updated donations card (date-to-date) + comparison -->
        <div class="summary">
          <div class="sum-card">
            <div class="sum-k">Donations (<?= h($don_from) ?> to <?= h($don_to) ?>)</div>
            <div class="sum-v"><?= h(formatPeso($donRangeTotal)) ?></div>
            <div class="text-muted small mt-1">
              Prev (<?= h($prev_from) ?> to <?= h($prev_to) ?>):
              <strong><?= h(formatPeso($donPrevTotal)) ?></strong>
              <?php if ($donChangePct !== null): ?>
                •
                <?php
                  $pct = (float)$donChangePct;
                  $arrow = ($donChangeDir === 'up') ? '↑' : (($donChangeDir === 'down') ? '↓' : '→');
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
            <div class="sum-k">Group By</div>
            <div class="sum-v text-capitalize"><?= h($group_by) ?></div>
          </div>
        </div>
      </div>

      <!-- Trends -->
      <div class="panel">
        <div class="panel-head">
          <h5 class="panel-title">
            <i class="fa fa-chart-line"></i> Trends
            <small>Donations + Members</small>
          </h5>

          <form method="get" class="d-flex align-items-center gap-2 flex-wrap">
            <!-- keep donation date range in the URL when changing group_by -->
            <input type="hidden" name="don_from" value="<?= h($don_from) ?>">
            <input type="hidden" name="don_to" value="<?= h($don_to) ?>">
            <input type="hidden" name="addr_mode" value="<?= h($addrMode) ?>">

            <div class="text-muted small">Group by</div>
            <select class="form-select" name="group_by" onchange="this.form.submit()" style="min-width: 230px;">
              <option value="day"   <?= $group_by==='day'?'selected':'' ?>>Daily (last 30 days)</option>
              <option value="month" <?= $group_by==='month'?'selected':'' ?>>Monthly (last 12 months)</option>
              <option value="year"  <?= $group_by==='year'?'selected':'' ?>>Yearly (last 5 years)</option>
            </select>
          </form>
        </div>

        <div class="chart-grid">
          <!-- ✅ Donations (date-to-date + comparison graph) -->
          <div class="chart-card">
            <div class="chart-head">
              <div>
                <div class="chart-title">Donations (Date to Date)</div>
                <div class="chart-sub">
                  <span class="range-chip">Current: <?= h($don_from) ?> → <?= h($don_to) ?></span>
                  <span class="range-chip">Previous: <?= h($prev_from) ?> → <?= h($prev_to) ?></span>
                </div>
              </div>

              <form method="get" class="d-flex align-items-center gap-2 flex-wrap">
                <input type="hidden" name="group_by" value="<?= h($group_by) ?>">
                <input type="hidden" name="addr_mode" value="<?= h($addrMode) ?>">

                <div class="text-muted small">From</div>
                <input type="date" class="form-control" name="don_from" value="<?= h($don_from) ?>" style="width:160px;">
                <div class="text-muted small">To</div>
                <input type="date" class="form-control" name="don_to" value="<?= h($don_to) ?>" style="width:160px;">
                <button class="btn btn-primary" type="submit"><i class="fa fa-filter"></i> Apply</button>
              </form>
            </div>

            <?php if ($donationChartError): ?>
              <div class="alert alert-warning mb-0">
                <strong>Chart unavailable.</strong> <?= h($donationChartError) ?>
              </div>
            <?php else: ?>
              <div class="d-flex flex-wrap gap-3 mb-2">
                <div class="text-muted small">Total (Current): <strong><?= h(formatPeso($donRangeTotal)) ?></strong></div>
                <div class="text-muted small">Total (Previous): <strong><?= h(formatPeso($donPrevTotal)) ?></strong></div>
              </div>
              <div class="chart-box">
                <canvas id="donationCompareChart"></canvas>
              </div>
            <?php endif; ?>
          </div>

          <!-- Members (switchable) -->
          <div class="chart-card">
            <div class="chart-head">
              <div>
                <div class="chart-title">Members Trend</div>
                <div class="chart-sub">Switch view • <?= h($rangeTitle) ?></div>
              </div>

              <div class="d-flex align-items-center gap-2">
                <div class="text-muted small">Show</div>
                <select id="memberTrendMode" class="form-select" style="min-width: 180px;">
                  <option value="all">All</option>
                  <option value="active">Active</option>
                  <option value="delisted">Delisted</option>
                </select>
              </div>
            </div>

            <?php if ($memberChartError): ?>
              <div class="alert alert-light border mb-0">
                <strong>Members chart note:</strong> <?= h($memberChartError) ?>
              </div>
            <?php else: ?>
              <div class="chart-box">
                <canvas id="membersChart"></canvas>
              </div>
            <?php endif; ?>
          </div>
        </div>

        <!-- ✅ BIRTHDAYS (placed ABOVE analytics) -->
        <div class="row g-3 mt-3">
          <div class="col-12">
            <div class="chart-card">
              <div class="chart-head">
                <div>
                  <div class="chart-title"><i class="fa fa-cake-candles me-2"></i>Birthdays</div>
                  <div class="chart-sub">Yesterday • Today • Tomorrow</div>
                </div>
                <div class="text-muted small">
                  <?php if (!$birthdaysError): ?>
                    Total: <strong><?= count($birthdays['yesterday']) + count($birthdays['today']) + count($birthdays['tomorrow']) ?></strong>
                  <?php endif; ?>
                </div>
              </div>

              <?php if ($birthdaysError): ?>
                <div class="alert alert-warning mb-0"><?= h($birthdaysError) ?></div>
              <?php else: ?>
                <div class="row g-3">
                  <div class="col-lg-4">
                    <div class="birthday-card">
                      <div class="fw-bold mb-1">Yesterday</div>
                      <div class="text-muted small mb-2">Count: <strong><?= count($birthdays['yesterday']) ?></strong></div>
                      <?php if (!$birthdays['yesterday']): ?>
                        <div class="text-muted">No birthdays yesterday.</div>
                      <?php else: ?>
                        <ul class="birthday-list">
                          <?php foreach ($birthdays['yesterday'] as $b): ?>
                            <li><span class="birthday-dot"></span><span><?= h($b['name']) ?></span></li>
                          <?php endforeach; ?>
                        </ul>
                      <?php endif; ?>
                    </div>
                  </div>

                  <div class="col-lg-4">
                    <div class="birthday-card">
                      <div class="fw-bold mb-1">Today</div>
                      <div class="text-muted small mb-2">Count: <strong><?= count($birthdays['today']) ?></strong></div>
                      <?php if (!$birthdays['today']): ?>
                        <div class="text-muted">No birthdays today.</div>
                      <?php else: ?>
                        <ul class="birthday-list">
                          <?php foreach ($birthdays['today'] as $b): ?>
                            <li><span class="birthday-dot"></span><span><?= h($b['name']) ?></span></li>
                          <?php endforeach; ?>
                        </ul>
                      <?php endif; ?>
                    </div>
                  </div>

                  <div class="col-lg-4">
                    <div class="birthday-card">
                      <div class="fw-bold mb-1">Tomorrow</div>
                      <div class="text-muted small mb-2">Count: <strong><?= count($birthdays['tomorrow']) ?></strong></div>
                      <?php if (!$birthdays['tomorrow']): ?>
                        <div class="text-muted">No birthdays tomorrow.</div>
                      <?php else: ?>
                        <ul class="birthday-list">
                          <?php foreach ($birthdays['tomorrow'] as $b): ?>
                            <li><span class="birthday-dot"></span><span><?= h($b['name']) ?></span></li>
                          <?php endforeach; ?>
                        </ul>
                      <?php endif; ?>
                    </div>
                  </div>
                </div>
              <?php endif; ?>
            </div>
          </div>
        </div>

        <!-- Analytics -->
        <div class="chart-grid-3">
          <!-- Sex -->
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

          <!-- Civil Status -->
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

          <!-- Address -->
          <div class="chart-card">
            <div class="chart-head">
              <div>
                <div class="chart-title">Address</div>
                <div class="chart-sub">Top 10 + Others</div>
              </div>
              <div class="d-flex align-items-center gap-2">
                <div class="text-muted small">By</div>
                <select id="addressMode" class="form-select" style="min-width: 160px;">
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

      <!-- Champions (kept) -->
      <?php if ($hasChampions): ?>
      <div class="panel">
        <div class="panel-head">
          <h5 class="panel-title">
            <i class="fa fa-star"></i> Champions Overview
            <small>Quick summary</small>
          </h5>
        </div>

        <div class="row g-3">
          <div class="col-md-4">
            <div class="sum-card h-100">
              <div class="sum-k">Total Champions</div>
              <div class="sum-v"><?= number_format((int)$total_champions) ?></div>
            </div>
          </div>
          <div class="col-md-4">
            <div class="sum-card h-100">
              <div class="sum-k">Active</div>
              <div class="sum-v"><?= number_format((int)$active_champions) ?></div>
            </div>
          </div>
          <div class="col-md-4">
            <div class="sum-card h-100">
              <div class="sum-k">Inactive</div>
              <div class="sum-v"><?= number_format((int)$inactive_champions) ?></div>
            </div>
          </div>
        </div>

        <div class="row g-3 mt-1">
          <div class="col-md-6">
            <div class="chart-card h-100">
              <div class="chart-title mb-2">Top Vicariates</div>
              <?php if (!empty($champion_vicariate)): ?>
                <ul class="mb-0">
                  <?php foreach ($champion_vicariate as $v): ?>
                    <li><?= h($v['vicariate']) ?> — <?= (int)$v['cnt'] ?></li>
                  <?php endforeach; ?>
                </ul>
              <?php else: ?>
                <div class="text-muted">No data.</div>
              <?php endif; ?>
            </div>
          </div>
          <div class="col-md-6">
            <div class="chart-card h-100">
              <div class="chart-title mb-2">Top Parishes</div>
              <?php if (!empty($champion_parish)): ?>
                <ul class="mb-0">
                  <?php foreach ($champion_parish as $p): ?>
                    <li><?= h($p['parish']) ?> — <?= (int)$p['cnt'] ?></li>
                  <?php endforeach; ?>
                </ul>
              <?php else: ?>
                <div class="text-muted">No data.</div>
              <?php endif; ?>
            </div>
          </div>
        </div>
      </div>
      <?php endif; ?>

    </div>
  </div>
</main>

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
const grayLine = '#6b7280';
Chart.defaults.color = chartFontColor;
Chart.defaults.font.family = 'Inter, system-ui, -apple-system, BlinkMacSystemFont, "Segoe UI", sans-serif';

// ✅ Donations comparison chart
(function(){
  const el = document.getElementById('donationCompareChart');
  if (!el) return;

  new Chart(el, {
    type: 'line',
    data: {
      labels: donationCompareLabels,
      datasets: [
        {
          label: 'Current Period',
          data: donationCompareCurrent,
          borderColor: greenMain,
          backgroundColor: 'rgba(22, 163, 74, 0.16)',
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
          borderWidth: 2,
          tension: 0.35,
          fill: false,
          pointRadius: 2,
          pointHoverRadius: 4,
          pointBackgroundColor: grayLine,
          pointBorderColor: '#ffffff',
          pointBorderWidth: 2,
          borderDash: [6,5]
        }
      ]
    },
    options: {
      responsive: true,
      maintainAspectRatio: false,
      plugins: {
        legend: { position: 'bottom', labels: { usePointStyle: true, boxWidth: 10, padding: 18 } },
        tooltip: {
          callbacks: {
            label: function(ctx){
              const v = Number(ctx.raw || 0);
              return ` ${ctx.dataset.label}: ₱ ${v.toLocaleString(undefined,{minimumFractionDigits:2,maximumFractionDigits:2})}`;
            }
          }
        }
      },
      scales: { x: { grid: { display: false } }, y: { beginAtZero: true, grid: { color: chartGridColor }, title: { display: true, text: 'Amount (₱)', font: { weight: '700' } } } }
    }
  });
})();

// Members trend (switchable)
(function(){
  const el = document.getElementById('membersChart');
  if (!el) return;

  const modeSel = document.getElementById('memberTrendMode');

  const datasets = {
    all:      { label: 'All Members',      data: memberAll },
    active:   { label: 'Active Members',   data: memberActive },
    delisted: { label: 'Delisted Members', data: memberDelisted }
  };

  const chart = new Chart(el, {
    type: 'line',
    data: {
      labels: memberLabels,
      datasets: [{
        label: datasets.all.label,
        data: datasets.all.data,
        borderColor: greenMain,
        backgroundColor: 'rgba(22, 163, 74, 0.14)',
        borderWidth: 3,
        tension: 0.35,
        fill: true,
        pointRadius: 3,
        pointHoverRadius: 5,
        pointBackgroundColor: greenMain,
        pointBorderColor: '#ffffff',
        pointBorderWidth: 2
      }]
    },
    options: {
      responsive: true,
      maintainAspectRatio: false,
      plugins: { legend: { position: 'bottom', labels: { usePointStyle: true, boxWidth: 10, padding: 18 } } },
      scales: { x: { grid: { display: false } }, y: { beginAtZero: true, ticks: { precision: 0 }, grid: { color: chartGridColor }, title: { display: true, text: 'Members', font: { weight: '700' } } } }
    }
  });

  function applyMode(){
    const mode = (modeSel && modeSel.value) ? modeSel.value : 'all';
    const ds = datasets[mode] || datasets.all;
    chart.data.datasets[0].label = ds.label;
    chart.data.datasets[0].data  = ds.data;
    chart.update();
  }

  if (modeSel){
    modeSel.addEventListener('change', applyMode);
    applyMode();
  }
})();

// Sex
(function(){
  const el = document.getElementById('sexChart');
  if (!el) return;

  new Chart(el, {
    type: 'doughnut',
    data: { labels: sexLabels, datasets: [{ data: sexCounts, backgroundColor: ['#16a34a','#166534','#6b7280','#111827','#dcfce7'], borderColor: '#ffffff', borderWidth: 3, hoverOffset: 6 }] },
    options: { responsive: true, maintainAspectRatio: false, plugins: { legend: { position: 'bottom' } } }
  });
})();

// Civil Status
(function(){
  const el = document.getElementById('civilChart');
  if (!el) return;

  new Chart(el, {
    type: 'doughnut',
    data: { labels: civilLabels, datasets: [{ data: civilCounts, backgroundColor: ['#15803d','#16a34a','#6b7280','#111827','#dcfce7','#d1d5db'], borderColor: '#ffffff', borderWidth: 3, hoverOffset: 6 }] },
    options: { responsive: true, maintainAspectRatio: false, plugins: { legend: { position: 'bottom' } } }
  });
})();

// Address (switchable)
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
    data: { labels: init.labels, datasets: [{ label: 'Members', data: init.data, backgroundColor: 'rgba(22, 163, 74, 0.78)', borderColor: greenDark, borderWidth: 1.5, borderRadius: 8, maxBarThickness: 36 }] },
    options: {
      responsive: true,
      maintainAspectRatio: false,
      plugins: { legend: { position: 'bottom', labels: { usePointStyle: true, boxWidth: 10, padding: 16 } } },
      scales: { x: { grid: { display: false } }, y: { beginAtZero: true, ticks: { precision: 0 }, grid: { color: chartGridColor } } }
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

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>