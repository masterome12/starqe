<?php
$pendingReports = (int)(dbOne("SELECT COUNT(*) as c FROM reports WHERE status='pending'")['c'] ?? 0);
?>
<aside class="sidebar" id="admin-sidebar">
    <div class="sidebar-label">MAIN</div>
    <a href="<?= BASE_URL ?>/admin/dashboard.php" class="sidebar-link <?= ($activePage??'')==='dash'?'active':'' ?>">
        <i class="bi bi-speedometer2"></i> Dashboard
    </a>
    <a href="<?= BASE_URL ?>/map.php" class="sidebar-link">
        <i class="bi bi-map"></i> Live Map
    </a>
    <div class="sidebar-label">MANAGE</div>
    <a href="<?= BASE_URL ?>/admin/stations.php" class="sidebar-link <?= ($activePage??'')==='stations'?'active':'' ?>">
        <i class="bi bi-ev-station"></i> Stations
    </a>
    <a href="<?= BASE_URL ?>/admin/users.php" class="sidebar-link <?= ($activePage??'')==='users'?'active':'' ?>">
        <i class="bi bi-people"></i> Users
    </a>
    <a href="<?= BASE_URL ?>/admin/bookings.php" class="sidebar-link <?= ($activePage??'')==='bookings'?'active':'' ?>">
        <i class="bi bi-calendar-check"></i> Bookings
    </a>
    <a href="<?= BASE_URL ?>/admin/reports.php" class="sidebar-link <?= ($activePage??'')==='reports'?'active':'' ?>">
        <i class="bi bi-flag"></i> Reports
        <?php if($pendingReports>0): ?>
        <span class="sidebar-badge"><?= $pendingReports ?></span>
        <?php endif; ?>
    </a>
    <div class="sidebar-label">ANALYTICS</div>
    <a href="<?= BASE_URL ?>/admin/analytics.php" class="sidebar-link <?= ($activePage??'')==='analytics'?'active':'' ?>">
        <i class="bi bi-bar-chart-line"></i> Analytics
    </a>
    <a href="<?= BASE_URL ?>/admin/coverage.php" class="sidebar-link <?= ($activePage??'')==='coverage'?'active':'' ?>">
        <i class="bi bi-grid-3x3-gap"></i> Coverage Planner
    </a>
    <a href="<?= BASE_URL ?>/admin/history.php" class="sidebar-link <?= ($activePage??'')==='history'?'active':'' ?>">
        <i class="bi bi-clock-history"></i> History Log
    </a>
    <div class="sidebar-label">SYSTEM</div>
    <a href="<?= BASE_URL ?>/admin/settings.php" class="sidebar-link <?= ($activePage??'')==='settings'?'active':'' ?>">
        <i class="bi bi-gear"></i> Settings
    </a>
    <a href="<?= BASE_URL ?>/profile.php" class="sidebar-link">
        <i class="bi bi-person-circle"></i> My Profile
    </a>
    <a href="<?= BASE_URL ?>/logout.php" class="sidebar-link text-danger">
        <i class="bi bi-box-arrow-right"></i> Logout
    </a>
</aside>
