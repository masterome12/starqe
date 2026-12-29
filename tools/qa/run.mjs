#!/usr/bin/env node
// STARQE quality checks. Needs WAMP running, node 22+, and Edge or Chrome.
//
//   node tools/qa/run.mjs                    everything, then writes docs/qa
//   node tools/qa/run.mjs unit functional    only these suites, no document
//   ... --keep                               leaves the test copy in place
//
// Works on its own copy of the site and its own database, both called
// starqe_qa. The real site and its data are never changed.
import { build, remove } from './env.mjs';
import { results } from './lib.mjs';

const ALL = ['unit', 'functional', 'system', 'uat', 'stress'];
const asked = process.argv.slice(2).filter(a => !a.startsWith('--'));
const wrong = asked.filter(a => !ALL.includes(a));
if (wrong.length) { console.error(`Unknown suite: ${wrong}. Choose from: ${ALL.join(', ')}`); process.exit(2); }

const started = new Date();
console.log('Building the test copy…');
let env, stress, crashed = null;
try {
  env = build();
  for (const s of ALL.filter(s => !asked.length || asked.includes(s))) {
    console.log(`\n== ${s} ==`);
    const out = await (await import(`./${s}.mjs`)).default(env);
    if (s === 'stress') stress = out;
  }
} catch (e) { crashed = e; console.error(e); }
finally { if (!process.argv.includes('--keep')) { try { remove(); console.log('\nTest copy removed.'); } catch (e) { console.error(e.message); } } }

const n = s => results.filter(r => r.status === s).length;
console.log(`\n${results.length} cases: ${n('pass')} passed, ${n('fail')} failed, ${n('skip')} skipped`);
if (!asked.length && !crashed) (await import('./report.mjs')).write({ results, stress, started, finished: new Date() });
process.exit(crashed || n('fail') ? 1 : 0);
