<?php
// STARQE assistant — intent engine.
//
// Deliberately rule-based. Every fact this returns is read out of a SQL
// result; nothing is ever generated as free text. The matcher's only job
// is to turn a sentence into (intent, entities) — PHP does the lookups,
// the filtering and the arithmetic.
//
// That boundary is the whole design. It means a language model can be
// dropped in later to replace *only* the matcher, while the actions below
// stay byte-for-byte identical. A model that cannot reach the database
// cannot invent a station, misquote a price, or book the wrong slot.

require_once __DIR__ . '/assistant_route.php';
require_once __DIR__ . '/assistant_ops.php';
require_once __DIR__ . '/assistant_map.php';

// ── Normalisation ───────────────────────────────────────────
// Smart quotes arrive from phone keyboards constantly; folding them here
// keeps every pattern below written in plain ASCII.
function aiNorm(string $s): string {
    $s = mb_strtolower(trim($s), 'UTF-8');
    $s = str_replace(['’', '‘', '“', '”', '`'], ["'", "'", '"', '"', "'"], $s);
    // Parañaque, Biñan and España are typed without the accent as often as
    // with it.
    $s = str_replace(['ñ', 'á', 'é', 'í', 'ó', 'ú'], ['n', 'a', 'e', 'i', 'o', 'u'], $s);
    $s = preg_replace('/[^\p{L}\p{N}\s:\-\/\']/u', ' ', $s);
    return trim(preg_replace('/\s+/', ' ', (string)$s));
}

// ── Intent table ────────────────────────────────────────────
// `exact`  full phrases, scored highest — unambiguous on their own.
// `all`    one hit required from *every* group, so "book" + "nearest"
//          matches while a bare "book" does not.
// `any`    weak signals; these only break ties.
//
// Taglish is first-class here rather than an afterthought: this is a
// Philippine app and "saan may malapit na charger" is how people type.
function aiIntents(): array {
    return [
        'book_nearest' => [
            'exact' => ['book the nearest', 'book nearest', 'book me the nearest', 'reserve the nearest',
                        'find and book', 'book a charger', 'book a station', 'book me a slot', 'pa book',
                        'magpabook', 'book the closest', 'reserve a charger'],
            'all'   => [['book', 'reserve', 'schedule', 'magbook', 'magpabook', 'pabook'],
                        ['nearest', 'closest', 'near', 'nearby', 'malapit', 'pinakamalapit', 'station', 'charger', 'slot', 'port']],
            'any'   => ['book', 'reserve'],
        ],
        'find_nearest' => [
            'exact' => ['nearest station', 'closest station', 'nearest charger', 'closest charger',
                        'where can i charge', 'stations near me', 'charger near me', 'saan may charger',
                        'malapit na station', 'may bakante ba', 'show me stations', 'find a station'],
            'all'   => [['where', 'find', 'show', 'nearest', 'closest', 'nearby', 'near', 'saan', 'hanap', 'malapit'],
                        ['station', 'stations', 'charger', 'chargers', 'charging', 'ev', 'port', 'plug', 'charge']],
            'any'   => ['nearest', 'closest', 'nearby', 'malapit'],
        ],
        'my_bookings' => [
            'exact' => ['my bookings', 'my booking', 'my booked station', 'may booking ba ako', 'show my bookings', 'what did i book',
                        'upcoming bookings', 'my reservations', 'booking ko', 'mga booking ko',
                        'any bookings', 'do i have any bookings'],
            'all'   => [['my', 'mine', 'ko', 'akin', 'show', 'list', 'view', 'have'],
                        ['booking', 'bookings', 'reservation', 'reservations', 'reserved', 'schedule']],
            'any'   => [],
        ],
        'cancel_booking' => [
            'exact' => ['cancel my booking', 'cancel booking', 'cancel my reservation', 'i want to cancel',
                        'cancel the booking', 'kanselahin', 'drop my booking', 'remove my booking'],
            // "drop"/"void" carry weight of their own here. Without that,
            // "drop my booking" tied my_bookings at 6 and the winner came
            // down to table order rather than to anything about the
            // sentence.
            'all'   => [['cancel', 'kanselahin', 'void', 'drop', 'remove'],
                        ['booking', 'bookings', 'reservation', 'slot', 'schedule']],
            'any'   => ['cancel', 'kanselahin', 'drop', 'void'],
        ],
        'price_query' => [
            'exact' => ['how much', 'what is the price', 'price per kwh', 'magkano', 'rate per kwh',
                        'how much does it cost', 'charging cost', 'cost to charge'],
            'all'   => [['how', 'what', 'magkano', 'price', 'cost', 'rate', 'bayad'],
                        ['much', 'price', 'cost', 'rate', 'kwh', 'charge', 'charging', 'bayad', 'pay']],
            'any'   => ['magkano', 'price', 'cost'],
        ],
        'favorites' => [
            'exact' => ['my favorites', 'saved stations', 'my saved stations', 'favorite stations', 'paborito'],
            // "my" and "show" are gone from the first group for the same
            // reason: paired with "station" in the second, they claimed
            // any sentence mentioning my station at all — "why is my
            // station not showing on the map" was answered with a list of
            // saved stations. A favourites question says so.
            'all'   => [['saved', 'favorite', 'favourite', 'favorites', 'favourites', 'paborito'],
                        ['favorite', 'favourite', 'favorites', 'favourites', 'saved', 'station', 'stations', 'paborito']],
            'any'   => [],
        ],
        // "How MANY" rather than "how much" is the whole distinction from
        // price_query, so the two tables must not share a quantity word.
        'station_count' => [
            'exact' => ['how many stations', 'how many ev stations', 'how many chargers',
                        'how many ev stations do we have', 'how many stations do we have',
                        'total stations', 'number of stations', 'station count', 'how many are there',
                        'ilan ang station', 'ilan ang stations', 'ilang station', 'how many do we have',
                        'how many stations are there', 'count of stations', 'how many locations'],
            // "how" is deliberately absent. With it in the first group and
            // "station" in the second, any "how ... station ..." question
            // scored as a count — "how do I export station data" became
            // "we have 59 stations". The quantity word is the actual
            // signal, so it has to be the one that is required.
            'all'   => [['many', 'total', 'number', 'count', 'ilan', 'ilang'],
                        ['station', 'charger', 'location', 'site', 'stations']],
            'any'   => [],
        ],
        'station_report' => [
            'exact' => ['station report', 'report on each station', 'report for each station',
                        'usage report', 'yearly report', 'annual report', 'performance report',
                        'booking report', 'show me a report', 'generate a report', 'give me a report',
                        'station statistics', 'station stats', 'how are the stations doing',
                        'which station is busiest', 'busiest station', 'top stations'],
            'all'   => [['report', 'summary', 'statistics', 'stats', 'performance', 'breakdown', 'overview'],
                        ['station', 'stations', 'booking', 'bookings', 'year', 'revenue', 'usage', 'each', '2026', '2025']],
            'any'   => ['report', 'statistics'],
        ],
        'greeting' => [
            'exact' => ['hi', 'hello', 'hey', 'good morning', 'good afternoon', 'good evening', 'kumusta',
                        'kamusta', 'magandang araw', 'yo', 'hiya', 'howdy', 'good day'],
            'all'   => [],
            'any'   => [],
        ],
        // "What is X" / "take me to X" for any page in the sidebar. The
        // handler resolves which one from aiPages(), so this intent does
        // not have to list every destination twice.
        'page_help' => [
            'exact' => ['urban planner', 'urban planning', 'what is the urban planner', 'siting optimiser', 'siting optimizer', 'coverage planner', 'live map',
                        'manage stations', 'manage users', 'manage bookings', 'manage reports',
                        'reports page', 'users page', 'stations page', 'bookings page', 'history page',
                        'favorites page', 'profile page', 'map page', 'system log', 'audit trail',
                        'where should we build', 'what is the dashboard', 'what is the live map',
                        'what is the siting optimiser', 'what is the coverage planner'],
            // No bare navigation fragments here. "where is the" and "go to"
            // identify the *shape* of a question, not a destination, and as
            // exact matches they outscored real intents — "where is the
            // nearest ev station" became a request for a page tour. The
            // groups below carry that shape instead, which only fires when
            // a page noun is present too.
            'all'   => [['what', 'where', 'open', 'show', 'go', 'take', 'explain', 'about'],
                        ['dashboard', 'map', 'planner', 'optimiser', 'optimizer', 'siting', 'coverage', 'page']],
            'any'   => [],
        ],

        // Sign-in history is split from general activity because the
        // question behind it is usually a security one -- "has anyone else
        // been in my account" -- and deserves a different answer than a
        // list of everything that happened.
        'login_history' => [
            'exact' => ['last login', 'when did i last log in', 'when did i last login', 'login history',
                        'sign in history', 'my logins', 'recent logins', 'last sign in',
                        'did anyone else log in', 'has anyone accessed my account', 'who logged in',
                        'was my account accessed', 'failed logins'],
            'all'   => [['last', 'recent', 'when', 'who', 'failed', 'history'],
                        ['login', 'logins', 'signin', 'sign', 'logged', 'access', 'accessed']],
            'any'   => [],
        ],
        'history_log' => [
            'exact' => ['my activity', 'activity log', 'activity history', 'my history',
                        'show my history', 'what did i do', 'recent activity', 'my recent activity',
                        'audit log', 'what happened', 'history log', 'show history',
                        'what have i done', 'my logs', 'system log', 'system activity'],
            'all'   => [['my', 'recent', 'show', 'what', 'view', 'list', 'system'],
                        ['activity', 'history', 'log', 'logs', 'audit', 'did', 'done', 'happened']],
            'any'   => ['history'],
        ],

        // Must outscore station_report, which also owns the word "report".
        // The distinction is report-a-problem versus report-the-numbers,
        // and only the problem sense pairs it with a fault word.
        'report_issue' => [
            'exact' => ['report a broken', 'report a problem', 'report an issue', 'report a fault',
                        'broken charger', 'broken station', 'not working', 'is broken', 'out of order',
                        'report a station', 'sira ang charger', 'file a complaint'],
            'all'   => [['report', 'broken', 'sira', 'complaint', 'issue', 'problem', 'fault', 'damaged'],
                        ['charger', 'station', 'port', 'plug', 'broken', 'working', 'problem', 'issue']],
            'any'   => [],
        ],

        // ── Questions about the site itself ─────────────────
        'about_app' => [
            'exact' => ['what is starqe', 'what is this', 'what is this website', 'what is this app',
                        'what does this app do', 'what does starqe do', 'about starqe', 'about this site',
                        'tell me about starqe', 'ano ang starqe', 'what is this site for'],
            'all'   => [['what', 'about', 'ano'], ['starqe', 'site', 'website', 'app', 'application', 'this']],
            'any'   => ['starqe'],
        ],
        'how_to_book' => [
            'exact' => ['how do i book', 'how to book', 'how does booking work', 'how do i reserve',
                        'how do bookings work', 'paano magbook', 'paano mag book', 'how do i make a booking',
                        'what is the booking process', 'how do i charge my car here'],
            'all'   => [['how', 'paano', 'process', 'steps'],
                        ['book', 'booking', 'reserve', 'reservation', 'magbook']],
            'any'   => [],
        ],
        'coverage_areas' => [
            'exact' => ['what cities', 'which cities', 'what areas', 'which areas', 'where do you operate',
                        'what cities do you cover', 'where are your stations', 'coverage', 'service area',
                        'saang lugar', 'anong mga lugar', 'do you cover', 'what locations'],
            'all'   => [['what', 'which', 'where', 'saan', 'anong'],
                        ['city', 'cities', 'area', 'areas', 'cover', 'coverage', 'operate', 'region', 'location', 'lugar']],
            'any'   => ['coverage'],
        ],
        'charger_types' => [
            'exact' => ['what is dc', 'what is ac', 'what does ac mean', 'what does dc mean', 'what do ac and dc mean', 'difference between ac and dc', 'ac vs dc',
                        'what is fast charging', 'what is dc fast charging', 'which is faster',
                        'what charger types', 'types of chargers', 'ac or dc'],
            'all'   => [['what', 'which', 'difference', 'explain', 'types', 'type'],
                        ['ac', 'dc', 'fast', 'charger', 'charging', 'kw', 'kwh']],
            'any'   => [],
        ],
        'account_help' => [
            'exact' => ['how do i change my password', 'change my password', 'update my profile',
                        'edit my profile', 'my account', 'account settings', 'how do i update my details',
                        'reset my password', 'change my email'],
            'all'   => [['change', 'update', 'edit', 'reset', 'my'],
                        ['password', 'profile', 'account', 'email', 'details', 'name']],
            'any'   => [],
        ],
        'help' => [
            'exact' => ['help', 'what can you do', 'how does this work', 'commands', 'tulong', 'ano kaya mo',
                        'what can i ask', 'what can i ask you', 'options', 'menu', 'guide me'],
            'all'   => [['what', 'how', 'ano'], ['do', 'work', 'help', 'tulong', 'use', 'ask']],
            'any'   => ['help'],
        ],
    ];
}

// Words of the sentence plus a de-pluralised form of each, so "rates"
// matches a table entry of "rate" and "stations" matches "station". Only
// a trailing -s is stripped, and never from a short word or an -ss
// ending, which keeps "gas", "bus" and "address" intact.
function aiWordSet(string $norm): array {
    $set = [];
    foreach (preg_split('/\s+/', $norm, -1, PREG_SPLIT_NO_EMPTY) as $w) {
        $set[$w] = true;
        if (strlen($w) > 3 && substr($w, -1) === 's' && substr($w, -2) !== 'ss') {
            $set[substr($w, 0, -1)] = true;
        }
    }
    return $set;
}

// Verb groups that settle an intent on their own. The scoring below is
// substring-based, so a short exact phrase belonging to one intent can
// fire inside a longer sentence belonging to another — "closest charger"
// inside "book me the closest charger", or "my booking" inside "void my
// booking". Both cases lost the real intent to an incidental phrase hit.
// A stated verb is the most reliable signal of what someone wants done,
// so it outranks phrase weight rather than competing with it.
const AI_BOOK_VERBS    = ['book', 'reserve', 'schedule', 'magbook', 'magpabook', 'pabook'];
const AI_CANCEL_VERBS  = ['cancel', 'kanselahin', 'void', 'drop', 'scrap', 'remove'];
// Nouns that mean the subject is a charging station at all.
const AI_PLACE_NOUNS   = ['station', 'charger', 'charging', 'charge', 'ev', 'port', 'plug', 'slot'];
// Nouns that mean the subject is an existing reservation.
const AI_BOOKING_NOUNS = ['booking', 'reservation', 'slot', 'schedule'];

// True when a negator appears within two words before an action verb —
// "do not book", "dont cancel", "huwag mag-book". Deliberately narrow:
// it suppresses an action rather than selecting one, so a false positive
// costs a clarifying question while a false negative would show someone
// a booking card they explicitly said they did not want.
function aiNegatedVerb(string $norm): bool {
    $neg   = ['not', 'dont', "don't", 'no', 'never', 'huwag', 'wag', 'ayaw'];
    $verbs = array_merge(AI_BOOK_VERBS, AI_CANCEL_VERBS);
    $words = preg_split('/\s+/', $norm, -1, PREG_SPLIT_NO_EMPTY);
    foreach ($words as $i => $word) {
        if (!in_array($word, $verbs, true)) continue;
        for ($j = max(0, $i - 2); $j < $i; $j++) {
            if (in_array($words[$j], $neg, true)) return true;
        }
    }
    return false;
}

// Returns [intent, confidence 0..1].
function aiMatch(string $norm): array {
    if ($norm === '') return ['fallback', 0];
    $set  = aiWordSet($norm);
    $best = ['fallback', 0];

    foreach (aiIntents() as $intent => $def) {
        $score = 0;
        // Longest matching phrase wins, and longer phrases score higher.
        //
        // With a flat score, a short phrase from one intent beat a long
        // one from another whenever it happened to sit inside the
        // sentence: "my account" (account_help) swallowed "has anyone
        // accessed my account" (login_history). Matching five words of a
        // sentence is simply stronger evidence than matching two, and
        // weighting by length says so instead of leaving it to table
        // order. This is the same failure that previously sent "book me
        // the closest charger" to find_nearest and "void my booking" to
        // my_bookings.
        $bestPhrase = 0;
        foreach ($def['exact'] as $p) {
            // Space-padded whole-phrase test, so "hi" cannot fire inside
            // "this" and "help" cannot fire inside "helpful".
            if (strpos(" $norm ", " $p ") === false) continue;
            $words = substr_count(trim($p), ' ') + 1;
            if ($words > $bestPhrase) $bestPhrase = $words;
        }
        if ($bestPhrase > 0) $score += 10 + 3 * ($bestPhrase - 1);
        if (!empty($def['all'])) {
            $groups = 0;
            foreach ($def['all'] as $g) {
                foreach ($g as $w) { if (isset($set[$w])) { $groups++; break; } }
            }
            if ($groups === count($def['all'])) $score += 6;
        }
        foreach ($def['any'] as $k) { if (isset($set[$k])) $score += 2; }
        if ($score > $best[1]) $best = [$intent, $score];
    }

    $w = array_keys($set);
    $hasPlace = (bool)array_intersect($w, AI_PLACE_NOUNS);

    // Negation. A keyword matcher reads "do not book anything" exactly as
    // it reads "book anything", so the decisive rules below are suppressed
    // when a negator sits within two words ahead of the verb. Kept to that
    // window on purpose: a negation further away usually belongs to a
    // different clause ("I can't find a charger, book me one").
    if (aiNegatedVerb($norm)) return ['fallback', 0];

    // Checked before booking, because "cancel my reserved slot" contains
    // signals for both and cancelling is the narrower reading. This only
    // ever routes to a read-only list — the assistant never cancels
    // anything itself — so a wrong turn here costs the user a tap.
    if (array_intersect($w, AI_CANCEL_VERBS) && array_intersect($w, AI_BOOKING_NOUNS)) {
        return ['cancel_booking', 1.0];
    }
    if (array_intersect($w, AI_BOOK_VERBS) && $hasPlace) {
        return ['book_nearest', 1.0];
    }

    // Asking to see logs or activity is a live-data question. Left at the
    // 0.6 a two-group match scores, "how to show all logs" lost
    // arbitration to a corpus entry about application error logs — a
    // different kind of log than the one anyone means here.
    if (array_intersect($w, ['log', 'activity', 'history'])
        && array_intersect($w, ['show', 'view', 'see', 'open', 'list', 'display', 'check', 'read'])) {
        return ['history_log', 1.0];
    }

    // A count question carrying a station-status qualifier — "how many
    // busy stations", "how many are under maintenance" — is a live-data
    // question this system answers exactly. Left at its group score of
    // 0.6 it lost arbitration to the corpus, which answers it with "the
    // total should be calculated from station records".
    if (preg_match('/\b(many|count|total|number)\b/', $norm)
        && preg_match('/\b(maintenance|busy|full|available|offline|free)\b/', $norm)
        && array_intersect($w, ['station', 'charger'])) {
        return ['station_count', 1.0];
    }

    // A page_help match that actually resolves to a page in the registry
    // is strong evidence, not the 0.6 a two-group match scores. Without
    // this, "take me to the map" sat at 0.6 and lost arbitration to the
    // knowledge base — which answers it worse, since the page entry knows
    // the destination and can offer to open it.
    if ($best[0] === 'page_help' && aiPageMatch($norm) !== null) return ['page_help', 1.0];

    // Bare "book" scores 2 on one weak keyword, and would otherwise answer
    // a single ambiguous word with a specific station, time and price.
    // Scoped to very short input rather than to the score alone: "book one
    // in makati" also scores 2 and is a perfectly clear request, so a
    // blanket floor rejected real bookings to catch this one case.
    $wordCount = count(preg_split('/\s+/', $norm, -1, PREG_SPLIT_NO_EMPTY));
    if ($best[0] === 'book_nearest' && $best[1] < 6 && $wordCount <= 2) $best = ['fallback', 0];

    // Nothing matched, but the sentence is about charging — "charging
    // stations in pasig", "i need to charge my car". Finding stations is
    // the overwhelmingly likely want, and it is a read-only answer, so
    // inferring it costs nothing if wrong. Reported at a lower confidence
    // because it was inferred rather than matched.
    if ($best[0] === 'fallback' && $hasPlace) return ['find_nearest', 0.5];

    // 10 is a clean exact hit. Capping the ratio makes an all-groups match
    // (6) read as confident-but-not-certain, which is exactly what the UI
    // uses to decide between acting and asking back.
    return [$best[0], min(1.0, $best[1] / 10)];
}

// ── Entity extraction ───────────────────────────────────────
// Place names are read from the table instead of hardcoded, so adding
// stations in a new LGU teaches the assistant that name for free — there
// is no pattern list to keep in sync with the data.
function aiPlaces(): array {
    static $cache = null;
    if ($cache !== null) return $cache;
    $cities    = array_column(dbAll('SELECT DISTINCT city FROM stations WHERE city<>\'\''), 'city');
    $barangays = array_column(dbAll('SELECT DISTINCT barangay FROM stations WHERE barangay IS NOT NULL AND barangay<>\'\''), 'barangay');
    return $cache = ['city' => $cities, 'barangay' => $barangays];
}

function aiEntities(string $norm): array {
    $e = [];
    // Whole words, longest name first, so "quezon city" is one place and a
    // short barangay name cannot match inside another word.
    foreach (AI_REGIONS as $name => $x) {
        foreach (array_merge([strtolower($name)], $x['also']) as $alias) {
            if (aiHasPhrase($norm, $alias)) $e['region'] = $name;
        }
    }
    // "Manila" inside "Metro Manila" is not the city.
    if (($e['region'] ?? '') !== 'Metro Manila') {
        foreach (['city', 'barangay'] as $kind) {
            foreach (aiPlaceAliases($kind) as $alias => $name) {
                if (aiHasPhrase($norm, (string)$alias)) { $e[$kind] = $name; break; }
            }
        }
    }
    $rest = " $norm ";
    foreach (aiOperatorAliases() as $alias => $name) {
        if (!aiHasPhrase($norm, (string)$alias)) continue;
        $e['operator'] = $name;
        // Taken out so the "AC" of "AC Mobility" is not read as a connector.
        $rest = str_replace(" $alias ", ' ', $rest);
        break;
    }
    // "fast charging" means DC to a driver, so it carries the same signal.
    if (preg_match('/\bac\/dc\b/', $rest))                       $e['charging_type'] = 'AC/DC';
    elseif (preg_match('/\b(dc|fast|rapid|mabilis)\b/', $rest))  $e['charging_type'] = 'DC';
    elseif (preg_match('/\b(ac|slow|normal|regular)\b/', $rest)) $e['charging_type'] = 'AC';

    if (preg_match('/\b(cheap|cheaper|cheapest|lowest|mura|murang|pinakamura|pinakamurang|affordable)\b/', $norm)) $e['sort'] = 'price';
    elseif (preg_match('/\b(faster|fastest|quickest|most powerful|highest power|pinakamabilis)\b/', $norm))       $e['sort'] = 'power';

    if (preg_match('/\b(maintenance|under repair|offline)\b/', $norm)) $e['status'] = 'maintenance';
    elseif (preg_match('/\b(busy|occupied)\b/', $norm))                $e['status'] = 'busy';
    elseif (preg_match('/\bfull\b/', $norm))                           $e['status'] = 'full';

    // "Free charger" usually means one with an open port. Only these mean
    // no payment.
    if (preg_match('/\b(free charging|free charge|free public|free of charge|for free|no cost|libre|libreng|walang bayad)\b/', $norm)) $e['free'] = '1';

    $days = ['sunday' => 'linggo', 'monday' => 'lunes', 'tuesday' => 'martes', 'wednesday' => 'miyerkules',
             'thursday' => 'huwebes', 'friday' => 'biyernes', 'saturday' => 'sabado'];
    if (preg_match('/\b(\d{4}-\d{2}-\d{2})\b/', $norm, $m))                $e['date'] = $m[1];
    elseif (preg_match('/\b(today|ngayon|now|tonight|mamaya)\b/', $norm)) $e['date'] = date('Y-m-d');
    elseif (preg_match('/\b(tomorrow|bukas)\b/', $norm))                  $e['date'] = date('Y-m-d', strtotime('+1 day'));
    elseif (preg_match('/\b(jan|feb|mar|apr|may|jun|jul|aug|sep|sept|oct|nov|dec)[a-z]* (\d{1,2})\b/', $norm, $m)) {
        // A date already behind us means next year's.
        $t = strtotime($m[1] . ' ' . $m[2] . ' ' . date('Y'));
        if ($t && $t < strtotime('today')) $t = strtotime($m[1] . ' ' . $m[2] . ' ' . (date('Y') + 1));
        if ($t) $e['date'] = date('Y-m-d', $t);
    } else {
        foreach ($days as $en => $tl) {
            if (preg_match("/\\b($en|$tl)\\b/", $norm)) { $e['date'] = date('Y-m-d', strtotime($en)); break; }
        }
    }

    // 3pm / 3 pm / 3:30pm / 15:00
    if (preg_match('/\b(\d{1,2})(?::(\d{2}))?\s*(am|pm)\b/', $norm, $m)) {
        $h = (int)$m[1] % 12;
        if (strtolower($m[3]) === 'pm') $h += 12;
        $e['time'] = sprintf('%02d:%02d', $h, (int)($m[2] ?? 0));
    } elseif (preg_match('/\b([01]?\d|2[0-3]):([0-5]\d)\b/', $norm, $m)) {
        $e['time'] = sprintf('%02d:%02d', (int)$m[1], (int)$m[2]);
    } elseif (preg_match('/\bnoon\b/', $norm)) {
        $e['time'] = '12:00';
    } elseif (preg_match('/\btonight\b/', $norm)) {
        $e['time'] = '19:00';
    }
    if (preg_match('/\b(\d{1,2})\s*(hours?|hrs?|oras)\b/', $norm, $m)) $e['duration_hours'] = (int)$m[1];

    // A bare four-digit year, for reports. Matched after the date rules
    // above so "2026-03-01" is read as a date and not mistaken for a year,
    // and bounded so a reference number or a price cannot look like one.
    if (preg_match('/\b(20[0-9]{2})\b/', $norm, $m) && empty($e['date'])) {
        $y = (int)$m[1];
        if ($y >= 2020 && $y <= (int)date('Y') + 1) $e['year'] = $y;
    } elseif (preg_match('/\bthis year\b/', $norm))  $e['year'] = (int)date('Y');
    elseif (preg_match('/\blast year\b/', $norm))    $e['year'] = (int)date('Y') - 1;

    return $e;
}

// ── Slot suggestion ─────────────────────────────────────────
// Always a slot api/bookings.php accepts: in the future, inside the hours
// the booking form offers, and within the advance limit. When that means
// not using what was asked for, `note` says so, so the change is never
// silent.
const AI_FIRST_SLOT = '06:00';
const AI_LAST_SLOT  = '22:30';

function aiNextSlot(array $e, ?DateTime $now = null): array {
    $now    = $now ? clone $now : new DateTime();
    // Next half hour at least 15 minutes away.
    $soon   = (clone $now)->modify('+15 minutes');
    $half   = (int)$soon->format('i') > 30 ? 60 : 30;
    $soon->setTime((int)$soon->format('H'), $half);
    $inside = function (DateTime $t): DateTime {
        if ($t->format('H:i') < AI_FIRST_SLOT) $t->modify(AI_FIRST_SLOT);
        elseif ($t->format('H:i') > AI_LAST_SLOT) $t->modify('+1 day ' . AI_FIRST_SLOT);
        return $t;
    };
    $soon = $inside($soon);
    $note = '';
    $say  = fn(DateTime $t) => $t->format('g:i A') . ' on ' . $t->format('D, M j');

    $today = $now->format('Y-m-d');
    $date  = $e['date'] ?? null;
    $time  = $e['time'] ?? null;
    if ($date === null && $time === null) {
        $slot = $soon;
    } elseif ($time === null) {
        // A day with no time: as early as possible today, otherwise the
        // same time of day as now.
        $slot = $date <= $today ? $soon : $inside(new DateTime($date . ' ' . $soon->format('H:i')));
    } else {
        $slot = new DateTime(($date ?? $today) . ' ' . $time);
        // "At 9am" said in the afternoon means tomorrow morning.
        if ($date === null && $slot <= $now) $slot->modify('+1 day');
        $asked = clone $slot;
        if ($time < AI_FIRST_SLOT || $time > AI_LAST_SLOT) {
            $slot = $inside($slot);
            $note = 'Bookings start between 6:00 AM and 10:30 PM, so I moved this to ' . $say($slot) . '.';
        }
        if ($slot <= $now) {
            $slot = $soon;
            $note = $say($asked) . ' has already passed, so this is the next slot.';
        }
    }

    $days  = max(1, (int)(getSettings()['booking_advance_days'] ?? 7));
    $limit = (clone $now)->modify("+$days days")->setTime(23, 59);
    $out   = ['date' => $slot->format('Y-m-d'), 'time' => $slot->format('H:i'), 'note' => $note];
    if ($slot > $limit) $out['too_far'] = $days;
    return $out;
}
// ── Station lookup ──────────────────────────────────────────
// One query serves both "find" and "book": bookable stations only, with
// real spherical distance off the generated POINT column's spatial index.
// Shared WHERE for the station search, so the paged query and the count
// that drives "N more" can never drift apart and disagree about how many
// results exist.
function aiStationFilter(array $e): array {
    // Asking for busy or closed stations gets those; everything else means
    // stations that can be booked now.
    $w = []; $p = [];
    // No free port is full, whatever the status says; the cards show it that way.
    if (($e['status'] ?? '') === 'full') $w[] = "(status='full' OR (available_ports<1 AND status<>'maintenance'))";
    elseif (!empty($e['status'])) { $w[] = 'status=?'; $p[] = $e['status']; }
    elseif (empty($e['any_status'])) $w = ["status='available'", 'available_ports > 0'];
    if (!empty($e['charging_type'])) {
        // An AC/DC station satisfies a request for either kind.
        $w[] = "(charging_type=? OR charging_type='AC/DC')";
        $p[] = $e['charging_type'];
    }
    if (!empty($e['region'])) {
        $in  = AI_REGIONS[$e['region']]['cities'];
        $w[] = 'city IN (' . implode(',', array_fill(0, count($in), '?')) . ')';
        $p   = array_merge($p, $in);
    }
    if (!empty($e['city']))     { $w[] = 'city=?';     $p[] = $e['city']; }
    if (!empty($e['barangay'])) { $w[] = 'barangay=?'; $p[] = $e['barangay']; }
    if (!empty($e['operator'])) {
        // Some rows name the operator only in the station name.
        $w[] = '(operator LIKE ? OR station_name LIKE ?)';
        $like = '%' . addcslashes($e['operator'], '%_\\') . '%';
        array_push($p, $like, $like);
    }
    if (!empty($e['free'])) $w[] = 'price_per_kwh <= 0';
    return ['where' => $w ? 'WHERE ' . implode(' AND ', $w) : 'WHERE 1=1', 'params' => $p];
}
function aiCountStations(array $e): int {
    $f = aiStationFilter($e);
    return (int)(dbOne('SELECT COUNT(*) c FROM stations ' . $f['where'], $f['params'])['c'] ?? 0);
}

// $offset exists so "show more" can actually show more. Without it the
// follow-up re-ran the same query and returned the same rows, which made
// the chip offering it a promise the code could not keep.
//
// Both orderings end in station_id. Ties on distance or price are common
// in this data, and MySQL is free to break them differently between
// calls — which, under paging, silently drops some rows and repeats
// others. The tiebreaker is what makes the sequence stable.
function aiFindStations(array $e, ?float $lat, ?float $lng, int $limit = 5, int $offset = 0): array {
    $f      = aiStationFilter($e);
    $limit  = max(1, min(100, $limit));
    $offset = max(0, min(500, $offset));
    $first  = ['price' => 'price_per_kwh ASC,', 'power' => 'power_capacity DESC,'][$e['sort'] ?? ''] ?? '';
    // The full list is for looking through, so it reads by city.
    if ($first === '' && !empty($e['any_status'])) $first = 'city, station_name,';

    if ($lat !== null && $lng !== null && validLatLng($lat, $lng)) {
        return dbAll(
            'SELECT ' . STATION_COLUMNS . ',(ST_Distance_Sphere(geo_point, ST_SRID(POINT(?,?),4326))/1000) AS distance
               FROM stations ' . $f['where'] . " ORDER BY $first distance, station_id LIMIT $limit OFFSET $offset",
            array_merge([$lng, $lat], $f['params'])
        );
    }
    // Without coordinates, cheapest-first is the next most useful order.
    // distance stays NULL so the UI never claims a proximity that was
    // never actually measured.
    return dbAll(
        'SELECT ' . STATION_COLUMNS . ',NULL AS distance FROM stations ' . $f['where'] .
        " ORDER BY $first price_per_kwh ASC, available_ports DESC, station_id LIMIT $limit OFFSET $offset",
        $f['params']
    );
}

// Mirrors the total in api/bookings.php, so the quote a user accepts is
// the amount they are actually charged.
function aiEstimate(array $s, int $hours): float {
    return round($s['power_capacity'] * $s['price_per_kwh'] * $hours, 2);
}

// ── Knowledge base ──────────────────────────────────────────
// Retrieval over the imported corpus, used only after the hand-written
// intents decline. Those answer from live data — the real station count,
// this user's bookings, today's rates — while these entries are written
// generically. Letting the corpus answer "how many stations do we have"
// instead of COUNT(*) would trade a fact for a paraphrase.
//
// Scoring is MySQL's FULLTEXT relevance rather than token overlap in
// PHP: it already weights rare words above common ones, which is the
// behaviour that matters when every stored question contains "station".
//
// The threshold is the whole safety property. Without it the top row of
// a corpus this size is never empty, and the assistant answers gibberish
// with whichever entry happened to score least badly.
// Two signals, because neither alone separates a real question from
// noise. Measured over the imported corpus:
//
//   relevance only   real 6.3-17.5, noise 1.7-23.6   ranges overlap
//   overlap only     real 0.33-1.0, noise 0.00-0.33  one tie
//
// "the weather is nice today" scores 23.6 — higher than any genuine
// question — because a single distinctive term can carry FULLTEXT on its
// own. Requiring that the user's own content words actually appear in
// the matched question is what catches that, and it drops four of five
// noise probes to zero overlap.
const AI_KB_MIN_SCORE   = 4.0;
const AI_KB_STRONG_OVER = 0.5;   // below this the answer is offered, not asserted

// Question words and filler carry no topic. "who" sitting in this list is
// the difference between "who is the president" scoring 0.50 overlap on
// an audit-navigation entry and scoring 0.00.
function aiKbTokens(string $s): array {
    static $stop = null;
    if ($stop === null) {
        $stop = array_flip(['the','a','an','is','are','was','were','do','does','did','how','what','when',
            'where','why','who','whom','whose','which','can','could','would','should','i','me','my','mine',
            'you','your','to','in','on','of','for','and','or','it','its','this','that','these','those','with',
            'be','been','being','if','so','at','by','not','no','yes','get','got','am','we','us','our','there',
            'here','from','into','about','like','want','need','see','tell','give','make','take','know','think',
            'good','nice','please','any','all','some','more','most','very','just','only','also','than','then',
            'now','one','two','use','used','using','made']);
    }
    $out = [];
    foreach (preg_split('/[^a-z0-9]+/', mb_strtolower($s), -1, PREG_SPLIT_NO_EMPTY) as $t) {
        if (strlen($t) < 3) continue;
        // Same plural handling the intent matcher uses, so "bookings" and
        // "booking" are one token on both sides of the comparison.
        if (strlen($t) > 3 && substr($t, -1) === 's' && substr($t, -2) !== 'ss') $t = substr($t, 0, -1);
        if (isset($stop[$t])) continue;
        $out[$t] = true;
    }
    return $out;
}

// ── Live answers for hedged corpus entries ──────────────────
// 190 of the 1,100 imported answers hedge rather than answer — "depends
// on configuration", "if that is enabled", "should be queried from
// current records". Twelve of them are asked as a direct count and
// answered with that last phrase, which is an instruction to go and look
// rather than an answer.
//
// This system can run the query. Where it can, the number replaces the
// hedge; where the corpus describes something this system does not have,
// saying so is still better than implying it exists somewhere.
//
// Keyed on the stable intent id rather than question text, so rewording
// a question in the source CSV cannot silently detach its live answer.
function aiKbLive(string $intent, bool $isAdmin): ?string {
    $one = function (string $sql, array $p = []) { return (int)(dbOne($sql, $p)['c'] ?? 0); };

    // Network-wide account and booking totals are operator data. A driver
    // asking gets their own figure where the question has a personal
    // reading, and a plain no where it does not.
    $mine = fn(string $st) => $one("SELECT COUNT(*) c FROM bookings WHERE user_id=? AND status=?", [currentUserId(), $st]);

    switch ($intent) {
        // ── Counts this system can run ──────────────────────
        case 'dash_count_pending_bookings':
        case 'dash_count_approved_bookings':
        case 'dash_count_cancelled_bookings':
        case 'dash_count_completed_bookings': {
            // The corpus says "approved"; this schema says "confirmed".
            // Naming the mapping avoids a number that looks wrong.
            $map = ['dash_count_pending_bookings'   => ['pending',   'pending'],
                    'dash_count_approved_bookings'  => ['confirmed', 'approved (confirmed, in this system)'],
                    'dash_count_cancelled_bookings' => ['cancelled', 'cancelled'],
                    'dash_count_completed_bookings' => ['completed', 'completed']];
            [$status, $label] = $map[$intent];
            if (!$isAdmin) {
                if (!isUser()) return null;
                return 'You have **' . $mine($status) . '** ' . $label . ' booking(s). '
                     . 'I can only count your own — network totals are for administrators.';
            }
            return 'There are **' . $one("SELECT COUNT(*) c FROM bookings WHERE status=?", [$status])
                 . '** ' . $label . ' bookings across the network right now.';
        }
        case 'dash_count_todays_bookings':
            if (!$isAdmin) return null;
            return 'There are **' . $one("SELECT COUNT(*) c FROM bookings WHERE booking_date=CURDATE()")
                 . '** bookings scheduled for today (' . date('M j, Y') . ').';
        case 'dash_count_admin_users':
            if (!$isAdmin) return null;
            return 'There are **' . $one("SELECT COUNT(*) c FROM users WHERE role='admin'") . '** administrator accounts.';
        case 'dash_count_active_users':
            if (!$isAdmin) return null;
            return 'There are **' . $one("SELECT COUNT(*) c FROM users WHERE status='enabled'")
                 . '** enabled accounts, out of ' . $one("SELECT COUNT(*) c FROM users") . ' registered.';
        case 'dash_count_inactive_users':
            if (!$isAdmin) return null;
            return 'There are **' . $one("SELECT COUNT(*) c FROM users WHERE status='disabled'") . '** disabled accounts.';
        case 'dashboard_user_count':
        case 'users_total':
            if (!$isAdmin) return null;
            return 'There are **' . $one("SELECT COUNT(*) c FROM users") . '** registered accounts — '
                 . $one("SELECT COUNT(*) c FROM users WHERE role='admin'") . ' administrator and '
                 . $one("SELECT COUNT(*) c FROM users WHERE role='user'") . ' standard.';
        case 'dash_count_maintenance_stations':
            return 'There ' . ($one("SELECT COUNT(*) c FROM stations WHERE status='maintenance'") === 1 ? 'is' : 'are')
                 . ' **' . $one("SELECT COUNT(*) c FROM stations WHERE status='maintenance'")
                 . '** station(s) under maintenance, of ' . $one("SELECT COUNT(*) c FROM stations") . ' in total.';

        // ── Limits this system actually enforces ────────────
        case 'booking_max': {
            $cfg = getSettings();
            return 'The maximum is **' . (int)$cfg['max_booking_hours'] . ' hours** per booking. '
                 . 'It is a system setting, not per-station, and the booking endpoint rejects anything longer.';
        }
        case 'booking_min':
            return 'The minimum is **1 hour**. Bookings are made in whole hours, so that is the smallest slot.';
        case 'booking_advance': {
            $cfg = getSettings();
            return 'You can book up to **' . (int)$cfg['booking_advance_days'] . ' days ahead**. '
                 . 'Anything further out is refused when the booking is submitted.';
        }
        case 'siting_max_coverage':
            return 'Yes. The Urban Planner does this with its "Reach the most people" plan. It solves the maximal covering '
                 . 'location problem: given a budget of p stations and a service radius, it picks the sites '
                 . 'that put the most currently-unserved demand within range.';

        // ── Things this system does not have ────────────────
        // The corpus implies these exist. Saying plainly that they do not
        // is more useful than "query it from current records", which
        // sends someone looking for a screen that is not there.
        case 'dash_count_rejected_bookings':
            return 'STARQE has no "rejected" status. A booking is pending, confirmed, cancelled or completed — '
                 . 'a request that is turned down is recorded as **cancelled**.';
        case 'dash_count_candidate_sites':
            return 'Candidate sites are not stored. The Urban Planner builds them from barangay centroids '
                 . 'each time it runs, so there is no saved set to count.';
        case 'dash_count_saved_scenarios':
            return 'Planning scenarios are not saved in the database, so there is no count. The Urban Planner keeps one plan '
                 . 'of your own in your browser, and you can download it.';
    }
    return null;
}

// Checked once per request rather than per search. The variants table is
// optional — the corpus works without it, just with narrower recall — so
// its absence must not be an error.
function aiKbHasVariants(): bool {
    static $has = null;
    if ($has === null) $has = (bool)dbOne("SHOW TABLES LIKE 'kb_variants'");
    return $has;
}

// A help-article search: [score, extra join, condition, values].
// MySQL has a word index. Postgres gets the same scores from kb_words, which
// tools/export-online.php fills with MySQL's own formula.
function aiKbMatch(string $source, string $id, string $columns, string $q): array {
    if (!HOSTED) {
        $match = "MATCH($columns) AGAINST (? IN NATURAL LANGUAGE MODE)";
        return [$match, '', $match, [$q, $q]];
    }
    return ['m.score', "JOIN (SELECT row_id, SUM(weight) AS score FROM kb_words WHERE source='$source' AND word = ANY(?::text[])
                               GROUP BY row_id) m ON m.row_id = $id", '1=1', ['{' . implode(',', aiKbWords($q)) . '}']];
}
// Words as MySQL's index splits them, with innodb_ft_max_token_size at 10.
function aiKbWords(string $text): array {
    preg_match_all('/\w+/u', mb_strtolower($text), $m);
    return array_values(array_filter($m[0], fn($w) => mb_strlen($w) <= 10));
}

function aiKbSearch(string $text, bool $includeAdmin = false): ?array {
    $q = trim($text);
    // Below this a query is mostly stopwords and FULLTEXT has nothing
    // selective to work with.
    if (mb_strlen($q) < 6) return null;
    $qt = aiKbTokens($q);
    if (!$qt) return null;

    $w    = $includeAdmin ? '' : ' AND admin_only = 0';
    [$score, $join, $where, $p] = aiKbMatch('entry', 'kb_id', 'question, answer', $q);
    $rows = dbAll(
        "SELECT kb_id, module, intent, question, answer, question AS matched_form, $score AS score
           FROM kb_entries $join
          WHERE $where$w
          ORDER BY score DESC, kb_id ASC LIMIT 8", $p
    );

    // The same search over the generated question forms. A user who
    // types "show all logs" matches no canonical question but does match
    // a stored variant of one, which is the entire reason the variants
    // exist.
    if (aiKbHasVariants()) {
        $vw = $includeAdmin ? '' : ' AND e.admin_only = 0';
        [$score, $join, $where, $p] = aiKbMatch('variant', 'v.variant_id', 'v.question', $q);
        $rows = array_merge($rows, dbAll(
            "SELECT e.kb_id, e.module, e.intent, e.question, e.answer, v.question AS matched_form, $score AS score
               FROM kb_variants v JOIN kb_entries e ON e.kb_id = v.kb_id $join
              WHERE $where$vw
              ORDER BY score DESC, v.variant_id ASC LIMIT 12", $p
        ));
    }
    if (!$rows) return null;

    // Overlap is measured against the form that actually matched, not
    // the canonical question — matching a variant word-for-word is
    // exactly as strong evidence as matching the original.
    foreach ($rows as &$r) {
        $hits = count(array_intersect_key($qt, aiKbTokens($r['matched_form'])));
        $r['overlap'] = $hits / count($qt);
    }
    unset($r);

    // One row per entry, keeping whichever form matched best. Without
    // this a single entry occupies several result slots through its own
    // variants and crowds out genuine alternatives.
    $byEntry = [];
    foreach ($rows as $r) {
        $k = $r['kb_id'];
        if (!isset($byEntry[$k])
            || [$r['overlap'], $r['score']] > [$byEntry[$k]['overlap'], $byEntry[$k]['score']]) {
            $byEntry[$k] = $r;
        }
    }
    $rows = array_values($byEntry);
    usort($rows, fn($a, $b) => [$b['overlap'], $b['score']] <=> [$a['overlap'], $a['score']]);

    $best = $rows[0];
    // Zero overlap means the relevance score came entirely from words the
    // user did not write. That is the noise case, every time.
    if ($best['overlap'] <= 0 || (float)$best['score'] < AI_KB_MIN_SCORE) return null;

    $best['confident'] = $best['overlap'] >= AI_KB_STRONG_OVER;

    // Near matches become follow-up suggestions rather than being
    // discarded: when several entries score alike the question was
    // ambiguous, and showing the options beats picking one silently.
    $alts = [];
    foreach (array_slice($rows, 1) as $r) {
        if ($r['overlap'] > 0 && (float)$r['score'] >= AI_KB_MIN_SCORE) $alts[] = $r;
    }
    $best['alternatives'] = array_slice($alts, 0, 2);
    return $best;
}

// ── Page registry ───────────────────────────────────────────
// The imported articles still use the names of the two pages the Urban Planner
// replaced. Renamed on the way out, so the articles still match those names.
function aiPageNames(string $text): string {
    $old = '(?:Coverage Planner|Siting Optimi[sz]er)';
    $text = preg_replace('/\b(a|A) (?=Coverage Planner)/', '$1n ', $text);
    return preg_replace("/\\b$old(?:(?:,? (?:and|or) |, |\/)(?:the )?$old)*/i", 'Urban Planner', $text);
}

// Every destination in the sidebar, so "what is the Urban Planner"
// and "take me to the map" are answerable without a separate intent per
// page. One registry also means a new page is one entry here rather than
// an intent block, a handler and three chips.
//
// `phrases` are distinctive enough to identify the page on their own.
// Bare "stations" is deliberately absent — station_count and find_nearest
// own that word, and a question about where to charge must never be
// answered with a tour of the admin screen.
function aiPages(): array {
    return [
        'dashboard' => [
            'label' => 'Dashboard', 'url' => '/dashboard.php', 'admin' => false,
            'phrases' => ['dashboard', 'my dashboard', 'home page', 'overview page'],
            'blurb' => 'Your starting point: booking totals, money spent, saved stations, and your recent activity in one place.',
        ],
        'map' => [
            'label' => 'Live Map', 'url' => '/map.php', 'admin' => false,
            'phrases' => ['live map', 'the map', 'map page', 'station map'],
            'blurb' => 'Every station plotted, colored by the status an administrator last saved. Search by name or city, filter by status or charger type, get directions, save a favourite, or report a fault.',
        ],
        'assistant' => [
            'label' => 'Assistant', 'url' => '/assistant.php', 'admin' => false,
            'phrases' => ['assistant page', 'this chat', 'chat page'],
            'blurb' => 'This page. Ask in plain English — or Filipino — and I look it up, book it, or point you to the right screen.',
        ],
        'bookings' => [
            'label' => 'My Bookings', 'url' => '/bookings.php', 'admin' => false,
            'phrases' => ['bookings page', 'my bookings page', 'booking page'],
            'blurb' => 'Every reservation you have made, with its reference and status. Cancel one here while it is still pending or confirmed.',
        ],
        'favorites' => [
            'label' => 'Favorites', 'url' => '/favorites.php', 'admin' => false,
            'phrases' => ['favorites page', 'favourites page', 'saved stations page'],
            'blurb' => 'The stations you have hearted, for the places you charge often.',
        ],
        'profile' => [
            'label' => 'My Profile', 'url' => '/profile.php', 'admin' => false,
            'phrases' => ['profile page', 'my profile page', 'account page'],
            'blurb' => 'Your name, email and password.',
        ],
        'history' => [
            'label' => 'Activity History', 'url' => '/history.php', 'admin' => false,
            'phrases' => ['history page', 'activity history page', 'history log', 'log page'],
            'blurb' => 'The full audit trail for your account — sign-ins, bookings, favourites and profile changes, newest first.',
        ],
        // ── Admin areas ─────────────────────────────────────
        'admin_stations' => [
            'label' => 'Stations', 'url' => '/admin/stations.php', 'admin' => true,
            'phrases' => ['manage stations', 'stations page', 'station management', 'add a station', 'edit a station'],
            'blurb' => 'Add, edit and retire stations: location, connector type, power, price and how many ports are free.',
        ],
        'admin_users' => [
            'label' => 'Users', 'url' => '/admin/users.php', 'admin' => true,
            'phrases' => ['manage users', 'users page', 'user accounts', 'user management'],
            'blurb' => 'Every account, with its role and status. Enable or disable access from here.',
        ],
        'admin_bookings' => [
            'label' => 'Bookings', 'url' => '/admin/bookings.php', 'admin' => true,
            'phrases' => ['manage bookings', 'all bookings', 'bookings management'],
            'blurb' => 'Every booking across the network, searchable by reference, customer or station, with the controls to confirm or cancel one.',
        ],
        'admin_reports' => [
            'label' => 'Reports', 'url' => '/admin/reports.php', 'admin' => true,
            'phrases' => ['reports page', 'manage reports', 'fault reports', 'review reports'],
            'blurb' => 'Fault reports submitted by drivers — out of order, offline, damaged, wrong information. Approve or reject each one.',
        ],
        'planner' => [
            'label' => 'Urban Planner', 'url' => '/admin/planner.php', 'admin' => true,
            // The last names are those of the two pages it replaced.
            'phrases' => ['urban planner', 'urban planning', 'planner', 'compare plans', 'siting optimiser', 'siting optimizer',
                          'siting', 'where should we build', 'where to build', 'optimiser', 'optimizer',
                          'coverage planner', 'coverage page', 'coverage gap', 'coverage gaps'],
            'blurb' => 'Plans charging for Manila and Pasig. It shows which areas lack chargers or ports, spends the same number of '
                     . 'new ports five different ways and ranks the results, and repeats the simulation to show how dependable the winner is. '
                     . 'You can load any plan on the map and change it. It replaces the Coverage Planner and the Siting Optimiser, and never changes a real station.',
        ],
        'admin_history' => [
            'label' => 'History Log', 'url' => '/admin/history.php', 'admin' => true,
            'phrases' => ['system log', 'admin history', 'system history', 'audit trail'],
            'blurb' => 'The system-wide audit trail: who did what, when, and from which address.',
        ],
    ];
}

// Resolves which page a sentence is asking about, or null.
// Longest phrase first, so "coverage planner" is not resolved by the
// bare "planner" that also sits in that entry's list.
function aiPageMatch(string $norm): ?string {
    $hits = [];
    foreach (aiPages() as $key => $pg) {
        foreach ($pg['phrases'] as $ph) {
            if (strpos(" $norm ", " $ph ") !== false) {
                $len = strlen($ph);
                if (!isset($hits[$key]) || $len > $hits[$key]) $hits[$key] = $len;
            }
        }
    }
    if (!$hits) return null;
    arsort($hits);
    return array_key_first($hits);
}

// ── History ─────────────────────────────────────────────────
// History rows store an enum-ish action code and a description written
// for an audit trail, not for a person: "BOOKING_CREATED", "Booking
// STQ-x at station #67". Reading those back verbatim in a conversation
// would be leaking the schema at the user.
function aiActionLabel(string $action): string {
    static $map = [
        'LOGIN'                  => 'Signed in',
        'LOGOUT'                 => 'Signed out',
        'LOGIN_LOCKED'           => 'Account locked after failed sign-ins',
        'REGISTER'               => 'Created the account',
        'PROFILE_UPDATED'        => 'Updated the profile',
        'BOOKING_CREATED'        => 'Booked a station',
        'BOOKING_STATUS'         => 'Booking status changed',
        'BOOKING_SWEEP'          => 'System retired past bookings',
        'BOOKING_SWEEP_BACKFILL' => 'System retired past bookings',
        'FAVORITE_ADDED'         => 'Saved a station',
        'FAVORITE_REMOVED'       => 'Removed a saved station',
        'STATION_CREATED'        => 'Added a station',
        'STATION_UPDATED'        => 'Edited a station',
        'REPORT_SUBMITTED'       => 'Submitted a report',
        'REPORT_UPDATED'         => 'Updated a report',
    ];
    // Unknown codes still have to read as English rather than as an enum,
    // so a new action added elsewhere degrades instead of leaking.
    return $map[$action] ?? ucfirst(strtolower(str_replace('_', ' ', $action)));
}

// Recent history rows, scoped to one account or to the whole system.
//
// ip_address is deliberately never selected. It is in the table and the
// History page may show it, but a chat reply gets screenshotted and
// pasted far more casually than a page does, and an address adds nothing
// to "when did I last sign in".
function aiHistory(?int $userId, int $limit = 8, ?string $action = null): array {
    $w = []; $p = [];
    if ($userId !== null) { $w[] = 'h.user_id = ?'; $p[] = $userId; }
    if ($action !== null) { $w[] = 'h.action = ?';  $p[] = $action; }
    $where = $w ? 'WHERE ' . implode(' AND ', $w) : '';
    $limit = max(1, min(25, $limit));
    return dbAll(
        "SELECT h.action, h.description, h.created_at, u.fullname
           FROM history h LEFT JOIN users u ON u.user_id = h.user_id
           $where ORDER BY h.created_at DESC, h.history_id DESC LIMIT $limit", $p);
}

// "2 hours ago" rather than a timestamp: history questions are about
// recency, and a reader should not have to subtract dates to answer one.
function aiAgo(string $ts): string {
    $s = time() - strtotime($ts);
    if ($s < 60)     return 'just now';
    if ($s < 3600)   return floor($s / 60) . ' min ago';
    if ($s < 86400)  return floor($s / 3600) . ($s < 7200 ? ' hour ago' : ' hours ago');
    if ($s < 604800) return floor($s / 86400) . (($s < 172800) ? ' day ago' : ' days ago');
    return date('M j, Y', strtotime($ts));
}

// A station the user explicitly picked that cannot be booked. Names the
// station and the reason — "that one is unavailable" leaves someone
// re-tapping the same card — and offers the way forward.
function aiRefusal(array $s, string $why): array {
    return [
        'intent'     => 'book_nearest',
        'confidence' => 1,
        'cards'      => [],
        'proposal'   => null,
        'reply'      => '**' . $s['station_name'] . '** ' . $why . '. Want me to find another one nearby?',
        'chips'      => ['Find the nearest station', 'Show more stations'],
    ];
}
