<?php
require_once 'config/config.php';
requireLogin();
$pageTitle='Book a Station'; $activePage='bookings'; $settings=getSettings();
$sid     = intVal($_GET['station_id']??0);
$ref     = clean($_GET['ref']??'');
$station = $sid ? dbOne('SELECT * FROM stations WHERE station_id=?',[$sid]) : null;
$booking = $ref ? dbOne('SELECT b.*,s.station_name,s.address,s.city,s.charging_type,s.power_capacity,s.price_per_kwh,s.operator,s.latitude,s.longitude FROM bookings b JOIN stations s ON b.station_id=s.station_id WHERE b.reference_no=?',[$ref]) : null;
// A reference number is not a secret — it gets screenshotted, emailed and
// pasted into chats — so looking one up has to be ownership-checked the
// same way api/bookings.php?ref= already does. Without this, any signed-in
// user could read another customer's station, schedule, amount and notes
// just by putting their ref in the URL.
if ($booking && !isAdmin() && (int)$booking['user_id'] !== currentUserId()) {
    http_response_code(404);
    $booking = null;
    $ref     = '';
    setFlash('error','That booking reference was not found in your account.');
}
if ($booking && !$station) $station = dbOne('SELECT * FROM stations WHERE station_id=?',[(int)$booking['station_id']]);
$isFav   = ($station && isUser()) ? isFavorite(currentUserId(),(int)$station['station_id']) : false;
include 'includes/header.php';
include 'includes/sidebar.php';
?>
<meta name="base-url" content="<?= BASE_URL ?>"><meta name="csrf" content="<?= csrf() ?>">
<div class="with-sidebar"><div class="content" style="max-width:880px;margin:0 auto">
  <?= breadcrumbs([['label'=>'My Bookings','url'=>BASE_URL.'/bookings.php'],['label'=>'Book a Station']]) ?>

<?php if($booking): ?>
  <!-- VIEW EXISTING BOOKING -->
  <div class="card-s">
    <div class="card-hd"><i class="bi bi-receipt"></i><span>Booking details</span>
      <div class="ms-auto"><?= statusPill($booking['status']) ?></div>
    </div>
    <div class="card-bd">
      <div class="row g-4">
        <div class="col-md-6">
          <div class="mb-3"><div class="lbl">Reference</div>
            <div style="font-size:1.25rem;font-weight:700;color:var(--heading)"><?= clean($booking['reference_no']) ?></div></div>
          <div class="mb-3"><div class="lbl">Station</div>
            <div style="font-weight:600"><?= clean($booking['station_name']) ?></div>
            <div style="font-size:.8rem;color:var(--muted)"><?= clean($booking['address']??'') ?>, <?= clean($booking['city']) ?></div></div>
          <div class="mb-3"><div class="lbl">Date &amp; Time</div>
            <div><?= date('l, F j, Y',strtotime($booking['booking_date'])) ?></div>
            <div style="color:var(--muted)"><?= date('h:i A',strtotime($booking['booking_time'])) ?> · <?= $booking['duration_hours'] ?> hour(s)</div></div>
        </div>
        <div class="col-md-6">
          <div class="mb-3"><div class="lbl">Charging Type</div><div><?= $booking['charging_type'] ?> · <?= $booking['power_capacity'] ?>kW</div></div>
          <div class="mb-3"><div class="lbl">Operator</div><div><?= clean($booking['operator']??'—') ?></div></div>
          <div class="mb-3"><div class="lbl">Estimated Cost</div>
            <div style="font-size:1.4rem;font-weight:700;color:var(--heading)">₱<?= number_format($booking['total_amount'],2) ?></div>
            <div style="font-size:.75rem;color:var(--muted)">₱<?= number_format($booking['price_per_kwh'],2) ?>/kWh × <?= $booking['power_capacity'] ?>kW × <?= $booking['duration_hours'] ?>h</div></div>
        </div>
      </div>
      <?php if(!empty($booking['notes'])): ?>
      <div class="mb-3"><div class="lbl">Notes</div><div><?= clean($booking['notes']) ?></div></div>
      <?php endif; ?>
      <div class="d-flex gap-2 flex-wrap">
        <a href="<?= BASE_URL ?>/map.php?sid=<?= $booking['station_id'] ?>&route=1" class="btn btn-sm btn-outline-secondary"><i class="bi bi-signpost-2 me-1"></i>Directions</a>
        <button type="button" class="btn btn-sm btn-outline-secondary" data-click="gmaps" data-args="[<?= (float)$booking['latitude'] ?>,<?= (float)$booking['longitude'] ?>]"><i class="bi bi-map me-1"></i>Google Maps</button>
        <button type="button" class="btn btn-sm btn-outline-secondary" data-click="waze" data-args="[<?= (float)$booking['latitude'] ?>,<?= (float)$booking['longitude'] ?>]"><i class="bi bi-sign-turn-right me-1"></i>Waze</button>
        <?php if(in_array($booking['status'],['pending','confirmed'])): ?>
        <button type="button" class="btn btn-sm btn-outline-danger ms-auto" data-click="cancelBooking" data-args="<?= dataArgs((int)$booking['booking_id'],$booking['reference_no']) ?>">
          <i class="bi bi-x-circle me-1"></i>Cancel booking
        </button>
        <?php elseif($booking['status']==='completed'): ?>
        <a href="<?= BASE_URL ?>/booking.php?station_id=<?= $booking['station_id'] ?>" class="btn-green btn btn-sm ms-auto"><i class="bi bi-arrow-repeat me-1"></i>Book again</a>
        <?php endif; ?>
      </div>
    </div>
  </div>

<?php elseif($station): ?>
  <!-- NEW BOOKING FORM -->
  <?php
  // Bookable half-hours, and the first one still ahead of us. Once today's
  // last slot has gone, the form starts on tomorrow instead.
  $slots = [];
  for ($h=6; $h<=22; $h++) foreach (['00','30'] as $m) $slots[] = sprintf('%02d:%s:00',$h,$m);
  $left      = array_values(array_filter($slots, fn($t) => $t > date('H:i:s')));
  $firstDate = $left ? date('Y-m-d') : date('Y-m-d',strtotime('+1 day'));
  $firstTime = $left[0] ?? $slots[0];
  ?>
  <div class="row g-4">
    <!-- Station info -->
    <div class="col-md-5">
      <div class="card-s mb-3">
        <div class="card-bd">
          <div class="d-flex gap-2 align-items-center mb-2">
            <span class="pill type-<?= strtolower(str_replace('/','',$station['charging_type'])) ?>" style="font-size:.7rem"><i class="bi bi-lightning me-1"></i><?= $station['charging_type'] ?></span>
            <?= statusPill($station['status']) ?>
          </div>
          <h4 style="font-size:1.05rem;margin-bottom:.3rem"><?= clean($station['station_name']) ?></h4>
          <p style="font-size:.82rem;color:var(--muted);margin-bottom:.85rem"><i class="bi bi-geo-alt me-1"></i><?= clean($station['address'].', '.$station['city']) ?></p>
          <div class="row g-2 mb-3">
            <?php foreach([['Power',$station['power_capacity'].'kW'],['Ports',$station['available_ports'].'/'.$station['total_ports'].' free'],['Rate','₱'.number_format($station['price_per_kwh'],2).'/kWh'],['Operator',clean($station['operator']??'—')]] as [$lbl,$val]): ?>
            <div class="col-6"><div>
              <div class="text-muted" style="font-size:.8rem"><?= $lbl ?></div>
              <div style="font-weight:600;font-size:.92rem"><?= $val ?></div>
            </div></div>
            <?php endforeach; ?>
          </div>
          <div id="mini-map" style="height:155px;border-radius:var(--r-sm);overflow:hidden;margin-bottom:.85rem"></div>
          <div class="btn-grid">
            <a href="<?= BASE_URL ?>/map.php?sid=<?= $station['station_id'] ?>&route=1" class="btn btn-sm btn-outline-secondary"><i class="bi bi-signpost-2 me-1" aria-hidden="true"></i>Directions</a>
            <?php if (isUser()): ?>
            <button type="button" class="btn btn-sm btn-fav <?= $isFav?'on':'' ?>" id="fav-btn" data-click="toggleFav" aria-pressed="<?= $isFav?'true':'false' ?>"><i class="bi bi-heart<?= $isFav?'-fill':'' ?> me-1" aria-hidden="true"></i><span class="ms-0"><?= $isFav?'Saved':'Save' ?></span></button>
            <?php endif; ?>
            <button type="button" class="btn btn-sm btn-outline-secondary" data-click="gmaps" data-args="[<?= (float)$station['latitude'] ?>,<?= (float)$station['longitude'] ?>]">Google Maps</button>
            <button type="button" class="btn btn-sm btn-outline-secondary" data-click="waze" data-args="[<?= (float)$station['latitude'] ?>,<?= (float)$station['longitude'] ?>]">Waze</button>
          </div>
        </div>
      </div>
      <?php if (isUser()): ?>
      <p class="text-muted" style="font-size:.88rem">Something wrong with this station? <button type="button" class="btn-link-sm" data-bs-toggle="modal" data-bs-target="#reportModal">Report it</button></p>
      <?php endif; ?>
    </div>

    <!-- Booking form -->
    <div class="col-md-7">
      <div class="card-s">
        <div class="card-hd"><i class="bi bi-calendar-plus" style="color:var(--blue)"></i><span>Book this station</span></div>
        <div class="card-bd">
          <?php if($station['status']==='maintenance'): ?>
          <div class="alert alert-warning"><i class="bi bi-tools me-2"></i>Under maintenance — cannot be booked.</div>
          <?php elseif($station['status']==='full'): ?>
          <div class="alert alert-warning"><i class="bi bi-exclamation-circle me-2"></i>This station is full right now. Please choose another one.</div>
          <?php else: ?>
          <form data-submit="book" novalidate>
          <div id="book-alert" class="alert alert-danger d-none" role="alert" aria-live="assertive"></div>
          <div class="mb-3">
            <label class="lbl" for="bdate">Date</label>
            <input type="date" class="inp" id="bdate" min="<?= $firstDate ?>" max="<?= date('Y-m-d',strtotime('+'.$settings['booking_advance_days'].' days')) ?>" value="<?= $firstDate ?>" data-change="limitTimes">
            <div class="field-hint">Up to <?= (int)$settings['booking_advance_days'] ?> days ahead.</div>
          </div>
          <div class="row g-3 mb-3">
            <div class="col-7">
              <label class="lbl" for="btime">Start time</label>
              <select class="inp" id="btime">
                <?php foreach($slots as $v) echo "<option value='$v'".($v===$firstTime?' selected':'').">".date('h:i A',strtotime($v))."</option>"; ?>
              </select>
            </div>
            <div class="col-5">
              <label class="lbl" for="bdur">Duration</label>
              <select class="inp" id="bdur" data-change="updateCost">
                <?php for($i=1;$i<=$settings['max_booking_hours'];$i++): ?>
                <option value="<?= $i ?>"><?= $i ?> hour<?= $i>1?'s':'' ?></option>
                <?php endfor; ?>
              </select>
            </div>
          </div>
          <div class="mb-3">
            <label class="lbl" for="bnotes">Notes for the station (optional)</label>
            <textarea class="inp" id="bnotes" rows="2" maxlength="500"></textarea>
          </div>
          <div class="cost-row">
            <div>
              <div style="font-weight:600">Estimated cost</div>
              <div class="text-muted" style="font-size:.86rem"><?= $station['power_capacity'] ?> kW × ₱<?= number_format($station['price_per_kwh'],2) ?> × <span id="est-h">1</span> h</div>
            </div>
            <div class="cost-val" id="est-cost">₱<?= number_format($station['power_capacity']*$station['price_per_kwh'],2) ?></div>
          </div>
          <button type="submit" class="btn-green btn w-100" id="book-btn">Request booking</button>
          <p class="field-hint mb-0">The station team approves each request. You can cancel before it starts.</p>
          </form>
          <?php endif; ?>
        </div>
      </div>
    </div>
  </div>

<?php else: ?>
  <div class="card-s"><div class="empty p-5"><i class="bi bi-ev-station"></i><h5>No Station Selected</h5>
    <a href="<?= BASE_URL ?>/map.php" class="btn-green btn btn-sm mt-2">Open Map</a></div></div>
<?php endif; ?>
</div></div>

<!-- Report Modal -->
<?php
// These blocks call L.map() and APP.* at top level, so they must run
// AFTER includes/footer.php loads Leaflet and app-core.js. Buffering
// them into $extraScripts lets footer.php emit them in the right
// place — previously they were printed before the footer, so the very
// first statement threw "L is not defined" and aborted the block,
// leaving doBook()/toggleFav()/submitReport() undefined and the
// Confirm Booking button inert.
$extraScripts = '';
?>
<?php if($station): ?>
<div class="modal fade" id="reportModal" tabindex="-1" aria-labelledby="reportTitle">
  <div class="modal-dialog modal-dialog-centered"><form class="modal-content" data-submit="report" novalidate>
    <div class="modal-header"><h5 class="modal-title" id="reportTitle">Report this station</h5>
      <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button></div>
    <div class="modal-body">
      <div id="rep-alert" class="alert alert-danger d-none" role="alert" aria-live="assertive"></div>
      <div class="mb-3"><label class="lbl" for="rtype">What is wrong?</label>
        <select class="inp" id="rtype">
          <option value="full">No free ports</option>
          <option value="offline">Station is offline</option>
          <option value="damaged">Equipment is damaged</option>
          <option value="wrong_info">Details here are wrong</option>
          <option value="other">Something else</option>
        </select>
      </div>
      <div><label class="lbl" for="rremarks">Details</label>
        <textarea class="inp" id="rremarks" rows="3" maxlength="500"></textarea>
      </div>
    </div>
    <div class="modal-footer">
      <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Go back</button>
      <button type="submit" class="btn-green btn" id="rep-btn">Send report</button>
    </div>
  </form></div>
</div>
<?php ob_start(); ?>
<script>
const KWH=<?= $station['power_capacity'] ?>, RATE=<?= $station['price_per_kwh'] ?>;
function updateCost(){const h=+document.getElementById('bdur').value;document.getElementById('est-h').textContent=h;document.getElementById('est-cost').textContent='₱'+(KWH*RATE*h).toLocaleString('en-PH',{minimumFractionDigits:2,maximumFractionDigits:2});}

// Times that have already gone cannot be picked on the first bookable day.
// Later days offer the full list.
function limitTimes(){
  const d=document.getElementById('bdate'),t=document.getElementById('btime');
  if(!d||!t) return;
  const first=d.value===d.min?'<?= $firstTime ?? '' ?>':'';
  [...t.options].forEach(o=>o.disabled=o.value<first);
  if(t.selectedOptions[0]?.disabled) t.value=first;
}
limitTimes();

// Mini map — only the new-booking branch renders #mini-map, but this
// script block also runs on the ?ref= detail view (where $station is
// populated from the booking). Without this guard L.map() threw "Map
// container not found" there on every load, aborting the rest of the
// block — which is why the detail page's Report Station button did
// nothing.
// Non-interactive preview: with scroll-wheel zoom left on, scrolling the
// page over this card zoomed a map that can't even be panned instead of
// scrolling past it.
if (document.getElementById('mini-map')) {
  const mm=L.map('mini-map',{zoomControl:false,attributionControl:false,dragging:false,scrollWheelZoom:false,touchZoom:false,doubleClickZoom:false,keyboard:false});
  L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png').addTo(mm);
  mm.setView([<?= $station['latitude'] ?>,<?= $station['longitude'] ?>],15);
  L.marker([<?= $station['latitude'] ?>,<?= $station['longitude'] ?>]).addTo(mm).bindPopup(<?= json_encode($station['station_name'], JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_APOS|JSON_HEX_QUOT) ?>);
}

const R = APP.rules;
const BOOK_V = APP.forms.attach({
  bdate:  [R.dateBetween('Date')],
  btime:  [R.required('Start time')],
  bnotes: [R.maxLen(500,'Notes')],
});
const REPORT_V = APP.forms.attach({
  // "Something else" tells the station team nothing on its own.
  rremarks: [R.requiredIf('rtype','other','Please describe the problem.'), R.maxLen(500,'Details')],
});
const field = id => document.getElementById(id);

APP.on({
  limitTimes, updateCost,
  async book() {
    APP.forms.banner('book-alert');
    if (!BOOK_V.validateAll()) return;
    await APP.withLock(field('book-btn'), async () => {
      const res = await APP.post('<?= BASE_URL ?>/api/bookings.php', {station_id:<?= (int)$station['station_id'] ?>, booking_date:field('bdate').value, booking_time:field('btime').value, duration_hours:field('bdur').value, notes:field('bnotes').value});
      if (!res.success) { APP.forms.banner('book-alert', res.message); return; }
      APP.toast(res.message, 'success');
      setTimeout(() => window.location = '<?= BASE_URL ?>/booking.php?ref=' + res.data.reference_no, 1100);
      return new Promise(() => {});   // stay locked while the page changes
    }, 'Sending request…');
  },
  async toggleFav() {
    const btn = this;
    let saved = null;
    await APP.withLock(btn, async () => {
      const r = await APP.post('<?= BASE_URL ?>/api/favorites.php', {station_id:<?= (int)$station['station_id'] ?>});
      if (!r.success) { APP.toast(r.message, 'error'); return; }
      saved = r.data.action === 'added';
    }, 'Saving…');
    if (saved === null) return;
    btn.classList.toggle('on', saved);
    btn.setAttribute('aria-pressed', String(saved));
    btn.querySelector('i').className = 'bi me-1 ' + (saved ? 'bi-heart-fill' : 'bi-heart');
    btn.querySelector('span').textContent = saved ? 'Saved' : 'Save';
  },
  async report() {
    APP.forms.banner('rep-alert');
    if (!REPORT_V.validateAll()) return;
    await APP.withLock(field('rep-btn'), async () => {
      const r = await APP.post('<?= BASE_URL ?>/api/reports.php', {station_id:<?= (int)$station['station_id'] ?>, report_type:field('rtype').value, remarks:field('rremarks').value});
      if (!r.success) { APP.forms.banner('rep-alert', r.message); return; }
      bootstrap.Modal.getInstance(field('reportModal')).hide();
      field('rremarks').value = '';
      APP.toast(r.message, 'success');
    }, 'Sending…');
  }
});
</script>
<?php $extraScripts .= ob_get_clean(); endif; ?>
<?php include 'includes/footer.php'; ?>
