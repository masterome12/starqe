<?php
/**
 * The Urban Planner scores plans with PLANSIM (assets/js/plansim.js) and draws
 * them with PLAN.rate(). This fails if the two would give different figures,
 * or if the simulation breaks its own rules.
 *
 *   php tools/test_plansim.php      needs node
 */
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require __DIR__ . '/../config/config.php';
require __DIR__ . '/../includes/siting.php';
require __DIR__ . '/../includes/plansim.php';

$file = tempnam(sys_get_temp_dir(), 'sim');
// The assistant's first suggestion, to hold the page to the same answer.
$lead = [];
foreach (['', 'Manila', 'Pasig'] as $city) foreach ([0.5, 1.0, 1.5] as $r) {
    $demand = sitingDemand($city ?: null, $r);
    $cands  = sitingCandidates($demand);
    $cov    = sitingCoverage($demand, $cands, $r);
    $got    = sitingEvaluate($demand, $cov, sitingSolveGreedy($demand, $cands, $cov, 1));
    $lead[] = ['city' => $city, 'radius' => $r, 'people' => $got['newly_covered']];
}
// The assistant's own plans and port figures, for the page's to match.
$server = [];
foreach ([['', 1.0, 20, 2, .25], ['Manila', 1.0, 21, 4, .25], ['Pasig', 1.5, 12, 3, .5], ['', .5, 60, 2, 0.0], ['Pasig', 3.0, 20, 2, 1.0]] as [$city, $r, $budget, $size, $weight]) {
    $w = planSimWorld($city ?: null, $r);
    $server[] = ['city' => $city, 'radius' => $r, 'budget' => $budget, 'size' => $size, 'weight' => $weight, 'bar' => $w['bar'],
                 'race' => array_map(fn($x) => ['id' => $x['id'], 'score' => $x['score'], 'near' => $x['end']['near'], 'enough' => $x['end']['enough'], 'spent' => $x['spent'],
                                                'sites' => count($x['sites'])], planSimRace($w, $budget, $size, $weight))];
}
file_put_contents($file, json_encode(['areas' => planAreaRows(), 'stations' => planStations(), 'lead' => $lead, 'server' => $server]));
$js = <<<'JS'
const fs = require('fs'), vm = require('vm');
const read = f => fs.readFileSync(process.argv[2] + f, 'utf8');
const [PLAN, SIM] = vm.runInNewContext(read('planning.js') + read('plansim.js') + ';[PLAN, PLANSIM]');
const d = JSON.parse(fs.readFileSync(process.argv[3], 'utf8'));
let bad = 0, n = 0;
const check = (ok, what) => { n++; if (!ok) { bad++; console.log('  FAIL ' + what); } };
const close = (a, b) => Math.abs(a - b) < 1e-9;
const ground = SIM.ground(d.areas, d.stations), typical = PLAN.typical(d.stations);

for (const q of d.server) {
  const w = SIM.world(ground, {city: q.city, radius: q.radius, typical}), name = `assistant ${q.city || 'both'} ${q.radius}km ${q.budget}/${q.size}`;
  check(close(w.bar, q.bar), name + ': average');
  SIM.race(w, {budget: q.budget, size: q.size, weight: q.weight}).forEach((r, i) => {
    const s = q.race[i];
    check(r.plan.id === s.id && close(r.score, s.score) && close(r.end.near, s.near) && close(r.end.enough, s.enough) && r.spent === s.spent && r.sites.length === s.sites,
      `${name}: place ${i + 1} is ${r.plan.id} ${r.score} here, ${s.id} ${s.score} in the assistant`);
  });
}

// The stations a finished plan leaves behind, as the page draws them.
const built = (w, sites) => d.stations.map((s, k) => {
  const g = sites.find(x => x.station === k);
  return g ? {...s, ports: g.ports, reach: SIM.reach(w, g.ports, s.ports)} : s;
}).concat(sites.filter(s => s.area !== undefined).map(s => ({...d.areas[s.area], ports: s.ports, reach: SIM.reach(w, s.ports, typical)})));

for (const city of ['', 'Manila', 'Pasig']) for (const radius of [0.5, 1, 1.5, 3]) for (const fixed of [true, false]) for (const [budget, size] of [[2, 2], [20, 2], [21, 4], [60, 3]]) {
  const name = `${city || 'both'} ${radius}km ${fixed ? 'one range' : 'by ports'} ${budget}/${size}`;
  const w = SIM.world(ground, {city, radius, fixed, typical}), base = PLAN.rate(d.areas, d.stations, radius);
  const same = (m, areas, what) => {
    const t = PLAN.totals(areas.filter(a => !city || a.city === city));
    check(close(m.near, t.reach_pop / t.population) && close(m.enough, t.ok_pop / t.population), `${name}: ${what} differs from PLAN.rate`);
  };
  check(close(w.bar, base.avg), name + ': average ports per resident');
  same(SIM.measure(w, w), base.areas, 'today');

  const never = new Set([d.areas[0].barangay_id, d.areas[d.areas.length - 1].barangay_id]);
  const opts = {budget, size, weight: .25, never}, race = SIM.race(w, opts);
  check(race.length === SIM.plans.length, name + ': a plan is missing');
  race.forEach((r, i) => {
    const what = `${name} ${r.plan.id}`;
    same(r.end, PLAN.rate(d.areas, built(w, r.sites), radius, base.avg).areas, r.plan.id);
    const again = SIM.judge(w, r.sites);
    check(close(again.near, r.end.near) && close(again.enough, r.end.enough), what + ': judge() disagrees with solve()');
    check(r.spent <= budget && r.spent === r.sites.reduce((k, s) => k + s.added, 0), what + ': ports do not add up');
    check(r.spent === Math.floor(budget / size) * size, what + ': did not spend the same as the others');
    check(!r.sites.some(s => s.area !== undefined && never.has(d.areas[s.area].barangay_id)), what + ': built in a ruled-out area');
    check(!city || r.sites.every(s => (s.area !== undefined ? d.areas[s.area] : d.stations[s.station]).city === city), what + ': built in another city');
    check(r.plan.fresh || r.sites.every(s => s.station !== undefined), what + ': built new stations');
    check(r.plan.grow || r.sites.every(s => s.area !== undefined), what + ': changed existing stations');
    check(r.end.near >= r.start.near - 1e-9, what + ': fewer people near a charger');
    if (i) check(race[i - 1].score >= r.score - 1e-6, what + ': ranked out of order');
  });
}

// With one range, new stations only, the first pick must be the best single site.
const w = SIM.world(ground, {radius: 1, fixed: true, typical});
const first = SIM.solve(w, SIM.plans[0], {budget: 2, size: 2, weight: .25});
const best = Math.max(...d.areas.map((_, i) => SIM.judge(w, [{area: i, ports: 2, added: 2}]).near));
check(close(first.end.near, best), 'first site is not the best single site');

for (const l of d.lead) {
  const at = SIM.world(ground, {city: l.city, radius: l.radius, fixed: true, typical});
  const r = SIM.solve(at, SIM.plans[0], {budget: 2, size: 2, weight: .25});
  const all = d.areas.filter(a => !l.city || a.city === l.city).reduce((k, a) => k + a.population, 0);
  check(Math.abs((r.end.near - r.start.near) * all - l.people) < 1, `${l.city || 'both'} ${l.radius}km: first site reaches a different number of people than the assistant's`);
}

// Same seed, same answer; no spread and one range changes nothing but the range rule.
const opts = {budget: 20, size: 2, weight: .25}, race = SIM.race(w, opts);
const run = seed => { const r = SIM.random(seed); return JSON.stringify([1, 2, 3].map(() => SIM.trialRun(w, race, opts, .25, r))); };
check(run(5) === run(5), 'the same seed gave different runs');
check(run(5) !== run(6), 'different seeds gave the same runs');
const still = SIM.trialRun(w, race.filter(r => !r.plan.grow), opts, 0, () => .4);
check(still.first === 0, 'no uncertainty changed the winner');

console.log(bad ? `${bad} of ${n} failed` : `${n} checks agree`);
process.exit(bad ? 1 : 0);
JS;
$run = tempnam(sys_get_temp_dir(), 'sim');
file_put_contents($run, $js);
passthru('node ' . escapeshellarg($run) . ' ' . escapeshellarg(__DIR__ . '/../assets/js/') . ' ' . escapeshellarg($file), $code);
unlink($file); unlink($run);
exit($code);
