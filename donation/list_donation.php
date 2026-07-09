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
    $memberType = trim((string)($m['member_type'] ?? ''));
    $institution = trim((string)($m['institution_name'] ?? ''));

    if ($memberType === 'Institution') {
        return $institution !== '' ? $institution : 'Institution';
    }

    $last = trim((string)($m['last_name'] ?? ''));
    $first = trim((string)($m['first_name'] ?? ''));
    $middle = trim((string)($m['middle_name'] ?? ''));

    $name = trim($last . ', ' . $first . ($middle !== '' ? ' ' . $middle : ''));
    $name = trim($name, " ,");

    return $name !== '' ? $name : '—';
}

function formatPeso($amount): string {
    return '₱ ' . number_format((float)$amount, 2);
}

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

$filter_by    = $_GET['filter_by'] ?? '';
$filter_value = trim($_GET['filter_value'] ?? '');
$date_from    = trim($_GET['date_from'] ?? '');
$date_to      = trim($_GET['date_to'] ?? '');

$page     = clampInt($_GET['page'] ?? 1, 1, 1000000, 1);
$per_page = clampInt($_GET['per_page'] ?? 50, 5, 100, 50);
$offset   = ($page - 1) * $per_page;

$where  = [];
$params = [];
$types  = "";

if ($filter_by !== '' && $filter_value !== '') {
    if ($filter_by === 'name') {
        $where[] = "(
            m.last_name LIKE ?
            OR m.first_name LIKE ?
            OR m.middle_name LIKE ?
            OR m.institution_name LIKE ?
            OR CONCAT(m.first_name, ' ', m.last_name) LIKE ?
            OR CONCAT(m.last_name, ', ', m.first_name) LIKE ?
        )";
        $types  .= "ssssss";
        $like = "%{$filter_value}%";
        $params[] = $like;
        $params[] = $like;
        $params[] = $like;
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

$query = "
SELECT
  d.id,
  d.member_id,
  d.donation_particulars,
  d.payment_received_particulars,
  d.amount,
  d.mode_of_payment,
  d.transaction_no,
  d.notes,
  d.created_at,

  m.member_type,
  m.institution_name,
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

$members = [];
$memSql = "
SELECT
  id,
  member_type,
  institution_name,
  last_name,
  first_name,
  middle_name,
  province,
  city,
  barangay
FROM members
ORDER BY
  CASE
    WHEN member_type = 'Institution' THEN institution_name
    ELSE last_name
  END ASC,
  first_name ASC
";
$memRes = $conn->query($memSql);

if ($memRes) {
  while ($r = $memRes->fetch_assoc()) $members[] = $r;
}

$resetUrl = h(basename($_SERVER['PHP_SELF']));

$hasFilters =
  $filter_by !== '' ||
  $filter_value !== '' ||
  $date_from !== '' ||
  $date_to !== '' ||
  ($page !== 1);

$qs = $_GET;
unset($qs['page']);
$baseQueryString = http_build_query($qs);

function pageUrl($p, $baseQueryString){
    $p = max(1, (int)$p);
    $join = $baseQueryString ? "&" : "";
    return h(basename($_SERVER['PHP_SELF']) . "?" . $baseQueryString . $join . "page=" . $p);
}

$rangeFrom = $totalRows ? ($offset + 1) : 0;
$rangeTo   = min($offset + $per_page, $totalRows);
?>

<?php include __DIR__ . '/../includes/header.php'; ?>
<?php include __DIR__ . '/../includes/navbar.php'; ?>

<style>
  :root {
    --brand-950: #052e1b;
    --brand-900: #064e2b;
    --brand-800: #166534;
    --brand-700: #15803d;
    --brand-600: #16a34a;
    --brand-500: #22c55e;
    --brand-100: #dcfce7;
    --brand-50: #f0fdf4;

    --ink: #0f172a;
    --text: #1f2937;
    --soft: #64748b;
    --muted: #94a3b8;
    --line: #e2e8f0;
    --line-dark: #cbd5e1;
    --page: #f8fafc;
    --card: #ffffff;

    --danger: #dc2626;
    --radius-xl: 24px;
    --radius-lg: 18px;
    --radius-md: 14px;

    --shadow-sm: 0 8px 20px rgba(15, 23, 42, .06);
    --shadow-md: 0 18px 40px rgba(15, 23, 42, .09);
    --shadow-lg: 0 26px 70px rgba(15, 23, 42, .16);
  }

  html,
  body {
    margin: 0 !important;
    padding: 0 !important;
    color: var(--text);
    background:
      radial-gradient(circle at top left, rgba(34, 197, 94, .18), transparent 30%),
      radial-gradient(circle at top right, rgba(6, 78, 43, .10), transparent 34%),
      linear-gradient(180deg, #ffffff 0%, var(--page) 42%, #eef2f7 100%);
    font-family: Inter, system-ui, -apple-system, BlinkMacSystemFont, "Segoe UI", sans-serif;
  }

  main.app-content,
  .app-content,
  .content-wrapper,
  .main,
  .page-content,
  .content,
  .container-fluid {
    margin-top: 0 !important;
    padding-top: 0 !important;
  }

  .page-shell {
    width: 100%;
    padding: 22px 18px 38px;
  }

  .page-wrap {
    width: 100%;
    max-width: 1640px;
    margin: 0 auto;
  }

  .hero-card {
    position: relative;
    overflow: hidden;
    border-radius: var(--radius-xl);
    border: 1px solid rgba(22, 101, 52, .12);
    background:
      linear-gradient(135deg, rgba(255, 255, 255, .96), rgba(240, 253, 244, .92)),
      #fff;
    box-shadow: var(--shadow-md);
  }

  .hero-card::before {
    content: "";
    position: absolute;
    inset: 0;
    background:
      radial-gradient(circle at 88% 8%, rgba(34, 197, 94, .22), transparent 24%),
      radial-gradient(circle at 10% 95%, rgba(20, 83, 45, .10), transparent 25%);
    pointer-events: none;
  }

  .hero-inner {
    position: relative;
    z-index: 1;
    padding: 22px;
  }

  .hero-row {
    display: flex;
    justify-content: space-between;
    gap: 18px;
    align-items: flex-start;
    flex-wrap: wrap;
  }

  .eyebrow {
    display: inline-flex;
    align-items: center;
    gap: 8px;
    padding: 7px 11px;
    border-radius: 999px;
    color: var(--brand-900);
    background: rgba(34, 197, 94, .12);
    border: 1px solid rgba(34, 197, 94, .18);
    font-size: .76rem;
    font-weight: 900;
    letter-spacing: .06em;
    text-transform: uppercase;
  }

  .page-title {
    margin: 12px 0 0;
    color: var(--brand-950);
    font-size: clamp(1.55rem, 2.2vw, 2.25rem);
    font-weight: 950;
    letter-spacing: -.04em;
    line-height: 1.05;
  }

  .page-subtitle {
    margin: 9px 0 0;
    color: var(--soft);
    font-size: .97rem;
  }

  .page-subtitle strong {
    color: var(--brand-900);
    font-weight: 900;
  }

  .hero-actions {
    display: flex;
    gap: 10px;
    flex-wrap: wrap;
    align-items: center;
  }

  .btn {
    border-radius: 13px;
    font-weight: 800;
    display: inline-flex;
    align-items: center;
    gap: 8px;
    white-space: nowrap;
    transition: transform .16s ease, box-shadow .16s ease, background .16s ease, border-color .16s ease;
    box-shadow: none !important;
  }

  .btn:hover {
    transform: translateY(-1px);
  }

  .btn-success {
    background: linear-gradient(135deg, var(--brand-700), var(--brand-500));
    border: 0;
    color: #fff;
  }

  .btn-success:hover {
    background: linear-gradient(135deg, var(--brand-900), var(--brand-600));
    color: #fff;
    box-shadow: 0 14px 30px rgba(22, 163, 74, .22) !important;
  }

  .btn-outline-secondary {
    border-color: var(--line-dark);
    color: var(--ink);
    background: #fff;
  }

  .btn-outline-secondary:hover {
    color: #fff;
    background: var(--ink);
    border-color: var(--ink);
  }

  .metrics-grid {
    display: grid;
    grid-template-columns: repeat(4, minmax(0, 1fr));
    gap: 14px;
    margin-top: 18px;
  }

  .metric-card {
    position: relative;
    overflow: hidden;
    min-height: 104px;
    padding: 16px;
    border-radius: var(--radius-lg);
    border: 1px solid rgba(226, 232, 240, .9);
    background: rgba(255, 255, 255, .92);
    box-shadow: var(--shadow-sm);
  }

  .metric-card::after {
    content: "";
    position: absolute;
    right: -28px;
    bottom: -34px;
    width: 110px;
    height: 110px;
    border-radius: 999px;
    background: rgba(34, 197, 94, .10);
  }

  .metric-label {
    color: var(--soft);
    font-size: .73rem;
    text-transform: uppercase;
    letter-spacing: .075em;
    font-weight: 900;
  }

  .metric-value {
    margin-top: 8px;
    color: var(--brand-900);
    font-size: 1.55rem;
    line-height: 1;
    font-weight: 950;
    letter-spacing: -.04em;
  }

  .metric-note {
    margin-top: 8px;
    color: var(--muted);
    font-size: .80rem;
    font-weight: 700;
  }

  .panel {
    margin-top: 16px;
    border-radius: var(--radius-xl);
    border: 1px solid rgba(226, 232, 240, .95);
    background: rgba(255, 255, 255, .94);
    box-shadow: var(--shadow-md);
    overflow: hidden;
  }

  .panel-top {
    padding: 17px 18px;
    display: flex;
    align-items: flex-start;
    justify-content: space-between;
    gap: 14px;
    flex-wrap: wrap;
    border-bottom: 1px solid var(--line);
    background: linear-gradient(180deg, #fff, #f8fafc);
  }

  .panel-title {
    margin: 0;
    color: var(--brand-950);
    font-size: 1rem;
    font-weight: 950;
    letter-spacing: -.02em;
    display: flex;
    align-items: center;
    gap: 9px;
  }

  .panel-help {
    margin-top: 5px;
    color: var(--soft);
    font-size: .86rem;
  }

  .panel-body {
    padding: 18px;
  }

  .field {
    min-width: 0;
  }

  .field label,
  .form-label {
    color: #334155;
    font-size: .78rem;
    font-weight: 850;
    margin-bottom: 7px;
  }

  .form-control,
  .form-select {
    height: 45px;
    border-radius: 14px;
    border: 1px solid var(--line-dark);
    background-color: #fff;
    color: var(--ink);
    box-shadow: none !important;
  }

  .form-control:focus,
  .form-select:focus {
    border-color: rgba(34, 197, 94, .58);
    box-shadow: 0 0 0 .22rem rgba(34, 197, 94, .14) !important;
  }

  .combo-box {
    position: relative;
  }

  .combo-input {
    padding-right: 44px;
  }

  .combo-toggle {
    position: absolute;
    top: 1px;
    right: 1px;
    width: 42px;
    height: 43px;
    border: 0;
    border-left: 1px solid var(--line-dark);
    border-radius: 0 14px 14px 0;
    background: #fff;
    color: var(--soft);
    display: inline-flex;
    align-items: center;
    justify-content: center;
  }

  .combo-toggle:disabled {
    background: #f8fafc;
    color: var(--muted);
    cursor: not-allowed;
  }

  .combo-menu {
    position: absolute;
    top: calc(100% + 6px);
    left: 0;
    right: 0;
    z-index: 2000;
    max-height: 260px;
    overflow-y: auto;
    border: 1px solid var(--line-dark);
    border-radius: 14px;
    background: #fff;
    box-shadow: var(--shadow-md);
    display: none;
  }

  .combo-menu.show {
    display: block;
  }

  .combo-option,
  .combo-empty {
    padding: 10px 12px;
    font-size: .9rem;
  }

  .combo-option {
    cursor: pointer;
    color: var(--ink);
  }

  .combo-option:hover,
  .combo-option.active {
    background: var(--brand-50);
    color: var(--brand-900);
  }

  .combo-empty {
    color: var(--soft);
  }

  .filter-toolbar-actions {
    display: flex;
    gap: 10px;
    flex-wrap: wrap;
    align-items: center;
  }

  .filter-actions {
    display: flex;
    gap: 10px;
    align-items: center;
  }

  .toolbar {
    display: flex;
    gap: 12px;
    justify-content: space-between;
    align-items: center;
    flex-wrap: wrap;
  }

  .search-wrap {
    position: relative;
    flex: 1 1 420px;
    max-width: 760px;
  }

  .search-wrap i {
    position: absolute;
    left: 14px;
    top: 50%;
    transform: translateY(-50%);
    color: var(--soft);
  }

  .search-wrap input {
    padding-left: 42px;
  }

  .small-note {
    color: var(--soft);
    font-size: .84rem;
    font-weight: 700;
  }

  .filter-drawer-backdrop {
    position: fixed;
    inset: 0;
    z-index: 1040;
    background: rgba(15, 23, 42, .38);
    opacity: 0;
    pointer-events: none;
    transition: opacity .18s ease;
  }

  .filter-drawer-backdrop.show {
    opacity: 1;
    pointer-events: auto;
  }

  .filter-drawer {
    position: fixed;
    top: 0;
    right: 0;
    z-index: 1050;
    width: min(460px, 94vw);
    height: 100vh;
    background: #fff;
    border-left: 1px solid var(--line);
    box-shadow: -24px 0 60px rgba(15, 23, 42, .18);
    transform: translateX(105%);
    transition: transform .22s ease;
    display: flex;
    flex-direction: column;
  }

  .filter-drawer.show {
    transform: translateX(0);
  }

  .filter-drawer-header {
    padding: 18px;
    border-bottom: 1px solid var(--line);
    background: linear-gradient(180deg, #fff, #f8fafc);
    display: flex;
    justify-content: space-between;
    gap: 12px;
    align-items: flex-start;
  }

  .filter-drawer-title {
    margin: 0;
    color: var(--brand-950);
    font-weight: 950;
    display: flex;
    align-items: center;
    gap: 9px;
  }

  .filter-drawer-body {
    padding: 18px;
    overflow-y: auto;
  }

  .drawer-filter-row {
    display: grid;
    grid-template-columns: 1fr;
    gap: 14px;
  }

  .drawer-actions {
    display: grid;
    grid-template-columns: 1fr;
  }

  body.filter-open {
    overflow: hidden;
  }

  .table-card {
    margin-top: 16px;
    overflow: hidden;
    border-radius: var(--radius-xl);
    border: 1px solid rgba(226, 232, 240, .95);
    background: var(--card);
    box-shadow: var(--shadow-md);
  }

  .table-responsive {
    max-height: calc(100vh - 260px);
    overflow-x: visible !important;
  }

  .donations-table {
    width: 100%;
    margin: 0;
    table-layout: auto;
  }

  .donations-table thead th {
    position: sticky;
    top: 0;
    z-index: 3;
    padding: 13px;
    color: #334155 !important;
    background: #f8fafc !important;
    border-color: #e2e8f0 !important;
    font-size: .68rem;
    font-weight: 950;
    letter-spacing: .085em;
    text-transform: uppercase;
    white-space: normal;
    overflow-wrap: anywhere;
  }

  .donations-table tbody td {
    padding: 13px;
    border-color: rgba(226, 232, 240, .9);
    vertical-align: top;
    font-size: .91rem;
    white-space: normal;
    overflow-wrap: anywhere;
    word-break: break-word;
  }

  .donations-table tbody tr {
    transition: background .14s ease;
  }

  .donations-table tbody tr:nth-child(even) {
    background: #fbfdff;
  }

  .donations-table tbody tr:hover {
    background: var(--brand-50);
  }

  .id-pill {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    min-width: 58px;
    height: 34px;
    padding: 0 10px;
    border-radius: 999px;
    background: #f1f5f9;
    border: 1px solid var(--line);
    color: var(--ink);
    font-weight: 950;
  }

  .stack {
    display: flex;
    flex-direction: column;
    gap: 4px;
    min-width: 0;
  }

  .stack .top {
    color: var(--ink);
    font-weight: 900;
  }

  .stack .sub {
    color: var(--soft);
    font-size: .79rem;
    font-weight: 650;
  }

  .amount-text {
    color: var(--brand-900);
    font-weight: 950;
    white-space: nowrap;
  }

  .mode-pill {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    min-height: 30px;
    padding: .35rem .72rem;
    border-radius: 999px;
    font-size: .74rem;
    font-weight: 900;
    color: #166534;
    background: rgba(34, 197, 94, .13);
    border: 1px solid rgba(34, 197, 94, .22);
  }

  .empty-state {
    padding: 42px 20px;
    text-align: center;
    color: var(--soft);
  }

  .empty-state i {
    width: 54px;
    height: 54px;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    border-radius: 18px;
    color: var(--brand-800);
    background: var(--brand-50);
    margin-bottom: 12px;
    font-size: 1.25rem;
  }

  .pagination-wrap {
    margin-top: 16px;
    display: flex;
    justify-content: space-between;
    gap: 12px;
    align-items: center;
    flex-wrap: wrap;
  }

  .pagination .page-link {
    margin: 0 2px;
    border-radius: 12px;
    color: var(--brand-900);
    border-color: var(--line);
    font-weight: 800;
  }

  .pagination .page-item.active .page-link {
    color: #fff;
    background: var(--brand-700);
    border-color: var(--brand-700);
  }

  .pagination .page-link:hover {
    color: var(--brand-950);
    background: var(--brand-50);
  }

  .alert-success {
    background: #ecfdf5;
    border: 1px solid #a7f3d0;
    color: #065f46;
    border-radius: 16px;
  }

  .alert-danger {
    background: #fef2f2;
    border: 1px solid #fecaca;
    color: #991b1b;
    border-radius: 16px;
  }

  .modal-content {
    border: 0;
    border-radius: 24px;
    overflow: hidden;
    box-shadow: var(--shadow-lg);
  }

  .modal-header {
    padding: 20px 22px;
    border-bottom: 1px solid var(--line);
    background:
      radial-gradient(circle at right top, rgba(34, 197, 94, .18), transparent 28%),
      linear-gradient(135deg, #fff, var(--brand-50));
  }

  .modal-title {
    margin: 0;
    color: var(--brand-950);
    font-weight: 950;
    letter-spacing: -.02em;
  }

  .modal-body {
    padding: 22px;
    background: #fbfdff;
  }

  .modal-footer {
    position: sticky;
    bottom: 0;
    z-index: 5;
    padding: 16px 22px;
    border-top: 1px solid var(--line);
    background: rgba(255, 255, 255, .96);
    backdrop-filter: blur(10px);
  }

  #donationModal .modal-dialog.modal-dialog-scrollable {
    height: calc(100vh - 2rem);
  }

  #donationModal .modal-content {
    max-height: calc(100vh - 2rem);
  }

  #donationModal .modal-body {
    overflow-y: auto !important;
    -webkit-overflow-scrolling: touch;
    max-height: calc(100vh - 168px);
  }

  .form-section {
    padding: 18px;
    border: 1px solid var(--line);
    border-radius: 20px;
    background: #fff;
    box-shadow: var(--shadow-sm);
    margin-bottom: 14px;
  }

  .section-title {
    margin: 0 0 14px;
    color: var(--brand-950);
    font-size: .94rem;
    font-weight: 950;
    display: flex;
    gap: 9px;
    align-items: center;
  }

  .section-title i {
    color: var(--brand-700);
  }

  @media (max-width: 992px) {
    .metrics-grid {
      grid-template-columns: repeat(2, minmax(0, 1fr));
    }

    .table-responsive {
      max-height: none;
    }
  }

  @media (max-width: 768px) {
    .page-shell {
      padding: 14px 12px 30px;
    }

    .hero-inner,
    .panel-body,
    .modal-body {
      padding: 16px;
    }

    .hero-actions,
    .hero-actions .btn,
    .filter-toolbar-actions,
    .filter-toolbar-actions .btn,
    .filter-actions,
    .filter-actions .btn {
      width: 100%;
    }

    .hero-actions .btn,
    .filter-toolbar-actions .btn,
    .filter-actions .btn {
      justify-content: center;
    }
  }

  @media (max-width: 576px) {
    .metrics-grid {
      grid-template-columns: 1fr;
    }

    .pagination {
      flex-wrap: wrap;
      justify-content: center;
    }

    .donations-table thead th,
    .donations-table tbody td {
      font-size: .76rem;
      padding: 9px 6px;
    }
  }
  /* MOBILE TABLE CARD VIEW */
@media (max-width: 768px) {

  .table-responsive {
    overflow-x: visible !important;
    max-height: unset !important;
  }

  .donations-table,
  .donations-table thead,
  .donations-table tbody,
  .donations-table th,
  .donations-table td,
  .donations-table tr {
    display: block;
    width: 100%;
  }

  .donations-table {
    min-width: 0 !important;
    border: 0;
  }

  .donations-table thead {
    display: none;
  }

  .donations-table tbody {
    display: flex;
    flex-direction: column;
    gap: 14px;
    padding: 12px;
  }

  .donations-table tbody tr.donation-row {
    border: 1px solid var(--line);
    border-radius: 18px;
    background: #fff;
    padding: 14px;
    box-shadow: var(--shadow-sm);
  }

  .donations-table tbody td {
    display: grid;
    grid-template-columns: 120px minmax(0, 1fr);
    gap: 10px;
    align-items: start;
    text-align: left !important;
    border: 0 !important;
    padding: 8px 0;
    font-size: .88rem;
  }

  .donations-table tbody td::before {
    content: attr(data-label);
    font-size: .72rem;
    font-weight: 900;
    text-transform: uppercase;
    letter-spacing: .05em;
    color: var(--soft);
  }

  .donations-table tbody td:first-child {
    padding-top: 0;
  }

  .donations-table tbody td:last-child {
    padding-bottom: 0;
  }

  .donations-table .id-pill,
  .donations-table .mode-pill {
    justify-self: start;
  }

  .donations-table .amount-text {
    text-align: left !important;
  }
}

@media (max-width: 480px) {

  .donations-table tbody td {
    grid-template-columns: 1fr;
    gap: 4px;
  }

  .donations-table tbody tr.donation-row {
    padding: 12px;
  }
}
</style>

<main class="app-content">
  <div class="page-shell">
    <div class="page-wrap">

      <section class="hero-card">
        <div class="hero-inner">
          <div class="hero-row">
            <div>
              <div class="eyebrow">
                <i class="fa fa-hand-holding-heart"></i>
                Donation Directory
              </div>

              <h2 class="page-title">Donation Records</h2>

              <div class="page-subtitle">
                Showing <strong><?= (int)$rangeFrom ?></strong>–<strong><?= (int)$rangeTo ?></strong>
                of <strong><?= (int)$totalRows ?></strong>
                • Page <strong><?= (int)$page ?></strong> of <strong><?= (int)$totalPages ?></strong>
              </div>
            </div>

            <div class="hero-actions">
              <button type="button" class="btn btn-outline-secondary btn-sm" id="openFilterBtn">
                <i class="fa fa-sliders"></i> Filters
              </button>

              <button type="button" class="btn btn-success btn-sm" data-bs-toggle="modal" data-bs-target="#donationModal">
                <i class="fa fa-plus"></i> Add Donation
              </button>

              <?php if ($hasFilters): ?>
                <a href="<?= $resetUrl ?>" class="btn btn-outline-secondary btn-sm">
                  <i class="fa fa-rotate-left"></i> Clear Filters
                </a>
              <?php endif; ?>
            </div>
          </div>

          <div class="metrics-grid">
            <div class="metric-card">
              <div class="metric-label">Filtered Total Amount</div>
              <div class="metric-value"><?= h(formatPeso($statsTotalAmount)) ?></div>
              <div class="metric-note">Total donations in this view</div>
            </div>

            <div class="metric-card">
              <div class="metric-label">Filtered Records</div>
              <div class="metric-value"><?= number_format((int)$totalRows) ?></div>
              <div class="metric-note">Current result count</div>
            </div>

            <div class="metric-card">
              <div class="metric-label">Rows Per Page</div>
              <div class="metric-value"><?= number_format((int)$per_page) ?></div>
              <div class="metric-note">Pagination setting</div>
            </div>

            <div class="metric-card">
              <div class="metric-label">Active Filters</div>
              <div class="metric-value"><?= $hasFilters ? 'Yes' : 'No' ?></div>
              <div class="metric-note">Filter status</div>
            </div>
          </div>
        </div>
      </section>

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

      <section class="panel">
        <div class="panel-top">
          <div>
            <h5 class="panel-title">
              <i class="fa fa-hand-holding-heart"></i>
              Donation Records
            </h5>
            <div class="panel-help">Use quick search or open advanced filters.</div>
          </div>

          <div class="filter-toolbar-actions">
            <button type="button" class="btn btn-outline-secondary" id="openFilterBtnPanel">
              <i class="fa fa-sliders"></i> Filters
            </button>

            <?php if ($hasFilters): ?>
              <a href="<?= $resetUrl ?>" class="btn btn-outline-secondary">
                <i class="fa fa-rotate-left"></i> Reset
              </a>
            <?php endif; ?>
          </div>
        </div>

        <div class="panel-body">
          <div class="toolbar">
            <div class="search-wrap">
              <i class="fa fa-magnifying-glass"></i>
              <input id="tableSearch" type="text" class="form-control" placeholder="Quick search on this page..." autocomplete="off">
            </div>

            <div class="small-note" id="tableSearchMeta"></div>
          </div>
        </div>
      </section>

      <section class="table-card">
        <div class="table-responsive">
          <table class="table table-hover align-middle donations-table" id="donationsTable">
            <thead>
              <tr>
                <th class="text-center">ID</th>
                <th class="text-start">Donor</th>
                <th class="text-start">Address</th>
                <th class="text-start">Donation</th>
                <th class="text-start">Payment Received</th>
                <th class="text-end">Amount</th>
                <th class="text-center">Mode</th>
                <th class="text-center">Transaction / OR No.</th>
                <th class="text-start">Notes / Comment</th>
                <th class="text-center">Date</th>
              </tr>
            </thead>

            <tbody>
            <?php if($result && $result->num_rows > 0): ?>
              <?php while($row = $result->fetch_assoc()): ?>
                <?php
                  $addrParts = array_filter([
                    $row['barangay'] ?? '',
                    $row['city'] ?? '',
                    $row['province'] ?? ''
                  ]);

                  $donorName = fullName($row);
                  $createdAt = trim((string)($row['created_at'] ?? ''));
                  $displayDate = $createdAt !== '' ? date('M d, Y', strtotime($createdAt)) : '—';
                ?>

                <tr class="donation-row">
                  <td class="text-center">
                    <span class="id-pill"><?= (int)$row['id'] ?></span>
                  </td>

                  <td class="text-start">
                    <div class="stack">
                      <div class="top"><?= h($donorName) ?></div>
                      <div class="sub">Member ID: <?= (int)$row['member_id'] ?></div>
                    </div>
                  </td>

                  <td class="text-start">
                    <?= h(implode(", ", $addrParts) ?: '—') ?>
                  </td>

                  <td class="text-start">
                    <?= h($row['donation_particulars'] ?? '—') ?>
                  </td>

                  <td class="text-start">
                    <?= h($row['payment_received_particulars'] ?? '—') ?>
                  </td>

                  <td class="text-end amount-text">
                    <?= h(formatPeso((float)($row['amount'] ?? 0))) ?>
                  </td>

                  <td class="text-center">
                    <span class="mode-pill"><?= h($row['mode_of_payment'] ?? '—') ?></span>
                  </td>

                  <td class="text-center">
                    <?= h($row['transaction_no'] ?? '—') ?>
                  </td>

                  <td class="text-start">
                    <?= h($row['notes'] ?? '—') ?>
                  </td>

                  <td class="text-center">
                    <?= h($displayDate) ?>
                  </td>
                </tr>
              <?php endwhile; ?>
            <?php else: ?>
              <tr>
                <td colspan="10">
                  <div class="empty-state">
                    <i class="fa fa-hand-holding-heart"></i>
                    <div class="fw-bold">No donations found</div>
                    <div class="small">Try changing your filters or add a new donation.</div>
                  </div>
                </td>
              </tr>
            <?php endif; ?>
            </tbody>
          </table>
        </div>
      </section>

      <div class="pagination-wrap">
        <div class="small-note">
          Page <strong><?= (int)$page ?></strong> of <strong><?= (int)$totalPages ?></strong>
        </div>

        <nav aria-label="Donation pagination">
          <ul class="pagination mb-0">
            <li class="page-item <?= ($page <= 1) ? 'disabled' : '' ?>">
              <a class="page-link" href="<?= pageUrl(1, $baseQueryString) ?>">First</a>
            </li>

            <li class="page-item <?= ($page <= 1) ? 'disabled' : '' ?>">
              <a class="page-link" href="<?= pageUrl($page - 1, $baseQueryString) ?>">&laquo;</a>
            </li>

            <?php
              $window = 2;
              $start = max(1, $page - $window);
              $end = min($totalPages, $page + $window);

              if ($start > 1) {
                  echo '<li class="page-item disabled"><span class="page-link">...</span></li>';
              }

              for ($p = $start; $p <= $end; $p++):
            ?>
              <li class="page-item <?= ($p === $page) ? 'active' : '' ?>">
                <a class="page-link" href="<?= pageUrl($p, $baseQueryString) ?>"><?= (int)$p ?></a>
              </li>
            <?php endfor; ?>

            <?php
              if ($end < $totalPages) {
                  echo '<li class="page-item disabled"><span class="page-link">...</span></li>';
              }
            ?>

            <li class="page-item <?= ($page >= $totalPages) ? 'disabled' : '' ?>">
              <a class="page-link" href="<?= pageUrl($page + 1, $baseQueryString) ?>">&raquo;</a>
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
            <h5 class="modal-title" id="donationModalLabel">
              <i class="fa fa-hand-holding-heart me-2"></i> Add Donation
            </h5>
            <div class="text-muted small">Select a donor member and fill in donation details.</div>
          </div>

          <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
        </div>

        <form method="POST" action="<?= h((string)BASE_URL) ?>/donation/add_donation.php">
          <div class="modal-body">

            <div class="form-section">
              <h6 class="section-title">
                <i class="fa fa-user"></i>
                Donor Information
              </h6>

              <div class="row g-3">
                <div class="col-md-4">
                  <label class="form-label">Member Type <span class="text-danger">*</span></label>
                  <select name="member_type" id="member_type" class="form-select" required>
                    <option value="">Select Member Type</option>
                    <option value="Individual">Individual</option>
                    <option value="Institution">Institution</option>
                  </select>
                  <div class="small-note mt-1">Choose member type first.</div>
                </div>

                <div class="col-md-4">
                  <label class="form-label">Name <span class="text-danger">*</span></label>
                  <input type="hidden" name="member_id" id="member_id" value="">

                  <div class="combo-box" id="member_combo">
                    <input
                      type="text"
                      id="member_search"
                      class="form-control combo-input"
                      placeholder="Choose member type first"
                      autocomplete="off"
                      disabled
                      required
                    >
                    <button type="button" class="combo-toggle" id="member_combo_toggle" disabled aria-label="Show member names">
                      <i class="fa fa-chevron-down"></i>
                    </button>
                    <div class="combo-menu" id="member_combo_menu" role="listbox"></div>
                  </div>

                  <div class="small-note mt-1">Type to search or click the arrow to choose from the list.</div>
                </div>

                <div class="col-md-4">
                  <label class="form-label">Address Auto From Member</label>
                  <input type="text" id="member_address" class="form-control" value="" readonly>
                  <div class="small-note mt-1">Pulled from the selected member’s Barangay, City, Province.</div>
                </div>
              </div>
            </div>

            <div class="form-section">
              <h6 class="section-title">
                <i class="fa fa-list-check"></i>
                Particulars
              </h6>

              <div class="row g-3">
                <div class="col-md-6">
                  <label class="form-label">Type <span class="text-danger">*</span></label>
                  <select id="transaction_type" name="transaction_type" class="form-select" required>
                    <option value="">Select Type</option>
                    <option value="Donation">Donation</option>
                    <option value="Payment">Payment Received</option>
                  </select>
                </div>

                <div class="col-md-6">
                  <label class="form-label">Particulars <span class="text-danger">*</span></label>
                  <select id="particulars_select" name="particulars_select" class="form-select" required disabled>
                    <option value="">Select Type First</option>
                  </select>

                  <input type="hidden" id="donation_particulars" name="donation_particulars" value="">
                  <input type="hidden" id="payment_received_particulars" name="payment_received_particulars" value="">

                  <div class="small-note mt-1">Options change based on the selected type.</div>
                </div>
              </div>
            </div>

            <div class="form-section mb-0">
              <h6 class="section-title">
                <i class="fa fa-money-bill-wave"></i>
                Payment Details
              </h6>

              <div class="row g-3">
                <div class="col-md-4">
                  <label class="form-label">Amount <span class="text-danger">*</span></label>
                  <input type="number" name="amount" class="form-control" step="0.01" min="0" required>
                </div>

                <div class="col-md-4">
                  <label class="form-label">Mode of Payment <span class="text-danger">*</span></label>
                  <select name="mode_of_payment" class="form-select" required>
                    <option value="">Select</option>
                    <?php foreach ($MODE_OF_PAYMENT as $opt): ?>
                      <option value="<?= h($opt) ?>"><?= h($opt) ?></option>
                    <?php endforeach; ?>
                  </select>
                </div>

                <div class="col-md-4">
                  <label class="form-label">Transaction / OR No. <span class="text-muted">(optional)</span></label>
                  <input type="text" name="transaction_no" class="form-control" maxlength="60" placeholder="e.g. OR-2026-000123">
                </div>

                <div class="col-12">
                  <label class="form-label">Notes / Comment <span class="text-muted">(optional)</span></label>
                  <textarea
                    name="notes"
                    class="form-control"
                    rows="3"
                    maxlength="500"
                    placeholder="Add notes or comment for this transaction..."></textarea>
                  <div class="small-note mt-1">This will be saved together with the transaction record.</div>
                </div>
              </div>
            </div>

          </div>

          <div class="modal-footer">
            <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">
              Cancel
            </button>

            <button type="submit" class="btn btn-success">
              <i class="fa fa-check me-1"></i> Save Donation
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
  const memberTypeSelect = document.getElementById("member_type");
  const memberIdInput = document.getElementById("member_id");
  const memberSearchInput = document.getElementById("member_search");
  const memberComboToggle = document.getElementById("member_combo_toggle");
  const memberComboMenu = document.getElementById("member_combo_menu");
  const addrInput = document.getElementById("member_address");

  if (!memberTypeSelect || !memberIdInput || !memberSearchInput || !memberComboToggle || !memberComboMenu || !addrInput) return;

  const members = <?= json_encode(array_map(function($m) {
      $addressParts = array_values(array_filter([
          trim((string)($m['barangay'] ?? '')),
          trim((string)($m['city'] ?? '')),
          trim((string)($m['province'] ?? '')),
      ], fn($x) => $x !== ''));

      return [
          'id' => (int)($m['id'] ?? 0),
          'type' => trim((string)($m['member_type'] ?? '')),
          'name' => fullName($m),
          'address' => implode(', ', $addressParts),
      ];
  }, $members), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?>;

  let currentMembers = [];
  let filteredMembers = [];
  let activeIndex = -1;

  function makeLabel(member) {
    return member.name + " (ID: " + member.id + ")";
  }

  function clearSelectedMember() {
    memberIdInput.value = "";
    addrInput.value = "";
  }

  function closeMenu() {
    memberComboMenu.classList.remove("show");
    activeIndex = -1;
  }

  function openMenu() {
    if (memberSearchInput.disabled) return;
    renderMenu(memberSearchInput.value);
    memberComboMenu.classList.add("show");
  }

  function renderMenu(filterText = "") {
    const q = String(filterText || "").trim().toLowerCase();
    memberComboMenu.innerHTML = "";

    filteredMembers = currentMembers
      .filter(function(member) {
        return !q || makeLabel(member).toLowerCase().includes(q);
      })
      .slice(0, 100);

    if (!filteredMembers.length) {
      const empty = document.createElement("div");
      empty.className = "combo-empty";
      empty.textContent = currentMembers.length ? "No matching member found" : "No members found for this type";
      memberComboMenu.appendChild(empty);
      return;
    }

    filteredMembers.forEach(function(member, index) {
      const option = document.createElement("div");
      option.className = "combo-option";
      option.setAttribute("role", "option");
      option.dataset.index = String(index);
      option.textContent = makeLabel(member);

      option.addEventListener("mousedown", function(e) {
        e.preventDefault();
        selectMember(member);
      });

      memberComboMenu.appendChild(option);
    });
  }

  function updateActiveOption() {
    const options = Array.from(memberComboMenu.querySelectorAll(".combo-option"));
    options.forEach(function(option, index) {
      option.classList.toggle("active", index === activeIndex);
    });

    if (activeIndex >= 0 && options[activeIndex]) {
      options[activeIndex].scrollIntoView({ block: "nearest" });
    }
  }

  function selectMember(member) {
    memberSearchInput.value = makeLabel(member);
    memberIdInput.value = String(member.id);
    addrInput.value = member.address || "";
    closeMenu();
  }

  function trySelectExactTypedValue() {
    const value = String(memberSearchInput.value || "").trim().toLowerCase();
    const selected = currentMembers.find(function(member) {
      return makeLabel(member).toLowerCase() === value || member.name.toLowerCase() === value;
    });

    if (selected) {
      selectMember(selected);
      return true;
    }

    clearSelectedMember();
    return false;
  }

  function loadMembersByType(memberType) {
    currentMembers = members.filter(function(member) {
      return member.type === memberType;
    });

    memberSearchInput.value = "";
    clearSelectedMember();
    closeMenu();

    if (!memberType) {
      memberSearchInput.disabled = true;
      memberComboToggle.disabled = true;
      memberSearchInput.placeholder = "Choose member type first";
      memberComboMenu.innerHTML = "";
      return;
    }

    memberSearchInput.disabled = false;
    memberComboToggle.disabled = false;
    memberSearchInput.placeholder = currentMembers.length
      ? "Type or choose a member name"
      : "No members found for this type";

    renderMenu();
  }

  memberTypeSelect.addEventListener("change", function(){
    loadMembersByType(this.value);
  });

  memberComboToggle.addEventListener("click", function() {
    if (memberComboMenu.classList.contains("show")) {
      closeMenu();
    } else {
      memberSearchInput.focus();
      openMenu();
    }
  });

  memberSearchInput.addEventListener("focus", openMenu);

  memberSearchInput.addEventListener("input", function(){
    clearSelectedMember();
    renderMenu(this.value);
    memberComboMenu.classList.add("show");
  });

  memberSearchInput.addEventListener("change", trySelectExactTypedValue);

  memberSearchInput.addEventListener("keydown", function(e) {
    if (!memberComboMenu.classList.contains("show") && ["ArrowDown", "ArrowUp"].includes(e.key)) {
      openMenu();
    }

    if (e.key === "ArrowDown") {
      e.preventDefault();
      activeIndex = Math.min(activeIndex + 1, filteredMembers.length - 1);
      updateActiveOption();
    }

    if (e.key === "ArrowUp") {
      e.preventDefault();
      activeIndex = Math.max(activeIndex - 1, 0);
      updateActiveOption();
    }

    if (e.key === "Enter" && activeIndex >= 0 && filteredMembers[activeIndex]) {
      e.preventDefault();
      selectMember(filteredMembers[activeIndex]);
    }

    if (e.key === "Escape") {
      closeMenu();
    }
  });

  document.addEventListener("click", function(e) {
    if (!memberSearchInput.closest(".combo-box")?.contains(e.target)) {
      closeMenu();
    }
  });

  const donationForm = memberSearchInput.closest("form");
  if (donationForm) {
    donationForm.addEventListener("submit", function(e) {
      if (!memberIdInput.value) {
        trySelectExactTypedValue();
      }

      if (!memberIdInput.value) {
        e.preventDefault();
        memberSearchInput.focus();
        memberSearchInput.setCustomValidity("Please choose a valid member from the dropdown list.");
        memberSearchInput.reportValidity();
        setTimeout(function(){ memberSearchInput.setCustomValidity(""); }, 1500);
      }
    });
  }

  loadMembersByType(memberTypeSelect.value);
})();

(function(){
  const donationOptions = <?= json_encode(array_values($DONATION_PARTICULARS), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?>;
  const paymentOptions = <?= json_encode(array_values($PAYMENT_RECEIVED_PARTICULARS), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?>;

  const typeSelect = document.getElementById("transaction_type");
  const particularsSelect = document.getElementById("particulars_select");
  const donationHidden = document.getElementById("donation_particulars");
  const paymentHidden = document.getElementById("payment_received_particulars");

  if (!typeSelect || !particularsSelect || !donationHidden || !paymentHidden) return;

  function resetHiddenFields() {
    donationHidden.value = "";
    paymentHidden.value = "";
  }

  function loadParticulars(typeValue) {
    particularsSelect.innerHTML = "";
    particularsSelect.value = "";
    resetHiddenFields();

    let options = [];

    if (typeValue === "Donation") {
      options = donationOptions;
    } else if (typeValue === "Payment") {
      options = paymentOptions;
    }

    if (!options.length) {
      particularsSelect.disabled = true;
      particularsSelect.innerHTML = '<option value="">Select Type First</option>';
      return;
    }

    particularsSelect.disabled = false;

    const first = document.createElement("option");
    first.value = "";
    first.textContent = "Select Particular";
    particularsSelect.appendChild(first);

    options.forEach(function(item) {
      const opt = document.createElement("option");
      opt.value = item;
      opt.textContent = item;
      particularsSelect.appendChild(opt);
    });
  }

  function applyParticularValue() {
    resetHiddenFields();

    if (typeSelect.value === "Donation") {
      donationHidden.value = particularsSelect.value;
    } else if (typeSelect.value === "Payment") {
      paymentHidden.value = particularsSelect.value;
    }
  }

  typeSelect.addEventListener("change", function() {
    loadParticulars(this.value);
  });

  particularsSelect.addEventListener("change", applyParticularValue);

  const form = typeSelect.closest("form");
  if (form) {
    form.addEventListener("submit", applyParticularValue);
  }
})();

</script>

<?php include __DIR__ . '/../includes/footer.php'; ?>