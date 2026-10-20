<?php
require_once 'config/config.php';
requireLogin();
$pageTitle='Activity History'; $activePage='history'; $settings=getSettings();
$history=dbAll('SELECT * FROM history WHERE user_id=? ORDER BY created_at DESC LIMIT 100',[currentUserId()]);
include 'includes/header.php';
include 'includes/user_sidebar.php';
?>
<div class="with-sidebar"><div class="content" style="max-width:720px;margin:0 auto">
  <?= breadcrumbs([['label'=>'Activity History']]) ?>
  <h1 style="font-size:1.7rem;margin-bottom:.3rem">Activity History</h1>
  <p class="text-muted mb-4" style="font-size:.875rem">Your recent actions in STARQE</p>
  <?php if(empty($history)): ?>
  <div class="card-s"><div class="empty p-5"><i class="bi bi-clock-history"></i><h5>No activity yet</h5></div></div>
  <?php else: ?>
  <div class="card-s">
    <?php
    $icons=['LOGIN'=>'bi-box-arrow-in-right text-success','LOGOUT'=>'bi-box-arrow-right text-muted','REGISTER'=>'bi-person-plus text-primary','BOOKING_CREATED'=>'bi-calendar-plus text-success','BOOKING_STATUS'=>'bi-calendar-check text-warning','PROFILE_UPDATED'=>'bi-person-check text-info','PASSWORD_CHANGED'=>'bi-shield-lock text-warning','REPORT_SUBMITTED'=>'bi-flag text-danger'];
    foreach($history as $h):
    $ico=$icons[$h['action']]??'bi-activity text-muted';
    ?>
    <div class="d-flex gap-3 px-4 py-3 border-bottom align-items-start">
      <div style="width:34px;height:34px;border-radius:50%;background:var(--green-lite);display:flex;align-items:center;justify-content:center;flex-shrink:0">
        <i class="bi <?= $ico ?>" style="font-size:.85rem"></i>
      </div>
      <div style="flex:1;min-width:0">
        <div style="font-weight:600;font-size:.875rem"><?= clean(str_replace('_',' ',$h['action'])) ?></div>
        <div style="font-size:.82rem;color:var(--muted)" class="text-truncate"><?= clean($h['description']) ?></div>
      </div>
      <div style="font-size:.75rem;color:var(--light);white-space:nowrap"><?= date('M d, H:i',strtotime($h['created_at'])) ?></div>
    </div>
    <?php endforeach; ?>
  </div>
  <?php endif; ?>
</div></div>
<?php include 'includes/footer.php'; ?>
