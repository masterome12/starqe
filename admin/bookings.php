<?php
require_once '../config/config.php';
requireAdmin();
$pageTitle='Manage Bookings'; $activePage='admin-bookings'; $settings=getSettings();
include '../includes/header.php';
include '../includes/sidebar.php';
?>
<meta name="base-url" content="<?= BASE_URL ?>"><meta name="csrf" content="<?= csrf() ?>">
<div class="admin-wrap"><div class="content">
  <?= breadcrumbs([['label'=>'Admin','url'=>BASE_URL.'/admin/dashboard.php'],['label'=>'Bookings']]) ?>
  <h1 style="font-size:1.7rem;margin-bottom:1.5rem">Manage Bookings</h1>
  <div class="card-s mb-4"><div class="card-bd p-3">
    <div class="row g-2">
      <div class="col-md-5"><input type="text" class="inp" id="bq" placeholder="Search reference, user, station…" oninput="onSearch()"></div>
      <div class="col-md-3"><select class="inp" id="bst" onchange="load(1)">
        <option value="">All Status</option><option value="pending">Pending</option><option value="confirmed">Confirmed</option><option value="completed">Completed</option><option value="cancelled">Cancelled</option>
      </select></div>
      <div class="col-md-2"><button class="btn-green btn w-100" onclick="load(1)"><i class="bi bi-search me-1"></i>Search</button></div>
    </div>
  </div></div>
  <div class="card-s"><div style="overflow-x:auto">
    <div class="px-3 py-2 border-bottom"><span id="bc" style="font-size:.875rem;font-weight:600">Loading…</span></div>
    <table class="tbl w-100">
      <thead><tr><th scope="col">Reference</th><th scope="col">User</th><th scope="col">Station</th><th scope="col">Date & Time</th><th scope="col">Dur.</th><th scope="col">Amount</th><th scope="col">Status</th><th scope="col">Actions</th></tr></thead>
      <tbody id="btbl"><tr><td colspan="8" class="text-center py-4">Loading…</td></tr></tbody>
    </table>
    <div class="p-3 border-top d-flex justify-content-center"><div id="bpager" class="pager"></div></div>
  </div></div>
</div></div>

<!-- View Modal -->
<div class="modal fade" id="bvModal" tabindex="-1">
  <div class="modal-dialog modal-dialog-centered modal-lg"><div class="modal-content">
    <div class="modal-header"><h5 class="modal-title">Booking Details</h5><button class="btn-close" data-bs-dismiss="modal"></button></div>
    <div class="modal-body" id="bv-body">Loading…</div>
    <div class="modal-footer" id="bv-actions"></div>
  </div></div>
</div>

<?php include '../includes/footer.php'; ?>
<script>
const BASE='<?= BASE_URL ?>'; let curP=1;
const SCLS={pending:'pill-pending',confirmed:'pill-confirmed',completed:'pill-completed',cancelled:'pill-cancelled'};
async function load(page=1){
  curP=page;
  const r=await APP.get(BASE+'/api/bookings.php',{page,q:document.getElementById('bq').value,status:document.getElementById('bst').value});
  if(!r.success){APP.errorState({tableId:'btbl',colspan:8,counters:['bc']},r.message,'load(1)');return;}
  const{bookings,total,pages}=r.data;
  document.getElementById('bc').textContent=total+' booking(s)';
  const tbody=document.getElementById('btbl');
  if(!bookings.length){tbody.innerHTML='<tr><td colspan="8"><div class="empty p-4"><i class="bi bi-calendar-x"></i><p>No bookings found</p></div></td></tr>';return;}
  tbody.innerHTML=bookings.map(b=>`<tr>
    <td><span style="font-family:var(--font-h);font-size:.82rem;font-weight:700;color:var(--green-text)">${b.reference_no}</span></td>
    <td><div style="font-weight:600;font-size:.875rem">${APP.esc(b.fullname)}</div><div style="font-size:.75rem;color:var(--muted)">${APP.esc(b.email)}</div></td>
    <td><div style="font-weight:600;font-size:.875rem">${APP.esc(b.station_name)}</div><div style="font-size:.75rem;color:var(--muted)">${APP.esc(b.city)}</div></td>
    <td style="font-size:.82rem">${APP.formatDate(b.booking_date)}<br><span style="color:var(--muted)">${b.booking_time}</span></td>
    <td style="font-size:.875rem">${b.duration_hours}h</td>
    <td style="font-weight:700;color:var(--green-text)">₱${(+b.total_amount).toLocaleString('en-PH',{minimumFractionDigits:2})}</td>
    <td><span class="pill ${SCLS[b.status]||''}">${b.status}</span></td>
    <td><div class="d-flex gap-1">
      <button class="btn btn-sm btn-outline-secondary" onclick="viewB(${b.booking_id})" aria-label="View booking ${b.reference_no}"><i class="bi bi-eye"></i></button>
      ${b.status==='pending'?`<button class="btn btn-sm btn-outline-success" onclick="confirmStatus(this,${b.booking_id},'confirmed','${b.reference_no}')" title="Approve" aria-label="Approve booking"><i class="bi bi-check"></i></button>`:''}
      ${['pending','confirmed'].includes(b.status)?`<button class="btn btn-sm btn-outline-danger" onclick="confirmStatus(this,${b.booking_id},'cancelled','${b.reference_no}')" title="Reject/Cancel" aria-label="Cancel booking"><i class="bi bi-x"></i></button>`:''}
      ${b.status==='confirmed'?`<button class="btn btn-sm btn-outline-primary" onclick="confirmStatus(this,${b.booking_id},'completed','${b.reference_no}')" title="Complete" aria-label="Mark booking complete"><i class="bi bi-check-all"></i></button>`:''}
    </div></td>
  </tr>`).join('');
  document.getElementById('bpager').innerHTML=Array.from({length:pages},(_,i)=>`<a href="#" class="${i+1===page?'cur':''}" onclick="event.preventDefault();load(${i+1})">${i+1}</a>`).join('');
}
async function viewB(id){
  const r=await APP.get(BASE+'/api/bookings.php',{id});
  if(!r.success){APP.toast(r.message||'Could not load that booking.','error');return;}
  const b=r.data;
  document.getElementById('bv-body').innerHTML=`
    <div class="row g-3">
      <div class="col-sm-6"><div class="lbl">Reference</div><div style="font-family:var(--font-h);font-size:1.1rem;font-weight:800;color:var(--green-text)">${b.reference_no}</div></div>
      <div class="col-sm-6"><div class="lbl">Status</div><span class="pill ${SCLS[b.status]||''}">${b.status}</span></div>
      <div class="col-sm-6"><div class="lbl">Station</div><div style="font-weight:600">${APP.esc(b.station_name)}</div><div style="font-size:.8rem;color:var(--muted)">${APP.esc(b.city)}</div></div>
      <div class="col-sm-6"><div class="lbl">Charging</div><div>${b.charging_type} · ${b.power_capacity}kW</div></div>
      <div class="col-sm-4"><div class="lbl">Date</div>${APP.formatDate(b.booking_date)}</div>
      <div class="col-sm-4"><div class="lbl">Time</div>${b.booking_time}</div>
      <div class="col-sm-4"><div class="lbl">Duration</div>${b.duration_hours}h</div>
      <div class="col-12"><div class="lbl">Total Amount</div><div style="font-family:var(--font-h);font-size:1.3rem;font-weight:800;color:var(--green-text)">₱${(+b.total_amount).toLocaleString('en-PH',{minimumFractionDigits:2})}</div></div>
      <div class="col-12"><div class="lbl">Booked At</div>${APP.formatDT(b.created_at)}</div>
    </div>`;
  document.getElementById('bv-actions').innerHTML=`<button class="btn btn-outline-secondary" data-bs-dismiss="modal">Close</button>
    ${b.status==='pending'?`<button class="btn btn-success" onclick="bootstrap.Modal.getInstance(document.getElementById('bvModal')).hide();confirmStatus(null,${b.booking_id},'confirmed','${b.reference_no}')">Approve</button>`:''}
    ${['pending','confirmed'].includes(b.status)?`<button class="btn btn-danger" onclick="bootstrap.Modal.getInstance(document.getElementById('bvModal')).hide();confirmStatus(null,${b.booking_id},'cancelled','${b.reference_no}')">Cancel</button>`:''}`;
  new bootstrap.Modal(document.getElementById('bvModal')).show();
}
const STATUS_VERB={confirmed:'approve',cancelled:'cancel',completed:'mark complete'};
function confirmStatus(btn,id,status,ref){
  APP.confirm(`${STATUS_VERB[status]||'update'} booking <b>${ref}</b>?`.replace(/^./,c=>c.toUpperCase()),()=>setStatus(id,status,btn),'Confirm Action');
}
async function setStatus(id,status,btn){
  const run=async()=>{
    const r=await APP.put(BASE+'/api/bookings.php',{booking_id:id,status});
    if(r.success){APP.toast('Booking '+status+'.','success');load(curP);}else APP.toast(r.message,'error');
  };
  btn ? await APP.withLock(btn,run) : await run();
}
// Hoisted once. The input previously called APP.debounce(...)() inline,
// which built a NEW debounced function per keystroke — so each one kept
// its own timer and every keystroke fired a request. Typing "Makati"
// sent six, and whichever response landed last won regardless of order.
const onSearch = APP.debounce(()=>load(1), 350);

load();
setInterval(()=>load(curP),180000);
</script>
