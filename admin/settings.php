<?php
require_once '../config/config.php';
requireAdmin();
$pageTitle='Settings'; $activePage='settings'; $settings=getSettings();
include '../includes/header.php';
include '../includes/sidebar.php';
?>
<meta name="base-url" content="<?= BASE_URL ?>"><meta name="csrf" content="<?= csrf() ?>">
<div class="admin-wrap"><div class="content" style="max-width:720px">
  <?= breadcrumbs([['label'=>'Admin','url'=>BASE_URL.'/admin/dashboard.php'],['label'=>'Settings']]) ?>
  <h1 style="font-size:1.7rem;margin-bottom:1.5rem">Settings</h1>

  <form class="card-s mb-4" data-submit="saveSettings" novalidate>
    <div class="card-hd"><i class="bi bi-gear"></i><span>Site and booking rules</span></div>
    <div class="card-bd">
      <div id="s-alert" class="alert d-none mb-3" role="status" aria-live="polite"></div>
      <div class="row g-3">
        <div class="col-md-6"><label class="lbl" for="sn">Site name</label><input type="text" class="inp" id="sn" maxlength="100" value="<?= clean($settings['site_name']) ?>"></div>
        <div class="col-md-6"><label class="lbl" for="se">Contact email</label><input type="email" class="inp" id="se" maxlength="180" value="<?= clean($settings['contact_email']) ?>"></div>
        <div class="col-md-4"><label class="lbl" for="sp">Default price per kWh (₱)</label><input type="number" step="0.01" min="0" max="9999" class="inp" id="sp" value="<?= $settings['default_price'] ?>"></div>
        <div class="col-md-4"><label class="lbl" for="sad">Book up to (days ahead)</label><input type="number" class="inp" id="sad" value="<?= $settings['booking_advance_days'] ?>" min="1" max="30"></div>
        <div class="col-md-4"><label class="lbl" for="smh">Longest booking (hours)</label><input type="number" class="inp" id="smh" value="<?= $settings['max_booking_hours'] ?>" min="1" max="24"></div>
        <div class="col-12">
          <div class="form-check form-switch">
            <input class="form-check-input" type="checkbox" id="mm" role="switch" aria-describedby="mm-help" <?= $settings['maintenance_mode']?'checked':'' ?>>
            <label class="form-check-label" for="mm">Maintenance mode</label>
          </div>
          <div class="field-hint" id="mm-help">While this is on, only admins can use the site.</div>
        </div>
      </div>
      <div class="d-flex gap-2 mt-3">
        <button type="submit" class="btn-green btn" id="save-settings-btn">Save settings</button>
        <button type="button" class="btn btn-outline-secondary" data-click="reloadPage">Undo changes</button>
      </div>
    </div>
  </form>

  <form class="card-s mb-4" data-submit="changePassword" novalidate>
    <div class="card-hd"><i class="bi bi-lock"></i><span>Your password</span></div>
    <div class="card-bd">
      <div id="pw-alert" class="alert d-none mb-3" role="status" aria-live="polite"></div>
      <div class="row g-3">
        <div class="col-md-4"><label class="lbl" for="acp">Current password</label><input type="password" class="inp" id="acp" autocomplete="current-password"></div>
        <div class="col-md-4"><label class="lbl" for="anp">New password</label><input type="password" class="inp" id="anp" autocomplete="new-password" data-pw-rules></div>
        <div class="col-md-4"><label class="lbl" for="acnp">Confirm new password</label><input type="password" class="inp" id="acnp" autocomplete="new-password"></div>
      </div>
      <button type="submit" class="btn-green btn mt-3" id="pw-btn">Change password</button>
    </div>
  </form>

  <!-- System Info -->
  <div class="card-s mb-4">
    <div class="card-hd"><i class="bi bi-info-circle"></i><span>System</span></div>
    <div class="card-bd">
      <div class="row g-3" style="font-size:.875rem">
        <?php foreach([['App','STARQE v1.0.0'],['PHP',phpversion()],['Server Time',date('Y-m-d H:i:s T')],['Database','MySQL via PDO'],['Users',(dbOne('SELECT COUNT(*) c FROM users')['c']??0).' registered'],['Stations',(dbOne('SELECT COUNT(*) c FROM stations')['c']??0).' loaded']] as [$l,$v]): ?>
        <div class="col-md-6"><div class="lbl"><?= $l ?></div><div><?= $v ?></div></div>
        <?php endforeach; ?>
      </div>
    </div>
  </div>

</div></div>
<?php include '../includes/footer.php'; ?>
<script>
const BASE='<?= BASE_URL ?>';
const field = id => document.getElementById(id);
// Same rules as api/settings.php and api/users.php.
const R = APP.rules;
const SET_V = APP.forms.attach({
  sn:  [R.required('Site name'), R.maxLen(100,'Site name')],
  se:  [R.required('Contact email'), R.email(), R.maxLen(180,'Contact email')],
  sp:  [R.required('Default price'), R.range(0,9999,'Default price')],
  sad: [R.required('Days ahead'), R.whole('Days ahead'), R.range(1,30,'Days ahead')],
  smh: [R.required('Longest booking'), R.whole('Longest booking'), R.range(1,24,'Longest booking')],
});
const PW_V = APP.forms.attach({
  acp:  [R.required('Current password')],
  anp:  [R.required('New password'), R.minLen(8,'Password'), R.upper(), R.digit()],
  acnp: [R.required('Confirm new password'), R.matches('anp','Passwords')],
});
let maintenanceWas = field('mm').checked;
async function saveSettings() {
  await APP.withLock(field('save-settings-btn'), async () => {
    const r = await APP.post(BASE+'/api/settings.php', {site_name:field('sn').value, contact_email:field('se').value, default_price:field('sp').value, booking_advance_days:field('sad').value, max_booking_hours:field('smh').value, maintenance_mode:field('mm').checked?1:0});
    APP.forms.banner('s-alert', r.message, r.success);
    if (r.success) maintenanceWas = field('mm').checked;
  }, 'Saving…');
}
APP.on({
  saveSettings() {
    APP.forms.banner('s-alert');
    if (!SET_V.validateAll()) return;
    // The one change here that shuts everyone else out.
    if (field('mm').checked && !maintenanceWas) {
      APP.confirm('Customers will not be able to use the site until you turn this off.', saveSettings, 'Turn on maintenance mode?', {ok:'Turn on', danger:true});
      return;
    }
    return saveSettings();
  },
  async changePassword() {
    const form = this;
    APP.forms.banner('pw-alert');
    if (!PW_V.validateAll()) return;
    await APP.withLock(field('pw-btn'), async () => {
      const r = await APP.post(BASE+'/api/users.php', {action:'change_password', current_password:field('acp').value, new_password:field('anp').value, confirm_password:field('acnp').value});
      if (!r.success && /current password/i.test(r.message)) { PW_V.showError(field('acp'), r.message); field('acp').focus(); return; }
      APP.forms.banner('pw-alert', r.message, r.success);
      if (r.success) { form.reset(); PW_V.clear(); }
    }, 'Saving…');
  }
});
</script>
