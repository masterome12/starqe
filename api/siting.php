<?php
require_once '../config/config.php';
require_once '../includes/siting.php';
header('Content-Type: application/json; charset=UTF-8');
// Planning output drives capital decisions and exposes network-wide
// demand, so it is admin-only — the same bar as the coverage planner.
requireApiLogin();
if (!isAdmin()) jsonOut(false, 'Planner access required.', null, 403);

$action = $_GET['action'] ?? 'solve';
$city   = trim((string)($_GET['city'] ?? ''));
$radius = (float)($_GET['radius'] ?? 1.5);
$p      = intVal($_GET['p'] ?? 5);
$solver = (string)($_GET['solver'] ?? 'greedy');

// Bounded because every one of these drives problem size, and an
// unbounded radius or p turns a planning query into a way to pin the
// server. 46 candidates is the whole dataset, so p above that is
// meaningless rather than merely large.
$radius = max(0.2, min(25.0, $radius));
$p      = max(1, min(25, $p));

$solvers = sitingSolvers();
if (!isset($solvers[$solver])) jsonOut(false, 'Unknown solver.', null, 400);

$demand = sitingDemand($city !== '' ? $city : null);
if (count($demand) < 2) jsonOut(false, 'Not enough barangay data to plan with.', null, 422);

$cands = sitingCandidates($demand);
$cov   = sitingCoverage($demand, $cands, $radius);
$qubo  = sitingBuildQubo($demand, $cands, $cov, $p);

// ── QUBO export ─────────────────────────────────────────────
// The handoff artefact: this is what a quantum backend would consume.
// Served as a download so it can be fed straight into Ocean or Qiskit
// without copying it out of a browser console.
if ($action === 'qubo') {
    $payload = sitingExportQubo($qubo, $cands, [
        'city' => $city ?: 'all', 'radius_km' => $radius, 'p' => $p,
        'generated_at' => date('c'), 'source' => 'STARQE siting module',
    ]);
    header('Content-Disposition: attachment; filename="starqe-qubo-p' . $p . '-r' . $radius . '.json"');
    echo json_encode($payload, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
    exit;
}

// ── Solve ───────────────────────────────────────────────────
$t0 = microtime(true);
$fn = $solvers[$solver]['fn'];
// The annealing backend reuses the QUBO already built above rather than
// rebuilding it, so the timing below measures the search and not the
// problem construction both solvers share.
$selected = $solver === 'annealing'
    ? sitingSolveAnnealing($demand, $cands, $cov, $p, $qubo)
    : $fn($demand, $cands, $cov, $p);
$ms = (microtime(true) - $t0) * 1000;

$eval = sitingEvaluate($demand, $cov, $selected);

// Which barangays each recommended site would newly reach — the part a
// planner actually needs to defend the decision.
$sites = [];
foreach ($selected as $j) {
    $c = $cands[$j];
    $reach = []; $reachPop = 0;
    foreach ($cov as $i => $row) {
        if (!isset($row[$j]) || $demand[$i]['demand'] <= 0) continue;
        $reach[] = $demand[$i]['name'];
        $reachPop += (int)$demand[$i]['demand'];
    }
    $sites[] = [
        'barangay_id' => $c['barangay_id'], 'name' => $c['name'], 'city' => $c['city'],
        'latitude' => $c['latitude'], 'longitude' => $c['longitude'],
        'existing_stations' => $c['existing'],
        'reaches' => $reach, 'reach_count' => count($reach), 'reach_population' => $reachPop,
    ];
}
usort($sites, fn($a, $b) => $b['reach_population'] <=> $a['reach_population']);

jsonOut(true, 'ok', [
    'solver'     => ['key' => $solver, 'label' => $solvers[$solver]['label'], 'note' => $solvers[$solver]['note']],
    'params'     => ['city' => $city ?: 'all', 'radius_km' => $radius, 'p' => $p],
    'problem'    => ['candidates' => $qubo['n'], 'qubo_terms' => $qubo['terms'],
                     'unserved_barangays' => $eval['unserved_brgys'],
                     'unserved_demand' => $eval['unserved_demand']],
    'result'     => $eval + ['runtime_ms' => round($ms, 1), 'sites' => count($sites)],
    'sites'      => $sites,
    // Surfaced in the response rather than buried in docs: anyone reading
    // this output is entitled to know the demand figure is a proxy and
    // that nothing quantum ran.
    'caveats'    => [
        'demand_proxy'  => 'Population stands in for charging demand; ev_registrations is unpopulated.',
        'approximation' => 'QUBO truncates union coverage at pairwise overlap; reported coverage is exact union.',
        'quantum'       => 'No quantum hardware or simulator was used. Both solvers are classical.',
    ],
]);
