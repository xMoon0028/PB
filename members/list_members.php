<?php
ini_set('display_errors', '1');
ini_set('display_startup_errors', '1');
error_reporting(E_ALL);

session_start();
require_once __DIR__ . "/../config.php";
checkLogin();

if (!isset($_SESSION['role'])) {
    header("Location: " . BASE_URL . "/auth/login.php");
    exit();
}

// --------------------------
// Helpers
// --------------------------
function h($v): string {
    return htmlspecialchars((string)($v ?? ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}
function fetchDistinct(mysqli $conn, string $field, array $where = [], array $params = [], string $types = ""): array {
    $sql = "SELECT DISTINCT $field AS v FROM members WHERE $field IS NOT NULL AND $field <> ''";
    if ($where) $sql .= " AND " . implode(" AND ", $where);
    $sql .= " ORDER BY $field ASC";

    $stmt = $conn->prepare($sql);
    if (!$stmt) return [];

    if (!empty($params)) $stmt->bind_param($types, ...$params);
    $stmt->execute();
    $res = $stmt->get_result();

    $out = [];
    while ($r = $res->fetch_assoc()) $out[] = $r['v'];
    $stmt->close();
    return $out;
}
function clampInt($v, $min, $max, $default){
    $v = filter_var($v, FILTER_VALIDATE_INT);
    if ($v === false) return $default;
    if ($v < $min) return $min;
    if ($v > $max) return $max;
    return $v;
}
function safeDash($v){
    $v = trim((string)($v ?? ''));
    $v = $v !== '' ? h($v) : '-';
    return $v;
}
function formatDateNice($dateStr){
    $dateStr = trim((string)($dateStr ?? ''));
    if ($dateStr === '' || $dateStr === '0000-00-00') return '-';
    $ts = strtotime($dateStr);
    if (!$ts) return h($dateStr);
    return date('M d, Y', $ts);
}

// --------------------------
// Member Type options
// --------------------------
$MEMBER_TYPES = [
  "Individual",
  "Institution"
];

// --------------------------
// FILTER INPUTS
// --------------------------
$filter_by      = $_GET['filter_by'] ?? '';
$filter_value   = trim($_GET['filter_value'] ?? '');

$birthday_month = (isset($_GET['birthday_month']) && $_GET['birthday_month'] !== '') ? (int)$_GET['birthday_month'] : '';

$province       = trim($_GET['province'] ?? '');
$city           = trim($_GET['city'] ?? '');
$barangay       = trim($_GET['barangay'] ?? '');

$civil_status   = trim($_GET['civil_status'] ?? '');
$sex            = trim($_GET['sex'] ?? '');
$status         = trim($_GET['status'] ?? '');

$vicariate_filter = trim($_GET['vicariate_filter'] ?? '');

// --------------------------
// PAGINATION
// --------------------------
$page     = clampInt($_GET['page'] ?? 1, 1, 1000000, 1);
$per_page = clampInt($_GET['per_page'] ?? 50, 5, 100, 50);
$offset   = ($page - 1) * $per_page;

$months = [
    1=>"January",2=>"February",3=>"March",4=>"April",5=>"May",6=>"June",
    7=>"July",8=>"August",9=>"September",10=>"October",11=>"November",12=>"December"
];

// --------------------------
// Build WHERE
// --------------------------
$where  = [];
$params = [];
$types  = "";

if ($status !== '') {
    $where[] = "m.status = ?";
    $types  .= "s";
    $params[] = $status;
}

if ($filter_by !== '') {

    if ($filter_by === 'birthday_month' && $birthday_month) {
        $where[] = "MONTH(m.birthday) = ?";
        $types  .= "i";
        $params[] = $birthday_month;
    }

    if ($filter_by === 'address') {
        if ($province !== '') {
            $where[] = "m.province = ?";
            $types  .= "s";
            $params[] = $province;
        }
        if ($city !== '') {
            $where[] = "m.city = ?";
            $types  .= "s";
            $params[] = $city;
        }
        if ($barangay !== '') {
            $where[] = "m.barangay = ?";
            $types  .= "s";
            $params[] = $barangay;
        }
    }

    if ($filter_by === 'civil_status' && $civil_status !== '') {
        $where[] = "m.civil_status = ?";
        $types  .= "s";
        $params[] = $civil_status;
    }

    if ($filter_by === 'sex' && $sex !== '') {
        $where[] = "m.sex = ?";
        $types  .= "s";
        $params[] = $sex;
    }

    if ($filter_by === 'member_type' && $filter_value !== '') {
        $where[] = "m.member_type = ?";
        $types  .= "s";
        $params[] = $filter_value;
    }

    if ($filter_by === 'vicariate' && $filter_value !== '') {
        $where[] = "m.vicariate = ?";
        $types  .= "s";
        $params[] = $filter_value;
    }

    if ($filter_by === 'parish') {
        if ($vicariate_filter !== '') {
            $where[] = "m.vicariate = ?";
            $types  .= "s";
            $params[] = $vicariate_filter;
        }
        if ($filter_value !== '') {
            $where[] = "m.parish = ?";
            $types  .= "s";
            $params[] = $filter_value;
        }
    }

    $textFields = [
        'institution_name' => 'm.institution_name',
        'last_name'        => 'm.last_name',
        'first_name'       => 'm.first_name',
        'middle_name'      => 'm.middle_name',
        'email'            => 'm.email',
        'phone'            => 'm.phone',
        'nationality'      => 'm.nationality',
    ];

    if (isset($textFields[$filter_by]) && $filter_value !== '') {
        $where[] = "{$textFields[$filter_by]} LIKE ?";
        $types  .= "s";
        $params[] = "%{$filter_value}%";
    }
}

$whereSql = $where ? "WHERE " . implode(" AND ", $where) : "";

// --------------------------
// COUNT for pagination
// --------------------------
$countSql = "SELECT COUNT(*) AS total FROM members m $whereSql";
$countStmt = $conn->prepare($countSql);
if (!$countStmt) die("Prepare failed (count): " . $conn->error);

if (!empty($params)) $countStmt->bind_param($types, ...$params);
$countStmt->execute();
$countRes = $countStmt->get_result();
$totalRows = (int)($countRes->fetch_assoc()['total'] ?? 0);
$countStmt->close();

$totalPages = max(1, (int)ceil($totalRows / $per_page));
if ($page > $totalPages) {
    $page = $totalPages;
    $offset = ($page - 1) * $per_page;
}

// --------------------------
// Stats row
// --------------------------
$statsSql = "
SELECT
  SUM(CASE WHEN m.status='active' THEN 1 ELSE 0 END) AS active_count,
  SUM(CASE WHEN m.status='inactive' THEN 1 ELSE 0 END) AS inactive_count
FROM members m
$whereSql
";
$statsStmt = $conn->prepare($statsSql);
if (!$statsStmt) die("Prepare failed (stats): " . $conn->error);
if (!empty($params)) $statsStmt->bind_param($types, ...$params);
$statsStmt->execute();
$statsRes = $statsStmt->get_result();
$statsRow = $statsRes->fetch_assoc() ?: [];
$statsActive = (int)($statsRow['active_count'] ?? 0);
$statsInactive = (int)($statsRow['inactive_count'] ?? 0);
$statsStmt->close();

// --------------------------
// Data query
// --------------------------
$query = "
SELECT
  m.id,
  m.member_type,
  m.institution_name,
  m.last_name,
  m.first_name,
  m.middle_name,
  m.email,
  m.phone,
  m.birthday,
  m.sex,
  m.civil_status,
  m.nationality,
  m.province,
  m.city,
  m.barangay,
  m.vicariate,
  m.parish,
  m.status
FROM members m
$whereSql
ORDER BY m.id DESC
LIMIT ? OFFSET ?
";

$stmt = $conn->prepare($query);
if (!$stmt) die("Prepare failed: " . $conn->error);

$typesWithLimit = $types . "ii";
$paramsWithLimit = $params;
$paramsWithLimit[] = $per_page;
$paramsWithLimit[] = $offset;

$stmt->bind_param($typesWithLimit, ...$paramsWithLimit);
$stmt->execute();
$result = $stmt->get_result();

// Address dropdown sources
$provinces = fetchDistinct($conn, "province");
$cities = [];
if ($province !== '') $cities = fetchDistinct($conn, "city", ["province = ?"], [$province], "s");
$barangays = [];
if ($province !== '' && $city !== '') $barangays = fetchDistinct($conn, "barangay", ["province = ?", "city = ?"], [$province, $city], "ss");

// Reset URL
$resetUrl = htmlspecialchars(basename($_SERVER['PHP_SELF'])) ?? '';

// Has filters?
$hasFilters =
    $filter_by !== '' ||
    $filter_value !== '' ||
    $vicariate_filter !== '' ||
    !empty($birthday_month) ||
    $province !== '' || $city !== '' || $barangay !== '' ||
    $civil_status !== '' ||
    $sex !== '' ||
    $status !== '' ||
    ($page !== 1);

// Base query string for pagination links
$qs = $_GET;
unset($qs['page']);
$baseQueryString = http_build_query($qs);

function pageUrl($p, $baseQueryString){
    $p = max(1, (int)$p);
    $join = $baseQueryString ? "&" : "";
    return htmlspecialchars(basename($_SERVER['PHP_SELF']) . "?" . $baseQueryString . $join . "page=" . $p);
}

$rangeFrom = $totalRows ? ($offset + 1) : 0;
$rangeTo   = min($offset + $per_page, $totalRows);
?>

<?php include __DIR__ . '/../includes/header.php'; ?>
<?php include __DIR__ . '/../includes/navbar.php'; ?>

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
      radial-gradient(circle at top left, rgba(22,163,74,.06), transparent 24%),
      linear-gradient(180deg, #f8fafc 0%, var(--bg) 100%);
    margin:0 !important;
    padding:0 !important;
    color:var(--text);
    font-family: Inter, system-ui, -apple-system, BlinkMacSystemFont, "Segoe UI", sans-serif;
  }

  main.app-content, .app-content{ margin-top:0 !important; padding-top:0 !important; }
  .content-wrapper, .main, .page-content, .content, .container-fluid{ margin-top:0 !important; padding-top:0 !important; }

  .page-shell{
    width:100%;
    padding:18px 18px 34px;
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

  .head-actions{
    display:flex;
    gap:10px;
    flex-wrap:wrap;
    align-items:center;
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

  .btn-sm{
    border-radius:12px;
  }

  .btn-success{
    background:linear-gradient(135deg, var(--green-600), var(--green-500));
    border:none;
    color:#fff;
  }

  .btn-success:hover{
    background:linear-gradient(135deg, var(--green-700), var(--green-600));
    transform:translateY(-1px);
  }

  .btn-outline-secondary{
    border-color:var(--border);
    color:var(--text);
    background:#fff;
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
    font-size:1.24rem;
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

  .panel-head{
    display:flex;
    justify-content:space-between;
    gap:12px;
    flex-wrap:wrap;
    margin-bottom:12px;
    align-items:flex-start;
    padding-bottom:10px;
    border-bottom:1px solid var(--border-soft);
  }

  .panel-title{
    margin:0;
    font-weight:900;
    color:var(--green-900);
    display:flex;
    align-items:center;
    gap:10px;
    letter-spacing:-.01em;
  }

  .panel-title small{
    font-weight:700;
    color:var(--muted);
  }

  .filter-row{
    display:flex;
    gap:10px;
    align-items:end;
    flex-wrap:wrap;
  }

  .field{
    display:flex;
    flex-direction:column;
  }

  .field label{
    font-size:.78rem;
    color:var(--muted);
    margin-bottom:6px;
    font-weight:700;
  }

  .field.filter-by{ width:240px; }
  .field.dynamic{ min-width:360px; flex: 1 1 640px; }
  .field.status{ width:190px; }
  .actions{ display:flex; gap:10px; flex-wrap:wrap; }

  .form-control{
    height:44px;
    border-radius:12px;
    border:1px solid var(--border);
    box-shadow:none !important;
    background:#fff;
    color:var(--text);
  }

  .form-select{
    height:44px;
    border-radius:12px;
    border:1px solid var(--border);
    box-shadow:none !important;
    background-color:#fff;
    background-image: var(--bs-form-select-bg-img);
    background-repeat:no-repeat;
    background-position:right .75rem center;
    background-size:16px 12px;
    padding-right:2.25rem;
    color:var(--text);
  }

  .form-control:focus, .form-select:focus{
    border-color: rgba(22,163,74,.45);
    box-shadow: 0 0 0 .2rem rgba(22,163,74,.14) !important;
  }

  .table-actions{
    margin-top:12px;
    display:flex;
    gap:10px;
    align-items:center;
    justify-content:space-between;
    flex-wrap:wrap;
  }

  .search-wrap{
    position:relative;
    flex: 1 1 420px;
    max-width: 820px;
  }

  .search-wrap i{
    position:absolute;
    left:12px;
    top:50%;
    transform: translateY(-50%);
    color: rgba(15,23,42,.55);
  }

  .search-wrap input{
    padding-left:38px;
  }

  .table-card{
    margin-top:14px;
    overflow:hidden;
    border-radius:var(--radius);
    border:1px solid var(--border-soft);
    background:var(--card);
    box-shadow:var(--shadow-sm);
  }

  .members-table{
    width:100%;
    margin:0;
    table-layout:fixed;
  }

  .members-table thead th{
    position:sticky;
    top:0;
    z-index:2;
    white-space:nowrap;
    text-transform:uppercase;
    letter-spacing:.08em;
    font-size:.70rem;
    background:linear-gradient(135deg, var(--green-900), var(--green-700)) !important;
    color:#fff !important;
    border-color:rgba(255,255,255,.10) !important;
    padding:12px 12px;
  }

  .members-table tbody td{
    padding:12px 12px;
    font-size:.92rem;
    line-height:1.15rem;
    border-color:rgba(15,23,42,.06);
    vertical-align:middle;
  }

  .members-table tbody tr:nth-child(even){
    background: rgba(15,23,42,.015);
  }

  .table-hover tbody tr:hover{
    background: var(--green-50);
  }

  .id-pill{
    display:inline-block;
    min-width:56px;
    text-align:center;
    padding:.35rem .60rem;
    border-radius:999px;
    background:#f3f4f6;
    border:1px solid var(--border-soft);
    font-weight:900;
    color:var(--text);
  }

  .stack{
    display:flex;
    flex-direction:column;
    gap:4px;
    min-width:0;
  }

  .stack .top{
    font-weight:800;
    color:var(--text);
  }

  .stack .sub{
    font-size:.78rem;
    color:var(--muted);
  }

  .truncate{
    white-space:nowrap;
    overflow:hidden;
    text-overflow:ellipsis;
  }

  .allow-wrap{
    white-space:normal !important;
    overflow-wrap:anywhere;
  }

  .chip{
    display:inline-flex;
    align-items:center;
    gap:6px;
    padding:.32rem .62rem;
    border-radius:999px;
    font-weight:800;
    font-size:.76rem;
    border:1px solid rgba(15,23,42,.10);
    white-space:nowrap;
  }

  .chip-green{
    background: rgba(22,163,74,.10);
    border-color: rgba(22,163,74,.22);
    color:#166534;
  }

  .chip-gray{
    background: rgba(107,114,128,.10);
    border-color: rgba(107,114,128,.20);
    color:#334155;
  }

  .actions-col{
    white-space:nowrap;
  }

  .action-btn{
    height:34px;
    border-radius:10px;
    padding:0 10px;
    display:inline-flex;
    align-items:center;
    gap:8px;
  }

  .pagination .page-link{
    border-radius:10px;
    margin:0 2px;
    color:var(--green-800);
    border-color:var(--border-soft);
  }

  .pagination .page-item.active .page-link{
    background:var(--green-600);
    border-color:var(--green-600);
    color:#fff;
  }

  .pagination .page-link:hover{
    background:var(--green-50);
    color:var(--green-900);
  }

  .validid-help{
    margin-top: 10px;
    display: grid;
    grid-template-columns: 1.2fr .8fr;
    gap: 12px;
    align-items: start;
  }

  @media (max-width: 768px){
    .validid-help{ grid-template-columns: 1fr; }
  }

  .validid-card{
    border: 1px solid var(--border-soft);
    border-radius: 14px;
    padding: 12px 14px;
    background: #fff;
    box-shadow: var(--shadow-sm);
  }

  .validid-card h6{
    margin: 0 0 8px 0;
    font-weight: 900;
    font-size: .92rem;
    color: var(--green-900);
  }

  .validid-card ul{
    margin: 0;
    padding-left: 18px;
    color: var(--muted);
    font-size: .88rem;
  }

  .validid-note{
    margin-top: 8px;
    font-size: .82rem;
    color: var(--muted);
  }

  .validid-sample{
    display:flex;
    flex-direction: column;
    gap: 8px;
  }

  .validid-sample small{
    color: var(--muted);
  }

  .validid-sample svg{
    width: 100%;
    height: auto;
    display: block;
  }

  .modal-content{
    border:none;
    border-radius:18px;
    overflow:hidden;
    box-shadow:0 24px 60px rgba(0,0,0,.18);
  }

  .modal-header{
    border-bottom:1px solid var(--border-soft);
    background:linear-gradient(135deg, #ffffff, #f0fdf4);
    padding:18px 20px;
  }

  .modal-title{
    font-weight:900;
    color:var(--green-900);
    margin:0;
  }

  .modal-body{
    padding:20px;
    background:#fcfcfc;
  }

  .modal-footer{
    border-top:1px solid var(--border-soft);
    padding:16px 20px;
    background:#fff;
  }

  #memberModal .modal-dialog.modal-dialog-scrollable{
    height: calc(100vh - 2rem);
  }

  #memberModal .modal-content{
    max-height: calc(100vh - 2rem);
  }

  #memberModal .modal-body{
    overflow-y: auto !important;
    -webkit-overflow-scrolling: touch;
    max-height: calc(100vh - 170px);
  }

  #memberModal .modal-footer{
    position: sticky;
    bottom: 0;
    background: #fff;
    z-index: 2;
    border-top: 1px solid rgba(15,23,42,.08);
  }

  .alert-light{
    background:#f8fafc;
    border-color:var(--border-soft) !important;
    border-radius:12px;
  }

  @media (max-width: 992px){
    .summary{ grid-template-columns: 1fr 1fr; }
    .field.filter-by, .field.status{ width:100%; }
    .field.dynamic{ width:100%; min-width:100%; }
    .actions{ width:100%; }
    .actions .btn{ width:100%; justify-content:center; }
    .members-table{ table-layout: auto; }
    .truncate{ white-space: normal; }
  }

  @media (max-width: 576px){
    .summary{ grid-template-columns: 1fr; }
    .page-shell{ padding:14px 12px 28px; }
    .title{ font-size:1.28rem; }
  }
</style>

<main class="app-content">
  <div class="page-shell">
    <div class="page-wrap">

      <div class="page-head">
        <div class="head-row">
          <div>
            <h2 class="title">Member List</h2>
            <div class="sub">
              Showing <strong><?= (int)$rangeFrom ?></strong>–<strong><?= (int)$rangeTo ?></strong> of <strong><?= (int)$totalRows ?></strong>
              • Page <strong><?= (int)$page ?></strong> / <strong><?= (int)$totalPages ?></strong>
            </div>
          </div>

          <div class="head-actions">
            <button type="button" class="btn btn-success btn-sm" data-bs-toggle="modal" data-bs-target="#memberModal">
              <i class="fa fa-plus"></i> Add Member
            </button>
            <?php if ($hasFilters): ?>
              <a href="<?= $resetUrl ?>" class="btn btn-outline-secondary btn-sm">
                <i class="fa fa-rotate-left"></i> Reset
              </a>
            <?php endif; ?>
          </div>
        </div>

        <div class="summary">
          <div class="sum-card">
            <div class="sum-k">Filtered Members</div>
            <div class="sum-v"><?= (int)$totalRows ?></div>
          </div>
          <div class="sum-card">
            <div class="sum-k">Active</div>
            <div class="sum-v"><?= (int)$statsActive ?></div>
          </div>
          <div class="sum-card">
            <div class="sum-k">Inactive</div>
            <div class="sum-v"><?= (int)$statsInactive ?></div>
          </div>
          <div class="sum-card">
            <div class="sum-k">Per Page</div>
            <div class="sum-v"><?= (int)$per_page ?></div>
          </div>
        </div>
      </div>

      <div class="panel">
        <div class="panel-head">
          <h5 class="panel-title">
            <i class="fa fa-sliders"></i> Filters
            <small>Refine and search members</small>
          </h5>
          <div class="text-muted small">Quick Search filters only the current page</div>
        </div>

        <form method="get" class="filter-row">
          <div class="field filter-by">
            <label for="filter_by">Filter by</label>
            <select name="filter_by" id="filter_by" class="form-select">
              <option value="">Choose...</option>
              <option value="member_type" <?= $filter_by==='member_type'?'selected':'' ?>>Member Type</option>
              <option value="institution_name" <?= $filter_by==='institution_name'?'selected':'' ?>>Institution Name</option>
              <option value="last_name"   <?= $filter_by==='last_name'?'selected':'' ?>>Surname</option>
              <option value="first_name"  <?= $filter_by==='first_name'?'selected':'' ?>>First Name</option>
              <option value="middle_name" <?= $filter_by==='middle_name'?'selected':'' ?>>Middle Name</option>
              <option value="email"       <?= $filter_by==='email'?'selected':'' ?>>Email Address</option>
              <option value="phone"       <?= $filter_by==='phone'?'selected':'' ?>>Phone Number</option>
              <option value="civil_status"<?= $filter_by==='civil_status'?'selected':'' ?>>Civil Status</option>
              <option value="nationality" <?= $filter_by==='nationality'?'selected':'' ?>>Nationality</option>
              <option value="birthday_month" <?= $filter_by==='birthday_month'?'selected':'' ?>>Birthday (Month)</option>
              <option value="sex"         <?= $filter_by==='sex'?'selected':'' ?>>Sex</option>
              <option value="vicariate"   <?= $filter_by==='vicariate'?'selected':'' ?>>Vicariate</option>
              <option value="parish"      <?= $filter_by==='parish'?'selected':'' ?>>Parish</option>
              <option value="address"     <?= $filter_by==='address'?'selected':'' ?>>Address</option>
            </select>
          </div>

          <div class="field dynamic">
            <label>Value</label>
            <div id="dynamic_inputs"></div>
          </div>

          <div class="field status">
            <label>Status</label>
            <select name="status" class="form-select">
              <option value="">All</option>
              <option value="active" <?= $status==='active'?'selected':'' ?>>Active</option>
              <option value="inactive" <?= $status==='inactive'?'selected':'' ?>>Inactive</option>
            </select>
          </div>

          <div class="actions">
            <button type="submit" class="btn btn-success"><i class="fa fa-filter"></i> Apply</button>
            <?php if ($hasFilters): ?>
              <a href="<?= $resetUrl ?>" class="btn btn-outline-secondary"><i class="fa fa-rotate-left"></i> Reset</a>
            <?php endif; ?>
          </div>

          <input type="hidden" name="page" value="1">
        </form>

        <div class="table-actions">
          <div class="search-wrap">
            <i class="fa fa-magnifying-glass"></i>
            <input id="tableSearch" type="text" class="form-control"
                   placeholder="Quick search on this page…" autocomplete="off">
          </div>
          <div class="text-muted small" id="tableSearchMeta"></div>
        </div>
      </div>

      <div class="table-card">
        <div class="table-responsive">
          <table class="table table-hover align-middle members-table" id="membersTable">
            <colgroup>
              <col style="width:80px;">
              <col style="width:260px;">
              <col style="width:220px;">
              <col style="width:190px;">
              <col style="width:260px;">
              <col style="width:240px;">
              <col style="width:120px;">
              <col style="width:180px;">
            </colgroup>

            <thead class="text-center">
              <tr>
                <th>ID</th>
                <th class="text-start">Member</th>
                <th class="text-start">Contact</th>
                <th class="text-start">Personal</th>
                <th class="text-start">Address</th>
                <th class="text-start">Church</th>
                <th>Status</th>
                <th>Actions</th>
              </tr>
            </thead>

            <tbody>
            <?php if($result && $result->num_rows > 0): ?>
              <?php while($row = $result->fetch_assoc()): ?>
                <?php
                  $id = (int)($row['id'] ?? 0);

                  $type  = trim((string)($row['member_type'] ?? ''));
                  $inst  = trim((string)($row['institution_name'] ?? ''));

                  $fullName = trim(($row['last_name'] ?? '') . ", " . ($row['first_name'] ?? '') . " " . ($row['middle_name'] ?? ''));

                  $memberTitle = ($type === 'Institution')
                    ? ($inst !== '' ? $inst : 'Institution')
                    : ($fullName !== '' ? $fullName : '-');

                  $email = trim((string)($row['email'] ?? ''));
                  $phone = trim((string)($row['phone'] ?? ''));
                  $bday  = trim((string)($row['birthday'] ?? ''));
                  $sexV  = trim((string)($row['sex'] ?? ''));
                  $civil = trim((string)($row['civil_status'] ?? ''));
                  $nat   = trim((string)($row['nationality'] ?? ''));

                  $prov  = trim((string)($row['province'] ?? ''));
                  $cty   = trim((string)($row['city'] ?? ''));
                  $brgy  = trim((string)($row['barangay'] ?? ''));

                  $vic   = trim((string)($row['vicariate'] ?? ''));
                  $par   = trim((string)($row['parish'] ?? ''));

                  $isActive = (($row['status'] ?? '') === 'active');

                  $viewUrl = BASE_URL . "/members/member_profile.php?id=" . $id;
                  $editUrl = BASE_URL . "/members/edit_member.php?id=" . $id;

                  $addressLine1 = $brgy !== '' ? $brgy : '-';
                  $addressLine2 = trim(implode(', ', array_values(array_filter([$cty, $prov], fn($x)=>trim((string)$x) !== ''))));
                  if ($addressLine2 === '') $addressLine2 = '-';

                  if ($type === 'Institution') {
                    $personalTop = '-';
                    $personalSub = '—';
                  } else {
                    $personalTop = formatDateNice($bday);
                    $personalSub = trim(implode(' • ', array_values(array_filter([$sexV ?: '—', $civil ?: '—', $nat ?: '—'], fn($x)=>trim((string)$x) !== ''))));
                    if ($personalSub === '') $personalSub = '—';
                  }
                ?>
                <tr class="member-row">
                  <td class="text-center"><span class="id-pill"><?= $id ?></span></td>

                  <td class="text-start">
                    <div class="stack">
                      <div class="top truncate" title="<?= h($memberTitle) ?>"><?= safeDash($memberTitle) ?></div>
                      <div class="sub truncate" title="<?= h($type) ?>"><?= $type !== '' ? h($type) : '—' ?></div>
                    </div>
                  </td>

                  <td class="text-start">
                    <div class="stack">
                      <div class="top truncate" title="<?= h($phone) ?>"><?= $phone !== '' ? h($phone) : '—' ?></div>
                      <div class="sub truncate" title="<?= h($email) ?>"><?= $email !== '' ? h($email) : '—' ?></div>
                    </div>
                  </td>

                  <td class="text-start">
                    <div class="stack">
                      <div class="top truncate" title="<?= h($personalTop) ?>"><?= h($personalTop) ?></div>
                      <div class="sub truncate" title="<?= h($personalSub) ?>"><?= h($personalSub) ?></div>
                    </div>
                  </td>

                  <td class="text-start allow-wrap">
                    <div class="stack">
                      <div class="top" title="<?= h($addressLine1) ?>"><?= h($addressLine1) ?></div>
                      <div class="sub" title="<?= h($addressLine2) ?>"><?= h($addressLine2) ?></div>
                    </div>
                  </td>

                  <td class="text-start allow-wrap">
                    <div class="stack">
                      <div class="top" title="<?= h($vic) ?>"><?= $vic !== '' ? h($vic) : '—' ?></div>
                      <div class="sub" title="<?= h($par) ?>"><?= $par !== '' ? h($par) : '—' ?></div>
                    </div>
                  </td>

                  <td class="text-center">
                    <?= $isActive
                        ? '<span class="chip chip-green">Active</span>'
                        : '<span class="chip chip-gray">Inactive</span>'
                    ?>
                  </td>

                  <td class="text-center actions-col">
                    <a href="<?= h($viewUrl) ?>" class="btn btn-outline-secondary btn-sm action-btn">
                      <i class="fa fa-eye"></i> View
                    </a>
                    <a href="<?= h($editUrl) ?>" class="btn btn-success btn-sm action-btn">
                      <i class="fa fa-pen-to-square"></i> Edit
                    </a>
                  </td>
                </tr>
              <?php endwhile; ?>
            <?php else: ?>
              <tr><td colspan="8" class="text-center text-muted py-4">No members found.</td></tr>
            <?php endif; ?>
            </tbody>
          </table>
        </div>
      </div>

      <div class="d-flex align-items-center justify-content-between flex-wrap gap-2 mt-3">
        <div class="text-muted small">
          Page <strong><?= (int)$page ?></strong> of <strong><?= (int)$totalPages ?></strong>
        </div>

        <nav aria-label="Member pagination">
          <ul class="pagination mb-0">
            <li class="page-item <?= ($page <= 1) ? 'disabled' : '' ?>">
              <a class="page-link" href="<?= pageUrl(1, $baseQueryString) ?>">First</a>
            </li>
            <li class="page-item <?= ($page <= 1) ? 'disabled' : '' ?>">
              <a class="page-link" href="<?= pageUrl($page-1, $baseQueryString) ?>">&laquo;</a>
            </li>

            <?php
              $window = 2;
              $start = max(1, $page - $window);
              $end   = min($totalPages, $page + $window);

              if ($start > 1) echo '<li class="page-item disabled"><span class="page-link">...</span></li>';

              for ($p = $start; $p <= $end; $p++):
            ?>
              <li class="page-item <?= ($p === $page) ? 'active' : '' ?>">
                <a class="page-link" href="<?= pageUrl($p, $baseQueryString) ?>"><?= (int)$p ?></a>
              </li>
            <?php endfor; ?>

            <?php if ($end < $totalPages) echo '<li class="page-item disabled"><span class="page-link">...</span></li>'; ?>

            <li class="page-item <?= ($page >= $totalPages) ? 'disabled' : '' ?>">
              <a class="page-link" href="<?= pageUrl($page+1, $baseQueryString) ?>">&raquo;</a>
            </li>
            <li class="page-item <?= ($page >= $totalPages) ? 'disabled' : '' ?>">
              <a class="page-link" href="<?= pageUrl($totalPages, $baseQueryString) ?>">Last</a>
            </li>
          </ul>
        </nav>
      </div>

    </div>
  </div>

  <div class="modal fade" id="memberModal" tabindex="-1" aria-labelledby="memberModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-xl modal-dialog-scrollable">
      <div class="modal-content">
        <form action="<?= h(BASE_URL . '/members/add_member.php') ?>" method="POST" autocomplete="off" enctype="multipart/form-data">
          <div class="modal-header">
            <h5 class="modal-title" id="memberModalLabel">
              <i class="fa fa-user-plus me-2"></i> Add Member
            </h5>
            <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
          </div>

          <div class="modal-body">

            <div class="row g-3">
              <div class="col-md-4">
                <label class="form-label fw-semibold">Member Type</label>
                <select name="member_type" id="member_type_add" class="form-select" required>
                  <option value="">Select...</option>
                  <?php foreach ($MEMBER_TYPES as $t): ?>
                    <option value="<?= h($t) ?>"><?= h($t) ?></option>
                  <?php endforeach; ?>
                </select>
              </div>

              <div class="col-md-8" id="institution_name_wrap_add" style="display:none;">
                <label class="form-label fw-semibold">Institution Name <span class="text-danger">*</span></label>
                <input type="text" name="institution_name" id="institution_name_add" class="form-control">
              </div>

              <div class="col-md-4 individual-only-add">
                <label class="form-label fw-semibold">Birthday</label>
                <input type="date" name="birthday" id="birthday_add" class="form-control">
              </div>

              <div class="col-md-4 individual-only-add">
                <label class="form-label fw-semibold">Last Name <span class="text-danger">*</span></label>
                <input type="text" name="last_name" id="last_name_add" class="form-control">
              </div>

              <div class="col-md-4 individual-only-add">
                <label class="form-label fw-semibold">First Name <span class="text-danger">*</span></label>
                <input type="text" name="first_name" id="first_name_add" class="form-control">
              </div>

              <div class="col-md-4 individual-only-add">
                <label class="form-label fw-semibold">Middle Name</label>
                <input type="text" name="middle_name" id="middle_name_add" class="form-control">
              </div>

              <div class="col-md-4 individual-only-add">
                <label class="form-label fw-semibold">Sex <span class="text-danger">*</span></label>
                <select name="sex" id="sex_add" class="form-select">
                  <option value="">Select...</option>
                  <option value="Male">Male</option>
                  <option value="Female">Female</option>
                </select>
              </div>

              <div class="col-md-4 individual-only-add">
                <label class="form-label fw-semibold">Civil Status <span class="text-danger">*</span></label>
                <select name="civil_status" id="civil_status_add" class="form-select">
                  <option value="">Select...</option>
                  <option value="Single">Single</option>
                  <option value="Married">Married</option>
                  <option value="Widowed">Widowed</option>
                  <option value="Separated">Separated</option>
                  <option value="Divorced">Divorced</option>
                </select>
              </div>

              <div class="col-md-4 individual-only-add">
                <label class="form-label fw-semibold">Nationality <span class="text-danger">*</span></label>
                <input type="text" name="nationality" id="nationality_add" class="form-control">
              </div>
            </div>

            <hr class="my-4">

            <div class="row g-3">
              <div class="col-md-6">
                <label class="form-label fw-semibold">Email <span class="text-danger" id="email_req_star_add" style="display:none;">*</span></label>
                <input type="email" name="email" id="email_add" class="form-control">
              </div>
              <div class="col-md-6">
                <label class="form-label fw-semibold">Phone <span class="text-danger" id="phone_req_star_add" style="display:none;">*</span></label>
                <input type="text" name="phone" id="phone_add" class="form-control">
              </div>
            </div>

            <hr class="my-4">

            <div class="row g-3">
              <div class="col-md-4">
                <label class="form-label fw-semibold">Province <span class="text-danger">*</span></label>
                <select id="province_add" name="province" class="form-select" required>
                  <option value="">Select Province</option>
                </select>
              </div>
              <div class="col-md-4">
                <label class="form-label fw-semibold">City <span class="text-danger">*</span></label>
                <select id="city_add" name="city" class="form-select" required disabled>
                  <option value="">Select City/Municipality</option>
                </select>
              </div>
              <div class="col-md-4">
                <label class="form-label fw-semibold">Barangay <span class="text-danger">*</span></label>
                <select id="barangay_add" name="barangay" class="form-select" required disabled>
                  <option value="">Select Barangay</option>
                </select>
              </div>
            </div>

            <hr class="my-4" id="church_hr" style="display:none;">

            <div class="row g-3" id="church_fields" style="display:none;">
              <div class="col-md-6">
                <label class="form-label fw-semibold">
                  Vicariate <span class="text-danger" id="vic_req" style="display:none;">*</span>
                </label>
                <input type="text" name="vicariate" id="vicariate" class="form-control">
              </div>
              <div class="col-md-6">
                <label class="form-label fw-semibold">
                  Parish <span class="text-danger" id="par_req" style="display:none;">*</span>
                </label>
                <input type="text" name="parish" id="parish" class="form-control">
              </div>
              <div class="col-12">
                <div class="text-muted small">Shown only if Province is Batangas.</div>
              </div>
            </div>

            <hr class="my-4">

            <div class="row g-3">
              <div class="col-md-12">
                <label class="form-label fw-semibold">
                  Valid ID (JPG/PNG/PDF, max 5MB) <span class="text-danger">*</span>
                </label>
                <input type="file" name="valid_id" class="form-control" accept=".jpg,.jpeg,.png,.pdf" required>

                <div class="validid-help">
                  <div class="validid-card">
                    <h6>Sample of accepted Valid IDs</h6>
                    <ul>
                      <li>PhilSys National ID</li>
                      <li>PhilHealth ID</li>
                      <li>SSS ID / UMID</li>
                      <li>Driver’s License</li>
                      <li>Passport</li>
                      <li>PRC ID</li>
                      <li>Postal ID</li>
                      <li>Voter’s ID</li>
                    </ul>
                    <div class="validid-note">
                      Please upload a clear photo/scan of the <strong>front</strong> side. Make sure name and photo are readable.
                    </div>
                  </div>

                  <div class="validid-card validid-sample">
                    <h6>Front ID sample</h6>

                    <svg viewBox="0 0 520 320" role="img" aria-label="Sample front ID layout">
                      <rect x="12" y="12" width="496" height="296" rx="22" fill="rgba(15,23,42,.03)" stroke="rgba(15,23,42,.18)" stroke-width="2"/>
                      <rect x="12" y="12" width="496" height="70" rx="22" fill="rgba(25,135,84,.10)"/>
                      <rect x="12" y="56" width="496" height="26" fill="rgba(25,135,84,.07)"/>
                      <rect x="32" y="26" width="54" height="44" rx="10" fill="rgba(15,23,42,.10)"/>
                      <rect x="98" y="30" width="240" height="14" rx="7" fill="rgba(15,23,42,.22)"/>
                      <rect x="98" y="52" width="190" height="12" rx="6" fill="rgba(15,23,42,.16)"/>
                      <rect x="32" y="102" width="120" height="150" rx="14" fill="rgba(15,23,42,.10)" stroke="rgba(15,23,42,.14)"/>
                      <circle cx="92" cy="150" r="22" fill="rgba(15,23,42,.18)"/>
                      <rect x="60" y="178" width="64" height="44" rx="18" fill="rgba(15,23,42,.18)"/>
                      <rect x="170" y="110" width="300" height="14" rx="7" fill="rgba(15,23,42,.18)"/>
                      <rect x="170" y="135" width="260" height="12" rx="6" fill="rgba(15,23,42,.14)"/>
                      <rect x="170" y="156" width="280" height="12" rx="6" fill="rgba(15,23,42,.14)"/>
                      <rect x="170" y="177" width="240" height="12" rx="6" fill="rgba(15,23,42,.14)"/>
                      <rect x="170" y="198" width="210" height="12" rx="6" fill="rgba(15,23,42,.14)"/>
                      <rect x="170" y="230" width="300" height="40" rx="12" fill="rgba(15,23,42,.06)" stroke="rgba(15,23,42,.14)"/>
                      <rect x="188" y="244" width="220" height="12" rx="6" fill="rgba(15,23,42,.18)"/>
                      <circle cx="440" cy="150" r="56" fill="rgba(25,135,84,.08)"/>
                      <circle cx="440" cy="150" r="38" fill="rgba(25,135,84,.06)"/>
                    </svg>

                    <small class="text-muted">Layout example only (front side)</small>
                  </div>
                </div>

              </div>
            </div>

            <div class="alert alert-light border mt-4 mb-0">
              <i class="fa fa-circle-info me-1"></i>
              After saving, you can edit more details in the member profile.
            </div>
          </div>

          <div class="modal-footer">
            <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
            <button type="submit" class="btn btn-success">
              <i class="fa fa-check me-1"></i> Save Member
            </button>
          </div>
        </form>
      </div>
    </div>
  </div>
</main>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.bundle.min.js"></script>

<script>
const MEMBER_TYPES = <?= json_encode($MEMBER_TYPES) ?>;
const months = <?= json_encode($months) ?>;
const provinces = <?= json_encode($provinces) ?>;
const cities = <?= json_encode($cities) ?>;
const barangays = <?= json_encode($barangays) ?>;

(function(){
  const filterBy = document.getElementById('filter_by');
  const box = document.getElementById('dynamic_inputs');

  const current = {
    filter_by: <?= json_encode($filter_by) ?>,
    filter_value: <?= json_encode($filter_value) ?>,
    vicariate_filter: <?= json_encode($vicariate_filter) ?>,
    birthday_month: <?= json_encode($birthday_month) ?>,
    province: <?= json_encode($province) ?>,
    city: <?= json_encode($city) ?>,
    barangay: <?= json_encode($barangay) ?>,
    civil_status: <?= json_encode($civil_status) ?>,
    sex: <?= json_encode($sex) ?>
  };

  function esc(s){ return String(s ?? '').replaceAll('"','&quot;'); }
  function inputText(placeholder, name='filter_value', value=current.filter_value){
    return `<input type="text" name="${name}" class="form-control" placeholder="${placeholder}" value="${esc(value)}" autocomplete="off">`;
  }
  function selectFrom(list, name, placeholder, currentValue){
    let opts = `<option value="">${placeholder}</option>`;
    list.forEach(v=>{
      const sel = (currentValue===v) ? 'selected' : '';
      opts += `<option value="${esc(v)}" ${sel}>${v}</option>`;
    });
    return `<select name="${name}" class="form-select">${opts}</select>`;
  }

  function selectMonths(){
    let opts = `<option value="">Select Month</option>`;
    for (const [k,v] of Object.entries(months)) {
      const sel = (parseInt(current.birthday_month||0) === parseInt(k)) ? 'selected' : '';
      opts += `<option value="${k}" ${sel}>${v}</option>`;
    }
    return `<select name="birthday_month" class="form-select">${opts}</select>`;
  }

  function addressBlock(){
    const p = selectFrom(provinces, 'province', 'Select Province', current.province);
    const c = selectFrom(cities, 'city', 'Select City', current.city);
    const b = selectFrom(barangays, 'barangay', 'Select Barangay', current.barangay);

    return `
      <div style="display:grid; gap:10px;">
        ${p}
        <div>${c.replace('<select', current.province ? '<select' : '<select disabled')}</div>
        <div>${b.replace('<select', current.city ? '<select' : '<select disabled')}</div>
        <div class="text-muted small">Tip: Select Province and City first for Barangay list.</div>
      </div>
    `;
  }

  function render(){
    const v = filterBy.value;
    box.innerHTML = '';
    if (!v) return;

    if (v === 'member_type') { box.innerHTML = selectFrom(MEMBER_TYPES, 'filter_value', 'Select Member Type', current.filter_value); return; }
    if (v === 'birthday_month') { box.innerHTML = selectMonths(); return; }
    if (v === 'address') { box.innerHTML = addressBlock(); return; }

    if (v === 'civil_status') {
      box.innerHTML = selectFrom(['Single','Married','Widowed','Separated','Divorced'], 'civil_status', 'Select Civil Status', current.civil_status);
      return;
    }
    if (v === 'sex') {
      box.innerHTML = selectFrom(['Male','Female'], 'sex', 'Select Sex', current.sex);
      return;
    }

    const placeholders = {
      institution_name: 'Type institution name...',
      last_name: 'Type surname...',
      first_name: 'Type first name...',
      middle_name: 'Type middle name...',
      email: 'Type email...',
      phone: 'Type phone...',
      nationality: 'Type nationality...',
      vicariate: 'Type vicariate...',
      parish: 'Type parish...'
    };
    box.innerHTML = inputText(placeholders[v] || 'Type value...');
  }

  filterBy.addEventListener('change', render);
  render();
})();

(function(){
  const input = document.getElementById('tableSearch');
  const meta  = document.getElementById('tableSearchMeta');
  const rows  = Array.from(document.querySelectorAll('#membersTable tbody tr.member-row'));

  function updateMeta(shown, total){
    if (!meta) return;
    meta.textContent = input && input.value.trim()
      ? `Showing ${shown} of ${total} rows on this page`
      : `Showing ${total} rows on this page`;
  }

  function filter(){
    const q = (input.value || '').trim().toLowerCase();
    let shown = 0;
    rows.forEach(tr=>{
      const text = tr.innerText.toLowerCase();
      const ok = !q || text.includes(q);
      tr.style.display = ok ? '' : 'none';
      if (ok) shown++;
    });
    updateMeta(shown, rows.length);
  }

  if (input){
    input.addEventListener('input', filter);
    updateMeta(rows.length, rows.length);
  }
})();

(function(){
  const provinceSelect = document.getElementById("province_add");
  const citySelect = document.getElementById("city_add");
  const barangaySelect = document.getElementById("barangay_add");

  function resetCity(){
    citySelect.innerHTML = '<option value="">Select City/Municipality</option>';
    citySelect.disabled = true;
  }
  function resetBarangay(){
    barangaySelect.innerHTML = '<option value="">Select Barangay</option>';
    barangaySelect.disabled = true;
  }

  function loadProvinces(){
    fetch("https://psgc.gitlab.io/api/provinces/")
      .then(res => res.json())
      .then(data => {
        data.sort((a,b)=>a.name.localeCompare(b.name));
        provinceSelect.innerHTML = '<option value="">Select Province</option>';
        data.forEach(p => {
          const opt = document.createElement("option");
          opt.value = p.name;
          opt.textContent = p.name;
          opt.dataset.code = p.code;
          provinceSelect.appendChild(opt);
        });
      })
      .catch(()=>{});
  }

  function loadCities(provinceCode){
    fetch(`https://psgc.gitlab.io/api/provinces/${provinceCode}/cities-municipalities/`)
      .then(res => res.json())
      .then(data => {
        citySelect.innerHTML = '<option value="">Select City/Municipality</option>';
        data.sort((a,b)=>a.name.localeCompare(b.name));
        data.forEach(c => {
          const opt = document.createElement("option");
          opt.value = c.name;
          opt.textContent = c.name;
          opt.dataset.code = c.code;
          citySelect.appendChild(opt);
        });
        citySelect.disabled = false;
      })
      .catch(()=>{ resetCity(); });
  }

  function loadBarangays(cityCode){
    fetch(`https://psgc.gitlab.io/api/cities-municipalities/${cityCode}/barangays/`)
      .then(res => res.json())
      .then(data => {
        barangaySelect.innerHTML = '<option value="">Select Barangay</option>';
        data.sort((a,b)=>a.name.localeCompare(b.name));
        data.forEach(b => {
          const opt = document.createElement("option");
          opt.value = b.name;
          opt.textContent = b.name;
          barangaySelect.appendChild(opt);
        });
        barangaySelect.disabled = false;
      })
      .catch(()=>{ resetBarangay(); });
  }

  provinceSelect.addEventListener("change", function(){
    resetCity();
    resetBarangay();
    const code = this.options[this.selectedIndex]?.dataset.code;
    if (code) loadCities(code);
  });

  citySelect.addEventListener("change", function(){
    resetBarangay();
    const code = this.options[this.selectedIndex]?.dataset.code;
    if (code) loadBarangays(code);
  });

  const modal = document.getElementById('memberModal');
  if (modal) {
    modal.addEventListener('shown.bs.modal', function(){
      provinceSelect.value = '';
      resetCity();
      resetBarangay();
      loadProvinces();
    });
  }

  resetCity();
  resetBarangay();
  loadProvinces();
})();

(function(){
  const provinceSelect = document.getElementById('province_add');
  const churchFields  = document.getElementById('church_fields');
  const churchHr      = document.getElementById('church_hr');

  const vicInput = document.getElementById('vicariate');
  const parInput = document.getElementById('parish');

  const vicReqStar = document.getElementById('vic_req');
  const parReqStar = document.getElementById('par_req');

  function isBatangas(v){
    return String(v || '').trim().toLowerCase() === 'batangas';
  }

  function applyChurchVisibility(){
    const show = isBatangas(provinceSelect?.value);

    if (churchFields) churchFields.style.display = show ? '' : 'none';
    if (churchHr)     churchHr.style.display     = show ? '' : 'none';

    if (vicInput) vicInput.required = show;
    if (parInput) parInput.required = show;

    if (!show) {
      if (vicInput) vicInput.value = '';
      if (parInput) parInput.value = '';
    }

    if (vicReqStar) vicReqStar.style.display = show ? '' : 'none';
    if (parReqStar) parReqStar.style.display = show ? '' : 'none';
  }

  if (provinceSelect) {
    provinceSelect.addEventListener('change', applyChurchVisibility);
  }

  const modal = document.getElementById('memberModal');
  if (modal) {
    modal.addEventListener('shown.bs.modal', applyChurchVisibility);
  }

  applyChurchVisibility();
})();

(function(){
  const typeSel = document.getElementById('member_type_add');

  const instWrap = document.getElementById('institution_name_wrap_add');
  const instName = document.getElementById('institution_name_add');

  const indOnly = Array.from(document.querySelectorAll('.individual-only-add'));

  const lastName = document.getElementById('last_name_add');
  const firstName = document.getElementById('first_name_add');
  const civil = document.getElementById('civil_status_add');
  const nat = document.getElementById('nationality_add');
  const sex = document.getElementById('sex_add');
  const bday = document.getElementById('birthday_add');
  const middle = document.getElementById('middle_name_add');

  const email = document.getElementById('email_add');
  const phone = document.getElementById('phone_add');
  const emailStar = document.getElementById('email_req_star_add');
  const phoneStar = document.getElementById('phone_req_star_add');

  function show(el, yes){ if(el) el.style.display = yes ? '' : 'none'; }
  function setReq(el, yes){ if(el) el.required = !!yes; }

  function applyType(){
    const t = (typeSel?.value || '').trim();
    const isInst = (t === 'Institution');
    const isInd = (t === 'Individual');

    show(instWrap, isInst);
    setReq(instName, isInst);

    indOnly.forEach(el => show(el, isInd));
    setReq(lastName, isInd);
    setReq(firstName, isInd);
    setReq(civil, isInd);
    setReq(nat, isInd);
    setReq(sex, isInd);

    setReq(email, isInst);
    setReq(phone, isInst);
    if (emailStar) emailStar.style.display = isInst ? '' : 'none';
    if (phoneStar) phoneStar.style.display = isInst ? '' : 'none';

    if (isInst) {
      if (lastName) lastName.value = '';
      if (firstName) firstName.value = '';
      if (middle) middle.value = '';
      if (civil) civil.value = '';
      if (nat) nat.value = '';
      if (sex) sex.value = '';
      if (bday) bday.value = '';
    }

    if (isInd) {
      if (instName) instName.value = '';
    }
  }

  if (typeSel) typeSel.addEventListener('change', applyType);

  const modal = document.getElementById('memberModal');
  if (modal) modal.addEventListener('shown.bs.modal', function(){
    applyType();
  });

  applyType();
})();
</script>

<?php include __DIR__ . '/../includes/footer.php'; ?>