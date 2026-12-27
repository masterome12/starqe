<?php
require_once '../config/config.php';
requireAdmin();
$pageTitle='Coverage Planner'; $activePage='coverage'; $settings=getSettings();
$extraScripts='<script src="'.BASE_URL.'/assets/js/planning.js?v='.(@filemtime(__DIR__.'/../assets/js/planning.js') ?: time()).'"></script>'
  .'<script src="'.BASE_URL.'/assets/js/coverage.js?v='.(@filemtime(__DIR__.'/../assets/js/coverage.js') ?: time()).'"></script>';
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
      <p class="plan-note mb-0">See which areas need ports, then try out new stations before building them.</p>
    </div>
    <div class="dropdown">
      <button type="button" class="btn btn-outline-secondary dropdown-toggle" data-bs-toggle="dropdown" aria-expanded="false"><i class="bi bi-download me-1"></i>Download</button>
      <ul class="dropdown-menu dropdown-menu-end">
        <li><a class="dropdown-item" id="dl-areas" href="#">Area ratings today (CSV)</a></li>
        <li id="dl-trial" hidden><button type="button" class="dropdown-item" data-click="download">Trial results (CSV)</button></li>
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
      <div class="plan-row"><input type="range" id="c-slide" class="form-range" min="0.2" max="10" step="0.1" value="1" aria-label="Range in kilometres">
        <input type="number" id="c-radius" class="inp" value="1" min="0.2" max="25" step="0.1" inputmode="decimal"><span>km</span></div></div>
    <div class="plan-check"><label><input type="checkbox" id="c-rings" class="form-check-input me-1" data-change="rings">Show the range of every station</label>
      <label><input type="checkbox" id="c-scale" class="form-check-input me-1" data-change="scale" checked>Range follows ports in the trial</label></div>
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
        <div class="card-s" id="sim" data-user="<?= currentUserId() ?>">
          <div class="plan-tools">
            <button type="button" class="btn btn-sm btn-green" id="t-add" data-click="addTrial" aria-pressed="false"><i class="bi bi-plus-lg me-1" aria-hidden="true"></i>Add a trial station</button>
            <div class="btn-group btn-group-sm" id="t-view" role="group" aria-label="What the page shows" hidden>
              <button type="button" class="btn btn-outline-secondary" data-view="trial" data-click="setView" data-args='["trial"]'>With trial</button>
              <button type="button" class="btn btn-outline-secondary" data-view="today" data-click="setView" data-args='["today"]'>Today</button>
            </div>
            <button type="button" class="btn btn-sm btn-outline-secondary" id="t-reset" data-click="reset" hidden>Clear trial</button>
            <span class="plan-hint" id="t-hint" aria-live="polite">Drag a blue pin to move a trial station, or click a real station to change it.</span>
          </div>
          <div class="plan-map" id="map"></div><div class="plan-legend" id="legend"></div>
        </div>
        <div class="card-s">
          <div class="card-hd"><span>Where ports are needed</span>
            <select id="n-sort" class="inp plan-sort" aria-label="Order of areas" data-change="needs"><option value="">Most people affected</option><option value="crowd">Most crowded</option></select></div>
          <ul class="plan-list" id="priority"></ul>
        </div>
      </div>
      <div class="card-s mb-3"><div class="card-hd"><span>Your trial</span><small id="t-count" style="font-weight:400;color:var(--muted)"></small></div>
        <div class="px-3 pt-2 plan-note mb-0" style="max-width:none"><b id="t-sum" aria-live="polite" style="color:var(--ink)"></b> Nothing here changes a real station. The trial is kept in this browser until you clear it. Click a real station on the map to try more ports, moving it or closing it.</div>
        <ul class="plan-list" id="t-list"></ul></div>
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
          <thead><tr><th scope="col">Area</th><th scope="col">Rating</th><th scope="col">Residents</th><th scope="col">Nearest charger</th><th scope="col">Stations nearby</th><th scope="col">Ports nearby</th><th scope="col">Residents per port</th><th scope="col">Ports needed</th></tr></thead>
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
        <h2>How ports needed is worked out</h2>
        <p>It is the number of ports a new station at the centre of the area would need for the area to rate as served. It allows for everyone else who could reach that station too. Two areas side by side may be fixed by one station, so do not add their figures together. Try one first.</p>
        <h2>How the trial is judged</h2>
        <p>Trial results use today's average ports per resident as the bar for "too few ports". Otherwise each port you add would raise the bar and mark down areas that had not changed. A station moved or closed in the trial can still make areas worse.</p>
        <h2>How ports change the range</h2>
        <p>In the trial, a station with more ports reaches farther and one with fewer reaches less far. Four times the ports doubles the range, and half the ports cuts it by about 30%. A real station is compared with the ports it has today. A trial station is compared with a typical one, which has <span id="typical">the usual number of ports</span>. At that size it reaches the distance you chose.</p>
        <p>This is an assumption, not a measurement: STARQE has no data on how far people travel to larger stations. Untick <b>Range follows ports in the trial</b> to give every station the same range. Today's ratings, the Siting Optimiser and the assistant always use one range for all.</p>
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
