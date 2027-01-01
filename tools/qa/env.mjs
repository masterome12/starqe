// Builds and removes the test copy: its own folder under www and its own
// database, installed by following SETUP.md. The real site and data are not touched.
import { cpSync, existsSync, readFileSync, rmSync, writeFileSync } from 'node:fs';
import { randomBytes } from 'node:crypto';
import path from 'node:path';
import { COPY, NAME, PG, ROOT, num, pg, php, sqlRaw } from './lib.mjs';

const MARK = path.join(COPY, '.qa-copy');
export const PHPLOG = path.join(COPY, 'qa-php.log');

export function remove() {
  if (existsSync(COPY)) {
    if (!existsSync(MARK)) throw new Error(`${COPY} exists but was not made by this tool, so it was left alone.`);
    rmSync(COPY, { recursive: true, force: true, maxRetries: 5, retryDelay: 300 });
  }
  sqlRaw(`DROP DATABASE IF EXISTS ${NAME}`, null);
}
export function configure(db = NAME) {
  let c = readFileSync(path.join(ROOT, 'config/config.php'), 'utf8');
  const swap = (from, to) => { if (!c.includes(from)) throw new Error('config.php has changed: ' + from); c = c.replace(from, () => to); };
  swap("define('DB_NAME', 'starqe_db')", `define('DB_NAME', '${db}')`);
  swap("define('APP_FOLDER', 'starqe')", `define('APP_FOLDER', '${NAME}')`);
  swap("ini_set('log_errors', '1');", `ini_set('log_errors', '1'); ini_set('error_log', '${PHPLOG.replace(/\\/g, '/')}');`);
  writeFileSync(path.join(COPY, 'config/config.php'), c);
  if (PG) writeFileSync(path.join(COPY, '.htaccess'), `SetEnv DATABASE_URL "${db === NAME ? PG : PG.replace(/\/\w+(\?|$)/, `/${db}$1`)}"\n`
    + readFileSync(path.join(ROOT, '.htaccess'), 'utf8'));
}
export function build() {
  remove();
  cpSync(ROOT, COPY, { recursive: true, filter: f => !/[\\/](\.git|\.vercel|docs|storage|uploads|node_modules)([\\/]|$)/.test(f.slice(ROOT.length)) });
  writeFileSync(MARK, 'Made by tools/qa. Safe to delete.\n');
  configure();
  // The files SETUP.md lists, in its order.
  const files = [...readFileSync(path.join(ROOT, 'SETUP.md'), 'utf8').matchAll(/^mysql -u root .*< (database\/\S+\.sql)/gm)].map(m => m[1]);
  if (files.length < 10) throw new Error('Could not read the install steps from SETUP.md');
  files.forEach((f, i) => {
    let text = readFileSync(path.join(ROOT, f), 'utf8');
    if (i === 0) text = text.replaceAll('starqe_db', NAME);
    if (/^\s*(USE|CREATE DATABASE|DROP DATABASE)\b(?!.*starqe_qa)/im.test(text)) throw new Error(`${f} names another database`);
    sqlRaw(text, i === 0 ? null : NAME);
  });
  php(['tools/import_kb.php', 'database/seed/EV_Station_Planner_Knowledge_Base.csv']);
  php(['tools/import_map_kb.php']);
  php(['tools/expand_kb.php']);
  const password = 'Qa1' + randomBytes(9).toString('hex');   // new every run, never saved
  php(['tools/set_password.php'], { input: password + '\n' });
  if (PG) {
    php(['tools/export-online.php', '--everything']);
    pg.on = true;
    php(['tools/load-online.php']);
  }
  if (num('SELECT COUNT(*) FROM stations') < 1) throw new Error('The install has no stations');
  return { password, files };
}
