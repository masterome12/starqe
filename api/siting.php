<?php
// Data for the Coverage Planner and the Siting Optimiser. Both read the same
// ratings, so the two pages cannot disagree about which areas lack a charger.
require_once '../config/config.php';
require_once '../includes/siting.php';
header('Content-Type: application/json; charset=UTF-8');
requireApiLogin();
if (!isAdmin()) jsonOut(false, 'Only administrators can use the planning tools.', null, 403);

$action = (string)($_GET['action'] ?? '');
$city   = trim((string)($_GET['city'] ?? ''));
$goal   = ($_GET['goal'] ?? '') === 'thin' ? 'thin' : 'gap';
// Bounded because both drive how much work the server does.
$radius = max(0.2, min(25.0, (float)($_GET['radius'] ?? 1)));
$p      = max(1, min(25, (int)($_GET['p'] ?? 5)));

$cities = array_column(dbAll('SELECT DISTINCT city FROM barangays ORDER BY city'), 'city');
if ($city !== '' && !in_array($city, $cities, true)) jsonOut(false, 'There is no population data for that city.', null, 422);
$scope = $city !== '' ? $city : null;

const STATUS_TEXT = ['gap' => 'No charger nearby', 'thin' => 'Too few ports', 'ok' => 'Served'];

function csvDownload(string $name, array $head, array $rows): void {
    header('Content-Type: text/csv; charset=UTF-8');
    header('Content-Disposition: attachment; filename="' . $name . '"');
    $out = fopen('php://output', 'w');
    fwrite($out, "\xEF\xBB\xBF");   // so Excel reads ñ correctly
    fputcsv($out, $head, ',', '"', '');
    foreach ($rows as $r) csvRow($out, $r);
    fclose($out);
    exit;
}

// ── Coverage ────────────────────────────────────────────────
// Everything both pages need to rate areas and choose sites themselves, so
// moving the range or a station does not wait for the server.
if ($action === 'model') {
    $in = implode(',', array_fill(0, count($cities), '?'));
    $others = $cities ? dbAll("SELECT city, COUNT(*) AS stations, COALESCE(SUM(total_ports),0) AS ports
                                 FROM stations WHERE city NOT IN ($in) GROUP BY city ORDER BY stations DESC, city", $cities) : [];
    $keep = array_flip(['barangay_id', 'city', 'name', 'population', 'latitude', 'longitude']);
    jsonOut(true, 'ok', ['areas' => array_map(fn($a) => array_intersect_key($a, $keep), planAreas(null, $radius)),
                         'stations' => planStations(), 'others' => $others]);
}
if ($action === 'coverage_csv') {
    $areas = planAreas($scope, $radius);
    // Worst first: no charger, then too few ports, most residents at the top.
    $rank = ['gap' => 0, 'thin' => 1, 'ok' => 2];
    usort($areas, fn($a, $b) => [$rank[$a['status']], -$a['population']] <=> [$rank[$b['status']], -$b['population']]);
    csvDownload('starqe_coverage_' . $radius . 'km.csv',
        ['City', 'Area', 'Residents', 'Rating', 'Nearest charger', 'Distance (km)', "Stations within $radius km", "Ports within $radius km", 'Residents per port'],
        array_map(fn($a) => [$a['city'], $a['name'], $a['population'], STATUS_TEXT[$a['status']], $a['nearest'], $a['nearest_km'],
                             $a['stations_in_reach'], $a['ports_in_reach'], $a['people_per_port']], $areas));
}

// ── Siting ──────────────────────────────────────────────────
// The page plans for itself (assets/js/siting.js). These two stay here because
// they need the QUBO.
if (!in_array($action, ['qubo', 'compare'], true)) jsonOut(false, 'Unknown action.', null, 400);
$demand = sitingDemand($scope, $radius, $goal);
if (count($demand) < 2) jsonOut(false, 'There is not enough population data to plan with.', null, 422);
$cands = sitingCandidates($demand);
// How far a new station reaches, when its ports give it more or less than
// the distance that counts as nearby.
$reach = max(0.01, min(25.0, (float)($_GET['reach'] ?? $radius)));
$cov   = sitingCoverage($demand, $cands, $reach);

if ($action === 'qubo') {
    header('Content-Disposition: attachment; filename="starqe-qubo-p' . $p . '-r' . $radius . '.json"');
    echo json_encode(sitingExportQubo(sitingBuildQubo($demand, $cands, $cov, $p), $cands, [
        'city' => $city ?: 'all', 'radius_km' => $radius, 'site_reach_km' => $reach, 'p' => $p, 'goal' => $goal,
        'generated_at' => date('c'), 'source' => 'STARQE siting module',
    ]), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
    exit;
}

// Both methods on the same scenario, for the Method tab.
$out = [];
foreach (sitingSolvers() as $s) {
    $t0  = microtime(true);
    $sel = $s['fn']($demand, $cands, $cov, $p);
    $ms  = (microtime(true) - $t0) * 1000;
    $e   = sitingEvaluate($demand, $cov, $sel);
    $out[] = ['label' => $s['label'], 'people' => (int)$e['newly_covered'], 'pct' => $e['pct'], 'ms' => round($ms, 1),
              'sites' => array_map(fn($j) => $cands[$j]['name'], $sel)];
}
jsonOut(true, 'ok', $out);
