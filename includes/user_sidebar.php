<?php
// Side nav for the logged-in area — mirrors includes/admin_sidebar.php so
// every account page (dashboard, bookings, favorites, history, profile)
// has the same persistent navigation instead of only the top navbar.
//
// For an admin, this also inlines the full admin toolset (Stations,
// Users, Bookings, Reports, Analytics, Coverage Planner, History Log,
// Settings) so it's available directly from their personal dashboard,
// not just after clicking through to /admin/dashboard.php.
$pendingReports = isAdmin() ? (int)(dbOne("SELECT COUNT(*) as c FROM reports WHERE status='pending'")['c'] ?? 0) : 0;
?>
<aside class="sidebar" id="user-sidebar">
    <div class="sidebar-label">MAIN</div>
    <a href="<?= BASE_URL ?>/dashboard.php" class="sidebar-link <?= ($activePage??'')==='dashboard'?'active':'' ?>" title="Dashboard">
        <i class="bi bi-speedometer2"></i> <span class="lbl">Dashboard</span>
    </a>
    <a href="<?= BASE_URL ?>/map.php" class="sidebar-link <?= ($activePage??'')==='map'?'active':'' ?>" title="Live Map">
        <i class="bi bi-map"></i> <span class="lbl">Live Map</span>
    </a>
    <div class="sidebar-label">MY ACCOUNT</div>
    <a href="<?= BASE_URL ?>/bookings.php" class="sidebar-link <?= ($activePage??'')==='bookings'?'active':'' ?>" title="My Bookings">
        <i class="bi bi-calendar-check"></i> <span class="lbl">My Bookings</span>
    </a>
    <a href="<?= BASE_URL ?>/favorites.php" class="sidebar-link <?= ($activePage??'')==='favorites'?'active':'' ?>" title="Favorites">
        <i class="bi bi-heart"></i> <span class="lbl">Favorites</span>
    </a>
    <a href="<?= BASE_URL ?>/history.php" class="sidebar-link <?= ($activePage??'')==='history'?'active':'' ?>" title="Activity History">
        <i class="bi bi-clock-history"></i> <span class="lbl">Activity History</span>
    </a>
    <a href="<?= BASE_URL ?>/profile.php" class="sidebar-link <?= ($activePage??'')==='profile'?'active':'' ?>" title="My Profile">
        <i class="bi bi-person-circle"></i> <span class="lbl">My Profile</span>
    </a>
    <?php if (isAdmin()): ?>
    <div class="sidebar-label">MANAGE</div>
    <a href="<?= BASE_URL ?>/admin/stations.php" class="sidebar-link" title="Stations">
        <i class="bi bi-ev-station"></i> <span class="lbl">Stations</span>
    </a>
    <a href="<?= BASE_URL ?>/admin/users.php" class="sidebar-link" title="Users">
        <i class="bi bi-people"></i> <span class="lbl">Users</span>
    </a>
    <a href="<?= BASE_URL ?>/admin/bookings.php" class="sidebar-link" title="All Bookings">
        <i class="bi bi-calendar-check"></i> <span class="lbl">All Bookings</span>
    </a>
    <a href="<?= BASE_URL ?>/admin/reports.php" class="sidebar-link" title="Reports">
        <i class="bi bi-flag"></i> <span class="lbl">Reports</span>
        <?php if($pendingReports>0): ?>
        <span class="sidebar-badge"><?= $pendingReports ?></span>
        <?php endif; ?>
    </a>
    <div class="sidebar-label">ANALYTICS</div>
    <a href="<?= BASE_URL ?>/admin/analytics.php" class="sidebar-link" title="Analytics">
        <i class="bi bi-bar-chart-line"></i> <span class="lbl">Analytics</span>
    </a>
    <a href="<?= BASE_URL ?>/admin/coverage.php" class="sidebar-link" title="Coverage Planner">
        <i class="bi bi-grid-3x3-gap"></i> <span class="lbl">Coverage Planner</span>
    </a>
    <a href="<?= BASE_URL ?>/admin/history.php" class="sidebar-link" title="History Log">
        <i class="bi bi-clock-history"></i> <span class="lbl">History Log</span>
    </a>
    <div class="sidebar-label">SYSTEM</div>
    <a href="<?= BASE_URL ?>/admin/settings.php" class="sidebar-link" title="Settings">
        <i class="bi bi-gear"></i> <span class="lbl">Settings</span>
    </a>
    <?php endif; ?>
    <a href="<?= BASE_URL ?>/logout.php" class="sidebar-link text-danger" title="Logout">
        <i class="bi bi-box-arrow-right"></i> <span class="lbl">Logout</span>
    </a>
</aside>
