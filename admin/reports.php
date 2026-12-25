<?php
require_once '../config/config.php';
requireAdmin();
$pageTitle='Station Reports'; $activePage='reports'; $settings=getSettings();
include '../includes/header.php';
include '../includes/sidebar.php';
?>
<meta name="base-url" content="<?= BASE_URL ?>"><meta name="csrf" content="<?= csrf() ?>">
<div class="admin-wrap"><div class="content">
  <?= breadcrumbs([['label'=>'Admin','url'=>BASE_URL.'/admin/dashboard.php'],['label'=>'Reports']]) ?>
  <h1 style="font-size:1.7rem;margin-bottom:1.5rem">Reports</h1>
  <div class="d-flex gap-2 mb-4 flex-wrap">
    <?php foreach([''=>'All','pending'=>'Pending','approved'=>'Approved','rejected'=>'Rejected'] as $v=>$l): ?>
    <button type="button" class="btn btn-sm btn-outline-secondary" data-click="filter" data-args="<?= dataArgs($v) ?>" data-status="<?= $v ?>"><?= $l ?></button>
    <?php endforeach; ?>
  </div>
  <div class="card-s"><div style="overflow-x:auto">
    <div class="px-3 py-2 border-bottom"><span id="rc" style="font-size:.875rem;font-weight:600">Loading…</span></div>
    <table class="tbl tbl-actions w-100">
      <thead><tr><th scope="col">Reporter</th><th scope="col">Station</th><th scope="col">Type</th><th scope="col">Remarks</th><th scope="col">Status</th><th scope="col">Date</th><th scope="col">Action</th></tr></thead>
      <tbody id="rtbl"><tr><td colspan="7" class="text-center py-4">Loading…</td></tr></tbody>
    </table>
    <div class="p-3 border-top d-flex justify-content-center"><div id="rpager" class="pager"></div></div>
  </div></div>
</div></div>

<!-- Review Modal -->
<div class="modal fade" id="rvModal" tabindex="-1">
  <div class="modal-dialog modal-dialog-centered"><div class="modal-content">
    <div class="modal-header"><h5 class="modal-title">Review report</h5><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button></div>
    <div class="modal-body">
      <div id="rv-details" class="p-3 rounded mb-3" style="background:var(--bg)"></div>
      <div><label class="lbl" for="rv-note">Note (optional)</label>
        <textarea class="inp" id="rv-note" rows="3" maxlength="500"></textarea></div>
      <input type="hidden" id="rv-id">
    </div>
    <div class="modal-footer gap-2">
      <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Go back</button>
      <button type="button" class="btn btn-outline-danger" id="rv-reject-btn" data-click="review" data-args='["rejected"]'>Reject</button>
      <button type="button" class="btn btn-green" id="rv-approve-btn" data-click="review" data-args='["approved"]'>Approve</button>
    </div>
  </div></div>
</div>

<?php include '../includes/footer.php'; ?>
<script>
const BASE='<?= BASE_URL ?>'; let curP=1, curS='', shown=[];
const TLBLS={full:'Full/No Ports',offline:'Offline',damaged:'Damaged',wrong_info:'Wrong Info',other:'Other'};
async function load(page=1,status=curS){
  curP=page; curS=status;
  document.querySelectorAll('[data-status]').forEach(b=>{const on=b.dataset.status===status;b.classList.toggle('btn-green',on);b.classList.toggle('btn-outline-secondary',!on);b.setAttribute('aria-pressed',on);});
  const r=await APP.get(BASE+'/api/reports.php',{page,status});
  if(!r.success){APP.errorState({tableId:'rtbl',colspan:7,counters:['rc']},r.message,'load');return;}
  const{reports,total,pages}=r.data;
  document.getElementById('rc').textContent=total+(total===1?' report':' reports');
  document.getElementById('rpager').innerHTML=APP.pager(page,pages);
  shown=reports;
  const tbody=document.getElementById('rtbl');
  const SCLS={pending:'pill-pending',approved:'pill-confirmed',rejected:'pill-cancelled'};
  if(!reports.length){tbody.innerHTML=`<tr><td colspan="7"><div class="empty p-4"><i class="bi bi-flag"></i><p>${status?'No '+status+' reports':'No reports yet'}</p></div></td></tr>`;return;}
  tbody.innerHTML=reports.map(r=>`<tr>
    <td><div style="font-weight:600;font-size:.875rem">${APP.esc(r.fullname)}</div><div style="font-size:.75rem;color:var(--muted)">${APP.esc(r.email)}</div></td>
    <td><div style="font-weight:600;font-size:.875rem">${APP.esc(r.station_name)}</div><div style="font-size:.75rem;color:var(--muted)">${APP.esc(r.city)}</div></td>
    <td>${TLBLS[r.report_type]||APP.esc(r.report_type)}</td>
    <td style="font-size:.82rem;max-width:180px"><div class="text-truncate">${APP.esc(r.remarks)||'—'}</div></td>
    <td><span class="pill ${SCLS[r.status]||''}">${r.status}</span></td>
    <td style="font-size:.8rem;color:var(--muted)">${APP.formatDate(r.created_at)}</td>
    <td><button type="button" class="btn btn-sm ${r.status==='pending'?'btn-green':'btn-outline-secondary'}" data-click="open" data-args="[${+r.report_id}]">
      ${r.status==='pending'?'Review':'View'}</button></td>
  </tr>`).join('');
}
function openReview(r){
  document.getElementById('rv-id').value=r.report_id;
  document.getElementById('rv-note').value=r.admin_note||'';
  document.getElementById('rv-details').innerHTML=`<div class="mb-1"><b>Station:</b> ${APP.esc(r.station_name)} (${APP.esc(r.city)})</div><div class="mb-1"><b>Reporter:</b> ${APP.esc(r.fullname)}</div><div class="mb-1"><b>Type:</b> ${TLBLS[r.report_type]||r.report_type}</div><div><b>Remarks:</b> ${APP.esc(r.remarks)||'—'}</div>`;
  new bootstrap.Modal(document.getElementById('rvModal')).show();
}
const NOTE_V=APP.forms.attach({'rv-note':[APP.rules.maxLen(500,'Note')]});
async function submitReview(status){
  if(!NOTE_V.validateAll()) return;
  const btn=document.getElementById(status==='approved'?'rv-approve-btn':'rv-reject-btn');
  await APP.withLock(btn, async()=>{
    const r=await APP.put(BASE+'/api/reports.php',{
      report_id:document.getElementById('rv-id').value,
      status,
      admin_note:document.getElementById('rv-note').value
    });
    if(r.success){bootstrap.Modal.getInstance(document.getElementById('rvModal')).hide();APP.toast('Report '+status+'.','success');load(curP);}
    else APP.toast(r.message,'error');
  });
}
APP.on({
  load:   page=>load(Number.isInteger(page)?page:1),
  filter: status=>load(1,status),
  open(id){ openReview(shown.find(r=>+r.report_id===id)); },
  review: submitReview
});
load();
setInterval(()=>load(curP),180000);
</script>
