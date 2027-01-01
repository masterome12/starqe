<?php
// STARQE assistant — routing.
//
// Decides which answer a message gets. It runs ahead of the phrase table
// in assistant.php because that table knows nothing about the data: it
// could not tell that "Makati" is a city or "Megamall" a station, so
// questions naming them scored as weak guesses and lost to help articles.
//
// Everything here is read-only and returns a decision, never an answer,
// so tools/test_assistant.php can test it exactly as the site runs it.

const AI_FILTER_KEYS = ['city', 'barangay', 'region', 'operator', 'charging_type', 'status', 'free', 'sort'];
// Areas people ask about by name that the stations table does not store,
// with the cities and towns in each. Lower-case names as typed.
const AI_REGIONS = [
    'Metro Manila' => ['also' => ['ncr'], 'cities' => ['Manila', 'Quezon City', 'Makati', 'Taguig', 'Pasig', 'Mandaluyong',
        'San Juan', 'Pasay', 'Paranaque', 'Las Pinas', 'Muntinlupa', 'Marikina', 'Caloocan', 'Malabon', 'Navotas', 'Valenzuela', 'Pateros']],
    'Bulacan'      => ['also' => [], 'cities' => ['Marilao']],
    'Cavite'       => ['also' => [], 'cities' => ['Bacoor']],
    'Laguna'       => ['also' => [], 'cities' => ['Calamba', 'Binan', 'Sta. Rosa']],
    'Pampanga'     => ['also' => [], 'cities' => ['Mexico']],
    'Pangasinan'   => ['also' => [], 'cities' => ['Alaminos', 'Mangaldan']],
    'Zambales'     => ['also' => [], 'cities' => ['Subic']],
];

// Words found in many station names, or in ordinary sentences. They never
// identify a station on their own.
const AI_NAME_NOISE = ['station', 'charging', 'charge', 'recharge', 'mobility', 'public', 'center', 'mall', 'malls',
    'market', 'power', 'city', 'hall', 'building', 'superstore', 'premier', 'phase', 'circle', 'east', 'north', 'south',
    'west', 'town', 'the', 'hub', 'ayala', 'one', 'byd', 'santa', 'park', 'plaza', 'tower'];

// True when $phrase appears in $norm as whole words.
function aiHasPhrase(string $norm, string $phrase): bool {
    return $phrase !== '' && strpos(" $norm ", " $phrase ") !== false;
}

// ── Spelling ────────────────────────────────────────────────
// One wrong letter in a word that matters. The first letter must agree,
// and the listed real words are never "corrected" — "change my password"
// must not become "charge my password".
function aiFixTypos(string $norm): string {
    static $vocab = null, $known = null;
    if ($vocab === null) {
        $vocab = ['station', 'stations', 'charger', 'chargers', 'charging', 'nearest', 'closest', 'cheapest', 'fastest',
                  'available', 'booking', 'bookings', 'reserve', 'cancel', 'maintenance', 'favorites', 'tomorrow', 'magkano'];
        foreach (aiPlaces()['city'] as $c) {
            foreach (explode(' ', aiNorm($c)) as $w) if (strlen($w) >= 5) $vocab[] = $w;
        }
        foreach (dbAll('SELECT station_name FROM stations') as $r) {
            foreach (preg_split('/[\s\-\/]+/', aiNorm($r['station_name'])) as $w) {
                if (strlen($w) >= 6 && !in_array($w, AI_NAME_NOISE, true)) $vocab[] = $w;
            }
        }
        array_push($vocab, 'monday', 'tuesday', 'wednesday', 'thursday', 'friday', 'saturday', 'sunday');
        $known = array_flip(['change', 'changes', 'changed', 'changing', 'changer', 'charge', 'charged', 'charges',
            'reserved', 'reserves', 'reverse', 'cancels', 'canceled', 'favorite', 'favourites', 'favourite', 'manual',
            'closet', 'booked', 'stationed', 'statin', 'mania', 'makita', 'price', 'pricing']);
        foreach (aiIntents() as $def) {
            foreach (array_merge([$def['exact'], $def['any']], $def['all']) as $list) {
                foreach ($list as $p) foreach (explode(' ', $p) as $w) $known[$w] = true;
            }
        }
        foreach ($vocab as $w) $known[$w] = true;
        // Words and area names from the planning and record questions.
        foreach (['siting', 'coverage', 'covered', 'uncovered', 'unserved', 'served', 'farthest', 'furthest', 'residents', 'reports', 'users',
                  'account', 'accounts', 'customers', 'cancelled', 'chargeable', 'optimizer', 'optimiser'] as $w) $known[$w] = true;
        foreach (dbAll('SELECT name FROM barangays') as $b) foreach (explode(' ', aiNorm($b['name'])) as $w) $known[$w] = true;
    }
    $out = [];
    foreach (explode(' ', $norm) as $w) {
        $len = strlen($w);
        if ($len >= 5 && !isset($known[$w]) && !preg_match('/\d/', $w)) {
            $best = null; $bestD = $len >= 7 ? 3 : 2;
            foreach ($vocab as $v) {
                if ($v[0] !== $w[0] || abs(strlen($v) - $len) > 2) continue;
                $d = levenshtein($w, $v);
                if ($d < $bestD) { $bestD = $d; $best = $v; }
            }
            // A real word the help articles use is not a typo ("resolve").
            if ($best !== null && !aiKbKnowsWord($w)) $w = $best;
        }
        $out[] = $w;
    }
    return implode(' ', $out);
}

function aiKbKnowsWord(string $w): bool {
    static $has = null;
    $has ??= (bool)dbOne("SHOW TABLES LIKE 'kb_entries'");
    return $has && (bool)dbOne('SELECT kb_id FROM kb_entries WHERE question LIKE ? LIMIT 1', ["%$w%"]);
}

// ── Places, operators and stations, all read from the table ─
// [alias => real name], longest alias first.
function aiPlaceAliases(string $kind): array {
    static $cache = [];
    if (isset($cache[$kind])) return $cache[$kind];
    $map = [];
    foreach (aiPlaces()[$kind] as $name) {
        $n = aiNorm($name);
        $forms = [$n];
        if (preg_match('/^(.+) city$/', $n, $m)) $forms[] = $m[1];
        foreach ($forms as $f) {
            $map[$f] = $name;
            if (strncmp($f, 'sta ', 4) === 0)   $map['santa ' . substr($f, 4)] = $name;
            if (strncmp($f, 'santa ', 6) === 0) $map['sta ' . substr($f, 6)] = $name;
        }
    }
    if ($kind === 'city') {
        // Everyday names for places already in the table.
        foreach (['qc' => 'Quezon City', 'kyusi' => 'Quezon City', 'bgc' => 'Taguig', 'the fort' => 'Taguig',
                  'bonifacio global city' => 'Taguig', 'alabang' => 'Muntinlupa'] as $alias => $city) {
            if (in_array($city, aiPlaces()['city'], true)) $map[$alias] = $city;
        }
    }
    uksort($map, fn($a, $b) => strlen($b) <=> strlen($a));
    return $cache[$kind] = $map;
}

// [phrase to look for => text to search operator and station name with]
function aiOperatorAliases(): array {
    static $map = null;
    if ($map !== null) return $map;
    $map = [];
    foreach (dbAll('SELECT DISTINCT operator FROM stations WHERE operator<>\'\'') as $r) {
        $n = aiNorm($r['operator']);
        $map[$n] = $r['operator'];
        $first = explode(' ', $n)[0];
        if (strlen($first) >= 5 && $first !== 'charge' && !isset(aiPlaceAliases('city')[$first])) {
            $map[$first] = explode(' ', $r['operator'])[0];
        }
    }
    uksort($map, fn($a, $b) => strlen($b) <=> strlen($a));
    return $map;
}

// Stations named in the message. Usually one; several when the name is
// shared ("Robinsons"), and the reply then lists them all.
function aiStationMatch(string $norm): array {
    static $index = null;
    if ($index === null) {
        $skip = array_flip(AI_NAME_NOISE);
        foreach (['city', 'barangay'] as $k) {
            foreach (aiPlaces()[$k] as $p) foreach (explode(' ', aiNorm($p)) as $w) $skip[$w] = true;
        }
        foreach (array_keys(aiOperatorAliases()) as $o) foreach (explode(' ', $o) as $w) $skip[$w] = true;
        $rows = dbAll('SELECT station_id, station_name, city FROM stations');
        $seen = [];
        foreach ($rows as &$r) {
            $r['words'] = array_unique(explode(' ', str_replace([' - ', '/'], ' ', aiNorm($r['station_name']))));
            foreach ($r['words'] as $w) $seen[$w] = ($seen[$w] ?? 0) + 1;
            // "AC Mobility - SM Megamall" is known to everyone as the part
            // after the dash.
            $parts = explode(' - ', aiNorm($r['station_name']));
            $r['tail'] = trim(end($parts));
            if (isset(aiPlaceAliases('city')[$r['tail']])) $r['tail'] = '';
        }
        unset($r);
        foreach ($rows as &$r) {
            $r['own'] = array_filter($r['words'], fn($w) => strlen($w) >= 4 && $seen[$w] <= 3 && !isset($skip[$w]));
        }
        unset($r);
        $index = $rows;
    }
    $said = array_flip(preg_split('/[\s\/]+/', $norm, -1, PREG_SPLIT_NO_EMPTY));
    $best = 0; $hits = [];
    foreach ($index as $r) {
        $own = count(array_filter($r['own'], fn($w) => isset($said[$w])));
        // A one-word tail such as "magnolia" is already covered by `own`.
        $phrase = aiHasPhrase($norm, $r['tail']) && (strpos($r['tail'], ' ') !== false || $own);
        if (!$own && !$phrase) continue;
        $score = ($phrase ? 100 + strlen($r['tail']) : 0) + $own * 10
               + count(array_filter($r['words'], fn($w) => isset($said[$w])));
        if ($score > $best) { $best = $score; $hits = []; }
        if ($score === $best) $hits[] = ['station_id' => (int)$r['station_id'], 'station_name' => $r['station_name']];
    }
    return $hits;
}

// A place we were asked about but have no station in, or null. Without
// this, "stations in Baguio" silently became "stations anywhere".
function aiUnknownPlace(string $norm): ?string {
    if (!preg_match('/\b(?:in|sa|around|near)\s+([\p{L} ]{3,40})$/u', $norm, $m)) return null;
    $rest = trim(preg_replace('/\b(please|now|today|right|po|ba|city|the|tonight|tomorrow|for|open|available)\b/', ' ', $m[1]));
    $rest = trim(preg_replace('/\s+/', ' ', $rest));
    if ($rest === '' || substr_count($rest, ' ') > 2) return null;
    $ordinary = ['me', 'my', 'here', 'area', 'town', 'us', 'amin', 'akin', 'dito', 'malapit', 'philippines', 'pilipinas',
        'station', 'stations', 'charger', 'chargers', 'map', 'app', 'site', 'system', 'location', 'place', 'home', 'work',
        'total', 'use', 'service', 'maintenance', 'minutes', 'hour', 'hours', 'car', 'ev', 'morning', 'evening', 'afternoon',
        'list', 'order', 'general', 'network', 'country', 'each', 'every', 'all', 'by', 'this', 'that', 'your', 'our'];
    foreach (explode(' ', $rest) as $w) if (in_array($w, $ordinary, true)) return null;
    return ucwords($rest);
}

// Stations whose address contains the place asked about, for streets and
// landmarks: "near Ayala Avenue".
function aiAddressMatch(string $place): array {
    $p = preg_replace(['/\bavenue\b/i', '/\bstreet\b/i', '/\broad\b/i', '/\bboulevard\b/i'], ['Ave', 'St', 'Rd', 'Blvd'], $place);
    if (mb_strlen($p) < 4) return [];
    return dbAll('SELECT station_id, station_name FROM stations WHERE address LIKE ? ORDER BY station_name LIMIT 5',
        ['%' . addcslashes($p, '%_\\') . '%']);
}

// ── Follow-ups ──────────────────────────────────────────────
// What the previous answer was about, sent back by the browser. Every
// value is checked against what this system knows before it is used.
function aiCleanContext($raw): array {
    $c = is_string($raw) ? json_decode($raw, true) : $raw;
    if (!is_array($c)) return [];
    return array_filter([
        'plan'       => aiCleanPlan($c['plan'] ?? null),
        'filters'    => aiCleanFilters(is_array($c['filters'] ?? null) ? $c['filters'] : []),
        'intent'     => in_array($c['intent'] ?? '', ['find_nearest', 'price_query', 'station_count'], true) ? $c['intent'] : null,
        'station_id' => is_numeric($c['station_id'] ?? null) ? (int)$c['station_id'] : null,
    ]);
}

function aiCleanFilters(array $in): array {
    $allowed = [
        'city' => aiPlaces()['city'], 'barangay' => aiPlaces()['barangay'], 'region' => array_keys(AI_REGIONS),
        'operator' => array_values(aiOperatorAliases()), 'charging_type' => ['AC', 'DC', 'AC/DC'],
        'status' => ['busy', 'full', 'maintenance'], 'any_status' => ['1'], 'free' => ['1'], 'sort' => ['price', 'power'],
    ];
    $out = [];
    foreach ($allowed as $k => $values) {
        $v = is_scalar($in[$k] ?? null) ? (string)$in[$k] : '';
        if ($v !== '' && in_array($v, $values, true)) $out[$k] = $v;
    }
    return $out;
}

// "how about Pasig", "DC only", "the cheapest one": nothing in it but a
// filter and filler, so it adjusts the last question.
function aiIsRefinement(string $norm, array $e): bool {
    if (!array_intersect_key($e, array_flip(AI_FILTER_KEYS))) return false;
    $left = " $norm ";
    // Regions first: "metro manila" contains a city name.
    foreach (AI_REGIONS as $name => $x) foreach (array_merge([strtolower($name)], $x['also']) as $a) $left = str_replace(" $a ", ' ', $left);
    foreach (['city', 'barangay'] as $k) foreach (array_keys(aiPlaceAliases($k)) as $a) $left = str_replace(" $a ", ' ', $left);
    foreach (array_keys(aiOperatorAliases()) as $a) $left = str_replace(" $a ", ' ', $left);
    $left = preg_replace('/\b(how|what|about|and|in|at|sa|ang|ng|yung|naman|ba|eh|po|city|the|only|just|one|ones|please|instead|'
        . 'cheap|cheaper|cheapest|fast|faster|fastest|quickest|mura|pinakamura|mabilis|pinakamabilis|ac|dc|ac\/dc|'
        . 'free|busy|full|maintenance|under|which|is|are|show|me|there|then|ok|okay|station|stations|charger|chargers)\b/', ' ', $left);
    return trim($left) === '';
}

// ── The route ───────────────────────────────────────────────
// Returns intent, confidence, entities, stations (named ones) and, when a
// help article should answer, kb.
function aiRoute(string $message, bool $isAdmin, array $prev = []): array {
    $norm = aiFixTypos(aiNorm($message));
    $e    = aiEntities($norm);
    $r    = ['norm' => $norm, 'entities' => $e, 'stations' => [], 'kb' => null];
    $go   = fn(string $intent, float $conf = 1.0, array $more = []) => $more + ['intent' => $intent, 'confidence' => $conf] + $r;
    $has  = fn(string $words) => (bool)preg_match('/\b(' . $words . ')\b/u', $norm);

    if ($norm === '')         return $go('fallback', 0);

    $words = substr_count($norm, ' ') + 1;
    if ($words <= 6 && $has('thanks|thank you|thank u|salamat|thx') && !$has('book|station|charger|cancel')) return $go('thanks');
    if ($words <= 4 && preg_match('/^(ok |okay |sige )?(bye|goodbye|good bye|paalam|see you)\b/', $norm))   return $go('bye');

    $how      = $has('how do|how can|how to|how does|how should|paano|why|bakit');
    if (!$how && aiNegatedVerb($norm)) return $go('declined');
    // Words that mean the question is about operating a screen or about
    // records, which is what the help articles are for.
    $aboutApp = $has('filter|export|import|edit|update|change|add|create|delete|manage|approve|reject|upload|history|'
        . 'timeline|field|records?|logs?|page|dashboard|planner|optimi[sz]er|siting|scenarios?|coverage|report|reports|graph|chart|google maps|statuses|sort|button|means?|outside|installed');
    $station  = $has('stations?|chargers?|charging|charge|ports?|plugs?|ev|evs|istasyon');
    $place    = !empty($e['city']) || !empty($e['barangay']) || !empty($e['region']) || !empty($e['operator']);
    $placed   = !empty($e['city']) || !empty($e['barangay']) || !empty($e['region']);
    $booking  = $has('bookings?|booked|reservations?|reserved');
    $bookVerb = $has(implode('|', AI_BOOK_VERBS));

    [$intent, $conf] = aiMatch($norm);
    if ($intent === 'cancel_booking' && $conf >= 1) return $go('cancel_booking');

    if ($words <= 5 && $has('register|sign up|signup|create account|create an account|make an account')) return $go('register_info');
    // Records and planning figures; see includes/assistant_ops.php.
    if ($ops = aiOpsRoute($message, $norm, $e, $isAdmin, $prev)) return $go($ops['op'], 1.0, ['ops' => $ops]);

    // "All stations" means every one, not just those free to book now.
    if (!$how && !$booking && !$has('many|count|total|number|available|open|free|vacant|nearest|closest|near|nearby|report|busy|maintenance|offline')
        && (preg_match('/\b(all|every|entire|complete list|full list|lahat)\b.*\b(stations?|chargers?)\b/', $norm)
            || preg_match('/\b(list of|list) (the |all |our |your |ev |charging )*(stations|chargers)\b|\bstations? list\b/', $norm))
        && !$has('edit|add|create|delete|update|export|import|manage|filter|map|page|see on|power|fast')) {
        unset($e['status']);
        return $go('find_nearest', 1.0, ['entities' => ['any_status' => '1'] + $e]);
    }
    // The bare request, which is also what several of our own buttons say.
    if (preg_match('/^(please )?(find|show|see|list|get|view)( me)?( an?| any| all| the| more| another| other| some)* (stations?|chargers?)( instead| please)?$/', $norm)) {
        return $go('find_nearest');
    }

    $named = aiStationMatch($norm);

    if ($bookVerb && !$booking && !$aboutApp) {
        if ($how) return $go('how_to_book');
        if ($named) return $go('book_nearest', 1.0, ['stations' => $named]);
        // "book it", straight after an answer about one station.
        if (!empty($prev['station_id']) && $has('it|that|this|there|here|doon|dito')) {
            return $go('book_nearest', 1.0, ['stations' => [['station_id' => $prev['station_id']]]]);
        }
        if (!$place && ($lost = aiUnknownPlace($norm)) && ($at = aiAddressMatch($lost))) return $go('book_nearest', 1.0, ['stations' => $at]);
        if ($place || $station || $has('slot|nearest|closest')) return $go('book_nearest');
        if ($words <= 4) return $go('book_which');
    }
    if ($intent === 'report_issue' && $conf >= 1) return $go('report_issue');

    if (!$aboutApp) {
        if ($has('gcash|maya|paymaya|credit card|debit card|cash|pay online|payment methods?|mode of payment')
            || preg_match('/\bhow (do|can|should) (i|we) pay\b/', $norm)) return $go('payment_info');
        if ($has('spent|spend|spending|nagastos|gastos') && $has('i|my|ko|have')) return $go('my_spending');

        if ($named && !$booking) return $go('station_info', 1.0, ['stations' => $named]);
        if ($has('24\/7|24 7|24 hours|opening hours|operating hours|business hours|closing time')
            || preg_match('/\bwhat time\b.*\b(open|close)/', $norm)) return $go('hours_info');

        if (!$how && !$booking && $station && $has('many|count|total|number|ilan|ilang')) return $go('station_count');

        if ($has('city|cities|area|areas') && $has('most|covered')) return $go('coverage_areas');

        $sorted  = !empty($e['sort']);
        $freeNow = $has('open|available|vacant|bakante|free|busy|full|maintenance|offline|occupied');
        if (!$sorted && ($place || !empty($e['charging_type']))
            && $has('much|price|prices|pricing|cost|costs|rate|rates|magkano|presyo')) return $go('price_query');

        // "How can I find a station in Pasig" still wants the stations.
        $asksHow = $how && !($place && $has('find|charge|locate|get'));
        if (!$asksHow && !$booking && !$has('broken|damaged|sira|working|problem|issue|busiest|most')) {
            $lost = $place || !$station ? null : aiUnknownPlace($norm);
            if ($lost !== null && ($at = aiAddressMatch($lost))) return $go('station_info', 1.0, ['stations' => $at]);
            if ($lost !== null) return $go('find_nearest');
            if (($station && ($place || $sorted || $freeNow || !empty($e['free']))) || ($placed && ($sorted || $freeNow))) {
                return $go('find_nearest');
            }
        }
        if (aiIsRefinement($norm, $e)) {
            $old = $prev['filters'] ?? [];
            // A new place replaces the old one entirely.
            if ($placed) unset($old['city'], $old['barangay'], $old['region']);
            return $go($prev['intent'] ?? 'find_nearest', 1.0, ['entities' => array_merge($old, $e)]);
        }
    }

    // Weak shape-only match: an article matching the user's actual words is
    // the better answer. A confident match is never overridden.
    if ($conf <= 0.6) {
        $kb = aiKbSearch($message, $isAdmin);
        if ($kb && $kb['overlap'] >= 0.6) return $go('kb', (float)$kb['overlap'], ['kb' => $kb]);
        if ($intent === 'fallback') return $go('fallback', 0, ['kb' => $kb]);
    }
    return $go($intent, $conf);
}
