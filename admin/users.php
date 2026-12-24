<?php
require_once '../config/config.php';
requireAdmin();
$pageTitle='Manage Users'; $activePage='users'; $settings=getSettings();
include '../includes/header.php';
include '../includes/sidebar.php';
?>
<meta name="base-url" content="<?= BASE_URL ?>"><meta name="csrf" content="<?= csrf() ?>">
<div class="admin-wrap"><div class="content">
  <?= breadcrumbs([['label'=>'Admin','url'=>BASE_URL.'/admin/dashboard.php'],['label'=>'Users']]) ?>
  <div class="d-flex align-items-center justify-content-between mb-4 flex-wrap gap-3">
    <h1 style="font-size:1.7rem;margin:0">Manage Users</h1>
    <a href="<?= BASE_URL ?>/api/users.php?export=1" class="btn btn-outline-secondary"><i class="bi bi-download me-1"></i>Export CSV</a>
  </div>
  <div class="card-s mb-4"><div class="card-bd p-3">
    <div class="row g-2">
      <div class="col-md-6"><input type="text" class="inp" id="uq" placeholder="Search by name or email…" oninput="onSearch()"></div>
      <div class="col-md-3"><button class="btn-green btn w-100" onclick="load(1)"><i class="bi bi-search me-1"></i>Search</button></div>
    </div>
  </div></div>
  <div class="card-s"><div style="overflow-x:auto">
    <div class="px-3 py-2 border-bottom"><span id="uc" style="font-size:.875rem;font-weight:600">Loading…</span></div>
    <table class="tbl w-100">
      <thead><tr><th scope="col">User</th><th scope="col">Email</th><th scope="col">Role</th><th scope="col">Status</th><th scope="col">Registered</th><th scope="col">Actions</th></tr></thead>
      <tbody id="utbl"><tr><td colspan="6" class="text-center py-4">Loading…</td></tr></tbody>
    </table>
    <div class="p-3 border-top d-flex justify-content-center"><div id="upager" class="pager"></div></div>
  </div></div>
</div></div>

<!-- Edit Modal -->
<div class="modal fade" id="euModal" tabindex="-1">
  <div class="modal-dialog modal-dialog-centered"><div class="modal-content">
    <div class="modal-header"><h5 class="modal-title">Edit User</h5><button class="btn-close" data-bs-dismiss="modal"></button></div>
    <div class="modal-body">
      <div id="eu-alert" class="alert alert-danger d-none" role="alert" aria-live="assertive"></div>
      <input type="hidden" id="eu-id">
      <div class="mb-3"><label class="lbl" for="eu-name">Full Name</label><input type="text" class="inp" id="eu-name"></div>
      <div class="mb-3"><label class="lbl" for="eu-role">Role</label>
        <select class="inp" id="eu-role"><option value="user">User</option><option value="admin">Admin</option></select></div>
      <div class="mb-3"><label class="lbl" for="eu-status">Status</label>
        <select class="inp" id="eu-status"><option value="enabled">Enabled</option><option value="disabled">Disabled</option></select></div>
    </div>
    <div class="modal-footer">
      <button class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
      <button class="btn-green btn" onclick="saveUser()">Save Changes</button>
    </div>
  </div></div>
</div>

<?php include '../includes/footer.php'; ?>
<script>
const BASE='<?= BASE_URL ?>'; let curPage=1;
async function load(page=1){
  curPage=page;
  const r=await APP.get(BASE+'/api/users.php',{page,q:document.getElementById('uq').value});
  if(!r.success){APP.errorState({tableId:'utbl',colspan:6,counters:['uc']},r.message,'load(1)');return;}
  const {users,total,pages}=r.data;
  document.getElementById('uc').textContent=total+' user(s)';
  const tbody=document.getElementById('utbl');
  if(!users.length){tbody.innerHTML='<tr><td colspan="6"><div class="empty p-4"><i class="bi bi-people"></i><p>No users found</p></div></td></tr>';return;}
  tbody.innerHTML=users.map(u=>{
    const ini=APP.esc(u.fullname.split(' ').map(n=>n[0]||'').join('').substring(0,2).toUpperCase());
    const av=u.profile_picture?`<img src="${BASE}/assets/uploads/profiles/${encodeURIComponent(u.profile_picture)}" style="width:32px;height:32px;border-radius:50%;object-fit:cover">`:`<div style="width:32px;height:32px;border-radius:50%;background:var(--green);color:#fff;display:flex;align-items:center;justify-content:center;font-size:.72rem;font-weight:700">${ini}</div>`;
    return `<tr>
      <td><div class="d-flex align-items-center gap-2">${av}<span style="font-weight:600;font-size:.875rem">${APP.esc(u.fullname)}</span></div></td>
      <td style="font-size:.875rem">${APP.esc(u.email)}</td>
      <td><span class="pill ${u.role==='admin'?'pill-confirmed':'pill-completed'}">${u.role}</span></td>
      <td><span class="pill ${u.status==='enabled'?'pill-available':'pill-cancelled'}">${u.status}</span></td>
      <td style="font-size:.8rem;color:var(--muted)">${APP.formatDate(u.created_at)}</td>
      <td><div class="d-flex gap-1">
        <button class="btn btn-sm btn-outline-secondary" onclick='openEdit(${JSON.stringify(u).replace(/'/g,"&#39;")})' aria-label="Edit ${APP.esc(u.fullname)}"><i class="bi bi-pencil"></i></button>
        <button class="btn btn-sm btn-outline-${u.status==='enabled'?'warning':'success'}" onclick="toggleStatus(${u.user_id},'${u.status}',this)" aria-label="${u.status==='enabled'?'Disable':'Enable'} ${APP.esc(u.fullname)}"><i class="bi bi-${u.status==='enabled'?'lock':'unlock'}"></i></button>
        <button class="btn btn-sm btn-outline-danger" onclick="delUser(${u.user_id},'${APP.escJs(u.fullname)}')" aria-label="Delete ${APP.esc(u.fullname)}"><i class="bi bi-trash"></i></button>
      </div></td>
    </tr>`;
  }).join('');
  const pag=document.getElementById('upager');
  pag.innerHTML=Array.from({length:pages},(_,i)=>`<a href="#" class="${i+1===page?'cur':''}" onclick="event.preventDefault();load(${i+1})">${i+1}</a>`).join('');
}
function openEdit(u){
  document.getElementById('eu-id').value=u.user_id;
  document.getElementById('eu-name').value=u.fullname;
  document.getElementById('eu-role').value=u.role;
  document.getElementById('eu-status').value=u.status;
  document.getElementById('eu-alert').classList.add('d-none');
  new bootstrap.Modal(document.getElementById('euModal')).show();
}
function saveUser(){
  if(!USER_V.validateAll()) return;
  APP.confirm('Save changes to this user?',doSaveUser,'Confirm Update');
}
async function doSaveUser(){
  const btn=document.querySelector('#euModal .modal-footer .btn-green');
  await APP.withLock(btn, async()=>{
    const r=await APP.put(BASE+'/api/users.php',{
      user_id:document.getElementById('eu-id').value,
      fullname:document.getElementById('eu-name').value,
      role:document.getElementById('eu-role').value,
      status:document.getElementById('eu-status').value
    });
    if(r.success){bootstrap.Modal.getInstance(document.getElementById('euModal')).hide();APP.toast('User updated.','success');load(curPage);}
    else{document.getElementById('eu-alert').textContent=r.message;document.getElementById('eu-alert').classList.remove('d-none');}
  }, 'Saving…');
}
function toggleStatus(id,cur,btn){
  const ns=cur==='enabled'?'disabled':'enabled';
  APP.confirm(`${ns==='disabled'?'Disable':'Enable'} this user's account?`,async()=>{
    const r=await APP.withLock(btn, ()=>APP.put(BASE+'/api/users.php',{user_id:id,status:ns}));
    if(r.success){APP.toast('User '+ns+'.','success');load(curPage);}else APP.toast(r.message,'error');
  },'Confirm Status Change');
}
function delUser(id,name){
  APP.confirm('Delete user <b>'+APP.esc(name)+'</b>? This cannot be undone.',async()=>{
    const r=await APP.del(BASE+'/api/users.php',{user_id:id});
    if(r.success){APP.toast('Deleted.','success');load(curPage);}else APP.toast(r.message,'error');
  },'Delete User');
}
// Hoisted once. The input previously called APP.debounce(...)() inline,
// which built a NEW debounced function per keystroke — so each one kept
// its own timer and every keystroke fired a request. Typing "Makati"
// sent six, and whichever response landed last won regardless of order.
const onSearch = APP.debounce(()=>load(1), 350);

load();

// api/users.php PUT accepts a name/role/status change from an admin.
const USER_V = APP.forms.attach({
  'eu-name': [APP.rules.required('Full name'), APP.rules.minLen(2,'Full name'), APP.rules.maxLen(100,'Full name')],
});
</script>