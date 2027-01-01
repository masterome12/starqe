/* ── Urban Planner ───────────────────────────────────────────
   One map and one set of settings for the whole page. The tab decides what
   the map shows: today, one of the compared plans, or the planner's own.

   Ratings are PLAN.rate() in planning.js and plans come from PLANSIM in
   plansim.js, so everything is answered in the browser. Nothing here changes
   a real station; the planner's own plan is kept in this browser. */
(function () {
  'use strict';

  const el     = id => document.getElementById(id);
  const esc    = v => APP.esc(v);
  const BASE   = APP.baseUrl;
  const FIELDS = {city: 'c-city', radius: 'c-radius', ports: 'c-ports', size: 'c-size', weight: 'c-weight'};
  const USER   = el('split').dataset.user;
  const KEY    = PLAN.trialKey(USER), OLD_KEY = 'starqe_siting_plan_' + USER;
  const RANK   = {gap: 0, thin: 1, ok: 2};
  const RUNS   = 100, MOST = 60;
  const WIDE   = ['sure', 'areas', 'method'];      // tabs without the map
  // Tabs of the two pages this one replaced, so old links still land.
  const MOVED  = {overview: 'today', others: 'areas', about: 'method', sites: 'compare', many: 'compare', left: 'areas'};

  let model = null, ground = null, typical = 1;
  let sim   = {added: [], changed: {}, never: [], next: 1, fixed: false};
  let tab   = 'today', view = 'plan';     // view: 'plan' or 'today', on My plan
  let base  = null, now = null;           // rated areas: today, and what is shown
  let world = null, race = [], other = null, picked = null;
  let placing = false, chart = null, address = null;

  const radius  = () => +el('c-radius').value;
  const size    = () => +el('c-size').value;
  const weight  = () => el('c-weight').value / 100;
  const within  = () => PLAN.km(radius());
  const cityIs  = a => !el('c-city').value || a.city === el('c-city').value;
  const inCity  = list => list.filter(cityIs);
  const areaOf  = id => model.areas.find(a => a.barangay_id === id);
  const stationOf = id => model.stations.find(s => s.station_id === id);
  const whole   = (v, min = 0) => Math.max(min, Math.min(255, Math.round(+v) || min));
  const nearest = p => PLAN.nearestArea(model.areas, p);
  const btn     = (...a) => PLAN.btn(...a);
  const pct     = v => +(v * 100).toFixed(1) + '%';
  const hasMine = () => sim.added.length > 0 || Object.keys(sim.changed).length > 0;
  const options = () => ({budget: Math.max(+el('c-ports').value, size()), size: size(), weight: weight(), never: new Set(sim.never)});

  /* ── A trial: stations added, and changes to real ones ──── */
  const reach = (ports, usual) => sim.fixed ? radius() : PLAN.reach(radius(), ports, usual);
  const addedReach   = a => reach(a.ports, typical);
  const changedReach = (t, s) => reach(t.changed[s.station_id]?.ports ?? s.ports, s.ports);
  const nameOf = a => `New station ${a.id}`;

  function stationsWith(t, without) {
    return model.stations.map(s => without === 's' + s.station_id ? s : {...s, ...t.changed[s.station_id], reach: changedReach(t, s)})
      .concat(t.added.filter(a => 'a' + a.id !== without).map(a => ({...a, name: nameOf(a), reach: addedReach(a)})))
      // A station with no ports is closed, so it is not in reach of anyone.
      .filter(s => s.ports > 0);
  }
  // Judged against today's average. Its own would rise with every port added
  // and mark untouched areas down for it.
  const rated = (t, without) => PLAN.rate(model.areas, stationsWith(t, without), radius(), base.avg);
  // A compared plan in the same form, numbered in the order to build.
  function trialOf(result) {
    const first = s => result.steps.findIndex(x => s.area !== undefined ? x.area === s.area : x.station === s.station);
    const t = {added: [], changed: {}};
    [...result.sites].sort((a, b) => first(a) - first(b)).forEach(s => {
      if (s.area === undefined) { t.changed[model.stations[s.station].station_id] = {ports: s.ports}; return; }
      const a = model.areas[s.area];
      t.added.push({id: t.added.length + 1, latitude: a.latitude, longitude: a.longitude, ports: s.ports});
    });
    return t;
  }
  const chosen = () => race.find(r => r.plan.id === picked) || race[0];
  /* What the page shows, or null for today. */
  function shown() {
    const which = tab === 'areas' ? el('a-show').value : tab === 'compare' ? 'pick' : tab === 'mine' && view === 'plan' ? 'mine' : '';
    if (which === 'mine') return hasMine() ? sim : null;
    return which === 'pick' && race.length ? trialOf(chosen()) : null;
  }
  function figuresOf(list) {
    const t = PLAN.totals(inCity(list));
    t.near = t.population ? t.reach_pop / t.population : 0;
    t.enough = t.population ? t.ok_pop / t.population : 0;
    t.score = PLANSIM.score(t, weight());
    return t;
  }

  /* ── Keeping the plan ───────────────────────────────────── */
  function store() {
    try { hasMine() || sim.never.length || sim.fixed ? localStorage.setItem(KEY, JSON.stringify(sim)) : localStorage.removeItem(KEY); } catch (_) {}
  }
  function restore() {
    const read = key => { try { return JSON.parse(localStorage.getItem(key)); } catch (_) { return null; } };
    const ok = p => p && isFinite(p.latitude) && isFinite(p.longitude);
    const s = read(KEY), old = read(OLD_KEY);
    if (s && Array.isArray(s.added)) {
      sim.fixed = !!s.fixed;
      sim.added = s.added.filter(ok).map(a => ({id: +a.id, latitude: +a.latitude, longitude: +a.longitude, ports: whole(a.ports, 1)}));
      sim.never = (Array.isArray(s.never) ? s.never : []).map(Number).filter(areaOf);
      // A station deleted since then has nothing left to change.
      for (const st of model.stations) {
        const c = s.changed?.[st.station_id];
        if (!c) continue;
        const o = {};
        if (c.ports !== undefined) o.ports = whole(c.ports);
        if (ok(c)) { o.latitude = +c.latitude; o.longitude = +c.longitude; }
        if (Object.keys(o).length) sim.changed[st.station_id] = o;
      }
    }
    sim.next = Math.max(0, ...sim.added.map(a => a.id)) + 1;
    if (!old) return;
    // The Siting Optimiser kept its own plan. Its sites join this one, once.
    if (Array.isArray(old.never)) sim.never = [...new Set(sim.never.concat(old.never.map(Number).filter(areaOf)))];
    if (Array.isArray(old.mine)) old.mine.filter(ok).forEach(m => {
      if (sim.added.length >= MOST || sim.added.some(a => PLAN.dist(a.latitude, a.longitude, +m.latitude, +m.longitude) < .01)) return;
      sim.added.push({id: sim.next++, latitude: +m.latitude, longitude: +m.longitude, ports: whole(m.ports, 1)});
    });
    store();
    try { localStorage.removeItem(OLD_KEY); } catch (_) {}
  }

  /* ── Working it out ─────────────────────────────────────── */
  function rate() {
    base = PLAN.rate(model.areas, model.stations, radius());
    const t = shown();
    now = t ? rated(t) : base;
    now.areas.forEach((a, i) => { a.was = base.areas[i]; });
  }
  function solve() {
    const at = {city: el('c-city').value, radius: radius(), typical}, o = options();
    world = PLANSIM.world(ground, {...at, fixed: sim.fixed});
    race  = PLANSIM.race(world, o);
    // The same finished plans, if the assumption about range is wrong.
    const flip = PLANSIM.world(ground, {...at, fixed: !sim.fixed});
    other = race.map(r => ({plan: r.plan, end: PLANSIM.judge(flip, r.sites)})).map(r => ({...r, score: PLANSIM.score(r.end, o.weight)}));
  }

  /* The fewest ports a station at the centre of this area would need for the
     area to stop rating as short. More ports also draw in more people, so
     each size is tried in turn. Nothing else's share changes. */
  function portsNeeded(a) {
    if (a.status === 'ok') return 0;
    const km = ground.areaKm[model.areas.findIndex(x => x.barangay_id === a.barangay_id)], short = base.avg / 2 - a.share;
    for (let ports = 1; ports < 255; ports++) {
      const far = addedReach({ports});
      const people = model.areas.reduce((n, b, i) => n + (km[i] <= far ? b.population : 0), 0);
      if (ports / people >= short) return ports;
    }
    return 255;
  }

  /* ── Map ────────────────────────────────────────────────── */
  let map = null, under = null, dots = null, pins = null, marks = {};

  function setupMap() {
    map = PLAN.openMap('map');
    if (!map) return;
    under = L.layerGroup().addTo(map);
    const areas = L.layerGroup().addTo(map);
    dots = L.layerGroup().addTo(map);
    pins = L.layerGroup().addTo(map);
    // While placing, a click on a circle is a place on the map too.
    PLAN.areaCircles(model.areas, areas, areaPopup, (a, e) => { if (placing) { marks[a.barangay_id].closePopup(); place(e.latlng); } }, marks);
    PLAN.marks = marks;
    map.on('click', e => { if (placing) place(e.latlng); });
  }
  function paintAreas() {
    if (!map) return;
    const colours = PLAN.colours();
    now.areas.forEach(a => {
      const on = cityIs(a), never = sim.never.includes(a.barangay_id);
      marks[a.barangay_id].setStyle({fillColor: colours[a.status], fillOpacity: on ? .8 : .2, opacity: on ? 1 : .3,
        color: never ? '#111' : '#fff', weight: never ? 2.5 : 1.5, dashArray: never ? '4 4' : null});
    });
  }
  function paintRings(t) {
    if (!map) return;
    under.clearLayers();
    const ring = (p, km, colour, faint) => PLAN.ring(p, km, colour, faint).addTo(under);
    if (el('c-rings').checked) (t ? stationsWith(t) : model.stations).forEach(s => ring(s, s.reach ?? radius(), '#12345c', true));
    if (!t) return;
    t.added.forEach(a => ring(a, addedReach(a), '#1d5fad'));
    model.stations.forEach(s => { const c = t.changed[s.station_id]; if (c && c.ports !== 0) ring({...s, ...c}, changedReach(t, s), '#1d5fad'); });
  }
  function paintStations(t) {
    if (!map) return;
    dots.clearLayers(); pins.clearLayers();
    model.stations.forEach(s => {
      const c = t?.changed[s.station_id], popup = () => stationPopup(s);
      if (c?.latitude !== undefined) {
        pin({...s, ...c}, 'M', `${s.name}, moved in your plan`, popup, p => Object.assign(sim.changed[s.station_id], p));
        L.circleMarker([s.latitude, s.longitude], {radius: 4, color: '#12345c', weight: 1, fill: false, interactive: false}).addTo(dots);
        return;
      }
      L.circleMarker([s.latitude, s.longitude], {radius: c ? 7 : 5, color: c ? '#1d5fad' : '#fff', weight: c ? 2.5 : 1, fillColor: c?.ports === 0 ? '#fff' : '#12345c', fillOpacity: 1})
        .bindPopup(popup, PLAN.popup).on('click', e => { if (placing) { map.closePopup(); place(e.latlng); } }).addTo(dots);
    });
    t?.added.forEach(a => pin(a, tab === 'compare' ? a.id : '+' + a.ports, `${nameOf(a)}, ${PLAN.count(a.ports, 'port')}`, () => pinPopup(a),
      t === sim ? p => Object.assign(a, p) : null));
  }
  // moved: how to keep the new position. Without it the pin stays put.
  function pin(p, text, title, popup, moved) {
    let due = false;
    const m = L.marker([p.latitude, p.longitude], {draggable: !!moved, title: title + (moved ? '. Drag to move.' : ''), alt: title, zIndexOffset: 1000,
      icon: L.divIcon({className: '', iconSize: [34, 34], html: `<div class="plan-pin is-trial">${esc(text)}</div>`})})
      .bindPopup(popup, PLAN.popup).addTo(pins);
    if (moved) m.on('drag', () => {
      const at = m.getLatLng();
      moved({latitude: at.lat, longitude: at.lng});
      if (due) return;
      due = true;
      requestAnimationFrame(() => { due = false; live(); });
    }).on('dragend', () => update());
  }

  // Every place that shows a range is filled again as the ports are typed.
  const rangeText = (key, km) => `<span class="plan-reach" data-reach="${key}">Range ${PLAN.km(km)}</span>`;
  function showReach(key, km) {
    document.querySelectorAll(`[data-reach="${key}"]`).forEach(e => { e.textContent = 'Range ' + PLAN.km(km); });
  }
  const portsBox = (id, action, key, value, min) => `<input type="number" class="inp plan-ports" id="${id}" min="${min}" max="255" step="1" value="${+value}" data-input="${action}Live" data-change="${action}" data-args="[${+key}]">`;

  function areaPopup(id) {
    const a = now.areas.find(x => x.barangay_id === id), need = portsNeeded(a), never = sim.never.includes(id);
    return `<b>${esc(a.name)}</b>, ${esc(a.city)}<br>${PLAN.pill(a.status)}${a.was.status !== a.status ? `<br>Today: ${esc(PLAN.status[a.was.status].label)}` : ''}`
      + `<br>${PLAN.n(a.population)} residents<br>${a.people_per_port ? PLAN.n(a.people_per_port) + ' people per port' : 'No port in reach'}`
      + `<br>Nearest: ${esc(a.nearest || 'none')} (${PLAN.km(a.nearest_km)})`
      + `<div class="mt-2">${btn('tryArea', `Add ${PLAN.count(need || size(), 'port')} to my plan`, [id, need || size()], 'btn-green')}${never ? btn('allow', 'Allow building here', [id]) : btn('ruleOut', 'Never build here', [id])}</div>`;
  }
  function stationPopup(s) {
    const t = shown() || {changed: {}}, c = t.changed[s.station_id], id = +s.station_id;
    const head = `<b>${esc(s.name)}</b><br>${esc(s.city)} · ${PLAN.count(s.ports, 'port')} today`;
    if (tab === 'compare' && c) return `${head}<br>This plan makes it ${PLAN.count(c.ports, 'port')}, range ${PLAN.km(changedReach(t, s))}.`;
    const mine = sim.changed[id], ports = mine?.ports ?? s.ports;
    return `${head}<label class="lbl mt-2" for="p-ports">Ports in my plan</label>
      <div class="plan-row">${portsBox('p-ports', 'stationPorts', id, ports, 0)}${rangeText('s' + id, changedReach(sim, s))}</div>
      <div class="mt-2">${mine?.latitude === undefined ? btn('moveStation', 'Try moving it', [id]) : ''}${ports > 0 ? btn('closeStation', 'Try closing it', [id]) : ''}${mine ? btn('undoStation', 'Undo', [id]) : ''}</div>`;
  }
  function pinPopup(a) {
    const near = esc(nearest(a).name);
    if (tab !== 'mine') return `<b>${esc(nameOf(a))}</b><br>${near}. ${PLAN.count(a.ports, 'port')}, range ${PLAN.km(addedReach(a))}.<div class="mt-2">${btn('usePlan', 'Use this plan to edit it', [chosen().plan.id], 'btn-green')}</div>`;
    return `<b>${esc(nameOf(a))}</b><br>Near ${near}. Drag the pin to move it.
      <label class="lbl mt-2" for="p-ports">Ports</label>
      <div class="plan-row">${portsBox('p-ports', 'addedPorts', a.id, a.ports, 1)}${rangeText('a' + a.id, addedReach(a))}</div>
      <div class="mt-2">${btn('removeAdded', 'Remove', [a.id])}</div>`;
  }

  /* ── Headline ───────────────────────────────────────────── */
  const levelWith = (a, b) => Math.abs(a.score - b.score) < 1;
  function verdict() {
    const [best, next] = race, start = best.start;
    if (!best.spent) return 'There is nowhere left to build. Allow an area again.';
    const change = m => `${pct(best.end[m])} of residents (today ${pct(start[m])})`;
    const level = race.slice(1).filter(r => levelWith(best, r)).map(r => r.plan.name);
    return `Best plan tested: ${best.plan.name}. It scores ${best.score.toFixed(1)} of 100, with a charger nearby for ${change('near')} and enough ports for ${change('enough')}.`
      + (level.length ? ` Nearly level: ${level.join(', ')}.` : next ? ` Next is ${next.plan.name}, at ${next.score.toFixed(1)}.` : '');
  }
  function caveat() {
    if (!race[0]?.spent) return '';
    const rule = `If stations with more ports ${sim.fixed ? 'did' : 'did not'} reach farther`;
    const [best] = other, top = other.reduce((a, b) => PLANSIM.compare(b.end, a.end, weight()) > 0 ? b : a);
    if (top === best) return `${rule}, this plan would still come first, at ${best.score.toFixed(1)}.`;
    return `${rule}, this plan would drop to ${best.score.toFixed(1)} and ${top.plan.name} would come first, at ${top.score.toFixed(1)}.`.replace('drop to', best.score < race[0].score ? 'drop to' : 'score');
  }
  function figures() {
    const t = figuresOf(now.areas), b = figuresOf(base.areas), plan = now !== base;
    const was = (text, old) => plan ? `today: ${old}` : text;
    const lead = {
      compare: () => race.length ? verdict() : '',
      mine: () => !hasMine() ? 'Your plan is empty. Load one from Compare plans, or add a station.'
        : view === 'today' ? 'This is today, without your plan.'
        : `Your plan scores ${t.score.toFixed(1)} of 100 (today ${b.score.toFixed(1)}).`,
      sure: () => el('lead').textContent,   // filled by the simulation
      method: () => 'How the page works out its answers, and what they leave out.',
    }[tab];
    el('lead').textContent = lead ? lead() : t.gap
      ? `${PLAN.n(t.gap_pop)} people in ${PLAN.count(t.gap, 'area')} have no charger ${plan && !sim.fixed ? 'in range' : 'within ' + within()}. That is ${PLAN.pct(t.gap_pop, t.population)}% of residents.`
      : `Every area has a charger ${plan && !sim.fixed ? 'in range' : 'within ' + within()}.` + (t.thin ? ` ${PLAN.count(t.thin, 'area')} still ${t.thin === 1 ? 'has' : 'have'} too few ports.` : '');
    el('sub').textContent = (tab === 'compare' ? caveat() + ' ' : '') + 'Population is the 2020 census, and distances are straight lines. Check each site before making a spending decision.';
    el('metrics').hidden = tab === 'sure' || tab === 'method';
    el('metrics').innerHTML =
        PLAN.metric('bi-people', 'Charger nearby', pct(t.near), was(`${PLAN.n(t.reach_pop)} of ${PLAN.n(t.population)} residents`, pct(b.near)))
      + PLAN.metric('bi-check-circle', 'Enough ports', pct(t.enough), was(`${PLAN.n(t.ok_pop)} residents`, pct(b.enough)))
      + PLAN.metric('bi-geo-alt-slash', 'Areas with no charger', t.gap, was(`of ${t.areas} areas`, b.gap))
      + PLAN.metric('bi-bar-chart', 'Score', t.score.toFixed(1), was('of 100', b.score.toFixed(1)));
    el('m-title').textContent = {compare: race.length ? chosen().plan.name : '', mine: plan ? 'My plan' : 'Today'}[tab] ?? 'Today';
  }

  /* ── Today ──────────────────────────────────────────────── */
  const worst = list => list.sort((a, b) => RANK[a.status] - RANK[b.status] || b.population - a.population);
  function needs() {
    const rows = worst(inCity(base.areas).filter(a => a.status !== 'ok'));
    if (el('n-sort').value === 'crowd') rows.sort((a, b) => (b.people_per_port ?? Infinity) - (a.people_per_port ?? Infinity) || b.population - a.population);
    el('priority').innerHTML = rows.length ? rows.slice(0, 8).map((a, i) => {
      const n = portsNeeded(a);
      return `<li><span class="plan-num">${i + 1}</span><div><h3>${esc(a.name)} <small>${esc(a.city)}</small></h3>
        <p>${PLAN.pill(a.status)}</p>
        <p>${PLAN.n(a.population)} residents. ${a.status === 'gap' ? `The nearest charger is ${PLAN.km(a.nearest_km)} away.` : `About ${PLAN.n(a.people_per_port)} people share each port.`}
          <b>Needs about ${PLAN.count(n, a.status === 'gap' ? 'port' : 'more port')}.</b></p>
        ${btn('tryArea', `Add ${PLAN.count(n, 'port')} to my plan`, [a.barangay_id, n])}${btn('focus', 'Show on map', [a.barangay_id])}</div></li>`;
    }).join('') + `<li><span></span><div>${btn('openTab', 'Find the best plan', ['compare'], 'btn-green')}${rows.length > 8 ? btn('seeAll', `See all ${rows.length}`) : ''}</div></li>`
      : '<li><span></span><div><p>No area needs more ports at this distance. Try a shorter one to look closer.</p></div></li>';
  }
  function cities() {
    el('bycity').innerHTML = [...new Set(inCity(model.areas).map(a => a.city))].map(city => {
      const c = PLAN.totals(base.areas.filter(a => a.city === city));
      return `<div class="mb-3"><div class="d-flex justify-content-between flex-wrap" style="font-size:.9rem"><b>${esc(city)}</b><span>${PLAN.pct(c.reach_pop, c.population)}% of ${PLAN.n(c.population)} residents have a charger nearby</span></div>
        <div class="plan-bar my-1" aria-hidden="true">${['ok', 'thin', 'gap'].filter(s => c[s + '_pop']).map(s => `<span style="width:${c[s + '_pop'] / c.population * 100}%;background:var(${PLAN.status[s].color})"></span>`).join('')}</div>
        <div class="plan-soft">${['ok', 'thin', 'gap'].map(s => `<span class="me-3">${PLAN.dot(s)}${PLAN.status[s].label}: ${PLAN.count(c[s], 'area')}</span>`).join('')}</div></div>`;
    }).join('');
  }

  /* ── Compare plans ──────────────────────────────────────── */
  const siteName = s => s.area !== undefined ? model.areas[s.area].name : model.stations[s.station].name;
  function what(r) {
    const fresh = r.sites.filter(s => s.area !== undefined), grown = r.sites.filter(s => s.station !== undefined);
    return [fresh.length ? PLAN.count(fresh.length, 'new station') : '', grown.length ? PLAN.count(grown.length, 'bigger station') : ''].filter(Boolean).join(' and ') || 'Nothing to build';
  }
  const meter = (label, m, old) => `<div class="plan-meter"><span>${label}</span><div class="plan-bar" aria-hidden="true"><span style="width:${m * 100}%"></span><i style="left:${old * 100}%"></i></div><b>${pct(m)}</b></div>`;
  function compare() {
    el('r-budget').textContent = `${PLAN.count(race[0].spent, 'port')} each`;
    const towns = [...new Set(inCity(model.areas).map(a => a.city))];
    el('race').innerHTML = race.map((r, i) => {
      const on = r === chosen(), after = rated(trialOf(r)).areas;
      const split = towns.length < 2 ? '' : `<p class="plan-soft">Charger nearby: ${towns.map(c => { const t = PLAN.totals(after.filter(a => a.city === c)); return `${esc(c)} ${PLAN.pct(t.reach_pop, t.population)}%`; }).join(', ')}</p>`;
      return `<li class="${on ? 'is-on' : ''}"><span class="plan-num">${i + 1}</span><div>
        <h3>${esc(r.plan.name)} <small>Score ${r.score.toFixed(1)}</small></h3>
        ${meter('Charger nearby', r.end.near, r.start.near)}${meter('Enough ports', r.end.enough, r.start.enough)}
        <p class="mt-1">${what(r)}. ${esc(r.plan.how)}</p>${split}
        ${on ? '<span class="plan-reach">On the map</span>' : btn('pick', 'Show on map', [r.plan.id])}${btn('usePlan', 'Use this plan', [r.plan.id], on ? 'btn-green' : undefined)}</div></li>`;
    }).join('');
    const never = sim.never.map(areaOf).filter(cityIs);
    el('never').hidden = !never.length;
    el('never').innerHTML = never.length ? '<b>Ruled out:</b> ' + never.map(a => `${esc(a.name)} ${btn('allow', 'Allow', [a.barangay_id])}`).join(' ') : '';
    growth();
  }
  function growth() {
    const r = chosen(), marks = [r.start, ...r.steps.map(s => s.after)], points = marks.map(m => PLANSIM.score(m, weight()));
    const gain = points[points.length - 1] - points[0], knee = points.findIndex(p => p - points[0] >= gain * .8 - 1e-9);
    el('g-title').textContent = `What each step adds: ${r.plan.name}`;
    el('g-note').textContent = gain < .05 ? 'These ports do not raise the score.'
      : knee < points.length - 1 ? `The first ${PLAN.count(knee * size(), 'port')} give most of the gain. The other ${(r.steps.length - knee) * size()} add ${(points[points.length - 1] - points[knee]).toFixed(1)} points.`
      : 'Every step is still adding to the score, so more ports would probably help.';
    el('g-list').innerHTML = r.steps.map(s => `<li>${s.area !== undefined ? 'Build in' : 'Add ports at'} <b>${esc(siteName(s))}</b>: ${pct(s.after.near)} nearby, ${pct(s.after.enough)} enough ports</li>`).join('');
    chart?.destroy(); chart = null;
    if (typeof Chart === 'undefined' || !el('growth').offsetParent) return;
    Chart.defaults.color = APP.css('--muted');
    const line = (label, key, colour, dash) => ({label, data: marks.map(m => +(m[key] * 100).toFixed(1)), borderColor: APP.css(colour), backgroundColor: APP.css(colour), borderDash: dash, borderWidth: 2.5, pointRadius: 2.5, stepped: false});
    chart = new Chart(el('growth'), {type: 'line', data: {labels: marks.map((_, i) => i * size()), datasets: [line('Charger nearby', 'near', '--blue', []), line('Enough ports', 'enough', '--status-available', [6, 4])]},
      options: {responsive: true, maintainAspectRatio: false, animation: false, interaction: {mode: 'index', intersect: false},
        plugins: {legend: {position: 'top', labels: {usePointStyle: false, boxHeight: 2}}, tooltip: {callbacks: {title: i => i[0].dataIndex ? `${i[0].label} ports: ${siteName(r.steps[i[0].dataIndex - 1])}` : 'Today', label: i => `${i.dataset.label}: ${i.raw}%`}}},
        scales: {x: {title: {display: true, text: 'Ports added'}, grid: {display: false}}, y: {min: 0, max: 100, grid: {color: APP.css('--border')}, ticks: {callback: v => v + '%'}}}}});
  }

  /* ── My plan ────────────────────────────────────────────── */
  function minePanel() {
    const on = hasMine(), changed = model.stations.filter(s => sim.changed[s.station_id]);
    el('t-reset').hidden = !on; el('dl-mine').hidden = !on;
    if (!on) {
      el('versus').textContent = el('t-sum').textContent = el('t-count').textContent = '';
      el('t-list').innerHTML = `<li><span></span><div><p>Load a plan to start from, or choose <b>Add a station</b> and click the map. Click a real station to try more ports, moving it or closing it.</p>${btn('usePlan', `Start from: ${race[0].plan.name}`, [race[0].plan.id], 'btn-green')}</div></li>`;
      return;
    }
    const all = rated(sim).areas, t = figuresOf(all), extra = sim.added.reduce((n, a) => n + a.ports, 0) + changed.reduce((n, s) => n + ((sim.changed[s.station_id].ports ?? s.ports) - s.ports), 0);
    const best = race[0], d = t.score - best.score;
    el('versus').textContent = (Math.abs(d) < .05 ? `Level with the best plan tested` : `${Math.abs(d).toFixed(1)} points ${d > 0 ? 'above' : 'below'} the best plan tested`)
      + `. Yours adds ${PLAN.count(extra, 'port')}; that one adds ${best.spent}.`;

    const moves = base.areas.map((b, i) => [b, all[i]]);
    const better = inCity(moves.filter(([b, a]) => RANK[a.status] > RANK[b.status]).map(x => x[1]));
    const worse  = inCity(moves.filter(([b, a]) => RANK[a.status] < RANK[b.status]).map(x => x[1]));
    const names  = l => l.slice(0, 4).map(a => a.name).join(', ') + (l.length > 4 ? ` and ${l.length - 4} more` : '');
    el('t-sum').textContent = (better.length ? `${PLAN.count(better.length, 'area')} would be rated better: ${names(better)}.` : 'No area changes to a better rating yet.')
      + (worse.length ? ` ${PLAN.count(worse.length, 'area')} would be rated worse: ${names(worse)}.` : '');

    // What each item is worth on its own, with the rest of the plan in place.
    const effect = key => {
      const w = figuresOf(rated(sim, key).areas), n = t.reach_pop - w.reach_pop, p = t.score - w.score;
      const who = n > 0 ? `Brings a charger to ${PLAN.n(n)} people.` : n < 0 ? `Leaves ${PLAN.n(-n)} people without a charger.` : 'Nobody gains or loses a nearby charger.';
      return `${who} Worth ${p > 0 ? '+' : ''}${(Math.abs(p) < .05 ? 0 : p).toFixed(1)} points.`;
    };
    el('t-list').innerHTML = sim.added.map(a => {
      const near = nearest(a);
      return `<li><span class="plan-num">${+a.id}</span><div><h3>Near ${esc(near.name)} <small>${esc(near.city)}</small></h3>
        <p>${effect('a' + a.id)}</p>
        <div class="plan-row"><label class="lbl m-0" for="tp-${+a.id}">Ports</label>${portsBox('tp-' + a.id, 'addedPorts', a.id, a.ports, 1)}${rangeText('a' + a.id, addedReach(a))}
        ${btn('showAdded', 'Show on map', [a.id])}${btn('removeAdded', 'Remove', [a.id])}
        <a class="btn btn-sm btn-outline-secondary mb-1" href="${esc(PLAN.addUrl({city: near.city, name: near.name, latitude: a.latitude.toFixed(6), longitude: a.longitude.toFixed(6), ports: a.ports}))}">Add for real</a></div></div></li>`;
    }).join('') + changed.map(s => {
      const c = sim.changed[s.station_id], bits = [];
      if (c.latitude !== undefined) bits.push(`Moved ${PLAN.km(PLAN.dist(s.latitude, s.longitude, c.latitude, c.longitude))}.`);
      if (c.ports === 0) bits.push('Closed.'); else if (c.ports !== undefined) bits.push(`${PLAN.count(c.ports, 'port')} instead of ${+s.ports}. Range ${PLAN.km(changedReach(sim, s))}.`);
      return `<li><span class="plan-num"><i class="bi bi-pencil" aria-hidden="true"></i></span><div><h3>${esc(s.name)} <small>${esc(s.city)}</small></h3>
        <p>${bits.join(' ')} ${effect('s' + s.station_id)}</p>${btn('undoStation', 'Undo', [+s.station_id])}</div></li>`;
    }).join('');
    el('t-count').textContent = [sim.added.length ? PLAN.count(sim.added.length, 'new station') : '', changed.length ? PLAN.count(changed.length, 'changed station') : ''].filter(Boolean).join(', ');
  }

  /* ── How sure is this? ──────────────────────────────────── */
  let sureKey = '', sureRun = 0, strong = [];
  const spread = () => +el('u-spread').value;
  function sure() {
    const key = JSON.stringify([PLAN.values(FIELDS), sim.fixed, sim.never, spread()]);
    if (key === sureKey) return;
    sureKey = key;
    const run = ++sureRun, results = race, w = world, o = options(), rand = PLANSIM.random(20261228), done = [];
    el('u-plans').innerHTML = el('u-sites').innerHTML = '';
    el('u-use').hidden = true;
    (function more() {
      if (run !== sureRun) return;     // the settings changed meanwhile
      const until = performance.now() + 30;
      while (done.length < RUNS && performance.now() < until) done.push(PLANSIM.trialRun(w, results, o, spread(), rand));
      if (done.length < RUNS) {
        if (tab === 'sure') el('lead').textContent = `Running the simulation: ${done.length} of ${RUNS}…`;
        setTimeout(more);
        return;
      }
      sureResults(results, done);
    })();
  }
  function sureResults(results, done) {
    const rows = results.map((r, i) => {
      const scores = done.map(d => d.scores[i]).sort((a, b) => a - b);
      return {name: r.plan.name, wins: done.filter(d => d.first === i).length, mean: scores.reduce((a, b) => a + b, 0) / RUNS, low: scores[Math.floor(RUNS * .1)], high: scores[Math.floor(RUNS * .9)]};
    });
    const top = [...rows].sort((a, b) => b.wins - a.wins)[0], first = rows[0];
    sureLead = top === first
      ? `${first.name} came first in ${first.wins} of ${RUNS} runs. ` + (first.wins >= 80 ? 'That is a dependable result.' : first.wins >= 50 ? 'It is the likely best, but not a certain one.' : 'No plan wins most of the time, so choose on cost and practicality too.')
      : `${first.name} scores best with today's figures, but ${top.name} came first more often when they varied: ${top.wins} of ${RUNS} runs against ${first.wins}. `
        + (top.mean > first.mean + 1 ? `Its average is also ${(top.mean - first.mean).toFixed(1)} points higher, so it is the safer choice.` : 'Treat the two as close.');
    if (tab === 'sure') el('lead').textContent = sureLead;
    el('u-plans').innerHTML = [...rows].sort((a, b) => b.wins - a.wins || b.mean - a.mean).map(r => `<tr><td><b>${esc(r.name)}</b></td>
      <td><div class="plan-meter"><div class="plan-bar" aria-hidden="true"><span style="width:${r.wins / RUNS * 100}%"></span></div><b>${r.wins}%</b></div></td><td>${r.mean.toFixed(1)}</td><td>${r.low.toFixed(1)} to ${r.high.toFixed(1)}</td></tr>`).join('');

    const seen = new Map();
    done.forEach(d => d.sites.forEach(s => {
      const k = s.area !== undefined ? 'a' + s.area : 's' + s.station, x = seen.get(k) || {...s, runs: 0, ports: 0};
      x.runs++; x.ports += s.ports; seen.set(k, x);
    }));
    const sites = [...seen.values()].map(s => ({...s, ports: Math.round(s.ports / s.runs)})).sort((a, b) => b.runs - a.runs);
    strong = sites.filter(s => s.runs >= RUNS * .75);
    el('u-use').hidden = !strong.length;
    el('u-note').textContent = `Each run chooses its sites afresh with the leading method, ${first.name}.`;
    const word = n => n >= RUNS * .75 ? ['Strong', 'pill-available'] : n >= RUNS * .5 ? ['Fair', 'pill-busy'] : ['Depends', 'pill-full'];
    el('u-sites').innerHTML = sites.filter(s => s.runs >= RUNS * .2).slice(0, 16).map(s => {
      const [text, pill] = word(s.runs), place = s.area !== undefined ? model.areas[s.area] : model.stations[s.station];
      return `<tr><td><b>${esc(place.name)}</b><div class="plan-soft">${esc(place.city)} · ${s.area !== undefined ? 'new station' : 'add ports'}</div></td><td>${Math.round(s.runs / RUNS * 100)}% of runs</td><td><span class="pill pill-plain ${pill}">${text}</span></td></tr>`;
    }).join('') || '<tr><td colspan="3" class="text-center py-4">No site was chosen in more than a fifth of the runs.</td></tr>';
  }
  let sureLead = '';

  /* ── All areas ──────────────────────────────────────────── */
  function areaChoices() {
    const was = el('a-show').value;
    el('a-show').innerHTML = `<option value="">Today</option><option value="pick">With: ${esc(chosen().plan.name)}</option>` + (hasMine() ? '<option value="mine">With my plan</option>' : '');
    el('a-show').value = was === 'mine' && !hasMine() ? '' : was;
  }
  function table() {
    if (!model) return;
    const all = inCity(now.areas), t = PLAN.totals(all);
    const q = el('a-q').value.trim().toLowerCase(), was = el('a-status').value, by = el('a-sort').value;
    el('a-status').innerHTML = `<option value="">All (${t.areas})</option>` + Object.entries(PLAN.status).map(([k, s]) => `<option value="${k}">${s.label} (${+t[k]})</option>`).join('');
    el('a-status').value = was;
    const rows = worst(all.filter(a => (!was || a.status === was) && (!q || (a.name + ' ' + a.city).toLowerCase().includes(q))));
    // An area with no port in reach is worse than any ratio, so it sorts first.
    if (by === 'name') rows.sort((a, b) => a.name.localeCompare(b.name));
    else if (by) rows.sort((a, b) => (b[by] ?? Infinity) - (a[by] ?? Infinity) || b.population - a.population);
    el('a-count').textContent = PLAN.count(rows.length, 'area') + (now !== base ? ', with the plan built' : '');
    el('a-tbl').innerHTML = rows.length ? rows.map(a => `<tr>
      <td><b>${esc(a.name)}</b><div class="plan-soft">${esc(a.city)}</div></td>
      <td>${PLAN.pill(a.status)}${a.was.status !== a.status ? `<div class="plan-soft">Today: ${esc(PLAN.status[a.was.status].label)}</div>` : ''}</td><td>${PLAN.n(a.population)}</td>
      <td>${PLAN.km(a.nearest_km)}<div class="plan-soft">${esc(a.nearest || '')}</div></td>
      <td>${+a.stations_in_reach}</td><td>${+a.ports_in_reach}</td><td>${a.people_per_port == null ? '—' : PLAN.n(a.people_per_port)}</td><td>${portsNeeded(a) || '—'}</td></tr>`).join('')
      : '<tr><td colspan="8" class="text-center py-4">No area matches. Clear the search or choose another rating.</td></tr>';
  }
  function others() {
    const s = model.others.reduce((n, o) => n + (+o.stations), 0);
    el('o-lead').textContent = `${PLAN.count(s, 'station')} ${s === 1 ? 'is' : 'are'} in ${PLAN.count(model.others.length, 'other city', 'other cities')}.`;
    el('o-tbl').innerHTML = model.others.map(o => `<tr><td>${esc(o.city)}</td><td>${+o.stations}</td><td>${+o.ports}</td></tr>`).join('');
  }

  /* ── Drawing ────────────────────────────────────────────── */
  const HINTS = {
    today: 'Click an area for details, or to add it to your plan.',
    compare: 'Numbered pins are new stations, in the order to build. A dot with a blue edge is an existing station that gets more ports.',
    mine: 'Drag a blue pin to move a station, or click a real station to change it.',
  };
  /* The open tab and the map. The rest is drawn when its tab is opened. */
  function draw() {
    rate();
    const t = shown();
    el('split').classList.toggle('is-wide', WIDE.includes(tab));
    paintAreas(); paintRings(t); paintStations(t); figures();
    el('t-view').hidden = tab !== 'mine' || !hasMine();
    PLAN.showView(view);
    if (!placing) el('t-hint').textContent = HINTS[tab] || '';
    if (tab === 'today') { needs(); cities(); }
    if (tab === 'compare') compare();
    if (tab === 'mine') minePanel();
    if (tab === 'sure') { el('lead').textContent = sureLead; sure(); }
    if (tab === 'areas') table();
    el('dl-mine').hidden = !hasMine();
  }
  /* After a change to the planner's own stations. */
  function update() { store(); areaChoices(); draw(); }
  /* After a change to the settings or to where building is allowed. */
  function replan() { store(); solve(); areaChoices(); draw(); links(); }
  /* While a pin moves or a figure is typed: the map and totals follow, the
     lists wait so the box keeps the cursor. */
  function live() { store(); rate(); const t = shown(); paintAreas(); paintRings(t); figures(); }

  function links() {
    // Browsers limit how often the address may change, so not on every tick.
    clearTimeout(address);
    address = setTimeout(() => PLAN.writeUrl(FIELDS), 300);
    el('dl-areas').href = `${BASE}/api/siting.php?` + new URLSearchParams({action: 'coverage_csv', city: el('c-city').value, radius: radius()});
    el('dl-qubo').href = server('qubo');
    el('cmp').innerHTML = '';
    el('weight-text').textContent = `${100 - el('c-weight').value}% / ${el('c-weight').value}%`;
  }

  /* ── Changing the plan ──────────────────────────────────── */
  const setPlacing = on => { placing = PLAN.setPlacing(on, HINTS[tab] || ''); };
  function goMine() { view = 'plan'; map?.closePopup(); if (tab !== 'mine') PLAN.openTab('mine'); }
  function add(latitude, longitude, ports) {
    if (sim.added.length >= MOST) { APP.toast(`A plan can hold ${MOST} new stations. Remove one first.`, 'error'); return false; }
    sim.added.push({id: sim.next++, latitude, longitude, ports});
    goMine(); update();
    return true;
  }
  function place(at) { setPlacing(false); add(at.lat, at.lng, size()); }
  function change(id, to) {
    sim.changed[id] = {...sim.changed[id], ...to};
    const s = stationOf(id), c = sim.changed[id];
    if (c.ports === s.ports) delete c.ports;
    if (!Object.keys(c).length) delete sim.changed[id];
    return s;
  }
  function edit(id, to) { change(id, to); goMine(); update(); }
  function replace(t, message) {
    const go = () => {
      sim.added = t.added; sim.changed = t.changed; sim.next = t.added.length + 1;
      goMine(); update();
      APP.toast(message);
    };
    if (hasMine()) APP.confirm('This replaces the plan you have now.', go, 'Replace my plan', {ok: 'Replace plan', danger: true});
    else go();
  }
  /* The one new station that raises the score most, given everything so far. */
  function suggest() {
    const place = PLANSIM.ground(model.areas, stationsWith(sim));
    const w = PLANSIM.world(place, {city: el('c-city').value, radius: radius(), fixed: sim.fixed, typical, bar: base.avg});
    const r = PLANSIM.solve(w, {fresh: true, weight: null}, {...options(), budget: size()});
    if (!r.steps.length) { APP.toast('No new station would raise the score. Allow an area again, or add ports instead.', 'error'); return; }
    const a = model.areas[r.steps[0].area], gain = PLANSIM.score(r.end, weight()) - PLANSIM.score(r.start, weight());
    if (add(a.latitude, a.longitude, size())) APP.toast(`Added a station in ${a.name}: ${gain < .05 ? 'the score stays the same, but there are more ports to share' : `+${gain.toFixed(1)} points`}.`);
  }

  /* ── Server: the technical tools ────────────────────────── */
  const server = action => `${BASE}/api/siting.php?` + new URLSearchParams({action, city: el('c-city').value, goal: weight() >= .5 ? 'thin' : 'gap',
    p: Math.max(1, Math.min(25, Math.floor(el('c-ports').value / size()))), radius: radius(), reach: addedReach({ports: size()}).toFixed(4)});
  function methods() {
    return APP.withLock(this, async () => {
      const r = await APP.get(server('compare'));
      if (!r.success) { APP.toast(r.message, 'error'); return; }
      const [g, a] = r.data, gap = g.people - a.people;
      el('cmp').innerHTML = `<p><b>${gap === 0 ? 'Both methods reach the same number of people.' : gap > 0 ? `The greedy method reaches ${PLAN.n(gap)} more people.` : `Simulated annealing reaches ${PLAN.n(-gap)} more people.`}</b></p>
        <table class="tbl w-100"><thead><tr><th scope="col">Method</th><th scope="col">People reached</th><th scope="col">Time</th><th scope="col">Sites</th></tr></thead><tbody>
        ${r.data.map(m => `<tr><td>${esc(m.label)}</td><td>${PLAN.n(m.people)}</td><td>${+m.ms} ms</td><td>${esc(m.sites.join(', ')) || 'None'}</td></tr>`).join('')}</tbody></table>`;
    }, 'Comparing…');
  }

  /* ── Downloads ──────────────────────────────────────────── */
  function downloadCompare() {
    if (!race.length) return;
    const p = v => (v * 100).toFixed(1);
    PLAN.csv(`starqe_plan_comparison_${radius()}km.csv`, [['Rank', 'Plan', 'Score', 'Charger nearby (%)', 'Enough ports (%)', 'Ports added', 'New stations', 'Bigger stations']]
      .concat([['', 'Today', PLANSIM.score(race[0].start, weight()).toFixed(1), p(race[0].start.near), p(race[0].start.enough), 0, 0, 0]])
      .concat(race.map((r, i) => [i + 1, r.plan.name, r.score.toFixed(1), p(r.end.near), p(r.end.enough), r.spent, r.sites.filter(s => s.area !== undefined).length, r.sites.filter(s => s.station !== undefined).length]))
      .concat([[], ['Plan', 'Step', 'Action', 'Place', 'City', 'Ports added', 'Charger nearby after (%)', 'Enough ports after (%)']])
      .concat(race.flatMap(r => r.steps.map((s, i) => [r.plan.name, i + 1, s.area !== undefined ? 'New station' : 'Add ports', siteName(s), (s.area !== undefined ? model.areas[s.area] : model.stations[s.station]).city, size(), p(s.after.near), p(s.after.enough)])))
      .concat([[], ['City', el('c-city').value || 'All'], ['Nearby distance (km)', radius()], ['Weight on enough ports (%)', el('c-weight').value], ['More ports reach farther', sim.fixed ? 'No' : 'Yes']]));
  }
  function downloadMine() {
    const all = rated(sim).areas;
    all.forEach((a, i) => { a.was = base.areas[i]; });
    PLAN.csv(`starqe_my_plan_${radius()}km.csv`, [['Change', 'Near', 'Latitude', 'Longitude', 'Ports', 'Range (km)']]
      .concat(sim.added.map(a => [nameOf(a), nearest(a).name, a.latitude.toFixed(6), a.longitude.toFixed(6), a.ports, addedReach(a).toFixed(2)]))
      .concat(model.stations.filter(s => sim.changed[s.station_id]).map(s => { const c = {...s, ...sim.changed[s.station_id]}; return [s.name, nearest(c).name, c.latitude.toFixed(6), c.longitude.toFixed(6), c.ports, c.ports ? changedReach(sim, s).toFixed(2) : '']; }))
      .concat([[], ['City', 'Area', 'Residents', 'Rating today', 'Rating with the plan', 'Nearest charger with the plan', 'Distance (km)', 'Residents per port today', 'Residents per port with the plan', 'Ports still needed']])
      .concat(worst(inCity(all)).map(a => [a.city, a.name, a.population, PLAN.status[a.was.status].label, PLAN.status[a.status].label, a.nearest, a.nearest_km, a.was.people_per_port, a.people_per_port, portsNeeded(a)])));
  }

  /* ── Start ──────────────────────────────────────────────── */
  async function load() {
    const r = await APP.get(BASE + '/api/siting.php', {action: 'model'});
    if (!r.success) { el('lead').textContent = ''; APP.errorState({boxId: 'metrics'}, r.message, 'load'); return; }
    model = r.data;
    ground = PLANSIM.ground(model.areas, model.stations);
    typical = PLAN.typical(model.stations);
    el('typical').textContent = PLAN.count(typical, 'port');
    el('h-plans').innerHTML = PLANSIM.plans.map(p => `<li><b>${esc(p.name)}:</b> ${esc(p.how)}</li>`).join('');
    restore();
    el('c-scale').checked = !sim.fixed;
    if (!map) setupMap();
    el('legend').innerHTML = PLAN.legend() + '<span><i style="background:#1d5fad"></i>Planned station and its range</span><span>Dashed edge: ruled out</span>';
    others(); replan(); fit();
  }
  const fit = () => PLAN.fit(inCity(model.areas));
  const ready = fn => (...a) => { if (model) fn(...a); };
  const setSize = () => { el('c-size').value = Math.max(1, Math.min(20, Math.round(+el('c-size').value) || typical)); };
  let later = null;

  APP.on({
    load, table, suggest, methods, downloadCompare, downloadMine,
    needs: ready(needs), sure: ready(sure), refresh: ready(draw),
    city: ready(() => { replan(); fit(); }),
    size: ready(() => { setSize(); replan(); }),
    weight: ready(() => { links(); clearTimeout(later); later = setTimeout(replan, 120); }),
    rings: ready(() => paintRings(shown())),
    scale() { if (!model) return; sim.fixed = !this.checked; map?.closePopup(); replan(); },
    focus(id) { setPlacing(false); PLAN.focus(id); },
    openTab(id) { PLAN.openTab(id); },
    seeAll() { el('a-show').value = ''; el('a-q').value = ''; el('a-status').value = ''; el('a-sort').value = ''; PLAN.openTab('areas'); },
    pick(id) { picked = id; map?.closePopup(); areaChoices(); draw(); },
    usePlan(id) { const r = race.find(x => x.plan.id === id); replace(trialOf(r), `Loaded "${r.plan.name}". Drag a pin or change its ports.`); },
    useStrong() { replace(trialOf({sites: strong, steps: strong}), `Loaded ${PLAN.count(strong.length, 'strong site')}.`); },
    addTrial() { if (!model) return; const on = !placing; if (on && tab !== 'mine') goMine(); setPlacing(on); if (placing) el('map').scrollIntoView({block: 'nearest', behavior: 'instant'}); },
    tryArea(id, ports) { const a = areaOf(id); if (add(a.latitude, a.longitude, ports)) APP.toast(`Added ${PLAN.count(ports, 'port')} in ${a.name}.`); },
    ruleOut(id) { if (!sim.never.includes(id)) sim.never.push(id); map?.closePopup(); replan(); APP.toast(`The plans will no longer build in ${areaOf(id).name}.`); },
    allow(id) { sim.never = sim.never.filter(x => x !== id); map?.closePopup(); replan(); },
    addedPorts(id) { const a = sim.added.find(x => x.id === id); if (!a) return; a.ports = whole(this.value, 1); map?.closePopup(); update(); },
    addedPortsLive(id) {
      if (!(+this.value >= 1)) return;   // cleared, about to type a new figure
      const a = sim.added.find(x => x.id === id);
      a.ports = whole(this.value, 1);
      view = 'plan'; live(); showReach('a' + id, addedReach(a));
    },
    stationPortsLive(id) {
      if (this.value === '') return;
      const s = change(id, {ports: whole(this.value)});
      live(); showReach('s' + id, changedReach(sim, s));
    },
    stationPorts(id) { edit(id, {ports: whole(this.value)}); },
    closeStation(id) { edit(id, {ports: 0}); },
    // Dropped just beside where it stands, so the pin is easy to grab.
    moveStation(id) { const s = stationOf(id); edit(id, {latitude: s.latitude + .001, longitude: s.longitude + .001}); APP.toast('Drag the M pin to where the station would go.'); },
    undoStation(id) { map?.closePopup(); delete sim.changed[id]; update(); },
    removeAdded(id) { map?.closePopup(); sim.added = sim.added.filter(a => a.id !== id); update(); },
    showAdded(id) { const a = sim.added.find(x => x.id === id); view = 'plan'; draw(); el('map').scrollIntoView({block: 'nearest', behavior: 'instant'}); map?.setView([a.latitude, a.longitude], 14); },
    setView(v) { view = v; map?.closePopup(); draw(); },
    reset() { APP.confirm('Remove every new station and change? Ruled-out areas stay, and real stations are not affected.', () => { sim.added = []; sim.changed = {}; sim.next = 1; map?.closePopup(); update(); }, 'Clear my plan', {ok: 'Clear plan', danger: true}); },
  });
  document.addEventListener('keydown', e => { if (e.key === 'Escape' && placing) setPlacing(false); });
  document.addEventListener('themechange', () => { if (model) draw(); });

  PLAN.readUrl(FIELDS);
  setSize();
  // Ratings follow the slider; the plans are worked out when it stops.
  PLAN.range('s-radius', 'c-radius', ready(settled => settled ? replan() : live())).sync();
  PLAN.range('s-ports', 'c-ports', ready(settled => { if (settled) replan(); })).sync();
  const old = MOVED[location.hash.slice(1)];
  if (old) history.replaceState(null, '', location.search + '#' + old);
  PLAN.tabs(id => {
    tab = id;
    if (placing && id !== 'mine') setPlacing(false);
    map?.closePopup();
    if (!model) return;
    draw();
    if (!WIDE.includes(id)) PLAN.resize();
  });
  load();
})();
