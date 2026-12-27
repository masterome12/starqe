<?php
/**
 * The Siting Optimiser page plans in the browser (PLAN.solveSites and
 * PLAN.explainSites in assets/js/planning.js); the assistant uses
 * includes/siting.php. This fails if they would suggest different sites.
 *
 *   php tools/test_siting_js.php      needs node
 */
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require __DIR__ . '/../config/config.php';
require __DIR__ . '/../includes/siting.php';

$cases = [];
foreach ([null, 'Manila', 'Pasig'] as $city) foreach (['gap', 'thin'] as $goal) foreach ([0.5, 1.0, 1.4, 2.0] as $r) foreach ([0.7, 1.0, 1.6] as $k) {
    $demand = sitingDemand($city, $r, $goal);
    $cands  = sitingCandidates($demand);
    $cov    = sitingCoverage($demand, $cands, $r * $k);
    foreach ([1, 5, 25] as $p) {
        $steps = sitingExplain($demand, $cov, sitingSolveGreedy($demand, $cands, $cov, $p));
        $cases[] = ['name' => ($city ?? 'all') . " $goal {$r}km x$k p$p", 'reach' => $r * $k, 'p' => $p,
                    'areas' => array_map(fn($d) => ['need' => $d['demand']] + $d, $demand),
                    'want' => array_map(fn($s) => [$cands[$s['site']]['barangay_id'], (int)$s['gain'], count($s['areas'])], $steps)];
    }
}
$file = tempnam(sys_get_temp_dir(), 'sit');
file_put_contents($file, json_encode($cases));
$js = <<<'JS'
const fs = require('fs'), vm = require('vm');
const PLAN = vm.runInNewContext(fs.readFileSync(process.argv[2], 'utf8') + ';PLAN', {Set});
const cases = JSON.parse(fs.readFileSync(process.argv[3], 'utf8'));
let bad = 0, n = 0;
const check = (ok, what) => { n++; if (!ok) { bad++; console.log('  FAIL ' + what); } };
const total = s => s.reduce((a, b) => a + b.gain, 0);
for (const c of cases) {
  const at = (list, extra) => list.map(a => ({...a, reach: c.reach, ...extra}));
  const best = PLAN.explainSites(c.areas, at(PLAN.solveSites(c.areas, c.p, c.reach)));
  check(JSON.stringify(best.map(s => [s.barangay_id, s.gain, s.areas.length])) === JSON.stringify(c.want), c.name);
  if (!best.length) continue;

  // Ruling out the first pick must keep it out.
  const no = best[0].barangay_id;
  const without = PLAN.solveSites(c.areas, c.p, c.reach, [], new Set([no]));
  check(!without.some(s => s.barangay_id === no), c.name + ': ruled-out area was picked');

  // A site already decided stays, nobody is counted twice, and the number of sites holds.
  const mine = at([c.areas[c.areas.length - 1]]);
  const rest = PLAN.solveSites(c.areas, c.p - 1, c.reach, mine, new Set([mine[0].barangay_id]));
  const plan = PLAN.explainSites(c.areas, mine.concat(at(rest)));
  check(plan.length <= c.p && plan.some(s => s.barangay_id === mine[0].barangay_id), c.name + ': own site lost');
  const seen = plan.flatMap(s => s.areas.map(a => a.barangay_id));
  check(new Set(seen).size === seen.length, c.name + ': an area was counted twice');
  check(total(plan) <= c.areas.reduce((k, a) => k + a.need, 0), c.name + ': more people than need help');
}
console.log(bad ? `${bad} of ${n} failed` : `${n} checks agree`);
process.exit(bad ? 1 : 0);
JS;
$run = tempnam(sys_get_temp_dir(), 'sit');
file_put_contents($run, $js);
passthru('node ' . escapeshellarg($run) . ' ' . escapeshellarg(__DIR__ . '/../assets/js/planning.js') . ' ' . escapeshellarg($file), $code);
unlink($file); unlink($run);
exit($code);
