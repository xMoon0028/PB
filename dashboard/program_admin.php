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
    --bg: #f5f7fb;
    --card: #ffffff;
    --border: rgba(15,23,42,.10);
    --muted: rgba(15,23,42,.58);
    --text: rgba(15,23,42,.92);
    --shadow: 0 10px 22px rgba(15,23,42,.06);
    --radius: 14px;
  }

  html, body{ background: var(--bg); margin:0; padding:0; }
  main.page-main{ padding-top: 1px; }

  .page-shell{ width:100%; padding: 12px 14px 26px; }
  .page-wrap{ width:100%; max-width: 1600px; margin:0 auto; }

  .page-head{
    background: var(--card);
    border: 1px solid var(--border);
    border-radius: var(--radius);
    box-shadow: var(--shadow);
    padding: 14px;
  }
  .head-row{
    display:flex;
    justify-content:space-between;
    gap:12px;
    flex-wrap:wrap;
    align-items:flex-start;
  }
  .title{ margin:0; font-weight:800; color: var(--text); font-size: 1.35rem; }
  .sub{
    margin-top: 6px;
    color: var(--muted);
    font-size: .92rem;
    display:flex;
    gap:10px;
    flex-wrap:wrap;
    align-items:center;
  }
  .btn{ border-radius: 10px; font-weight: 700; display:inline-flex; align-items:center; gap: 8px; white-space: nowrap; }
  .btn-sm{ border-radius: 10px; }

  .summary{
    margin-top: 12px;
    display:grid;
    grid-template-columns: repeat(4, minmax(0, 1fr));
    gap: 10px;
  }
  .sum-card{
    background: #fff;
    border: 1px solid rgba(15,23,42,.08);
    border-radius: 12px;
    padding: 10px 12px;
    min-height: 74px;
  }
  .sum-k{ font-size:.78rem; color: var(--muted); }
  .sum-v{ font-weight: 800; color: var(--text); margin-top:2px; font-size: 1.15rem; }

  .panel{
    margin-top: 12px;
    background: var(--card);
    border: 1px solid var(--border);
    border-radius: var(--radius);
    box-shadow: var(--shadow);
    padding: 14px;
  }
  .panel-head{
    display:flex;
    justify-content:space-between;
    align-items:center;
    gap:12px;
    flex-wrap:wrap;
    margin-bottom: 10px;
  }
  .panel-title{
    margin:0;
    font-weight:800;
    color: var(--text);
    display:flex;
    align-items:center;
    gap:10px;
  }
  .panel-title small{ font-weight:600; color: var(--muted); }

  .form-select{
    height: 38px;
    border-radius: 10px;
    border: 1px solid var(--border);
    box-shadow: none !important;
    background-color:#fff;
    background-image: var(--bs-form-select-bg-img);
    background-repeat:no-repeat;
    background-position:right .75rem center;
    background-size:16px 12px;
    padding-right: 2.25rem;
  }

  .chart-grid{
    display:grid;
    grid-template-columns: 1.4fr 1fr;
    gap: 12px;
  }
  .chart-grid-3{
    display:grid;
    grid-template-columns: 1fr 1fr 1.2fr;
    gap: 12px;
    margin-top: 12px;
  }

  .chart-card{
    background: #fff;
    border: 1px solid rgba(15,23,42,.08);
    border-radius: var(--radius);
    box-shadow: var(--shadow);
    padding: 14px;
    overflow:hidden;
  }
  .chart-head{
    display:flex;
    justify-content:space-between;
    align-items:flex-start;
    gap:12px;
    flex-wrap:wrap;
    margin-bottom: 10px;
  }
  .chart-title{ font-weight: 800; color: var(--text); margin:0; }
  .chart-sub{ color: var(--muted); font-size: .86rem; }
  .chart-box{ height: 320px; }
  .chart-box-sm{ height: 260px; }

  .range-chip{
    display:inline-flex; align-items:center; gap:8px;
    padding:.25rem .6rem;
    border-radius:999px;
    border:1px solid rgba(15,23,42,.12);
    background: rgba(15,23,42,.03);
    font-weight: 800;
    font-size: .78rem;
    color: var(--text);
    white-space: nowrap;
  }

  @media (max-width: 992px){
    .summary{ grid-template-columns: 1fr 1fr; }
    .chart-grid, .chart-grid-3{ grid-template-columns: 1fr; }
    .chart-box{ height: 300px; }
  }
  @media (max-width: 576px){
    .summary{ grid-template-columns: 1fr; }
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
            <h2 class="title">Dashboard</h2>
            <div class="sub">
              Reporting Range: <strong><?= h($rangeTitle) ?></strong>
              • Total Members: <strong><?= number_format((int)$total_members) ?></strong>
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

          <form method="get" class="d-flex align-items-center gap-2">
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

              <form method="get" class="d-flex align-items-center gap-2">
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
                    <div class="p-2">
                      <div class="fw-bold mb-1">Yesterday</div>
                      <div class="text-muted small mb-2">Count: <strong><?= count($birthdays['yesterday']) ?></strong></div>
                      <?php if (!$birthdays['yesterday']): ?>
                        <div class="text-muted">No birthdays yesterday.</div>
                      <?php else: ?>
                        <ul class="mb-0 ps-3">
                          <?php foreach ($birthdays['yesterday'] as $b): ?>
                            <li><?= h($b['name']) ?></li>
                          <?php endforeach; ?>
                        </ul>
                      <?php endif; ?>
                    </div>
                  </div>

                  <div class="col-lg-4">
                    <div class="p-2">
                      <div class="fw-bold mb-1">Today</div>
                      <div class="text-muted small mb-2">Count: <strong><?= count($birthdays['today']) ?></strong></div>
                      <?php if (!$birthdays['today']): ?>
                        <div class="text-muted">No birthdays today.</div>
                      <?php else: ?>
                        <ul class="mb-0 ps-3">
                          <?php foreach ($birthdays['today'] as $b): ?>
                            <li><?= h($b['name']) ?></li>
                          <?php endforeach; ?>
                        </ul>
                      <?php endif; ?>
                    </div>
                  </div>

                  <div class="col-lg-4">
                    <div class="p-2">
                      <div class="fw-bold mb-1">Tomorrow</div>
                      <div class="text-muted small mb-2">Count: <strong><?= count($birthdays['tomorrow']) ?></strong></div>
                      <?php if (!$birthdays['tomorrow']): ?>
                        <div class="text-muted">No birthdays tomorrow.</div>
                      <?php else: ?>
                        <ul class="mb-0 ps-3">
                          <?php foreach ($birthdays['tomorrow'] as $b): ?>
                            <li><?= h($b['name']) ?></li>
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
          borderWidth: 2,
          tension: 0.25,
          fill: true,
          pointRadius: 2
        },
        {
          label: 'Previous Period',
          data: donationComparePrev,
          borderWidth: 2,
          tension: 0.25,
          fill: false,
          pointRadius: 2
        }
      ]
    },
    options: {
      responsive: true,
      maintainAspectRatio: false,
      plugins: {
        legend: { position: 'bottom' },
        tooltip: {
          callbacks: {
            label: function(ctx){
              const v = Number(ctx.raw || 0);
              return ` ${ctx.dataset.label}: ₱ ${v.toLocaleString(undefined,{minimumFractionDigits:2,maximumFractionDigits:2})}`;
            }
          }
        }
      },
      scales: { y: { beginAtZero: true, title: { display: true, text: 'Amount (₱)' } } }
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
        borderWidth: 2,
        tension: 0.25,
        fill: true,
        pointRadius: 2
      }]
    },
    options: {
      responsive: true,
      maintainAspectRatio: false,
      plugins: { legend: { position: 'bottom' } },
      scales: { y: { beginAtZero: true, ticks: { precision: 0 }, title: { display: true, text: 'Members' } } }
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
    data: { labels: sexLabels, datasets: [{ data: sexCounts, borderWidth: 1 }] },
    options: { responsive: true, maintainAspectRatio: false, plugins: { legend: { position: 'bottom' } } }
  });
})();

// Civil Status
(function(){
  const el = document.getElementById('civilChart');
  if (!el) return;

  new Chart(el, {
    type: 'doughnut',
    data: { labels: civilLabels, datasets: [{ data: civilCounts, borderWidth: 1 }] },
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
    data: { labels: init.labels, datasets: [{ label: 'Members', data: init.data, borderWidth: 1 }] },
    options: {
      responsive: true,
      maintainAspectRatio: false,
      plugins: { legend: { position: 'bottom' } },
      scales: { y: { beginAtZero: true, ticks: { precision: 0 } } }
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