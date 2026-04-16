<?php
include("../config.php");
checkLogin();
include("../includes/AutoLogger.php");

// Restrict to Admin and Executive Admin
if (!in_array($_SESSION['role'], ['admin', 'executive_admin'])) {
    header("Location: ../auth/login.php");
    exit();
}

$logger = new AutoLogger($conn, $_SESSION['user_id']);

// --------------------------
// Helpers
// --------------------------
function h($v): string {
    return htmlspecialchars((string)($v ?? ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}
function formatRoleLabel(string $role): string {
    return ucwords(str_replace('_', ' ', $role));
}

// Handle Delete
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

// Handle Approve/Reject (executive_admin only)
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

// Fetch all users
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

// counts
$approved = 0; 
$pending = 0; 
$rejected = 0;
$countsRes = $conn->query("SELECT approval_status, COUNT(*) c FROM users GROUP BY approval_status");
if ($countsRes) {
    while($r = $countsRes->fetch_assoc()){
        if (($r['approval_status'] ?? '') === 'approved') $approved = (int)$r['c'];
        elseif (($r['approval_status'] ?? '') === 'rejected') $rejected = (int)$r['c'];
        else $pending += (int)$r['c'];
    }
}

$totalUsers = $approved + $pending + $rejected;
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

  .btn-outline-danger{
    border-color:#fecaca;
    color:#991b1b;
    background:#fff;
  }

  .btn-outline-danger:hover{
    background:#991b1b;
    color:#fff;
    border-color:#991b1b;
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
    flex:1 1 420px;
    max-width:820px;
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

  .chip-green{
    background: rgba(22,163,74,.12);
    border-color: rgba(22,163,74,.22);
    color:#166534;
  }

  .chip-yellow{
    background: rgba(245,158,11,.14);
    border-color: rgba(245,158,11,.22);
    color:#92400e;
  }

  .chip-red{
    background: rgba(220,38,38,.12);
    border-color: rgba(220,38,38,.22);
    color:#991b1b;
  }

  .role-pill{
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

  .action-btn{
    height:34px;
    border-radius:10px;
    padding:0 10px;
    display:inline-flex;
    align-items:center;
    gap:8px;
  }

  .alert-success{
    background:#ecfdf5;
    border:1px solid #a7f3d0;
    color:#065f46;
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
    .summary{ grid-template-columns: 1fr 1fr; }
  }

  @media (max-width: 576px){
    .summary{ grid-template-columns: 1fr; }
    .head-actions .btn{ width:100%; justify-content:center; }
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
            <h2 class="title">User Management</h2>
            <div class="sub">
              Manage accounts and approvals
              • Total Users: <strong><?= (int)$totalUsers ?></strong>
            </div>
          </div>

          <div class="head-actions">
            <?php if (in_array($_SESSION['role'], ['admin', 'executive_admin'])): ?>
              <button type="button" class="btn btn-success btn-sm" data-bs-toggle="modal" data-bs-target="#addUserModal">
                <i class="fa fa-plus"></i> Add User
              </button>
            <?php endif; ?>
          </div>
        </div>

        <div class="summary">
          <div class="sum-card">
            <div class="sum-k">Approved</div>
            <div class="sum-v"><?= (int)$approved ?></div>
          </div>
          <div class="sum-card">
            <div class="sum-k">Pending</div>
            <div class="sum-v"><?= (int)$pending ?></div>
          </div>
          <div class="sum-card">
            <div class="sum-k">Rejected</div>
            <div class="sum-v"><?= (int)$rejected ?></div>
          </div>
          <div class="sum-card">
            <div class="sum-k">Your Role</div>
            <div class="sum-v"><?= h(formatRoleLabel($_SESSION['role'])) ?></div>
          </div>
        </div>
      </div>

      <?php if ($msg !== ''): ?>
        <div class="alert alert-success mt-3">
          <?= h($messages[$msg] ?? $msg) ?>
        </div>
      <?php endif; ?>

      <div class="panel">
        <div class="panel-head">
          <h5 class="panel-title">
            <i class="fa fa-users"></i> Existing Users
            <small>Search and manage accounts</small>
          </h5>
          <div class="text-muted small">Quick search filters only this page</div>
        </div>

        <div class="table-actions">
          <div class="search-wrap">
            <i class="fa fa-magnifying-glass"></i>
            <input id="tableSearch" type="text" class="form-control" placeholder="Search name, email, role…" autocomplete="off">
          </div>
          <div class="text-muted small" id="tableSearchMeta"></div>
        </div>
      </div>

      <div class="table-card">
        <div class="table-responsive">
          <?php if ($users_result->num_rows > 0): ?>
            <table class="table table-hover align-middle" id="usersTable">
              <thead class="text-center">
                <tr>
                  <th style="width:84px;">ID</th>
                  <th class="text-start" style="width:260px;">User</th>
                  <th class="text-start" style="width:280px;">Email</th>
                  <th style="width:170px;">Role</th>
                  <th style="width:140px;">Status</th>
                  <th style="width:180px;">Created</th>
                  <th style="width:280px;">Actions</th>
                </tr>
              </thead>
              <tbody>
                <?php while ($user = $users_result->fetch_assoc()): ?>
                  <?php
                    $full = trim(($user['first_name'] ?? '') . ' ' . ($user['middle_name'] ?? '') . ' ' . ($user['last_name'] ?? ''));
                    $status = $user['approval_status'] ?? 'pending';

                    $chip = '<span class="chip chip-yellow">Pending</span>';
                    if ($status === 'approved') $chip = '<span class="chip chip-green">Approved</span>';
                    if ($status === 'rejected') $chip = '<span class="chip chip-red">Rejected</span>';
                  ?>
                  <tr class="user-row">
                    <td class="text-center">
                      <span class="id-pill"><?= (int)$user['id'] ?></span>
                    </td>

                    <td class="text-start">
                      <div class="user-stack">
                        <div class="top"><?= h($full) ?></div>
                        <div class="sub">User ID: <?= (int)$user['id'] ?></div>
                      </div>
                    </td>

                    <td class="text-start"><?= h($user['email'] ?? '') ?></td>

                    <td class="text-center">
                      <span class="role-pill"><?= h(formatRoleLabel($user['role'] ?? '')) ?></span>
                    </td>

                    <td class="text-center"><?= $chip ?></td>

                    <td class="text-center"><?= h($user['created_at'] ?? '') ?></td>

                    <td class="text-center">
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
                    </td>
                  </tr>
                <?php endwhile; ?>
              </tbody>
            </table>
          <?php else: ?>
            <div class="text-center text-muted py-4">No users found.</div>
          <?php endif; ?>
        </div>
      </div>

      <?php if (in_array($_SESSION['role'], ['admin', 'executive_admin'])): ?>
      <div class="modal fade" id="addUserModal" tabindex="-1" aria-labelledby="addUserModalLabel" aria-hidden="true">
        <div class="modal-dialog modal-lg modal-dialog-scrollable">
          <div class="modal-content">
            <div class="modal-header">
              <div>
                <h5 class="modal-title" id="addUserModalLabel">Add User</h5>
                <div class="text-muted small">Create a new account. Approval status will start as pending.</div>
              </div>
              <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>

            <form method="POST" action="manage_users_process.php">
              <div class="modal-body">

                <div class="form-section">
                  <div class="section-title"><span class="dot"></span> Basic Information</div>

                  <div class="row">
                    <div class="col-md-4 mb-3">
                      <label class="form-label">First Name <span class="text-danger">*</span></label>
                      <input type="text" name="first_name" class="form-control" required>
                    </div>
                    <div class="col-md-4 mb-3">
                      <label class="form-label">Middle Name</label>
                      <input type="text" name="middle_name" class="form-control">
                    </div>
                    <div class="col-md-4 mb-3">
                      <label class="form-label">Last Name <span class="text-danger">*</span></label>
                      <input type="text" name="last_name" class="form-control" required>
                    </div>
                  </div>
                </div>

                <div class="form-section">
                  <div class="section-title"><span class="dot"></span> Account Details</div>

                  <div class="row">
                    <div class="col-md-6 mb-3">
                      <label class="form-label">Email <span class="text-danger">*</span></label>
                      <input type="email" name="email" class="form-control" required>
                    </div>
                    <div class="col-md-6 mb-3">
                      <label class="form-label">Password <span class="text-danger">*</span></label>
                      <input type="password" name="password" class="form-control" required>
                    </div>
                  </div>

                  <div class="mb-2">
                    <label class="form-label">Role <span class="text-danger">*</span></label>
                    <select name="role" class="form-select" required>
                      <?php foreach ($roles as $role): ?>
                        <option value="<?= h($role) ?>"><?= h(formatRoleLabel($role)) ?></option>
                      <?php endforeach; ?>
                    </select>
                  </div>

                  <input type="hidden" name="approval_status" value="pending">
                </div>

              </div>

              <div class="modal-footer">
                <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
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
</script>

<?php include "../includes/footer.php"; ?>