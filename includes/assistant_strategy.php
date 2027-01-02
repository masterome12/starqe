<?php
// STARQE assistant — the broad planning questions.
//
// "What is the best plan for Pasig", "how do we make Manila efficient", "what
// should a new station have", "a 5-year plan". They name a goal instead of a
// number, so the numbers are worked out here with the planner's own simulation
// (includes/plansim.php) and stated first.

const AI_STRATEGY_KINDS = ['strategy', 'phases', 'diagnose', 'spec', 'settings'];
// Ports are added this many at a time while looking for the efficient point,
// and it is reached when the next lot adds fewer than this many score points.
const AI_LOT = 4;
const AI_WORTHWHILE = 2.0;
// The planner's "What matters more" slider for a question about one of the two.
const AI_FOCUS_WEIGHT = ['near' => 0.1, 'enough' => 0.75];

// Which of these a message asks for, or null. $has tests whole words.
function aiStrategyKind(callable $has, string $norm, ?string $city, bool $site): ?string {
    // Someone looking for a charger to use, or asking about the app.
    if ($has('nearest|nearby|closest|near me|near|malapit|available|free|vacant|open now|i|my|me|ko|akin|price|prices|kwh|cheapest|cheaper|magkano|directions?|route|go to|account|password|app|website|dashboard|assistant')
        && !$has('urban|plans?|planning|planner|strategy|roadmap|network|settings?|parameters?|cost (effective|efficient)') || $has('book|booking|bookings|cancel|report|reports|history|users?|map|mapa')) return null;
    $urban = $has('urban (plan|planning)|city planning|master plan|expansion plan');
    $topic = $urban || $city || $has('network|infrastructure|system|deployment|rollout|ev charging|charging stations?|ev stations?|the city|cities|plans?|planning');

    if ($has('settings?|parameters?|configuration|configurations') && $has('best|ideal|optimal|recommended|right|should|which|what') && ($has('planner|simulation|planning|plans?') || $city)
        || $has('radius|distance') && $has('ports') && $has('best|ideal|optimal|recommended')) return 'settings';
    if ($topic && ($has('roadmap|road map|timeline|phases|phased|phase|milestones?|short ?-?term|long ?-?term|medium ?-?term|master plan|step by step plan|action plan') || preg_match('/\b(\d+|one|two|three|five|ten)[ -]?years? (development |expansion |ev |urban |charging )*plan\b/', $norm))) return 'phases';
    if (!$urban && !$has('plans?|plano|strategy|network|planner') && (
        $has('specs?|specifications?|kilowatts?|kw|power rating|connectors?|equipment') && $has('new|should|recommended|best|ideal|optimal|standard|right|required?|requirements?') && ($site || $has('charger|station|kw'))
        || $has('ports? per station|ports per site|ports should (a|each|one|every)|ports does a (new )?station')
        || $has('type of charger|charger type|type of charging|kind of charger|ac or dc|dc or ac') && $has('best|should|ideal|recommended|right|better') && $city
        || $has('ideal|standard|recommended|perfect|typical') && $has('(charging |ev )?station') && $has('look like|setup|design|have|size'))) return 'spec';
    if ($topic && !$has('plans?|plano|planner|how many|number') && ($has('current network|existing network|current stations?|existing stations?') && $has('enough|good|adequate|sufficient|ready') || $has('lacking|lack|kulang') || $has('problems?|weakness|weaknesses|issues?|challenges?|analy[sz]e|analysis|assess|assessment|evaluate|evaluation|swot|strengths?|diagnose|shortcomings|what is wrong|whats wrong|state of|current state|status of')
        || preg_match('/\b(how|is|are)\b.*\b(efficient|good|ready|effective|developed|inefficient|adequate|sustainable)\b/', $norm) && !$has('how (can|do|does|should|to|could|will|would)|best|most|target|goal'))
        && ($city || $has('network|infrastructure|ev charging|charging stations?'))) return 'diagnose';

    $goal = $has('best|ideal|optimal|optimum|optimi[sz]e|efficient|efficiently|efficiency|effective|effectively|sustainable|sustainability|sustainably|improve|improved|improving|improvement|improvements|enhance|better|recommend|recommended|recommendation|recommendations|suggest|suggestion|suggestions|strategy|strategies|solution|solutions|approach|achieve|ready|readiness|modernize|develop|development|priority|priorities|prioritize|focus|ev ?-?friendly|world class|smart city|mapabuti|mapapabuti|mapaganda|mapapaganda|pinakamaganda|pinakamagandang|maganda|magandang|gawin|solve|fix|address|target|proposal|propose|simple terms|need to do|needs to do|should (we|they|pasig|manila|the city) do')
         || $has('reduce|lessen|decrease|ease|avoid|prevent|minimi[sz]e') && $has('congestion|crowding|crowds?|queues?|queuing|waiting|lines|siksikan|overcrowding|shortage');
    // "The best station in Pasig" is a driver's question; "the best plan" is not.
    $work = $urban || $has('plans?|plano|planning|strategy|strategies|solutions?|network|infrastructure|layout|setup|approach|number of (charging |ev )?stations|coverage|congestion|crowding|ev charging|charging|ev ?-?ready|ev ?-?friendly|city (do|achieve|focus|prioriti[sz]e)|priorities|target|proposal|improve|gawin|mapapabuti|mapabuti')
         || $city && $has('(pasig|manila)( city)? (should|need|needs|must|has to|do|achieve|focus|ev)') || $has('should (pasig|manila)');
    if ($topic && $goal && $work) return 'strategy';
    // Words nobody uses about charging their own car.
    if ($topic && ($has('recommend|recommendations?|invest|expand|expanding|expansion|propose|proposal|design|optimi[sz]e|smartest|lacking|attention|mayor|lgu|government|city hall should|sustainable|sustainably|accessible|accessibility|inclusive')
        || $has('effective|best|smart|right|proper|good') && $has('way|ways') && $has('place|cover|spread|distribute|deploy|build|reach|serve|put')
        || $has('efficient|optimal|ideal|right|best') && $has('number|how many') && $has('ports?|stations?|chargers?')
        || $has('how many') && $has('should|must') && $has('have|build|add') && $site
        || $has('how many') && $has('to be') && $has('efficient|ready|covered|enough')
        || $has('need|needs|kailangan') && $has('most') && $city
        || $has('first') && $has('invest|start|focus')
        || $has('efficient|efficiency|maganda|magandang') && $has('paano|how|magiging|gawing'))) return 'strategy';
    // "Urban planning Pasig", "the plan for Manila".
    if ($city && ($urban || $has('the plan|plan for|plano (para )?sa')) && !$has('what is urban planning$')) return 'strategy';
    return null;
}

// What matters more in the message: reaching people, or ports to go round.
function aiStrategyFocus(callable $has): ?string {
    if ($has('congestion|crowding|crowds?|crowded|queues?|queuing|waiting|lines|shortage|enough ports|siksikan|overcrowding')) return 'enough';
    return $has('access|accessibility|accessible|coverage|reach|more people|everyone|fair|equitable') ? 'near' : null;
}

// The number of new ports after which more of them add little, with the best
// plan at that point and the steps that led there.
function aiEfficientPlan(array $w, int $size, float $weight): array {
    $lot = max(AI_LOT, $size); $steps = []; $best = null; $runs = [];
    for ($ports = $lot; $ports <= 60; $ports += $lot) {
        $plan = planSimRace($w, $ports, $size, $weight, $runs)[0];
        $from = $best ? $best['score'] : planSimScore($plan['start'], $weight);
        $gain = $plan['score'] - $from;
        if ($best && $gain < AI_WORTHWHILE) return ['plan' => $best, 'steps' => $steps, 'next' => $gain, 'lot' => $lot];
        $steps[] = ['ports' => $plan['spent'], 'score' => $plan['score'], 'gain' => $gain];
        $best = $plan;
        if ($plan['score'] >= 99.9) break;
    }
    return ['plan' => $best, 'steps' => $steps, 'next' => null, 'lot' => $lot];
}

// The plan's sites applied one after another: the city's figures after each.
function aiPlanProgress(array $w, array $plan): array {
    $g = $w['g']; $s = planSimState($w); $after = [];
    foreach ($plan['sites'] as $x) {
        foreach ($x['new'] ? $g['areas'] : $g['stations'] as $i => $at) if ($at['name'] === $x['name'] && $at['city'] === $x['city'] && ($x['new'] || $at['ports'] === $x['ports'] - $x['added'])) break;
        $km = $x['new'] ? $g['area_km'][$i] : $g['station_km'][$i];
        $usual = $x['new'] ? $g['typical'] : $at['ports'];
        if (!$x['new']) planSimPut($w, $s, $km, $at['ports'], $w['radius'], -1);
        planSimPut($w, $s, $km, $x['ports'], planSimReach($w['radius'], $x['ports'], $usual), 1);
        $after[] = planSimMeasure($w, $s);
    }
    return $after;
}

// "A, B and C".
function aiAnd(array $names): string {
    return count($names) > 1 ? implode(', ', array_slice($names, 0, -1)) . ' and ' . end($names) : ($names[0] ?? '');
}

// What a plan does at one of its sites.
function aiSiteWork(array $s): string {
    return $s['new'] ? 'new station, ' . aiCount($s['ports'], 'port') : "add {$s['added']} ports, for {$s['ports']} in all";
}

// The plan behind a goal-style question: the efficient number of ports, unless
// the question gave one, and the best of the five plans at that number.
function aiGoalPlan(array $q, AiPlanPage $page): array {
    $weight = AI_FOCUS_WEIGHT[$q['focus'] ?? ''] ?? 0.25;
    $w = planSimWorld($page->city, $page->radius);
    $e = isset($q['ports'])
        ? ['plan' => planSimRace($w, max($page->size, min(60, (int)$q['ports'])), $page->size, $weight)[0], 'steps' => [], 'next' => null, 'lot' => AI_LOT]
        : aiEfficientPlan($w, $page->size, $weight);
    $map = $page->open('See it on the map', ['ports' => $e['plan']['spent'], 'size' => $page->size, 'weight' => (int)round($weight * 100)], 'compare');
    return ['world' => $w, 'weight' => $weight, 'plan' => $e['plan'], 'next' => $e['next'], 'lot' => $e['lot'], 'last' => end($e['steps'])['gain'] ?? null,
            'map' => $map, 'real' => aiLargeAreaNote($e['plan'], $page)];
}

// An area counts as covered when its centre is. One station cannot really
// put the whole of a large area within reach, so the answer says so.
function aiLargeAreaNote(array $plan, AiPlanPage $page): string {
    $large = [];
    foreach (dbAll('SELECT city, name, area_km2 FROM barangays WHERE area_km2 > ? ORDER BY area_km2 DESC', [M_PI * $page->radius * $page->radius]) as $a) {
        foreach ($plan['sites'] as $s) if ($s['new'] && $s['name'] === $a['name'] && $s['city'] === $a['city']) $large[] = $a + ['need' => (int)ceil($a['area_km2'] / (M_PI * $page->radius * $page->radius))];
    }
    return $large ? '**In practice.** The planner counts a whole area as covered once its centre is. ' . aiAnd(array_map(fn($a) => "{$a['name']} (" . round($a['area_km2'], 1) . " km²) would really need about {$a['need']} stations", array_slice($large, 0, 2))) . " for everyone to be $page->within, so treat {$page->pct($plan['end']['near'])} as the best case.\n\n" : '';
}

// The same for one area: "the best plan for Tondo", "how do we improve Rosario".
function aiAnswerAreaPlan(array $q, AiPlanPage $page): ?array {
    $w = planSimWorld(null, $page->radius); $i = aiPlannerIndex($w, $q['areas'][0]);
    $a = array_values(array_filter(planAreas(null, $page->radius), fn($a) => (int)$a['barangay_id'] === $q['areas'][0]))[0] ?? null;
    if ($i === null || !$a) return null;
    $km2  = (float)dbOne('SELECT area_km2 FROM barangays WHERE barangay_id=?', [$q['areas'][0]])['area_km2'];
    $need = planSimPortsNeeded($w, $i); $name = $a['name'];
    $far  = $page->km($page->radius);
    $now  = $a['status'] === 'gap' ? "It has no charger within $far. The nearest is {$a['nearest']}, " . number_format($a['nearest_km'], 1) . ' km away.'
          : 'It has ' . aiCount((int)$a['ports_in_reach'], 'port') . " within $far, so about {$page->n($a['people_per_port'])} people share each one.";
    if (!$need) {
        $out = $page->answer();
        $out['reply'] = "**$name, {$a['city']}** has enough ports for now, so I would build somewhere else first. $now\n\nKeep an eye on its bookings, and add ports to a station there before opening a new one.";
        $out['chips'] = ["What is the best plan for {$a['city']}?", 'Where should we build next?', 'Which areas have no charger?'];
        return $out;
    }
    $need = max(2, $need); $sites = min(max((int)ceil($km2 / (M_PI * $page->radius * $page->radius)), (int)ceil($need / 8)), intdiv($need, 2));
    $s = planSimState($w);
    planSimPut($w, $s, $w['g']['area_km'][$i], $need, planSimReach($page->radius, $need, $w['g']['typical']), 1);
    $out = $page->answer(['found' => $need, 'p' => $sites]);   // for "how much would that cost"
    $out['reply'] = "For **$name, {$a['city']}**, I recommend **about $need ports" . ($sites > 1 ? " spread over $sites stations" : ' at one station') . "**. $now\n\n"
        . "• **Why:** {$page->n($a['population'])} people live there, on " . round($km2, 1) . " km². $need ports is the smallest number that stops it rating as short\n"
        . '• **Start with:** ' . min(4, $need) . " ports in the busiest part, then add the rest as bookings grow\n"
        . '• **Charger type:** AC 22 kW at malls, offices and homes' . ($a['population'] > 50000 ? ', and DC 60 kW on a main road' : '') . "\n"
        . '• **Cost:** roughly ' . aiPeso(aiBuildCost($sites, $need)) . ' if all are AC, or ' . aiPeso(aiBuildCost($sites, $need, 'dc')) . " if all are DC, before land\n\n"
        . "**What it would do, if all were at the centre**\n" . aiPlannerChange($w, $s)
        . "\n\nPopulation is the 2020 census, and costs are placeholders. Check parking, power and flooding before choosing a spot.";
    $out['chips'] = ["Is $name covered?", "What is the best plan for {$a['city']}?", 'What should a new station have?', 'What should we check before building?'];
    return $out;
}

// The recommended plan, for a city or one area.
function aiAnswerStrategy(array $q, AiPlanPage $page): array {
    if (!empty($q['areas']) && $local = aiAnswerAreaPlan($q, $page)) return $local;
    ['world' => $w, 'plan' => $best, 'next' => $next, 'lot' => $lot, 'last' => $last, 'map' => $map, 'real' => $real] = aiGoalPlan($q, $page);
    $sites = $best['sites']; [$new, $old] = aiPlanMix($best); $focus = $q['focus'] ?? null;
    $people = [];
    foreach ($w['counted'] as $i => $p) $people[$w['g']['areas'][$i]['name'] . '|' . $w['g']['areas'][$i]['city']] = $p;
    $name = fn(array $s) => $s['name'] . ($page->city ? '' : " ({$s['city']})");
    $out = $page->answer(['found' => $best['spent']]);   // for "how much would that cost"
    $fresh = array_values(array_filter($sites, fn($s) => $s['new']));
    usort($fresh, fn($a, $b) => ($people[$b['name'] . '|' . $b['city']] ?? 0) <=> ($people[$a['name'] . '|' . $a['city']] ?? 0));
    $fast = $fresh[0]['name'] ?? null;
    $mix  = implode(' and ', array_filter([$new ? aiCount($new, 'new station') : '', $old ? aiCount($old, 'bigger station') : '']));
    $out['reply'] = (isset($q['ports']) ? "With **{$best['spent']} new ports** in $page->where, I recommend" : ($focus === 'enough' ? "To ease crowding in $page->where, I recommend" : "For $page->where, I recommend") . " **adding {$best['spent']} ports**:") . " $mix. "
        . "That takes residents with a charger $page->within from {$page->pct($best['start']['near'])} to **{$page->pct($best['end']['near'])}**, and those with enough ports from {$page->pct($best['start']['enough'])} to **{$page->pct($best['end']['enough'])}**.\n\n"
        . ($next !== null ? "**Why {$best['spent']}?** It is the efficient point. The last $lot ports still raise the score by " . number_format($last, 1) . " points out of 100, but the next $lot would add " . ($next < .05 ? 'nothing' : 'only ' . number_format($next, 1)) . ".\n\n" : '')
        . "**Recommended specification**\n"
        . '• **Build first:** ' . aiAnd(array_map($name, array_slice($sites, 0, 3))) . "\n"
        . "• **Size:** {$page->size} ports at a time, in the order below\n"
        . '• **Charger type:** AC 22 kW at malls, offices and homes' . ($fast ? ", and DC 60 kW on a main road in $fast, which has the most people of the new sites" : '') . "\n"
        . '• **Cost:** roughly ' . aiPeso(aiBuildCost($new, $best['spent'])) . ' if all are AC, or ' . aiPeso(aiBuildCost($new, $best['spent'], 'dc')) . " if all are DC, before land\n\n"
        . ($best['end']['enough'] < .5 ? "**What it does not solve.** Many people would still share too few ports. Add more once these are in use.\n\n" : '')
        . $real . "**How sure is this?** Population is the 2020 census. Distances are straight lines from the middle of each area, and costs are placeholders. Check parking, power and flooding at each site.";
    foreach ($sites as $i => $s) {
        $p = $people[$s['name'] . '|' . $s['city']] ?? null;
        $out['rows'][] = ['title' => ($i + 1) . '. ' . $s['name'] . ', ' . $s['city'], 'sub' => ucfirst(aiSiteWork($s)) . ($s['new'] && $p ? " · {$page->n($p)} residents" : '')];
    }
    $out['chips'] = [$map, $page->city ? "Make a 5 year plan for $page->city" : 'Make a 5 year plan for Pasig', $page->city ? "What are the problems in $page->city?" : 'What are the problems in Pasig?', 'How much does a station cost?', 'What should a new station have?'];
    return $out;
}

// The same plan in stages, then growth with the number of EVs.
function aiAnswerPhases(array $q, AiPlanPage $page): array {
    ['world' => $w, 'weight' => $weight, 'plan' => $best, 'map' => $map, 'real' => $real] = aiGoalPlan($q, $page);
    $sites = $best['sites']; [$new] = aiPlanMix($best);
    $name = fn(array $s) => $s['name'] . ($page->city ? '' : " ({$s['city']})");
    $out = $page->answer(['found' => $best['spent']]);   // for "how much would that cost"
    $years = max(3, min(20, (int)($q['years'] ?? 5))); $after = aiPlanProgress($w, $best);
    // The first stage ends where half of the improvement has been made.
    $score = fn($m) => planSimScore($m, $weight); $half = ($score($best['start']) + $score($best['end'])) / 2; $cut = count($sites);
    foreach ($after as $i => $m) if ($score($m) >= $half) { $cut = $i + 1; break; }
    $cut  = min($cut, max(1, count($sites) - 1)); $mid = max(2, (int)ceil($years / 2));
    $have = (int)dbOne('SELECT COALESCE(SUM(total_ports),0) AS p FROM stations WHERE city IN (' . ($page->city ? '?' : '?,?') . ')', $page->city ? [$page->city] : aiPlanCities())['p'];
    $evs  = array_sum($w['counted']) * aiAssume('ev_rate') / 100 * pow(1 + aiAssume('growth') / 100, $years); $want = (int)ceil($evs / aiAssume('ev_port'));
    $sum  = fn(array $x) => array_sum(array_column($x, 'added')); $one = array_slice($sites, 0, $cut); $two = array_slice($sites, $cut);
    $out['reply'] = "**{$years}-year EV charging plan for $page->where**\n\n"
        . "**Today.** {$page->pct($best['start']['near'])} of residents have a charger $page->within.\n\n"
        . "**Year 1: reach the most people.** Add {$sum($one)} ports at " . aiAnd(array_map($name, $one)) . ". That brings a charger nearby to {$page->pct($after[$cut - 1]['near'])} of residents.\n\n"
        . ($two ? "**Years 2" . ($mid > 2 ? " to $mid" : '') . ": fill the remaining gaps.** Add {$sum($two)} ports at " . aiAnd(array_map($name, $two)) . ". That reaches {$page->pct($best['end']['near'])}, and {$page->pct($best['end']['enough'])} have enough ports.\n\n" : '')
        . '**Years ' . ($mid + 1) . ($mid + 1 < $years ? " to $years" : '') . ": grow with demand.** By then I estimate {$page->n(round($evs, -2))} EVs, which need about {$page->n(round($want, $want > 100 ? -1 : 0))} public ports. $page->where would have " . ($have + $best['spent']) . ', so '
        . ($want > $have + $best['spent'] ? 'plan for about ' . $page->n(round($want - $have - $best['spent'], $want > 100 ? -1 : 0)) . ' more where bookings are highest.' : 'add more only where bookings show it is needed.') . "\n\n"
        . $real . '**Cost of the first two stages.** Roughly ' . aiPeso(aiBuildCost($new, $best['spent'])) . ' with AC ports, before land.' . "\n\n" . aiAssumed(['ev_rate', 'growth', 'ev_port', 'ac_cost', 'site_cost']);
    foreach ($sites as $i => $s) $out['rows'][] = ['title' => ($i + 1) . '. ' . $s['name'] . ', ' . $s['city'], 'sub' => ($i < $cut ? 'Year 1' : 'Years 2' . ($mid > 2 ? " to $mid" : '')) . ' · ' . aiSiteWork($s) . " · {$page->pct($after[$i]['near'])} of residents covered after this"];
    $out['chips'] = [$map, 'How sure is this?', 'What assumptions are you using?', 'What do we do after choosing a plan?'];
    return $out;
}

// How things stand today, and what would help most.
function aiAnswerDiagnosis(array $q, AiPlanPage $page): array {
    $areas = planAreas($page->city, $page->radius); $t = planTotals($areas);
    $gaps = array_values(array_filter($areas, fn($a) => $a['status'] === 'gap')); usort($gaps, fn($a, $b) => $b['population'] <=> $a['population']);
    $busy = array_values(array_filter($areas, fn($a) => $a['people_per_port'])); usort($busy, fn($a, $b) => $b['people_per_port'] <=> $a['people_per_port']);
    $near = $t['reach_pct']; $ok = $t['population'] ? 100 * ($t['population'] - $t['gap_pop'] - $t['thin_pop']) / $t['population'] : 0;
    $say  = $near >= 90 && $ok >= 75 ? 'works well' : ($near >= 70 ? 'is fair, but uneven' : 'is not efficient yet');
    $out = $page->answer();
    $out['reply'] = "**EV charging in $page->where $say.** {$near}% of {$page->n($t['population'])} residents have a charger $page->within, and " . round($ok, 1) . "% have enough ports.\n\n**Main problems**\n";
    $bits = [];
    if ($gaps) $bits[] = "• **No charger nearby:** {$page->n($t['gap_pop'])} people in " . aiCount(count($gaps), 'area') . '. The largest ' . (count($gaps) > 1 ? 'are ' : 'is ') . aiAnd(array_map(fn($a) => "{$a['name']} ({$page->n($a['population'])})", array_slice($gaps, 0, 3)));
    if ($t['thin_pop']) $bits[] = "• **Too few ports:** {$page->n($t['thin_pop'])} people can reach a charger, but share it with too many others";
    if (count($busy) > 1) {
        $a = $busy[0]; $b = end($busy);
        if ($a['people_per_port'] > 2 * $b['people_per_port']) $bits[] = "• **Ports in the wrong places:** about {$page->n($a['people_per_port'])} people share each port near {$a['name']}, but only {$page->n($b['people_per_port'])} near {$b['name']}";
    }
    $out['reply'] .= ($bits ? implode("\n", $bits) : '• None that the planner can see') . "\n\n**What would help most:** " . ($gaps ? "a first station in {$gaps[0]['name']}" . (isset($gaps[1]) ? ", then {$gaps[1]['name']}" : '') . '.' : 'more ports where the most people share them.')
        . "\n\nThis covers where chargers are and how many people live near them. STARQE does not record waiting times or how often each port is used.";
    $out['chips'] = [$page->open('See it on the map'), $page->city ? "What is the best plan for $page->city?" : 'What is the best plan for Pasig?', 'Which areas have no charger?', $page->city === 'Pasig' ? 'What are the problems in Manila?' : 'What are the problems in Pasig?'];
    return $out;
}

// What a new station should have.
function aiAnswerStationSpec(array $q, AiPlanPage $page): array {
    $has = dbAll('SELECT charging_type, COUNT(*) AS n, AVG(power_capacity) AS kw, AVG(total_ports) AS ports FROM stations' . ($page->city ? ' WHERE city=?' : '') . ' GROUP BY charging_type ORDER BY n DESC', $page->city ? [$page->city] : []);
    $now = implode(', ', array_map(fn($r) => "{$r['n']} {$r['charging_type']} (about " . round($r['kw']) . ' kW)', $has));
    $w   = planSimWorld($page->city, $page->radius); $need = [];
    foreach (planAreas($page->city, $page->radius) as $a) if ($a['status'] !== 'ok' && ($i = aiPlannerIndex($w, (int)$a['barangay_id'])) !== null) $need[$a['name']] = planSimPortsNeeded($w, $i);
    arsort($need); $big = array_slice($need, 0, 3, true); $mid = array_values($need)[intdiv(count($need), 2)] ?? 2; $mid = max(2, $mid);
    $for = $page->city ? " for {$page->city}" : '';
    $out = $page->answer();
    $out['reply'] = "For a typical new station" . ($page->city ? " in $page->city" : '') . ", I recommend **2 to 4 AC ports of 22 kW**. Use **DC fast chargers of 60 kW** where drivers stop only briefly.\n\n"
        . "• **Ports:** start with 2, and leave wiring for more." . ($need ? " Half of the areas short of ports$for need $mid or fewer. The largest need far more: " . aiAnd(array_map(fn($k, $v) => "$k ($v)", array_keys($big), $big)) . '. Split those over several sites.' : '') . "\n"
        . "• **AC, 22 kW, Type 2:** for malls, offices, homes and parking buildings, where cars stay 2 hours or more\n"
        . "• **DC, 60 kW, CCS2:** for main roads, gas stations and fleets. It adds roughly 150 km in 30 minutes\n"
        . "• **Power supply:** about 44 kW for two AC ports, or 120 kW for two DC ports, which often needs a new transformer\n"
        . "• **Site:** one parking slot per port, a roof, lights, a height above flood level, and one slot wide enough for a wheelchair\n\n"
        . "**Today$for:** $now.\n\n"
        . 'The port numbers come from STARQE\'s figures. The power, connector and site advice is general guidance, so confirm it with an electrical engineer and the power company.';
    $out['chips'] = ['How much does a station cost?', 'Is AC or DC better for us to build?', $page->city ? "What is the best plan for $page->city?" : 'Where should we build next?', 'What should we check before building?'];
    return $out;
}

// Settings for the Urban Planner page.
function aiAnswerSettings(array $q, AiPlanPage $page): array {
    ['weight' => $weight, 'plan' => $best, 'next' => $next, 'lot' => $lot] = aiGoalPlan($q, $page);
    $out = $page->answer(['found' => $best['spent']]);   // for "how much would that cost"
    $out['reply'] = "For $page->where, set the Urban Planner to:\n\n"
        . "• **Distance that counts as nearby:** 1 km, a 12 to 15 minute walk. Use 2 km if most people will drive there\n"
        . "• **New ports:** {$best['spent']}. " . ($next !== null ? "Up to there, every $lot ports raise the score by " . AI_WORTHWHILE . " points or more. The next $lot add only " . number_format($next, 1) : 'Every lot up to there is still worth adding') . "\n"
        . "• **Ports per station:** 2, the usual size today. Use 4 for large areas\n"
        . "• **What matters more:** 25%, which favours reaching people first. Move it toward 75% when crowding is the bigger problem\n\n"
        . "With these, the best plan is **{$best['name']}**, which scores " . number_format($best['score'], 1) . ' of 100.';
    $out['chips'] = [$page->open('Open with these settings', ['ports' => $best['spent'], 'size' => $page->size, 'weight' => (int)round($weight * 100)], 'compare'), $page->city ? "What is the best plan for $page->city?" : 'What is the best plan for Pasig?', 'What does the score mean?', 'How sure is this?'];
    return $out;
}
