/* ── Coverage Planner ────────────────────────────────────────
   Rates every area in the browser, so the range can be dragged and trial
   stations moved with the map answering straight away.

   Nothing here changes a real station. The trial lives in this browser and
   is compared with today's stations at the same range.

   The rules are PLAN.rate() in planning.js, the same as planAreas() in
   includes/siting.php. tools/test_coverage.php checks that they agree. */
(function () {
  'use strict';

  const el     = id => document.getElementById(id);
  const esc    = v => APP.esc(v);
  const BASE   = APP.baseUrl;
  const FIELDS = {city: 'c-city', radius: 'c-radius'};
  const KEY    = PLAN.trialKey(el('sim').dataset.user);
  const HINT   = 'Drag a blue pin to move a trial station, or click a real station to change it.';
  const RANK   = {gap: 0, thin: 1, ok: 2};

  let model = null;                 // areas and stations as they are today
  let sim   = {added: [], changed: {}, next: 1, fixed: false};
  let typical = 1;                  // ports at a typical station today
  let apart = {};                   // km between areas, by id
  let now   = null, base = null;    // {areas, avg}: the trial, and today
  let view  = 'trial';              // or 'today'
  let placing = false;

  const radius   = () => +el('c-radius').value;
  const within   = () => PLAN.km(radius());
  const inCity   = list => { const c = el('c-city').value; return c ? list.filter(a => a.city === c) : list; };
  const hasTrial = () => sim.added.length > 0 || Object.keys(sim.changed).length > 0;
  const showing  = () => view === 'today' ? base : now;
  const wholePorts = v => Math.max(0, Math.min(255, Math.round(+v) || 0));

  /* A real station is measured from the ports it has today, a trial one from
     a typical station. Both reach the chosen distance at that size. */
  const reach = (ports, usual) => sim.fixed ? radius() : PLAN.reach(radius(), ports, usual);
  const trialReach   = a => reach(a.ports, typical);
  const stationReach = s => reach(sim.changed[s.station_id]?.ports ?? s.ports, s.ports);

  /* ── The trial ──────────────────────────────────────────── */
  function store() {
    try { hasTrial() ? localStorage.setItem(KEY, JSON.stringify(sim)) : localStorage.removeItem(KEY); } catch (_) {}
  }
  function restore() {
    let s = null;
    try { s = JSON.parse(localStorage.getItem(KEY)); } catch (_) {}
    if (!s || !Array.isArray(s.added)) return;
    sim.fixed = !!s.fixed;
    const ok = p => isFinite(p.latitude) && isFinite(p.longitude);
    sim.added = s.added.filter(ok).map(a => ({id: +a.id, latitude: +a.latitude, longitude: +a.longitude, ports: Math.max(1, wholePorts(a.ports))}));
    sim.next  = Math.max(0, ...sim.added.map(a => a.id)) + 1;
    // A station deleted since then has nothing left to change.
    for (const st of model.stations) {
      const c = s.changed?.[st.station_id];
      if (!c) continue;
      const o = {};
      if (c.ports !== undefined) o.ports = wholePorts(c.ports);
      if (ok(c)) { o.latitude = +c.latitude; o.longitude = +c.longitude; }
      if (Object.keys(o).length) sim.changed[st.station_id] = o;
    }
  }
  function trialStations(without) {
    return model.stations.map(s => without === 's' + s.station_id ? s : {...s, ...sim.changed[s.station_id], reach: stationReach(s)})
      .concat(sim.added.filter(a => 'a' + a.id !== without).map(a => ({...a, name: trialName(a), reach: trialReach(a)})))
      // A station with no ports is closed, so it is not in reach of anyone.
      .filter(s => s.ports > 0);
  }
  const nearestArea = p => PLAN.nearestArea(model.areas, p);
  const trialName = a => `Trial station ${a.id}`;

  function compute() {
    base = PLAN.rate(model.areas, model.stations, radius());
    // Judged against today's average. Its own would rise with every port
    // added and mark untouched areas down for it.
    now  = hasTrial() ? PLAN.rate(model.areas, trialStations(), radius(), base.avg) : base;
    const was = new Map(base.areas.map(a => [a.barangay_id, a]));
    now.areas.forEach(a => { a.was = was.get(a.barangay_id); });
    if (!hasTrial()) view = 'trial';
  }

  /* The fewest ports a station at the centre of this area would need for the
     area to stop rating as short. More ports also draw in more people, so
     each size is tried in turn. Nothing else's share changes. */
  function portsNeeded(a) {
    if (a.status === 'ok') return 0;
    const short = base.avg / 2 - a.share;
    for (let ports = 1; ports < 255; ports++) {
      const km = trialReach({ports});
      const people = model.areas.reduce((n, b) => n + (apart[a.barangay_id][b.barangay_id] <= km ? b.population : 0), 0);
      if (ports / people >= short) return ports;
    }
    return 255;
  }

  /* ── Drawing ────────────────────────────────────────────── */
  let map = null, under = null, dots = null, pins = null, areaMarks = {};

  function setupMap() {
    map = PLAN.openMap('map');
    if (!map) return;
    under = L.layerGroup().addTo(map);
    const areas = L.layerGroup().addTo(map);
    dots = L.layerGroup().addTo(map);
    pins = L.layerGroup().addTo(map);
    // While placing, a click on a circle is a place on the map too.
    PLAN.areaCircles(model.areas, areas, areaPopup, (a, e) => { if (placing) { areaMarks[a.barangay_id].closePopup(); place(e.latlng); } }, areaMarks);
    PLAN.marks = areaMarks;
    map.on('click', e => { if (placing) place(e.latlng); });
  }

  const ring = (p, colour, faint) => PLAN.ring(p, p.reach ?? radius(), colour, faint);

  function paintAreas() {
    if (!map) return;
    const shown = new Set(inCity(model.areas).map(a => a.barangay_id));
    showing().areas.forEach(a => {
      const on = shown.has(a.barangay_id);
      areaMarks[a.barangay_id].setStyle({fillColor: APP.css(PLAN.status[a.status].color), fillOpacity: on ? .8 : .2, opacity: on ? 1 : .3});
    });
  }
  function paintRings() {
    if (!map) return;
    under.clearLayers();
    const today = view === 'today';
    if (el('c-rings').checked) (today ? model.stations : trialStations()).forEach(s => ring(s, '#12345c', true).addTo(under));
    if (today) return;
    sim.added.forEach(a => ring({...a, reach: trialReach(a)}, '#1d5fad').addTo(under));
    model.stations.forEach(s => {
      const c = sim.changed[s.station_id];
      if (c && c.ports !== 0) ring({...s, ...c, reach: stationReach(s)}, '#1d5fad').addTo(under);
    });
  }
  function paintStations() {
    if (!map) return;
    dots.clearLayers(); pins.clearLayers();
    model.stations.forEach(s => {
      const c = view === 'today' ? null : sim.changed[s.station_id];
      const popup = () => stationPopup(s);
      if (c?.latitude !== undefined) {
        pin({...s, ...c}, 'M', `${s.name}, moved in the trial`, popup, p => { Object.assign(sim.changed[s.station_id], p); });
        L.circleMarker([s.latitude, s.longitude], {radius: 4, color: '#12345c', weight: 1, fill: false, interactive: false}).addTo(dots);
        return;
      }
      const closed = c?.ports === 0;
      L.circleMarker([s.latitude, s.longitude], {radius: c ? 7 : 5, color: c ? '#1d5fad' : '#fff', weight: c ? 2.5 : 1, fillColor: closed ? '#fff' : '#12345c', fillOpacity: 1})
        .bindPopup(popup, {minWidth: 230, className: 'plan-popup'}).on('click', e => { if (placing) place(e.latlng); }).addTo(dots);
    });
    if (view !== 'today') sim.added.forEach(a => pin(a, '+' + a.ports, `${trialName(a)}, ${PLAN.count(a.ports, 'port')}. Drag to move.`, () => trialPopup(a), p => Object.assign(a, p)));
  }
  function pin(p, text, title, popup, moved) {
    let due = false;
    L.marker([p.latitude, p.longitude], {draggable: true, title, alt: title, zIndexOffset: 1000,
      icon: L.divIcon({className: '', iconSize: [34, 34], html: `<div class="plan-pin is-trial">${esc(text)}</div>`})})
      .bindPopup(popup, {minWidth: 230, className: 'plan-popup'})
      .on('drag', e => {
        const at = e.target.getLatLng();
        moved({latitude: at.lat, longitude: at.lng});
        if (due) return;
        due = true;
        requestAnimationFrame(() => { due = false; compute(); paintAreas(); paintRings(); figures(); });
      })
      .on('dragend', () => update()).addTo(pins);
  }

  // Every place that shows a range is filled again as the ports are typed.
  const rangeText = (key, km) => `<span class="plan-reach" data-reach="${key}">Range ${PLAN.km(km)}</span>`;
  function showReach(key, km) {
    document.querySelectorAll(`[data-reach="${key}"]`).forEach(e => { e.textContent = 'Range ' + PLAN.km(km); });
  }
  const portsBox = (id, action, key, value, min) => `<input type="number" class="inp plan-ports" id="${id}" min="${min}" max="255" step="1" value="${+value}" data-input="${action}Live" data-change="${action}" data-args="[${+key}]">`;

  const btn = (action, label, args = [], cls = 'btn-outline-secondary') =>
    `<button type="button" class="btn btn-sm ${cls} me-1 mb-1" data-click="${action}" data-args="${APP.args(...args)}">${esc(label)}</button>`;

  function areaPopup(id) {
    const a = showing().areas.find(x => x.barangay_id === id), need = portsNeeded(a);
    return `<b>${esc(a.name)}</b>, ${esc(a.city)}<br>${PLAN.pill(a.status)}<br>${PLAN.n(a.population)} residents`
      + `<br>${a.people_per_port ? PLAN.n(a.people_per_port) + ' people per port' : 'No port in reach'}`
      + `<br>Nearest: ${esc(a.nearest || 'none')} (${PLAN.km(a.nearest_km)})`
      + `<div class="mt-2">${btn('tryArea', `Try ${PLAN.count(need || 2, 'port')} here`, [id, need || 2], 'btn-green')}</div>`;
  }
  function stationPopup(s) {
    const c = sim.changed[s.station_id], ports = c?.ports ?? s.ports, id = +s.station_id;
    return `<b>${esc(s.name)}</b><br>${esc(s.city)} · ${PLAN.count(s.ports, 'port')} today
      <label class="lbl mt-2" for="p-ports">Ports in the trial</label>
      <div class="plan-row">${portsBox('p-ports', 'stationPorts', id, ports, 0)}${rangeText('s' + id, stationReach(s))}</div>
      <div class="mt-2">${c?.latitude === undefined ? btn('moveStation', 'Try moving it', [id]) : ''}${ports > 0 ? btn('closeStation', 'Try closing it', [id]) : ''}${c ? btn('undoStation', 'Undo', [id]) : ''}</div>`;
  }
  function trialPopup(a) {
    return `<b>${esc(trialName(a))}</b><br>Near ${esc(nearestArea(a).name)}. Drag the pin to move it.
      <label class="lbl mt-2" for="p-ports">Ports</label>
      <div class="plan-row">${portsBox('p-ports', 'trialPorts', a.id, a.ports, 1)}${rangeText('a' + a.id, trialReach(a))}</div>
      <div class="mt-2">${btn('removeTrial', 'Remove', [a.id])}</div>`;
  }

  /* ── Figures ────────────────────────────────────────────── */
  function figures() {
    const t = PLAN.totals(inCity(showing().areas)), b = PLAN.totals(inCity(base.areas));
    const trial = hasTrial() && view === 'trial';
    const sub = (text, was, same) => trial && !same ? `${text} (today: ${was})` : text;
    // With ranges that differ by station, no single distance is true.
    const where = trial && !sim.fixed ? 'in range' : `within ${within()}`;
    el('lead').textContent = t.gap
      ? `${PLAN.n(t.gap_pop)} people in ${PLAN.count(t.gap, 'area')} have no charger ${where}. That is ${PLAN.pct(t.gap_pop, t.population)}% of residents.`
      : `Every area has a charger ${where}.` + (t.thin ? ` ${PLAN.count(t.thin, 'area')} still ${t.thin === 1 ? 'has' : 'have'} too few ports.` : '');
    el('metrics').innerHTML =
        PLAN.metric('bi-people', 'Can reach a charger', PLAN.pct(t.reach_pop, t.population) + '%', sub(`${PLAN.n(t.reach_pop)} of ${PLAN.n(t.population)} residents`, PLAN.pct(b.reach_pop, b.population) + '%', t.reach_pop === b.reach_pop))
      + PLAN.metric('bi-geo-alt-slash', 'No charger nearby', t.gap, sub(`of ${t.areas} areas`, b.gap, t.gap === b.gap))
      + PLAN.metric('bi-exclamation-circle', 'Too few ports', t.thin, sub(`${PLAN.n(t.thin_pop)} residents`, b.thin, t.thin === b.thin))
      + PLAN.metric('bi-check-circle', 'Served', t.ok, sub(`${PLAN.n(t.ok_pop)} residents`, b.ok, t.ok === b.ok));
  }
  const worst = list => list.sort((a, b) => RANK[a.status] - RANK[b.status] || b.population - a.population);

  function needs() {
    const by = el('n-sort').value;
    const rows = worst(inCity(showing().areas).filter(a => a.status !== 'ok'));
    if (by === 'crowd') rows.sort((a, b) => (b.people_per_port ?? Infinity) - (a.people_per_port ?? Infinity) || b.population - a.population);
    el('priority').innerHTML = rows.length ? rows.slice(0, 8).map((a, i) => {
      const n = portsNeeded(a);
      return `<li><span class="plan-num">${i + 1}</span><div><h3>${esc(a.name)} <small>${esc(a.city)}</small></h3>
        <p>${PLAN.pill(a.status)}</p>
        <p>${PLAN.n(a.population)} residents. ${a.status === 'gap' ? `The nearest charger is ${PLAN.km(a.nearest_km)} away.` : `About ${PLAN.n(a.people_per_port)} people share each port.`}
          <b>Needs about ${PLAN.count(n, a.status === 'gap' ? 'port' : 'more port')}.</b></p>
        ${btn('tryArea', `Try ${PLAN.count(n, 'port')} here`, [a.barangay_id, n], 'btn-green')}${btn('focus', 'Show on map', [a.barangay_id])}</div></li>`;
    }).join('') + `<li><span></span><div>${rows.length > 8 ? btn('seeAll', `See all ${rows.length}`) : ''}
        <a class="btn btn-sm btn-outline-secondary mb-1" href="${esc(`${BASE}/admin/siting.php?` + new URLSearchParams(PLAN.values(FIELDS)))}">Find the best sites</a></div></li>`
      : '<li><span></span><div><p>No area needs more ports at this range. Try a shorter one to look closer.</p></div></li>';
  }

  function trialPanel() {
    const on = hasTrial(), n = sim.added.length, changed = model.stations.filter(s => sim.changed[s.station_id]);
    el('t-reset').hidden = el('t-view').hidden = !on;
    el('dl-trial').hidden = !on;
    el('t-view').querySelectorAll('button').forEach(b => {
      const mine = b.dataset.view === view;
      b.classList.toggle('active', mine); b.setAttribute('aria-pressed', String(mine));
    });
    if (!on) { el('t-list').innerHTML = '<li><span></span><div><p>No trial stations yet. Choose <b>Add a trial station</b> and click the map, or use a <b>Try</b> button in the list of areas.</p></div></li>'; el('t-sum').textContent = ''; return; }

    const helped = base.areas.map((b, i) => [b, now.areas[i]]);
    const better = inCity(helped.filter(([b, a]) => RANK[a.status] > RANK[b.status]).map(x => x[1]));
    const worse  = inCity(helped.filter(([b, a]) => RANK[a.status] < RANK[b.status]).map(x => x[1]));
    const names  = l => l.slice(0, 4).map(a => a.name).join(', ') + (l.length > 4 ? ` and ${l.length - 4} more` : '');
    el('t-sum').textContent = (better.length ? `${PLAN.count(better.length, 'area')} would be rated better: ${names(better)}.` : 'No area changes to a better rating yet.')
      + (worse.length ? ` ${PLAN.count(worse.length, 'area')} would be rated worse: ${names(worse)}.` : '');

    // What each item is worth on its own, with the rest of the trial in place.
    const reach = PLAN.totals(now.areas).reach_pop;
    const effect = key => {
      const d = reach - PLAN.totals(PLAN.rate(model.areas, trialStations(key), radius(), base.avg).areas).reach_pop;
      return d > 0 ? `Brings a charger to ${PLAN.n(d)} people.` : d < 0 ? `Leaves ${PLAN.n(-d)} people without a charger.` : 'Changes ports only; nobody gains or loses a nearby charger.';
    };
    el('t-list').innerHTML = sim.added.map(a => {
      const near = nearestArea(a);
      return `<li><span class="plan-num">${+a.id}</span><div><h3>Near ${esc(near.name)} <small>${esc(near.city)}</small></h3>
        <p>${effect('a' + a.id)}</p>
        <div class="plan-row"><label class="lbl m-0" for="tp-${+a.id}">Ports</label>${portsBox('tp-' + a.id, 'trialPorts', a.id, a.ports, 1)}${rangeText('a' + a.id, trialReach(a))}
        ${btn('showTrial', 'Show on map', [a.id])}${btn('removeTrial', 'Remove', [a.id])}
        <a class="btn btn-sm btn-outline-secondary mb-1" href="${esc(PLAN.addUrl({city: near.city, name: near.name, latitude: a.latitude.toFixed(6), longitude: a.longitude.toFixed(6), ports: a.ports}))}">Add for real</a></div></div></li>`;
    }).join('') + changed.map(s => {
      const c = sim.changed[s.station_id], bits = [];
      if (c.latitude !== undefined) bits.push(`Moved ${PLAN.km(PLAN.dist(s.latitude, s.longitude, c.latitude, c.longitude))}.`);
      if (c.ports === 0) bits.push('Closed.'); else if (c.ports !== undefined) bits.push(`${PLAN.count(c.ports, 'port')} instead of ${+s.ports}. Range ${PLAN.km(stationReach(s))}.`);
      return `<li><span class="plan-num"><i class="bi bi-pencil" aria-hidden="true"></i></span><div><h3>${esc(s.name)} <small>${esc(s.city)}</small></h3>
        <p>${bits.join(' ')} ${effect('s' + s.station_id)}</p>${btn('undoStation', 'Undo', [+s.station_id])}</div></li>`;
    }).join('');
    el('t-count').textContent = [n ? PLAN.count(n, 'trial station') : '', changed.length ? PLAN.count(changed.length, 'changed station') : ''].filter(Boolean).join(', ');
  }

  function cities() {
    el('bycity').innerHTML = [...new Set(model.areas.map(a => a.city))].filter(c => !el('c-city').value || c === el('c-city').value).map(city => {
      const c = PLAN.totals(showing().areas.filter(a => a.city === city));
      return `<div class="mb-3"><div class="d-flex justify-content-between flex-wrap" style="font-size:.9rem"><b>${esc(city)}</b><span>${PLAN.pct(c.reach_pop, c.population)}% of ${PLAN.n(c.population)} residents can reach a charger</span></div>
        <div class="plan-bar my-1" aria-hidden="true">${['ok', 'thin', 'gap'].filter(s => c[s + '_pop']).map(s => `<span style="width:${c[s + '_pop'] / c.population * 100}%;background:var(${PLAN.status[s].color})"></span>`).join('')}</div>
        <div style="font-size:.84rem;color:var(--muted)">${['ok', 'thin', 'gap'].map(s => `<span class="me-3">${PLAN.dot(s)}${PLAN.status[s].label}: ${PLAN.count(c[s], 'area')}</span>`).join('')}</div></div>`;
    }).join('');
  }

  function table() {
    if (!model) return;
    const all = inCity(showing().areas), t = PLAN.totals(all);
    const q = el('a-q').value.trim().toLowerCase(), was = el('a-status').value, by = el('a-sort').value;
    el('a-status').innerHTML = `<option value="">All (${t.areas})</option>` + Object.entries(PLAN.status).map(([k, s]) => `<option value="${k}">${s.label} (${+t[k]})</option>`).join('');
    el('a-status').value = was;
    const rows = worst(all.filter(a => (!was || a.status === was) && (!q || (a.name + ' ' + a.city).toLowerCase().includes(q))));
    // An area with no port in reach is worse than any ratio, so it sorts first.
    if (by === 'name') rows.sort((a, b) => a.name.localeCompare(b.name));
    else if (by) rows.sort((a, b) => (b[by] ?? Infinity) - (a[by] ?? Infinity) || b.population - a.population);
    el('a-count').textContent = PLAN.count(rows.length, 'area') + (hasTrial() && view === 'trial' ? ', with the trial applied' : '');
    el('a-tbl').innerHTML = rows.length ? rows.map(a => `<tr>
      <td><b>${esc(a.name)}</b><div style="font-size:.8rem;color:var(--muted)">${esc(a.city)}</div></td>
      <td>${PLAN.pill(a.status)}${view === 'trial' && a.was && a.was.status !== a.status ? `<div style="font-size:.8rem;color:var(--muted)">Today: ${esc(PLAN.status[a.was.status].label)}</div>` : ''}</td><td>${PLAN.n(a.population)}</td>
      <td>${PLAN.km(a.nearest_km)}<div style="font-size:.8rem;color:var(--muted)">${esc(a.nearest || '')}</div></td>
      <td>${+a.stations_in_reach}</td><td>${+a.ports_in_reach}</td><td>${a.people_per_port == null ? '—' : PLAN.n(a.people_per_port)}</td><td>${portsNeeded(a) || '—'}</td></tr>`).join('')
      : '<tr><td colspan="8" class="text-center py-4">No area matches. Clear the search or choose another rating.</td></tr>';
  }
  function others() {
    const s = model.others.reduce((n, o) => n + (+o.stations), 0);
    el('o-lead').textContent = `${PLAN.count(s, 'station')} ${s === 1 ? 'is' : 'are'} in ${PLAN.count(model.others.length, 'other city', 'other cities')}.`;
    el('o-tbl').innerHTML = model.others.map(o => `<tr><td>${esc(o.city)}</td><td>${+o.stations}</td><td>${+o.ports}</td></tr>`).join('');
  }

  const lists = () => { needs(); trialPanel(); cities(); table(); };
  /* Everything, after a change to the trial. */
  function update() {
    store(); compute();
    paintAreas(); paintRings(); paintStations(); figures(); lists();
  }

  /* While a port count is being typed: the map and totals follow, the lists
     wait so the box keeps the cursor. */
  function live() { view = 'trial'; store(); compute(); paintAreas(); paintRings(); figures(); }

  /* ── Placing ────────────────────────────────────────────── */
  function setPlacing(on) {
    placing = on && !!map;
    el('map').classList.toggle('is-placing', placing);
    el('t-add').setAttribute('aria-pressed', String(placing));
    el('t-add').classList.toggle('active', placing);
    el('t-hint').textContent = placing ? 'Click the map where the station would go. Press Esc to stop.' : HINT;
  }
  function add(latitude, longitude, ports) {
    if (sim.added.length >= 30) { APP.toast('A trial can hold 30 stations. Remove one first.', 'error'); return; }
    sim.added.push({id: sim.next++, latitude, longitude, ports});
    view = 'trial';
    update();
  }
  function place(at) { setPlacing(false); add(at.lat, at.lng, 4); }
  function change(id, to) {
    sim.changed[id] = {...sim.changed[id], ...to};
    const s = model.stations.find(x => x.station_id === id), c = sim.changed[id];
    if (c.ports === s.ports) delete c.ports;
    if (!Object.keys(c).length) delete sim.changed[id];
    return s;
  }
  function edit(id, to) {
    change(id, to);
    view = 'trial';
    map?.closePopup();
    update();
  }

  /* ── Range ──────────────────────────────────────────────── */
  const range = PLAN.range('c-slide', 'c-radius', settled => {
    if (!model) return;
    compute(); paintAreas(); paintRings(); figures();
    if (settled) { lists(); links(); }
  });
  function links() {
    PLAN.writeUrl(FIELDS);
    el('dl-areas').href = `${BASE}/api/siting.php?action=coverage_csv&` + new URLSearchParams(PLAN.values(FIELDS));
  }

  function download() {
    const lines = [['City', 'Area', 'Residents', 'Rating today', 'Rating in the trial', 'Nearest charger in the trial', 'Distance (km)', 'Residents per port today', 'Residents per port in the trial', 'Ports still needed']]
      .concat(worst(inCity(now.areas)).map(a => [a.city, a.name, a.population, PLAN.status[a.was.status].label, PLAN.status[a.status].label, a.nearest, a.nearest_km, a.was.people_per_port, a.people_per_port, portsNeeded(a)]))
      .concat([[], ['Trial changes', 'Near', 'Latitude', 'Longitude', 'Ports', 'Range (km)']])
      .concat(sim.added.map(a => [trialName(a), nearestArea(a).name, a.latitude.toFixed(6), a.longitude.toFixed(6), a.ports, trialReach(a).toFixed(2)]))
      .concat(model.stations.filter(s => sim.changed[s.station_id]).map(s => { const c = {...s, ...sim.changed[s.station_id]}; return [s.name, nearestArea(c).name, c.latitude.toFixed(6), c.longitude.toFixed(6), c.ports, c.ports ? stationReach(s).toFixed(2) : '']; }));
    PLAN.csv(`starqe_trial_${radius()}km.csv`, lines);
  }

  async function load() {
    const r = await APP.get(BASE + '/api/siting.php', {action: 'model'});
    if (!r.success) { el('lead').textContent = ''; APP.errorState({boxId: 'metrics'}, r.message, 'load'); return; }
    model = r.data;
    typical = PLAN.typical(model.stations);
    model.areas.forEach(a => { apart[a.barangay_id] = {}; model.areas.forEach(b => { apart[a.barangay_id][b.barangay_id] = PLAN.dist(a.latitude, a.longitude, b.latitude, b.longitude); }); });
    el('typical').textContent = PLAN.count(typical, 'port');
    restore();
    el('c-scale').checked = !sim.fixed;
    if (!map) setupMap();
    el('legend').innerHTML = PLAN.legend() + '<span><i style="background:#1d5fad"></i>Trial station and its range</span>';
    links(); others(); update(); fit();
  }
  const fit = () => PLAN.fit(inCity(model.areas));

  APP.on({
    load, table, needs, download,
    city() { links(); update(); fit(); },
    rings: paintRings,
    scale() { sim.fixed = !this.checked; map?.closePopup(); update(); },
    focus(id) { setPlacing(false); PLAN.focus(id); },
    seeAll() { el('a-q').value = ''; el('a-status').value = ''; el('a-sort').value = ''; table(); PLAN.openTab('areas'); },
    addTrial() { setPlacing(!placing); if (placing) el('map').scrollIntoView({block: 'nearest', behavior: 'instant'}); },
    tryArea(id, ports) { const a = model.areas.find(x => x.barangay_id === id); map?.closePopup(); add(a.latitude, a.longitude, ports); APP.toast(`Added a trial station with ${PLAN.count(ports, 'port')} in ${a.name}.`); },
    trialPorts(id) { const a = sim.added.find(x => x.id === id); a.ports = Math.max(1, wholePorts(this.value)); map?.closePopup(); update(); },
    trialPortsLive(id) {
      if (!(+this.value >= 1)) return;   // cleared, about to type a new figure
      const a = sim.added.find(x => x.id === id);
      a.ports = Math.max(1, wholePorts(this.value));
      live(); showReach('a' + id, trialReach(a));
    },
    stationPortsLive(id) {
      if (this.value === '') return;
      const s = change(id, {ports: wholePorts(this.value)});
      live(); showReach('s' + id, stationReach(s));
    },
    removeTrial(id) { map?.closePopup(); sim.added = sim.added.filter(a => a.id !== id); update(); },
    showTrial(id) { const a = sim.added.find(x => x.id === id); view = 'trial'; update(); el('map').scrollIntoView({block: 'nearest', behavior: 'instant'}); map?.setView([a.latitude, a.longitude], 14); },
    stationPorts(id) { edit(id, {ports: wholePorts(this.value)}); },
    closeStation(id) { edit(id, {ports: 0}); },
    // Dropped just beside where it stands, so the pin is easy to grab.
    moveStation(id) { const s = model.stations.find(x => x.station_id === id); edit(id, {latitude: s.latitude + .001, longitude: s.longitude + .001}); APP.toast('Drag the M pin to where the station would go.'); },
    undoStation(id) { map?.closePopup(); delete sim.changed[id]; update(); },
    setView(v) { view = v; map?.closePopup(); update(); },
    reset() { APP.confirm('Remove every trial station and change? The real stations are not affected.', () => { sim = {added: [], changed: {}, next: 1, fixed: sim.fixed}; map?.closePopup(); update(); }, 'Clear the trial', {ok: 'Clear trial', danger: true}); },
  });
  document.addEventListener('keydown', e => { if (e.key === 'Escape' && placing) setPlacing(false); });
  PLAN.readUrl(FIELDS);
  range.sync();
  PLAN.tabs(id => { if (id === 'overview') PLAN.resize(); });
  document.addEventListener('themechange', () => { if (model) { paintAreas(); lists(); } });
  load();
})();
