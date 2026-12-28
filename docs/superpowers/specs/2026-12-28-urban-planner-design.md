# Urban Planner: one page for coverage and siting

Approved 2026-12-28.

## Why
The Coverage Planner says where chargers are missing and the Siting Optimiser says
where to build, on two maps with two saved plans. Neither compares different ways
of spending the same ports, or says how far the answer can be trusted.

## What
`admin/planner.php` replaces both, for Manila and Pasig.

| Tab | Does |
|---|---|
| Today | Ratings, areas most in need, by city |
| Compare plans | Spends the same ports five ways, ranks them, shows each on the map |
| My plan | Load a plan, then drag, add, resize, close or remove; live score |
| How sure is this? | Re-runs with different distances, populations and range rule |
| All areas | Searchable table, other cities |
| Method | Rules, limits, QUBO tools |

- **Score:** `(1 - p) x % with a charger nearby + p x % with enough ports`. The
  priority slider sets `p`; it starts at 25%, so access comes first.
- **Plans:** reach the most people; new stations with enough ports; mix of new and
  bigger stations; most populated areas; only add ports to existing stations.
- "Too few ports" keeps today's average as the bar, as before.
- Ruled-out areas apply to every plan.
- The old addresses redirect, and saved trials and siting plans carry over.

## Not included
Real stations are never changed. No cost, traffic, power or EV ownership: STARQE has
no such data. "Best" means best of the plans tested.

## Approaches
1. **One page, one map, one plan (chosen).** More work, but one answer.
2. Two pages side by side in tabs. Quick, but still two maps and two plans.
3. Simulate on the server. Slower to respond, and dragging would lag.

## Parts
- `assets/js/plansim.js`: the simulation, no page code. `tools/test_plansim.php`
  checks its figures against `PLAN.rate()`.
- `assets/js/planner.js`: the page. Replaces `coverage.js` and `siting.js`.
- `assets/js/planning.js`: shared ratings and map helpers (kept).
- `includes/siting.php`, `api/siting.php`: unchanged rules for the assistant and CSV.
