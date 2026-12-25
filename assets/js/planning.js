// Shared by the Coverage Planner and the Siting Optimiser: the map, the
// rating labels, tabs that survive a reload, and settings kept in the URL.
const PLAN = {
    // Text always goes with the colour, so nothing depends on colour alone.
    status: {
        gap:  {label: 'No charger nearby', pill: 'pill-full',      color: '--status-full'},
        thin: {label: 'Too few ports',     pill: 'pill-busy',      color: '--status-busy'},
        ok:   {label: 'Served',            pill: 'pill-available', color: '--status-available'},
    },
    n(v) { return Math.round(+v || 0).toLocaleString('en-PH'); },
    count(n, one, many) { return `${this.n(n)} ${+n === 1 ? one : (many || one + 's')}`; },
    km(v) { return v == null ? '—' : (+v < 1 ? Math.round(v * 1000) + ' m' : +(+v).toFixed(1) + ' km'); },
    pct(part, whole) { return whole > 0 ? Math.round(part / whole * 100) : 0; },
    pill(s) { const d = this.status[s]; return `<span class="pill pill-plain ${d.pill}">${d.label}</span>`; },
    dot(s) { return `<span class="plan-dot" style="background:var(${this.status[s].color})"></span>`; },
    metric(icon, label, value, sub) {
        return `<div class="col-6 col-lg-3"><div class="metric-card"><div class="m-icon"><i class="bi ${icon}"></i></div>`
            + `<div class="m-lbl">${APP.esc(label)}</div><div class="m-val">${APP.esc(value)}</div><div class="m-sub">${APP.esc(sub)}</div></div></div>`;
    },
    addUrl(a) {
        return `${APP.baseUrl}/admin/stations.php?` + new URLSearchParams({new: 1, city: a.city, area: a.name, lat: a.latitude, lng: a.longitude});
    },

    // Fills the controls from the URL, so a scenario can be bookmarked or sent.
    readUrl(fields) {
        const q = new URLSearchParams(location.search);
        for (const [key, id] of Object.entries(fields)) {
            const el = document.getElementById(id), v = q.get(key);
            if (v === null) continue;
            if (el.tagName === 'SELECT' && ![...el.options].some(o => o.value === v)) continue;
            el.value = v;
        }
    },
    values(fields) {
        return Object.fromEntries(Object.entries(fields).map(([k, id]) => [k, document.getElementById(id).value]));
    },
    writeUrl(fields) {
        history.replaceState(null, '', '?' + new URLSearchParams(this.values(fields)) + location.hash);
    },

    tabs(onShow) {
        const tabs = document.querySelectorAll('.plan-tabs [data-bs-toggle=tab]');
        tabs.forEach(t => t.addEventListener('shown.bs.tab', () => {
            history.replaceState(null, '', location.search + t.dataset.bsTarget);
            onShow?.(t.dataset.bsTarget.slice(1));
        }));
        const wanted = [...tabs].find(t => t.dataset.bsTarget === location.hash);
        if (wanted) bootstrap.Tab.getOrCreateInstance(wanted).show();
    },
    openTab(id) {
        bootstrap.Tab.getOrCreateInstance(document.querySelector(`[data-bs-target="#${id}"]`)).show();
        document.querySelector('.plan-tabs').scrollIntoView({block: 'nearest', behavior: 'instant'});
    },

    // ── Map ─────────────────────────────────────────────────
    map: null, layer: null, marks: {},
    drawMap(id, {areas, stations, sites = [], radius, popup}) {
        if (typeof L === 'undefined') {
            document.getElementById(id).innerHTML = '<div class="empty"><h5>The map could not load</h5><p>Check your internet connection. The list still works.</p></div>';
            return;
        }
        if (!this.map) {
            this.map = L.map(id, {scrollWheelZoom: false});
            L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {maxZoom: 19, attribution: '© OpenStreetMap'}).addTo(this.map);
        }
        if (this.layer) this.layer.remove();
        this.layer = L.layerGroup().addTo(this.map);
        this.marks = {};
        // How far each suggested station reaches, underneath everything else.
        sites.forEach(s => L.circle([s.latitude, s.longitude],
            {radius: radius * 1000, color: '#1d5fad', weight: 1.5, fillColor: '#1d5fad', fillOpacity: .1, interactive: false}).addTo(this.layer));
        // Circle area follows population; largest first so small ones stay clickable.
        [...areas].sort((a, b) => b.population - a.population).forEach(a => {
            this.marks[a.barangay_id] = L.circleMarker([a.latitude, a.longitude], {
                radius: Math.max(6, Math.min(30, Math.sqrt(a.population) / 27)),
                color: '#fff', weight: 1.5, fillColor: APP.css(this.status[a.status].color), fillOpacity: .8,
            }).bindPopup(popup(a), {minWidth: 190}).addTo(this.layer);
        });
        stations.forEach(s => L.circleMarker([s.latitude, s.longitude], {radius: 4, color: '#fff', weight: 1, fillColor: '#12345c', fillOpacity: 1})
            .bindPopup(`<b>${APP.esc(s.name)}</b><br>${APP.esc(s.city)} · ${this.count(s.ports, 'port')}`).addTo(this.layer));
        sites.forEach(s => {
            this.marks['site' + s.barangay_id] = L.marker([s.latitude, s.longitude],
                {icon: L.divIcon({className: '', iconSize: [28, 28], html: `<div class="plan-pin">${+s.rank}</div>`}), title: `${s.rank}. ${s.name}`, zIndexOffset: 1000})
                .bindPopup(popup(s, true), {minWidth: 190}).addTo(this.layer);
        });
        this.fit(areas);
    },
    fit(areas) {
        this.bounds = areas.map(a => [a.latitude, a.longitude]);
        this.resize();
    },
    resize() {
        if (!this.map || !this.bounds?.length || !this.map.getContainer().offsetWidth) return;
        this.map.invalidateSize();
        this.map.fitBounds(this.bounds, {padding: [30, 30]});
    },
    focus(key) {
        const m = this.marks[key];
        if (!m) return;
        this.map.getContainer().scrollIntoView({block: 'nearest', behavior: 'instant'});
        this.map.setView(m.getLatLng(), 14);
        m.openPopup();
    },
    legend(sites) {
        const item = (c, t) => `<span><i style="background:${c}"></i>${t}</span>`;
        return Object.values(this.status).map(s => item(`var(${s.color})`, s.label)).join('')
            + item('#12345c;width:8px;height:8px', 'Charging station') + (sites ? item('#1d5fad', 'Suggested site and its reach') : '')
            + '<span>Bigger circle: more residents</span>';
    },
};
