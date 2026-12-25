<?php
// Usage: set $pageTitle and $activePage before including
$settings   = getSettings();
$siteName   = $settings['site_name'] ?? 'STARQE';
$flash      = getFlash();
// Reasons carried by redirects (see requireLogin/requireAdmin). Looked up
// by key, so the URL can never put its own text on the page.
$flash    ??= [
    'session_ended' => ['type'=>'warning','msg'=>'Please sign in to continue.'],
    'unauthorized'  => ['type'=>'error',  'msg'=>'You do not have permission to open that page.'],
][is_string($_GET['msg'] ?? null) ? $_GET['msg'] : ''] ?? null;
$userPic    = $_SESSION['pic'] ?? '';
$userInitial= strtoupper(substr(currentName(), 0, 1));
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title><?= isset($pageTitle) ? clean($pageTitle).' — ' : '' ?><?= clean($siteName) ?></title>
<script>
// Before anything paints, so a dark page never flashes white. The saved
// choice wins; otherwise follow the device.
(function(){var t;try{t=localStorage.getItem('theme')}catch(e){}
document.documentElement.dataset.bsTheme=t||(matchMedia('(prefers-color-scheme: dark)').matches?'dark':'light')})();
</script>
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css">
<link rel="stylesheet" href="https://unpkg.com/leaflet@1.9.4/dist/leaflet.css">
<link rel="stylesheet" href="https://unpkg.com/leaflet.markercluster@1.5.3/dist/MarkerCluster.css">
<link rel="stylesheet" href="https://unpkg.com/leaflet.markercluster@1.5.3/dist/MarkerCluster.Default.css">
<link rel="stylesheet" href="<?= BASE_URL ?>/assets/css/icons.css?v=<?= @filemtime(BASE_PATH.'/../assets/css/icons.css') ?: time() ?>">
<link rel="stylesheet" href="<?= BASE_URL ?>/assets/css/style.css?v=<?= @filemtime(BASE_PATH.'/../assets/css/style.css') ?: time() ?>">
<?php if(isset($extraHead)) echo $extraHead; ?>
</head>
<body data-logged-in="<?= isUser() ? '1' : '0' ?>" data-is-admin="<?= isAdmin() ? '1' : '0' ?>">

<!-- ── NAVBAR ─────────────────────────────────────────────── -->
<nav class="starqe-navbar">
    <button id="sidebar-toggle" class="sidebar-toggle-btn" aria-label="Toggle menu" aria-expanded="false"><i class="bi bi-list"></i></button>
    <a class="navbar-brand" href="<?= BASE_URL ?>/index.php" aria-label="STARQE home">
        <i class="bi bi-ev-station"></i>STARQE
    </a>
    <div class="navbar-links">
        <?php /* data-primary survives the ≤768px nav collapse (icon-only).
                 index.php and map.php have no sidebar, so without this a
                 phone user on those pages had no route to Map or Dashboard
                 at all — the hamburger is hidden when no sidebar exists. */ ?>
        <a href="<?= BASE_URL ?>/map.php" data-primary title="Map" class="nav-link <?= ($activePage??'')==='map'?'active':'' ?>">
            <i class="bi bi-map me-1" aria-hidden="true"></i><span>Map</span>
        </a>
        <?php if(isLoggedIn() && currentRole()!=='guest'): ?>
            <a href="<?= BASE_URL ?>/dashboard.php" data-primary title="Dashboard" class="nav-link <?= ($activePage??'')==='dashboard'?'active':'' ?>">
                <i class="bi bi-speedometer2 me-1" aria-hidden="true"></i><span>Dashboard</span>
            </a>
            <a href="<?= BASE_URL ?>/bookings.php"   class="nav-link <?= ($activePage??'')==='bookings'?'active':'' ?>">
                <i class="bi bi-calendar-check me-1"></i>Bookings
            </a>
            <a href="<?= BASE_URL ?>/favorites.php"  class="nav-link <?= ($activePage??'')==='favorites'?'active':'' ?>">
                <i class="bi bi-heart me-1"></i>Favorites
            </a>
            <?php if(isAdmin()): ?>
            <a href="<?= BASE_URL ?>/admin/dashboard.php" class="nav-link <?= ($activePage??'')==='admin'?'active':'' ?>">
                <i class="bi bi-shield-check me-1"></i>Admin
            </a>
            <?php endif; ?>
            <div class="dropdown ms-2">
                <button type="button" class="user-avatar" data-bs-toggle="dropdown" aria-haspopup="true" aria-expanded="false" aria-label="Account menu for <?= clean(currentName()) ?>">
                    <?php if($userPic && file_exists(BASE_PATH.'/../assets/uploads/profiles/'.$userPic)): ?>
                        <img src="<?= BASE_URL ?>/assets/uploads/profiles/<?= clean($userPic) ?>" alt="">
                    <?php else: ?>
                        <?= $userInitial ?>
                    <?php endif; ?>
                </button>
                <ul class="dropdown-menu dropdown-menu-end" style="min-width:200px">
                    <li class="px-3 py-2 border-bottom">
                        <div style="font-weight:700"><?= clean(currentName()) ?></div>
                        <div class="text-muted" style="font-size:.8rem"><?= ucfirst(currentRole()) ?></div>
                    </li>
                    <li><a class="dropdown-item" href="<?= BASE_URL ?>/profile.php"><i class="bi bi-person me-2"></i>Profile</a></li>
                    <li><a class="dropdown-item" href="<?= BASE_URL ?>/history.php"><i class="bi bi-clock-history me-2"></i>History</a></li>
                    <li><hr class="dropdown-divider"></li>
                    <li><a class="dropdown-item text-danger" href="<?= BASE_URL ?>/logout.php"><i class="bi bi-box-arrow-right me-2"></i>Sign out</a></li>
                </ul>
            </div>
        <?php else: ?>
            <a href="<?= BASE_URL ?>/login.php" data-primary class="nav-link">Sign in</a>
            <a href="<?= BASE_URL ?>/register.php" class="nav-link btn-nav-cta">Create account</a>
        <?php endif; ?>
        <button type="button" class="theme-btn" data-click="toggleTheme" aria-label="Switch between light and dark"><i class="bi bi-moon" aria-hidden="true"></i><i class="bi bi-sun" aria-hidden="true"></i></button>
    </div>
</nav>
<div class="sidebar-backdrop" id="sidebar-backdrop"></div>

<?php if($flash): ?>
<div class="alert alert-<?= $flash['type']==='error'?'danger':$flash['type'] ?> alert-dismissible flash-alert" role="alert">
    <?= clean($flash['msg']) ?>
    <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Dismiss"></button>
</div>
<?php endif; ?>
