<?php
$pendingReports = (int)(dbOne("SELECT COUNT(*) as c FROM reports WHERE status='pending'")['c'] ?? 0);
?>
<aside class="sidebar" id="admin-sidebar">
    <div class="sidebar-label">Main</div>
    <a href="<?= BASE_URL ?>/admin/dashboard.php" class="sidebar-link <?= ($activePage??'')==='dash'?'active':'' ?>" title="Dashboard">
        <i class="bi bi-speedometer2"></i> <span class="lbl">Dashboard</span>
    </a>
    <a href="<?= BASE_URL ?>/map.php" class="sidebar-link" title="Live Map">
        <i class="bi bi-map"></i> <span class="lbl">Live Map</span>
    </a>
    <a href="<?= BASE_URL ?>/assistant.php" class="sidebar-link <?= ($activePage??'')==='assistant'?'active':'' ?>" title="Assistant">
        <i class="bi bi-chat"></i> <span class="lbl">Assistant</span>
    </a>
    <div class="sidebar-label">Manage</div>
    <a href="<?= BASE_URL ?>/admin/stations.php" class="sidebar-link <?= ($activePage??'')==='stations'?'active':'' ?>" title="Stations">
        <i class="bi bi-ev-station"></i> <span class="lbl">Stations</span>
    </a>
    <a href="<?= BASE_URL ?>/admin/users.php" class="sidebar-link <?= ($activePage??'')==='users'?'active':'' ?>" title="Users">
        <i class="bi bi-people"></i> <span class="lbl">Users</span>
    </a>
    <a href="<?= BASE_URL ?>/admin/bookings.php" class="sidebar-link <?= ($activePage??'')==='admin-bookings'?'active':'' ?>" title="Bookings">
        <i class="bi bi-calendar-check"></i> <span class="lbl">Bookings</span>
    </a>
    <a href="<?= BASE_URL ?>/admin/reports.php" class="sidebar-link <?= ($activePage??'')==='reports'?'active':'' ?>" title="Reports">
        <i class="bi bi-flag"></i> <span class="lbl">Reports</span>
        <?php if($pendingReports>0): ?>
        <span class="sidebar-badge"><?= $pendingReports ?></span>
        <?php endif; ?>
    </a>
    <div class="sidebar-label">Analytics</div>
    <a href="<?= BASE_URL ?>/admin/coverage.php" class="sidebar-link <?= ($activePage??'')==='coverage'?'active':'' ?>" title="Coverage Planner">
        <i class="bi bi-grid-3x3-gap"></i> <span class="lbl">Coverage Planner</span>
    </a>
    <a href="<?= BASE_URL ?>/admin/siting.php" class="sidebar-link <?= ($activePage??'')==='siting'?'active':'' ?>" title="Siting Optimiser">
        <i class="bi bi-cpu"></i> <span class="lbl">Siting Optimiser</span>
    </a>
    <a href="<?= BASE_URL ?>/admin/history.php" class="sidebar-link <?= ($activePage??'')==='admin-history'?'active':'' ?>" title="History Log">
        <i class="bi bi-clock-history"></i> <span class="lbl">History Log</span>
    </a>
    <div class="sidebar-label">System</div>
    <a href="<?= BASE_URL ?>/admin/settings.php" class="sidebar-link <?= ($activePage??'')==='settings'?'active':'' ?>" title="Settings">
        <i class="bi bi-gear"></i> <span class="lbl">Settings</span>
    </a>
    <a href="<?= BASE_URL ?>/profile.php" class="sidebar-link <?= ($activePage??'')==='profile'?'active':'' ?>" title="My Profile">
        <i class="bi bi-person-circle"></i> <span class="lbl">My Profile</span>
    </a>
    <a href="<?= BASE_URL ?>/logout.php" class="sidebar-link text-danger" title="Sign out">
        <i class="bi bi-box-arrow-right"></i> <span class="lbl">Sign out</span>
    </a>
</aside>
