<?php
/**
 * The Coverage Planner rates areas in the browser (PLAN.rate in
 * assets/js/planning.js); the assistant, the CSV and the Siting Optimiser
 * use planAreas() in includes/siting.php. This fails if they disagree.
 *
 *   php tools/test_coverage.php      needs node
 */
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require __DIR__ . '/../config/config.php';
require __DIR__ . '/../includes/siting.php';

$cases = [];
foreach ([0.2, 0.5, 0.7, 1.0, 1.3, 2.0, 3.0, 7.5, 25.0] as $r) $cases[] = ['radius' => $r, 'areas' => planAreas(null, $r)];
$file = tempnam(sys_get_temp_dir(), 'cov');
file_put_contents($file, json_encode(['stations' => planStations(), 'cases' => $cases]));
$js = <<<'JS'
const fs = require('fs'), vm = require('vm');
const PLAN = vm.runInNewContext(fs.readFileSync(process.argv[2], 'utf8') + ';PLAN');
const d = JSON.parse(fs.readFileSync(process.argv[3], 'utf8'));
let bad = 0, n = 0;
for (const c of d.cases) {
  const got = PLAN.rate(c.areas, d.stations, c.radius).areas;
  c.areas.forEach((a, i) => ['status', 'nearest', 'nearest_km', 'stations_in_reach', 'ports_in_reach', 'people_per_port'].forEach(k => {
    n++;
    if (got[i][k] !== a[k]) { bad++; console.log(`  FAIL ${a.name} at ${c.radius} km: ${k} browser=${got[i][k]} server=${a[k]}`); }
  }));
}
// Adding a station must never make an area worse when judged by today's bar.
const base = PLAN.rate(d.cases[3].areas, d.stations, 1), rank = {gap: 0, thin: 1, ok: 2};
for (const a of base.areas) {
  const after = PLAN.rate(d.cases[3].areas, d.stations.concat([{name: 't', latitude: a.latitude, longitude: a.longitude, ports: 6}]), 1, base.avg);
  after.areas.forEach((b, i) => { n++; if (rank[b.status] < rank[base.areas[i].status]) { bad++; console.log(`  FAIL a station in ${a.name} made ${b.name} worse`); } });
}
console.log(bad ? `${bad} of ${n} differ` : `${n} figures agree`);
process.exit(bad ? 1 : 0);
JS;
$run = tempnam(sys_get_temp_dir(), 'cov');
file_put_contents($run, $js);
passthru('node ' . escapeshellarg($run) . ' ' . escapeshellarg(__DIR__ . '/../assets/js/planning.js') . ' ' . escapeshellarg($file), $code);
unlink($file); unlink($run);
exit($code);
