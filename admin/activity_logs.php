<?php
include("../config.php");
checkLogin();

if (!in_array($_SESSION['role'], ['admin', 'executive_admin'])) {
    header("Location: ../auth/login.php");
    exit();
}

function h($v): string {
    return htmlspecialchars((string)($v ?? ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function formatActionLabel(string $actionRaw): string {
    $actionRaw = strtolower(trim($actionRaw));

    switch ($actionRaw) {
        case 'edit': return 'UPDATE';
        case 'log in':
        case 'login': return 'LOGIN';
        case 'log out':
        case 'logout': return 'LOGOUT';
        case 'delete': return 'DELETE';
        case 'create':
        case 'add': return 'CREATE';
        default: return strtoupper($actionRaw);
    }
}

function formatDateTimeNice(?string $value): string {
    $value = trim((string)($value ?? ''));

    if ($value === '') return '—';

    $ts = strtotime($value);

    if ($ts === false) return h($value);

    return date('M d, Y • h:i A', $ts);
}

$search    = isset($_GET['search']) ? trim($_GET['search']) : '';
$from_date = isset($_GET['from_date']) ? trim($_GET['from_date']) : '';
$to_date   = isset($_GET['to_date']) ? trim($_GET['to_date']) : '';

$where = [];
$params = [];
$types  = "";

if ($search !== '') {
    $where[] = "(u.first_name LIKE ? OR l.action_type LIKE ? OR l.module LIKE ? OR l.description LIKE ? OR u.email LIKE ?)";
    $like = "%{$search}%";
    $params[] = $like;
    $params[] = $like;
    $params[] = $like;
    $params[] = $like;
    $params[] = $like;
    $types .= "sssss";
}

if ($from_date !== '' && $to_date !== '') {
    $where[] = "DATE(l.log_time) BETWEEN ? AND ?";
    $params[] = $from_date;
    $params[] = $to_date;
    $types .= "ss";
} elseif ($from_date !== '') {
    $where[] = "DATE(l.log_time) >= ?";
    $params[] = $from_date;
    $types .= "s";
} elseif ($to_date !== '') {
    $where[] = "DATE(l.log_time) <= ?";
    $params[] = $to_date;
    $types .= "s";
}

$whereSql = $where ? " AND " . implode(" AND ", $where) : "";

$query = "
    SELECT l.*,
           CASE
             WHEN l.action_type IN ('LOGIN','Log in','login','log in') AND u.first_name IS NULL
               THEN 'System / Unknown User'
             ELSE COALESCE(u.first_name, 'Unknown User')
           END AS username,
           u.email
    FROM logs l
    LEFT JOIN users u ON l.user_id = u.id
    WHERE 1=1
    $whereSql
    ORDER BY l.log_time DESC
";

$stmt = $conn->prepare($query);
if (!$stmt) die("Prepare failed: " . $conn->error);

if (!empty($params)) {
    $stmt->bind_param($types, ...$params);
}

$stmt->execute();
$logs_result = $stmt->get_result();

$totalLogs = (int)$logs_result->num_rows;
$activeFilters = ($search !== '' || $from_date !== '' || $to_date !== '') ? 'Yes' : 'No';

$rangeLabel = 'All time';
if ($from_date !== '' && $to_date !== '') {
    $rangeLabel = h($from_date) . " to " . h($to_date);
} elseif ($from_date !== '') {
    $rangeLabel = "From " . h($from_date);
} elseif ($to_date !== '') {
    $rangeLabel = "Up to " . h($to_date);
}
?>

<?php include "../includes/header.php"; ?>
<?php include "../includes/navbar.php"; ?>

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
    font-size: 1.22rem;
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
    grid-template-columns: minmax(280px, 1fr) minmax(150px, 190px) minmax(150px, 190px) auto;
    gap: 12px;
    align-items: end;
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

  .filter-actions {
    display: flex;
    gap: 10px;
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

  .logs-table {
    width: 100%;
    margin: 0;
    table-layout: auto;
  }

  .logs-table thead th {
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

  .logs-table tbody td {
    padding: 13px;
    border-color: rgba(226, 232, 240, .9);
    vertical-align: top;
    font-size: .91rem;
    white-space: normal;
    overflow-wrap: anywhere;
    word-break: break-word;
  }

  .logs-table tbody tr {
    transition: background .14s ease;
  }

  .logs-table tbody tr:nth-child(even) {
    background: #fbfdff;
  }

  .logs-table tbody tr:hover {
    background: var(--brand-50);
  }

  .user-stack {
    display: flex;
    flex-direction: column;
    gap: 4px;
    min-width: 0;
  }

  .user-stack .top {
    color: var(--ink);
    font-weight: 900;
  }

  .user-stack .sub {
    color: var(--soft);
    font-size: .79rem;
    font-weight: 650;
  }

  .module-pill {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    min-height: 30px;
    padding: .35rem .72rem;
    border-radius: 999px;
    font-size: .74rem;
    font-weight: 900;
    color: #334155;
    background: #f8fafc;
    border: 1px solid var(--line);
  }

  .chip {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: 6px;
    min-height: 30px;
    padding: .35rem .72rem;
    border-radius: 999px;
    font-size: .74rem;
    font-weight: 900;
    border: 1px solid transparent;
    white-space: nowrap;
  }

  .chip-green {
    color: #166534;
    background: rgba(34, 197, 94, .13);
    border-color: rgba(34, 197, 94, .22);
  }

  .chip-yellow {
    color: #92400e;
    background: rgba(245, 158, 11, .14);
    border-color: rgba(245, 158, 11, .24);
  }

  .chip-red {
    color: #991b1b;
    background: rgba(220, 38, 38, .12);
    border-color: rgba(220, 38, 38, .22);
  }

  .chip-gray {
    color: #334155;
    background: #f8fafc;
    border-color: var(--line);
  }

  .chip-blue {
    color: #1e40af;
    background: rgba(37, 99, 235, .12);
    border-color: rgba(37, 99, 235, .20);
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

  @media (max-width: 1200px) {
    .filter-row {
      grid-template-columns: 1fr 1fr;
    }

    .filter-actions {
      grid-column: 1 / -1;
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

    .table-responsive {
      max-height: none;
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

    .filter-row {
      grid-template-columns: 1fr;
    }

    .filter-actions,
    .filter-actions .btn {
      width: 100%;
    }

    .filter-actions .btn {
      justify-content: center;
    }
  }

  @media (max-width: 576px) {
    .metrics-grid {
      grid-template-columns: 1fr;
    }

    .logs-table thead th,
    .logs-table tbody td {
      font-size: .76rem;
      padding: 9px 6px;
    }
  }
  /* MOBILE CARD TABLE VIEW */
@media (max-width: 768px) {

  .table-responsive {
    overflow-x: visible !important;
    max-height: unset !important;
  }

  .logs-table,
  .logs-table thead,
  .logs-table tbody,
  .logs-table th,
  .logs-table td,
  .logs-table tr {
    display: block;
    width: 100%;
  }

  .logs-table {
    min-width: 0 !important;
    border: 0;
  }

  .logs-table thead {
    display: none;
  }

  .logs-table tbody {
    display: flex;
    flex-direction: column;
    gap: 14px;
    padding: 12px;
  }

  .logs-table tbody tr.log-row {
    border: 1px solid var(--line);
    border-radius: 18px;
    background: #fff;
    padding: 14px;
    box-shadow: var(--shadow-sm);
  }

  .logs-table tbody td {
    display: grid;
    grid-template-columns: 120px minmax(0, 1fr);
    gap: 10px;
    align-items: start;
    text-align: left !important;
    border: 0 !important;
    padding: 8px 0;
    font-size: .88rem;
  }

  .logs-table tbody td::before {
    content: attr(data-label);
    font-size: .72rem;
    font-weight: 900;
    text-transform: uppercase;
    letter-spacing: .05em;
    color: var(--soft);
  }

  .logs-table tbody td:first-child {
    padding-top: 0;
  }

  .logs-table tbody td:last-child {
    padding-bottom: 0;
  }

  .logs-table .chip,
  .logs-table .module-pill {
    justify-self: start;
  }
}

@media (max-width: 480px) {

  .logs-table tbody td {
    grid-template-columns: 1fr;
    gap: 4px;
  }

  .logs-table tbody tr.log-row {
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
                <i class="fa fa-clock-rotate-left"></i>
                System Audit Trail
              </div>

              <h2 class="page-title">System Activity Logs</h2>

              <div class="page-subtitle">
                View system actions and user activity • Records:
                <strong><?= (int)$totalLogs ?></strong>
              </div>
            </div>
          </div>

          <div class="metrics-grid">
            <div class="metric-card">
              <div class="metric-label">Total Results</div>
              <div class="metric-value"><?= number_format((int)$totalLogs) ?></div>
              <div class="metric-note">Logs matching current view</div>
            </div>

            <div class="metric-card">
              <div class="metric-label">Date Range</div>
              <div class="metric-value"><?= $rangeLabel ?></div>
              <div class="metric-note">Selected period</div>
            </div>

            <div class="metric-card">
              <div class="metric-label">Search</div>
              <div class="metric-value"><?= $search !== '' ? h($search) : '—' ?></div>
              <div class="metric-note">Keyword filter</div>
            </div>

            <div class="metric-card">
              <div class="metric-label">Active Filters</div>
              <div class="metric-value"><?= h($activeFilters) ?></div>
              <div class="metric-note">Filter status</div>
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
            <div class="panel-help">Search by user, email, action, module, description, or date range.</div>
          </div>

          <div class="small-note">Search applies to user, email, action, module, and description.</div>
        </div>

        <div class="panel-body">
          <form method="get" class="filter-row">
            <div class="field">
              <label>Search</label>
              <input type="text" name="search" class="form-control" placeholder="Search logs..."
                     value="<?= h($search) ?>" autocomplete="off">
            </div>

            <div class="field">
              <label>From</label>
              <input type="date" name="from_date" class="form-control" value="<?= h($from_date) ?>">
            </div>

            <div class="field">
              <label>To</label>
              <input type="date" name="to_date" class="form-control" value="<?= h($to_date) ?>">
            </div>

            <div class="filter-actions">
              <button class="btn btn-success" type="submit">
                <i class="fa fa-filter"></i> Apply
              </button>

              <a href="activity_logs.php" class="btn btn-outline-secondary">
                <i class="fa fa-rotate-left"></i> Reset
              </a>
            </div>
          </form>
        </div>
      </section>

      <section class="table-card">
        <div class="table-responsive">
          <?php if ($logs_result->num_rows > 0): ?>
            <table class="table table-hover align-middle logs-table" id="logsTable">
              <thead>
                <tr>
                  <th class="text-start">User</th>
                  <th class="text-center">Action</th>
                  <th class="text-start">Module</th>
                  <th class="text-start">Description</th>
                  <th class="text-center">Date &amp; Time</th>
                </tr>
              </thead>

              <tbody>
                <?php while ($log = $logs_result->fetch_assoc()): ?>
                  <?php
                    $action = formatActionLabel((string)($log['action_type'] ?? ''));

                    $chipClass = 'chip-gray';
                    if ($action === 'LOGIN' || $action === 'LOGOUT') $chipClass = 'chip-blue';
                    if ($action === 'CREATE') $chipClass = 'chip-green';
                    if ($action === 'UPDATE') $chipClass = 'chip-yellow';
                    if ($action === 'DELETE') $chipClass = 'chip-red';

                    $userName = trim((string)($log['username'] ?? 'Unknown User'));
                    $email    = trim((string)($log['email'] ?? ''));
                    $module   = trim((string)($log['module'] ?? '—'));
                    $desc     = trim((string)($log['description'] ?? ''));
                    $dateNice = formatDateTimeNice($log['log_time'] ?? '');
                  ?>

                  <tr class="log-row">
                    <td class="text-start">
                      <div class="user-stack">
                        <div class="top"><?= h($userName) ?></div>
                        <div class="sub"><?= $email !== '' ? h($email) : 'No email available' ?></div>
                      </div>
                    </td>

                    <td class="text-center">
                      <span class="chip <?= h($chipClass) ?>"><?= h($action) ?></span>
                    </td>

                    <td class="text-start">
                      <span class="module-pill"><?= h($module !== '' ? $module : '—') ?></span>
                    </td>

                    <td class="text-start">
                      <?= h($desc !== '' ? $desc : '—') ?>
                    </td>

                    <td class="text-center">
                      <?= h($dateNice) ?>
                    </td>
                  </tr>
                <?php endwhile; ?>
              </tbody>
            </table>
          <?php else: ?>
            <div class="empty-state">
              <i class="fa fa-clock-rotate-left"></i>
              <div class="fw-bold">No logs found</div>
              <div class="small">
                <?= ($search !== '' || $from_date !== '' || $to_date !== '') ? 'Try changing your filters.' : 'Activity logs will appear here.' ?>
              </div>
            </div>
          <?php endif; ?>
        </div>
      </section>

    </div>
  </div>
</main>

<?php include "../includes/footer.php"; ?>