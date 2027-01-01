<?php
require_once '../config/config.php';
requireAdmin();
$pageTitle='Urban Planner'; $activePage='planner';
$usesCharts=true;
$extraScripts=implode('', array_map(fn($f)=>'<script src="'.asset("js/$f.js").'"></script>', ['planning','plansim','planner']));
include '../includes/header.php';
include '../includes/sidebar.php';
$cities = array_column(dbAll('SELECT DISTINCT city FROM barangays ORDER BY city'), 'city');
$tabs = ['today'=>'Today','compare'=>'Compare plans','mine'=>'My plan','sure'=>'How sure is this?','areas'=>'All areas','method'=>'Method'];
?>
<div class="admin-wrap"><div class="content">
  <?= breadcrumbs([['label'=>'Admin','url'=>BASE_URL.'/admin/dashboard.php'],['label'=>'Urban Planner']]) ?>
  <div class="d-flex align-items-start justify-content-between mb-3 flex-wrap gap-3">
    <div>
      <h1 style="font-size:1.7rem;margin:0">Urban Planner</h1>
      <p class="plan-note mb-0">See where chargers are missing, compare ways to fix it, and shape your own plan. Nothing here changes a real station.</p>
    </div>
    <div class="dropdown">
      <button type="button" class="btn btn-outline-secondary dropdown-toggle" data-bs-toggle="dropdown" aria-expanded="false"><i class="bi bi-download me-1"></i>Download</button>
      <ul class="dropdown-menu dropdown-menu-end">
        <li><button type="button" class="dropdown-item" data-click="downloadCompare">Plan comparison (CSV)</button></li>
        <li id="dl-mine" hidden><button type="button" class="dropdown-item" data-click="downloadMine">My plan (CSV)</button></li>
        <li><a class="dropdown-item" id="dl-areas" href="#">Area ratings today (CSV)</a></li>
        <li><a class="dropdown-item" href="<?= BASE_URL ?>/api/export.php?format=csv">All stations (CSV)</a></li>
        <li><a class="dropdown-item" href="<?= BASE_URL ?>/api/export.php?format=geojson">All stations (GeoJSON)</a></li>
      </ul>
    </div>
  </div>

  <div class="plan-controls">
    <div><label class="lbl" for="c-city">City</label>
      <select id="c-city" class="inp" data-change="city">
        <option value=""><?= clean(implode(' and ', $cities)) ?></option>
        <?php foreach($cities as $c): ?><option value="<?= clean($c) ?>"><?= clean($c) ?></option><?php endforeach; ?>
      </select></div>
    <div class="plan-range"><label class="lbl" for="c-radius">A charger counts as nearby within</label>
      <div class="plan-row"><input type="range" id="s-radius" class="form-range" min="0.2" max="10" step="0.1" value="1" aria-label="Distance in kilometres">
        <input type="number" id="c-radius" class="inp" value="1" min="0.2" max="25" step="0.1" inputmode="decimal"><span>km</span></div></div>
    <div class="plan-range"><label class="lbl" for="c-ports">New ports to add in total</label>
      <div class="plan-row"><input type="range" id="s-ports" class="form-range" min="2" max="60" step="1" value="20" aria-label="New ports in total">
        <input type="number" id="c-ports" class="inp" value="20" min="2" max="60" step="1" inputmode="numeric"></div></div>
    <div><label class="lbl" for="c-size">Ports at each new station</label>
      <input type="number" id="c-size" class="inp plan-ports" value="2" min="1" max="20" step="1" inputmode="numeric" data-change="size"></div>
    <div class="plan-range"><label class="lbl" for="c-weight">What matters more</label>
      <input type="range" id="c-weight" class="form-range" min="0" max="100" step="5" value="25" aria-describedby="weight-text" data-input="weight">
      <div class="plan-ends"><span>A charger nearby</span><b id="weight-text"></b><span>Enough ports</span></div></div>
    <div class="plan-check"><label><input type="checkbox" id="c-rings" class="form-check-input me-1" data-change="rings">Show the range of every station</label>
      <label><input type="checkbox" id="c-scale" class="form-check-input me-1" data-change="scale" checked>Stations with more ports reach farther</label></div>
  </div>

  <ul class="nav nav-tabs plan-tabs" role="tablist">
    <?php foreach($tabs as $id=>$label): $on=$id==='today'; ?>
    <li role="presentation"><button type="button" class="nav-link<?= $on?' active':'' ?>" role="tab" id="t-<?= $id ?>" data-bs-toggle="tab" data-bs-target="#<?= $id ?>" aria-controls="<?= $id ?>" aria-selected="<?= $on?'true':'false' ?>"><?= $label ?></button></li>
    <?php endforeach; ?>
  </ul>

  <p class="plan-lead" id="lead" aria-live="polite">Loading…</p>
  <p class="plan-note" id="sub">Population is the 2020 census, and distances are straight lines. Check each site before making a spending decision.</p>
  <div class="row g-3 mb-3" id="metrics"></div>

  <div class="plan-split" id="split" data-user="<?= currentUserId() ?>">
    <div class="card-s" id="mapcard">
      <div class="plan-tools">
        <b id="m-title" class="me-1"></b>
        <button type="button" class="btn btn-sm btn-green" id="t-add" data-click="addTrial" aria-pressed="false"><i class="bi bi-plus-lg me-1" aria-hidden="true"></i>Add a station</button>
        <div class="btn-group btn-group-sm" id="t-view" role="group" aria-label="What the map shows" hidden>
          <button type="button" class="btn btn-outline-secondary" data-view="plan" data-click="setView" data-args='["plan"]'>With the plan</button>
          <button type="button" class="btn btn-outline-secondary" data-view="today" data-click="setView" data-args='["today"]'>Today</button>
        </div>
        <span class="plan-hint" id="t-hint" aria-live="polite"></span>
      </div>
      <div class="plan-map" id="map"></div><div class="plan-legend" id="legend"></div>
    </div>

    <div class="tab-content">
      <div class="tab-pane show active" id="today" role="tabpanel" aria-labelledby="t-today" tabindex="0">
        <div class="card-s mb-3">
          <div class="card-hd"><span>Where ports are needed</span>
            <select id="n-sort" class="inp plan-sort" aria-label="Order of areas" data-change="needs"><option value="">Most people affected</option><option value="crowd">Most crowded</option></select></div>
          <ul class="plan-list" id="priority"></ul>
        </div>
        <div class="card-s"><div class="card-hd"><span>By city</span></div><div class="card-bd" id="bycity"></div></div>
      </div>

      <div class="tab-pane" id="compare" role="tabpanel" aria-labelledby="t-compare" tabindex="0">
        <div class="card-s mb-3">
          <div class="card-hd"><span>Plans, best first</span><small class="plan-soft" id="r-budget"></small></div>
          <div class="plan-never" id="never" hidden></div>
          <ol class="plan-list" id="race"></ol>
        </div>
        <div class="card-s"><div class="card-hd"><span id="g-title">What each step adds</span></div>
          <div class="card-bd"><div style="height:230px"><canvas id="growth" role="img" aria-label="Share of residents with a charger nearby and with enough ports after each step. The list below has the same figures."></canvas></div>
            <p class="plan-note mt-2 mb-0" id="g-note"></p>
            <details class="mt-2"><summary>Every step</summary><ol class="plan-steps" id="g-list"></ol></details></div></div>
      </div>

      <div class="tab-pane" id="mine" role="tabpanel" aria-labelledby="t-mine" tabindex="0">
        <div class="card-s">
          <div class="card-hd"><span>My plan</span><small class="plan-soft" id="t-count"></small></div>
          <div class="px-3 pt-2"><p class="plan-versus" id="versus" aria-live="polite"></p>
            <p class="plan-soft mb-2" id="t-sum" aria-live="polite"></p>
            <button type="button" class="btn btn-sm btn-green me-1 mb-2" data-click="suggest">Suggest the next station</button>
            <button type="button" class="btn btn-sm btn-outline-secondary mb-2" id="t-reset" data-click="reset" hidden>Clear plan</button></div>
          <ul class="plan-list" id="t-list"></ul>
        </div>
      </div>

      <div class="tab-pane" id="sure" role="tabpanel" aria-labelledby="t-sure" tabindex="0">
        <div class="plan-controls">
          <div style="max-width:420px"><label class="lbl" for="u-spread">How wrong could the figures be?</label>
            <select id="u-spread" class="inp" data-change="sure">
              <option value="0.1">A little: up to 10% either way</option>
              <option value="0.25" selected>Somewhat: up to 25% either way</option>
              <option value="0.5">A lot: up to 50% either way</option>
            </select></div>
          <p class="plan-note mb-0" style="flex:3 1 320px;max-width:70ch">The simulation runs 100 times. Each run changes the nearby distance and every area's population at random within this limit, and turns "more ports reach farther" on or off.</p>
        </div>
        <div class="plan-two">
          <div class="card-s"><div class="card-hd"><span>Which plan comes first</span></div>
            <div style="overflow-x:auto"><table class="tbl w-100"><thead><tr><th scope="col">Plan</th><th scope="col">Came first</th><th scope="col">Average score</th><th scope="col">Usual range</th></tr></thead><tbody id="u-plans"></tbody></table></div></div>
          <div class="card-s"><div class="card-hd"><span>Sites that stay good choices</span><button type="button" class="btn btn-sm btn-outline-secondary" id="u-use" data-click="useStrong" hidden>Use the strong sites</button></div>
            <p class="plan-soft px-3 pt-2 mb-0" id="u-note"></p>
            <div style="overflow-x:auto"><table class="tbl w-100"><thead><tr><th scope="col">Site</th><th scope="col">Chosen in</th><th scope="col">Result</th></tr></thead><tbody id="u-sites"></tbody></table></div></div>
        </div>
      </div>

      <div class="tab-pane" id="areas" role="tabpanel" aria-labelledby="t-areas" tabindex="0">
        <div class="plan-controls">
          <div><label class="lbl" for="a-show">Show ratings</label><select id="a-show" class="inp" data-change="refresh"></select></div>
          <div><label class="lbl" for="a-q">Find an area</label><input type="search" id="a-q" class="inp" maxlength="60" placeholder="e.g. Tondo" data-input="table"></div>
          <div><label class="lbl" for="a-status">Rating</label><select id="a-status" class="inp" data-change="table"></select></div>
          <div><label class="lbl" for="a-sort">Sort by</label><select id="a-sort" class="inp" data-change="table">
            <option value="">Most urgent</option><option value="population">Most residents</option><option value="nearest_km">Farthest from a charger</option><option value="people_per_port">Most residents per port</option><option value="name">Name</option></select></div>
        </div>
        <div class="card-s mb-3"><div class="px-3 py-2 border-bottom" id="a-count" style="font-size:.875rem;font-weight:600" aria-live="polite"></div>
          <div style="overflow-x:auto"><table class="tbl w-100">
            <thead><tr><th scope="col">Area</th><th scope="col">Rating</th><th scope="col">Residents</th><th scope="col">Nearest charger</th><th scope="col">Stations nearby</th><th scope="col">Ports nearby</th><th scope="col">Residents per port</th><th scope="col">Ports needed</th></tr></thead>
            <tbody id="a-tbl"></tbody></table></div></div>
        <div class="card-s" style="max-width:640px"><div class="card-hd"><span>Other cities</span></div>
          <div class="card-bd"><p class="plan-soft mb-0"><b id="o-lead"></b> STARQE has no population data for them, so they cannot be rated. Their stations still count for a <?= clean(implode(' or ', $cities)) ?> area when they are close enough.</p></div>
          <table class="tbl w-100"><thead><tr><th scope="col">City</th><th scope="col">Stations</th><th scope="col">Ports</th></tr></thead><tbody id="o-tbl"></tbody></table></div>
      </div>

      <div class="tab-pane" id="method" role="tabpanel" aria-labelledby="t-method" tabindex="0">
        <div class="card-s mb-3"><div class="card-bd plan-help">
          <h2>What the ratings mean</h2>
          <ul>
            <li><b>No charger nearby:</b> no station within the distance you chose.</li>
            <li><b>Too few ports:</b> a station is nearby, but so many people share it that residents get less than half of today's average number of ports.</li>
            <li><b>Served:</b> everything else. This is what "enough ports" means on this page.</li>
          </ul>
          <p>Each station's ports are shared among everyone who can reach it, and an area adds up its share from every station nearby. Plans are judged by today's average. Otherwise each new port would raise the bar.</p>
          <h2>How plans are scored</h2>
          <p>The score runs from 0 to 100. It combines the share of residents with a charger nearby and the share with enough ports, weighted by the "What matters more" slider. Level scores are settled by who has a charger nearby, then by enough ports, then by ports per resident.</p>
          <h2>The five plans</h2>
          <ul id="h-plans"></ul>
          <p>Every plan adds the same number of ports, one step at a time, and each step is the best available at that moment. "Best" means the best of these five, not the best plan possible.</p>
          <h2>How ports change the range</h2>
          <p>With <b>Stations with more ports reach farther</b> ticked, four times the ports doubles the range. A new station is compared with a typical one, which has <span id="typical">the usual number of ports</span>. An existing station is compared with the ports it has today.</p>
          <p>This is an assumption, not a measurement, and it favours adding ports to existing stations. Compare plans tells you how the leading plan would score without it.</p>
          <h2>What it does not know</h2>
          <ul>
            <li>How many residents own an electric vehicle. There is no registration data, so everyone counts equally.</li>
            <li>Land cost, power supply, parking space, traffic, flooding or permits. Treat the sites as a shortlist to investigate.</li>
            <li>Road distance. It measures in a straight line from the centre of each area. In a large area such as Tondo, some residents live well away from the centre.</li>
            <li>Whether a station is busy or under maintenance today. All stations count, because planning looks past temporary closures.</li>
            <li>Manila is rated by its 16 districts, not its roughly 900 barangays.</li>
          </ul>
        </div></div>
        <div class="card-s"><div class="card-hd"><span>For technical review</span></div><div class="card-bd plan-help">
          <p>Reaching the most people with a set number of stations is the maximal covering location problem. You can check the greedy method against simulated annealing, which searches a different form of the same problem (a QUBO). Both run on ordinary hardware; nothing here uses a quantum computer. The QUBO file can be loaded into D-Wave Ocean or Qiskit. Both tools use your city, distance and ports, but not your own plan or ruled-out areas.</p>
          <div class="d-flex gap-2 flex-wrap mb-3">
            <button type="button" class="btn btn-sm btn-outline-secondary" data-click="methods"><i class="bi bi-bar-chart me-1"></i>Compare the two methods</button>
            <a class="btn btn-sm btn-outline-secondary" id="dl-qubo" href="#"><i class="bi bi-download me-1"></i>Download QUBO (JSON)</a>
          </div>
          <div id="cmp" aria-live="polite"></div>
        </div></div>
      </div>
    </div>
  </div>
</div></div>
<?php include '../includes/footer.php'; ?>
