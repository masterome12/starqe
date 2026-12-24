<?php
require_once '../config/config.php';
requireAdmin();
$pageTitle='Manage Stations'; $activePage='stations'; $settings=getSettings();
include '../includes/header.php';
include '../includes/sidebar.php';
?>
<meta name="base-url" content="<?= BASE_URL ?>"><meta name="csrf" content="<?= csrf() ?>">
<div class="admin-wrap"><div class="content">
  <?= breadcrumbs([['label'=>'Admin','url'=>BASE_URL.'/admin/dashboard.php'],['label'=>'Stations']]) ?>
  <div class="d-flex align-items-center justify-content-between mb-4 flex-wrap gap-3">
    <h1 style="font-size:1.7rem;margin:0">Manage Stations</h1>
    <div class="d-flex gap-2">
      <a href="<?= BASE_URL ?>/api/export.php?format=geojson" class="btn btn-outline-secondary" title="Export all stations as GeoJSON"><i class="bi bi-download me-1"></i>GeoJSON</a>
      <a href="<?= BASE_URL ?>/api/export.php?format=csv" class="btn btn-outline-secondary" title="Export all stations as CSV"><i class="bi bi-download me-1"></i>CSV</a>
      <button class="btn-green btn" onclick="openModal()"><i class="bi bi-plus-lg me-1"></i>Add Station</button>
    </div>
  </div>
  <!-- Filters -->
  <div class="card-s mb-4"><div class="card-bd p-3">
    <div class="row g-2 align-items-end">
      <div class="col-md-4"><input type="text" class="inp" id="sq" placeholder="Search stations…" oninput="onSearch()"></div>
      <div class="col-md-2"><select class="inp" id="ss" onchange="load()">
        <option value="">All Status</option><option value="available">Available</option><option value="busy">Busy</option><option value="full">Full</option><option value="maintenance">Maintenance</option>
      </select></div>
      <div class="col-md-2"><select class="inp" id="st" onchange="load()">
        <option value="">All Types</option><option value="AC">AC</option><option value="DC">DC</option><option value="AC/DC">AC/DC</option>
      </select></div>
      <div class="col-md-2"><button class="btn-green btn w-100" onclick="load()"><i class="bi bi-search me-1"></i>Search</button></div>
      <div class="col-md-2"><button class="btn btn-outline-secondary w-100" onclick="toggleMap()"><i class="bi bi-map me-1"></i>Map View</button></div>
    </div>
  </div></div>
  <!-- Admin map (toggle) -->
  <div id="map-wrap" style="display:none" class="mb-4">
    <div class="card-s"><div class="card-hd"><i class="bi bi-map" style="color:var(--blue)"></i><span>Admin Map — click marker to edit</span>
      <label class="ms-auto d-flex align-items-center gap-1" style="font-size:.78rem;font-weight:500;cursor:pointer">
        <input type="checkbox" id="amap-reports" onchange="toggleReportsLayer()"> Show pending reports
      </label>
      <button class="btn btn-sm btn-outline-secondary" onclick="toggleMap()">Hide</button></div>
      <div id="admin-map" style="height:380px"></div>
    </div>
  </div>
  <!-- Table -->
  <div class="card-s"><div style="overflow-x:auto">
    <div class="px-3 py-2 border-bottom"><span id="sc" style="font-size:.875rem;font-weight:600">Loading…</span></div>
    <table class="tbl w-100">
      <thead><tr><th scope="col">Station</th><th scope="col">City</th><th scope="col">Barangay</th><th scope="col">Type</th><th scope="col">Status</th><th scope="col">Ports</th><th scope="col">Rate</th><th scope="col">Operator</th><th scope="col">Actions</th></tr></thead>
      <tbody id="stbl"><tr><td colspan="9" class="text-center py-4">Loading…</td></tr></tbody>
    </table>
    <div class="p-3 border-top d-flex justify-content-center">
      <div class="pager" id="st-pager"></div>
    </div>
  </div></div>
</div></div>

<!-- Add/Edit Modal -->
<div class="modal fade" id="sModal" tabindex="-1">
  <div class="modal-dialog modal-dialog-centered modal-lg">
    <div class="modal-content">
      <div class="modal-header"><h5 class="modal-title" id="sModalTitle">Add Station</h5><button class="btn-close" data-bs-dismiss="modal"></button></div>
      <div class="modal-body">
        <div id="sm-alert" class="alert alert-danger d-none" role="alert" aria-live="assertive"></div>
        <input type="hidden" id="s-id">
        <div class="row g-3">
          <div class="col-md-8"><label class="lbl" for="s-name">Station Name *</label><input type="text" class="inp" id="s-name" placeholder="e.g. AC Mobility - Mall Name"></div>
          <div class="col-md-4"><label class="lbl" for="s-status">Status</label>
            <select class="inp" id="s-status"><option value="available">Available</option><option value="busy">Busy</option><option value="full">Full</option><option value="maintenance">Maintenance</option></select></div>
          <div class="col-12"><label class="lbl" for="s-addr">Address *</label><input type="text" class="inp" id="s-addr" placeholder="Street address"></div>
          <div class="col-md-4"><label class="lbl" for="s-city">City *</label><input type="text" class="inp" id="s-city" placeholder="e.g. Makati" oninput="refreshBrgyDatalist()"></div>
          <div class="col-md-4"><label class="lbl" for="s-brgy">Barangay</label><input type="text" class="inp" id="s-brgy" list="brgy-list" placeholder="e.g. Kapitolyo"><datalist id="brgy-list"></datalist></div>
          <div class="col-md-4"><label class="lbl" for="s-lat">Latitude *</label><input type="number" step="any" class="inp" id="s-lat" placeholder="14.5547"></div>
          <div class="col-md-4"><label class="lbl" for="s-lng">Longitude *</label><input type="number" step="any" class="inp" id="s-lng" placeholder="121.0244"></div>
          <div class="col-md-3"><label class="lbl" for="s-type">Type</label>
            <select class="inp" id="s-type"><option value="AC">AC</option><option value="DC">DC</option><option value="AC/DC">AC/DC</option></select></div>
          <div class="col-md-3"><label class="lbl" for="s-power">Power (kW)</label><input type="number" step="0.01" class="inp" id="s-power" value="7.4"></div>
          <div class="col-md-3"><label class="lbl" for="s-price">Price/kWh (₱)</label><input type="number" step="0.01" class="inp" id="s-price" value="12.00"></div>
          <div class="col-md-3"><label class="lbl" for="s-op">Operator</label><input type="text" class="inp" id="s-op" placeholder="e.g. AC Mobility"></div>
          <div class="col-md-3"><label class="lbl" for="s-avail">Available Ports</label><input type="number" class="inp" id="s-avail" value="2" min="0"></div>
          <div class="col-md-3"><label class="lbl" for="s-total">Total Ports</label><input type="number" class="inp" id="s-total" value="2" min="1"></div>
        </div>
        <div class="mt-3 p-3 rounded" style="background:var(--green-lite);border:1px solid rgba(49,162,76,.2)">
          <div style="font-size:.78rem;color:var(--muted);margin-bottom:.4rem"><i class="bi bi-info-circle me-1"></i>Click map to auto-fill coordinates</div>
          <div id="modal-map" style="height:170px;border-radius:8px;overflow:hidden"></div>
        </div>
      </div>
      <div class="modal-footer">
        <button class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
        <button class="btn-green btn" onclick="save()"><i class="bi bi-check-lg me-1"></i>Save Station</button>
      </div>
    </div>
  </div>
</div>

<?php include '../includes/footer.php'; ?>
<script>
const BASE='<?= BASE_URL ?>';
let mmap=null, mmarker=null, amap=null, amapInit=false, amapCluster=null, amapReports=null;
let curPage=1; const PER_PAGE=20;
let brgyList=[]; // cached barangay reference rows, for the datalist filtered by city

async function loadBarangays(){
  const r=await APP.get(BASE+'/api/stations.php',{barangays:1});
  if(r.success) brgyList=r.data;
}
function refreshBrgyDatalist(){
  const city=(document.getElementById('s-city').value||'').trim().toLowerCase();
  const dl=document.getElementById('brgy-list');
  const opts=brgyList.filter(b=>!city||b.city.toLowerCase()===city);
  dl.innerHTML=opts.map(b=>`<option value="${APP.esc(b.name)}">`).join('');
}

async function load(page=1){
  curPage=page;
  const r=await APP.get(BASE+'/api/stations.php',{q:document.getElementById('sq').value,status:document.getElementById('ss').value,type:document.getElementById('st').value,page,per_page:PER_PAGE});
  if(!r.success){APP.errorState({tableId:'stbl',colspan:9,counters:['sc']},r.message,'load(curPage)');return;}
  const rows=r.data.rows, total=r.data.total, pages=r.data.pages;
  document.getElementById('sc').textContent=total+' station(s)';
  const cols={available:'#31a24c',busy:'#f7b928',full:'#e41e3f',maintenance:'#8a8d91'};
  const tbody=document.getElementById('stbl');
  const pager=document.getElementById('st-pager');
  if(!rows.length){tbody.innerHTML='<tr><td colspan="9"><div class="empty p-4"><i class="bi bi-ev-station"></i><p>No stations found</p></div></td></tr>';pager.innerHTML='';return;}
  pager.innerHTML=Array.from({length:pages},(_,i)=>i+1).map(i=>`<a href="#" onclick="event.preventDefault();load(${i})" class="${i===page?'cur':''}">${i}</a>`).join('');
  tbody.innerHTML=rows.map(s=>`<tr>
    <td><div style="font-weight:600;font-size:.875rem">${APP.esc(s.station_name)}</div><div style="font-size:.75rem;color:var(--muted)">${APP.esc(s.address)}</div></td>
    <td style="font-size:.875rem">${APP.esc(s.city)}</td>
    <td style="font-size:.875rem">${APP.esc(s.barangay)||'—'}</td>
    <td><span class="pill type-${s.charging_type.toLowerCase().replace('/','')}" style="font-size:.7rem">${s.charging_type}</span></td>
    <td><span class="pill" style="background:${cols[s.status]}18;color:${cols[s.status]}">${s.status}</span></td>
    <td><span style="font-weight:600;color:${+s.available_ports>0?'var(--green)':'var(--red)'}">${s.available_ports}/${s.total_ports}</span></td>
    <td>₱${(+s.price_per_kwh).toFixed(2)}</td>
    <td style="font-size:.8rem">${APP.esc(s.operator)||'—'}</td>
    <td><div class="d-flex gap-1">
      <button class="btn btn-sm btn-outline-secondary" onclick="edit(${s.station_id})" title="Edit"><i class="bi bi-pencil"></i></button>
      <button class="btn btn-sm btn-outline-danger" onclick="del(${s.station_id},'${APP.escJs(s.station_name)}')" title="Delete station" aria-label="Delete ${APP.esc(s.station_name)}"><i class="bi bi-trash" aria-hidden="true"></i></button>
    </div></td>
  </tr>`).join('');
}

function openModal(d=null){
  document.getElementById('sm-alert').classList.add('d-none');
  const isEdit=d!==null;
  document.getElementById('sModalTitle').textContent=isEdit?'Edit Station':'Add Station';
  document.getElementById('s-id').value=isEdit?d.station_id:'';
  ['name','status','addr','city','brgy','lat','lng','type','power','price','op','avail','total'].forEach(k=>{
    const el=document.getElementById('s-'+k);
    if(!el)return;
    const map={name:'station_name',status:'status',addr:'address',city:'city',brgy:'barangay',lat:'latitude',lng:'longitude',type:'charging_type',power:'power_capacity',price:'price_per_kwh',op:'operator',avail:'available_ports',total:'total_ports'};
    el.value=isEdit?(d[map[k]]||''):(el.tagName==='SELECT'?el.options[0].value:el.defaultValue||'');
  });
  refreshBrgyDatalist();
  new bootstrap.Modal(document.getElementById('sModal')).show();
  setTimeout(()=>{
    if(!mmap){
      mmap=L.map('modal-map',{zoomControl:true,attributionControl:false});
      L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png').addTo(mmap);
      mmap.setView([14.5547,121.0244],11);
      mmap.on('click',e=>{
        document.getElementById('s-lat').value=e.latlng.lat.toFixed(8);
        document.getElementById('s-lng').value=e.latlng.lng.toFixed(8);
        if(mmarker)mmap.removeLayer(mmarker);
        mmarker=L.marker(e.latlng).addTo(mmap);
      });
    }
    if(isEdit){
      const lt=+d.latitude,ln=+d.longitude;
      mmap.setView([lt,ln],15);
      if(mmarker)mmap.removeLayer(mmarker);
      mmarker=L.marker([lt,ln]).addTo(mmap);
    }
    mmap.invalidateSize();
  },300);
}

async function edit(id){
  const r=await APP.get(BASE+'/api/stations.php',{id});
  if(r.success)openModal(r.data);
}

function save(){
  const id=document.getElementById('s-id').value;
  if(id){ APP.confirm('Save changes to this station?',()=>doSave(id),'Confirm Update'); }
  else   { doSave(id); }
}
async function doSave(id){
  document.getElementById('sm-alert').classList.add('d-none');
  if(!STATION_V.validateAll()) return;
  const data={station_id:id,station_name:document.getElementById('s-name').value,status:document.getElementById('s-status').value,address:document.getElementById('s-addr').value,city:document.getElementById('s-city').value,barangay:document.getElementById('s-brgy').value,latitude:document.getElementById('s-lat').value,longitude:document.getElementById('s-lng').value,charging_type:document.getElementById('s-type').value,power_capacity:document.getElementById('s-power').value,price_per_kwh:document.getElementById('s-price').value,operator:document.getElementById('s-op').value,available_ports:document.getElementById('s-avail').value,total_ports:document.getElementById('s-total').value};
  const btn=document.querySelector('#sModal .modal-footer .btn-green');
  await APP.withLock(btn, async()=>{
    const r = id ? await APP.put(BASE+'/api/stations.php',data) : await APP.post(BASE+'/api/stations.php',data);
    if(r.success){bootstrap.Modal.getInstance(document.getElementById('sModal')).hide();APP.toast(r.message,'success');load();}
    else{document.getElementById('sm-alert').textContent=r.message;document.getElementById('sm-alert').classList.remove('d-none');}
  }, 'Saving…');
}

function del(id,name){
  APP.confirm('Delete <b>'+APP.esc(name)+'</b>? All related bookings will be removed. This cannot be undone.',async()=>{
    const r=await APP.del(BASE+'/api/stations.php',{station_id:id});
    if(r.success){APP.toast('Deleted.','success');load();}else APP.toast(r.message,'error');
  },'Delete Station');
}

function toggleMap(){
  const w=document.getElementById('map-wrap');
  w.style.display=w.style.display==='none'?'block':'none';
  if(w.style.display==='block'&&!amapInit){
    amapInit=true;
    setTimeout(async()=>{
      amap=L.map('admin-map').setView([14.5995,120.9842],10);
      L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png',{maxZoom:19}).addTo(amap);
      amapCluster=(typeof L.markerClusterGroup!=='undefined')?L.markerClusterGroup({maxClusterRadius:50}):L.layerGroup();
      amap.addLayer(amapCluster);
      amapReports=L.layerGroup(); // not added by default — toggled by the "Show pending reports" checkbox
      const r=await APP.get(BASE+'/api/stations.php');
      if(r.success){const cols={available:'#31a24c',busy:'#f7b928',full:'#e41e3f',maintenance:'#8a8d91'};
        r.data.forEach(s=>{amapCluster.addLayer(L.circleMarker([+s.latitude,+s.longitude],{radius:9,fillColor:cols[s.status]||'#ccc',color:'#fff',weight:2,fillOpacity:.9}).bindPopup(`<b>${APP.esc(s.station_name)}</b><br><button onclick="edit(${s.station_id})" class="btn btn-sm btn-green mt-2" style="font-size:.75rem">Edit</button>`));});}
    },200);
  }
}

// Plots pending station reports as red flag markers so admins can spot
// where complaints cluster geographically, not just as table rows.
async function toggleReportsLayer(){
  const show=document.getElementById('amap-reports').checked;
  if(!show){ if(amapReports) amap.removeLayer(amapReports); return; }
  if(amapReports.getLayers().length===0){
    const r=await APP.get(BASE+'/api/reports.php',{map:1});
    if(r.success){
      const icon=L.divIcon({className:'',iconSize:[22,22],html:'<div style="width:22px;height:22px;border-radius:50%;background:#e41e3f;border:2px solid #fff;display:flex;align-items:center;justify-content:center;box-shadow:0 2px 6px rgba(0,0,0,.3)"><i class="bi bi-flag-fill" style="color:#fff;font-size:.65rem"></i></div>'});
      r.data.forEach(rep=>{
        L.marker([+rep.latitude,+rep.longitude],{icon}).bindPopup(`<b>${APP.esc(rep.station_name)}</b><br>${APP.esc(rep.report_type)}<br><span style="font-size:.75rem;color:#888">${APP.esc(rep.remarks)||''}</span>`).addTo(amapReports);
      });
    }
  }
  amap.addLayer(amapReports);
}

loadBarangays();
// Hoisted once. The input previously called APP.debounce(...)() inline,
// which built a NEW debounced function per keystroke — so each one kept
// its own timer and every keystroke fired a request. Typing "Makati"
// sent six, and whichever response landed last won regardless of order.
const onSearch = APP.debounce(()=>load(1), 350);

load();
setInterval(()=>load(curPage),180000);

// Mirrors every check api/stations.php applies on POST/PUT, including
// the two it enforces that no single field can express on its own:
// available ports never exceeding total, and lat/lng bounds. The server
// still re-validates — this just surfaces it before a round trip.
const R = APP.rules;
const STATION_V = APP.forms.attach({
  's-name':  [R.required('Station name'), R.maxLen(180,'Station name')],
  's-addr':  [R.required('Address'), R.maxLen(255,'Address')],
  's-city':  [R.required('City'), R.maxLen(100,'City')],
  's-brgy':  [R.maxLen(100,'Barangay')],
  's-lat':   [R.required('Latitude'), R.latitude()],
  's-lng':   [R.required('Longitude'), R.longitude()],
  's-power': [R.required('Power'), R.range(0,9999,'Power')],
  's-price': [R.required('Price'), R.range(0,9999,'Price')],
  's-avail': [R.required('Available ports'), R.range(0,255,'Available ports'), R.notMoreThan('s-total','Available ports','total ports')],
  's-total': [R.required('Total ports'), R.range(1,255,'Total ports')],
  's-op':    [R.maxLen(150,'Operator')],
});
</script>