<?php
// ── Quantum-ready station siting ────────────────────────────
//
// Answers one planning question: given room for p new charging stations,
// which barangays should get them to serve the most unserved demand?
//
// That is the Maximal Covering Location Problem. It is NP-hard, and it is
// one of the problems with a well-established QUBO formulation — which is
// what makes "quantum-ready" a real claim here rather than a label. The
// pipeline is deliberately split so the solver is the only replaceable
// part:
//
//   demand  ->  candidates  ->  coverage matrix  ->  QUBO  ->  solver
//
// Everything left of the solver is classical data preparation and stays
// identical regardless of what solves it. A quantum annealer or a QAOA
// circuit consumes exactly the Q matrix built here; sitingExportQubo()
// emits it in the form D-Wave Ocean and Qiskit optimization both read.
//
// What this file does NOT do, stated plainly: it does not run anything
// quantum. PHP has no quantum SDK and no such binding exists. The two
// solvers below are classical. The annealing one is a *simulation of the
// metaheuristic*, not of a quantum device — it shares the QUBO input with
// a quantum annealer, not its physics. Calling that a quantum result
// would be false.

// ── 1. Areas and demand ─────────────────────────────────────
// Every area with the figures the planning tools need.
function planAreaRows(): array {
    static $areas = null;   // read once per request
    if ($areas !== null) return $areas;
    $areas = dbAll('SELECT barangay_id, city, name, population, latitude, longitude
                      FROM barangays
                     WHERE latitude IS NOT NULL AND longitude IS NOT NULL AND population IS NOT NULL
                     ORDER BY city, name');
    foreach ($areas as &$a) {
        $a['barangay_id'] = (int)$a['barangay_id'];
        $a['population']  = (int)$a['population'];
        $a['latitude']    = (float)$a['latitude'];
        $a['longitude']   = (float)$a['longitude'];
    }
    unset($a);
    return $areas;
}

// How well each planning area is served, measured by distance to real
// chargers. Counting only the stations registered to a barangay called 32
// areas unserved that had a charger within 1.5 km, just over a boundary.
//
//   gap   no charger within the chosen distance
//   thin  one is in reach, but its ports are shared by so many people that
//         the area gets under half the average of areas in reach of one
//   ok    everything else
//
// Ports are shared out before they are counted: each station's ports are
// divided by everyone who can reach it, then each area adds up its shares
// (the two-step floating catchment method). Otherwise one two-port station
// beside five districts would count in full for all five.
//
// Every station counts, whatever its city or current status: maintenance is
// temporary and people cross city lines.
function planAreas(?string $city, float $radiusKm): array {
    $areas = planAreaRows();
    $stations = planStations();

    $reach = []; $people = array_fill(0, count($stations), 0);
    foreach ($areas as $i => &$a) {
        $a['nearest'] = null; $a['nearest_km'] = null;
        $reach[$i] = [];
        foreach ($stations as $k => $s) {
            $km = sitingHaversine($a['latitude'], $a['longitude'], $s['latitude'], $s['longitude']);
            if ($a['nearest_km'] === null || $km < $a['nearest_km']) {
                $a['nearest_km'] = $km; $a['nearest'] = $s['name'];
            }
            if ($km <= $radiusKm) { $reach[$i][] = $k; $people[$k] += $a['population']; }
        }
    }
    unset($a);

    $sum = 0.0; $pop = 0;
    foreach ($areas as $i => &$a) {
        $share = 0.0; $ports = 0;
        foreach ($reach[$i] as $k) {
            $ports += $stations[$k]['ports'];
            if ($people[$k] > 0) $share += $stations[$k]['ports'] / $people[$k];
        }
        $a['stations_in_reach'] = count($reach[$i]);
        $a['ports_in_reach']    = $ports;
        $a['share']             = $share;
        if ($ports > 0) { $sum += $share * $a['population']; $pop += $a['population']; }
    }
    unset($a);
    // Averaged over people who can reach a charger. Including the rest would
    // drag it down until almost nothing counted as thin.
    // It covers every city, not just the selected one, so an area
    // keeps the same rating whichever filter is on.
    $avg = $pop > 0 ? $sum / $pop : 0.0;

    $out = [];
    foreach ($areas as $a) {
        if ($city !== null && $a['city'] !== $city) continue;
        $a['status'] = $a['stations_in_reach'] === 0 ? 'gap' : ($a['share'] < $avg / 2 ? 'thin' : 'ok');
        $a['people_per_port'] = $a['share'] > 0 ? (int)round(1 / $a['share']) : null;
        $a['nearest_km'] = $a['nearest_km'] === null ? null : round($a['nearest_km'], 2);
        unset($a['share']);
        $out[] = $a;
    }
    return $out;
}

function planStations(): array {
    static $stations = null;
    return $stations ??= array_map(fn($s) => [
        'station_id' => (int)$s['station_id'], 'name' => $s['station_name'], 'city' => $s['city'],
        'latitude' => (float)$s['latitude'], 'longitude' => (float)$s['longitude'], 'ports' => (int)$s['total_ports'],
    ], dbAll('SELECT station_id, station_name, city, latitude, longitude, total_ports
                FROM stations WHERE latitude IS NOT NULL AND longitude IS NOT NULL'));
}

// Residents by rating, for the headline figures.
function planTotals(array $areas): array {
    $t = ['areas' => count($areas), 'population' => 0,
          'gap' => 0, 'thin' => 0, 'ok' => 0, 'gap_pop' => 0, 'thin_pop' => 0, 'ok_pop' => 0];
    foreach ($areas as $a) {
        $t['population'] += $a['population'];
        $t[$a['status']]++;
        $t[$a['status'] . '_pop'] += $a['population'];
    }
    $t['reach_pop'] = $t['population'] - $t['gap_pop'];
    $t['reach_pct'] = $t['population'] > 0 ? round($t['reach_pop'] / $t['population'] * 100, 1) : 0.0;
    return $t;
}

// What the optimiser is asked to serve. Population stands in for charging
// demand because ev_registrations is empty for every area; the page says so.
//
//   gap   only people with no charger in reach
//   thin  those, plus people in thinly served areas
function sitingDemand(?string $city = null, float $radiusKm = 1.0, string $goal = 'gap'): array {
    $rows = planAreas($city, $radiusKm);
    foreach ($rows as &$r) {
        $wanted = $r['status'] === 'gap' || ($goal === 'thin' && $r['status'] === 'thin');
        $r['demand'] = $wanted ? $r['population'] : 0;
    }
    return $rows;
}

// Orders a chosen set by what each site adds on top of the ones before it,
// and says which areas those are. Adding up each site's whole reach would
// count people between two sites twice.
function sitingExplain(array $demand, array $cov, array $selected): array {
    $left = array_values($selected); $covered = []; $steps = [];
    while ($left) {
        $best = null; $bestGain = -1; $bestNew = [];
        foreach ($left as $pos => $j) {
            $gain = 0; $new = [];
            foreach ($cov as $i => $row) {
                if (isset($covered[$i]) || !isset($row[$j]) || $demand[$i]['demand'] <= 0) continue;
                $gain += $demand[$i]['demand']; $new[] = $i;
            }
            if ($gain > $bestGain) { $bestGain = $gain; $best = $pos; $bestNew = $new; }
        }
        foreach ($bestNew as $i) $covered[$i] = true;
        $steps[] = ['site' => $left[$best], 'gain' => $bestGain, 'areas' => $bestNew];
        array_splice($left, $best, 1);
    }
    return $steps;
}
// ── 2. Candidate sites ──────────────────────────────────────
// Every barangay centroid is a candidate, including served ones: placing
// a station in a served barangay can still be optimal if it covers
// several unserved neighbours within the radius.
function sitingCandidates(array $demand): array {
    $c = [];
    foreach ($demand as $d) {
        $c[] = [
            'barangay_id' => (int)$d['barangay_id'],
            'city'        => $d['city'],
            'name'        => $d['name'],
            'latitude'    => (float)$d['latitude'],
            'longitude'   => (float)$d['longitude'],
        ];
    }
    return $c;
}

// Great-circle distance in km. Mirrors ST_Distance_Sphere, which the
// station queries use, so planning distances and search distances agree.
function sitingHaversine(float $lat1, float $lon1, float $lat2, float $lon2): float {
    $R = 6371.0088;
    $dLat = deg2rad($lat2 - $lat1);
    $dLon = deg2rad($lon2 - $lon1);
    $a = sin($dLat / 2) ** 2 + cos(deg2rad($lat1)) * cos(deg2rad($lat2)) * sin($dLon / 2) ** 2;
    return $R * 2 * atan2(sqrt($a), sqrt(1 - $a));
}

// ── 3. Coverage matrix ──────────────────────────────────────
// a[i][j] = 1 when candidate j is within the service radius of demand
// point i. Binary rather than distance-decayed on purpose: a driver
// either has a station in reach or does not, and a hard radius is what
// the standard MCLP formulation assumes.
function sitingCoverage(array $demand, array $cands, float $radiusKm): array {
    $a = [];
    foreach ($demand as $i => $d) {
        $row = [];
        foreach ($cands as $j => $c) {
            $km = sitingHaversine((float)$d['latitude'], (float)$d['longitude'], $c['latitude'], $c['longitude']);
            if ($km <= $radiusKm) $row[$j] = true;
        }
        $a[$i] = $row;
    }
    return $a;
}

// ── 4. QUBO construction ────────────────────────────────────
// Minimise  x' Q x  over binary x, where x_j = 1 means "build at j".
//
// Coverage is a union, which is not quadratic. Truncating inclusion-
// exclusion at second order gives a form that is:
//
//   covered(S) ~= sum_j c_j  -  sum_{j<k} o_jk
//
// with c_j the demand j covers and o_jk the demand both j and k cover.
// Exact for any two sites; it under-counts where three or more candidates
// overlap the same barangay, which biases the model very slightly against
// dense clusters. That is a stated approximation, and the greedy solver
// below optimises true union coverage, so comparing the two measures how
// much the approximation actually costs on real data.
//
// A cardinality penalty mu*(sum_j x_j - p)^2 pins the solution to exactly
// p sites. Expanding it with x^2 = x for binary variables:
//
//   diagonal     Q_jj = -c_j + mu*(1 - 2p)
//   off-diagonal Q_jk = lambda*o_jk + 2*mu      (j < k)
//   constant                          mu*p^2    (shifts energy only)
function sitingBuildQubo(array $demand, array $cands, array $cov, int $p, float $lambda = 1.0): array {
    $n = count($cands);

    // c_j — demand covered by j alone.
    $c = array_fill(0, $n, 0.0);
    foreach ($cov as $i => $row) {
        $w = (float)$demand[$i]['demand'];
        if ($w <= 0) continue;
        foreach ($row as $j => $_) $c[$j] += $w;
    }

    // o_jk — demand covered by both. Built from each demand point's own
    // covering set, which is far smaller than iterating all pairs of
    // candidates for every barangay.
    $o = [];
    foreach ($cov as $i => $row) {
        $w = (float)$demand[$i]['demand'];
        if ($w <= 0) continue;
        $js = array_keys($row);
        $m  = count($js);
        for ($x = 0; $x < $m; $x++) {
            for ($y = $x + 1; $y < $m; $y++) {
                $key = $js[$x] . ',' . $js[$y];
                $o[$key] = ($o[$key] ?? 0.0) + $w;
            }
        }
    }

    // mu must dominate the coverage terms or the penalty is negotiable and
    // the solver buys its way out of the cardinality constraint. Scaling
    // it to the largest single gain is the usual guidance.
    $mu = (max($c) ?: 1.0) * 1.5;

    $Q = [];
    for ($j = 0; $j < $n; $j++) {
        $Q["$j,$j"] = -$c[$j] + $mu * (1 - 2 * $p);
    }
    foreach ($o as $key => $both) {
        $Q[$key] = ($Q[$key] ?? 0.0) + $lambda * $both + 2 * $mu;
    }
    // Pairs that never co-cover still need the cardinality coupling.
    for ($j = 0; $j < $n; $j++) {
        for ($k = $j + 1; $k < $n; $k++) {
            $key = "$j,$k";
            if (!isset($Q[$key])) $Q[$key] = 2 * $mu;
        }
    }

    return [
        'Q'        => $Q,
        'n'        => $n,
        'p'        => $p,
        'mu'       => $mu,
        'offset'   => $mu * $p * $p,
        'terms'    => count($Q),
    ];
}

// Energy of an assignment, for comparing what different solvers found.
function sitingEnergy(array $qubo, array $x): float {
    $e = $qubo['offset'];
    foreach ($qubo['Q'] as $key => $v) {
        [$j, $k] = array_map('intval', explode(',', $key));
        if (!empty($x[$j]) && !empty($x[$k])) $e += $v;
    }
    return $e;
}

// Adjacency form of Q, built once per solve.
//
// The annealing loop originally called sitingEnergy() on every proposed
// move, walking all ~1,100 terms each time — about 20 million term reads
// per solve, and 8.5 seconds for a 46-variable problem. Since a swap
// touches only two variables, the change in energy depends on those two
// rows alone, which is O(n) rather than O(terms).
//
// Parsing "j,k" string keys in the inner loop was most of the rest of the
// cost, so this materialises them into integer-indexed rows up front.
function sitingAdjacency(array $qubo): array {
    $n = $qubo['n'];
    $diag = array_fill(0, $n, 0.0);
    $adj  = array_fill(0, $n, []);
    foreach ($qubo['Q'] as $key => $v) {
        [$j, $k] = array_map('intval', explode(',', $key));
        if ($j === $k) { $diag[$j] = $v; continue; }
        $adj[$j][$k] = $v;
        $adj[$k][$j] = $v;
    }
    return ['diag' => $diag, 'adj' => $adj];
}

// Energy change from flipping variable j, given the current assignment.
// Positive direction is 0 -> 1; negate it for 1 -> 0.
function sitingFlipDelta(array $A, array $x, int $j): float {
    $d = $A['diag'][$j];
    foreach ($A['adj'][$j] as $k => $v) {
        if (!empty($x[$k])) $d += $v;
    }
    return $d;
}

// ── 5. Solvers ──────────────────────────────────────────────
// The replaceable part. Each takes the prepared problem and returns the
// indices it chose, so a quantum backend slots in by implementing this
// one signature and nothing upstream changes.
function sitingSolvers(): array {
    return [
        'greedy'    => ['label' => 'Classical greedy',      'fn' => 'sitingSolveGreedy',
                        'note'  => 'Marginal-gain heuristic on true union coverage. Deterministic.'],
        'annealing' => ['label' => 'Simulated annealing',   'fn' => 'sitingSolveAnnealing',
                        'note'  => 'Metaheuristic over the QUBO — the same input a quantum annealer takes.'],
    ];
}

// Picks whichever candidate adds the most *new* demand, p times. Coverage
// is submodular, so this carries the standard (1 - 1/e) guarantee and is
// the honest baseline any other solver has to beat.
function sitingSolveGreedy(array $demand, array $cands, array $cov, int $p): array {
    $n        = count($cands);
    $selected = [];
    $covered  = [];

    for ($step = 0; $step < $p; $step++) {
        $bestJ = -1; $bestGain = -1.0;
        for ($j = 0; $j < $n; $j++) {
            if (isset($selected[$j])) continue;
            $gain = 0.0;
            foreach ($cov as $i => $row) {
                if (isset($covered[$i]) || !isset($row[$j])) continue;
                $gain += (float)$demand[$i]['demand'];
            }
            if ($gain > $bestGain) { $bestGain = $gain; $bestJ = $j; }
        }
        if ($bestJ < 0 || $bestGain <= 0) break;   // nothing left to gain
        $selected[$bestJ] = true;
        foreach ($cov as $i => $row) if (isset($row[$bestJ])) $covered[$i] = true;
    }
    return array_keys($selected);
}

// Metropolis annealing over the QUBO. Classical — see the header note.
// Its value is that it reads the Q matrix, which demonstrates the matrix
// is well-formed and gives a second opinion on the same objective a
// quantum annealer would minimise.
function sitingSolveAnnealing(array $demand, array $cands, array $cov, int $p, ?array $qubo = null): array {
    $qubo = $qubo ?: sitingBuildQubo($demand, $cands, $cov, $p);
    $n    = $qubo['n'];
    if ($n === 0) return [];

    // Seeded so a run is reproducible — a planning recommendation that
    // changes on refresh is not one anybody can act on or cite.
    mt_srand(20261225);

    // Start from a random feasible p-subset rather than all-zeros, which
    // would sit deep in the cardinality penalty.
    $idx = range(0, $n - 1);
    shuffle($idx);
    $x = array_fill(0, $n, 0);
    foreach (array_slice($idx, 0, min($p, $n)) as $j) $x[$j] = 1;

    $A      = sitingAdjacency($qubo);
    $energy = sitingEnergy($qubo, $x);
    $bestX = $x; $bestE = $energy;

    // Membership lists maintained alongside $x, so a move does not have to
    // scan the whole assignment to find a set bit.
    $on  = array_keys($x, 1);
    $off = array_keys($x, 0);

    $iters = max(2000, $n * 400);
    $t0 = abs($qubo['mu']) ?: 1.0;

    for ($t = 0; $t < $iters; $t++) {
        $temp = $t0 * (1 - $t / $iters) + 1e-9;
        // Swap moves keep the cardinality constraint satisfied, so the
        // search spends its time on coverage instead of rediscovering
        // "pick exactly p" over and over.
        if (!$on || !$off) break;
        $ai = mt_rand(0, count($on) - 1);
        $bi = mt_rand(0, count($off) - 1);
        $a  = $on[$ai];
        $b  = $off[$bi];

        // Removing a is evaluated first, then adding b against the state
        // with a already gone — the order matters because Q_ab couples
        // them, and evaluating both against the original state would
        // double-count that term.
        $dRemove = -sitingFlipDelta($A, $x, $a);
        $x[$a] = 0;
        $dAdd    = sitingFlipDelta($A, $x, $b);
        $d       = $dRemove + $dAdd;

        if ($d <= 0 || mt_rand() / mt_getrandmax() < exp(-$d / $temp)) {
            $x[$b] = 1;
            $energy += $d;
            $on[$ai] = $b; $off[$bi] = $a;
            if ($energy < $bestE) { $bestE = $energy; $bestX = $x; }
        } else {
            $x[$a] = 1;   // reject, restore
        }
    }
    return array_keys($bestX, 1);
}

// ── 6. Evaluation ───────────────────────────────────────────
// True union coverage of a selection — never the QUBO approximation, so
// the number reported to a planner is the real one.
function sitingEvaluate(array $demand, array $cov, array $selected): array {
    $sel = array_flip($selected);
    $totalDemand = 0.0; $covered = 0.0; $brgys = 0; $coveredBrgys = 0;
    foreach ($cov as $i => $row) {
        $w = (float)$demand[$i]['demand'];
        if ($w <= 0) continue;
        $totalDemand += $w; $brgys++;
        foreach ($row as $j => $_) {
            if (isset($sel[$j])) { $covered += $w; $coveredBrgys++; break; }
        }
    }
    return [
        'unserved_demand'   => $totalDemand,
        'newly_covered'     => $covered,
        'pct'               => $totalDemand > 0 ? round($covered / $totalDemand * 100, 1) : 0.0,
        'unserved_brgys'    => $brgys,
        'covered_brgys'     => $coveredBrgys,
    ];
}

// ── 7. Quantum-ready export ─────────────────────────────────
// The handoff point. Emits the problem in the shape a quantum backend
// consumes, so moving from the classical solvers above to real hardware
// is a change of runtime, not a change of model.
//
//   D-Wave Ocean   dimod.BinaryQuadraticModel.from_qubo(Q, offset)
//   Qiskit         QuadraticProgram().minimize(quadratic=Q)
//
// Keys are "j,k" index pairs against the `variables` list, which carries
// the barangay each index means so a returned bitstring can be read back
// as place names.
function sitingExportQubo(array $qubo, array $cands, array $meta = []): array {
    $vars = [];
    foreach ($cands as $j => $c) {
        $vars[] = ['index' => $j, 'barangay_id' => $c['barangay_id'],
                   'name' => $c['name'], 'city' => $c['city'],
                   'latitude' => $c['latitude'], 'longitude' => $c['longitude']];
    }
    return [
        'format'      => 'qubo-json/1',
        'problem'     => 'maximal-covering-location',
        'objective'   => 'minimize',
        'num_vars'    => $qubo['n'],
        'num_terms'   => $qubo['terms'],
        'offset'      => $qubo['offset'],
        'constraints' => ['cardinality' => ['exactly' => $qubo['p'], 'penalty' => $qubo['mu']]],
        'approximation' => 'Union coverage truncated at pairwise inclusion-exclusion; '
                         . 'exact for two sites, under-counts 3+ way overlaps.',
        'not_executed_on_quantum_hardware' => true,
        'variables'   => $vars,
        'Q'           => $qubo['Q'],
        'meta'        => $meta,
    ];
}
