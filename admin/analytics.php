<?php
require_once '../config/config.php';
requireAdmin();
$pageTitle='Analytics'; $activePage='analytics'; $settings=getSettings();
include '../includes/header.php';
include '../includes/admin_sidebar.php';
?>
<meta name="base-url" content="<?= BASE_URL ?>"><meta name="csrf" content="<?= csrf() ?>">
<div class="admin-wrap"><div class="content">
  <?= breadcrumbs([['label'=>'Admin','url'=>BASE_URL.'/admin/dashboard.php'],['label'=>'Analytics']]) ?>
  <div class="d-flex align-items-center justify-content-between mb-4 flex-wrap gap-3">
    <h1 style="font-size:1.7rem;margin:0">Analytics</h1>
    <select id="period" class="form-select" style="width:auto" onchange="loadAll()">
      <option value="week">Last 7 Days</option><option value="month" selected>Last 30 Days</option><option value="year">Last 12 Months</option>
    </select>
  </div>
  <div class="row g-3 mb-4" id="am-metrics"></div>
  <div class="row g-4 mb-4">
    <div class="col-12"><div class="card-s">
      <div class="card-hd"><i class="bi bi-graph-up" style="color:var(--blue)"></i><span>Revenue Over Time</span></div>
      <div class="card-bd"><div class="chart-wrap" style="height:280px"><canvas id="revC"></canvas></div></div>
    </div></div>
  </div>
  <div class="row g-4 mb-4">
    <div class="col-md-6"><div class="card-s h-100">
      <div class="card-hd"><i class="bi bi-pie-chart" style="color:var(--blue)"></i><span>Station Status</span></div>
      <div class="card-bd"><div class="chart-wrap"><canvas id="doC"></canvas></div></div>
    </div></div>
    <div class="col-md-6"><div class="card-s h-100">
      <div class="card-hd"><i class="bi bi-clock" style="color:var(--blue)"></i><span>Peak Booking Hours</span></div>
      <div class="card-bd"><div class="chart-wrap"><canvas id="peakC"></canvas></div></div>
    </div></div>
  </div>
  <div class="card-s">
    <div class="card-hd"><i class="bi bi-bar-chart" style="color:var(--blue)"></i><span>Top 10 Stations by Revenue</span></div>
    <div class="card-bd"><div class="chart-wrap" style="height:280px"><canvas id="barC"></canvas></div></div>
  </div>
</div></div>
<?php include '../includes/footer.php'; ?>
<script>
const BASE='<?= BASE_URL ?>'; let C={};
async function loadAll(){
  const p=document.getElementById('period').value;
  const r=await APP.get(BASE+'/api/analytics.php',{period:p});
  if(!r.success){APP.errorState({boxId:'am-metrics'},r.message,'loadAll()');return;}
  const d=r.data;
  document.getElementById('am-metrics').innerHTML=[
    ['g','bi-people-fill',d.totals.users.toLocaleString(),'Users','+'+d.totals.new_users_month+' this month'],
    ['b','bi-ev-station-fill',d.totals.stations,'Stations',d.totals.available_stations+' available'],
    ['o','bi-calendar-check-fill',d.totals.bookings,'Bookings',d.totals.bookings_month+' this month'],
    ['g','bi-currency-exchange','₱'+parseInt(d.totals.revenue).toLocaleString(),'Revenue',d.totals.pending_reports+' pending reports'],
  ].map(([c,i,v,l,s])=>`<div class="col-6 col-lg-3"><div class="metric-card"><div class="m-icon ${c}"><i class="bi ${i}"></i></div><div class="m-val">${v}</div><div class="m-lbl">${l}</div><div class="m-sub">${s}</div></div></div>`).join('');

  if(C.rev)C.rev.destroy();
  C.rev=new Chart(document.getElementById('revC'),{type:'line',data:{labels:d.revenue_chart.map(x=>x.period),datasets:[{label:'Revenue',data:d.revenue_chart.map(x=>+x.revenue),borderColor:'#1877f2',backgroundColor:'rgba(24,119,242,.1)',tension:.4,fill:true},{label:'Bookings',data:d.revenue_chart.map(x=>+x.count),borderColor:'#0d6efd',backgroundColor:'rgba(13,110,253,.05)',tension:.4,fill:true,yAxisID:'y2'}]},options:{responsive:true,maintainAspectRatio:false,interaction:{mode:'index',intersect:false},scales:{x:{grid:{display:false},ticks:{maxTicksLimit:10}},y:{grid:{color:'#f0f0f0'},ticks:{callback:v=>'₱'+v.toLocaleString()}},y2:{position:'right',grid:{display:false}}}}});

  const sc={available:'#31a24c',busy:'#f7b928',full:'#e41e3f',maintenance:'#8a8d91'};
  if(C.do)C.do.destroy();
  C.do=new Chart(document.getElementById('doC'),{type:'doughnut',data:{labels:d.station_status.map(s=>s.status),datasets:[{data:d.station_status.map(s=>+s.cnt),backgroundColor:d.station_status.map(s=>sc[s.status]||'#ccc'),borderWidth:2}]},options:{responsive:true,maintainAspectRatio:false,plugins:{legend:{position:'bottom'}},cutout:'65%'}});

  const ph=Array(24).fill(0);d.peak_hours.forEach(x=>{ph[+x.hour]=+x.count;});
  if(C.pk)C.pk.destroy();
  C.pk=new Chart(document.getElementById('peakC'),{type:'bar',data:{labels:Array.from({length:24},(_,i)=>i+':00'),datasets:[{data:ph,backgroundColor:'rgba(24,119,242,.7)',borderRadius:4}]},options:{responsive:true,maintainAspectRatio:false,plugins:{legend:{display:false}},scales:{x:{grid:{display:false},ticks:{maxTicksLimit:12}},y:{grid:{color:'#f0f0f0'}}}}});

  if(C.bar)C.bar.destroy();
  C.bar=new Chart(document.getElementById('barC'),{type:'bar',data:{labels:d.station_usage.map(s=>s.station_name.substring(0,22)+(s.station_name.length>22?'…':'')),datasets:[{label:'Revenue',data:d.station_usage.map(s=>+s.revenue),backgroundColor:'rgba(24,119,242,.75)',borderRadius:6}]},options:{indexAxis:'y',responsive:true,maintainAspectRatio:false,plugins:{legend:{display:false}},scales:{x:{grid:{color:'#f0f0f0'},ticks:{callback:v=>'₱'+v.toLocaleString()}},y:{grid:{display:false}}}}});
}
loadAll();
setInterval(loadAll,180000);
</script>
