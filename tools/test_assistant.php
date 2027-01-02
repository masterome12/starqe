<?php
/**
 * Rule-engine accuracy harness.
 *
 *   php tools/test_assistant.php          summary + failures
 *   php tools/test_assistant.php -v       every case
 *
 * The corpus deliberately contains phrasings that were NOT written into
 * the pattern table. A matcher scored only against its own keyword list
 * reports near-100% and tells you nothing; the point of this file is to
 * find the gaps, so a failure here is a result, not a broken test.
 */
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require __DIR__ . '/../config/config.php';
require __DIR__ . '/../includes/assistant.php';

$verbose = in_array('-v', $argv ?? [], true);

// [input, expected intent]
$CASES = [
    // ── find_nearest ────────────────────────────────────────
    ['nearest station', 'find_nearest'],
    ['closest charger', 'find_nearest'],
    ['where can i charge', 'find_nearest'],
    ['stations near me', 'find_nearest'],
    ['show me stations', 'find_nearest'],
    ['find a station', 'find_nearest'],
    ['saan may charger', 'find_nearest'],
    ['saan may malapit na charger', 'find_nearest'],
    ['malapit na station', 'find_nearest'],
    ['where is the nearest ev station', 'find_nearest'],
    ['any chargers nearby', 'find_nearest'],
    ['i need to charge my car', 'find_nearest'],
    ['looking for a charging station', 'find_nearest'],
    ['find me a dc fast charger', 'find_nearest'],
    ['charging stations in pasig', 'find_nearest'],
    ['is there a charger around here', 'find_nearest'],
    ['hanap ng charging station', 'find_nearest'],
    ['show available stations', 'find_nearest'],

    // ── book_nearest ────────────────────────────────────────
    ['book the nearest station', 'book_nearest'],
    ['book nearest', 'book_nearest'],
    ['reserve the nearest charger', 'book_nearest'],
    ['book a charger', 'book_nearest'],
    ['book a station', 'book_nearest'],
    ['book me a slot', 'book_nearest'],
    ['pa book', 'book_nearest'],
    ['magpabook ng charger', 'book_nearest'],
    ['book the closest one', 'book_nearest'],
    ['reserve a slot for me', 'book_nearest'],
    ['i want to book a charging station', 'book_nearest'],
    ['can you book the nearest station for me', 'book_nearest'],
    ['book a station for 2 hours', 'book_nearest'],
    ['schedule a charging slot', 'book_nearest'],
    ['book me the closest charger tomorrow at 3pm', 'book_nearest'],
    ['reserve a port', 'book_nearest'],

    // ── my_bookings ─────────────────────────────────────────
    ['my bookings', 'my_bookings'],
    ['my booking', 'my_bookings'],
    ['show my bookings', 'my_bookings'],
    ['what did i book', 'my_bookings'],
    ['upcoming bookings', 'my_bookings'],
    ['my reservations', 'my_bookings'],
    ['booking ko', 'my_bookings'],
    ['list my reservations', 'my_bookings'],
    ['view my schedule', 'my_bookings'],
    ['do i have any bookings', 'my_bookings'],

    // ── cancel_booking ──────────────────────────────────────
    ['cancel my booking', 'cancel_booking'],
    ['cancel booking', 'cancel_booking'],
    ['cancel my reservation', 'cancel_booking'],
    ['i want to cancel', 'cancel_booking'],
    ['kanselahin ang booking', 'cancel_booking'],
    ['cancel the reservation please', 'cancel_booking'],
    ['drop my booking', 'cancel_booking'],

    // ── price_query ─────────────────────────────────────────
    ['how much', 'price_query'],
    ['magkano', 'price_query'],
    ['how much per kwh', 'price_query'],
    ['what is the price', 'price_query'],
    ['price per kwh', 'price_query'],
    ['charging cost', 'price_query'],
    ['how much does it cost to charge', 'price_query'],
    ['magkano ang bayad', 'price_query'],
    ['what are the rates', 'price_query'],
    ['how much per hour', 'price_query'],

    // ── favorites ───────────────────────────────────────────
    ['my favorites', 'favorites'],
    ['saved stations', 'favorites'],
    ['my saved stations', 'favorites'],
    ['favorite stations', 'favorites'],
    ['show my favourites', 'favorites'],
    ['paborito', 'favorites'],

    // ── greeting ────────────────────────────────────────────
    ['hi', 'greeting'],
    ['hello', 'greeting'],
    ['hey', 'greeting'],
    ['good morning', 'greeting'],
    ['kumusta', 'greeting'],
    ['hello there', 'greeting'],

    // ── help ────────────────────────────────────────────────
    ['help', 'help'],
    ['what can you do', 'help'],
    ['how does this work', 'help'],
    ['tulong', 'help'],
    ['what can you help me with', 'help'],

    // ── station_count ───────────────────────────────────────
    ['how many ev stations do we have', 'station_count'],
    ['how many stations', 'station_count'],
    ['how many chargers', 'station_count'],
    ['total stations', 'station_count'],
    ['number of stations', 'station_count'],
    ['ilan ang stations', 'station_count'],
    ['how many stations are there', 'station_count'],
    ['count of stations', 'station_count'],

    // ── station_report ──────────────────────────────────────
    ['report on each station for the year of 2026', 'station_report'],
    ['station report', 'station_report'],
    ['usage report', 'station_report'],
    ['yearly report', 'station_report'],
    ['show me a report', 'station_report'],
    ['busiest station', 'station_report'],
    ['station statistics', 'station_report'],
    ['booking report for 2026', 'station_report'],

    // ── about the site ──────────────────────────────────────
    ['what is starqe', 'about_app'],
    ['what is this website', 'about_app'],
    ['what does this app do', 'about_app'],
    ['tell me about starqe', 'about_app'],
    ['how do i book', 'how_to_book'],
    ['how does booking work', 'how_to_book'],
    ['paano magbook', 'how_to_book'],
    ['what is the booking process', 'how_to_book'],
    ['what cities do you cover', 'coverage_areas'],
    ['which areas do you cover', 'coverage_areas'],
    ['where do you operate', 'coverage_areas'],
    ['difference between ac and dc', 'charger_types'],
    ['ac vs dc', 'charger_types'],
    ['what is dc fast charging', 'charger_types'],
    ['how do i change my password', 'account_help'],
    ['update my profile', 'account_help'],

    // ── sidebar pages ───────────────────────────────────────
    ['what is the siting optimiser', 'page_help'],
    ['siting optimizer', 'page_help'],
    ['coverage planner', 'page_help'],
    ['urban planner', 'page_help'],
    ['what is the urban planner', 'page_help'],
    ['open the urban planner', 'page_help'],
    ['live map', 'page_help'],
    ['manage stations', 'page_help'],
    ['manage users', 'page_help'],
    ['manage bookings', 'page_help'],
    ['reports page', 'page_help'],
    ['what is the dashboard', 'page_help'],
    ['take me to the map', 'page_help'],
    ['where should we build', 'page_help'],
    ['open the coverage planner', 'page_help'],
    // Page questions must not swallow the charging questions that share
    // their vocabulary — this is what the generic "where is the" fragment
    // broke when it was an exact phrase.
    ['where is the nearest ev station', 'find_nearest'],
    ['find a station', 'find_nearest'],
    ['how many stations', 'station_count'],
    ['my bookings', 'my_bookings'],

    // ── history ─────────────────────────────────────────────
    ['my activity', 'history_log'],
    ['activity log', 'history_log'],
    ['activity history', 'history_log'],
    ['what did i do', 'history_log'],
    ['recent activity', 'history_log'],
    ['show my history', 'history_log'],
    ['my logs', 'history_log'],
    ['audit log', 'history_log'],
    ['last login', 'login_history'],
    ['when did i last log in', 'login_history'],
    ['login history', 'login_history'],
    ['failed logins', 'login_history'],
    // The long phrase must beat account_help's shorter "my account".
    ['has anyone accessed my account', 'login_history'],
    ['was my account accessed', 'login_history'],
    ['did anyone else log in', 'login_history'],
    // ...without dragging genuine account questions along with it.
    ['change my password', 'account_help'],
    ['my account', 'account_help'],

    // ── report_issue (must beat station_report) ─────────────
    ['how do i report a broken station', 'report_issue'],
    ['this charger is broken', 'report_issue'],
    ['report a problem', 'report_issue'],
    ['the station is not working', 'report_issue'],
    ['sira ang charger', 'report_issue'],

    // ── must NOT match anything ─────────────────────────────
    ['asdfghjkl', 'fallback'],
    ['', 'fallback'],
    ['the weather is nice today', 'fallback'],
    ['what is the capital of japan', 'fallback'],
    ['12345', 'fallback'],
    ['tell me a joke', 'fallback'],
];

$pass = 0; $fails = [];
foreach ($CASES as [$text, $want]) {
    [$got, $conf] = aiMatch(aiNorm($text));
    $ok = $got === $want;
    $ok ? $pass++ : $fails[] = [$text, $want, $got, $conf];
    if ($verbose) printf("  %s  %-48s want=%-15s got=%-15s %.1f\n", $ok ? 'ok  ' : 'FAIL', '"' . $text . '"', $want, $got, $conf);
}

$total = count($CASES);
printf("\n== intent matching ==\n  %d/%d passed (%.1f%%)\n", $pass, $total, $pass / $total * 100);
if ($fails) {
    printf("\n  %d failures:\n", count($fails));
    foreach ($fails as [$t, $w, $g, $c]) printf("    %-50s want=%-15s got=%-15s conf=%.1f\n", '"' . $t . '"', $w, $g, $c);
}

// ── Holdout ─────────────────────────────────────────────────
// Written after the matcher was last tuned, and never used to adjust it.
// The set above can be made to pass by adding keywords until it does;
// this one is the check against having done exactly that.
$HOLDOUT = [
    ['where do i plug in',            'find_nearest'],
    ['any available ports right now', 'find_nearest'],
    ['i want to charge',              'find_nearest'],
    ['ev charger locations',          'find_nearest'],
    ['nearest ac station please',     'find_nearest'],
    ['reserve me something close by', 'book_nearest'],
    ['schedule a charge for tonight', 'book_nearest'],
    ['book one in makati',            'book_nearest'],
    ['can i reserve a port now',      'book_nearest'],
    ['whats my schedule',             'my_bookings'],
    ['check my reservations',         'my_bookings'],
    ['scrap my reservation',          'cancel_booking'],
    ['void my booking',               'cancel_booking'],
    ['price of charging',             'price_query'],
    ['rate per hour',                 'price_query'],
    ['list my saved stations',        'favorites'],
    ['good evening',                  'greeting'],
    ['what do you do',                'help'],
    ['i hate traffic in manila',      'fallback'],
    ['whats for lunch',               'fallback'],
    ['who is the president',          'fallback'],
];
$hp = 0; $hf = [];
foreach ($HOLDOUT as [$text, $want]) {
    [$got, $conf] = aiMatch(aiNorm($text));
    $got === $want ? $hp++ : $hf[] = [$text, $want, $got, $conf];
}
printf("\n== holdout (unseen phrasings) ==\n  %d/%d passed (%.1f%%)\n", $hp, count($HOLDOUT), $hp / count($HOLDOUT) * 100);
foreach ($hf as [$t, $w, $g, $c]) printf("    %-40s want=%-15s got=%-15s conf=%.1f\n", '"' . $t . '"', $w, $g, $c);

// ── Negation and thin input ─────────────────────────────────
// A keyword matcher reads "do not book" exactly as it reads "book".
// None of these may resolve to an action intent.
$NEG = [
    'do not book anything yet',
    'dont book it',
    'dont cancel my booking',
    'book',          // one bare word must not produce a priced proposal
];
$np = 0; $nf = [];
foreach ($NEG as $text) {
    [$got, $conf] = aiMatch(aiNorm($text));
    in_array($got, ['book_nearest', 'cancel_booking'], true) ? $nf[] = [$text, $got, $conf] : $np++;
}
printf("\n== negation / thin input ==\n  %d/%d suppressed\n", $np, count($NEG));
foreach ($nf as [$t, $g, $c]) printf("    FAIL %-34s acted on as %s (%.1f)\n", '"' . $t . '"', $g, $c);

// Sentences that mention charging but are not requests the assistant
// handles. Printed, never asserted — they document what the inference
// rule does with them so a regression is visible.
printf("\n== observed behaviour on out-of-scope input ==\n");
foreach (['my car is charging right now', 'this charger is broken', 'how do i report a broken station'] as $t) {
    [$g, $c] = aiMatch(aiNorm($t));
    printf("    %-38s -> %-14s conf=%.1f\n", '"' . $t . '"', $g, $c);
}

// ── Knowledge-base retrieval ────────────────────────────────
// The gate, not the content. A corpus of 1,100 entries always has a
// top-scoring row, so what matters is that it declines when the question
// is not one of them — and that admin-only entries stay admin-only.
$kbFail = 0;
if (dbOne("SHOW TABLES LIKE 'kb_entries'")) {
    $total = (int)(dbOne('SELECT COUNT(*) c FROM kb_entries')['c'] ?? 0);
    printf("\n== knowledge base (%d entries) ==\n", $total);

    // Must retrieve.
    foreach ([
        'how do i export station data',
        'why is my station not showing on the map',
        'how do i view recent activities',
        'what reports can i generate',
        'can i filter bookings by status',
    ] as $q) {
        if (!aiKbSearch($q, false)) { printf("    FAIL no match for \"%s\"\n", $q); $kbFail++; }
    }

    // Must decline. These score non-zero on relevance alone — the
    // content-word overlap gate is what rejects them.
    foreach ([
        'tell me a joke',
        'what is the capital of japan',
        'who is the president',
        'whats for lunch',
        'asdfghjkl',
    ] as $q) {
        $r = aiKbSearch($q, false);
        if ($r) { printf("    FAIL answered noise \"%s\" with %s (ov=%.2f)\n", $q, $r['intent'], $r['overlap']); $kbFail++; }
    }

    // Admin-only entries must not reach a non-admin caller.
    $leak = dbOne("SELECT question FROM kb_entries WHERE admin_only=1 LIMIT 1");
    if ($leak) {
        $asUser = aiKbSearch($leak['question'], false);
        if ($asUser && (int)($asUser['admin_only'] ?? 0) === 1) {
            printf("    FAIL admin-only entry returned to a non-admin\n"); $kbFail++;
        }
        if (!aiKbSearch($leak['question'], true)) {
            printf("    FAIL admin caller could not retrieve an admin entry\n"); $kbFail++;
        }
    }
    // Live answers replacing hedged corpus entries. 190 of the 1,100
    // imported answers hedge; these are the ones this system can answer
    // with a real figure, or can honestly say it does not have.
    $liveFail = 0;
    foreach (['dash_count_pending_bookings', 'dash_count_approved_bookings', 'dash_count_cancelled_bookings',
              'dash_count_completed_bookings', 'dash_count_todays_bookings', 'dash_count_admin_users',
              'dash_count_active_users', 'dash_count_inactive_users', 'dash_count_maintenance_stations',
              'booking_max', 'booking_min', 'booking_advance', 'siting_max_coverage',
              'dash_count_rejected_bookings', 'dash_count_candidate_sites', 'dash_count_saved_scenarios'] as $i) {
        if (aiKbLive($i, true) === null) { printf("    FAIL no live answer for %s\n", $i); $liveFail++; }
    }
    // An unmapped intent must fall through to the stored answer rather
    // than inventing one.
    if (aiKbLive('map_overview', true) !== null) { printf("    FAIL live answer invented for an unmapped intent\n"); $liveFail++; }
    $kbFail += $liveFail;
    printf("  live answers: %s\n", $liveFail ? "$liveFail missing" : '16 hedged entries answered from live data');
    printf("  %s\n", $kbFail ? "$kbFail failures" : 'retrieval gate ok — answers real questions, declines noise, respects admin scope');
} else {
    printf("\n== knowledge base ==\n  skipped (kb_entries not present)\n");
}

// ── Entity extraction ───────────────────────────────────────
$E = [
    ['book a station for 2 hours',            ['duration_hours' => 2]],
    ['book tomorrow at 3pm',                  ['date' => date('Y-m-d', strtotime('+1 day')), 'time' => '15:00']],
    ['book today at 15:30',                   ['date' => date('Y-m-d'), 'time' => '15:30']],
    ['find a dc fast charger',                ['charging_type' => 'DC']],
    ['find an ac charger',                    ['charging_type' => 'AC']],
    ['stations in pasig',                     ['city' => 'Pasig']],
    ['book at 9am for 3 hrs',                 ['time' => '09:00', 'duration_hours' => 3]],
    ['book bukas ng 10pm',                    ['date' => date('Y-m-d', strtotime('+1 day')), 'time' => '22:00']],
    ['book at 12am',                          ['time' => '00:00']],
    ['book at 12pm',                          ['time' => '12:00']],
    ['report on each station for the year of 2026', ['year' => 2026]],
    ['station report for this year',          ['year' => (int)date('Y')]],
    ['usage report last year',                ['year' => (int)date('Y') - 1]],
];
$ep = 0; $ef = [];
foreach ($E as [$text, $want]) {
    $got = aiEntities(aiNorm($text));
    $ok = true;
    foreach ($want as $k => $v) if (($got[$k] ?? null) !== $v) $ok = false;
    $ok ? $ep++ : $ef[] = [$text, $want, $got];
}
printf("\n== entity extraction ==\n  %d/%d passed\n", $ep, count($E));
foreach ($ef as [$t, $w, $g]) {
    printf("    \"%s\"\n      want %s\n      got  %s\n", $t, json_encode($w), json_encode($g));
}

// ── Slot suggestion invariant ───────────────────────────────
// Every suggested slot must be in the future, or api/bookings.php will
// reject the proposal the user just agreed to.
$bad = 0;
for ($i = 0; $i < 48; $i++) {
    $s = aiNextSlot([]);
    if (new DateTime($s['date'] . ' ' . $s['time']) <= new DateTime()) $bad++;
}
printf("\n== slot suggestion ==\n  %s (%d/48 in the past)\n", $bad ? 'FAIL' : 'ok — always future', $bad);

// ── Whole route ─────────────────────────────────────────────
// What the site actually does with a message: aiMatch above is only one
// step of it. "Which stations are open in Makati?" passed every test in
// this file while the site answered it with a help article, because
// nothing here covered the choice between the two.
// [message, intent, entities it must carry, part of the named station]
$ROUTE = [
    ['Which stations are open in Makati?',     'find_nearest',  ['city' => 'Makati']],
    ['cheapest charger in makati',             'find_nearest',  ['city' => 'Makati', 'sort' => 'price']],
    ['what is the cheapest dc charger',        'find_nearest',  ['charging_type' => 'DC', 'sort' => 'price']],
    ['fastest charger in quezon city',         'find_nearest',  ['city' => 'Quezon City', 'sort' => 'power']],
    ['stations in qc',                         'find_nearest',  ['city' => 'Quezon City']],
    ['chargers in cebu',                       'find_nearest',  ['city' => 'Cebu City']],
    ['may charger ba sa parañaque',            'find_nearest',  ['city' => 'Paranaque']],
    ['do you have stations in bulacan',        'find_nearest',  ['region' => 'Bulacan']],
    ['how about metro manila',                 'find_nearest',  ['region' => 'Metro Manila']],
    ['makati',                                 'find_nearest',  ['city' => 'Makati']],
    ['nearst staion',                          'find_nearest',  []],
    ['stations open now',                      'find_nearest',  []],
    ['which stations are full',                'find_nearest',  ['status' => 'full']],
    ['which stations are under maintenance',   'find_nearest',  ['status' => 'maintenance']],
    ['free charging stations',                 'find_nearest',  ['free' => '1']],
    ['ac mobility stations in pasig',          'find_nearest',  ['operator' => 'AC Mobility', 'charging_type' => null]],
    ['how can i find a station in pasig',      'find_nearest',  ['city' => 'Pasig']],
    ['how much is charging in pasig',          'price_query',   ['city' => 'Pasig']],
    ['magkano sa pasig',                       'price_query',   ['city' => 'Pasig']],
    ['how many stations in pasig',             'station_count', ['city' => 'Pasig']],
    ['how many free ports in manila',          'station_count', ['city' => 'Manila']],
    ['is SM Megamall available',               'station_info',  [], 'Megamall'],
    ['how much at Glorietta 4',                'station_info',  [], 'Glorietta'],
    ['directions to Greenbelt 5',              'station_info',  [], 'Greenbelt'],
    ['book sm megamall tomorrow at 3pm',       'book_nearest',  ['time' => '15:00'], 'Megamall'],
    ['book it',                                'book_which',    []],
    ['dont book anything',                     'declined',      []],
    ['how do i book a station',                'how_to_book',   []],
    ['can i pay with gcash',                   'payment_info',  []],
    ['is it open 24 hours',                    'hours_info',    []],
    ['what is my total spending',              'my_spending',   []],
    ['book sm megmall fridey',                 'book_nearest',  [], 'Megamall'],
    // The assistant's own suggestion buttons.
    ['Find stations instead',                  'find_nearest',  []],
    ['Show all stations',                      'find_nearest',  []],
    ['Find another station',                   'find_nearest',  []],
    ['Find any station',                       'find_nearest',  []],
    ['Book the nearest station tomorrow',      'book_nearest',  []],
    ['how do i register',                      'register_info', []],
    ['which city has the most stations',       'coverage_areas', []],
    ['thanks',                                 'thanks',        []],
    ['change my password',                     'account_help',  []],
    // Questions about using the site belong to the help articles.
    ['how do i export station data',           'kb', []],
    ['can i filter the map by stations open now', 'kb', []],
    ['how do i add a station',                 'kb', []],
    ['how do i resolve a double booking completely', 'kb', []],
    // Must not become a search just because a city is mentioned.
    ['i hate traffic in manila',               'fallback', []],
];
$rf = [];
foreach ($ROUTE as $c) {
    $got = aiRoute($c[0], false);
    $bad2 = $got['intent'] !== $c[1];
    foreach ($c[2] as $k => $v) if (($got['entities'][$k] ?? null) !== $v) $bad2 = true;
    if (isset($c[3]) && (count($got['stations']) !== 1 || strpos($got['stations'][0]['station_name'], $c[3]) === false)) $bad2 = true;
    if ($bad2) $rf[] = [$c[0], $c[1], $got['intent'], json_encode($got['entities']), implode(', ', array_column($got['stations'], 'station_name'))];
}
// Records and planning. [message, op, list or plan kind, filters or
// settings that must be present, own rows only]
$OPS = [
    ['history logs',                              'list', 'history',  [], false],
    ['history logs today',                        'list', 'history',  ['period' => 'today'], false],
    ['my history logs',                           'list', 'history',  [], true],
    ['who logged in today',                       'list', 'history',  ['kind' => 'LOGIN'], false],
    ['list of users',                             'list', 'users',    [], false],
    ['can i see all users',                       'list', 'users',    [], false],
    ['disabled users',                            'list', 'users',    ['status' => 'disabled'], false],
    ['reports',                                   'list', 'reports',  [], false],
    ['pending reports',                           'list', 'reports',  ['status' => 'pending'], false],
    ['all bookings',                              'list', 'bookings', [], false],
    ['show all bookings not only nearest',        'list', 'bookings', [], false],
    ['all my bookings',                           'list', 'bookings', [], true],
    ['bookings in pasig',                         'list', 'bookings', ['city' => 'Pasig'], false],
    ['coverage in pasig',                         'plan', 'summary',  ['city' => 'Pasig']],
    ['what percentage of people have a charger nearby', 'plan', 'summary', []],
    ['which areas have no charger',               'plan', 'gaps',     []],
    ['which barangays are uncovered within 1.5 km', 'plan', 'gaps',   ['radius' => 1.5]],
    ['which areas have too few ports',            'plan', 'thin',     []],
    ['is tondo covered',                          'plan', 'area',     []],
    ['which city has better coverage',            'plan', 'cities',   []],
    ['farthest area from a charger',              'plan', 'far',      []],
    ['how is coverage calculated',                'plan', 'rating',   []],
    ['does coverage use road distance',           'plan', 'rating',   []],
    ['where should we build next',                'plan', 'sites',    []],
    ['best 3 sites in pasig within 2 km',         'plan', 'sites',    ['p' => 3, 'city' => 'Pasig', 'radius' => 2.0]],
    ['how many stations are needed to cover 80% of people', 'plan', 'need', ['goal_pct' => 80]],
    ['should we build in tondo',                  'plan', 'area',     []],
    ['how does the siting optimiser work',        'plan', 'how',      []],
    ['does the optimiser consider traffic',    'plan', 'factors',  []],
    ['compare greedy and annealing',              'plan', 'compare',  []],
    // A goal instead of a number.
    ['what is the best specification for urban planning in pasig city to achieve efficiency', 'plan', 'strategy', ['city' => 'Pasig']],
    ['what is the plan for urban planning in pasig city to achieve efficiency', 'plan', 'strategy', ['city' => 'Pasig']],
    ['whats the best spesification for urban planing in pasig', 'plan', 'strategy', ['city' => 'Pasig']],
    ['paano magiging efficient ang pasig',        'plan', 'strategy', ['city' => 'Pasig']],
    ['how to reduce congestion at stations in pasig', 'plan', 'strategy', ['focus' => 'enough']],
    ['most cost effective plan for pasig',        'plan', 'strategy', ['city' => 'Pasig']],
    ['best plan for tondo',                       'plan', 'strategy', []],
    ['5 year plan for pasig city',                'plan', 'phases',   ['years' => 5]],
    ['what are the problems in pasig city charging', 'plan', 'diagnose', ['city' => 'Pasig']],
    ['is manila efficient in ev charging',        'plan', 'diagnose', ['city' => 'Manila']],
    ['what specs should a new station have',      'plan', 'spec',     []],
    ['what parameters should i use for pasig',    'plan', 'settings', ['city' => 'Pasig']],
    // What the Urban Planner page works out.
    ['which plan is best for 20 ports',           'plan', 'race',     ['ports' => 20]],
    ['rank the plans for Pasig using 16 ports',   'plan', 'race',     ['ports' => 16, 'city' => 'Pasig']],
    ['alin ang pinakamurang plano',               'plan', 'race',     ['order' => 'cheap']],
    ['what if we add 4 ports in tondo',           'plan', 'add',      ['ports' => 4]],
    ['what if SM City Manila closes',             'plan', 'close',    []],
    ['double the ports at SM City Manila',        'plan', 'resize',   ['ports' => 4]],
    ['which station matters most',                'plan', 'critical', ['order' => 'most']],
    ['how many ports does Tondo need',            'plan', 'needs',    []],
    ['compare Tondo and Sampaloc',                'plan', 'area',     []],
    ['Intramuros population',                     'plan', 'people',   []],
    ['top 3 most populated areas',                'plan', 'ranks',    ['p' => 3]],
    ['EVs in Manila in 5 years',                  'plan', 'demand',   ['years' => 5, 'city' => 'Manila']],
    ['assume 1% of people own an EV',             'plan', 'demand',   ['ev_rate' => 1]],
    ['how much is a 4 port DC station',           'plan', 'cost',     ['size' => 4, 'type' => 'dc']],
    ['magkano kung 20 ports',                     'plan', 'cost',     ['ports' => 20]],
    ['I have a budget of 20M for Manila',         'plan', 'budget',   ['budget' => 20000000, 'city' => 'Manila']],
    ['payback at 28 pesos per kwh',               'plan', 'payback',  ['price' => 28]],
    ['what assumptions are you using',            'plan', 'assume',   []],
    ['ok so what should we do',                   'plan', 'brief',    []],
];
$of = [];
foreach ($OPS as $c) {
    $got = aiRoute($c[0], true)['ops'] ?? null;
    $in  = $got['plan'] ?? $got['filters'] ?? [];
    $ok  = $got && $got['op'] === $c[1] && ($got['list'] ?? $got['plan']['kind'] ?? '') === $c[2] && (!isset($c[4]) || $got['mine'] === $c[4]);
    foreach ($c[3] as $k => $v) if (($in[$k] ?? null) != $v) $ok = false;
    if (!$ok) $of[] = "\"$c[0]\" -> " . json_encode($got);
    // Anyone else gets their own rows or no answer from here, never everyone's.
    $user = aiRoute($c[0], false)['ops'] ?? null;
    if ($user && ($user['op'] === 'plan' || ($user['op'] === 'list' && $user['list'] !== 'users' && !$user['mine']))) $of[] = "not an administrator: \"$c[0]\" -> " . json_encode($user);
}
// These still belong to the articles, pages and actions.
foreach (['how do i add a station' => 'kb', 'what is the siting optimiser' => 'page_help', 'open the coverage planner' => 'page_help',
          'manage users' => 'page_help', 'report a problem' => 'report_issue', 'my bookings' => 'my_bookings', 'cancel my booking' => 'cancel_booking',
          'when did i last log in' => 'login_history', 'which areas do you cover' => 'coverage_areas', 'station report for 2026' => 'station_report'] as $m => $want) {
    $g = aiRoute($m, true)['intent'];
    if ($g !== $want) $of[] = "\"$m\" want=$want got=$g";
}
// Planner articles, and questions the planner must leave alone.
foreach (['does the planner consider flood risk' => 'planner_flood', 'my plan disappeared' => 'planner_saved', 'why does the score go down' => 'planner_score',
          'can I import my own population data' => 'planner_edit_data', 'solar powered station' => 'planner_solar', 'land price in Tondo' => 'planner_not_tracked',
          'what does the evida law require' => 'planner_evida', 'There is a fire or electrical hazard at a charger' => 'ast_emergency',
          'Can I get it back after?' => 'map_delete_process', 'How do I turn a recommendation into a station?' => 'siting_apply'] as $m => $want) {
    $g = aiRoute($m, true)['kb']['intent'] ?? 'none';
    if ($g !== $want) $of[] = "\"$m\" want=$want got=$g";
}
foreach (['Tell me about EVIDA Charging - Ayala Ave' => 'station_info', 'how much per kwh' => 'price_query', 'what is the best charger in pasig' => 'find_nearest', 'best station in manila for me' => 'find_nearest',
          'where is the best place to charge in pasig' => 'find_nearest', 'cheapest station in pasig' => 'find_nearest'] as $m => $want) {
    $g = aiRoute($m, true)['intent'];
    if ($g !== $want) $of[] = "\"$m\" want=$want got=$g";
}
if ((aiRoute('show all stations', true)['entities']['any_status'] ?? '') !== '1')        $of[] = 'all stations left out the busy ones';
if (isset(aiRoute('show all available stations', true)['entities']['any_status']))       $of[] = 'available stations included the busy ones';
// An address finds its account, whatever the person is called.
$u = dbOne("SELECT user_id, email FROM users WHERE role='user' ORDER BY user_id DESC LIMIT 1");
if ($u) foreach (['%s', 'find user %s', 'who is %s?', 'show bookings of %s'] as $q) {
    $g = aiRoute(sprintf($q, $u['email']), true)['ops'] ?? [];
    if (($g['filters']['user_id'] ?? 0) !== $u['user_id']) $of[] = 'by email: ' . $q . ' ' . json_encode($g);
}
if ((aiRoute('find nobody@nowhere.example', true)['ops']['op'] ?? '') !== 'no_account')  $of[] = 'an unknown email was not reported';
if ($u && !empty(aiRoute('find user ' . $u['email'], false)['ops']['filters']['user_id'])) $of[] = 'a user looked up another account by email';
// A follow-up changes only what it mentions.
$pv = aiCleanContext(['plan' => ['kind' => 'sites', 'city' => 'Pasig', 'radius' => 1.5, 'p' => 3]]);
$g  = aiRoute('how about manila', true, $pv)['ops']['plan'] ?? [];
if (($g['city'] ?? '') !== 'Manila' || ($g['radius'] ?? 0) != 1.5 || ($g['kind'] ?? '') !== 'sites') $of[] = 'follow-up city: ' . json_encode($g);
$g  = aiRoute('within 2 km', true, $pv)['ops']['plan'] ?? [];
if (($g['radius'] ?? 0) != 2 || ($g['city'] ?? '') !== 'Pasig' || ($g['p'] ?? 0) !== 3)  $of[] = 'follow-up distance: ' . json_encode($g);
if (aiCleanPlan(['kind' => 'x']) !== null || aiCleanList(['status' => "x' OR 1=1", 'kind' => '%']) !== []) $of[] = 'tampered settings were accepted';
// A list can be asked about again, or narrowed.
$pl = aiCleanContext(['list' => ['list' => 'reports', 'filters' => ['status' => 'pending'], 'mine' => false]]);
foreach ([['which ones?', ['status' => 'pending']], ['how many are there', ['status' => 'pending']], ['only approved', ['status' => 'approved']], ['and this month', ['status' => 'pending', 'period' => 'this month']]] as [$m, $want]) {
    $g = aiRoute($m, true, $pl)['ops'] ?? [];
    if (($g['list'] ?? '') !== 'reports' || $g['filters'] != $want) $of[] = "after pending reports: \"$m\" " . json_encode($g);
}
if ((aiRoute('how do i book', true, $pl)['ops']['op'] ?? '') === 'list') $of[] = 'a new question was read as a follow-up to a list';
if (aiCleanContext(['list' => ['list' => 'passwords']]) !== []) $of[] = 'an unknown list was accepted from the browser';
foreach (['who made the most bookings' => ['users', 'sort', 'bookings'], 'what changed since last month' => ['history', 'period', 'since last month']] as $m => [$l, $k, $v]) {
    $g = aiRoute($m, true)['ops'] ?? [];
    if (($g['list'] ?? '') !== $l || ($g['filters'][$k] ?? '') !== $v) $of[] = "\"$m\" " . json_encode($g);
}
foreach (['give me the best plan', 'top 5 areas to build', 'How many EVs are there in Pasig?'] as $m) if (aiRoute($m, false)['intent'] !== 'admin_only') $of[] = "not told it is for administrators: \"$m\"";
foreach (['which ports are free in Pasig', 'how many stations in Pasig', 'nearest charger to Tondo'] as $m) if (aiRoute($m, false)['intent'] === 'admin_only') $of[] = "a driver was refused: \"$m\"";
// The official count, and plans whose stages add up to the plan they come from.
foreach (['Pasig' => [30, 803159], 'Manila' => [16, 1846513]] as $c => [$k, $sum]) {
    $r = dbOne('SELECT COUNT(*) AS n, SUM(population) AS p FROM barangays WHERE city=?', [$c]);
    if ((int)$r['n'] !== $k || (int)$r['p'] !== $sum) $of[] = "$c has $r[n] areas and $r[p] people, not the 2020 census";
    $w = planSimWorld($c, 1.0); $e = aiEfficientPlan($w, 2, .25); $steps = aiPlanProgress($w, $e['plan']); $end = end($steps);
    if (abs($end['near'] - $e['plan']['end']['near']) > 1e-9 || abs($end['enough'] - $e['plan']['end']['enough']) > 1e-9) $of[] = "$c: the stages do not add up to the plan";
    $runs = []; foreach ([4, 8, 20] as $b) $on = planSimRace($w, $b, 2, .25, $runs);
    if ($on !== planSimRace($w, 20, 2, .25)) $of[] = "$c: a plan that carries on differs from one started afresh";
    if ($e['next'] !== null && $e['next'] >= AI_WORTHWHILE) $of[] = "$c: stopped before the efficient point";
    $a = aiPlanAnswer(['kind' => 'strategy', 'city' => $c]); $g = aiRoute('how much would that cost', true, aiCleanContext($a['context']))['ops']['plan'] ?? [];
    if (($g['kind'] ?? '') !== 'cost' || ($g['ports'] ?? 0) !== $e['plan']['spent'] || ($g['city'] ?? '') !== $c) $of[] = "$c: the cost is for another plan " . json_encode($g);
}
// "There" is the area just asked about, and "that" is the plan.
$pv = aiCleanContext(['plan' => aiRoute('Ugong coverage', true)['ops']['plan']]);
$g  = aiRoute('what if we add 4 ports there', true, $pv)['ops']['plan'] ?? [];
if (($g['kind'] ?? '') !== 'add' || ($g['areas'] ?? []) != $pv['plan']['areas'] || ($g['ports'] ?? 0) != 4) $of[] = 'follow-up area: ' . json_encode($g);
$g  = aiRoute('how much would that cost', true, aiCleanContext(['plan' => ['kind' => 'race', 'ports' => 16, 'city' => 'Pasig']]))['ops']['plan'] ?? [];
if (($g['kind'] ?? '') !== 'cost' || ($g['ports'] ?? 0) != 16 || ($g['city'] ?? '') !== 'Pasig') $of[] = 'follow-up cost: ' . json_encode($g);
printf("\n== records and planning ==\n  %s\n", $of ? 'FAIL ' . implode("\n  FAIL ", $of) : count($OPS) . ' questions passed');

// ── The map and its data ────────────────────────────────────
// Reported by people testing as a guest, a driver and an administrator.
// [question, article, or the intent an article must not take it from]
$MAPQ = [
    ['how does the map get its data', 'map_data_process'], ['saan galing ang data ng mapa', 'map_data_source'],
    ['is the charger really free when the map says available', 'map_realtime_status'], ['i arrived and someone is using the port i booked', 'map_realtime_status'],
    ['if someone books does the map change', 'map_ports_process'], ['mali yung info ng station sa map, pano i report', 'map_report_how'],
    ['can other drivers see my bookings', 'map_booking_privacy'], ['who can see my location', 'map_location_privacy'], ['who can see my data', 'map_personal_data'],
    ['i need to move a pin thats in the wrong place', 'map_move_pin'], ['when i delete a station are its bookings deleted too', 'map_delete_process'],
    ['how long before a new station shows up', 'map_new_station'], ['bakit ayaw mag load ng map', 'map_blank'], ['diff between available and occupied', 'map_busy_vs_full'],
    ['what are the coordinates of sm city manila', 'station_info'], ['kailan na-update ang sm city manila', 'station_info'],
    // Later rounds of testers.
    ['how is the data on the live map processed from the database to the screen', 'map_data_process'], ['what api does the map call to load stations', 'map_api'],
    ['does the map keep track of where i drive', 'map_location_privacy'], ['what extra things can an admin see on the map that drivers cannot', 'map_roles'],
    ['what gets logged when i edit a station', 'map_log_process'], ['does the map work without logging in', 'map_guest_access'], ['total revenue this month', 'revenue'],
    ['what is our coverage in Mindanao', 'find_nearest'], ['pano mag reschedule ng booking', 'map_reschedule'], ['list stations that are offline', 'find_nearest'],
    ['is there a charger at Ayala Malls', 'station_info'], ['what does amber mean', 'map_marker_legend'],
    ['Do the available ports go down automatically when someone books?', 'map_ports_process'], ['Why was my latitude rejected?', 'map_add_process'],
    ['how to chnage the staus of a charger', 'map_edit_process'], ['waht happens if i delte a station', 'map_delete_process'], ['wher do you get teh station data', 'map_data_source'],
    ['is the map upated evry day', 'map_update_process'], ['Can other drivers see where I am on the map?', 'map_location_privacy'], ['why is the map asking for my location', 'map_location_why'],
    ['Bakit available sa map pero puno na pagdating ko?', 'map_realtime_status'], ['sarado na yung station pero nasa map pa rin, bakit?', 'map_report_closed'],
    ['Are ratings on the map from real drivers?', 'map_ratings'], ['how do I creat an acount', 'register_info'], ['most booked stations', 'station_report'],
    ['saan dapat magtayo ng susunod na station?', 'plan'], ['may mga bagong report ba?', 'list'], ['sino ang huling nag-login?', 'list'], ['book it tomorrow at 9am', 'book_which'],
    ['which stations are available', 'find_nearest'], ['how far is the nearest station', 'find_nearest'], ['show all stations in the country', 'find_nearest'],
    ['what are my bookings', 'my_bookings'], ['what is the price per kwh', 'price_query'], ['where are my saved stations', 'favorites'], ['duplicate users', 'list'], ['which drivers are on the map', 'list'],
    ['where can we add a charger', 'plan'], ['what do booking statuses mean', 'booking_statuses'], ['what does ac mean', 'charger_types'],
];
$mf = [];
foreach ($MAPQ as [$t, $want]) {
    $g   = aiRoute($t, true);
    $got = $g['intent'] === 'kb' ? $g['kb']['intent'] : $g['intent'];
    if ($got !== $want) $mf[] = "\"$t\" want=$want got=$got";
}
// After an answer about one station, "it" is that station, and a map question in between changes nothing.
$sm = aiCleanContext(['intent' => 'find_nearest', 'station_id' => 1]);
foreach (['how much is it', 'what are its coordinates', 'when was it last updated', 'how do i get there', 'may bakante ba doon ngayon', 'ilang kw yung charger doon'] as $t) {
    $g = aiRoute($t, false, $sm);
    if ($g['intent'] !== 'station_info' || ($g['stations'][0]['station_id'] ?? 0) !== 1) $mf[] = "\"$t\" after a station got={$g['intent']}";
}
// "The second one" after a list.
$g = aiRoute('tell me more about the second one', false, aiCleanContext(['intent' => 'find_nearest', 'shown' => [3, 7, 9]]));
if (($g['stations'][0]['station_id'] ?? 0) !== 7) $mf[] = 'the second one of a list';
printf("\n== map and its data ==\n  %s\n", $mf ? 'FAIL ' . implode("\n  FAIL ", $mf) : count($MAPQ) + 6 . ' questions passed');
// Follow-ups keep the last question's filters; a new city replaces the old.
$prev = aiCleanContext('{"intent":"price_query","filters":{"city":"Makati","charging_type":"DC"}}');
$got  = aiRoute('how about pasig', false, $prev);
if ($got['intent'] !== 'price_query' || ($got['entities']['city'] ?? '') !== 'Pasig' || ($got['entities']['charging_type'] ?? '') !== 'DC') {
    $rf[] = ['how about pasig (after DC prices in Makati)', 'price_query', $got['intent'], json_encode($got['entities']), ''];
}
// Context comes from the browser, so only known values may survive.
$dirty = aiCleanContext('{"intent":"drop","station_id":"4 OR 1=1","filters":{"city":"x\' OR 1=1","sort":"name; --","status":"busy"}}');
if ($dirty !== ['filters' => ['status' => 'busy']]) $rf[] = ['tampered context', 'cleaned', json_encode($dirty), '', ''];
printf("\n== whole route ==\n  %d/%d passed\n", count($ROUTE) + 2 - count($rf), count($ROUTE) + 2);
foreach ($rf as [$t, $w, $g, $x, $n]) printf("    FAIL \"%s\" want=%s got=%s %s %s\n", $t, $w, $g, $x, $n);

// ── Slots against a fixed clock ─────────────────────────────
// Saturday 26 December 2026, 3:10 PM. [wanted, expected start, has a note]
$now = new DateTime('2026-12-26 15:10');
$SLOTS = [
    [[],                                              '2026-12-26 15:30', false],
    [['time' => '09:00'],                             '2026-12-27 09:00', false],
    [['date' => '2026-12-26', 'time' => '13:00'],     '2026-12-26 15:30', true],
    [['date' => '2026-12-28', 'time' => '01:00'],     '2026-12-28 06:00', true],
    [['date' => '2026-12-28', 'time' => '23:30'],     '2026-12-29 06:00', true],
    [['date' => '2026-12-28'],                        '2026-12-28 15:30', false],
];
$sf = [];
foreach ($SLOTS as [$want, $start, $note]) {
    $g = aiNextSlot($want, $now);
    if ("$g[date] $g[time]" !== $start || ($g['note'] !== '') !== $note) $sf[] = json_encode($want) . " -> $g[date] $g[time] '$g[note]', want $start";
}
$late = aiNextSlot([], new DateTime('2026-12-26 23:50'));
if ("$late[date] $late[time]" !== '2026-12-27 06:00') $sf[] = "late night -> $late[date] $late[time]";
if (empty(aiNextSlot(['date' => '2027-06-01', 'time' => '10:00'], $now)['too_far'])) $sf[] = 'a date months away was accepted';
printf("\n== slots, fixed clock ==\n  %s\n", $sf ? 'FAIL ' . implode("\n  FAIL ", $sf) : (count($SLOTS) + 2) . ' passed');

exit($of || $mf || $rf || $sf || $fails || $ef || $hf || $nf || $kbFail || $bad ? 1 : 0);
