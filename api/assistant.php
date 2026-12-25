<?php
require_once '../config/config.php';
require_once '../includes/assistant.php';
header('Content-Type: application/json; charset=UTF-8');

// Guests may chat and search — only booking needs an account, and that is
// enforced per-intent below rather than by locking the whole endpoint.
if ($_SERVER['REQUEST_METHOD'] !== 'POST') jsonOut(false, 'POST only', null, 405);
requireCsrf();
// The assistant reports booking status in several answers, so it needs
// the same retirement pass the bookings page runs. Self-throttling, so
// this costs nothing on all but one request per few minutes.
sweepStaleBookings();

// How many station cards one answer shows. Small enough that a reply
// stays readable in a chat column, with paging for the rest.
const AI_PAGE = 5;

// Builds the station-list answer for both the first page and every page
// after it, so "show more" cannot drift away from the original question's
// filters the way a plain-text chip did.
function aiStationPage(array $filters, ?float $lat, ?float $lng, int $offset): array {
    $rows  = aiFindStations($filters, $lat, $lng, AI_PAGE, $offset);
    $total = aiCountStations($filters);
    $shown = $offset + count($rows);
    $left  = max(0, $total - $shown);

    // The connector is an adjective and the place is a phrase, so they sit
    // on opposite sides of the noun: "3 available DC stations in Pasig",
    // not "3 available stations DC in Pasig".
    $type  = !empty($filters['charging_type']) ? $filters['charging_type'] . ' ' : '';
    $place = '';
    if (!empty($filters['barangay']))  $place = ' in ' . $filters['barangay'];
    elseif (!empty($filters['city']))  $place = ' in ' . $filters['city'];
    $scope = $place;

    $out = ['cards' => $rows, 'total' => $total, 'shown' => $shown, 'remaining' => $left,
            'context' => ['filters' => $filters, 'offset' => $shown]];

    if (!$rows) {
        $out['reply'] = $offset > 0
            ? 'That is all of them — no more stations to show.'
            : 'I could not find an available station matching that right now. Every nearby charger may be busy or under maintenance.';
        $out['chips'] = $offset > 0 ? ['Book the nearest station', 'How much per kWh?'] : ['Show all stations', 'Find a DC fast charger'];
        return $out;
    }

    if ($offset > 0) {
        $out['reply'] = 'Here are ' . count($rows) . ' more' . $scope . ' — ' . $shown . ' of ' . $total . ' so far.';
    } elseif ($lat === null) {
        $out['reply'] = 'There are **' . $total . ' available ' . $type . 'station' . ($total === 1 ? '' : 's') . '**' . $scope
            . '. Showing the first ' . count($rows) . ' — share your location and I can sort them by how close they actually are.';
    } else {
        $top = $rows[0];
        $out['reply'] = 'The closest available ' . $type . 'station is **' . $top['station_name'] . '**, '
            . number_format((float)$top['distance'], 1) . ' km away. There are **' . $total . '**'
            . $scope . ' in total — here are the nearest ' . count($rows) . '.';
    }

    // A paging chip only appears when there is genuinely another page, and
    // it carries the action rather than words for the matcher to re-read.
    $chips = [];
    if ($left > 0) {
        $chips[] = ['label' => 'Show ' . min(AI_PAGE, $left) . ' more (' . $left . ' left)',
                    'action' => 'more_stations'];
    }
    $chips[] = 'How much per kWh?';
    if ($left === 0 && $offset > 0) $chips[] = 'Book the nearest station';
    $out['chips'] = $chips;
    return $out;
}

// ── Explicit UI actions ─────────────────────────────────────
// Tapping a station card is not a sentence, so it does not go anywhere
// near the intent matcher. The id arrives from a card this endpoint
// rendered, but it is still re-read from the table here and re-checked
// by api/bookings.php on confirm — a client is never trusted to describe
// what it is booking, only to name which row it picked.
// Read before the action handlers below, which need them too. The
// browser sends coordinates only when the user has granted location;
// absent is normal, not an error, and aiFindStations falls back cleanly.
$lat = isset($_POST['lat']) && $_POST['lat'] !== '' ? (float)$_POST['lat'] : null;
$lng = isset($_POST['lng']) && $_POST['lng'] !== '' ? (float)$_POST['lng'] : null;

// Next page of an existing station list. The filters travel with the
// request rather than being re-derived from text, so paging keeps the
// city, barangay and connector the original question asked for.
if (($_POST['action'] ?? '') === 'more_stations') {
    $filters = [];
    foreach (['city', 'barangay', 'charging_type'] as $k) {
        $v = trim((string)($_POST[$k] ?? ''));
        if ($v !== '') $filters[$k] = $v;
    }
    $page = aiStationPage($filters, $lat, $lng, intVal($_POST['offset'] ?? 0));
    jsonOut(true, 'ok', [
        'intent' => 'find_nearest', 'confidence' => 1, 'bookings' => [], 'proposal' => null,
        'reply' => $page['reply'], 'cards' => $page['cards'], 'chips' => $page['chips'],
        'context' => $page['context'],
    ]);
}

if (($_POST['action'] ?? '') === 'book_station') {
    if (!isUser()) {
        jsonOut(true, 'ok', ['intent' => 'book_nearest', 'confidence' => 1, 'cards' => [], 'proposal' => null,
            'reply' => 'You will need an account to book — it takes about a minute. Want to register?',
            'chips' => ['Register', 'Find stations instead']]);
    }
    $sid = intVal($_POST['station_id'] ?? 0);
    $s   = $sid ? dbOne('SELECT ' . STATION_COLUMNS . ',NULL AS distance FROM stations WHERE station_id=?', [$sid]) : null;
    if (!$s) jsonOut(false, 'That station is no longer listed.', null, 404);

    // Re-checked rather than assumed: the card may have been on screen a
    // while, and the station can have filled up or gone offline since.
    if ($s['status'] === 'maintenance')        jsonOut(true, 'ok', aiRefusal($s, 'is under maintenance right now'));
    if ((int)$s['available_ports'] < 1)        jsonOut(true, 'ok', aiRefusal($s, 'has no free ports at the moment'));
    if ($s['status'] !== 'available')          jsonOut(true, 'ok', aiRefusal($s, 'is not accepting bookings right now'));

    $slot = aiNextSlot([]);
    $cfg  = getSettings();
    $hrs  = 1;
    jsonOut(true, 'ok', [
        'intent' => 'book_nearest', 'confidence' => 1, 'cards' => [], 'chips' => [],
        'reply'  => 'Here is the slot I would reserve at **' . $s['station_name'] . '**. Check it over and confirm when you are ready.',
        'proposal' => [
            'station_id'     => (int)$s['station_id'],
            'station_name'   => $s['station_name'],
            'address'        => $s['address'],
            'place'          => trim(($s['barangay'] ? $s['barangay'] . ', ' : '') . $s['city']),
            'distance'       => null,
            'charging_type'  => $s['charging_type'],
            'power_capacity' => (float)$s['power_capacity'],
            'price_per_kwh'  => (float)$s['price_per_kwh'],
            'booking_date'   => $slot['date'],
            'booking_time'   => $slot['time'],
            'duration_hours' => $hrs,
            'estimate'       => aiEstimate($s, $hrs),
        ],
    ]);
}

$message = trim((string)($_POST['message'] ?? ''));
if ($message === '')            jsonOut(false, 'Say something and I will help.');
if (mb_strlen($message) > 500)  jsonOut(false, 'That message is a bit long — try asking in a sentence or two.');

$norm              = aiNorm($message);
[$intent, $conf]   = aiMatch($norm);
$entities          = aiEntities($norm);

// ── Arbitration between the two matchers ────────────────────
// Several intents match on two groups of common words, so "how" plus
// "do" claimed every "how do I ..." question and "station" alone was
// enough to infer a search. Those matches score 0.6 or less, which is
// the matcher saying it recognised a shape rather than a question.
//
// When the corpus has a strongly overlapping entry and the intent match
// is only that weak, the corpus is the better answer — it matched the
// user's actual words. A confident intent match is never overridden, so
// live-data answers keep their precedence.
if ($conf <= 0.6) {
    // The bar is two-thirds of the user's content words. Written as 0.6
    // rather than 0.67 because the common case is literally 2 words out
    // of 3, and 0.66666... is not >= 0.67 — a threshold that excluded
    // precisely the value it was meant to admit.
    $early = aiKbSearch($message, isAdmin());
    if ($early && $early['overlap'] >= 0.6) {
        // A real figure beats the stored hedge whenever this system can
        // produce one.
        $live = aiKbLive($early['intent'], isAdmin());
        jsonOut(true, 'ok', [
            'intent' => 'kb:' . $early['intent'], 'confidence' => round((float)$early['overlap'], 2),
            'reply'  => $live ?? $early['answer'], 'cards' => [], 'bookings' => [], 'proposal' => null,
            'context' => null,
            'chips'  => array_merge(
                array_map(fn($a) => mb_strlen($a['question']) > 48
                    ? mb_substr($a['question'], 0, 45) . '…' : $a['question'], $early['alternatives']),
                ['What else can I ask?']
            ),
        ]);
    }
}

// Everything below fills this shape. `cards` render as station tiles,
// `proposal` renders as a confirm-before-booking card, `chips` are the
// tappable follow-ups that keep a conversation moving without typing.
$out = ['intent' => $intent, 'confidence' => $conf, 'reply' => '', 'cards' => [],
        'bookings' => [], 'proposal' => null, 'chips' => [], 'context' => null];

$DEFAULT_CHIPS = ['Find the nearest station', 'Book the nearest station', 'My bookings', 'How much per kWh?'];

// Short label for where a station is, used in several replies.
$place = function (array $s): string {
    return trim(($s['barangay'] ? $s['barangay'] . ', ' : '') . $s['city']);
};
// "1.2 km away" only when a distance was genuinely measured.
$dist = function ($d): string {
    return $d === null ? '' : ' · ' . number_format((float)$d, 1) . ' km away';
};

switch ($intent) {

    case 'greeting':
        $who = isUser() ? ' ' . explode(' ', currentName())[0] : '';
        $out['reply'] = "Hi$who! I can find you a charging station, book one nearby, or pull up your bookings. What do you need?";
        $out['chips'] = $DEFAULT_CHIPS;
        break;

    case 'help':
        $out['reply'] = "Quite a few things — here is the map of it.\n\n"
            . "**Finding a charger**\n"
            . "\"where can I charge\" · \"nearest DC fast charger\" · \"stations in Pasig\"\n\n"
            . "**Booking**\n"
            . "\"book the nearest station\" · \"reserve one for 2 hours tomorrow at 3pm\" · \"my bookings\"\n\n"
            . "**Numbers**\n"
            . "\"how many stations do we have\" · \"station report for 2026\" · \"how much per kWh\"\n\n"
            . "**Your account**\n"
            . "\"my activity\" · \"when did I last log in\" · \"has anyone accessed my account\"\n\n"
            . "**About the service**\n"
            . "\"what is STARQE\" · \"how do I book\" · \"which cities do you cover\" · \"AC vs DC\"\n\n"
            . "Filipino works too — try \"saan may malapit na charger\" or \"ilan ang stations\".";
        $out['chips'] = ['How many stations do we have?', 'What is STARQE?', 'Find the nearest station', 'AC vs DC?'];
        break;

    case 'find_nearest': {
        // Same builder the paging action uses, so page one and page two
        // cannot disagree about filters, ordering or the total.
        $page            = aiStationPage($entities, $lat, $lng, 0);
        $out['reply']    = $page['reply'];
        $out['cards']    = $page['cards'];
        $out['chips']    = $page['chips'];
        $out['context']  = $page['context'];
        break;
    }

    case 'book_nearest': {
        if (!isUser()) {
            $out['reply'] = 'You will need an account to book — it takes about a minute. Want to register?';
            $out['chips'] = ['Register', 'Find stations instead'];
            break;
        }
        $rows = aiFindStations($entities, $lat, $lng, 1);
        if (!$rows) {
            $out['reply'] = 'There is no available station matching that at the moment, so I have nothing safe to book. Try widening the search?';
            $out['chips'] = ['Find any station', 'Show all stations'];
            break;
        }
        $s    = $rows[0];
        $slot = aiNextSlot($entities);
        $cfg  = getSettings();
        $hrs  = max(1, min((int)$cfg['max_booking_hours'], (int)($entities['duration_hours'] ?? 1)));

        // A proposal, never a booking. The station_id here came out of the
        // query above — it is never parsed from the user's sentence — and
        // the actual INSERT still goes through api/bookings.php, which
        // re-checks the slot, the ports and the price. Charging money is
        // not something to do on an intent guess.
        $out['proposal'] = [
            'station_id'     => (int)$s['station_id'],
            'station_name'   => $s['station_name'],
            'address'        => $s['address'],
            'place'          => $place($s),
            'distance'       => $s['distance'] === null ? null : round((float)$s['distance'], 1),
            'charging_type'  => $s['charging_type'],
            'power_capacity' => (float)$s['power_capacity'],
            'price_per_kwh'  => (float)$s['price_per_kwh'],
            'booking_date'   => $slot['date'],
            'booking_time'   => $slot['time'],
            'duration_hours' => $hrs,
            'estimate'       => aiEstimate($s, $hrs),
        ];
        $out['reply'] = 'I found **' . $s['station_name'] . '** in ' . $place($s) . $dist($s['distance'])
            . '. Here is the slot I would reserve — check it over and confirm when you are ready.';
        break;
    }

    case 'my_bookings': {
        if (!isUser()) { $out['reply'] = 'Sign in and I can pull up your bookings.'; $out['chips'] = ['Find stations instead']; break; }
        $rows = dbAll(
            "SELECT b.reference_no,b.booking_date,b.booking_time,b.duration_hours,b.total_amount,b.status,s.station_name,s.city
               FROM bookings b JOIN stations s ON b.station_id=s.station_id
              WHERE b.user_id=? AND b.status IN ('pending','confirmed')
              ORDER BY b.booking_date, b.booking_time LIMIT 5",
            [currentUserId()]
        );
        if (!$rows) { $out['reply'] = 'You have no upcoming bookings. Want me to find you a station?'; $out['chips'] = $DEFAULT_CHIPS; break; }
        // Returned as structured rows rather than a bulleted sentence, so
        // each one renders as a card the user can open.
        $out['bookings'] = $rows;
        $out['reply']    = 'You have ' . count($rows) . ' upcoming booking' . (count($rows) === 1 ? '' : 's')
            . '. Tap one to see the full details.';
        $out['chips']    = ['Cancel a booking', 'Book another station'];
        break;
    }

    case 'cancel_booking': {
        if (!isUser()) { $out['reply'] = 'Sign in first and I can help with that.'; break; }
        $rows = dbAll(
            "SELECT b.reference_no,b.booking_date,b.booking_time,b.duration_hours,b.total_amount,b.status,s.station_name,s.city
               FROM bookings b JOIN stations s ON b.station_id=s.station_id
              WHERE b.user_id=? AND b.status IN ('pending','confirmed')
              ORDER BY b.booking_date, b.booking_time LIMIT 5",
            [currentUserId()]
        );
        if (!$rows) { $out['reply'] = 'You have no bookings that can be cancelled right now.'; $out['chips'] = $DEFAULT_CHIPS; break; }
        // Cancelling itself stays on the bookings page: it is destructive,
        // and that page already has the confirm flow built around it. These
        // cards open the booking so the user cancels where the real
        // safeguards live.
        $out['bookings'] = $rows;
        $out['reply']    = 'These can still be cancelled. Tap one to open it — I will not cancel anything without you confirming it there.';
        $out['chips']    = [['label' => 'Open My Bookings', 'action' => 'navigate', 'url' => BASE_URL . '/bookings.php']];
        break;
    }

    case 'price_query': {
        $rows = aiFindStations($entities, $lat, $lng, 1);
        // Free public chargers are excluded from the range and counted
        // separately — folding a ₱0.00 hub into the minimum would quote a
        // "from ₱0.00" rate that is true of no paid station at all.
        $agg  = dbOne('SELECT MIN(price_per_kwh) lo, MAX(price_per_kwh) hi, AVG(price_per_kwh) av FROM stations WHERE price_per_kwh > 0');
        $free = (int)(dbOne('SELECT COUNT(*) c FROM stations WHERE price_per_kwh <= 0')['c'] ?? 0);
        $out['reply'] = 'Paid rates run from ₱' . number_format((float)$agg['lo'], 2) . ' to ₱' . number_format((float)$agg['hi'], 2)
            . ' per kWh, averaging ₱' . number_format((float)$agg['av'], 2) . '.';
        if ($free > 0) {
            $out['reply'] .= ' There ' . ($free === 1 ? 'is also 1 free public charger' : "are also $free free public chargers") . '.';
        }
        if ($rows) {
            $s = $rows[0];
            $out['reply'] .= ' At **' . $s['station_name'] . '** (' . number_format((float)$s['power_capacity'], 1) . ' kW) '
                . 'an hour works out to about ₱' . number_format(aiEstimate($s, 1), 2) . '.';
            $out['cards'] = $rows;
        }
        $out['chips'] = ['Book the nearest station', 'Find a DC fast charger'];
        break;
    }

    case 'favorites': {
        if (!isUser()) { $out['reply'] = 'Sign in and I can show your saved stations.'; break; }
        // A subquery rather than a JOIN: STATION_COLUMNS is an unqualified
        // list, and favorites also has a station_id, so joining the two
        // would make that column ambiguous.
        $rows = dbAll(
            'SELECT ' . STATION_COLUMNS . ',NULL AS distance FROM stations
              WHERE station_id IN (SELECT station_id FROM favorites WHERE user_id=?) LIMIT 5',
            [currentUserId()]
        );
        if (!$rows) { $out['reply'] = 'You have not saved any stations yet. Tap the heart on a station to keep it here.'; $out['chips'] = $DEFAULT_CHIPS; break; }
        $out['reply'] = 'Your saved stations:';
        $out['cards'] = $rows;
        break;
    }

    case 'station_count': {
        $tot  = (int)(dbOne('SELECT COUNT(*) c FROM stations')['c'] ?? 0);

        // "How many stations under maintenance" is a count question with a
        // qualifier, and the exact phrase "how many stations" matched it at
        // full confidence — so it was answered with the network total,
        // which is a different number to the one asked for.
        $statusWord = null;
        foreach (['maintenance' => 'maintenance', 'under repair' => 'maintenance', 'offline' => 'maintenance',
                  'busy' => 'busy', 'full' => 'full', 'available' => 'available', 'free' => 'available'] as $word => $st) {
            if (strpos($norm, $word) !== false) { $statusWord = $st; break; }
        }
        if ($statusWord !== null) {
            $n = (int)(dbOne('SELECT COUNT(*) c FROM stations WHERE status=?', [$statusWord])['c'] ?? 0);
            // The enum value is not a phrase — "currently maintenance"
            // reads as a typo. Each status gets wording that fits a
            // sentence.
            $phrase = ['maintenance' => 'under maintenance', 'busy' => 'busy',
                       'full' => 'full', 'available' => 'available and free to book'][$statusWord];
            $out['reply'] = 'There ' . ($n === 1 ? 'is' : 'are') . ' **' . $n . '** station' . ($n === 1 ? '' : 's')
                . ' ' . $phrase . ' right now, out of ' . $tot . ' in total.';
            if ($statusWord === 'maintenance' && $n > 0) {
                $names = array_column(dbAll("SELECT station_name FROM stations WHERE status='maintenance' LIMIT 5"), 'station_name');
                $out['reply'] .= ' (' . implode(', ', $names) . ')';
            }
            $out['chips'] = ['How many stations do we have?', 'Find the nearest station'];
            break;
        }

        $open = (int)(dbOne("SELECT COUNT(*) c FROM stations WHERE status='available' AND available_ports>0")['c'] ?? 0);
        $pts  = (int)(dbOne('SELECT COALESCE(SUM(total_ports),0) c FROM stations')['c'] ?? 0);
        $cty  = (int)(dbOne('SELECT COUNT(DISTINCT city) c FROM stations')['c'] ?? 0);
        $byType = dbAll('SELECT charging_type, COUNT(*) n FROM stations GROUP BY charging_type ORDER BY n DESC');
        $top    = dbAll('SELECT city, COUNT(*) n FROM stations GROUP BY city ORDER BY n DESC LIMIT 3');

        $types = [];
        foreach ($byType as $t) $types[] = $t['n'] . ' ' . $t['charging_type'];
        $cities = [];
        foreach ($top as $c) $cities[] = $c['city'] . ' (' . $c['n'] . ')';

        $out['reply'] = "We have **$tot charging stations** on STARQE right now, with $pts ports between them across $cty cities.\n\n"
            . "**$open** are open for booking this minute — the rest are busy, full, or down for maintenance.\n\n"
            . 'By connector: ' . implode(' · ', $types) . ".\n"
            . 'Most covered: ' . implode(' · ', $cities) . '.';
        $out['chips'] = ['Which cities do you cover?', 'Find the nearest station', 'Station report for 2026'];
        break;
    }

    case 'station_report': {
        $year = (int)($entities['year'] ?? date('Y'));
        // Network-wide booking volume and revenue is operator business
        // data, so a regular account gets their own activity for the year
        // instead. Same question, answer scoped to who is asking.
        if (isAdmin()) {
            $sum = dbOne('SELECT COUNT(*) n, COUNT(DISTINCT station_id) st, COALESCE(SUM(total_amount),0) amt,
                                 COALESCE(SUM(duration_hours),0) hrs
                            FROM bookings WHERE YEAR(booking_date)=?', [$year]);
            if (!(int)$sum['n']) {
                $out['reply'] = "No bookings were made in $year, so there is nothing to report for that year yet.";
                $out['chips'] = ['How many stations do we have?', 'Station report for ' . date('Y')];
                break;
            }
            $rows = dbAll(
                'SELECT ' . STATION_COLUMNS . ',NULL AS distance,
                        (SELECT COUNT(*) FROM bookings b WHERE b.station_id=stations.station_id AND YEAR(b.booking_date)=?) AS bk,
                        (SELECT COALESCE(SUM(total_amount),0) FROM bookings b WHERE b.station_id=stations.station_id AND YEAR(b.booking_date)=?) AS rev
                   FROM stations HAVING bk > 0 ORDER BY bk DESC, rev DESC LIMIT 10', [$year, $year]
            );
            $tot   = (int)(dbOne('SELECT COUNT(*) c FROM stations')['c'] ?? 0);
            $idle  = $tot - (int)$sum['st'];
            foreach ($rows as &$r) $r['metric'] = $r['bk'] . ($r['bk'] == 1 ? ' booking' : ' bookings');
            unset($r);

            $out['reply'] = "Here is how $year looked across the network.\n\n"
                . '**' . (int)$sum['n'] . ' bookings** worth **₱' . number_format((float)$sum['amt'], 2) . '**, '
                . (int)$sum['hrs'] . ' charging hours, spread over ' . (int)$sum['st'] . " of $tot stations.\n\n"
                . "That leaves **$idle stations with no bookings at all** that year — worth a look if you are deciding where to invest.\n\n"
                . 'Busiest first:';
            $out['cards'] = $rows;
            $out['chips'] = ['How many stations do we have?', 'Which cities do you cover?'];
            break;
        }
        // Personal version.
        $sum = dbOne('SELECT COUNT(*) n, COALESCE(SUM(total_amount),0) amt, COALESCE(SUM(duration_hours),0) hrs
                        FROM bookings WHERE user_id=? AND YEAR(booking_date)=?', [currentUserId(), $year]);
        if (!(int)$sum['n']) {
            $out['reply'] = "You did not book anything in $year. Want me to find you a station?";
            $out['chips'] = $DEFAULT_CHIPS;
            break;
        }
        $rows = dbAll(
            "SELECT b.reference_no,b.booking_date,b.booking_time,b.duration_hours,b.total_amount,b.status,s.station_name,s.city
               FROM bookings b JOIN stations s ON b.station_id=s.station_id
              WHERE b.user_id=? AND YEAR(b.booking_date)=?
              ORDER BY b.booking_date DESC LIMIT 10",
            [currentUserId(), $year]
        );
        $out['reply'] = "Your $year in charging: **" . (int)$sum['n'] . ' booking' . ((int)$sum['n'] === 1 ? '' : 's')
            . '**, ' . (int)$sum['hrs'] . ' hours plugged in, **₱' . number_format((float)$sum['amt'], 2) . "** in total.\n\n"
            . 'Tap any of these to see the details:';
        $out['bookings'] = $rows;
        $out['chips']    = ['Book another station', 'How much per kWh?'];
        break;
    }

    case 'page_help': {
        $key   = aiPageMatch($norm);
        $pages = aiPages();
        if (!$key || !isset($pages[$key])) {
            // Matched the shape of a navigation question without naming a
            // page. List what there is rather than guessing at one.
            $names = [];
            foreach ($pages as $pg) {
                if ($pg['admin'] && !isAdmin()) continue;
                $names[] = '**' . $pg['label'] . '**';
            }
            $out['reply'] = "Which one? I can explain or open any of these:\n\n" . implode(' · ', $names);
            $out['chips'] = ['What is the Live Map?', 'What is the Dashboard?'];
            break;
        }
        $pg = $pages[$key];

        // An admin area is named but not described to someone who cannot
        // open it — telling a driver what the Users screen does is both
        // useless to them and more than they need to know.
        if ($pg['admin'] && !isAdmin()) {
            $out['reply'] = '**' . $pg['label'] . '** is part of the admin area, so it is not available on your account. '
                . 'Anything I can help with on the charging side?';
            $out['chips'] = $DEFAULT_CHIPS;
            break;
        }

        $out['reply'] = '**' . $pg['label'] . "** — " . $pg['blurb'];
        $out['chips'] = [
            ['label' => 'Open ' . $pg['label'], 'action' => 'navigate', 'url' => BASE_URL . $pg['url']],
        ];
        // The two analytics pages answer neighbouring questions, so each
        // points at the other rather than dead-ending.
        if ($key === 'siting')        $out['chips'][] = 'What is the Coverage Planner?';
        elseif ($key === 'coverage')  $out['chips'][] = 'What is the Siting Optimiser?';
        else                          $out['chips'][] = 'What else can I ask?';
        break;
    }

    case 'history_log': {
        if (!isUser()) { $out['reply'] = 'Sign in and I can show your activity.'; $out['chips'] = ['Find stations instead']; break; }
        // The scope is decided here, from the session, and passed to the
        // query as a filter -- never taken from anything the user typed.
        // An admin asking for "system activity" gets everyone's; everybody
        // else gets their own rows and has no way to ask for another's.
        $wantsSystem = isAdmin() && preg_match('/\b(system|everyone|all|everybody)\b/', $norm);
        $rows = aiHistory($wantsSystem ? null : currentUserId(), 8);

        if (!$rows) { $out['reply'] = 'Nothing recorded yet.'; $out['chips'] = $DEFAULT_CHIPS; break; }
        $lines = [];
        foreach ($rows as $r) {
            $who = $wantsSystem ? ' · ' . ($r['fullname'] ?? 'system') : '';
            $lines[] = '• **' . aiActionLabel($r['action']) . '** — ' . aiAgo($r['created_at']) . $who;
        }
        $out['reply'] = ($wantsSystem ? 'The ' . count($rows) . ' most recent things across STARQE:'
                                      : 'Here is your recent activity:') . "\n" . implode("\n", $lines)
            . "\n\nThe full log, with more detail, is on the Activity History page.";
        $out['chips'] = [
            ['label' => 'Open Activity History', 'action' => 'navigate', 'url' => BASE_URL . '/history.php'],
            'When did I last log in?', 'My bookings',
        ];
        break;
    }

    case 'login_history': {
        if (!isUser()) { $out['reply'] = 'Sign in and I can show your sign-in history.'; break; }
        $uid    = currentUserId();
        $logins = aiHistory($uid, 5, 'LOGIN');
        $locks  = aiHistory($uid, 1, 'LOGIN_LOCKED');
        $total  = (int)(dbOne("SELECT COUNT(*) c FROM history WHERE user_id=? AND action='LOGIN'", [$uid])['c'] ?? 0);

        if (!$logins) { $out['reply'] = 'I have no sign-in records for your account yet.'; $out['chips'] = $DEFAULT_CHIPS; break; }

        $lines = [];
        foreach ($logins as $i => $r) {
            $lines[] = '• ' . aiAgo($r['created_at']) . ' — ' . date('M j, g:i A', strtotime($r['created_at']))
                     . ($i === 0 ? ' *(this session)*' : '');
        }
        $out['reply'] = 'Your last ' . count($logins) . ' sign-in' . (count($logins) === 1 ? '' : 's')
            . " (of $total on record):\n" . implode("\n", $lines);

        if ($locks) {
            $out['reply'] .= "\n\n⚠ Your account was locked after repeated failed sign-ins "
                . aiAgo($locks[0]['created_at']) . '.';
        }
        // Answered rather than dodged: people asking this are usually
        // worried about someone else being in their account, and the
        // honest answer is that these records cannot distinguish devices.
        $out['reply'] .= "\n\nIf any of these were not you, change your password from My Profile. "
            . 'I cannot tell which device a sign-in came from, so these timestamps are the evidence, not proof of who.';
        $out['chips'] = ['My activity', 'How do I change my password?'];
        break;
    }

    case 'report_issue':
        $out['reply'] = "Sorry you hit a bad unit — that is genuinely annoying when you are low on charge.\n\n"
            . "You can report it in two places:\n"
            . "• On the **Live Map**, open the station and use Report\n"
            . "• On a **booking page**, the Report button is next to Favourite\n\n"
            . "Pick the closest match — out of order, offline, damaged, or wrong information — and add a note "
            . "if you have one. It goes to the admins for review.\n\n"
            . 'I do not file it for you, because the report is attached to your account and you should see '
            . 'exactly what it says before it is sent. Want me to find a working station in the meantime?';
        $out['chips'] = [
            ['label' => 'Open the Live Map', 'action' => 'navigate', 'url' => BASE_URL . '/map.php'],
            'Find the nearest station',
        ];
        break;

    case 'about_app': {
        $tot = (int)(dbOne('SELECT COUNT(*) c FROM stations')['c'] ?? 0);
        $cty = (int)(dbOne('SELECT COUNT(DISTINCT city) c FROM stations')['c'] ?? 0);
        $out['reply'] = "STARQE is an EV charging station finder and booking service for the Philippines.\n\n"
            . "Right now it tracks **$tot stations across $cty cities**. You can see them on a live map, check which "
            . "ones actually have a free port, reserve a slot ahead of time, and keep your regular spots as favourites.\n\n"
            . 'I am the assistant side of it — tell me what you need and I will look it up or book it for you.';
        $out['chips'] = ['How do I book?', 'Which cities do you cover?', 'Find the nearest station'];
        break;
    }

    case 'how_to_book': {
        $cfg = getSettings();
        $out['reply'] = "Booking takes about three taps.\n\n"
            . "**1.** Tell me where you are, or ask for the nearest station — I will show what is free.\n"
            . "**2.** Tap a station and I will put together a slot with the time and the price.\n"
            . "**3.** Check it and hit Confirm. Nothing is reserved until you do.\n\n"
            . 'You can book up to **' . (int)$cfg['booking_advance_days'] . ' days ahead** and for up to **'
            . (int)$cfg['max_booking_hours'] . ' hours** at a time. Need to back out? Cancel it from My Bookings.';
        $out['chips'] = ['Book the nearest station', 'How much per kWh?'];
        break;
    }

    case 'coverage_areas': {
        $rows = dbAll('SELECT city, COUNT(*) n FROM stations GROUP BY city ORDER BY n DESC');
        $cty  = count($rows);
        $bits = [];
        foreach (array_slice($rows, 0, 8) as $r) $bits[] = '**' . $r['city'] . '** (' . $r['n'] . ')';
        $more = $cty > 8 ? ', plus ' . ($cty - 8) . ' more' : '';
        $out['reply'] = "We cover **$cty cities and municipalities**, with the most stations in:\n\n"
            . implode(' · ', $bits) . $more . ".\n\n"
            . 'Name a city and I will show you what is available there.';
        $out['chips'] = ['Stations in Pasig', 'Stations in Manila', 'How many stations do we have?'];
        break;
    }

    case 'charger_types': {
        $ac = dbOne("SELECT COUNT(*) n, ROUND(AVG(power_capacity),1) kw, ROUND(AVG(price_per_kwh),2) p FROM stations WHERE charging_type='AC'");
        $dc = dbOne("SELECT COUNT(*) n, ROUND(AVG(power_capacity),1) kw, ROUND(AVG(price_per_kwh),2) p FROM stations WHERE charging_type='DC'");
        $out['reply'] = "The short version: **DC is the fast one, AC is the cheap one.**\n\n"
            . '**AC** — ' . (int)$ac['n'] . ' stations, averaging ' . $ac['kw'] . ' kW at ₱' . $ac['p'] . '/kWh. '
            . "Good for a long stop: shopping, work, overnight.\n\n"
            . '**DC** — ' . (int)$dc['n'] . ' stations, averaging ' . $dc['kw'] . ' kW at ₱' . $dc['p'] . '/kWh. '
            . "Much quicker, and you pay for it. Good for topping up mid-trip.\n\n"
            . 'Stations marked **AC/DC** do both, so they match either request.';
        $out['chips'] = ['Find a DC fast charger', 'How much per kWh?'];
        break;
    }

    case 'account_help':
        $out['reply'] = "You can change your name, email and password from **My Profile** — it is in the sidebar, "
            . "or under your avatar at the top right.\n\n"
            . 'I deliberately do not touch account settings or passwords from chat. Those should only ever change '
            . 'somewhere you can see exactly what you are editing.';
        $out['chips'] = ['My bookings', 'Find the nearest station'];
        break;

    default:
        // Last resort before admitting the miss: the imported knowledge
        // base. It sits here, after every hand-written intent, on purpose.
        // Those answer from live data — the real station count, this
        // user's bookings, today's rates — while the corpus is written
        // generically. Reaching it first would trade a fact for a
        // paraphrase.
        $kb = aiKbSearch($message, isAdmin());
        if ($kb) {
            // A thin match is offered rather than asserted. The corpus is
            // large enough that something always scores; saying "the
            // closest thing I have" when overlap is weak is the
            // difference between helpful and confidently wrong.
            $out['intent']     = 'kb:' . $kb['intent'];
            $out['confidence'] = round(min(1.0, (float)$kb['overlap']), 2);
            // A computed figure is not a guess, so it is stated plainly
            // even when the match that found it was thin.
            $live              = aiKbLive($kb['intent'], isAdmin());
            $out['reply']      = $live ?? (($kb['confident'] ? ''
                                    : "I am not certain this is what you meant, but the closest thing I have is:\n\n**"
                                      . $kb['question'] . "**\n\n")
                               . $kb['answer']);

            $chips = [];
            foreach ($kb['alternatives'] as $a) {
                // Re-asking a stored question verbatim lands on that
                // entry, since its text is exactly what was indexed.
                $chips[] = mb_strlen($a['question']) > 48
                    ? mb_substr($a['question'], 0, 45) . '…'
                    : $a['question'];
            }
            $chips[] = 'What else can I ask?';
            $out['chips'] = $chips;
            break;
        }

        // Never guess on a weak match — a wrong guess that books something
        // is far worse than admitting the miss.
        // A dead end is the worst outcome here, so a miss always comes with
        // concrete examples rather than a bare apology.
        $out['reply'] = "Sorry, I did not catch that one.\n\n"
            . "Things I can answer: where to charge, how many stations we have, what a year looked like, "
            . "what the rates are, which cities we cover, or the difference between AC and DC. "
            . "I can also book a slot for you and pull up your bookings.\n\n"
            . 'Try me with one of these:';
        $out['chips'] = ['How many stations do we have?', 'Find the nearest station',
                         'Book the nearest station', 'What is STARQE?', 'How do I book?'];
}

jsonOut(true, 'ok', $out);
