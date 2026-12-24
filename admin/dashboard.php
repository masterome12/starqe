<?php
require_once '../config/config.php';
requireAdmin();
$pageTitle='Admin Dashboard'; $activePage='dash'; $settings=getSettings();
include '../includes/header.php';
include '../includes/admin_sidebar.php';
?>
<meta name="base-url" content="<?= BASE_URL ?>"><meta name="csrf" content="<?= csrf() ?>">
<div class="admin-wrap"><div class="content">
  <?= breadcrumbs([['label'=>'Admin Dashboard']]) ?>
  <div class="d-flex align-items-center justify-content-between mb-4 flex-wrap gap-3">
    <div><h1 style="font-size:1.7rem;margin-bottom:.2rem">Dashboard</h1>
      <p class="text-muted mb-0" style="font-size:.875rem"><?= date('l, F j, Y') ?></p></div>
    <div class="d-flex gap-2">
      <select id="period" class="form-select form-select-sm" style="width:auto" onchange="loadStats()">
        <option value="week">Last 7 Days</option><option value="month" selected>Last 30 Days</option><option value="year">Last 12 Months</option>
      </select>
      <button class="btn-green btn btn-sm" onclick="loadStats()"><i class="bi bi-arrow-clockwise me-1"></i>Refresh</button>
    </div>
  </div>
  <div class="row g-3 mb-4" id="metrics"></div>
  <div class="row g-4 mb-4">
    <div class="col-lg-8"><div class="card-s h-100">
      <div class="card-hd"><i class="bi bi-bar-chart-line" style="color:var(--blue)"></i><span>Revenue Trend</span></div>
      <div class="card-bd"><div class="chart-wrap"><canvas id="revChart"></canvas></div></div>
    </div></div>
    <div class="col-lg-4"><div class="card-s h-100">
      <div class="card-hd"><i class="bi bi-pie-chart" style="color:var(--blue)"></i><span>Station Status</span></div>
      <div class="card-bd"><div class="chart-wrap"><canvas id="statusChart"></canvas></div></div>
    </div></div>
  </div>
  <div class="row g-4 mb-4">
    <div class="col-lg-6"><div class="card-s h-100">
      <div class="card-hd"><i class="bi bi-clock" style="color:var(--blue)"></i><span>Peak Hours</span></div>
      <div class="card-bd"><div class="chart-wrap"><canvas id="peakChart"></canvas></div></div>
    </div></div>
    <div class="col-lg-6"><div class="card-s h-100">
      <div class="card-hd"><i class="bi bi-trophy" style="color:var(--blue)"></i><span>Top Stations</span></div>
      <div id="top-list" class="card-bd p-0"></div>
    </div></div>
  </div>
  <div class="row g-3">
    <?php foreach([['bi-people','Users',BASE_URL.'/admin/users.php','b'],['bi-ev-station','Stations',BASE_URL.'/admin/stations.php','g'],['bi-calendar-check','Bookings',BASE_URL.'/admin/bookings.php','o'],['bi-flag','Reports',BASE_URL.'/admin/reports.php','r']] as [$ic,$lb,$url,$col]): ?>
    <div class="col-6 col-lg-3">
      <a href="<?= $url ?>" class="metric-card d-flex align-items-center gap-3 text-decoration-none" style="padding:1rem">
        <div class="m-icon <?= $col ?>"><i class="bi <?= $ic ?>"></i></div>
        <span style="font-weight:600;font-size:.875rem;color:var(--navy)"><?= $lb ?></span>
        <i class="bi bi-chevron-right ms-auto" style="color:var(--light)"></i>
      </a>
    </div>
    <?php endforeach; ?>
  </div>
</div></div>
<?php include '../includes/footer.php'; ?>
<script>
const BASE='<?= BASE_URL ?>';
let RC,SC,PC;
async function loadStats(){
  const p=document.getElementById('period').value;
  const r=await APP.get(BASE+'/api/analytics.php',{period:p});
  if(!r.success){APP.errorState({boxId:'metrics'},r.message,'loadStats()');APP.errorState({boxId:'top-list'},r.message);return;}
  const d=r.data;
  document.getElementById('metrics').innerHTML=[
    ['g','bi-people-fill',d.totals.users.toLocaleString(),'Total Users','+'+d.totals.new_users_month+' this month'],
    ['b','bi-ev-station-fill',d.totals.stations,'Total Stations',d.totals.available_stations+' available'],
    ['o','bi-calendar-clock','<a href="'+BASE+'/admin/bookings.php?status=pending" class="text-decoration-none" style="color:inherit">'+d.totals.pending_bookings+'</a>','Pending Bookings',d.totals.pending_bookings?'Needs review':'All caught up'],
    ['r','bi-flag-fill','<a href="'+BASE+'/admin/reports.php" class="text-decoration-none" style="color:inherit">'+d.totals.pending_reports+'</a>','Pending Reviews',d.totals.pending_reports?'Needs review':'All caught up'],
    ['g','bi-currency-exchange','₱'+parseInt(d.totals.revenue).toLocaleString(),'Total Revenue',d.totals.bookings_month+' bookings this month'],
  ].map(([c,i,v,l,s])=>`<div class="col-6 col-lg-3"><div class="metric-card"><div class="m-icon ${c}"><i class="bi ${i}"></i></div><div class="m-val">${v}</div><div class="m-lbl">${l}</div><div class="m-sub">${s}</div></div></div>`).join('');

  if(RC)RC.destroy();
  RC=new Chart(document.getElementById('revChart'),{type:'line',data:{labels:d.revenue_chart.map(x=>x.period),datasets:[{label:'Revenue (₱)',data:d.revenue_chart.map(x=>+x.revenue),borderColor:'#1877f2',backgroundColor:'rgba(24,119,242,.1)',tension:.4,fill:true,pointRadius:3}]},options:{responsive:true,maintainAspectRatio:false,plugins:{legend:{display:false}},scales:{x:{grid:{display:false},ticks:{maxTicksLimit:8}},y:{grid:{color:'#f0f0f0'},ticks:{callback:v=>'₱'+v.toLocaleString()}}}}});

  const scols={available:'#31a24c',busy:'#f7b928',full:'#e41e3f',maintenance:'#8a8d91'};
  if(SC)SC.destroy();
  SC=new Chart(document.getElementById('statusChart'),{type:'doughnut',data:{labels:d.station_status.map(s=>s.status),datasets:[{data:d.station_status.map(s=>+s.cnt),backgroundColor:d.station_status.map(s=>scols[s.status]||'#ccc'),borderWidth:2}]},options:{responsive:true,maintainAspectRatio:false,plugins:{legend:{position:'bottom'}},cutout:'65%'}});

  const ph=Array(24).fill(0);d.peak_hours.forEach(x=>{ph[+x.hour]=+x.count;});
  if(PC)PC.destroy();
  PC=new Chart(document.getElementById('peakChart'),{type:'bar',data:{labels:Array.from({length:24},(_,i)=>i+':00'),datasets:[{data:ph,backgroundColor:'rgba(24,119,242,.7)',borderRadius:4}]},options:{responsive:true,maintainAspectRatio:false,plugins:{legend:{display:false}},scales:{x:{grid:{display:false},ticks:{maxTicksLimit:12}},y:{grid:{color:'#f0f0f0'}}}}});

  document.getElementById('top-list').innerHTML=d.station_usage.map((s,i)=>`
    <div class="d-flex align-items-center gap-3 px-4 py-3 border-bottom">
      <div style="width:22px;height:22px;border-radius:50%;background:${i===0?'#ffd60a':i===1?'#c0c0c0':i===2?'#cd7f32':'var(--border)'};display:flex;align-items:center;justify-content:center;font-size:.7rem;font-weight:700">${i+1}</div>
      <div style="flex:1;min-width:0"><div style="font-weight:600;font-size:.875rem" class="text-truncate">${APP.esc(s.station_name)}</div><div style="font-size:.75rem;color:var(--muted)">${s.bookings} bookings</div></div>
      <div style="font-weight:700;color:var(--green-text);font-size:.875rem">₱${(+s.revenue).toLocaleString('en-PH',{minimumFractionDigits:0})}</div>
    </div>`).join('');
}
loadStats();
setInterval(loadStats,180000);
</script>
