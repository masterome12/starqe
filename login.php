<?php
require_once 'config/config.php';
// Guest shortcut
if (!empty($_GET['guest'])) {
    session_regenerate_id(true);
    $_SESSION['role']='guest'; $_SESSION['fullname']='Guest';
    header('Location: '.BASE_URL.'/map.php'); exit;
}
if (isLoggedIn()) { header('Location: '.BASE_URL.'/dashboard.php'); exit; }
$pageTitle = 'Login'; $activePage = 'login';
$settings  = getSettings();
include 'includes/header.php';
?>
<meta name="base-url" content="<?= BASE_URL ?>">
<meta name="csrf"     content="<?= csrf() ?>">
<div class="auth-wrap">
  <div class="auth-card">
    <div class="auth-logo"><i class="bi bi-ev-station-fill" style="color:var(--green)"></i> STAR<span style="color:var(--green)">QE</span></div>
    <h4 class="text-center mb-1" style="font-size:1.2rem">Welcome back</h4>
    <p class="text-center text-muted mb-4" style="font-size:.85rem">Sign in to your account</p>
    <div id="login-alert" class="alert alert-danger d-none"></div>
    <div class="mb-3">
      <label class="lbl">Email</label>
      <input type="email" class="inp" id="le" placeholder="you@example.com" value="admin@starqe.ph">
    </div>
    <div class="mb-4">
      <label class="lbl">Password</label>
      <div class="position-relative">
        <input type="password" class="inp" id="lp" placeholder="••••••••" value="password">
        <button type="button" onclick="let i=document.getElementById('lp');i.type=i.type==='password'?'text':'password'" style="position:absolute;right:.75rem;top:50%;transform:translateY(-50%);background:none;border:none;color:#aaa;cursor:pointer;padding:0"><i class="bi bi-eye"></i></button>
      </div>
    </div>
    <button class="btn-green btn w-100 py-2" id="login-btn" onclick="doLogin()"><i class="bi bi-box-arrow-in-right me-2"></i>Sign In</button>
    <div class="text-center mt-3" style="font-size:.85rem;color:var(--muted)">
      No account? <a href="<?= BASE_URL ?>/register.php" style="color:var(--green);font-weight:600">Register free</a>
    </div>
    <div class="text-center mt-2">
      <a href="<?= BASE_URL ?>/login.php?guest=1" style="font-size:.82rem;color:var(--muted)"><i class="bi bi-eye me-1"></i>Browse as Guest</a>
    </div>
    <div class="mt-4 p-3 rounded" style="background:var(--bg);border:1px solid var(--border);font-size:.8rem">
      <div style="font-weight:700;font-size:.72rem;text-transform:uppercase;letter-spacing:.05em;color:var(--muted);margin-bottom:.4rem">Demo Credentials</div>
      <div><b>Admin:</b> admin@starqe.ph / password</div>
      <div><b>User:</b> juan@example.com / password</div>
    </div>
  </div>
</div>
<?php include 'includes/footer.php'; ?>
<script>
async function doLogin(){
  const btn=document.getElementById('login-btn');
  const alr=document.getElementById('login-alert');
  btn.disabled=true; btn.innerHTML='<span class="spin-sm"></span>Signing in...';
  alr.classList.add('d-none');
  const res=await APP.post('<?= BASE_URL ?>/api/auth.php',{action:'login',email:document.getElementById('le').value,password:document.getElementById('lp').value});
  if(res.success){APP.toast('Login successful!','success');setTimeout(()=>window.location=res.data.redirect,700);}
  else{alr.textContent=res.message;alr.classList.remove('d-none');btn.disabled=false;btn.innerHTML='<i class="bi bi-box-arrow-in-right me-2"></i>Sign In';}
}
document.addEventListener('keydown',e=>{if(e.key==='Enter')doLogin();});
</script>
