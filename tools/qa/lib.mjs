// Shared by every suite: the test-case list, a small HTTP client and a database helper.
import { execFileSync } from 'node:child_process';
import { readdirSync, existsSync } from 'node:fs';
import path from 'node:path';
import { fileURLToPath } from 'node:url';

export const ROOT = path.resolve(path.dirname(fileURLToPath(import.meta.url)), '../..');
export const NAME = 'starqe_qa';                       // database AND folder of the test copy
export const WWW  = process.env.QA_WWW || 'C:/wamp64/www';
export const COPY = path.join(WWW, NAME);
// Set QA_PG to test the hosted setup: an empty Postgres database on this computer,
// with QA_PORT an Apache whose DocumentRoot is the test copy. See README in deploy/vercel.
export const PG   = process.env.QA_PG || '';
if (PG && !/@(127\.0\.0\.1|localhost)[:/]/.test(PG)) throw new Error('QA_PG must be on this computer');
export const BASE = PG ? `http://localhost:${process.env.QA_PORT}` : `http://localhost/${NAME}`;   // never anything but this machine

const newest = (dir, exe) => {
  if (!existsSync(dir)) return null;
  const hit = readdirSync(dir).sort((a, b) => a.localeCompare(b, 'en', { numeric: true })).reverse()
    .map(d => path.join(dir, d, exe)).find(existsSync);
  return hit || null;
};
export const PHP   = process.env.PHP_BIN   || newest('C:/wamp64/bin/php', 'php.exe') || 'php';
export const MYSQL = process.env.MYSQL_BIN || newest('C:/wamp64/bin/mysql', 'bin/mysql.exe') || 'mysql';

// ── Database ────────────────────────────────────────────────
export function sqlRaw(text, db = NAME) {
  // Right after a load test MySQL can still be full, so wait for a place.
  for (let i = 0; ; i++) {
    try { return sqlOnce(text, db); }
    catch (e) { if (i >= 30 || !/ERROR 1040/.test(e.stderr || '')) throw e; Atomics.wait(new Int32Array(new SharedArrayBuffer(4)), 0, 0, 1000); }
  }
}
export const pg = { on: false };          // true once the copy has moved to Postgres
function sqlOnce(text, db) {
  if (pg.on && db) return php(['tools/qa/pgsql.php'], { input: text });
  return execFileSync(MYSQL, ['-uroot', '--default-character-set=utf8mb4', '-N', '-B', ...(db ? [db] : [])],
    { input: text, encoding: 'utf8', maxBuffer: 1 << 28, stdio: ['pipe', 'pipe', 'pipe'] });
}
export const rows = q => sqlRaw(q).split(/\r?\n/).filter(Boolean).map(l => l.split('\t'));
export const val  = q => rows(q)[0]?.[0] ?? null;
export const num  = q => Number(val(q));

export const php = (args, opt = {}) => execFileSync(PHP, pg.on ? ['-d', 'extension=pdo_pgsql', ...args] : args, { encoding: 'utf8', env: { ...process.env, ...(pg.on && { DATABASE_URL: PG }) }, cwd: COPY, maxBuffer: 1 << 28, stdio: ['pipe', 'pipe', 'pipe'], ...opt });

// ── Test cases ──────────────────────────────────────────────
// The document is generated from these, so it always describes what really ran.
export const results = [];
export class Skip extends Error {}
export const ok = (cond, msg) => { if (!cond) throw new Error(msg); };
export const eq = (got, want, what = 'value') => {
  if (JSON.stringify(got) !== JSON.stringify(want)) throw new Error(`${what}: expected ${JSON.stringify(want)}, got ${JSON.stringify(got)}`);
};
export function suite(type) {
  // fn may return a string: what was seen, for the "Actual result" column.
  return async function test(id, area, title, steps, expected, fn) {
    const t0 = performance.now();
    const r = { id, type, area, title, steps, expected, status: 'pass', actual: 'As expected.' };
    try { const seen = await fn(r); if (typeof seen === 'string') r.actual = seen; }
    catch (e) { r.status = e instanceof Skip ? 'skip' : 'fail'; r.actual = e.message.slice(0, 600); }
    r.ms = Math.round(performance.now() - t0);
    results.push(r);
    console.log(`  ${{ pass: 'PASS', fail: 'FAIL', skip: 'SKIP' }[r.status]}  ${id}  ${title}${r.status === 'pass' ? '' : `\n          ${r.actual}`}`);
  };
}

// ── HTTP client: one instance is one visitor ────────────────
export class Client {
  jar = new Map(); token = '';
  async req(method, url, body, headers = {}) {
    const res = await fetch(url.startsWith('http') ? url : BASE + url, {
      method, redirect: 'manual', body,
      headers: { cookie: [...this.jar].map(([k, v]) => `${k}=${v}`).join('; '), ...headers },
    });
    this.setCookies = res.headers.getSetCookie();
    for (const c of this.setCookies) {
      const [, k, v] = c.match(/^([^=]+)=([^;]*)/);
      if (/expires=Thu, 01.Jan.1970|max-age=0/i.test(c) || v === '' || v === 'deleted') this.jar.delete(k); else this.jar.set(k, v);
    }
    const text = await res.text();
    let json = null; try { json = JSON.parse(text); } catch {}
    const m = text.match(/<meta name="csrf" content="([^"]+)"/); if (m) this.token = m[1];
    return { status: res.status, text, json, headers: res.headers, location: res.headers.get('location') };
  }
  get(url) { return this.req('GET', url); }
  form(method, url, data, csrf = true) {
    const p = new URLSearchParams(data); if (csrf) p.append('csrf', this.token);
    return this.req(method, url, p.toString(), { 'content-type': 'application/x-www-form-urlencoded' });
  }
  post(url, data = {}, csrf) { return this.form('POST', url, data, csrf); }
  put(url, data = {}, csrf)  { return this.form('PUT', url, data, csrf); }
  del(url, data = {}, csrf)  { return this.form('DELETE', url, data, csrf); }
  async open() { await this.get('/login.php'); return this; }
  async login(email, password, more = {}) {
    if (!this.token) await this.open();
    return this.post('/api/auth.php', { action: 'login', email, password, ...more });
  }
}
export async function signedIn(email, password) {
  const c = new Client(), r = await c.login(email, password);
  ok(r.json?.success, `could not sign in as ${email}: ${r.text.slice(0, 150)}`);
  return c;
}

// ── Dates and fixtures ──────────────────────────────────────
export const day = (n = 0) => { const d = new Date(); d.setDate(d.getDate() + n);
  return `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}-${String(d.getDate()).padStart(2, '0')}`; };
let seq = 0;
// A station of its own, so tests cannot disturb each other's slots.
export function newStation(over = {}) {
  const s = { station_name: `QA Station ${++seq}`, address: 'Test Street', city: 'Pasig', barangay: 'Kapitolyo', latitude: 14.57, longitude: 121.06,
    status: 'available', charging_type: 'AC', power_capacity: 10, available_ports: 1, total_ports: 1, price_per_kwh: 12.5, operator: 'QA', ...over };
  const q = v => typeof v === 'number' ? v : `'${String(v).replace(/'/g, "''")}'`;
  return num(`INSERT INTO stations (${Object.keys(s)}) VALUES (${Object.values(s).map(q)}); SELECT LAST_INSERT_ID();`);
}
export function newUser(tag, role = 'user', status = 'enabled') {
  const email = `${tag}${++seq}@qa.test`;
  sqlRaw(`INSERT INTO users (fullname,email,password_hash,role,status) SELECT 'QA ${tag} ${seq}','${email}',password_hash,'${role}','${status}' FROM users WHERE email='juan@example.com'`);
  return { email, id: num(`SELECT user_id FROM users WHERE email='${email}'`) };
}
export const pct = (a, p) => { const s = [...a].sort((x, y) => x - y); return s.length ? s[Math.min(s.length - 1, Math.floor(s.length * p))] : 0; };
