<?php
session_start();
require_once("../config.php");
checkLogin();

if (!isset($_SESSION['role'])) {
    header("Location: ../auth/login.php");
    exit();
}

$search = trim($_GET['search'] ?? '');
$searchLike = "%{$search}%";

$sql = "
    SELECT
        m.id AS member_id,

        NULLIF(TRIM(CONCAT_WS(' ', m.first_name, m.middle_name, m.last_name)), '') AS fullname,

        m.institution_name,
        m.first_name,
        m.middle_name,
        m.last_name,
        m.email,
        m.phone,
        m.member_type,
        m.status,
        CONCAT_WS(', ', NULLIF(m.barangay, ''), NULLIF(m.city, ''), NULLIF(m.province, '')) AS address,

        d.created_at AS latest_donation_date,
        td.total_donation_amount AS total_donation_amount,
        d.mode_of_payment AS latest_mode_of_payment,
        d.transaction_no AS latest_transaction_no
    FROM members m

    LEFT JOIN (
        SELECT member_id, MAX(id) AS latest_donation_id
        FROM donations
        GROUP BY member_id
    ) ld ON ld.member_id = m.id

    LEFT JOIN donations d ON d.id = ld.latest_donation_id

    LEFT JOIN (
        SELECT member_id, SUM(amount) AS total_donation_amount
        FROM donations
        GROUP BY member_id
    ) td ON td.member_id = m.id

    WHERE m.member_type = 'Individual'
";

$where = "";
$params = [];
$types  = "";

if ($search !== "") {
    $where = "
        AND (
            CAST(m.id AS CHAR) LIKE ?
            OR m.institution_name LIKE ?
            OR m.first_name LIKE ?
            OR m.middle_name LIKE ?
            OR m.last_name LIKE ?
            OR m.email LIKE ?
            OR m.phone LIKE ?
            OR m.member_type LIKE ?
            OR m.status LIKE ?
            OR m.province LIKE ?
            OR m.city LIKE ?
            OR m.barangay LIKE ?
        )
    ";

    $types  = str_repeat("s", 12);
    $params = array_fill(0, 12, $searchLike);
}

$sql .= $where . " ORDER BY fullname ASC, m.id DESC";

$stmt = $conn->prepare($sql);
if (!$stmt) die("Prepare failed: " . $conn->error);

if ($search !== "") $stmt->bind_param($types, ...$params);

$stmt->execute();
$result = $stmt->get_result();

function h($value): string {
    return htmlspecialchars((string)($value ?? ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function money_fmt($amount): string {
    if ($amount === null || $amount === '') return '—';
    return '₱ ' . number_format((float)$amount, 2);
}

function formatDateTimeNice($value): string {
    $value = trim((string)($value ?? ''));

    if ($value === '' || $value === '0000-00-00' || $value === '0000-00-00 00:00:00') return '—';

    $ts = strtotime($value);

    if ($ts === false) return h($value);

    return date('M d, Y • h:i A', $ts);
}

$totalRows = $result ? (int)$result->num_rows : 0;
$searchLabel = $search !== "" ? $search : 'None';
$exportReady = $totalRows > 0 ? 'Yes' : 'No';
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

    --radius-xl: 24px;
    --radius-lg: 18px;

    --shadow-sm: 0 8px 20px rgba(15, 23, 42, .06);
    --shadow-md: 0 18px 40px rgba(15, 23, 42, .09);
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

  .btn-dark {
    background: var(--ink);
    border-color: var(--ink);
    color: #fff;
  }

  .btn-dark:hover {
    background: #000;
    border-color: #000;
    color: #fff;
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
    font-size: 1.35rem;
    line-height: 1.15;
    font-weight: 950;
    letter-spacing: -.03em;
    word-break: break-word;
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

  .filter-row {
    display: grid;
    grid-template-columns: minmax(280px, 1fr) auto;
    gap: 12px;
    align-items: end;
  }

  .field {
    min-width: 0;
  }

  .field label {
    color: #334155;
    font-size: .78rem;
    font-weight: 850;
    margin-bottom: 7px;
  }

  .search-wrap {
    position: relative;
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

  .form-control {
    height: 45px;
    border-radius: 14px;
    border: 1px solid var(--line-dark);
    background-color: #fff;
    color: var(--ink);
    box-shadow: none !important;
  }

  .form-control:focus {
    border-color: rgba(34, 197, 94, .58);
    box-shadow: 0 0 0 .22rem rgba(34, 197, 94, .14) !important;
  }

  .filter-actions {
    display: flex;
    gap: 10px;
    align-items: center;
    flex-wrap: wrap;
  }

  .small-note {
    color: var(--soft);
    font-size: .84rem;
    font-weight: 700;
  }

  .table-card {
    margin-top: 16px;
    overflow: hidden;
    border-radius: 24px;
    border: 1px solid rgba(226, 232, 240, .95);
    background: rgba(255, 255, 255, .96);
    box-shadow: var(--shadow-md);
  }

  .table-card-header {
    padding: 16px 18px;
    border-bottom: 1px solid var(--line);
    background:
      radial-gradient(circle at right top, rgba(34, 197, 94, .10), transparent 28%),
      linear-gradient(180deg, #ffffff, #f8fafc);
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 12px;
    flex-wrap: wrap;
  }

  .table-card-title {
    margin: 0;
    color: var(--brand-950);
    font-size: 1rem;
    font-weight: 950;
    letter-spacing: -.02em;
    display: flex;
    align-items: center;
    gap: 9px;
  }

  .table-card-subtitle {
    margin-top: 4px;
    color: var(--soft);
    font-size: .84rem;
    font-weight: 650;
  }

  .table-count-pill {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    min-height: 34px;
    padding: 7px 12px;
    border-radius: 999px;
    color: var(--brand-900);
    background: rgba(34, 197, 94, .12);
    border: 1px solid rgba(34, 197, 94, .20);
    font-size: .80rem;
    font-weight: 900;
  }

  .table-responsive {
    width: 100%;
    max-height: none !important;
    overflow-x: auto !important;
    overflow-y: visible !important;
    -webkit-overflow-scrolling: touch;
  }

  .donor-table {
    width: 100%;
    min-width: 1160px;
    margin: 0;
    table-layout: fixed;
    border-collapse: separate;
    border-spacing: 0;
  }

  .donor-table thead th {
    position: sticky;
    top: 0;
    z-index: 3;
    padding: 14px 16px;
    color: #334155 !important;
    background: #f8fafc !important;
    border-bottom: 1px solid #e2e8f0 !important;
    font-size: .70rem;
    font-weight: 950;
    letter-spacing: .085em;
    text-transform: uppercase;
    white-space: normal;
    overflow-wrap: anywhere;
  }

  .donor-table tbody td {
    padding: 15px 16px;
    border-bottom: 1px solid rgba(226, 232, 240, .86);
    vertical-align: middle;
    font-size: .91rem;
    white-space: normal;
    overflow-wrap: anywhere;
    word-break: break-word;
    background: transparent;
  }

  .donor-table th:nth-child(1),
  .donor-table td:nth-child(1) { width: 260px; }

  .donor-table th:nth-child(2),
  .donor-table td:nth-child(2) { width: 245px; }

  .donor-table th:nth-child(3),
  .donor-table td:nth-child(3) { width: 130px; }

  .donor-table th:nth-child(4),
  .donor-table td:nth-child(4) { width: 130px; }

  .donor-table th:nth-child(5),
  .donor-table td:nth-child(5) { width: 250px; }

  .donor-table th:nth-child(6),
  .donor-table td:nth-child(6) { width: 180px; }

  .donor-table th:nth-child(7),
  .donor-table td:nth-child(7) { width: 165px; }

  .donor-table tbody tr {
    transition: background .14s ease, transform .14s ease;
  }

  .donor-table tbody tr:nth-child(even) {
    background: #fbfdff;
  }

  .donor-table tbody tr:hover {
    background: var(--brand-50);
  }

  .member-cell {
    display: flex;
    align-items: center;
    gap: 12px;
    min-width: 0;
  }

  .avatar-badge {
    flex: 0 0 auto;
    width: 42px;
    height: 42px;
    border-radius: 15px;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    color: var(--brand-900);
    background:
      radial-gradient(circle at 30% 20%, rgba(34, 197, 94, .24), transparent 35%),
      #ecfdf5;
    border: 1px solid rgba(34, 197, 94, .22);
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
    font-weight: 950;
    line-height: 1.25;
    white-space: normal;
    overflow-wrap: anywhere;
    word-break: break-word;
  }

  .stack .sub {
    color: var(--soft);
    font-size: .80rem;
    font-weight: 700;
    line-height: 1.35;
    white-space: normal;
    overflow-wrap: anywhere;
    word-break: break-word;
  }

  .muted-line {
    color: var(--soft);
    font-size: .80rem;
    font-weight: 700;
  }

  .chip {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: 6px;
    min-height: 30px;
    max-width: 100%;
    padding: .36rem .72rem;
    border-radius: 999px;
    font-size: .74rem;
    font-weight: 950;
    border: 1px solid transparent;
    white-space: normal;
    text-align: center;
    line-height: 1.15;
  }

  .chip-green {
    color: #166534;
    background: rgba(34, 197, 94, .13);
    border-color: rgba(34, 197, 94, .22);
  }

  .chip-gray {
    color: #475569;
    background: #f1f5f9;
    border-color: #e2e8f0;
  }

  .chip-blue {
    color: #1d4ed8;
    background: #eff6ff;
    border-color: #bfdbfe;
  }

  .chip-purple {
    color: #6d28d9;
    background: #f5f3ff;
    border-color: #ddd6fe;
  }

  .amount-text {
    color: var(--brand-900);
    font-weight: 950;
    white-space: nowrap;
    font-variant-numeric: tabular-nums;
  }

  .date-text {
    color: var(--ink);
    font-weight: 850;
    line-height: 1.3;
  }

  .mono {
    font-family: ui-monospace, SFMono-Regular, Menlo, Monaco, Consolas, "Liberation Mono", "Courier New", monospace;
  }

  .empty-state {
    padding: 48px 20px;
    text-align: center;
    color: var(--soft);
    background: #fff;
  }

  .empty-state i {
    width: 58px;
    height: 58px;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    border-radius: 20px;
    color: var(--brand-800);
    background: var(--brand-50);
    margin-bottom: 12px;
    font-size: 1.3rem;
  }

  @media (max-width: 1200px) {
    .filter-row {
      grid-template-columns: 1fr;
    }

    .filter-actions .btn {
      flex: 1;
      justify-content: center;
    }
  }

  @media (max-width: 992px) {
    .metrics-grid {
      grid-template-columns: repeat(2, minmax(0, 1fr));
    }
  }

  @media (max-width: 768px) {
    .page-shell {
      padding: 14px 12px 30px;
    }

    .hero-inner,
    .panel-body {
      padding: 16px;
    }

    .hero-actions,
    .hero-actions .btn,
    .filter-actions,
    .filter-actions .btn {
      width: 100%;
    }

    .hero-actions .btn,
    .filter-actions .btn {
      justify-content: center;
    }

    .table-responsive {
      overflow-x: visible !important;
      max-height: unset !important;
    }

    .table-card-header {
      align-items: flex-start;
    }

    .donor-table,
    .donor-table thead,
    .donor-table tbody,
    .donor-table th,
    .donor-table td,
    .donor-table tr {
      display: block;
      width: 100%;
      min-width: 0 !important;
    }

    .donor-table {
      border: 0;
    }

    .donor-table thead {
      display: none;
    }

    .donor-table tbody {
      display: flex;
      flex-direction: column;
      gap: 14px;
      padding: 14px;
      background: #f8fafc;
    }

    .donor-table tbody tr {
      border: 1px solid var(--line);
      border-radius: 20px;
      background: #fff !important;
      padding: 14px;
      box-shadow: var(--shadow-sm);
    }

    .donor-table tbody td {
      display: grid;
      grid-template-columns: 122px minmax(0, 1fr);
      gap: 10px;
      align-items: start;
      text-align: left !important;
      border: 0 !important;
      padding: 9px 0;
      font-size: .90rem;
    }

    .donor-table tbody td::before {
      content: attr(data-label);
      font-size: .71rem;
      font-weight: 950;
      text-transform: uppercase;
      letter-spacing: .06em;
      color: var(--soft);
    }

    .donor-table tbody td:first-child {
      padding-top: 0;
    }

    .donor-table tbody td:last-child {
      padding-bottom: 0;
    }

    .donor-table .chip {
      justify-self: start;
    }

    .donor-table .amount-text {
      text-align: left !important;
      white-space: normal;
    }

    .member-cell {
      align-items: flex-start;
    }

    .avatar-badge {
      width: 38px;
      height: 38px;
      border-radius: 14px;
    }
  }

  @media (max-width: 576px) {
    .metrics-grid {
      grid-template-columns: 1fr;
    }
  }

  @media (max-width: 480px) {
    .donor-table tbody td {
      grid-template-columns: 1fr;
      gap: 4px;
    }

    .donor-table tbody tr {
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
                <i class="fa-solid fa-file-lines"></i>
                Individual Report
              </div>

              <h2 class="page-title">Donor Report</h2>

              <div class="page-subtitle">
                View members and their latest donation details • Rows:
                <strong><?= (int)$totalRows ?></strong>
              </div>
            </div>

            <div class="hero-actions">
              <a class="btn btn-success btn-sm" href="export_excel_individual.php?search=<?= urlencode($search) ?>">
                <i class="fa-solid fa-file-excel"></i> Export Excel
              </a>

              <a class="btn btn-dark btn-sm" href="print_donor.php?search=<?= urlencode($search) ?>" target="_blank">
                <i class="fa-solid fa-print"></i> Print / PDF
              </a>
            </div>
          </div>

          <div class="metrics-grid">
            <div class="metric-card">
              <div class="metric-label">Total Results</div>
              <div class="metric-value"><?= number_format((int)$totalRows) ?></div>
              <div class="metric-note">Rows matching current view</div>
            </div>

            <div class="metric-card">
              <div class="metric-label">Search Filter</div>
              <div class="metric-value"><?= h($searchLabel) ?></div>
              <div class="metric-note">Current keyword</div>
            </div>

            <div class="metric-card">
              <div class="metric-label">Export Ready</div>
              <div class="metric-value"><?= h($exportReady) ?></div>
              <div class="metric-note">Available for Excel or print</div>
            </div>

            <div class="metric-card">
              <div class="metric-label">Report Type</div>
              <div class="metric-value">Donors</div>
              <div class="metric-note">Donation summary report</div>
            </div>
          </div>
        </div>
      </section>

      <section class="panel">
        <div class="panel-top">
          <div>
            <h5 class="panel-title">
              <i class="fa fa-sliders"></i>
              Filters
            </h5>
            <div class="panel-help">Search by ID, institution name, member name, email, phone, member type, status, or address.</div>
          </div>

          <div class="small-note">Search filters the full donor report.</div>
        </div>

        <div class="panel-body">
          <form method="GET" class="filter-row">
            <div class="field">
              <label>Search</label>
              <div class="search-wrap">
                <i class="fa-solid fa-magnifying-glass"></i>
                <input
                  type="text"
                  name="search"
                  value="<?= h($search) ?>"
                  placeholder="Search by ID, institution name, member name, email, phone, member type, status, address..."
                  class="form-control"
                  autocomplete="off"
                >
              </div>
            </div>

            <div class="filter-actions">
              <button type="submit" class="btn btn-success">
                <i class="fa-solid fa-filter"></i> Search
              </button>

              <?php if ($search !== ""): ?>
                <a href="donor_report.php" class="btn btn-outline-secondary">
                  <i class="fa-solid fa-rotate-left"></i> Clear
                </a>
              <?php endif; ?>
            </div>
          </form>
        </div>
      </section>

      <section class="table-card">
        <div class="table-card-header">
          <div>
            <h5 class="table-card-title">
              <i class="fa-solid fa-hand-holding-heart"></i>
              Donor Records
            </h5>
            <div class="table-card-subtitle">Clean view of members, contacts, status, address, and donation totals.</div>
          </div>

          <div class="table-count-pill">
            <?= number_format((int)$totalRows) ?> record<?= $totalRows === 1 ? '' : 's' ?>
          </div>
        </div>

        <div class="table-responsive">
          <table class="table table-hover align-middle donor-table">
            <thead>
              <tr>
                <th class="text-start">Member</th>
                <th class="text-start">Contact</th>
                <th class="text-center">Type</th>
                <th class="text-center">Status</th>
                <th class="text-start">Address</th>
                <th class="text-center">Latest Donation</th>
                <th class="text-end">Total Donation</th>
              </tr>
            </thead>

            <tbody>
              <?php if ($result && $result->num_rows > 0): ?>
                <?php while ($row = $result->fetch_assoc()): ?>
                  <?php
                    $status = strtolower((string)($row['status'] ?? ''));
                    $isActive = $status === 'active';

                    $memberType = trim((string)($row['member_type'] ?? ''));
                    $fullname = trim((string)($row['fullname'] ?? ''));
                    $institutionName = trim((string)($row['institution_name'] ?? ''));

                    if ($fullname === '' && $memberType === 'Institution') {
                        $fullname = $institutionName;
                    }

                    $email = trim((string)($row['email'] ?? ''));
                    $phone = trim((string)($row['phone'] ?? ''));
                    $address = trim((string)($row['address'] ?? ''));

                    $latestDonation = $row['latest_donation_date'] ?? '';
                    $totalDonation = $row['total_donation_amount'] ?? null;

                    $initial = strtoupper(substr($fullname !== '' ? $fullname : 'M', 0, 1));
                    $typeChipClass = ($memberType === 'Institution') ? 'chip-purple' : 'chip-blue';
                  ?>

                  <tr>

                    <td class="text-start" data-label="Member">
                      <div class="member-cell">
                        <div class="stack">
                          <div class="top"><?= h($fullname !== '' ? $fullname : '—') ?></div>
                        </div>
                      </div>
                    </td>

                    <td class="text-start" data-label="Contact">
                      <div class="stack">
                        <div class="top"><?= h($email !== '' ? $email : '—') ?></div>
                        <div class="sub mono"><?= h($phone !== '' ? $phone : '—') ?></div>
                      </div>
                    </td>

                    <td class="text-center" data-label="Type">
                      <span class="chip <?= h($typeChipClass) ?>"><?= h($memberType !== '' ? $memberType : '—') ?></span>
                    </td>

                    <td class="text-center" data-label="Status">
                      <?= $isActive
                        ? '<span class="chip chip-green"><i class="fa fa-circle-check"></i> Active</span>'
                        : '<span class="chip chip-gray"><i class="fa fa-circle-minus"></i> ' . h($row['status'] ?? '—') . '</span>'
                      ?>
                    </td>

                    <td class="text-start" data-label="Address">
                      <?= h($address !== '' ? $address : '—') ?>
                    </td>

                    <td class="text-center" data-label="Latest Donation">
                      <span class="date-text"><?= h(formatDateTimeNice($latestDonation)) ?></span>
                    </td>

                    <td class="text-end" data-label="Total Donation">
                      <span class="amount-text"><?= h($totalDonation !== null ? money_fmt($totalDonation) : '—') ?></span>
                    </td>
                  </tr>
                <?php endwhile; ?>
              <?php else: ?>
                <tr>
                  <td colspan="8">
                    <div class="empty-state">
                      <i class="fa-regular fa-folder-open"></i>
                      <div class="fw-bold">No members found</div>
                      <div class="small">Try changing your search keywords.</div>
                    </div>
                  </td>
                </tr>
              <?php endif; ?>
            </tbody>
          </table>
        </div>
      </section>

    </div>
  </div>
</main>

<?php include __DIR__ . '/../includes/footer.php'; ?>

<?php $stmt->close(); ?>
