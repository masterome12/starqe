<?php
require_once '../config/config.php';
requireAdmin();
$pageTitle='Coverage Planner'; $activePage='coverage'; $settings=getSettings();
$extraScripts='<script src="'.BASE_URL.'/assets/js/planning.js?v='.(@filemtime(__DIR__.'/../assets/js/planning.js') ?: time()).'"></script>';
include '../includes/header.php';
include '../includes/sidebar.php';
$cities = array_column(dbAll('SELECT DISTINCT city FROM barangays ORDER BY city'), 'city');
?>
<meta name="base-url" content="<?= BASE_URL ?>"><meta name="csrf" content="<?= csrf() ?>">
<div class="admin-wrap"><div class="content">
  <?= breadcrumbs([['label'=>'Admin','url'=>BASE_URL.'/admin/dashboard.php'],['label'=>'Coverage Planner']]) ?>
  <div class="d-flex align-items-start justify-content-between mb-3 flex-wrap gap-3">
    <div>
      <h1 style="font-size:1.7rem;margin:0">Coverage Planner</h1>
      <p class="plan-note mb-0">See which areas can reach a charger and which cannot.</p>
    </div>
    <div class="dropdown">
      <button type="button" class="btn btn-outline-secondary dropdown-toggle" data-bs-toggle="dropdown" aria-expanded="false"><i class="bi bi-download me-1"></i>Download</button>
      <ul class="dropdown-menu dropdown-menu-end">
        <li><a class="dropdown-item" id="dl-areas" href="#">Area ratings (CSV)</a></li>
        <li><a class="dropdown-item" href="<?= BASE_URL ?>/api/export.php?format=csv">All stations (CSV)</a></li>
        <li><a class="dropdown-item" href="<?= BASE_URL ?>/api/export.php?format=geojson">All stations (GeoJSON)</a></li>
      </ul>
    </div>
  </div>

  <div class="plan-controls">
    <div><label class="lbl" for="c-city">City</label>
      <select id="c-city" class="inp" data-change="load">
        <option value=""><?= clean(implode(' and ', $cities)) ?></option>
        <?php foreach($cities as $c): ?><option value="<?= clean($c) ?>"><?= clean($c) ?></option><?php endforeach; ?>
      </select></div>
    <div><label class="lbl" for="c-radius">A charger counts as nearby within</label>
      <select id="c-radius" class="inp" data-change="load">
        <option value="0.5">500 m (short walk)</option><option value="1" selected>1 km</option><option value="1.5">1.5 km</option>
        <option value="2">2 km</option><option value="3">3 km (short drive)</option>
      </select></div>
  </div>

  <ul class="nav nav-tabs plan-tabs" role="tablist">
    <li role="presentation"><button type="button" class="nav-link active" role="tab" id="t-overview" data-bs-toggle="tab" data-bs-target="#overview" aria-controls="overview" aria-selected="true">Overview</button></li>
    <li role="presentation"><button type="button" class="nav-link" role="tab" id="t-areas" data-bs-toggle="tab" data-bs-target="#areas" aria-controls="areas" aria-selected="false">All areas</button></li>
    <li role="presentation"><button type="button" class="nav-link" role="tab" id="t-others" data-bs-toggle="tab" data-bs-target="#others" aria-controls="others" aria-selected="false">Other cities</button></li>
    <li role="presentation"><button type="button" class="nav-link" role="tab" id="t-about" data-bs-toggle="tab" data-bs-target="#about" aria-controls="about" aria-selected="false">How ratings work</button></li>
  </ul>

  <div class="tab-content">
    <div class="tab-pane show active" id="overview" role="tabpanel" aria-labelledby="t-overview" tabindex="0">
      <p class="plan-lead" id="lead" aria-live="polite">Loading…</p>
      <p class="plan-note">Population figures are estimates. Replace them with official PSA numbers before making a spending decision.</p>
      <div class="row g-3 mb-3" id="metrics"></div>
      <div class="plan-split mb-3">
        <div class="card-s"><div class="plan-map" id="map"></div><div class="plan-legend" id="legend"></div></div>
        <div class="card-s">
          <div class="card-hd"><span>Needs attention first</span></div>
          <ul class="plan-list" id="priority"></ul>
        </div>
      </div>
      <div class="card-s"><div class="card-hd"><span>By city</span></div><div class="card-bd" id="bycity"></div></div>
    </div>

    <div class="tab-pane" id="areas" role="tabpanel" aria-labelledby="t-areas" tabindex="0">
      <div class="plan-controls">
        <div><label class="lbl" for="a-q">Find an area</label><input type="search" id="a-q" class="inp" maxlength="60" placeholder="e.g. Tondo" data-input="table"></div>
        <div><label class="lbl" for="a-status">Rating</label><select id="a-status" class="inp" data-change="table"></select></div>
        <div><label class="lbl" for="a-sort">Sort by</label><select id="a-sort" class="inp" data-change="table">
          <option value="">Most urgent</option><option value="population">Most residents</option><option value="nearest_km">Farthest from a charger</option><option value="people_per_port">Most residents per port</option><option value="name">Name</option></select></div>
      </div>
      <div class="card-s"><div class="px-3 py-2 border-bottom" id="a-count" style="font-size:.875rem;font-weight:600" aria-live="polite"></div>
        <div style="overflow-x:auto"><table class="tbl w-100">
          <thead><tr><th scope="col">Area</th><th scope="col">Rating</th><th scope="col">Residents</th><th scope="col">Nearest charger</th><th scope="col">Stations nearby</th><th scope="col">Ports nearby</th><th scope="col">Residents per port</th></tr></thead>
          <tbody id="a-tbl"></tbody></table></div></div>
    </div>

    <div class="tab-pane" id="others" role="tabpanel" aria-labelledby="t-others" tabindex="0">
      <p class="plan-lead" id="o-lead"></p>
      <p class="plan-note">These cities have no population data in STARQE yet, so their coverage cannot be rated. Their stations still count for a <?= clean(implode(' or ', $cities)) ?> area when they are close enough.</p>
      <div class="card-s" style="max-width:640px"><table class="tbl w-100"><thead><tr><th scope="col">City</th><th scope="col">Stations</th><th scope="col">Ports</th></tr></thead><tbody id="o-tbl"></tbody></table></div>
    </div>

    <div class="tab-pane" id="about" role="tabpanel" aria-labelledby="t-about" tabindex="0">
      <div class="card-s"><div class="card-bd plan-help">
        <h2>What the ratings mean</h2>
        <ul>
          <li><b>No charger nearby:</b> no station within the distance you chose.</li>
          <li><b>Too few ports:</b> a station is nearby, but so many people share it that residents get less than half the average number of ports.</li>
          <li><b>Served:</b> everything else.</li>
        </ul>
        <h2>How distance is measured</h2>
        <p>In a straight line from the centre of each area to the nearest station, in any city. Real trips by road are longer, and in a large area such as Tondo some residents live well away from the centre.</p>
        <h2>How residents per port is worked out</h2>
        <p>Each station's ports are shared among everyone who can reach it. An area's figure adds up its share from every station nearby, so one busy station is not counted in full for five areas at once.</p>
        <h2>What is not included</h2>
        <ul>
          <li>How many people own an electric vehicle. STARQE has no registration data, so all residents count equally.</li>
          <li>Whether a station is busy or under maintenance today. All stations count, because planning looks past temporary closures.</li>
          <li>Manila is rated by its 16 districts, not its roughly 900 barangays.</li>
        </ul>
      </div></div>
    </div>
  </div>
</div></div>
<?php include '../includes/footer.php'; ?>
<script>
const BASE='<?= BASE_URL ?>';
const FIELDS={city:'c-city',radius:'c-radius'};
let data=null, asked=0;
const el=id=>document.getElementById(id);
const within=()=>PLAN.km(el('c-radius').value);
const planUrl=()=>`${BASE}/admin/siting.php?`+new URLSearchParams(PLAN.values(FIELDS));

function areaPopup(a){
  return `<b>${APP.esc(a.name)}</b>, ${APP.esc(a.city)}<br>${PLAN.pill(a.status)}<br>${PLAN.n(a.population)} residents<br>Nearest: ${APP.esc(a.nearest||'none')} (${PLAN.km(a.nearest_km)})`;
}
function why(a){
  return a.status==='gap'
    ? `${PLAN.n(a.population)} residents. The nearest charger is ${APP.esc(a.nearest||'unknown')}, ${PLAN.km(a.nearest_km)} away.`
    : `${PLAN.n(a.population)} residents, with about ${PLAN.n(a.people_per_port)} people for each port nearby.`;
}

async function load(){
  const mine=++asked;
  PLAN.writeUrl(FIELDS);
  const r=await APP.get(BASE+'/api/siting.php',{action:'coverage',...PLAN.values(FIELDS)});
  if(mine!==asked) return;   // a newer choice is already loading
  if(!r.success){ el('lead').textContent=''; APP.errorState({boxId:'metrics'},r.message,'load'); return; }
  data=r.data;
  el('dl-areas').href=`${BASE}/api/siting.php?action=coverage_csv&`+new URLSearchParams(PLAN.values(FIELDS));
  overview(); filters(); table(); others();
}

function overview(){
  const t=data.totals;
  el('lead').textContent=t.gap
    ? `${PLAN.n(t.gap_pop)} people in ${PLAN.count(t.gap,'area')} have no charger within ${within()}. That is ${PLAN.pct(t.gap_pop,t.population)}% of residents.`
    : `Every area has a charger within ${within()}.`+(t.thin?` ${PLAN.count(t.thin,'area')} still ${t.thin===1?'has':'have'} too few ports.`:'');
  el('metrics').innerHTML=
    PLAN.metric('bi-people','Can reach a charger',Math.round(t.reach_pct)+'%',`${PLAN.n(t.reach_pop)} of ${PLAN.n(t.population)} residents`)
   +PLAN.metric('bi-geo-alt-slash','No charger nearby',t.gap,`of ${t.areas} areas`)
   +PLAN.metric('bi-exclamation-circle','Too few ports',t.thin,`${PLAN.n(t.thin_pop)} residents`)
   +PLAN.metric('bi-check-circle','Served',t.ok,`${PLAN.n(t.ok_pop)} residents`);
  PLAN.drawMap('map',{areas:data.areas,stations:data.stations,radius:+el('c-radius').value,popup:areaPopup});
  el('legend').innerHTML=PLAN.legend(false);

  const first=data.areas.filter(a=>a.status!=='ok');
  el('priority').innerHTML=first.length
    ? first.slice(0,6).map((a,i)=>`<li><span class="plan-num">${i+1}</span><div><h3>${APP.esc(a.name)} <small>${APP.esc(a.city)}</small></h3>
        <p>${PLAN.pill(a.status)}</p><p>${why(a)}</p>
        <button type="button" class="btn btn-sm btn-outline-secondary" data-click="focus" data-args="[${+a.barangay_id}]">Show on map</button></div></li>`).join('')
      +`<li><span></span><div>${first.length>6?`<button type="button" class="btn btn-sm btn-outline-secondary me-1 mb-1" data-click="seeAll">See all ${first.length}</button>`:''}
        <a class="btn btn-sm btn-green mb-1" href="${APP.esc(planUrl()+(data.totals.gap?'':'&goal=thin'))}">Find the best sites</a></div></li>`
    : '<li><span></span><div><p>Nothing needs attention at this distance. Try a shorter one to look closer.</p></div></li>';

  el('bycity').innerHTML=data.by_city.map(c=>`<div class="mb-3"><div class="d-flex justify-content-between flex-wrap" style="font-size:.9rem"><b>${APP.esc(c.city)}</b><span>${Math.round(c.reach_pct)}% of ${PLAN.n(c.population)} residents can reach a charger</span></div>
      <div class="plan-bar my-1" aria-hidden="true">${['ok','thin','gap'].filter(s=>c[s+'_pop']).map(s=>`<span style="width:${c[s+'_pop']/c.population*100}%;background:var(${PLAN.status[s].color})"></span>`).join('')}</div>
      <div style="font-size:.84rem;color:var(--muted)">${['ok','thin','gap'].map(s=>`<span class="me-3">${PLAN.dot(s)}${PLAN.status[s].label}: ${PLAN.count(c[s],'area')}</span>`).join('')}</div></div>`).join('');
}

function filters(){
  const t=data.totals, was=el('a-status').value;
  el('a-status').innerHTML=`<option value="">All (${t.areas})</option>`+Object.entries(PLAN.status).map(([k,s])=>`<option value="${k}">${s.label} (${+t[k]})</option>`).join('');
  el('a-status').value=was;
}
function table(){
  if(!data) return;
  const q=el('a-q').value.trim().toLowerCase(), st=el('a-status').value, by=el('a-sort').value;
  let rows=data.areas.filter(a=>(!st||a.status===st)&&(!q||(a.name+' '+a.city).toLowerCase().includes(q)));
  // An area with no port in reach is worse than any ratio, so it sorts first.
  if(by==='name') rows.sort((a,b)=>a.name.localeCompare(b.name));
  else if(by) rows.sort((a,b)=>(b[by]??Infinity)-(a[by]??Infinity)||b.population-a.population);
  el('a-count').textContent=PLAN.count(rows.length,'area');
  el('a-tbl').innerHTML=rows.length?rows.map(a=>`<tr>
    <td><b>${APP.esc(a.name)}</b><div style="font-size:.8rem;color:var(--muted)">${APP.esc(a.city)}</div></td>
    <td>${PLAN.pill(a.status)}</td><td>${PLAN.n(a.population)}</td>
    <td>${PLAN.km(a.nearest_km)}<div style="font-size:.8rem;color:var(--muted)">${APP.esc(a.nearest||'')}</div></td>
    <td>${+a.stations_in_reach}</td><td>${+a.ports_in_reach}</td><td>${a.people_per_port==null?'—':PLAN.n(a.people_per_port)}</td></tr>`).join('')
    :'<tr><td colspan="7" class="text-center py-4">No area matches. Clear the search or choose another rating.</td></tr>';
}
function others(){
  const s=data.others.reduce((n,o)=>n+(+o.stations),0);
  el('o-lead').textContent=`${PLAN.count(s,'station')} ${s===1?'is':'are'} in ${PLAN.count(data.others.length,'other city','other cities')}.`;
  el('o-tbl').innerHTML=data.others.map(o=>`<tr><td>${APP.esc(o.city)}</td><td>${+o.stations}</td><td>${+o.ports}</td></tr>`).join('');
}

APP.on({load, table, focus:id=>PLAN.focus(id),
  seeAll(){ el('a-q').value=''; el('a-status').value=''; el('a-sort').value=''; table(); PLAN.openTab('areas'); }});
PLAN.readUrl(FIELDS);
PLAN.tabs(id=>{ if(id==='overview') PLAN.resize(); });
document.addEventListener('themechange',()=>{ if(data) overview(); });
load();
</script>
