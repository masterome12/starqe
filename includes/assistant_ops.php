<?php
// STARQE assistant — record lists and planning answers.
//
// Two kinds of question the rest of the assistant had no live answer for:
//
//   lists   users, all bookings, reports, history logs
//   plan    what the Urban Planner knows
//
// aiOpsRoute() recognises them and returns the filters; the aiList and
// aiPlan functions run them. Planning goes through includes/siting.php, the
// same code both pages use, so the chat and the pages give the same figures.
//
// Who may see what is decided from the session, never from the message:
// $scope is null for an administrator asking about everyone, or the one
// account whose rows may be read.

require_once __DIR__ . '/siting.php';

const AI_LIST_PAGE  = 20;
const AI_LISTS      = ['users', 'bookings', 'reports', 'history'];
const AI_PLAN_KINDS = ['summary', 'area', 'gaps', 'thin', 'served', 'far', 'cities', 'rating', 'sites', 'need', 'compare', 'how', 'factors'];
const AI_SITING_KINDS = ['sites', 'need', 'compare', 'how', 'factors'];
const AI_REPORT_TYPES = ['full' => 'Full', 'offline' => 'Offline', 'damaged' => 'Damaged', 'wrong_info' => 'Wrong information', 'other' => 'Other'];
const AI_PERIODS = ['today', 'yesterday', 'tomorrow', 'this week', 'last week', 'this month', 'last month', 'this year', 'last year'];

// ── Recognising the question ────────────────────────────────

function aiPeriod(string $norm): ?string {
    foreach (AI_PERIODS as $p) if (aiHasPhrase($norm, $p)) return $p;
    return aiHasPhrase($norm, 'ngayon') ? 'today' : null;
}

// [from, to) for a period, or null when it is not one we know.
function aiPeriodRange(?string $p): ?array {
    if (!in_array($p, AI_PERIODS, true)) return null;
    [$from, $len] = [
        'today' => ['today', '+1 day'], 'yesterday' => ['yesterday', '+1 day'], 'tomorrow' => ['tomorrow', '+1 day'],
        'this week' => ['monday this week', '+1 week'], 'last week' => ['monday last week', '+1 week'],
        'this month' => ['first day of this month', '+1 month'], 'last month' => ['first day of last month', '+1 month'],
        'this year' => ['first day of january this year', '+1 year'], 'last year' => ['first day of january last year', '+1 year'],
    ][$p];
    $d = new DateTime($from);
    return [$d->format('Y-m-d'), (clone $d)->modify($len)->format('Y-m-d')];
}

// An account named in the message. Two matching names beat one, and a name
// several people share is left alone rather than guessed at.
function aiUserMatch(string $norm): ?array {
    $said = array_flip(explode(' ', preg_replace("/'s\\b/", '', $norm)));
    $best = 0; $hits = [];
    foreach (dbAll('SELECT user_id, fullname FROM users') as $u) {
        $n = 0;
        foreach (array_unique(explode(' ', aiNorm($u['fullname']))) as $w) {
            // Words that are ordinary in these questions are not names here.
            if (strlen($w) >= 3 && isset($said[$w]) && !preg_match('/^(user|admin|administrator|system|starqe|sample|test|the|all)$/', $w)) $n++;
        }
        if (!$n || $n < $best) continue;
        if ($n > $best) { $best = $n; $hits = []; }
        $hits[] = $u;
    }
    return count($hits) === 1 ? $hits[0] : null;
}

// Planning areas named in the message. Several share a name across cities,
// so a city in the message narrows them.
function aiAreaMatch(string $norm, ?string $city): array {
    $best = 0; $hits = [];
    foreach (dbAll('SELECT barangay_id, city, name FROM barangays') as $b) {
        if ($city !== null && $b['city'] !== $city) continue;
        $n = aiNorm($b['name']);
        $forms = [$n];
        if (strncmp($n, 'santa ', 6) === 0) $forms[] = 'sta ' . substr($n, 6);
        if (strpos($n, 'poblacion') !== false) array_push($forms, 'pasig centro', 'poblacion');
        foreach ($forms as $f) {
            if (!aiHasPhrase($norm, $f) || strlen($f) < $best) continue;
            if (strlen($f) > $best) { $best = strlen($f); $hits = []; }
            $hits[$b['barangay_id']] = (int)$b['barangay_id'];
        }
    }
    return array_values($hits);
}

function aiPlanCities(): array {
    static $c = null;
    return $c ??= array_column(dbAll('SELECT DISTINCT city FROM barangays ORDER BY city'), 'city');
}

// Numbers are read from the original message: normalising drops the point
// in "1.5 km" and the sign in "80%".
function aiPlanNumbers(string $raw, string $norm, bool $bare = false): array {
    $raw = strtr(mb_strtolower($raw), ['one' => '1', 'two' => '2', 'three' => '3', 'four' => '4', 'five' => '5',
                                       'six' => '6', 'seven' => '7', 'eight' => '8', 'nine' => '9', 'ten' => '10']);
    $o = [];
    if (preg_match('/(\d+(?:\.\d+)?)\s*(?:km|kms|kilometers?|kilometres?)\b/', $raw, $m))  $o['radius'] = (float)$m[1];
    elseif (preg_match('/(\d{2,5})\s*(?:m|meters?|metres?)\b/', $raw, $m))                 $o['radius'] = $m[1] / 1000;
    if (preg_match('/(\d{1,3})\s*(?:%|percent)/', $raw, $m))                               $o['goal_pct'] = max(1, min(100, (int)$m[1]));
    if (preg_match('/\b(\d{1,2})\s+(?:\w+\s+){0,2}(?:stations?|sites?|locations?|spots?|chargers?|places?)\b/', $raw, $m)
        || preg_match('/\b(?:top|best|next|first)\s+(\d{1,2})\b(?!\s*(?:km|m\b|%))/', $raw, $m)
        || ($bare && preg_match('/^\D*\b(\d{1,2})\b(?!\.|\s*(?:km|kilo|m\b|met|%))\D*$/', $raw, $m))) $o['p'] = max(1, min(25, (int)$m[1]));
    if (isset($o['radius'])) $o['radius'] = max(0.2, min(25.0, $o['radius']));
    if (preg_match('/\b(too few ports|few ports|not enough ports|crowded|overloaded|underserved|under-served|thin)\b/', $norm)) $o['goal'] = 'thin';
    return $o;
}

// An email address in the message as typed; aiNorm() drops the @ and dots.
function aiEmail(string $raw): ?string {
    return preg_match('/[a-z0-9._%+-]+@[a-z0-9-]+(\.[a-z0-9-]+)+/i', $raw, $m) ? $m[0] : null;
}

// The answer's filters, or null when this is some other question.
function aiOpsRoute(string $raw, string $norm, array $e, bool $isAdmin, array $prev): ?array {
    // The address picks the account; its words are not part of the question.
    $email = $isAdmin ? aiEmail($raw) : null;
    if ($email !== null) $norm = aiFixTypos(aiNorm($raw = str_replace($email, ' ', $raw)));
    $has   = fn(string $w) => (bool)preg_match('/\b(' . $w . ')\b/u', $norm);
    $words = substr_count($norm, ' ') + 1;

    // "How about Manila", "within 2 km" and "10 stations", after a planning
    // answer, change that answer's settings.
    if ($isAdmin && !empty($prev['plan']) && $words <= 7
        && preg_match('/^(how about|what about|what if|and|only|just|now|in|within|for|with|use|try|top|\d)\b/', $norm)
        && !$has('bookings?|users?|reports?|history|logs?|price|cost|book')) {
        $new  = aiPlanNumbers($raw, $norm, true);
        $city = in_array($e['city'] ?? '', aiPlanCities(), true) ? $e['city'] : null;
        $area = aiAreaMatch($norm, $city);
        if ($city) $new['city'] = $city;
        if ($area) $new = ['kind' => 'area', 'areas' => $area] + $new;
        elseif ($city && $prev['plan']['kind'] === 'area') $new['kind'] = 'summary';
        elseif (isset($new['p']) && !in_array($prev['plan']['kind'], AI_SITING_KINDS, true)) $new['kind'] = 'sites';
        if ($new) return ['op' => 'plan', 'plan' => $new + $prev['plan']];
    }

    if ($plan = aiPlanRoute($raw, $norm, $e, $isAdmin)) return $plan;

    // How-to questions and requests to change something belong to the help
    // articles. "Disabled users" is a filter; "disable a user" is not.
    $listWord = $has('list|show|display|view|see|give');
    if ($has('how do|how can|how to|how does|how should|how long|paano|why|bakit|can you explain|what does|means?|difference|'
        . 'edit|add|create|delete|remove|approve|reject|change|update|export|import|download|manage|disable|enable|submit|generate|filter|search page|page')) return null;
    if (!$listWord && $has('what is|what are the statuses|where|can i')) return null;

    $mine   = $has('my|mine|ko|akin|did i|have i|i have|i made|i filed|i did|i booked');
    $who    = $isAdmin && !$mine ? aiUserMatch($norm) : null;
    if ($email !== null) {
        $who = dbOne('SELECT user_id, fullname FROM users WHERE email=?', [$email]);
        if (!$who) return ['op' => 'no_account', 'email' => $email];
        $mine = false;
    }
    $period = aiPeriod($norm);
    $month  = !empty($e['year']) ? (string)$e['year'] : null;
    $f      = array_filter(['user_id' => $who['user_id'] ?? null, 'period' => $period, 'year' => $month]);
    $everyone = $has('all|every|everyone|everybody|system|users|user|customers?|drivers?|network|lahat');
    $asksList = $listWord || $everyone || $who || $period || $month
             || $has('latest|recent|newest|new|past|previous|old|many|count|total|number|who|ilan|ilang');
    // An administrator asking without "my" means the whole system.
    $list = fn(string $name, array $more = []) => ['op' => 'list', 'list' => $name, 'filters' => $f + $more, 'mine' => !$isAdmin || $mine];

    // ── Sign-ins across accounts ──
    if ($isAdmin && !$mine && $has('logins?|sign ins?|logged in|signed in') && ($everyone || $who || $period || $has('logs?|history'))) {
        return $list('history', ['kind' => 'LOGIN']);
    }
    // ── Bookings ──
    $status = null;
    foreach (['pending' => 'pending', 'unapproved' => 'pending', 'confirmed' => 'confirmed', 'approved' => 'confirmed',
              'cancelled' => 'cancelled', 'canceled' => 'cancelled', 'completed' => 'completed', 'finished' => 'completed'] as $w => $s) {
        if ($has($w)) { $status = $s; break; }
    }
    if (($has('bookings|reservations') || ($has('booking|reservation') && ($has('list|history|logs?|all')))) && !$has('report|busiest|statistics|stats|summary|cancel|double')) {
        $wide = $status !== null || $period || $month || !empty($e['city']) || $has('all|every|history|logs?|past|previous|old|latest|recent|many|count|total|number|ilan|lahat');
        $more = array_filter(['status' => $status, 'city' => $e['city'] ?? null]);
        if ($isAdmin && !$mine && ($asksList || $wide || $words <= 2)) return $list('bookings', $more);
        if ($wide) return $list('bookings', $more);
        return null;
    }
    // ── Reports filed about stations ──
    $usage = $has('busiest|statistics|stats|summary|performance|usage|yearly|annual|revenue|booking|bookings|each');
    if (!$usage && !preg_match('/\breport (a|an|the|this|my)\b/', $norm)
        && ($has('reports|complaints') || ($has('report') && $has('list|info|information|details|status|logs?|history|pending|approved|rejected|fault|issue')))) {
        $rs = $has('pending|open|unresolved|new') ? 'pending' : ($has('approved|resolved|accepted') ? 'approved' : ($has('rejected|declined') ? 'rejected' : null));
        $type = $has('offline') ? 'offline' : ($has('damaged|broken') ? 'damaged' : ($has('wrong info|wrong information') ? 'wrong_info' : null));
        return $list('reports', array_filter(['status' => $rs, 'type' => $type]));
    }
    // ── History ──
    if ($has('history|logs|activity|activities|audit|system log|activity log|history log') && !$has('logins?|sign ins?|charging history')) {
        $kind = $has('stations?') ? 'STATION' : ($has('favou?rites?') ? 'FAVORITE' : ($has('registrations?|sign ups?') ? 'REGISTER' : null));
        return $list('history', array_filter(['kind' => $kind]));
    }
    // ── Accounts ──
    if (!$mine && $has('users?|accounts?|customers?|drivers?|members?|admins?|administrators?')
        && ($asksList || $words <= 2 || $has('enabled|disabled|active|inactive|registered|admins|administrators|find|search|info|information|details'))) {
        if ($words <= 1 && !$has('users|accounts|customers|drivers|members|admins|administrators')) return null;
        return ['op' => 'list', 'list' => 'users', 'mine' => false, 'filters' => $f + array_filter([
            'status' => $has('disabled|inactive|blocked|deactivated') ? 'disabled' : ($has('enabled|active') ? 'enabled' : null),
            'role'   => $has('admins?|administrators?') ? 'admin' : null,
        ])];
    }
    // "Who is Juan Dela Cruz"
    if ($who && $words <= 6 && ($norm === '' || $has('who|find|search|info|information|details|about'))) return $list('users');
    return null;
}

function aiPlanRoute(string $raw, string $norm, array $e, bool $isAdmin): ?array {
    $has   = fn(string $w) => (bool)preg_match('/\b(' . $w . ')\b/u', $norm);
    $words = substr_count($norm, ' ') + 1;
    if ($has('book|reserve|price|cost|magkano|do you cover|export|download|save|delete')) return null;

    $named   = $has('siting|optimi[sz]er|optimi[sz]e|optimi[sz]ation|optimal|annealing|qubo');
    $planner = $has('planner');
    $site    = $has('stations?|chargers?|sites?|locations?|charging');
    $build   = ($site && ($has('build|expand|expansion|invest') || $has('new stations?|new chargers?|new sites?|more stations|additional stations?')))
            || preg_match('/\bwhere (should|to|do|can|could|would)\b.*\b(build|put|place|install|locate|add|expand)\b/', $norm)
            || preg_match('/\bshould (we|i) (build|expand)\b/', $norm)
            || preg_match('/\b(best|recommended|suggested|recommend|suggest|ideal|priority|top \w+)\b.*\b(sites|site|locations?|spots?)\b/', $norm)
            || preg_match('/\bhow many\b.*\b(needed|need|enough|required|should we|to cover|to reach|to serve)\b/', $norm);
    $noCharger = preg_match('/\b(no|without|lack|lacks|lacking|need|needs|missing)\b.{0,20}\b(chargers?|stations?|coverage)\b/', $norm)
              && $has('areas?|barangays?|people|residents|population|places|which|districts?');
    $cover = $has('coverage|uncovered|unserved|underserved|under-served|well served|badly served|poorly served|served|charger gaps?|gaps?|covered|residents|people per port|farthest from|furthest from')
          || $noCharger || $planner
          || ($has('areas?|barangays?|people|residents|places|districts?')
              && $has('farthest|furthest|too few ports|few ports|not enough ports|crowded|percent|percentage|how many people') && $has('ports?|chargers?|stations?'));
    if (!$named && !$build && !$cover) return null;

    // Everyone may ask which cities have stations; that is a different answer.
    if (!$isAdmin) {
        return ($named || $build || $planner) && !$has('page|what is|open') ? ['op' => 'admin_only'] : null;
    }
    $city = in_array($e['city'] ?? '', aiPlanCities(), true) ? $e['city'] : null;
    $area = aiAreaMatch($norm, $city);
    $plan = aiPlanNumbers($raw, $norm) + array_filter(['city' => $city]);
    // Somewhere we have stations but no population figures for.
    if (!$city && !$area && (!empty($e['city']) || !empty($e['region']))) $plan['other'] = $e['city'] ?? $e['region'];
    $go = fn(string $kind, array $more = []) => ['op' => 'plan', 'plan' => $more + ['kind' => $kind] + $plan];

    if ($named || $build) {
        if ($has('compare|versus|vs') && $has('methods?|solvers?|algorithms?|greedy|annealing')) return $go('compare');
        if ($has('greedy|annealing|quantum|qubo')) return $go('compare');
        if ($named && $has('consider|account for|take into account|factors?|include|based on|limitations?|not know|criteria|traffic|flood|cost|zoning|demand')) return $go('factors');
        if (isset($plan['goal_pct']) || preg_match('/\bhow many\b/', $norm)) return $go('need');
        if ($named && !$build && $has('how does|how do|how are|how is|method|algorithm|works?|rank|score|formula|calculated')) return $go('how');
        if ($area) return $go('area', ['areas' => $area]);
        if ($build) return $has('how do i|how to add|how can i add') ? null : $go('sites');
        if ($has('results?|run|recommendations?|recommends?|suggestions?|suggests?|show|list|give|plan|answer|say|says|solve') || isset($plan['p']) || isset($plan['radius']) || $city) {
            return $has('page|open|what is the siting|run the optimi[sz]er|how') ? null : $go('sites');
        }
        return null;
    }
    if ($has('open|page')) return null;
    if ($area) return $go('area', ['areas' => $area]);
    if ($has('how does|how is|how are|calculated|computed|measured|formula|rated|rating|ratings|mean|means|define|definition|method|roads?|straight line|travel time|traffic')) return $go('rating');
    if ($has('farthest|furthest')) return $go('far');
    if ($has('cities|city') && $has('which|compare|best|worst|better|by|per|each') || ($has('compare') && $has('manila') && $has('pasig'))) {
        unset($plan['city']);
        return $go('cities');
    }
    if ($has('best|well served|good') && !$has('gaps?')) return $go('served');
    if (($plan['goal'] ?? '') === 'thin') return $go('thin');
    if ($has('how many|percent|percentage|population|people|residents') || strpos($raw, '%') !== false) return $go('summary');
    if ($noCharger || $has('gaps?|uncovered|unserved|worst|priority|priorities|urgent|badly served|poorly served|not covered|not served')) return $go('gaps');
    // Bare "urban planner" is a request for the page.
    if ($planner && $words <= 3 && !$city) return null;
    if ($has('what is') && !$city && !$has('current|our|the coverage (of|in|for|rate|now)')) return null;
    // "Coverage area" and the like are asking where STARQE operates.
    if ($norm === 'coverage' || $has('coverage areas?|service areas?')) return null;
    return $go('summary');
}

// Planning settings that came back from the browser with a follow-up.
function aiCleanPlan($p): ?array {
    if (!is_array($p) || !in_array($p['kind'] ?? '', AI_PLAN_KINDS, true)) return null;
    $o = ['kind' => $p['kind']];
    if (in_array($p['city'] ?? '', aiPlanCities(), true)) $o['city'] = $p['city'];
    if (is_numeric($p['radius'] ?? null))   $o['radius']   = max(0.2, min(25.0, (float)$p['radius']));
    if (is_numeric($p['p'] ?? null))        $o['p']        = max(1, min(25, (int)$p['p']));
    if (is_numeric($p['goal_pct'] ?? null)) $o['goal_pct'] = max(1, min(100, (int)$p['goal_pct']));
    if (($p['goal'] ?? '') === 'thin')      $o['goal']     = 'thin';
    if (is_array($p['areas'] ?? null))      $o['areas']    = array_slice(array_map('intval', array_filter($p['areas'], 'is_numeric')), 0, 5);
    return $o['kind'] === 'area' && empty($o['areas']) ? null : $o;
}

// List filters from a "show more" button. Unknown values are dropped.
function aiCleanList(array $f): array {
    $o = [];
    foreach (['status' => ['pending', 'confirmed', 'cancelled', 'completed', 'approved', 'rejected', 'enabled', 'disabled'],
              'role' => ['admin'], 'type' => array_keys(AI_REPORT_TYPES), 'period' => AI_PERIODS,
              'kind' => ['LOGIN', 'STATION', 'FAVORITE', 'REGISTER'], 'city' => aiPlaces()['city']] as $k => $ok) {
        if (is_string($f[$k] ?? null) && in_array($f[$k], $ok, true)) $o[$k] = $f[$k];
    }
    if (is_numeric($f['user_id'] ?? null)) $o['user_id'] = (int)$f['user_id'];
    if (is_numeric($f['year'] ?? null))    $o['year']    = (string)(int)$f['year'];
    return $o;
}

// ── Lists ───────────────────────────────────────────────────
// Rows come back ready to draw: title, sub, badge and an optional link.
function aiList(string $list, array $f, ?int $scope, int $offset = 0): array {
    $offset = max(0, min(100000, $offset));
    $w = []; $p = [];
    $and = function (string $sql, ...$v) use (&$w, &$p) { $w[] = $sql; array_push($p, ...$v); };
    $dateCol = ['users' => 'u.created_at', 'bookings' => 'b.booking_date', 'reports' => 'r.created_at', 'history' => 'h.created_at'][$list];
    if ($range = aiPeriodRange($f['period'] ?? null)) $and("$dateCol >= ? AND $dateCol < ?", ...$range);
    elseif (!empty($f['year']))                       $and("YEAR($dateCol) = ?", (int)$f['year']);
    $userCol = ['users' => 'u', 'bookings' => 'b', 'reports' => 'r', 'history' => 'h'][$list] . '.user_id';
    if ($scope !== null)            $and("$userCol = ?", $scope);
    elseif (!empty($f['user_id']))  $and("$userCol = ?", $f['user_id']);

    $status = $f['status'] ?? null;
    switch ($list) {
        case 'users':
            $from = 'users u';
            if ($status)             $and('u.status = ?', $status);
            if (!empty($f['role']))  $and('u.role = ?', $f['role']);
            $cols = 'u.fullname, u.email, u.role, u.status, u.created_at, (SELECT COUNT(*) FROM bookings b WHERE b.user_id=u.user_id) n';
            $order = 'u.created_at DESC, u.user_id DESC';
            break;
        case 'bookings':
            $from = 'bookings b JOIN users u ON u.user_id=b.user_id JOIN stations s ON s.station_id=b.station_id';
            if ($status)             $and('b.status = ?', $status);
            if (!empty($f['city']))  $and('s.city = ?', $f['city']);
            $cols = 'b.*, u.fullname, s.station_name';
            $order = 'b.booking_date DESC, b.booking_time DESC, b.booking_id DESC';
            break;
        case 'reports':
            $from = 'reports r JOIN users u ON u.user_id=r.user_id JOIN stations s ON s.station_id=r.station_id';
            if ($status)             $and('r.status = ?', $status);
            if (!empty($f['type']))  $and('r.report_type = ?', $f['type']);
            $cols = 'r.*, u.fullname, s.station_name, s.city';
            $order = "r.status='pending' DESC, r.created_at DESC, r.report_id DESC";
            break;
        default:
            $from = 'history h LEFT JOIN users u ON u.user_id=h.user_id';
            if (!empty($f['kind']))  $and('h.action LIKE ?', $f['kind'] . '%');
            $cols = 'h.action, h.description, h.created_at, u.fullname';
            $order = 'h.created_at DESC, h.history_id DESC';
    }
    $where = $w ? 'WHERE ' . implode(' AND ', $w) : '';
    $total = (int)dbOne("SELECT COUNT(*) c FROM $from $where", $p)['c'];
    $rows  = dbAll("SELECT $cols FROM $from $where ORDER BY $order LIMIT " . AI_LIST_PAGE . " OFFSET $offset", $p);
    $shown = $offset + count($rows);

    $out = ['rows' => array_map(fn($r) => aiListRow($list, $r, $scope === null), $rows), 'admin' => $scope === null];
    $out['reply'] = $offset ? "Showing $shown of $total." : aiListReply($list, $f, $scope, $total, $from, $where, $p);
    if (!$offset && $total > $shown) $out['reply'] .= " Newest $shown first:";

    $chips = [];
    if ($total > $shown) {
        $chips[] = ['label' => 'Show ' . min(AI_LIST_PAGE, $total - $shown) . ' more (' . ($total - $shown) . ' left)',
                    'action' => 'more_list', 'list' => $list, 'filters' => $f, 'mine' => $scope !== null, 'offset' => $shown];
    }
    $out['chips'] = array_merge($chips, aiListChips($list, $f, $scope === null));
    return $out;
}

function aiListRow(string $list, array $r, bool $all): array {
    $when = fn($t) => date('M j, Y, g:i A', strtotime($t));
    switch ($list) {
        case 'users':
            return ['title' => $r['fullname'], 'badge' => $r['status'],
                    'sub' => $r['email'] . ' · ' . ($r['role'] === 'admin' ? 'Administrator' : 'User') . ' · joined '
                           . date('M j, Y', strtotime($r['created_at'])) . ' · ' . aiCount((int)$r['n'], 'booking')];
        case 'bookings':
            return ['title' => $r['station_name'], 'badge' => $r['status'], 'url' => BASE_URL . '/booking.php?ref=' . rawurlencode($r['reference_no']),
                    'sub' => ($all ? $r['fullname'] . ' · ' : '') . $when($r['booking_date'] . ' ' . $r['booking_time']) . ' · '
                           . (int)$r['duration_hours'] . 'h · ₱' . number_format((float)$r['total_amount'], 2) . ' · ' . $r['reference_no']];
        case 'reports':
            return ['title' => $r['station_name'] . ': ' . (AI_REPORT_TYPES[$r['report_type']] ?? 'Other'), 'badge' => $r['status'],
                    'sub' => ($all ? $r['fullname'] . ' · ' : '') . $when($r['created_at'])
                           . ($r['remarks'] ? ' · "' . mb_strimwidth($r['remarks'], 0, 140, '…', 'UTF-8') . '"' : '')
                           . ($r['admin_note'] ? ' · Reply: ' . mb_strimwidth($r['admin_note'], 0, 100, '…', 'UTF-8') : '')];
    }
    // Sign-in descriptions hold an address, and a chat gets screenshotted
    // more casually than the History page does.
    $detail = !$all || in_array($r['action'], ['LOGIN', 'LOGOUT', 'LOGIN_LOCKED', 'REGISTER'], true) ? '' : ' · ' . $r['description'];
    return ['title' => aiActionLabel($r['action']),
            'sub'   => ($all ? ($r['fullname'] ?? 'System') . ' · ' : '') . $when($r['created_at']) . $detail];
}

function aiCount(int $n, string $word): string {
    return number_format($n) . ' ' . $word . ($n === 1 ? '' : 's');
}

function aiListReply(string $list, array $f, ?int $scope, int $total, string $from, string $where, array $p): string {
    $when = !empty($f['period']) ? ' ' . (in_array($f['period'], ['today', 'yesterday', 'tomorrow'], true) ? 'for ' : '') . $f['period'] : (!empty($f['year']) ? ' in ' . $f['year'] : '');
    $name = $scope === null && !empty($f['user_id']) ? (string)(dbOne('SELECT fullname FROM users WHERE user_id=?', [$f['user_id']])['fullname'] ?? '') : '';
    $for  = $name !== '' ? " for **$name**" : '';
    $word = isset($f['status']) ? $f['status'] . ' ' : '';
    $you  = $scope !== null;
    if ($list === 'users') {
        if ($name !== '') return $total ? "Here is **$name**'s account." : 'I could not find that account.';
        $noun = $word . (isset($f['role']) ? 'administrator account' : 'account');
        if (!$total) return "There are no {$noun}s" . ($when ? " created$when" : '') . '.';
        return 'There ' . ($total === 1 ? 'is' : 'are') . ' **' . aiCount($total, $noun) . '**' . ($when ? " created$when" : '') . '.';
    }
    if ($list === 'bookings') {
        $in = isset($f['city']) ? ' in ' . $f['city'] : '';
        if (!$total) return ($you ? 'You have no ' : 'There are no ') . "{$word}bookings$in$for$when.";
        $by = dbAll("SELECT b.status, COUNT(*) n, SUM(b.total_amount) amt FROM $from $where GROUP BY b.status", $p);
        $paid = 0.0; $bits = [];
        foreach ($by as $x) {
            $bits[] = $x['n'] . ' ' . $x['status'];
            if (in_array($x['status'], ['confirmed', 'completed'], true)) $paid += (float)$x['amt'];
        }
        return ($you ? 'You have' : 'There ' . ($total === 1 ? 'is' : 'are')) . ' **' . aiCount($total, "{$word}booking") . "**$in$for$when"
            . ($word === '' ? ': ' . implode(', ', $bits) : '') . '.'
            . ($paid > 0 ? ' Confirmed and completed ones come to ₱' . number_format($paid, 2) . '.' : '');
    }
    if ($list === 'reports') {
        $type = isset($f['type']) ? strtolower(AI_REPORT_TYPES[$f['type']]) . ' ' : '';
        if (!$total) return ($you ? 'You have not filed any ' : 'There are no ') . "$word{$type}reports$for$when.";
        $by = [];
        foreach (dbAll("SELECT r.status, COUNT(*) n FROM $from $where GROUP BY r.status", $p) as $x) $by[] = $x['n'] . ' ' . $x['status'];
        return ($you ? 'You have filed' : 'There ' . ($total === 1 ? 'is' : 'are')) . ' **' . aiCount($total, "$word{$type}report") . "**$for$when"
            . ($word === '' ? ': ' . implode(', ', $by) : '') . '.';
    }
    $what = ['LOGIN' => 'sign-in', 'STATION' => 'station change', 'FAVORITE' => 'saved-station change', 'REGISTER' => 'registration'][$f['kind'] ?? ''] ?? 'log entry';
    if (!$total) return "Nothing is recorded$for$when.";
    $n = number_format($total) . ' ' . ($total === 1 ? $what : ($what === 'log entry' ? 'log entries' : $what . 's'));
    return ($you ? 'Your activity' : 'The history log') . " has **$n**$for$when.";
}

function aiListChips(string $list, array $f, bool $all): array {
    $open = fn(string $label, string $url) => ['label' => $label, 'action' => 'navigate', 'url' => BASE_URL . $url];
    if ($list === 'users')    return [$open('Open Users', '/admin/users.php'), 'Disabled users', 'All bookings'];
    if ($list === 'bookings') return $all ? [$open('Open Bookings', '/admin/bookings.php'), 'Pending bookings', 'Bookings today', 'Bookings this month']
                                          : [$open('Open My Bookings', '/bookings.php'), 'Book another station'];
    if ($list === 'reports')  return $all ? [$open('Open Reports', '/admin/reports.php'), 'Pending reports', 'History logs'] : ['Find the nearest station'];
    return $all ? [$open('Open History Log', '/admin/history.php'), 'History logs today', 'Station history logs']
                : [$open('Open Activity History', '/history.php'), 'When did I last log in?'];
}

// ── Planning ────────────────────────────────────────────────

function aiPlanAnswer(array $q): array {
    $city   = $q['city'] ?? null;
    $radius = (float)($q['radius'] ?? 1.0);
    $goal   = $q['goal'] ?? 'gap';
    $n      = fn($x) => number_format((float)$x);
    $km     = fn($x) => $x === null ? 'an unknown distance' : ($x < 1 ? round($x * 1000) . ' m' : rtrim(rtrim(number_format((float)$x, 2), '0'), '.') . ' km');
    $within = 'within ' . $km($radius);
    $in     = $city ? " in $city" : ' in ' . implode(' and ', aiPlanCities());
    $siting = in_array($q['kind'], AI_SITING_KINDS, true);
    // The page counts ports, and a new station there has two unless changed.
    $link   = array_filter(['city' => $city, 'radius' => $radius,
                            'ports' => $siting && isset($q['p']) ? max(2, min(60, $q['p'] * 2)) : null,
                            'weight' => $siting && ($q['goal'] ?? '') === 'thin' ? 50 : null]);
    $open   = ['label' => $siting ? 'Compare plans' : 'Open Urban Planner', 'action' => 'navigate',
               'url' => BASE_URL . '/admin/planner.php' . ($link ? '?' . http_build_query($link) : '') . ($siting ? '#compare' : '')];
    $out    = ['admin' => true, 'rows' => [], 'context' => ['plan' => $q], 'chips' => [$open]];
    $rating = ['gap' => 'No charger nearby', 'thin' => 'Too few ports', 'ok' => 'Served'];
    $row    = fn(array $a) => ['title' => $a['name'] . ', ' . $a['city'], 'badge' => $a['status'], 'badge_text' => $rating[$a['status']],
        'sub' => $n($a['population']) . ' residents · nearest charger ' . $km($a['nearest_km']) . ' (' . $a['nearest'] . ')'
               . ($a['people_per_port'] ? ' · ' . $n($a['people_per_port']) . ' people per port' : '')];

    if (!empty($q['other'])) {
        return ['reply' => "I have no population figures for **{$q['other']}**, so I cannot plan there. The planning tools cover "
                         . implode(' and ', aiPlanCities()) . '.',
                'chips' => array_map(fn($c) => 'Coverage in ' . $c, aiPlanCities())] + $out;
    }

    if ($q['kind'] === 'rating') {
        $out['reply'] = "The Urban Planner measures the straight line from the centre of each area to every charger. \"Nearby\" means 1 km unless you choose another distance, and you can ask me for one.\n\n"
            . "**No charger nearby:** nothing within that distance.\n"
            . "**Too few ports:** a charger is in reach, but so many people share its ports that the area gets less than half the average.\n"
            . "**Served:** everything else.\n\n"
            . 'Every station counts, even one that is busy or under maintenance today. Population figures are estimates.';
        $out['chips'][] = 'Which areas have no charger?';
        return $out;
    }
    if ($q['kind'] === 'how') {
        $out['reply'] = "Every area centre is a possible site. The optimiser picks the one that brings the most people within reach of a charger, then repeats for whoever is still left out. "
            . "People who already have a charger nearby add nothing, so sites land where the gap is.\n\n"
            . 'That is the maximal covering location problem, solved with a greedy method. You can check it against simulated annealing on the Method tab.';
        array_push($out['chips'], 'Where should we build next?', 'Compare the optimiser methods', 'What does the optimiser consider?');
        return $out;
    }
    if ($q['kind'] === 'factors') {
        $out['reply'] = "The optimiser uses three things: where people live, where the current stations are, and the distance you count as nearby.\n\n"
            . "It does **not** know about traffic, flood risk, zoning, land cost, power supply, parking, income or how many residents own an EV. "
            . "Distances are straight lines, not roads. Treat its list as a shortlist to investigate, not a final decision.";
        array_push($out['chips'], 'Where should we build next?', 'How does the optimiser work?');
        return $out;
    }

    if (!$siting) {
        $all   = planAreas(null, $radius);
        $of    = fn(?string $c) => $c === null ? $all : array_values(array_filter($all, fn($a) => $a['city'] === $c));
        $areas = $of($city);
        $t     = planTotals($areas);
        $pick  = function (string $status) use ($areas): array {
            $x = array_values(array_filter($areas, fn($a) => $a['status'] === $status));
            usort($x, fn($a, $b) => $b['population'] <=> $a['population']);
            return $x;
        };
        $more = fn(array $list, int $max = 10) => count($list) > $max ? " Here are the $max with the most residents:" : '';
        switch ($q['kind']) {
            case 'area': {
                // Read without the city filter, as an area may be named alone.
                $rows = array_values(array_filter($all, fn($a) => in_array($a['barangay_id'], $q['areas'], true)));
                $bits = [];
                foreach ($rows as $a) {
                    $bits[] = "**{$a['name']}, {$a['city']}** has {$n($a['population'])} residents. "
                        . ($a['status'] === 'gap'
                            ? "It has **no charger $within**. The nearest is {$a['nearest']}, {$km($a['nearest_km'])} away."
                            : aiCount($a['stations_in_reach'], 'station') . ' with ' . aiCount($a['ports_in_reach'], 'port') . " " . ($a['stations_in_reach'] === 1 ? 'is' : 'are') . " $within, about {$n($a['people_per_port'])} people per port. "
                              . ($a['status'] === 'thin' ? 'That rates as **too few ports**.' : 'That rates as **served**.')
                              . " The nearest is {$a['nearest']}, {$km($a['nearest_km'])} away.");
                }
                // Its place in the build order answers "should we build here".
                if (count($rows) === 1) {
                    foreach (aiPlanSolve(null, $radius, 'gap', 25)['sites'] as $i => $s) {
                        if ($s['barangay_id'] === $rows[0]['barangay_id']) {
                            $bits[] = 'The optimiser suggests building here, as number **' . ($i + 1) . "** on its list. It would bring a charger to {$n($s['gain'])} people.";
                        } elseif (in_array($rows[0]['name'], $s['names'], true) && $rows[0]['status'] === 'gap') {
                            $bits[] = 'The optimiser would reach it from **' . $s['name'] . ', ' . $s['city'] . '**, number ' . ($i + 1) . ' on its list.';
                        }
                    }
                }
                $out['reply'] = implode("\n\n", $bits) ?: 'I could not find that area.';
                array_push($out['chips'], 'Which areas have no charger?', 'Where should we build next?');
                return $out;
            }
            case 'gaps': {
                $x = $pick('gap');
                $out['reply'] = $x ? '**' . aiCount(count($x), 'area') . "**$in, home to {$n($t['gap_pop'])} people, " . (count($x) === 1 ? 'has' : 'have') . " no charger $within." . $more($x)
                                   : "Every area$in has a charger $within.";
                $out['rows'] = array_map($row, array_slice($x, 0, 10));
                array_push($out['chips'], 'Where should we build next?', 'Which areas have too few ports?');
                return $out;
            }
            case 'thin': {
                $x = $pick('thin');
                $out['reply'] = $x ? '**' . aiCount(count($x), 'area') . "**$in, home to {$n($t['thin_pop'])} people, " . (count($x) === 1 ? 'has' : 'have') . " a charger $within but too few ports for the number of people sharing them." . $more($x)
                                   : "No area$in is short of ports $within.";
                $out['rows'] = array_map($row, array_slice($x, 0, 10));
                array_push($out['chips'], 'Which areas have no charger?', 'Best sites including areas with too few ports');
                return $out;
            }
            case 'served': {
                $x = array_values(array_filter($areas, fn($a) => $a['people_per_port']));
                usort($x, fn($a, $b) => $a['people_per_port'] <=> $b['people_per_port']);
                $x = array_slice($x, 0, 5);
                $out['reply'] = $x ? "The best served areas$in are the ones where the fewest people share each port $within:" : "No area$in has a charger $within.";
                $out['rows'] = array_map($row, $x);
                $out['chips'][] = 'Which areas have no charger?';
                return $out;
            }
            case 'far': {
                usort($areas, fn($a, $b) => $b['nearest_km'] <=> $a['nearest_km']);
                $x = array_slice($areas, 0, 5);
                $out['reply'] = "**{$x[0]['name']}, {$x[0]['city']}** is the farthest from a charger, at {$km($x[0]['nearest_km'])}. The five farthest$in:";
                $out['rows'] = array_map($row, $x);
                $out['chips'][] = 'Where should we build next?';
                return $out;
            }
            case 'cities': {
                $lines = [];
                foreach (aiPlanCities() as $c) $lines[$c] = planTotals($of($c));
                uasort($lines, fn($a, $b) => $b['reach_pct'] <=> $a['reach_pct']);
                $best = array_key_first($lines);
                $out['reply'] = "**$best** has the better coverage: {$lines[$best]['reach_pct']}% of its residents have a charger $within.";
                foreach ($lines as $c => $x) {
                    $out['rows'][] = ['title' => $c, 'sub' => "{$x['reach_pct']}% of {$n($x['population'])} residents in reach · {$x['gap']} areas with no charger · {$x['thin']} with too few ports · {$x['ok']} served"];
                    $out['chips'][] = 'Coverage in ' . $c;
                }
                return $out;
            }
        }
        $out['reply'] = "**{$t['reach_pct']}%** of residents$in have a charger $within. That is {$n($t['reach_pop'])} of {$n($t['population'])} people.\n\n"
            . "Of {$t['areas']} areas:\n"
            . "• **{$t['gap']}** have no charger nearby ({$n($t['gap_pop'])} people)\n"
            . "• **{$t['thin']}** have too few ports ({$n($t['thin_pop'])} people)\n"
            . "• **{$t['ok']}** are served ({$n($t['ok_pop'])} people)";
        array_push($out['chips'], 'Which areas have no charger?', 'Where should we build next?', 'Compare coverage by city');
        return $out;
    }

    // ── Siting ──
    $who = $goal === 'thin' ? 'people with no charger nearby or too few ports' : "people with no charger $within";
    if ($q['kind'] === 'compare') {
        $p = $q['p'] ?? 5;
        $a = aiPlanSolve($city, $radius, $goal, $p, 'greedy');
        $b = aiPlanSolve($city, $radius, $goal, $p, 'annealing');
        $d = $a['reached'] - $b['reached'];
        $out['reply'] = 'For ' . aiCount($p, 'new station') . "$in, " . ($d === 0 ? "both methods reach the same **{$n($a['reached'])} people**."
            : ($d > 0 ? "the greedy method reaches **{$n($d)} more people**." : "simulated annealing reaches **{$n(-$d)} more people**."))
            . "\n\nBoth run on this server. Neither uses a quantum computer.";
        foreach (['Greedy' => $a, 'Simulated annealing' => $b] as $label => $x) {
            $out['rows'][] = ['title' => $label, 'sub' => $n($x['reached']) . ' people · ' . (implode(', ', array_column($x['sites'], 'name')) ?: 'no sites')];
        }
        $out['chips'][] = 'How does the optimiser work?';
        return $out;
    }

    $full = aiPlanSolve($city, $radius, $goal, 25);
    if (!$full['target']) {
        $out['reply'] = "Everyone$in already has a charger $within" . ($goal === 'thin' ? ' with enough ports' : '') . ', so no new site is needed for that goal.';
        $out['chips'][] = $goal === 'thin' ? 'Where should we build within 500 m?' : 'Best sites including areas with too few ports';
        return $out;
    }
    if ($q['kind'] === 'need') {
        // "Cover 80%" is 80% of everyone, counting those already in reach.
        $pct = $q['goal_pct'] ?? null; $sum = 0; $need = null; $reached = 0;
        $now = planTotals(planAreas($city, $radius));
        if ($pct !== null && $goal !== 'gap') $full = aiPlanSolve($city, $radius, 'gap', 25);
        if ($pct !== null && $now['reach_pct'] >= $pct) {
            $out['reply'] = "No new stations are needed for that. **{$now['reach_pct']}%** of residents$in already have a charger $within.";
            $out['chips'][] = 'How many stations are needed to cover everyone?';
            return $out;
        }
        foreach ($full['sites'] as $i => $s) {
            $sum += $s['gain'];
            if ($pct !== null && $need === null && $now['reach_pop'] + $sum >= $now['population'] * $pct / 100) { $need = $i + 1; $reached = $now['reach_pop'] + $sum; }
        }
        $all = count($full['sites']);
        $who2 = "{$n($full['target'])} $who";
        if ($pct !== null && $need !== null) {
            $out['reply'] = '**' . aiCount($need, 'new station') . '** would put ' . round($reached / $now['population'] * 100, 1)
                . "% of residents$in $within of a charger. Today it is {$now['reach_pct']}%.";
        } elseif ($sum >= $full['target']) {
            $out['reply'] = '**' . aiCount($all, 'new station') . "** would reach all $who2$in.";
        } else {
            $out['reply'] = "Even $all new stations would reach {$n($sum)} of the $who2$in, so the target is out of reach at that distance.";
        }
        $show = $need ?? $all;
    } else {
        $show = $q['p'] ?? 5;
        $part = array_slice($full['sites'], 0, $show);
        $sum  = array_sum(array_column($part, 'gain'));
        $out['reply'] = "Build first in **{$part[0]['name']}, {$part[0]['city']}**.\n\n"
            . aiCount(count($part), 'new station') . ' would reach ' . ($sum >= $full['target'] ? 'all ' : $n($sum) . ' of the ') . "{$n($full['target'])} $who$in."
            . (count($part) < $show ? ' More than that would add nobody.' : '');
    }
    foreach (array_slice($full['sites'], 0, $show) as $i => $s) {
        $names = count($s['names']) > 4 ? implode(', ', array_slice($s['names'], 0, 3)) . ' and ' . (count($s['names']) - 3) . ' more' : implode(', ', $s['names']);
        $out['rows'][] = ['title' => ($i + 1) . '. ' . $s['name'] . ', ' . $s['city'],
                          'sub' => 'Adds ' . $n($s['gain']) . " people in $names · nearest charger today {$km($s['nearest_km'])} away"];
    }
    $out['reply'] .= "\n\nEach site is the centre of an area, not an address, and population figures are estimates. Build in this order:";
    array_push($out['chips'], $q['kind'] === 'need' ? 'Where should we build next?' : 'How many stations are needed to cover everyone?',
        'What does the optimiser consider?');
    return $out;
}

// One solved scenario, in build order.
function aiPlanSolve(?string $city, float $radius, string $goal, int $p, string $solver = 'greedy'): array {
    $demand = sitingDemand($city, $radius, $goal);
    $cands  = sitingCandidates($demand);
    $cov    = sitingCoverage($demand, $cands, $radius);
    $target = (int)array_sum(array_column($demand, 'demand'));
    $picked = $target > 0 ? sitingSolvers()[$solver]['fn']($demand, $cands, $cov, min($p, count($cands))) : [];
    $sites  = [];
    foreach (sitingExplain($demand, $cov, $picked) as $s) {
        $d = $demand[$s['site']];
        $sites[] = ['barangay_id' => $d['barangay_id'], 'name' => $d['name'], 'city' => $d['city'], 'gain' => (int)$s['gain'],
                    'names' => array_map(fn($i) => $demand[$i]['name'], $s['areas']), 'nearest_km' => $d['nearest_km']];
    }
    return ['target' => $target, 'sites' => $sites, 'reached' => (int)array_sum(array_column($sites, 'gain'))];
}

// The imported planner articles describe a generic tool ("if that setting is
// exposed"). These say what STARQE's own page does. Null leaves the
// article as it is, which is right for the general concepts.
function aiPlanArticle(string $intent): ?string {
    static $say = null;
    if ($say === null) {
        $noScenario = 'Use the My plan tab on the Urban Planner. You can add stations, change ports, or move or close a real station, and see the score against today and against the best plan tested. One plan is kept in your browser until you clear it, and you can download it as CSV. It never changes a real station.';
        $fixed      = 'You can shape the plan on the Urban Planner. On Compare plans, choose Use this plan, then drag its stations, change their ports, remove them or add your own. Suggest the next station finds the best place for one more. Click an area to rule it out of every plan. Suggestions are always area centres in Manila and Pasig, and sites cannot be imported from a file.';
        $settings   = 'The Urban Planner lets you set the city, the distance that counts as nearby (200 m to 25 km), how many ports to add, the ports at each new station, and whether a nearby charger or enough ports matters more. It has no travel-time, connector, power, grid or target setting.';
        $straight   = 'Coverage is measured in a straight line from the centre of each area to the charger. It does not use roads, traffic or travel time.';
        $static     = 'Coverage counts every station with a map position, whatever its status today. A busy or offline station still counts, because that is temporary.';
        $say = [];
        foreach (['coverage_scenario_compare', 'coverage_save_scenario', 'coverage_load', 'coverage_delete', 'coverage_edit_saved', 'coverage_add_proposed', 'coverage_remove_station'] as $k) $say[$k] = $noScenario;
        foreach (['siting_add_candidate', 'siting_exclude', 'siting_pick_map', 'siting_import_candidates', 'siting_edit_candidate', 'siting_remove_candidate', 'siting_missing_value', 'siting_candidate_vs_station'] as $k) $say[$k] = $fixed;
        foreach (['coverage_change_radius', 'coverage_setting_area', 'coverage_setting_radius', 'coverage_setting_time', 'coverage_setting_mode', 'coverage_setting_connector', 'coverage_setting_power', 'coverage_setting_grid', 'coverage_setting_target', 'coverage_select_city', 'coverage_draw', 'coverage_upload_boundary', 'coverage_compatibility', 'coverage_multi_area'] as $k) $say[$k] = $settings;
        foreach (['coverage_road_network', 'coverage_distance_vs_time', 'coverage_time_effect', 'coverage_barriers', 'coverage_metric_avg_dist'] as $k) $say[$k] = $straight;
        foreach (['coverage_setting_stations', 'coverage_setting_status', 'coverage_offline_station', 'coverage_planned', 'coverage_availability', 'coverage_outside'] as $k) $say[$k] = $static;
        $say['coverage_population'] = $say['coverage_metric_pop_pct'] = 'Yes. Coverage is counted in people: each area carries its population, and the headline figure is the share of residents with a charger nearby. The population figures are estimates.';
        $say['siting_scenarios'] = 'The Urban Planner compares five plans with the same number of ports. Use this plan copies one to My plan, which is kept in your browser until you clear it. Both can be downloaded as CSV.';
        $say['siting_set_number']  = $say['siting_multi_sites'] = 'Set "New ports to add in total", from 2 to 60, and "Ports at each new station". You can also ask me, for example "best 3 sites in Pasig".';
        $say['siting_budget']      = 'There is no money budget. The limit is the number of new ports, from 2 to 60, because STARQE has no land or construction costs.';
        $say['siting_export']      = 'Yes. The Download menu saves the plan comparison and your own plan as CSV, and the Method tab can download the problem as QUBO JSON.';
        $say['siting_existing_stations'] = 'Yes. People who already have a charger within the chosen distance are not counted, so sites land where there is a gap.';
        $say['siting_who'] = $say['coverage_roles'] = 'Administrators only. The Urban Planner is in the admin area.';
        $say['compare_siting_coverage'] = 'They are now one page, the **Urban Planner**. The Today tab shows where coverage is short, Compare plans works out where to build, and My plan lets you change the result.';
        $say['coverage_improvement']    = $say['ast_plan_help'] = 'Open the Urban Planner. Today shows the areas that need ports, Compare plans ranks five ways to add them, and How sure is this? shows which sites stay good choices if the figures are off.';
        $say['workflow_new_station']    = 'Find the gap and compare plans on the Urban Planner, then adjust the sites on My plan. Check land, power and permits yourself. When a site is settled, choose Add for real to create the station.';
        $say['coverage_export_data'] = $say['coverage_export_map'] = 'The Download menu on the Urban Planner saves the area ratings as CSV.';
    }
    if (strncmp($intent, 'siting_factor_', 14) === 0) {
        return 'No. The optimiser only uses where people live, where the current stations are, and the distance you count as nearby. Check anything else yourself before choosing a site.';
    }
    return $say[$intent] ?? null;
}
