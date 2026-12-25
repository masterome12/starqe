<?php
// Data for the Coverage Planner and the Siting Optimiser. Both read the same
// ratings, so the two pages cannot disagree about which areas lack a charger.
require_once '../config/config.php';
require_once '../includes/siting.php';
header('Content-Type: application/json; charset=UTF-8');
requireApiLogin();
if (!isAdmin()) jsonOut(false, 'Only administrators can use the planning tools.', null, 403);

$action = (string)($_GET['action'] ?? 'solve');
$city   = trim((string)($_GET['city'] ?? ''));
$goal   = ($_GET['goal'] ?? '') === 'thin' ? 'thin' : 'gap';
$solver = (string)($_GET['solver'] ?? 'greedy');
// Bounded because both drive how much work the server does.
$radius = max(0.2, min(25.0, (float)($_GET['radius'] ?? 1)));
$p      = max(1, min(25, (int)($_GET['p'] ?? 5)));

$cities = array_column(dbAll('SELECT DISTINCT city FROM barangays ORDER BY city'), 'city');
if ($city !== '' && !in_array($city, $cities, true)) jsonOut(false, 'There is no population data for that city.', null, 422);
$scope = $city !== '' ? $city : null;

$solvers = sitingSolvers();
if (!isset($solvers[$solver])) jsonOut(false, 'Unknown solver.', null, 400);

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

// Stations worth drawing: those around the areas on the map.
function stationsAround(array $areas): array {
    $lat = array_column($areas, 'latitude'); $lng = array_column($areas, 'longitude'); $m = 0.03;
    if (!$lat) return [];
    return array_values(array_filter(planStations(), fn($s) =>
        $s['latitude'] >= min($lat) - $m && $s['latitude'] <= max($lat) + $m &&
        $s['longitude'] >= min($lng) - $m && $s['longitude'] <= max($lng) + $m));
}

// ── Coverage ────────────────────────────────────────────────
if ($action === 'coverage' || $action === 'coverage_csv') {
    $areas = planAreas($scope, $radius);
    // Worst first: no charger, then too few ports, most residents at the top.
    $rank = ['gap' => 0, 'thin' => 1, 'ok' => 2];
    usort($areas, fn($a, $b) => [$rank[$a['status']], -$a['population']] <=> [$rank[$b['status']], -$b['population']]);

    if ($action === 'coverage_csv') {
        csvDownload('starqe_coverage_' . $radius . 'km.csv',
            ['City', 'Area', 'Residents', 'Rating', 'Nearest charger', 'Distance (km)', "Stations within $radius km", "Ports within $radius km", 'Residents per port'],
            array_map(fn($a) => [$a['city'], $a['name'], $a['population'], STATUS_TEXT[$a['status']], $a['nearest'], $a['nearest_km'],
                                 $a['stations_in_reach'], $a['ports_in_reach'], $a['people_per_port']], $areas));
    }

    $byCity = [];
    foreach ($cities as $c) {
        $rows = array_values(array_filter($areas, fn($a) => $a['city'] === $c));
        if ($rows) $byCity[] = ['city' => $c] + planTotals($rows);
    }
    $in = implode(',', array_fill(0, count($cities), '?'));
    $others = $cities ? dbAll("SELECT city, COUNT(*) AS stations, COALESCE(SUM(total_ports),0) AS ports
                                 FROM stations WHERE city NOT IN ($in) GROUP BY city ORDER BY stations DESC, city", $cities) : [];
    jsonOut(true, 'ok', ['totals' => planTotals($areas), 'by_city' => $byCity, 'areas' => $areas,
                         'stations' => stationsAround($areas), 'others' => $others]);
}

// ── Siting ──────────────────────────────────────────────────
$demand = sitingDemand($scope, $radius, $goal);
if (count($demand) < 2) jsonOut(false, 'There is not enough population data to plan with.', null, 422);
$cands = sitingCandidates($demand);
$cov   = sitingCoverage($demand, $cands, $radius);

if ($action === 'qubo') {
    header('Content-Disposition: attachment; filename="starqe-qubo-p' . $p . '-r' . $radius . '.json"');
    echo json_encode(sitingExportQubo(sitingBuildQubo($demand, $cands, $cov, $p), $cands, [
        'city' => $city ?: 'all', 'radius_km' => $radius, 'p' => $p, 'goal' => $goal,
        'generated_at' => date('c'), 'source' => 'STARQE siting module',
    ]), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
    exit;
}

// Both methods on the same scenario, for the Method tab.
if ($action === 'compare') {
    $out = [];
    foreach ($solvers as $key => $s) {
        $t0  = microtime(true);
        $sel = $s['fn']($demand, $cands, $cov, $p);
        $ms  = (microtime(true) - $t0) * 1000;
        $e   = sitingEvaluate($demand, $cov, $sel);
        $out[] = ['label' => $s['label'], 'people' => (int)$e['newly_covered'], 'pct' => $e['pct'], 'ms' => round($ms, 1),
                  'sites' => array_map(fn($j) => $cands[$j]['name'], $sel)];
    }
    jsonOut(true, 'ok', $out);
}

$selected = $solvers[$solver]['fn']($demand, $cands, $cov, $p);
$before   = planTotals($demand);
$targetPop = (int)array_sum(array_column($demand, 'demand'));

$sites = []; $byArea = []; $running = 0;
foreach (sitingExplain($demand, $cov, $selected) as $n => $step) {
    $c = $cands[$step['site']]; $d = $demand[$step['site']];
    $running += $step['gain'];
    $areas = [];
    foreach ($step['areas'] as $i) {
        $areas[] = ['name' => $demand[$i]['name'], 'population' => $demand[$i]['population'], 'status' => $demand[$i]['status']];
        $byArea[$demand[$i]['barangay_id']] = $n + 1;
    }
    usort($areas, fn($a, $b) => $b['population'] <=> $a['population']);
    $sites[] = ['rank' => $n + 1, 'barangay_id' => $c['barangay_id'], 'name' => $c['name'], 'city' => $c['city'],
                'latitude' => $c['latitude'], 'longitude' => $c['longitude'],
                'gain' => (int)$step['gain'], 'running' => (int)$running, 'areas' => $areas,
                'nearest' => $d['nearest'], 'nearest_km' => $d['nearest_km']];
}

if ($action === 'csv') {
    csvDownload("starqe_siting_plan_{$radius}km.csv",
        ['Priority', 'City', 'Area', 'Latitude (area centre)', 'Longitude (area centre)', 'People this adds', 'Running total', 'Areas reached', 'Nearest charger today', 'Distance (km)'],
        array_map(fn($s) => [$s['rank'], $s['city'], $s['name'], $s['latitude'], $s['longitude'], $s['gain'], $s['running'],
                             implode('; ', array_column($s['areas'], 'name')), $s['nearest'], $s['nearest_km']], $sites));
}

// Greedy picks build on each other, so one long run gives the result for
// every smaller number of stations too.
$curve = []; $sum = 0;
foreach (sitingExplain($demand, $cov, sitingSolveGreedy($demand, $cands, $cov, 25)) as $n => $step) {
    $sum += $step['gain'];
    $curve[] = ['n' => $n + 1, 'name' => $cands[$step['site']]['name'], 'city' => $cands[$step['site']]['city'],
                'gain' => (int)$step['gain'], 'total' => (int)$sum,
                'pct' => $targetPop > 0 ? round($sum / $targetPop * 100, 1) : 0.0];
}

$gapReached = 0;
$areas = array_map(function ($d) use ($byArea, &$gapReached) {
    $d['target']  = $d['demand'] > 0;
    $d['site']    = $byArea[$d['barangay_id']] ?? null;
    if ($d['site'] && $d['status'] === 'gap') $gapReached += $d['population'];
    unset($d['demand']);
    return $d;
}, $demand);

jsonOut(true, 'ok', [
    'totals'  => $before,
    'target'  => ['population' => $targetPop, 'areas' => count(array_filter($areas, fn($a) => $a['target'])),
                  'reached' => (int)$running, 'areas_reached' => count($byArea)],
    'after_pct' => $before['population'] > 0 ? round(($before['reach_pop'] + $gapReached) / $before['population'] * 100, 1) : 0.0,
    'requested' => $p,
    'sites'   => $sites,
    'areas'   => $areas,
    'stations'=> stationsAround($areas),
    'curve'   => $curve,
]);
