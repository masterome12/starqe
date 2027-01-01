<?php
// ── Plan simulation for the assistant ───────────────────────
//
// The Urban Planner page compares plans in the browser (assets/js/plansim.js).
// This is the same calculation on the server, so the assistant can say which
// plan comes first, or what one change would do, and agree with the page.
// tools/test_plansim.php runs both and fails if they differ.

require_once __DIR__ . '/siting.php';

// Ids and order match PLANSIM.plans. A null weight means the one asked for.
const PLANSIM_PLANS = [
    'access'   => ['name' => 'Reach the most people',               'fresh' => true,  'grow' => false, 'weight' => 0.0],
    'enough'   => ['name' => 'New stations with enough ports',      'fresh' => true,  'grow' => false, 'weight' => 1.0],
    'mix'      => ['name' => 'Mix of new and bigger stations',      'fresh' => true,  'grow' => true,  'weight' => null],
    'populous' => ['name' => 'Most populated areas first',          'fresh' => true,  'grow' => false, 'weight' => null, 'ranked' => true],
    'grow'     => ['name' => 'Only add ports to existing stations', 'fresh' => false, 'grow' => true,  'weight' => null],
];

// Areas, stations and the distances between them, measured once.
function planSimGround(): array {
    static $g = null;
    if ($g !== null) return $g;
    $areas = planAreaRows(); $stations = planStations();
    $row   = fn(array $p) => array_map(fn($a) => sitingHaversine($a['latitude'], $a['longitude'], $p['latitude'], $p['longitude']), $areas);
    $sizes = array_values(array_filter(array_column($stations, 'ports')));
    sort($sizes);
    return $g = ['areas' => $areas, 'stations' => $stations, 'area_km' => array_map($row, $areas), 'station_km' => array_map($row, $stations),
                 'typical' => $sizes[count($sizes) >> 1] ?? 1];
}

// Twice the ports serve twice the ground, so range grows with the square root.
function planSimReach(float $radius, int $ports, int $usual): float {
    return min(25.0, $radius * sqrt($ports / max(1, $usual)));
}

// Today: each area's share of ports, and how many stations it can reach.
function planSimWorld(?string $city, float $radius): array {
    $g = planSimGround(); $n = count($g['areas']);
    $w = ['g' => $g, 'radius' => $radius, 'pop' => array_column($g['areas'], 'population'), 'share' => array_fill(0, $n, 0.0), 'near' => array_fill(0, $n, 0),
          'inside' => array_map(fn($a) => $city === null || $a['city'] === $city, $g['areas'])];
    $s = ['share' => $w['share'], 'near' => $w['near']];
    foreach ($g['stations'] as $k => $st) if ($st['ports'] > 0) planSimPut($w, $s, $g['station_km'][$k], $st['ports'], $radius, 1);
    $sum = 0.0; $people = 0;
    foreach ($w['pop'] as $i => $p) if ($s['near'][$i]) { $sum += $s['share'][$i] * $p; $people += $p; }
    return ['bar' => $people ? $sum / $people : 0.0] + $s + $w;
}

// Adds a station to a state, or takes it away with sign -1.
function planSimPut(array $w, array &$s, array $km, int $ports, float $reach, int $sign): void {
    $in = []; $people = 0;
    foreach ($km as $i => $d) if ($d <= $reach) { $in[] = $i; $people += $w['pop'][$i]; }
    $share = $people > 0 ? $sign * $ports / $people : 0.0;
    foreach ($in as $i) { $s['share'][$i] += $share; $s['near'][$i] += $sign; }
}

function planSimStatus(array $w, array $s, int $i): string {
    return !$s['near'][$i] ? 'gap' : ($s['share'][$i] < $w['bar'] / 2 - 1e-12 ? 'thin' : 'ok');
}

// near and enough are shares of residents, 0 to 1. part only settles ties.
function planSimMeasure(array $w, array $s): array {
    $all = 0; $near = 0; $enough = 0; $part = 0.0; $need = $w['bar'] / 2;
    foreach ($w['pop'] as $i => $p) {
        if (!$w['inside'][$i]) continue;
        $all += $p;
        if (!$s['near'][$i]) continue;
        $near += $p;
        if ($s['share'][$i] >= $need - 1e-12) $enough += $p;
        $part += $p * ($need > 0 ? sqrt(max(0.0, $s['share'][$i]) / $need) : 1);
    }
    return $all ? ['near' => $near / $all, 'enough' => $enough / $all, 'part' => $part / $all] : ['near' => 0.0, 'enough' => 0.0, 'part' => 0.0];
}

function planSimScore(array $m, float $weight): float {
    return 100 * ((1 - $weight) * $m['near'] + $weight * $m['enough']);
}

// Positive when $a beats $b: score first, then the ties.
function planSimCompare(array $a, array $b, float $weight): float {
    foreach ([planSimScore($a, $weight) - planSimScore($b, $weight), $a['near'] - $b['near'], $a['enough'] - $b['enough'], $a['part'] - $b['part']] as $d) {
        if (abs($d) > 1e-9) return $d;
    }
    return 0.0;
}

// Spends the ports `size` at a time, each step the best one available.
function planSimSolve(array $w, string $id, int $budget, int $size, float $weight): array {
    $plan = PLANSIM_PLANS[$id]; $g = $w['g']; $goal = $plan['weight'] ?? $weight;
    $s = ['share' => $w['share'], 'near' => $w['near']];
    $options = []; $homes = [];
    foreach ($g['areas'] as $i => $a) {
        if (!$w['inside'][$i]) continue;
        $homes[$a['city']] = true;
        if ($plan['fresh']) $options["a$i"] = ['area' => $i, 'km' => $g['area_km'][$i], 'from' => 0, 'usual' => $g['typical'], 'reach' => 0.0];
    }
    if ($plan['grow']) foreach ($g['stations'] as $k => $st) {
        if (isset($homes[$st['city']]) && $st['ports'] > 0) $options["s$k"] = ['station' => $k, 'km' => $g['station_km'][$k], 'from' => $st['ports'], 'usual' => $st['ports'], 'reach' => $w['radius']];
    }
    $have = [];
    $step = function (string $key, array &$state) use ($options, &$have, $w, $size): array {
        $o = $options[$key]; $old = $have[$key] ?? ['ports' => $o['from'], 'reach' => $o['reach']];
        $new = ['ports' => $old['ports'] + $size];
        $new['reach'] = planSimReach($w['radius'], $new['ports'], $o['usual']);
        if ($old['ports']) planSimPut($w, $state, $o['km'], $old['ports'], $old['reach'], -1);
        planSimPut($w, $state, $o['km'], $new['ports'], $new['reach'], 1);
        return $new;
    };
    $ranked = null;
    if (!empty($plan['ranked'])) {
        $ranked = array_keys($options);
        usort($ranked, fn($a, $b) => $w['pop'][$options[$b]['area']] <=> $w['pop'][$options[$a]['area']]);
    }
    $start = $now = planSimMeasure($w, $s); $steps = [];
    for ($left = intdiv($budget, $size); $left > 0; $left--) {
        $pick = null; $best = $now;
        if ($ranked) $pick = $ranked[count($steps) % count($ranked)];
        else {
            $look = function (array $keys) use (&$pick, &$best, $step, $s, $w, $goal, $options, &$have, $size) {
                foreach ($keys as $key) {
                    if (($have[$key]['ports'] ?? $options[$key]['from']) + $size > 255) continue;
                    $try = $s; $step($key, $try);
                    $m = planSimMeasure($w, $try);
                    if (planSimCompare($m, $best, $goal) > 0) { $best = $m; $pick = $key; }
                }
            };
            // New places first; a second helping at one of them only when
            // no new place would add anything.
            $look(array_filter(array_keys($options), fn($k) => isset($options[$k]['station']) || !isset($have[$k])));
            if (!$pick) $look(array_filter(array_keys($options), fn($k) => isset($options[$k]['area']) && isset($have[$k])));
        }
        if (!$pick) break;
        $have[$pick] = $step($pick, $s);
        $now = planSimMeasure($w, $s);
        $steps[] = $pick;
    }
    // In the order they were first chosen, which is the order to build.
    $sites = [];
    foreach (array_unique($steps) as $key) {
        $o = $options[$key]; $new = isset($o['area']); $at = $new ? $g['areas'][$o['area']] : $g['stations'][$o['station']];
        $sites[] = ['new' => $new, 'name' => $at['name'], 'city' => $at['city'], 'ports' => $have[$key]['ports'], 'added' => $have[$key]['ports'] - $o['from']];
    }
    return ['id' => $id, 'name' => $plan['name'], 'start' => $start, 'end' => $now, 'score' => planSimScore($now, $weight), 'spent' => count($steps) * $size, 'sites' => $sites];
}

// All five plans on the same number of ports, best first.
function planSimRace(array $w, int $budget, int $size, float $weight): array {
    $r = array_map(fn($id) => planSimSolve($w, $id, $budget, $size, $weight), array_keys(PLANSIM_PLANS));
    usort($r, fn($a, $b) => planSimCompare($b['end'], $a['end'], $weight) <=> 0);
    return $r;
}

// The fewest ports a new station at the centre of an area needs for that area
// to stop rating as short. Same as portsNeeded() in planner.js.
function planSimPortsNeeded(array $w, int $i): int {
    if (planSimStatus($w, $w, $i) === 'ok') return 0;
    $short = $w['bar'] / 2 - $w['share'][$i];
    for ($ports = 1; $ports < 255; $ports++) {
        $far = planSimReach($w['radius'], $ports, $w['g']['typical']); $people = 0;
        foreach ($w['g']['area_km'][$i] as $j => $km) if ($km <= $far) $people += $w['pop'][$j];
        if ($ports / $people >= $short) return $ports;
    }
    return 255;
}
