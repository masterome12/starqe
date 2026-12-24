<?php
require_once 'config/config.php';
requireLogin();
$pageTitle='Favorites'; $activePage='favorites'; $settings=getSettings();
$favs=dbAll('SELECT f.*,s.station_name,s.address,s.city,s.status,s.charging_type,s.available_ports,s.total_ports,s.price_per_kwh,s.station_id FROM favorites f JOIN stations s ON f.station_id=s.station_id WHERE f.user_id=? ORDER BY f.created_at DESC',[currentUserId()]);
include 'includes/header.php';
include 'includes/user_sidebar.php';
?>
<meta name="base-url" content="<?= BASE_URL ?>"><meta name="csrf" content="<?= csrf() ?>">
<div class="with-sidebar"><div class="content" style="max-width:960px;margin:0 auto">
  <?= breadcrumbs([['label'=>'Favorites']]) ?>
  <div class="d-flex align-items-center justify-content-between mb-4 flex-wrap gap-3">
    <div><h1 style="font-size:1.7rem;margin-bottom:.2rem">Favorite Stations</h1>
      <p class="text-muted mb-0" style="font-size:.875rem"><?= count($favs) ?> saved</p></div>
    <a href="<?= BASE_URL ?>/map.php" class="btn-outline-g btn"><i class="bi bi-map-fill me-1"></i>Browse Map</a>
  </div>
  <?php if(empty($favs)): ?>
  <div class="card-s"><div class="empty p-5"><i class="bi bi-heart"></i><h5>No favorites yet</h5>
    <p style="font-size:.875rem">Tap the heart on any station to save it here.</p>
    <a href="<?= BASE_URL ?>/map.php" class="btn-green btn btn-sm mt-2">Explore Stations</a></div></div>
  <?php else: ?>
  <div class="row g-3">
  <?php foreach($favs as $f): ?>
  <div class="col-md-6 col-lg-4" id="fc-<?= $f['station_id'] ?>">
    <div class="station-card">
      <div class="p-3">
        <div class="d-flex gap-2 align-items-center mb-1">
          <span class="pill type-<?= strtolower(str_replace('/','',$f['charging_type'])) ?>" style="font-size:.7rem"><i class="bi bi-lightning me-1"></i><?= $f['charging_type'] ?></span>
          <?= statusPill($f['status']) ?>
        </div>
        <div style="font-weight:700;font-size:.95rem" class="text-truncate mb-1"><?= clean($f['station_name']) ?></div>
        <div style="font-size:.78rem;color:var(--muted)" class="text-truncate mb-2"><i class="bi bi-geo-alt me-1"></i><?= clean($f['address']) ?>, <?= clean($f['city']) ?></div>
        <div class="d-flex justify-content-between align-items-center mb-2">
          <span style="font-size:.8rem;color:var(--muted)"><i class="bi bi-plug me-1"></i><?= $f['available_ports'] ?>/<?= $f['total_ports'] ?> free</span>
          <span style="font-size:.85rem;font-weight:700;color:var(--green-text)">₱<?= number_format($f['price_per_kwh'],2) ?>/kWh</span>
        </div>
        <div class="d-flex gap-2">
          <a href="<?= BASE_URL ?>/map.php?sid=<?= $f['station_id'] ?>" class="btn btn-outline-secondary btn-sm flex-fill"><i class="bi bi-map me-1"></i>View</a>
          <a href="<?= BASE_URL ?>/booking.php?station_id=<?= $f['station_id'] ?>" class="btn-green btn btn-sm flex-fill"><i class="bi bi-calendar-plus me-1"></i>Book</a>
          <button class="btn btn-sm btn-outline-danger" onclick="removeFav(<?= (int)$f['station_id'] ?>, <?= jsAttr($f['station_name']) ?>)"
                  title="Remove from favorites" aria-label="Remove <?= clean($f['station_name']) ?> from favorites"><i class="bi bi-heart-fill" aria-hidden="true"></i></button>
        </div>
      </div>
    </div>
  </div>
  <?php endforeach; ?>
  </div>
  <?php endif; ?>
</div></div>
<?php include 'includes/footer.php'; ?>
<script>
// Was: a single unconfirmed request with no else-branch — a mis-tapped heart
// silently deleted a saved station, and if the call failed (or the toggle
// came back as 'added') absolutely nothing happened on screen.
function removeFav(sid, name){
  APP.confirm('Remove <b>'+APP.esc(name)+'</b> from your favorites?', async () => {
    const card = document.getElementById('fc-'+sid);
    const btn  = card?.querySelector('.btn-outline-danger');
    await APP.withLock(btn, async () => {
      const r = await APP.post('<?= BASE_URL ?>/api/favorites.php',{station_id:sid});
      if (r.success && r.data.action==='removed') {
        card?.remove();
        APP.toast('Removed from favorites.','success');
        // Drop back to the empty state rather than leaving a bare heading.
        if (!document.querySelectorAll('[id^="fc-"]').length) location.reload();
      } else {
        APP.toast(r.message || 'Could not remove this favorite. Please try again.','error');
      }
    }, 'Removing…');
  }, 'Remove Favorite');
}
</script>
