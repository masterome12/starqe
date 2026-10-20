<?php
// Side nav for the logged-in (non-admin) area — mirrors includes/admin_sidebar.php
// so every account page (dashboard, bookings, favorites, history, profile)
// has the same persistent navigation instead of only the top navbar.
?>
<aside class="sidebar" id="user-sidebar">
    <div class="sidebar-label">MAIN</div>
    <a href="<?= BASE_URL ?>/dashboard.php" class="sidebar-link <?= ($activePage??'')==='dashboard'?'active':'' ?>">
        <i class="bi bi-speedometer2"></i> Dashboard
    </a>
    <a href="<?= BASE_URL ?>/map.php" class="sidebar-link <?= ($activePage??'')==='map'?'active':'' ?>">
        <i class="bi bi-map"></i> Live Map
    </a>
    <div class="sidebar-label">MY ACCOUNT</div>
    <a href="<?= BASE_URL ?>/bookings.php" class="sidebar-link <?= ($activePage??'')==='bookings'?'active':'' ?>">
        <i class="bi bi-calendar-check"></i> My Bookings
    </a>
    <a href="<?= BASE_URL ?>/favorites.php" class="sidebar-link <?= ($activePage??'')==='favorites'?'active':'' ?>">
        <i class="bi bi-heart"></i> Favorites
    </a>
    <a href="<?= BASE_URL ?>/history.php" class="sidebar-link <?= ($activePage??'')==='history'?'active':'' ?>">
        <i class="bi bi-clock-history"></i> Activity History
    </a>
    <a href="<?= BASE_URL ?>/profile.php" class="sidebar-link <?= ($activePage??'')==='profile'?'active':'' ?>">
        <i class="bi bi-person-circle"></i> My Profile
    </a>
    <?php if (isAdmin()): ?>
    <div class="sidebar-label">SYSTEM</div>
    <a href="<?= BASE_URL ?>/admin/dashboard.php" class="sidebar-link">
        <i class="bi bi-shield-check"></i> Admin Panel
    </a>
    <?php endif; ?>
    <a href="<?= BASE_URL ?>/logout.php" class="sidebar-link text-danger">
        <i class="bi bi-box-arrow-right"></i> Logout
    </a>
</aside>
