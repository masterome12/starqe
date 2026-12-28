<?php
// The Coverage Planner is now part of the Urban Planner. Old links still work.
require_once '../config/config.php';
requireAdmin();
$keep = array_filter(array_intersect_key($_GET, ['city' => 1, 'radius' => 1]), 'is_string');
header('Location: ' . BASE_URL . '/admin/planner.php' . ($keep ? '?' . http_build_query($keep) : ''));
exit;
