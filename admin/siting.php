<?php
require_once '../config/config.php';
requireAdmin();
$pageTitle='Siting Optimiser'; $activePage='siting'; $settings=getSettings();
$extraScripts='<script src="'.BASE_URL.'/assets/js/planning.js?v='.(@filemtime(__DIR__.'/../assets/js/planning.js') ?: time()).'"></script>'
  .'<script src="'.BASE_URL.'/assets/js/siting.js?v='.(@filemtime(__DIR__.'/../assets/js/siting.js') ?: time()).'"></script>';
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
      <p class="plan-note mb-0">See where new stations would help the most people, then adjust the plan yourself.</p>
    </div>
    <button type="button" class="btn btn-outline-secondary" id="dl-plan" data-click="download"><i class="bi bi-download me-1"></i>Download plan (CSV)</button>
  </div>

  <div class="plan-controls">
    <div><label class="lbl" for="f-city">City</label>
      <select id="f-city" class="inp" data-change="city">
        <option value=""><?= clean(implode(' and ', $cities)) ?></option>
        <?php foreach($cities as $c): ?><option value="<?= clean($c) ?>"><?= clean($c) ?></option><?php endforeach; ?>
      </select></div>
    <div><label class="lbl" for="f-goal">Who to help</label>
      <select id="f-goal" class="inp" data-change="rerun">
        <option value="gap">No charger nearby</option>
        <option value="thin">No charger, or too few ports</option>
      </select></div>
    <div class="plan-range"><label class="lbl" for="f-p">New stations to build</label>
      <div class="plan-row"><input type="range" id="p-slide" class="form-range" min="1" max="25" step="1" value="5" aria-label="New stations to build">
        <input type="number" id="f-p" class="inp" value="5" min="1" max="25" step="1" inputmode="numeric"></div></div>
    <div class="plan-range"><label class="lbl" for="f-r">A charger counts as nearby within</label>
      <div class="plan-row"><input type="range" id="f-slide" class="form-range" min="0.2" max="10" step="0.1" value="1" aria-label="Range in kilometres">
        <input type="number" id="f-r" class="inp" value="1" min="0.2" max="25" step="0.1" inputmode="decimal"><span>km</span></div></div>
    <div><label class="lbl" for="f-ports">Ports at each new station</label>
      <input type="number" id="f-ports" class="inp plan-ports" value="2" min="1" max="255" step="1" inputmode="numeric" data-input="sizeLive" data-change="size"></div>
    <div class="plan-check"><label><input type="checkbox" id="f-rings" class="form-check-input me-1" data-change="rings">Show the range of every station</label>
      <label><input type="checkbox" id="f-scale" class="form-check-input me-1" data-change="scale" checked>Range follows ports</label></div>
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
      <p class="plan-versus" id="versus" aria-live="polite" hidden></p>
      <p class="plan-note">The optimiser suggests the centre of an area, not an exact address. Population figures are estimates, so check them against official PSA numbers before spending.</p>
      <div class="row g-3 mb-3" id="metrics"></div>
      <div class="plan-split">
        <div class="card-s" id="plan" data-user="<?= currentUserId() ?>">
          <div class="plan-tools">
            <button type="button" class="btn btn-sm btn-green" id="t-add" data-click="addSite" aria-pressed="false"><i class="bi bi-plus-lg me-1" aria-hidden="true"></i>Place my own site</button>
            <div class="btn-group btn-group-sm" id="t-view" role="group" aria-label="What the map shows">
              <button type="button" class="btn btn-outline-secondary" data-view="after" data-click="setView" data-args='["after"]'>After building</button>
              <button type="button" class="btn btn-outline-secondary" data-view="today" data-click="setView" data-args='["today"]'>Today</button>
            </div>
            <button type="button" class="btn btn-sm btn-outline-secondary" id="t-reset" data-click="reset" hidden>Reset plan</button>
            <span class="plan-hint" id="t-hint" aria-live="polite">Drag a numbered pin to move a site, or click an area to build there or rule it out.</span>
          </div>
          <div class="plan-map" id="map"></div><div class="plan-legend" id="legend"></div>
        </div>
        <div class="card-s"><div class="card-hd"><span>Build in this order</span>
            <button type="button" class="btn btn-sm btn-outline-secondary" id="t-trial" data-click="toTrial">Test in Coverage Planner</button></div>
          <div class="plan-never" id="never" hidden></div>
          <ol class="plan-list" id="list"></ol></div>
      </div>
    </div>

    <div class="tab-pane" id="many" role="tabpanel" aria-labelledby="t-many" tabindex="0">
      <p class="plan-lead" id="m-lead"></p>
      <p class="plan-note">Each new station goes where it reaches the most people not already covered, so the gains get smaller as you go. Click a bar to plan that many.</p>
      <div id="m-body">
        <div class="card-s mb-3"><div class="card-hd"><span>People reached by number of new stations</span></div><div class="card-bd"><div style="height:280px"><canvas id="curve" role="img" aria-label="People reached by number of new stations. The table below has the same figures."></canvas></div></div></div>
        <div class="card-s"><div style="overflow-x:auto"><table class="tbl w-100"><thead><tr><th scope="col">Stations</th><th scope="col">Next site</th><th scope="col">People it adds</th><th scope="col">People reached in total</th><th scope="col"></th></tr></thead><tbody id="m-tbl"></tbody></table></div></div>
      </div>
    </div>

    <div class="tab-pane" id="left" role="tabpanel" aria-labelledby="t-left" tabindex="0">
      <p class="plan-lead" id="l-lead"></p>
      <div class="card-s" id="l-card"><div style="overflow-x:auto"><table class="tbl w-100"><thead><tr><th scope="col">Area</th><th scope="col">Rating</th><th scope="col">Residents</th><th scope="col">Nearest charger today</th><th scope="col"></th></tr></thead><tbody id="l-tbl"></tbody></table></div></div>
    </div>

    <div class="tab-pane" id="method" role="tabpanel" aria-labelledby="t-method" tabindex="0">
      <div class="card-s mb-3"><div class="card-bd plan-help">
        <h2>How sites are chosen</h2>
        <p>Every area centre is a possible site. The optimiser picks the one that brings the most people within reach of a charger, then repeats for whoever is left. People who already have a charger nearby are not counted as a gain.</p>
        <h2>How your own changes work</h2>
        <p>Sites you place, move, keep or give a different number of ports stay as you set them. The optimiser fills the remaining stations around them and skips areas you ruled out. Your changes are kept in this browser until you reset the plan. Nothing here changes a real station.</p>
        <h2>How ports change the range</h2>
        <p>A typical station has <span id="typical">the usual number of ports</span> and reaches the distance you chose. Four times the ports doubles that range. This is an assumption, not a measurement. Untick <b>Range follows ports</b> to give every site the same range. "Too few ports" is rated as in the Coverage Planner, against today's average.</p>
        <h2>What it does not know</h2>
        <ul>
          <li>How many residents own an electric vehicle. There is no registration data, so everyone counts equally.</li>
          <li>Land cost, power supply, parking space, traffic or permits. Use the list as a shortlist to investigate.</li>
          <li>Road distance. It measures in a straight line between area centres.</li>
        </ul>
      </div></div>
      <div class="card-s"><div class="card-hd"><span>For technical review</span></div><div class="card-bd plan-help">
        <p>This is the maximal covering location problem. The page uses a greedy method. You can check it against simulated annealing, which searches a different form of the same problem (a QUBO). Both run on ordinary hardware; nothing here uses a quantum computer. The QUBO file can be loaded into D-Wave Ocean or Qiskit. Both tools use your settings but not your own sites or ruled-out areas.</p>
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
