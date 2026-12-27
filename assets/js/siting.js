/* ── Siting Optimiser ────────────────────────────────────────
   Plans in the browser, so every change to the settings, a site or the map
   is answered straight away.

   The optimiser fills whatever the planner has not decided. "mine" are sites
   the planner placed, moved or kept; "never" are areas ruled out. The rest
   is PLAN.solveSites(), the same greedy method as sitingSolveGreedy() in
   includes/siting.php. tools/test_siting_js.php checks that they agree. */
(function () {
  'use strict';

  const el     = id => document.getElementById(id);
  const esc    = v => APP.esc(v);
  const BASE   = APP.baseUrl;
  const FIELDS = {city: 'f-city', goal: 'f-goal', p: 'f-p', radius: 'f-r', ports: 'f-ports'};
  const USER   = el('plan').dataset.user;
  const KEY    = 'starqe_siting_plan_' + USER;
  const HINT   = 'Drag a numbered pin to move a site, or click an area to build there or rule it out.';

  let model = null, typical = 1;
  let plan  = {mine: [], never: [], next: 1, fixed: false};
  let base  = null, after = null;   // ratings today, and with the plan built
  let areas = [];                   // areas in the chosen city, each with its need
  let steps = [];                   // the plan, in the order to build
  let own   = {people: 0, ports: 0};   // what the optimiser's untouched plan reaches and uses
  let view  = 'after';              // or 'today'
  let placing = false, chart = null, address = null;

  const radius  = () => +el('f-r').value;
  const count   = () => +el('f-p').value;
  const size    = () => +el('f-ports').value;
  const within  = () => PLAN.km(radius());
  const reach   = ports => plan.fixed ? radius() : PLAN.reach(radius(), ports, typical);
  const inCity  = a => !el('f-city').value || a.city === el('f-city').value;
  const edited  = () => plan.mine.length > 0 || plan.never.length > 0;
  const areaOf  = id => model.areas.find(a => a.barangay_id === id);
  const ratings = () => view === 'today' ? base : after;
  const whole   = (v, min) => Math.max(min, Math.min(255, Math.round(+v) || min));
  const nearestArea = p => PLAN.nearestArea(model.areas, p);
  const names   = list => list.length <= 4 ? list.map(a => a.name).join(', ') : list.slice(0, 3).map(a => a.name).join(', ') + ` and ${list.length - 3} more`;

  /* ── Keeping the plan ───────────────────────────────────── */
  function store() {
    try { edited() || plan.fixed ? localStorage.setItem(KEY, JSON.stringify(plan)) : localStorage.removeItem(KEY); } catch (_) {}
  }
  function restore() {
    let s = null;
    try { s = JSON.parse(localStorage.getItem(KEY)); } catch (_) {}
    if (!s || !Array.isArray(s.mine) || !Array.isArray(s.never)) return;
    plan.fixed = !!s.fixed;
    // An area removed since then can no longer be kept or ruled out.
    plan.never = s.never.map(Number).filter(areaOf);
    plan.mine  = s.mine.filter(m => isFinite(m.latitude) && isFinite(m.longitude) && (m.area == null || areaOf(+m.area)))
      .map((m, i) => ({key: m.area == null ? 'n' + (i + 1) : 'c' + (+m.area), area: m.area == null ? null : +m.area,
                       latitude: +m.latitude, longitude: +m.longitude, ports: whole(m.ports, 1)}));
    plan.next  = plan.mine.length + 1;
  }

  /* ── Solving ────────────────────────────────────────────── */
  const mineHere = () => plan.mine.filter(m => inCity(nearestArea(m)));
  const editedHere = () => mineHere().length > 0 || plan.never.some(id => inCity(areaOf(id)));

  function compute() {
    base  = PLAN.rate(model.areas, model.stations, radius());
    const thin = el('f-goal').value === 'thin';
    areas = base.areas.filter(inCity).map(a => ({...a, need: a.status === 'gap' || (thin && a.status === 'thin') ? a.population : 0}));

    const mine = mineHere().map(m => ({...m, reach: reach(m.ports)}));
    if (mine.length > count()) { el('f-p').value = el('p-slide').value = mine.length; }
    const taken = new Set(plan.never.concat(mine.filter(m => m.area != null).map(m => m.area)));
    const auto  = PLAN.solveSites(areas, count() - mine.length, reach(size()), mine, taken)
      .map(a => ({key: 'c' + a.barangay_id, area: a.barangay_id, latitude: a.latitude, longitude: a.longitude, ports: size(), reach: reach(size()), auto: true}));
    steps = PLAN.explainSites(areas, mine.concat(auto));
    steps.forEach((s, i) => { s.rank = i + 1; s.near = nearestArea(s); });
const best = PLAN.solveSites(areas, count(), reach(size()));
    own = {people: sum(best), ports: best.length * size()};

    after = PLAN.rate(model.areas, model.stations.concat(steps.map(s => ({...s, name: `Planned site ${s.rank}`}))), radius(), base.avg);
    after.areas.forEach((a, i) => { a.was = base.areas[i]; });
  }
  const sum = list => list.reduce((n, s) => n + s.gain, 0);
  const servedBy = id => steps.find(s => s.areas.some(a => a.barangay_id === id));

  /* The fewest ports this site needs for every area it takes on to rate as
     served, with the rest of the plan as it is. */
  function enoughPorts(step) {
    if (!step.areas.length) return null;
    const others = model.stations.concat(steps.filter(s => s.key !== step.key));
    for (let ports = 1; ports <= 255; ports++) {
      const r = PLAN.rate(model.areas, others.concat([{...step, ports, reach: reach(ports)}]), radius(), base.avg);
      if (step.areas.every(a => r.areas.find(x => x.barangay_id === a.barangay_id).status === 'ok')) return ports;
    }
    return null;
  }

  /* ── Map ────────────────────────────────────────────────── */
  let map = null, under = null, dots = null, pins = null, marks = {}, held = null;

  function setupMap() {
    map = PLAN.openMap('map');
    if (!map) return;
    under = L.layerGroup().addTo(map);
    const circles = L.layerGroup().addTo(map);
    dots = L.layerGroup().addTo(map);
    pins = L.layerGroup().addTo(map);
    PLAN.areaCircles(model.areas, circles, areaPopup, (a, e) => { if (placing) { marks[a.barangay_id].closePopup(); place(e.latlng); } }, marks);
    model.stations.forEach(s => L.circleMarker([s.latitude, s.longitude], {radius: 4, color: '#fff', weight: 1, fillColor: '#12345c', fillOpacity: 1})
      .bindPopup(`<b>${esc(s.name)}</b><br>${esc(s.city)} · ${PLAN.count(s.ports, 'port')}`, {minWidth: 190, className: 'plan-popup'})
      .on('click', e => { if (placing) { map.closePopup(); place(e.latlng); } }).addTo(dots));
    PLAN.marks = marks;
    map.on('click', e => { if (placing) place(e.latlng); });
  }
  function paint() {
    if (!map) return;
    const today = view === 'today';
    ratings().areas.forEach(a => {
      const on = inCity(a), never = plan.never.includes(a.barangay_id);
      marks[a.barangay_id].setStyle({fillColor: APP.css(PLAN.status[a.status].color), fillOpacity: on ? .8 : .2, opacity: on ? 1 : .3,
        color: never ? '#111' : '#fff', weight: never ? 2.5 : 1.5, dashArray: never ? '4 4' : null});
    });
    under.clearLayers();
    if (el('f-rings').checked) model.stations.forEach(s => PLAN.ring(s, radius(), '#12345c', true).addTo(under));
    if (!today) steps.forEach(s => PLAN.ring(s, s.reach, '#1d5fad').addTo(under));

    // The pin being dragged stays; the others may have moved in answer to it.
    pins.eachLayer(l => { if (l !== held?.marker) pins.removeLayer(l); });
    Object.keys(marks).filter(k => /^[cn]/.test(k)).forEach(k => delete marks[k]);
    if (today) return;
    steps.forEach(s => { if (s.key !== held?.key) pin(s); });
  }
  function pin(s) {
    const label = `${s.rank}. Near ${s.near.name}. Drag to move.`;
    const m = L.marker([s.latitude, s.longitude], {draggable: true, title: label, alt: label, zIndexOffset: 1000,
      icon: L.divIcon({className: '', iconSize: [32, 32], html: `<div class="plan-pin is-site${s.auto ? '' : ' is-mine'}">${+s.rank}</div>`})})
      .bindPopup(() => sitePopup(s.key), {minWidth: 230, className: 'plan-popup'});
    let due = false, moved = null;
    m.on('dragstart', () => {
      // Moved off its area's centre, so it is the planner's own site now.
      moved = keep(s.key);
      moved.area = null; moved.key = 'n' + plan.next++;
      held = {marker: m, key: moved.key};
    }).on('drag', () => {
      const at = m.getLatLng();
      moved.latitude = at.lat; moved.longitude = at.lng;
      if (due) return;
      due = true;
      requestAnimationFrame(() => { due = false; if (held) { compute(); paint(); figures(); } });
    }).on('dragend', () => { held = null; pins.removeLayer(m); update(); });
    marks[s.key] = m.addTo(pins);
  }

  const btn = (action, label, args = [], cls = 'btn-outline-secondary') =>
    `<button type="button" class="btn btn-sm ${cls} me-1 mb-1" data-click="${action}" data-args="${APP.args(...args)}">${esc(label)}</button>`;

  function areaPopup(id) {
    const now = base.areas.find(a => a.barangay_id === id), then = after.areas.find(a => a.barangay_id === id);
    const never = plan.never.includes(id), by = servedBy(id), built = steps.some(s => s.area === id);
    return `<b>${esc(now.name)}</b>, ${esc(now.city)}<br>${PLAN.n(now.population)} residents
      <br>Today: ${esc(PLAN.status[now.status].label)} (nearest ${PLAN.km(now.nearest_km)})
      <br>With this plan: ${esc(PLAN.status[then.status].label)}${by ? `<br>Reached by site ${+by.rank}` : ''}
      <div class="mt-2">${built ? '' : btn('buildHere', 'Build here', [id], 'btn-green')}${never ? btn('allow', 'Allow building here', [id]) : btn('ruleOut', 'Never build here', [id])}</div>`;
  }
  function sitePopup(key) {
    const s = steps.find(x => x.key === key);
    if (!s) return '';
    return `<b>${+s.rank}. Near ${esc(s.near.name)}</b>, ${esc(s.near.city)}<br>${gainText(s)}<br>${PLAN.count(s.ports, 'port')}, range ${PLAN.km(s.reach)}
      <div class="mt-2">${choices(s)}</div>`;
  }
  const gainText = s => s.gain ? `Adds <b>${PLAN.n(s.gain)} people</b> in ${esc(names(s.areas))}.` : 'Adds nobody who is not already reached.';
  const choices = s => (s.auto ? btn('keepSite', 'Keep this site', [s.key]) : btn('release', s.area == null ? 'Remove' : 'Stop keeping', [s.key]))
    + (s.area == null ? '' : btn('ruleOut', 'Not here', [s.area]));

  /* ── Figures ────────────────────────────────────────────── */
  function figures() {
    const need = areas.filter(a => a.need), people = need.reduce((n, a) => n + a.need, 0), got = sum(steps), n = steps.length;
    const thin = el('f-goal').value === 'thin';
    const b = PLAN.totals(base.areas.filter(inCity)), t = PLAN.totals(after.areas.filter(inCity));
    const who = thin ? 'people who have no charger nearby or too few ports' : `people who have no charger within ${within()}`;
    el('lead').textContent = !people ? `Everyone already has a charger within ${within()}.`
      : !n ? 'No site is left to build on. Allow an area again, or place your own site.'
      : `${PLAN.count(n, 'new station')} would reach ${got === people ? 'all' : PLAN.n(got) + ' of the'} ${PLAN.n(people)} ${who}.`
        + (n < count() ? ` ${n === 1 ? 'One is' : n + ' are'} enough; more would add nobody.` : '');
    const d = got - own.people, extra = steps.reduce((k, s) => k + s.ports, 0) - own.ports;
    el('versus').hidden = !editedHere();
    el('versus').textContent = (d === 0 ? 'Your changes reach as many people as the optimiser\'s own plan'
      : `Your changes reach ${PLAN.n(Math.abs(d))} ${d > 0 ? 'more' : 'fewer'} people than the optimiser's own plan`)
      + (extra ? `, using ${PLAN.count(Math.abs(extra), extra > 0 ? 'more port' : 'fewer port')} in total.` : ', using the same number of ports.');
    el('metrics').innerHTML =
        PLAN.metric('bi-people', 'People helped', PLAN.n(got), `${PLAN.pct(got, people)}% of those in need`)
      + PLAN.metric('bi-geo-alt', 'Areas helped', `${steps.reduce((k, s) => k + s.areas.length, 0)} of ${need.length}`, 'areas in need')
      + PLAN.metric('bi-check-circle', 'Can reach a charger', PLAN.pct(t.reach_pop, t.population) + '%', `today: ${PLAN.pct(b.reach_pop, b.population)}%`)
      + PLAN.metric('bi-exclamation-circle', 'Too few ports', t.thin, `areas after building (today: ${b.thin})`);
  }

  function list() {
    const reachText = s => `<span class="plan-reach" data-reach="${esc(s.key)}">Range ${PLAN.km(s.reach)}</span>`;
    el('list').innerHTML = steps.length ? steps.map(s => {
      const short = s.areas.filter(a => after.areas.find(x => x.barangay_id === a.barangay_id).status === 'thin');
      return `<li><span class="plan-num${s.auto ? '' : ' is-mine'}" aria-hidden="true">${+s.rank}</span><div>
        <h3>${s.area == null ? 'Near ' : ''}${esc(s.near.name)} <small>${esc(s.near.city)}${s.auto ? '' : ' · Your choice'}</small></h3>
        <p>${gainText(s)}${short.length ? ` <b>Too few ports for ${esc(names(short))}.</b>` : ''}</p>
        <div class="plan-row mb-1"><label class="lbl m-0" for="sp-${esc(s.key)}">Ports</label><input type="number" class="inp plan-ports" id="sp-${esc(s.key)}" min="1" max="255" step="1" value="${+s.ports}" data-input="portsLive" data-change="ports" data-args="${APP.args(s.key)}">
          ${reachText(s)}${short.length ? btn('enough', 'Set enough ports', [s.key]) : ''}</div>
        ${btn('focus', 'Show on map', [s.key])}${choices(s)}
        <a class="btn btn-sm btn-outline-secondary mb-1" href="${esc(PLAN.addUrl({city: s.near.city, name: s.near.name, latitude: s.latitude.toFixed(6), longitude: s.longitude.toFixed(6), ports: s.ports}))}">Add for real</a></div></li>`;
    }).join('') : `<li><span></span><div><p>${areas.some(a => a.need) ? 'No sites in the plan.' : 'No new sites are needed for this goal. Try a shorter distance.'}</p>
      ${el('f-goal').value === 'thin' ? '' : btn('widen', 'Include areas with too few ports', [], 'btn-green')}</div></li>`;

    const never = plan.never.map(areaOf).filter(inCity);
    el('never').hidden = !never.length;
    el('never').innerHTML = never.length ? '<b>Ruled out:</b> ' + never.map(a => `${esc(a.name)} ${btn('allow', 'Allow', [a.barangay_id])}`).join(' ') : '';
    el('t-reset').hidden = !edited();
    el('t-trial').disabled = el('dl-plan').disabled = !steps.length;
    el('t-view').querySelectorAll('button').forEach(b => {
      const mine = b.dataset.view === view;
      b.classList.toggle('active', mine); b.setAttribute('aria-pressed', String(mine));
    });
  }

  /* The result for every number of stations: the planner's own sites first,
     then the optimiser's picks one at a time. */
  let curve = [];
  function many() {
    const mine = mineHere().map(m => ({...m, reach: reach(m.ports)})), r = reach(size());
    const taken = new Set(plan.never.concat(mine.filter(m => m.area != null).map(m => m.area)));
    const first = PLAN.explainSites(areas, mine);
    const rest  = PLAN.solveSites(areas, 25 - mine.length, r, mine, taken);
    const people = areas.reduce((n, a) => n + a.need, 0);
    let total = 0;
    curve = first.map(s => ({site: s, gain: s.gain})).concat(rest.map(a => ({site: a, gain: a.gain, auto: true})))
      .map((x, i) => { total += x.gain; const near = nearestArea(x.site); return {n: i + 1, name: near.name, city: near.city, gain: x.gain, auto: !!x.auto, total, pct: PLAN.pct(total, people)}; });
    el('m-body').hidden = !curve.length;
    if (!curve.length) { el('m-lead').textContent = 'No new stations are needed for this goal.'; return; }
    // The first point where most of what is achievable is already done.
    const last = curve[curve.length - 1], knee = curve.find(x => x.total >= last.total * .8) || last;
    el('m-lead').textContent = knee.n === last.n
      ? `${PLAN.count(last.n, 'station')} would reach ${PLAN.n(last.total)} people, the most this plan can reach.`
      : `The first ${PLAN.count(knee.n, 'station')} would reach ${PLAN.n(knee.total)} people. Reaching ${PLAN.n(last.total)} takes ${last.n}.`;
    el('m-tbl').innerHTML = curve.map(x => `<tr${x.n === current() ? ' style="background:var(--blue-lite)"' : ''}><td><b>${x.n}</b></td><td>${esc(x.name)}<div style="font-size:.8rem;color:var(--muted)">${esc(x.city)}${x.auto ? '' : ' · Your choice'}</div></td>
      <td>${PLAN.n(x.gain)}</td><td>${PLAN.n(x.total)} (${x.pct}%)</td>
      <td>${x.n === current() ? 'Current plan' : x.n < mine.length ? '' : btn('use', `Plan ${PLAN.count(x.n, 'station')}`, [x.n])}</td></tr>`).join('');
    drawCurve();
  }
  // Past the point where more would add nobody, the plan is the last row.
  const current = () => Math.min(count(), curve.length);
  function drawCurve() {
    chart?.destroy();
    chart = null;
    if (typeof Chart === 'undefined' || !curve.length || !el('curve').offsetParent) return;
    Chart.defaults.color = APP.css('--muted');
    chart = new Chart(el('curve'), {type: 'bar', data: {labels: curve.map(x => x.n), datasets: [{data: curve.map(x => x.total), maxBarThickness: 44, borderRadius: 3,
        backgroundColor: curve.map(x => APP.css(x.n <= current() ? '--blue' : '--blue-line'))}]},
      options: {responsive: true, maintainAspectRatio: false, animation: false,
        onClick: (_, hit) => { if (hit.length) setCount(curve[hit[0].index].n); },
        plugins: {legend: {display: false}, tooltip: {callbacks: {title: i => PLAN.count(i[0].label, 'new station'), label: i => `${PLAN.n(i.raw)} people reached`}}},
        scales: {x: {title: {display: true, text: 'New stations'}, grid: {display: false}}, y: {beginAtZero: true, grid: {color: APP.css('--border')}, ticks: {callback: v => PLAN.n(v)}}}}});
  }

  function left() {
    const rows = areas.filter(a => a.need && !servedBy(a.barangay_id)).sort((a, b) => b.population - a.population);
    el('l-card').hidden = !rows.length;
    el('l-lead').textContent = rows.length
      ? `${PLAN.n(rows.reduce((n, a) => n + a.population, 0))} people in ${PLAN.count(rows.length, 'area')} would still be left out of this plan.`
      : (areas.some(a => a.need) ? 'This plan reaches every area in need.' : 'No area is left out.');
    el('l-tbl').innerHTML = rows.map(a => `<tr><td><b>${esc(a.name)}</b><div style="font-size:.8rem;color:var(--muted)">${esc(a.city)}</div></td>
      <td>${PLAN.pill(a.status)}</td><td>${PLAN.n(a.population)}</td><td>${PLAN.km(a.nearest_km)}<div style="font-size:.8rem;color:var(--muted)">${esc(a.nearest || '')}</div></td>
      <td>${btn('buildHere', 'Build here', [a.barangay_id])}</td></tr>`).join('');
  }

  function update(typing) {
    store(); compute(); paint(); figures();
    if (!typing) list();     // the box being typed in keeps the cursor
    many(); left();
    // Browsers limit how often the address may change, so not on every tick.
    clearTimeout(address);
    address = setTimeout(() => PLAN.writeUrl(FIELDS), 300);
    el('dl-qubo').href = server('qubo');
    el('cmp').innerHTML = '';
  }

  /* ── Changing the plan ──────────────────────────────────── */
  /* The planner's own copy of a site, made the first time it is changed. */
  function keep(key) {
    let m = plan.mine.find(x => x.key === key);
    if (!m) {
      const s = steps.find(x => x.key === key);
      m = {key: s.key, area: s.area, latitude: s.latitude, longitude: s.longitude, ports: s.ports};
      plan.mine.push(m);
    }
    return m;
  }
  function changed() { view = 'after'; map?.closePopup(); update(); }
  function setPlacing(on) {
    placing = on && !!map;
    el('map').classList.toggle('is-placing', placing);
    el('t-add').setAttribute('aria-pressed', String(placing));
    el('t-add').classList.toggle('active', placing);
    el('t-hint').textContent = placing ? 'Click the map where the station would go. Press Esc to stop.' : HINT;
  }
  /* A site the planner adds takes the place of the optimiser's last pick, so
     the number of stations stays as chosen. */
  function add(site) {
    if (mineHere().length >= 25) { APP.toast('A plan can hold 25 stations. Remove one first.', 'error'); return; }
    plan.mine.push({ports: size(), ...site});
    changed();
  }
  function place(at) {
    setPlacing(false);
    const p = {latitude: at.lat, longitude: at.lng};
    if (!inCity(nearestArea(p))) { APP.toast(`That spot is outside ${el('f-city').value}. Choose another city above, or a spot inside it.`, 'error'); return; }
    add({key: 'n' + plan.next++, area: null, ...p});
  }
  function setCount(n) { el('f-p').value = el('p-slide').value = Math.max(n, mineHere().length, 1); update(); }

  /* ── Server: the technical tools ────────────────────────── */
  const server = action => `${BASE}/api/siting.php?` + new URLSearchParams({action, city: el('f-city').value, goal: el('f-goal').value, p: count(), radius: radius(), reach: reach(size()).toFixed(4)});
  function compare() {
    return APP.withLock(this, async () => {
      const r = await APP.get(server('compare'));
      if (!r.success) { APP.toast(r.message, 'error'); return; }
      const [g, a] = r.data, gap = g.people - a.people;
      el('cmp').innerHTML = `<p><b>${gap === 0 ? 'Both methods reach the same number of people.' : gap > 0 ? `The greedy method reaches ${PLAN.n(gap)} more people.` : `Simulated annealing reaches ${PLAN.n(-gap)} more people.`}</b></p>
        <table class="tbl w-100"><thead><tr><th scope="col">Method</th><th scope="col">People reached</th><th scope="col">Time</th><th scope="col">Sites</th></tr></thead><tbody>
        ${r.data.map(m => `<tr><td>${esc(m.label)}</td><td>${PLAN.n(m.people)}</td><td>${+m.ms} ms</td><td>${esc(m.sites.join(', ')) || 'None'}</td></tr>`).join('')}</tbody></table>`;
    }, 'Comparing…');
  }

  function download() {
    let total = 0;
    PLAN.csv(`starqe_siting_plan_${radius()}km.csv`,
      [['Priority', 'Chosen by', 'City', 'Area', 'Latitude', 'Longitude', 'Ports', 'Range (km)', 'People this adds', 'Running total', 'Areas reached', 'Nearest charger today', 'Distance (km)']]
        .concat(steps.map(s => { total += s.gain; const b = base.areas.find(a => a.barangay_id === s.near.barangay_id);
          return [s.rank, s.auto ? 'Optimiser' : 'You', s.near.city, s.near.name, s.latitude.toFixed(6), s.longitude.toFixed(6), s.ports, s.reach.toFixed(2), s.gain, total, s.areas.map(a => a.name).join('; '), b.nearest, b.nearest_km]; })));
  }

  /* Hands the sites to the Coverage Planner as its trial. */
  function toTrial() {
    const key = PLAN.trialKey(USER);
    let there = false;
    try { there = !!localStorage.getItem(key); } catch (_) {}
    const go = () => {
      const trial = {added: steps.map((s, i) => ({id: i + 1, latitude: s.latitude, longitude: s.longitude, ports: s.ports})), changed: {}, next: steps.length + 1, fixed: plan.fixed};
      try { localStorage.setItem(key, JSON.stringify(trial)); }
      catch (_) { APP.toast('This browser is not allowing the plan to be saved, so it cannot be passed on.', 'error'); return; }
      location.href = `${BASE}/admin/coverage.php?` + new URLSearchParams({city: el('f-city').value, radius: radius()});
    };
    if (there) APP.confirm('The Coverage Planner already has a trial. Replace it with this plan?', go, 'Replace the trial', {ok: 'Replace trial', danger: true});
    else go();
  }

  async function load() {
    const r = await APP.get(BASE + '/api/siting.php', {action: 'model'});
    if (!r.success) { el('lead').textContent = ''; APP.errorState({boxId: 'metrics'}, r.message, 'load'); return; }
    model = r.data;
    typical = PLAN.typical(model.stations);
    el('typical').textContent = PLAN.count(typical, 'port');
    if (!new URLSearchParams(location.search).get('ports')) el('f-ports').value = typical;
    el('f-ports').value = whole(el('f-ports').value, 1);
    restore();
    el('f-scale').checked = !plan.fixed;
    if (!map) setupMap();
    el('legend').innerHTML = PLAN.legend() + '<span><i style="background:#1d5fad"></i>Optimiser\'s site</span><span><i style="background:#7a3e9d"></i>Your site</span>';
    update();
    fit();
  }
  const fit = () => PLAN.fit(model.areas.filter(inCity));
  const ready = fn => settled => { if (model) fn(settled); };

  APP.on({
    load, compare, download, toTrial,
    rerun() { update(); },
    city() { update(); fit(); },
    rings: paint,
    scale() { plan.fixed = !this.checked; changed(); },
    size() { this.value = whole(this.value, 1); update(); },
    sizeLive() { if (+this.value >= 1 && +this.value <= 255 && +this.value % 1 === 0) update(); },
    focus(key) { setPlacing(false); if (view === 'today') { view = 'after'; update(); } PLAN.focus(key); },
    widen() { el('f-goal').value = 'thin'; update(); },
    use(n) { setCount(n); PLAN.openTab('sites'); },
    addSite() { setPlacing(!placing); if (placing) el('map').scrollIntoView({block: 'nearest', behavior: 'instant'}); },
    keepSite(key) { keep(key); changed(); },
    release(key) { plan.mine = plan.mine.filter(m => m.key !== key); changed(); },
    ruleOut(id) { plan.mine = plan.mine.filter(m => m.area !== id); if (!plan.never.includes(id)) plan.never.push(id); changed(); },
    allow(id) { plan.never = plan.never.filter(x => x !== id); changed(); },
    buildHere(id) {
      const a = areaOf(id);
      plan.never = plan.never.filter(x => x !== id);
      if (steps.some(s => s.key === 'c' + id)) { keep('c' + id); changed(); }
      else add({key: 'c' + id, area: id, latitude: a.latitude, longitude: a.longitude});
      APP.toast(`${a.name} is in the plan.`);
    },
    portsLive(key) {
      if (!(+this.value >= 1)) return;   // cleared, about to type a new figure
      const m = keep(key);
      m.ports = whole(this.value, 1);
      view = 'after';
      update(true);
      document.querySelectorAll('[data-reach]').forEach(e => { if (e.dataset.reach === key) e.textContent = 'Range ' + PLAN.km(reach(m.ports)); });
    },
    ports(key) { keep(key).ports = whole(this.value, 1); changed(); },
    enough(key) {
      const s = steps.find(x => x.key === key), n = enoughPorts(s);
      if (n === null) { APP.toast('No number of ports up to 255 is enough here. Add another site nearby.', 'error'); return; }
      keep(key).ports = n;
      changed();
      APP.toast(`${s.near.name} now has ${PLAN.count(n, 'port')}.`);
    },
    setView(v) { view = v; map?.closePopup(); update(); },
    reset() { APP.confirm('Go back to the optimiser\'s own plan? Your sites and ruled-out areas will be cleared.', () => { plan = {mine: [], never: [], next: 1, fixed: plan.fixed}; changed(); }, 'Reset the plan', {ok: 'Reset plan', danger: true}); },
  });
  document.addEventListener('keydown', e => { if (e.key === 'Escape' && placing) setPlacing(false); });

  PLAN.readUrl(FIELDS);
  PLAN.range('f-slide', 'f-r', ready(() => update())).sync();
  PLAN.range('p-slide', 'f-p', ready(() => update())).sync();
  PLAN.tabs(id => { if (id === 'sites') PLAN.resize(); if (id === 'many') drawCurve(); });
  document.addEventListener('themechange', () => { if (model) { paint(); drawCurve(); } });
  load();
})();
