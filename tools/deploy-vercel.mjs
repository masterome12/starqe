// Puts the site on Vercel:  node tools/deploy-vercel.mjs [--preview]
//
// Copies only what the site needs into storage/online/site and deploys that, so
// data, tests and the Git history cannot go up by accident. The site is private:
// this stops unless every address of the project asks for a Vercel sign-in.
import { cpSync, existsSync, mkdirSync, readdirSync, rmSync } from 'node:fs';
import path from 'node:path';
import { fileURLToPath } from 'node:url';
import { spawnSync } from 'node:child_process';

const ROOT = path.join(path.dirname(fileURLToPath(import.meta.url)), '..');
const OUT = path.join(ROOT, 'storage/online/site'), APP = path.join(OUT, 'app');
const copy = (from, to) => cpSync(path.join(ROOT, from), to, { recursive: true, filter: f => !/[\\/]uploads([\\/]|$)/.test(f.slice(ROOT.length)) });
const vercel = args => {
  const r = spawnSync('npx vercel ' + args, { cwd: OUT, shell: true, encoding: 'utf8', stdio: ['ignore', 'pipe', 'inherit'] });
  if (r.status !== 0) { console.error(r.stdout); process.exit(1); }
  return r.stdout;
};
if (!existsSync(path.join(ROOT, '.vercel'))) { console.error('Link the project first; see deploy/vercel/README.md.'); process.exit(1); }

rmSync(OUT, { recursive: true, force: true });
mkdirSync(APP, { recursive: true });
for (const f of ['Dockerfile.vercel', 'vercel.json']) copy('deploy/vercel/' + f, path.join(OUT, f));
copy('.vercel', path.join(OUT, '.vercel'));
copy('.htaccess', path.join(APP, '.htaccess'));
for (const f of readdirSync(ROOT).filter(n => n.endsWith('.php'))) copy(f, path.join(APP, f));
for (const d of ['admin', 'api', 'assets', 'config', 'includes']) copy(d, path.join(APP, d));

const shield = JSON.parse(vercel('project protection status --json').replace(/^[^{]*/, ''));
if (shield.ssoProtection?.deploymentType !== 'all') {
  console.error('Not deployed: the project is not private. Turn on Vercel Authentication for all deployments.\n', shield);
  process.exit(1);
}
const out = vercel('deploy --yes' + (process.argv.includes('--preview') ? '' : ' --prod'));
console.log(out.match(/"productionUrl": "([^"]+)"/)?.[1] ?? out);
