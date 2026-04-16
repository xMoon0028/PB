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

/**
 * Latest donation per member
 * Total donation per member
 */
$sql = "
    SELECT
        m.id AS member_id,
        CONCAT_WS(' ', m.first_name, m.middle_name, m.last_name) AS fullname,
        m.email,
        m.phone,
        m.member_type,
        m.status,
        CONCAT_WS(', ', m.barangay, m.city, m.province) AS address,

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
";

$where = "";
$params = [];
$types  = "";

if ($search !== "") {
    $where = "
        WHERE
            CAST(m.id AS CHAR) LIKE ?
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
    ";

    $types  = str_repeat("s", 11);
    $params = array_fill(0, 11, $searchLike);
}

$sql .= $where . " ORDER BY fullname ASC";

$stmt = $conn->prepare($sql);
if (!$stmt) die("Prepare failed: " . $conn->error);

if ($search !== "") $stmt->bind_param($types, ...$params);

$stmt->execute();
$result = $stmt->get_result();

function h($value): string {
    return htmlspecialchars((string)($value ?? ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function money_fmt($amount): string {
    if ($amount === null || $amount === '') return '-';
    return '₱ ' . number_format((float)$amount, 2);
}

function formatDateTimeNice($value): string {
    $value = trim((string)($value ?? ''));
    if ($value === '' || $value === '0000-00-00' || $value === '0000-00-00 00:00:00') return '-';
    $ts = strtotime($value);
    if ($ts === false) return h($value);
    return date('M d, Y • h:i A', $ts);
}

$totalRows = $result ? (int)$result->num_rows : 0;
$searchLabel = $search !== "" ? $search : 'None';
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Donor Report</title>

<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
<link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css" rel="stylesheet">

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

    --white:#ffffff;
    --bg:#f3f4f6;
    --border:#d1d5db;
    --border-soft:#e5e7eb;

    --shadow-sm:0 6px 18px rgba(0,0,0,.05);
    --shadow-md:0 14px 30px rgba(0,0,0,.08);
    --radius:16px;
  }

  html, body{
    margin:0;
    padding:0;
    background:
      radial-gradient(circle at top left, rgba(22,163,74,.06), transparent 24%),
      linear-gradient(180deg, #f8fafc 0%, var(--bg) 100%);
    color:var(--text);
    font-family: Inter, system-ui, -apple-system, BlinkMacSystemFont, "Segoe UI", sans-serif;
  }

  .page-wrap{
    width:100%;
    max-width:100%;
    margin:0;
    padding:18px;
  }

  .page-header{
    background: linear-gradient(135deg, rgba(255,255,255,.98), rgba(240,253,244,.96));
    border: 1px solid rgba(22,163,74,.14);
    border-left: 6px solid var(--green-500);
    border-radius: 18px;
    box-shadow: var(--shadow-md);
    padding: 18px;
    position: relative;
    overflow: hidden;
  }

  .page-header::after{
    content:"";
    position:absolute;
    inset:auto -70px -70px auto;
    width:180px;
    height:180px;
    background: radial-gradient(circle, rgba(22,163,74,.12), transparent 70%);
    pointer-events:none;
  }

  .title-row{
    display:flex;
    align-items:flex-start;
    justify-content:space-between;
    gap:12px;
    flex-wrap:wrap;
  }

  .title{
    margin:0;
    font-weight:900;
    color:var(--green-900);
    letter-spacing:-.02em;
    display:flex;
    align-items:center;
    gap:10px;
    font-size:1.45rem;
  }

  .subtitle{
    margin:6px 0 0;
    color:var(--muted);
    font-size:.95rem;
  }

  .chip{
    display:inline-flex;
    align-items:center;
    gap:8px;
    border-radius:999px;
    padding:8px 12px;
    border:1px solid var(--border-soft);
    background:#fff;
    font-size:.9rem;
    color:var(--muted);
    box-shadow: var(--shadow-sm);
  }

  .controls{
    display:flex;
    gap:10px;
    flex-wrap:wrap;
    margin-top:16px;
    align-items:center;
    justify-content:space-between;
  }

  .searchbar{
    flex:1 1 780px;
    min-width:280px;
  }

  .btn-pill{
    border-radius:999px;
    padding:.60rem 1rem;
    white-space:nowrap;
    font-weight:700;
  }

  .btn-primary{
    background:linear-gradient(135deg, var(--green-600), var(--green-500));
    border:none;
  }

  .btn-primary:hover{
    background:linear-gradient(135deg, var(--green-700), var(--green-600));
  }

  .btn-success{
    background:linear-gradient(135deg, var(--green-600), var(--green-500));
    border:none;
  }

  .btn-success:hover{
    background:linear-gradient(135deg, var(--green-700), var(--green-600));
  }

  .btn-dark{
    background:#111827;
    border-color:#111827;
  }

  .btn-dark:hover{
    background:#000;
    border-color:#000;
  }

  .btn-ghost{
    background:#fff;
    border:1px solid var(--border-soft);
    color:var(--text);
  }

  .btn-ghost:hover{
    background:#111827;
    border-color:#111827;
    color:#fff;
  }

  .input-group-text{
    border-radius:12px 0 0 12px !important;
    border-color:var(--border);
  }

  .form-control{
    border-radius:0 12px 12px 0 !important;
    border-color:var(--border);
    min-height:46px;
    box-shadow:none !important;
  }

  .form-control:focus{
    border-color: rgba(22,163,74,.45);
    box-shadow: 0 0 0 .2rem rgba(22,163,74,.14) !important;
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
  }

  .sum-k{
    font-size:.78rem;
    color:var(--muted);
    text-transform:uppercase;
    letter-spacing:.06em;
    font-weight:800;
  }

  .sum-v{
    margin-top:6px;
    font-size:1.1rem;
    font-weight:900;
    color:var(--green-800);
    letter-spacing:-.02em;
  }

  .table-card{
    margin-top:16px;
    background:rgba(255,255,255,.96);
    border:1px solid var(--border-soft);
    border-radius:18px;
    box-shadow:var(--shadow-md);
    overflow:hidden;
  }

  .table-toolbar{
    padding:14px 16px;
    border-bottom:1px solid rgba(15,23,42,.06);
    display:flex;
    align-items:center;
    justify-content:space-between;
    gap:10px;
    flex-wrap:wrap;
  }

  .table-wrap{
    overflow:hidden;
  }

  .table-fit{
    width:100%;
    table-layout:fixed;
    font-size:.88rem;
    margin:0;
  }

  .table-fit thead th{
    background:linear-gradient(135deg, var(--green-900), var(--green-700)) !important;
    color:#fff !important;
    font-weight:800;
    font-size:.78rem;
    text-transform:uppercase;
    letter-spacing:.08em;
    border-color:rgba(255,255,255,.10) !important;
    padding:.8rem .65rem;
  }

  .table-fit tbody td{
    padding:.8rem .65rem;
    vertical-align:middle;
    white-space:normal;
    word-break:break-word;
    overflow-wrap:anywhere;
    border-color:rgba(15,23,42,.06);
  }

  tbody tr:hover{
    background:var(--green-50);
  }

  .th-id{ width:82px; }
  .th-name{ width:170px; }
  .th-email{ width:180px; }
  .th-phone{ width:120px; }
  .th-type{ width:120px; }
  .th-status{ width:110px; }
  .th-addr{ width:200px; }
  .th-date{ width:180px; }
  .th-total{ width:140px; }

  .badge-soft{
    display:inline-block;
    border-radius:999px;
    padding:.38rem .68rem;
    font-weight:800;
    border:1px solid rgba(15,23,42,.10);
    background:rgba(15,23,42,.04);
    color:rgba(15,23,42,.8);
    text-transform:capitalize;
    font-size:.76rem;
  }

  .badge-soft.active{
    border-color: rgba(22,163,74,.22);
    background: rgba(22,163,74,.10);
    color: #166534;
  }

  .badge-soft.inactive{
    border-color: rgba(220,53,69,.22);
    background: rgba(220,53,69,.10);
    color: #b02a37;
  }

  .mono{
    font-family: ui-monospace, SFMono-Regular, Menlo, Monaco, Consolas, "Liberation Mono", "Courier New", monospace;
    font-size:.84rem;
  }

  .muted{
    color:var(--muted);
  }

  .empty{
    padding:32px 16px;
    text-align:center;
    color:var(--muted);
  }

  @media (max-width: 992px){
    .summary{ grid-template-columns:1fr 1fr; }
    .table-fit{ table-layout:auto; }
  }

  @media (max-width: 576px){
    .summary{ grid-template-columns:1fr; }
    .page-wrap{ padding:14px 12px 28px; }
    .title{ font-size:1.25rem; }
  }
</style>
</head>

<body>

<?php include __DIR__ . '/../includes/navbar.php'; ?>

<main class="app-content">
  <div class="page-wrap">

    <div class="page-header">
      <div class="title-row">
        <div>
          <h1 class="title">
            <i class="fa-solid fa-file-lines"></i>
            Donor Report
          </h1>
          <p class="subtitle">View members and their latest donation details. Use search to filter results.</p>
        </div>

        <div class="d-flex gap-2 align-items-center flex-wrap">
          <span class="chip">
            <i class="fa-solid fa-magnifying-glass"></i>
            <span class="muted">Filter:</span>
            <strong><?= h($searchLabel) ?></strong>
          </span>
          <span class="chip">
            <i class="fa-solid fa-list"></i>
            <span class="muted">Rows:</span>
            <strong><?= $totalRows ?></strong>
          </span>
        </div>
      </div>

      <div class="controls">
        <form method="GET" class="searchbar d-flex gap-2 flex-wrap">
          <div class="input-group">
            <span class="input-group-text bg-white"><i class="fa-solid fa-magnifying-glass"></i></span>
            <input
              type="text"
              name="search"
              value="<?= h($search) ?>"
              placeholder="Search by ID, name, email, phone, member type, status, address…"
              class="form-control"
            >
          </div>

          <button type="submit" class="btn btn-primary btn-pill">
            <i class="fa-solid fa-filter me-1"></i> Search
          </button>

          <?php if ($search !== ""): ?>
            <a href="donor_report.php" class="btn btn-ghost btn-pill">
              <i class="fa-solid fa-rotate-left me-1"></i> Clear
            </a>
          <?php endif; ?>
        </form>

        <div class="d-flex gap-2 flex-wrap">
          <a class="btn btn-success btn-pill" href="export_excel_donor.php?search=<?= urlencode($search) ?>">
            <i class="fa-solid fa-file-excel me-1"></i> Export Excel
          </a>
          <a class="btn btn-dark btn-pill" href="print_donor.php?search=<?= urlencode($search) ?>" target="_blank">
            <i class="fa-solid fa-print me-1"></i> Print / PDF
          </a>
        </div>
      </div>

      <div class="summary">
        <div class="sum-card">
          <div class="sum-k">Total Results</div>
          <div class="sum-v"><?= $totalRows ?></div>
        </div>
        <div class="sum-card">
          <div class="sum-k">Search Filter</div>
          <div class="sum-v"><?= h($searchLabel) ?></div>
        </div>
        <div class="sum-card">
          <div class="sum-k">Export Ready</div>
          <div class="sum-v"><?= $totalRows > 0 ? 'Yes' : 'No' ?></div>
        </div>
        <div class="sum-card">
          <div class="sum-k">Report Type</div>
          <div class="sum-v">Donors</div>
        </div>
      </div>
    </div>

    <div class="table-card">
      <div class="table-toolbar">
        <div class="d-flex align-items-center gap-2">
          <i class="fa-solid fa-table"></i>
          <strong>Results</strong>
        </div>
      </div>

      <div class="table-wrap">
        <table class="table table-hover mb-0 table-fit">
          <thead>
            <tr>
              <th class="th-id">Member ID</th>
              <th class="th-name">Full Name</th>
              <th class="th-email">Email</th>
              <th class="th-phone">Phone</th>
              <th class="th-type">Member Type</th>
              <th class="th-status">Status</th>
              <th class="th-addr">Address</th>
              <th class="th-date">Latest Donation Date</th>
              <th class="th-total">Total Donation</th>
            </tr>
          </thead>
          <tbody>
          <?php if ($result && $result->num_rows > 0): ?>
            <?php while ($row = $result->fetch_assoc()): ?>
              <?php
                $status = strtolower((string)($row['status'] ?? ''));
                $statusClass = $status === 'active' ? 'active' : ($status === 'inactive' ? 'inactive' : '');
              ?>
              <tr>
                <td class="mono"><?= h((string)$row['member_id']) ?></td>
                <td><?= h((string)$row['fullname']) ?></td>
                <td><?= h((string)($row['email'] ?? '-')) ?></td>
                <td class="mono"><?= h((string)($row['phone'] ?? '-')) ?></td>
                <td><?= h((string)($row['member_type'] ?? '-')) ?></td>
                <td>
                  <span class="badge-soft <?= h($statusClass) ?>">
                    <?= h((string)($row['status'] ?? '-')) ?>
                  </span>
                </td>
                <td><?= h((string)($row['address'] ?? '-')) ?></td>
                <td class="mono"><?= h(formatDateTimeNice($row['latest_donation_date'] ?? '-')) ?></td>
                <td class="mono"><?= h($row['total_donation_amount'] !== null ? money_fmt($row['total_donation_amount']) : '-') ?></td>
              </tr>
            <?php endwhile; ?>
          <?php else: ?>
            <tr>
              <td colspan="9" class="empty">
                <div class="mb-2"><i class="fa-regular fa-folder-open fa-2x"></i></div>
                <div><strong>No members found.</strong></div>
                <div class="small muted">Try changing your search keywords.</div>
              </td>
            </tr>
          <?php endif; ?>
          </tbody>
        </table>
      </div>
    </div>

  </div>
</main>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
<?php $stmt->close(); ?>