<?php
// ── Urban Planner questions ─────────────────────────────────
//
// The questions an administrator asks while planning: which plan is best, what
// one change would do, how many ports an area needs, and rough demand, cost
// and payback. The ratings come from includes/siting.php and the plans from
// includes/plansim.php, so the chat agrees with the page.
//
// STARQE holds no costs and no count of electric vehicles. Answers about those
// rest on AI_ASSUME, and every one of them says so and names what it assumed.

require_once __DIR__ . '/plansim.php';

const AI_PLANNER_KINDS = ['race', 'add', 'close', 'resize', 'critical', 'needs', 'people', 'ranks', 'radius', 'demand', 'cost', 'budget', 'payback', 'chargers', 'ratio', 'crowd', 'brief', 'assume',
    'strategy', 'phases', 'diagnose', 'spec', 'settings'];

// Change a figure here and every answer that uses it follows. `from` is what
// it rests on: a source, or that it is only a placeholder.
const AI_ASSUME = [
    'ev_rate'    => ['value' => 0.2,       'say' => '2 electric vehicles for every 1,000 residents today', 'from' => 'a guess. News reports put the country at about 42,000 in late 2025, or 0.4 per 1,000 people, and most are in big cities'],
    'growth'     => ['value' => 30,        'say' => 'the number of EVs grows 30% a year',                  'from' => 'a guess'],
    'kwh_day'    => ['value' => 5,         'say' => 'each EV uses 5 kWh a day',                            'from' => 'about 30 km of driving at 17 kWh per 100 km'],
    'public'     => ['value' => 40,        'say' => '40% of that is charged at public stations',           'from' => 'a guess. The rest is charged at home or work'],
    'ev_port'    => ['value' => 10,        'say' => '10 EVs for each public port',                         'from' => 'the ratio the European Union once recommended, as reported by the IEA. There is no single right number'],
    'use'        => ['value' => 15,        'say' => 'a port is charging 15% of the day, about 3.6 hours',  'from' => 'a guess'],
    'ac_kw'      => ['value' => 7,         'say' => 'an AC port delivers 7 kW on average',                 'from' => 'many cars cannot take more on AC'],
    'dc_kw'      => ['value' => 40,        'say' => 'a DC port delivers 40 kW on average',                 'from' => 'charging slows as the battery fills'],
    'ac_cost'    => ['value' => 250000,    'say' => 'an AC port costs ₱250,000 installed',                 'from' => 'a placeholder. Replace it with a supplier quote'],
    'dc_cost'    => ['value' => 1800000,   'say' => 'a DC fast port costs ₱1,800,000 installed',           'from' => 'a placeholder. Replace it with a supplier quote'],
    'site_cost'  => ['value' => 500000,    'say' => 'each new site costs ₱500,000 for wiring, groundwork and permits', 'from' => 'a placeholder. Land, rent and a new transformer are not in it'],
    'power_cost' => ['value' => 12,        'say' => 'electricity costs the operator ₱12 per kWh',          'from' => 'a guess. Check your own electricity bill'],
    'upkeep'     => ['value' => 5,         'say' => 'upkeep each year is 5% of what was spent',            'from' => 'a guess'],
    'spread'     => ['value' => 30,        'say' => 'real costs could be 30% lower or higher',             'from' => 'a margin for quotes that differ'],
];

function aiAssume(string $k): float { return (float)AI_ASSUME[$k]['value']; }

// "Assumed: …", with anything the person gave replaced by their own figure.
function aiAssumed(array $keys, array $own = []): string {
    $say = array_merge(array_values($own), array_map(fn($k) => AI_ASSUME[$k]['say'], array_values(array_diff($keys, array_keys($own)))));
    return '**Assumed, not measured:** ' . implode('; ', $say) . '.';
}

function aiPeso(float $v): string {
    return $v >= 1e6 ? '₱' . rtrim(rtrim(number_format($v / 1e6, $v >= 1e8 ? 0 : 1), '0'), '.') . ' million' : '₱' . number_format($v);
}
function aiPesoRange(float $v): string {
    $s = aiAssume('spread') / 100;
    return '**' . aiPeso($v) . '** (from ' . aiPeso($v * (1 - $s)) . ' to ' . aiPeso($v * (1 + $s)) . ')';
}

// ── Recognising the question ────────────────────────────────

// Settings said in the message, beyond those aiPlanNumbers() reads.
function aiPlannerNumbers(string $raw, string $norm): array {
    $t = strtr(mb_strtolower($raw), ['one ' => '1 ', 'two ' => '2 ', 'three ' => '3 ', 'four ' => '4 ', 'five ' => '5 ', 'six ' => '6 ', 'eight ' => '8 ', 'ten ' => '10 ', 'twenty ' => '20 ']);
    $o = [];
    if (preg_match('/(\d(?:\.\d+)?)\s?M\b/', $raw)) $t = preg_replace('/(\d(?:\.\d+)?)\s?m\b/', '$1 million', $t, 1);   // "20M" is money, "500 m" is not
    // "4 ports each", "with 4 ports per station" is a size; other ports are a total.
    if (preg_match('/(\d{1,3})\s*(?:new |more |extra )?ports?\s+(?:each|per (?:station|site)|at each|in each|every station)/', $t, $m)) { $o['size'] = (int)$m[1]; $t = str_replace($m[0], ' ', $t); }
    if (preg_match('/(\d{1,3})\s*-?\s*(?:\w+\s+)?(?:ports?|plugs?)\b/', $t, $m)) $o['ports'] = (int)$m[1];
    if (preg_match('/(?:₱|php|p(?=\d))\s*(\d[\d,]*(?:\.\d+)?)\s*(k|m|million|thousand|b|billion)?\b(?!\s*(?:per|\/|a)\s*kwh)|(\d[\d,]*(?:\.\d+)?)\s*(k|million|thousand|billion|m(?= (?:peso|budget)))\s*(?:pesos?|php)?\b/u', $t, $m)) {
        $v = (float)str_replace(',', '', $m[1] !== '' ? $m[1] : $m[3]);
        $u = $m[2] ?? ''; if ($m[1] === '') $u = $m[4] ?? '';
        $v *= ['k' => 1e3, 'thousand' => 1e3, 'm' => 1e6, 'million' => 1e6, 'b' => 1e9, 'billion' => 1e9][$u] ?? 1;
        if ($v >= 1000) $o['budget'] = $v;
    }
    if (preg_match('/(\d+(?:\.\d+)?)\s*(?:pesos?|php)?\s*(?:per|\/|a)\s*kwh/', $t, $m)) $o['price'] = (float)$m[1];
    if (preg_match('/(\d+(?:\.\d+)?)\s*(?:%|percent)/', $t, $m)) {
        if (preg_match('/\b(own|owns|owned|have an|has an|drive|evs?|electric)\b/', $norm) && !preg_match('/\b(cover|reach|served?)\b/', $norm)) $o['ev_rate'] = (float)$m[1];
        elseif (preg_match('/\b(use|used|utili[sz]ation|busy|occupied|occupancy)\b/', $norm)) $o['use'] = (float)$m[1];
    }
    if (preg_match('/\b(\d+(?:\.\d+)?)\s+(?:evs?|electric (?:vehicles|cars)) (?:per|for every|in every|out of) (?:1000|1,000|thousand)/', str_replace('1,000', '1000', $t), $m)) $o['ev_rate'] = $m[1] / 10;
    if (preg_match('/\b(\d{1,2})\s*(?:years?|yrs?|taon)\b/', $t, $m)) $o['years'] = (int)$m[1];
    elseif (preg_match('/\b(?:by|in|until|for|pagdating ng) (20[2-5]\d)\b/', $t, $m)) $o['years'] = max(0, (int)$m[1] - (int)date('Y'));
    elseif (preg_match('/\bnext year\b/', $norm)) $o['years'] = 1;
    if (preg_match('/\b(dc|fast)\b/', $norm) && !preg_match('/\b(ac|slow)\b/', $norm)) $o['type'] = 'dc';
    elseif (preg_match('/\b(ac|slow)\b/', $norm) && !preg_match('/\b(dc|fast)\b/', $norm)) $o['type'] = 'ac';
    return aiPlannerLimits($o);
}

// Everything from a message or the browser is held to these.
function aiPlannerLimits(array $p): array {
    $o = [];
    foreach (['ports' => [1, 255], 'found' => [1, 255], 'size' => [1, 20], 'years' => [0, 20], 'station_id' => [1, 4294967295]] as $k => [$min, $max]) {
        if (is_numeric($p[$k] ?? null)) $o[$k] = (int)max($min, min($max, $p[$k]));
    }
    foreach (['budget' => [1000, 1e11], 'price' => [1, 200], 'ev_rate' => [0.001, 100], 'use' => [1, 100]] as $k => [$min, $max]) {
        if (is_numeric($p[$k] ?? null)) $o[$k] = (float)max($min, min($max, $p[$k]));
    }
    if (in_array($p['type'] ?? '', ['ac', 'dc'], true)) $o['type'] = $p['type'];
    if (in_array($p['focus'] ?? '', ['near', 'enough'], true)) $o['focus'] = $p['focus'];
    if (!empty($p['best'])) $o['best'] = 1;   // price the best plan itself
    if (in_array($p['order'] ?? '', ['most', 'least', 'dense', 'big', 'all', 'cheap'], true)) $o['order'] = $p['order'];
    return $o;
}

// Every area named in the message. aiAreaMatch() keeps only the longest name,
// so each one found is taken out before looking again.
function aiAreasNamed(string $norm, ?string $city): array {
    $all = [];
    for ($i = 0; $i < 5 && ($hit = aiAreaMatch($norm, $city)); $i++) {
        $all = array_merge($all, $hit);
        foreach ($hit as $id) {
            $n = aiAreaForms()[$id]['forms'][0];
            $norm = trim(preg_replace('/\s+/', ' ', str_replace([$n, 'sta ' . preg_replace('/^santa /', '', $n), 'pasig centro', 'poblacion'], ' ', $norm)));
        }
    }
    return array_slice(array_values(array_unique($all)), 0, 5);
}

// Help articles for questions about the page itself. First match wins.
const AI_PLANNER_RULES = [
    ['planner_urban',      '/^(what|ano)( is| ba| ang| does| means?)*( the)? (meaning of )?urban planning( mean| means)?$|\burban planning\b.*\b(help|helps|benefit|benefits|important|importance|matter|purpose)\b|\b(importance|purpose|role|benefits) of urban planning\b/'],
    ['planner_good_city',  '/\bwhat makes\b.*\b(city|network|area)\b|\b(ev|charging)\b.*\b(efficiency|efficient)\b.*\b(mean|measured|defined|definition)\b|\bwhat (is|does) (an )?efficien\w+\b/'],
    ['planner_risks',      '/\b(risks?|downsides?|disadvantages?|what (could|can) go wrong|cons)\b.*\b(plans?|planner|building|stations?|expansion)\b/'],
    ['planner_next',       '/\b(after|once)\b.*\b(choos\w+|pick\w*|select\w*|approv\w+|have|finish\w*|ang)\b.*\b(plans?|sites?|plano)\b|\bnext steps?\b|\b(carry out|implement|execute) (the|our|a|this) plan\b/'],
    ['siting_stakeholders', '/\bwho\b.*\b(decides?|approves?|signs? off|should (review|decide|approve|be involved))\b.*\b(sites?|locations?|plans?|stations?)\b/'],
    ['planner_edit_data',  '/\b(change|update|edit|import|upload|correct|replace|fix)\b.*\b(population|planner data|planning data|planner figures)\b/'],
    ['planner_fleet',      '/\b(taxis?|jeepneys?|e ?-?jeeps?|tricycles?|e ?-?trikes?|buses|fleets?|delivery|grab|tnvs)\b.*\b(demand|charging|chargers?|planner|planning|plans?|ports?)\b|\b(planner|planning|plans?)\b.*\b(taxis?|jeepneys?|tricycles?|buses|fleets?)\b/'],
    ['planner_peak',       '/\bpeak (hours?|times?|demand|load|charging)\b/'],
    ['planner_solar',      '/\b(solar|renewable)\b/'],
    ['planner_benefits',   '/\b(carbon|emissions?|co2|environmental|environment|pollution|air quality)\b/'],
    ['planner_not_tracked', '/\b(land (price|cost|value)s?|lot price|rent|rental|insurance|jobs|taxes)\b/'],
    ['planner_price',      '/\b(what|how much|price|rate)\b.*\b(should|dapat) (we|our|i|the) ?(charge|price|set|rate|be|new)?\b.*\b(per kwh|price|rate|charging rate)\b|\bprice should (we|i)\b|\b(set|decide) (the|our|a) (price|rate)\b/'],
    ['siting_error',       '/\b(planner|planning page)\b.*\b(not (loading|working|opening)|blank|broken|stuck|crash\w*|error|won t|doesn t load)\b/'],
    ['planner_limits',     '/\b(planner|planning|plans?)\b.*\b(not know|ignores?|leaves? out|missing|limitations?|limits|weakness\w*|blind spots?|cannot do|can t do)\b|\b(limitations?|limits|weakness\w*) of (the |our |your |this )?(urban |best )?(planner|plans?|planning)\b/'],
    ['planner_inputs',     '/^(?!.*\b(accura\w*|correct|reliable|recommended)\b).*(?:\b(data|information|inputs?|sources?|bookings)\b.*\b(planner|planning)\b(?!.*\bstation\b)|\b(planner|planning)\b.*\b(use|uses|need|needs|get|gets|based on|gamit)\b.*\b(data|information|inputs?|bookings|sources?)\b)/'],
    ['coverage_road_network', '/\b(planner|planning|plans?)\b.*\b(traffic|roads?|travel time|driving distance)\b/'],
    ['siting_factor_income', '/\b(planner|planning|plans?)\b.*\b(income|salary|wealth)\b/'],
    ['planner_phone',      '/\b(planner|planning)\b.*\b(phone|mobile|cellphone|tablet)\b/'],
    ['coverage_open',      '/^(where|saan)( is| are| can i find| do i find| makikita| nasaan)?( the| ang)? (urban )?planner( page| tab)?$/'],
    ['planner_nothing',    '/\b(we|happens|if|kung|cost of)\b.*\b(do|did|build|built|doing|add) nothing\b|\b(what (if|happens)|paano kung)\b.*\b(don t|do not|never|not|hindi) (build|add|expand|magtayo)\b/'],
    ['planner_time',       '/\b(how long|how many (months|weeks|days)|gaano katagal)\b.*\b(build|install|construct|put up|finish|set up|magtayo|construction)\b/'],
    ['planner_funding',    '/\b(who (pays|will pay|funds?|should pay)|financ\w+|fund (a|the|new|our|charging)|subsid\w+|investors?)\b.*\b(stations?|chargers?|charging|expansion)\b/'],
    ['coverage_radius_choose', '/\bhow far is (too far|ok|okay|reasonable|fair|acceptable)\b|\b(walking distance|how far (will|would|do) people (walk|drive|travel))\b|\b(is|are) \d+( \d+)? (km|m|meters|kilometers) (a )?(good|ok|okay|reasonable|right|enough|too (far|short|much))\b|\b(what|which|best|right) (distance|radius|range) (should|do|is best|to use|is right|makes sense)\b/'],
    ['planner_saved',      '/\b(save|saved|keep|kept|stored?|lose|lost|disappear)\b.*\b(my|the|a|this) plan\b|\bmy plan\b.*\b(disappear\w*|gone|missing|lost|vanished|nawala)\b|\bwhere is my plan\b/'],
    ['planner_share',      '/\bplan\b.*\be ?-?mail(ed)?\b|\b(share|send|bookmark|e ?-?mail(ed)?|emailed|give)\b.*\b(plan|planner|scenario)\b/'],
    ['planner_export',     '/\b(export|download|print|csv|save as)\b.*\b(plans?|planner|ratings|area ratings)\b/'],
    ['planner_undo',       '/\b(undo|reset|clear|delete|remove|start over)\b.*\b(plan|planner|trial)\b/'],
    ['planner_never',      '/\b(rule[sd]? out|never build|exclude|ban|block|allow) (an? |the |this |some )?(areas?|barangays?|building|build|places?)\b|\bnever build\b/'],
    ['planner_add_real',   '/\badd for real\b|\b(turn|make|convert)\b.*\bplan\b.*\b(real|station)|\bdoes (my plan|the planner) (change|affect|edit)\b.*\b(real|stations?)\b/'],
    ['planner_my_plan',    '/\bmy plan\b.*\b(tab|do|for|mean|work|works|is)\b|\b(how|paano)\b.*\b(my|own) plan\b|\b(move|drag|close|resize|change|add|edit|try)\b.*\b(in|on|with|using) (the |my )?(urban )?(planner|plan)\b/'],
    ['planner_sure',       '/\b(simulate|simulation|monte carlo)\b|\bhow sure\b|\b(how|is|are) (reliable|robust|certain|confident|trustworthy)\b.*\b(plans?|planner|results?|recommendations?)\b|\b(plans?|planner|results?|recommendations?)\b.*\b(reliable|robust|trustworthy|be trusted)\b|\b(if|when) (the |my |our |these |those )?(population )?(figures|population|data|numbers|estimates) (are|is|were|turn out) (wrong|off|not right|inaccurate)\b|\bcan (i|we) trust\b.*\b(plans?|planner|recommendations?)\b/'],
    ['planner_strong',     '/\bstrong sites?\b|\bsites that stay\b|\bchosen in\b/'],
    ['planner_score',      '/\bscores?\b.*\b(go|goes|going|drops?|down|up|low|lower|high|higher|improve|raise|increase)\b|\b(plan|planner)\b.*\bscores?\b|\bscores?\b.*\b(plan|plans|planner|mean|calculated|computed|work)\b|\bwhat is a good score\b/'],
    ['planner_weight',     '/\bslider\b|\b(weight|slider|what matters more)\b.*\b(plan|planner|for|do|does|mean|set|use)\b|\bwhat matters more\b/'],
    ['planner_reach',      '/\b(more|bigger) (ports|stations)\b.*\b(reach|range|farther|further)\b|\b(range|reach)\b.*\b(ports|square root|change|changes|grow|grows)\b/'],
    ['planner_need_how',   '/\bports? needed\b.*\b(calculated|computed|worked out|mean|come from|decided)\b|\bhow (is|are|do you|does).*\bports? (needed|an area needs)\b/'],
    ['planner_plans',      '/\b(what are|explain|describe|difference between|tell me about)\b.*\b(five|5|different|compared)? ?plans\b(?!.*\bports\b)/'],
    ['planner_tabs',       '/\btabs?\b.*\b(planner|plan)\b|\b(planner|plan)\b.*\btabs?\b/'],
    ['planner_first',      '/\b(what|where|how) (should|do|to|can) (i )?(do first|start|begin)\b.*\b(planner|planning)\b|\b(guide me|tutorial|walk me through|how do i use|how to use|paano gamitin|steps (to|for) (use|using|plan|planning))\b.*\b(planner|planning)\b/'],
    ['planner_overview',   '/^(explain|describe|tell me about|what does|what can|what is) (me )?(the |this )?(urban )?planner( page| tab)?( do| for| about)?$|^ano( ba)? (ang |yung )?(urban )?planner$|\bwhat is this (urban )?planner\b/'],
    ['planner_colors',     '/\b(red|amber|orange|yellow|green) (rating|areas?|circles?|dots?|ones?)\b|\b(colou?rs?|circles?|red|amber|orange|yellow|green|legend|rings?|dashed)\b.*\b(planner|planning map|areas?)\b|\b(planner|planning map)\b.*\b(colou?rs?|circles?|legend|rings?)\b|\bdashed (circle|outline|line|ring)\b/'],
    ['planner_census',     '/\b(census|psa|official)\b.*\b(population|figures?|numbers?)\b|\bpopulation\b.*\b(census|psa|official|real|correct|lower|low|differ|different)\b/'],
    ['planner_cities',     '/\b(why|can|does|will|could)\b.*\bplanner\b.*\b(cover|include|rate|other cities|only|add|makati|quezon|taguig|pasay|mandaluyong)\b|\b(add|new) (a |another )?city (to|in) the planner\b/'],
    ['planner_evida',      '/\bevida (law|act)\b|\b(what is|what does|comply|require\w*|under|ano ang|explain)\b.*\bevida\b(?! charging)|\b(ra|republic act) ?11697\b|\b(law|laws|legal|batas|regulations?|required by law|mandate)\b.*\b(ev|evs|charging|chargers?|parking|stations?)\b|\b(ev|charging|chargers?|parking|stations?)\b.*\b(law|laws|batas|regulations?)\b/'],
    ['planner_permits',    '/\b(permits?|accreditation|accredited|licen[cs]es?|clearances?|approvals?|requirements)\b.*\b(build|building|install|put|put up|construct|operate|charging stations?|ev stations?|chargers?)\b|\b(build|install|put up|operate)\b.*\b(permits?|requirements|accreditation)\b/'],
    ['planner_roadmap',    '/\bcrevi\b|\b(national|government|doe|country|philippines?)\b.*\b(targets?|roadmap|goals?|plans?)\b.*\b(ev|evs|charging|stations?|chargers?)\b|\b(ev|charging|stations?)\b.*\b(national|government|doe|philippine) (targets?|roadmap|goals?|plans?)\b/'],
    ['planner_flood',      '/\b(flood|floods|flooding|flood prone|baha|bahain|binabaha|earthquake|fault line|storm surge|typhoon|natural hazards?|hazard (maps?|zones?|areas?))\b/'],
    ['planner_site_check', '/^(?!.*\b(coverage|optimi[sz]er)\b).*(?:\b(check|inspect|look for|look at|verify|consider|checklist|visit|know|choose|decide|pick)\b.*\b(site|location|before building|before (we|i) build|building)\b|\bwhat makes a (good|great|bad) (site|location|spot)\b|\b(good|ideal) (site|location|spot) (for|characteristics)\b)/'],
    ['planner_host',       '/\b(malls?|gas stations?|gasoline stations?|parking lots?|condos?|schools?|hospitals?|terminals?|supermarkets?|public markets?|city hall)\b.*\b(put|build|place|install|good|better|best|host|partner|sites?)\b|\b(put|build|place|install|host|partner|location|site|spot|sites|locations)\b.*\b(at|in|near|with|beside) (a |the )?(malls?|gas stations?|gasoline stations?|parking lots?|condos?|schools?|hospitals?|terminals?|supermarkets?|public markets?)\b/'],
    ['planner_equity',     '/\b(equity|equitable|fair|fairness|fairly|low income|poor (areas|communities|people)|inequality)\b/'],
    ['planner_grid',       '/\b(grid(?! cell)|transformer|meralco|substation|power supply|brownouts?|blackouts?)\b/'],
    ['planner_private',    '/\b(drivers?|customers?|users?|everyone|guests?|who)\b.*\b(see|open|use|access)\b.*\b(planner|planning|my plan)\b/'],
    ['planner_maintenance', '/\b(planner|planning|ratings?|coverage)\b.*\b(maintenance|busy|offline|closed|full) (stations?|chargers?)?\b.*|\b(maintenance|busy|offline) stations?\b.*\b(planner|planning|coverage|count)\b/'],
    ['planner_optimal',    '/\b(is|are)\b.*\b(greedy|plans?|best plan)\b.*\b(optimal|perfect|best possible|really the best)\b/'],
    ['planner_tie',        '/\b(nearly level|same score|tied?|too close)\b.*\bplans?\b|\bplans?\b.*\b(nearly level|same score|tied?|too close)\b/'],
    ['planner_staging',    '/\b(phase|phases|phased|stages?|timeline|order of (building|construction)|build order|roll ?out)\b/'],
    ['planner_measure',    '/\b(measure|track|monitor|know|evaluate)\b.*\b(success|worked|working|impact|results?)\b.*\b(plan|stations?|expansion|building)\b/'],
];

// What a guest or driver is told is for administrators, rather than being
// answered with a list of stations.
const AI_PLANNER_ADMIN_TOPICS = ['race', 'add', 'resize', 'needs', 'demand', 'cost', 'budget', 'payback', 'sites', 'need', 'brief', 'assume',
    'strategy', 'phases', 'diagnose', 'spec', 'settings'];

// A planning question this file answers: ['op' => 'plan', …], ['kb' => intent],
// ['op' => 'admin_only'], or null.
function aiPlannerRoute(string $raw, string $norm, array $e, bool $isAdmin, array $prev = []): ?array {
    $has   = fn(string $w) => (bool)preg_match('/\b(' . $w . ')\b/u', $norm);
    $words = substr_count($norm, ' ') + 1;
    // Someone's own charging, bookings or records are not planning, and neither
    // is an emergency.
    if ($has('fire|sunog|smoke|sparks?|shock|emergency|injured|dashboard|legal advice|which report|monthly report|weekly report|can a report|report show|buttons?')) return null;
    if ($has('bookings?|book|booked|reserve|reservations?|cancel|my car|my ev|charge my|password|reports|history|logs?|favou?rites?|login|log in') && !$has('planner') || $has('map|mapa') && !$has('plans?|planner|planning')) return null;

    // The same words as a planner article, or as one of its other wordings.
    $same = dbOne("SELECT e.kb_id, e.module, e.intent, e.question, e.answer FROM kb_entries e LEFT JOIN kb_variants v ON v.kb_id=e.kb_id AND v.question=?
                    WHERE e.module='urban_planner' AND (v.kb_id IS NOT NULL OR LOWER(e.question)=?)" . ($isAdmin ? '' : ' AND e.admin_only=0') . ' LIMIT 1', [$norm, $norm . '?']);
    if ($same) return ['kb' => aiMapArticle($same, 1.0)];

    $build  = $has('build|building|install|installing|put up|construct|set up|setup|add|adding|expand|expansion|new stations?|new chargers?|new ports?|magpatayo|magtayo|maglagay|magpakabit|open a|opening a|invest|investing|investment|patayo|pagpapatayo')
            || ($has('put|place|open|start') && $has('stations?|chargers?|sites?'));
    $site   = $has('stations?|chargers?|charging|sites?|ports?|istasyon|evs?');
    $areaW  = $has('parts?|spots|communities|areas?|barangays?|districts?|places?|lugar|neighbou?rhoods?');
    $whatIf = $has('what if|what happens|what would|happen|happens|paano kung|kung|what will|effect|impact|simulate|suppose|if (we|i|you|it|they)|would (it|that|this|adding|closing)|how many people would');

    // ── Money, for anyone asking: a driver is told it is an admin topic ──
    $num = aiPlannerNumbers($raw, $norm);
    $kind = null;
    if ($has('upkeep|maintenance cost|cost to maintain|electric bill|running costs?|operating costs?|kikita|payback|pay back|pay for itself|pays for itself|break ?-?even|roi|return on investment|profitable|profitability|profits?|mabawi|bawi|kumita|kikitain|worth investing|recover|recoup|get (our|the|my) money back|make money|running a station|run a station|operate a station|cost to operate')
        || ($has('maintenance') && $has('cost|costs|how much|magkano'))
        || ($has('earn|earns|income|make money|revenue') && $has('new|would|could|expected|potential|projected|one station|a station') && $site)) $kind = 'payback';
    elseif (!$has('cost to charge|charging cost|kwh|full charge') || $build) {
        $money = $has('cost|costs|costing|price|prices|cheapest|budget|expensive|capex|expenses?|funds?|funding|magkano|how much|million|pesos?');
        if ($money && isset($num['budget']) && ($build || $site || $has('budget|buy|get|plans?'))) $kind = 'budget';
        elseif ($money && $has('cheapest|cost|costs|magkano|how much') && $has('per person|per resident|per head|for each person') && !$has('ports?')) { $kind = 'cost'; $num['best'] = 1; }
        elseif ($money && (isset($num['ports']) || preg_match('/\b\d+ (new |more |dc |ac |fast |ev |charging )*(stations?|chargers?|sites?)\b/', $norm)) && !$has('where|saan|which|available|free|near|nearest|find|kwh')) $kind = 'cost';
        elseif ($money && $has('cheapest|lowest cost|least expensive') && $has('cover|reach|serve')) { $kind = 'cost'; $num['all'] = 1; }
        elseif ($money && !$has('where|saan|which|how much (power|energy|electricity|coverage)') && ($build || $has('budget') || $has('cost of (an?|one|\d+) (new )?(dc |ac |fast |ev |charging )*(stations?|chargers?|ports?)|(stations?|chargers?|ports?) costs?|(how much|magkano)( is| are| for| ang| does)?( an?| the)? (\\d+|new)[ -](new |port |ports |dc |ac |fast |ev |charging )*(stations?|chargers?|ports?)|cost of the (best )?plan|plan costs?|cover')) && ($site || $has('plans?|cover|residents'))) $kind = 'cost';
    }
    if (!$kind && $has('budget') && $has('how much|magkano|need') && ($e['city'] ?? null)) { $kind = 'cost'; $num['all'] = 1; }
    $public = in_array($kind, ['payback', 'cost', 'budget'], true);
    // "How much would 5 stations cost" is building; "how much at 2 stations" is charging.
    $many = preg_match('/\b\d+ (new |more |dc |ac |fast |ev |charging )*(stations?|sites?|ports?) costs?\b/', $norm);
    if (!$isAdmin) {
        if ($public && ($build || $many || $kind !== 'cost')) return ['op' => 'admin_only'];
        if ($article = aiPlannerArticle($norm, false)) return $article;
        // Anything else only the planner could answer is an admin topic too.
        // Questions about using or finding a station are not.
        if ($has('free|available|bakante|vacant|near|nearest|nearby|closest|malapit|open now|reviews?|parking|slots?|account')) return null;
        $plan = aiPlannerRoute($raw, $norm, $e, true);
        return in_array($plan['plan']['kind'] ?? '', AI_PLANNER_ADMIN_TOPICS, true) ? ['op' => 'admin_only'] : null;
    }

    $city = in_array($e['city'] ?? '', aiPlanCities(), true) ? $e['city'] : null;
    $area = aiAreasNamed($norm, $city);
    $base = aiPlanNumbers(preg_replace('/\d(\.\d+)?\s?M\b/', ' ', $raw), $norm);
    // Misspelled units ("30 prots") are right only in the corrected text, which
    // has lost its decimal points, so only whole counts are taken from it.
    $num  += array_intersect_key(aiPlannerNumbers($norm, $norm), ['ports' => 1, 'size' => 1, 'years' => 1]);
    $base += array_intersect_key(aiPlanNumbers($norm, $norm), ['p' => 1]);
    // "A 4-port station" is one station.
    if (preg_match('/\b(\d{1,2})[ -]ports? (?:dc |ac |fast |new |ev |charging )*(?:station|charger|site)\b/', $norm, $m)) {
        $num = ['size' => (int)$m[1]] + $num; unset($num['ports']); $base['p'] = 1;
    }
    // A share of people who own an EV, or of the day in use, is not a coverage goal.
    if (isset($num['ev_rate']) || isset($num['use'])) unset($base['goal_pct']);
    if (!empty($num['all'])) { unset($num['all']); $base += ['goal_pct' => 100]; }
    $set  = $num + $base + array_filter(['city' => $city]);
    // "There" and "it", after an answer about one area.
    if (!$area && !$city && !empty($prev['plan']['areas']) && $has('it|there|that area|this area|that place|doon|dun|dito|yan')) $area = $prev['plan']['areas'];
    $go   = fn(string $k, array $more = []) => ['op' => 'plan', 'plan' => $more + ['kind' => $k] + $set];
    $rule = array_column(AI_PLANNER_RULES, 1, 0);
    $old  = $prev['plan'] ?? null;

    if (!$kind && !$area && ($base['goal_pct'] ?? 0) === 100 && $has('coverage') && $has('how|requirements?|required|need|needs|needed|achieve|reach|what|paano')) return $go('need');

    if (!$kind && count($area) === 1 && !$whatIf && !isset($num['ports']) && !isset($base['p']) && ($has('plans?|plano|strategy|improve|improving|recommend|recommendations?|specs?|specifications?|solutions?|approach|upgrade|develop|mapapabuti|optimi[sz]e|setup'))
        && !$has('planner|how sure|nearest|book|trip|compare|why|free|available')) return $go('strategy', ['areas' => $area]);

    // ── A goal instead of a number: "the best plan for Pasig to be efficient" ──
    if (!$kind && !$area && !(isset($num['ports']) && $has('which plan|plans')) && !isset($num['budget']) && !isset($base['goal_pct']) && !$has('compare|versus|vs|better than|risks?|cons|disadvantages?|downsides?') && !($has('cost') && !$has('cost (effective|efficient)')) && ($goal = aiStrategyKind($has, $norm, $city, $site))) {
        return $go($goal, array_filter(['focus' => aiStrategyFocus($has)]));
    }

    // ── "How about 30 ports", "for Manila", "if 5% own an EV" ──
    if ($old && !$kind && $words <= 9 && preg_match('/^(how about|what about|what if|and|only|just|now|in|within|for|with|at|use|try|if|assume|by|paano kung|\d|₱)/u', $norm) && !$has('add|close[sd]?|build|remove|shut|covered|coverage')) {
        $now = in_array($old['kind'], AI_PLANNER_KINDS, true);
        $new = $num + ($city ? ['city' => $city] : []) + array_intersect_key($base, ['radius' => 1, 'p' => 1, 'goal_pct' => 1]);
        if (isset($num['ports']) || !$now) unset($new['p']);
        if ($area && $now) {
            if (in_array($old['kind'], ['add', 'needs', 'people'], true)) return ['op' => 'plan', 'plan' => ['areas' => $area] + $new + $old];
        } elseif ($now && $new) {
            if ($city) unset($old['areas']);
            if (isset($new['ev_rate']) || isset($new['years'])) $new['kind'] = $old['kind'] === 'demand' ? 'demand' : (in_array($old['kind'], ['cost', 'budget', 'payback'], true) ? $old['kind'] : 'demand');
            return ['op' => 'plan', 'plan' => $new + $old];
        } elseif (!$now && !$area && isset($num['ports'])) {
            return ['op' => 'plan', 'plan' => ['kind' => 'race'] + $new + array_intersect_key($old, ['city' => 1, 'radius' => 1])];
        }
    }

    if (($has('assumptions?|assumed|pagpapalagay') && $has('what|which|your|list|show|the|ano|planner|planning|explain')) || $norm === 'assumptions') return $go('assume');
    if ($kind === 'cost' && isset($base['p']) && $has('where|saan')) $kind = null;
    // "How much would that cost", after a plan, a site list or a what-if.
    if ($old && $has('cost|costs|how much|magkano|price') && ($words <= 4 || $has('that|it|this|these|those|yan|iyan|yun|nun|them')) && !isset($num['ports']) && !isset($base['p'])
        && in_array($old['kind'], ['race', 'brief', 'strategy', 'phases', 'add', 'sites', 'need', 'area', 'needs'], true)) {
        $keep = array_intersect_key($old, ['city' => 1, 'radius' => 1, 'size' => 1, 'ports' => 1, 'p' => 1, 'goal_pct' => 1, 'focus' => 1]);
        if (isset($old['found'])) $keep['ports'] = $old['ports'] ?? $old['found'];
        if (in_array($old['kind'], ['race', 'brief', 'strategy', 'phases'], true) && empty($old['areas'])) $keep['best'] = 1;
        if ($old['kind'] === 'add') { $keep['size'] = min(20, $old['ports'] ?? 2); $keep['p'] = 1; unset($keep['ports']); }
        if (in_array($old['kind'], ['area', 'needs'], true)) $keep['p'] = 1;
        if ($old['kind'] === 'sites') $keep += ['p' => 5];
        if ($old['kind'] === 'need')  $keep += ['goal_pct' => 100];
        return ['op' => 'plan', 'plan' => ['kind' => 'cost'] + array_intersect_key($num, ['type' => 1]) + $keep];
    }
    if ($kind === 'cost' && $has('which|cheapest|compare') && $has('plans?')) return $go('race', ['order' => 'cheap']);
    if ($kind === 'cost' && $has('best plan|the plan|recommended plan') && !isset($base['p'])) return $go('cost', ['best' => 1]);
    if ($kind && !preg_match($rule['planner_not_tracked'], $norm)) return $go($kind);

    // These would otherwise read as demand, population or cost.
    foreach (['planner_urban', 'planner_good_city', 'planner_risks', 'planner_edit_data', 'planner_fleet', 'planner_peak', 'planner_solar', 'planner_not_tracked', 'planner_price'] as $i) {
        if (!$whatIf && preg_match($rule[$i], $norm)) return aiPlannerArticle($norm, true);
    }

    // ── What one change would do ──
    $named = aiStationMatch($norm);
    if (count($named) === 1 && !$has('where is|how far|directions?')) {
        $id = ['station_id' => $named[0]['station_id']];
        if ($has('close|closes|closed|closing|remove|removed|removing|shut|shuts|lose|loses|lost|without|goes down|gone|disappears?|stops?|fails?|bankrupt|nawala|wala na|broke|breaks|magsara|isara|mawala') && ($whatIf || $has('without|lose|effect|coverage|close|remove|closing|removing'))) return $go('close', $id);
        foreach (['doubled?|twice|doble' => 2, 'tripled?' => 3, 'halved?|half' => .5] as $w => $x) if ($has($w) && $has('ports?|size|capacity')) {
            $now = (int)dbOne('SELECT total_ports FROM stations WHERE station_id=?', [$id['station_id']])['total_ports'];
            return $go('resize', $id + ['ports' => max(1, (int)($now * $x)), 'more' => 0]);
        }
        if (isset($num['ports']) && ($build || $whatIf || $has('more ports|upgrade|bigger|gawing'))) return $go('resize', $id + ['more' => (int)$has('add|adding|more|extra|dagdag|dagdagan')]);
    }
    if ($area && $whatIf && isset($num['ports']) && !$has('evs?|own')) return $go('add', ['areas' => array_slice($area, 0, 1)]);
    if (!$named && !$area && $whatIf && $has('stations?|chargers?') && $has('close|closes|closed|shut|shuts|fail|fails|gone')) return $go('critical', ['order' => 'most']);
    if ($area && $whatIf && isset($base['p']) && $site) return $go('add', ['areas' => array_slice($area, 0, 1), 'ports' => min(255, $base['p'] * ($num['size'] ?? 2))]);
    if ($area && !$has('where|how do i|should|can|pwede') && preg_match('/^(put|build|place|try|magtayo|maglagay)\b/', $norm)) return $go('add', ['areas' => array_slice($area, 0, 1)]);
    if ($area && !$has('who') && $has('add|adding|build|building|put|install|place|open|new|magtayo|maglagay|magpatayo|maglalagay') && ($whatIf || isset($num['ports']) || $has('how many people'))) return $go('add', ['areas' => array_slice($area, 0, 1)]);
    if ($has('which|what|most|anong|alin') && $has('stations?|chargers?') && $has('most important|important|critical|essential|matters most|matter most|most impact|depends? on|rely on|relies on|biggest loss|hurt the most|pinakamahalaga|serves? the most people|most people (rely|depend)|can (we|i) (close|remove)|redundant|least important|not needed|unnecessary|overlap|overlaps|overlapping|too close|close together|duplicate coverage')) return $go('critical', ['order' => $has('least|redundant|overlap|overlaps|overlapping|too close|close together|close|remove|not needed|unnecessary') ? 'least' : 'most']);

    // ── Words on the page, and questions that are another answer's ──
    if (preg_match('/\b(meaning|definition) of (enough ports|too few ports|served|no charger nearby)\b/', $norm)) return $go('rating');
    if ($has('enough ports') && $has('how many people|percent|percentage|share|proportion') && !$has('plans?')) return $go('summary');
    if (preg_match('/\b(what|ano)\b.*\b(does|is|do|are|ibig sabihin|mean|means)\b.*\b(enough ports|too few ports|served|no charger nearby)\b/', $norm) && $has('mean|means|sabihin|what is')) return $go('rating');
    if (preg_match('/^(explain|what is|describe) (the |your |our )?(planner |planning |planners )?(method|algorithm)$/', $norm)) return $go('how');
    if ($has('simulate|simulation')) return aiPlannerArticle($norm, true);
    if ($has('where|saan') && $site && ($has('help|benefit|needed|useful') && $has('most|best') || isset($base['p']) && $build)) return $go('sites');
    if ($areaW && $has('next|unahin|uunahin|mauna|prioriti[sz]e first|come first') && !$has('plans?|cost')) return $go('sites');
    if ($has('how many|ilan|ilang') && $has('stations?|chargers?') && $has('kailangan|dapat')) return $go('need');
    if ($has('next best|best next') && $site || (isset($base['p']) && $areaW && $build)) return $go('sites');
    if ($has('can|could|possible|kaya') && $has('cover|reach|serve') && $has('everyone|everybody|all residents|whole city|lahat|100')) return $go('need');
    if ($has('which|what|best|better|first|more|need|needs|compare|prioriti[sz]e|focus') && (($has('manila') && $has('pasig') && $has('or|than|vs|versus|compare|between')) || $has('which city') && $has('prioriti[sz]e|focus|first|need|needs|worse|worst|behind')) && !$has('plans?')) {
        return ['op' => 'plan', 'plan' => ['kind' => 'cities'] + array_diff_key($set, ['city' => 1])];
    }
    if ($area && !$site && $has('tell me about|about|info|information|status of|okay|ok|how is|describe|profile|kumusta|details|situation')) return $go('area', ['areas' => $area]);
    if ($area && !$has('who') && $has('can|could|pwede|okay|should|maganda') && $build) return $go('area', ['areas' => $area]);
    if (preg_match('/\bwhere are we (weak|weakest|lacking|short|failing|missing)\b/', $norm)) return $go('gaps');
    if ($has('people|residents|tao') && $has('without|no access|lack|lacking|can t reach|cannot reach') && ($has('chargers?|charging|stations?|access'))) return $go('gaps');
    if ($area && !$has('how many|ilan|ilang') && $has('enough|sapat|too many|sobra|situation|how bad|how good|well served|served|overserved|need|needs|kailangan|deserve|deserves|lacking|kulang')) return $go('area', ['areas' => $area]);
    if ($areaW && $has('more') && $has('than (they|it) needs?|than needed|than necessary|than enough')) return $go('served');
    if ($areaW && $has('worst|urgent|priority|prioriti[sz]e|neglected|left behind|left out|lacking|weakest|weak|struggling|poor') && !$has('cost|plans?')) return $go('gaps');
    if ($area && $has('gaano kalayo') || $area && $has('how far') && $has('people|residents|they|nearest')) return $go('area', ['areas' => $area]);
    if (!$area && $whatIf && !$has('where|saan|which areas?') && $has('add|build|put|install|open|magtayo') && (isset($base['p']) || isset($num['ports']))) {
        $many = preg_match('/\b(\d{1,3}) (?:\w+ ){0,2}(?:stations?|chargers?|sites?)\b/', $norm, $m) ? (int)$m[1] : 0;
        return $go('race', $many ? ['ports' => min(255, $many * ($num['size'] ?? 2))] : []);
    }

    // ── Plans ──
    $mine = $has('my plan|own plan') && !$has('best|compare');
    if (!$mine && !$has('greedy|annealing|methods?|algorithms?|solvers?') && (
            ($has('plans?|plano|strategy|strategies') && $has('best|better|compare|which|rank|ranking|top|win|wins|winner|recommended|recommend|suggest|pinakamaganda|pinakamagandang|maganda|magandang|optimal|ideal|give me|make|create|show|gain|gains|benefit|benefits|follow|pinakamura|pinakamurang|cheapest'))
            && !$has('planner page|explain|download|export|save|share|what are')
         || ($has('existing|current|old|bigger|upgrade|upgrading') && $has('or|versus|vs|than|instead|better') && $has('new|build|building') && $site)
         || $has('cheapest plan|cheapest of the plans|(first|second|top|other) (and \w+ )?plans?')
         || ($has('existing|current') && $has('ports') && $has('better|best|worth|enough'))
         || ($has('ports') && $has('versus|vs|or') && $has('new stations?|new sites?'))
         || (isset($num['ports']) && !$area && !$has('evs?|each|need') && $has('enough|sufficient|sapat'))
         || (isset($num['ports']) && !$area && !$has('which areas?|how many people|per') && $has('spread|across|approval|approved|what now|now what|granted|given|where|best|how should|how do we|how would|spend|use|put|place|distribute|allocate|saan|what can|get|have')))) return $go('race', $has('cheapest|cheaper|pinakamura|pinakamurang') ? ['order' => 'cheap'] : []);

    // ── Briefing ──
    if (!$has('monthly|weekly|daily') && $has('summari[sz]e|summary|brief|briefing|executive|presentation|present|report|talking points|buod') && $has('plan|plans|planning|planner|boss|mayor|council|management|investors?|board|expansion|stakeholders?|meeting|lgu')) return $go('brief');

    if (!$named && !$area && ($has('recommendations?|what do you recommend|your advice|what do you suggest|what do you advise') || preg_match('/\bwhat (should|must|do) we do\b/', $norm)) && !$has('if|when|password|account|turn|mean|means|into')) return $go('brief');

    // ── Ports an area needs ──
    if ($has('ports?') && !isset($num['ev_rate']) && !isset($num['years']) && !$has('evs?|calculated|computed|mean') && $has('need|needs|needed|require|requires|required|kailangan|kulang|short of|enough|shortage|dapat') && ($area || $has('how many|ilan|ilang|which|number of|list|anong|alin')) && !$has('too few|not enough')) {
        return $go('needs', $area ? ['areas' => $area] : []);
    }

    // ── Demand ──
    if (isset($num['ev_rate']) || $has('run out of (ports|chargers|stations)|teslas|how many evs|number of evs|evs (are )?(there|in)|how many electric (vehicles|cars)|ev ownership|own an ev|own evs|ev owners?|energy|electricity needed|electricity (will|would|do|does)|power (will|would)|electric load|kwh (a|per|each) day|forecast|projections?|projected|ev growth|ilan ang ev|ilang ev|gaano kara\w+ (ang )?(mga )?evs?|evs in|(how much|how many) kwh (will|would|do|does)')
        || (isset($num['years']) && $has('need|needs|needed|evs?|growth|grow|kailangan|future|enough') && !$has('report|reports'))
        || ($has('future|growing|growth|grow') && $has('evs?|demand|ports?|chargers?|stations?') && !$has('siting|optimi[sz]er|consider'))) {
        if (!$has('siting|optimi[sz]er|consider|account for|does the planner|available|nearest')) return $go('demand');
    }

    // ── Which kind of charger ──
    if ($has('ac|dc|fast|slow|rapid|level 2') && $has('chargers?|charging|stations?|ports?|dc|ac') && ($build || $has('worth|where should|should (we|i)|which (type|kind)|what (type|kind)|plan|planning|recommend|better investment|mix')) && !$has('nearest|near me|available')) return $go('chargers');
    if (preg_match('/\b(fast or slow|slow or fast|ac or dc|dc or ac|ac vs dc|dc vs ac)\b/', $norm) && ($city || $site) && !$has('difference|mean')) return $go('chargers');
    if ($has('what|which|anong') && $has('type|kind|klase|uri') && $has('chargers?|stations?|ports?') && ($build || $has('should|dapat')) ) return $go('chargers');

    // ── People and areas ──
    $charger = $has('chargers?|charging|stations?|covered|coverage|uncovered|nearby|served|reach|ports?|near|gap|gaps|planner|planning');
    $people  = $has('denser|more people|more residents|population|populated|populous|residents|people|inhabitants|density|dense|densest|populasyon|tao|nakatira|land area|how big|how large|square (km|kilomet\w+)|area size|crowd size');
    if ($areaW && $has('how many|ilan|ilang|number of') && !$has('people|residents|chargers?|stations?|ports?|gaps?|covered|served|uncovered') && $has('planner|planning|manila|pasig|total|there')) return $go('people');
    if ($areaW && preg_match('/^(list|show|give)( me)?( all| every)?( the| of the)? (areas|barangays|districts)\b/', $norm) && !$charger) return $go('ranks', ['order' => 'all']);
    if ($has('population|residents') && $has('planner') && $has('total|covered by|how many')) return $go('people');
    if ($has('average|mean') && $has('population|residents') && $areaW) return $go('people');
    if ($people && !$charger && !$has('accurate|accuracy|source|sources?|come from|estimates?|updated?|old|census|official|psa|correct|data|figures')) {
        if ($area && $has('population|populated|residents|people|live|density|dense|big|large|land area|tao|populasyon|nakatira|size|square \w+|denser')) return $go('people', ['areas' => $area]);
        if (($areaW || $has('most|least|densest|highest|lowest|largest|biggest|smallest')) && $has('which|what|most|least|densest|list|rank|top|highest|lowest|smallest|largest|pinakamarami|pinakamaraming|anong|alin')) {
            return $go('ranks', ['order' => $has('density|dense|densest|densely') ? 'dense' : ($has('least|lowest|smallest|fewest') ? 'least' : 'most')]);
        }
        if (($city || $has('total|overall|both')) && $has('population|residents|people|live|density|tao|populasyon')) return $go('people');
    }
    if ($areaW && $has('largest|biggest|smallest') && !$charger) return $go('ranks', ['order' => $has('land|land area|size|km') ? 'big' : ($has('smallest') ? 'least' : 'most')]);
    if (($areaW || $has('where')) && $has('crowded|congested|congestion|overcrowded|overloaded|siksikan|masikip|most people per port|busiest areas?|shared by the most') && !$has('stations?|chargers?')) return $go('crowd');
    if ($has('most crowded|congested|congestion|overcrowded|most people per port') && ($areaW || $has('ports?'))) return $go('crowd');
    if ($has('per 1000|per 1 000|per thousand|per 10 000|ratio|people per port|residents per port|share (one|each|a|the same) port|people per station|residents per station|people per charger|ports per (person|resident|people|capita)|stations per') && ($site || $city)) return $go('ratio');
    if (count($area) > 1 && $has('compare|before|first|unahin|uunahin|o|vs|versus|or|better|between|difference|than')) return $go('area', ['areas' => $area]);
    if ($area && $has('why|bakit') && $has('first|priority|top|urgent|important|number|recommended|suggested|chosen|picked|una|unahin|rated|red|worst')) return $go('area', ['areas' => $area]);

    // ── Distance ──
    if ($has('radius|distances?|km|kilomet\w+|farther|coverage') && ($has('change|changes|vary|varies|different|compare|effect|affect|affects|increase|bigger|larger|smaller|shorter|longer|what if|sensitivity|each') && $has('radius|distances?|km|kilomet\w+')) && ($has('radius|coverage|covered|planner|nearby') || preg_match('/km\b.*\bkm\b/', $norm)) && !$has('what is|mean|means|choose|should|add|adding|station|road|travel|how do i')) return $go('radius');

    // ── A target in people ──
    if ($has('minimum|fewest|least|smallest|how many') && $has('stations?|chargers?|sites?') && $has('cover everyone|reach everyone|serve everyone|cover all|reach all|everybody|all residents|lahat')) return $go('need');
    if ($has('budget|money|only|can afford|afford') && isset($base['p']) && $has('where|saan')) return $go('sites');
    if (($areaW || $has('tao')) && !preg_match('/\b(walang|wala|kulang)( ng)? (barangay|area|operator)\b/', $norm) && $has('kulang|walang|wala') && $site || ($has('kulang|walang charger') && $city && $site)) return $go('gaps');

    return aiPlannerArticle($norm, true);
}

// The help article for a question about planning, by rule.
function aiPlannerArticle(string $norm, bool $isAdmin): ?array {
    foreach (AI_PLANNER_RULES as [$intent, $rule]) {
        if (!preg_match($rule, $norm)) continue;
        $kb = dbOne('SELECT kb_id, module, intent, question, answer, admin_only FROM kb_entries WHERE intent=?', [$intent]);
        if (!$kb || ($kb['admin_only'] && !$isAdmin)) return null;
        unset($kb['admin_only']);
        return ['kb' => aiMapArticle($kb, 1.0)];
    }
    return null;
}
