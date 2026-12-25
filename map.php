<?php
require_once 'config/config.php';
$pageTitle  = 'Live Map';
$activePage = 'map';
$settings   = getSettings();
$focusSid   = intVal($_GET['sid']??0);
$startQ     = mb_substr(sanitize(is_string($_GET['q']??null)?$_GET['q']:''),0,80);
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
        <i class="bi bi-search" aria-hidden="true" style="color:var(--muted)"></i>
        <input type="text" id="map-q" aria-label="Search stations by name, city, barangay or address" placeholder="Station, city, barangay or address" class="map-search" maxlength="80" value="<?= clean($startQ) ?>" data-input="applyFilter">
        <button type="button" data-click="clearSearch" aria-label="Clear search" style="background:none;border:none;color:var(--muted);cursor:pointer;padding:0"><i class="bi bi-x-circle"></i></button>
      </div>
      <div class="d-flex gap-2 mb-2 flex-wrap">
        <select id="map-status" class="form-select form-select-sm" aria-label="Status" data-change="applyFilter">
          <option value="">Any status</option>
          <option value="available">Available</option>
          <option value="busy">Busy</option>
          <option value="full">Full</option>
          <option value="maintenance">Maintenance</option>
        </select>
        <select id="map-type" class="form-select form-select-sm" aria-label="Charger type" data-change="applyFilter">
          <option value="">Any type</option>
          <option value="AC">AC</option>
          <option value="DC">DC</option>
          <option value="AC/DC">AC/DC</option>
        </select>
      </div>
      <div class="d-flex gap-2">
        <button type="button" data-click="locateMe" class="btn btn-sm btn-outline-secondary flex-fill"><i class="bi bi-crosshair me-1"></i>My location</button>
      </div>
      <?php if (isAdmin()): ?>
      <div class="d-flex gap-2 mt-2">
        <button type="button" id="add-station-btn" data-click="addStation" class="btn btn-sm btn-green flex-fill"><i class="bi bi-plus-lg me-1"></i>Add station</button>
      </div>
      <?php endif; ?>
    </div>

    <!-- Station list -->
    <div class="station-list">
      <div class="px-3 py-2 d-flex justify-content-between align-items-center" style="background:var(--bg);border-bottom:1px solid var(--border)">
        <span style="font-size:.9rem;font-weight:600;color:var(--heading)">Stations</span>
        <div class="d-flex align-items-center gap-1">
          <span id="station-count" role="status" aria-live="polite" style="font-size:.75rem;color:var(--muted)">Loading…</span>
          <button type="button" class="map-panel-close" aria-label="Close station list" data-click="togglePanel"><i class="bi bi-x-lg" aria-hidden="true"></i></button>
        </div>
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
      <span>Updated <span id="last-refresh">now</span>, refreshes every 3 minutes</span>
    </div>
  </div>

  <!-- DIRECTIONS PANEL -->
  <div class="route-panel" id="route-panel">
    <div class="map-box">
      <div class="d-flex align-items-center justify-content-between mb-2">
        <div class="d-flex align-items-center gap-2"><i class="bi bi-signpost-2-fill" style="color:var(--blue)"></i><span style="font-weight:700;font-size:.9rem">Directions</span></div>
        <button type="button" data-click="closeRoute" class="route-close-btn" title="Close directions" aria-label="Close directions"><i class="bi bi-x-lg"></i></button>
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
        <button type="button" class="btn btn-sm btn-outline-secondary flex-fill" data-click="routeFromMe"><i class="bi bi-crosshair me-1"></i>My location</button>
        <button type="button" class="btn btn-sm btn-outline-secondary flex-fill" data-click="routeFromMap"><i class="bi bi-geo-alt me-1"></i>Pick on map</button>
      </div>
      <form class="d-flex gap-2 mt-2" data-submit="routeFromSearch" novalidate>
        <input type="search" class="inp" id="rp-search" maxlength="120" placeholder="Start address" aria-label="Start address">
        <button type="submit" class="btn btn-sm btn-outline-secondary" aria-label="Search for this address"><i class="bi bi-search"></i></button>
      </form>
    </div>
    <div class="route-scroll" id="route-body">
      <div class="empty p-3"><i class="bi bi-signpost-split"></i><p style="font-size:.8rem">Set a start point above to get directions.</p></div>
    </div>
  </div>

  <!-- LEGEND -->
  <div class="map-legend">
    <div class="legend-title">Status</div>
    <div class="legend-item"><div class="legend-dot" style="background:var(--status-available)"></div>Available</div>
    <div class="legend-item"><div class="legend-dot" style="background:var(--status-busy)"></div>Busy</div>
    <div class="legend-item"><div class="legend-dot" style="background:var(--status-full)"></div>Full</div>
    <div class="legend-item"><div class="legend-dot" style="background:var(--status-maintenance)"></div>Maintenance</div>
    <div class="legend-title mt-2">Type</div>
    <div class="legend-item"><span class="pill type-ac" style="font-size:.68rem">AC</span> Slower</div>
    <div class="legend-item"><span class="pill type-dc" style="font-size:.68rem">DC</span> Fast</div>
  </div>

  <!-- Mobile panel toggle -->
  <button id="show-map-panel-btn" type="button" title="Show station list" aria-label="Show station list" data-click="togglePanel"
    style="display:none;position:fixed;bottom:1.5rem;right:1.5rem;z-index:950;background:var(--blue-cta);color:#fff;border:none;border-radius:50%;width:50px;height:50px;align-items:center;justify-content:center;font-size:1.2rem;box-shadow:var(--sh-lg);cursor:pointer">
    <i class="bi bi-list-ul"></i>
  </button>

  <?php if (isAdmin()): ?>
  <!-- Placement-mode banner -->
  <div id="add-station-banner" style="display:none;position:absolute;top:calc(var(--nav-h) + 1rem);left:50%;transform:translateX(-50%);z-index:1000;background:var(--blue-deep);color:#fff;padding:.6rem 1.1rem;border-radius:var(--r-sm);font-size:.82rem;font-weight:600;box-shadow:var(--sh-lg);align-items:center;gap:.6rem">
    <i class="bi bi-geo-alt"></i>
    <span>Click anywhere on the map to place the new station</span>
    <button type="button" data-click="cancelPlacement" class="btn-close btn-close-white" style="font-size:.65rem" aria-label="Cancel"></button>
  </div>
  <?php endif; ?>
</div>

<?php if (isUser()): ?>
<!-- Report Station Modal (any logged-in user) -->
<div class="modal fade" id="mapReportModal" tabindex="-1">
  <div class="modal-dialog modal-dialog-centered"><form class="modal-content" data-submit="sendReport" novalidate>
    <div class="modal-header"><h5 class="modal-title">Report a problem</h5>
      <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button></div>
    <div class="modal-body">
      <div id="mr-alert" class="alert alert-danger d-none" role="alert" aria-live="assertive"></div>
      <div class="mb-2" style="font-weight:600" id="mr-station-name"></div>
      <div class="mb-3"><label class="lbl" for="mr-type">What is wrong?</label>
        <select class="inp" id="mr-type">
          <option value="full">No free ports</option>
          <option value="offline">Station is offline</option>
          <option value="damaged">Equipment is damaged</option>
          <option value="wrong_info">Details here are wrong</option>
          <option value="other">Something else</option>
        </select>
      </div>
      <div class="mb-3"><label class="lbl" for="mr-remarks">Details</label>
        <textarea class="inp" id="mr-remarks" rows="3" maxlength="500"></textarea>
      </div>
    </div>
    <div class="modal-footer">
      <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Go back</button>
      <button type="submit" class="btn-green btn" id="mr-submit-btn">Send report</button>
    </div>
  </form></div>
</div>
<script>
const MapReport = {
    stationId: null,
    open(id, name) {
        this.stationId = id;
        document.getElementById('mr-station-name').textContent = name;
        document.getElementById('mr-type').value = 'full';
        document.getElementById('mr-remarks').value = '';
        APP.forms.banner('mr-alert');
        MAP_REPORT_V.clear();
        new bootstrap.Modal(document.getElementById('mapReportModal')).show();
    },
    async submit() {
        APP.forms.banner('mr-alert');
        if (!MAP_REPORT_V.validateAll()) return;
        await APP.withLock(document.getElementById('mr-submit-btn'), async () => {
            const r = await APP.post(APP.baseUrl + '/api/reports.php', {
                station_id: this.stationId,
                report_type: document.getElementById('mr-type').value,
                remarks: document.getElementById('mr-remarks').value
            });
            if (!r.success) { APP.forms.banner('mr-alert', r.message); return; }
            bootstrap.Modal.getInstance(document.getElementById('mapReportModal')).hide();
            APP.toast(r.message, 'success');
        }, 'Sending…');
    }
};
</script>
<?php endif; ?>

<?php if (isAdmin()): ?>
<!-- Add Station Modal (admin only) -->
<div class="modal fade" id="addStationModal" tabindex="-1">
  <div class="modal-dialog modal-dialog-centered modal-lg">
    <form class="modal-content" data-submit="saveStation" novalidate>
      <div class="modal-header"><h5 class="modal-title">Add a station</h5><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button></div>
      <div class="modal-body">
        <div id="as-alert" class="alert alert-danger d-none" role="alert" aria-live="assertive"></div>
        <div class="row g-3">
          <div class="col-md-8"><label class="lbl" for="as-name">Station Name *</label><input type="text" class="inp" id="as-name" maxlength="180" placeholder="e.g. AC Mobility - Mall Name"></div>
          <div class="col-md-4"><label class="lbl" for="as-status">Status</label>
            <select class="inp" id="as-status"><option value="available">Available</option><option value="busy">Busy</option><option value="full">Full</option><option value="maintenance">Maintenance</option></select></div>
          <div class="col-12"><label class="lbl" for="as-addr">Address *</label><input type="text" class="inp" id="as-addr" maxlength="255"></div>
          <div class="col-md-4"><label class="lbl" for="as-city">City *</label><input type="text" class="inp" id="as-city" maxlength="100" placeholder="e.g. Makati"></div>
          <div class="col-md-4"><label class="lbl" for="as-lat">Latitude *</label><input type="number" step="any" class="inp" id="as-lat" placeholder="Click the map to set" readonly></div>
          <div class="col-md-4"><label class="lbl" for="as-lng">Longitude *</label><input type="number" step="any" class="inp" id="as-lng" placeholder="Click the map to set" readonly></div>
          <div class="col-md-3"><label class="lbl" for="as-type">Type</label>
            <select class="inp" id="as-type"><option value="AC">AC</option><option value="DC">DC</option><option value="AC/DC">AC/DC</option></select></div>
          <div class="col-md-3"><label class="lbl" for="as-power">Power (kW)</label><input type="number" step="0.01" class="inp" id="as-power" value="7.4"></div>
          <div class="col-md-3"><label class="lbl" for="as-price">Price/kWh (₱)</label><input type="number" step="0.01" class="inp" id="as-price" value="12.00"></div>
          <div class="col-md-3"><label class="lbl" for="as-op">Operator</label><input type="text" class="inp" id="as-op" maxlength="150" placeholder="e.g. AC Mobility"></div>
          <div class="col-md-6"><label class="lbl" for="as-avail">Available Ports</label><input type="number" class="inp" id="as-avail" value="2" min="0"></div>
          <div class="col-md-6"><label class="lbl" for="as-total">Total Ports</label><input type="number" class="inp" id="as-total" value="2" min="1"></div>
        </div>
        <div class="field-hint mt-3">
          The location is where you clicked on the map. To move it, close this and click <b>Add station</b> again.
        </div>
      </div>
      <div class="modal-footer">
        <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Go back</button>
        <button type="submit" class="btn-green btn" id="as-save-btn">Add station</button>
      </div>
    </form>
  </div>
</div>
<?php endif; ?>

<?php include 'includes/footer.php'; ?>
<script src="<?= BASE_URL ?>/assets/js/map.js?v=<?= @filemtime(__DIR__.'/assets/js/map.js') ?: time() ?>"></script>
<script>
<?php if (isUser()): ?>
const MAP_REPORT_V = APP.forms.attach({
  'mr-remarks': [APP.rules.requiredIf('mr-type','other','Please describe the problem.'), APP.rules.maxLen(500,'Details')],
});
<?php endif; ?>
// A link can ask for one station (sid, with route=1 for directions) or a
// search (q). Both wait for the stations to be drawn first.
const START = {sid: <?= $focusSid ?>, route: <?= empty($_GET['route'])?'false':'true' ?>};
const searchBox = document.getElementById('map-q');
SMAP._filter.q = searchBox.value.toLowerCase();
SMAP.init('starqe-map', {move: !START.sid && !searchBox.value}).then(() => {
  if (START.sid) {
    SMAP.focus(START.sid);
    if (START.route) SROUTE.openById(START.sid);
  } else if (searchBox.value) {
    const found = SMAP._visible();
    if (found.length) SMAP.map.fitBounds(found.map(s => [+s.latitude, +s.longitude]), {padding:[60,60], maxZoom:15});
  }
});
SROUTE.init(SMAP.map);

const applyFilter = APP.debounce(()=>{
  SMAP.filter(
    document.getElementById('map-q').value,
    document.getElementById('map-status').value,
    document.getElementById('map-type').value
  );
},300);
APP.on({
  applyFilter,
  clearSearch() { searchBox.value = ''; applyFilter(); searchBox.focus(); },
  clearFilters() { ['map-q','map-status','map-type'].forEach(id => document.getElementById(id).value = ''); applyFilter(); },
  togglePanel() { document.getElementById('map-panel').classList.toggle('open'); }
});
<?php if (isUser()): ?>
APP.on({
  reportStation(id, name) { MapReport.open(id, name); },
  sendReport() { return MapReport.submit(); }
});
<?php endif; ?>

<?php if (isAdmin()): ?>
/* ── Add Station (admin only) ────────────────────────────────
   Server-side gated: this whole block only renders for isAdmin(),
   and api/stations.php's POST handler independently re-checks
   isAdmin() itself — the UI hiding here is a convenience, not the
   actual access control. */
const AddStation = {
    marker: null,
    _clickHandler: null,

    start() {
        const banner = document.getElementById('add-station-banner');
        banner.style.display = 'flex';
        if (this._clickHandler) SMAP.map.off('click', this._clickHandler);
        this._clickHandler = e => this.place(e.latlng);
        SMAP.map.on('click', this._clickHandler);
    },

    cancelPlacement() {
        document.getElementById('add-station-banner').style.display = 'none';
        if (this._clickHandler) { SMAP.map.off('click', this._clickHandler); this._clickHandler = null; }
    },

    place(latlng) {
        document.getElementById('add-station-banner').style.display = 'none';
        if (this._clickHandler) { SMAP.map.off('click', this._clickHandler); this._clickHandler = null; }

        if (this.marker) SMAP.map.removeLayer(this.marker);
        const icon = L.divIcon({
            className:'', iconSize:[26,26], iconAnchor:[13,26],
            html:'<div style="width:26px;height:26px;border-radius:50% 50% 50% 0;background:var(--map-blue);transform:rotate(-45deg);border:3px solid #fff;box-shadow:0 2px 8px rgba(0,0,0,.4)"></div>'
        });
        this.marker = L.marker([latlng.lat, latlng.lng], {icon}).addTo(SMAP.map);

        APP.forms.banner('as-alert');
        MAP_STATION_V.clear();
        document.getElementById('as-lat').value = latlng.lat.toFixed(8);
        document.getElementById('as-lng').value = latlng.lng.toFixed(8);
        ['name','addr','city','op'].forEach(k => document.getElementById('as-'+k).value = '');
        document.getElementById('as-status').value = 'available';
        document.getElementById('as-type').value = 'AC';
        document.getElementById('as-power').value = 7.4;
        document.getElementById('as-price').value = 12.00;
        document.getElementById('as-avail').value = 2;
        document.getElementById('as-total').value = 2;

        new bootstrap.Modal(document.getElementById('addStationModal')).show();
    },

    clearMarker() {
        if (this.marker) { SMAP.map.removeLayer(this.marker); this.marker = null; }
    },

    async save() {
        APP.forms.banner('as-alert');
        if (!MAP_STATION_V.validateAll()) return;
        const name = document.getElementById('as-name').value.trim();
        const addr = document.getElementById('as-addr').value.trim();
        const city = document.getElementById('as-city').value.trim();
        const lat  = document.getElementById('as-lat').value;
        const lng  = document.getElementById('as-lng').value;
        const data = {
            station_name: name, address: addr, city, latitude: lat, longitude: lng,
            status: document.getElementById('as-status').value,
            charging_type: document.getElementById('as-type').value,
            power_capacity: document.getElementById('as-power').value,
            price_per_kwh: document.getElementById('as-price').value,
            operator: document.getElementById('as-op').value,
            available_ports: document.getElementById('as-avail').value,
            total_ports: document.getElementById('as-total').value
        };
        await APP.withLock(document.getElementById('as-save-btn'), async () => {
            const r = await APP.post(APP.baseUrl + '/api/stations.php', data);
            if (!r.success) { APP.forms.banner('as-alert', r.message); return; }
            bootstrap.Modal.getInstance(document.getElementById('addStationModal')).hide();
            this.clearMarker();
            APP.toast('Station added.', 'success');
            await SMAP.load(); // pulls the new row back from the DB, same path every other visitor uses
        }, 'Adding…');
    }
};

// Same rules as api/stations.php.
const AR = APP.rules;
const MAP_STATION_V = APP.forms.attach({
  'as-name':  [AR.required('Station name'), AR.maxLen(180,'Station name')],
  'as-addr':  [AR.required('Address'), AR.maxLen(255,'Address')],
  'as-city':  [AR.required('City'), AR.maxLen(100,'City')],
  'as-lat':   [AR.latitude()],
  'as-lng':   [AR.longitude()],
  'as-power': [AR.required('Power'), AR.range(0.1,9999,'Power')],
  'as-price': [AR.required('Price'), AR.range(0,9999,'Price')],
  'as-op':    [AR.maxLen(150,'Operator')],
  'as-avail': [AR.required('Available ports'), AR.whole('Available ports'), AR.range(0,255,'Available ports'), AR.notMoreThan('as-total','Available ports','total ports')],
  'as-total': [AR.required('Total ports'), AR.whole('Total ports'), AR.range(1,255,'Total ports')],
});
APP.on({
  addStation() { AddStation.start(); },
  cancelPlacement() { AddStation.cancelPlacement(); },
  saveStation() { return AddStation.save(); }
});

// Placement marker shouldn't linger if the modal is dismissed without saving
document.getElementById('addStationModal').addEventListener('hidden.bs.modal', () => AddStation.clearMarker());
<?php endif; ?>
</script>
