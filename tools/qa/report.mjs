// Writes docs/qa/test-report.html and results.json from what just ran.
import { mkdirSync, writeFileSync } from 'node:fs';
import { execFileSync } from 'node:child_process';
import path from 'node:path';
import { ROOT } from './lib.mjs';

// What is behind a known failure. Shown only while its test case fails.
const CAUSES = {
  'SS-05': ['High', 'MySQL allows 151 connections at once and every request opens a new one. At over 1,000 requests a second, closed ones are not cleared fast enough.', 'Set max_connections in my.ini and ThreadsPerChild in Apache together, so Apache can never ask for more connections than MySQL allows. For example, 300 and 200.'],
  'SS-06': ['Medium', 'Same cause as SS-05.', 'As for SS-05.'],
  'SS-07': ['Medium', 'Same cause as SS-05.', 'As for SS-05.'],
  'SS-10': ['Medium', 'Each request opens a network connection to MySQL. Windows keeps the port busy for a while after it closes and has 16,384 of them, so long, heavy traffic runs out. STARQE waits and tries again, which hides most of it but cannot create more ports.', 'Host the public site on Linux, where a database on the same server is reached without network ports. Do not simply turn on PDO::ATTR_PERSISTENT: in a trial on 29 December 2026 its idle connections filled MySQL and locked out every site on the computer.'],
  'FT-095': ['Medium', 'The yearly station report, which includes revenue for the whole network, is not marked as an admin answer when a chat is saved. Someone who loses admin rights can still read it in their old chats.', "Set $out['admin'] = true for the admin version of station_report, and for system-wide history_log, in api/assistant.php."],
  'FT-048': ['Medium', 'Only the bookings API and the assistant update ended bookings. bookings.php and booking.php read the database without doing so.', 'Call sweepStaleBookings() after requireLogin() on both pages.'],
  'UAT-04': ['Medium', 'The map search compares the text exactly as typed. Phone keyboards often add a space after a word, so people will meet this.', 'Trim the text in SMAP.filter() and where map.php sets the first search, assets/js/map.js.'],
  'UAT-05': ['Medium', 'The 3-minute refresh rebuilds every marker, which closes the open details.', 'Remember the open station in SMAP.refresh() and open it again after the markers are drawn.'],
  'FT-015': ['Medium', 'The name is checked before spaces are removed. The profile form stops this in the browser, but a direct request gets through.', 'Clean the name first, then require 2 to 120 characters as registration does, api/users.php.'],
  'ST-043': ['Low', 'login.php?guest=1 replaces the role in the session without checking whether someone is signed in.', 'Send signed-in people straight to the map, login.php.'],
  'SS-21': ['Low', 'All 10 requests check for the email before any is saved. The database then refuses the extra ones, and that refusal is shown as a general error.', 'Catch the duplicate and answer "Email already registered", api/auth.php.'],
  'SS-22': ['Low', 'Same cause as SS-21, for favourites.', 'Use INSERT IGNORE, api/favorites.php.'],
  'ST-039': ['Low', 'clean(), sanitize() and cleanEmail() accept text only, so a list stops the request. No data is exposed.', 'Treat anything that is not text as empty, config/config.php.'],
  'FT-054': ['Low', 'The update does not check that the report exists.', 'Look the report up first and answer 404, api/reports.php.'],
};
const ORDER = ['Critical', 'High', 'Medium', 'Low', 'Not analysed'];
const TYPES = {
  Unit: 'Single functions checked on their own: text, money, booking slots, sign-in protection, and the assistant and planner calculations.',
  Functional: 'Each feature checked against its rules through the real server and database, with good and bad input.',
  System: 'The whole site together: a new install, every page, who can open what, security, and what happens when something breaks.',
  UAT: 'Complete tasks done in a real browser with real clicks and typing, one scenario per goal a driver or admin has.',
  Stress: 'Many people at once, long steady use, and many people acting at the same moment.',
};
const esc = s => String(s ?? '').replace(/[&<>"]/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' }[c]));
const LABEL = { pass: 'Pass', fail: 'Fail', skip: 'Skipped' };
const ms = n => Math.round(n).toLocaleString('en-PH') + ' ms', per = n => (n * 100).toFixed(n && n < .001 ? 2 : 1) + '%';

export function write({ results, stress, started, finished }) {
  const dir = path.join(ROOT, 'docs/qa'); mkdirSync(dir, { recursive: true });
  const count = (l, s) => l.filter(r => r.status === s).length;
  let commit = ''; try { commit = execFileSync('git', ['rev-parse', '--short', 'HEAD'], { cwd: ROOT, encoding: 'utf8' }).trim(); } catch {}
  const fails = results.filter(r => r.status === 'fail').map(r => { const [sev, why, fix] = CAUSES[r.id] || ['Not analysed', '', '']; return { ...r, sev, why, fix }; })
    .sort((a, b) => ORDER.indexOf(a.sev) - ORDER.indexOf(b.sev));
  const when = finished.toLocaleString('en-PH', { dateStyle: 'long', timeStyle: 'short', timeZone: 'Asia/Manila' });
  const pill = s => `<span class="pill ${s}">${LABEL[s]}</span>`;
  const passed = count(results, 'pass');

  const cases = Object.entries(TYPES).map(([type, about]) => {
    const list = results.filter(r => r.type === type); if (!list.length) return '';
    const areas = [...new Set(list.map(r => r.area))];
    return `<section id="${type.toLowerCase()}"><h2>${type} test cases</h2><p>${about}</p>` + areas.map(a => `<h3>${esc(a)}</h3><div class="wide"><table class="cases"><thead><tr><th>ID</th><th>Test case</th><th>Steps</th><th>Expected result</th><th>Actual result</th><th>Status</th></tr></thead><tbody>${
      list.filter(r => r.area === a).map(r => `<tr id="${r.id}"><td class="id">${r.id}</td><td><b>${esc(r.title)}</b></td><td>${r.steps.length > 1 ? `<ol>${r.steps.map(s => `<li>${esc(s)}</li>`).join('')}</ol>` : esc(r.steps[0])}</td><td>${esc(r.expected)}</td><td>${esc(r.actual)}${r.shot ? ` <a href="${r.shot}">Screenshot</a>` : ''}</td><td>${pill(r.status)}</td></tr>`).join('')}</tbody></table></div>`).join('') + '</section>';
  }).join('');

  const load = stress ? `<section id="load"><h2>Stress test results</h2>
<p>Each person sends the next request as soon as the last one is answered, with no pause to read. That is far heavier than the same number of real visitors. The goal used here is ${stress.goal.users} such people with errors under ${stress.goal.errors * 100}% and 95% of answers within ${stress.goal.p95 / 1000} seconds.</p>
<div class="wide"><table><thead><tr><th>People at once</th><th class="n">Requests per second</th><th class="n">Middle time</th><th class="n">95% within</th><th class="n">Slowest</th><th class="n">Errors</th></tr></thead><tbody>${stress.levels.map(l => `<tr><td>${l.users}</td><td class="n">${l.rps.toFixed(0)}</td><td class="n">${ms(l.p50)}</td><td class="n">${ms(l.p95)}</td><td class="n">${ms(l.max)}</td><td class="n">${per(l.errors)}</td></tr>`).join('')}</tbody></table></div>
<h3>Steady use: ${stress.soakUsers} people for ${stress.soakSeconds} seconds</h3>
<div class="wide"><table><thead><tr><th class="n">Requests</th><th class="n">Per second</th><th class="n">95% within</th><th class="n">Errors</th></tr></thead><tbody>${(l => `<tr><td class="n">${l.requests.toLocaleString('en-PH')}</td><td class="n">${l.rps.toFixed(0)}</td><td class="n">${ms(l.p95)}</td><td class="n">${per(l.errors)}</td></tr>`)(stress.steady)}</tbody></table></div>
<h3>Slowest pages with ${stress.goal.users} people</h3>
<div class="wide"><table><thead><tr><th>Address</th><th class="n">Requests</th><th class="n">Middle time</th><th class="n">95% within</th></tr></thead><tbody>${stress.pages.slice(0, 6).map(p => `<tr><td>${esc(p.url)}</td><td class="n">${p.n}</td><td class="n">${ms(p.p50)}</td><td class="n">${ms(p.p95)}</td></tr>`).join('')}</tbody></table></div>
<p>The visitors were simulated on the same computer as the site (${esc(stress.cpu)}), with WAMP's development settings. A real server will give different numbers, so run this again there before opening to the public.</p></section>` : '';

  const html = `<!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>STARQE test cases and results</title><style>
:root{--ink:#1c2733;--soft:#566575;--line:#d5dce3;--head:#eef2f6;--blue:#1d5fad;--ok:#1b6e3c;--bad:#b3261e;--skip:#6b5a00}
*{box-sizing:border-box}body{margin:0;color:var(--ink);background:#fff;font:15px/1.5 system-ui,"Segoe UI",Arial,sans-serif}main{max-width:1180px;margin:0 auto;padding:32px 24px 64px}
h1{font-size:28px;line-height:1.2;margin:0 0 4px}h2{font-size:21px;margin:44px 0 6px;padding-top:12px;border-top:2px solid var(--ink)}h3{font-size:16px;margin:24px 0 8px}p{max-width:75ch;margin:0 0 12px}.soft{color:var(--soft)}a{color:var(--blue)}
.wide{overflow-x:auto}table{border-collapse:collapse;width:100%;margin:0 0 14px}th,td{text-align:left;vertical-align:top;padding:7px 9px;border:1px solid var(--line)}th{background:var(--head);font-weight:600}.n{text-align:right;font-variant-numeric:tabular-nums}
.cases{table-layout:fixed;min-width:960px;font-size:13.5px}.cases td{overflow-wrap:anywhere}.cases th:nth-child(1){width:74px}.cases th:nth-child(2){width:18%}.cases th:nth-child(3){width:25%}.cases th:nth-child(6){width:76px}.id{white-space:nowrap}ol{margin:0;padding-left:18px}
.pill{font-weight:700}.pass{color:var(--ok)}.fail{color:var(--bad)}.skip{color:var(--skip)}tr:target{background:#fff6d6}code{font-family:Consolas,monospace;font-size:.93em;background:var(--head);padding:1px 4px}.sign td{height:38px}
@media print{@page{size:A4 landscape;margin:12mm}body{font-size:11px}main{padding:0;max-width:none}.cases{font-size:10px;min-width:0}h2{break-after:avoid}h3{break-after:avoid}tr{break-inside:avoid}thead{display:table-header-group}.wide{overflow:visible}}
</style></head><body><main>
<h1>STARQE test cases and results</h1><p class="soft">Run on ${when}${commit ? `, on top of commit ${commit}` : ''}. Took ${Math.round((finished - started) / 60000)} minutes.</p>
<p><b>${passed} of ${results.length} test cases passed${fails.length ? `, and ${fails.length} failed` : ''}${count(results, 'skip') ? `, ${count(results, 'skip')} skipped` : ''}.</b></p>
<table style="max-width:640px"><thead><tr><th>Type</th><th class="n">Cases</th><th class="n">Passed</th><th class="n">Failed</th><th class="n">Skipped</th></tr></thead><tbody>${Object.keys(TYPES).map(t => { const l = results.filter(r => r.type === t); return `<tr><td><a href="#${t.toLowerCase()}">${t}</a></td><td class="n">${l.length}</td>${['pass', 'fail', 'skip'].map(s => `<td class="n">${count(l, s)}</td>`).join('')}</tr>`; }).join('')}</tbody></table>
<section id="problems"><h2>Problems found</h2>${fails.length ? `<div class="wide"><table class="cases"><thead><tr><th>Case</th><th>Severity and problem</th><th>What happened</th><th>Cause</th><th>Suggested fix</th></tr></thead><tbody>${fails.map(f => `<tr><td class="id"><a href="#${f.id}">${f.id}</a></td><td><b>${f.sev}.</b> ${esc(f.title)}</td><td>${esc(f.actual)}</td><td>${esc(f.why) || 'Not looked into yet.'}</td><td>${esc(f.fix)}</td></tr>`).join('')}</tbody></table></div>` : '<p>None in this run.</p>'}</section>
${load}
<section id="how"><h2>How the tests run</h2>
<p>One command runs everything and writes this document again: <code>node tools/qa/run.mjs</code>. Add a type to run only that, for example <code>node tools/qa/run.mjs unit functional</code>. WAMP must be running. Node 22 or newer and Edge or Chrome are needed.</p>
<p>The tests build a separate copy of the site and a separate database, both named <code>starqe_qa</code>, by following SETUP.md. They use test accounts with a new random password each time and remove everything afterwards. The real site and its data are not changed. It does share Apache and MySQL with the test copy, so it can be slow or unavailable for a few seconds during the stress test.</p>
<h3>Not covered</h3><ul><li>Address search results, directions and map pictures, which come from outside services</li><li>Safari, Firefox and real phones. Phone width was checked in one browser.</li><li>Screen readers and other assistive tools</li><li>Whether the population figures behind the planner are right</li><li>Load from other computers over a network</li></ul></section>
${cases}
<section id="signoff"><h2>Acceptance sign-off</h2><p>The UAT scenarios above were carried out by a program. They show that the tasks can be completed, not that people find them easy or useful. For formal acceptance, have real drivers and an administrator repeat them and sign here.</p>
<table class="sign"><thead><tr><th>Name</th><th>Role</th><th>Scenarios tried</th><th>Accepted (yes or no)</th><th>Comments</th><th>Signature and date</th></tr></thead><tbody>${'<tr><td></td><td></td><td></td><td></td><td></td><td></td></tr>'.repeat(5)}</tbody></table></section>
</main></body></html>`;
  writeFileSync(path.join(dir, 'test-report.html'), html);
  writeFileSync(path.join(dir, 'results.json'), JSON.stringify({ finished, commit, results, stress }, null, 1));
  console.log('Wrote docs/qa/test-report.html');
}
