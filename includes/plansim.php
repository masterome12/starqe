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

// Areas, stations and the distances between them, measured once. Each row of
// distances runs from the nearest area to the farthest, keyed by area.
function planSimGround(): array {
    static $g = null;
    if ($g !== null) return $g;
    $areas = planAreaRows(); $stations = planStations();
    $row   = function (array $p) use ($areas) {
        $km = array_map(fn($a) => sitingHaversine($a['latitude'], $a['longitude'], $p['latitude'], $p['longitude']), $areas);
        asort($km);
        return $km;
    };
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
    $w['counted'] = array_filter($w['pop'], fn($i) => $w['inside'][$i], ARRAY_FILTER_USE_KEY);   // area => people, in this city
    $s = planSimState($w);
    foreach ($g['stations'] as $k => $st) if ($st['ports'] > 0) planSimPut($w, $s, $g['station_km'][$k], $st['ports'], $radius, 1);
    $sum = 0.0; $people = 0;
    foreach ($w['pop'] as $i => $p) if ($s['near'][$i]) { $sum += $s['share'][$i] * $p; $people += $p; }
    return ['bar' => $people ? $sum / $people : 0.0] + $s + $w;
}

// The part of a world that a plan changes.
function planSimState(array $w): array {
    return ['share' => $w['share'], 'near' => $w['near']];
}

// Adds a station to a state, or takes it away with sign -1.
function planSimPut(array $w, array &$s, array $km, int $ports, float $reach, int $sign): void {
    $in = []; $people = 0;
    foreach ($km as $i => $d) {
        if ($d > $reach) break;
        $in[] = $i; $people += $w['pop'][$i];
    }
    $share = $people > 0 ? $sign * $ports / $people : 0.0;
    foreach ($in as $i) { $s['share'][$i] += $share; $s['near'][$i] += $sign; }
}

function planSimStatus(array $w, array $s, int $i): string {
    return !$s['near'][$i] ? 'gap' : ($s['share'][$i] < $w['bar'] / 2 - 1e-12 ? 'thin' : 'ok');
}

// near and enough are shares of residents, 0 to 1. part only settles ties.
function planSimMeasure(array $w, array $s): array {
    $all = 0; $near = 0; $enough = 0; $part = 0.0; $need = $w['bar'] / 2;
    foreach ($w['counted'] as $i => $p) {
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

// A plan before any port is spent. planSimExtend() spends them, and can be
// called again with a bigger budget to carry on from where it stopped.
function planSimBegin(array $w, string $id, int $size, float $weight): array {
    $plan = PLANSIM_PLANS[$id]; $g = $w['g']; $options = []; $homes = [];
    foreach ($w['counted'] as $i => $people) {
        $homes[$g['areas'][$i]['city']] = true;
        if ($plan['fresh']) $options["a$i"] = ['at' => $g['areas'][$i], 'new' => true, 'people' => $people, 'km' => $g['area_km'][$i], 'from' => 0, 'usual' => $g['typical'], 'reach' => 0.0];
    }
    if ($plan['grow']) foreach ($g['stations'] as $k => $st) {
        if (isset($homes[$st['city']]) && $st['ports'] > 0) $options["s$k"] = ['at' => $st, 'new' => false, 'km' => $g['station_km'][$k], 'from' => $st['ports'], 'usual' => $st['ports'], 'reach' => $w['radius']];
    }
    $ranked = null;
    if (!empty($plan['ranked'])) {
        $ranked = array_keys($options);
        usort($ranked, fn($a, $b) => $options[$b]['people'] <=> $options[$a]['people']);
    }
    $state = planSimState($w); $now = planSimMeasure($w, $state);
    return ['id' => $id, 'size' => $size, 'weight' => $weight, 'goal' => $plan['weight'] ?? $weight, 'options' => $options, 'ranked' => $ranked,
            'state' => $state, 'have' => [], 'steps' => [], 'start' => $now, 'now' => $now, 'full' => false];
}

// One more helping of ports at a place. Returns what it then has.
function planSimStep(array $w, array $run, string $key, array &$state): array {
    $o = $run['options'][$key]; $old = $run['have'][$key] ?? ['ports' => $o['from'], 'reach' => $o['reach']];
    $ports = $old['ports'] + $run['size']; $reach = planSimReach($w['radius'], $ports, $o['usual']);
    if ($old['ports']) planSimPut($w, $state, $o['km'], $old['ports'], $old['reach'], -1);
    planSimPut($w, $state, $o['km'], $ports, $reach, 1);
    return ['ports' => $ports, 'reach' => $reach];
}

// The place where the next helping does the most good, or null if none helps.
function planSimPick(array $w, array $run): ?string {
    if ($run['ranked']) return $run['ranked'][count($run['steps']) % count($run['ranked'])];
    // New places first; a second helping at one of them only when no new place
    // would add anything.
    foreach ([false, true] as $again) {
        $pick = null; $best = $run['now'];
        foreach ($run['options'] as $key => $o) {
            $had = isset($run['have'][$key]);
            if ($again ? !($o['new'] && $had) : ($o['new'] && $had)) continue;
            if (($run['have'][$key]['ports'] ?? $o['from']) + $run['size'] > 255) continue;
            $try = $run['state']; planSimStep($w, $run, $key, $try);
            $m = planSimMeasure($w, $try);
            if (planSimCompare($m, $best, $run['goal']) > 0) { $best = $m; $pick = $key; }
        }
        if ($pick !== null) return $pick;
    }
    return null;
}

// Spends up to $budget ports, `size` at a time, each step the best available.
function planSimExtend(array $w, array &$run, int $budget): void {
    while (!$run['full'] && count($run['steps']) < intdiv($budget, $run['size'])) {
        $pick = planSimPick($w, $run);
        if ($pick === null) { $run['full'] = true; break; }
        $run['have'][$pick] = planSimStep($w, $run, $pick, $run['state']);
        $run['now'] = planSimMeasure($w, $run['state']);
        $run['steps'][] = $pick;
    }
}

// What a plan comes to so far. Sites are in the order they were first chosen,
// which is the order to build.
function planSimResult(array $run): array {
    $sites = [];
    foreach ($run['have'] as $key => $have) {
        $o = $run['options'][$key];
        $sites[] = ['new' => $o['new'], 'name' => $o['at']['name'], 'city' => $o['at']['city'], 'ports' => $have['ports'], 'added' => $have['ports'] - $o['from']];
    }
    return ['id' => $run['id'], 'name' => PLANSIM_PLANS[$run['id']]['name'], 'start' => $run['start'], 'end' => $run['now'],
            'score' => planSimScore($run['now'], $run['weight']), 'spent' => count($run['steps']) * $run['size'], 'sites' => $sites];
}

// All five plans on the same number of ports, best first. Pass the same $runs
// again with a bigger budget, and the plans carry on instead of starting over.
function planSimRace(array $w, int $budget, int $size, float $weight, array &$runs = []): array {
    $r = [];
    foreach (array_keys(PLANSIM_PLANS) as $id) {
        $runs[$id] ??= planSimBegin($w, $id, $size, $weight);
        planSimExtend($w, $runs[$id], $budget);
        $r[] = planSimResult($runs[$id]);
    }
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
        foreach ($w['g']['area_km'][$i] as $j => $km) {
            if ($km > $far) break;
            $people += $w['pop'][$j];
        }
        if ($ports / $people >= $short) return $ports;
    }
    return 255;
}
