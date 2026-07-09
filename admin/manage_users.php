<?php
include("../config.php");
checkLogin();
include("../includes/AutoLogger.php");

if (!in_array($_SESSION['role'], ['admin', 'executive_admin'])) {
    header("Location: ../auth/login.php");
    exit();
}

$logger = new AutoLogger($conn, $_SESSION['user_id']);

function h($v): string {
    return htmlspecialchars((string)($v ?? ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function formatRoleLabel(string $role): string {
    return ucwords(str_replace('_', ' ', $role));
}

if (isset($_GET['delete'])) {
    $id = intval($_GET['delete']);

    if ($id > 0) {
        $stmt = $conn->prepare("DELETE FROM users WHERE id = ?");
        $stmt->bind_param("i", $id);

        if ($stmt->execute()) {
            $logger->log("DELETE", "Users", $id, "Deleted user with ID $id");
            header("Location: manage_users.php?msg=deleted");
            exit();
        } else {
            die("Error deleting user: " . $stmt->error);
        }
    }
}

if ($_SESSION['role'] === 'executive_admin') {
    if (isset($_GET['approve'])) {
        $id = intval($_GET['approve']);
        $conn->query("UPDATE users SET approval_status = 'approved' WHERE id = $id");
        $logger->log("APPROVE", "Users", $id, "Approved user with ID $id");
        header("Location: manage_users.php?msg=approved");
        exit();
    }

    if (isset($_GET['reject'])) {
        $id = intval($_GET['reject']);
        $conn->query("UPDATE users SET approval_status = 'rejected' WHERE id = $id");
        $logger->log("REJECT", "Users", $id, "Rejected user with ID $id");
        header("Location: manage_users.php?msg=rejected");
        exit();
    }
}

$users_result = $conn->query("
    SELECT id, first_name, middle_name, last_name, email, role, approval_status, created_at
    FROM users
    ORDER BY id ASC
");

if (!$users_result) die("Query failed: " . $conn->error);

$roles = ['admin', 'program_admin', 'executive_admin'];

$msg = $_GET['msg'] ?? '';
$messages = [
    'deleted'  => 'User deleted successfully.',
    'added'    => 'User added successfully.',
    'updated'  => 'User updated successfully.',
    'approved' => 'User approved successfully.',
    'rejected' => 'User rejected successfully.'
];

$approved = 0;
$pending = 0;
$rejected = 0;

$countsRes = $conn->query("SELECT approval_status, COUNT(*) c FROM users GROUP BY approval_status");

if ($countsRes) {
    while ($r = $countsRes->fetch_assoc()) {
        if (($r['approval_status'] ?? '') === 'approved') {
            $approved = (int)$r['c'];
        } elseif (($r['approval_status'] ?? '') === 'rejected') {
            $rejected = (int)$r['c'];
        } else {
            $pending += (int)$r['c'];
        }
    }
}

$totalUsers = $approved + $pending + $rejected;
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

    --danger: #dc2626;
    --danger-soft: #fef2f2;
    --danger-line: #fecaca;

    --warning: #92400e;
    --warning-soft: #fffbeb;
    --warning-line: #fde68a;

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

  .btn-outline-danger {
    border-color: var(--danger-line);
    color: #991b1b;
    background: #fff;
  }

  .btn-outline-danger:hover {
    background: #991b1b;
    color: #fff;
    border-color: #991b1b;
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

  .alert-success {
    background: #ecfdf5;
    border: 1px solid #a7f3d0;
    color: #065f46;
    border-radius: 16px;
    box-shadow: var(--shadow-sm);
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

  .users-table {
    width: 100%;
    margin: 0;
    table-layout: auto;
  }

  .users-table thead th {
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

  .users-table tbody td {
    padding: 13px;
    border-color: rgba(226, 232, 240, .9);
    vertical-align: top;
    font-size: .91rem;
    white-space: normal;
    overflow-wrap: anywhere;
    word-break: break-word;
  }

  .users-table tbody tr {
    transition: background .14s ease;
  }

  .users-table tbody tr:nth-child(even) {
    background: #fbfdff;
  }

  .users-table tbody tr:hover {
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

  .role-pill {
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
    white-space: nowrap;
  }

  .action-group {
    display: flex;
    gap: 7px;
    justify-content: center;
    flex-wrap: wrap;
  }

  .action-btn {
    min-height: 34px;
    padding: 0 10px;
    border-radius: 12px;
    font-size: .82rem;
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

  .form-label {
    color: #334155;
    font-size: .78rem;
    font-weight: 850;
    margin-bottom: 7px;
  }

  .text-muted {
    color: var(--soft) !important;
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
    .hero-actions .btn {
      width: 100%;
    }

    .hero-actions .btn {
      justify-content: center;
    }

    .toolbar {
      align-items: stretch;
    }

    .search-wrap {
      max-width: none;
      width: 100%;
    }
  }

  @media (max-width: 576px) {
    .metrics-grid {
      grid-template-columns: 1fr;
    }

    .users-table thead th,
    .users-table tbody td {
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

  .users-table,
  .users-table thead,
  .users-table tbody,
  .users-table th,
  .users-table td,
  .users-table tr {
    display: block;
    width: 100%;
  }

  .users-table {
    min-width: 0 !important;
    border: 0;
  }

  .users-table thead {
    display: none;
  }

  .users-table tbody {
    display: flex;
    flex-direction: column;
    gap: 14px;
    padding: 12px;
  }

  .users-table tbody tr.user-row {
    border: 1px solid var(--line);
    border-radius: 18px;
    background: #fff;
    padding: 14px;
    box-shadow: var(--shadow-sm);
  }

  .users-table tbody td {
    display: grid;
    grid-template-columns: 115px minmax(0, 1fr);
    gap: 10px;
    align-items: start;
    text-align: left !important;
    border: 0 !important;
    padding: 8px 0;
    font-size: .88rem;
  }

  .users-table tbody td::before {
    content: attr(data-label);
    font-size: .72rem;
    font-weight: 900;
    text-transform: uppercase;
    letter-spacing: .05em;
    color: var(--soft);
  }

  .users-table tbody td:first-child {
    padding-top: 0;
  }

  .users-table tbody td:last-child {
    padding-bottom: 0;
  }

  .users-table .id-pill,
  .users-table .role-pill,
  .users-table .chip {
    justify-self: start;
  }

  .users-table .action-group {
    width: 100%;
    justify-content: flex-start;
  }

  .users-table .action-btn {
    width: 100%;
    justify-content: center;
    margin-bottom: 6px;
  }
}

@media (max-width: 480px) {

  .users-table tbody td {
    grid-template-columns: 1fr;
    gap: 4px;
  }

  .users-table tbody tr.user-row {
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
                <i class="fa fa-user-shield"></i>
                Account Administration
              </div>

              <h2 class="page-title">User Management</h2>

              <div class="page-subtitle">
                Manage accounts and approvals • Total Users:
                <strong><?= (int)$totalUsers ?></strong>
              </div>
            </div>

            <div class="hero-actions">
              <?php if (in_array($_SESSION['role'], ['admin', 'executive_admin'])): ?>
                <button type="button" class="btn btn-success btn-sm" data-bs-toggle="modal" data-bs-target="#addUserModal">
                  <i class="fa fa-plus"></i> Add User
                </button>
              <?php endif; ?>
            </div>
          </div>

          <div class="metrics-grid">
            <div class="metric-card">
              <div class="metric-label">Approved</div>
              <div class="metric-value"><?= number_format((int)$approved) ?></div>
              <div class="metric-note">Approved user accounts</div>
            </div>

            <div class="metric-card">
              <div class="metric-label">Pending</div>
              <div class="metric-value"><?= number_format((int)$pending) ?></div>
              <div class="metric-note">Awaiting approval</div>
            </div>

            <div class="metric-card">
              <div class="metric-label">Rejected</div>
              <div class="metric-value"><?= number_format((int)$rejected) ?></div>
              <div class="metric-note">Rejected account requests</div>
            </div>

            <div class="metric-card">
              <div class="metric-label">Your Role</div>
              <div class="metric-value"><?= h(formatRoleLabel($_SESSION['role'])) ?></div>
              <div class="metric-note">Current access level</div>
            </div>
          </div>
        </div>
      </section>

      <?php if ($msg !== ''): ?>
        <div class="alert alert-success mt-3">
          <?= h($messages[$msg] ?? $msg) ?>
        </div>
      <?php endif; ?>

      <section class="panel">
        <div class="panel-top">
          <div>
            <h5 class="panel-title">
              <i class="fa fa-users"></i>
              Existing Users
            </h5>
            <div class="panel-help">Search and manage accounts, roles, and approval status.</div>
          </div>

          <div class="small-note">Quick search filters only this page.</div>
        </div>

        <div class="panel-body">
          <div class="toolbar">
            <div class="search-wrap">
              <i class="fa fa-magnifying-glass"></i>
              <input id="tableSearch" type="text" class="form-control" placeholder="Search name, email, role..." autocomplete="off">
            </div>

            <div class="small-note" id="tableSearchMeta"></div>
          </div>
        </div>
      </section>

      <section class="table-card">
        <div class="table-responsive">
          <?php if ($users_result->num_rows > 0): ?>
            <table class="table table-hover align-middle users-table" id="usersTable">
              <thead>
                <tr>
                  <th class="text-center">ID</th>
                  <th class="text-start">User</th>
                  <th class="text-start">Email</th>
                  <th class="text-center">Role</th>
                  <th class="text-center">Status</th>
                  <th class="text-center">Created</th>
                  <th class="text-center">Actions</th>
                </tr>
              </thead>

              <tbody>
                <?php while ($user = $users_result->fetch_assoc()): ?>
                  <?php
                    $full = trim(($user['first_name'] ?? '') . ' ' . ($user['middle_name'] ?? '') . ' ' . ($user['last_name'] ?? ''));
                    $status = $user['approval_status'] ?? 'pending';

                    $chip = '<span class="chip chip-yellow"><i class="fa fa-clock"></i> Pending</span>';
                    if ($status === 'approved') $chip = '<span class="chip chip-green"><i class="fa fa-circle-check"></i> Approved</span>';
                    if ($status === 'rejected') $chip = '<span class="chip chip-red"><i class="fa fa-circle-xmark"></i> Rejected</span>';

                    $createdAt = trim((string)($user['created_at'] ?? ''));
                    $displayDate = $createdAt !== '' ? date('M d, Y', strtotime($createdAt)) : '—';
                  ?>

                  <tr class="user-row">
                    <td class="text-center">
                      <span class="id-pill"><?= (int)$user['id'] ?></span>
                    </td>

                    <td class="text-start">
                      <div class="user-stack">
                        <div class="top"><?= h($full !== '' ? $full : '—') ?></div>
                        <div class="sub">User ID: <?= (int)$user['id'] ?></div>
                      </div>
                    </td>

                    <td class="text-start">
                      <?= h($user['email'] ?? '') ?>
                    </td>

                    <td class="text-center">
                      <span class="role-pill"><?= h(formatRoleLabel($user['role'] ?? '')) ?></span>
                    </td>

                    <td class="text-center">
                      <?= $chip ?>
                    </td>

                    <td class="text-center">
                      <?= h($displayDate) ?>
                    </td>

                    <td class="text-center">
                      <div class="action-group">
                        <?php if ($_SESSION['role'] === 'executive_admin' && $status === 'pending'): ?>
                          <a href="manage_users.php?approve=<?= (int)$user['id'] ?>" class="btn btn-success btn-sm action-btn">
                            <i class="fa fa-check"></i> Approve
                          </a>

                          <a href="manage_users.php?reject=<?= (int)$user['id'] ?>" class="btn btn-outline-danger btn-sm action-btn">
                            <i class="fa fa-xmark"></i> Reject
                          </a>
                        <?php endif; ?>

                        <a href="manage_users_edit.php?id=<?= (int)$user['id'] ?>" class="btn btn-outline-secondary btn-sm action-btn">
                          <i class="fa fa-pen-to-square"></i> Edit
                        </a>

                        <a href="manage_users.php?delete=<?= (int)$user['id'] ?>"
                           class="btn btn-outline-danger btn-sm action-btn"
                           onclick="return confirm('Delete this user?');">
                          <i class="fa fa-trash"></i> Delete
                        </a>
                      </div>
                    </td>
                  </tr>
                <?php endwhile; ?>
              </tbody>
            </table>
          <?php else: ?>
            <div class="empty-state">
              <i class="fa fa-user-slash"></i>
              <div class="fw-bold">No users found</div>
              <div class="small">Create a new user account to get started.</div>
            </div>
          <?php endif; ?>
        </div>
      </section>

      <?php if (in_array($_SESSION['role'], ['admin', 'executive_admin'])): ?>
        <div class="modal fade" id="addUserModal" tabindex="-1" aria-labelledby="addUserModalLabel" aria-hidden="true">
          <div class="modal-dialog modal-lg modal-dialog-scrollable">
            <div class="modal-content">
              <div class="modal-header">
                <div>
                  <h5 class="modal-title" id="addUserModalLabel">
                    <i class="fa fa-user-plus me-2"></i> Add User
                  </h5>
                  <div class="text-muted small">Create a new account. Approval status will start as pending.</div>
                </div>

                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
              </div>

              <form method="POST" action="manage_users_process.php">
                <div class="modal-body">

                  <div class="form-section">
                    <h6 class="section-title">
                      <i class="fa fa-id-card"></i>
                      Basic Information
                    </h6>

                    <div class="row g-3">
                      <div class="col-md-4">
                        <label class="form-label">First Name <span class="text-danger">*</span></label>
                        <input type="text" name="first_name" class="form-control" required>
                      </div>

                      <div class="col-md-4">
                        <label class="form-label">Middle Name</label>
                        <input type="text" name="middle_name" class="form-control">
                      </div>

                      <div class="col-md-4">
                        <label class="form-label">Last Name <span class="text-danger">*</span></label>
                        <input type="text" name="last_name" class="form-control" required>
                      </div>
                    </div>
                  </div>

                  <div class="form-section mb-0">
                    <h6 class="section-title">
                      <i class="fa fa-lock"></i>
                      Account Details
                    </h6>

                    <div class="row g-3">
                      <div class="col-md-6">
                        <label class="form-label">Email <span class="text-danger">*</span></label>
                        <input type="email" name="email" class="form-control" required>
                      </div>

                      <div class="col-md-6">
                        <label class="form-label">Password <span class="text-danger">*</span></label>
                        <input type="password" name="password" class="form-control" required>
                      </div>

                      <div class="col-12">
                        <label class="form-label">Role <span class="text-danger">*</span></label>
                        <select name="role" class="form-select" required>
                          <?php foreach ($roles as $role): ?>
                            <option value="<?= h($role) ?>"><?= h(formatRoleLabel($role)) ?></option>
                          <?php endforeach; ?>
                        </select>
                      </div>
                    </div>

                    <input type="hidden" name="approval_status" value="pending">
                  </div>

                </div>

                <div class="modal-footer">
                  <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">
                    Cancel
                  </button>

                  <button type="submit" name="add_user" class="btn btn-success">
                    <i class="fa fa-check"></i> Add User
                  </button>
                </div>
              </form>

            </div>
          </div>
        </div>
      <?php endif; ?>

    </div>
  </div>
</main>

<script>
(function(){
  const input = document.getElementById('tableSearch');
  const meta  = document.getElementById('tableSearchMeta');
  const rows  = Array.from(document.querySelectorAll('#usersTable tbody tr.user-row'));

  function updateMeta(shown, total){
    if (!meta) return;

    meta.textContent = input && input.value.trim()
      ? `Showing ${shown} of ${total} rows on this page`
      : `Showing ${total} rows on this page`;
  }

  function filter(){
    const q = (input.value || '').trim().toLowerCase();
    let shown = 0;

    rows.forEach(tr => {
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
</script>

<?php include "../includes/footer.php"; ?>