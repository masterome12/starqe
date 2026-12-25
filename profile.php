<?php
require_once 'config/config.php';
requireLogin();
$pageTitle='My Profile'; $activePage='profile'; $settings=getSettings();
$user=dbOne('SELECT * FROM users WHERE user_id=?',[currentUserId()]);
include 'includes/header.php';
include 'includes/sidebar.php';
?>
<meta name="base-url" content="<?= BASE_URL ?>"><meta name="csrf" content="<?= csrf() ?>">
<div class="with-sidebar"><div class="content" style="max-width:720px;margin:0 auto">
  <?= breadcrumbs([['label'=>'My Profile']]) ?>
  <h1 style="font-size:1.7rem;margin-bottom:1.5rem">My profile</h1>
  <div class="row g-4">
    <div class="col-md-4">
      <div class="card-s text-center p-4">
        <div class="avatar-wrap mb-3">
          <?php if(!empty($user['profile_picture'])&&file_exists(__DIR__.'/assets/uploads/profiles/'.$user['profile_picture'])): ?>
          <img src="<?= BASE_URL ?>/assets/uploads/profiles/<?= clean($user['profile_picture']) ?>" class="avatar-img" id="av-img" alt="">
          <?php else: ?>
          <div class="avatar-placeholder" id="av-ph"><?= clean(mb_strtoupper(mb_substr($user['fullname'],0,1))) ?></div>
          <?php endif; ?>
          <button type="button" class="avatar-edit" aria-label="Change profile photo"
                  data-click="pickPhoto"><i class="bi bi-camera-fill" aria-hidden="true"></i></button>
          <!-- visually-hidden rather than display:none, so the input stays
               programmatically reachable instead of leaving the tab order. -->
          <input type="file" id="pic-input" class="visually-hidden" accept="image/jpeg,image/png,image/webp,image/gif" data-change="uploadPhoto" aria-label="Profile photo file">
        </div>
        <div style="font-weight:700" id="side-name"><?= clean($user['fullname']) ?></div>
        <div style="font-size:.82rem;color:var(--muted)" id="side-email"><?= clean($user['email']) ?></div>
        <div class="mt-2"><?= statusPill($user['role']) ?></div>
        <div style="font-size:.75rem;color:var(--muted);margin-top:.4rem">Since <?= date('M Y',strtotime($user['created_at'])) ?></div>
      </div>
    </div>
    <div class="col-md-8 d-flex flex-column gap-4">
      <form class="card-s" data-submit="saveProfile" novalidate>
        <div class="card-hd"><i class="bi bi-person"></i><span>Your details</span></div>
        <div class="card-bd">
          <div id="prof-alert" class="alert d-none mb-3" role="status" aria-live="polite"></div>
          <div class="mb-3"><label class="lbl" for="pn">Full name</label><input type="text" class="inp" id="pn" maxlength="120" autocomplete="name" value="<?= clean($user['fullname']) ?>"></div>
          <div class="mb-3"><label class="lbl" for="pe">Email</label><input type="email" class="inp" id="pe" maxlength="180" autocomplete="email" autocapitalize="none" spellcheck="false" value="<?= clean($user['email']) ?>"></div>
          <button type="submit" class="btn-green btn" id="prof-btn">Save changes</button>
        </div>
      </form>
      <form class="card-s" data-submit="changePassword" novalidate>
        <div class="card-hd"><i class="bi bi-lock"></i><span>Change password</span></div>
        <div class="card-bd">
          <div id="pw-alert" class="alert d-none mb-3" role="status" aria-live="polite"></div>
          <?php /* Lets a password manager update the right saved entry. */ ?>
          <input type="text" class="d-none" autocomplete="username" value="<?= clean($user['email']) ?>" tabindex="-1" aria-hidden="true" readonly>
          <div class="mb-3"><label class="lbl" for="cp">Current password</label><input type="password" class="inp" id="cp" autocomplete="current-password"></div>
          <div class="mb-3"><label class="lbl" for="np">New password</label><input type="password" class="inp" id="np" autocomplete="new-password" data-pw-rules></div>
          <div class="mb-3"><label class="lbl" for="cnp">Confirm new password</label><input type="password" class="inp" id="cnp" autocomplete="new-password"></div>
          <button type="submit" class="btn-green btn" id="pw-btn">Change password</button>
          <p class="field-hint mb-0">Other devices that remember you will be signed out.</p>
        </div>
      </form>
    </div>
  </div>
</div></div>
<?php include 'includes/footer.php'; ?>
<script>
const field = id => document.getElementById(id);
const USERS = '<?= BASE_URL ?>/api/users.php';
// Same rules as api/users.php.
const R = APP.rules;
const PROF_V = APP.forms.attach({
  pn: [R.required('Full name'), R.minLen(2,'Full name'), R.maxLen(120,'Full name')],
  pe: [R.required('Email'), R.email(), R.maxLen(180,'Email')],
});
const PW_V = APP.forms.attach({
  cp:  [R.required('Current password')],
  np:  [R.required('New password'), R.minLen(8,'Password'), R.upper(), R.digit()],
  cnp: [R.required('Confirm new password'), R.matches('np','Passwords')],
});
APP.on({
  async saveProfile() {
    APP.forms.banner('prof-alert');
    if (!PROF_V.validateAll()) return;
    await APP.withLock(field('prof-btn'), async () => {
      const r = await APP.post(USERS, {action:'update_profile', fullname:field('pn').value, email:field('pe').value});
      APP.forms.banner('prof-alert', r.message, r.success);
      if (r.success) field('side-name').textContent = field('pn').value, field('side-email').textContent = field('pe').value;
    }, 'Saving…');
  },
  async changePassword() {
    const form = this;
    APP.forms.banner('pw-alert');
    if (!PW_V.validateAll()) return;
    await APP.withLock(field('pw-btn'), async () => {
      const r = await APP.post(USERS, {action:'change_password', current_password:field('cp').value, new_password:field('np').value, confirm_password:field('cnp').value});
      if (!r.success && /current password/i.test(r.message)) { PW_V.showError(field('cp'), r.message); field('cp').focus(); return; }
      APP.forms.banner('pw-alert', r.message, r.success);
      if (r.success) { form.reset(); PW_V.clear(); }
    }, 'Saving…');
  },
  pickPhoto() { field('pic-input').click(); },
  async uploadPhoto() {
    const file = this.files[0];
    if (!file) return;
    // Same limits as the server, checked before anything is sent.
    if (!/^image\/(jpeg|png|webp|gif)$/.test(file.type)) { APP.toast('Please choose a JPG, PNG, WEBP or GIF image.', 'error'); this.value = ''; return; }
    if (file.size > 2 * 1024 * 1024) { APP.toast('That image is over 2 MB. Please choose a smaller one.', 'error'); this.value = ''; return; }
    const r = await APP.post(USERS, {action:'upload_picture', profile_picture:file});
    this.value = '';
    if (!r.success) { APP.toast(r.message, 'error'); return; }
    APP.toast('Photo updated.', 'success');
    const img = Object.assign(document.createElement('img'), {src:r.data.url + '?t=' + Date.now(), className:'avatar-img', id:'av-img', alt:''});
    (field('av-img') || field('av-ph')).replaceWith(img);
  }
});
</script>
