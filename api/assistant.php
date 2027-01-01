<?php
require_once '../config/config.php';
require_once '../includes/assistant.php';
require_once '../includes/assistant_chats.php';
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

// Sends an answer, saving the exchange first when someone is signed in.
// $said is what they typed or tapped; null when a button continued a list.
function aiSend(array $out, ?string $said = null): void {
    if (isUser()) $out['chat_id'] = aiChatSave(currentUserId(), (int)($_POST['chat_id'] ?? 0), $said, $out);
    jsonOut(true, 'ok', $out);
}

// "DC stations in Pasig" — the connector and operator go before the noun,
// the place after it.
function aiScope(array $f): array {
    $before = (!empty($f['operator']) ? $f['operator'] . ' ' : '') . (!empty($f['charging_type']) ? $f['charging_type'] . ' ' : '');
    $where  = $f['barangay'] ?? $f['city'] ?? $f['region'] ?? '';
    return [$before, $where === '' ? '' : ' in ' . $where];
}

// The place someone named that no station is listed under, if any.
function aiLostPlace(array $entities, string $norm): ?string {
    return empty($entities['city']) && empty($entities['barangay']) && empty($entities['region']) ? aiUnknownPlace($norm) : null;
}

// Said when a question names a plug, which no station record has.
function aiPlugNote(string $norm): ?string {
    return preg_match('/\b(ccs ?2?|chademo|type ?2|gb\/?t|plugs?|connectors?)\b/', $norm)
        ? 'STARQE records AC or DC, not the plug, so confirm the plug with the station.' : null;
}

// The signed-in user's next few bookings.
function aiUpcoming(): array {
    return dbAll(
        "SELECT b.reference_no,b.booking_date,b.booking_time,b.duration_hours,b.total_amount,b.status,s.station_name,s.city
           FROM bookings b JOIN stations s ON b.station_id=s.station_id
          WHERE b.user_id=? AND b.status IN ('pending','confirmed')
          ORDER BY b.booking_date, b.booking_time LIMIT 5",
        [currentUserId()]
    );
}

// Totals over every station.
function aiNetwork(): array {
    return array_map('intval', dbOne("SELECT COUNT(*) stations, COUNT(DISTINCT city) cities, COALESCE(SUM(total_ports),0) ports,
        COALESCE(SUM(status='available' AND available_ports>0),0) open FROM stations"));
}

// Builds the station-list answer for both the first page and every page
// after it, so "show more" keeps the question's filters.
function aiStationPage(array $entities, ?float $lat, ?float $lng, int $offset, bool $saidOpen = false): array {
    $filters = aiCleanFilters($entities);
    $every = !empty($filters['any_status']) && empty($filters['status']);
    $rows  = aiFindStations($filters, $lat, $lng, $every ? 100 : AI_PAGE, $offset);
    $total = aiCountStations($filters);
    $shown = $offset + count($rows);
    $left  = max(0, $total - $shown);
    [$before, $scope] = aiScope($filters);
    $sort   = $filters['sort'] ?? '';
    $status = $filters['status'] ?? '';
    $word   = ['maintenance' => ' under maintenance', 'busy' => ' busy', 'full' => ' full'][$status] ?? '';

    $out = ['cards' => $rows, 'context' => ['intent' => 'find_nearest', 'filters' => $filters, 'offset' => $shown]];
    $out['context']['shown'] = array_map('intval', array_column(array_slice($rows, 0, 10), 'station_id'));
    if (count($rows) === 1 && $total === 1) $out['context']['station_id'] = (int)$rows[0]['station_id'];

    if (!$rows) {
        if ($offset > 0) {
            $out['reply'] = 'That is all of them.';
            $out['chips'] = ['Book the nearest station', 'How much per kWh?'];
            return $out;
        }
        if ($status !== '') {
            $out['reply'] = "No {$before}stations{$scope} are{$word} right now.";
            $out['chips'] = ['Show available stations', 'How many stations do we have?'];
            return $out;
        }
        // "None free" and "none at all" need different next steps.
        $any = aiCountStations(['any_status' => true] + $filters);
        $out['reply'] = $any > 0
            ? "None of the {$before}stations{$scope} has a free port right now. There " . ($any === 1 ? 'is 1' : "are $any") . ' in total, busy, full or under maintenance.'
            : 'There are no ' . (!empty($filters['free']) ? 'free-of-charge ' : '') . "{$before}stations{$scope} on STARQE.";
        $out['chips'] = array_values(array_filter([
            $scope !== '' && ($before !== '' || !empty($filters['free'])) ? 'Stations' . $scope : null,
            'Show all stations', 'Which cities do you cover?']));
        return $out;
    }

    $top  = $rows[0];
    $near = $top['distance'] !== null;
    if ($every) {
        // Shown in place of a distance on stations that cannot be booked.
        foreach ($out['cards'] as &$c) {
            if ($c['status'] !== 'available') $c['metric'] = $c['status'] === 'maintenance' ? 'Under maintenance' : ucfirst($c['status']);
            elseif ((int)$c['available_ports'] < 1) $c['metric'] = 'Full';
        }
        unset($c);
    }
    if ($offset > 0) {
        $out['reply'] = 'Here ' . (count($rows) === 1 ? 'is 1 more' : 'are ' . count($rows) . ' more') . "$scope ($shown of $total).";
    } elseif ($every) {
        $free = aiCountStations(array_diff_key($filters, ['any_status' => 1]));
        $out['reply'] = ($total === 1 ? 'There is **1' : "Here are all **$total") . " {$before}station" . ($total === 1 ? '' : 's') . "**$scope"
            . ($sort === 'price' ? ', cheapest first' : ($sort === 'power' ? ', fastest first' : ($total > 1 ? ', listed by city' : ''))) . ". $free can be booked now."
            . ($left > 0 ? ' These are the first ' . count($rows) . '.' : '');
    } elseif ($status !== '') {
        $out['reply'] = $total === 1 ? "1 {$before}station{$scope} is{$word}:" : "$total {$before}stations{$scope} are{$word}:";
    } elseif ($sort === 'price') {
        $price = (float)$top['price_per_kwh'];
        $out['reply'] = "The cheapest available {$before}station{$scope} is **{$top['station_name']}**, "
            . ($price > 0 ? 'at ₱' . number_format($price, 2) . '/kWh.' : 'which is free to use.')
            . ($total > 1 ? ' Cheapest first:' : '');
    } elseif ($sort === 'power') {
        $out['reply'] = "The fastest available {$before}station{$scope} is **{$top['station_name']}**, at "
            . number_format((float)$top['power_capacity'], 1) . ' kW.' . ($total > 1 ? ' Fastest first:' : '');
    } elseif (!empty($filters['free'])) {
        $out['reply'] = 'You can charge at no cost at **' . aiCount($total, 'station') . "**$scope:";
    } elseif ($near) {
        $out['reply'] = "The closest available {$before}station{$scope} is **{$top['station_name']}**, "
            . number_format((float)$top['distance'], 1) . ' km away.'
            . ($total > 1 ? " $total are available, nearest first:" : '');
    } else {
        $out['reply'] = 'There ' . ($total === 1 ? 'is' : 'are') . " **$total available {$before}station" . ($total === 1 ? '' : 's') . "**$scope."
            . ($left > 0 ? ' Here are the first ' . count($rows) . '.' : '')
            . ($total > 1 ? ' Share your location and I can put the nearest first.' : '');
    }
    if ($saidOpen && $status === '') {
        $out['reply'] .= "\n\nAvailable is what an administrator last saved, not a live signal from the charger. STARQE does not have opening hours, so check with the site if you are going late.";
    }

    $chips = [];
    if ($left > 0) {
        $chips[] = ['label' => 'Show ' . min($every ? 100 : AI_PAGE, $left) . " more ($left left)", 'action' => 'more_stations'];
    }
    if ($status === '') {
        if ($total > 1 && $sort !== 'price') $chips[] = 'Cheapest' . ($scope ?: ' station');
        if ($total > 1 && $sort !== 'power') $chips[] = 'Fastest' . ($scope ?: ' station');
        if ($scope !== '') $chips[] = 'Book a station' . $scope;
    } else {
        $chips[] = 'Show available stations' . $scope;
    }
    $out['chips'] = $chips;
    return $out;
}

// Full rows for the stations a message named, in the order given.
function aiNamedStations(array $named): array {
    $ids = array_slice(array_column($named, 'station_id'), 0, AI_PAGE);
    if (!$ids) return [];
    return dbAll('SELECT ' . STATION_COLUMNS . ',NULL AS distance FROM stations WHERE station_id IN ('
        . implode(',', array_fill(0, count($ids), '?')) . ') ORDER BY station_name', $ids);
}

// Why a station cannot be booked right now, or null.
function aiBlocked(array $s): ?string {
    if ($s['status'] === 'maintenance')   return 'is under maintenance right now';
    if ((int)$s['available_ports'] < 1)   return 'has no free ports at the moment';
    if ($s['status'] !== 'available')     return 'is ' . $s['status'] . ' right now. I only book stations marked available, but you can still choose it on the Live Map';
    return null;
}

// The card a user confirms. Nothing is booked here: api/bookings.php does
// that on confirm and re-checks the slot, the ports and the price.
function aiProposal(array $s, array $entities): array {
    $slot = aiNextSlot($entities);
    if (!empty($slot['too_far'])) {
        return ['proposal' => null, 'chips' => ['Book the nearest station tomorrow'],
                'reply' => 'Bookings open **' . $slot['too_far'] . ' days ahead**, so I cannot reserve '
                    . date('D, M j', strtotime($slot['date'])) . ' yet. Pick an earlier day?'];
    }
    $max   = max(1, (int)getSettings()['max_booking_hours']);
    $asked = (int)($entities['duration_hours'] ?? 1);
    $hrs   = max(1, min($max, $asked));
    $notes = array_filter([$slot['note'], $asked > $max ? "The longest booking is $max hours, so I used that." : '']);
    return [
        'reply' => 'This is what I would reserve at **' . $s['station_name'] . '**.'
            . ($notes ? ' ' . implode(' ', $notes) : '') . ' Check it, then confirm.',
        'proposal' => [
            'station_id'     => (int)$s['station_id'],
            'station_name'   => $s['station_name'],
            'address'        => $s['address'],
            'place'          => trim(($s['barangay'] ? $s['barangay'] . ', ' : '') . $s['city']),
            'distance'       => $s['distance'] === null ? null : round((float)$s['distance'], 1),
            'charging_type'  => $s['charging_type'],
            'power_capacity' => (float)$s['power_capacity'],
            'price_per_kwh'  => (float)$s['price_per_kwh'],
            'booking_date'   => $slot['date'],
            'booking_time'   => $slot['time'],
            'duration_hours' => $hrs,
            'estimate'       => aiEstimate($s, $hrs),
        ],
    ];
}

// ── Explicit UI actions ─────────────────────────────────────
// Read before the action handlers below, which need them too. The
// browser sends coordinates only when the user has granted location;
// absent is normal, not an error, and aiFindStations falls back cleanly.
$lat = isset($_POST['lat']) && $_POST['lat'] !== '' ? (float)$_POST['lat'] : null;
$lng = isset($_POST['lng']) && $_POST['lng'] !== '' ? (float)$_POST['lng'] : null;

// Next page of an existing station list. The filters travel with the
// request rather than being re-derived from text, so paging keeps the
// city, barangay and connector the original question asked for.
if (($_POST['action'] ?? '') === 'more_stations') {
    aiSend(aiStationPage($_POST, $lat, $lng, intVal($_POST['offset'] ?? 0)) + ['intent' => 'find_nearest']);
}

// Next page of users, bookings, reports or history. Whose rows may be read
// is worked out here again; the button only says which list and filters.
if (($_POST['action'] ?? '') === 'more_list') {
    $list = (string)($_POST['list'] ?? '');
    if (!isUser() || !in_array($list, AI_LISTS, true)) jsonOut(false, 'That list is not available.', null, 403);
    if ($list === 'users' && !isAdmin()) jsonOut(false, 'Only administrators can see accounts.', null, 403);
    $f = json_decode((string)($_POST['filters'] ?? ''), true);
    $scope = isAdmin() && empty($_POST['mine']) ? null : currentUserId();
    aiSend(aiList($list, aiCleanList(is_array($f) ? $f : []), $scope, (int)($_POST['offset'] ?? 0)) + ['intent' => 'list']);
}

$REGISTER = ['label' => 'Create account', 'action' => 'navigate', 'url' => BASE_URL . '/register.php'];

// Tapping a station card is not a sentence, so it does not go anywhere
// near the intent matcher. The id arrives from a card this endpoint
// rendered, but it is still re-read from the table here and re-checked
// by api/bookings.php on confirm — a client is never trusted to describe
// what it is booking, only to name which row it picked.
if (($_POST['action'] ?? '') === 'book_station') {
    if (!isUser()) {
        aiSend(['intent' => 'book_nearest', 'confidence' => 1, 'cards' => [], 'proposal' => null,
            'reply' => 'You will need an account to book — it takes about a minute. Want to register?',
            'chips' => [$REGISTER, 'Find stations instead']]);
    }
    $sid = intVal($_POST['station_id'] ?? 0);
    $s   = $sid ? dbOne('SELECT ' . STATION_COLUMNS . ',NULL AS distance FROM stations WHERE station_id=?', [$sid]) : null;
    if (!$s) jsonOut(false, 'That station is no longer listed.', null, 404);

    // Re-checked rather than assumed: the card may have been on screen a
    // while, and the station can have filled up or gone offline since.
    if ($why = aiBlocked($s)) aiSend(aiRefusal($s, $why), 'Book ' . $s['station_name']);
    aiSend(aiProposal($s, aiEntities(aiNorm(mb_substr((string)($_POST['when'] ?? ''), 0, 500)))) + ['intent' => 'book_nearest', 'confidence' => 1, 'cards' => [], 'chips' => []],
        'Book ' . $s['station_name']);
}

$message = trim((string)($_POST['message'] ?? ''));
if ($message === '')            jsonOut(false, 'Say something and I will help.');
if (mb_strlen($message) > 500)  jsonOut(false, 'That message is a bit long — try asking in a sentence or two.');

// aiRoute decides which answer this gets; see includes/assistant_route.php.
$prev     = aiCleanContext($_POST['prev'] ?? '');
$route    = aiRoute($message, isAdmin(), $prev);
$norm     = $route['norm'];
$intent   = $route['intent'];
$conf     = $route['confidence'];
$entities = $route['entities'];
$named    = $route['stations'];

// Follow-up buttons for help articles. The label may be shortened; the
// full question is what gets asked.
$ask = fn(array $a) => ['label' => mb_strimwidth(aiPageNames($a['question']), 0, 48, '…'),
                        'action' => 'ask', 'text' => $a['question']];
// Everything below fills this shape. `cards` render as station tiles,
// `proposal` renders as a confirm-before-booking card, `chips` are the
// tappable follow-ups that keep a conversation moving without typing.
$out = ['intent' => $intent, 'confidence' => $conf, 'reply' => '', 'cards' => [],
        'bookings' => [], 'rows' => [], 'proposal' => null, 'chips' => [], 'context' => null];

$DEFAULT_CHIPS = ['Find the nearest station', 'Book the nearest station', 'My bookings', 'How much per kWh?'];

// Short label for where a station is, used in several replies.
$place = function (array $s): string {
    return trim(($s['barangay'] ? $s['barangay'] . ', ' : '') . $s['city']);
};

switch ($intent) {

    case 'no_account':
        $out['reply'] = 'No account uses **' . $route['ops']['email'] . '**.';
        $out['chips'] = ['Show all users'];
        break;

    case 'list': {
        $ops = $route['ops'];
        if (!isUser()) { $out['reply'] = 'Sign in and I can show that.'; $out['chips'] = ['Find stations instead']; break; }
        if ($ops['list'] === 'users' && !isAdmin()) {
            $out['reply'] = 'Only administrators can see the list of accounts. I can show your own bookings, reports and activity.';
            $out['chips'] = ['All my bookings', 'My reports', 'My activity'];
            break;
        }
        // Two conditions, not one: "mine" comes from the wording, the admin
        // check from the session.
        $out = array_merge($out, aiList($ops['list'], $ops['filters'], isAdmin() && !$ops['mine'] ? null : currentUserId()));
        break;
    }

    case 'plan':
        if (!isAdmin()) { $out['reply'] = 'Planning figures are for administrators.'; $out['chips'] = $DEFAULT_CHIPS; break; }
        $out = array_merge($out, aiPlanAnswer($route['ops']['plan']));
        break;

    case 'admin_only':
        $out['reply'] = 'Planning new stations is part of the admin area, so I cannot answer that on your account. I can show you where the current stations are.';
        $out['chips'] = ['Show all stations', 'Which cities do you cover?'];
        break;

    case 'greeting':
        $who = isUser() ? ' ' . explode(' ', currentName())[0] : '';
        $out['reply'] = "Hi$who! I can find you a charging station, book one nearby, or pull up your bookings. What do you need?";
        $out['chips'] = $DEFAULT_CHIPS;
        break;

    case 'thanks':
        $out['reply'] = 'You are welcome. Anything else?';
        $out['chips'] = $DEFAULT_CHIPS;
        break;

    case 'bye':
        $out['reply'] = 'Goodbye, and safe driving.';
        break;

    case 'register_info':
        $out['reply'] = isUser() ? 'You are already signed in, so you can book right away.'
            : 'You need a name, an email and a password. It is free, and you can book as soon as you are in.';
        $out['chips'] = isUser() ? $DEFAULT_CHIPS : [$REGISTER, 'Find the nearest station'];
        break;

    case 'book_which':
        $out['reply'] = 'Which station would you like to book? Give me a station or a city, and a day and time if you have one.';
        $out['chips'] = ['Book the nearest station', 'Show available stations'];
        break;

    case 'declined':
        $out['reply'] = 'All right, I have not booked or cancelled anything.';
        $out['chips'] = ['My bookings', 'Find the nearest station'];
        break;

    case 'help':
        $out['reply'] = "Quite a few things — here is the map of it.\n\n"
            . "**Finding a charger**\n"
            . "\"where can I charge\" · \"nearest DC fast charger\" · \"cheapest in Makati\" · \"is SM Megamall available\"\n\n"
            . "**Booking**\n"
            . "\"book the nearest station\" · \"book SM Megamall on Friday at 3pm for 2 hours\" · \"my bookings\" · \"all my bookings\"\n\n"
            . "**Numbers**\n"
            . "\"how many stations do we have\" · \"station report for 2026\" · \"how much per kWh\"\n\n"
            . "**Your account**\n"
            . "\"my activity\" · \"when did I last log in\" · \"has anyone accessed my account\"\n\n"
            . "**The map and its data**\n"
            . "\"where does the map data come from\" · \"how often does it refresh\" · \"what do the colors mean\" · \"summary of the map data\"\n\n"
            . "**About the service**\n"
            . "\"what is STARQE\" · \"how do I book\" · \"which cities do you cover\" · \"AC vs DC\"\n\n"
            . (isAdmin() ? "**Administration**\n"
                . "\"list of users\" · \"all bookings this month\" · \"pending reports\" · \"history logs today\"\n\n"
                . "**Planning**\n"
                . "\"coverage in Pasig\" · \"which areas have no charger\" · \"where should we build next\" · \"how many stations to cover 80%\"\n\n" : '')
            . "Filipino works too — try \"saan may malapit na charger\" or \"ilan ang stations\".";
        $out['chips'] = ['How many stations do we have?', 'What is STARQE?', 'Find the nearest station', 'AC vs DC?'];
        break;

    case 'find_nearest': {
        $lost = aiLostPlace($entities, $norm);
        if ($lost !== null) {
            $cty = aiNetwork()['cities'];
            $out['reply'] = "I could not find a station listed under **$lost**. STARQE covers $cty cities and towns so far.";
            $out['chips'] = ['Which cities do you cover?', 'Find the nearest station'];
            break;
        }
        // Same builder the paging action uses, so page one and page two
        // cannot disagree about filters, ordering or the total.
        $out = array_merge($out, aiStationPage($entities, $lat, $lng, 0, (bool)preg_match('/\bopen\b/', $norm)));
        if ($plug = aiPlugNote($norm)) $out['reply'] .= "\n\n" . $plug;
        break;
    }

    case 'station_info': {
        $rows = aiNamedStations($named);
        if (count($rows) > 1) {
            $out['reply'] = count($rows) . ' stations match that:';
            $out['cards'] = $rows;
            $out['chips'] = array_map(fn($x) => ['label' => $x['station_name'], 'action' => 'ask', 'text' => $x['station_name']], array_slice($rows, 0, 3));
            break;
        }
        if (!$rows) { $out['reply'] = 'That station is no longer listed.'; $out['chips'] = $DEFAULT_CHIPS; break; }
        $s     = $rows[0];
        $why   = aiBlocked($s);
        $price = (float)$s['price_per_kwh'];
        $out['reply'] = '**' . $s['station_name'] . '** '
            . ($why === null ? 'is available, with **' . $s['available_ports'] . ' of ' . $s['total_ports'] . ' ports** free.' : $why . '.')
            . "\n\n" . $s['address'] . ', ' . $place($s)
            . "\n" . $s['charging_type'] . ', ' . number_format((float)$s['power_capacity'], 1) . ' kW, '
            . ($price > 0 ? '₱' . number_format($price, 2) . '/kWh. An hour at full power is about ₱' . number_format(aiEstimate($s, 1), 2) . '.' : 'free to use.');
        if (preg_match('/\b(open|close|closes|hours|24|bukas|sarado|oras)\b/', $norm)) {
            $out['reply'] .= "\n\nSTARQE does not have opening hours, so check with the site if you are going early or late.";
        }
        $fact = aiStationFact($norm);
        if ($fact === 'coordinates') {
            $out['reply'] = '**' . $s['station_name'] . '** is at latitude **' . (float)$s['latitude'] . '**, longitude **' . (float)$s['longitude'] . "**.\n\n" . $s['address'] . ', ' . $place($s);
        } elseif ($fact === 'updated') {
            $out['reply'] = '**' . $s['station_name'] . '** was last changed on **' . date('F j, Y, g:i A', strtotime($s['updated_at'])) . '**. It was added on ' . date('F j, Y', strtotime($s['created_at'])) . ".\n\n" . $out['reply'];
        }
        if (preg_match('/\b(tomorrow|bukas ng|\d{1,2} ?(am|pm))\b/', $norm)) $out['reply'] .= "\n\nThis is the status now. To check a later time, ask me to book it; nothing is reserved until you confirm.";
        if ($plug = aiPlugNote($norm)) $out['reply'] .= "\n\n" . $plug;
        $out['chips'] = array_merge(
            $why === null ? [['label' => 'Book it', 'action' => 'ask', 'text' => 'Book ' . $s['station_name']]] : ['Find the nearest station'],
            [['label' => 'Directions', 'action' => 'navigate', 'url' => BASE_URL . '/map.php?sid=' . (int)$s['station_id'] . '&route=1'],
             ['label' => 'See it on the map', 'action' => 'navigate', 'url' => BASE_URL . '/map.php?sid=' . (int)$s['station_id']]]
        );
        $out['context'] = ['intent' => 'find_nearest', 'filters' => [], 'offset' => 0, 'station_id' => (int)$s['station_id']];
        break;
    }

    case 'station_compare': {
        [$a, $b] = array_map(fn($x) => aiNamedStations([$x])[0] ?? null, $named);
        if (!$a || !$b) { $out['reply'] = 'That station is no longer listed.'; $out['chips'] = $DEFAULT_CHIPS; break; }
        $line = fn($s) => '• **' . $s['station_name'] . '**: ' . ((float)$s['price_per_kwh'] > 0 ? '₱' . number_format((float)$s['price_per_kwh'], 2) . '/kWh' : 'free to use') . ', ' . number_format((float)$s['power_capacity'], 1) . ' kW ' . $s['charging_type'];
        $out['reply']   = "Side by side:\n\n" . $line($a) . "\n" . $line($b);
        $out['chips']   = ['Tell me about ' . $b['station_name']];
        $out['context'] = ['intent' => 'find_nearest', 'filters' => [], 'offset' => 0, 'station_id' => (int)$a['station_id']];
        break;
    }

    case 'hours_info':
        if (!empty($prev['station_id'])) $out['context'] = $prev;
        $out['reply'] = 'STARQE does not have opening hours for stations. It shows the last saved status and free ports, '
            . 'and bookings can start from 6:00 AM to 10:30 PM. For a late visit, check with the mall or site first.';
        $out['chips'] = ['Show available stations', 'How do I book?'];
        break;

    case 'payment_info':
        $out['reply'] = 'STARQE does not take payment, so there is nothing to pay when you book here. '
            . 'The total on a booking is an estimate. Ask the station which payment methods it accepts.';
        $out['chips'] = ['How much per kWh?', 'How do I book?'];
        break;

    case 'revenue': {
        if (!isAdmin()) { $out['reply'] = 'Only administrators can see revenue. I can add up your own bookings.'; $out['chips'] = ['How much have I spent?']; break; }
        $out['admin'] = true;
        $when  = aiPeriod($norm);
        $range = aiPeriodRange($when);
        if (!$range && !empty($entities['year'])) { $when = 'in ' . (int)$entities['year']; $range = [(int)$entities['year'] . '-01-01', ((int)$entities['year'] + 1) . '-01-01']; }
        $sum = dbOne("SELECT COUNT(*) n, COALESCE(SUM(total_amount),0) amt FROM bookings
                       WHERE status IN ('confirmed','completed')" . ($range ? ' AND booking_date >= ? AND booking_date < ?' : ''), $range ?? []);
        $out['reply'] = 'Confirmed and completed bookings ' . ($range ? $when : 'over all time') . ' come to **₱' . number_format((float)$sum['amt'], 2) . '** over ' . aiCount((int)$sum['n'], 'booking')
            . '. This is the estimated cost of the bookings, as STARQE does not take payment.';
        $out['chips'] = ['All bookings this month', 'Station report for ' . date('Y')];
        break;
    }

    case 'my_spending': {
        if (!isUser()) { $out['reply'] = 'Sign in and I can add up your bookings.'; break; }
        // Same rule as "Total spent" on the dashboard.
        $when  = aiPeriod($norm);
        $range = aiPeriodRange($when);
        if (!$range && !empty($entities['year'])) { $when = 'in ' . (int)$entities['year']; $range = [(int)$entities['year'] . '-01-01', ((int)$entities['year'] + 1) . '-01-01']; }
        $sum = dbOne("SELECT COUNT(*) n, COALESCE(SUM(total_amount),0) amt FROM bookings
                       WHERE user_id=? AND status IN ('confirmed','completed')" . ($range ? ' AND booking_date >= ? AND booking_date < ?' : ''), [currentUserId(), ...($range ?? [])]);
        $span = $range ? " $when" : ' in all';
        $out['reply'] = (int)$sum['n']
            ? 'Your confirmed and completed bookings' . ($range ? $span : '') . ' come' . ($range ? '' : ', over all time,') . ' to **₱' . number_format((float)$sum['amt'], 2) . '** over ' . aiCount((int)$sum['n'], 'booking') . '.'
            : 'You have no confirmed or completed bookings' . ($range ? $span : ' yet') . '.';
        $out['chips'] = ['My bookings', 'Station report for ' . date('Y')];
        break;
    }

    case 'book_nearest': {
        if (!isUser()) {
            $out['reply'] = 'You will need an account to book — it takes about a minute. Want to register?';
            $out['chips'] = [$REGISTER, 'Find stations instead'];
            break;
        }
        if ($named) {
            // A station the user named is the only one offered. Swapping in
            // another because it is free would book the wrong place.
            $rows = aiNamedStations($named);
            if (count($rows) > 1) {
                $out['reply'] = 'Which one? Tap it and I will set up the booking.';
                $out['cards'] = $rows;
                // Sent back with the tap, so "tomorrow at 3pm" is kept.
                $out['context'] = ['when' => $message];   // replaces any earlier station
                break;
            }
            if (!$rows) { $out['reply'] = 'That station is no longer listed.'; $out['chips'] = $DEFAULT_CHIPS; break; }
            if ($why = aiBlocked($rows[0])) {
                $out = array_merge($out, aiRefusal($rows[0], $why));
                // "Book it" again must still mean this station.
                $out['context'] = ['intent' => 'find_nearest', 'filters' => [], 'offset' => 0, 'station_id' => (int)$rows[0]['station_id']];
                break;
            }
        } else {
            $lost = aiLostPlace($entities, $norm);
            $want = aiCleanFilters($entities);
            unset($want['status']);
            $rows = $lost === null ? aiFindStations($want, $lat, $lng, 1) : [];
            if (!$rows) {
                [$before, $scope] = aiScope($want);
                $out['reply'] = $lost !== null ? "I could not find a station listed under **$lost**, so there is nothing to book there."
                    : "No {$before}station{$scope} has a free port right now, so there is nothing to book.";
                $out['chips'] = ['Book the nearest station', 'Which cities do you cover?'];
                break;
            }
        }
        $made = aiProposal($rows[0], $entities);
        // Never let "nearest" pass for a distance nobody measured.
        if (!$named && $lat === null && $made['proposal'] && preg_match('/\b(nearest|closest|near|nearby|malapit|pinakamalapit)\b/', $norm)) {
            $made['reply'] = 'I do not have your location, so I picked the cheapest available station instead of the nearest. ' . $made['reply'];
        }
        $out = array_merge($out, $made);
        break;
    }

    case 'my_bookings': {
        if (!isUser()) { $out['reply'] = 'Sign in and I can pull up your bookings.'; $out['chips'] = ['Find stations instead']; break; }
        $rows = aiUpcoming();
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
        $rows = array_values(array_filter(aiUpcoming(), 'canCancel'));
        if (!$rows) { $out['reply'] = (preg_match('/\b(how|paano)\b/', $norm) ? 'Open **My Bookings**, choose the booking and select Cancel. You can do that until it starts. ' : '')
            . 'You have no bookings to cancel right now.'; $out['chips'] = $DEFAULT_CHIPS; break; }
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
        $want = aiCleanFilters($entities);
        unset($want['status'], $want['sort'], $want['free']);
        $f = aiStationFilter(['any_status' => true] + $want);
        // Free public chargers are counted separately — folding ₱0.00 into
        // the minimum would quote a rate no paid station has.
        $agg  = dbOne('SELECT COUNT(*) n, MIN(price_per_kwh) lo, MAX(price_per_kwh) hi, AVG(price_per_kwh) av FROM stations ' . $f['where'] . ' AND price_per_kwh > 0', $f['params']);
        $free = (int)(dbOne('SELECT COUNT(*) c FROM stations ' . $f['where'] . ' AND price_per_kwh <= 0', $f['params'])['c'] ?? 0);
        [$before, $scope] = aiScope($want);
        if (!(int)$agg['n'] && !$free) {
            $out['reply'] = "There are no {$before}stations{$scope} on STARQE, so I have no price to give.";
            $out['chips'] = ['Which cities do you cover?', 'How much per kWh?'];
            break;
        }
        $peso = fn($n) => '₱' . number_format((float)$n, 2);
        $bits = [];
        if ((int)$agg['n']) {
            $lead   = $scope === '' && $before === '' ? 'Rates' : ucfirst(trim("{$before}rates{$scope}"));
            $bits[] = $agg['lo'] === $agg['hi'] ? "$lead: **{$peso($agg['lo'])} per kWh**."
                : "$lead run from **{$peso($agg['lo'])} to {$peso($agg['hi'])} per kWh**, averaging {$peso($agg['av'])}.";
        }
        if ((int)$agg['n'] && preg_match('/\b(\d{1,3}) ?kwh\b/', $norm, $k) && $k[1] > 1) $bits[] = "For {$k[1]} kWh that is {$peso($agg['lo'] * $k[1])} to {$peso($agg['hi'] * $k[1])}.";
        if ($free) $bits[] = ($free === 1 ? '1 public charger is' : "$free public chargers are") . ' free to use.';
        $rows = aiFindStations(['sort' => 'price'] + $want, $lat, $lng, 3);
        // The worked example needs a station that charges something.
        foreach ($rows as $x) {
            if ((float)$x['price_per_kwh'] <= 0) continue;
            $bits[] = "An hour at {$x['station_name']} (" . number_format((float)$x['power_capacity'], 1) . " kW) is about {$peso(aiEstimate($x, 1))}.";
            break;
        }
        if ($rows) $bits[] = count($rows) > 1 ? 'Cheapest available:' : 'Available now:';
        $out['reply']   = implode(' ', $bits);
        $out['cards']   = $rows;
        $out['context'] = ['intent' => 'price_query', 'filters' => $want, 'offset' => count($rows)];
        $out['chips']   = $scope === '' ? ['Cheapest station', 'Find a DC fast charger'] : ['Book a station' . $scope, 'Fastest' . $scope];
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
        // "How many in Pasig", "how many free ports in Manila".
        $want = aiCleanFilters($entities);
        unset($want['sort']);
        if (array_diff_key($want, ['status' => 1])) {
            $status = $want['status'] ?? null;
            unset($want['status']);
            $f   = aiStationFilter(['any_status' => true] + $want);
            $sum = dbOne("SELECT COUNT(*) n, COALESCE(SUM(status='available' AND available_ports>0),0) open,
                                 COALESCE(SUM(total_ports),0) ports, COALESCE(SUM(IF(status='available',available_ports,0)),0) free,
                                 COALESCE(SUM(status='maintenance'),0) maintenance, COALESCE(SUM(status='busy'),0) busy, COALESCE(SUM(status='full' OR (available_ports<1 AND status<>'maintenance')),0) AS `full`
                            FROM stations " . $f['where'], $f['params']);
            [$before, $scope] = aiScope($want);
            $n = (int)$sum['n'];
            $noun = (!empty($want['free']) ? 'free-of-charge ' : '') . $before . 'station';
            if ($status !== null) {
                $out['reply'] = '**' . (int)$sum[$status] . "** of the $n {$noun}s$scope " . ((int)$sum[$status] === 1 ? 'is ' : 'are ')
                    . ($status === 'maintenance' ? 'under maintenance' : $status) . ' right now.';
            } elseif (preg_match('/\b(ports?|plugs?|slots?)\b/', $norm)) {
                $out['reply'] = '**' . (int)$sum['free'] . ' of ' . (int)$sum['ports'] . " ports**$scope are free right now, across " . aiCount($n, $noun) . '.';
            } else {
                $out['reply'] = 'There ' . ($n === 1 ? 'is' : 'are') . ' **' . aiCount($n, $noun) . "**$scope. " . (int)$sum['open']
                    . ' can be booked now, with ' . (int)$sum['free'] . ' of ' . (int)$sum['ports'] . ' ports free.';
            }
            $out['context'] = ['intent' => 'station_count', 'filters' => $want, 'offset' => 0];
            $out['chips']   = $n ? ['Show stations' . $scope, 'Cheapest' . ($scope ?: ' station')] : ['Which cities do you cover?'];
            break;
        }
        ['stations' => $tot, 'cities' => $cty, 'ports' => $pts, 'open' => $open] = aiNetwork();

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
            $n = aiCountStations(['status' => $statusWord]);
            // The enum value is not a phrase — "currently maintenance"
            // reads as a typo. Each status gets wording that fits a
            // sentence.
            $phrase = ['maintenance' => 'under maintenance', 'busy' => 'busy',
                       'full' => 'full', 'available' => 'marked available'][$statusWord];
            $out['reply'] = 'There ' . ($n === 1 ? 'is' : 'are') . ' **' . $n . '** station' . ($n === 1 ? '' : 's')
                . ' ' . $phrase . ' right now, out of ' . $tot . ' in total.';
            if ($statusWord === 'maintenance' && $n > 0) {
                $names = array_column(dbAll("SELECT station_name FROM stations WHERE status='maintenance' LIMIT 5"), 'station_name');
                $out['reply'] .= ' (' . implode(', ', $names) . ')';
            }
            $out['chips'] = ['How many stations do we have?', 'Find the nearest station'];
            break;
        }

        $byType = dbAll('SELECT charging_type, COUNT(*) n FROM stations GROUP BY charging_type ORDER BY n DESC');
        $top    = dbAll('SELECT city, COUNT(*) n FROM stations GROUP BY city ORDER BY n DESC LIMIT 3');

        $types = [];
        foreach ($byType as $t) $types[] = $t['n'] . ' ' . $t['charging_type'];
        $cities = [];
        foreach ($top as $c) $cities[] = $c['city'] . ' (' . $c['n'] . ')';

        $out['reply'] = "We have **$tot charging stations** on STARQE right now, with $pts ports between them across $cty cities.\n\n"
            . "**$open** are marked available with a free port. The rest are busy, full, or under maintenance; busy ones can still be booked from the map.\n\n"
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
            $out['admin'] = true;
            $sum = dbOne('SELECT COUNT(*) n, COUNT(DISTINCT station_id) st, COALESCE(SUM(total_amount),0) amt,
                                 COALESCE(SUM(duration_hours),0) hrs
                            FROM bookings WHERE YEAR(booking_date)=?', [$year]);
            if (!(int)$sum['n']) {
                $out['reply'] = "No bookings were made in $year, so there is nothing to report for that year yet.";
                $out['chips'] = ['How many stations do we have?', 'Station report for ' . date('Y')];
                break;
            }
            $rows = dbAll(
                'SELECT * FROM (SELECT ' . STATION_COLUMNS . ',NULL AS distance,
                        (SELECT COUNT(*) FROM bookings b WHERE b.station_id=stations.station_id AND YEAR(b.booking_date)=?) AS bk,
                        (SELECT COALESCE(SUM(total_amount),0) FROM bookings b WHERE b.station_id=stations.station_id AND YEAR(b.booking_date)=?) AS rev
                   FROM stations) used WHERE bk > 0 ORDER BY bk DESC, rev DESC LIMIT 10', [$year, $year]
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
        if ($key === 'planner') array_push($out['chips'], 'Where should we build next?', 'Which areas have no charger?');
        else                    $out['chips'][] = 'What else can I ask?';
        break;
    }

    case 'history_log': {
        if (!isUser()) { $out['reply'] = 'Sign in and I can show your activity.'; $out['chips'] = ['Find stations instead']; break; }
        // The scope is decided here, from the session, and passed to the
        // query as a filter -- never taken from anything the user typed.
        // An admin asking for "system activity" gets everyone's; everybody
        // else gets their own rows and has no way to ask for another's.
        $wantsSystem = isAdmin() && preg_match('/\b(system|everyone|all|everybody)\b/', $norm);
        if ($wantsSystem) $out['admin'] = true;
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
            . "• On a station's **booking page**, choose **Report it** below the station\n\n"
            . "You need to be signed in. Pick the closest match — no free ports, offline, damaged, wrong details, or something else — and add a note "
            . "if you have one. It goes to the admins for review.\n\n"
            . 'I do not file it for you, because the report is attached to your account and you should see '
            . 'exactly what it says before it is sent. Want me to find a working station in the meantime?';
        $out['chips'] = [
            ['label' => 'Open the Live Map', 'action' => 'navigate', 'url' => BASE_URL . '/map.php'],
            'Find the nearest station',
        ];
        break;

    case 'about_app': {
        ['stations' => $tot, 'cities' => $cty] = aiNetwork();
        $out['reply'] = "STARQE is an EV charging station finder and booking service for the Philippines.\n\n"
            . "Right now it tracks **$tot stations across $cty cities**. You can see them on a live map, check which "
            . "ones are marked as having a free port, reserve a slot ahead of time, and keep your regular spots as favourites.\n\n"
            . 'I am the assistant side of it — tell me what you need and I will look it up or book it for you.';
        $out['chips'] = ['How do I book?', 'Which cities do you cover?', 'Find the nearest station'];
        break;
    }

    case 'how_to_book': {
        $cfg = getSettings();
        $out['reply'] = "Booking takes about three taps.\n\n"
            . (isUser() ? '' : "You need an account first; it is free.\n\n")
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

    case 'kb':
    default:
        // Last resort before admitting the miss: the imported knowledge
        // base. It sits here, after every hand-written intent, on purpose.
        // Those answer from live data — the real station count, this
        // user's bookings, today's rates — while the corpus is written
        // generically. Reaching it first would trade a fact for a
        // paraphrase.
        $kb = $route['kb'];
        if ($kb && $kb['confident']) {
            $out['intent']     = 'kb:' . $kb['intent'];
            $out['context']    = $prev ?: null;   // so "book it" still works after a question about the map
            $out['confidence'] = round(min(1.0, (float)$kb['overlap']), 2);
            // A real figure beats the stored text whenever this system can
            // produce one.
            // Map figures are public, so they are not marked as an admin answer.
            $live = aiMapLive($kb['intent']);
            if ($live === null && ($live = aiKbLive($kb['intent'], isAdmin())) !== null && isAdmin()) $out['admin'] = true;
            $out['reply']      = $live ?? aiPageNames($kb['answer']);
            $out['chips']      = array_merge(array_map($ask, $kb['alternatives']), ['What else can I ask?']);
            break;
        }
        if ($kb) {
            // Too thin to state as an answer, so the articles are offered
            // as questions to pick from.
            $out['intent'] = 'unsure';
            $out['reply']  = 'I am not sure what you mean. Is it one of these? You can also name a city or a station.';
            $out['chips']  = array_merge(array_map($ask, array_merge([$kb], $kb['alternatives'])), ['What can you do?']);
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

aiSend($out, $message);
