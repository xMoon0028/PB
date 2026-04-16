<?php
// members/member_profile.php
declare(strict_types=1);

require_once __DIR__ . "/../config.php";
checkLogin();

if (!isset($_GET['id']) || $_GET['id'] === '') die("Member ID not provided.");
$id = (int)$_GET['id'];
if ($id <= 0) die("Invalid Member ID.");

function h(string $v): string {
  return htmlspecialchars($v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

/* --------------------------
   Fetch member
-------------------------- */
$stmt = $conn->prepare("SELECT * FROM members WHERE id = ? LIMIT 1");
if (!$stmt) die("Prepare failed (member fetch): " . $conn->error);
$stmt->bind_param("i", $id);
$stmt->execute();
$res = $stmt->get_result();
if ($res->num_rows !== 1) die("Member not found.");
$member = $res->fetch_assoc();
$stmt->close();

$fullName = trim(
  ($member['first_name'] ?? '') . ' ' .
  (!empty($member['middle_name']) ? (($member['middle_name'] ?? '') . ' ') : '') .
  ($member['last_name'] ?? '')
);
if ($fullName === '') $fullName = 'Member';

$memberType = (string)($member['member_type'] ?? '-');

$addressParts = array_filter([
  (string)($member['barangay'] ?? ''),
  (string)($member['city'] ?? ''),
  (string)($member['province'] ?? '')
], fn($v) => trim($v) !== '');
$address = $addressParts ? implode(", ", $addressParts) : ((string)($member['address'] ?? '-'));

$st = strtolower((string)($member['status'] ?? 'inactive'));
$isActive = ($st === 'active');
$badgeClass = $isActive ? 'bg-success' : 'bg-secondary';
$statusLabel = $isActive ? 'Active' : 'Inactive';

$birthday = (string)($member['birthday'] ?? '');
if ($birthday === '0000-00-00') $birthday = '';

$createdAt = !empty($member['created_at']) ? (string)$member['created_at'] : '-';

/* --------------------------
   Fetch donations + total
-------------------------- */
$donations = [];
$totalDonation = 0.0;

$donSql = "
SELECT
  d.id AS donation_id,
  d.donation_particulars,
  d.amount,
  d.created_at,
  m.first_name,
  m.middle_name,
  m.last_name,
  m.member_type
FROM donations d
JOIN members m ON m.id = d.member_id
WHERE d.member_id = ?
ORDER BY d.id DESC
";
$donStmt = $conn->prepare($donSql);
if (!$donStmt) die("Prepare failed (donations fetch): " . $conn->error);
$donStmt->bind_param("i", $id);
$donStmt->execute();
$donRes = $donStmt->get_result();

while ($r = $donRes->fetch_assoc()) {
  $donations[] = $r;
  $totalDonation += (float)($r['amount'] ?? 0);
}
$donStmt->close();

$totalRecords = count($donations);

function memberFullNameFromRow(array $r): string {
  $mn = trim((string)($r['middle_name'] ?? ''));
  $mid = $mn !== '' ? " {$mn}" : "";
  $fn = trim((string)($r['first_name'] ?? ''));
  $ln = trim((string)($r['last_name'] ?? ''));
  return trim($ln . ", " . $fn . $mid);
}

/* ✅ Uploaded ID path (for modal) */
$validIdPath = trim((string)($member['valid_id_path'] ?? ''));
$validIdUrl  = $validIdPath !== '' ? (rtrim((string)BASE_URL, '/') . '/' . ltrim($validIdPath, '/')) : '';

function money(float $n): string { return number_format($n, 2); }
?>

<?php include __DIR__ . '/../includes/header.php'; ?>
<?php include __DIR__ . '/../includes/navbar.php'; ?>

<style>
  :root{
    --bg: #f5f7fb;
    --card: #ffffff;
    --border: rgba(15,23,42,.10);
    --muted: rgba(15,23,42,.58);
    --text: rgba(15,23,42,.92);
    --shadow: 0 10px 22px rgba(15,23,42,.06);
    --radius: 14px;
  }

  html, body{ background: var(--bg); margin:0 !important; padding:0 !important; }
  main.app-content, .app-content{ margin-top:0 !important; padding-top:0 !important; }
  .content-wrapper, .main, .page-content, .content, .container-fluid{ margin-top:0 !important; padding-top:0 !important; }

  .page-shell{ width:100%; padding: 12px 14px 26px; }
  .page-wrap{ width:100%; max-width: 1600px; margin:0 auto; }

  /* Formal header */
  .profile-head{
    background: var(--card);
    border: 1px solid var(--border);
    border-radius: var(--radius);
    box-shadow: var(--shadow);
    padding: 14px;
  }
  .head-row{
    display:flex;
    justify-content:space-between;
    gap: 12px;
    flex-wrap:wrap;
    align-items:flex-start;
  }
  .title{
    margin:0;
    font-weight: 800;
    color: var(--text);
    font-size: 1.35rem;
  }
  .sub{
    margin-top: 6px;
    color: var(--muted);
    font-size: .92rem;
    display:flex;
    gap:10px;
    flex-wrap:wrap;
    align-items:center;
  }
  .sep{ opacity:.55; }
  .head-actions{
    display:flex;
    gap: 10px;
    flex-wrap:wrap;
    align-items:center;
  }
  .btn{
    border-radius: 10px;
    font-weight: 700;
    display:inline-flex;
    align-items:center;
    gap: 8px;
    white-space: nowrap;
  }

  /* Summary line */
  .summary{
    margin-top: 12px;
    display:grid;
    grid-template-columns: repeat(4, minmax(0, 1fr));
    gap: 10px;
  }
  .sum-card{
    background: #fff;
    border: 1px solid rgba(15,23,42,.08);
    border-radius: 12px;
    padding: 10px 12px;
  }
  .sum-k{ font-size:.78rem; color: var(--muted); }
  .sum-v{ font-weight: 800; color: var(--text); margin-top:2px; }

  /* Content layout */
  .grid{
    margin-top: 12px;
    display:grid;
    grid-template-columns: 1fr 1fr;
    gap: 12px;
    align-items:start;
  }

  .card{
    background: var(--card);
    border: 1px solid var(--border);
    border-radius: var(--radius);
    box-shadow: var(--shadow);
    overflow:hidden;
  }
  .card-head{
    padding: 12px 14px;
    background: rgba(15,23,42,.02);
    border-bottom: 1px solid rgba(15,23,42,.06);
    font-weight: 800;
    color: var(--text);
    display:flex;
    justify-content:space-between;
    align-items:center;
    gap: 10px;
    flex-wrap:wrap;
  }
  .card-body{ padding: 14px; }

  /* Definition list style */
  .dl{
    display:grid;
    grid-template-columns: 180px 1fr;
    gap: 10px 14px;
    margin: 0;
  }
  .dt{
    color: var(--muted);
    font-size: .86rem;
  }
  .dd{
    margin: 0;
    font-weight: 700;
    color: var(--text);
    word-break: break-word;
  }

  /* Donations */
  .donations-card{ grid-column: 1 / -1; }
  .donations-meta{ color: var(--muted); font-size: .88rem; font-weight: 600; }

  /* ✅ only donations scroll */
  .donations-scroll{
    max-height: 520px;
    overflow: auto;
  }
  table.table thead th{
    background:#0f172a !important;
    color:#fff !important;
    border-color: rgba(255,255,255,.10) !important;
    font-weight: 800;
    font-size: .80rem;
    position: sticky;
    top: 0;
    z-index: 2;
    white-space: nowrap;
  }
  table.table tbody td{ border-color: rgba(15,23,42,.06); vertical-align: middle; }

  /* Modal (not scrollable) */
  .id-modal .modal-content{
    border-radius: 14px;
    border: 1px solid rgba(15,23,42,.12);
    box-shadow: 0 18px 40px rgba(15,23,42,.16);
    overflow:hidden;
  }
  .id-frame{
    width:100%;
    height: min(76vh, 760px);
    border: 0;
    display:block;
    background:#0b1220;
  }

  @media (max-width: 992px){
    .grid{ grid-template-columns: 1fr; }
    .summary{ grid-template-columns: 1fr 1fr; }
    .dl{ grid-template-columns: 1fr; }
  }
  @media (max-width: 576px){
    .summary{ grid-template-columns: 1fr; }
  }
</style>

<main class="app-content">
  <div class="page-shell">
    <div class="page-wrap">

      <!-- Header (formal) -->
      <div class="profile-head">
        <div class="head-row">
          <div>
            <h2 class="title">Member Profile</h2>
            <div class="sub">
              <span><strong>Name:</strong> <?= h($fullName) ?></span>
              <span class="sep">•</span>
              <span><strong>ID:</strong> <?= (int)($member['id'] ?? $id) ?></span>
              <span class="sep">•</span>
              <span><strong>Created:</strong> <?= h($createdAt) ?></span>
            </div>
          </div>

          <div class="head-actions">
            <?php if ($validIdUrl !== ''): ?>
              <button type="button"
                      class="btn btn-outline-primary btn-sm"
                      data-bs-toggle="modal"
                      data-bs-target="#validIdModal"
                      data-src="<?= h($validIdUrl) ?>">
                <i class="fa fa-id-card"></i> View ID
              </button>
            <?php endif; ?>

            <a href="<?= h((string)BASE_URL) ?>/members/edit_member.php?id=<?= urlencode((string)($member['id'] ?? $id)) ?>"
               class="btn btn-primary btn-sm">
              <i class="fa fa-pen"></i> Edit
            </a>

            <a href="<?= h((string)BASE_URL) ?>/members/list_members.php"
               class="btn btn-outline-secondary btn-sm">
              <i class="fa fa-arrow-left"></i> Back
            </a>
          </div>
        </div>

        <div class="summary">
          <div class="sum-card">
            <div class="sum-k">Member Type</div>
            <div class="sum-v"><?= h($memberType) ?></div>
          </div>
          <div class="sum-card">
            <div class="sum-k">Status</div>
            <div class="sum-v"><span class="badge <?= h($badgeClass) ?>"><?= h($statusLabel) ?></span></div>
          </div>
          <div class="sum-card">
            <div class="sum-k">Total Donations</div>
            <div class="sum-v"><?= h(money($totalDonation)) ?></div>
          </div>
          <div class="sum-card">
            <div class="sum-k">Donation Records</div>
            <div class="sum-v"><?= (int)$totalRecords ?></div>
          </div>
        </div>
      </div>

      <!-- Details -->
      <div class="grid">
        <div class="card">
          <div class="card-head">Personal Details</div>
          <div class="card-body">
            <div class="dl">
              <div class="dt">Surname</div><div class="dd"><?= h((string)($member['last_name'] ?? '-')) ?></div>
              <div class="dt">First Name</div><div class="dd"><?= h((string)($member['first_name'] ?? '-')) ?></div>
              <div class="dt">Middle Name</div><div class="dd"><?= h((string)($member['middle_name'] ?? '-')) ?></div>
              <div class="dt">Birthday</div><div class="dd"><?= $birthday !== '' ? h($birthday) : '-' ?></div>
              <div class="dt">Sex</div><div class="dd"><?= h((string)($member['sex'] ?? '-')) ?></div>
              <div class="dt">Civil Status</div><div class="dd"><?= h((string)($member['civil_status'] ?? '-')) ?></div>
              <div class="dt">Nationality</div><div class="dd"><?= h((string)($member['nationality'] ?? '-')) ?></div>
            </div>
          </div>
        </div>

        <div class="card">
          <div class="card-head">Contact & Address</div>
          <div class="card-body">
            <div class="dl">
              <div class="dt">Email</div><div class="dd"><?= h((string)($member['email'] ?? '-')) ?></div>
              <div class="dt">Phone</div><div class="dd"><?= h((string)($member['phone'] ?? '-')) ?></div>
              <div class="dt">Member Type</div><div class="dd"><?= h($memberType) ?></div>
              <div class="dt">Address</div><div class="dd"><?= h($address) ?></div>
            </div>
          </div>
        </div>

        <div class="card donations-card">
          <div class="card-head">
            <div>Donations</div>
            <div class="donations-meta">
              Total: <strong><?= h(money($totalDonation)) ?></strong> • Records: <strong><?= (int)$totalRecords ?></strong>
              </a>
            </div>
          </div>

          <!-- ✅ only this area scrolls -->
          <div class="donations-scroll">
            <div class="table-responsive">
              <table class="table table-hover align-middle mb-0">
                <thead>
                  <tr>
                    <th class="text-center" style="width:130px;">Donation ID</th>
                    <th>Name</th>
                    <th class="text-center" style="width:140px;">Member Type</th>
                    <th>Donation Particulars</th>
                    <th class="text-end" style="width:140px;">Amount</th>
                    <th class="text-center" style="width:190px;">Date</th>
                  </tr>
                </thead>
                <tbody>
                  <?php if (!empty($donations)): ?>
                    <?php foreach ($donations as $d): ?>
                      <tr>
                        <td class="text-center fw-semibold"><?= (int)$d['donation_id'] ?></td>
                        <td><?= h(memberFullNameFromRow($d)) ?></td>
                        <td class="text-center"><?= h((string)($d['member_type'] ?? '-')) ?></td>
                        <td><?= h((string)($d['donation_particulars'] ?? '-')) ?></td>
                        <td class="text-end fw-semibold"><?= h(money((float)($d['amount'] ?? 0))) ?></td>
                        <td class="text-center"><?= h((string)($d['created_at'] ?? '-')) ?></td>
                      </tr>
                    <?php endforeach; ?>
                  <?php else: ?>
                    <tr>
                      <td colspan="6" class="text-center text-muted py-4">No donations found for this member.</td>
                    </tr>
                  <?php endif; ?>
                </tbody>
              </table>
            </div>
          </div>

        </div>
      </div>

    </div>
  </div>
</main>

<!-- Valid ID Modal (not scrollable) -->
<div class="modal fade id-modal" id="validIdModal" tabindex="-1" aria-labelledby="validIdModalLabel" aria-hidden="true">
  <div class="modal-dialog modal-xl modal-dialog-centered">
    <div class="modal-content">
      <div class="modal-header">
        <h5 class="modal-title" id="validIdModalLabel">
          <i class="fa fa-id-card me-2"></i> Uploaded Valid ID
        </h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
      </div>

      <div class="modal-body p-0">
        <iframe id="validIdFrame" class="id-frame" src=""></iframe>
      </div>

      <div class="modal-footer d-flex justify-content-between flex-wrap gap-2">
        <div class="text-muted small">If preview is blank, your browser may not support the file type.</div>
        <div class="d-flex gap-2">
          <?php if ($validIdUrl !== ''): ?>
            <a id="validIdDownload" href="<?= h($validIdUrl) ?>" class="btn btn-outline-secondary btn-sm" download>
              <i class="fa fa-download"></i> Download
            </a>
            <a id="validIdOpenNewTab" href="<?= h($validIdUrl) ?>" class="btn btn-outline-primary btn-sm" target="_blank" rel="noopener">
              <i class="fa fa-arrow-up-right-from-square"></i> Open in New Tab
            </a>
          <?php endif; ?>
          <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal">Close</button>
        </div>
      </div>
    </div>
  </div>
</div>

<!-- Bootstrap -->
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.bundle.min.js"></script>

<script>
(function(){
  const modalEl = document.getElementById('validIdModal');
  if (!modalEl) return;

  const frame = document.getElementById('validIdFrame');
  const dlBtn = document.getElementById('validIdDownload');
  const tabBtn = document.getElementById('validIdOpenNewTab');

  modalEl.addEventListener('show.bs.modal', function (event) {
    const trigger = event.relatedTarget;
    const src = trigger ? trigger.getAttribute('data-src') : '';
    if (frame) frame.src = src || '';
    if (dlBtn) dlBtn.href = src || '';
    if (tabBtn) tabBtn.href = src || '';
  });

  modalEl.addEventListener('hidden.bs.modal', function () {
    if (frame) frame.src = '';
  });
})();
</script>

<?php include __DIR__ . '/../includes/footer.php'; ?>
