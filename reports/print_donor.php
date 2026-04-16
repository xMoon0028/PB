<?php
// FILE: /reports/print_donor.php
session_start();
require_once("../config.php");
checkLogin();

if (!isset($_SESSION['role'])) {
    header("Location: ../auth/login.php");
    exit();
}

$search = trim($_GET['search'] ?? '');
$searchLike = "%{$search}%";

// Safe escape helper (avoid redeclare)
if (!function_exists('e')) {
    function e($v): string {
        return htmlspecialchars((string)$v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }
}

function money_fmt($amount): string {
    if ($amount === null || $amount === '') return '-';
    return number_format((float)$amount, 2);
}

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
        td.total_donation_amount AS total_donation_amount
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

$printedAt = date("F d, Y h:i A");
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Member Report (Print)</title>
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">

<style>
  :root{
    --font: 10px;
    --th-font: 10px;
    --pad-y: 3px;
    --pad-x: 4px;
  }

  body{ background:#fff; color:#111; font-size: var(--font); }
  .print-wrap{ padding: 10px; }

  .report-title{
    font-weight: 800;
    margin: 0;
    font-size: 14px;
    letter-spacing: .2px;
  }

  .meta{ color:#555; font-size: 10px; line-height: 1.2; }

  .no-print .btn{ padding: .35rem .6rem; font-size: 12px; }

  table{
    width: 100%;
    border-collapse: collapse;
    table-layout: fixed; /* fit columns */
  }

  thead th{
    background:#111 !important;
    color:#fff !important;
    font-weight: 700;
    font-size: var(--th-font);
    padding: var(--pad-y) var(--pad-x) !important;
    border: 1px solid #222 !important;
  }

  td{
    padding: var(--pad-y) var(--pad-x) !important;
    border: 1px solid #ddd !important;
    font-size: var(--font);
    vertical-align: top;
    line-height: 1.15;
    word-break: break-word;
    overflow-wrap: anywhere;
    white-space: normal;
  }

  /* Column widths */
  .c-id   { width: 6%;  }
  .c-name { width: 14%; }
  .c-em   { width: 14%; }
  .c-ph   { width: 9%;  }
  .c-type { width: 9%;  }
  .c-st   { width: 7%;  }
  .c-ad   { width: 18%; }
  .c-dt   { width: 12%; }
  .c-tot  { width: 11%; text-align:right; }

  .mono{
    font-family: ui-monospace, SFMono-Regular, Menlo, Monaco, Consolas, "Liberation Mono","Courier New", monospace;
  }

  @media print{
    .no-print{ display:none !important; }
    .print-wrap{ padding: 0 !important; }

    @page{
      size: auto;     /* respects portrait/landscape choice */
      margin: 8mm;
    }

    thead{ display: table-header-group; }
    tr{ page-break-inside: avoid; }
  }
</style>
</head>

<body>
<div class="print-wrap">

  <div class="d-flex justify-content-between align-items-start gap-2 mb-2">
    <div>
      <div class="report-title">Member Report</div>
      <div class="meta">Printed: <?= e($printedAt) ?></div>
      <div class="meta">Filter: <?= e($search !== "" ? $search : "None") ?></div>
    </div>

    <div class="no-print d-flex gap-2">
      <button class="btn btn-dark" onclick="window.print()">Print / Save as PDF</button>
      <a class="btn btn-outline-secondary" href="donor_report.php<?= $search !== '' ? '?search=' . urlencode($search) : '' ?>">Back</a>
    </div>
  </div>

  <table class="table table-bordered table-sm align-middle mb-0">
    <thead>
      <tr>
        <th class="c-id">ID</th>
        <th class="c-name">Full Name</th>
        <th class="c-em">Email</th>
        <th class="c-ph">Phone</th>
        <th class="c-type">Type</th>
        <th class="c-st">Status</th>
        <th class="c-ad">Address</th>
        <th class="c-dt">Latest Date</th>
        <th class="c-tot">Total</th>
      </tr>
    </thead>

    <tbody>
    <?php if ($result && $result->num_rows > 0): ?>
      <?php while ($row = $result->fetch_assoc()): ?>
        <tr>
          <td class="c-id mono"><?= e($row['member_id']) ?></td>
          <td class="c-name"><?= e($row['fullname']) ?></td>
          <td class="c-em"><?= e($row['email'] ?? '-') ?></td>
          <td class="c-ph mono"><?= e($row['phone'] ?? '-') ?></td>
          <td class="c-type"><?= e($row['member_type'] ?? '-') ?></td>
          <td class="c-st"><?= e($row['status'] ?? '-') ?></td>
          <td class="c-ad"><?= e($row['address'] ?? '-') ?></td>
          <td class="c-dt mono"><?= e($row['latest_donation_date'] ?? '-') ?></td>
          <td class="c-tot mono"><?= e($row['total_donation_amount'] !== null ? money_fmt($row['total_donation_amount']) : '-') ?></td>
        </tr>
      <?php endwhile; ?>
    <?php else: ?>
      <tr>
        <td colspan="9" class="text-center">No records found.</td>
      </tr>
    <?php endif; ?>
    </tbody>
  </table>

</div>
</body>
</html>
<?php $stmt->close(); ?>
