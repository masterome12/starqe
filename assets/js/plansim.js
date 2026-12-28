/* ── Plan simulation ─────────────────────────────────────────
   Spends the same number of ports in different ways, scores the results and
   repeats them with other assumptions. No page code here.

   Ratings follow PLAN.rate() in planning.js. A station's share is ports
   divided by the people who can reach it, so adding one only touches the
   areas around it, which is what makes hundreds of runs quick.
   tools/test_plansim.php checks the two against each other. */
const PLANSIM = {
    plans: [
        {id: 'access',   name: 'Reach the most people',            fresh: true,             weight: 0,
         how: 'Each new station goes where it brings a charger to the most people who have none.'},
        {id: 'enough',   name: 'New stations with enough ports',   fresh: true,             weight: 1,
         how: 'Each new station goes where it lifts the most people to enough ports.'},
        {id: 'mix',      name: 'Mix of new and bigger stations',   fresh: true, grow: true, weight: null,
         how: 'Each step is a new station or more ports at an existing one, whichever raises the score most.'},
        {id: 'populous', name: 'Most populated areas first',       fresh: true, ranked: true,
         how: 'One new station in each of the most populated areas, without looking at what is already there.'},
        {id: 'grow',     name: 'Only add ports to existing stations', grow: true,           weight: null,
         how: 'No new stations. Each step adds ports where they raise the score most.'},
    ],

    // Distances never change between runs, so they are measured once.
    ground(areas, stations) {
        const row = p => areas.map(a => PLAN.dist(a.latitude, a.longitude, p.latitude, p.longitude));
        return {areas, stations, stationKm: stations.map(row), areaKm: areas.map(row)};
    },

    // One set of assumptions. pop: residents by area, if not the recorded
    // ones. bar: the average ports per resident to judge against.
    world(ground, {city = '', radius, fixed = false, typical = 1, pop, bar}) {
        const {areas, stations} = ground;
        const w = {ground, radius, fixed, typical, pop: pop || areas.map(a => a.population),
                   inside: areas.map(a => !city || a.city === city), city,
                   share: new Float64Array(areas.length), near: new Int32Array(areas.length)};
        stations.forEach((s, k) => { if (s.ports > 0) this.put(w, w, ground.stationKm[k], s.ports, s.reach ?? radius, 1); });
        if (bar === undefined) {
            let sum = 0, people = 0;
            areas.forEach((_, i) => { if (w.near[i]) { sum += w.share[i] * w.pop[i]; people += w.pop[i]; } });
            bar = people ? sum / people : 0;
        }
        w.bar = bar;
        return w;
    },
    reach(w, ports, usual) { return w.fixed ? w.radius : PLAN.reach(w.radius, ports, usual); },
    // Adds a station to a state, or takes it away with sign -1.
    put(w, state, km, ports, reach, sign) {
        let people = 0;
        for (let i = 0; i < km.length; i++) if (km[i] <= reach) people += w.pop[i];
        const share = people > 0 ? sign * ports / people : 0;
        for (let i = 0; i < km.length; i++) if (km[i] <= reach) { state.share[i] += share; state.near[i] += sign; }
    },

    // near and enough are shares of residents, 0 to 1. part only settles ties:
    // it rewards more ports per person, less and less as they add up, so a
    // plan keeps spending sensibly once everyone has enough. Plans that
    // stopped early would be compared with fewer ports than the rest.
    measure(w, state) {
        let all = 0, near = 0, enough = 0, part = 0;
        const need = w.bar / 2;
        for (let i = 0; i < w.pop.length; i++) {
            if (!w.inside[i]) continue;
            all += w.pop[i];
            if (!state.near[i]) continue;
            near += w.pop[i];
            // The same tolerance both ways: adding and taking away leaves dust.
            if (state.share[i] >= need - 1e-12) enough += w.pop[i];
            part += w.pop[i] * (need > 0 ? Math.sqrt(Math.max(0, state.share[i]) / need) : 1);
        }
        return all ? {near: near / all, enough: enough / all, part: part / all} : {near: 0, enough: 0, part: 0};
    },
    score(m, weight) { return 100 * ((1 - weight) * m.near + weight * m.enough); },
    // Positive when a beats b: score first, then the ties.
    compare(a, b, weight) {
        for (const d of [this.score(a, weight) - this.score(b, weight), a.near - b.near, a.enough - b.enough, a.part - b.part]) {
            if (Math.abs(d) > 1e-9) return d;
        }
        return 0;
    },

    /* Spends the budget one step of `size` ports at a time.
       Returns the steps taken, and the figures after each. */
    solve(w, plan, {budget, size, weight, never = new Set()}) {
        const {areas, stations, areaKm, stationKm} = w.ground;
        const goal  = plan.weight ?? weight;
        const state = {share: w.share.slice(), near: w.near.slice()};
        const fresh = plan.fresh ? areas.map((a, i) => i).filter(i => w.inside[i] && !never.has(areas[i].barangay_id)) : [];
        const homes = new Set(areas.filter((_, i) => w.inside[i]).map(a => a.city));
        const grown = plan.grow ? stations.map((s, k) => k).filter(k => homes.has(stations[k].city) && stations[k].ports > 0) : [];
        const have  = {};     // ports so far, by option
        const options = fresh.map(i => ({key: 'a' + i, area: i, km: areaKm[i], from: 0, usual: w.typical, reach: 0}))
            .concat(grown.map(k => ({key: 's' + k, station: k, km: stationKm[k], from: stations[k].ports, usual: stations[k].ports, reach: stations[k].reach ?? w.radius})));
        const ranked = plan.ranked ? [...options].sort((a, b) => w.pop[b.area] - w.pop[a.area]) : null;

        const shift = (o, sign) => {
            const old = have[o.key] ?? {ports: o.from, reach: o.reach}, ports = old.ports + size;
            const next = {ports, reach: this.reach(w, ports, o.usual)};
            const [out, into] = sign > 0 ? [old, next] : [next, old];
            if (out.ports)  this.put(w, state, o.km, out.ports, out.reach, -1);
            if (into.ports) this.put(w, state, o.km, into.ports, into.reach, 1);
            return next;
        };
        let now = this.measure(w, state);
        const steps = [], start = now;
        for (let left = Math.floor(budget / size); left > 0; left--) {
            let pick = null, best = now;
            if (ranked) {
                pick = ranked[steps.length % ranked.length];
            } else {
                const look = list => list.forEach(o => {
                    if ((have[o.key]?.ports ?? o.from) + size > 255) return;
                    shift(o, 1);
                    const m = this.measure(w, state);
                    shift(o, -1);
                    if (this.compare(m, best, goal) > 0) { best = m; pick = o; }
                });
                // New places first. A second helping at one of its own sites
                // only when no new place would add anything.
                look(options.filter(o => o.station !== undefined || !have[o.key]));
                if (!pick) look(options.filter(o => o.area !== undefined && have[o.key]));
            }
            if (!pick) break;   // nowhere left to build
            have[pick.key] = shift(pick, 1);
            const after = this.measure(w, state);
            steps.push({area: pick.area, station: pick.station, before: now, after});
            now = after;
        }
        return {plan, steps, start, end: now, spent: steps.length * size,
                sites: options.filter(o => have[o.key]).map(o => ({area: o.area, station: o.station, ports: have[o.key].ports, added: have[o.key].ports - o.from}))};
    },

    // The figures for a finished plan under other assumptions.
    judge(w, sites) {
        const state = {share: w.share.slice(), near: w.near.slice()}, {stations, areaKm, stationKm} = w.ground;
        for (const s of sites) {
            if (s.area !== undefined) { this.put(w, state, areaKm[s.area], s.ports, this.reach(w, s.ports, w.typical), 1); continue; }
            const real = stations[s.station];
            this.put(w, state, stationKm[s.station], real.ports, real.reach ?? w.radius, -1);
            this.put(w, state, stationKm[s.station], s.ports, this.reach(w, s.ports, real.ports), 1);
        }
        return this.measure(w, state);
    },

    // All plans on the same budget, best first.
    race(w, opts) {
        return this.plans.map(p => this.solve(w, p, opts)).map(r => ({...r, score: this.score(r.end, opts.weight)}))
            .sort((a, b) => this.compare(b.end, a.end, opts.weight));
    },

    // The same numbers every time, so a result can be repeated and quoted.
    random(seed) {
        return () => {
            seed = seed + 0x6D2B79F5 | 0;
            let t = Math.imul(seed ^ seed >>> 15, 1 | seed);
            t = t + Math.imul(t ^ t >>> 7, 61 | t) ^ t;
            return ((t ^ t >>> 14) >>> 0) / 4294967296;
        };
    },
    /* One what-if run. The finished plans are scored again, and the winner's
       method is asked afresh where it would build. */
    trialRun(w, results, opts, spread, rand) {
        const vary = () => 1 + (rand() * 2 - 1) * spread;
        const other = this.world(w.ground, {city: w.city, typical: w.typical, radius: w.radius * vary(),
            fixed: rand() < .5, pop: w.ground.areas.map(a => a.population * vary())});
        const marks = results.map(r => this.judge(other, r.sites));
        let first = 0;
        marks.forEach((m, i) => { if (this.compare(m, marks[first], opts.weight) > 0) first = i; });
        const again = this.solve(other, results[0].plan, opts);
        return {first, scores: marks.map(m => this.score(m, opts.weight)), sites: again.sites};
    },
};
