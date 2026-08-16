<?php
require_once '../config/config.php';
requireAdmin();
$pageTitle='History Log'; $activePage='history'; $settings=getSettings();
$page   = max(1,intVal($_GET['page']??1));
$per    = 40; $off = ($page-1)*$per;
$rows   = dbAll("SELECT h.*,u.fullname FROM history h LEFT JOIN users u ON h.user_id=u.user_id ORDER BY h.created_at DESC LIMIT $per OFFSET $off");
$total  = (int)(dbOne('SELECT COUNT(*) c FROM history')['c']??0);
$pages  = (int)ceil($total/$per);
include '../includes/header.php';
include '../includes/admin_sidebar.php';
?>
<div class="admin-wrap"><div class="content">
  <h1 style="font-size:1.7rem;margin-bottom:1.5rem">System History Log</h1>
  <div class="card-s">
    <div class="px-3 py-2 border-bottom"><span style="font-size:.875rem;font-weight:600"><?= number_format($total) ?> total events</span></div>
    <?php if(empty($rows)): ?>
    <div class="empty p-5"><i class="bi bi-clock-history"></i><h5>No history yet</h5></div>
    <?php else: ?>
    <div style="overflow-x:auto"><table class="tbl w-100">
      <thead><tr><th>User</th><th>Action</th><th>Description</th><th>IP</th><th>Date & Time</th></tr></thead>
      <tbody>
      <?php
      $icons=['LOGIN'=>'bi-box-arrow-in-right text-success','LOGOUT'=>'bi-box-arrow-right text-muted','REGISTER'=>'bi-person-plus text-primary','BOOKING_CREATED'=>'bi-calendar-plus text-success','BOOKING_STATUS'=>'bi-calendar-check text-warning','STATION_CREATED'=>'bi-plus-circle text-success','STATION_UPDATED'=>'bi-pencil text-info','STATION_DELETED'=>'bi-trash text-danger','USER_UPDATED'=>'bi-person-gear text-warning','USER_DELETED'=>'bi-person-x text-danger','REPORT_SUBMITTED'=>'bi-flag text-danger','REPORT_UPDATED'=>'bi-flag-check text-warning','SETTINGS_UPDATED'=>'bi-gear text-secondary','PROFILE_UPDATED'=>'bi-person-check text-info','PASSWORD_CHANGED'=>'bi-shield-lock text-warning'];
      foreach($rows as $h): $ico=$icons[$h['action']]??'bi-activity text-muted'; ?>
      <tr>
        <td style="font-size:.875rem"><span style="font-weight:600"><?= $h['fullname'] ? clean($h['fullname']) : '<span style="color:var(--muted)">System</span>' ?></span></td>
        <td><div class="d-flex align-items-center gap-2"><i class="bi <?= $ico ?>"></i><span style="font-size:.82rem;font-weight:600"><?= clean(str_replace('_',' ',$h['action'])) ?></span></div></td>
        <td style="font-size:.82rem;color:var(--muted);max-width:280px"><div class="text-truncate"><?= clean($h['description']) ?></div></td>
        <td style="font-size:.78rem;color:var(--muted)"><?= clean($h['ip_address']??'—') ?></td>
        <td style="font-size:.8rem;white-space:nowrap"><?= date('M d, Y H:i',strtotime($h['created_at'])) ?></td>
      </tr>
      <?php endforeach; ?>
      </tbody>
    </table></div>
    <div class="p-3 border-top d-flex justify-content-center">
      <div class="pager">
        <?php for($i=1;$i<=$pages;$i++): ?>
        <a href="?page=<?= $i ?>" class="<?= $i===$page?'cur':'' ?>"><?= $i ?></a>
        <?php endfor; ?>
      </div>
    </div>
    <?php endif; ?>
  </div>
</div></div>
<?php include '../includes/footer.php'; ?>
