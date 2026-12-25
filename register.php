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
    <div class="auth-logo"><i class="bi bi-ev-station-fill" style="color:var(--blue)"></i> STAR<span style="color:var(--blue)">QE</span></div>
    <h4 class="text-center mb-1" style="font-size:1.2rem">Create your account</h4>
    <p class="text-center text-muted mb-4" style="font-size:.85rem">Start finding and booking EV stations</p>
    <form id="reg-form" onsubmit="event.preventDefault();doRegister()">
    <div id="reg-alert" class="alert alert-danger d-none" role="alert" aria-live="assertive"></div>
    <div class="mb-3">
      <label class="lbl" for="rn">Full Name</label>
      <input type="text" class="inp" id="rn" name="fullname" placeholder="Juan dela Cruz" maxlength="120" autocomplete="name" required>
    </div>
    <div class="mb-3">
      <label class="lbl" for="re">Email</label>
      <input type="email" class="inp" id="re" name="email" autocapitalize="none" spellcheck="false" placeholder="you@example.com" maxlength="180" autocomplete="email" required>
    </div>
    <div class="mb-3">
      <label class="lbl" for="rp">Password</label>
      <input type="password" class="inp" id="rp" name="password" placeholder="Min. 8 chars, 1 uppercase, 1 number" autocomplete="new-password" minlength="8" required oninput="pwStrength(this.value)">
      <div style="margin-top:.4rem;height:4px;border-radius:99px;background:var(--border);overflow:hidden"><div id="pw-bar" style="height:100%;width:0;transition:width .3s,background .3s;border-radius:99px"></div></div>
      <div id="pw-lbl" style="font-size:.72rem;margin-top:.25rem;color:var(--muted)"></div>
    </div>
    <div class="mb-4">
      <label class="lbl" for="rc">Confirm Password</label>
      <input type="password" class="inp" id="rc" name="confirm_password" placeholder="Repeat password" autocomplete="new-password" required>
    </div>
    <button type="submit" class="btn-green btn w-100 py-2" id="reg-btn"><i class="bi bi-person-plus me-2" aria-hidden="true"></i>Create Account</button>
    </form>
    <div class="text-center mt-3" style="font-size:.85rem;color:var(--muted)">
      Have an account? <a href="<?= BASE_URL ?>/login.php" style="font-weight:600">Sign in</a>
    </div>
  </div>
</div>
<?php include 'includes/footer.php'; ?>
<script>
function pwStrength(pw){
  let s=0;
  if(pw.length>=8)s++;if(/[A-Z]/.test(pw))s++;if(/[a-z]/.test(pw))s++;if(/[0-9]/.test(pw))s++;if(/[^A-Za-z0-9]/.test(pw))s++;
  const lvls=[{w:'20%',c:'#e41e3f',t:'Very weak'},{w:'40%',c:'#f7b928',t:'Weak'},{w:'60%',c:'#ffd60a',t:'Fair'},{w:'80%',c:'#31a24c',t:'Strong'},{w:'100%',c:'#2b8c42',t:'Very strong'}];
  const l=lvls[Math.max(0,Math.min(s-1,4))];
  document.getElementById('pw-bar').style.cssText=`height:100%;width:${pw?l.w:'0'};background:${l.c};border-radius:99px`;
  document.getElementById('pw-lbl').style.color=l.c;
  document.getElementById('pw-lbl').textContent=pw?l.t:'';
}
function regFail(alr, btn, msg, fieldId){
  alr.textContent=msg; alr.classList.remove('d-none');
  btn.disabled=false; btn.innerHTML='<i class="bi bi-person-plus me-2"></i>Create Account';
  // Point at the field rather than leaving a banner above a four-field form.
  document.querySelectorAll('#reg-form .inp').forEach(i=>i.classList.remove('is-invalid'));
  if(fieldId){ const f=document.getElementById(fieldId); f?.classList.add('is-invalid'); f?.focus(); }
}
async function doRegister(){
  const btn=document.getElementById('reg-btn');
  const alr=document.getElementById('reg-alert');
  if(btn.disabled) return;
  btn.disabled=true; btn.innerHTML='<span class="spin-sm"></span>Creating account...';
  alr.classList.add('d-none');
  // Inline, per-field errors (see REG_V below) rather than one banner
  // naming a single problem at a time.
  if(!REG_V.validateAll()){ btn.disabled=false; btn.innerHTML=REG_BTN_LABEL; return; }
  const res=await APP.post('<?= BASE_URL ?>/api/auth.php',{action:'register',fullname:document.getElementById('rn').value,email:document.getElementById('re').value,password:document.getElementById('rp').value,confirm_password:document.getElementById('rc').value});
  if(res.success){APP.toast('Welcome to STARQE!','success');setTimeout(()=>window.location=res.data.redirect,800);}
  else regFail(alr,btn,res.message,res.message.toLowerCase().includes('email')?'re':res.message.toLowerCase().includes('password')?'rp':'rn');
}

// Rules mirror api/auth.php's register branch, so the client can't let
// through anything the server would reject (and vice versa).
const REG_BTN_LABEL = document.getElementById('reg-btn').innerHTML;
const R = APP.rules;
const REG_V = APP.forms.attach({
  rn: [R.required('Full name'), R.minLen(2,'Full name'), R.maxLen(100,'Full name')],
  re: [R.required('Email'), R.email()],
  rp: [R.required('Password'), R.minLen(8,'Password'), R.upper(), R.digit()],
  rc: [R.required('Confirm password'), R.matches('rp','Passwords')],
});
</script>
