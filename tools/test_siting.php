<?php
/**
 * Siting optimiser harness.
 *
 *   php tools/test_siting.php
 *
 * Checks the model is sound and benchmarks the two classical solvers
 * against each other on the real barangay data. The comparison is the
 * point: greedy optimises true union coverage directly, annealing
 * optimises the QUBO, so the gap between them is a measurement of what
 * the pairwise-overlap approximation actually costs.
 */
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require __DIR__ . '/../config/config.php';
require __DIR__ . '/../includes/siting.php';

$demand = sitingDemand();
$cands  = sitingCandidates($demand);
printf("Barangays: %d · candidates: %d\n", count($demand), count($cands));

$unservedPop = 0; $unserved = 0;
foreach ($demand as $d) if ($d['demand'] > 0) { $unservedPop += $d['demand']; $unserved++; }
printf("Unserved: %d barangays, %s people\n\n", $unserved, number_format($unservedPop));

$fail = 0;

// Pasig and Manila barangays sit within a few km of each other, so a
// generous radius makes the problem trivial — at 3 km, three sites cover
// 99% and every solver ties at 100%. The tighter radii are where the
// instance actually discriminates between them, and they are the more
// realistic planning assumption anyway.
foreach ([0.5, 1.0, 1.5, 3.0] as $radius) {
    $cov = sitingCoverage($demand, $cands, $radius);
    $links = 0; foreach ($cov as $r) $links += count($r);
    printf("── radius %.1f km (coverage links: %d) ──\n", $radius, $links);

    foreach ([3, 5, 8] as $p) {
        $qubo = sitingBuildQubo($demand, $cands, $cov, $p);

        $t0 = microtime(true);
        $g  = sitingSolveGreedy($demand, $cands, $cov, $p);
        $tg = (microtime(true) - $t0) * 1000;

        $t0 = microtime(true);
        $a  = sitingSolveAnnealing($demand, $cands, $cov, $p, $qubo);
        $ta = (microtime(true) - $t0) * 1000;

        $eg = sitingEvaluate($demand, $cov, $g);
        $ea = sitingEvaluate($demand, $cov, $a);

        printf("  p=%-2d greedy %5.1f%% (%s) %6.0fms | anneal %5.1f%% (%s) %6.0fms | QUBO %d vars/%d terms\n",
            $p, $eg['pct'], number_format($eg['newly_covered']), $tg,
            $ea['pct'], number_format($ea['newly_covered']), $ta,
            $qubo['n'], $qubo['terms']);

        // Invariants that must hold regardless of which solver ran.
        if (count($g) > $p) { echo "    FAIL greedy returned more than p sites\n"; $fail++; }
        if (count($a) !== min($p, $qubo['n'])) { echo "    FAIL annealing broke the cardinality constraint\n"; $fail++; }
        if ($eg['pct'] > 100.0 || $ea['pct'] > 100.0) { echo "    FAIL coverage above 100%\n"; $fail++; }
        if (count(array_unique($g)) !== count($g)) { echo "    FAIL greedy picked a duplicate site\n"; $fail++; }
    }
    echo "\n";
}

// More sites must never cover less — coverage is monotone.
$cov = sitingCoverage($demand, $cands, 3.0);
$prev = -1;
foreach ([1, 2, 4, 6, 10] as $p) {
    $e = sitingEvaluate($demand, $cov, sitingSolveGreedy($demand, $cands, $cov, $p));
    if ($e['newly_covered'] < $prev) { printf("FAIL monotonicity broke at p=%d\n", $p); $fail++; }
    $prev = $e['newly_covered'];
}
printf("monotonicity (more sites never covers less): %s\n", $fail ? 'FAIL' : 'ok');

// The export has to be shaped like something a solver can actually read.
$qubo = sitingBuildQubo($demand, $cands, $cov, 5);
$exp  = sitingExportQubo($qubo, $cands);
$json = json_encode($exp);
printf("export: %d vars, %d terms, %s of JSON, valid=%s\n",
    $exp['num_vars'], $exp['num_terms'], number_format(strlen($json)), $json !== false ? 'yes' : 'NO');
if ($json === false) $fail++;
foreach (['format','num_vars','offset','variables','Q','not_executed_on_quantum_hardware'] as $k) {
    if (!array_key_exists($k, $exp)) { printf("FAIL export missing %s\n", $k); $fail++; }
}

printf("\n%s\n", $fail ? "$fail FAILURES" : 'All siting checks passed.');
exit($fail ? 1 : 0);
