<?php
require_once '../config/config.php';
require_once '../includes/assistant.php';
header('Content-Type: application/json; charset=UTF-8');

// Guests may chat and search — only booking needs an account, and that is
// enforced per-intent below rather than by locking the whole endpoint.
if ($_SERVER['REQUEST_METHOD'] !== 'POST') jsonOut(false, 'POST only', null, 405);
requireCsrf();

// ── Explicit UI actions ─────────────────────────────────────
// Tapping a station card is not a sentence, so it does not go anywhere
// near the intent matcher. The id arrives from a card this endpoint
// rendered, but it is still re-read from the table here and re-checked
// by api/bookings.php on confirm — a client is never trusted to describe
// what it is booking, only to name which row it picked.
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

// The browser sends coordinates only when the user has granted location.
// Absent is normal, not an error; aiFindStations() falls back cleanly.
$lat = isset($_POST['lat']) && $_POST['lat'] !== '' ? (float)$_POST['lat'] : null;
$lng = isset($_POST['lng']) && $_POST['lng'] !== '' ? (float)$_POST['lng'] : null;

$norm              = aiNorm($message);
[$intent, $conf]   = aiMatch($norm);
$entities          = aiEntities($norm);

// Everything below fills this shape. `cards` render as station tiles,
// `proposal` renders as a confirm-before-booking card, `chips` are the
// tappable follow-ups that keep a conversation moving without typing.
$out = ['intent' => $intent, 'confidence' => $conf, 'reply' => '', 'cards' => [],
        'bookings' => [], 'proposal' => null, 'chips' => []];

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
        $out['reply'] = "Here is what I can do:\n"
            . "• Find the nearest available station — I use your location if you share it\n"
            . "• Book a station for you, after showing you the price first\n"
            . "• Show your bookings, or cancel one\n"
            . "• Tell you charging rates\n\n"
            . "You can also ask in Filipino — try \"saan may malapit na charger\".";
        $out['chips'] = $DEFAULT_CHIPS;
        break;

    case 'find_nearest': {
        $rows = aiFindStations($entities, $lat, $lng, 3);
        if (!$rows) {
            $out['reply'] = 'I could not find an available station matching that right now. Every nearby charger may be busy or under maintenance.';
            $out['chips'] = ['Show all stations', 'Find a DC fast charger'];
            break;
        }
        $top          = $rows[0];
        $out['reply'] = $lat === null
            ? 'Here is what is available right now. Share your location and I can sort these by how close they actually are.'
            : 'The closest available station is **' . $top['station_name'] . '**, '
              . number_format((float)$top['distance'], 1) . ' km away.';
        $out['cards'] = $rows;
        // No "Book <name>" chip here any more. A chip re-enters the intent
        // matcher as plain text, which drops the entities of the original
        // question — so after "stations in makati" that chip booked the
        // globally nearest station rather than the one it named. The cards
        // carry the booking action now, and they pass a station id.
        $out['chips'] = ['Show more stations', 'How much per kWh?'];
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
        $out['chips']    = ['Open My Bookings'];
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

    default:
        // Never guess on a weak match — a wrong guess that books something
        // is far worse than admitting the miss.
        $out['reply'] = "I did not quite catch that. I am best at finding stations, booking one nearby, and checking your bookings.";
        $out['chips'] = $DEFAULT_CHIPS;
}

jsonOut(true, 'ok', $out);
