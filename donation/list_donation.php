<?php
ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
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
function clampInt($v, $min, $max, $default){
    $v = filter_var($v, FILTER_VALIDATE_INT);
    if ($v === false) return $default;
    if ($v < $min) return $min;
    if ($v > $max) return $max;
    return $v;
}
function h($v): string {
    return htmlspecialchars((string)($v ?? ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}
function fullName($m){
  $mn = trim($m['middle_name'] ?? '');
  $mid = $mn !== '' ? " {$mn}" : "";
  return trim(($m['last_name'] ?? '').", ".($m['first_name'] ?? '').$mid);
}
function formatPeso($amount): string {
    return '₱ ' . number_format((float)$amount, 2);
}

// --------------------------
// Dropdown options
// --------------------------
$DONATION_PARTICULARS = [
  "From Parish",
  "From Schools",
  "From Business & Industry",
  "Other Donors",
  "From Lipa Clergy and Religious Congregations",
  "In Kind or Services",
  "For Project"
];

$PAYMENT_RECEIVED_PARTICULARS = [
  "From Parishes",
  "From Communities/People Organization",
  "From Social Enterprise Groups",
  "For Accounts Receivables"
];

$MODE_OF_PAYMENT = [
  "Cash",
  "Check",
  "Bank Transfer",
  "GCash",
  "PayMaya",
  "Other"
];

// --------------------------
// FILTER INPUTS
// --------------------------
$filter_by    = $_GET['filter_by'] ?? '';
$filter_value = trim($_GET['filter_value'] ?? '');
$date_from    = trim($_GET['date_from'] ?? '');
$date_to      = trim($_GET['date_to'] ?? '');

// --------------------------
// PAGINATION
// --------------------------
$page     = clampInt($_GET['page'] ?? 1, 1, 1000000, 1);
$per_page = clampInt($_GET['per_page'] ?? 50, 5, 100, 50);
$offset   = ($page - 1) * $per_page;

// --------------------------
// Build WHERE
// --------------------------
$where  = [];
$params = [];
$types  = "";

if ($filter_by !== '' && $filter_value !== '') {

    if ($filter_by === 'name') {
        $where[] = "(m.last_name LIKE ? OR m.first_name LIKE ? OR CONCAT(m.first_name,' ',m.last_name) LIKE ?)";
        $types  .= "sss";
        $like = "%{$filter_value}%";
        $params[] = $like;
        $params[] = $like;
        $params[] = $like;
    }

    if ($filter_by === 'donation_particulars') {
        $where[] = "d.donation_particulars = ?";
        $types  .= "s";
        $params[] = $filter_value;
    }

    if ($filter_by === 'payment_received_particulars') {
        $where[] = "d.payment_received_particulars = ?";
        $types  .= "s";
        $params[] = $filter_value;
    }

    if ($filter_by === 'mode_of_payment') {
        $where[] = "d.mode_of_payment = ?";
        $types  .= "s";
        $params[] = $filter_value;
    }

    if ($filter_by === 'transaction_no') {
        $where[] = "d.transaction_no LIKE ?";
        $types  .= "s";
        $params[] = "%{$filter_value}%";
    }
}

if ($date_from !== '') {
    $where[] = "DATE(d.created_at) >= ?";
    $types  .= "s";
    $params[] = $date_from;
}
if ($date_to !== '') {
    $where[] = "DATE(d.created_at) <= ?";
    $types  .= "s";
    $params[] = $date_to;
}

$whereSql = $where ? "WHERE " . implode(" AND ", $where) : "";

// --------------------------
// COUNT for pagination
// --------------------------
$countSql = "
SELECT COUNT(*) AS total
FROM donations d
JOIN members m ON m.id = d.member_id
$whereSql
";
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
// Data query
// --------------------------
$query = "
SELECT
  d.id,
  d.member_id,
  d.donation_particulars,
  d.payment_received_particulars,
  d.amount,
  d.mode_of_payment,
  d.transaction_no,
  d.created_at,

  m.last_name,
  m.first_name,
  m.middle_name,
  m.province,
  m.city,
  m.barangay
FROM donations d
JOIN members m ON m.id = d.member_id
$whereSql
ORDER BY d.id DESC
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

// --------------------------
// Quick stats
// --------------------------
$statsSql = "
SELECT COALESCE(SUM(d.amount), 0) AS total_amount
FROM donations d
JOIN members m ON m.id = d.member_id
$whereSql
";
$statsStmt = $conn->prepare($statsSql);
if (!$statsStmt) die("Prepare failed (stats): " . $conn->error);
if (!empty($params)) $statsStmt->bind_param($types, ...$params);
$statsStmt->execute();
$statsRes = $statsStmt->get_result();
$statsTotalAmount = (float)($statsRes->fetch_assoc()['total_amount'] ?? 0);
$statsStmt->close();

// --------------------------
// Member list for dropdown
// --------------------------
$members = [];
$memSql = "SELECT id, last_name, first_name, middle_name, province, city, barangay FROM members ORDER BY last_name ASC, first_name ASC";
$memRes = $conn->query($memSql);
if ($memRes) {
  while ($r = $memRes->fetch_assoc()) $members[] = $r;
}

// Reset URL
$resetUrl = htmlspecialchars(basename($_SERVER['PHP_SELF']));

// Has filters?
$hasFilters =
  $filter_by !== '' ||
  $filter_value !== '' ||
  $date_from !== '' ||
  $date_to !== '' ||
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
  .field.dynamic{ min-width:360px; flex:1 1 640px; }
  .field.date{ width:190px; }
  .actions{ display:flex; gap:10px; flex-wrap:wrap; }

  .form-control,
  .form-select{
    height:44px;
    border-radius:12px;
    border:1px solid var(--border);
    box-shadow:none !important;
    background-color:#fff;
    color:var(--text);
  }

  .form-select{
    background-image: var(--bs-form-select-bg-img);
    background-repeat:no-repeat;
    background-position:right .75rem center;
    background-size:16px 12px;
    padding-right:2.25rem;
  }

  .form-control:focus,
  .form-select:focus{
    border-color:rgba(22,163,74,.45);
    box-shadow:0 0 0 .2rem rgba(22,163,74,.14) !important;
  }

  .table-card{
    margin-top:14px;
    overflow:hidden;
    border-radius:var(--radius);
    border:1px solid var(--border-soft);
    background:var(--white);
    box-shadow:var(--shadow-sm);
  }

  .table{
    margin:0;
  }

  .table thead th{
    position:sticky;
    top:0;
    z-index:2;
    background:linear-gradient(135deg, var(--green-900), var(--green-700)) !important;
    color:#fff !important;
    border-color:rgba(255,255,255,.08) !important;
    font-weight:800;
    font-size:.78rem;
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
    padding-top:13px;
    padding-bottom:13px;
    font-size:.93rem;
  }

  .table-hover tbody tr{
    transition:background-color .18s ease;
  }

  .table-hover tbody tr:hover{
    background:var(--green-50);
  }

  .id-badge{
    display:inline-flex;
    align-items:center;
    justify-content:center;
    min-width:42px;
    padding:.4rem .75rem;
    border-radius:999px;
    background:#f3f4f6;
    color:var(--text);
    font-weight:900;
    border:1px solid var(--border-soft);
  }

  .amount-text{
    font-weight:900;
    color:var(--green-800);
  }

  .soft-pill{
    display:inline-flex;
    align-items:center;
    padding:6px 10px;
    border-radius:999px;
    background:var(--green-100);
    color:var(--green-900);
    font-size:.76rem;
    font-weight:800;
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

  .alert-success{
    background:#ecfdf5;
    border:1px solid #a7f3d0;
    color:#065f46;
    border-radius:12px;
  }

  .alert-danger{
    background:#fef2f2;
    border:1px solid #fecaca;
    color:#991b1b;
    border-radius:12px;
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

  .form-section{
    background:#fff;
    border:1px solid var(--border-soft);
    border-radius:16px;
    padding:16px;
    box-shadow:var(--shadow-sm);
    margin-bottom:14px;
  }

  .section-title{
    display:flex;
    align-items:center;
    gap:10px;
    font-weight:900;
    color:var(--green-900);
    margin-bottom:14px;
    font-size:1rem;
  }

  .dot{
    width:10px;
    height:10px;
    border-radius:999px;
    background:var(--green-500);
    display:inline-block;
  }

  .form-label{
    font-weight:700;
    color:var(--text);
  }

  .text-muted{
    color:var(--muted) !important;
  }

  @media (max-width: 992px){
    .summary{ grid-template-columns:1fr 1fr; }
    .field.filter-by, .field.date{ width:100%; }
    .field.dynamic{ width:100%; min-width:100%; }
    .actions{ width:100%; }
    .actions .btn{ width:100%; justify-content:center; }
  }

  @media (max-width: 576px){
    .summary{ grid-template-columns:1fr; }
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
            <h2 class="title">Donation Records</h2>
            <div class="sub">
              <span class="soft-pill">Showing <strong class="ms-1"><?= (int)$rangeFrom ?></strong>–<strong class="ms-1"><?= (int)$rangeTo ?></strong> of <strong class="ms-1"><?= (int)$totalRows ?></strong></span>
              <span class="soft-pill">Page <strong class="ms-1"><?= (int)$page ?></strong> / <strong class="ms-1"><?= (int)$totalPages ?></strong></span>
            </div>
          </div>

          <div class="head-actions">
            <button type="button" class="btn btn-success btn-sm" data-bs-toggle="modal" data-bs-target="#donationModal">
              <i class="fa fa-plus"></i> Add Donation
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
            <div class="sum-k">Filtered Total Amount</div>
            <div class="sum-v"><?= h(formatPeso($statsTotalAmount)) ?></div>
          </div>
          <div class="sum-card">
            <div class="sum-k">Filtered Records</div>
            <div class="sum-v"><?= (int)$totalRows ?></div>
          </div>
          <div class="sum-card">
            <div class="sum-k">Per Page</div>
            <div class="sum-v"><?= (int)$per_page ?></div>
          </div>
          <div class="sum-card">
            <div class="sum-k">Active Filters</div>
            <div class="sum-v"><?= $hasFilters ? 'Yes' : 'No' ?></div>
          </div>
        </div>
      </div>

      <?php if (!empty($_SESSION['success'])): ?>
        <div class="alert alert-success mt-3">
          <?= h($_SESSION['success']) ?>
        </div>
        <?php unset($_SESSION['success']); ?>
      <?php endif; ?>

      <?php if (!empty($_SESSION['error'])): ?>
        <div class="alert alert-danger mt-3">
          <?= h($_SESSION['error']) ?>
        </div>
        <?php unset($_SESSION['error']); ?>
      <?php endif; ?>

      <div class="panel">
        <div class="panel-head">
          <h5 class="panel-title">
            <i class="fa fa-sliders"></i> Filters
            <small>Refine and search donations</small>
          </h5>
          <div class="text-muted small">Use filters to narrow results</div>
        </div>

        <form method="get" class="filter-row">
          <div class="field filter-by">
            <label for="filter_by">Filter by</label>
            <select name="filter_by" id="filter_by" class="form-select">
              <option value="">Choose...</option>
              <option value="name" <?= $filter_by==='name'?'selected':'' ?>>Donor Name</option>
              <option value="donation_particulars" <?= $filter_by==='donation_particulars'?'selected':'' ?>>Particulars (Donations)</option>
              <option value="payment_received_particulars" <?= $filter_by==='payment_received_particulars'?'selected':'' ?>>Particulars (Payment Received)</option>
              <option value="mode_of_payment" <?= $filter_by==='mode_of_payment'?'selected':'' ?>>Mode of Payment</option>
              <option value="transaction_no" <?= $filter_by==='transaction_no'?'selected':'' ?>>Transaction / OR No.</option>
            </select>
          </div>

          <div class="field dynamic">
            <label>Value</label>
            <div id="dynamic_inputs"></div>
          </div>

          <div class="field date">
            <label>Date From</label>
            <input type="date" name="date_from" class="form-control" value="<?= h($date_from) ?>">
          </div>

          <div class="field date">
            <label>Date To</label>
            <input type="date" name="date_to" class="form-control" value="<?= h($date_to) ?>">
          </div>

          <div class="actions">
            <button type="submit" class="btn btn-success"><i class="fa fa-filter"></i> Apply</button>
            <?php if ($hasFilters): ?>
              <a href="<?= $resetUrl ?>" class="btn btn-outline-secondary"><i class="fa fa-rotate-left"></i> Reset</a>
            <?php endif; ?>
          </div>

          <input type="hidden" name="page" value="1">
        </form>
      </div>

      <div class="table-card">
        <div class="table-responsive">
          <table class="table table-hover align-middle">
            <thead class="text-center">
              <tr>
                <th style="width:84px;">ID</th>
                <th class="text-start" style="width:260px;">Donor</th>
                <th class="text-start" style="width:260px;">Address</th>
                <th class="text-start" style="width:220px;">Particulars (Donations)</th>
                <th class="text-start" style="width:260px;">Particulars (Payment Received)</th>
                <th style="width:140px;">Amount</th>
                <th style="width:160px;">Mode</th>
                <th style="width:180px;">Transaction / OR No.</th>
                <th style="width:170px;">Date</th>
              </tr>
            </thead>

            <tbody>
            <?php if($result && $result->num_rows > 0): ?>
              <?php while($row = $result->fetch_assoc()): ?>
                <tr>
                  <td class="text-center">
                    <span class="id-badge"><?= (int)$row['id'] ?></span>
                  </td>
                  <td class="text-start fw-semibold">
                    <?= h(trim(($row['last_name'] ?? '').", ".($row['first_name'] ?? '')." ".($row['middle_name'] ?? ''))) ?>
                  </td>
                  <td class="text-start">
                    <?php
                      $addrParts = array_filter([$row['barangay'] ?? '', $row['city'] ?? '', $row['province'] ?? '']);
                      echo h(implode(", ", $addrParts));
                    ?>
                  </td>
                  <td class="text-start"><?= h($row['donation_particulars'] ?? '-') ?></td>
                  <td class="text-start"><?= h($row['payment_received_particulars'] ?? '-') ?></td>
                  <td class="text-end amount-text"><?= h(formatPeso((float)($row['amount'] ?? 0))) ?></td>
                  <td class="text-center"><?= h($row['mode_of_payment'] ?? '-') ?></td>
                  <td class="text-center"><?= h($row['transaction_no'] ?? '-') ?></td>
                  <td class="text-center"><?= h($row['created_at'] ?? '-') ?></td>
                </tr>
              <?php endwhile; ?>
            <?php else: ?>
              <tr>
                <td colspan="9" class="text-center text-muted py-4">No donations found.</td>
              </tr>
            <?php endif; ?>
            </tbody>
          </table>
        </div>
      </div>

      <div class="d-flex align-items-center justify-content-between flex-wrap gap-2 mt-3">
        <div class="text-muted small">
          Page <strong><?= (int)$page ?></strong> of <strong><?= (int)$totalPages ?></strong>
        </div>

        <nav aria-label="Donation pagination">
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

  <div class="modal fade" id="donationModal" tabindex="-1" aria-labelledby="donationModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-xl modal-dialog-scrollable">
      <div class="modal-content">

        <div class="modal-header">
          <div>
            <h5 class="modal-title" id="donationModalLabel">Add Donation</h5>
            <div class="text-muted small">Select a donor (member) and fill in donation details.</div>
          </div>
          <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
        </div>

        <form method="POST" action="<?= h((string)BASE_URL) ?>/donation/add_donation.php">
          <div class="modal-body">

            <div class="form-section">
              <div class="section-title"><span class="dot"></span> Donor Information</div>

              <div class="row">
                <div class="col-md-6 mb-3">
                  <label class="form-label">Name <span class="text-danger">*</span></label>
                  <select name="member_id" id="member_id" class="form-select" required>
                    <option value="">Select Member</option>
                    <?php foreach ($members as $m): ?>
                      <option value="<?= (int)$m['id'] ?>"><?= h(fullName($m)) ?></option>
                    <?php endforeach; ?>
                  </select>
                </div>

                <div class="col-md-6 mb-3">
                  <label class="form-label">Address (auto from member)</label>
                  <input type="text" id="member_address" class="form-control" value="" readonly>
                  <div class="text-muted small mt-1">Pulled from the selected member’s Barangay, City, Province.</div>
                </div>
              </div>
            </div>

            <div class="form-section">
              <div class="section-title"><span class="dot"></span> Particulars</div>

              <div class="row">
                <div class="col-md-6 mb-3">
                  <label class="form-label">Donations <span class="text-danger">*</span></label>
                  <select name="donation_particulars" class="form-select" required>
                    <option value="">Select</option>
                    <?php foreach ($DONATION_PARTICULARS as $opt): ?>
                      <option value="<?= h($opt) ?>"><?= h($opt) ?></option>
                    <?php endforeach; ?>
                  </select>
                </div>

                <div class="col-md-6 mb-3">
                  <label class="form-label">Payment Received <span class="text-muted">(optional)</span></label>
                  <select name="payment_received_particulars" class="form-select">
                    <option value="">-- Optional --</option>
                    <?php foreach ($PAYMENT_RECEIVED_PARTICULARS as $opt): ?>
                      <option value="<?= h($opt) ?>"><?= h($opt) ?></option>
                    <?php endforeach; ?>
                  </select>
                  <div class="text-muted small mt-1">You can leave this blank.</div>
                </div>
              </div>
            </div>

            <div class="form-section">
              <div class="section-title"><span class="dot"></span> Payment Details</div>

              <div class="row">
                <div class="col-md-4 mb-3">
                  <label class="form-label">Amount <span class="text-danger">*</span></label>
                  <input type="number" name="amount" class="form-control" step="0.01" min="0" required>
                </div>

                <div class="col-md-4 mb-3">
                  <label class="form-label">Mode of Payment <span class="text-danger">*</span></label>
                  <select name="mode_of_payment" class="form-select" required>
                    <option value="">Select</option>
                    <?php foreach ($MODE_OF_PAYMENT as $opt): ?>
                      <option value="<?= h($opt) ?>"><?= h($opt) ?></option>
                    <?php endforeach; ?>
                  </select>
                </div>

                <div class="col-md-4 mb-3">
                  <label class="form-label">Transaction / OR No. <span class="text-muted">(optional)</span></label>
                  <input type="text" name="transaction_no" class="form-control" maxlength="60" placeholder="e.g. OR-2026-000123">
                </div>
              </div>
            </div>

          </div>

          <div class="modal-footer">
            <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Close</button>
            <button type="submit" class="btn btn-success">
              <i class="fa fa-check"></i> Save Donation
            </button>
          </div>
        </form>

      </div>
    </div>
  </div>

</main>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.bundle.min.js"></script>

<script>
(function(){
  const filterBy = document.getElementById('filter_by');
  const box = document.getElementById('dynamic_inputs');

  const current = {
    filter_by: <?= json_encode($filter_by) ?>,
    filter_value: <?= json_encode($filter_value) ?>
  };

  const donationParticulars = <?= json_encode($DONATION_PARTICULARS) ?>;
  const paymentReceivedParticulars = <?= json_encode($PAYMENT_RECEIVED_PARTICULARS) ?>;
  const modeOfPayment = <?= json_encode($MODE_OF_PAYMENT) ?>;

  function esc(s){ return String(s ?? '').replaceAll('"','&quot;'); }

  function inputText(placeholder){
    return `
      <input type="text"
             name="filter_value"
             class="form-control"
             placeholder="${placeholder}"
             value="${esc(current.filter_value)}"
             autocomplete="off">
    `;
  }

  function selectFrom(list, placeholder){
    let opts = `<option value="">${placeholder}</option>`;
    list.forEach(v=>{
      const sel = (current.filter_value===v) ? 'selected' : '';
      opts += `<option value="${esc(v)}" ${sel}>${v}</option>`;
    });
    return `<select name="filter_value" class="form-select">${opts}</select>`;
  }

  function render(){
    const v = filterBy.value;
    box.innerHTML = '';
    if (!v) return;

    if (v === 'donation_particulars') { box.innerHTML = selectFrom(donationParticulars, 'Select'); return; }
    if (v === 'payment_received_particulars') { box.innerHTML = selectFrom(paymentReceivedParticulars, 'Select'); return; }
    if (v === 'mode_of_payment') { box.innerHTML = selectFrom(modeOfPayment, 'Select'); return; }

    if (v === 'name') { box.innerHTML = inputText('Type donor name...'); return; }
    if (v === 'transaction_no') { box.innerHTML = inputText('Type transaction / OR no...'); return; }

    box.innerHTML = inputText('Type value...');
  }

  filterBy.addEventListener('change', function(){
    render();
  });

  render();
})();
</script>

<script>
document.addEventListener("DOMContentLoaded", function(){
  const memberSelect = document.getElementById("member_id");
  const addrInput = document.getElementById("member_address");
  if (!memberSelect || !addrInput) return;

  async function loadMemberAddress(memberId){
    if (!memberId) { addrInput.value = ""; return; }

    try{
      const res = await fetch("<?= h((string)BASE_URL) ?>/donation/ajax_get_member.php?id=" + encodeURIComponent(memberId));
      const data = await res.json();

      if (!data || data.success !== true) {
        addrInput.value = "";
        return;
      }

      const parts = [data.barangay, data.city, data.province].filter(Boolean);
      addrInput.value = parts.join(", ");
    }catch(e){
      addrInput.value = "";
    }
  }

  memberSelect.addEventListener("change", function(){
    loadMemberAddress(this.value);
  });
});
</script>

<?php include __DIR__ . '/../includes/footer.php'; ?>