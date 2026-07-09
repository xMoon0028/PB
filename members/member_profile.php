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
$statusLabel = $isActive ? 'Active' : 'Inactive';

$birthday = (string)($member['birthday'] ?? '');
if ($birthday === '0000-00-00') $birthday = '';

$createdAt = !empty($member['created_at']) ? (string)$member['created_at'] : '-';

$donations = [];
$totalDonation = 0.0;

$donSql = "
SELECT
  d.id AS donation_id,
  d.donation_particulars,
  d.amount,
  d.created_at,
  d.transaction_no,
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

function money(float $n): string {
  return '₱ ' . number_format($n, 2);
}

function niceDate(string $value): string {
  $value = trim($value);
  if ($value === '' || $value === '0000-00-00' || $value === '0000-00-00 00:00:00') return '—';
  $ts = strtotime($value);
  if (!$ts) return h($value);
  return date('M d, Y', $ts);
}

function niceDateTime(string $value): string {
  $value = trim($value);
  if ($value === '' || $value === '0000-00-00' || $value === '0000-00-00 00:00:00') return '—';
  $ts = strtotime($value);
  if (!$ts) return h($value);
  return date('M d, Y • h:i A', $ts);
}

$validIdPath = trim((string)($member['valid_id_path'] ?? ''));
$validIdUrl  = $validIdPath !== '' ? (rtrim((string)BASE_URL, '/') . '/' . ltrim($validIdPath, '/')) : '';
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

  .btn-success,
  .btn-primary {
    background: linear-gradient(135deg, var(--brand-700), var(--brand-500));
    border: 0;
    color: #fff;
  }

  .btn-success:hover,
  .btn-primary:hover {
    background: linear-gradient(135deg, var(--brand-900), var(--brand-600));
    color: #fff;
    box-shadow: 0 14px 30px rgba(22, 163, 74, .22) !important;
  }

  .btn-outline-secondary,
  .btn-outline-primary {
    border-color: var(--line-dark);
    color: var(--ink);
    background: #fff;
  }

  .btn-outline-secondary:hover,
  .btn-outline-primary:hover {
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

  .content-grid {
    margin-top: 16px;
    display: grid;
    grid-template-columns: 1fr 1fr;
    gap: 16px;
    align-items: start;
  }

  .profile-card {
    border-radius: var(--radius-xl);
    border: 1px solid rgba(226, 232, 240, .95);
    background: rgba(255, 255, 255, .94);
    box-shadow: var(--shadow-md);
    overflow: hidden;
  }

  .profile-card-head {
    padding: 17px 18px;
    border-bottom: 1px solid var(--line);
    background: linear-gradient(180deg, #fff, #f8fafc);
  }

  .profile-card-title {
    margin: 0;
    color: var(--brand-950);
    font-size: 1rem;
    font-weight: 950;
    letter-spacing: -.02em;
    display: flex;
    align-items: center;
    gap: 9px;
  }

  .profile-card-body {
    padding: 18px;
  }

  .detail-grid {
    display: grid;
    grid-template-columns: 180px 1fr;
    gap: 12px 16px;
    margin: 0;
  }

  .detail-label {
    color: var(--soft);
    font-size: .84rem;
    font-weight: 800;
  }

  .detail-value {
    margin: 0;
    color: var(--ink);
    font-weight: 850;
    word-break: break-word;
  }

  .donations-card {
    grid-column: 1 / -1;
  }

  .donations-meta {
    color: var(--soft);
    font-size: .84rem;
    font-weight: 700;
  }

  .donations-scroll {
    max-height: 520px;
    overflow: auto;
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

  .chip-gray {
    color: #475569;
    background: #f1f5f9;
    border-color: #e2e8f0;
  }

  .amount-text {
    color: var(--brand-900);
    font-weight: 950;
    white-space: nowrap;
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

  .id-modal .modal-content {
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

  .modal-footer {
    padding: 16px 22px;
    border-top: 1px solid var(--line);
    background: rgba(255, 255, 255, .96);
  }

  .id-frame {
    width: 100%;
    height: min(76vh, 760px);
    border: 0;
    display: block;
    background: #0b1220;
  }

  .text-muted {
    color: var(--soft) !important;
  }

  @media (max-width: 992px) {
    .metrics-grid {
      grid-template-columns: repeat(2, minmax(0, 1fr));
    }

    .content-grid {
      grid-template-columns: 1fr;
    }

    .detail-grid {
      grid-template-columns: 1fr;
    }
  }

  @media (max-width: 768px) {
    .page-shell {
      padding: 14px 12px 30px;
    }

    .hero-inner,
    .profile-card-body {
      padding: 16px;
    }

    .hero-actions,
    .hero-actions .btn {
      width: 100%;
    }

    .hero-actions .btn {
      justify-content: center;
    }
  }

  @media (max-width: 576px) {
    .metrics-grid {
      grid-template-columns: 1fr;
    }

    .donations-table thead th,
    .donations-table tbody td {
      font-size: .76rem;
      padding: 9px 6px;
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
                <i class="fa fa-user"></i>
                Member Profile
              </div>

              <h2 class="page-title"><?= h($fullName) ?></h2>

              <div class="page-subtitle">
                Member ID: <strong><?= (int)($member['id'] ?? $id) ?></strong>
                • Created: <strong><?= h(niceDateTime($createdAt)) ?></strong>
              </div>
            </div>

            <div class="hero-actions">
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
                 class="btn btn-success btn-sm">
                <i class="fa fa-pen"></i> Edit
              </a>

              <a href="<?= h((string)BASE_URL) ?>/members/list_members.php"
                 class="btn btn-outline-secondary btn-sm">
                <i class="fa fa-arrow-left"></i> Back
              </a>
            </div>
          </div>

          <div class="metrics-grid">
            <div class="metric-card">
              <div class="metric-label">Member Type</div>
              <div class="metric-value"><?= h($memberType) ?></div>
              <div class="metric-note">Profile category</div>
            </div>

            <div class="metric-card">
              <div class="metric-label">Status</div>
              <div class="metric-value">
                <?= $isActive
                  ? '<span class="chip chip-green"><i class="fa fa-circle-check"></i> Active</span>'
                  : '<span class="chip chip-gray"><i class="fa fa-circle-minus"></i> Inactive</span>'
                ?>
              </div>
              <div class="metric-note">Current record status</div>
            </div>

            <div class="metric-card">
              <div class="metric-label">Total Donations</div>
              <div class="metric-value"><?= h(money($totalDonation)) ?></div>
              <div class="metric-note">Lifetime total</div>
            </div>

            <div class="metric-card">
              <div class="metric-label">Donation Records</div>
              <div class="metric-value"><?= number_format((int)$totalRecords) ?></div>
              <div class="metric-note">Recorded donations</div>
            </div>
          </div>
        </div>
      </section>

      <div class="content-grid">
        <section class="profile-card">
          <div class="profile-card-head">
            <h5 class="profile-card-title">
              <i class="fa fa-id-card"></i>
              Personal Details
            </h5>
          </div>

          <div class="profile-card-body">
            <div class="detail-grid">
              <div class="detail-label">Surname</div>
              <div class="detail-value"><?= h((string)($member['last_name'] ?? '—')) ?></div>

              <div class="detail-label">First Name</div>
              <div class="detail-value"><?= h((string)($member['first_name'] ?? '—')) ?></div>

              <div class="detail-label">Middle Name</div>
              <div class="detail-value"><?= h((string)($member['middle_name'] ?? '—')) ?></div>

              <div class="detail-label">Birthday</div>
              <div class="detail-value"><?= $birthday !== '' ? h(niceDate($birthday)) : '—' ?></div>

              <div class="detail-label">Sex</div>
              <div class="detail-value"><?= h((string)($member['sex'] ?? '—')) ?></div>

              <div class="detail-label">Civil Status</div>
              <div class="detail-value"><?= h((string)($member['civil_status'] ?? '—')) ?></div>

              <div class="detail-label">Nationality</div>
              <div class="detail-value"><?= h((string)($member['nationality'] ?? '—')) ?></div>
            </div>
          </div>
        </section>

        <section class="profile-card">
          <div class="profile-card-head">
            <h5 class="profile-card-title">
              <i class="fa fa-address-book"></i>
              Contact & Address
            </h5>
          </div>

          <div class="profile-card-body">
            <div class="detail-grid">
              <div class="detail-label">Email</div>
              <div class="detail-value"><?= h((string)($member['email'] ?? '—')) ?></div>

              <div class="detail-label">Phone</div>
              <div class="detail-value"><?= h((string)($member['phone'] ?? '—')) ?></div>

              <div class="detail-label">Member Type</div>
              <div class="detail-value"><?= h($memberType) ?></div>

              <div class="detail-label">Address</div>
              <div class="detail-value"><?= h($address) ?></div>
            </div>
          </div>
        </section>

        <section class="profile-card donations-card">
          <div class="profile-card-head d-flex justify-content-between align-items-center flex-wrap gap-2">
            <h5 class="profile-card-title">
              <i class="fa fa-hand-holding-heart"></i>
              Donations
            </h5>

            <div class="donations-meta">
              Total: <strong><?= h(money($totalDonation)) ?></strong>
              • Records: <strong><?= (int)$totalRecords ?></strong>
            </div>
          </div>

          <div class="donations-scroll">
            <div class="table-responsive">
              <table class="table table-hover align-middle donations-table">
                <thead>
                  <tr>
                    <th class="text-center">Donation ID</th>
                    <th class="text-start">Transaction / OR No.</th>
                    <th class="text-start">Name</th>
                    <th class="text-center">Member Type</th>
                    <th class="text-start">Donation Particulars</th>
                    <th class="text-end">Amount</th>
                    <th class="text-center">Date</th>
                  </tr>
                </thead>

                <tbody>
                  <?php if (!empty($donations)): ?>
                    <?php foreach ($donations as $d): ?>
                      <tr>
                        <td class="text-center">
                          <span class="id-pill"><?= (int)$d['donation_id'] ?></span>
                        </td>

                        <td class="text-start">
                          <?php if (!empty($d['transaction_no'])): ?>
                            <span class="fw-bold"><?= h((string)$d['transaction_no']) ?></span>
                          <?php else: ?>
                            <span class="text-muted">N/A</span>
                          <?php endif; ?>
                        </td>

                        <td class="text-start"><?= h(memberFullNameFromRow($d)) ?></td>

                        <td class="text-center">
                          <span class="chip chip-gray"><?= h((string)($d['member_type'] ?? '—')) ?></span>
                        </td>

                        <td class="text-start"><?= h((string)($d['donation_particulars'] ?? '—')) ?></td>

                        <td class="text-end amount-text"><?= h(money((float)($d['amount'] ?? 0))) ?></td>

                        <td class="text-center"><?= h(niceDateTime((string)($d['created_at'] ?? ''))) ?></td>
                      </tr>
                    <?php endforeach; ?>
                  <?php else: ?>
                    <tr>
                      <td colspan="7">
                        <div class="empty-state">
                          <i class="fa fa-hand-holding-heart"></i>
                          <div class="fw-bold">No donations found</div>
                          <div class="small">No donations have been recorded for this member.</div>
                        </div>
                      </td>
                    </tr>
                  <?php endif; ?>
                </tbody>
              </table>
            </div>
          </div>
        </section>
      </div>

    </div>
  </div>
</main>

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

          <button type="button" class="btn btn-outline-secondary btn-sm" data-bs-dismiss="modal">
            Close
          </button>
        </div>
      </div>
    </div>
  </div>
</div>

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
