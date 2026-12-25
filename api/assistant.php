<?php
require_once '../config/config.php';
require_once '../includes/assistant.php';
header('Content-Type: application/json; charset=UTF-8');

// Guests may chat and search — only booking needs an account, and that is
// enforced per-intent below rather than by locking the whole endpoint.
if ($_SERVER['REQUEST_METHOD'] !== 'POST') jsonOut(false, 'POST only', null, 405);
requireCsrf();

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
$out = ['intent' => $intent, 'confidence' => $conf, 'reply' => '', 'cards' => [], 'proposal' => null, 'chips' => []];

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
        $out['chips'] = ['Book ' . $top['station_name'], 'Show more stations'];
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
        $lines = [];
        foreach ($rows as $b) {
            $lines[] = '• **' . $b['station_name'] . '** — ' . date('M j', strtotime($b['booking_date']))
                . ' at ' . date('g:i A', strtotime($b['booking_time'])) . ', ' . $b['duration_hours'] . 'h'
                . ' · ₱' . number_format((float)$b['total_amount'], 2) . ' (' . $b['status'] . ')';
        }
        $out['reply'] = 'You have ' . count($rows) . ' upcoming booking' . (count($rows) === 1 ? '' : 's') . ":\n" . implode("\n", $lines);
        $out['chips'] = ['Cancel a booking', 'Book another station'];
        break;
    }

    case 'cancel_booking': {
        if (!isUser()) { $out['reply'] = 'Sign in first and I can help with that.'; break; }
        $rows = dbAll(
            "SELECT b.booking_id,b.reference_no,b.booking_date,b.booking_time,b.total_amount,s.station_name
               FROM bookings b JOIN stations s ON b.station_id=s.station_id
              WHERE b.user_id=? AND b.status IN ('pending','confirmed')
              ORDER BY b.booking_date, b.booking_time LIMIT 5",
            [currentUserId()]
        );
        if (!$rows) { $out['reply'] = 'You have no bookings that can be cancelled right now.'; $out['chips'] = $DEFAULT_CHIPS; break; }
        // Cancelling is routed to the bookings page rather than done here:
        // it is destructive, and the existing page already has the
        // confirm-and-undo flow built around it.
        $lines = [];
        foreach ($rows as $b) {
            $lines[] = '• **' . $b['station_name'] . '** on ' . date('M j', strtotime($b['booking_date']))
                . ' at ' . date('g:i A', strtotime($b['booking_time'])) . ' — ref ' . $b['reference_no'];
        }
        $out['reply'] = "These can still be cancelled:\n" . implode("\n", $lines)
            . "\n\nOpen My Bookings to cancel one — I will not cancel anything without you confirming it there.";
        $out['chips'] = ['Open My Bookings'];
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
