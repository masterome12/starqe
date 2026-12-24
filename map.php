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
        <i class="bi bi-search" aria-hidden="true" style="color:var(--muted)"></i>
        <input type="text" id="map-q" aria-label="Search stations by name, city, barangay or address" placeholder="Search station, city, barangay, address..." style="border:none;flex:1;font-size:.875rem;background:transparent" oninput="applyFilter()">
        <button onclick="document.getElementById('map-q').value='';applyFilter()" aria-label="Clear search" style="background:none;border:none;color:var(--muted);cursor:pointer;padding:0"><i class="bi bi-x-circle"></i></button>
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
        <button onclick="SMAP.locate()" class="btn btn-sm flex-fill" style="background:var(--blue-lite);color:var(--blue-text);border:none;border-radius:var(--r-pill);font-size:.78rem"><i class="bi bi-crosshair me-1"></i>My Location</button>
      </div>
      <?php if (isAdmin()): ?>
      <div class="d-flex gap-2 mt-2">
        <button id="add-station-btn" onclick="AddStation.start()" class="btn btn-sm flex-fill" style="background:var(--blue-cta);color:#fff;border:none;border-radius:var(--r-pill);font-size:.78rem"><i class="bi bi-plus-circle me-1"></i>Add Station (Admin)</button>
      </div>
      <?php endif; ?>
    </div>

    <!-- Station list -->
    <div class="station-list">
      <div class="px-3 py-2 d-flex justify-content-between align-items-center" style="background:var(--bg);border-bottom:1px solid var(--border)">
        <span style="font-size:.72rem;font-weight:700;text-transform:uppercase;letter-spacing:.06em;color:var(--muted)">Stations</span>
        <div class="d-flex align-items-center gap-1">
          <span id="station-count" role="status" aria-live="polite" style="font-size:.75rem;color:var(--muted)">Loading…</span>
          <button type="button" class="map-panel-close" aria-label="Close station list"
            onclick="document.getElementById('map-panel').classList.remove('open')"><i class="bi bi-x-lg" aria-hidden="true"></i></button>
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
      Live · Auto-refresh 3 min · <span id="last-refresh">Now</span>
    </div>
  </div>

  <!-- DIRECTIONS PANEL -->
  <div class="route-panel" id="route-panel">
    <div class="map-box">
      <div class="d-flex align-items-center justify-content-between mb-2">
        <div class="d-flex align-items-center gap-2"><i class="bi bi-signpost-2-fill" style="color:var(--blue)"></i><span style="font-weight:700;font-size:.9rem">Directions</span></div>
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
    <div class="legend-item"><div class="legend-dot" style="background:var(--status-available)"></div>Available</div>
    <div class="legend-item"><div class="legend-dot" style="background:var(--status-busy)"></div>Busy</div>
    <div class="legend-item"><div class="legend-dot" style="background:var(--status-full)"></div>Full</div>
    <div class="legend-item"><div class="legend-dot" style="background:var(--status-maintenance)"></div>Maintenance</div>
    <div class="legend-title mt-2">Type</div>
    <div class="legend-item"><span class="pill type-ac" style="font-size:.68rem">AC</span> Alternating</div>
    <div class="legend-item"><span class="pill type-dc" style="font-size:.68rem">DC</span> Direct</div>
  </div>

  <!-- Mobile panel toggle -->
  <button id="show-map-panel-btn" title="Show station list" aria-label="Show station list" onclick="document.getElementById('map-panel').classList.toggle('open')"
    style="display:none;position:fixed;bottom:1.5rem;right:1.5rem;z-index:950;background:var(--blue-cta);color:#fff;border:none;border-radius:50%;width:50px;height:50px;align-items:center;justify-content:center;font-size:1.2rem;box-shadow:0 4px 16px rgba(13,107,221,.4);cursor:pointer">
    <i class="bi bi-list-ul"></i>
  </button>

  <?php if (isAdmin()): ?>
  <!-- Placement-mode banner -->
  <div id="add-station-banner" style="display:none;position:absolute;top:1rem;left:50%;transform:translateX(-50%);z-index:1000;background:var(--navy);color:#fff;padding:.6rem 1.1rem;border-radius:99px;font-size:.82rem;font-weight:600;box-shadow:var(--sh-lg);align-items:center;gap:.6rem">
    <i class="bi bi-geo-alt-fill" style="color:var(--accent)"></i>
    <span>Click anywhere on the map to place the new station</span>
    <button onclick="AddStation.cancelPlacement()" class="btn-close btn-close-white" style="font-size:.65rem" aria-label="Cancel"></button>
  </div>
  <?php endif; ?>
</div>

<?php if (isUser()): ?>
<!-- Report Station Modal (any logged-in user) -->
<div class="modal fade" id="mapReportModal" tabindex="-1">
  <div class="modal-dialog modal-dialog-centered"><div class="modal-content">
    <div class="modal-header"><h5 class="modal-title"><i class="bi bi-flag me-2 text-danger"></i>Report Station</h5>
      <button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
    <div class="modal-body">
      <div id="mr-alert" class="alert alert-danger d-none" role="alert" aria-live="assertive"></div>
      <div class="mb-2" style="font-weight:600" id="mr-station-name"></div>
      <div class="mb-3"><label class="lbl" for="mr-type">Report Type</label>
        <select class="inp" id="mr-type">
          <option value="full">Station Full / No Ports</option>
          <option value="offline">Station Offline</option>
          <option value="damaged">Equipment Damaged</option>
          <option value="wrong_info">Wrong Information</option>
          <option value="other">Other</option>
        </select>
      </div>
      <div class="mb-3"><label class="lbl" for="mr-remarks">Remarks</label>
        <textarea class="inp" id="mr-remarks" rows="3" placeholder="Describe the issue…" style="resize:none"></textarea>
      </div>
    </div>
    <div class="modal-footer">
      <button class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
      <button class="btn btn-danger" id="mr-submit-btn" onclick="MapReport.submit()"><i class="bi bi-flag me-1"></i>Submit Report</button>
    </div>
  </div></div>
</div>
<script>
const MapReport = {
    stationId: null,
    open(id, name) {
        this.stationId = id;
        document.getElementById('mr-station-name').textContent = name;
        document.getElementById('mr-type').value = 'full';
        document.getElementById('mr-remarks').value = '';
        document.getElementById('mr-alert').classList.add('d-none');
        new bootstrap.Modal(document.getElementById('mapReportModal')).show();
    },
    async submit() {
        const alr = document.getElementById('mr-alert');
        alr.classList.add('d-none');
        await APP.withLock(document.getElementById('mr-submit-btn'), async () => {
            const r = await APP.post(APP.baseUrl + '/api/reports.php', {
                station_id: this.stationId,
                report_type: document.getElementById('mr-type').value,
                remarks: document.getElementById('mr-remarks').value
            });
            if (!r.success) { alr.textContent = r.message; alr.classList.remove('d-none'); return; }
            bootstrap.Modal.getInstance(document.getElementById('mapReportModal')).hide();
            APP.toast(r.message, 'success');
        }, 'Submitting…');
    }
};
</script>
<?php endif; ?>

<?php if (isAdmin()): ?>
<!-- Add Station Modal (admin only) -->
<div class="modal fade" id="addStationModal" tabindex="-1">
  <div class="modal-dialog modal-dialog-centered modal-lg">
    <div class="modal-content">
      <div class="modal-header"><h5 class="modal-title"><i class="bi bi-plus-circle me-2" style="color:var(--blue)"></i>Add EV Station</h5><button class="btn-close" data-bs-dismiss="modal"></button></div>
      <div class="modal-body">
        <div id="as-alert" class="alert alert-danger d-none" role="alert" aria-live="assertive"></div>
        <div class="row g-3">
          <div class="col-md-8"><label class="lbl" for="as-name">Station Name *</label><input type="text" class="inp" id="as-name" placeholder="e.g. AC Mobility - Mall Name"></div>
          <div class="col-md-4"><label class="lbl" for="as-status">Status</label>
            <select class="inp" id="as-status"><option value="available">Available</option><option value="busy">Busy</option><option value="full">Full</option><option value="maintenance">Maintenance</option></select></div>
          <div class="col-12"><label class="lbl" for="as-addr">Address *</label><input type="text" class="inp" id="as-addr" placeholder="Street address"></div>
          <div class="col-md-4"><label class="lbl" for="as-city">City *</label><input type="text" class="inp" id="as-city" placeholder="e.g. Makati"></div>
          <div class="col-md-4"><label class="lbl" for="as-lat">Latitude *</label><input type="number" step="any" class="inp" id="as-lat" placeholder="Click the map to set" readonly></div>
          <div class="col-md-4"><label class="lbl" for="as-lng">Longitude *</label><input type="number" step="any" class="inp" id="as-lng" placeholder="Click the map to set" readonly></div>
          <div class="col-md-3"><label class="lbl" for="as-type">Type</label>
            <select class="inp" id="as-type"><option value="AC">AC</option><option value="DC">DC</option><option value="AC/DC">AC/DC</option></select></div>
          <div class="col-md-3"><label class="lbl" for="as-power">Power (kW)</label><input type="number" step="0.01" class="inp" id="as-power" value="7.4"></div>
          <div class="col-md-3"><label class="lbl" for="as-price">Price/kWh (₱)</label><input type="number" step="0.01" class="inp" id="as-price" value="12.00"></div>
          <div class="col-md-3"><label class="lbl" for="as-op">Operator</label><input type="text" class="inp" id="as-op" placeholder="e.g. AC Mobility"></div>
          <div class="col-md-6"><label class="lbl" for="as-avail">Available Ports</label><input type="number" class="inp" id="as-avail" value="2" min="0"></div>
          <div class="col-md-6"><label class="lbl" for="as-total">Total Ports</label><input type="number" class="inp" id="as-total" value="2" min="1"></div>
        </div>
        <div class="mt-3 p-2 rounded" style="background:var(--green-lite);border:1px solid rgba(49,162,76,.2);font-size:.78rem;color:var(--muted)">
          <i class="bi bi-info-circle me-1"></i>Coordinates come from where you clicked on the map. Close this and click <b>Add Station</b> again to re-pick a spot.
        </div>
      </div>
      <div class="modal-footer">
        <button class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
        <button class="btn-green btn" id="as-save-btn" onclick="AddStation.save()"><i class="bi bi-check-lg me-1"></i>Add Station</button>
      </div>
    </div>
  </div>
</div>
<?php endif; ?>

<?php include 'includes/footer.php'; ?>
<script src="<?= BASE_URL ?>/assets/js/map.js?v=<?= @filemtime(__DIR__.'/assets/js/map.js') ?: time() ?>"></script>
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
            html:'<div style="width:26px;height:26px;border-radius:50% 50% 50% 0;background:var(--navy);transform:rotate(-45deg);border:3px solid #fff;box-shadow:0 2px 8px rgba(0,0,0,.4)"></div>'
        });
        this.marker = L.marker([latlng.lat, latlng.lng], {icon}).addTo(SMAP.map);

        document.getElementById('as-alert').classList.add('d-none');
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
        const alr = document.getElementById('as-alert');
        alr.classList.add('d-none');
        const name = document.getElementById('as-name').value.trim();
        const addr = document.getElementById('as-addr').value.trim();
        const city = document.getElementById('as-city').value.trim();
        const lat  = document.getElementById('as-lat').value;
        const lng  = document.getElementById('as-lng').value;
        if (!name || !addr || !city || !lat || !lng) {
            alr.textContent = 'Station name, address, city, and a map location are required.';
            alr.classList.remove('d-none');
            return;
        }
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
            if (!r.success) { alr.textContent = r.message; alr.classList.remove('d-none'); return; }
            bootstrap.Modal.getInstance(document.getElementById('addStationModal')).hide();
            this.clearMarker();
            APP.toast('Station added — now visible to everyone on the map.', 'success');
            await SMAP.load(); // pulls the new row back from the DB, same path every other visitor uses
        }, 'Adding…');
    }
};

// Placement marker shouldn't linger if the modal is dismissed without saving
document.getElementById('addStationModal').addEventListener('hidden.bs.modal', () => AddStation.clearMarker());
<?php endif; ?>
</script>
