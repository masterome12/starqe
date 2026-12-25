<?php
require_once 'config/config.php';
$pageTitle  = 'Home';
$activePage = 'home';
$settings   = getSettings();
$total = (int)(dbOne('SELECT COUNT(*) c FROM stations')['c']??0);
$free  = dbAll("SELECT station_id,station_name,address,city,charging_type,power_capacity,available_ports,total_ports,price_per_kwh
                FROM stations WHERE status='available' AND available_ports>0 ORDER BY available_ports DESC, station_name LIMIT 6");
$openCount = (int)(dbOne("SELECT COUNT(*) c FROM stations WHERE status='available'")['c']??0);
$cities = dbAll('SELECT city, COUNT(*) c FROM stations GROUP BY city ORDER BY c DESC, city LIMIT 14');
include 'includes/header.php';
?>
<meta name="base-url" content="<?= BASE_URL ?>">
<meta name="csrf"     content="<?= csrf() ?>">

<section class="home-top">
  <div class="container">
    <div class="row align-items-center g-4">
      <div class="col-lg-6">
        <h1>Find a place to charge your EV</h1>
        <p><?= $total ?> charging stations in the Philippines, with prices, free ports and directions. <?= $openCount ?> are open for booking now.</p>
        <form class="home-search" action="<?= BASE_URL ?>/map.php" method="get" role="search">
          <label class="visually-hidden" for="home-q">City, station or operator</label>
          <input type="search" class="inp" id="home-q" name="q" maxlength="80" placeholder="City, station or operator">
          <button type="submit" class="btn"><i class="bi bi-search me-1" aria-hidden="true"></i>Search</button>
        </form>
        <div class="home-alt">
          <?php if (!isLoggedIn()): ?>
          Or <a href="<?= BASE_URL ?>/login.php?guest=1">open the map</a>. You need <a href="<?= BASE_URL ?>/register.php">an account</a> to book.
          <?php else: ?>
          Or go to <a href="<?= BASE_URL ?>/map.php">the map</a> or <a href="<?= BASE_URL ?>/bookings.php">your bookings</a>.
          <?php endif; ?>
        </div>
      </div>
      <div class="col-lg-6"><div id="home-map" class="home-map"></div></div>
    </div>
  </div>
</section>

<section style="padding:2.25rem 0 3rem">
  <div class="container">
    <div class="row g-4">
      <div class="col-lg-8">
        <h2 class="h4 mb-3">Free ports right now</h2>
        <div class="card-s">
          <?php if (!$free): ?>
          <div class="empty"><i class="bi bi-ev-station" aria-hidden="true"></i><h5>No stations are free right now</h5>
            <p>The map shows busy and full stations too.</p></div>
          <?php endif; ?>
          <?php foreach ($free as $s): ?>
          <div class="home-row">
            <div class="home-row-main">
              <a href="<?= BASE_URL ?>/map.php?sid=<?= (int)$s['station_id'] ?>" style="font-weight:600"><?= clean($s['station_name']) ?></a>
              <div class="text-muted" style="font-size:.86rem"><?= clean($s['address'].', '.$s['city']) ?></div>
            </div>
            <div class="home-row-num">
              <div><?= (int)$s['available_ports'] ?> of <?= (int)$s['total_ports'] ?> free</div>
              <div class="text-muted"><?= clean($s['charging_type']) ?> · <?= money((float)$s['price_per_kwh']) ?>/kWh</div>
            </div>
            <a href="<?= BASE_URL ?>/booking.php?station_id=<?= (int)$s['station_id'] ?>" class="btn btn-sm btn-outline-secondary" aria-label="Book <?= clean($s['station_name']) ?>">Book</a>
          </div>
          <?php endforeach; ?>
        </div>
        <p class="text-muted mt-2 mb-0" style="font-size:.86rem">A booking is a request: the station team approves it, and you can cancel before it starts.</p>
      </div>
      <div class="col-lg-4">
        <h2 class="h4 mb-3">Stations by city</h2>
        <ul class="city-list">
          <?php foreach ($cities as $c): ?>
          <li><a href="<?= BASE_URL ?>/map.php?q=<?= urlencode($c['city']) ?>"><?= clean($c['city']) ?><span><?= (int)$c['c'] ?></span></a></li>
          <?php endforeach; ?>
        </ul>
      </div>
    </div>
  </div>
</section>

<?php ob_start(); ?>
<script>
const homeMap = L.map('home-map', {zoomControl:false, scrollWheelZoom:false, dragging:false, attributionControl:true}).setView([14.5995,120.9842], 11);
L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {attribution:'© OpenStreetMap'}).addTo(homeMap);
const pins = L.layerGroup().addTo(homeMap);
APP.get(APP.baseUrl + '/api/stations.php').then(res => {
  if (!res.success) return;   // the page is complete without the pins
  const draw = () => {
    pins.clearLayers();
    const colours = APP.statusColors;
    res.data.forEach(s => L.circleMarker([+s.latitude, +s.longitude], {radius:7, fillColor:colours[s.status], color:'#fff', weight:2, fillOpacity:1})
      .bindPopup('<b>' + APP.esc(s.station_name) + '</b><br>' + APP.esc(s.city)).addTo(pins));
  };
  draw();
  document.addEventListener('themechange', draw);
});
</script>
<?php
$extraScripts = ob_get_clean();
include 'includes/footer.php';
?>
