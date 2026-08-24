/* STARQE — app.js */
const APP = {
    baseUrl: document.querySelector('meta[name=base-url]')?.content || '',

    /* ── Toast ───────────────────────────────────────────── */
    toast(msg, type='success', ms=4000) {
        let c = document.getElementById('toast-box');
        if (!c) {
            c = document.createElement('div');
            c.id = 'toast-box';
            c.style.cssText = 'position:fixed;bottom:1.2rem;right:1.2rem;z-index:9999;display:flex;flex-direction:column;gap:.5rem';
            document.body.appendChild(c);
        }
        const id   = 't' + Date.now();
        const colors= {success:'#00c070',error:'#ff4444',warn:'#ffd60a',info:'#0d6efd'};
        const icons = {success:'bi-check-circle-fill',error:'bi-x-circle-fill',warn:'bi-exclamation-triangle-fill',info:'bi-info-circle-fill'};
        const el   = document.createElement('div');
        el.id      = id;
        el.style.cssText = 'background:#fff;border-left:4px solid '+colors[type]+';border-radius:8px;box-shadow:0 4px 16px rgba(0,0,0,.12);padding:.75rem 1rem;display:flex;align-items:center;gap:.6rem;max-width:340px;font-size:.875rem;animation:fadeIn .2s ease';
        el.innerHTML = `<i class="bi ${icons[type]||icons.info}" style="color:${colors[type]};font-size:1rem;flex-shrink:0"></i><span style="flex:1">${msg}</span><button onclick="document.getElementById('${id}').remove()" style="background:none;border:none;cursor:pointer;color:#999;font-size:1rem;padding:0;line-height:1">×</button>`;
        c.appendChild(el);
        if (ms > 0) setTimeout(() => el.remove(), ms);
    },

    /* ── Fetch helpers ───────────────────────────────────── */
    async get(url, params={}) {
        try {
            const qs  = new URLSearchParams(params).toString();
            const res = await fetch(qs ? url+'?'+qs : url);
            return await res.json();
        } catch(e) { return {success:false,message:'Network error'}; }
    },
    async post(url, data={}) {
        try {
            const fd = new FormData();
            Object.keys(data).forEach(k => fd.append(k, data[k]));
            fd.append('csrf', document.querySelector('meta[name=csrf]')?.content || '');
            const res = await fetch(url, {method:'POST', body:fd});
            return await res.json();
        } catch(e) { return {success:false,message:'Network error'}; }
    },
    // PUT/DELETE bodies must be sent URL-encoded, not multipart: PHP's
    // parse_str(file_get_contents('php://input')) — used by every PUT/DELETE
    // handler in api/*.php — can't parse a multipart/form-data body. Sending
    // FormData here (as the old code did) silently drops every field.
    async putOrDelete(method, url, data={}) {
        try {
            const params = new URLSearchParams(data);
            params.append('csrf', document.querySelector('meta[name=csrf]')?.content || '');
            const res = await fetch(url, {method, headers:{'Content-Type':'application/x-www-form-urlencoded'}, body:params});
            return await res.json();
        } catch(e) { return {success:false,message:'Network error'}; }
    },
    put(url, data={})    { return this.putOrDelete('PUT', url, data); },
    del(url, data={})    { return this.putOrDelete('DELETE', url, data); },

    // Disables `btn` and swaps its label to a spinner for the duration of
    // `fn()`, so a slow connection or a double-click can't fire the same
    // mutation twice. Restores the original label afterward either way.
    async withLock(btn, fn, busyLabel='Please wait…') {
        if (!btn || btn.disabled) return;
        const original = btn.innerHTML;
        btn.disabled = true;
        btn.innerHTML = `<span class="spin-sm"></span>${busyLabel}`;
        try { return await fn(); }
        finally { btn.disabled = false; btn.innerHTML = original; }
    },

    /* ── Confirm dialog ──────────────────────────────────── */
    confirm(msg, onYes, title='Confirm') {
        const id  = 'cf' + Date.now();
        const html= `<div class="modal fade" id="${id}" tabindex="-1"><div class="modal-dialog modal-dialog-centered modal-sm"><div class="modal-content"><div class="modal-header"><h5 class="modal-title">${title}</h5></div><div class="modal-body"><p class="mb-0">${msg}</p></div><div class="modal-footer gap-2"><button class="btn btn-sm btn-outline-secondary" data-bs-dismiss="modal">Cancel</button><button class="btn btn-sm btn-danger" id="${id}ok">Confirm</button></div></div></div></div>`;
        document.body.insertAdjacentHTML('beforeend', html);
        const m = new bootstrap.Modal(document.getElementById(id));
        document.getElementById(id+'ok').onclick = ()=>{ m.hide(); onYes(); };
        document.getElementById(id).addEventListener('hidden.bs.modal', ()=>document.getElementById(id).remove());
        m.show();
    },

    /* ── Utilities ───────────────────────────────────────── */
    debounce(fn, ms=350) {
        let t;
        return (...a) => { clearTimeout(t); t = setTimeout(()=>fn(...a), ms); };
    },
    money(v) { return '₱' + parseFloat(v).toLocaleString('en-PH',{minimumFractionDigits:2}); },
    formatDate(s) { if(!s) return '—'; return new Date(s).toLocaleDateString('en-PH',{year:'numeric',month:'short',day:'numeric'}); },
    formatDT(s)   { if(!s) return '—'; return new Date(s).toLocaleString('en-PH',{year:'numeric',month:'short',day:'numeric',hour:'2-digit',minute:'2-digit'}); },
    timeAgo(s) {
        const d = Math.floor((Date.now()-new Date(s))/1000);
        if(d<60)    return d+'s ago';
        if(d<3600)  return Math.floor(d/60)+'m ago';
        if(d<86400) return Math.floor(d/3600)+'h ago';
        return Math.floor(d/86400)+'d ago';
    },
    distKm(la1,ln1,la2,ln2) {
        const R=6371, dL=(la2-la1)*Math.PI/180, dN=(ln2-ln1)*Math.PI/180;
        const a=Math.sin(dL/2)**2+Math.cos(la1*Math.PI/180)*Math.cos(la2*Math.PI/180)*Math.sin(dN/2)**2;
        return R*2*Math.atan2(Math.sqrt(a),Math.sqrt(1-a));
    },
    fmtDist(km)  { return km<1 ? Math.round(km*1000)+'m' : km.toFixed(1)+' km'; },
    fmtETA(km)   { const m=Math.ceil(km/30*60); return m<60?m+' min':Math.floor(m/60)+'h '+(m%60)+'m'; },
    gmaps(lat,lng,name) { window.open(`https://www.google.com/maps/dir/?api=1&destination=${lat},${lng}`, '_blank'); },
    waze(lat,lng)       { window.open(`https://waze.com/ul?ll=${lat},${lng}&navigate=yes`, '_blank'); },
    statusPill(s) {
        const m={available:'pill-available',busy:'pill-busy',full:'pill-full',maintenance:'pill-maintenance',pending:'pill-pending',confirmed:'pill-confirmed',cancelled:'pill-cancelled',completed:'pill-completed'};
        return `<span class="pill ${m[s]||''}">${s.charAt(0).toUpperCase()+s.slice(1)}</span>`;
    },
    typeBadge(t) {
        const m={'AC':'type-ac','DC':'type-dc','AC/DC':'type-acdc'};
        return `<span class="pill ${m[t]||''}" style="font-size:.7rem"><i class="bi bi-lightning-charge me-1"></i>${t}</span>`;
    }
};

/* ── Map Module ──────────────────────────────────────────── */
const SMAP = {
    map:null, cluster:null, bookingLayer:null, markers:{}, route:null,
    userLat:null, userLng:null, stations:[], activeBookings:[],
    colors:{available:'#00c070',busy:'#ff8c00',full:'#ff4444',maintenance:'#9e9e9e'},

    init(el='starqe-map') {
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
                        html:`<div style="position:relative;background:var(--green);color:#fff;width:34px;height:34px;border-radius:50%;display:flex;align-items:center;justify-content:center;font-weight:700;font-size:.8rem;box-shadow:0 2px 8px rgba(0,192,112,.4)">${cl.getChildCount()}
                          ${hasFav?'<div style="position:absolute;top:-3px;right:-3px;width:13px;height:13px;border-radius:50%;background:#e91e63;border:2px solid #fff"></div>':''}
                        </div>`,
                        className:'', iconSize:[34,34]
                    });
                }
            });
            this.map.addLayer(this.cluster);
        }
        this.bookingLayer = L.layerGroup().addTo(this.map); // active bookings render outside the cluster so they're always visible
        this.load();
        this.locate();
        setInterval(()=>this.refresh(), 180000);
    },

    async load() {
        const loggedIn = document.body?.dataset.loggedIn === '1';
        const [stationsRes, bookRes] = await Promise.all([
            APP.get(APP.baseUrl+'/api/stations.php'),
            loggedIn ? APP.get(APP.baseUrl+'/api/bookings.php', {status:'pending', mine:1}) : Promise.resolve({success:false,data:[]})
        ]);
        if (!stationsRes.success) return;
        this.stations = stationsRes.data;
        this.activeBookings = (bookRes.success && Array.isArray(bookRes.data)) ? bookRes.data : [];
        this.renderMarkers();
        this.renderBookingMarkers();
        this.renderList();
    },

    async refresh() {
        const loggedIn = document.body?.dataset.loggedIn === '1';
        const [stationsRes, bookRes] = await Promise.all([
            APP.get(APP.baseUrl+'/api/stations.php'),
            loggedIn ? APP.get(APP.baseUrl+'/api/bookings.php', {status:'pending', mine:1}) : Promise.resolve({success:false,data:[]})
        ]);
        if (!stationsRes.success) return;
        this.stations = stationsRes.data;
        this.activeBookings = (bookRes.success && Array.isArray(bookRes.data)) ? bookRes.data : [];
        this.stations.forEach(s => { if(this.markers[s.station_id]) { this.markers[s.station_id].sData=s; this.markers[s.station_id].setIcon(this._stationIcon(s)); } });
        this.renderBookingMarkers();
        this.renderList();
        const dot = document.getElementById('refresh-dot');
        if (dot) { dot.style.background='#ffd60a'; setTimeout(()=>dot.style.background='var(--green)',1000); }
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

    _stationIcon(s) {
        const col = this.colors[s.status]||'#9e9e9e';
        return L.divIcon({
            className:'', iconSize:[30,38], iconAnchor:[15,38], popupAnchor:[0,-38],
            html:`<div style="position:relative;width:30px;height:38px">
              <svg viewBox="0 0 30 38" xmlns="http://www.w3.org/2000/svg">
                <path d="M15 0C6.72 0 0 6.72 0 15c0 11.25 15 23 15 23S30 26.25 30 15C30 6.72 23.28 0 15 0z" fill="${col}"/>
                <circle cx="15" cy="15" r="8" fill="white" opacity=".9"/>
                <text x="15" y="19.5" text-anchor="middle" font-size="9" font-weight="bold" fill="${col}" font-family="sans-serif">${s.charging_type==='AC/DC'?'⚡':s.charging_type}</text>
              </svg>
              ${s.is_favorite?'<div style="position:absolute;top:-2px;right:-3px;width:14px;height:14px;border-radius:50%;background:#e91e63;border:2px solid #fff;display:flex;align-items:center;justify-content:center"><i class="bi bi-heart-fill" style="font-size:6.5px;color:#fff"></i></div>':''}
              </div>`
        });
    },

    // Distinct, always-visible (non-clustered) pins for the user's pending
    // bookings — so a booked station never gets buried inside a cluster.
    renderBookingMarkers() {
        if (!this.bookingLayer) return;
        this.bookingLayer.clearLayers();
        this.activeBookings.forEach(b => {
            const icon = L.divIcon({
                className:'', iconSize:[34,34], iconAnchor:[17,34], popupAnchor:[0,-34],
                html:`<div style="width:34px;height:34px;border-radius:50% 50% 50% 0;background:#0d6efd;transform:rotate(-45deg);border:3px solid #fff;box-shadow:0 2px 10px rgba(13,110,253,.55);display:flex;align-items:center;justify-content:center">
                  <i class="bi bi-calendar-check-fill" style="transform:rotate(45deg);color:#fff;font-size:.85rem"></i></div>`
            });
            const dist = (this.userLat&&this.userLng) ? APP.distKm(this.userLat,this.userLng,+b.latitude,+b.longitude) : null;
            L.marker([+b.latitude,+b.longitude], {icon, zIndexOffset:1000})
                .bindPopup(this._bookingPopup(b,dist), {maxWidth:290})
                .addTo(this.bookingLayer);
        });
        const badge = document.getElementById('active-booking-count');
        if (badge) badge.textContent = this.activeBookings.length;
        const row = document.getElementById('booking-badge-row');
        if (row) row.style.display = this.activeBookings.length ? 'block' : 'none';
    },

    _bookingPopup(b, dist) {
        return `<div>
          <div style="background:#0d6efd;padding:.55rem 1rem;display:flex;align-items:center;justify-content:space-between">
            <span style="color:#fff;font-size:.68rem;font-weight:700;text-transform:uppercase">Your Booking</span>
            <span class="pill" style="background:rgba(255,255,255,.2);color:#fff;font-size:.65rem">${b.status}</span>
          </div>
          <div class="popup-inner">
            <div class="popup-title">${b.station_name}</div>
            <div class="popup-addr"><i class="bi bi-geo-alt me-1"></i>${b.city}</div>
            <div class="popup-grid">
              <div class="popup-stat"><div class="popup-stat-lbl">Reference</div><div class="popup-stat-val">${b.reference_no}</div></div>
              <div class="popup-stat"><div class="popup-stat-lbl">Date · Time</div><div class="popup-stat-val">${APP.formatDate(b.booking_date)}, ${b.booking_time}</div></div>
              ${dist!=null?`<div class="popup-stat" style="grid-column:1/-1"><div class="popup-stat-lbl">Distance · ETA</div><div class="popup-stat-val">${APP.fmtDist(dist)} · ${APP.fmtETA(dist)}</div></div>`:''}
            </div>
            <div class="popup-actions">
              <a href="${APP.baseUrl}/booking.php?ref=${b.reference_no}" class="btn btn-sm btn-outline-secondary"><i class="bi bi-receipt me-1"></i>Details</a>
              <button class="btn btn-sm btn-green" onclick="SROUTE.openById(${b.station_id})"><i class="bi bi-signpost-2 me-1"></i>Navigate</button>
            </div>
          </div></div>`;
    },

    renderMarkers() {
        if (this.cluster) this.cluster.clearLayers();
        this.markers = {};
        this.stations.forEach(s => {
            const icon = this._stationIcon(s);
            const m = L.marker([+s.latitude,+s.longitude],{icon});
            m.sData = s;
            m.bindPopup(()=>this.popup(m.sData), {maxWidth:290});
            m.on('click', ()=>{
                if (typeof SROUTE!=='undefined' && SROUTE.active) { SROUTE.setDestination(m.sData); return; }
                this.map.setView([+s.latitude,+s.longitude],16,{animate:true}); this.hilite(s.station_id);
            });
            if (this.cluster) this.cluster.addLayer(m);
            else m.addTo(this.map);
            this.markers[s.station_id] = m;
        });
    },

    popup(s) {
        const d = (this.userLat&&this.userLng) ? APP.distKm(this.userLat,this.userLng,+s.latitude,+s.longitude) : null;
        const col = this.colors[s.status]||'#9e9e9e';
        return `<div>
          <div style="background:${col};padding:.55rem 1rem;display:flex;align-items:center;justify-content:space-between">
            <span style="color:#fff;font-size:.68rem;font-weight:700;text-transform:uppercase">${s.operator||'EV Station'}</span>
            <span class="pill" style="background:rgba(255,255,255,.2);color:#fff;font-size:.65rem">${s.status}</span>
          </div>
          <div class="popup-inner">
            <div class="popup-title">${s.station_name}</div>
            <div class="popup-addr"><i class="bi bi-geo-alt me-1"></i>${s.address}, ${s.city}</div>
            <div class="popup-grid">
              <div class="popup-stat"><div class="popup-stat-lbl">Type</div><div class="popup-stat-val">${s.charging_type} · ${s.power_capacity}kW</div></div>
              <div class="popup-stat"><div class="popup-stat-lbl">Price</div><div class="popup-stat-val">₱${(+s.price_per_kwh).toFixed(2)}/kWh</div></div>
              <div class="popup-stat"><div class="popup-stat-lbl">Ports</div><div class="popup-stat-val" style="color:${+s.available_ports>0?'var(--green)':'var(--red)'}">${s.available_ports}/${s.total_ports} Free</div></div>
              ${d?`<div class="popup-stat"><div class="popup-stat-lbl">Distance</div><div class="popup-stat-val">${APP.fmtDist(d)} · ${APP.fmtETA(d)}</div></div>`:''}
            </div>
            <div class="popup-actions">
              <a href="${APP.baseUrl}/booking.php?station_id=${s.station_id}" class="btn btn-sm btn-green"><i class="bi bi-calendar-check me-1"></i>Book</a>
              <button class="btn btn-sm ${s.is_favorite?'btn-warning':'btn-outline-secondary'}" onclick="SMAP.toggleFavorite(${s.station_id},this)" title="${s.is_favorite?'Remove from favorites':'Add to favorites'}" aria-label="${s.is_favorite?'Remove from favorites':'Add to favorites'}"><i class="bi bi-heart${s.is_favorite?'-fill':''}"></i></button>
              <button class="btn btn-sm btn-outline-secondary" onclick="SROUTE.openById(${s.station_id})" title="Directions" aria-label="Get directions"><i class="bi bi-signpost-2"></i></button>
              <button class="btn btn-sm btn-outline-secondary" onclick="APP.gmaps(${s.latitude},${s.longitude})" title="Google Maps" aria-label="Open in Google Maps"><i class="bi bi-map"></i></button>
              <button class="btn btn-sm btn-outline-secondary" onclick="APP.waze(${s.latitude},${s.longitude})" title="Waze" aria-label="Open in Waze"><i class="bi bi-geo-alt"></i></button>
            </div>
          </div></div>`;
    },

    renderList(data=null) {
        const list = document.getElementById('station-list');
        if (!list) return;
        const arr = data || this.stations;
        if (!arr.length) { list.innerHTML='<div class="empty p-3"><i class="bi bi-ev-station"></i><p style="font-size:.8rem">No stations found</p></div>'; return; }
        const bookedIds = new Set(this.activeBookings.map(b=>String(b.station_id)));
        list.innerHTML = arr.map(s => {
            const d = (this.userLat&&this.userLng) ? APP.fmtDist(APP.distKm(this.userLat,this.userLng,+s.latitude,+s.longitude)) : '';
            const col = this.colors[s.status]||'#9e9e9e';
            const isBooked = bookedIds.has(String(s.station_id));
            return `<div class="s-item" id="li-${s.station_id}">
              <div class="d-flex align-items-start gap-2" onclick="SMAP.focus(${s.station_id})" style="cursor:pointer;flex:1;min-width:0">
                <div style="width:8px;height:8px;border-radius:50%;background:${col};margin-top:6px;flex-shrink:0"></div>
                <div style="flex:1;min-width:0">
                  <div class="d-flex align-items-center gap-1">
                    <div style="font-weight:600;font-size:.875rem" class="text-truncate">${s.station_name}</div>
                    ${isBooked?'<i class="bi bi-calendar-check-fill" style="color:#0d6efd;font-size:.68rem;flex-shrink:0" title="Your booking"></i>':''}
                  </div>
                  <div style="font-size:.75rem;color:var(--muted)">${s.city} · ${s.charging_type} · ₱${(+s.price_per_kwh).toFixed(2)}/kWh</div>
                  <div class="d-flex gap-2 mt-1">
                    <span style="font-size:.7rem;color:${+s.available_ports>0?'var(--green)':'var(--red)'};font-weight:600">${s.available_ports}/${s.total_ports} ports</span>
                    ${d?`<span style="font-size:.7rem;color:var(--muted)">${d}</span>`:''}
                  </div>
                </div>
              </div>
              <button class="s-item-fav" onclick="event.stopPropagation();SMAP.toggleFavorite(${s.station_id})" title="${s.is_favorite?'Remove from favorites':'Add to favorites'}" aria-label="${s.is_favorite?'Remove from favorites':'Add to favorites'}">
                <i class="bi bi-heart${s.is_favorite?'-fill':''}" style="color:${s.is_favorite?'#e91e63':'var(--light)'}"></i>
              </button>
            </div>`;
        }).join('');
        const cnt = document.getElementById('station-count');
        if (cnt) cnt.textContent = arr.length + ' stations';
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

    locate() {
        if (!navigator.geolocation) return;
        navigator.geolocation.getCurrentPosition(pos => {
            this.userLat = pos.coords.latitude;
            this.userLng = pos.coords.longitude;
            const icon = L.divIcon({
                className:'', iconSize:[20,20], iconAnchor:[10,10],
                html:'<div style="width:20px;height:20px;border-radius:50%;background:#0d6efd;border:3px solid #fff;box-shadow:0 0 0 4px rgba(13,110,253,.3)"></div>'
            });
            L.marker([this.userLat,this.userLng],{icon}).bindPopup('<b>Your Location</b>').addTo(this.map);
            this.map.setView([this.userLat,this.userLng],13,{animate:true});
            this.renderList();
        }, ()=>{}, {enableHighAccuracy:true,timeout:8000});
    },

    filter(q='', status='', type='') {
        q = q.toLowerCase();
        const arr = this.stations.filter(s => {
            const ms = !q || [s.station_name,s.address,s.city,s.operator||''].some(v=>v.toLowerCase().includes(q));
            const mst= !status || s.status===status;
            const mt = !type   || s.charging_type===type;
            return ms && mst && mt;
        });
        this.renderList(arr);
        Object.values(this.markers).forEach(m => { if(this.cluster) this.cluster.removeLayer(m); });
        arr.forEach(s => { if(this.markers[s.station_id]&&this.cluster) this.cluster.addLayer(this.markers[s.station_id]); });
    },

    reset() { this.renderList(); this.stations.forEach(s=>{ if(this.markers[s.station_id]&&this.cluster) this.cluster.addLayer(this.markers[s.station_id]); }); }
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

    init(map) { this.map = map; },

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
        this.setDestination(station);
    },

    close() {
        this.active = false;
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
            pos => this.setStart({lat:pos.coords.latitude, lng:pos.coords.longitude, label:'My Location'}),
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
        this.state='loading'; this._render();
        const r = await APP.get(APP.baseUrl+'/api/geocode.php', {q});
        if (!r.success || !r.data.length) {
            APP.toast(r.message || 'Location not found.','error');
            this.state = this.start ? 'ready' : 'idle'; this._render();
            return;
        }
        const hit = r.data[0];
        this.setStart({lat:hit.lat, lng:hit.lng, label:hit.label});
    },

    async fetchRoutes() {
        if (!this.start || !this.dest) return;
        this.state='loading'; this._render();
        try {
            const url = `https://router.project-osrm.org/route/v1/driving/`
                + `${this.start.lng},${this.start.lat};${this.dest.lng},${this.dest.lat}`
                + `?alternatives=true&steps=true&overview=full&geometries=geojson`;
            const res = await fetch(url);
            const d = await res.json();
            if (d.code!=='Ok' || !d.routes?.length) throw new Error(d.message||'no route');
            this.routes = d.routes.slice().sort((a,b)=>a.duration-b.duration); // fastest first = recommended
            this.selectedIdx = 0;
            this._drawRoutes();
            this.state='ready';
        } catch (e) {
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
            const layer = L.geoJSON(rt.geometry, {style:{color:'#9fb3a8',weight:4,opacity:.55}});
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
            layer.setStyle({color:sel?'#00c070':'#9fb3a8', weight:sel?6:4, opacity:sel?.95:.55, dashArray:sel?null:'3,7'});
            if (sel) layer.bringToFront();
        });
    },
    _clearLayers() { this.routeLayers.forEach(l=>this.map.removeLayer(l)); this.routeLayers=[]; },

    _renderStartMarker() {
        if (!this.start) return;
        const icon = L.divIcon({className:'', iconSize:[20,20], iconAnchor:[10,10],
            html:'<div style="width:20px;height:20px;border-radius:50%;background:#0d6efd;border:3px solid #fff;box-shadow:0 0 0 4px rgba(13,110,253,.3)"></div>'});
        if (this.startMarker) this.map.removeLayer(this.startMarker);
        this.startMarker = L.marker([this.start.lat,this.start.lng], {icon, draggable:true, zIndexOffset:500})
            .addTo(this.map).bindPopup('<b>Start:</b> '+this.start.label);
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
            .addTo(this.map).bindPopup('<b>Destination:</b> '+this.dest.label);
    },

    /* ── internal: turn-by-turn text ───────────────────── */
    _describeStep(step) {
        const t = step.maneuver.type, mod = step.maneuver.modifier, name = step.name || 'the road';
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
            end_of_road:   ['bi-signpost','Turn '+(mod||'')+' at the end of the road onto '+name],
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
                <button class="btn btn-sm btn-outline-secondary mt-2" onclick="SROUTE.fetchRoutes()">Retry</button></div>`;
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
                    return `<div class="route-alt ${isSel?'active':''}" onclick="SROUTE.selectRoute(${i})">
                        <div class="route-alt-top"><span class="route-alt-name">Route ${i+1}</span>${isRec?'<span class="route-alt-badge">Recommended</span>':''}</div>
                        <div class="route-alt-meta">${m} min · ${k} km${isRec?'':' · +'+Math.max(0,m-Math.round(this.routes[0].duration/60))+' min vs. recommended'}</div>
                    </div>`;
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

/* ── Global style injection for popup btn ──────────────────── */
const _s = document.createElement('style');
_s.textContent = '.btn-green{background:var(--green);color:#fff;border:none;padding:.38rem .85rem;border-radius:6px;font-weight:600;font-size:.8rem;cursor:pointer;display:inline-flex;align-items:center;gap:.3rem;transition:background .2s}.btn-green:hover{background:var(--green-dark);color:#fff}.type-ac{background:rgba(0,192,112,.12);color:#00964f}.type-dc{background:rgba(13,110,253,.12);color:#0d6efd}.type-acdc{background:rgba(255,140,0,.12);color:#e65100}@keyframes fadeIn{from{opacity:0;transform:translateY(8px)}to{opacity:1;transform:translateY(0)}}';
document.head.appendChild(_s);
