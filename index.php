<?php
session_start();
require_once __DIR__ . "/config.php";

// Redirect if already logged in
if (isset($_SESSION['user_id'])) {
    switch ($_SESSION['role'] ?? '') {
        case 'admin':
            header("Location: " . BASE_URL . "/dashboard/admin.php");
            break;
        case 'program_admin':
            header("Location: " . BASE_URL . "/dashboard/program_admin.php");
            break;
        case 'executive_admin':
            header("Location: " . BASE_URL . "/dashboard/executive_admin.php");
            break;
        default:
            header("Location: " . BASE_URL . "/dashboard/admin.php");
            break;
    }
    exit();
}

// Error message from login.php
$error = "";
if (isset($_GET['error'])) {
    $error = htmlspecialchars((string)$_GET['error'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8" />
<meta name="viewport" content="width=device-width, initial-scale=1.0" />
<title>Donor Management System</title>

<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">

<style>
:root{
  --bg:#f5f7fb;
  --card:#ffffff;
  --border: rgba(15,23,42,.10);
  --text: rgba(15,23,42,.92);
  --muted: rgba(15,23,42,.60);
  --primary:#198754; /* Bootstrap-like green */
  --primaryHover:#157347;
  --danger:#dc3545;
  --shadow: 0 10px 22px rgba(15,23,42,.08);
  --radius: 14px;
}

*{ box-sizing:border-box; margin:0; padding:0; font-family:Inter,system-ui,-apple-system,Segoe UI,Roboto,Arial,sans-serif; }

body{
  min-height:100vh;
  background: var(--bg);
  display:flex;
  align-items:center;
  justify-content:center;
  padding: 20px;
  color: var(--text);
}

/* Layout */
.wrap{
  width: 100%;
  max-width: 980px;
  display:grid;
  grid-template-columns: 1.1fr .9fr;
  gap: 18px;
  align-items: stretch;
}

.info{
  background: var(--card);
  border: 1px solid var(--border);
  border-radius: var(--radius);
  box-shadow: var(--shadow);
  padding: 22px;
}

.info h1{
  font-size: 1.55rem;
  font-weight: 800;
  letter-spacing: -0.02em;
  margin-bottom: 10px;
}

.info p{
  color: var(--muted);
  line-height: 1.6;
  max-width: 54ch;
}

.points{
  margin-top: 14px;
  display:grid;
  gap: 10px;
  color: var(--muted);
  font-size: .95rem;
}

.point{
  display:flex;
  gap: 10px;
  align-items:flex-start;
}
.bullet{
  width: 10px;
  height: 10px;
  border-radius: 50%;
  margin-top: 7px;
  background: var(--primary);
  flex: 0 0 auto;
  box-shadow: 0 0 0 5px rgba(25,135,84,.12);
}

.card{
  background: var(--card);
  border: 1px solid var(--border);
  border-radius: var(--radius);
  box-shadow: var(--shadow);
  padding: 22px;
}

/* Brand */
.brand{
  display:flex;
  align-items:center;
  gap: 12px;
  margin-bottom: 14px;
}
.logo{
  width: 44px;
  height: 44px;
  border-radius: 12px;
  border: 1px solid var(--border);
  background: #fff;
  display:grid;
  place-items:center;
  overflow:hidden;
}
.logo img{
  width:100%;
  height:100%;
  object-fit:contain;
  padding: 6px;
}
.brandTitle strong{
  display:block;
  font-size: 1.05rem;
  font-weight: 800;
}
.brandTitle span{
  display:block;
  font-size: .88rem;
  color: var(--muted);
  margin-top: 2px;
}

/* Alert */
.alert{
  margin: 10px 0 12px;
  padding: 10px 12px;
  border-radius: 12px;
  font-size: .92rem;
  border: 1px solid rgba(220,53,69,.22);
  background: rgba(220,53,69,.08);
  color: #8a1f2b;
}

/* Form */
.form{
  display:grid;
  gap: 12px;
}

label{
  display:block;
  font-size: .86rem;
  font-weight: 600;
  color: var(--muted);
  margin-bottom: 6px;
}

.control{
  position: relative;
}

.input{
  width: 100%;
  height: 44px;
  padding: 0 44px 0 12px;
  border-radius: 10px;
  border: 1px solid var(--border);
  outline: none;
  background:#fff;
  color: var(--text);
  font-size: .95rem;
}
.input:focus{
  border-color: rgba(25,135,84,.45);
  box-shadow: 0 0 0 .25rem rgba(25,135,84,.12);
}

.iconBtn{
  position:absolute;
  right: 10px;
  top: 50%;
  transform: translateY(-50%);
  width: 34px;
  height: 34px;
  border-radius: 10px;
  border: 1px solid var(--border);
  background: #fff;
  cursor: pointer;
  display:grid;
  place-items:center;
}
.iconBtn:hover{
  background: rgba(15,23,42,.04);
}

.icon{
  width: 18px;
  height: 18px;
  stroke: rgba(15,23,42,.80);
  stroke-width: 2;
  fill: none;
  stroke-linecap: round;
  stroke-linejoin: round;
}

/* Button */
.btn{
  height: 44px;
  border: none;
  border-radius: 10px;
  background: var(--primary);
  color: #fff;
  font-weight: 800;
  cursor: pointer;
}
.btn:hover{ background: var(--primaryHover); }
.btn:active{ transform: translateY(1px); }

.meta{
  margin-top: 8px;
  display:flex;
  justify-content:space-between;
  gap: 10px;
  flex-wrap:wrap;
  align-items:center;
}

.link{
  color: rgba(15,23,42,.82);
  text-decoration:none;
  font-size: .90rem;
}
.link:hover{ text-decoration: underline; }

.footer{
  margin-top: 14px;
  color: var(--muted);
  font-size: .82rem;
  text-align:center;
}

/* Responsive */
@media (max-width: 900px){
  .wrap{ grid-template-columns: 1fr; }
}
</style>
</head>
<body>

<div class="wrap">

  <section class="info" aria-hidden="true">
    <h1>Donor Management System</h1>
    <p>
      Manage donors, record donations, and generate reports in one place.
      Please sign in to continue.
    </p>

    <div class="points">
      <div class="point"><span class="bullet"></span><span>Quick donor search and donation history</span></div>
      <div class="point"><span class="bullet"></span><span>Role-based access (Admin / Program / Executive)</span></div>
      <div class="point"><span class="bullet"></span><span>Export-ready reports for summaries and breakdowns</span></div>
    </div>
  </section>

  <main class="card">
    <div class="brand">
      <div class="logo">
        <img src="<?= BASE_URL ?>/assets/images/logo.png"
             alt="Logo"
             onerror="this.style.display='none'; this.parentElement.textContent='PB';" />
      </div>
      <div class="brandTitle">
        <strong>Sign in</strong>
        <span>Use your account credentials</span>
      </div>
    </div>

    <?php if ($error): ?>
      <div class="alert" role="alert"><?= $error ?></div>
    <?php endif; ?>

    <form class="form" method="POST" action="<?= BASE_URL ?>/auth/login.php" autocomplete="on">
      <div class="field">
        <label for="email">Email address</label>
        <div class="control">
          <input class="input" type="email" id="email" name="email" placeholder="you@example.com" required autocomplete="email">
        </div>
      </div>

      <div class="field">
        <label for="password">Password</label>
        <div class="control">
          <input class="input" type="password" id="password" name="password" placeholder="Enter your password" required autocomplete="current-password">
          <button type="button" class="iconBtn" onclick="togglePassword()" aria-label="Show or hide password">
            <svg id="eyeIcon" class="icon" viewBox="0 0 24 24" aria-hidden="true">
              <path d="M2 12s3.5-7 10-7 10 7 10 7-3.5 7-10 7S2 12 2 12Z"></path>
              <circle cx="12" cy="12" r="3"></circle>
            </svg>
          </button>
        </div>
      </div>

      <button class="btn" type="submit">Sign in</button>

      <div class="meta">
        <a class="link" href="<?= BASE_URL ?>/auth/register.php">Create an account</a>
      </div>

      <div class="footer">
        © <?= date('Y') ?> PB • All rights reserved
      </div>
    </form>
  </main>

</div>

<script>
function togglePassword() {
  const pwd = document.getElementById('password');
  const icon = document.getElementById('eyeIcon');

  const show = (pwd.type === 'password');
  pwd.type = show ? 'text' : 'password';

  icon.innerHTML = show
    ? `
      <path d="M2 12s3.5-7 10-7 10 7 10 7-3.5 7-10 7S2 12 2 12Z"></path>
      <circle cx="12" cy="12" r="3"></circle>
      <path d="M4 4l16 16"></path>
    `
    : `
      <path d="M2 12s3.5-7 10-7 10 7 10 7-3.5 7-10 7S2 12 2 12Z"></path>
      <circle cx="12" cy="12" r="3"></circle>
    `;
}
</script>
</body>
</html>
