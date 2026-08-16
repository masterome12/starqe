<?php
require_once 'config/config.php';
$pageTitle  = 'Live Map';
$activePage = 'map';
$settings   = getSettings();
$focusSid   = intVal($_GET['sid']??0);
include 'includes/header.php';
?>
<meta name="base-url" content="<?= BASE_URL ?>">
<meta name="csrf"     content="<?= csrf() ?>">
<style>
  body{overflow:hidden}
  .page-wrap{padding-top:var(--nav-h);position:relative}
</style>

<div class="page-wrap">
  <div id="starqe-map"></div>

  <!-- SIDEBAR PANEL -->
  <div class="map-panel" id="map-panel">
    <!-- Search box -->
    <div class="map-box">
      <div class="d-flex align-items-center gap-2 mb-2">
        <i class="bi bi-search" style="color:var(--muted)"></i>
        <input type="text" id="map-q" placeholder="Search station, city, address..." style="border:none;outline:none;flex:1;font-size:.875rem;background:transparent" oninput="applyFilter()">
        <button onclick="document.getElementById('map-q').value='';applyFilter()" style="background:none;border:none;color:var(--muted);cursor:pointer;padding:0"><i class="bi bi-x-circle"></i></button>
      </div>
      <div class="d-flex gap-2 mb-2 flex-wrap">
        <select id="map-status" class="form-select form-select-sm" style="font-size:.78rem;border-color:var(--border)" onchange="applyFilter()">
          <option value="">All Status</option>
          <option value="available">Available</option>
          <option value="busy">Busy</option>
          <option value="full">Full</option>
          <option value="maintenance">Maintenance</option>
        </select>
        <select id="map-type" class="form-select form-select-sm" style="font-size:.78rem;border-color:var(--border)" onchange="applyFilter()">
          <option value="">All Types</option>
          <option value="AC">AC</option>
          <option value="DC">DC</option>
          <option value="AC/DC">AC/DC</option>
        </select>
      </div>
      <div class="d-flex gap-2">
        <button onclick="SMAP.locate()" class="btn btn-sm flex-fill" style="background:var(--green-lite);color:var(--green);border:none;border-radius:6px;font-size:.78rem"><i class="bi bi-crosshair me-1"></i>My Location</button>
      </div>
    </div>

    <!-- Station list -->
    <div class="station-list">
      <div class="px-3 py-2 d-flex justify-content-between align-items-center" style="background:var(--bg);border-bottom:1px solid var(--border)">
        <span style="font-size:.72rem;font-weight:700;text-transform:uppercase;letter-spacing:.06em;color:var(--muted)">Stations</span>
        <span id="station-count" style="font-size:.75rem;color:var(--muted)">Loading…</span>
      </div>
      <?php if (isUser()): ?>
      <div class="px-3 pt-2" id="booking-badge-row" style="display:none">
        <span class="active-booking-badge"><i class="bi bi-calendar-check-fill"></i><span id="active-booking-count">0</span> active booking(s) on map</span>
      </div>
      <?php endif; ?>
      <div id="station-list"><div class="empty"><i class="bi bi-hourglass-split"></i><p>Loading…</p></div></div>
    </div>

    <!-- Refresh bar -->
    <div class="map-box py-2 d-flex align-items-center gap-2" style="font-size:.72rem;color:var(--muted)">
      <div id="refresh-dot" style="width:6px;height:6px;border-radius:50%;background:var(--green);flex-shrink:0"></div>
      Live · Auto-refresh 3 min · <span id="last-refresh">Now</span>
    </div>
  </div>

  <!-- DIRECTIONS PANEL -->
  <div class="route-panel" id="route-panel">
    <div class="map-box">
      <div class="d-flex align-items-center justify-content-between mb-2">
        <div class="d-flex align-items-center gap-2"><i class="bi bi-signpost-2-fill" style="color:var(--green)"></i><span style="font-weight:700;font-size:.9rem">Directions</span></div>
        <button onclick="SROUTE.close()" class="route-close-btn" title="Close directions"><i class="bi bi-x-lg"></i></button>
      </div>
      <div class="route-endpoint">
        <div class="route-dot start"></div>
        <div class="route-endpoint-body"><div class="route-endpoint-lbl">Start</div><div class="route-endpoint-val" id="rp-start-lbl">Not set</div></div>
      </div>
      <div class="route-endpoint">
        <div class="route-dot dest"></div>
        <div class="route-endpoint-body"><div class="route-endpoint-lbl">Destination</div><div class="route-endpoint-val" id="rp-dest-lbl">—</div></div>
      </div>
      <div class="d-flex gap-2 mt-2 flex-wrap">
        <button class="btn btn-sm flex-fill route-btn-mylocation" onclick="SROUTE.useMyLocation()"><i class="bi bi-crosshair me-1"></i>My Location</button>
        <button class="btn btn-sm btn-outline-secondary flex-fill" style="font-size:.76rem" onclick="SROUTE.pickOnMap()"><i class="bi bi-geo-alt me-1"></i>Pick on Map</button>
      </div>
      <div class="d-flex gap-2 mt-2">
        <input type="text" class="inp" id="rp-search" placeholder="Search start address…" style="font-size:.8rem;padding:.45rem .7rem" onkeydown="if(event.key==='Enter')SROUTE.searchStart(this.value)">
        <button class="btn btn-sm btn-outline-secondary" onclick="SROUTE.searchStart(document.getElementById('rp-search').value)" title="Search"><i class="bi bi-search"></i></button>
      </div>
    </div>
    <div class="route-scroll" id="route-body">
      <div class="empty p-3"><i class="bi bi-signpost-split"></i><p style="font-size:.8rem">Set a start point above to get directions.</p></div>
    </div>
  </div>

  <!-- LEGEND -->
  <div class="map-legend">
    <div class="legend-title">Status</div>
    <div class="legend-item"><div class="legend-dot" style="background:#00c070"></div>Available</div>
    <div class="legend-item"><div class="legend-dot" style="background:#ff8c00"></div>Busy</div>
    <div class="legend-item"><div class="legend-dot" style="background:#ff4444"></div>Full</div>
    <div class="legend-item"><div class="legend-dot" style="background:#9e9e9e"></div>Maintenance</div>
    <div class="legend-title mt-2">Type</div>
    <div class="legend-item"><span style="font-size:.68rem;font-weight:700;background:rgba(0,192,112,.12);color:#00964f;padding:.1rem .4rem;border-radius:4px">AC</span> Alternating</div>
    <div class="legend-item"><span style="font-size:.68rem;font-weight:700;background:rgba(13,110,253,.12);color:#0d6efd;padding:.1rem .4rem;border-radius:4px">DC</span> Direct</div>
  </div>

  <!-- Mobile panel toggle -->
  <button id="show-map-panel-btn" onclick="document.getElementById('map-panel').classList.toggle('open')"
    style="display:none;position:fixed;bottom:1.5rem;right:1.5rem;z-index:950;background:var(--green);color:#fff;border:none;border-radius:50%;width:50px;height:50px;align-items:center;justify-content:center;font-size:1.2rem;box-shadow:0 4px 16px rgba(0,192,112,.4);cursor:pointer">
    <i class="bi bi-list-ul"></i>
  </button>
</div>

<?php include 'includes/footer.php'; ?>
<script>
SMAP.init('starqe-map');
SROUTE.init(SMAP.map);

// Override renderList to update last-refresh
const _rl = SMAP.renderList.bind(SMAP);
SMAP.renderList = function(data){
  _rl(data);
  const t = document.getElementById('last-refresh');
  if(t) t.textContent = new Date().toLocaleTimeString('en-PH',{hour:'2-digit',minute:'2-digit'});
};

// Focus on station from URL, optionally opening turn-by-turn directions to it
<?php if($focusSid): ?>
setTimeout(()=>{
  SMAP.focus(<?= $focusSid ?>);
  <?php if(!empty($_GET['route'])): ?>
  SROUTE.openById(<?= $focusSid ?>);
  <?php endif; ?>
}, 1800);
<?php endif; ?>

const applyFilter = APP.debounce(()=>{
  SMAP.filter(
    document.getElementById('map-q').value,
    document.getElementById('map-status').value,
    document.getElementById('map-type').value
  );
},300);
</script>
