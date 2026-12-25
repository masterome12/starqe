<?php
require_once 'config/config.php';
// Guest shortcut
if (!empty($_GET['guest'])) {
    session_regenerate_id(true);
    $_SESSION['role']='guest'; $_SESSION['fullname']='Guest';
    header('Location: '.BASE_URL.'/map.php'); exit;
}
if (isLoggedIn()) { header('Location: '.BASE_URL.'/dashboard.php'); exit; }
// Set on a previous "keep me signed in" sign-in. Only the address is
// ever stored; the password lives in the browser's own password store.
$rememberedEmail = $_COOKIE[REMEMBER_EMAIL_COOKIE] ?? '';
$pageTitle = 'Login'; $activePage = 'login';
$settings  = getSettings();
include 'includes/header.php';
?>
<meta name="base-url" content="<?= BASE_URL ?>">
<meta name="csrf"     content="<?= csrf() ?>">
<div class="auth-wrap">
  <div class="auth-card">
    <div class="auth-logo"><i class="bi bi-ev-station-fill" style="color:var(--blue)"></i> STAR<span style="color:var(--blue)">QE</span></div>
    <h4 class="text-center mb-1" style="font-size:1.2rem">Welcome back</h4>
    <p class="text-center text-muted mb-4" style="font-size:.85rem">Sign in to your account</p>
    <form id="login-form" onsubmit="event.preventDefault();doLogin()">
    <div id="login-alert" class="alert alert-danger d-none" role="alert" aria-live="assertive"></div>
    <div class="mb-3">
      <label class="lbl" for="le">Email</label>
      <input type="email" class="inp" id="le" name="email" value="<?= clean($rememberedEmail) ?>" placeholder="you@example.com" autocomplete="email" autocapitalize="none" spellcheck="false">
    </div>
    <div class="mb-4">
      <label class="lbl" for="lp">Password</label>
      <div class="pw-wrap">
        <input type="password" class="inp" id="lp" name="password" placeholder="••••••••" autocomplete="current-password">
        <button type="button" class="pw-toggle" aria-label="Show password" aria-pressed="false"
                onclick="togglePw('lp', this)"><i class="bi bi-eye" aria-hidden="true"></i></button>
      </div>
    </div>
    <div class="form-check mb-3">
      <input class="form-check-input" type="checkbox" id="lr" name="remember" value="1" <?= $rememberedEmail ? 'checked' : '' ?>>
      <label class="form-check-label" for="lr" style="font-size:.85rem;color:var(--muted)">
        Keep me signed in
        <span class="d-block" style="font-size:.75rem;color:var(--light)">
          Stay signed in on this device for <?= REMEMBER_DAYS ?> days, so you skip this page entirely.
          Signing out ends it. Not for shared devices.
        </span>
      </label>
    </div>
    <?php /* Shown by JS only once a choice exists, so a first-time
             visitor isn't offered a reset for something never asked. */ ?>
    <div id="pw-pref-row" class="mb-3" style="display:none;font-size:.75rem;color:var(--light)">
      <span id="pw-pref-state"></span>
      <button type="button" id="pw-pref-reset" class="btn btn-sm p-0 align-baseline"
              style="font-size:.75rem;color:var(--blue-text);text-decoration:underline;background:none;border:none">Change</button>
    </div>
    <button type="submit" class="btn-green btn w-100 py-2" id="login-btn"><i class="bi bi-box-arrow-in-right me-2" aria-hidden="true"></i>Sign In</button>
    </form>
    <div class="text-center mt-3" style="font-size:.85rem;color:var(--muted)">
      No account? <a href="<?= BASE_URL ?>/register.php" style="font-weight:600">Register free</a>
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
  if(btn.disabled) return;
  btn.disabled=true; btn.innerHTML='<span class="spin-sm"></span>Signing in...';
  alr.classList.add('d-none');
  // Per-field inline errors instead of one combined banner.
  if(!LOGIN_V.validateAll()){
    btn.disabled=false;btn.innerHTML=LOGIN_BTN_LABEL;return;
  }
  const res=await APP.post('<?= BASE_URL ?>/api/auth.php',{action:'login',email:document.getElementById('le').value,password:document.getElementById('lp').value,remember:document.getElementById('lr').checked?1:''});
  if(res.success){
    // Ask the browser to save these credentials.
    //
    // This form calls preventDefault() and posts with fetch, so there is
    // no form submission for Chrome's save-password heuristic to observe
    // and it never offers to store anything — the name/autocomplete
    // attributes are necessary but not sufficient on their own. The
    // Credential Management API is the supported way to say so
    // explicitly for an AJAX sign-in. Available on localhost and HTTPS;
    // unsupported browsers just skip it.
    //
    // The browser keeps the password in its own encrypted store. We
    // deliberately never put it in a cookie or localStorage, where any
    // XSS on the page could read it back in plain text.
    const email = document.getElementById('le').value.trim();
    const pw    = document.getElementById('lp').value;
    const go    = () => { window.location = res.data.redirect; };

    // Ask before handing anything to the browser's password store. The
    // choice is remembered, so this is a one-time question per device
    // rather than something to dismiss on every sign-in.
    if (shouldAskToSavePassword()) {
      APP.dialog({
        type:'success',
        title:'Signed in',
        message:'Save your password in this browser so you don’t have to type it next time? '
              + 'It is kept in the browser’s own encrypted store — STARQE never stores it.',
        okText:'Save password',
        secondaryText:'No thanks',
        onOk:   ()=>{ setPasswordSavePref('allow'); savePasswordToBrowser(email, pw); },
        onClose:()=>{ if(getPasswordSavePref()!=='allow') setPasswordSavePref('deny'); go(); }
      });
      return;
    }
    // Already answered: honour it silently.
    if (getPasswordSavePref()==='allow') await savePasswordToBrowser(email, pw);
    APP.dialog({
      type:'success',
      title:'Signed in',
      message:'Welcome back! Taking you to your dashboard…',
      okText:'Continue',
      autoClose:1600,
      onClose:go
    });
    return;   // leave the button disabled; we're navigating away
  }
  // A locked account is the one case worth holding the screen for, so it
  // isn't missed the way a toast would be.
  APP.dialog({
    type:'error',
    title: res.data && res.data.locked_for ? 'Account locked' : 'Sign-in failed',
    message: res.message,
    okText:'Try again',
    onClose:()=>document.getElementById('lp').focus()
  });
  // Kept alongside the popup: it persists after the dialog closes and is
  // in an aria-live region, so the reason stays available.
  alr.textContent=res.message;alr.classList.remove('d-none');
  btn.disabled=false;btn.innerHTML=LOGIN_BTN_LABEL;
}
// Remembered answer to the save-password question. A preference, not a
// secret, so localStorage is the right place for it — unlike the
// password itself, which never goes near this page's storage.
const PW_PREF_KEY = 'starqe_pw_save';
function getPasswordSavePref(){
  try { return localStorage.getItem(PW_PREF_KEY); } catch(e) { return null; }
}
function setPasswordSavePref(v){
  try { localStorage.setItem(PW_PREF_KEY, v); } catch(e) {}
}
// Only worth asking when the browser can actually act on the answer.
function shouldAskToSavePassword(){
  if (!window.PasswordCredential || !navigator.credentials) return false;
  return getPasswordSavePref() === null;
}
// Surfaces the stored answer and lets it be revoked, so "No thanks" is
// not a one-way door.
(function renderPwPref(){
  const row = document.getElementById('pw-pref-row');
  if (!row || !window.PasswordCredential) return;
  const pref = getPasswordSavePref();
  if (!pref) return;                       // never asked yet
  row.style.display = 'block';
  document.getElementById('pw-pref-state').textContent =
    pref === 'allow'
      ? 'Saving your password in this browser is allowed.'
      : 'Saving your password in this browser is turned off.';
  document.getElementById('pw-pref-reset').onclick = () => {
    try { localStorage.removeItem(PW_PREF_KEY); } catch(e) {}
    row.style.display = 'none';
    APP.toast('You’ll be asked again after your next sign-in.','info');
  };
})();

// Hands the credentials to the browser's own password store, which is
// encrypted and OS-protected — unlike anything this page could keep.
// Every failure path is swallowed: the user is signed in either way and
// a declined or unsupported save must not interrupt that.
async function savePasswordToBrowser(email, password){
  try {
    if (!window.PasswordCredential || !navigator.credentials || !email || !password) return;
    await navigator.credentials.store(new PasswordCredential({
      id: email, password: password, name: email
    }));
  } catch (e) {
    // Declined, blocked by policy, or not a secure context — not fatal.
  }
}

// Enter is handled by the form below, scoped to its own fields.

// Login only checks shape, never credential strength: telling someone
// their password "looks too short" before submitting leaks the policy
// and is wrong for existing accounts predating it.
const LOGIN_BTN_LABEL = document.getElementById('login-btn').innerHTML;
const LOGIN_V = APP.forms.attach({
  le: [APP.rules.required('Email'), APP.rules.email()],
  lp: [APP.rules.required('Password')],
});
</script>
