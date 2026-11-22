<?php
require_once 'config/config.php';
$pageTitle  = 'Home';
$activePage = 'home';
$settings   = getSettings();
$totalStations = (int)(dbOne('SELECT COUNT(*) c FROM stations')['c']??0);
$availStations = (int)(dbOne("SELECT COUNT(*) c FROM stations WHERE status='available'")['c']??0);
$totalCities   = (int)(dbOne('SELECT COUNT(DISTINCT city) c FROM stations')['c']??0);
include 'includes/header.php';
?>
<meta name="base-url" content="<?= BASE_URL ?>">
<meta name="csrf"     content="<?= csrf() ?>">

<!-- HERO -->
<section class="hero">
  <div class="hero-grid"></div>
  <div class="container py-5" style="position:relative;z-index:2">
    <div class="row align-items-center g-5">
      <div class="col-lg-6">
        <div class="hero-eyebrow"><i class="bi bi-lightning-charge-fill"></i> Philippines EV Charging Network</div>
        <h1 class="hero-title">Charge Up,<br><span class="hl">Drive Further</span></h1>
        <p class="hero-sub">Locate, book, and navigate to EV charging stations across the Philippines. Real-time availability, instant booking.</p>
        <div class="d-flex flex-wrap gap-3">
          <a href="<?= BASE_URL ?>/map.php" class="btn-green btn btn-lg"><i class="bi bi-map-fill me-2"></i>Find Stations</a>
          <?php if (!isLoggedIn()): ?>
          <a href="<?= BASE_URL ?>/register.php" class="btn btn-outline-light btn-lg">Get Started</a>
          <a href="<?= BASE_URL ?>/login.php?guest=1" class="btn btn-lg" style="color:rgba(255,255,255,.55);border-color:rgba(255,255,255,.15)">Browse as Guest</a>
          <?php else: ?>
          <a href="<?= BASE_URL ?>/dashboard.php" class="btn btn-outline-light btn-lg"><i class="bi bi-speedometer2 me-2"></i>Dashboard</a>
          <?php endif; ?>
        </div>
        <div class="d-flex gap-4 mt-4 pt-2">
          <?php foreach ([[$totalStations.'+','Stations'],[$availStations,'Available Now'],[$totalCities.'+','Cities']] as [$num,$lbl]): ?>
          <div>
            <div style="font-family:var(--font-h);font-size:1.7rem;font-weight:800;color:var(--accent)"><?= $num ?></div>
            <div style="font-size:.75rem;color:rgba(255,255,255,.45)"><?= $lbl ?></div>
          </div>
          <?php endforeach; ?>
        </div>
      </div>
      <div class="col-lg-6">
        <div style="border-radius:20px;overflow:hidden;box-shadow:0 8px 40px rgba(0,192,112,.25);border:1px solid rgba(0,192,112,.2);height:420px">
          <div id="hero-map" style="width:100%;height:100%"></div>
        </div>
      </div>
    </div>
  </div>
</section>

<!-- FEATURES -->
<section class="py-5" style="background:var(--bg)">
  <div class="container">
    <div class="text-center mb-5">
      <h2 style="font-size:2rem">Everything you need to stay charged</h2>
      <p class="text-muted mt-2">Designed for Filipino EV drivers</p>
    </div>
    <div class="row g-4">
      <?php
      $feats = [
        ['bi-map-fill','#00c070','Live Map','Leaflet map with color-coded markers, auto-refresh every 3 minutes, and marker clustering.'],
        ['bi-calendar-check','#00c070','Easy Booking','Reserve your charging slot in seconds. Get a reference code instantly.'],
        ['bi-geo-alt-fill','#0a1628','Navigation','Point-to-point routing, ETA, Google Maps and Waze integration.'],
        ['bi-heart-fill','#00c070','Favorites','Pin your go-to stations for quick one-tap access.'],
        ['bi-lightning-charge','#0a1628','AC & DC','AC Mobility, EVIDA, Shell Recharge, Meralco EV, NLEX and more.'],
        ['bi-shield-check','#0a1628','Secure','PDO prepared statements, CSRF, secure sessions, role-based access.'],
      ];
      foreach ($feats as [$icon,$col,$title,$desc]): ?>
      <div class="col-md-6 col-lg-4">
        <div class="card-s p-4 h-100">
          <div style="width:50px;height:50px;border-radius:10px;background:<?= $col ?>18;display:flex;align-items:center;justify-content:center;margin-bottom:1rem">
            <i class="bi <?= $icon ?>" style="font-size:1.3rem;color:<?= $col ?>"></i>
          </div>
          <h5 style="font-size:.95rem;margin-bottom:.4rem"><?= $title ?></h5>
          <p style="font-size:.85rem;color:var(--muted);margin:0"><?= $desc ?></p>
        </div>
      </div>
      <?php endforeach; ?>
    </div>
  </div>
</section>

<!-- STATION PREVIEW -->
<section class="py-5 bg-white">
  <div class="container">
    <div class="d-flex align-items-center justify-content-between mb-4 flex-wrap gap-3">
      <h2 style="font-size:1.75rem;margin:0">Available Stations</h2>
      <a href="<?= BASE_URL ?>/map.php" class="btn-outline-g btn">View All <i class="bi bi-arrow-right ms-1"></i></a>
    </div>
    <div class="row g-3" id="station-preview"></div>
  </div>
</section>

<?php if (!isLoggedIn()): ?>
<section class="py-5" style="background:linear-gradient(135deg,var(--navy),#0d2a4a)">
  <div class="container text-center py-3">
    <h2 style="color:#fff;font-size:2rem;margin-bottom:.75rem">Ready to go electric?</h2>
    <p style="color:rgba(255,255,255,.55);max-width:460px;margin:0 auto 1.75rem">Join thousands of EV drivers across the Philippines using STARQE.</p>
    <div class="d-flex gap-3 justify-content-center flex-wrap">
      <a href="<?= BASE_URL ?>/register.php" class="btn-green btn btn-lg px-5">Create Free Account</a>
      <a href="<?= BASE_URL ?>/map.php" class="btn btn-outline-light btn-lg">Explore Map</a>
    </div>
  </div>
</section>
<?php endif; ?>

<?php
$extraScripts = '';
include 'includes/footer.php';
?>
<script>
const BASE = '<?= BASE_URL ?>';
// Hero mini map
const hmap = L.map('hero-map',{zoomControl:false,scrollWheelZoom:false,dragging:false,attributionControl:false});
L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png').addTo(hmap);
hmap.setView([14.5995,120.9842],10);
const cols={available:'#00c070',busy:'#ff8c00',full:'#ff4444',maintenance:'#9e9e9e'};

fetch(BASE+'/api/stations.php').then(r=>r.json()).then(res=>{
  if(!res.success) return;
  const prev = document.getElementById('station-preview');
  let cnt=0;
  res.data.forEach(s=>{
    L.circleMarker([+s.latitude,+s.longitude],{radius:7,fillColor:cols[s.status]||'#ccc',color:'#fff',weight:2,fillOpacity:.9})
      .bindPopup('<b>'+s.station_name+'</b><br>'+s.city).addTo(hmap);
    if(cnt<6&&s.status==='available'){
      cnt++;
      prev.insertAdjacentHTML('beforeend',`
      <div class="col-md-6 col-lg-4">
        <div class="station-card">
          <div class="p-3">
            <div class="d-flex align-items-center gap-2 mb-1">
              <span class="pill type-${s.charging_type.toLowerCase().replace('/','')}" style="font-size:.7rem"><i class="bi bi-lightning me-1"></i>${s.charging_type}</span>
              <span class="pill pill-available">Available</span>
            </div>
            <div style="font-weight:700;font-size:.95rem" class="text-truncate mb-1">${APP.esc(s.station_name)}</div>
            <div style="font-size:.78rem;color:var(--muted)" class="text-truncate mb-2"><i class="bi bi-geo-alt me-1"></i>${APP.esc(s.address)}, ${APP.esc(s.city)}</div>
            <div class="d-flex justify-content-between align-items-center mb-3">
              <span style="font-size:.8rem;color:var(--muted)"><i class="bi bi-plug me-1"></i>${s.available_ports}/${s.total_ports} free</span>
              <span style="font-size:.85rem;font-weight:700;color:var(--green)">₱${(+s.price_per_kwh).toFixed(2)}/kWh</span>
            </div>
            <div class="d-flex gap-2">
              <a href="${BASE}/map.php?sid=${s.station_id}" class="btn btn-outline-secondary btn-sm flex-fill"><i class="bi bi-map me-1"></i>View</a>
              <a href="${BASE}/booking.php?station_id=${s.station_id}" class="btn-green btn btn-sm flex-fill"><i class="bi bi-calendar-plus me-1"></i>Book</a>
            </div>
          </div>
        </div>
      </div>`);
    }
  });
});
</script>
