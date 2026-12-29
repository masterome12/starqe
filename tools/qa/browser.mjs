// Drives an installed Edge or Chrome, without a window, over its DevTools connection.
import { spawn } from 'node:child_process';
import { existsSync, mkdtempSync, readFileSync, rmSync, writeFileSync } from 'node:fs';
import { tmpdir } from 'node:os';
import path from 'node:path';
import { BASE } from './lib.mjs';

const sleep = ms => new Promise(r => setTimeout(r, ms));
const EXE = [process.env.BROWSER_BIN, 'C:/Program Files (x86)/Microsoft/Edge/Application/msedge.exe', 'C:/Program Files/Microsoft/Edge/Application/msedge.exe',
  'C:/Program Files/Google/Chrome/Application/chrome.exe'].find(p => p && existsSync(p));

export async function launch() {
  if (!EXE) throw new Error('No Edge or Chrome found. Set BROWSER_BIN.');
  const dir = mkdtempSync(path.join(tmpdir(), 'starqe-qa-'));
  const proc = spawn(EXE, ['--headless=new', '--remote-debugging-port=0', `--user-data-dir=${dir}`, '--no-first-run', '--no-default-browser-check', '--disable-extensions', '--window-size=1366,850', 'about:blank'], { stdio: 'ignore' });
  const portFile = path.join(dir, 'DevToolsActivePort');
  for (let i = 0; i < 100 && !existsSync(portFile); i++) await sleep(100);
  await sleep(200);
  const [port, wsPath] = readFileSync(portFile, 'utf8').trim().split('\n');
  const ws = new WebSocket(`ws://127.0.0.1:${port}${wsPath}`);
  await new Promise((y, n) => { ws.onopen = y; ws.onerror = () => n(new Error('browser did not answer')); });
  let id = 0; const wait = new Map(), pages = new Map();
  ws.onmessage = m => {
    const d = JSON.parse(m.data);
    if (d.id) { const w = wait.get(d.id); wait.delete(d.id); d.error ? w.n(new Error(d.error.message)) : w.y(d.result); }
    else pages.get(d.sessionId)?._event(d.method, d.params);
  };
  const send = (method, params = {}, sessionId) => new Promise((y, n) => { wait.set(++id, { y, n }); ws.send(JSON.stringify({ id, method, params, sessionId })); });
  return {
    // Each visitor gets separate cookies and storage.
    async visitor(name) {
      const { browserContextId } = await send('Target.createBrowserContext');
      const { targetId } = await send('Target.createTarget', { url: 'about:blank', browserContextId });
      const { sessionId } = await send('Target.attachToTarget', { targetId, flatten: true });
      const p = new Page(name, (m, a) => send(m, a, sessionId));
      pages.set(sessionId, p);
      for (const d of ['Page', 'Runtime', 'Network']) await p.send(d + '.enable');
      return p;
    },
    async close() { try { await send('Browser.close'); } catch {} ws.close(); await sleep(800); proc.kill(); try { rmSync(dir, { recursive: true, force: true, maxRetries: 8, retryDelay: 300 }); } catch {} },
  };
}

class Page {
  errors = []; _loads = 0;
  constructor(name, send) { this.name = name; this.send = send; }
  _event(m, p) {
    if (m === 'Page.loadEventFired') this._loads++;
    if (m === 'Runtime.exceptionThrown') this.errors.push('exception: ' + (p.exceptionDetails.exception?.description || p.exceptionDetails.text).slice(0, 250));
    if (m === 'Runtime.consoleAPICalled' && p.type === 'error') this.errors.push('console: ' + p.args.map(a => a.value ?? a.description).join(' ').slice(0, 250));
    if (m === 'Network.responseReceived' && p.response.url.startsWith(BASE) && p.response.status >= 404) this.errors.push(`${p.response.status} ${p.response.url}`);
  }
  async eval(js) {
    const r = await this.send('Runtime.evaluate', { expression: js, awaitPromise: true, returnByValue: true, userGesture: true });
    if (r.exceptionDetails) throw new Error('page script: ' + (r.exceptionDetails.exception?.description || r.exceptionDetails.text).slice(0, 200));
    return r.result.value;
  }
  // Waits for something to become true, and says what it was waiting for if it never does.
  async until(js, what, ms = 12000) {
    const end = Date.now() + ms;
    for (;;) {
      let v; try { v = await this.eval(js); } catch (e) { if (!/navigat|context|page script/i.test(e.message)) throw e; }
      if (v) return v;
      if (Date.now() > end) throw new Error(`Waited ${ms / 1000}s but this did not happen: ${what}`);
      await sleep(80);
    }
  }
  async goto(url) {
    const n = this._loads;
    await this.send('Page.navigate', { url: BASE + url });
    for (let i = 0; i < 300 && this._loads === n; i++) await sleep(50);
  }
  at(url) { return this.until(`location.pathname.endsWith(${JSON.stringify(url)}) && document.readyState === 'complete'`, 'page ' + url + ' opens'); }
  async click(sel, what = sel) {
    const pick = `[...document.querySelectorAll(${JSON.stringify(sel)})].find(e => e.offsetParent !== null || e.getClientRects().length)`;
    await this.until(`!!(${pick})`, `${what} is on the page`);
    // Wait until it stops moving and nothing covers it, as a person would.
    const at = await this.until(`(async () => { const e = ${pick}; if (!e || e.disabled) return null; e.scrollIntoView({block:'center', behavior:'instant'});
      const a = e.getBoundingClientRect(); await new Promise(r => setTimeout(r, 60)); const b = e.getBoundingClientRect();
      if (Math.abs(a.top-b.top) > .5 || Math.abs(a.left-b.left) > .5) return null;
      const x = b.left + b.width/2, y = b.top + b.height/2, t = document.elementFromPoint(x, y);
      return t && (e.contains(t) || t.contains(e)) ? {x, y} : null; })()`, `${what} can be clicked`);
    for (const type of ['mouseMoved', 'mousePressed', 'mouseReleased'])
      await this.send('Input.dispatchMouseEvent', { type, ...at, button: type === 'mouseMoved' ? 'none' : 'left', clickCount: type === 'mouseMoved' ? 0 : 1 });
  }
  async type(sel, text) {
    await this.until(`!!document.querySelector(${JSON.stringify(sel)})`, `${sel} is on the page`);
    await this.eval(`(e => { e.focus(); e.select?.(); })(document.querySelector(${JSON.stringify(sel)}))`);
    if (text === '') await this.eval(`(e => { e.value=''; e.dispatchEvent(new Event('input',{bubbles:true})); })(document.querySelector(${JSON.stringify(sel)}))`);
    else await this.send('Input.insertText', { text });
  }
  choose(sel, value) {
    return this.eval(`(e => { e.value = ${JSON.stringify(String(value))}; for (const t of ['input','change']) e.dispatchEvent(new Event(t,{bubbles:true})); return e.value; })(document.querySelector(${JSON.stringify(sel)}))`);
  }
  text(sel = 'body') { return this.eval(`document.querySelector(${JSON.stringify(sel)})?.innerText || ''`); }
  sees(text, sel = 'body', ms) { return this.until(`(document.querySelector(${JSON.stringify(sel)})?.innerText || '').toLowerCase().includes(${JSON.stringify(text.toLowerCase())})`, `"${text}" is shown`, ms); }
  size(width, height, mobile = false) { return this.send('Emulation.setDeviceMetricsOverride', { width, height, deviceScaleFactor: 1, mobile }); }
  async shot(file) { const { data } = await this.send('Page.captureScreenshot', { format: 'jpeg', quality: 55 }); writeFileSync(file, Buffer.from(data, 'base64')); }
  async login(email, pw) {
    await this.goto('/login.php'); await this.type('#le', email); await this.type('#lp', pw); await this.click('#login-btn');
    await this.until(`!location.pathname.endsWith('login.php') && document.readyState === 'complete'`, 'signed in');
  }
}
