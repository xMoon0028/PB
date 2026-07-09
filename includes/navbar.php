<?php
declare(strict_types=1);

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once __DIR__ . "/../config.php";

$currentFile = basename($_SERVER['PHP_SELF'] ?? '');
if (!isset($_SESSION['user_id']) && $currentFile !== 'login.php') {
    header('Location: ' . rtrim((string)BASE_URL, '/') . '/auth/login.php');
    exit;
}

$name = (string)($_SESSION['name'] ?? 'User');
$role = (string)($_SESSION['role'] ?? '');

function e(string $v): string {
    return htmlspecialchars($v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function initials(string $name): string {
    $name = trim($name);
    if ($name === '') return 'U';

    $parts = preg_split('/\s+/u', $name) ?: [];
    $first = mb_substr((string)($parts[0] ?? 'U'), 0, 1, 'UTF-8');
    $last  = mb_substr((string)($parts[count($parts) - 1] ?? ''), 0, 1, 'UTF-8');

    $first = mb_strtoupper($first, 'UTF-8');
    $last  = mb_strtoupper($last, 'UTF-8');

    return ($last !== '' && $last !== $first) ? ($first . $last) : $first;
}

function role_label(string $role): string {
    $role = trim($role);
    if ($role === '') return 'User';
    return ucwords(str_replace('_', ' ', $role));
}

function is_active(string $path, bool $exact = true): bool {
    $uri = (string)($_SERVER['REQUEST_URI'] ?? '');
    $current = (string)parse_url($uri, PHP_URL_PATH);

    if ($current === '') return false;
    if ($path !== '' && $path[0] !== '/') $path = '/' . $path;

    if ($exact) return rtrim($current, '/') === rtrim($path, '/');
    return str_starts_with(rtrim($current, '/') . '/', rtrim($path, '/') . '/');
}

$base = rtrim((string)BASE_URL, '/');

$routes = [
    'home'      => $base . '/index.php',
    'members_individual'   => $base . '/members/list_members.php',
    'members_institution'  => $base . '/members/list_institution.php',
    'donations' => $base . '/donation/list_donation.php',
    'users'     => $base . '/admin/manage_users.php',
    'logs'      => $base . '/admin/activity_logs.php',
    'approve'   => $base . '/admin/approve_users.php',
    'profile'   => $base . '/admin/profile_page.php',
    'overall'   => $base . '/reports/overall_report.php',
    'individual_report' => $base . '/reports/individual_report.php',
    'institution_report' => $base . '/reports/institution_report.php',
    'donor'     => $base . '/reports/donor_report.php',
    'backup'    => $base . '/admin/export_database.php',
    'logout'    => $base . '/auth/logout.php',
];

$roleCanManageUsers = in_array($role, ['admin', 'executive_admin'], true);
$roleCanApprove     = ($role === 'executive_admin');

$membersActive = is_active('/members/list_members.php', true)
    || is_active('/members/list_institution.php', true);

$reportsActive = is_active('/reports/overall_report.php', true)
    || is_active('/reports/individual_report.php', true)
    || is_active('/reports/institution_report.php', true)
    || is_active('/reports/donor_report.php', true);

$logoWebPath  = $base . '/assets/images/logo.png';
$logoDiskPath = realpath(__DIR__ . '/../assets/images/logo.png');
$hasLogo      = ($logoDiskPath !== false && is_file($logoDiskPath));

$meInitials = initials($name);
?>

<style>
  :root{
    --nav-h: 70px;

    --nav-bg: rgba(255,255,255,.94);
    --nav-border: rgba(17,24,39,.08);
    --nav-text: #111827;
    --nav-muted: #6b7280;

    --green-900:#0f3d2e;
    --green-800:#14532d;
    --green-700:#166534;
    --green-600:#15803d;
    --green-500:#16a34a;
    --green-100:#dcfce7;
    --green-50:#f0fdf4;

    --black:#0b0f0c;
    --white:#ffffff;
    --shadow-sm: 0 6px 18px rgba(0,0,0,.05);
    --shadow-md: 0 14px 30px rgba(0,0,0,.08);

    --hover: rgba(22,163,74,.08);
    --active: rgba(22,163,74,.12);
    --active-border: rgba(22,163,74,.18);
  }

  .app-navbar{
    position: sticky;
    top: 0;
    z-index: 1035;
    width: 100%;
    background: var(--nav-bg);
    backdrop-filter: blur(12px);
    -webkit-backdrop-filter: blur(12px);
    border-bottom: 1px solid var(--nav-border);
    box-shadow: 0 6px 20px rgba(15,23,42,.04);
  }

  .app-navbar .nav-inner{
    width: 100%;
    min-height: var(--nav-h);
    display: flex;
    align-items: center;
    gap: 14px;
    padding: 10px 18px;
    margin: 0;
    max-width: none;
  }

  .app-navbar .brand{
    display:flex;
    align-items:center;
    gap: 12px;
    text-decoration:none;
    color: inherit;
    flex: 0 0 auto;
  }

  .app-navbar .brand-mark{
    width: 42px;
    height: 42px;
    border-radius: 14px;
    display:grid;
    place-items:center;
    background: linear-gradient(135deg, rgba(22,163,74,.18), rgba(20,83,45,.10));
    border: 1px solid rgba(22,163,74,.16);
    overflow:hidden;
    box-shadow: var(--shadow-sm);
  }

  .app-navbar .brand-mark img{
    width:100%;
    height:100%;
    object-fit:contain;
    padding: 6px;
    display:block;
  }

  .app-navbar .brand-fallback{
    display:none;
    color: var(--green-700);
    font-size: 1rem;
  }

  .app-navbar .brand-mark.no-logo img{ display:none; }
  .app-navbar .brand-mark.no-logo .brand-fallback{ display:block; }

  .app-navbar .brand-title{
    font-weight: 900;
    color: var(--green-900);
    line-height: 1.05;
    letter-spacing: -.02em;
  }

  .app-navbar .brand-subtitle{
    font-size: .75rem;
    color: var(--nav-muted);
    line-height: 1.1;
  }

  .app-navbar .nav-links{
    display:flex;
    align-items:center;
    gap: 6px;
    flex: 1 1 auto;
    min-width: 0;
    margin-left: 8px;
  }

  .app-navbar a.nav-a,
  .app-navbar button.nav-a{
    display:flex;
    align-items:center;
    gap: 8px;
    padding: 9px 12px;
    border-radius: 12px;
    text-decoration:none;
    color: var(--nav-text);
    font-size: .92rem;
    font-weight: 700;
    white-space: nowrap;
    border: 1px solid transparent;
    background: transparent;
    cursor: pointer;
    transition: all .18s ease;
  }

  .app-navbar a.nav-a:hover,
  .app-navbar button.nav-a:hover{
    background: var(--hover);
    border-color: rgba(22,163,74,.12);
    color: var(--green-800);
  }

  .app-navbar a.nav-a.active,
  .app-navbar button.nav-a.active{
    background: var(--active);
    border-color: var(--active-border);
    color: var(--green-800);
    font-weight: 800;
  }

  .app-navbar .nav-a i{
    width: 18px;
    text-align:center;
  }

  .app-navbar .dropdown{
    position: relative;
  }

  .app-navbar .dropdown-menu{
    position:absolute;
    top: calc(100% + 10px);
    left: 0;
    min-width: 240px;
    background: rgba(255,255,255,.98);
    border: 1px solid rgba(17,24,39,.08);
    border-radius: 14px;
    padding: 8px;
    display:none;
    box-shadow: var(--shadow-md);
  }

  .app-navbar .dropdown-menu.show{
    display:block;
  }

  .app-navbar .dropdown-menu a{
    display:flex;
    align-items:center;
    gap: 8px;
    padding: 10px 12px;
    border-radius: 10px;
    text-decoration:none;
    color: var(--nav-text);
    font-weight: 700;
    transition: all .18s ease;
  }

  .app-navbar .dropdown-menu a:hover{
    background: var(--hover);
    color: var(--green-800);
  }

  .app-navbar .dropdown-menu a.active{
    background: var(--active);
    color: var(--green-800);
    border: 1px solid var(--active-border);
  }

  .app-navbar .nav-right{
    margin-left: auto;
    display:flex;
    align-items:center;
    gap: 10px;
    flex: 0 0 auto;
  }

  .app-navbar .user-chip{
    display:flex;
    align-items:center;
    gap: 10px;
    padding: 6px 10px 6px 6px;
    border-radius: 999px;
    background: rgba(17,24,39,.04);
    border: 1px solid rgba(17,24,39,.08);
    text-decoration:none;
    color: inherit;
    max-width: 360px;
    transition: all .18s ease;
  }

  .app-navbar .user-chip:hover{
    background: var(--hover);
    border-color: rgba(22,163,74,.18);
  }

  .app-navbar .avatar{
    width: 36px;
    height: 36px;
    border-radius: 999px;
    display:grid;
    place-items:center;
    background: linear-gradient(135deg, rgba(22,163,74,.14), rgba(20,83,45,.10));
    border: 1px solid rgba(22,163,74,.16);
    color: var(--green-800);
    font-weight: 900;
    font-size: .85rem;
    flex: 0 0 auto;
  }

  .app-navbar .user-meta{
    min-width: 0;
  }

  .app-navbar .user-name{
    font-weight: 900;
    font-size: .9rem;
    line-height: 1.05;
    overflow:hidden;
    text-overflow: ellipsis;
    white-space: nowrap;
    max-width: 240px;
    color: var(--nav-text);
  }

  .app-navbar .user-role{
    font-size: .77rem;
    color: var(--nav-muted);
    line-height: 1.1;
    text-transform: capitalize;
  }

  .app-navbar .logout-btn{
    border-radius: 12px;
    border: 1px solid rgba(17,24,39,.10);
    background: #fff;
    color: var(--nav-text);
    width: 42px;
    height: 42px;
    display:grid;
    place-items:center;
    text-decoration:none;
    transition: all .18s ease;
  }

  .app-navbar .logout-btn:hover{
    background: var(--black);
    color: var(--white);
    border-color: var(--black);
  }

  .app-navbar .hamburger{
    display: none !important;
    align-items: center;
    justify-content: center;
    width: 42px;
    height: 42px;
    border-radius: 12px;
    border: 1px solid rgba(17,24,39,.10);
    background: #fff;
    color: var(--nav-text);
  }

  .app-navbar .hamburger:hover{
    background: var(--hover);
    color: var(--green-800);
    border-color: rgba(22,163,74,.18);
  }

  .app-navbar .mobile-menu{
    display:none;
    flex-direction: column;
    gap: 6px;
    padding: 12px 16px 16px;
    border-top: 1px solid rgba(17,24,39,.08);
    background: rgba(255,255,255,.98);
  }

  .app-navbar .mobile-menu.show{
    display:flex;
  }

  .app-navbar .mobile-section{
    border-top:1px solid rgba(17,24,39,.08);
    padding-top:10px;
    margin-top:6px;
  }

  .app-navbar .mobile-section-title{
    font-weight:900;
    font-size:.86rem;
    color: var(--green-900);
    margin-bottom:6px;
    display:flex;
    align-items:center;
    gap:8px;
  }

  @media (max-width: 991.98px){
    .app-navbar .nav-links{ display:none !important; }
    .app-navbar .hamburger{ display:inline-flex !important; }
    .app-navbar .user-meta{ display:none; }
    .app-navbar .nav-inner{
      padding: 10px 14px;
    }
  }

  .app-navbar .brand{
    display:flex;
    align-items:center;
    gap:14px;
    text-decoration:none;
    color:inherit;
}

.app-navbar .brand img{
    width:48px;
    height:48px;
    object-fit:contain;
    flex-shrink:0;
}
</style>

<header class="app-navbar" aria-label="Top navigation">
  <div class="nav-inner">

    <button class="hamburger" type="button" id="menuBtn" aria-label="Open menu">
      <i class="fa-solid fa-bars"></i>
    </button>

<a class="brand" href="<?= e($routes['home']) ?>">
    <img
        src="<?= e($base . '/assets/images/logo.png') ?>"
        alt="PB System Logo"
        style="width:48px;height:48px;object-fit:contain;"
    >

    <div class="d-flex flex-column lh-sm">
        <span class="brand-title">PB System</span>
        <small class="brand-subtitle">Member Management</small>
    </div>
</a>

      <div class="d-flex flex-column lh-sm">
        <span class="brand-title">PB System</span>
        <small class="brand-subtitle">Member Management</small>
      </div>
    </a>

    <nav class="nav-links" aria-label="Main navigation">
      <div class="dropdown">
        <button type="button"
                class="nav-a <?= $membersActive ? 'active' : '' ?>"
                id="membersBtn"
                aria-expanded="<?= $membersActive ? 'true' : 'false' ?>"
                aria-controls="membersMenu">
          <i class="fa-solid fa-users"></i> Members
          <i class="fa-solid fa-chevron-down" aria-hidden="true" style="font-size:.78rem;"></i>
        </button>

        <div class="dropdown-menu <?= $membersActive ? 'show' : '' ?>" id="membersMenu" role="menu">
          <a class="<?= is_active('/members/list_members.php', true) ? 'active' : '' ?>" href="<?= e($routes['members_individual']) ?>">
            <i class="fa-solid fa-user"></i> Individual Members
          </a>
          <a class="<?= is_active('/members/list_institution.php', true) ? 'active' : '' ?>" href="<?= e($routes['members_institution']) ?>">
            <i class="fa-solid fa-building"></i> Institution Members
          </a>
        </div>
      </div>

      <a class="nav-a <?= is_active('/donation/list_donation.php', true) ? 'active' : '' ?>" href="<?= e($routes['donations']) ?>">
        <i class="fa-solid fa-peso-sign"></i> Donations
      </a>

      <?php if ($roleCanManageUsers): ?>
        <a class="nav-a <?= is_active('/admin/manage_users.php', true) ? 'active' : '' ?>" href="<?= e($routes['users']) ?>">
          <i class="fa-solid fa-user-check"></i> Users
        </a>

        <a class="nav-a <?= is_active('/admin/activity_logs.php', true) ? 'active' : '' ?>" href="<?= e($routes['logs']) ?>">
          <i class="fa-solid fa-clipboard-list"></i> Logs
        </a>
      <?php endif; ?>

      <?php if ($roleCanApprove): ?>
        <a class="nav-a <?= is_active('/admin/approve_users.php', true) ? 'active' : '' ?>" href="<?= e($routes['approve']) ?>">
          <i class="fa-solid fa-user-clock"></i> Approvals
        </a>
      <?php endif; ?>

      <div class="dropdown">
        <button type="button"
                class="nav-a <?= $reportsActive ? 'active' : '' ?>"
                id="reportBtn"
                aria-expanded="<?= $reportsActive ? 'true' : 'false' ?>"
                aria-controls="reportMenu">
          <i class="fa-solid fa-file-lines"></i> Reports
          <i class="fa-solid fa-chevron-down" aria-hidden="true" style="font-size:.78rem;"></i>
        </button>

        <div class="dropdown-menu <?= $reportsActive ? 'show' : '' ?>" id="reportMenu" role="menu">
          <a class="<?= is_active('/reports/overall_report.php', true) ? 'active' : '' ?>" href="<?= e($routes['overall']) ?>">
            <i class="fa-solid fa-chart-line"></i> Overall Report
          </a>
          <a class="<?= is_active('/reports/individual_report.php', true) ? 'active' : '' ?>" href="<?= e($routes['individual_report']) ?>">
            <i class="fa-solid fa-user"></i> Individual Report
          </a>
          <a class="<?= is_active('/reports/institution_report.php', true) ? 'active' : '' ?>" href="<?= e($routes['institution_report']) ?>">
            <i class="fa-solid fa-building"></i> Institution Report
          </a>
          <a class="<?= is_active('/reports/donor_report.php', true) ? 'active' : '' ?>" href="<?= e($routes['donor']) ?>">
            <i class="fa-solid fa-hand-holding-heart"></i> Donor Report
          </a>
        </div>
      </div>

      <?php if ($roleCanManageUsers): ?>
        <a class="nav-a <?= is_active('/admin/export_database.php', true) ? 'active' : '' ?>" href="<?= e($routes['backup']) ?>" onclick="return confirm('Download a full database backup now?');">
          <i class="fa-solid fa-database"></i> Backup Database
        </a>
      <?php endif; ?>
    </nav>

    <div class="nav-right">
      <a class="user-chip" href="<?= e($routes['profile']) ?>" aria-label="Open profile">
        <div class="avatar" title="<?= e($name) ?>"><?= e($meInitials) ?></div>
        <div class="user-meta">
          <div class="user-name"><?= e($name) ?></div>
          <div class="user-role"><?= e(role_label($role)) ?></div>
        </div>
      </a>

      <a class="logout-btn" href="<?= e($routes['logout']) ?>" aria-label="Logout">
        <i class="fa-solid fa-right-from-bracket"></i>
      </a>
    </div>

  </div>

  <div class="mobile-menu" id="mobileMenu" aria-label="Mobile menu">
    <div class="mobile-section" style="border-top:0; padding-top:0; margin-top:0;">
      <div class="mobile-section-title">
        <i class="fa-solid fa-users"></i> Members
      </div>
      <a class="nav-a <?= is_active('/members/list_members.php', true) ? 'active' : '' ?>" href="<?= e($routes['members_individual']) ?>">
        <i class="fa-solid fa-user"></i> Individual Members
      </a>
      <a class="nav-a <?= is_active('/members/list_institution.php', true) ? 'active' : '' ?>" href="<?= e($routes['members_institution']) ?>">
        <i class="fa-solid fa-building"></i> Institution Members
      </a>
    </div>

    <a class="nav-a <?= is_active('/donation/list_donation.php', true) ? 'active' : '' ?>" href="<?= e($routes['donations']) ?>">
      <i class="fa-solid fa-peso-sign"></i> Donations
    </a>

    <?php if ($roleCanManageUsers): ?>
      <a class="nav-a <?= is_active('/admin/manage_users.php', true) ? 'active' : '' ?>" href="<?= e($routes['users']) ?>">
        <i class="fa-solid fa-user-check"></i> Users
      </a>

      <a class="nav-a <?= is_active('/admin/activity_logs.php', true) ? 'active' : '' ?>" href="<?= e($routes['logs']) ?>">
        <i class="fa-solid fa-clipboard-list"></i> Logs
      </a>
    <?php endif; ?>

    <?php if ($roleCanApprove): ?>
      <a class="nav-a <?= is_active('/admin/approve_users.php', true) ? 'active' : '' ?>" href="<?= e($routes['approve']) ?>">
        <i class="fa-solid fa-user-clock"></i> Approvals
      </a>
    <?php endif; ?>

    <div class="mobile-section">
      <div class="mobile-section-title">
        <i class="fa-solid fa-file-lines"></i> Reports
      </div>
      <a class="nav-a <?= is_active('/reports/overall_report.php', true) ? 'active' : '' ?>" href="<?= e($routes['overall']) ?>">
        <i class="fa-solid fa-chart-line"></i> Overall Report
      </a>
      <a class="nav-a <?= is_active('/reports/individual_report.php', true) ? 'active' : '' ?>" href="<?= e($routes['individual_report']) ?>">
        <i class="fa-solid fa-user"></i> Individual Report
      </a>
      <a class="nav-a <?= is_active('/reports/institution_report.php', true) ? 'active' : '' ?>" href="<?= e($routes['institution_report']) ?>">
        <i class="fa-solid fa-building"></i> Institution Report
      </a>
      <a class="nav-a <?= is_active('/reports/donor_report.php', true) ? 'active' : '' ?>" href="<?= e($routes['donor']) ?>">
        <i class="fa-solid fa-hand-holding-heart"></i> Donor Report
      </a>
    </div>

    <?php if ($roleCanManageUsers): ?>
      <a class="nav-a <?= is_active('/admin/export_database.php', true) ? 'active' : '' ?>" href="<?= e($routes['backup']) ?>" onclick="return confirm('Download a full database backup now?');">
        <i class="fa-solid fa-database"></i> Backup Database
      </a>
    <?php endif; ?>
  </div>
</header>

<script>
(function () {
  const menuBtn = document.getElementById('menuBtn');
  const mobileMenu = document.getElementById('mobileMenu');

  const membersBtn = document.getElementById('membersBtn');
  const membersMenu = document.getElementById('membersMenu');

  const reportBtn = document.getElementById('reportBtn');
  const reportMenu = document.getElementById('reportMenu');

  function closeMobile(){
    mobileMenu?.classList.remove('show');
  }

  function closeMembers(){
    if (!membersMenu || !membersBtn) return;
    membersMenu.classList.remove('show');
    membersBtn.setAttribute('aria-expanded', 'false');
  }

  function closeReports(){
    if (!reportMenu || !reportBtn) return;
    reportMenu.classList.remove('show');
    reportBtn.setAttribute('aria-expanded', 'false');
  }

  menuBtn?.addEventListener('click', function (e) {
    e.stopPropagation();
    mobileMenu?.classList.toggle('show');
    closeMembers();
    closeReports();
  });

  membersBtn?.addEventListener('click', function (e) {
    e.stopPropagation();
    const isOpen = membersMenu.classList.toggle('show');
    membersBtn.setAttribute('aria-expanded', isOpen ? 'true' : 'false');
    closeReports();
  });

  membersMenu?.addEventListener('click', function (e) {
    e.stopPropagation();
  });

  reportBtn?.addEventListener('click', function (e) {
    e.stopPropagation();
    const isOpen = reportMenu.classList.toggle('show');
    reportBtn.setAttribute('aria-expanded', isOpen ? 'true' : 'false');
    closeMembers();
  });

  reportMenu?.addEventListener('click', function (e) {
    e.stopPropagation();
  });

  mobileMenu?.addEventListener('click', function (e) {
    e.stopPropagation();
  });

  document.addEventListener('click', function () {
    closeMobile();
    closeMembers();
    closeReports();
  });

  document.addEventListener('keydown', function (e) {
    if (e.key === 'Escape') {
      closeMobile();
      closeMembers();
      closeReports();
    }
  });
})();
</script>