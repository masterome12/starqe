<?php
// ── Urban Planner answers ───────────────────────────────────
//
// Each kind of planning question in AI_PLAN_ANSWERS has one function that
// works out the figures and writes the reply. includes/assistant_planner.php
// decides which kind a message is; the broader "best plan" kinds are in
// includes/assistant_strategy.php.

const AI_PLAN_ANSWERS = [
    'assume' => 'aiAnswerAssumptions',
    'race' => 'aiAnswerRace',
    'add' => 'aiAnswerAddStation',
    'close' => 'aiAnswerChangeStation',
    'resize' => 'aiAnswerChangeStation',
    'critical' => 'aiAnswerKeyStations',
    'needs' => 'aiAnswerPortsNeeded',
    'people' => 'aiAnswerPeople',
    'ranks' => 'aiAnswerPeople',
    'crowd' => 'aiAnswerCrowding',
    'ratio' => 'aiAnswerPeoplePerPort',
    'radius' => 'aiAnswerDistances',
    'demand' => 'aiAnswerDemand',
    'cost' => 'aiAnswerCost',
    'budget' => 'aiAnswerCost',
    'payback' => 'aiAnswerPayback',
    'chargers' => 'aiAnswerChargerTypes',
    'brief' => 'aiAnswerBriefing',
    'strategy' => 'aiAnswerStrategy', 'phases' => 'aiAnswerPhases', 'diagnose' => 'aiAnswerDiagnosis',
    'spec' => 'aiAnswerStationSpec', 'settings' => 'aiAnswerSettings',
];

// What every planning answer shares: the city and distance asked about, and
// the way figures, distances and planner links are written.
final class AiPlanPage {
    public readonly ?string $city;
    public readonly float $radius;    // km that count as nearby
    public readonly int $size;        // ports added at a time
    public readonly string $both;     // "Manila and Pasig"
    public readonly string $where;    // the city, or both
    public readonly string $in;       // " in Pasig"
    public readonly string $within;   // "within 1 km"
    public readonly array $rate;

    public function __construct(private readonly array $q) {
        $this->city   = $q['city'] ?? null;
        $this->radius = (float)($q['radius'] ?? 1.0);
        $this->size   = (int)($q['size'] ?? 2);
        $this->both   = implode(' and ', aiPlanCities());
        $this->where  = $this->city ?? $this->both;
        $this->in     = ' in ' . $this->where;
        $this->within = 'within ' . $this->km($this->radius);
        $this->rate   = ['gap' => 'No charger nearby', 'thin' => 'Too few ports', 'ok' => 'Served'];
    }
    public function n(int|float|string|null $x): string { return number_format((float)$x); }
    public function pct(float $share): string { return aiTrimZeros($share * 100, 1) . '%'; }
    public function km(float $x): string { return $x < 1 ? round($x * 1000) . ' m' : aiTrimZeros($x, 2) . ' km'; }
    // A button that opens the planner on this city and distance.
    public function open(string $label, array $set = [], string $tab = 'today'): array {
        $set += ['city' => $this->city, 'radius' => $this->radius];
        return ['label' => $label, 'action' => 'navigate', 'url' => BASE_URL . '/admin/planner.php?' . http_build_query(array_filter($set)) . '#' . $tab];
    }
    // An empty answer that a follow-up question can continue from.
    public function answer(array $found = []): array {
        return ['admin' => true, 'rows' => [], 'context' => ['plan' => $found + $this->q], 'chips' => []];
    }
}

// 12.50 as "12.5", 3.00 as "3".
function aiTrimZeros(float $x, int $places): string {
    return rtrim(rtrim(number_format($x, $places), '0'), '.');
}

function aiPlannerAnswer(array $q): array {
    if (!empty($q['other']) && !in_array($q['kind'], AI_STRATEGY_KINDS, true)) return aiPlanAnswer(['kind' => 'summary'] + $q);
    $page = new AiPlanPage($q);
    return AI_PLAN_ANSWERS[$q['kind']]($q, $page)
        ?? ['reply' => 'I could not find that area or station. Could you name it again?'] + $page->answer();
}

// New and existing stations in a plan.
function aiPlanMix(array $plan): array {
    $new = count(array_filter($plan['sites'], fn($s) => $s['new']));
    return [$new, count($plan['sites']) - $new];
}

// The cost of new sites and ports, before land. $type is ac or dc.
function aiBuildCost(int $sites, int $ports, string $type = 'ac'): float {
    return $sites * aiAssume('site_cost') + $ports * aiAssume($type . '_cost');
}

// The assumptions, and what each one rests on.
function aiAnswerAssumptions(array $q, AiPlanPage $page): ?array {
    $out = $page->answer();
    $out['reply'] = "STARQE has no cost data and no count of electric vehicles. For those questions I use the assumptions below. They are starting points, not facts, so replace them before spending money.\n\n"
        . 'You can give me your own, for example "assume 1% of people own an EV" or "payback at ₱28 per kWh".';
    foreach (AI_ASSUME as $a) $out['rows'][] = ['title' => ucfirst($a['say']), 'sub' => 'Based on: ' . $a['from'] . '.'];
    $out['chips'] = ['How many EVs are there in Pasig?', 'How much would 10 stations cost?', 'What is the payback of a charging station?', 'What does the planner not know?'];
    return $out;
}

// The five plans on the same number of ports.
function aiAnswerRace(array $q, AiPlanPage $page): ?array {
    $out = $page->answer();
    $asked  = (int)($q['ports'] ?? (isset($q['p']) ? $q['p'] * $page->size : 20));
    $ports  = max($page->size, 2, min(60, $asked));
    $race   = planSimRace(planSimWorld($page->city, $page->radius), $ports, $page->size, .25);
    $best   = $race[0]; $grow = array_values(array_filter($race, fn($r) => $r['id'] === 'grow'))[0];
    $level  = array_values(array_filter(array_slice($race, 1), fn($r) => $best['score'] - $r['score'] < 1));
    $sites  = implode(', ', array_map(fn($s) => $s['name'] . ' (' . ($s['new'] ? $s['ports'] . ' ports' : '+' . $s['added']) . ')', array_slice($best['sites'], 0, 6)));
    $more   = count($best['sites']) - 6;
    $out['reply'] = "With **{$best['spent']} new ports**$page->in, the best of the five plans I compare is **{$best['name']}**. It scores " . number_format($best['score'], 1) . " of 100.\n\n"
        . "• A charger nearby: {$page->pct($best['end']['near'])} of residents, up from {$page->pct($best['start']['near'])}\n"
        . "• Enough ports: {$page->pct($best['end']['enough'])}, up from {$page->pct($best['start']['enough'])}\n\n"
        . "Build in this order: $sites" . ($more > 0 ? " and $more more" : '') . '.'
        . ($level ? "\n\nNearly level with it: " . implode(', ', array_column($level, 'name')) . '.' : '')
        . ($best['id'] !== 'grow' ? "\n\nOnly adding ports to existing stations scores " . number_format($grow['score'], 1) . '.' : '')
        . ($asked > 60 ? "\n\nThe planner compares up to 60 new ports, so I used 60." : '')
        . "\n\nThis counts a charger $page->within as nearby, puts $page->size ports at a time, and lets bigger stations reach farther. \"Best\" means the best of these five.";
    $price = fn(array $r) => aiBuildCost(aiPlanMix($r)[0], $r['spent']);
    $cheap = ($q['order'] ?? '') === 'cheap';
    if ($cheap) {
        $low = $race; usort($low, fn($a, $b) => $price($a) <=> $price($b));
        $out['reply'] = "For **{$best['spent']} new ports**$page->in, **{$low[0]['name']}** is the cheapest of the five plans, at roughly " . aiPeso($price($low[0])) . ' with AC ports, because it needs ' . (aiPlanMix($low[0])[0] ? 'the fewest new sites' : 'no new sites') . '. It scores ' . number_format($low[0]['score'], 1) . ' of 100. '
            . ($low[0]['id'] === $best['id'] ? 'It is also the best plan.' : "The best plan, {$best['name']}, scores " . number_format($best['score'], 1) . ' and costs about ' . aiPeso($price($best)) . '.') . "\n\n" . aiAssumed(['ac_cost', 'site_cost']) . ' Land and rent are left out.';
    }
    foreach ($race as $i => $r) {
        [$new, $old] = aiPlanMix($r);
        $out['rows'][] = ['title' => ($i + 1) . '. ' . $r['name'], 'sub' => 'Score ' . number_format($r['score'], 1) . " · {$page->pct($r['end']['near'])} have a charger nearby · {$page->pct($r['end']['enough'])} have enough ports · "
            . implode(' and ', array_filter([$new ? aiCount($new, 'new station') : '', $old ? aiCount($old, 'bigger station') : ''])) . ($cheap ? ' · about ' . aiPeso($price($r)) : '')];
    }
    $out['chips'] = [$page->open('See it on the map', ['ports' => $ports, 'size' => $page->size, 'weight' => 25], 'compare'), "How much would $ports ports cost?", 'How sure is this?', 'What does the score mean?'];
    return $out;
}

// What a new station at the centre of an area would do.
function aiAnswerAddStation(array $q, AiPlanPage $page): ?array {
    $out = $page->answer();
    $w = planSimWorld(null, $page->radius); $i = aiPlannerIndex($w, $q['areas'][0] ?? 0);
    if ($i === null) return null;
    $a = $w['g']['areas'][$i]; $ports = (int)($q['ports'] ?? $page->size); $s = planSimState($w);
    $far = planSimReach($page->radius, $ports, $w['g']['typical']);
    planSimPut($w, $s, $w['g']['area_km'][$i], $ports, $far, 1);
    $out['reply'] = "A new station with **" . aiCount($ports, 'port') . "** at the centre of **{$a['name']}, {$a['city']}** would:\n\n" . aiPlannerChange($w, $s) . "\n• People sharing each port in {$a['name']}: " . ($w['share'][$i] > 0 ? "{$page->n(1 / $w['share'][$i])} before, " : 'none in reach before, ') . "{$page->n(1 / $s['share'][$i])} after"
        . "\n\nI gave it a range of {$page->km($far)}, because the planner lets stations with more ports reach farther.";
    $need = planSimPortsNeeded($w, $i);
    if ($need > $ports && planSimStatus($w, $s, $i) !== 'ok') $out['reply'] .= " {$a['name']} would still have too few ports. It needs about **$need**.";
    $out['chips'] = [$page->open('Try it on the map', [], 'mine'), "How many ports does {$a['name']} need?", 'Where should we build next?', 'How much does a station cost?'];
    return $out;
}

// What closing a station, or giving it more ports, would do.
function aiAnswerChangeStation(array $q, AiPlanPage $page): ?array {
    $out = $page->answer();
    $w = planSimWorld(null, $page->radius);
    $k = array_search((int)($q['station_id'] ?? 0), array_column($w['g']['stations'], 'station_id'), true);
    if ($k === false) return null;
    $st = $w['g']['stations'][$k]; $s = planSimState($w);
    if ($st['ports'] > 0) planSimPut($w, $s, $w['g']['station_km'][$k], $st['ports'], $page->radius, -1);
    if ($q['kind'] === 'close') {
        $out['reply'] = "If **{$st['name']}** closed (" . aiCount($st['ports'], 'port') . ", {$st['city']}):\n\n" . aiPlannerChange($w, $s);
    } else {
        $ports = min(255, !empty($q['more']) ? $st['ports'] + (int)$q['ports'] : (int)$q['ports']);
        planSimPut($w, $s, $w['g']['station_km'][$k], $ports, planSimReach($page->radius, $ports, $st['ports']), 1);
        $out['reply'] = "If **{$st['name']}** had **" . aiCount($ports, 'port') . "** instead of {$st['ports']}:\n\n" . aiPlannerChange($w, $s)
            . "\n\nMost of this comes from range. The planner assumes people travel farther for a bigger station, so its range goes from {$page->km($page->radius)} to {$page->km(planSimReach($page->radius, $ports, $st['ports']))}.";
    }
    $out['reply'] .= "\n\nThis covers $page->both only, and counts a charger $page->within as nearby. Nothing has been changed.";
    $out['chips'] = [$page->open('Try it on the map', [], 'mine'), 'Which station matters most?', 'Where should we build next?'];
    return $out;
}

// The station whose closing would hurt most, or least.
function aiAnswerKeyStations(array $q, AiPlanPage $page): ?array {
    $out = $page->answer();
    $w = planSimWorld(null, $page->radius); $list = [];
    foreach ($w['g']['stations'] as $k => $st) {
        if ($page->city && $st['city'] !== $page->city) continue;
        $s = planSimState($w); $reach = 0;
        foreach ($w['g']['station_km'][$k] as $i => $d) if ($d <= $page->radius) $reach += $w['pop'][$i];
        if (!$reach) continue;
        planSimPut($w, $s, $w['g']['station_km'][$k], $st['ports'], $page->radius, -1);
        $lost = $short = 0;
        foreach ($w['pop'] as $i => $p) {
            $was = planSimStatus($w, $w, $i); $is = planSimStatus($w, $s, $i);
            if ($is === 'gap' && $was !== 'gap') $lost += $p; elseif ($is === 'thin' && $was === 'ok') $short += $p;
        }
        $list[] = ['st' => $st, 'lost' => $lost, 'short' => $short, 'reach' => $reach];
    }
    $least = ($q['order'] ?? '') === 'least';
    usort($list, fn($a, $b) => ($least ? 1 : -1) * ([$a['lost'], $a['short'], $a['reach']] <=> [$b['lost'], $b['short'], $b['reach']]));
    if (!$list) { $out['reply'] = "No station is $page->within of an area centre$page->in."; return $out; }
    $top = $list[0];
    $out['reply'] = $least
        ? "**{$top['st']['name']}** would be missed least$page->in. " . ($top['lost'] ? "Without it, {$page->n($top['lost'])} people would have no charger nearby." : 'Without it, everyone who has a charger nearby would still have one.') . ' That is about location only. I am not looking at bookings or income here.'
        : "**{$top['st']['name']}** matters most$page->in. " . ($top['lost'] ? "If it closed, {$page->n($top['lost'])} people would have no other charger $page->within." : "No single closure would leave people without a charger $page->within, but this one would leave {$page->n($top['short'])} people with too few ports.");
    foreach (array_slice($list, 0, 5) as $x) $out['rows'][] = ['title' => $x['st']['name'], 'sub' => "{$page->n($x['reach'])} people in reach · without it, {$page->n($x['lost'])} have no charger nearby and {$page->n($x['short'])} more have too few ports",
        'url' => BASE_URL . '/map.php?station=' . $x['st']['station_id']];
    $out['chips'] = [$page->open('Open Urban Planner'), "What if {$top['st']['name']} closes?", 'Where should we build next?'];
    return $out;
}

// Ports that areas are short of.
function aiAnswerPortsNeeded(array $q, AiPlanPage $page): ?array {
    $out = $page->answer();
    $w = planSimWorld($page->city, $page->radius); $rows = [];
    foreach ($w['g']['areas'] as $i => $a) {
        if (!empty($q['areas']) ? !in_array($a['barangay_id'], $q['areas'], true) : !$w['inside'][$i]) continue;
        $st = planSimStatus($w, $w, $i);
        if (empty($q['areas']) && $st === 'ok') continue;
        $rows[] = ['a' => $a, 'st' => $st, 'need' => planSimPortsNeeded($w, $i), 'pp' => $w['share'][$i] > 0 ? (int)round(1 / $w['share'][$i]) : null];
    }
    $order = ['gap' => 0, 'thin' => 1, 'ok' => 2];
    usort($rows, fn($x, $y) => [$order[$x['st']], -$x['a']['population']] <=> [$order[$y['st']], -$y['a']['population']]);
    if (!$rows) { $out['reply'] = "No area$page->in needs more ports at that distance."; return $out; }
    $say = fn($r) => $r['st'] === 'ok' ? "**{$r['a']['name']}, {$r['a']['city']}** needs no more ports today. About {$page->n($r['pp'])} people share each one, which rates as served."
        : "**{$r['a']['name']}, {$r['a']['city']}** needs about **" . aiCount($r['need'], $r['st'] === 'gap' ? 'port' : 'more port') . "**. " . ($r['st'] === 'gap' ? "It has {$page->n($r['a']['population'])} residents and no charger $page->within." : "About {$page->n($r['pp'])} people share each port there.");
    if (!empty($q['areas'])) $out['reply'] = implode("\n\n", array_map($say, $rows));
    else {
        $out['reply'] = '**' . aiCount(count($rows), 'area') . "**$page->in " . (count($rows) === 1 ? 'needs' : 'need') . ' more ports.' . (count($rows) > 8 ? ' The 8 most urgent:' : '');
        foreach (array_slice($rows, 0, 8) as $r) $out['rows'][] = ['title' => "{$r['a']['name']}, {$r['a']['city']}", 'badge' => $r['st'], 'badge_text' => $page->rate[$r['st']], 'sub' => aiCount($r['need'], 'port') . " needed · {$page->n($r['a']['population'])} residents" . ($r['pp'] ? " · {$page->n($r['pp'])} people per port" : '')];
    }
    $out['reply'] .= "\n\nThat is the smallest new station at the centre of the area that stops it rating as short. Each area is worked out alone, so do not add them up: one station can serve several. It is enough to match half of today's average, not enough for every future EV.";
    $name = $rows[0]['a']['name'];
    $out['chips'] = [$page->open('Open Urban Planner'), "What if we add {$rows[0]['need']} ports in $name?", 'How are ports needed calculated?', 'Which plan is best for 20 ports?'];
    return $out;
}

// Who lives where: one area, a city, or a ranking.
function aiAnswerPeople(array $q, AiPlanPage $page): ?array {
    $out = $page->answer();
    $rows = array_map(fn($b) => ['id' => (int)$b['barangay_id'], 'name' => $b['name'], 'city' => $b['city'], 'pop' => (int)$b['population'], 'km2' => (float)$b['area_km2']],
        dbAll('SELECT barangay_id, city, name, population, area_km2 FROM barangays WHERE population IS NOT NULL ORDER BY population DESC, name'));
    $dens = fn($r) => $r['km2'] > 0 ? $r['pop'] / $r['km2'] : 0;
    $note = "\n\nPopulation is the 2020 census, by the Philippine Statistics Authority.";
    if (!empty($q['areas'])) {
        $bits = [];
        foreach ($rows as $pos => $r) if (in_array($r['id'], $q['areas'], true)) {
            $rank = count(array_filter($rows, fn($x) => $x['city'] === $r['city'] && $x['pop'] > $r['pop'])) + 1; $of = count(array_filter($rows, fn($x) => $x['city'] === $r['city']));
            $bits[] = "**{$r['name']}, {$r['city']}** has about **{$page->n($r['pop'])} residents**" . ($r['km2'] ? " on {$r['km2']} km², or {$page->n(round($dens($r), -2))} people per km²" : '') . ". It is number $rank of $of areas in {$r['city']} by population.";
        }
        $name = ''; foreach ($rows as $r) if ($r['id'] === $q['areas'][0]) $name = $r['name'];
        $out['reply'] = implode("\n\n", $bits) . $note;
        $out['chips'] = [$page->open('Open Urban Planner', [], 'areas'), "Is $name covered?", "How many ports does $name need?"];
        return $out;
    }
    if ($page->city) $rows = array_values(array_filter($rows, fn($r) => $r['city'] === $page->city));
    if ($q['kind'] === 'people') {
        $bits = [];
        foreach ($page->city ? [$page->city] : aiPlanCities() as $c) {
            $x = array_filter($rows, fn($r) => $r['city'] === $c); $p = array_sum(array_column($x, 'pop')); $k = array_sum(array_column($x, 'km2'));
            $bits[] = "**$c** has about **{$page->n($p)} residents** in " . count($x) . " planning areas, {$page->n($p / max(1, count($x)))} each on average" . ($k ? ", on " . number_format($k, 1) . " km² or {$page->n(round($p / $k, -2))} people per km²" : '') . '.';
        }
        $out['reply'] = implode("\n\n", $bits) . ($page->city === 'Pasig' ? '' : "\n\nManila is counted by its 16 districts, not its roughly 900 barangays.") . $note;
        $out['chips'] = [$page->open('Open Urban Planner', [], 'areas'), 'Which area is the most populated?', 'Is the population official?'];
        return $out;
    }
    $order = $q['order'] ?? 'most';
    $by = ['most' => fn($r) => -$r['pop'], 'least' => fn($r) => $r['pop'], 'dense' => fn($r) => -$dens($r), 'big' => fn($r) => -$r['km2'], 'all' => fn($r) => $r['city'] . $r['name']][$order];
    usort($rows, fn($a, $b) => $by($a) <=> $by($b));
    $t = $rows[0];
    $out['reply'] = $order === 'all' ? 'The planner has ' . count($rows) . " areas$page->in." . $note : "**{$t['name']}, {$t['city']}** " . ['most' => "has the most residents$page->in, about {$page->n($t['pop'])}.", 'least' => "has the fewest residents$page->in, about {$page->n($t['pop'])}.",
        'dense' => "is the most crowded area$page->in by population, about {$page->n(round($dens($t), -2))} people per km².", 'big' => "covers the most land$page->in, {$t['km2']} km²."][$order] . ' Manila is counted by its 16 districts, which are much larger than Pasig\'s barangays.' . $note;
    foreach (array_slice($rows, 0, $order === 'all' ? 50 : 8) as $i => $r) $out['rows'][] = ['title' => ($i + 1) . ". {$r['name']}, {$r['city']}", 'sub' => "{$page->n($r['pop'])} residents · {$r['km2']} km² · {$page->n(round($dens($r), -2))} people per km²"];
    $out['chips'] = [$page->open('Open Urban Planner', [], 'areas'), 'Which areas have no charger?', 'Which areas are most crowded?'];
    return $out;
}

// Where the most people share each port.
function aiAnswerCrowding(array $q, AiPlanPage $page): ?array {
    $out = $page->answer();
    $x = array_values(array_filter(planAreas($page->city, $page->radius), fn($a) => $a['people_per_port']));
    usort($x, fn($a, $b) => $b['people_per_port'] <=> $a['people_per_port']);
    if (!$x) { $out['reply'] = "No area$page->in has a charger $page->within."; return $out; }
    $out['reply'] = "**{$x[0]['name']}, {$x[0]['city']}** is the most crowded$page->in: about {$page->n($x[0]['people_per_port'])} people share each port $page->within.\n\nThis counts residents, not cars waiting. Areas with no charger at all are not in this list.";
    foreach (array_slice($x, 0, 8) as $a) $out['rows'][] = ['title' => "{$a['name']}, {$a['city']}", 'badge' => $a['status'], 'badge_text' => $page->rate[$a['status']], 'sub' => "{$page->n($a['people_per_port'])} people per port · {$page->n($a['population'])} residents · " . aiCount($a['ports_in_reach'], 'port') . ' nearby'];
    $out['chips'] = [$page->open('Open Urban Planner'), "How many ports does {$x[0]['name']} need?", 'Which areas have no charger?'];
    return $out;
}

// People per port, by city.
function aiAnswerPeoplePerPort(array $q, AiPlanPage $page): ?array {
    $out = $page->answer();
    $bits = [];
    foreach ($page->city ? [$page->city] : aiPlanCities() as $c) {
        $t = planTotals(planAreas($c, $page->radius));
        $s = dbOne('SELECT COUNT(*) AS c, COALESCE(SUM(total_ports),0) AS p FROM stations WHERE city=?', [$c]);
        $bits[] = $s['p'] ? "**$c** has {$s['c']} stations with {$s['p']} ports for {$page->n($t['population'])} residents. That is **{$page->n($t['population'] / $s['p'])} people per port**, or " . number_format($s['p'] / $t['population'] * 1e5, 1) . ' ports for every 100,000 people.'
                          : "**$c** has no ports recorded.";
    }
    $out['reply'] = implode("\n\n", $bits) . "\n\nThis divides the whole city by its own ports. An area's own figure can differ a lot, because it counts only the chargers within reach, including those over the city line. There is no official ideal. A common guide is 10 EVs for each public port, which depends on how many EVs there are.";
    $out['chips'] = [$page->open('Open Urban Planner'), 'Which areas are most crowded?', 'How many ports will we need in 5 years?'];
    return $out;
}

// How coverage changes with the distance that counts as nearby.
function aiAnswerDistances(array $q, AiPlanPage $page): ?array {
    $out = $page->answer();
    $list = [0.5, 1.0, 1.5, 2.0, 3.0, 5.0];
    if (!in_array($page->radius, $list, true)) { $list[] = $page->radius; sort($list); }
    foreach ($list as $r) {
        $t = planTotals(planAreas($page->city, $r));
        if ($r === $page->radius) $here = $t;
        $out['rows'][] = ['title' => ucfirst('within ' . $page->km($r)), 'sub' => "{$t['reach_pct']}% of residents have a charger · {$t['gap']} areas with none · {$t['thin']} with too few ports"];
    }
    $out['reply'] = (isset($q['radius']) ? "If a charger counts as nearby $page->within, **{$here['reach_pct']}%** of residents$page->in have one." : "The farther you let people travel, the more of them count as covered$page->in.")
        . "\n\nNo one is served better by changing this number. It only says how far you think people will go. 1 km is a walk, and 3 km or more is a drive.";
    $out['chips'] = [$page->open('Open Urban Planner'), 'Which areas have no charger?', 'What distance should I use?'];
    return $out;
}

// EVs and ports to expect, now or in some years.
function aiAnswerDemand(array $q, AiPlanPage $page): ?array {
    $out = $page->answer();
    $own = []; $years = $q['years'] ?? null; $ev = $q['ev_rate'] ?? aiAssume('ev_rate');
    if (isset($q['ev_rate'])) $own['ev_rate'] = rtrim(rtrim(number_format($ev * 10, 2), '0'), '.') . ' EVs for every 1,000 residents, the figure you gave';
    $grow = $years ? (1 + aiAssume('growth') / 100) ** $years : 1;
    $when = $years ? 'In ' . aiCount($years, 'year') . ', I would expect' : 'I would expect';
    $all = 0; $named = '';
    $areas = array_values(array_filter(planAreaRows(), fn($a) => !empty($q['areas']) ? in_array($a['barangay_id'], $q['areas'], true) : (!$page->city || $a['city'] === $page->city)));
    $pop = array_sum(array_column($areas, 'population'));
    if (!empty($q['areas'])) $named = ' in ' . implode(' and ', array_column($areas, 'name'));
    $evs = $pop * $ev / 100 * $grow; $kwh = $evs * aiAssume('kwh_day'); $public = $kwh * aiAssume('public') / 100; $need = (int)ceil($evs / aiAssume('ev_port'));
    $out['reply'] = "STARQE has no record of who owns an EV, so this is an estimate. $when about **" . $page->n(round($evs, $evs >= 1000 ? -2 : ($evs >= 100 ? -1 : 0))) . " electric vehicles**" . ($named ?: $page->in) . ".\n\n"
        . "• Charging: about {$page->n(round($kwh, -1))} kWh a day, {$page->n(round($public, -1))} of it at public stations\n"
        . "• Public ports that would suit them: about **{$page->n($need)}**\n";
    if (empty($q['areas'])) {
        $have = (int)dbOne('SELECT COALESCE(SUM(total_ports),0) AS p FROM stations WHERE city IN (' . implode(',', array_fill(0, $page->city ? 1 : count(aiPlanCities()), '?')) . ')', $page->city ? [$page->city] : aiPlanCities())['p'];
        $out['reply'] .= "• Ports there now: {$have}" . ($need > $have ? ', so about **' . $page->n($need - $have) . ' more**' : ', which would be enough') . "\n";
        foreach ($page->city ? [] : aiPlanCities() as $c) {
            $p = array_sum(array_column(array_filter($areas, fn($a) => $a['city'] === $c), 'population')) * $ev / 100 * $grow;
            $out['rows'][] = ['title' => $c, 'sub' => "About {$page->n(round($p, -1))} EVs · {$page->n(ceil($p / aiAssume('ev_port')))} public ports"];
        }
    }
    $out['reply'] .= "\n" . aiAssumed(array_merge(['ev_rate'], $years ? ['growth'] : [], ['kwh_day', 'public', 'ev_port']), $own) . ' Commuters from other cities are not counted.';
    $out['chips'] = [$years ? 'What about 10 years?' : 'How many ports will we need in 5 years?', 'Assume 1% of people own an EV', 'What assumptions are you using?', 'How much would 20 ports cost?'];
    return $out;
}

// What a number of stations costs, or what a budget buys.
function aiAnswerCost(array $q, AiPlanPage $page): ?array {
    $out = $page->answer();
    $type  = $q['type'] ?? null; $site = aiAssume('site_cost');
    $price = fn(string $t, int $stations, int $ports) => aiBuildCost($stations, $ports, $t);
    $tail  = "\n\n" . aiAssumed(array_merge(['site_cost'], $type === 'dc' ? [] : ['ac_cost'], $type === 'ac' ? [] : ['dc_cost'])) . ' Land and rent are left out. Get quotes before deciding.';
    if ($q['kind'] === 'budget') {
        $money = $q['budget']; $out['reply'] = '**' . aiPeso($money) . "** could pay for about:\n\n"; $ok = false;
        foreach (['ac' => 'AC', 'dc' => 'DC fast'] as $t => $label) {
            if ($type && $type !== $t) continue;
            $k = (int)floor($money / $price($t, 1, $page->size)); $ok = $ok || $k;
            $got = $k ? aiPlanSolve($page->city, $page->radius, 'gap', min($k, 25)) : null;
            $out['reply'] .= "• **$label:** " . ($k ? aiCount($k, 'station') . " with $page->size ports each" . ($got['reached'] ? ", enough to bring a charger $page->within to {$page->n($got['reached'])} more people$page->in" : '') : "not one station with $page->size ports, which needs " . aiPeso($price($t, 1, $page->size))) . "\n";
        }
        $out['reply'] = rtrim($out['reply']) . $tail;
        $out['chips'] = ['Where should we build next?', 'Is AC or DC better for us to build?', 'What is the payback of a charging station?'];
        return $out;
    }
    $what = null; $gain = 0; $stations = null; $ports = null;
    if (!empty($q['best'])) {
        $best = planSimRace(planSimWorld($page->city, $page->radius), max($page->size, 2, min(60, (int)($q['ports'] ?? 20))), $page->size, AI_FOCUS_WEIGHT[$q['focus'] ?? ''] ?? .25)[0];
        $ports = $best['spent']; [$stations, $old] = aiPlanMix($best);
        $gain = ($best['end']['near'] - $best['start']['near']) * array_sum(array_column(planAreas($page->city, $page->radius), 'population'));
        $what = "The best plan for $ports ports$page->in is \"{$best['name']}\". It has " . ($stations ? aiCount($stations, 'new site') : 'no new sites') . ' and adds ports at ' . aiCount($old, 'existing station') . '. ';
    } elseif (isset($q['goal_pct'])) {
        $now = planTotals(planAreas($page->city, $page->radius)); $sum = $now['reach_pop']; $goal = $now['population'] * $q['goal_pct'] / 100;
        if ($sum >= $goal) { $out['reply'] = "That goal is already met. {$now['reach_pct']}% of residents$page->in have a charger $page->within."; $out['chips'] = ['How many stations are needed to cover everyone?']; return $out; }
        foreach (aiPlanSolve($page->city, $page->radius, 'gap', 25)['sites'] as $i => $s) { $sum += $s['gain']; if ($sum >= $goal) { $stations = $i + 1; break; } }
        if (!$stations) { $out['reply'] = "Even 25 new stations would not bring a charger $page->within to {$q['goal_pct']}% of residents$page->in, so I cannot price it."; return $out; }
        $gain = $sum - $now['reach_pop'];
        $what = "Covering {$q['goal_pct']}% of residents$page->in takes " . aiCount($stations, 'new station') . '. ';
    } elseif (isset($q['p'])) { $stations = $q['p']; if (($q['ports'] ?? 0) >= $stations) $ports = $q['ports']; }
    elseif (isset($q['ports'])) { $ports = $q['ports']; $stations = (int)ceil($ports / $page->size); }
    $known = $stations !== null; $stations ??= 1; $ports ??= $stations * $page->size;
    $desc = !empty($q['best']) ? 'It' : ($stations === 1 ? 'One station with ' . aiCount($ports, 'port') : aiCount($stations, 'station') . " with $ports ports in all");
    $out['reply'] = ($what ?? '') . "$desc would cost roughly:\n\n";
    foreach (['ac' => 'AC', 'dc' => 'DC fast'] as $t => $label) if (!$type || $type === $t) $out['reply'] .= "• **$label:** " . aiPesoRange($price($t, $stations, $ports)) . "\n";
    if ($gain >= 1) $out['reply'] .= "\nThat is about " . aiPeso(round($price($type ?? 'ac', $stations, $ports) / $gain, $gain > 1e5 ? 1 : 0)) . ' for each of the ' . $page->n($gain) . ' people who would gain a charger nearby' . ($type ? '' : ', with AC ports') . '.';
    $out['reply'] = rtrim($out['reply']) . ($known && empty($q['best']) ? "\n\nAdding the same ports to stations you already have would save the site cost, about " . aiPeso($stations * $site) . '.' : '') . $tail;
    $out['chips'] = ['What could we build with ₱10 million?', 'What is the payback of a charging station?', 'What assumptions are you using?', 'Where should we build next?'];
    return $out;
}

// How long a new station takes to pay for itself.
function aiAnswerPayback(array $q, AiPlanPage $page): ?array {
    $out = $page->answer();
    $use = $q['use'] ?? aiAssume('use'); $type = $q['type'] ?? null; $own = [];
    if (isset($q['use'])) $own['use'] = "a port is charging {$page->n($use)}% of the day, the figure you gave";
    $avg = [];
    foreach (dbAll('SELECT charging_type, AVG(price_per_kwh) AS p FROM stations GROUP BY charging_type') as $r) $avg[$r['charging_type']] = (float)$r['p'];
    $out['reply'] = "For a new station with $page->size ports:\n\n";
    foreach (['ac' => 'AC', 'dc' => 'DC fast'] as $t => $label) {
        if ($type && $type !== $t) continue;
        $price = $q['price'] ?? ($avg[strtoupper($t)] ?? ($avg['AC/DC'] ?? 0));
        $spent = aiBuildCost(1, $page->size, $t);
        $sold  = $page->size * aiAssume($t . '_kw') * 24 * 365 * $use / 100;
        $left  = $sold * ($price - aiAssume('power_cost')) - $spent * aiAssume('upkeep') / 100;
        $years = $left > 0 ? $spent / $left : null;
        $out['rows'][] = ['title' => "$label, each year", 'sub' => 'Sales ' . aiPeso(round($sold * $price, -3)) . ' · electricity ' . aiPeso(round($sold * aiAssume('power_cost'), -3)) . ' · upkeep ' . aiPeso($spent * aiAssume('upkeep') / 100) . ' · left over ' . ($left < 0 ? '-' : '') . aiPeso(round(abs($left), -3))];
        $out['reply'] .= "• **$label:** costs " . aiPeso($spent) . ', sells ' . $page->n(round($sold, -2)) . ' kWh a year at ₱' . number_format($price, 2) . ', and '
            . ($years === null ? '**does not pay for itself** at that price' : ($years > 30 ? 'would take **more than 30 years** to pay for itself' : 'pays for itself in about **' . number_format($years, 1) . ' years**')) . ".\n";
    }
    $out['reply'] .= "\n" . (isset($q['price']) ? 'The price is the one you gave.' : "The prices are the averages of STARQE's own stations.") . ' How busy the station is and the price matter most. '
        . aiAssumed(array_merge(['use'], $type === 'dc' ? [] : ['ac_kw', 'ac_cost'], $type === 'ac' ? [] : ['dc_kw', 'dc_cost'], ['site_cost', 'power_cost', 'upkeep']), $own)
        . ' Rent, tax and loan interest are left out. This is a rough guide, not financial advice.';
    $out['chips'] = ['Payback at 25% use', 'Payback at ₱28 per kWh', 'How much would 10 stations cost?', 'What assumptions are you using?'];
    return $out;
}

// AC or DC.
function aiAnswerChargerTypes(array $q, AiPlanPage $page): ?array {
    $out = $page->answer();
    $x = array_values(array_filter(planAreas($page->city, $page->radius), fn($a) => $a['status'] !== 'ok'));
    usort($x, fn($a, $b) => $b['population'] <=> $a['population']);
    $top = implode(', ', array_map(fn($a) => $a['name'], array_slice($x, 0, 3)));
    $ac = aiAssume('ac_kw') * 24 * aiAssume('use') / 100; $dc = aiAssume('dc_kw') * 24 * aiAssume('use') / 100;
    $out['reply'] = "It depends on how long cars stay.\n\n"
        . "• **AC** suits places where people park for hours: homes, offices, malls. It costs less and needs less power.\n"
        . "• **DC fast** suits short stops: main roads, gas stations, taxi and fleet stops. One port serves about " . round($dc / $ac) . " times as much energy a day, but it costs about " . round(aiAssume('dc_cost') / aiAssume('ac_cost')) . " times as much and may need a new transformer.\n\n"
        . ($top ? "The areas$page->in with the most people short of ports are **$top**. Many residents sharing few ports is a reason to look at DC there, if the power supply allows it.\n\n" : '')
        . 'The planner itself counts ports only. It does not tell AC from DC. ' . aiAssumed(['ac_kw', 'dc_kw', 'use', 'ac_cost', 'dc_cost']);
    $out['chips'] = ['What is the payback of a charging station?', 'How much does a station cost?', 'Where should we build next?'];
    return $out;
}

// A one-page plan to present.
function aiAnswerBriefing(array $q, AiPlanPage $page): ?array {
    $out = $page->answer();
    $t = planTotals(planAreas($page->city, $page->radius)); $w = planSimWorld($page->city, $page->radius);
    $ports = max($page->size, min(60, (int)($q['ports'] ?? 20))); $best = planSimRace($w, $ports, $page->size, .25)[0];
    [$new] = aiPlanMix($best);
    $out['reply'] = "**EV charging plan for " . ($page->city ?? $page->both) . "**\n\n"
        . "**Today.** {$t['reach_pct']}% of {$page->n($t['population'])} residents have a charger $page->within. {$page->n($t['gap_pop'])} people in {$t['gap']} areas have none, and {$page->n($t['thin_pop'])} more share too few ports.\n\n"
        . "**Proposal.** Add {$best['spent']} ports, using the plan \"{$best['name']}\". Start with " . implode(', ', array_map(fn($s) => $s['name'], array_slice($best['sites'], 0, 4))) . ".\n\n"
        . "**Result.** Residents with a charger nearby go from {$page->pct($best['start']['near'])} to {$page->pct($best['end']['near'])}. Those with enough ports go from {$page->pct($best['start']['enough'])} to {$page->pct($best['end']['enough'])}.\n\n"
        . '**Cost.** Roughly ' . aiPeso(aiBuildCost($new, $best['spent'])) . ' with AC ports or ' . aiPeso(aiBuildCost($new, $best['spent'], 'dc')) . " with DC fast ports, before land. These use placeholder prices.\n\n"
        . "**Limits.** Population is the 2020 census and distances are straight lines. Bigger stations are assumed to draw people from farther away. Power supply, flooding, permits and the number of EV owners still have to be checked for each site.";
    $out['chips'] = [$page->open('See it on the map', ['ports' => $ports, 'size' => $page->size, 'weight' => 25], 'compare'), 'What assumptions are you using?', 'How sure is this?', 'What should we check before building?'];
    return $out;
}

function aiPlannerIndex(array $w, int $id): ?int {
    $i = array_search($id, array_column($w['g']['areas'], 'barangay_id'), true);
    return $i === false ? null : $i;
}

// What a changed set of stations does to people's ratings, as bullet points.
function aiPlannerChange(array $w, array $s): string {
    $n = fn($x) => number_format($x); $lines = []; $move = ['up' => [], 'down' => []]; $gain = $lose = $ok = $bad = 0; $rank = ['gap' => 0, 'thin' => 1, 'ok' => 2];
    foreach ($w['pop'] as $i => $p) {
        $was = planSimStatus($w, $w, $i); $is = planSimStatus($w, $s, $i);
        if ($was === $is) continue;
        $move[$rank[$is] > $rank[$was] ? 'up' : 'down'][] = $w['g']['areas'][$i]['name'];
        if ($was === 'gap') $gain += $p;
        if ($is === 'gap') $lose += $p;
        if ($is === 'ok') $ok += $p;
        if ($was === 'ok') $bad += $p;
    }
    $names = fn(array $l) => implode(', ', array_slice($l, 0, 4)) . (count($l) > 4 ? ' and ' . (count($l) - 4) . ' more' : '');
    if ($gain) $lines[] = "• Bring a charger nearby to **{$n($gain)} more people**";
    if ($lose) $lines[] = "• Leave **{$n($lose)} people** with no charger nearby";
    if ($ok)   $lines[] = "• Give **{$n($ok)} more people** enough ports";
    if ($bad)  $lines[] = "• Take enough ports away from {$n($bad)} people";
    if ($move['up'])   $lines[] = '• Improve the rating of ' . $names($move['up']);
    if ($move['down']) $lines[] = '• Lower the rating of ' . $names($move['down']);
    if (!$lines) $lines[] = '• Change no area\'s rating. Nobody gains or loses a nearby charger';
    $a = planSimMeasure($w, $w); $b = planSimMeasure($w, $s); $f = fn($x) => rtrim(rtrim(number_format($x * 100, 1), '0'), '.') . '%';
    $lines[] = "• Residents with a charger nearby: {$f($a['near'])} before, {$f($b['near'])} after";
    return implode("\n", $lines);
}
