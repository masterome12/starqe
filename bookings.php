<?php
require_once 'config/config.php';
requireLogin();
$pageTitle='My Bookings'; $activePage='bookings'; $settings=getSettings();
$filter = sanitize($_GET['status']??'');
$w = $filter ? 'AND b.status=?' : '';
$p = $filter ? [currentUserId(),$filter] : [currentUserId()];
$bookings = dbAll("SELECT b.*,s.station_name,s.city,s.charging_type FROM bookings b JOIN stations s ON b.station_id=s.station_id WHERE b.user_id=? $w ORDER BY b.created_at DESC",$p);
include 'includes/header.php';
include 'includes/user_sidebar.php';
?>
<meta name="base-url" content="<?= BASE_URL ?>"><meta name="csrf" content="<?= csrf() ?>">
<div class="with-sidebar"><div class="content" style="max-width:900px;margin:0 auto">
  <?= breadcrumbs([['label'=>'My Bookings']]) ?>
  <div class="d-flex align-items-center justify-content-between mb-4 flex-wrap gap-3">
    <div><h1 style="font-size:1.7rem;margin-bottom:.2rem">My Bookings</h1>
      <p class="text-muted mb-0" style="font-size:.875rem"><?= count($bookings) ?> booking(s)</p></div>
    <a href="<?= BASE_URL ?>/map.php" class="btn-green btn"><i class="bi bi-plus-lg me-1"></i>New Booking</a>
  </div>
  <div class="d-flex gap-2 mb-4 flex-wrap">
    <?php foreach([''=>'All','pending'=>'Pending','confirmed'=>'Confirmed','completed'=>'Completed','cancelled'=>'Cancelled'] as $v=>$l): ?>
    <a href="?status=<?= $v ?>" class="btn btn-sm <?= $filter===$v?'btn-green btn':'btn-outline-secondary' ?>"><?= $l ?></a>
    <?php endforeach; ?>
  </div>
  <?php if(empty($bookings)): ?>
  <div class="card-s"><div class="empty p-5"><i class="bi bi-calendar-x"></i><h5>No bookings found</h5>
    <a href="<?= BASE_URL ?>/map.php" class="btn-green btn btn-sm mt-2">Find a Station</a></div></div>
  <?php else: ?>
  <div class="d-flex flex-column gap-3">
  <?php foreach($bookings as $b): ?>
  <div class="card-s"><div class="card-bd">
    <div class="row align-items-center g-3">
      <div class="col-md-5">
        <div style="font-size:.75rem;color:var(--muted);font-weight:600"><?= clean($b['reference_no']) ?></div>
        <div style="font-weight:700"><?= clean($b['station_name']) ?></div>
        <div style="font-size:.82rem;color:var(--muted)"><i class="bi bi-geo-alt me-1"></i><?= clean($b['city']) ?> · <?= $b['charging_type'] ?></div>
      </div>
      <div class="col-md-4">
        <div style="font-size:.8rem;color:var(--muted)">
          <div><i class="bi bi-calendar3 me-1"></i><?= date('M d, Y',strtotime($b['booking_date'])) ?></div>
          <div><i class="bi bi-clock me-1"></i><?= date('h:i A',strtotime($b['booking_time'])) ?> · <?= $b['duration_hours'] ?>h</div>
          <div style="font-weight:700;color:var(--green-text);margin-top:.2rem">₱<?= number_format($b['total_amount'],2) ?></div>
        </div>
      </div>
      <div class="col-md-3 d-flex flex-column align-items-md-end gap-2">
        <?= statusPill($b['status']) ?>
        <div class="d-flex gap-2">
          <a href="<?= BASE_URL ?>/booking.php?ref=<?= $b['reference_no'] ?>" class="btn-outline-g btn btn-sm">View</a>
          <?php if(in_array($b['status'],['pending','confirmed'])): ?>
          <button class="btn btn-sm btn-outline-danger" onclick="cancelBook(<?= $b['booking_id'] ?>,'<?= $b['reference_no'] ?>')">Cancel</button>
          <?php elseif($b['status']==='completed'): ?>
          <a href="<?= BASE_URL ?>/booking.php?station_id=<?= $b['station_id'] ?>" class="btn-outline-g btn btn-sm">Rebook</a>
          <?php endif; ?>
        </div>
      </div>
    </div>
  </div></div>
  <?php endforeach; ?>
  </div>
  <?php endif; ?>
</div></div>
<?php include 'includes/footer.php'; ?>
<script>
async function cancelBook(id,ref){
  APP.confirm('Cancel booking <b>'+ref+'</b>? This cannot be undone.',async()=>{
    const d=await APP.put('<?= BASE_URL ?>/api/bookings.php',{booking_id:id,status:'cancelled'});
    if(d.success){APP.toast('Cancelled.','success');setTimeout(()=>location.reload(),900);}else APP.toast(d.message,'error');
  },'Cancel Booking');
}
</script>
