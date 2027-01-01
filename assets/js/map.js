/* STARQE — map.js: Leaflet map + routing (map.php only) */
/* ── Map Module ──────────────────────────────────────────── */
const SMAP = {
    map:null, cluster:null, bookingLayer:null, markers:{}, route:null,
    userLat:null, userLng:null, stations:[], activeBookings:[],
    _filter:{q:'',status:'',type:''},      // kept so a refresh or re-render doesn't drop it
    get colors(){ return APP.statusColors; },  // single source of truth, see app-core.js

    // move:false keeps the opening view (a station or a search was asked
    // for) instead of jumping to the visitor's location. Resolves once the
    // stations are drawn.
    init(el='starqe-map', {move=true}={}) {
        this.map = L.map(el,{center:[12.88,121.77],zoom:7,zoomControl:false});
        L.control.zoom({position:'topright'}).addTo(this.map);
        L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png',{
            attribution:'© OpenStreetMap', maxZoom:19
        }).addTo(this.map);
        if (typeof L.markerClusterGroup !== 'undefined') {
            this.cluster = L.markerClusterGroup({
                chunkedLoading:true,
                maxClusterRadius:55,
                spiderfyOnMaxZoom:true,
                showCoverageOnHover:false,
                zoomToBoundsOnClick:true,
                disableClusteringAtZoom:17, // spread out for precise selection once zoomed in
                iconCreateFunction: cl => {
                    const hasFav = cl.getAllChildMarkers().some(m=>m.sData?.is_favorite);
                    return L.divIcon({
                        html:`<div style="position:relative;background:var(--map-blue);color:#fff;width:34px;height:34px;border-radius:50%;display:flex;align-items:center;justify-content:center;font-weight:700;font-size:.8rem;border:2px solid #fff;box-shadow:0 1px 4px rgba(0,0,0,.35)">${cl.getChildCount()}${hasFav?'<i class="bi bi-heart-fill" style="position:absolute;top:-8px;right:-7px;font-size:.8rem;color:var(--map-blue);background:#fff;border-radius:50%;padding:1px 2px"></i>':''}</div>`,
                        className:'', iconSize:[34,34]
                    });
                }
            });
            this.map.addLayer(this.cluster);
        }
        this.bookingLayer = L.layerGroup().addTo(this.map); // active bookings render outside the cluster so they're always visible
        this.locate(move);
        setInterval(()=>this.refresh(), 180000);
        document.addEventListener('themechange', () => { this.renderMarkers(); this.renderList(); });
        return this.load();
    },

    // Shared by load() and refresh(), which were byte-identical for their
    // first nine lines — so a change to the bookings query had to be made
    // twice. Returns false when the station fetch failed.
    async _fetch() {
        const loggedIn = document.body?.dataset.loggedIn === '1';
        const [stationsRes, bookRes] = await Promise.all([
            APP.get(APP.baseUrl+'/api/stations.php'),
            loggedIn ? APP.get(APP.baseUrl+'/api/bookings.php', {active:1, mine:1}) : Promise.resolve({success:false,data:[]})
        ]);
        if (!stationsRes.success) {
            this._listError(stationsRes.message);
            return false;
        }
        this.stations = stationsRes.data;
        const at = document.getElementById('last-refresh');
        if (at) at.textContent = new Date().toLocaleTimeString('en-PH',{hour:'2-digit',minute:'2-digit'});
        this.activeBookings = (bookRes.success && Array.isArray(bookRes.data)) ? bookRes.data : [];
        return true;
    },

    // A failed load used to `return` silently, leaving "Loading…" on screen
    // forever with no way to tell a dead server from an empty result.
    _listError(msg) {
        const list = document.getElementById('station-list');
        if (list) list.innerHTML = '<div class="empty p-3"><i class="bi bi-wifi-off"></i>'
            + '<p style="font-size:.8rem">' + APP.esc(msg||'Could not load stations.') + '</p>'
            + '<button type="button" class="btn btn-sm btn-outline-secondary" data-click="reloadStations">Retry</button></div>';
        const cnt = document.getElementById('station-count');
        if (cnt) cnt.textContent = '—';
    },

    async load() {
        // Any throw between the fetch and renderList() used to leave the
        // panel showing "Loading…" indefinitely with nothing in the UI to
        // say why — indistinguishable from a request still in flight.
        // Surfacing it here turns a silent hang into a retryable message
        // and puts the real error in the console.
        try {
            if (!await this._fetch()) return;
            this.renderMarkers();
            this.renderBookingMarkers();
            this.renderList();
        } catch (e) {
            console.error('[STARQE] station load failed:', e);
            this._listError('Something went wrong while drawing the map.');
        }
    },

    async refresh() {
        try {
            if (!await this._fetch()) return;
            // Rebuild rather than patch: the old loop only touched ids already
            // in this.markers, so a station added since the last poll appeared
            // in the list with no marker (clicking its row silently did
            // nothing) and a deleted one kept its pin until a full reload.
            this.renderMarkers();
            this.renderBookingMarkers();
            this.renderList();
            const dot = document.getElementById('refresh-dot');
            if (dot) { dot.style.background='var(--status-busy)'; setTimeout(()=>dot.style.background='var(--green)',1000); }
        } catch (e) {
            console.error('[STARQE] station refresh failed:', e);
        }
    },

    // Toggles a favorite from anywhere on the map (popup or list) and updates
    // the marker + list in place — no full reload of the station set.
    async toggleFavorite(stationId, btn) {
        const run = async () => {
            const r = await APP.post(APP.baseUrl+'/api/favorites.php', {station_id:stationId});
            if (!r.success) { APP.toast(r.message||'Please log in to save favorites.','error'); return; }
            const isFav = r.data.action==='added';
            const s = this.stations.find(x=>String(x.station_id)===String(stationId));
            if (s) s.is_favorite = isFav;
            const m = this.markers[stationId];
            if (m) {
                m.sData = s || m.sData;
                m.setIcon(this._stationIcon(m.sData));
                if (m.isPopupOpen()) m.setPopupContent(this.popup(m.sData));
            }
            this.renderList();
            APP.toast(isFav ? 'Added to favorites.' : 'Removed from favorites.', 'success');
        };
        btn ? await APP.withLock(btn, run) : await run();
    },

    _stationIcon(s, colors=this.colors) {
        const col = colors[s.status]||colors.maintenance;
        return L.divIcon({
            className:'', iconSize:[30,38], iconAnchor:[15,38], popupAnchor:[0,-38],
            html:`<div style="position:relative;width:30px;height:38px">
              <svg viewBox="0 0 30 38" xmlns="http://www.w3.org/2000/svg">
                <path d="M15 0C6.72 0 0 6.72 0 15c0 11.25 15 23 15 23S30 26.25 30 15C30 6.72 23.28 0 15 0z" fill="${col}"/>
                <circle cx="15" cy="15" r="8" fill="white"/>
                ${s.charging_type==='AC/DC'?`<path d="M16 9l-5 7h3.500l-.7 5.500 5.200-7.500h-3.600z" fill="${col}"/>`:`<text x="15" y="18.500" text-anchor="middle" font-size="9" font-weight="bold" fill="${col}" font-family="sans-serif">${APP.esc(s.charging_type)}</text>`}
              </svg>
              ${s.is_favorite?'<div style="position:absolute;top:-2px;right:-3px;width:14px;height:14px;border-radius:50%;background:#fff;display:flex;align-items:center;justify-content:center"><i class="bi bi-heart-fill" style="font-size:10px;color:var(--map-blue)"></i></div>':''}
              </div>`
        });
    },

    // Distinct, always-visible (non-clustered) pins for the user's active
    // bookings — so a booked station never gets buried inside a cluster.
    renderBookingMarkers() {
        if (!this.bookingLayer) return;
        const open = this.bookingLayer.getLayers().find(m => m.isPopupOpen())?.bookingId;
        this.bookingLayer.clearLayers();
        this.activeBookings.forEach(b => {
            const icon = L.divIcon({
                className:'', iconSize:[34,34], iconAnchor:[17,34], popupAnchor:[0,-34],
                html:`<div style="width:34px;height:34px;border-radius:50% 50% 50% 0;background:var(--map-blue);transform:rotate(-45deg);border:3px solid #fff;box-shadow:0 1px 5px rgba(0,0,0,.4);display:flex;align-items:center;justify-content:center">
                  <i class="bi bi-calendar-check-fill" style="transform:rotate(45deg);color:#fff;font-size:.85rem"></i></div>`
            });
            const dist = (this.userLat&&this.userLng) ? APP.distKm(this.userLat,this.userLng,+b.latitude,+b.longitude) : null;
            const m = L.marker([+b.latitude,+b.longitude], {icon, zIndexOffset:1000})
                .bindPopup(this._bookingPopup(b,dist), {maxWidth:320, className:'popup-rich'})
                .addTo(this.bookingLayer);
            m.bookingId = b.booking_id;
            if (b.booking_id === open) m.openPopup();
        });
        const badge = document.getElementById('active-booking-count');
        if (badge) badge.textContent = this.activeBookings.length;
        const row = document.getElementById('booking-badge-row');
        if (row) row.style.display = this.activeBookings.length ? 'block' : 'none';
    },

    _bookingPopup(b, dist) {
        return `<div>
          <div class="popup-head">
            <span>Your booking</span>
            <span class="pill pill-${b.status}">${b.status}</span>
          </div>
          <div class="popup-inner">
            <div class="popup-title">${APP.esc(b.station_name)}</div>
            <div class="popup-addr"><i class="bi bi-geo-alt me-1"></i>${APP.esc(b.city)}</div>
            <div class="popup-grid">
              <div class="popup-stat"><div class="popup-stat-lbl">Reference</div><div class="popup-stat-val">${b.reference_no}</div></div>
              <div class="popup-stat"><div class="popup-stat-lbl">Date · Time</div><div class="popup-stat-val">${APP.formatDate(b.booking_date)}, ${b.booking_time}</div></div>
              ${dist!=null?`<div class="popup-stat" style="grid-column:1/-1"><div class="popup-stat-lbl">Distance · ETA</div><div class="popup-stat-val">${APP.fmtDist(dist)} · ${APP.fmtETA(dist)}</div></div>`:''}
            </div>
            <div class="popup-actions">
              <a href="${APP.baseUrl}/booking.php?ref=${b.reference_no}" class="btn btn-sm btn-outline-secondary popup-cta"><i class="bi bi-receipt me-1"></i>Details</a>
              <button type="button" class="btn btn-sm btn-green popup-cta" data-click="directions" data-args="[${+b.station_id}]"><i class="bi bi-signpost-2 me-1"></i>Directions</button>
            </div>
          </div></div>`;
    },

    renderMarkers() {
        // Redrawing removes every marker, so open details are opened again.
        const open = Object.values(this.markers).find(m => m.isPopupOpen())?.sData.station_id;
        if (this.cluster) this.cluster.clearLayers();
        this.markers = {};
        const visible = new Set(this._visible()), colors = this.colors;
        this.stations.forEach(s => {
            const icon = this._stationIcon(s, colors);
            const m = L.marker([+s.latitude,+s.longitude],{icon});
            m.sData = s;
            m.bindPopup(()=>this.popup(m.sData), {maxWidth:320, className:'popup-rich'});
            m.on('click', ()=>{
                if (typeof SROUTE!=='undefined' && SROUTE.active) { SROUTE.setDestination(m.sData); return; }
                this.map.setView([+s.latitude,+s.longitude],16,{animate:true}); this.hilite(s.station_id);
            });
            if (visible.has(s)) {
                if (this.cluster) this.cluster.addLayer(m);
                else m.addTo(this.map);
            }
            this.markers[s.station_id] = m;
        });
        const again = this.markers[open];
        if (again?._map) again.openPopup();
    },

    popup(s) {
        const d = (this.userLat&&this.userLng) ? APP.distKm(this.userLat,this.userLng,+s.latitude,+s.longitude) : null;
        // The server refuses these two, so don't offer them.
        const bookable = !['full','maintenance'].includes(s.status);
        return `<div>
          <div class="popup-head">
            <span>${APP.esc(s.operator)||'EV station'}</span>
            <span class="pill pill-${s.status}">${s.status}</span>
          </div>
          <div class="popup-inner">
            <div class="popup-title">${APP.esc(s.station_name)}</div>
            <div class="popup-addr"><i class="bi bi-geo-alt me-1"></i>${APP.esc(s.address)}, ${s.barangay?APP.esc(s.barangay)+', ':''}${APP.esc(s.city)}</div>
            <div class="popup-grid">
              <div class="popup-stat"><div class="popup-stat-lbl">Type</div><div class="popup-stat-val">${s.charging_type} · ${s.power_capacity}kW</div></div>
              <div class="popup-stat"><div class="popup-stat-lbl">Price</div><div class="popup-stat-val">₱${(+s.price_per_kwh).toFixed(2)}/kWh</div></div>
              <div class="popup-stat"><div class="popup-stat-lbl">Ports</div><div class="popup-stat-val" style="color:${+s.available_ports>0?'var(--green-text)':'var(--red)'}">${s.available_ports} of ${s.total_ports} free</div></div>
              ${d?`<div class="popup-stat"><div class="popup-stat-lbl">Distance</div><div class="popup-stat-val">${APP.fmtDist(d)} · ${APP.fmtETA(d)}</div></div>`:''}
            </div>
            <div class="popup-actions">
              ${bookable?`<a href="${APP.baseUrl}/booking.php?station_id=${s.station_id}" class="btn btn-sm btn-green popup-cta">Book</a>`:''}
              <button type="button" class="btn btn-sm btn-outline-secondary popup-cta" data-click="directions" data-args="[${+s.station_id}]"><i class="bi bi-signpost-2 me-1"></i>Directions</button>
            </div>
            <div class="popup-links">
              ${document.body?.dataset.loggedIn==='1'?`<button type="button" data-click="toggleFavorite" data-args="[${+s.station_id}]" aria-pressed="${!!s.is_favorite}"><i class="bi bi-heart${s.is_favorite?'-fill':''} me-1"></i>${s.is_favorite?'Saved':'Save'}</button>`:''}
              <button type="button" data-click="gmaps" data-args="[${+s.latitude},${+s.longitude}]">Google Maps</button>
              <button type="button" data-click="waze" data-args="[${+s.latitude},${+s.longitude}]">Waze</button>
              ${document.body?.dataset.loggedIn==='1'?`<button type="button" data-click="reportStation" data-args="${APP.args(+s.station_id, s.station_name)}">Report</button>`:''}
            </div>
          </div></div>`;
    },

    renderList(data=null) {
        const list = document.getElementById('station-list');
        if (!list) return;
        let arr = data || this._visible();
        if (!arr.length) {
            list.innerHTML='<div class="empty p-3"><i class="bi bi-ev-station"></i><p>No stations match.</p><button type="button" class="btn btn-sm btn-outline-secondary" data-click="clearFilters">Clear filters</button></div>';
            const none = document.getElementById('station-count');
            if (none) none.textContent = '0 stations';
            return;
        }
        // Once we know the user's location, nearest-first is far more useful
        // than the default alphabetical order — the distance badge next to
        // each row implied this ordering already, it just didn't happen.
        if (this.userLat && this.userLng) {
            arr = arr.slice().sort((a,b) =>
                APP.distKm(this.userLat,this.userLng,+a.latitude,+a.longitude) -
                APP.distKm(this.userLat,this.userLng,+b.latitude,+b.longitude));
        }
        const bookedIds = new Set(this.activeBookings.map(b=>String(b.station_id)));
        const colors = this.colors;
        list.innerHTML = arr.map(s => {
            const d = (this.userLat&&this.userLng) ? APP.fmtDist(APP.distKm(this.userLat,this.userLng,+s.latitude,+s.longitude)) : '';
            const col = colors[s.status]||colors.maintenance;
            const isBooked = bookedIds.has(String(s.station_id));
            return `<div class="s-item" id="li-${s.station_id}">
              <button type="button" class="s-item-main" data-click="focusStation" data-args="[${+s.station_id}]" aria-label="Show ${APP.esc(s.station_name)} on the map">
                <span class="status-dot" style="background:${col};margin-top:6px"></span>
                <span style="flex:1;min-width:0">
                  <span class="d-flex align-items-center gap-1">
                    <span style="font-weight:600;font-size:.875rem" class="text-truncate">${APP.esc(s.station_name)}</span>
                    ${isBooked?'<i class="bi bi-calendar-check-fill" style="color:var(--blue);font-size:.85rem;flex-shrink:0" title="Your booking"></i>':''}
                  </span>
                  <span class="d-block" style="font-size:.75rem;color:var(--muted)">${APP.esc(s.city)} · ${APP.esc(s.charging_type)} · ₱${(+s.price_per_kwh).toFixed(2)}/kWh</span>
                  <span class="d-flex gap-2 mt-1">
                    <span style="font-size:.7rem;color:${+s.available_ports>0?'var(--green-text)':'var(--red)'};font-weight:600">${s.available_ports}/${s.total_ports} ports</span>
                    ${d?`<span style="font-size:.7rem;color:var(--muted)">${d}</span>`:''}
                  </span>
                </span>
              </button>
              <button type="button" class="s-item-fav" data-click="toggleFavorite" data-args="[${+s.station_id}]" title="${s.is_favorite?'Remove from favorites':'Add to favorites'}" aria-label="${s.is_favorite?'Remove from favorites':'Add to favorites'}">
                <i class="bi bi-heart${s.is_favorite?'-fill':''}" style="color:${s.is_favorite?'var(--blue)':'var(--light)'}"></i>
              </button>
            </div>`;
        }).join('');
        const cnt = document.getElementById('station-count');
        if (cnt) cnt.textContent = arr.length + (arr.length===1?' station':' stations');
    },

    focus(id) {
        const m = this.markers[id];
        if (!m) return;
        const ll = m.getLatLng();
        this.map.setView(ll, 16, {animate:true});
        if (this.cluster) this.cluster.zoomToShowLayer(m, ()=>m.openPopup());
        else m.openPopup();
        this.hilite(id);
    },

    hilite(id) {
        document.querySelectorAll('.s-item').forEach(el=>el.classList.remove('active'));
        const el = document.getElementById('li-'+id);
        if (el) { el.classList.add('active'); el.scrollIntoView({block:'nearest',behavior:'smooth'}); }
    },

    // Asked for with the button, a refusal is worth a message; on load it
    // is not.
    locate(move=true, asked=false) {
        if (!navigator.geolocation) { if (asked) APP.toast('This device cannot share its location.','error'); return; }
        navigator.geolocation.getCurrentPosition(pos => {
            this.userLat = pos.coords.latitude;
            this.userLng = pos.coords.longitude;
            const icon = L.divIcon({
                className:'', iconSize:[20,20], iconAnchor:[10,10],
                html:'<div style="width:20px;height:20px;border-radius:50%;background:var(--map-blue);border:3px solid #fff;box-shadow:0 0 0 4px rgba(29,95,173,.3)"></div>'
            });
            if (this.userMarker) this.map.removeLayer(this.userMarker);
            this.userMarker = L.marker([this.userLat,this.userLng],{icon}).bindPopup('<b>Your location</b>').addTo(this.map);
            if (move) this.map.setView([this.userLat,this.userLng],13,{animate:true});
            this.renderList();
        }, ()=>{ if (asked) APP.toast('Could not get your location. Check that location access is allowed.','error'); }, {enableHighAccuracy:true,timeout:8000});
    },

    // Stations matching the filter currently chosen in the panel.
    _visible() {
        const {q, status, type} = this._filter;
        return this.stations.filter(s => {
            const ms = !q || [s.station_name,s.address,s.city,s.barangay||'',s.operator||''].some(v=>v.toLowerCase().includes(q));
            const mst= !status || s.status===status;
            const mt = !type   || s.charging_type===type;
            return ms && mst && mt;
        });
    },

    filter(q='', status='', type='') {
        this._filter = {q:q.trim().toLowerCase(), status, type};
        const arr = this._visible();
        this.renderList(arr);
        Object.values(this.markers).forEach(m => { if(this.cluster) this.cluster.removeLayer(m); });
        arr.forEach(s => { if(this.markers[s.station_id]&&this.cluster) this.cluster.addLayer(this.markers[s.station_id]); });
    }
};

/* ── Route / Directions Module ──────────────────────────────
   Turn-by-turn navigation from a user-chosen start point to a
   selected station. Draws all route alternatives OSRM returns,
   highlights the recommended (fastest) one, and keeps a details
   panel (distance / ETA / arrival / steps) in sync as the start
   or destination changes.
──────────────────────────────────────────────────────────── */
const SROUTE = {
    map:null, active:false, state:'idle', // idle | loading | ready | error
    start:null, dest:null,                // {lat,lng,label[,station]}
    startMarker:null, destMarker:null,
    routes:[], routeLayers:[], selectedIdx:0,
    _pickHandler:null,
    _req:0,   // the latest route or place request; answers to older ones are ignored

    openById(stationId) {
        const s = SMAP.stations.find(x => String(x.station_id)===String(stationId));
        if (s) this.open(s); else APP.toast('Station not found.','error');
    },

    open(station) {
        if (!this.map) this.map = SMAP.map;
        this.active = true;
        const panel = document.getElementById('route-panel');
        if (panel) panel.classList.add('open');
        document.getElementById('map-panel')?.classList.add('hidden-for-route');
        if (!this.start && SMAP.userLat && SMAP.userLng) {
            this.start = {lat:SMAP.userLat, lng:SMAP.userLng, label:'My Location'};
            this._renderStartMarker();
        }
        this.map.closePopup();   // it would sit on top of the route
        this.setDestination(station);
    },

    close() {
        this.active = false;
        this._req++;
        document.getElementById('route-panel')?.classList.remove('open');
        document.getElementById('map-panel')?.classList.remove('hidden-for-route');
        if (this._pickHandler) { this.map.off('click', this._pickHandler); this._pickHandler=null; }
        this._clearLayers();
        if (this.startMarker) { this.map.removeLayer(this.startMarker); this.startMarker=null; }
        if (this.destMarker)  { this.map.removeLayer(this.destMarker);  this.destMarker=null;  }
        this.start=null; this.dest=null; this.routes=[]; this.state='idle';
    },

    setStart(loc) {
        this.start = loc;
        this._renderStartMarker();
        this._render();
        if (this.dest) this.fetchRoutes();
    },

    setDestination(station) {
        this.dest = {lat:+station.latitude, lng:+station.longitude, label:station.station_name, station};
        this._renderDestMarker();
        this._render();
        if (this.start) this.fetchRoutes();
    },

    useMyLocation() {
        if (!navigator.geolocation) { APP.toast('Geolocation is not supported on this device.','error'); return; }
        navigator.geolocation.getCurrentPosition(
            pos => { if (this.active) this.setStart({lat:pos.coords.latitude, lng:pos.coords.longitude, label:'My Location'}); },
            () => APP.toast('Could not get your location. Check location permissions.','error'),
            {enableHighAccuracy:true, timeout:8000}
        );
    },

    pickOnMap() {
        APP.toast('Tap anywhere on the map to set your start point.','info',2500);
        if (this._pickHandler) this.map.off('click', this._pickHandler);
        this._pickHandler = e => {
            this.setStart({lat:e.latlng.lat, lng:e.latlng.lng, label:'Selected point'});
            this.map.off('click', this._pickHandler);
            this._pickHandler = null;
        };
        this.map.on('click', this._pickHandler);
    },

    async searchStart(q) {
        q = (q||'').trim();
        if (!q) return;
        const req = ++this._req;
        this.state='loading'; this._render();
        const r = await APP.post(APP.baseUrl+'/api/geocode.php', {q})   // not in the address, which servers log;
        if (req !== this._req) return;
        if (!r.success || !r.data.length) {
            APP.toast(r.message || 'Location not found.','error');
            this.state = this.routes.length ? 'ready' : 'idle'; this._render();
            // The search replaced a route request that had not been answered.
            if (this.start && !this.routes.length) this.fetchRoutes();
            return;
        }
        const hit = r.data[0];
        this.setStart({lat:hit.lat, lng:hit.lng, label:hit.label});
    },

    async fetchRoutes() {
        if (!this.start || !this.dest) return;
        const req = ++this._req;
        this.routes = [];
        this.state='loading'; this._render();
        try {
            const url = `https://router.project-osrm.org/route/v1/driving/`
                + `${this.start.lng},${this.start.lat};${this.dest.lng},${this.dest.lat}`
                + `?alternatives=true&steps=true&overview=full&geometries=geojson`;
            const res = await fetch(url, {signal:AbortSignal.timeout(15000)});
            const d = await res.json();
            if (req !== this._req) return;
            if (d.code!=='Ok' || !d.routes?.length) throw new Error(d.message||'no route');
            this.routes = d.routes.slice().sort((a,b)=>a.duration-b.duration); // fastest first = recommended
            this.selectedIdx = 0;
            this._drawRoutes();
            this.state='ready';
        } catch (e) {
            if (req !== this._req) return;
            this._clearLayers();
            this.state='error';
        }
        this._render();
    },

    selectRoute(i) {
        if (i===this.selectedIdx || !this.routes[i]) return;
        this.selectedIdx = i;
        this._highlightLayers();
        this._render();
    },

    /* ── internal: map drawing ─────────────────────────── */
    _drawRoutes() {
        this._clearLayers();
        this.routes.forEach(rt => {
            const layer = L.geoJSON(rt.geometry, {style:{color:'#7b8794',weight:4,opacity:.55}});
            layer.on('click', () => { const i=this.routeLayers.indexOf(layer); if(i>-1) this.selectRoute(i); });
            layer.addTo(this.map);
            this.routeLayers.push(layer);
        });
        this._highlightLayers();
        this.map.fitBounds(this.routeLayers[this.selectedIdx].getBounds(), {padding:[70,70]});
    },
    _highlightLayers() {
        this.routeLayers.forEach((layer,i) => {
            const sel = i===this.selectedIdx;
            layer.setStyle({color:sel?APP.css('--map-blue'):'#7b8794', weight:sel?6:4, opacity:sel?.95:.55, dashArray:sel?null:'3,7'});
            if (sel) layer.bringToFront();
        });
    },
    _clearLayers() { this.routeLayers.forEach(l=>this.map.removeLayer(l)); this.routeLayers=[]; },

    _renderStartMarker() {
        if (!this.start) return;
        const icon = L.divIcon({className:'', iconSize:[20,20], iconAnchor:[10,10],
            html:'<div style="width:20px;height:20px;border-radius:50%;background:var(--map-blue);border:3px solid #fff;box-shadow:0 0 0 4px rgba(29,95,173,.3)"></div>'});
        if (this.startMarker) this.map.removeLayer(this.startMarker);
        this.startMarker = L.marker([this.start.lat,this.start.lng], {icon, draggable:true, zIndexOffset:500})
            .addTo(this.map).bindPopup('<b>Start:</b> '+APP.esc(this.start.label));
        this.startMarker.on('dragend', e => {
            const ll = e.target.getLatLng();
            this.start = {lat:ll.lat, lng:ll.lng, label:'Custom point'};
            this._render();
            if (this.dest) this.fetchRoutes();
        });
    },
    _renderDestMarker() {
        if (!this.dest) return;
        const icon = L.divIcon({className:'', iconSize:[26,26], iconAnchor:[13,26],
            html:'<div style="width:26px;height:26px;border-radius:50% 50% 50% 0;background:var(--green);transform:rotate(-45deg);border:3px solid #fff;box-shadow:0 2px 6px rgba(0,0,0,.3)"></div>'});
        if (this.destMarker) this.map.removeLayer(this.destMarker);
        this.destMarker = L.marker([this.dest.lat,this.dest.lng], {icon, zIndexOffset:500})
            .addTo(this.map).bindPopup('<b>Destination:</b> '+APP.esc(this.dest.label));
    },

    /* ── internal: turn-by-turn text ───────────────────── */
    _describeStep(step) {
        // `name` and `modifier` are road/turn labels from OSRM — a
        // third-party, community-edited source — and the strings built below
        // are interpolated into innerHTML at renderRoute(). Escape once here
        // so every branch of the table below is safe.
        const t = step.maneuver.type;
        const mod  = APP.esc(step.maneuver.modifier || '');
        const name = APP.esc(step.name || 'the road');
        const M = {
            depart:        ['bi-play-circle','Head out'+(mod?' '+mod:'')],
            arrive:        ['bi-flag-fill','Arrive at your destination'],
            turn:          ['bi-arrow-'+(mod?.includes('left')?'left':mod?.includes('right')?'right':'up'), 'Turn '+(mod||'')+' onto '+name],
            'new name':    ['bi-arrow-up','Continue onto '+name],
            continue:      ['bi-arrow-up','Continue onto '+name],
            merge:         ['bi-signpost-split','Merge onto '+name],
            'on ramp':     ['bi-arrow-up-right','Take the ramp onto '+name],
            'off ramp':    ['bi-arrow-down-right','Take the exit onto '+name],
            fork:          ['bi-signpost-2','Keep '+(mod||'straight')+' at the fork onto '+name],
            roundabout:    ['bi-arrow-repeat','Enter the roundabout, take the exit onto '+name],
            rotary:        ['bi-arrow-repeat','Enter the rotary, take the exit onto '+name],
            'roundabout turn':['bi-arrow-repeat','At the roundabout, turn '+(mod||'')+' onto '+name],
            'end of road': ['bi-signpost','Turn '+(mod||'')+' at the end of the road onto '+name],
        };
        const [icon,text] = M[t] || ['bi-arrow-up','Continue onto '+name];
        return {icon, text};
    },

    /* ── internal: panel rendering ─────────────────────── */
    _render() {
        const startLbl = document.getElementById('rp-start-lbl');
        const destLbl  = document.getElementById('rp-dest-lbl');
        if (startLbl) startLbl.textContent = this.start ? this.start.label : 'Not set';
        if (destLbl)  destLbl.textContent  = this.dest  ? this.dest.label  : '—';

        const body = document.getElementById('route-body');
        if (!body) return;

        if (!this.start) {
            body.innerHTML = `<div class="empty p-3"><i class="bi bi-signpost-split"></i><p style="font-size:.8rem">Set a start point above to get directions.</p></div>`;
            return;
        }
        if (this.state==='loading') {
            body.innerHTML = `<div class="route-loading"><span class="spin-sm"></span>Finding the best route…</div>`;
            return;
        }
        if (this.state==='error') {
            body.innerHTML = `<div class="route-error"><i class="bi bi-exclamation-triangle-fill d-block mb-1" style="font-size:1.3rem"></i>
                Couldn't calculate a route. Check your connection and try again.<br>
                <button class="btn btn-sm btn-outline-secondary mt-2" type="button" data-click="retryRoute">Retry</button></div>`;
            return;
        }
        if (this.state==='ready' && this.routes.length) {
            const sel  = this.routes[this.selectedIdx];
            const eta  = new Date(Date.now() + sel.duration*1000);
            const mins = Math.max(1, Math.round(sel.duration/60));
            const km   = (sel.distance/1000).toFixed(1);

            let altsHtml = '';
            if (this.routes.length > 1) {
                altsHtml = this.routes.map((rt,i) => {
                    const isRec = i===0, isSel = i===this.selectedIdx;
                    const m = Math.max(1,Math.round(rt.duration/60)), k = (rt.distance/1000).toFixed(1);
                    return `<button type="button" class="route-alt ${isSel?'active':''}" aria-pressed="${isSel}" data-click="selectRoute" data-args="[${i}]">
                        <div class="route-alt-top"><span class="route-alt-name">Route ${i+1}</span>${isRec?'<span class="route-alt-badge">Recommended</span>':''}</div>
                        <div class="route-alt-meta">${m} min · ${k} km${isRec?'':' · +'+Math.max(0,m-Math.round(this.routes[0].duration/60))+' min vs. recommended'}</div>
                    </button>`;
                }).join('');
                altsHtml = `<div class="d-flex flex-column gap-2">${altsHtml}</div>`;
            }

            const summaryHtml = `<div class="card-s"><div class="route-summary-grid">
                <div class="route-summary-stat"><div class="route-summary-val">${mins}</div><div class="route-summary-lbl">Min ETA</div></div>
                <div class="route-summary-stat"><div class="route-summary-val">${km}</div><div class="route-summary-lbl">Km</div></div>
                <div class="route-summary-stat"><div class="route-summary-val">${eta.toLocaleTimeString('en-PH',{hour:'2-digit',minute:'2-digit'})}</div><div class="route-summary-lbl">Arrival</div></div>
            </div></div>`;

            const steps = (sel.legs||[]).flatMap(l=>l.steps||[]);
            const stepsHtml = `<div class="card-s">
                <div class="card-hd" style="padding:.7rem 1rem"><i class="bi bi-list-ol" style="color:var(--green)"></i><span style="font-size:.85rem">Turn-by-turn (${steps.length} steps)</span></div>
                <div>${steps.map(s => {
                    const {icon,text} = this._describeStep(s);
                    const d = s.distance>=1000 ? (s.distance/1000).toFixed(1)+' km' : Math.round(s.distance)+' m';
                    return `<div class="route-step"><i class="bi ${icon}"></i><div style="flex:1"><div>${text}</div><div class="route-step-dist">${d}</div></div></div>`;
                }).join('')}</div>
            </div>`;

            body.innerHTML = summaryHtml + altsHtml + stepsHtml;
        }
    }
};

APP.on({
    reloadStations() { SMAP.load(); },
    focusStation(id) { SMAP.focus(id); document.getElementById('map-panel')?.classList.remove('open'); },
    toggleFavorite(id) { return SMAP.toggleFavorite(id, this); },
    locateMe()       { SMAP.locate(true, true); },
    directions(id)   { SROUTE.openById(id); },
    closeRoute()     { SROUTE.close(); },
    retryRoute()     { SROUTE.fetchRoutes(); },
    selectRoute(i)   { SROUTE.selectRoute(i); },
    routeFromMe()    { SROUTE.useMyLocation(); },
    routeFromMap()   { SROUTE.pickOnMap(); },
    routeFromSearch(){ return SROUTE.searchStart(document.getElementById('rp-search').value); }
});
