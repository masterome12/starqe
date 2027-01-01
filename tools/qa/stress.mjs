// Load and race tests. Only ever aimed at the test copy on this computer.
import { execFileSync } from 'node:child_process';
import { existsSync, readFileSync } from 'node:fs';
import http from 'node:http';
import { cpus } from 'node:os';
import { PHPLOG } from './env.mjs';
import { BASE, Client, day, eq, newStation, num, ok, pct, rows, signedIn, sqlRaw, suite } from './lib.mjs';

const test = suite('Stress');
const LEVELS = [1, 10, 25, 50, 100, 200], SECONDS = 10, SOAK_USERS = 25, SOAK_SECONDS = 60;
// Goals chosen for this project; change them here if yours differ.
const GOAL = { users: 50, p95: 2000, errors: .01 };
const agent = new http.Agent({ keepAlive: true, maxSockets: Infinity });

function hit(user, [method, url, data]) {
  return new Promise(done => {
    const t0 = performance.now(), body = data && new URLSearchParams({ ...data, csrf: user.token }).toString();
    const end = (status, bytes = 0) => done({ url: url.split('?')[0], status, bytes, ms: performance.now() - t0 });
    const req = http.request(BASE + url, { method, agent, timeout: 30000, headers: { cookie: user.cookie, ...(body && { 'content-type': 'application/x-www-form-urlencoded', 'content-length': Buffer.byteLength(body) }) } },
      res => { let n = 0; res.on('data', d => n += d.length); res.on('end', () => end(res.statusCode, n)); res.on('error', () => end(0)); });
    req.on('timeout', () => req.destroy()); req.on('error', () => end(0)); req.end(body);
  });
}
// What a visit is made of. Mostly looking, some asking, a few changes.
const MIX = [
  [25, () => ['GET', '/api/stations.php']], [15, () => ['GET', '/map.php']], [12, () => ['GET', '/dashboard.php']], [12, () => ['GET', '/bookings.php']],
  [10, () => ['POST', '/api/stations.php', { nearby: 1, lat: 14.5764, lng: 121.0851 }]], [8, () => ['GET', '/booking.php?station_id=1']], [8, () => ['POST', '/api/assistant.php', { message: 'cheapest charger in Pasig' }]],
  [5, () => ['POST', '/api/favorites.php', { station_id: 1 + Math.floor(Math.random() * 40) }]], [5, () => ['GET', '/assistant.php']],
];
const total = MIX.reduce((n, [w]) => n + w, 0);
const pick = () => { let r = Math.random() * total; return MIX.find(([w]) => (r -= w) < 0)[1](); };
// Windows keeps a closed connection's port busy for a while. Waiting for them
// keeps one level from spoiling the next.
const busyPorts = () => { try { return execFileSync('netstat', ['-an', '-p', 'tcp'], { encoding: 'utf8', maxBuffer: 1 << 28 }).split('TIME_WAIT').length - 1; } catch { return 0; } };
async function rest() { for (let i = 0; i < 60 && busyPorts() > 1000; i++) await new Promise(r => setTimeout(r, 3000)); }
// Why requests were refused, from the PHP error log.
const refusals = () => { const l = existsSync(PHPLOG) ? readFileSync(PHPLOG, 'utf8') : ''; return { ports: l.split('Only one usage of each socket').length - 1, full: l.split('Too many connections').length - 1 }; };
const since = a => { const b = refusals(), n = { ports: b.ports - a.ports, full: b.full - a.full }; return Object.assign(n, { text: (n.full ? ` ${n.full} were refused because MySQL already had its maximum of 151 connections.` : '') + (n.ports ? ` ${n.ports} failed because Windows had no free network port for a new database connection.` : '') }); };
const failed = r => r.status === 0 || r.status >= 400;

async function load(users, seconds) {
  const out = [], stop = performance.now() + seconds * 1000, t0 = performance.now();
  await Promise.all(users.map(async u => { while (performance.now() < stop) out.push(await hit(u, pick())); }));
  const took = (performance.now() - t0) / 1000, ms = out.map(r => r.ms), bad = out.filter(failed);
  const by = {}; for (const r of bad) by[r.status || 'no reply'] = (by[r.status || 'no reply'] || 0) + 1;
  return { users: users.length, requests: out.length, rps: out.length / took, p50: pct(ms, .5), p95: pct(ms, .95), p99: pct(ms, .99), max: Math.max(...ms), errors: bad.length / out.length, by, out };
}
const brief = r => `${r.requests} requests, ${r.rps.toFixed(0)} per second, middle ${Math.round(r.p50)} ms, 95% within ${Math.round(r.p95)} ms, errors ${(r.errors * 100).toFixed(2)}%${r.by['no reply'] ? `, ${r.by['no reply']} with no reply` : ''}`;

export default async function ({ password: pw }) {
  const N = Math.max(...LEVELS);
  sqlRaw(`INSERT INTO users (fullname,email,password_hash,role,status) SELECT CONCAT('Load ',n),CONCAT('load',n,'@qa.test'),(SELECT password_hash FROM (SELECT password_hash FROM users WHERE email='juan@example.com') x),'user','enabled' FROM (WITH RECURSIVE c(n) AS (SELECT 1 UNION ALL SELECT n+1 FROM c WHERE n<${N}) SELECT n FROM c) t`);
  const users = []; let logins = [], loginTook;
  let A = 'Load';
  await test('SS-01', A, `${N} people sign in, 20 at a time`, [`${N} different accounts sign in with 20 always waiting`], 'Everyone gets in.', async () => {
    let i = 0; const t0 = performance.now();
    await Promise.all(Array.from({ length: 20 }, async () => { while (i < N) { const c = new Client(), n = ++i, t = performance.now(), r = await c.login(`load${n}@qa.test`, pw); logins.push(performance.now() - t); if (r.json?.success) { await c.get('/profile.php'); users.push({ client: c, token: c.token, cookie: [...c.jar].map(([k, v]) => `${k}=${v}`).join('; ') }); } } }));
    loginTook = (performance.now() - t0) / 1000; eq(users.length, N, 'signed in'); return `${(N / loginTook).toFixed(0)} sign-ins per second; 95% within ${Math.round(pct(logins, .95))} ms`;
  });
  const levels = [];
  for (const [i, n] of LEVELS.entries()) await test(`SS-${String(i + 2).padStart(2, '0')}`, A, `${n} ${n === 1 ? 'person' : 'people'} using the site non-stop`, [`${n} signed-in ${n === 1 ? 'visitor' : 'visitors'} for ${SECONDS} seconds, each sending the next request as soon as the last is answered`, 'Mix of map, stations, dashboard, bookings, assistant and favourites'],
    n <= GOAL.users ? `Goal: errors under ${GOAL.errors * 100}% and 95% of answers within ${GOAL.p95 / 1000} s.` : `Beyond the goal of ${GOAL.users}. Errors under ${GOAL.errors * 100}%; slower answers are allowed.`,
    async () => { await rest(); const was = refusals(), r = await load(users.slice(0, n), SECONDS); r.why = since(was); levels.push(r); ok(r.errors < GOAL.errors && (n > GOAL.users || r.p95 < GOAL.p95), brief(r) + '.' + r.why.text); return brief(r) + '.' + r.why.text; });
  let soak;
  await test('SS-10', A, `${SOAK_USERS} people for ${SOAK_SECONDS} seconds`, ['Steady load', 'Compare the first and last 15 seconds'], 'No errors, and it does not get slower over time (last part within 1.5 times the first).', async () => { await rest(); const was = refusals(); soak = await load(users.slice(0, SOAK_USERS), SOAK_SECONDS); soak.why = since(was); const q = soak.out.length / 4 | 0, a = pct(soak.out.slice(0, q).map(r => r.ms), .5), z = pct(soak.out.slice(-q).map(r => r.ms), .5); ok(!soak.errors && z < a * 1.5, `${brief(soak)}; middle time ${Math.round(a)} → ${Math.round(z)} ms.${soak.why.text}`); return `${brief(soak)}. Middle time ${Math.round(a)} ms at the start, ${Math.round(z)} ms at the end`; });
  await test('SS-11', A, 'Sudden rush, then recovery', [`1 visitor, then ${N} at once for 5 seconds, then 1 visitor again`], 'Back to normal speed straight after (within 2 times).', async () => { await rest(); const a = await load(users.slice(0, 1), 3); const s = await load(users, 5); await new Promise(r => setTimeout(r, 2000)); const z = await load(users.slice(0, 1), 3); ok(!z.errors && z.p50 < a.p50 * 2, `before ${Math.round(a.p50)} ms, after ${Math.round(z.p50)} ms`); return `Before ${Math.round(a.p50)} ms; during ${Math.round(s.p50)} ms with ${(s.errors * 100).toFixed(2)}% errors; after ${Math.round(z.p50)} ms`; });

  await rest();
  A = 'Many at the same moment';
  const together = (n, f) => Promise.all(users.slice(0, n).map((u, i) => f(u.client, i)));
  await test('SS-20', A, '100 people want the last 4 ports', ['100 drivers request the same slot on a 4-port station at once'], 'Exactly 4 get it. Everyone else is told it is taken.', async () => { const sid = newStation({ total_ports: 4, available_ports: 4 }); const r = await together(100, c => c.post('/api/bookings.php', { station_id: sid, booking_date: day(1), booking_time: '10:00', duration_hours: 1 })); const got = r.filter(x => x.json?.success).length, told = r.filter(x => /booked for that time/.test(x.json?.message)).length; eq([got, told, num(`SELECT COUNT(*) FROM bookings WHERE station_id=${sid}`)], [4, 96, 4], 'accepted, refused, saved'); return '4 accepted, 96 told it is taken'; });
  await test('SS-21', A, 'The same email registers 10 times at once', ['10 browsers submit the same new email together'], 'One account. The others are told the email is registered.', async () => { const cs = await Promise.all(Array.from({ length: 10 }, () => new Client().open())); const r = await Promise.all(cs.map(c => c.post('/api/auth.php', { action: 'register', fullname: 'Twin', email: 'twin@qa.test', password: 'Abcdefg1', confirm_password: 'Abcdefg1' }))); eq(num("SELECT COUNT(*) FROM users WHERE email='twin@qa.test'"), 1, 'accounts'); const err = r.filter(x => x.status >= 500).length; ok(!err, `One account was made, but ${err} of 10 saw "${r.find(x => x.status >= 500)?.json?.message}" instead of being told the email is registered.`); });
  await test('SS-22', A, 'One person saves a favourite from 6 devices at once', ['6 sessions of one account tap save together'], 'Saved at most once; no server errors.', async () => { const cs = []; for (let i = 0; i < 6; i++) cs.push(await signedIn('load1@qa.test', pw)); const sid = newStation(); const r = await Promise.all(cs.map(c => c.post('/api/favorites.php', { station_id: sid }))); ok(num(`SELECT COUNT(*) FROM favorites WHERE station_id=${sid}`) <= 1, 'saved twice'); const err = r.filter(x => x.status >= 500).length; ok(!err, `Never saved twice, but ${err} of 6 taps got "${r.find(x => x.status >= 500)?.json?.message}"`); });
  await test('SS-23', A, 'No slot is ever overbooked', ['300 random overlapping requests from 100 drivers on three 2-port stations', 'Count the bookings active in every half hour'], 'Never more than 2 at once.', async () => { const ids = [newStation, newStation, newStation].map(f => f({ total_ports: 2, available_ports: 2 })); for (let k = 0; k < 3; k++) await together(100, c => c.post('/api/bookings.php', { station_id: ids[Math.random() * 3 | 0], booking_date: day(1 + (Math.random() * 2 | 0)), booking_time: `${String(6 + (Math.random() * 16 | 0)).padStart(2, '0')}:${Math.random() < .5 ? '00' : '30'}`, duration_hours: 1 + (Math.random() * 4 | 0) }));
    const bs = rows(`SELECT station_id,UNIX_TIMESTAMP(CONCAT(booking_date,' ',booking_time)),duration_hours FROM bookings WHERE station_id IN (${ids}) AND status IN ('pending','confirmed')`).map(r => r.map(Number)); let peak = 0; for (const [s, t] of bs) peak = Math.max(peak, bs.filter(b => b[0] === s && b[1] <= t && b[1] + b[2] * 3600 > t).length); ok(peak <= 2, `${peak} at once`); return `${bs.length} of 300 accepted; at most ${peak} at once`; });
  await test('SS-24', A, 'Data is intact after the stress tests', ['Check every table and link'], 'No damage and no lost links.', () => { const bad = rows(`CHECK TABLE users,stations,bookings,favorites,history,ai_chats,ai_messages`).filter(r => r[3] !== 'OK'); eq(bad, []); eq(num('SELECT COUNT(*) FROM bookings b LEFT JOIN users u USING(user_id) LEFT JOIN stations s USING(station_id) WHERE u.user_id IS NULL OR s.station_id IS NULL'), 0, 'lost links'); });
  agent.destroy();
  const urls = {}; for (const r of levels.find(l => l.users === GOAL.users).out) (urls[r.url] ||= []).push(r.ms);
  const { out: _, ...steady } = soak;
  return { goal: GOAL, steady, soakUsers: SOAK_USERS, soakSeconds: SOAK_SECONDS, cpu: `${cpus().length} × ${cpus()[0].model.trim()}`, levels: levels.map(({ out, ...l }) => l), pages: Object.entries(urls).map(([u, m]) => ({ url: u.replace(/^.*starqe_qa/, ''), n: m.length, p50: pct(m, .5), p95: pct(m, .95) })).sort((a, b) => b.p95 - a.p95) };
}
