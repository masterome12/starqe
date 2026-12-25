<?php
require_once '../config/config.php';
requireAdmin();
$pageTitle='Admin Dashboard'; $activePage='dash'; $settings=getSettings();
include '../includes/header.php';
include '../includes/sidebar.php';
?>
<meta name="base-url" content="<?= BASE_URL ?>"><meta name="csrf" content="<?= csrf() ?>">
<div class="admin-wrap"><div class="content">
  <?= breadcrumbs([['label'=>'Admin Dashboard']]) ?>
  <div class="d-flex align-items-center justify-content-between mb-4 flex-wrap gap-3">
    <div><h1 style="font-size:1.7rem;margin-bottom:.2rem">Dashboard</h1>
      <p class="text-muted mb-0" style="font-size:.875rem"><?= date('l, F j, Y') ?></p></div>
    <div class="d-flex gap-2">
      <select id="period" class="form-select form-select-sm" style="width:auto" aria-label="Period" data-change="loadStats">
        <option value="week">Last 7 days</option><option value="month" selected>Last 30 days</option><option value="year">Last 12 months</option>
      </select>
      <button type="button" class="btn btn-outline-secondary btn-sm" data-click="loadStats"><i class="bi bi-arrow-clockwise me-1"></i>Refresh</button>
    </div>
  </div>
  <div class="row g-3 mb-4" id="metrics"></div>
  <div class="row g-4 mb-4">
    <div class="col-lg-8"><div class="card-s h-100">
      <div class="card-hd"><i class="bi bi-bar-chart-line" style="color:var(--blue)"></i><span>Revenue</span></div>
      <div class="card-bd"><div class="chart-wrap"><canvas id="revChart"></canvas></div><p class="field-hint mb-0 d-none" id="rev-none">No revenue in this period.</p></div>
    </div></div>
    <div class="col-lg-4"><div class="card-s h-100">
      <div class="card-hd"><i class="bi bi-pie-chart" style="color:var(--blue)"></i><span>Station status</span></div>
      <div class="card-bd"><div class="chart-wrap"><canvas id="statusChart"></canvas></div></div>
    </div></div>
  </div>
  <div class="row g-4 mb-4">
    <div class="col-lg-6"><div class="card-s h-100">
      <div class="card-hd"><i class="bi bi-clock" style="color:var(--blue)"></i><span>Bookings by hour</span></div>
      <div class="card-bd"><div class="chart-wrap"><canvas id="peakChart"></canvas></div></div>
    </div></div>
    <div class="col-lg-6"><div class="card-s h-100">
      <div class="card-hd"><i class="bi bi-trophy" style="color:var(--blue)"></i><span>Busiest stations</span></div>
      <div id="top-list" class="card-bd p-0"></div>
    </div></div>
  </div>
</div></div>
<?php include '../includes/footer.php'; ?>
<script>
const BASE='<?= BASE_URL ?>';
let RC,SC,PC;
async function loadStats(){
  const p=document.getElementById('period').value;
  const r=await APP.get(BASE+'/api/analytics.php',{period:p});
  if(!r.success){APP.errorState({boxId:'metrics'},r.message,'loadStats');APP.errorState({boxId:'top-list'},r.message);return;}
  const d=r.data;
  document.getElementById('metrics').innerHTML=[
    ['g','bi-people',d.totals.users.toLocaleString(),'Users','+'+d.totals.new_users_month+' this month'],
    ['b','bi-ev-station',d.totals.stations,'Stations',d.totals.available_stations+' available'],
    ['o','bi-calendar-clock','<a href="'+BASE+'/admin/bookings.php?status=pending" >'+d.totals.pending_bookings+'</a>','Pending bookings',d.totals.pending_bookings?'Waiting':'None waiting'],
    ['r','bi-flag','<a href="'+BASE+'/admin/reports.php" >'+d.totals.pending_reports+'</a>','Pending reports',d.totals.pending_reports?'Waiting':'None waiting'],
    ['g','bi-currency-exchange','₱'+parseInt(d.totals.revenue).toLocaleString(),'Revenue',d.totals.bookings_month+' bookings this month'],
  ].map(([c,i,v,l,s])=>`<div class="col-6 col-md-4 col-xl"><div class="metric-card"><div class="m-icon"><i class="bi ${i}"></i></div><div class="m-val">${v}</div><div class="m-lbl">${l}</div><div class="m-sub">${s}</div></div></div>`).join('');

  drawCharts(d);
  document.getElementById('top-list').innerHTML=d.station_usage.map((s,i)=>`
    <div class="d-flex align-items-center gap-3 px-4 py-3 border-bottom">
      <div style="width:22px;height:22px;border-radius:3px;color:var(--blue-text);background:${'var(--blue-lite)'};display:flex;align-items:center;justify-content:center;font-size:.7rem;font-weight:700">${i+1}</div>
      <div style="flex:1;min-width:0"><div style="font-weight:600;font-size:.875rem" class="text-truncate">${APP.esc(s.station_name)}</div><div style="font-size:.75rem;color:var(--muted)">${s.bookings} ${+s.bookings===1?'booking':'bookings'}</div></div>
      <div style="font-weight:600;font-size:.9rem;font-variant-numeric:tabular-nums">₱${(+s.revenue).toLocaleString('en-PH',{minimumFractionDigits:0})}</div>
    </div>`).join('');
}
// Colours are read from the theme each time, so switching between light and
// dark redraws the charts to match.
let last=null;
function drawCharts(d){
  last=d;
  [RC,SC,PC].forEach(c=>c&&c.destroy());
  const blue=APP.css('--blue'), status=APP.statusColors;
  Chart.defaults.color=APP.css('--muted');
  Chart.defaults.borderColor=APP.css('--border');
  Chart.defaults.font.family="'Public Sans',sans-serif";
  const base={responsive:true,maintainAspectRatio:false};
  const noLegend={legend:{display:false}};
  document.getElementById('rev-none').classList.toggle('d-none',d.revenue_chart.some(x=>+x.revenue>0));
  RC=new Chart(document.getElementById('revChart'),{type:'bar',data:{labels:d.revenue_chart.map(x=>x.period),datasets:[{label:'Revenue',data:d.revenue_chart.map(x=>+x.revenue),backgroundColor:blue,maxBarThickness:36}]},
    options:{...base,plugins:{...noLegend,tooltip:{callbacks:{label:c=>'₱'+c.parsed.y.toLocaleString()}}},scales:{x:{grid:{display:false},ticks:{maxTicksLimit:8}},y:{beginAtZero:true,suggestedMax:100,ticks:{callback:v=>'₱'+v.toLocaleString()}}}}});
  SC=new Chart(document.getElementById('statusChart'),{type:'doughnut',data:{labels:d.station_status.map(s=>s.status[0].toUpperCase()+s.status.slice(1)),datasets:[{data:d.station_status.map(s=>+s.cnt),backgroundColor:d.station_status.map(s=>status[s.status]),borderColor:APP.css('--card'),borderWidth:2}]},
    options:{...base,plugins:{legend:{position:'bottom'}},cutout:'60%'}});
  const hours=Array(24).fill(0);d.peak_hours.forEach(x=>{hours[+x.hour]=+x.count;});
  PC=new Chart(document.getElementById('peakChart'),{type:'bar',data:{labels:hours.map((_,i)=>i+':00'),datasets:[{label:'Bookings',data:hours,backgroundColor:blue}]},
    options:{...base,plugins:noLegend,scales:{x:{grid:{display:false},ticks:{maxTicksLimit:12}},y:{beginAtZero:true,ticks:{precision:0}}}}});
}
document.addEventListener('themechange',()=>{ if(last) drawCharts(last); });
APP.on({loadStats});
loadStats();
setInterval(loadStats,180000);
</script>
