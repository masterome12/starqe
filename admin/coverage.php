<?php
require_once '../config/config.php';
requireAdmin();
$pageTitle='Coverage Planner'; $activePage='coverage'; $settings=getSettings();
include '../includes/header.php';
include '../includes/sidebar.php';
?>
<meta name="base-url" content="<?= BASE_URL ?>"><meta name="csrf" content="<?= csrf() ?>">
<div class="admin-wrap"><div class="content">
  <?= breadcrumbs([['label'=>'Admin','url'=>BASE_URL.'/admin/dashboard.php'],['label'=>'Coverage Planner']]) ?>
  <div class="d-flex align-items-center justify-content-between mb-4 flex-wrap gap-3">
    <div>
      <h1 style="font-size:1.7rem;margin:0">Coverage Planner</h1>
      <p style="font-size:.85rem;color:var(--muted);margin:.2rem 0 0">Pasig &amp; Manila barangays ranked by EV-charging gap — zero-station barangays first.</p>
    </div>
    <div class="d-flex gap-2">
      <a href="<?= BASE_URL ?>/api/export.php?format=geojson" class="btn btn-outline-secondary"><i class="bi bi-download me-1"></i>GeoJSON</a>
      <a href="<?= BASE_URL ?>/api/export.php?format=csv" class="btn btn-outline-secondary"><i class="bi bi-download me-1"></i>CSV</a>
    </div>
  </div>

  <div class="card-s mb-3" style="background:var(--bg-soft)">
    <div class="card-bd" style="padding:.8rem 1rem;font-size:.82rem;color:var(--muted)">
      <i class="bi bi-info-circle me-1"></i><span id="cov-scope">Loading scope…</span>
    </div>
  </div>

  <div class="row g-3 mb-4" id="cov-metrics"></div>

  <div class="card-s mb-4">
    <div class="card-hd"><i class="bi bi-bar-chart" style="color:var(--blue)"></i><span>Stations per 10,000 residents (worst-covered 15)</span></div>
    <div class="card-bd"><div class="chart-wrap" style="height:300px"><canvas id="covC"></canvas></div></div>
  </div>

  <div class="card-s"><div style="overflow-x:auto">
    <div class="px-3 py-2 border-bottom"><span id="cov-count" style="font-size:.875rem;font-weight:600">Loading…</span></div>
    <table class="tbl w-100">
      <thead><tr><th scope="col">City</th><th scope="col">Barangay</th><th scope="col">Population</th><th scope="col">Stations</th><th scope="col">Ports</th><th scope="col">Per 10k Residents</th><th scope="col">Status</th></tr></thead>
      <tbody id="covtbl"><tr><td colspan="7" class="text-center py-4">Loading…</td></tr></tbody>
    </table>
  </div></div>
</div></div>
<?php include '../includes/footer.php'; ?>
<script>
const BASE='<?= BASE_URL ?>'; let covChart=null;
async function load(){
  const r=await APP.get(BASE+'/api/analytics.php',{coverage:1});
  if(!r.success){APP.errorState({tableId:'covtbl',colspan:7,counters:['cov-count']},r.message,'load');APP.errorState({boxId:'cov-metrics'},r.message);return;}
  const rows=r.data.rows, scope=r.data.scope;

  // State the analysis boundary up front — otherwise "5 stations mapped"
  // against a 41-station network looks like missing data rather than
  // stations that simply sit outside the tracked cities.
  const note=document.getElementById('cov-scope');
  if(note){
    const cities=APP.esc(scope.cities.join(' & '));
    const pending=scope.unassigned_in_city.reduce((a,b)=>a+(+b.cnt||0),0);
    note.innerHTML=`Covers <b>${cities}</b> only — <b>${scope.in_scope}</b> of ${scope.total_stations} stations fall inside these cities`
      +`; ${scope.outside_scope} are elsewhere and excluded from this analysis.`
      +(pending?` <span style="color:var(--orange)">${pending} station(s) in-city are not yet matched to a barangay.</span>`:'');
  }
  const gaps=rows.filter(b=>+b.station_count===0).length;
  const totalPop=rows.reduce((a,b)=>a+(+b.population||0),0);
  const totalStations=rows.reduce((a,b)=>a+(+b.station_count||0),0);
  document.getElementById('cov-metrics').innerHTML=[
    ['b','bi-geo-alt',rows.length,'Planning Units','Pasig barangays + Manila districts'],
    ['o','bi-exclamation-triangle-fill',gaps,'Zero-Station Gaps','No charger within the unit'],
    ['g','bi-ev-station',totalStations,'Stations Mapped','Across all tracked units'],
    ['b','bi-people',totalPop.toLocaleString(),'Residents Covered','Combined population in scope'],
  ].map(([c,i,v,l,s])=>`<div class="col-6 col-lg-3"><div class="metric-card"><div class="m-icon"><i class="bi ${i}"></i></div><div class="m-val">${v}</div><div class="m-lbl">${l}</div><div class="m-sub">${s}</div></div></div>`).join('');

  document.getElementById('cov-count').textContent=rows.length+' planning unit(s)';
  document.getElementById('covtbl').innerHTML=rows.map(b=>{
    const perK=b.stations_per_10k==null?'—':(+b.stations_per_10k).toFixed(2);
    const badge=+b.station_count===0?'<span class="pill pill-full">Gap</span>':(+b.stations_per_10k<0.5?'<span class="pill pill-busy">Low</span>':'<span class="pill pill-available">OK</span>');
    return `<tr>
      <td style="font-size:.875rem">${APP.esc(b.city)}</td>
      <td style="font-size:.875rem;font-weight:600">${APP.esc(b.name)}</td>
      <td style="font-size:.875rem">${(+b.population).toLocaleString()}</td>
      <td style="font-size:.875rem">${b.station_count}</td>
      <td style="font-size:.875rem">${b.total_ports}</td>
      <td style="font-size:.875rem">${perK}</td>
      <td>${badge}</td>
    </tr>`;
  }).join('');

  const worst=rows.slice(0,15);
  if(covChart)covChart.destroy();
  Chart.defaults.color=APP.css('--muted');
  covChart=new Chart(document.getElementById('covC'),{type:'bar',data:{
    labels:worst.map(b=>b.name+' ('+b.city+')'),
    datasets:[{label:'Stations / 10k residents',data:worst.map(b=>+(b.stations_per_10k||0)),backgroundColor:worst.map(b=>+b.station_count===0?APP.css('--status-full'):APP.css('--status-busy'))}]
  },options:{indexAxis:'y',responsive:true,maintainAspectRatio:false,plugins:{legend:{display:false}},scales:{x:{grid:{color:APP.css('--border')}},y:{grid:{display:false},ticks:{font:{size:10}}}}}});
}
APP.on({load});
document.addEventListener('themechange',load);
load();
</script>
