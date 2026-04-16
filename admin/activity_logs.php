<?php
include("../config.php");
checkLogin();

if (!in_array($_SESSION['role'], ['admin', 'executive_admin'])) {
    header("Location: ../auth/login.php");
    exit();
}

// =====================
// Helpers
// =====================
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

// =====================
// Handle Search + Date Filters
// =====================
$search    = isset($_GET['search']) ? trim($_GET['search']) : '';
$from_date = isset($_GET['from_date']) ? trim($_GET['from_date']) : '';
$to_date   = isset($_GET['to_date']) ? trim($_GET['to_date']) : '';

$where = [];
$params = [];
$types  = "";

// Search filter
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

// Date filters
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

// =====================
// Quick summary
// =====================
$totalLogs = (int)$logs_result->num_rows;
$activeFilters = ($search !== '' || $from_date !== '' || $to_date !== '') ? 'Yes' : 'No';
$rangeLabel = 'All time';
if ($from_date !== '' && $to_date !== '') $rangeLabel = h($from_date) . " to " . h($to_date);
elseif ($from_date !== '') $rangeLabel = "From " . h($from_date);
elseif ($to_date !== '') $rangeLabel = "Up to " . h($to_date);
?>

<?php include "../includes/header.php"; ?>
<?php include "../includes/navbar.php"; ?>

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
    font-size:1.10rem;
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

  .field.search{ min-width:320px; flex:1 1 520px; }
  .field.date{ width:190px; }
  .actions{ display:flex; gap:10px; flex-wrap:wrap; }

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

  .form-control, .form-select{
    height:44px;
    border-radius:12px;
    border:1px solid var(--border);
    box-shadow:none !important;
    background:#fff;
    color:var(--text);
  }

  .form-control:focus, .form-select:focus{
    border-color: rgba(22,163,74,.45);
    box-shadow: 0 0 0 .2rem rgba(22,163,74,.14) !important;
  }

  .table-card{
    margin-top:14px;
    overflow:hidden;
    border-radius:var(--radius);
    border:1px solid var(--border-soft);
    background:var(--card);
    box-shadow:var(--shadow-sm);
  }

  .table{
    margin:0;
  }

  .table thead th{
    position: sticky;
    top: 0;
    z-index: 2;
    background:linear-gradient(135deg, var(--green-900), var(--green-700)) !important;
    color: #fff !important;
    border-color: rgba(255,255,255,.10) !important;
    font-weight: 800;
    font-size: .78rem;
    text-transform: uppercase;
    letter-spacing: .08em;
    white-space: nowrap;
    padding-top:14px;
    padding-bottom:14px;
  }

  .table tbody td{
    vertical-align: middle;
    border-color: rgba(15,23,42,.06);
    white-space: normal;
    overflow-wrap: anywhere;
    padding-top:13px;
    padding-bottom:13px;
    font-size:.93rem;
  }

  .table-hover tbody tr{
    transition:background-color .18s ease;
  }

  .table-hover tbody tr:hover{
    background: var(--green-50);
  }

  .user-stack{
    display:flex;
    flex-direction:column;
    gap:4px;
  }

  .user-stack .top{
    font-weight:800;
    color:var(--text);
  }

  .user-stack .sub{
    font-size:.78rem;
    color:var(--muted);
  }

  .module-pill{
    display:inline-flex;
    align-items:center;
    justify-content:center;
    padding:.34rem .68rem;
    border-radius:999px;
    background:#f3f4f6;
    border:1px solid var(--border-soft);
    color:var(--text);
    font-weight:700;
    font-size:.78rem;
  }

  .chip{
    display:inline-flex;
    align-items:center;
    gap:6px;
    padding:.30rem .62rem;
    border-radius:999px;
    font-weight:800;
    font-size:.76rem;
    border:1px solid rgba(15,23,42,.10);
    white-space:nowrap;
  }

  .chip-green{ background: rgba(22,163,74,.12); border-color: rgba(22,163,74,.22); color:#166534; }
  .chip-yellow{ background: rgba(245,158,11,.14); border-color: rgba(245,158,11,.22); color:#92400e; }
  .chip-red{ background: rgba(220,38,38,.12); border-color: rgba(220,38,38,.22); color:#991b1b; }
  .chip-gray{ background: rgba(100,116,139,.10); border-color: rgba(100,116,139,.18); color:#334155; }
  .chip-blue{ background: rgba(37,99,235,.12); border-color: rgba(37,99,235,.20); color:#1e40af; }

  .empty-state{
    padding:36px 20px;
    text-align:center;
    color:var(--muted);
  }

  @media (max-width: 992px){
    .summary{ grid-template-columns: 1fr 1fr; }
    .field.date{ width:100%; }
    .actions{ width:100%; }
    .actions .btn{ width:100%; justify-content:center; }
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
            <h2 class="title">System Activity Logs</h2>
            <div class="sub">
              View system actions and user activity
              • Records: <strong><?= (int)$totalLogs ?></strong>
            </div>
          </div>
        </div>

        <div class="summary">
          <div class="sum-card">
            <div class="sum-k">Total Results</div>
            <div class="sum-v"><?= (int)$totalLogs ?></div>
          </div>
          <div class="sum-card">
            <div class="sum-k">Date Range</div>
            <div class="sum-v"><?= $rangeLabel ?></div>
          </div>
          <div class="sum-card">
            <div class="sum-k">Search</div>
            <div class="sum-v"><?= $search !== '' ? h($search) : '—' ?></div>
          </div>
          <div class="sum-card">
            <div class="sum-k">Active Filters</div>
            <div class="sum-v"><?= $activeFilters ?></div>
          </div>
        </div>
      </div>

      <div class="panel">
        <div class="panel-head">
          <h5 class="panel-title">
            <i class="fa fa-sliders"></i> Filters
            <small>Refine and search logs</small>
          </h5>
          <div class="text-muted small">Search applies to user, email, action, module, and description</div>
        </div>

        <form method="get" class="filter-row">
          <div class="field search">
            <label>Search</label>
            <input type="text" name="search" class="form-control" placeholder="Search logs..."
                   value="<?= h($search) ?>" autocomplete="off">
          </div>

          <div class="field date">
            <label>From</label>
            <input type="date" name="from_date" class="form-control" value="<?= h($from_date) ?>">
          </div>

          <div class="field date">
            <label>To</label>
            <input type="date" name="to_date" class="form-control" value="<?= h($to_date) ?>">
          </div>

          <div class="actions">
            <button class="btn btn-success" type="submit"><i class="fa fa-filter"></i> Apply</button>
            <a href="activity_logs.php" class="btn btn-outline-secondary"><i class="fa fa-rotate-left"></i> Reset</a>
          </div>
        </form>
      </div>

      <div class="table-card">
        <div class="table-responsive">
          <?php if ($logs_result->num_rows > 0): ?>
            <table class="table table-hover align-middle" id="logsTable">
              <thead class="text-center">
                <tr>
                  <th class="text-start" style="width:260px;">User</th>
                  <th style="width:140px;">Action</th>
                  <th class="text-start" style="width:220px;">Module</th>
                  <th class="text-start">Description</th>
                  <th style="width:220px;">Date &amp; Time</th>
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
                    <td class="text-start"><?= h($desc !== '' ? $desc : '—') ?></td>
                    <td class="text-center"><?= h($dateNice) ?></td>
                  </tr>
                <?php endwhile; ?>
              </tbody>
            </table>
          <?php else: ?>
            <div class="empty-state">
              No logs found<?= ($search !== '' || $from_date !== '' || $to_date !== '') ? ' for the selected filters.' : '.' ?>
            </div>
          <?php endif; ?>
        </div>
      </div>

    </div>
  </div>
</main>

<?php include "../includes/footer.php"; ?>