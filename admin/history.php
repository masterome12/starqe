<?php
require_once '../config/config.php';
requireAdmin();
$pageTitle='History Log'; $activePage='admin-history'; $settings=getSettings();

// Raw-but-stripped for the SQL LIKE; clean() is applied where it's echoed
// back into the search box, not here (see the input's value attribute).
$q      = sanitize($_GET['q']    ?? '');
$action = clean($_GET['action'] ?? '');
$status = sanitize($_GET['status'] ?? '');
$from   = clean($_GET['from']   ?? '');
$to     = clean($_GET['to']     ?? '');
$page   = max(1,intVal($_GET['page']??1));
$per    = 40; $off = ($page-1)*$per;

$icons=['LOGIN'=>'bi-box-arrow-in-right text-success','LOGOUT'=>'bi-box-arrow-right text-muted','REGISTER'=>'bi-person-plus text-primary','BOOKING_CREATED'=>'bi-calendar-plus text-success','BOOKING_STATUS'=>'bi-calendar-check text-warning','STATION_CREATED'=>'bi-plus-circle text-success','STATION_UPDATED'=>'bi-pencil text-info','STATION_DELETED'=>'bi-trash text-danger','USER_UPDATED'=>'bi-person-gear text-warning','USER_DELETED'=>'bi-person-x text-danger','REPORT_SUBMITTED'=>'bi-flag text-danger','REPORT_UPDATED'=>'bi-flag-check text-warning','SETTINGS_UPDATED'=>'bi-gear text-secondary','PROFILE_UPDATED'=>'bi-person-check text-info','PASSWORD_CHANGED'=>'bi-shield-lock text-warning','FAVORITE_ADDED'=>'bi-heart-fill text-danger','FAVORITE_REMOVED'=>'bi-heart text-muted'];

$where=[]; $params=[];
if ($q)      { $where[]='(u.fullname LIKE ? OR h.description LIKE ?)'; $params[]="%$q%"; $params[]="%$q%"; }
if ($action) { $where[]='h.action=?'; $params[]=$action; }
// "history" has no structured status column — status here is the outcome
// word (confirmed/cancelled/approved/…) already embedded in the logged
// description, e.g. "Booking #5 → confirmed". A pragmatic text match
// given the schema; a dedicated column would make this exact if needed.
if ($status) { $where[]='h.description LIKE ?'; $params[]="%$status%"; }
if ($from)   { $where[]='h.created_at >= ?'; $params[]="$from 00:00:00"; }
if ($to)     { $where[]='h.created_at <= ?'; $params[]="$to 23:59:59"; }
$wc = $where ? 'WHERE '.implode(' AND ',$where) : '';

$rows  = dbAll("SELECT h.*,u.fullname FROM history h LEFT JOIN users u ON h.user_id=u.user_id $wc ORDER BY h.created_at DESC LIMIT $per OFFSET $off", $params);
$total = (int)(dbOne("SELECT COUNT(*) c FROM history h LEFT JOIN users u ON h.user_id=u.user_id $wc", $params)['c'] ?? 0);
$pages = (int)ceil($total/$per);

$actionOptions = array_keys($icons);
sort($actionOptions);
$qs = fn($extra) => http_build_query(array_merge(['q'=>$q,'action'=>$action,'status'=>$status,'from'=>$from,'to'=>$to],$extra));

include '../includes/header.php';
include '../includes/sidebar.php';
?>
<meta name="base-url" content="<?= BASE_URL ?>"><meta name="csrf" content="<?= csrf() ?>">
<div class="admin-wrap"><div class="content">
  <?= breadcrumbs([['label'=>'Admin','url'=>BASE_URL.'/admin/dashboard.php'],['label'=>'History Log']]) ?>
  <h1 style="font-size:1.7rem;margin-bottom:1.5rem">History log</h1>

  <div class="card-s mb-4"><div class="card-bd p-3">
    <form method="get" id="h-form" class="row g-2 align-items-end">
      <div class="col-md-3">
        <label class="lbl" for="h-q">Search</label>
        <input type="text" id="h-q" name="q" class="inp" maxlength="100" placeholder="User or description" value="<?= clean($q) ?>">
      </div>
      <div class="col-md-2">
        <label class="lbl" for="h-action">Action</label>
        <select id="h-action" name="action" class="inp">
          <option value="">All Actions</option>
          <?php foreach($actionOptions as $a): ?>
          <option value="<?= $a ?>" <?= $action===$a?'selected':'' ?>><?= clean(str_replace('_',' ',$a)) ?></option>
          <?php endforeach; ?>
        </select>
      </div>
      <div class="col-md-2">
        <label class="lbl" for="h-status">Status</label>
        <select id="h-status" name="status" class="inp">
          <option value="">Any</option>
          <?php foreach(['pending','confirmed','cancelled','completed','approved','rejected','enabled','disabled'] as $s): ?>
          <option value="<?= $s ?>" <?= $status===$s?'selected':'' ?>><?= ucfirst($s) ?></option>
          <?php endforeach; ?>
        </select>
      </div>
      <div class="col-md-2">
        <label class="lbl" for="h-from">From</label>
        <input type="date" id="h-from" name="from" class="inp" value="<?= clean($from) ?>">
      </div>
      <div class="col-md-2">
        <label class="lbl" for="h-to">To</label>
        <input type="date" id="h-to" name="to" class="inp" value="<?= clean($to) ?>">
      </div>
      <div class="col-md-1 d-flex gap-1">
        <button type="submit" class="btn-green btn flex-fill" title="Search" aria-label="Search"><i class="bi bi-search"></i></button>
      </div>
      <?php if($q||$action||$status||$from||$to): ?>
      <div class="col-12"><a href="<?= BASE_URL ?>/admin/history.php" class="btn btn-sm btn-outline-secondary"><i class="bi bi-x-lg me-1"></i>Clear filters</a></div>
      <?php endif; ?>
    </form>
  </div></div>

  <div class="card-s">
    <div class="px-3 py-2 border-bottom"><span style="font-size:.875rem;font-weight:600"><?= number_format($total) ?> event(s) found</span></div>
    <?php if(empty($rows)): ?>
    <div class="empty p-5"><i class="bi bi-clock-history"></i><h5>No matching history</h5><p style="font-size:.875rem">Try widening your search or clearing filters.</p></div>
    <?php else: ?>
    <div style="overflow-x:auto"><table class="tbl w-100">
      <thead><tr><th scope="col">User</th><th scope="col">Action</th><th scope="col">Description</th><th scope="col">IP</th><th scope="col">Date &amp; Time</th></tr></thead>
      <tbody>
      <?php foreach($rows as $h): $ico=$icons[$h['action']]??'bi-activity text-muted'; ?>
      <tr>
        <td style="font-size:.875rem"><span style="font-weight:600"><?= $h['fullname'] ? clean($h['fullname']) : '<span style="color:var(--muted)">System</span>' ?></span></td>
        <td><div class="d-flex align-items-center gap-2"><i class="bi <?= $ico ?>"></i><span style="font-size:.82rem;font-weight:600"><?= clean(str_replace('_',' ',$h['action'])) ?></span></div></td>
        <td style="font-size:.82rem;color:var(--muted);max-width:280px">
          <div class="text-truncate"><?= clean($h['description']) ?></div>
          <?php if (!empty($h['meta'])): $meta = json_decode($h['meta'], true); ?>
          <details style="margin-top:.2rem">
            <summary style="cursor:pointer;font-size:.7rem;color:var(--blue-text);list-style:none">View changes</summary>
            <pre style="font-size:.7rem;background:var(--bg-soft);border-radius:4px;padding:.4rem .5rem;margin:.3rem 0 0;white-space:pre-wrap;max-width:260px"><?= clean(json_encode($meta, JSON_PRETTY_PRINT)) ?></pre>
          </details>
          <?php endif; ?>
        </td>
        <td style="font-size:.78rem;color:var(--muted)"><?= clean($h['ip_address']??'—') ?></td>
        <td style="font-size:.8rem;white-space:nowrap"><?= date('M d, Y H:i',strtotime($h['created_at'])) ?></td>
      </tr>
      <?php endforeach; ?>
      </tbody>
    </table></div>
    <div class="p-3 border-top d-flex justify-content-center">
      <div class="pager">
        <?php for($i=1,$last=0;$i<=$pages;$i++):
          if ($i>1 && $i<$pages && abs($i-$page)>2) continue;
          if ($i-$last>1): ?><span class="gap">…</span><?php endif; $last=$i; ?>
        <a href="?<?= clean($qs(['page'=>$i])) ?>" class="<?= $i===$page?'cur':'' ?>"<?= $i===$page?' aria-current="page"':'' ?>><?= $i ?></a>
        <?php endfor; ?>
      </div>
    </div>
    <?php endif; ?>
  </div>
</div></div>
<?php include '../includes/footer.php'; ?>
<script>
const DATES_V = APP.forms.attach({
  'h-to': [Object.assign(v => {
    const from = document.getElementById('h-from').value;
    return v && from && v < from ? 'This is before the From date.' : null;
  }, {watch:'h-from'})],
});
document.getElementById('h-form').addEventListener('submit', e => { if (!DATES_V.validateAll()) e.preventDefault(); });
</script>
