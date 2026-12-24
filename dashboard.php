<?php
require_once 'config/config.php';
requireLogin();
$pageTitle='Dashboard'; $activePage='dashboard'; $settings=getSettings(); $uid=currentUserId();
$myBookings  = dbAll('SELECT b.*,s.station_name,s.city,s.charging_type FROM bookings b JOIN stations s ON b.station_id=s.station_id WHERE b.user_id=? ORDER BY b.created_at DESC LIMIT 6',[$uid]);
$myFavs      = dbAll('SELECT f.*,s.station_name,s.city,s.status,s.charging_type,s.price_per_kwh,s.available_ports,s.total_ports,s.station_id FROM favorites f JOIN stations s ON f.station_id=s.station_id WHERE f.user_id=? ORDER BY f.created_at DESC LIMIT 5',[$uid]);
$actHistory  = dbAll('SELECT * FROM history WHERE user_id=? ORDER BY created_at DESC LIMIT 8',[$uid]);
$totalBooks  = (int)(dbOne('SELECT COUNT(*) c FROM bookings WHERE user_id=?',[$uid])['c']??0);
$activeBooks = (int)(dbOne("SELECT COUNT(*) c FROM bookings WHERE user_id=? AND status IN ('pending','confirmed')",[$uid])['c']??0);
$totalFavs   = (int)(dbOne('SELECT COUNT(*) c FROM favorites WHERE user_id=?',[$uid])['c']??0);
$totalSpent  = (float)(dbOne("SELECT COALESCE(SUM(total_amount),0) r FROM bookings WHERE user_id=? AND status IN ('confirmed','completed')",[$uid])['r']??0);
include 'includes/header.php';
include 'includes/user_sidebar.php';
?>
<meta name="base-url" content="<?= BASE_URL ?>">
<meta name="csrf"     content="<?= csrf() ?>">
<div class="with-sidebar"><div class="content">
  <?= breadcrumbs([['label'=>'Dashboard']]) ?>
  <div class="d-flex align-items-center justify-content-between mb-4 flex-wrap gap-3">
    <div>
      <h1 style="font-size:1.7rem;margin-bottom:.2rem">Welcome back, <?= clean(explode(' ',currentName())[0]) ?> 👋</h1>
      <p class="text-muted mb-0" style="font-size:.875rem">Your EV charging overview</p>
    </div>
    <div class="d-flex gap-2">
      <a href="<?= BASE_URL ?>/profile.php" class="btn btn-outline-secondary"><i class="bi bi-person me-2"></i>My Profile</a>
      <a href="<?= BASE_URL ?>/map.php" class="btn-green btn"><i class="bi bi-map-fill me-2"></i>Find Stations</a>
    </div>
  </div>
  <!-- Metrics -->
  <div class="row g-3 mb-4">
    <?php foreach ([
      ['g','bi-calendar-check',$totalBooks,'Total Bookings'],
      ['o','bi-clock',$activeBooks,'Active Bookings'],
      ['b','bi-heart-fill',$totalFavs,'Saved Stations'],
      ['g','bi-currency-exchange','₱'.number_format($totalSpent,0),'Total Spent'],
    ] as [$col,$icon,$val,$lbl]): ?>
    <div class="col-6 col-lg-3">
      <div class="metric-card">
        <div class="m-icon <?= $col ?>"><i class="bi <?= $icon ?>"></i></div>
        <div class="m-val"><?= $val ?></div>
        <div class="m-lbl"><?= $lbl ?></div>
      </div>
    </div>
    <?php endforeach; ?>
  </div>
  <div class="row g-4">
    <!-- Bookings -->
    <div class="col-lg-7">
      <div class="card-s">
        <div class="card-hd"><i class="bi bi-calendar-check text-success"></i><span>Recent Bookings</span>
          <a href="<?= BASE_URL ?>/bookings.php" class="btn btn-sm ms-auto" style="font-size:.78rem;color:var(--blue-text)">View All</a>
        </div>
        <?php if(empty($myBookings)): ?>
        <div class="empty"><i class="bi bi-calendar-x"></i><h5>No bookings yet</h5>
          <a href="<?= BASE_URL ?>/map.php" class="btn-green btn btn-sm mt-2">Find a Station</a>
        </div>
        <?php else: ?>
        <div class="p-3 d-flex flex-column gap-3">
        <?php foreach($myBookings as $b): ?>
          <div class="booking-card">
            <div class="d-flex align-items-start justify-content-between gap-2">
              <div style="flex:1;min-width:0">
                <div style="font-size:.75rem;color:var(--muted);font-weight:600"><?= clean($b['reference_no']) ?></div>
                <div style="font-weight:700" class="text-truncate"><?= clean($b['station_name']) ?></div>
                <div style="font-size:.8rem;color:var(--muted)">
                  <i class="bi bi-calendar3 me-1"></i><?= date('M d, Y',strtotime($b['booking_date'])) ?>
                  &nbsp;<i class="bi bi-clock me-1"></i><?= date('h:i A',strtotime($b['booking_time'])) ?>
                  &nbsp;<?= $b['duration_hours'] ?>h
                </div>
              </div>
              <div class="d-flex flex-column align-items-end gap-1">
                <?= statusPill($b['status']) ?>
                <span style="font-size:.85rem;font-weight:700;color:var(--green-text)">₱<?= number_format($b['total_amount'],2) ?></span>
              </div>
            </div>
            <?php if(in_array($b['status'],['pending','confirmed'])): ?>
            <div class="d-flex gap-2 mt-2">
              <a href="<?= BASE_URL ?>/booking.php?ref=<?= $b['reference_no'] ?>" class="btn btn-sm btn-outline-secondary">View</a>
              <button class="btn btn-sm btn-outline-danger" onclick="cancelBook(<?= $b['booking_id'] ?>,'<?= $b['reference_no'] ?>')">Cancel</button>
            </div>
            <?php elseif($b['status']==='completed'): ?>
            <a href="<?= BASE_URL ?>/booking.php?station_id=<?= $b['station_id'] ?>" class="btn btn-sm btn-outline-secondary mt-2">Rebook</a>
            <?php endif; ?>
          </div>
        <?php endforeach; ?>
        </div>
        <?php endif; ?>
      </div>
    </div>
    <!-- Right col -->
    <div class="col-lg-5 d-flex flex-column gap-4">
      <!-- Favorites -->
      <div class="card-s">
        <div class="card-hd"><i class="bi bi-heart-fill" style="color:#e91e63"></i><span>Favorites</span>
          <a href="<?= BASE_URL ?>/favorites.php" class="btn btn-sm ms-auto" style="font-size:.78rem;color:var(--blue-text)">View All</a>
        </div>
        <?php if(empty($myFavs)): ?>
        <div class="empty" style="padding:1.5rem"><i class="bi bi-heart" style="font-size:1.5rem"></i><p style="font-size:.8rem">No favorites yet</p></div>
        <?php else: ?>
        <?php foreach($myFavs as $fav): ?>
        <?php /* Real <button>, mirroring the map's .s-item-main: the old
                 div[onclick] had no keyboard path and no accessible name. */ ?>
        <div class="s-item">
          <button type="button" class="s-item-main" onclick="window.location='<?= BASE_URL ?>/map.php?sid=<?= $fav['station_id'] ?>'"
                  aria-label="Show <?= clean($fav['station_name']) ?> on the map">
            <span style="width:8px;height:8px;border-radius:50%;flex-shrink:0;margin-top:6px;background:var(--status-<?= $fav['status']==='available'?'available':($fav['status']==='busy'?'busy':'full') ?>)"></span>
            <span style="flex:1;min-width:0">
              <span class="d-block text-truncate" style="font-weight:600;font-size:.875rem"><?= clean($fav['station_name']) ?></span>
              <span class="d-block" style="font-size:.75rem;color:var(--muted)"><?= clean($fav['city']) ?> · <?= $fav['charging_type'] ?></span>
            </span>
          </button>
          <a href="<?= BASE_URL ?>/booking.php?station_id=<?= $fav['station_id'] ?>" class="btn-outline-g btn btn-sm">Book</a>
        </div>
        <?php endforeach; ?>
        <?php endif; ?>
      </div>
      <!-- Nearby Stations -->
      <div class="card-s">
        <div class="card-hd"><i class="bi bi-geo-alt-fill" style="color:var(--orange)"></i><span>Nearby Stations</span>
          <a href="<?= BASE_URL ?>/map.php" class="btn btn-sm ms-auto" style="font-size:.78rem;color:var(--blue-text)">Open Map</a>
        </div>
        <div id="nearby-body">
          <div class="empty" style="padding:1.5rem"><i class="bi bi-crosshair" style="font-size:1.5rem"></i>
            <p style="font-size:.8rem">Enable location to see nearby stations.</p>
            <button class="btn btn-sm btn-outline-secondary" onclick="loadNearby()">Use My Location</button>
          </div>
        </div>
      </div>
      <!-- Activity -->
      <div class="card-s">
        <div class="card-hd"><i class="bi bi-clock-history" style="color:var(--blue)"></i><span>Recent Activity</span></div>
        <?php if(empty($actHistory)): ?>
        <div class="empty" style="padding:1.5rem"><i class="bi bi-clock" style="font-size:1.5rem"></i><p style="font-size:.8rem">No activity yet</p></div>
        <?php else: ?>
        <?php foreach($actHistory as $h): ?>
        <div class="px-3 py-2 border-bottom" style="font-size:.8rem">
          <div style="font-weight:600"><?= clean(str_replace('_',' ',$h['action'])) ?></div>
          <div style="color:var(--muted)" class="text-truncate"><?= clean($h['description']) ?></div>
          <div style="font-size:.7rem;color:var(--light)"><?= timeAgo($h['created_at']) ?></div>
        </div>
        <?php endforeach; ?>
        <?php endif; ?>
      </div>
    </div>
  </div>
  <div class="row g-3 mt-1">
    <?php foreach([
      ['bi-calendar-check','My Bookings',BASE_URL.'/bookings.php','g'],
      ['bi-heart','Favorites',BASE_URL.'/favorites.php','r'],
      ['bi-clock-history','Activity History',BASE_URL.'/history.php','b'],
      ['bi-person-circle','My Profile',BASE_URL.'/profile.php','o'],
    ] as [$ic,$lb,$url,$col]): ?>
    <div class="col-6 col-lg-3">
      <a href="<?= $url ?>" class="metric-card d-flex align-items-center gap-3 text-decoration-none" style="padding:1rem">
        <div class="m-icon <?= $col ?>"><i class="bi <?= $ic ?>"></i></div>
        <span style="font-weight:600;font-size:.875rem;color:var(--navy)"><?= $lb ?></span>
        <i class="bi bi-chevron-right ms-auto" style="color:var(--light)"></i>
      </a>
    </div>
    <?php endforeach; ?>
  </div>
</div></div>
<?php include 'includes/footer.php'; ?>
<script>
function loadNearby(){
  const body=document.getElementById('nearby-body');
  body.innerHTML='<div class="route-loading"><span class="spin-sm"></span>Finding nearby stations…</div>';
  if(!navigator.geolocation){ body.innerHTML='<div class="empty" style="padding:1.5rem"><i class="bi bi-geo-alt-slash"></i><p style="font-size:.8rem">Geolocation isn\'t supported on this device.</p></div>'; return; }
  navigator.geolocation.getCurrentPosition(async pos=>{
    const {latitude:lat, longitude:lng} = pos.coords;
    const r = await APP.get('<?= BASE_URL ?>/api/stations.php', {nearby:1, lat, lng});
    if(!r.success || !r.data.length){ body.innerHTML='<div class="empty" style="padding:1.5rem"><i class="bi bi-ev-station"></i><p style="font-size:.8rem">No stations found within 50km.</p></div>'; return; }
    body.innerHTML = r.data.slice(0,5).map(s=>`
      <div class="s-item">
        <button type="button" class="s-item-main" onclick="window.location='<?= BASE_URL ?>/map.php?sid=${s.station_id}'"
                aria-label="Show ${APP.esc(s.station_name)} on the map">
          <span style="width:8px;height:8px;border-radius:50%;flex-shrink:0;margin-top:6px;background:var(--status-${s.status==='available'?'available':s.status==='busy'?'busy':'full'})"></span>
          <span style="flex:1;min-width:0">
            <span class="d-block text-truncate" style="font-weight:600;font-size:.875rem">${APP.esc(s.station_name)}</span>
            <span class="d-block" style="font-size:.75rem;color:var(--muted)">${APP.fmtDist(+s.distance)} away · ${APP.esc(s.city)}</span>
          </span>
        </button>
        <a href="<?= BASE_URL ?>/booking.php?station_id=${s.station_id}" class="btn-outline-g btn btn-sm">Book</a>
      </div>`).join('');
  }, () => {
    body.innerHTML = '<div class="empty" style="padding:1.5rem"><i class="bi bi-geo-alt-slash"></i><p style="font-size:.8rem">Location permission denied.</p><button class="btn btn-sm btn-outline-secondary" onclick="loadNearby()">Try Again</button></div>';
  }, {enableHighAccuracy:true, timeout:8000});
}
async function cancelBook(id,ref){
  APP.confirm('Cancel booking <b>'+ref+'</b>? This cannot be undone.',async()=>{
    const d=await APP.put('<?= BASE_URL ?>/api/bookings.php',{booking_id:id,status:'cancelled'});
    if(d.success){APP.toast('Booking cancelled.','success');setTimeout(()=>location.reload(),900);}
    else APP.toast(d.message,'error');
  },'Cancel Booking');
}
</script>
