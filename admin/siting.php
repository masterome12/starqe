<?php
require_once '../config/config.php';
requireAdmin();
$pageTitle='Siting Optimiser'; $activePage='siting'; $settings=getSettings();
$extraScripts='<script src="'.BASE_URL.'/assets/js/planning.js?v='.(@filemtime(__DIR__.'/../assets/js/planning.js') ?: time()).'"></script>';
include '../includes/header.php';
include '../includes/sidebar.php';
$cities = array_column(dbAll('SELECT DISTINCT city FROM barangays ORDER BY city'), 'city');
?>
<meta name="base-url" content="<?= BASE_URL ?>"><meta name="csrf" content="<?= csrf() ?>">
<div class="admin-wrap"><div class="content">
  <?= breadcrumbs([['label'=>'Admin','url'=>BASE_URL.'/admin/dashboard.php'],['label'=>'Siting Optimiser']]) ?>
  <div class="d-flex align-items-start justify-content-between mb-3 flex-wrap gap-3">
    <div>
      <h1 style="font-size:1.7rem;margin:0">Siting Optimiser</h1>
      <p class="plan-note mb-0">Find where new stations would help the most people.</p>
    </div>
    <a class="btn btn-outline-secondary" id="dl-plan" href="#"><i class="bi bi-download me-1"></i>Download plan (CSV)</a>
  </div>

  <div class="plan-controls">
    <div><label class="lbl" for="f-city">City</label>
      <select id="f-city" class="inp" data-change="run">
        <option value=""><?= clean(implode(' and ', $cities)) ?></option>
        <?php foreach($cities as $c): ?><option value="<?= clean($c) ?>"><?= clean($c) ?></option><?php endforeach; ?>
      </select></div>
    <div><label class="lbl" for="f-goal">Who to help</label>
      <select id="f-goal" class="inp" data-change="run">
        <option value="gap">No charger nearby</option>
        <option value="thin">No charger, or too few ports</option>
      </select></div>
    <div><label class="lbl" for="f-p">New stations to build</label>
      <input type="number" id="f-p" class="inp" value="5" min="1" max="25" step="1" inputmode="numeric" data-input="runSoon"></div>
    <div><label class="lbl" for="f-r">A charger counts as nearby within</label>
      <select id="f-r" class="inp" data-change="run">
        <option value="0.5">500 m (short walk)</option><option value="1" selected>1 km</option><option value="1.5">1.5 km</option>
        <option value="2">2 km</option><option value="3">3 km (short drive)</option>
      </select></div>
  </div>

  <ul class="nav nav-tabs plan-tabs" role="tablist">
    <li role="presentation"><button type="button" class="nav-link active" role="tab" id="t-sites" data-bs-toggle="tab" data-bs-target="#sites" aria-controls="sites" aria-selected="true">Suggested sites</button></li>
    <li role="presentation"><button type="button" class="nav-link" role="tab" id="t-many" data-bs-toggle="tab" data-bs-target="#many" aria-controls="many" aria-selected="false">How many to build</button></li>
    <li role="presentation"><button type="button" class="nav-link" role="tab" id="t-left" data-bs-toggle="tab" data-bs-target="#left" aria-controls="left" aria-selected="false">Still left out</button></li>
    <li role="presentation"><button type="button" class="nav-link" role="tab" id="t-method" data-bs-toggle="tab" data-bs-target="#method" aria-controls="method" aria-selected="false">Method</button></li>
  </ul>

  <div class="tab-content">
    <div class="tab-pane show active" id="sites" role="tabpanel" aria-labelledby="t-sites" tabindex="0">
      <p class="plan-lead" id="lead" aria-live="polite">Loading…</p>
      <p class="plan-note">Each site is the centre of an area, not an exact address. Population figures are estimates, so check them against official PSA numbers before spending.</p>
      <div class="row g-3 mb-3" id="metrics"></div>
      <div class="plan-split">
        <div class="card-s"><div class="plan-map" id="map"></div><div class="plan-legend" id="legend"></div></div>
        <div class="card-s"><div class="card-hd"><span>Build in this order</span></div><ol class="plan-list" id="list"></ol></div>
      </div>
    </div>

    <div class="tab-pane" id="many" role="tabpanel" aria-labelledby="t-many" tabindex="0">
      <p class="plan-lead" id="m-lead"></p>
      <p class="plan-note">Each new station goes where it reaches the most people not already covered, so the gains get smaller as you go.</p>
      <div id="m-body">
        <div class="card-s mb-3"><div class="card-hd"><span>People reached by number of new stations</span></div><div class="card-bd"><div style="height:280px"><canvas id="curve" role="img" aria-label="People reached by number of new stations. The table below has the same figures."></canvas></div></div></div>
        <div class="card-s"><div style="overflow-x:auto"><table class="tbl w-100"><thead><tr><th scope="col">Stations</th><th scope="col">Next site</th><th scope="col">People it adds</th><th scope="col">People reached in total</th><th scope="col"></th></tr></thead><tbody id="m-tbl"></tbody></table></div></div>
      </div>
    </div>

    <div class="tab-pane" id="left" role="tabpanel" aria-labelledby="t-left" tabindex="0">
      <p class="plan-lead" id="l-lead"></p>
      <div class="card-s" id="l-card"><div style="overflow-x:auto"><table class="tbl w-100"><thead><tr><th scope="col">Area</th><th scope="col">Rating</th><th scope="col">Residents</th><th scope="col">Nearest charger today</th></tr></thead><tbody id="l-tbl"></tbody></table></div></div>
    </div>

    <div class="tab-pane" id="method" role="tabpanel" aria-labelledby="t-method" tabindex="0">
      <div class="card-s mb-3"><div class="card-bd plan-help">
        <h2>How sites are chosen</h2>
        <p>Every area centre is a possible site. The optimiser picks the one that brings the most people within reach of a charger, then repeats for whoever is left. People who already have a charger nearby are not counted as a gain.</p>
        <h2>What it does not know</h2>
        <ul>
          <li>How many residents own an electric vehicle. There is no registration data, so everyone counts equally.</li>
          <li>Land cost, power supply, parking space, traffic or permits. Use the list as a shortlist to investigate.</li>
          <li>Road distance. It measures in a straight line between area centres.</li>
        </ul>
      </div></div>
      <div class="card-s"><div class="card-hd"><span>For technical review</span></div><div class="card-bd plan-help">
        <p>This is the maximal covering location problem. The page uses a greedy method. You can check it against simulated annealing, which searches a different form of the same problem (a QUBO). Both run on ordinary hardware; nothing here uses a quantum computer. The QUBO file can be loaded into D-Wave Ocean or Qiskit.</p>
        <div class="d-flex gap-2 flex-wrap mb-3">
          <button type="button" class="btn btn-sm btn-outline-secondary" data-click="compare"><i class="bi bi-bar-chart me-1"></i>Compare the two methods</button>
          <a class="btn btn-sm btn-outline-secondary" id="dl-qubo" href="#"><i class="bi bi-download me-1"></i>Download QUBO (JSON)</a>
        </div>
        <div id="cmp" aria-live="polite"></div>
      </div></div>
    </div>
  </div>
</div></div>
<?php include '../includes/footer.php'; ?>
<script>
const BASE='<?= BASE_URL ?>';
const FIELDS={city:'f-city',goal:'f-goal',p:'f-p',radius:'f-r'};
let data=null, chart=null, asked=0;
const el=id=>document.getElementById(id);
const within=()=>PLAN.km(el('f-r').value);
const api=action=>`${BASE}/api/siting.php?`+new URLSearchParams({action,...PLAN.values(FIELDS)});

const R=APP.rules;
const V=APP.forms.attach({'f-p':[R.required('New stations'),R.whole('New stations'),R.range(1,25,'New stations')]});

function names(list){
  const n=list.map(a=>APP.esc(a.name));
  return n.length<=4 ? n.join(', ') : n.slice(0,3).join(', ')+` and ${n.length-3} more`;
}
function popup(a,isSite){
  return isSite
    ? `<b>${+a.rank}. ${APP.esc(a.name)}</b>, ${APP.esc(a.city)}<br>Adds ${PLAN.n(a.gain)} people<br>Reaches ${names(a.areas)}`
    : `<b>${APP.esc(a.name)}</b>, ${APP.esc(a.city)}<br>${PLAN.pill(a.status)}<br>${PLAN.n(a.population)} residents<br>`
      +(a.site?`Reached by suggested site ${+a.site}`:(a.target?'Not reached by this plan':`Nearest: ${APP.esc(a.nearest||'none')} (${PLAN.km(a.nearest_km)})`));
}

async function run(){
  if(!V.validateAll()) return;
  const mine=++asked;
  PLAN.writeUrl(FIELDS);
  el('dl-plan').href=api('csv'); el('dl-qubo').href=api('qubo'); el('cmp').innerHTML='';
  const r=await APP.get(api('solve'));
  if(mine!==asked) return;   // a newer choice is already loading
  if(!r.success){ el('lead').textContent=''; APP.errorState({boxId:'metrics'},r.message,'run'); return; }
  data=r.data;
  sites(); many(); left();
}

function sites(){
  const t=data.totals, g=data.target, n=data.sites.length, thin=el('f-goal').value==='thin';
  const who=thin?'people who have no charger nearby or too few ports':`people who have no charger within ${within()}`;
  el('lead').textContent=!g.population
    ? `Everyone already has a charger within ${within()}.`
    : `${PLAN.count(n,'new station')} would reach ${g.reached===g.population?"all":PLAN.n(g.reached)+" of the"} ${PLAN.n(g.population)} ${who}.`
      +(n<data.requested?` ${n===1?'One is':n+' are'} enough; more would add nobody.`:'');
  el('metrics').innerHTML=
    PLAN.metric('bi-people','People helped',PLAN.n(g.reached),`${PLAN.pct(g.reached,g.population)}% of those in need`)
   +PLAN.metric('bi-geo-alt','Areas helped',`${g.areas_reached} of ${g.areas}`,'areas in need')
   +PLAN.metric('bi-ev-station','Can reach a charger now',Math.round(t.reach_pct)+'%',`within ${within()}`)
   +PLAN.metric('bi-check-circle','After building',Math.round(data.after_pct)+'%',`within ${within()}`);
  PLAN.drawMap('map',{areas:data.areas,stations:data.stations,sites:data.sites,radius:+el('f-r').value,popup});
  el('legend').innerHTML=PLAN.legend(true);
  el('list').innerHTML=n?data.sites.map(s=>`<li><span class="plan-num" aria-hidden="true">${+s.rank}</span><div>
      <h3>${APP.esc(s.name)} <small>${APP.esc(s.city)}</small></h3>
      <p>Adds <b>${PLAN.n(s.gain)} people</b> in ${names(s.areas)}. The nearest charger today is ${APP.esc(s.nearest||'unknown')}, ${PLAN.km(s.nearest_km)} away.</p>
      <button type="button" class="btn btn-sm btn-outline-secondary me-1 mb-1" data-click="focus" data-args="${APP.args('site'+s.barangay_id)}">Show on map</button>
      <a class="btn btn-sm btn-outline-secondary mb-1" href="${APP.esc(PLAN.addUrl(s))}">Add station here</a></div></li>`).join('')
    :`<li><span></span><div><p>No new sites are needed for this goal. ${thin?'Try a shorter distance.':'Try a shorter distance, or include areas with too few ports.'}</p>
      ${thin?'':'<button type="button" class="btn btn-sm btn-green" data-click="widen">Include areas with too few ports</button>'}</div></li>`;
}

function many(){
  const c=data.curve;
  el('m-body').hidden=!c.length;
  if(!c.length){ el('m-lead').textContent='No new stations are needed for this goal.'; return; }
  // The first point where most of what is achievable is already done.
  const last=c[c.length-1], knee=c.find(x=>x.total>=last.total*.8)||last;
  el('m-lead').textContent=knee.n===last.n
    ? `${PLAN.count(last.n,'station')} would reach everyone who can be reached: ${PLAN.n(last.total)} people.`
    : `The first ${PLAN.count(knee.n,'station')} would reach ${PLAN.n(knee.total)} people. Reaching all ${PLAN.n(last.total)} takes ${last.n}.`;
  const now=+el('f-p').value;
  el('m-tbl').innerHTML=c.map(x=>`<tr${x.n===now?' style="background:var(--blue-lite)"':''}><td><b>${+x.n}</b></td><td>${APP.esc(x.name)}<div style="font-size:.8rem;color:var(--muted)">${APP.esc(x.city)}</div></td>
      <td>${PLAN.n(x.gain)}</td><td>${PLAN.n(x.total)} (${Math.round(x.pct)}%)</td>
      <td>${x.n===now?'Current plan':`<button type="button" class="btn btn-sm btn-outline-secondary" data-click="use" data-args="[${+x.n}]">Plan ${PLAN.count(x.n,'station')}</button>`}</td></tr>`).join('');
  drawCurve();
}
function drawCurve(){
  if(chart) chart.destroy();
  chart=null;
  if(typeof Chart==='undefined'||!data?.curve.length||!el('curve').offsetParent) return;
  const c=data.curve, now=+el('f-p').value;
  Chart.defaults.color=APP.css('--muted');
  chart=new Chart(el('curve'),{type:'bar',data:{labels:c.map(x=>x.n),datasets:[{data:c.map(x=>x.total),maxBarThickness:44,borderRadius:3,
      backgroundColor:c.map(x=>APP.css(x.n<=now?'--blue':'--blue-line'))}]},
    options:{responsive:true,maintainAspectRatio:false,plugins:{legend:{display:false},tooltip:{callbacks:{
        title:i=>PLAN.count(i[0].label,'new station'),label:i=>`${PLAN.n(i.raw)} people reached`}}},
      scales:{x:{title:{display:true,text:'New stations'},grid:{display:false}},y:{beginAtZero:true,grid:{color:APP.css('--border')},ticks:{callback:v=>PLAN.n(v)}}}}});
}

function left(){
  const rows=data.areas.filter(a=>a.target&&!a.site).sort((a,b)=>b.population-a.population);
  const pop=rows.reduce((n,a)=>n+a.population,0);
  el('l-card').hidden=!rows.length;
  el('l-lead').textContent=rows.length
    ? `${PLAN.n(pop)} people in ${PLAN.count(rows.length,'area')} would still be left out of this plan.`
    : (data.target.population?'This plan reaches every area in need.':'No area is left out.');
  el('l-tbl').innerHTML=rows.map(a=>`<tr><td><b>${APP.esc(a.name)}</b><div style="font-size:.8rem;color:var(--muted)">${APP.esc(a.city)}</div></td>
    <td>${PLAN.pill(a.status)}</td><td>${PLAN.n(a.population)}</td><td>${PLAN.km(a.nearest_km)}<div style="font-size:.8rem;color:var(--muted)">${APP.esc(a.nearest||'')}</div></td></tr>`).join('');
}

function compare(){
  if(!V.validateAll()) return;
  return APP.withLock(this,async()=>{
    const r=await APP.get(api('compare'));
    if(!r.success){ APP.toast(r.message,'error'); return; }
    const [g,a]=r.data, gap=g.people-a.people;
    el('cmp').innerHTML=`<p><b>${gap===0?'Both methods reach the same number of people.':gap>0?`The greedy method reaches ${PLAN.n(gap)} more people.`:`Simulated annealing reaches ${PLAN.n(-gap)} more people.`}</b></p>
      <table class="tbl w-100"><thead><tr><th scope="col">Method</th><th scope="col">People reached</th><th scope="col">Time</th><th scope="col">Sites</th></tr></thead><tbody>
      ${r.data.map(m=>`<tr><td>${APP.esc(m.label)}</td><td>${PLAN.n(m.people)}</td><td>${+m.ms} ms</td><td>${APP.esc(m.sites.join(', '))||'None'}</td></tr>`).join('')}</tbody></table>`;
  },'Comparing…');
}

APP.on({run, compare, runSoon:APP.debounce(()=>run(),350), focus:k=>PLAN.focus(k),
  widen(){ el('f-goal').value='thin'; run(); },
  use(n){ el('f-p').value=n; run(); PLAN.openTab('sites'); }});
PLAN.readUrl(FIELDS);
PLAN.tabs(id=>{ if(id==='sites') PLAN.resize(); if(id==='many') drawCurve(); });
document.addEventListener('themechange',()=>{ if(data){ sites(); drawCurve(); } });
run();
</script>
