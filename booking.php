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
  <a href="javascript:history.back()" class="btn btn-sm btn-outline-secondary mb-4"><i class="bi bi-arrow-left me-1"></i>Back</a>

<?php if($booking): ?>
  <!-- VIEW EXISTING BOOKING -->
  <div class="card-s">
    <div class="card-hd"><i class="bi bi-receipt" style="color:var(--blue)"></i><span>Booking Details</span>
      <div class="ms-auto"><?= statusPill($booking['status']) ?></div>
    </div>
    <div class="card-bd">
      <div class="row g-4">
        <div class="col-md-6">
          <div class="mb-3"><div class="lbl">Reference No.</div>
            <div style="font-family:var(--font-h);font-size:1.3rem;font-weight:800;color:var(--green-text)"><?= clean($booking['reference_no']) ?></div></div>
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
            <div style="font-family:var(--font-h);font-size:1.5rem;font-weight:800;color:var(--green-text)">₱<?= number_format($booking['total_amount'],2) ?></div>
            <div style="font-size:.75rem;color:var(--muted)">₱<?= number_format($booking['price_per_kwh'],2) ?>/kWh × <?= $booking['power_capacity'] ?>kW × <?= $booking['duration_hours'] ?>h</div></div>
        </div>
      </div>
      <?php if(!empty($booking['notes'])): ?>
      <div class="mb-3"><div class="lbl">Notes</div><div><?= clean($booking['notes']) ?></div></div>
      <?php endif; ?>
      <div class="d-flex gap-2 flex-wrap">
        <a href="<?= BASE_URL ?>/map.php?sid=<?= $booking['station_id'] ?>&route=1" class="btn btn-sm btn-outline-secondary"><i class="bi bi-signpost-2 me-1"></i>Directions</a>
        <button class="btn btn-sm btn-outline-secondary" onclick="APP.gmaps(<?= $booking['latitude'] ?>,<?= $booking['longitude'] ?>)"><i class="bi bi-map me-1"></i>Google Maps</button>
        <button class="btn btn-sm btn-outline-secondary" onclick="APP.waze(<?= $booking['latitude'] ?>,<?= $booking['longitude'] ?>)"><i class="bi bi-sign-turn-right me-1"></i>Waze</button>
        <?php if(in_array($booking['status'],['pending','confirmed'])): ?>
        <button class="btn btn-sm btn-outline-danger ms-auto" onclick="cancelBook(<?= $booking['booking_id'] ?>,'<?= $booking['reference_no'] ?>')">
          <i class="bi bi-x-circle me-1"></i>Cancel Booking
        </button>
        <?php elseif($booking['status']==='completed'): ?>
        <a href="<?= BASE_URL ?>/booking.php?station_id=<?= $booking['station_id'] ?>" class="btn-green btn btn-sm ms-auto"><i class="bi bi-arrow-repeat me-1"></i>Book Again</a>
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
            <?php foreach([['Power',$station['power_capacity'].'kW'],['Ports',$station['available_ports'].'/'.$station['total_ports'].' Free'],['Rate','₱'.number_format($station['price_per_kwh'],2).'/kWh'],['Operator',clean($station['operator']??'—')]] as [$lbl,$val]): ?>
            <div class="col-6"><div style="background:var(--bg);border-radius:6px;padding:.5rem .6rem">
              <div style="font-size:.65rem;color:var(--muted);text-transform:uppercase"><?= $lbl ?></div>
              <div style="font-weight:700;font-size:.85rem"><?= $val ?></div>
            </div></div>
            <?php endforeach; ?>
          </div>
          <div id="mini-map" style="height:155px;border-radius:8px;overflow:hidden;margin-bottom:.85rem"></div>
          <div class="d-flex gap-2">
            <a href="<?= BASE_URL ?>/map.php?sid=<?= $station['station_id'] ?>&route=1" class="btn btn-sm btn-outline-secondary flex-fill" title="Directions"><i class="bi bi-signpost-2"></i></a>
            <button class="btn btn-sm btn-outline-secondary flex-fill" onclick="APP.gmaps(<?= $station['latitude'] ?>,<?= $station['longitude'] ?>)" title="Google Maps"><i class="bi bi-map"></i></button>
            <button class="btn btn-sm btn-outline-secondary flex-fill" onclick="APP.waze(<?= $station['latitude'] ?>,<?= $station['longitude'] ?>)" title="Waze"><i class="bi bi-sign-turn-right"></i></button>
            <button class="btn btn-sm flex-fill <?= $isFav?'btn-warning':'btn-outline-warning' ?>" id="fav-btn" onclick="toggleFav(<?= $station['station_id'] ?>)">
              <i class="bi bi-heart<?= $isFav?'-fill':'' ?>"></i>
            </button>
          </div>
        </div>
      </div>
      <div class="card-s"><div class="card-bd p-3" style="font-size:.82rem;color:var(--muted)">
        <i class="bi bi-flag me-1"></i>Something wrong?
        <button class="btn btn-sm btn-outline-danger d-block mt-1 w-100" data-bs-toggle="modal" data-bs-target="#reportModal">Report this Station</button>
      </div></div>
    </div>

    <!-- Booking form -->
    <div class="col-md-7">
      <div class="card-s">
        <div class="card-hd"><i class="bi bi-calendar-plus" style="color:var(--blue)"></i><span>Book This Station</span></div>
        <div class="card-bd">
          <?php if($station['status']==='maintenance'): ?>
          <div class="alert alert-warning"><i class="bi bi-tools me-2"></i>Under maintenance — cannot be booked.</div>
          <?php elseif($station['status']==='full'): ?>
          <div class="alert alert-warning"><i class="bi bi-exclamation-circle me-2"></i>This station is full right now. Please choose another one.</div>
          <?php else: ?>
          <div id="book-alert" class="alert alert-danger d-none" role="alert" aria-live="assertive"></div>
          <div class="mb-3">
            <label class="lbl" for="bdate">Date</label>
            <input type="date" class="inp" id="bdate" min="<?= $firstDate ?>" max="<?= date('Y-m-d',strtotime('+'.$settings['booking_advance_days'].' days')) ?>" value="<?= $firstDate ?>" onchange="limitTimes()">
          </div>
          <div class="row g-3 mb-3">
            <div class="col-7">
              <label class="lbl" for="btime">Time</label>
              <select class="inp" id="btime">
                <?php foreach($slots as $v) echo "<option value='$v'".($v===$firstTime?' selected':'').">".date('h:i A',strtotime($v))."</option>"; ?>
              </select>
            </div>
            <div class="col-5">
              <label class="lbl" for="bdur">Duration</label>
              <select class="inp" id="bdur" onchange="updateCost()">
                <?php for($i=1;$i<=$settings['max_booking_hours'];$i++): ?>
                <option value="<?= $i ?>"><?= $i ?> Hour<?= $i>1?'s':'' ?></option>
                <?php endfor; ?>
              </select>
            </div>
          </div>
          <div class="mb-3">
            <label class="lbl" for="bnotes">Notes (optional)</label>
            <textarea class="inp" id="bnotes" rows="2" placeholder="Special requests…" style="resize:none"></textarea>
          </div>
          <div class="p-3 mb-3 rounded" style="background:var(--green-lite);border:1px solid rgba(49,162,76,.2)">
            <div class="lbl mb-1">Estimated Cost</div>
            <div class="d-flex justify-content-between align-items-center">
              <div style="font-size:.82rem;color:var(--muted)"><?= $station['power_capacity'] ?>kW × ₱<?= number_format($station['price_per_kwh'],2) ?> × <span id="est-h">1</span>h</div>
              <div style="font-family:var(--font-h);font-size:1.3rem;font-weight:800;color:var(--green-text)" id="est-cost">₱<?= number_format($station['power_capacity']*$station['price_per_kwh'],2) ?></div>
            </div>
          </div>
          <button class="btn-green btn w-100 py-2" id="book-btn" onclick="doBook()"><i class="bi bi-calendar-check me-2"></i>Confirm Booking</button>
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
<div class="modal fade" id="reportModal" tabindex="-1">
  <div class="modal-dialog modal-dialog-centered"><div class="modal-content">
    <div class="modal-header"><h5 class="modal-title"><i class="bi bi-flag me-2 text-danger"></i>Report Station</h5>
      <button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
    <div class="modal-body">
      <div id="rep-alert" class="alert alert-danger d-none" role="alert" aria-live="assertive"></div>
      <div class="mb-3"><label class="lbl" for="rtype">Report Type</label>
        <select class="inp" id="rtype">
          <option value="full">Station Full / No Ports</option>
          <option value="offline">Station Offline</option>
          <option value="damaged">Equipment Damaged</option>
          <option value="wrong_info">Wrong Information</option>
          <option value="other">Other</option>
        </select>
      </div>
      <div class="mb-3"><label class="lbl" for="rremarks">Remarks</label>
        <textarea class="inp" id="rremarks" rows="3" placeholder="Describe the issue…" style="resize:none"></textarea>
      </div>
    </div>
    <div class="modal-footer">
      <button class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
      <button class="btn btn-danger" onclick="submitReport()"><i class="bi bi-flag me-1"></i>Submit Report</button>
    </div>
  </div></div>
</div>
<?php ob_start(); ?>
<script>
const KWH=<?= $station['power_capacity'] ?>, RATE=<?= $station['price_per_kwh'] ?>;
function updateCost(){const h=+document.getElementById('bdur').value;document.getElementById('est-h').textContent=h;document.getElementById('est-cost').textContent='₱'+(KWH*RATE*h).toLocaleString('en-PH',{minimumFractionDigits:2});}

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
  L.marker([<?= $station['latitude'] ?>,<?= $station['longitude'] ?>]).addTo(mm).bindPopup(<?= json_encode($station['station_name'], JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_APOS|JSON_HEX_QUOT) ?>).openPopup();
}

async function doBook(){
  const btn=document.getElementById('book-btn'),alr=document.getElementById('book-alert');
  btn.disabled=true;btn.innerHTML='<span class="spin-sm"></span>Processing…';alr.classList.add('d-none');
  const res=await APP.post('<?= BASE_URL ?>/api/bookings.php',{station_id:<?= $station['station_id'] ?>,booking_date:document.getElementById('bdate').value,booking_time:document.getElementById('btime').value,duration_hours:document.getElementById('bdur').value,notes:document.getElementById('bnotes').value});
  if(res.success){APP.toast(res.message,'success',0);setTimeout(()=>window.location='<?= BASE_URL ?>/booking.php?ref='+res.data.reference_no,1100);}
  else{alr.textContent=res.message;alr.classList.remove('d-none');btn.disabled=false;btn.innerHTML='<i class="bi bi-calendar-check me-2"></i>Confirm Booking';}
}
async function toggleFav(sid){
  const r=await APP.post('<?= BASE_URL ?>/api/favorites.php',{station_id:sid});
  if(r.success){const a=r.data.action==='added';const b=document.getElementById('fav-btn');b.className='btn btn-sm flex-fill '+(a?'btn-warning':'btn-outline-warning');b.innerHTML='<i class="bi bi-heart'+(a?'-fill':'')+'"></i>';APP.toast(r.message,'success');}
  else APP.toast(r.message,'error');
}
async function submitReport(){
  const r=await APP.post('<?= BASE_URL ?>/api/reports.php',{station_id:<?= $station['station_id'] ?>,report_type:document.getElementById('rtype').value,remarks:document.getElementById('rremarks').value});
  if(r.success){bootstrap.Modal.getInstance(document.getElementById('reportModal')).hide();APP.toast(r.message,'success');}
  else{document.getElementById('rep-alert').textContent=r.message;document.getElementById('rep-alert').classList.remove('d-none');}
}
</script>
<?php $extraScripts .= ob_get_clean(); endif; ?>
<?php if($booking): ?>
<?php ob_start(); ?>
<script>
async function cancelBook(id,ref){
  APP.confirm('Cancel booking <b>'+ref+'</b>? This cannot be undone.',async()=>{
    const d=await APP.put('<?= BASE_URL ?>/api/bookings.php',{booking_id:id,status:'cancelled'});
    if(d.success){APP.toast('Cancelled.','success');setTimeout(()=>location.reload(),900);}else APP.toast(d.message,'error');
  },'Cancel Booking');
}
</script>
<?php $extraScripts .= ob_get_clean(); endif; ?>
<?php include 'includes/footer.php'; ?>
