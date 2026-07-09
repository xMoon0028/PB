<?php
ini_set('display_errors', '1');
ini_set('display_startup_errors', '1');
error_reporting(E_ALL);

session_start();
require_once __DIR__ . "/../config.php";
checkLogin();

if (!isset($_SESSION['role'])) {
    header("Location: " . BASE_URL . "/auth/login.php");
    exit();
}

function h($v): string {
    return htmlspecialchars((string)($v ?? ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function fetchDistinct(mysqli $conn, string $field, array $where = [], array $params = [], string $types = ""): array {
    $allowed = ['province', 'city', 'barangay'];
    if (!in_array($field, $allowed, true)) return [];

    $sql = "SELECT DISTINCT $field AS v FROM members WHERE $field IS NOT NULL AND $field <> ''";
    if ($where) $sql .= " AND " . implode(" AND ", $where);
    $sql .= " ORDER BY $field ASC";

    $stmt = $conn->prepare($sql);
    if (!$stmt) return [];

    if (!empty($params)) $stmt->bind_param($types, ...$params);
    $stmt->execute();

    $res = $stmt->get_result();
    $out = [];

    while ($r = $res->fetch_assoc()) $out[] = $r['v'];

    $stmt->close();
    return $out;
}

function clampInt($v, $min, $max, $default) {
    $v = filter_var($v, FILTER_VALIDATE_INT);
    if ($v === false) return $default;
    return max($min, min($max, $v));
}

function safeDash($v) {
    $v = trim((string)($v ?? ''));
    return $v !== '' ? h($v) : '—';
}

function formatDateNice($dateStr) {
    $dateStr = trim((string)($dateStr ?? ''));
    if ($dateStr === '' || $dateStr === '0000-00-00') return '—';

    $ts = strtotime($dateStr);
    if (!$ts) return h($dateStr);

    return date('M d, Y', $ts);
}

$MEMBER_TYPES = ["Institution"];

$VICARIATE_PARISHES = [
    "VICARIATE I" => [
        "ST. FRANCIS XAVIER PARISH, Nasugbu",
        "PAROKYA NG STO. DOMINGO DE SILOS, Calatagan",
        "PAROKYA NI SAN JUAN BAUTISTA, Lian",
        "PARROQUIA DE SAN VICENTE FERRER, Tuy",
        "PARISH OF NUESTRA SEÑORA DE LA PAZ Y BUEN VIAJE, Wawa",
    ],
    "VICARIATE II" => [
        "IMMACULATE CONCEPTION PARISH, Balayan",
        "ST. RAPHAEL THE ARCHANGEL PARISH, Calaca",
        "ST. GABRIEL (QUASI PARISH)",
        "PARISH OF THE VISITATION OF THE BLESSED VIRGIN MARY, Payapa",
        "ST. ANTHONY OF PADUA PARISH, Kaylaway",
    ],
    "VICARIATE III" => [
        "SAN NICOLAS DE TOLENTINO PARISH, San Nicolas",
        "PARISH OF OUR LADY OF MIRACULOUS MEDAL, Subic",
        "PARISH OF OUR MOTHER OF PERPETUAL HELP, Agoncillo",
        "SAN ROQUE PARISH, Lemery",
        "PARISH OF MAHAL NA POON NG BANAL NA KRUS, Matingain",
    ],
    "VICARIATE IV" => [
        "MINOR BASILICA AND PARISH OF ST. MARTIN OF TOURS, Taal",
        "SAN ISIDRO LABRADOR PARISH, San Luis",
        "INVENCION DE LA STA. CRUZ PARISH, Alitagtag",
        "PARISH AND ARCHDIOCESAN SHRINE OF SAN ISIDRO LABRADOR, Cuenca",
        "PARISH OF ST. THERESE OF THE CHILD JESUS AND OF THE HOLY FACE, Sta. Teresita",
        "SHRINE OF OUR LADY OF CAYSASAY, Labac,Taal",
    ],
    "VICARIATE V" => [
        "ST. FRANCIS OF PAOLA PARISH, Mabini",
        "PARROQUIA DE SAN ROQUE, Tingloy",
        "HOLY FAMILY PARISH, Bolo",
    ],
    "VICARIATE VI" => [
        "IMMACULATE CONCEPTION PARISH, Bauan",
        "OUR MOTHER OF PERPETUAL HELP, Aplaya",
        "ST. MARY MAGDALENE PARISH, Bayanan",
        "PARISH OF SAN PASCUAL BAYLON, San Pascual",
    ],
    "VICARIATE VII" => [
        "MINOR BASILICA AND PARISH OF THE IMMACULATE CONCEPTION, Batangas City",
        "PARISH OF ST. MARY EUPHRASIA, Kumintang",
        "PARISH OF THE MOST HOLY TRINITY, Pallocan",
        "STA. RITA PARISH, Bolbok",
        "SAN ISIDRO LABRADOR PARISH, San Isidro, Bats.",
    ],
    "VICARIATE VIII" => [
        "PARISH OF SAN LORENZO RUIZ, Dagatan",
        "NUESTRA SENORA DE LA MERCED PARISH, Taysan",
        "ST. MICHAEL THE ARCHANGEL PARISH, Ilijan",
        "ST. PAUL THE APOSTLE PARISH, Isla Verde",
        "ST. MICHAEL THE ARCHANGEL PARISH, Lobo",
    ],
    "VICARIATE IX" => [
        "OUR LADY OF THE ROSARY PARISH, Rosario",
        "PARROQUIA DE LA SAGRADA FAMILIA, Alupay",
        "SAN JUAN NEPOMUCENO PARISH, San Juan",
        "MOST HOLY ROSARY PARISH, Padre Garcia",
    ],
    "VICARIATE X" => [
        "ST. JOSEPH THE PATRIARCH PARISH, San Jose",
        "PARISH OF ST. JAMES THE GREATER, Ibaan",
        "PARISH OF ST. ANTHONY OF PADUA, Bolbok",
        "OUR LADY OF PEACE AND GOOD VOYAGE PARISH - Lodlod",
    ],
    "VICARIATE XI" => [
        "PARROQUIA DE STO. NINO, Pinagtungulan",
        "IMMACULATE CONCEPTION PARISH, M. Kahoy",
        "DIVINA PASTORA PARISH, Tambo",
        "ST. VINCENT FERRER PARISH, Banay-Banay",
        "PARROQUIA DE NUESTRA SEÑORA DE LA PAZ DE BALETE, Balete",
    ],
    "VICARIATE XII" => [
        "METROPOLITAN CATHEDRAL AND PARISH OF SAN SEBASTIAN, Lipa",
        "PARISH OF MARY MEDIATRIX OF ALL GRACE, Antiplo del Norte",
        "PARISH OF STO. NINO, Marawoy",
        "PARISH OF ST. THERESE OF THE CHILD JESUS, Talisay",
        "SAN ISIDRO LABRADOR PARISH, San Isidro, Lipa",
        "PARISH OF ST. JOSEPH THE WORKER, Inosloban, Lipa",
    ],
    "VICARIATE XIII" => [
        "IMMACULATE CONCEPTION PARISH, Malvar",
        "PARISH OF NUESTRA SENORA DE LA SOLEDAD, Darasa",
        "ST. JOHN THE EVANGELIST PARISH, Tanauan",
        "ST. THOMAS AQUINAS PARISH, Sto. Tomas",
        "PARISH OF STA. CLARA, Sta. Clara",
        "PARISH AND NATIONAL SHRINE OF ST. PADRE PIO, Sto. Tomas",
    ],
    "VICARIATE XIV" => [
        "PARISH OF ST. AUGUSTINE, Santor",
        "QUEEN OF ALL SAINTS PARISH, Balele",
        "PARISH OF THE HOLY FAMILY, Luyos",
        "SAN GUILLERMO PARISH, Talisay",
        "IMMACULATE CONCEPTION PARISH, Laurel",
    ],
];

$filter_by      = $_GET['filter_by'] ?? '';
$filter_value   = trim($_GET['filter_value'] ?? '');
$birthday_month = (isset($_GET['birthday_month']) && $_GET['birthday_month'] !== '') ? (int)$_GET['birthday_month'] : '';

$province       = trim($_GET['province'] ?? '');
$city           = trim($_GET['city'] ?? '');
$barangay       = trim($_GET['barangay'] ?? '');
$country        = trim($_GET['country'] ?? '');
$civil_status   = trim($_GET['civil_status'] ?? '');
$sex            = trim($_GET['sex'] ?? '');
$status         = trim($_GET['status'] ?? '');
$vicariate_filter = trim($_GET['vicariate_filter'] ?? '');

$page     = clampInt($_GET['page'] ?? 1, 1, 1000000, 1);
$per_page = 50;
$offset   = ($page - 1) * $per_page;

$months = [
    1=>"January", 2=>"February", 3=>"March", 4=>"April", 5=>"May", 6=>"June",
    7=>"July", 8=>"August", 9=>"September", 10=>"October", 11=>"November", 12=>"December"
];

$where  = [];
$params = [];
$types  = "";

// Always show Institution members only on this page.
$where[] = "m.member_type = 'Institution'";

if ($status !== '') {
    $where[] = "m.status = ?";
    $types .= "s";
    $params[] = $status;
}

if ($filter_by !== '') {
    if ($filter_by === 'birthday_month' && $birthday_month) {
        $where[] = "MONTH(m.birthday) = ?";
        $types .= "i";
        $params[] = $birthday_month;
    }

    if ($filter_by === 'address') {
        if ($province !== '') {
            $where[] = "m.province = ?";
            $types .= "s";
            $params[] = $province;
        }

        if ($city !== '') {
            $where[] = "m.city = ?";
            $types .= "s";
            $params[] = $city;
        }

        if ($barangay !== '') {
            $where[] = "m.barangay = ?";
            $types .= "s";
            $params[] = $barangay;
        }

        if ($country !== '') {
            $where[] = "m.country = ?";
            $types .= "s";
            $params[] = $country;
        }
    }

    if ($filter_by === 'civil_status' && $civil_status !== '') {
        $where[] = "m.civil_status = ?";
        $types .= "s";
        $params[] = $civil_status;
    }

    if ($filter_by === 'sex' && $sex !== '') {
        $where[] = "m.sex = ?";
        $types .= "s";
        $params[] = $sex;
    }

    if ($filter_by === 'vicariate' && $filter_value !== '') {
        $where[] = "m.vicariate = ?";
        $types .= "s";
        $params[] = $filter_value;
    }

    if ($filter_by === 'parish') {
        if ($vicariate_filter !== '') {
            $where[] = "m.vicariate = ?";
            $types .= "s";
            $params[] = $vicariate_filter;
        }

        if ($filter_value !== '') {
            $where[] = "m.parish = ?";
            $types .= "s";
            $params[] = $filter_value;
        }
    }

    $textFields = [
        'institution_name' => 'm.institution_name',
        'last_name'        => 'm.last_name',
        'first_name'       => 'm.first_name',
        'middle_name'      => 'm.middle_name',
        'email'            => 'm.email',
        'phone'            => 'm.phone',
        'nationality'      => 'm.nationality',
    ];

    if (isset($textFields[$filter_by]) && $filter_value !== '') {
        $where[] = "{$textFields[$filter_by]} LIKE ?";
        $types .= "s";
        $params[] = "%{$filter_value}%";
    }
}

$whereSql = $where ? "WHERE " . implode(" AND ", $where) : "";

$countSql = "SELECT COUNT(*) AS total FROM members m $whereSql";
$countStmt = $conn->prepare($countSql);
if (!$countStmt) die("Prepare failed (count): " . $conn->error);

if (!empty($params)) $countStmt->bind_param($types, ...$params);
$countStmt->execute();

$countRes = $countStmt->get_result();
$totalRows = (int)($countRes->fetch_assoc()['total'] ?? 0);
$countStmt->close();

$totalPages = max(1, (int)ceil($totalRows / $per_page));

if ($page > $totalPages) {
    $page = $totalPages;
    $offset = ($page - 1) * $per_page;
}

$statsSql = "
SELECT
  SUM(CASE WHEN m.status='active' THEN 1 ELSE 0 END) AS active_count,
  SUM(CASE WHEN m.status='inactive' THEN 1 ELSE 0 END) AS inactive_count
FROM members m
$whereSql
";

$statsStmt = $conn->prepare($statsSql);
if (!$statsStmt) die("Prepare failed (stats): " . $conn->error);

if (!empty($params)) $statsStmt->bind_param($types, ...$params);
$statsStmt->execute();

$statsRes = $statsStmt->get_result();
$statsRow = $statsRes->fetch_assoc() ?: [];

$statsActive = (int)($statsRow['active_count'] ?? 0);
$statsInactive = (int)($statsRow['inactive_count'] ?? 0);
$statsStmt->close();

$query = "
SELECT
  m.id,
  m.member_type,
  m.institution_name,
  m.last_name,
  m.first_name,
  m.middle_name,
  m.email,
  m.phone,
  m.birthday,
  m.sex,
  m.civil_status,
  m.nationality,
  m.province,
  m.city,
  m.barangay,
  m.country,
  m.vicariate,
  m.parish,
  m.status
FROM members m
$whereSql
ORDER BY m.id DESC
LIMIT ? OFFSET ?
";

$stmt = $conn->prepare($query);
if (!$stmt) die("Prepare failed: " . $conn->error);

$typesWithLimit = $types . "ii";
$paramsWithLimit = $params;
$paramsWithLimit[] = $per_page;
$paramsWithLimit[] = $offset;

$stmt->bind_param($typesWithLimit, ...$paramsWithLimit);
$stmt->execute();

$result = $stmt->get_result();

$provinces = fetchDistinct($conn, "province");

$cities = [];
if ($province !== '') {
    $cities = fetchDistinct($conn, "city", ["province = ?"], [$province], "s");
}

$barangays = [];
if ($province !== '' && $city !== '') {
    $barangays = fetchDistinct($conn, "barangay", ["province = ?", "city = ?"], [$province, $city], "ss");
}

$resetUrl = h(basename($_SERVER['PHP_SELF']));

$hasFilters =
    $filter_by !== '' ||
    $filter_value !== '' ||
    $vicariate_filter !== '' ||
    !empty($birthday_month) ||
    $province !== '' ||
    $city !== '' ||
    $barangay !== '' ||
    $country !== '' ||
    $civil_status !== '' ||
    $sex !== '' ||
    $status !== '' ||
    ($page !== 1);

$qs = $_GET;
$qs['per_page'] = 50;
unset($qs['page']);
$baseQueryString = http_build_query($qs);

function pageUrl($p, $baseQueryString) {
    $p = max(1, (int)$p);
    $join = $baseQueryString ? "&" : "";
    return h(basename($_SERVER['PHP_SELF']) . "?" . $baseQueryString . $join . "page=" . $p);
}

$rangeFrom = $totalRows ? ($offset + 1) : 0;
$rangeTo   = min($offset + $per_page, $totalRows);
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
    --danger: #dc2626;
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
    justify-content: center;
    gap: 8px;
    white-space: nowrap;
    transition: transform .16s ease, box-shadow .16s ease, background .16s ease, border-color .16s ease;
    box-shadow: none !important;
  }

  .btn:hover { transform: translateY(-1px); }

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

  .panel-body { padding: 18px; }

  .field { min-width: 0; }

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

  textarea.form-control { height: auto; }

  .filter-toolbar-actions,
  .filter-actions,
  .toolbar {
    display: flex;
    gap: 10px;
    flex-wrap: wrap;
    align-items: center;
  }

  .toolbar {
    gap: 12px;
    justify-content: space-between;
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

  .search-wrap input { padding-left: 42px; }

  .small-note {
    color: var(--soft);
    font-size: .84rem;
    font-weight: 700;
  }

  .filter-drawer-backdrop {
    position: fixed;
    inset: 0;
    z-index: 1040;
    background: rgba(15, 23, 42, .38);
    opacity: 0;
    pointer-events: none;
    transition: opacity .18s ease;
  }

  .filter-drawer-backdrop.show {
    opacity: 1;
    pointer-events: auto;
  }

  .filter-drawer {
    position: fixed;
    top: 0;
    right: 0;
    z-index: 1050;
    width: min(460px, 94vw);
    height: 100vh;
    background: #fff;
    border-left: 1px solid var(--line);
    box-shadow: -24px 0 60px rgba(15, 23, 42, .18);
    transform: translateX(105%);
    transition: transform .22s ease;
    display: flex;
    flex-direction: column;
  }

  .filter-drawer.show { transform: translateX(0); }

  .filter-drawer-header {
    padding: 18px;
    border-bottom: 1px solid var(--line);
    background: linear-gradient(180deg, #fff, #f8fafc);
    display: flex;
    justify-content: space-between;
    gap: 12px;
    align-items: flex-start;
  }

  .filter-drawer-title {
    margin: 0;
    color: var(--brand-950);
    font-weight: 950;
    display: flex;
    align-items: center;
    gap: 9px;
  }

  .filter-drawer-body {
    padding: 18px;
    overflow-y: auto;
  }

  .drawer-filter-row {
    display: grid;
    grid-template-columns: 1fr;
    gap: 14px;
  }

  .drawer-actions { display: grid; grid-template-columns: 1fr; }

  body.filter-open { overflow: hidden; }

  .table-card {
    margin-top: 16px;
    overflow: hidden;
    border-radius: var(--radius-xl);
    border: 1px solid rgba(226, 232, 240, .95);
    background: var(--card);
    box-shadow: var(--shadow-md);
  }

  .table-responsive {
    width: 100%;
    max-height: none !important;
    overflow-x: auto !important;
    overflow-y: visible !important;
    -webkit-overflow-scrolling: touch;
  }

  .members-table {
    width: 100%;
    min-width: 1180px;
    margin: 0;
    table-layout: fixed;
  }

  .members-table thead th {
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
    white-space: normal !important;
    overflow-wrap: anywhere;
  }

  .members-table tbody td {
    padding: 13px;
    border-color: rgba(226, 232, 240, .9);
    vertical-align: top;
    font-size: .91rem;
    white-space: normal !important;
    overflow-wrap: anywhere;
    word-break: break-word;
  }

  .members-table th:nth-child(1), .members-table td:nth-child(1) { width: 80px; }
  .members-table th:nth-child(2), .members-table td:nth-child(2) { width: 235px; }
  .members-table th:nth-child(3), .members-table td:nth-child(3) { width: 225px; }
  .members-table th:nth-child(4), .members-table td:nth-child(4) { width: 170px; }
  .members-table th:nth-child(5), .members-table td:nth-child(5) { width: 210px; }
  .members-table th:nth-child(6), .members-table td:nth-child(6) { width: 190px; }
  .members-table th:nth-child(7), .members-table td:nth-child(7) { width: 120px; }
  .members-table th:nth-child(8), .members-table td:nth-child(8) { width: 130px; }

  .members-table tbody tr { transition: background .14s ease; }
  .members-table tbody tr:nth-child(even) { background: #fbfdff; }
  .members-table tbody tr:hover { background: var(--brand-50); }

  .id-pill {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    min-width: 58px;
    min-height: 34px;
    padding: 0 10px;
    border-radius: 999px;
    background: #f1f5f9;
    border: 1px solid var(--line);
    color: var(--ink);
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
    font-weight: 900;
    white-space: normal !important;
    overflow-wrap: anywhere;
    word-break: break-word;
  }

  .stack .sub {
    color: var(--soft);
    font-size: .79rem;
    font-weight: 650;
    white-space: normal !important;
    overflow-wrap: anywhere;
    word-break: break-word;
  }

  .truncate,
  .allow-wrap {
    white-space: normal !important;
    overflow-wrap: anywhere;
    word-break: break-word;
  }

  .chip {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: 6px;
    min-height: 30px;
    max-width: 100%;
    padding: .35rem .72rem;
    border-radius: 999px;
    font-size: .74rem;
    font-weight: 900;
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

  .actions-col {
    display: flex;
    flex-direction: column;
    gap: 6px;
    white-space: normal;
  }

  .action-btn {
    width: 100%;
    min-height: 34px;
    padding: 0 10px;
    border-radius: 12px;
    font-size: .82rem;
    margin: 0;
    justify-content: center;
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

  .pagination-wrap {
    margin-top: 16px;
    display: flex;
    justify-content: space-between;
    gap: 12px;
    align-items: center;
    flex-wrap: wrap;
  }

  .pagination .page-link {
    margin: 0 2px;
    border-radius: 12px;
    color: var(--brand-900);
    border-color: var(--line);
    font-weight: 800;
  }

  .pagination .page-item.active .page-link {
    color: #fff;
    background: var(--brand-700);
    border-color: var(--brand-700);
  }

  .pagination .page-link:hover {
    color: var(--brand-950);
    background: var(--brand-50);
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

  #memberModal .modal-dialog.modal-dialog-scrollable { height: calc(100vh - 2rem); }
  #memberModal .modal-content { max-height: calc(100vh - 2rem); }
  #memberModal .modal-body {
    overflow-y: auto !important;
    -webkit-overflow-scrolling: touch;
    max-height: calc(100vh - 168px);
  }

  .form-section {
    padding: 18px;
    border: 1px solid var(--line);
    border-radius: 20px;
    background: #fff;
    box-shadow: var(--shadow-sm);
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

  .section-title i { color: var(--brand-700); }

  .validid-help {
    margin-top: 12px;
    display: grid;
    grid-template-columns: 1.08fr .92fr;
    gap: 14px;
    align-items: start;
  }

  .validid-card {
    border: 1px solid var(--line);
    border-radius: 18px;
    padding: 14px;
    background: #fff;
  }

  .validid-card h6 {
    margin: 0 0 8px;
    color: var(--brand-950);
    font-weight: 950;
    font-size: .9rem;
  }

  .validid-card ul {
    margin: 0;
    padding-left: 18px;
    color: var(--soft);
    font-size: .86rem;
  }

  .validid-note {
    margin-top: 9px;
    color: var(--soft);
    font-size: .82rem;
  }

  .validid-sample svg {
    width: 100%;
    height: auto;
    display: block;
  }

  .alert-light {
    border-color: var(--line) !important;
    border-radius: 16px;
    background: #f8fafc;
  }

  @media (max-width: 992px) {
    .metrics-grid { grid-template-columns: repeat(2, minmax(0, 1fr)); }
  }

  @media (max-width: 768px) {
    .page-shell { padding: 14px 12px 30px; }

    .hero-inner,
    .panel-body,
    .modal-body { padding: 16px; }

    .hero-actions,
    .hero-actions .btn,
    .filter-toolbar-actions,
    .filter-toolbar-actions .btn,
    .filter-actions,
    .filter-actions .btn { width: 100%; }

    .hero-actions .btn,
    .filter-toolbar-actions .btn,
    .filter-actions .btn { justify-content: center; }

    .validid-help { grid-template-columns: 1fr; }

    .search-wrap {
      flex: 1 1 100%;
      max-width: none;
    }

    .table-responsive { overflow-x: visible !important; }

    .members-table,
    .members-table thead,
    .members-table tbody,
    .members-table th,
    .members-table td,
    .members-table tr {
      display: block;
      width: 100%;
      min-width: 0 !important;
    }

    .members-table thead { display: none; }

    .members-table tbody tr.member-row {
      margin: 0 0 14px;
      padding: 14px;
      border: 1px solid var(--line);
      border-radius: 18px;
      background: #fff;
      box-shadow: var(--shadow-sm);
    }

    .members-table tbody td {
      display: grid;
      grid-template-columns: 120px minmax(0, 1fr);
      gap: 10px;
      padding: 10px 0;
      border: 0;
      text-align: left !important;
      font-size: .88rem;
    }

    .members-table tbody td::before {
      content: attr(data-label);
      color: var(--soft);
      font-weight: 900;
      font-size: .72rem;
      text-transform: uppercase;
      letter-spacing: .06em;
    }

    .members-table tbody td:first-child { padding-top: 0; }
    .members-table tbody td:last-child { padding-bottom: 0; }

    .members-table .id-pill,
    .members-table .chip { justify-self: start; }

    .members-table .actions-col {
      display: grid;
      grid-template-columns: 120px minmax(0, 1fr);
      gap: 10px;
    }

    .members-table .actions-col::before {
      content: attr(data-label);
      color: var(--soft);
      font-weight: 900;
      font-size: .72rem;
      text-transform: uppercase;
      letter-spacing: .06em;
    }

    .members-table .actions-col .action-btn { width: 100%; }
  }

  @media (max-width: 576px) {
    .metrics-grid { grid-template-columns: 1fr; }
    .pagination { flex-wrap: wrap; justify-content: center; }
  }

  @media (max-width: 420px) {
    .members-table tbody td,
    .members-table .actions-col {
      grid-template-columns: 1fr;
      gap: 4px;
    }
  }
</style>

<main class="app-content">
  <?php if (!empty($_GET['success'])): ?>
    <div class="container-fluid px-3 pt-3">
      <div class="alert alert-success alert-dismissible fade show mb-3" role="alert">
        <strong>Success:</strong> <?= h($_GET['success']) ?>
        <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
      </div>
    </div>
  <?php endif; ?>

  <?php if (!empty($_GET['error'])): ?>
    <div class="container-fluid px-3 pt-3">
      <div class="alert alert-danger alert-dismissible fade show mb-3" role="alert">
        <strong>Error:</strong> <?= h($_GET['error']) ?>
        <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
      </div>
    </div>
  <?php endif; ?>
  <div class="page-shell">
    <div class="page-wrap">

      <section class="hero-card">
        <div class="hero-inner">
          <div class="hero-row">
            <div>
              <div class="eyebrow">
                <i class="fa fa-users"></i>
                Institution Members
              </div>

              <h2 class="page-title">Member List</h2>

              <div class="page-subtitle">
                Showing <strong><?= (int)$rangeFrom ?></strong>–<strong><?= (int)$rangeTo ?></strong>
                of <strong><?= (int)$totalRows ?></strong>
                • Page <strong><?= (int)$page ?></strong> of <strong><?= (int)$totalPages ?></strong>
              </div>
            </div>

            <div class="hero-actions">
              <button type="button" class="btn btn-outline-secondary btn-sm" id="openFilterBtn">
                <i class="fa fa-sliders"></i> Filters
              </button>

              <button type="button" class="btn btn-success btn-sm" data-bs-toggle="modal" data-bs-target="#memberModal">
                <i class="fa fa-plus"></i> Add Member
              </button>

              <?php if ($hasFilters): ?>
                <a href="<?= $resetUrl ?>" class="btn btn-outline-secondary btn-sm">
                  <i class="fa fa-rotate-left"></i> Clear Filters
                </a>
              <?php endif; ?>
            </div>
          </div>

          <div class="metrics-grid">
            <div class="metric-card">
              <div class="metric-label">Filtered Members</div>
              <div class="metric-value"><?= number_format((int)$totalRows) ?></div>
              <div class="metric-note">Current result count</div>
            </div>

            <div class="metric-card">
              <div class="metric-label">Active</div>
              <div class="metric-value"><?= number_format((int)$statsActive) ?></div>
              <div class="metric-note">Active in this view</div>
            </div>

            <div class="metric-card">
              <div class="metric-label">Inactive</div>
              <div class="metric-value"><?= number_format((int)$statsInactive) ?></div>
              <div class="metric-note">Inactive in this view</div>
            </div>

            <div class="metric-card">
              <div class="metric-label">Rows Per Page</div>
              <div class="metric-value"><?= number_format((int)$per_page) ?></div>
              <div class="metric-note">Pagination setting</div>
            </div>
          </div>
        </div>
      </section>

      <section class="panel">
        <div class="panel-top">
          <div>
            <h5 class="panel-title">
              <i class="fa fa-users"></i>
              Member Records
            </h5>
            <div class="panel-help">Use quick search or open advanced filters.</div>
          </div>

          <div class="filter-toolbar-actions">
            <button type="button" class="btn btn-outline-secondary" id="openFilterBtnPanel">
              <i class="fa fa-sliders"></i> Filters
            </button>

            <?php if ($hasFilters): ?>
              <a href="<?= $resetUrl ?>" class="btn btn-outline-secondary">
                <i class="fa fa-rotate-left"></i> Reset
              </a>
            <?php endif; ?>
          </div>
        </div>

        <div class="panel-body">
          <div class="toolbar">
            <div class="search-wrap">
              <i class="fa fa-magnifying-glass"></i>
              <input id="tableSearch" type="text" class="form-control" placeholder="Quick search on this page..." autocomplete="off">
            </div>

            <div class="small-note" id="tableSearchMeta"></div>
          </div>
        </div>
      </section>

      <div class="filter-drawer-backdrop" id="filterBackdrop"></div>

      <aside class="filter-drawer" id="filterDrawer" aria-hidden="true">
        <div class="filter-drawer-header">
          <div>
            <h5 class="filter-drawer-title">
              <i class="fa fa-sliders"></i> Filters
            </h5>
            <div class="small-note">Refine records by type, name, location, status, and other details.</div>
          </div>

          <button type="button" class="btn btn-outline-secondary btn-sm" id="closeFilterBtn">
            <i class="fa fa-xmark"></i>
          </button>
        </div>

        <div class="filter-drawer-body">
          <form method="get" class="drawer-filter-row">
            <div class="field">
              <label for="filter_by">Filter by</label>
              <select name="filter_by" id="filter_by" class="form-select">
                <option value="">Choose...</option>
                <option value="institution_name" <?= $filter_by==='institution_name'?'selected':'' ?>>Institution Name</option>
                <option value="last_name" <?= $filter_by==='last_name'?'selected':'' ?>>Surname</option>
                <option value="first_name" <?= $filter_by==='first_name'?'selected':'' ?>>First Name</option>
                <option value="middle_name" <?= $filter_by==='middle_name'?'selected':'' ?>>Middle Name</option>
                <option value="email" <?= $filter_by==='email'?'selected':'' ?>>Email Address</option>
                <option value="phone" <?= $filter_by==='phone'?'selected':'' ?>>Phone Number</option>
                <option value="civil_status" <?= $filter_by==='civil_status'?'selected':'' ?>>Civil Status</option>
                <option value="nationality" <?= $filter_by==='nationality'?'selected':'' ?>>Nationality</option>
                <option value="birthday_month" <?= $filter_by==='birthday_month'?'selected':'' ?>>Birthday Month</option>
                <option value="sex" <?= $filter_by==='sex'?'selected':'' ?>>Sex</option>
                <option value="vicariate" <?= $filter_by==='vicariate'?'selected':'' ?>>Vicariate</option>
                <option value="parish" <?= $filter_by==='parish'?'selected':'' ?>>Parish</option>
                <option value="address" <?= $filter_by==='address'?'selected':'' ?>>Address</option>
              </select>
            </div>

            <div class="field">
              <label>Value</label>
              <div id="dynamic_inputs"></div>
            </div>

            <div class="field">
              <label>Status</label>
              <select name="status" class="form-select">
                <option value="">All Statuses</option>
                <option value="active" <?= $status==='active'?'selected':'' ?>>Active</option>
                <option value="inactive" <?= $status==='inactive'?'selected':'' ?>>Inactive</option>
              </select>
            </div>

            <div class="filter-actions drawer-actions">
              <button type="submit" class="btn btn-success">
                <i class="fa fa-filter"></i> Apply Filters
              </button>

              <?php if ($hasFilters): ?>
                <a href="<?= $resetUrl ?>" class="btn btn-outline-secondary">
                  <i class="fa fa-rotate-left"></i> Reset
                </a>
              <?php endif; ?>
            </div>

            <input type="hidden" name="page" value="1">
            <input type="hidden" name="per_page" value="50">
          </form>
        </div>
      </aside>

      <section class="table-card">
        <div class="table-responsive">
          <table class="table table-hover align-middle members-table" id="membersTable">
            <thead>
              <tr>
                <th class="text-center">ID</th>
                <th class="text-start">Member</th>
                <th class="text-start">Contact</th>
                <th class="text-start">Personal</th>
                <th class="text-start">Address</th>
                <th class="text-start">Church</th>
                <th class="text-center">Status</th>
                <th class="text-center">Actions</th>
              </tr>
            </thead>

            <tbody>
              <?php if ($result && $result->num_rows > 0): ?>
                <?php while ($row = $result->fetch_assoc()): ?>
                  <?php
                    $id = (int)($row['id'] ?? 0);
                    $type = trim((string)($row['member_type'] ?? ''));
                    $inst = trim((string)($row['institution_name'] ?? ''));
                    $fullName = trim(($row['last_name'] ?? '') . ", " . ($row['first_name'] ?? '') . " " . ($row['middle_name'] ?? ''));

                    $memberTitle = ($type === 'Institution')
                      ? ($inst !== '' ? $inst : 'Institution')
                      : ($fullName !== '' ? $fullName : '—');

                    $email = trim((string)($row['email'] ?? ''));
                    $phone = trim((string)($row['phone'] ?? ''));
                    $bday  = trim((string)($row['birthday'] ?? ''));
                    $sexV  = trim((string)($row['sex'] ?? ''));
                    $civil = trim((string)($row['civil_status'] ?? ''));
                    $nat   = trim((string)($row['nationality'] ?? ''));
                    $prov = trim((string)($row['province'] ?? ''));
                    $cty  = trim((string)($row['city'] ?? ''));
                    $brgy = trim((string)($row['barangay'] ?? ''));
                    $countryRow = trim((string)($row['country'] ?? ''));
                    $vic = trim((string)($row['vicariate'] ?? ''));
                    $par = trim((string)($row['parish'] ?? ''));
                    $isActive = (($row['status'] ?? '') === 'active');

                    $viewUrl = BASE_URL . "/members/member_profile.php?id=" . $id;
                    $editUrl = BASE_URL . "/members/edit_member.php?id=" . $id;

                    if ($countryRow !== '') {
                        $addressLine1 = 'Other / Outside Philippines';
                        $addressLine2 = $countryRow;
                    } else {
                        $addressLine1 = $brgy !== '' ? $brgy : '—';
                        $addressLine2 = trim(implode(', ', array_values(array_filter([$cty, $prov], fn($x) => trim((string)$x) !== ''))));
                        if ($addressLine2 === '') $addressLine2 = '—';
                    }

                    if ($type === 'Institution') {
                        $personalTop = 'Institution';
                        $personalSub = 'No personal profile required';
                    } else {
                        $personalTop = formatDateNice($bday);
                        $personalSub = trim(implode(' • ', array_values(array_filter([$sexV ?: '—', $civil ?: '—', $nat ?: '—'], fn($x) => trim((string)$x) !== ''))));
                        if ($personalSub === '') $personalSub = '—';
                    }
                  ?>

                  <tr class="member-row">
                    <td class="text-center" data-label="ID">
                      <span class="id-pill"><?= $id ?></span>
                    </td>

                    <td class="text-start" data-label="Member">
                      <div class="stack">
                        <div class="top" title="<?= h($memberTitle) ?>"><?= safeDash($memberTitle) ?></div>
                        <div class="sub" title="<?= h($type) ?>"><?= $type !== '' ? h($type) : '—' ?></div>
                      </div>
                    </td>

                    <td class="text-start" data-label="Contact">
                      <div class="stack">
                        <div class="top" title="<?= h($phone) ?>">
                          <i class="fa fa-phone me-1 text-muted"></i><?= $phone !== '' ? h($phone) : '—' ?>
                        </div>
                        <div class="sub" title="<?= h($email) ?>">
                          <i class="fa fa-envelope me-1"></i><?= $email !== '' ? h($email) : '—' ?>
                        </div>
                      </div>
                    </td>

                    <td class="text-start" data-label="Personal">
                      <div class="stack">
                        <div class="top" title="<?= h($personalTop) ?>"><?= h($personalTop) ?></div>
                        <div class="sub" title="<?= h($personalSub) ?>"><?= h($personalSub) ?></div>
                      </div>
                    </td>

                    <td class="text-start" data-label="Address">
                      <div class="stack">
                        <div class="top" title="<?= h($addressLine1) ?>"><?= h($addressLine1) ?></div>
                        <div class="sub" title="<?= h($addressLine2) ?>"><?= h($addressLine2) ?></div>
                      </div>
                    </td>

                    <td class="text-start" data-label="Church">
                      <div class="stack">
                        <div class="top" title="<?= h($vic) ?>"><?= $vic !== '' ? h($vic) : '—' ?></div>
                        <div class="sub" title="<?= h($par) ?>"><?= $par !== '' ? h($par) : '—' ?></div>
                      </div>
                    </td>

                    <td class="text-center" data-label="Status">
                      <?= $isActive
                        ? '<span class="chip chip-green"><i class="fa fa-circle-check"></i> Active</span>'
                        : '<span class="chip chip-gray"><i class="fa fa-circle-minus"></i> Inactive</span>'
                      ?>
                    </td>

                    <td class="text-center actions-col" data-label="Actions">
                      <a href="<?= h($viewUrl) ?>" class="btn btn-outline-secondary btn-sm action-btn">
                        <i class="fa fa-eye"></i> View
                      </a>
                      <a href="<?= h($editUrl) ?>" class="btn btn-success btn-sm action-btn">
                        <i class="fa fa-pen-to-square"></i> Edit
                      </a>
                    </td>
                  </tr>
                <?php endwhile; ?>
              <?php else: ?>
                <tr>
                  <td colspan="8">
                    <div class="empty-state">
                      <i class="fa fa-user-slash"></i>
                      <div class="fw-bold">No members found</div>
                      <div class="small">Try changing your filters or add a new member.</div>
                    </div>
                  </td>
                </tr>
              <?php endif; ?>
            </tbody>
          </table>
        </div>
      </section>

      <div class="pagination-wrap">
        <div class="small-note">
          Page <strong><?= (int)$page ?></strong> of <strong><?= (int)$totalPages ?></strong>
        </div>

        <nav aria-label="Member pagination">
          <ul class="pagination mb-0">
            <li class="page-item <?= ($page <= 1) ? 'disabled' : '' ?>">
              <a class="page-link" href="<?= pageUrl(1, $baseQueryString) ?>">First</a>
            </li>

            <li class="page-item <?= ($page <= 1) ? 'disabled' : '' ?>">
              <a class="page-link" href="<?= pageUrl($page - 1, $baseQueryString) ?>">&laquo;</a>
            </li>

            <?php
              $window = 2;
              $start = max(1, $page - $window);
              $end = min($totalPages, $page + $window);

              if ($start > 1) {
                  echo '<li class="page-item disabled"><span class="page-link">...</span></li>';
              }

              for ($p = $start; $p <= $end; $p++):
            ?>
              <li class="page-item <?= ($p === $page) ? 'active' : '' ?>">
                <a class="page-link" href="<?= pageUrl($p, $baseQueryString) ?>"><?= (int)$p ?></a>
              </li>
            <?php endfor; ?>

            <?php
              if ($end < $totalPages) {
                  echo '<li class="page-item disabled"><span class="page-link">...</span></li>';
              }
            ?>

            <li class="page-item <?= ($page >= $totalPages) ? 'disabled' : '' ?>">
              <a class="page-link" href="<?= pageUrl($page + 1, $baseQueryString) ?>">&raquo;</a>
            </li>

            <li class="page-item <?= ($page >= $totalPages) ? 'disabled' : '' ?>">
              <a class="page-link" href="<?= pageUrl($totalPages, $baseQueryString) ?>">Last</a>
            </li>
          </ul>
        </nav>
      </div>

    </div>
  </div>

  <div class="modal fade" id="memberModal" tabindex="-1" aria-labelledby="memberModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-xl modal-dialog-scrollable">
      <div class="modal-content">
        <form id="addMemberForm" action="<?= h(BASE_URL . '/members/add_member.php') ?>" method="POST" autocomplete="off" enctype="multipart/form-data">
          <input type="hidden" name="MAX_FILE_SIZE" value="5242880">
          <div class="modal-header">
            <h5 class="modal-title" id="memberModalLabel">
              <i class="fa fa-user-plus me-2"></i> Add Member
            </h5>
            <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
          </div>

          <div class="modal-body">
            <div class="form-section mb-3">
              <h6 class="section-title"><i class="fa fa-id-card"></i> Basic Information</h6>

              <div class="row g-3">
                <div class="col-md-4">
                  <label class="form-label">Member Type</label>
                  <select name="member_type" id="member_type_add" class="form-select" required>
                    <option value="">Select...</option>
                    <?php foreach ($MEMBER_TYPES as $t): ?>
                      <option value="<?= h($t) ?>"><?= h($t) ?></option>
                    <?php endforeach; ?>
                  </select>
                </div>

                <div class="col-md-8" id="institution_name_wrap_add" style="display:none;">
                  <label class="form-label">Institution Name <span class="text-danger">*</span></label>
                  <input type="text" name="institution_name" id="institution_name_add" class="form-control">
                </div>

                <div class="col-md-4 individual-only-add">
                  <label class="form-label">Birthday</label>
                  <input type="date" name="birthday" id="birthday_add" class="form-control">
                </div>

                <div class="col-md-4 individual-only-add">
                  <label class="form-label">Last Name <span class="text-danger">*</span></label>
                  <input type="text" name="last_name" id="last_name_add" class="form-control">
                </div>

                <div class="col-md-4 individual-only-add">
                  <label class="form-label">First Name <span class="text-danger">*</span></label>
                  <input type="text" name="first_name" id="first_name_add" class="form-control">
                </div>

                <div class="col-md-4 individual-only-add">
                  <label class="form-label">Middle Name</label>
                  <input type="text" name="middle_name" id="middle_name_add" class="form-control">
                </div>

                <div class="col-md-4 individual-only-add">
                  <label class="form-label">Sex <span class="text-danger">*</span></label>
                  <select name="sex" id="sex_add" class="form-select">
                    <option value="">Select...</option>
                    <option value="Male">Male</option>
                    <option value="Female">Female</option>
                  </select>
                </div>

                <div class="col-md-4 individual-only-add">
                  <label class="form-label">Civil Status <span class="text-danger">*</span></label>
                  <select name="civil_status" id="civil_status_add" class="form-select">
                    <option value="">Select...</option>
                    <option value="Single">Single</option>
                    <option value="Married">Married</option>
                    <option value="Widowed">Widowed</option>
                    <option value="Separated">Separated</option>
                    <option value="Divorced">Divorced</option>
                  </select>
                </div>

                <div class="col-md-4 individual-only-add">
                  <label class="form-label">Nationality <span class="text-danger">*</span></label>
                  <input type="text" name="nationality" id="nationality_add" class="form-control">
                </div>
              </div>
            </div>

            <div class="form-section mb-3">
              <h6 class="section-title"><i class="fa fa-address-book"></i> Contact Information</h6>

              <div class="row g-3">
                <div class="col-md-6">
                  <label class="form-label">Email <span class="text-danger" id="email_req_star_add" style="display:none;">*</span></label>
                  <input type="email" name="email" id="email_add" class="form-control">
                </div>

                <div class="col-md-6">
                  <label class="form-label">Phone <span class="text-danger" id="phone_req_star_add" style="display:none;">*</span></label>
                  <input type="text" name="phone" id="phone_add" class="form-control">
                </div>
              </div>
            </div>

            <div class="form-section mb-3">
              <h6 class="section-title"><i class="fa fa-location-dot"></i> Address</h6>

              <div class="row g-3">
                <div class="col-md-4">
                  <label class="form-label">Province <span class="text-danger">*</span></label>
                  <select id="province_add" name="province" class="form-select" required>
                    <option value="">Select Province</option>
                    <option value="Other / Outside Philippines">Other / Outside Philippines</option>
                  </select>
                </div>

                <div class="col-md-4" id="city_wrap_add">
                  <label class="form-label">City <span class="text-danger">*</span></label>
                  <select id="city_add" name="city" class="form-select" required disabled>
                    <option value="">Select City/Municipality</option>
                  </select>
                </div>

                <div class="col-md-4" id="barangay_wrap_add">
                  <label class="form-label">Barangay <span class="text-danger">*</span></label>
                  <select id="barangay_add" name="barangay" class="form-select" required disabled>
                    <option value="">Select Barangay</option>
                  </select>
                </div>

                <div class="col-md-12" id="country_wrap_add" style="display:none;">
                  <label class="form-label">Country <span class="text-danger">*</span></label>
                  <input type="text" id="country_add" name="country" class="form-control" placeholder="Enter country">
                </div>
              </div>
            </div>

            <div class="form-section mb-3" id="church_section" style="display:none;">
              <h6 class="section-title"><i class="fa fa-church"></i> Church Details</h6>

              <div class="row g-3" id="church_fields">
                <div class="col-md-6">
                  <label class="form-label">Vicariate <span class="text-danger" id="vic_req" style="display:none;">*</span></label>
                  <select name="vicariate" id="vicariate" class="form-select">
                    <option value="">Select Vicariate</option>
                    <?php foreach (array_keys($VICARIATE_PARISHES) as $vicName): ?>
                      <option value="<?= h($vicName) ?>"><?= h($vicName) ?></option>
                    <?php endforeach; ?>
                  </select>
                </div>

                <div class="col-md-6">
                  <label class="form-label">Parish <span class="text-danger" id="par_req" style="display:none;">*</span></label>
                  <select name="parish" id="parish" class="form-select" disabled>
                    <option value="">Select Parish</option>
                  </select>
                </div>

                <div class="col-12">
                  <div class="small-note">Shown only if Province is Batangas.</div>
                </div>
              </div>
            </div>

            <div class="form-section">
              <h6 class="section-title"><i class="fa fa-file-shield"></i> Valid ID</h6>

              <label class="form-label">Valid ID File JPG, PNG, or PDF, max 5MB <span class="text-danger">*</span></label>
              <input type="file" name="valid_id" class="form-control" accept=".jpg,.jpeg,.png,.pdf" required>

              <div class="validid-help">
                <div class="validid-card">
                  <h6>Accepted Valid IDs</h6>
                  <ul>
                    <li>PhilSys National ID</li>
                    <li>PhilHealth ID</li>
                    <li>SSS ID / UMID</li>
                    <li>Driver’s License</li>
                    <li>Passport</li>
                    <li>PRC ID</li>
                    <li>Postal ID</li>
                    <li>Voter’s ID</li>
                  </ul>

                  <div class="validid-note">
                    Upload a clear photo or scan of the <strong>front</strong> side.
                    Make sure the name and photo are readable.
                  </div>
                </div>

                <div class="validid-card validid-sample">
                  <h6>Front ID sample</h6>
                  <svg viewBox="0 0 520 320" role="img" aria-label="Sample front ID layout">
                    <rect x="12" y="12" width="496" height="296" rx="22" fill="rgba(15,23,42,.03)" stroke="rgba(15,23,42,.18)" stroke-width="2"/>
                    <rect x="12" y="12" width="496" height="70" rx="22" fill="rgba(25,135,84,.10)"/>
                    <rect x="12" y="56" width="496" height="26" fill="rgba(25,135,84,.07)"/>
                    <rect x="32" y="26" width="54" height="44" rx="10" fill="rgba(15,23,42,.10)"/>
                    <rect x="98" y="30" width="240" height="14" rx="7" fill="rgba(15,23,42,.22)"/>
                    <rect x="98" y="52" width="190" height="12" rx="6" fill="rgba(15,23,42,.16)"/>
                    <rect x="32" y="102" width="120" height="150" rx="14" fill="rgba(15,23,42,.10)" stroke="rgba(15,23,42,.14)"/>
                    <circle cx="92" cy="150" r="22" fill="rgba(15,23,42,.18)"/>
                    <rect x="60" y="178" width="64" height="44" rx="18" fill="rgba(15,23,42,.18)"/>
                    <rect x="170" y="110" width="300" height="14" rx="7" fill="rgba(15,23,42,.18)"/>
                    <rect x="170" y="135" width="260" height="12" rx="6" fill="rgba(15,23,42,.14)"/>
                    <rect x="170" y="156" width="280" height="12" rx="6" fill="rgba(15,23,42,.14)"/>
                    <rect x="170" y="177" width="240" height="12" rx="6" fill="rgba(15,23,42,.14)"/>
                    <rect x="170" y="198" width="210" height="12" rx="6" fill="rgba(15,23,42,.14)"/>
                    <rect x="170" y="230" width="300" height="40" rx="12" fill="rgba(15,23,42,.06)" stroke="rgba(15,23,42,.14)"/>
                    <rect x="188" y="244" width="220" height="12" rx="6" fill="rgba(15,23,42,.18)"/>
                    <circle cx="440" cy="150" r="56" fill="rgba(25,135,84,.08)"/>
                    <circle cx="440" cy="150" r="38" fill="rgba(25,135,84,.06)"/>
                  </svg>
                  <div class="validid-note">Layout example only.</div>
                </div>
              </div>
            </div>

            <div class="alert alert-light border mt-3 mb-0">
              <i class="fa fa-circle-info me-1"></i>
              After saving, you can edit more details in the member profile.
            </div>
          </div>

          <div class="modal-footer">
            <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
            <button type="submit" class="btn btn-success" id="saveMemberBtn">
              <i class="fa fa-check me-1"></i> Save Member
            </button>
          </div>
        </form>
      </div>
    </div>
  </div>
</main>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.bundle.min.js"></script>

<script>
const MEMBER_TYPES = <?= json_encode($MEMBER_TYPES) ?>;
const VICARIATE_PARISHES = <?= json_encode($VICARIATE_PARISHES, JSON_UNESCAPED_UNICODE) ?>;
const months = <?= json_encode($months) ?>;
const provinces = <?= json_encode($provinces) ?>;
const cities = <?= json_encode($cities) ?>;
const barangays = <?= json_encode($barangays) ?>;

(function(){
  const openBtns = [
    document.getElementById('openFilterBtn'),
    document.getElementById('openFilterBtnPanel')
  ].filter(Boolean);

  const closeBtn = document.getElementById('closeFilterBtn');
  const drawer = document.getElementById('filterDrawer');
  const backdrop = document.getElementById('filterBackdrop');

  function openDrawer() {
    if (!drawer || !backdrop) return;
    drawer.classList.add('show');
    backdrop.classList.add('show');
    drawer.setAttribute('aria-hidden', 'false');
    document.body.classList.add('filter-open');
  }

  function closeDrawer() {
    if (!drawer || !backdrop) return;
    drawer.classList.remove('show');
    backdrop.classList.remove('show');
    drawer.setAttribute('aria-hidden', 'true');
    document.body.classList.remove('filter-open');
  }

  openBtns.forEach(btn => btn.addEventListener('click', openDrawer));
  if (closeBtn) closeBtn.addEventListener('click', closeDrawer);
  if (backdrop) backdrop.addEventListener('click', closeDrawer);

  document.addEventListener('keydown', function(e) {
    if (e.key === 'Escape') closeDrawer();
  });
})();

(function(){
  const filterBy = document.getElementById('filter_by');
  const box = document.getElementById('dynamic_inputs');

  const current = {
    filter_by: <?= json_encode($filter_by) ?>,
    filter_value: <?= json_encode($filter_value) ?>,
    vicariate_filter: <?= json_encode($vicariate_filter) ?>,
    birthday_month: <?= json_encode($birthday_month) ?>,
    province: <?= json_encode($province) ?>,
    city: <?= json_encode($city) ?>,
    barangay: <?= json_encode($barangay) ?>,
    country: <?= json_encode($country) ?>,
    civil_status: <?= json_encode($civil_status) ?>,
    sex: <?= json_encode($sex) ?>
  };

  function esc(s) {
    return String(s ?? '')
      .replaceAll('&', '&amp;')
      .replaceAll('"', '&quot;')
      .replaceAll('<', '&lt;')
      .replaceAll('>', '&gt;');
  }

  function inputText(placeholder, name = 'filter_value', value = current.filter_value) {
    return `<input type="text" name="${name}" class="form-control" placeholder="${placeholder}" value="${esc(value)}" autocomplete="off">`;
  }

  function selectFrom(list, name, placeholder, currentValue) {
    let opts = `<option value="">${placeholder}</option>`;

    list.forEach(v => {
      const sel = (currentValue === v) ? 'selected' : '';
      opts += `<option value="${esc(v)}" ${sel}>${esc(v)}</option>`;
    });

    return `<select name="${name}" class="form-select">${opts}</select>`;
  }

  function selectMonths() {
    let opts = `<option value="">Select Month</option>`;

    for (const [k, v] of Object.entries(months)) {
      const sel = (parseInt(current.birthday_month || 0) === parseInt(k)) ? 'selected' : '';
      opts += `<option value="${k}" ${sel}>${esc(v)}</option>`;
    }

    return `<select name="birthday_month" class="form-select">${opts}</select>`;
  }

  function addressBlock() {
    const provinceList = [...provinces];
    if (!provinceList.includes('Other / Outside Philippines')) {
      provinceList.unshift('Other / Outside Philippines');
    }

    const p = selectFrom(provinceList, 'province', 'Select Province', current.province);
    const isOther = current.province === 'Other / Outside Philippines';
    const c = selectFrom(cities, 'city', 'Select City', current.city);
    const b = selectFrom(barangays, 'barangay', 'Select Barangay', current.barangay);

    if (isOther) {
      return `
        <div style="display:grid; grid-template-columns: 1fr; gap:10px;">
          ${p}
          <input type="text" name="country" class="form-control" placeholder="Type country..." value="${esc(current.country)}" autocomplete="off">
        </div>
      `;
    }

    return `
      <div style="display:grid; grid-template-columns: 1fr; gap:10px;">
        ${p}
        ${c.replace('<select', current.province ? '<select' : '<select disabled')}
        ${b.replace('<select', current.city ? '<select' : '<select disabled')}
      </div>
      <div class="small-note mt-2">Tip: Select Province and City first for Barangay list.</div>
    `;
  }

  function vicariateSelect(name, currentValue, placeholder = 'Select Vicariate') {
    return selectFrom(Object.keys(VICARIATE_PARISHES), name, placeholder, currentValue);
  }

  function parishBlock() {
    const vicOptions = Object.keys(VICARIATE_PARISHES);
    const selectedVic = current.vicariate_filter || '';
    const parishOptions = selectedVic && VICARIATE_PARISHES[selectedVic] ? VICARIATE_PARISHES[selectedVic] : [];

    return `
      <div style="display:grid; grid-template-columns: 1fr; gap:10px;">
        ${selectFrom(vicOptions, 'vicariate_filter', 'Select Vicariate First', selectedVic).replace('<select', '<select id="filter_vicariate_select"')}
        ${selectFrom(parishOptions, 'filter_value', selectedVic ? 'Select Parish' : 'Select Vicariate First', current.filter_value).replace('<select', selectedVic ? '<select id="filter_parish_select"' : '<select id="filter_parish_select" disabled')}
      </div>
    `;
  }

  function render() {
    if (!filterBy || !box) return;

    const v = filterBy.value;
    box.innerHTML = '';

    if (!v) {
      box.innerHTML = `<input type="text" class="form-control" placeholder="Select a filter first..." disabled>`;
      return;
    }

    if (v === 'birthday_month') {
      box.innerHTML = selectMonths();
      return;
    }

    if (v === 'address') {
      box.innerHTML = addressBlock();
      return;
    }

    if (v === 'civil_status') {
      box.innerHTML = selectFrom(['Single', 'Married', 'Widowed', 'Separated', 'Divorced'], 'civil_status', 'Select Civil Status', current.civil_status);
      return;
    }

    if (v === 'sex') {
      box.innerHTML = selectFrom(['Male', 'Female'], 'sex', 'Select Sex', current.sex);
      return;
    }

    if (v === 'parish') {
      box.innerHTML = parishBlock();
      return;
    }

    if (v === 'vicariate') {
      box.innerHTML = vicariateSelect('filter_value', current.filter_value, 'Select Vicariate');
      return;
    }

    const placeholders = {
      institution_name: 'Type institution name...',
      last_name: 'Type surname...',
      first_name: 'Type first name...',
      middle_name: 'Type middle name...',
      email: 'Type email address...',
      phone: 'Type phone number...',
      nationality: 'Type nationality...'
    };

    box.innerHTML = inputText(placeholders[v] || 'Type value...');
  }

  if (filterBy) {
    filterBy.addEventListener('change', render);
    render();
  }

  if (box) {
    box.addEventListener('change', function(e) {
      if (e.target && e.target.id === 'filter_vicariate_select') {
        current.vicariate_filter = e.target.value;
        current.filter_value = '';
        render();
      }
    });
  }
})();

(function(){
  const input = document.getElementById('tableSearch');
  const meta = document.getElementById('tableSearchMeta');
  const rows = Array.from(document.querySelectorAll('#membersTable tbody tr.member-row'));

  function updateMeta(shown, total) {
    if (!meta) return;

    meta.textContent = input && input.value.trim()
      ? `Showing ${shown} of ${total} rows on this page`
      : `Showing ${total} rows on this page`;
  }

  function filter() {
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

  if (input) {
    input.addEventListener('input', filter);
    updateMeta(rows.length, rows.length);
  }
})();

(function(){
  const OTHER_PROVINCE = 'Other / Outside Philippines';

  const provinceSelect = document.getElementById("province_add");
  const citySelect = document.getElementById("city_add");
  const barangaySelect = document.getElementById("barangay_add");
  const cityWrap = document.getElementById("city_wrap_add");
  const barangayWrap = document.getElementById("barangay_wrap_add");
  const countryWrap = document.getElementById("country_wrap_add");
  const countryInput = document.getElementById("country_add");

  const churchSection = document.getElementById('church_section');
  const vicSelect = document.getElementById('vicariate');
  const parSelect = document.getElementById('parish');
  const vicReqStar = document.getElementById('vic_req');
  const parReqStar = document.getElementById('par_req');

  if (!provinceSelect || !citySelect || !barangaySelect) return;

  function isBatangas(v) {
    return String(v || '').trim().toLowerCase() === 'batangas';
  }

  function isOtherCountry(v) {
    return String(v || '').trim() === OTHER_PROVINCE;
  }

  function resetCity(label = 'Select City/Municipality') {
    citySelect.innerHTML = `<option value="">${label}</option>`;
    citySelect.disabled = true;
    citySelect.value = '';
  }

  function resetBarangay(label = 'Select Barangay') {
    barangaySelect.innerHTML = `<option value="">${label}</option>`;
    barangaySelect.disabled = true;
    barangaySelect.value = '';
  }

  function resetParish() {
    if (!parSelect) return;
    parSelect.innerHTML = '<option value="">Select Parish</option>';
    parSelect.disabled = true;
    parSelect.value = '';
  }

  function loadParishes(vicariate, selectedParish = '') {
    resetParish();

    if (!parSelect || !vicariate || !VICARIATE_PARISHES[vicariate]) return;

    VICARIATE_PARISHES[vicariate].forEach(function(parish) {
      const opt = document.createElement('option');
      opt.value = parish;
      opt.textContent = parish;
      if (selectedParish && selectedParish === parish) opt.selected = true;
      parSelect.appendChild(opt);
    });

    parSelect.disabled = false;
  }

  function clearChurch() {
    if (vicSelect) vicSelect.value = '';
    resetParish();
  }

  function applyChurchVisibility() {
    const provinceValue = provinceSelect.value;
    const show = isBatangas(provinceValue) && !isOtherCountry(provinceValue);

    if (churchSection) churchSection.style.display = show ? '' : 'none';

    if (vicSelect) vicSelect.required = show;
    if (parSelect) parSelect.required = show;

    if (!show) {
      clearChurch();
    } else {
      loadParishes(vicSelect?.value || '', parSelect?.value || '');
    }

    if (vicReqStar) vicReqStar.style.display = show ? '' : 'none';
    if (parReqStar) parReqStar.style.display = show ? '' : 'none';
  }

  function applyAddressMode() {
    const provinceValue = provinceSelect.value;
    const other = isOtherCountry(provinceValue);

    if (other) {
      if (cityWrap) cityWrap.style.display = 'none';
      if (barangayWrap) barangayWrap.style.display = 'none';
      if (countryWrap) countryWrap.style.display = '';

      resetCity('Not Applicable');
      resetBarangay('Not Applicable');

      citySelect.required = false;
      barangaySelect.required = false;

      if (countryInput) countryInput.required = true;

      clearChurch();
    } else {
      if (cityWrap) cityWrap.style.display = '';
      if (barangayWrap) barangayWrap.style.display = '';
      if (countryWrap) countryWrap.style.display = 'none';

      citySelect.required = true;
      barangaySelect.required = true;

      if (countryInput) {
        countryInput.required = false;
        countryInput.value = '';
      }
    }

    applyChurchVisibility();
  }

  function loadProvinces() {
    fetch("https://psgc.gitlab.io/api/provinces/")
      .then(res => res.json())
      .then(data => {
        data.sort((a, b) => a.name.localeCompare(b.name));
        provinceSelect.innerHTML = '<option value="">Select Province</option>';

        const otherOpt = document.createElement("option");
        otherOpt.value = OTHER_PROVINCE;
        otherOpt.textContent = OTHER_PROVINCE;
        provinceSelect.appendChild(otherOpt);

        data.forEach(p => {
          const opt = document.createElement("option");
          opt.value = p.name;
          opt.textContent = p.name;
          opt.dataset.code = p.code;
          provinceSelect.appendChild(opt);
        });

        applyAddressMode();
      })
      .catch(() => {
        if (!Array.from(provinceSelect.options).some(opt => opt.value === OTHER_PROVINCE)) {
          const otherOpt = document.createElement("option");
          otherOpt.value = OTHER_PROVINCE;
          otherOpt.textContent = OTHER_PROVINCE;
          provinceSelect.appendChild(otherOpt);
        }
        applyAddressMode();
      });
  }

  function loadCities(provinceCode) {
    fetch(`https://psgc.gitlab.io/api/provinces/${provinceCode}/cities-municipalities/`)
      .then(res => res.json())
      .then(data => {
        citySelect.innerHTML = '<option value="">Select City/Municipality</option>';
        data.sort((a, b) => a.name.localeCompare(b.name));

        data.forEach(c => {
          const opt = document.createElement("option");
          opt.value = c.name;
          opt.textContent = c.name;
          opt.dataset.code = c.code;
          citySelect.appendChild(opt);
        });

        citySelect.disabled = false;
      })
      .catch(() => resetCity());
  }

  function loadBarangays(cityCode) {
    fetch(`https://psgc.gitlab.io/api/cities-municipalities/${cityCode}/barangays/`)
      .then(res => res.json())
      .then(data => {
        barangaySelect.innerHTML = '<option value="">Select Barangay</option>';
        data.sort((a, b) => a.name.localeCompare(b.name));

        data.forEach(b => {
          const opt = document.createElement("option");
          opt.value = b.name;
          opt.textContent = b.name;
          barangaySelect.appendChild(opt);
        });

        barangaySelect.disabled = false;
      })
      .catch(() => resetBarangay());
  }

  provinceSelect.addEventListener("change", function() {
    resetCity();
    resetBarangay();

    applyAddressMode();

    if (isOtherCountry(this.value)) return;

    const code = this.options[this.selectedIndex]?.dataset.code;
    if (code) loadCities(code);
  });

  citySelect.addEventListener("change", function() {
    resetBarangay();

    const code = this.options[this.selectedIndex]?.dataset.code;
    if (code) loadBarangays(code);
  });

  if (vicSelect) {
    vicSelect.addEventListener('change', function() {
      loadParishes(this.value, '');
      applyChurchVisibility();
    });
  }

  const modal = document.getElementById('memberModal');

  if (modal) {
    modal.addEventListener('shown.bs.modal', function() {
      provinceSelect.value = '';
      resetCity();
      resetBarangay();
      if (countryInput) countryInput.value = '';
      clearChurch();
      loadProvinces();
      applyAddressMode();
    });
  }

  resetCity();
  resetBarangay();
  clearChurch();
  loadProvinces();
  applyAddressMode();
})();


(function(){
  const typeSel = document.getElementById('member_type_add');
  const instWrap = document.getElementById('institution_name_wrap_add');
  const instName = document.getElementById('institution_name_add');
  const indOnly = Array.from(document.querySelectorAll('.individual-only-add'));
  const lastName = document.getElementById('last_name_add');
  const firstName = document.getElementById('first_name_add');
  const civil = document.getElementById('civil_status_add');
  const nat = document.getElementById('nationality_add');
  const sex = document.getElementById('sex_add');
  const bday = document.getElementById('birthday_add');
  const middle = document.getElementById('middle_name_add');
  const email = document.getElementById('email_add');
  const phone = document.getElementById('phone_add');
  const emailStar = document.getElementById('email_req_star_add');
  const phoneStar = document.getElementById('phone_req_star_add');

  function show(el, yes) {
    if (el) el.style.display = yes ? '' : 'none';
  }

  function setReq(el, yes) {
    if (el) el.required = !!yes;
  }

  function applyType() {
    const t = (typeSel?.value || '').trim();
    const isInst = (t === 'Institution');
    const isInd = (t === 'Individual');

    show(instWrap, isInst);
    setReq(instName, isInst);
    indOnly.forEach(el => show(el, isInd));

    setReq(lastName, isInd);
    setReq(firstName, isInd);
    setReq(civil, isInd);
    setReq(nat, isInd);
    setReq(sex, isInd);

    setReq(email, isInst);
    setReq(phone, isInst);

    if (emailStar) emailStar.style.display = isInst ? '' : 'none';
    if (phoneStar) phoneStar.style.display = isInst ? '' : 'none';

    if (isInst) {
      if (lastName) lastName.value = '';
      if (firstName) firstName.value = '';
      if (middle) middle.value = '';
      if (civil) civil.value = '';
      if (nat) nat.value = '';
      if (sex) sex.value = '';
      if (bday) bday.value = '';
    }

    if (isInd) {
      if (instName) instName.value = '';
    }
  }

  if (typeSel) typeSel.addEventListener('change', applyType);

  const modal = document.getElementById('memberModal');
  if (modal) modal.addEventListener('shown.bs.modal', applyType);

  applyType();
})();

(function(){
  const params = new URLSearchParams(window.location.search);
  const shouldOpenAddModal = params.get('open_modal') === 'add_member';

  if (!shouldOpenAddModal) return;

  document.addEventListener('DOMContentLoaded', function() {
    const modalEl = document.getElementById('memberModal');

    if (modalEl && window.bootstrap) {
      const modal = new bootstrap.Modal(modalEl);
      modal.show();
    }
  });
})();

(function(){
  const form = document.getElementById('addMemberForm');
  const btn = document.getElementById('saveMemberBtn');

  if (!form || !btn) return;

  form.addEventListener('submit', function() {
    btn.disabled = true;
    btn.innerHTML = '<span class="spinner-border spinner-border-sm me-1" aria-hidden="true"></span> Saving...';
  });
})();
</script>

<?php include __DIR__ . '/../includes/footer.php'; ?>
