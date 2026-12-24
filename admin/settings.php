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
  <h1 style="font-size:1.7rem;margin-bottom:1.5rem">System Settings</h1>
  <div id="s-alert" class="alert d-none mb-4"></div>

  <!-- General -->
  <div class="card-s mb-4">
    <div class="card-hd"><i class="bi bi-gear" style="color:var(--blue)"></i><span>General Settings</span></div>
    <div class="card-bd">
      <div class="row g-3">
        <div class="col-md-6"><label class="lbl" for="sn">Site Name</label><input type="text" class="inp" id="sn" value="<?= clean($settings['site_name']) ?>"></div>
        <div class="col-md-6"><label class="lbl" for="se">Contact Email</label><input type="email" class="inp" id="se" value="<?= clean($settings['contact_email']) ?>"></div>
        <div class="col-md-4"><label class="lbl" for="sp">Default Price / kWh (₱)</label><input type="number" step="0.01" class="inp" id="sp" value="<?= $settings['default_price'] ?>"></div>
        <div class="col-md-4"><label class="lbl" for="sad">Max Advance Days</label><input type="number" class="inp" id="sad" value="<?= $settings['booking_advance_days'] ?>" min="1" max="30"></div>
        <div class="col-md-4"><label class="lbl" for="smh">Max Booking Hours</label><input type="number" class="inp" id="smh" value="<?= $settings['max_booking_hours'] ?>" min="1" max="24"></div>
      </div>
    </div>
  </div>

  <!-- Maintenance -->
  <div class="card-s mb-4">
    <div class="card-hd"><i class="bi bi-tools" style="color:var(--orange)"></i><span>Maintenance Mode</span></div>
    <div class="card-bd">
      <div class="d-flex align-items-center justify-content-between p-3 rounded" id="maint-banner" role="status" aria-live="polite" style="background:<?= $settings['maintenance_mode']?'#fff3e0':'var(--green-lite)' ?>;border:1px solid <?= $settings['maintenance_mode']?'rgba(247,185,40,.3)':'rgba(49,162,76,.2)' ?>">
        <div>
          <div id="maint-title" style="font-weight:600"><?= $settings['maintenance_mode']?'⚠️ Maintenance Mode is ON':'✅ Site is Live' ?></div>
          <div style="font-size:.82rem;color:var(--muted);margin-top:.2rem" id="maint-desc"><?= $settings['maintenance_mode']?'Only admins can access.':'All users can access normally.' ?></div>
        </div>
        <div class="form-check form-switch mb-0">
          <input class="form-check-input" type="checkbox" id="mm" role="switch" aria-label="Maintenance mode" aria-describedby="maint-desc" style="width:3rem;height:1.5rem;cursor:pointer" <?= $settings['maintenance_mode']?'checked':'' ?>>
        </div>
      </div>
    </div>
  </div>

  <!-- Admin Password -->
  <div class="card-s mb-4">
    <div class="card-hd"><i class="bi bi-shield-lock" style="color:var(--blue)"></i><span>Admin Password</span></div>
    <div class="card-bd">
      <div id="pw-alert" class="alert d-none mb-3"></div>
      <div class="row g-3">
        <div class="col-md-4"><label class="lbl" for="acp">Current Password</label><input type="password" class="inp" id="acp" placeholder="••••••••"></div>
        <div class="col-md-4"><label class="lbl" for="anp">New Password</label><input type="password" class="inp" id="anp" placeholder="Min 8 chars"></div>
        <div class="col-md-4"><label class="lbl" for="acnp">Confirm</label><input type="password" class="inp" id="acnp" placeholder="Repeat"></div>
      </div>
      <button class="btn-outline-g btn mt-3" onclick="changePw()"><i class="bi bi-lock me-1"></i>Update Password</button>
    </div>
  </div>

  <!-- System Info -->
  <div class="card-s mb-4">
    <div class="card-hd"><i class="bi bi-info-circle" style="color:var(--muted)"></i><span style="color:var(--muted)">System Info</span></div>
    <div class="card-bd">
      <div class="row g-3" style="font-size:.875rem">
        <?php foreach([['App','STARQE v1.0.0'],['PHP',phpversion()],['Server Time',date('Y-m-d H:i:s T')],['Database','MySQL via PDO'],['Users',(dbOne('SELECT COUNT(*) c FROM users')['c']??0).' registered'],['Stations',(dbOne('SELECT COUNT(*) c FROM stations')['c']??0).' loaded']] as [$l,$v]): ?>
        <div class="col-md-6"><div class="lbl"><?= $l ?></div><div><?= $v ?></div></div>
        <?php endforeach; ?>
      </div>
    </div>
  </div>

  <div class="d-flex justify-content-end gap-3">
    <button class="btn btn-outline-secondary" onclick="location.reload()"><i class="bi bi-arrow-clockwise me-1"></i>Reset</button>
    <button class="btn-green btn px-4" id="save-settings-btn" onclick="saveSettings()"><i class="bi bi-check-lg me-1" aria-hidden="true"></i>Save Settings</button>
  </div>
</div></div>
<?php include '../includes/footer.php'; ?>
<script>
const BASE='<?= BASE_URL ?>';
document.getElementById('mm').addEventListener('change',function(){
  const on=this.checked;
  const b=document.getElementById('maint-banner');
  b.style.background=on?'#fff3e0':'var(--green-lite)';
  b.style.borderColor=on?'rgba(247,185,40,.3)':'rgba(49,162,76,.2)';
  document.getElementById('maint-title').textContent=on?'⚠️ Maintenance Mode is ON':'✅ Site is Live';
  document.getElementById('maint-desc').textContent=on?'Only admins can access.':'All users can access normally.';
});
async function saveSettings(){
  if(!SET_V.validateAll()) return;
  // Was `event.target`, which is the <i> icon whenever the click lands on
  // it — so btn.disabled did nothing and the form could be double-submitted,
  // maintenance-mode flag included. It also relied on the deprecated
  // window.event global. APP.withLock handles disable/spinner/restore.
  const btn=document.getElementById('save-settings-btn');
  const alr=document.getElementById('s-alert'); alr.className='alert d-none';
  await APP.withLock(btn, async () => {
    const res=await APP.post(BASE+'/api/settings.php',{site_name:document.getElementById('sn').value,contact_email:document.getElementById('se').value,default_price:document.getElementById('sp').value,booking_advance_days:document.getElementById('sad').value,max_booking_hours:document.getElementById('smh').value,maintenance_mode:document.getElementById('mm').checked?1:0});
    alr.className='alert '+(res.success?'alert-success':'alert-danger');
    alr.textContent=res.message; alr.classList.remove('d-none');
    setTimeout(()=>alr.classList.add('d-none'),4000);
  }, 'Saving…');
}
async function changePw(){
  const alr=document.getElementById('pw-alert'); alr.className='alert d-none';
  const res=await APP.post(BASE+'/api/users.php',{action:'change_password',current_password:document.getElementById('acp').value,new_password:document.getElementById('anp').value,confirm_password:document.getElementById('acnp').value});
  alr.className='alert '+(res.success?'alert-success':'alert-danger');
  alr.textContent=res.message; alr.classList.remove('d-none');
  if(res.success){document.getElementById('acp').value='';document.getElementById('anp').value='';document.getElementById('acnp').value='';}
}

// Mirrors api/settings.php. The two booking limits are the ones worth
// catching early: the server clamps them, so an out-of-range value was
// silently accepted and then changed.
const R = APP.rules;
const SET_V = APP.forms.attach({
  sn:  [R.required('Site name'), R.maxLen(100,'Site name')],
  se:  [R.required('Contact email'), R.email()],
  sp:  [R.required('Default price'), R.range(0,9999,'Default price')],
  sad: [R.required('Advance days'), R.range(1,30,'Advance days')],
  smh: [R.required('Max booking hours'), R.range(1,24,'Max booking hours')],
});
</script>