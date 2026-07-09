<?php
session_start();
require_once __DIR__ . "/config.php";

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

function e(string $value): string {
    return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

$error = "";
if (isset($_GET['error'])) {
    $error = e((string)$_GET['error']);
}

$baseUrl = rtrim((string)BASE_URL, '/');
$logoUrl = $baseUrl . "/assets/images/logo.png";
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>PB System Login</title>

<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800;900&display=swap" rel="stylesheet">

<style>
:root{
  --bg:#f3f7f4;
  --card:#ffffff;
  --text:#102016;
  --muted:#647067;
  --border:rgba(16,32,22,.10);
  --green:#15803d;
  --green-dark:#14532d;
  --green-soft:#dcfce7;
  --danger:#dc3545;
  --danger-bg:#fff1f2;
  --shadow:0 24px 70px rgba(15,23,42,.14);
  --radius:24px;
}

*{
  box-sizing:border-box;
  margin:0;
  padding:0;
  font-family:Inter,system-ui,-apple-system,BlinkMacSystemFont,"Segoe UI",sans-serif;
}

body{
  min-height:100vh;
  display:flex;
  align-items:center;
  justify-content:center;
  padding:24px;
  color:var(--text);
  background:
    radial-gradient(circle at top left, rgba(21,128,61,.20), transparent 36%),
    radial-gradient(circle at bottom right, rgba(20,83,45,.18), transparent 34%),
    linear-gradient(135deg, #f8fafc, var(--bg));
}

.login-shell{
  width:100%;
  max-width:1050px;
  min-height:620px;
  display:grid;
  grid-template-columns:1.05fr .95fr;
  background:rgba(255,255,255,.72);
  border:1px solid rgba(255,255,255,.75);
  border-radius:32px;
  overflow:hidden;
  box-shadow:var(--shadow);
  backdrop-filter:blur(18px);
}

.hero{
  position:relative;
  padding:42px;
  color:#fff;
  background:
    linear-gradient(135deg, rgba(20,83,45,.96), rgba(21,128,61,.88)),
    url("<?= e($logoUrl) ?>");
  background-size:cover;
  background-position:center;
  display:flex;
  flex-direction:column;
  justify-content:space-between;
  overflow:hidden;
}

.hero::before{
  content:"";
  position:absolute;
  inset:0;
  background:
    radial-gradient(circle at 20% 20%, rgba(255,255,255,.18), transparent 24%),
    radial-gradient(circle at 90% 80%, rgba(255,255,255,.12), transparent 28%);
  pointer-events:none;
}

.hero-content,
.hero-footer{
  position:relative;
  z-index:1;
}

.hero-badge{
  width:max-content;
  padding:8px 12px;
  border-radius:999px;
  background:rgba(255,255,255,.16);
  border:1px solid rgba(255,255,255,.24);
  font-size:.82rem;
  font-weight:700;
  margin-bottom:24px;
}

.hero h1{
  max-width:520px;
  font-size:clamp(2rem, 4vw, 3.4rem);
  line-height:1;
  letter-spacing:-.06em;
  font-weight:900;
}

.hero p{
  margin-top:18px;
  max-width:460px;
  color:rgba(255,255,255,.82);
  line-height:1.7;
  font-size:1rem;
}

.hero-list{
  margin-top:28px;
  display:grid;
  gap:13px;
}

.hero-item{
  display:flex;
  align-items:center;
  gap:11px;
  color:rgba(255,255,255,.90);
  font-size:.94rem;
  font-weight:600;
}

.check{
  width:24px;
  height:24px;
  border-radius:999px;
  background:rgba(255,255,255,.18);
  display:grid;
  place-items:center;
  flex:0 0 auto;
}

.hero-footer{
  font-size:.86rem;
  color:rgba(255,255,255,.70);
}

.login-panel{
  padding:42px;
  background:rgba(255,255,255,.88);
  display:flex;
  align-items:center;
  justify-content:center;
}

.login-card{
  width:100%;
  max-width:410px;
}

.brand{
  display:flex;
  align-items:center;
  gap:14px;
  margin-bottom:28px;
}

.logo{
  width: 72px;
  height: 72px;
  border-radius: 0;
  background: transparent;
  border: none;
  display: flex;
  align-items: center;
  justify-content: center;
  overflow: visible;
  box-shadow: none;
  flex: 0 0 auto;
}

.logo img{
  width: 72px;
  height: 72px;
  object-fit: contain;
  padding: 0;
  display: block;
}

.brand{
  display: flex;
  align-items: center;
  gap: 12px;
  margin-bottom: 28px;
}

.brand-title{
  font-size:1.18rem;
  font-weight:900;
  letter-spacing:-.03em;
}

.brand-subtitle{
  margin-top:3px;
  color:var(--muted);
  font-size:.9rem;
}

.form-title{
  font-size:1.9rem;
  font-weight:900;
  letter-spacing:-.05em;
  margin-bottom:8px;
}

.form-desc{
  color:var(--muted);
  line-height:1.5;
  margin-bottom:22px;
}

.alert{
  margin-bottom:18px;
  padding:12px 14px;
  border-radius:14px;
  background:var(--danger-bg);
  border:1px solid rgba(220,53,69,.22);
  color:#9f1239;
  font-size:.92rem;
  font-weight:600;
}

.form{
  display:grid;
  gap:16px;
}

label{
  display:block;
  margin-bottom:7px;
  color:#344139;
  font-size:.9rem;
  font-weight:800;
}

.control{
  position:relative;
}

.input{
  width:100%;
  height:50px;
  border:1px solid var(--border);
  border-radius:14px;
  background:#fff;
  color:var(--text);
  padding:0 48px 0 14px;
  font-size:.96rem;
  outline:none;
  transition:.18s ease;
}

.input:focus{
  border-color:rgba(21,128,61,.55);
  box-shadow:0 0 0 4px rgba(21,128,61,.12);
}

.input::placeholder{
  color:rgba(100,112,103,.65);
}

.icon-btn{
  position:absolute;
  right:9px;
  top:50%;
  transform:translateY(-50%);
  width:36px;
  height:36px;
  border-radius:12px;
  border:1px solid transparent;
  background:transparent;
  cursor:pointer;
  color:var(--muted);
  display:grid;
  place-items:center;
}

.icon-btn:hover{
  background:#f3f4f6;
  color:var(--text);
}

.btn{
  height:52px;
  border:0;
  border-radius:15px;
  background:linear-gradient(135deg, var(--green), var(--green-dark));
  color:#fff;
  font-weight:900;
  font-size:.98rem;
  cursor:pointer;
  box-shadow:0 14px 28px rgba(21,128,61,.25);
  transition:.18s ease;
}

.btn:hover{
  transform:translateY(-1px);
  box-shadow:0 18px 34px rgba(21,128,61,.30);
}

.btn:active{
  transform:translateY(0);
}

.meta{
  margin-top:16px;
  display:flex;
  justify-content:center;
  gap:8px;
  flex-wrap:wrap;
  color:var(--muted);
  font-size:.9rem;
}

.meta a{
  color:var(--green-dark);
  font-weight:800;
  text-decoration:none;
}

.meta a:hover{
  text-decoration:underline;
}

.footer{
    margin-top:28px;
    text-align:center;
    color:var(--muted);
    font-size:.82rem;
    line-height:1.7;
}

.developer-link{
    color:var(--green-dark);
    font-weight:700;
    text-decoration:none;
    transition:.2s ease;
}

.developer-link:hover{
    color:var(--green);
    text-decoration:underline;
}

@media (max-width:900px){
  body{
    padding:16px;
    align-items:flex-start;
  }

  .login-shell{
    grid-template-columns:1fr;
    min-height:auto;
    border-radius:24px;
  }

  .hero{
    padding:30px;
    min-height:320px;
  }

  .login-panel{
    padding:30px;
  }
}

@media (max-width:520px){
  .hero{
    display:none;
  }

  .login-panel{
    padding:24px;
  }

  .login-shell{
    border-radius:20px;
  }

  .brand{
    align-items:flex-start;
  }

  .form-title{
    font-size:1.65rem;
  }
}
</style>
</head>

<body>

<div class="login-shell">

  <section class="hero">
    <div class="hero-content">

      <h1>Manage donors and donations with confidence.</h1>

      <p>
        A secure and organized system for member records, donation tracking,
        approvals, reports, and database management.
      </p>

      <div class="hero-list">
        <div class="hero-item">
          <span class="check">✓</span>
          <span>Centralized donor and member records</span>
        </div>
        <div class="hero-item">
          <span class="check">✓</span>
          <span>Role-based access for authorized users</span>
        </div>
        <div class="hero-item">
          <span class="check">✓</span>
          <span>Clean reports for monitoring and export</span>
        </div>
      </div>
    </div>

    <div class="hero-footer">
      Pondong Batangan Management System
    </div>
  </section>

  <main class="login-panel">
    <div class="login-card">

      <div class="brand">
        <div class="logo">
          <img
            src="<?= e($logoUrl) ?>"
            alt="PB System Logo"
            onerror="this.remove(); this.parentElement.innerHTML='<span class=&quot;logo-fallback&quot;>PB</span>';"
          >
        </div>

        <div>
          <div class="brand-title">PB System</div>
          <div class="brand-subtitle">Member & Donor Management</div>
        </div>
      </div>

      <h2 class="form-title">Welcome back</h2>
      <p class="form-desc">Sign in using your registered account credentials.</p>

      <?php if ($error): ?>
        <div class="alert" role="alert"><?= $error ?></div>
      <?php endif; ?>

      <form class="form" method="POST" action="<?= e($baseUrl) ?>/auth/login.php" autocomplete="on">

        <div>
          <label for="email">Email address</label>
          <div class="control">
            <input
              class="input"
              type="email"
              id="email"
              name="email"
              placeholder="you@example.com"
              required
              autocomplete="email"
              autofocus
            >
          </div>
        </div>

        <div>
          <label for="password">Password</label>
          <div class="control">
            <input
              class="input"
              type="password"
              id="password"
              name="password"
              placeholder="Enter your password"
              required
              autocomplete="current-password"
            >

            <button type="button" class="icon-btn" onclick="togglePassword()" aria-label="Show password">
              <svg id="eyeIcon" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                <path d="M2 12s3.5-7 10-7 10 7 10 7-3.5 7-10 7S2 12 2 12Z"></path>
                <circle cx="12" cy="12" r="3"></circle>
              </svg>
            </button>
          </div>
        </div>

        <button class="btn" type="submit">Sign in</button>

        <div class="meta">
          <span>Need access?</span>
          <a href="<?= e($baseUrl) ?>/auth/register.php">Create an account</a>
        </div>

        <div class="footer">
    © <?= date('Y') ?> PB System. All rights reserved.<br>
    Developed by
    <a href="https://xmoon0028.github.io/"
       target="_blank"
       rel="noopener noreferrer"
       class="developer-link">
        MoonDev
    </a>
</div>

      </form>

    </div>
  </main>

</div>

<script>
function togglePassword() {
  const password = document.getElementById('password');
  const icon = document.getElementById('eyeIcon');
  const button = document.querySelector('.icon-btn');

  const isHidden = password.type === 'password';
  password.type = isHidden ? 'text' : 'password';

  button.setAttribute('aria-label', isHidden ? 'Hide password' : 'Show password');

  icon.innerHTML = isHidden
    ? `
      <path d="M17.94 17.94A10.94 10.94 0 0 1 12 19C5.5 19 2 12 2 12a20.5 20.5 0 0 1 5.06-5.94"></path>
      <path d="M9.9 4.24A10.7 10.7 0 0 1 12 5c6.5 0 10 7 10 7a20.8 20.8 0 0 1-2.16 3.19"></path>
      <path d="M14.12 14.12A3 3 0 0 1 9.88 9.88"></path>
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