<?php
require_once 'config/config.php';
// Guest shortcut
if (!empty($_GET['guest'])) {
    session_regenerate_id(true);
    $_SESSION['role']='guest'; $_SESSION['fullname']='Guest';
    header('Location: '.BASE_URL.'/map.php'); exit;
}
if (isLoggedIn()) { header('Location: '.BASE_URL.'/dashboard.php'); exit; }
// Set on a previous "keep me signed in" sign-in so the form can
// pre-fill it. Only the address is ever stored.
$rememberedEmail = $_COOKIE[REMEMBER_EMAIL_COOKIE] ?? '';
$pageTitle = 'Login'; $activePage = 'login';
$settings  = getSettings();
include 'includes/header.php';
?>
<meta name="base-url" content="<?= BASE_URL ?>">
<meta name="csrf"     content="<?= csrf() ?>">
<div class="auth-wrap">
  <div class="auth-card">
    <h1>Sign in</h1>
    <p class="sub">Book chargers and keep track of your visits.</p>
    <form id="login-form" data-submit="login" novalidate>
      <div id="login-alert" class="alert alert-danger d-none" role="alert" aria-live="assertive"></div>
      <div class="mb-3">
        <label class="lbl" for="le">Email</label>
        <?php /* "username", not "email": it is what tells the browser's
                 password manager that this address and the password below
                 belong together, so it can save and fill them as a pair. */ ?>
        <input type="email" class="inp" id="le" name="email" value="<?= clean($rememberedEmail) ?>" maxlength="180" autocomplete="username" autocapitalize="none" spellcheck="false">
      </div>
      <div class="mb-3">
        <label class="lbl" for="lp">Password</label>
        <input type="password" class="inp" id="lp" name="password" autocomplete="current-password">
      </div>
      <div class="form-check mb-3">
        <input class="form-check-input" type="checkbox" id="lr" name="remember" value="1" aria-describedby="lr-help" <?= $rememberedEmail ? 'checked' : '' ?>>
        <label class="form-check-label" for="lr">Remember me</label>
        <div class="field-hint mt-0" id="lr-help">Stay signed in for <?= REMEMBER_DAYS ?> days. Your browser may offer to save your password. Leave this off on a shared device.</div>
      </div>
      <button type="submit" class="btn-green btn w-100" id="login-btn">Sign in</button>
    </form>
    <div class="mt-3 pt-3 border-top text-center" style="font-size:.92rem">
      No account yet?
      <a href="<?= BASE_URL ?>/register.php" class="btn btn-outline-secondary w-100 mt-2 mb-3">Create account</a>
      Or <a href="<?= BASE_URL ?>/login.php?guest=1">look at the map as a guest</a>.
    </div>
  </div>
</div>
<?php include 'includes/footer.php'; ?>
<script>
// Only checks that something usable was typed. Saying a password "looks
// too short" here would reveal the policy and be wrong for older accounts.
const LOGIN_V = APP.forms.attach({
  le: [APP.rules.required('Email'), APP.rules.email()],
  lp: [APP.rules.required('Password')],
});
const field = id => document.getElementById(id);

// With "Remember me" on, hand the sign-in to the browser's own password
// manager, which asks the user before saving. The site itself never keeps
// the password. Browsers without this feature use their normal prompt.
async function offerToSavePassword() {
  if (!window.PasswordCredential) return;
  try {
    const cred = new PasswordCredential({id: field('le').value, password: field('lp').value, name: field('le').value});
    await Promise.race([navigator.credentials.store(cred), new Promise(done => setTimeout(done, 1500))]);
  } catch (e) { /* saving is optional; signing in already worked */ }
}

APP.on({
  async login() {
    APP.forms.banner('login-alert');
    if (!LOGIN_V.validateAll()) return;
    await APP.withLock(field('login-btn'), async () => {
      const res = await APP.post('<?= BASE_URL ?>/api/auth.php', {
        action: 'login', email: field('le').value, password: field('lp').value,
        remember: field('lr').checked ? 1 : ''
      });
      if (res.success) {
        if (field('lr').checked) await offerToSavePassword();
        window.location = res.data.redirect;
        return new Promise(() => {});   // stay locked while the page changes
      }
      APP.forms.banner('login-alert', res.message);
      field('lp').select();
    }, 'Signing in…');
  }
});
</script>
