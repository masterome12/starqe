<?php
require_once 'config/config.php';
if (isLoggedIn()) { header('Location: '.BASE_URL.'/dashboard.php'); exit; }
$pageTitle = 'Register'; $activePage = 'register';
$settings  = getSettings();
include 'includes/header.php';
?>
<meta name="base-url" content="<?= BASE_URL ?>">
<meta name="csrf"     content="<?= csrf() ?>">
<div class="auth-wrap">
  <div class="auth-card" style="max-width:460px">
    <div class="auth-logo"><i class="bi bi-ev-station-fill" style="color:var(--green)"></i> STAR<span style="color:var(--green)">QE</span></div>
    <h4 class="text-center mb-1" style="font-size:1.2rem">Create your account</h4>
    <p class="text-center text-muted mb-4" style="font-size:.85rem">Start finding and booking EV stations</p>
    <div id="reg-alert" class="alert alert-danger d-none"></div>
    <div class="mb-3">
      <label class="lbl">Full Name</label>
      <input type="text" class="inp" id="rn" placeholder="Juan dela Cruz">
    </div>
    <div class="mb-3">
      <label class="lbl">Email</label>
      <input type="email" class="inp" id="re" placeholder="you@example.com">
    </div>
    <div class="mb-3">
      <label class="lbl">Password</label>
      <input type="password" class="inp" id="rp" placeholder="Min. 8 chars, 1 uppercase, 1 number" oninput="pwStrength(this.value)">
      <div style="margin-top:.4rem;height:4px;border-radius:99px;background:var(--border);overflow:hidden"><div id="pw-bar" style="height:100%;width:0;transition:width .3s,background .3s;border-radius:99px"></div></div>
      <div id="pw-lbl" style="font-size:.72rem;margin-top:.25rem;color:var(--muted)"></div>
    </div>
    <div class="mb-4">
      <label class="lbl">Confirm Password</label>
      <input type="password" class="inp" id="rc" placeholder="Repeat password">
    </div>
    <button class="btn-green btn w-100 py-2" id="reg-btn" onclick="doRegister()"><i class="bi bi-person-plus me-2"></i>Create Account</button>
    <div class="text-center mt-3" style="font-size:.85rem;color:var(--muted)">
      Have an account? <a href="<?= BASE_URL ?>/login.php" style="color:var(--green);font-weight:600">Sign in</a>
    </div>
  </div>
</div>
<?php include 'includes/footer.php'; ?>
<script>
function pwStrength(pw){
  let s=0;
  if(pw.length>=8)s++;if(/[A-Z]/.test(pw))s++;if(/[a-z]/.test(pw))s++;if(/[0-9]/.test(pw))s++;if(/[^A-Za-z0-9]/.test(pw))s++;
  const lvls=[{w:'20%',c:'#ff4444',t:'Very weak'},{w:'40%',c:'#ff8c00',t:'Weak'},{w:'60%',c:'#ffd60a',t:'Fair'},{w:'80%',c:'#00c070',t:'Strong'},{w:'100%',c:'#00964f',t:'Very strong'}];
  const l=lvls[Math.max(0,Math.min(s-1,4))];
  document.getElementById('pw-bar').style.cssText=`height:100%;width:${pw?l.w:'0'};background:${l.c};border-radius:99px`;
  document.getElementById('pw-lbl').style.color=l.c;
  document.getElementById('pw-lbl').textContent=pw?l.t:'';
}
async function doRegister(){
  const btn=document.getElementById('reg-btn');
  const alr=document.getElementById('reg-alert');
  btn.disabled=true; btn.innerHTML='<span class="spin-sm"></span>Creating account...';
  alr.classList.add('d-none');
  const res=await APP.post('<?= BASE_URL ?>/api/auth.php',{action:'register',fullname:document.getElementById('rn').value,email:document.getElementById('re').value,password:document.getElementById('rp').value,confirm_password:document.getElementById('rc').value});
  if(res.success){APP.toast('Welcome to STARQE!','success');setTimeout(()=>window.location=res.data.redirect,800);}
  else{alr.textContent=res.message;alr.classList.remove('d-none');btn.disabled=false;btn.innerHTML='<i class="bi bi-person-plus me-2"></i>Create Account';}
}
</script>
