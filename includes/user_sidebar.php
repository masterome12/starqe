<?php
// Side nav for the logged-in (non-admin) area — mirrors includes/admin_sidebar.php
// so every account page (dashboard, bookings, favorites, history, profile)
// has the same persistent navigation instead of only the top navbar.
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
    <div class="sidebar-label">SYSTEM</div>
    <a href="<?= BASE_URL ?>/admin/dashboard.php" class="sidebar-link" title="Admin Panel">
        <i class="bi bi-shield-check"></i> <span class="lbl">Admin Panel</span>
    </a>
    <?php endif; ?>
    <a href="<?= BASE_URL ?>/logout.php" class="sidebar-link text-danger" title="Logout">
        <i class="bi bi-box-arrow-right"></i> <span class="lbl">Logout</span>
    </a>
</aside>
