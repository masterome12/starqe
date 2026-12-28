<?php
// The Siting Optimiser is now part of the Urban Planner. Old links still work:
// p was a number of stations, ports the ports at each, goal who to help.
require_once '../config/config.php';
requireAdmin();
$in   = array_filter($_GET, 'is_string');
$keep = array_intersect_key($in, ['city' => 1, 'radius' => 1]);
$size = max(1, min(20, (int)($in['ports'] ?? 2)));
if (isset($in['ports'])) $keep['size']   = $size;
if (isset($in['p']))     $keep['ports']  = max(2, min(60, (int)$in['p'] * $size));
if (($in['goal'] ?? '') === 'thin') $keep['weight'] = 50;
$url = BASE_URL . '/admin/planner.php' . ($keep ? '?' . http_build_query($keep) : '');
header('Location: ' . $url . '#compare');
exit;
