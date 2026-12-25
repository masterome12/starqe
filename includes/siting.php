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

// ── 1. Demand model ─────────────────────────────────────────
// Population stands in for charging demand because ev_registrations is
// NULL for every barangay in the dataset. That substitution is an
// assumption, not a measurement: it treats EV ownership as uniform per
// capita, which is certainly wrong across income levels. Every figure
// downstream inherits that, so the UI labels demand as a proxy.
function sitingDemand(?string $city = null): array {
    $sql = 'SELECT b.barangay_id, b.city, b.name, b.population, b.area_km2, b.latitude, b.longitude,
                   b.ev_registrations,
                   (SELECT COUNT(*) FROM stations s WHERE s.barangay_id = b.barangay_id) AS stations
              FROM barangays b
             WHERE b.latitude IS NOT NULL AND b.longitude IS NOT NULL AND b.population IS NOT NULL';
    $p = [];
    if ($city) { $sql .= ' AND b.city = ?'; $p[] = $city; }
    $rows = dbAll($sql . ' ORDER BY b.city, b.name', $p);

    foreach ($rows as &$r) {
        $r['population']  = (int)$r['population'];
        $r['stations']    = (int)$r['stations'];
        // Demand already met is removed from the objective rather than
        // discounted: a barangay with a station is not a planning target,
        // and leaving it in would let the optimiser "win" by stacking a
        // second station where one already stands.
        $r['demand']      = $r['stations'] > 0 ? 0 : $r['population'];
        $r['is_proxy']    = $r['ev_registrations'] === null;
    }
    return $rows;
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
            'existing'    => $d['stations'],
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
        'lambda'   => $lambda,
        'offset'   => $mu * $p * $p,
        'gain'     => $c,
        'overlap'  => $o,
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
