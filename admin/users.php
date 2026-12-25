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
    <h1 style="font-size:1.7rem;margin:0">Users</h1>
    <a href="<?= BASE_URL ?>/api/users.php?export=1" class="btn btn-outline-secondary"><i class="bi bi-download me-1"></i>Export CSV</a>
  </div>
  <div class="card-s mb-4"><div class="card-bd p-3">
    <div class="row g-2">
      <div class="col-md-6"><input type="search" class="inp" id="uq" maxlength="100" aria-label="Search users" placeholder="Name or email" data-input="search"></div>
    </div>
  </div></div>
  <div class="card-s"><div style="overflow-x:auto">
    <div class="px-3 py-2 border-bottom"><span id="uc" style="font-size:.875rem;font-weight:600">Loading…</span></div>
    <table class="tbl tbl-actions w-100">
      <thead><tr><th scope="col">User</th><th scope="col">Email</th><th scope="col">Role</th><th scope="col">Status</th><th scope="col">Registered</th><th scope="col">Actions</th></tr></thead>
      <tbody id="utbl"><tr><td colspan="6" class="text-center py-4">Loading…</td></tr></tbody>
    </table>
    <div class="p-3 border-top d-flex justify-content-center"><div id="upager" class="pager"></div></div>
  </div></div>
</div></div>

<!-- Edit Modal -->
<div class="modal fade" id="euModal" tabindex="-1">
  <div class="modal-dialog modal-dialog-centered"><form class="modal-content" data-submit="saveUser" novalidate>
    <div class="modal-header"><h5 class="modal-title">Edit user</h5><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button></div>
    <div class="modal-body">
      <div id="eu-alert" class="alert alert-danger d-none" role="alert" aria-live="assertive"></div>
      <input type="hidden" id="eu-id">
      <div class="mb-3"><label class="lbl" for="eu-name">Full name</label><input type="text" class="inp" id="eu-name" maxlength="120"></div>
      <div class="mb-3"><label class="lbl" for="eu-role">Role</label>
        <select class="inp" id="eu-role"><option value="user">User</option><option value="admin">Admin</option></select></div>
      <div class="mb-3"><label class="lbl" for="eu-status">Status</label>
        <select class="inp" id="eu-status"><option value="enabled">Enabled</option><option value="disabled">Disabled</option></select></div>
    </div>
    <div class="modal-footer">
      <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Go back</button>
      <button type="submit" class="btn-green btn" id="eu-btn">Save changes</button>
    </div>
  </form></div>
</div>

<?php include '../includes/footer.php'; ?>
<script>
const BASE='<?= BASE_URL ?>'; let curPage=1, shown=[];
async function load(page=1){
  curPage=page;
  const r=await APP.get(BASE+'/api/users.php',{page,q:document.getElementById('uq').value});
  if(!r.success){APP.errorState({tableId:'utbl',colspan:6,counters:['uc']},r.message,'load');return;}
  const {users,total,pages}=r.data;
  document.getElementById('uc').textContent=total+(total===1?' user':' users');
  document.getElementById('upager').innerHTML=APP.pager(page,pages);
  shown=users;
  const tbody=document.getElementById('utbl');
  if(!users.length){tbody.innerHTML='<tr><td colspan="6"><div class="empty p-4"><i class="bi bi-people"></i><p>No users found</p></div></td></tr>';return;}
  tbody.innerHTML=users.map(u=>{
    const ini=APP.esc(u.fullname.split(' ').map(n=>n[0]||'').join('').substring(0,2).toUpperCase());
    const av=u.profile_picture?`<img src="${BASE}/assets/uploads/profiles/${encodeURIComponent(u.profile_picture)}" style="width:32px;height:32px;border-radius:50%;object-fit:cover" alt="">`:`<div style="width:32px;height:32px;border-radius:50%;background:var(--blue-lite);color:var(--blue-text);display:flex;align-items:center;justify-content:center;font-size:.72rem;font-weight:700">${ini}</div>`;
    return `<tr>
      <td><div class="d-flex align-items-center gap-2">${av}<span style="font-weight:600;font-size:.875rem">${APP.esc(u.fullname)}</span></div></td>
      <td style="font-size:.875rem">${APP.esc(u.email)}</td>
      <td><span class="pill ${u.role==='admin'?'pill-completed':'pill-maintenance'}">${u.role}</span></td>
      <td><span class="pill ${u.status==='enabled'?'pill-available':'pill-cancelled'}">${u.status}</span></td>
      <td style="font-size:.8rem;color:var(--muted)">${APP.formatDate(u.created_at)}</td>
      <td><div class="d-flex gap-1">
        <button type="button" class="btn btn-sm btn-outline-secondary" data-click="edit" data-args="[${+u.user_id}]" aria-label="Edit ${APP.esc(u.fullname)}">Edit</button>
        <button type="button" class="btn btn-sm btn-outline-secondary" data-click="toggleStatus" data-args="${APP.args(u.user_id,u.status)}" aria-label="${u.status==='enabled'?'Disable':'Enable'} ${APP.esc(u.fullname)}">${u.status==='enabled'?'Disable':'Enable'}</button>
        <button type="button" class="btn btn-sm btn-outline-danger" data-click="remove" data-args="${APP.args(u.user_id,u.fullname)}" aria-label="Delete ${APP.esc(u.fullname)}"><i class="bi bi-trash"></i></button>
      </div></td>
    </tr>`;
  }).join('');
}
function openEdit(u){
  document.getElementById('eu-id').value=u.user_id;
  document.getElementById('eu-name').value=u.fullname;
  document.getElementById('eu-role').value=u.role;
  document.getElementById('eu-status').value=u.status;
  APP.forms.banner('eu-alert');
  USER_V.clear();
  new bootstrap.Modal(document.getElementById('euModal')).show();
}
function saveUser(){
  if(!USER_V.validateAll()) return;
  return doSaveUser();
}
async function doSaveUser(){
  const btn=document.getElementById('eu-btn');
  await APP.withLock(btn, async()=>{
    const r=await APP.put(BASE+'/api/users.php',{
      user_id:document.getElementById('eu-id').value,
      fullname:document.getElementById('eu-name').value,
      role:document.getElementById('eu-role').value,
      status:document.getElementById('eu-status').value
    });
    if(r.success){bootstrap.Modal.getInstance(document.getElementById('euModal')).hide();APP.toast('User updated.','success');load(curPage);}
    else APP.forms.banner('eu-alert',r.message);
  }, 'Saving…');
}
function toggleStatus(id,cur,btn){
  const ns=cur==='enabled'?'disabled':'enabled';
  APP.confirm(`${ns==='disabled'?'Disable':'Enable'} this user's account?`,async()=>{
    const r=await APP.withLock(btn, ()=>APP.put(BASE+'/api/users.php',{user_id:id,status:ns}));
    if(r.success){APP.toast('User '+ns+'.','success');load(curPage);}else APP.toast(r.message,'error');
  },'Change account status',{ok:ns==='disabled'?'Disable':'Enable',danger:ns==='disabled'});
}
function delUser(id,name){
  APP.confirm('Delete user <b>'+APP.esc(name)+'</b>? This cannot be undone.',async()=>{
    const r=await APP.del(BASE+'/api/users.php',{user_id:id});
    if(r.success){APP.toast('Deleted.','success');load(curPage);}else APP.toast(r.message,'error');
  },'Delete user',{ok:'Delete',danger:true});
}
APP.on({
  search: APP.debounce(()=>load(1), 350),
  load:   page=>load(Number.isInteger(page)?page:1),
  edit(id){ openEdit(shown.find(u=>+u.user_id===id)); },
  saveUser,
  toggleStatus(id,status){ toggleStatus(id,status,this); },
  remove: delUser
});

load();

// api/users.php PUT accepts a name/role/status change from an admin.
const USER_V = APP.forms.attach({
  'eu-name': [APP.rules.required('Full name'), APP.rules.minLen(2,'Full name'), APP.rules.maxLen(120,'Full name')],
});
</script>