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

// ── Normalisation ───────────────────────────────────────────
// Smart quotes arrive from phone keyboards constantly; folding them here
// keeps every pattern below written in plain ASCII.
function aiNorm(string $s): string {
    $s = mb_strtolower(trim($s), 'UTF-8');
    $s = str_replace(['’', '‘', '“', '”', '`'], ["'", "'", '"', '"', "'"], $s);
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
                        'malapit na station', 'show me stations', 'find a station'],
            'all'   => [['where', 'find', 'show', 'nearest', 'closest', 'nearby', 'near', 'saan', 'hanap', 'malapit'],
                        ['station', 'stations', 'charger', 'chargers', 'charging', 'ev', 'port', 'plug', 'charge']],
            'any'   => ['nearest', 'closest', 'nearby', 'malapit'],
        ],
        'my_bookings' => [
            'exact' => ['my bookings', 'my booking', 'show my bookings', 'what did i book',
                        'upcoming bookings', 'my reservations', 'booking ko', 'mga booking ko'],
            'all'   => [['my', 'mine', 'ko', 'akin', 'show', 'list', 'view'],
                        ['booking', 'bookings', 'reservation', 'reservations', 'reserved', 'schedule']],
            'any'   => [],
        ],
        'cancel_booking' => [
            'exact' => ['cancel my booking', 'cancel booking', 'cancel my reservation', 'i want to cancel',
                        'cancel the booking', 'kanselahin'],
            'all'   => [['cancel', 'kanselahin', 'void', 'drop'],
                        ['booking', 'bookings', 'reservation', 'slot', 'schedule']],
            'any'   => ['cancel'],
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
            'all'   => [['my', 'show', 'list', 'saved', 'favorite', 'favourite', 'paborito'],
                        ['favorite', 'favourite', 'favorites', 'favourites', 'saved', 'station', 'stations', 'paborito']],
            'any'   => [],
        ],
        'greeting' => [
            'exact' => ['hi', 'hello', 'hey', 'good morning', 'good afternoon', 'good evening', 'kumusta',
                        'kamusta', 'magandang araw', 'yo'],
            'all'   => [],
            'any'   => [],
        ],
        'help' => [
            'exact' => ['help', 'what can you do', 'how does this work', 'commands', 'tulong', 'ano kaya mo'],
            'all'   => [['what', 'how', 'ano'], ['do', 'work', 'help', 'tulong', 'use']],
            'any'   => ['help'],
        ],
    ];
}

// Returns [intent, confidence 0..1].
function aiMatch(string $norm): array {
    $words = preg_split('/\s+/', $norm, -1, PREG_SPLIT_NO_EMPTY);
    $best  = ['fallback', 0];

    foreach (aiIntents() as $intent => $def) {
        $score = 0;
        foreach ($def['exact'] as $p) {
            // Space-padded whole-phrase test, so "hi" cannot fire inside
            // "this" and "help" cannot fire inside "helpful".
            if (strpos(" $norm ", " $p ") !== false) { $score += 10; break; }
        }
        if (!empty($def['all'])) {
            $groups = 0;
            foreach ($def['all'] as $g) { if (array_intersect($words, $g)) $groups++; }
            if ($groups === count($def['all'])) $score += 6;
        }
        foreach ($def['any'] as $k) { if (in_array($k, $words, true)) $score += 2; }
        if ($score > $best[1]) $best = [$intent, $score];
    }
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
    $cities    = array_column(dbAll('SELECT DISTINCT city FROM stations WHERE city<>""'), 'city');
    $barangays = array_column(dbAll('SELECT DISTINCT barangay FROM stations WHERE barangay IS NOT NULL AND barangay<>""'), 'barangay');
    return $cache = ['city' => $cities, 'barangay' => $barangays];
}

function aiEntities(string $norm): array {
    $e      = [];
    $places = aiPlaces();
    // Longest name first, so "quezon city" wins over a bare "quezon".
    foreach (['city', 'barangay'] as $kind) {
        $list = $places[$kind];
        usort($list, fn($a, $b) => mb_strlen($b) <=> mb_strlen($a));
        foreach ($list as $name) {
            if (strpos($norm, mb_strtolower($name)) !== false) { $e[$kind] = $name; break; }
        }
    }
    // "fast charging" means DC to a driver, so it carries the same signal.
    if (preg_match('/\b(dc|fast|rapid|mabilis)\b/', $norm))      $e['charging_type'] = 'DC';
    elseif (preg_match('/\b(ac|slow|normal|regular)\b/', $norm)) $e['charging_type'] = 'AC';

    if (preg_match('/\b(\d{4}-\d{2}-\d{2})\b/', $norm, $m))             $e['date'] = $m[1];
    elseif (preg_match('/\b(today|ngayon|now)\b/', $norm))              $e['date'] = date('Y-m-d');
    elseif (preg_match('/\b(tomorrow|bukas)\b/', $norm))                $e['date'] = date('Y-m-d', strtotime('+1 day'));

    // 3pm / 3 pm / 3:30pm / 15:00
    if (preg_match('/\b(\d{1,2})(?::(\d{2}))?\s*(am|pm)\b/', $norm, $m)) {
        $h = (int)$m[1] % 12;
        if (strtolower($m[3]) === 'pm') $h += 12;
        $e['time'] = sprintf('%02d:%02d', $h, (int)($m[2] ?? 0));
    } elseif (preg_match('/\b([01]?\d|2[0-3]):([0-5]\d)\b/', $norm, $m)) {
        $e['time'] = sprintf('%02d:%02d', (int)$m[1], (int)$m[2]);
    }
    if (preg_match('/\b(\d{1,2})\s*(hours?|hrs?|oras)\b/', $norm, $m)) $e['duration_hours'] = (int)$m[1];
    return $e;
}

// ── Slot suggestion ─────────────────────────────────────────
// Rounds up to the next half hour and never proposes a start inside the
// next 15 minutes, so a suggestion always clears the "that time has
// already passed" check in api/bookings.php by a comfortable margin.
function aiNextSlot(array $e): array {
    if (!empty($e['date']) && !empty($e['time'])) {
        return ['date' => $e['date'], 'time' => $e['time']];
    }
    $t   = new DateTime('+15 minutes');
    $min = (int)$t->format('i');
    if ($min > 30) { $t->modify('+1 hour'); $t->setTime((int)$t->format('H'), 0); }
    else           { $t->setTime((int)$t->format('H'), 30); }
    return [
        'date' => $e['date'] ?? $t->format('Y-m-d'),
        'time' => $e['time'] ?? $t->format('H:i'),
    ];
}

// ── Station lookup ──────────────────────────────────────────
// One query serves both "find" and "book": bookable stations only, with
// real spherical distance off the generated POINT column's spatial index.
function aiFindStations(array $e, ?float $lat, ?float $lng, int $limit = 5): array {
    $w = ["status='available'", 'available_ports > 0'];
    $p = [];
    if (!empty($e['charging_type'])) {
        // An AC/DC station satisfies a request for either kind.
        $w[] = '(charging_type=? OR charging_type="AC/DC")';
        $p[] = $e['charging_type'];
    }
    if (!empty($e['city']))     { $w[] = 'city=?';     $p[] = $e['city']; }
    if (!empty($e['barangay'])) { $w[] = 'barangay=?'; $p[] = $e['barangay']; }
    $where = 'WHERE ' . implode(' AND ', $w);
    $limit = max(1, min(20, $limit));

    if ($lat !== null && $lng !== null && validLatLng($lat, $lng)) {
        return dbAll(
            'SELECT ' . STATION_COLUMNS . ',(ST_Distance_Sphere(geo_point, ST_SRID(POINT(?,?),4326))/1000) AS distance
               FROM stations ' . $where . ' ORDER BY distance LIMIT ' . $limit,
            array_merge([$lng, $lat], $p)
        );
    }
    // Without coordinates, cheapest-first is the next most useful order.
    // distance stays NULL so the UI never claims a proximity that was
    // never actually measured.
    return dbAll(
        'SELECT ' . STATION_COLUMNS . ',NULL AS distance FROM stations ' . $where .
        ' ORDER BY price_per_kwh ASC, available_ports DESC LIMIT ' . $limit,
        $p
    );
}

// Mirrors the total in api/bookings.php, so the quote a user accepts is
// the amount they are actually charged.
function aiEstimate(array $s, int $hours): float {
    return round($s['power_capacity'] * $s['price_per_kwh'] * $hours, 2);
}
