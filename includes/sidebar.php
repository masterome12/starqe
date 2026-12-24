<?php
/**
 * Single entry point for the side nav.
 *
 * Every page includes this one file and the nav is chosen by role, so a
 * given account sees the same sidebar on every page it can reach. Pages
 * used to include admin_sidebar.php or user_sidebar.php directly, which
 * meant an admin got the admin nav on /admin/* but a different, longer
 * nav the moment they opened My Profile — same account, nav changing
 * shape mid-session.
 *
 * An admin therefore gets the admin nav everywhere. Their personal pages
 * stay reachable from the top navbar (Bookings, Favorites) and the avatar
 * dropdown (Profile, History), which render on every page.
 */
include __DIR__ . (isAdmin() ? '/admin_sidebar.php' : '/user_sidebar.php');
