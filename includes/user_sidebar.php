<?php
// Side nav for a non-admin account. Reached only through
// includes/sidebar.php, which hands admins admin_sidebar.php instead —
// so this file no longer needs the isAdmin() branch it used to carry
// (that branch was what made the nav change shape between an admin's
// /admin/* pages and their own account pages).
?>
<aside class="sidebar" id="user-sidebar">
    <div class="sidebar-label">Main</div>
    <a href="<?= BASE_URL ?>/dashboard.php" class="sidebar-link <?= ($activePage??'')==='dashboard'?'active':'' ?>" title="Dashboard">
        <i class="bi bi-speedometer2"></i> <span class="lbl">Dashboard</span>
    </a>
    <a href="<?= BASE_URL ?>/map.php" class="sidebar-link <?= ($activePage??'')==='map'?'active':'' ?>" title="Live Map">
        <i class="bi bi-map"></i> <span class="lbl">Live Map</span>
    </a>
    <a href="<?= BASE_URL ?>/assistant.php" class="sidebar-link <?= ($activePage??'')==='assistant'?'active':'' ?>" title="Assistant">
        <i class="bi bi-chat"></i> <span class="lbl">Assistant</span>
    </a>
    <div class="sidebar-label">My account</div>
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
    <a href="<?= BASE_URL ?>/logout.php" class="sidebar-link text-danger" title="Sign out">
        <i class="bi bi-box-arrow-right"></i> <span class="lbl">Sign out</span>
    </a>
</aside>
