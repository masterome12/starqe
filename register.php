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
  <div class="auth-card">
    <h1>Create an account</h1>
    <p class="sub">You need one to book a charger or save stations.</p>
    <form id="reg-form" data-submit="register" novalidate>
      <div id="reg-alert" class="alert alert-danger d-none" role="alert" aria-live="assertive"></div>
      <div class="mb-3">
        <label class="lbl" for="rn">Full name</label>
        <input type="text" class="inp" id="rn" name="fullname" maxlength="120" autocomplete="name">
      </div>
      <div class="mb-3">
        <label class="lbl" for="re">Email</label>
        <input type="email" class="inp" id="re" name="email" autocapitalize="none" spellcheck="false" maxlength="180" autocomplete="username">
      </div>
      <div class="mb-3">
        <label class="lbl" for="rp">Password</label>
        <input type="password" class="inp" id="rp" name="password" autocomplete="new-password" data-pw-rules>
      </div>
      <div class="mb-4">
        <label class="lbl" for="rc">Confirm password</label>
        <input type="password" class="inp" id="rc" name="confirm_password" autocomplete="new-password">
      </div>
      <button type="submit" class="btn-green btn w-100" id="reg-btn">Create account</button>
    </form>
    <div class="mt-3" style="font-size:.92rem">
      Already have an account? <a href="<?= BASE_URL ?>/login.php">Sign in</a>
    </div>
  </div>
</div>
<?php include 'includes/footer.php'; ?>
<script>
// Same rules as the register branch of api/auth.php.
const R = APP.rules;
const REG_V = APP.forms.attach({
  rn: [R.required('Full name'), R.minLen(2,'Full name'), R.maxLen(120,'Full name')],
  re: [R.required('Email'), R.email(), R.maxLen(180,'Email')],
  rp: [R.required('Password'), R.minLen(8,'Password'), R.upper(), R.digit()],
  rc: [R.required('Confirm password'), R.matches('rp','Passwords')],
});
const field = id => document.getElementById(id);
APP.on({
  async register() {
    APP.forms.banner('reg-alert');
    if (!REG_V.validateAll()) return;
    await APP.withLock(field('reg-btn'), async () => {
      const res = await APP.post('<?= BASE_URL ?>/api/auth.php', {
        action: 'register', fullname: field('rn').value, email: field('re').value,
        password: field('rp').value, confirm_password: field('rc').value
      });
      if (res.success) {
        window.location = res.data.redirect;
        return new Promise(() => {});   // stay locked while the page changes
      }
      // An address already in use belongs beside the email field.
      if (/email/i.test(res.message)) { REG_V.showError(field('re'), res.message); field('re').focus(); }
      else APP.forms.banner('reg-alert', res.message);
    }, 'Creating account…');
  }
});
</script>
