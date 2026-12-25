<?php
require_once '../config/config.php';
requireAdmin();
$pageTitle='Siting Optimiser'; $activePage='siting'; $settings=getSettings();
include '../includes/header.php';
include '../includes/sidebar.php';
$cities = dbAll('SELECT DISTINCT city FROM barangays ORDER BY city');
?>
<meta name="base-url" content="<?= BASE_URL ?>"><meta name="csrf" content="<?= csrf() ?>">
<div class="admin-wrap"><div class="content">
  <?= breadcrumbs([['label'=>'Admin','url'=>BASE_URL.'/admin/dashboard.php'],['label'=>'Siting Optimiser']]) ?>
  <div class="mb-4">
    <h1 style="font-size:1.7rem;margin:0">Siting Optimiser</h1>
    <p style="font-size:.85rem;color:var(--muted);margin:.2rem 0 0">
      Where should the next charging stations go? Solves the maximal covering location problem
      over barangay demand, with a quantum-ready solver boundary.
    </p>
  </div>

  <!-- Stated at the top rather than in a footnote. A planner reading a
       recommendation needs to know what it rests on before they act. -->
  <div class="card-s mb-3" style="background:var(--bg-soft)">
    <div class="card-bd" style="padding:.8rem 1rem;font-size:.82rem;color:var(--muted)">
      <i class="bi bi-info-circle me-1"></i>
      <b>Demand is a proxy.</b> <code>ev_registrations</code> is unpopulated, so barangay population
      stands in for charging demand — this assumes EV ownership is uniform per capita, which it is not.
      <b>No quantum hardware is involved:</b> both solvers below are classical. The QUBO export is the
      handoff point where a quantum backend would take over.
    </div>
  </div>

  <div class="card-s mb-4">
    <div class="card-hd"><i class="bi bi-sliders" style="color:var(--blue-text)"></i><span>Scenario</span></div>
    <div class="card-bd">
      <div class="row g-3 align-items-end">
        <div class="col-6 col-lg-3">
          <label class="lbl" for="f-city">Scope</label>
          <select id="f-city" class="form-select form-select-sm">
            <option value="">All cities</option>
            <?php foreach($cities as $c): ?>
            <option value="<?= clean($c['city']) ?>"><?= clean($c['city']) ?></option>
            <?php endforeach; ?>
          </select>
        </div>
        <div class="col-6 col-lg-3">
          <label class="lbl" for="f-p">New stations (p)</label>
          <input type="number" id="f-p" class="form-control form-control-sm" value="5" min="1" max="25">
        </div>
        <div class="col-6 col-lg-3">
          <label class="lbl" for="f-r">Service radius (km)</label>
          <input type="number" id="f-r" class="form-control form-control-sm" value="1.5" min="0.2" max="25" step="0.1">
        </div>
        <div class="col-6 col-lg-3">
          <label class="lbl" for="f-s">Solver backend</label>
          <select id="f-s" class="form-select form-select-sm">
            <option value="greedy">Classical greedy</option>
            <option value="annealing">Simulated annealing (QUBO)</option>
          </select>
        </div>
      </div>
      <div class="d-flex gap-2 mt-3 flex-wrap">
        <button class="btn-green btn btn-sm" type="button" id="btn-run" data-click="runSolver"><i class="bi bi-play-fill me-1"></i>Run</button>
        <button class="btn btn-outline-secondary btn-sm" type="button" id="btn-compare" data-click="compare"><i class="bi bi-bar-chart me-1"></i>Compare both solvers</button>
        <button class="btn btn-outline-secondary btn-sm" type="button" id="btn-qubo"><i class="bi bi-download me-1"></i>Export QUBO</button>
      </div>
    </div>
  </div>

  <div id="out"></div>

  <div class="card-s mt-4">
    <div class="card-hd"><i class="bi bi-diagram-3" style="color:var(--blue-text)"></i><span>Pipeline</span></div>
    <div class="card-bd" style="font-size:.85rem;color:var(--muted)">
      <code>demand &rarr; candidates &rarr; coverage matrix &rarr; QUBO &rarr; <b style="color:var(--blue-text)">solver</b> &rarr; evaluation</code>
      <p class="mb-0 mt-2">
        Only the solver stage is backend-specific. Everything to its left is classical data preparation
        that stays identical regardless of what solves the problem, and the evaluation to its right
        measures true union coverage rather than the QUBO's approximation — so results from any backend
        are directly comparable. A quantum annealer or QAOA circuit consumes the exported
        <code>Q</code> matrix unchanged.
      </p>
    </div>
  </div>
</div></div>
<?php include '../includes/footer.php'; ?>
<script>
const BASE='<?= BASE_URL ?>';
const out=document.getElementById('out');
const qs=()=>`city=${encodeURIComponent(document.getElementById('f-city').value)}`
  +`&p=${document.getElementById('f-p').value}`
  +`&radius=${document.getElementById('f-r').value}`;

function fmt(n){ return (+n).toLocaleString('en-PH'); }

function resultCard(d){
  const r=d.result, pr=d.problem;
  const rows=d.sites.map((s,i)=>`<tr>
      <td style="width:2.5rem;color:var(--muted)">${i+1}</td>
      <td><b>${APP.esc(s.name)}</b><div style="font-size:.78rem;color:var(--muted)">${APP.esc(s.city)}${s.existing_stations?' · '+s.existing_stations+' existing':''}</div></td>
      <td class="text-end">${s.reach_count}</td>
      <td class="text-end"><b>${fmt(s.reach_population)}</b></td>
    </tr>`).join('');
  return `<div class="card-s mb-3">
    <div class="card-hd"><i class="bi bi-geo-alt-fill" style="color:var(--blue-text)"></i>
      <span>${APP.esc(d.solver.label)}</span>
      <span class="ms-auto" style="font-size:.78rem;color:var(--muted)">${r.runtime_ms} ms · ${fmt(pr.qubo_terms)} QUBO terms</span></div>
    <div class="card-bd">
      <div class="row g-3 mb-3">
        <div class="col-6 col-lg-3"><div class="m-val">${r.pct}%</div><div class="m-lbl">of unserved demand reached</div></div>
        <div class="col-6 col-lg-3"><div class="m-val">${fmt(r.newly_covered)}</div><div class="m-lbl">people newly in range</div></div>
        <div class="col-6 col-lg-3"><div class="m-val">${r.covered_brgys}/${r.unserved_brgys}</div><div class="m-lbl">unserved barangays reached</div></div>
        <div class="col-6 col-lg-3"><div class="m-val">${pr.candidates}</div><div class="m-lbl">candidate sites considered</div></div>
      </div>
      <div style="overflow-x:auto"><table class="table table-sm align-middle mb-0">
        <thead><tr><th></th><th>Recommended barangay</th><th class="text-end">Reaches</th><th class="text-end">Population</th></tr></thead>
        <tbody>${rows}</tbody></table></div>
      <p class="mb-0 mt-2" style="font-size:.76rem;color:var(--light)">${APP.esc(d.solver.note)}</p>
    </div></div>`;
}

const R=APP.rules;
const SCENARIO_V=APP.forms.attach({
  'f-p':[R.required('New stations'),R.whole('New stations'),R.range(1,25,'New stations')],
  'f-r':[R.required('Service radius'),R.range(0.2,25,'Service radius')],
});

async function run(solver){
  out.innerHTML='<div class="card-s"><div class="card-bd text-center" style="padding:2rem"><span class="spin-sm"></span>Solving…</div></div>';
  const res=await APP.get(`${BASE}/api/siting.php?${qs()}&solver=${solver}`);
  if(!res.success){ out.innerHTML=`<div class="alert alert-danger">${APP.esc(res.message)}</div>`; return; }
  out.innerHTML=resultCard(res.data);
}

async function compare(){
  out.innerHTML='<div class="card-s"><div class="card-bd text-center" style="padding:2rem"><span class="spin-sm"></span>Running both backends…</div></div>';
  const [g,a]=await Promise.all([
    APP.get(`${BASE}/api/siting.php?${qs()}&solver=greedy`),
    APP.get(`${BASE}/api/siting.php?${qs()}&solver=annealing`)
  ]);
  if(!g.success||!a.success){ out.innerHTML='<div class="alert alert-danger">One of the backends failed.</div>'; return; }
  // The gap between the two is the measurement that matters: greedy
  // optimises true union coverage, annealing optimises the QUBO, so the
  // difference is what the pairwise approximation costs — and a quantum
  // annealer would inherit exactly that same approximation.
  const gap=(g.data.result.pct-a.data.result.pct).toFixed(1);
  const verdict = Math.abs(gap)<0.05
    ? 'Both backends found solutions of equal coverage on this instance.'
    : (gap>0 ? `Greedy reached ${gap} percentage points more demand.`
             : `Annealing reached ${Math.abs(gap)} percentage points more demand.`);
  out.innerHTML=`<div class="card-s mb-3" style="background:var(--blue-lite)"><div class="card-bd" style="font-size:.85rem">
      <b>Backend comparison.</b> ${APP.esc(verdict)}
      Greedy optimises true union coverage directly; annealing minimises the QUBO, whose objective
      truncates union coverage at pairwise overlap. Any difference here is the cost of that
      approximation — and it is the same approximation a quantum annealer would be given.
    </div></div>`+resultCard(g.data)+resultCard(a.data);
}

// Each button checks the scenario, then holds until its answer arrives.
const guarded=fn=>function(){ if(SCENARIO_V.validateAll()) return APP.withLock(this,fn,'Working…'); };
APP.on({
  runSolver: guarded(()=>run(document.getElementById('f-s').value)),
  compare:   guarded(compare)
});
document.getElementById('btn-qubo').onclick=()=>{ if(SCENARIO_V.validateAll()) window.location=`${BASE}/api/siting.php?${qs()}&action=qubo`; };
run('greedy');
</script>
