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
  <h1 style="font-size:1.7rem;margin-bottom:1.5rem">My Profile</h1>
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
                  onclick="document.getElementById('pic-input').click()"><i class="bi bi-camera-fill" aria-hidden="true"></i></button>
          <!-- visually-hidden rather than display:none, so the input stays
               programmatically reachable instead of leaving the tab order. -->
          <input type="file" id="pic-input" class="visually-hidden" accept="image/*" onchange="uploadPic(this)">
        </div>
        <div style="font-weight:700"><?= clean($user['fullname']) ?></div>
        <div style="font-size:.82rem;color:var(--muted)"><?= clean($user['email']) ?></div>
        <div class="mt-2"><?= statusPill($user['role']) ?></div>
        <div style="font-size:.75rem;color:var(--muted);margin-top:.4rem">Since <?= date('M Y',strtotime($user['created_at'])) ?></div>
      </div>
    </div>
    <div class="col-md-8 d-flex flex-column gap-4">
      <div class="card-s">
        <div class="card-hd"><i class="bi bi-person" style="color:var(--blue)"></i><span>Personal Info</span></div>
        <div class="card-bd">
          <div id="prof-alert" class="alert d-none mb-3"></div>
          <div class="mb-3"><label class="lbl" for="pn">Full Name</label><input type="text" class="inp" id="pn" value="<?= clean($user['fullname']) ?>"></div>
          <div class="mb-3"><label class="lbl" for="pe">Email</label><input type="email" class="inp" id="pe" value="<?= clean($user['email']) ?>"></div>
          <button class="btn-green btn" onclick="saveProfile()"><i class="bi bi-check-lg me-1"></i>Save Changes</button>
        </div>
      </div>
      <div class="card-s">
        <div class="card-hd"><i class="bi bi-shield-lock" style="color:var(--blue)"></i><span>Change Password</span></div>
        <div class="card-bd">
          <div id="pw-alert" class="alert d-none mb-3"></div>
          <div class="mb-3"><label class="lbl" for="cp">Current Password</label><input type="password" class="inp" id="cp" placeholder="••••••••"></div>
          <div class="mb-3"><label class="lbl" for="np">New Password</label><input type="password" class="inp" id="np" placeholder="Min. 8 chars"></div>
          <div class="mb-3"><label class="lbl" for="cnp">Confirm New Password</label><input type="password" class="inp" id="cnp" placeholder="Repeat"></div>
          <button class="btn-outline-g btn" onclick="changePw()"><i class="bi bi-lock me-1"></i>Update Password</button>
        </div>
      </div>
    </div>
  </div>
</div></div>
<?php include 'includes/footer.php'; ?>
<script>
async function saveProfile(){
  const a=document.getElementById('prof-alert');a.className='alert d-none';
  const name=document.getElementById('pn').value.trim(), email=document.getElementById('pe').value.trim();
  if(!PROF_V.validateAll()) return;
  await APP.withLock(document.querySelector('#pn').closest('.card-bd').querySelector('.btn-green'), async()=>{
    const r=await APP.post('<?= BASE_URL ?>/api/users.php',{action:'update_profile',fullname:name,email:email});
    a.className='alert '+(r.success?'alert-success':'alert-danger');a.textContent=r.message;a.classList.remove('d-none');
    setTimeout(()=>a.classList.add('d-none'),4000);
  }, 'Saving…');
}
function changePw(){
  const a=document.getElementById('pw-alert');a.className='alert d-none';
  if(!document.getElementById('cp').value||!document.getElementById('np').value||!document.getElementById('cnp').value){
    a.className='alert alert-danger';a.textContent='All password fields are required.';a.classList.remove('d-none');return;
  }
  APP.confirm('Update your password? You\'ll keep using your current session.',doChangePw,'Confirm Password Change');
}
async function doChangePw(){
  const a=document.getElementById('pw-alert');
  const btn=document.querySelector('#cp').closest('.card-bd').querySelector('.btn-outline-g');
  await APP.withLock(btn, async()=>{
    const r=await APP.post('<?= BASE_URL ?>/api/users.php',{action:'change_password',current_password:document.getElementById('cp').value,new_password:document.getElementById('np').value,confirm_password:document.getElementById('cnp').value});
    a.className='alert '+(r.success?'alert-success':'alert-danger');a.textContent=r.message;a.classList.remove('d-none');
    if(r.success){document.getElementById('cp').value='';document.getElementById('np').value='';document.getElementById('cnp').value='';}
  }, 'Updating…');
}
async function uploadPic(inp){
  if(!inp.files.length)return;
  const fd=new FormData();fd.append('profile_picture',inp.files[0]);fd.append('action','upload_picture');fd.append('csrf','<?= csrf() ?>');
  const res=await fetch('<?= BASE_URL ?>/api/users.php',{method:'POST',body:fd});
  const d=await res.json();
  if(d.success){APP.toast('Photo updated!','success');const old=document.getElementById('av-img')||document.getElementById('av-ph');if(old){const img=document.createElement('img');img.src=d.data.url+'?t='+Date.now();img.className='avatar-img';img.id='av-img';img.alt='';old.replaceWith(img);}}
  else APP.toast(d.message,'error');
}

// Mirrors api/users.php: update_profile validates name/email, and
// change_password enforces the same length/uppercase/digit rules as
// registration.
const R = APP.rules;
const PROF_V = APP.forms.attach({
  pn: [R.required('Full name'), R.minLen(2,'Full name'), R.maxLen(100,'Full name')],
  pe: [R.required('Email'), R.email()],
});
const PW_V = APP.forms.attach({
  cp:  [R.required('Current password')],
  np:  [R.required('New password'), R.minLen(8,'Password'), R.upper(), R.digit()],
  cnp: [R.required('Confirmation'), R.matches('np','Passwords')],
});
</script>
