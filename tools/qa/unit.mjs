import { execFileSync } from 'node:child_process';
import { existsSync, readFileSync } from 'node:fs';
import path from 'node:path';
import vm from 'node:vm';
import { COPY, PHP, ROOT, Skip, eq, ok, php, results, suite } from './lib.mjs';

const test = suite('Unit');
export default async function () {
  for (const r of JSON.parse(php([path.join(ROOT, 'tools/qa/unit.php'), COPY]))) {
    results.push({ ...r, type: 'Unit', ms: 0 });
    console.log(`  ${r.status.toUpperCase()}  ${r.id}  ${r.title}${r.status === 'fail' ? '\n          ' + r.actual : ''}`);
  }
  // app-core.js expects a page. These functions do not use it, so a stand-in is enough.
  const box = { getElementById: () => null, querySelector: () => null, querySelectorAll: () => [], addEventListener() {}, createElement: () => ({ style: {}, classList: { add() {} }, setAttribute() {}, append() {}, addEventListener() {} }), documentElement: { dataset: {} }, body: { appendChild() {}, dataset: {} } };
  const src = readFileSync(path.join(COPY, 'assets/js/app-core.js'), 'utf8');
  const APP = vm.runInNewContext(src.split('/* ── Confirm before signing out')[0].replace(/\nAPP\.forms\.enhance\(\);/, '') + ';APP',
    { document: box, window: {}, localStorage: { getItem() {}, setItem() {} }, console, setTimeout, clearTimeout, getComputedStyle: () => ({ getPropertyValue: () => '' }), MutationObserver: class { observe() {} }, bootstrap: {} });
  const A = 'Browser helpers';
  await test('UT-050', A, 'APP.esc() escapes text for the page', ['APP.esc(`<img src=x onerror="a">\'`)'], 'No raw < > " or \' remains.', () => ok(!/[<>"']/.test(APP.esc(`<img src=x onerror="a">'`)), 'raw characters left'));
  await test('UT-051', A, 'Distance between two known points', ['Manila City Hall to Pasig City Hall (14.5896,120.9817 to 14.5605,121.0765)'], '10.7 km, within 0.2', () => { const d = APP.distKm(14.5896, 120.9817, 14.5605, 121.0765); ok(Math.abs(d - 10.7) < .2, 'got ' + d); return d.toFixed(2) + ' km'; });
  await test('UT-052', A, 'Distances and travel times read well', ['0.45 km, 2.34 km; travel time for 10 km and 45 km'], '450m, 2.3 km, 20 min, 1h 30m', () => eq([APP.fmtDist(.45), APP.fmtDist(2.34), APP.fmtETA(10), APP.fmtETA(45)], ['450m', '2.3 km', '20 min', '1h 30m']));
  await test('UT-053', A, 'Times use a 12-hour clock', ['00:05, 12:00, 13:30, empty'], '12:05 AM, 12:00 PM, 1:30 PM, a dash', () => eq(['00:05:00', '12:00:00', '13:30:00', ''].map(t => APP.formatTime(t)), ['12:05 AM', '12:00 PM', '1:30 PM', '—']));
  await test('UT-054', A, 'Form rules catch bad input', ['Empty required, bad email, 25 in 1–24, 1.5 as a whole number, latitude 91'], 'Every one gives a message; good values give none.', () => {
    const R = APP.rules, f = { id: 'x' };
    const bad = [R.required()('  ', f), R.email()('a@b', f), R.range(1, 24)('25', f), R.whole()('1.5', f), R.latitude()('91', f)];
    const good = [R.required()('a', f), R.email()('a@b.co', f), R.range(1, 24)('24', f), R.whole()('2', f), R.latitude()('14.5', f)];
    ok(bad.every(Boolean) && good.every(m => m === null), JSON.stringify({ bad, good }));
  });
  await test('UT-055', A, 'Page buttons appear only when needed', ['1 page; page 5 of 10'], 'None for 1 page. Otherwise previous, next, first, last and neighbours.', () => {
    eq(APP.pager(1, 1), ''); const h = APP.pager(5, 10); for (const n of [1, 4, 5, 6, 10]) ok(h.includes(`data-args="[${n}]"`), 'page ' + n + ' missing'); ok(!h.includes('data-args="[2]"'), 'page 2 should be hidden');
  });
  const B = 'Logic suites';
  for (const [id, file, title, expected] of [
    ['UT-060', 'test_assistant', 'The assistant understands questions', 'Every sample phrase reaches the right answer, in English and Filipino.'],
    ['UT-061', 'test_siting', 'Station placement calculations', 'Both methods meet their rules and match worked examples.'],
    ['UT-062', 'test_coverage', 'The coverage figures agree', 'The server and the page give the same rating for every area.'],
    ['UT-063', 'test_plansim', 'The plan simulation is consistent', 'Every plan spends the same ports and scores match the map.'],
  ]) await test(id, B, title, [`php tools/${file}.php`], expected, () => {
    try { return php([`tools/${file}.php`]).trim().split('\n').pop().trim(); }
    catch (e) { const o = (e.stdout || '') + (e.stderr || ''); throw new Error(o.split('\n').filter(l => /FAIL|fail|error|want|expected/i.test(l)).slice(0, 5).join(' | ') || o.slice(-300)); }
  });
  await test('UT-064', B, 'Code checks', ['bash tools/check.sh'], 'All PHP and page scripts parse; every form field has a label.', () => {
    const bash = ['C:/Program Files/Git/bin/bash.exe', '/bin/bash'].find(existsSync); if (!bash) throw new Skip('Git Bash was not found.');
    try { execFileSync(bash, ['tools/check.sh'], { cwd: ROOT, encoding: 'utf8', env: { ...process.env, PHP_BIN: PHP }, stdio: 'pipe' }); } catch (e) { throw new Error((e.stdout || e.message).slice(-400)); }
  });
}
