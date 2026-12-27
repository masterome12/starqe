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
    km(v) { return v == null ? '—' : (+v < 1 ? Math.round(v * 1000) + ' m' : +(+v).toFixed(2) + ' km'); },
    pct(part, whole) { return whole > 0 ? Math.round(part / whole * 100) : 0; },
    pill(s) { const d = this.status[s]; return `<span class="pill pill-plain ${d.pill}">${d.label}</span>`; },
    dot(s) { return `<span class="plan-dot" style="background:var(${this.status[s].color})"></span>`; },
    metric(icon, label, value, sub) {
        return `<div class="col-6 col-lg-3"><div class="metric-card"><div class="m-icon"><i class="bi ${icon}"></i></div>`
            + `<div class="m-lbl">${APP.esc(label)}</div><div class="m-val">${APP.esc(value)}</div><div class="m-sub">${APP.esc(sub)}</div></div></div>`;
    },
    addUrl(a) {
        return `${APP.baseUrl}/admin/stations.php?` + new URLSearchParams({new: 1, city: a.city, area: a.name, lat: a.latitude, lng: a.longitude, ...(a.ports ? {ports: a.ports} : {})});
    },

    // ── Ratings ─────────────────────────────────────────────
    // Kept the same as sitingHaversine(), planAreas() and planTotals() in
    // includes/siting.php; tools/test_coverage.php compares the two.
    dist(lat1, lon1, lat2, lon2) {
        const r = Math.PI / 180, dLat = (lat2 - lat1) * r, dLon = (lon2 - lon1) * r;
        const a = Math.sin(dLat / 2) ** 2 + Math.cos(lat1 * r) * Math.cos(lat2 * r) * Math.sin(dLon / 2) ** 2;
        return 6371.0088 * 2 * Math.atan2(Math.sqrt(a), Math.sqrt(1 - a));
    },
    // A station may carry its own reach; otherwise it is the radius.
    // bar: the average to judge against. Left out, it is this set's own.
    rate(areas, stations, radius, bar) {
        const people = stations.map(() => 0), reach = [];
        const out = areas.map((a, i) => {
            let nearest = null, km = null;
            reach[i] = [];
            stations.forEach((s, k) => {
                const d = this.dist(a.latitude, a.longitude, s.latitude, s.longitude);
                if (km === null || d < km) { km = d; nearest = s.name; }
                if (d <= (s.reach ?? radius)) { reach[i].push(k); people[k] += a.population; }
            });
            return {...a, nearest, nearest_km: km === null ? null : Math.round(km * 100) / 100};
        });
        let sum = 0, pop = 0;
        out.forEach((a, i) => {
            a.share = 0; a.ports_in_reach = 0; a.stations_in_reach = reach[i].length;
            reach[i].forEach(k => { a.ports_in_reach += stations[k].ports; if (people[k] > 0) a.share += stations[k].ports / people[k]; });
            if (a.ports_in_reach > 0) { sum += a.share * a.population; pop += a.population; }
        });
        const avg = bar ?? (pop > 0 ? sum / pop : 0);
        out.forEach(a => {
            a.status = !a.stations_in_reach ? 'gap' : (a.share < avg / 2 ? 'thin' : 'ok');
            a.people_per_port = a.share > 0 ? Math.round(1 / a.share) : null;
        });
        return {areas: out, avg};
    },
    totals(areas) {
        const t = {areas: areas.length, population: 0, gap: 0, thin: 0, ok: 0, gap_pop: 0, thin_pop: 0, ok_pop: 0};
        areas.forEach(a => { t.population += a.population; t[a.status]++; t[a.status + '_pop'] += a.population; });
        t.reach_pop = t.population - t.gap_pop;
        return t;
    },

    typical(stations) {
        const sizes = stations.map(s => s.ports).filter(p => p > 0).sort((a, b) => a - b);
        return sizes[sizes.length >> 1] || 1;
    },
    // Range follows ports: twice the ports serve twice the ground, so the
    // distance grows with the square root.
    reach(radius, ports, usual) { return Math.min(25, radius * Math.sqrt(ports / Math.max(1, usual))); },
    nearestArea(areas, p) {
        return areas.reduce((best, a) => {
            const km = this.dist(a.latitude, a.longitude, p.latitude, p.longitude);
            return !best || km < best.km ? {a, km} : best;
        }, null).a;
    },

    // ── Siting ──────────────────────────────────────────────
    // Kept the same as sitingSolveGreedy() and sitingExplain() in
    // includes/siting.php; tools/test_siting_js.php compares the two.
    // Areas carry "need", the people a new site could help there.
    covers(site, a, km) { return this.dist(a.latitude, a.longitude, site.latitude, site.longitude) <= km; },
    // Picks the area centre that adds the most people, up to count times.
    // fixed: sites already decided. taken: area ids that may not be picked.
    solveSites(areas, count, km, fixed = [], taken = new Set()) {
        let open = areas.filter(a => a.need > 0 && !fixed.some(s => this.covers(s, a, s.reach)));
        const picked = [];
        while (picked.length < count) {
            let best = null, most = 0;
            for (const a of areas) {
                if (taken.has(a.barangay_id) || picked.some(p => p.barangay_id === a.barangay_id)) continue;
                const gain = open.reduce((n, b) => n + (this.covers(a, b, km) ? b.need : 0), 0);
                if (gain > most) { most = gain; best = a; }
            }
            if (!best) break;   // nothing left to gain
            picked.push({...best, gain: most});
            open = open.filter(b => !this.covers(best, b, km));
        }
        return picked;
    },
    // Orders sites by what each adds on top of those before it.
    explainSites(areas, sites) {
        const left = [...sites], steps = [];
        let open = areas.filter(a => a.need > 0);
        while (left.length) {
            let best = 0, gain = -1, got = [];
            left.forEach((s, i) => {
                const reached = open.filter(a => this.covers(s, a, s.reach));
                const g = reached.reduce((n, a) => n + a.need, 0);
                if (g > gain) { gain = g; best = i; got = reached; }
            });
            open = open.filter(a => !got.includes(a));
            steps.push({...left[best], gain, areas: got.sort((a, b) => b.population - a.population)});
            left.splice(best, 1);
        }
        return steps;
    },

    // Saves rows as a CSV file. Cells are quoted, and never start with a
    // character a spreadsheet would run.
    csv(name, rows) {
        const cell = v => '"' + String(v ?? '').replace(/^[=+\-@\t\r]/, "'$&").replace(/"/g, '""') + '"';
        const a = document.createElement('a');
        a.href = URL.createObjectURL(new Blob(['\ufeff' + rows.map(r => r.map(cell).join(',')).join('\r\n')], {type: 'text/csv'}));
        a.download = name;
        a.click();
        setTimeout(() => URL.revokeObjectURL(a.href), 1000);
    },
    // Where the Coverage Planner keeps its trial.
    trialKey(user) { return 'starqe_coverage_trial_' + user; },

    // A slider for exploring and a box for an exact figure, kept in step.
    // The box holds the value. onChange(settled) runs on every move, with
    // settled true once the user has stopped.
    range(slideId, boxId, onChange) {
        const slide = document.getElementById(slideId), box = document.getElementById(boxId);
        let timer = null;
        const later = () => { clearTimeout(timer); timer = setTimeout(() => onChange(true), 200); };
        const clamp = v => Math.max(+box.min, Math.min(+box.max, box.step === '1' ? Math.round(v) : v));
        slide.addEventListener('input', () => { box.value = slide.value; onChange(false); later(); });
        box.addEventListener('input', () => {
            // Half-typed or out of range: wait for the rest.
            if (box.value === '' || +box.value !== clamp(+box.value)) { clearTimeout(timer); return; }
            slide.value = box.value; onChange(false); later();
        });
        box.addEventListener('change', () => {
            box.value = clamp(+box.value || 1); slide.value = box.value; onChange(false); later();
        });
        return {sync() { box.value = clamp(+box.value || 1); slide.value = box.value; }};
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
    map: null, marks: {},
    openMap(id) {
        if (typeof L === 'undefined') {
            document.getElementById(id).innerHTML = '<div class="empty"><h5>The map could not load</h5><p>Check your internet connection. The lists still work.</p></div>';
            return null;
        }
        this.map = L.map(id, {scrollWheelZoom: false});
        L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {maxZoom: 19, attribution: '© OpenStreetMap'}).addTo(this.map);
        return this.map;
    },
    // Circle area follows population; largest first so small ones stay clickable.
    areaCircles(areas, layer, popup, onClick, marks) {
        [...areas].sort((a, b) => b.population - a.population).forEach(a => {
            marks[a.barangay_id] = L.circleMarker([a.latitude, a.longitude], {
                radius: Math.max(6, Math.min(30, Math.sqrt(a.population) / 27)), color: '#fff', weight: 1.5, fillOpacity: .8,
            }).bindPopup(() => popup(a.barangay_id), {minWidth: 230, className: 'plan-popup'}).on('click', e => onClick(a, e)).addTo(layer);
        });
    },
    ring(p, km, colour, faint) {
        return L.circle([p.latitude, p.longitude], {radius: km * 1000, color: colour, weight: faint ? .8 : 1.5, fillColor: colour, fillOpacity: faint ? .04 : .1, interactive: false});
    },
    fit(areas) {
        this.bounds = areas.map(a => [a.latitude, a.longitude]);
        this.resize();
    },
    resize() {
        if (!this.map || !this.bounds?.length || !this.map.getContainer().offsetWidth) return;
        this.map.invalidateSize();
        this.map.fitBounds(this.bounds, {padding: [30, 30], animate: false});
    },
    focus(key) {
        const m = this.marks[key];
        if (!m) return;
        this.map.getContainer().scrollIntoView({block: 'nearest', behavior: 'instant'});
        this.map.setView(m.getLatLng(), 14);
        m.openPopup();
    },
    legend() {
        const item = (c, t) => `<span><i style="background:${c}"></i>${t}</span>`;
        return Object.values(this.status).map(s => item(`var(${s.color})`, s.label)).join('')
            + item('#12345c;width:8px;height:8px', 'Charging station') + '<span>Bigger circle: more residents</span>';
    },
};
