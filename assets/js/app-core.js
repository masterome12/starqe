/* STARQE — app-core.js: shared APP utilities used on every page */
const APP = {
    baseUrl: document.querySelector('meta[name=base-url]')?.content || '',

    // The API returns raw (unescaped) text — station names, operator,
    // user names, remarks, etc. — since the DB no longer pre-escapes it
    // (see config.php's sanitize() vs clean()). Anywhere that text gets
    // interpolated into an innerHTML template literal, run it through
    // esc() first or a name like O'Brien's or a <script> tag in a
    // station name would either look wrong or actually execute.
    esc(v) {
        return String(v ?? '').replace(/[&<>"']/g, c => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));
    },
    /* ── Events ───────────────────────────────────────────────
       Markup names what should happen; pages register how:

         <button data-click="edit" data-args="[12]">
         <form data-submit="saveProfile">
         APP.on({ edit(id) {...}, saveProfile() {...} });

       data-click, data-input, data-change and data-submit are handled by
       one listener each on document, so rows and popups drawn later work
       without wiring. `this` inside a handler is the element. Values in
       data-args are data, never code: build them with APP.args(). */
    _handlers: {},
    on(map) { Object.assign(this._handlers, map); },
    args(...values) { return this.esc(JSON.stringify(values)); },
    _run(el, name, event) {
        const fn = this._handlers[name];
        if (!fn) { console.error('[STARQE] no handler registered for "' + name + '"'); return; }
        let args = [];
        try { args = JSON.parse(el.dataset.args || '[]'); }
        catch (e) { console.error('[STARQE] bad data-args on', el); return; }
        return fn.apply(el, [...args, event]);
    },

    /* ── Toast ───────────────────────────────────────────── */
    toast(msg, type='success', ms=4000) {
        let c = document.getElementById('toast-box');
        if (!c) {
            c = document.createElement('div');
            c.id = 'toast-box';
            // Every success/error confirmation in the app surfaces here, and
            // none of it was announced — a screen-reader user got no feedback
            // that a booking saved or a save failed.
            c.setAttribute('role','status');
            c.setAttribute('aria-live','polite');
            c.setAttribute('aria-atomic','false');
            document.body.appendChild(c);
        }
        const tones = {success:'var(--green)',error:'var(--red)',warn:'var(--orange)',info:'var(--blue)'};
        const icons = {success:'bi-check-circle',error:'bi-exclamation-circle',warn:'bi-exclamation-triangle-fill',info:'bi-info-circle'};
        const el    = document.createElement('div');
        el.className = 'toast-msg';
        el.style.setProperty('--tone', tones[type] || tones.info);
        // msg is escaped here: callers pass API messages straight through, and
        // those can contain values a user typed.
        el.innerHTML = `<i class="bi ${icons[type]||icons.info}" aria-hidden="true"></i><span>${this.esc(msg)}</span><button type="button" class="no-tip" aria-label="Dismiss notification"><i class="bi bi-x-lg" aria-hidden="true"></i></button>`;
        el.querySelector('button').addEventListener('click', () => el.remove());
        c.appendChild(el);
        if (ms > 0) setTimeout(() => el.remove(), ms);
    },

    /* ── Fetch helpers ───────────────────────────────────── */
    // A request with no timeout can leave a panel on "Loading…" forever if
    // the server accepts the connection and then stalls — the UI has no way
    // to tell that apart from "still working". Abort after 15s and surface
    // it like any other failure. Non-JSON replies (a PHP fatal renders an
    // HTML error page) also land in the catch rather than throwing.
    async get(url, params={}, timeoutMs=15000) {
        const ctl = typeof AbortController !== 'undefined' ? new AbortController() : null;
        const timer = ctl ? setTimeout(()=>ctl.abort(), timeoutMs) : null;
        try {
            const qs  = new URLSearchParams(params).toString();
            const res = await fetch(qs ? url+'?'+qs : url, ctl ? {signal:ctl.signal} : undefined);
            return await res.json();
        } catch(e) {
            return {success:false, message: e && e.name === 'AbortError'
                ? 'The server took too long to respond.'
                : 'Could not reach the server.'};
        } finally { if (timer) clearTimeout(timer); }
    },
    async post(url, data={}) {
        try {
            const fd = new FormData();
            Object.keys(data).forEach(k => fd.append(k, data[k]));
            fd.append('csrf', document.querySelector('meta[name=csrf]')?.content || '');
            const res = await fetch(url, {method:'POST', body:fd});
            return await res.json();
        } catch(e) { return {success:false,message:'Network error'}; }
    },
    // PUT/DELETE bodies must be sent URL-encoded, not multipart: PHP's
    // parse_str(file_get_contents('php://input')) — used by every PUT/DELETE
    // handler in api/*.php — can't parse a multipart/form-data body. Sending
    // FormData here (as the old code did) silently drops every field.
    async putOrDelete(method, url, data={}) {
        try {
            const params = new URLSearchParams(data);
            params.append('csrf', document.querySelector('meta[name=csrf]')?.content || '');
            const res = await fetch(url, {method, headers:{'Content-Type':'application/x-www-form-urlencoded'}, body:params});
            return await res.json();
        } catch(e) { return {success:false,message:'Network error'}; }
    },
    put(url, data={})    { return this.putOrDelete('PUT', url, data); },
    del(url, data={})    { return this.putOrDelete('DELETE', url, data); },

    // Disables `btn` and swaps its label to a spinner for the duration of
    // `fn()`, so a slow connection or a double-click can't fire the same
    // mutation twice. Restores the original label afterward either way.
    async withLock(btn, fn, busyLabel='Please wait…') {
        if (!btn || btn.disabled) return;
        const original = btn.innerHTML;
        btn.disabled = true;
        btn.innerHTML = `<span class="spin-sm"></span>${busyLabel}`;
        try { return await fn(); }
        finally { btn.disabled = false; btn.innerHTML = original; }
    },

    /* ── Confirm dialog ──────────────────────────────────── */
    // ok: the button's label, naming the action. danger: red, for things
    // that cannot be undone.
    confirm(msg, onYes, title='Confirm', {ok='Confirm', danger=false}={}) {
        const id  = 'cf' + Date.now();
        // This is the gate for every destructive action in the app, so it
        // needs an accessible name (it announced only as "dialog") and the
        // keyboard should land on the action rather than nowhere.
        // NOTE: `msg` may contain intentional markup (callers pass <b>name</b>
        // after running the name through APP.esc themselves) so it is not
        // escaped here; `title` is.
        const html= `<div class="modal fade modal-popup" id="${id}" tabindex="-1" role="dialog" aria-modal="true" aria-labelledby="${id}title"><div class="modal-dialog modal-dialog-centered modal-sm"><div class="modal-content"><div class="modal-header"><h5 class="modal-title" id="${id}title">${this.esc(title)}</h5></div><div class="modal-body"><p class="mb-0">${msg}</p></div><div class="modal-footer gap-2"><button class="btn btn-sm btn-outline-secondary" data-bs-dismiss="modal">Go back</button><button type="button" class="btn btn-sm ${danger?'btn-danger':'btn-green'}" id="${id}ok">${this.esc(ok)}</button></div></div></div></div>`;
        document.body.insertAdjacentHTML('beforeend', html);
        const el = document.getElementById(id);
        const m = new bootstrap.Modal(el);
        document.getElementById(id+'ok').onclick = ()=>{ m.hide(); onYes(); };
        el.addEventListener('shown.bs.modal', ()=>document.getElementById(id+'ok').focus());
        el.addEventListener('hidden.bs.modal', ()=>el.remove());
        m.show();
    },

    /* ── Message dialog ───────────────────────────────────────
       A popup for outcomes the user should acknowledge, where a toast
       is too easy to miss — sign-in succeeded, sign-in refused. Shares
       APP.confirm's structure (labelled, aria-modal, focus moved to the
       action) but has a single dismiss button instead of a choice.

       opts: { type:'success'|'error'|'info', title, message,
               okText, autoClose (ms), onClose }
       `message` is escaped here — unlike confirm(), whose callers pass
       deliberate markup. Anything needing markup should build it and
       escape its own interpolations first. */
    dialog(opts={}) {
        const { type='info', title='', message='', okText='OK',
                autoClose=0, onClose=null } = opts;
        const look = {
            success: ['bi-check-circle',       'var(--green-text)', 'Success'],
            error:   ['bi-exclamation-circle', 'var(--red)',        'Something went wrong'],
            info:    ['bi-info-circle',        'var(--blue-text)',  'Notice'],
        };
        const [icon, colour, fallbackTitle] = look[type] || look.info;
        const heading = title || fallbackTitle;
        const id = 'dlg' + Date.now() + Math.floor(Math.random()*1000);

        document.body.insertAdjacentHTML('beforeend', `
<div class="modal fade modal-popup" id="${id}" tabindex="-1" role="dialog" aria-modal="true" aria-labelledby="${id}t">
  <div class="modal-dialog modal-dialog-centered modal-sm">
    <div class="modal-content">
      <div class="modal-body">
        <h5 class="modal-title" id="${id}t" style="margin-bottom:.35rem"><i class="bi ${icon} me-2" aria-hidden="true" style="color:${colour}"></i>${this.esc(heading)}</h5>
        <p class="mb-0" style="font-size:.92rem">${this.esc(message)}</p>
      </div>
      <div class="modal-footer">
        <button type="button" class="btn-green btn btn-sm" id="${id}ok">${this.esc(okText)}</button>
      </div>
    </div>
  </div>
</div>`);

        const el = document.getElementById(id);
        const m  = new bootstrap.Modal(el, {backdrop: autoClose ? 'static' : true});
        let done = false;
        // onClose must fire exactly once whether the user dismissed it,
        // the timer elapsed, or both raced.
        const finish = () => { if (done) return; done = true; if (onClose) onClose(); };

        document.getElementById(id+'ok').onclick = () => m.hide();
        el.addEventListener('shown.bs.modal', () => document.getElementById(id+'ok').focus());
        el.addEventListener('hidden.bs.modal', () => { el.remove(); finish(); });
        if (autoClose > 0) setTimeout(() => m.hide(), autoClose);
        m.show();
        return m;
    },

    /* ── Error states ────────────────────────────────────── */
    // APP.get/post turn a dropped connection into {success:false,
    // message:'Network error'}. Callers used to answer that with a bare
    // `return`, which left "Loading…" on screen forever — indistinguishable
    // from "still loading" — and the admin dashboard's 3-minute poller
    // retried silently behind it. Renders a message with a Retry instead.
    //   targets: {tableId, colspan} for a <tbody>, or {boxId} for a div
    //   retry:   name of a handler registered with APP.on()
    errorState(target, msg, retry) {
        const html = (pad) => `<div class="empty" style="padding:${pad}">`
            + `<i class="bi bi-wifi-off"></i>`
            + `<h5>Could not load this data</h5>`
            + `<p style="font-size:.82rem">${this.esc(msg || 'Please check your connection.')}</p>`
            + (retry ? `<button class="btn btn-sm btn-outline-secondary mt-2" type="button" data-click="${retry}">Retry</button>` : '')
            + `</div>`;
        if (target.tableId) {
            const el = document.getElementById(target.tableId);
            if (el) el.innerHTML = `<tr><td colspan="${target.colspan||8}">${html('2rem 1rem')}</td></tr>`;
        } else if (target.boxId) {
            const el = document.getElementById(target.boxId);
            if (el) el.innerHTML = html('2rem 1rem');
        }
        (target.counters||[]).forEach(id => {
            const c = document.getElementById(id);
            if (c) c.textContent = '—';
        });
    },

    /* ── Utilities ───────────────────────────────────────── */
    debounce(fn, ms=350) {
        let t;
        return (...a) => { clearTimeout(t); t = setTimeout(()=>fn(...a), ms); };
    },
    money(v) { return '₱' + parseFloat(v).toLocaleString('en-PH',{minimumFractionDigits:2}); },
    formatDate(s) { if(!s) return '—'; return new Date(s).toLocaleDateString('en-PH',{year:'numeric',month:'short',day:'numeric'}); },
    formatDT(s)   { if(!s) return '—'; return new Date(s).toLocaleString('en-PH',{year:'numeric',month:'short',day:'numeric',hour:'2-digit',minute:'2-digit'}); },
    // '13:30:00' -> '1:30 PM'
    formatTime(t) {
        const [h,m] = String(t||'').split(':').map(Number);
        return isNaN(h) || isNaN(m) ? '—' : `${h%12||12}:${String(m).padStart(2,'0')} ${h<12?'AM':'PM'}`;
    },
    timeAgo(s) {
        const d = Math.floor((Date.now()-new Date(s))/1000);
        if(d<60)    return d+'s ago';
        if(d<3600)  return Math.floor(d/60)+'m ago';
        if(d<86400) return Math.floor(d/3600)+'h ago';
        return Math.floor(d/86400)+'d ago';
    },
    distKm(la1,ln1,la2,ln2) {
        const R=6371, dL=(la2-la1)*Math.PI/180, dN=(ln2-ln1)*Math.PI/180;
        const a=Math.sin(dL/2)**2+Math.cos(la1*Math.PI/180)*Math.cos(la2*Math.PI/180)*Math.sin(dN/2)**2;
        return R*2*Math.atan2(Math.sqrt(a),Math.sqrt(1-a));
    },
    fmtDist(km)  { return km<1 ? Math.round(km*1000)+'m' : km.toFixed(1)+' km'; },
    fmtETA(km)   { const m=Math.ceil(km/30*60); return m<60?m+' min':Math.floor(m/60)+'h '+(m%60)+'m'; },
    gmaps(lat,lng,name) { window.open(`https://www.google.com/maps/dir/?api=1&destination=${lat},${lng}`, '_blank'); },
    waze(lat,lng)       { window.open(`https://waze.com/ul?ll=${lat},${lng}&navigate=yes`, '_blank'); },
    // Colours come from the theme in style.css, so charts and pins match
    // the page in light and dark. Read them when drawing, not once at load.
    css(name) { return getComputedStyle(document.documentElement).getPropertyValue(name).trim(); },
    get statusColors() {
        return Object.fromEntries(['available','busy','full','maintenance'].map(s => [s, this.css('--status-'+s)]));
    },

    /* ── Theme ───────────────────────────────────────────── */
    toggleTheme() {
        const next = document.documentElement.dataset.bsTheme === 'dark' ? 'light' : 'dark';
        document.documentElement.dataset.bsTheme = next;
        try { localStorage.setItem('theme', next); } catch (e) { /* private mode: lasts for this page */ }
        document.dispatchEvent(new CustomEvent('themechange'));
    },

    /* ── Pagination ──────────────────────────────────────── */
    // First, last and the pages around the current one. `action` is a
    // handler that takes a page number.
    pager(page, pages, action='load') {
        if (pages < 2) return '';
        const btn = (n, label, extra='') => `<button type="button" data-click="${action}" data-args="[${n}]" ${extra}>${label}</button>`;
        let html = btn(page-1, 'Previous', page<=1?'disabled':''), last = 0;
        for (let n=1; n<=pages; n++) {
            if (n!==1 && n!==pages && Math.abs(n-page)>1) continue;
            if (n-last > 1) html += '<span class="gap">…</span>';
            html += btn(n, n, n===page?'class="cur" aria-current="page"':`aria-label="Page ${n}"`);
            last = n;
        }
        return html + btn(page+1, 'Next', page>=pages?'disabled':'');
    },

    // On phones each table row is drawn as a block; every cell then needs
    // its column heading beside it (see style.css).
    labelTables(root=document) {
        root.querySelectorAll('table.tbl').forEach(t => {
            const heads = [...t.querySelectorAll('thead th')].map(h => h.textContent.trim());
            t.querySelectorAll('tbody tr').forEach(tr => [...tr.children].forEach((td,i) => {
                if (!td.dataset.label) td.dataset.label = heads[i] || '';
            }));
        });
    },

    /* ── Tooltips on icon-only controls ──────────────────────────
       Icon-only buttons previously relied on the browser's native
       title tooltip: ~1s delay, unstyled, and suppressed entirely
       inside some containers. These are Bootstrap tooltips instead.

       Only controls with no visible text of their own qualify — a
       button that already reads "Add Station" doesn't need a label
       repeated on hover, and tooltips on everything is noise.

       Two details this app specifically needs:
       - container:'body', because the station list scrolls and the
         Leaflet popup wrapper is overflow:hidden; a tooltip rendered
         in place would be clipped by both.
       - a MutationObserver, because the station list, every admin
         table and the map popups are all re-rendered via innerHTML.
         New nodes need wiring, and tooltips whose trigger has been
         removed must be disposed or they hang on screen forever
         pointing at nothing. */
    /* ── Form validation ─────────────────────────────────────────
       Every form previously hand-rolled its own checks inside its
       submit handler, so rules drifted between pages and nothing was
       validated until submit — a user filled four fields, pressed the
       button, and only then learned field one was wrong.

       APP.rules are the shared predicates; APP.forms.attach() wires
       them to blur/input/submit. The rules deliberately mirror the
       server checks in api/*.php: the server stays the authority and
       re-validates everything, this is purely so the user finds out
       sooner. Fields are marked aria-invalid and tied to their message
       with aria-describedby, so the error is announced and not just
       coloured. */
    rules: {
        required: (label='This field') => Object.assign(v => v.trim() ? null : `${label} is required.`, {isRequired:true}),
        email:    () => v => /^[^\s@]+@[^\s@]+\.[^\s@]{2,}$/.test(v.trim()) ? null : 'Enter a valid email address.',
        minLen:   (n,label='This') => v => v.length >= n ? null : `${label} must be at least ${n} characters.`,
        maxLen:   (n,label='This') => v => v.length <= n ? null : `${label} must be ${n} characters or fewer.`,
        upper:    () => v => /[A-Z]/.test(v) ? null : 'Include at least one uppercase letter.',
        digit:    () => v => /[0-9]/.test(v) ? null : 'Include at least one number.',
        // `watch` names the other field, so editing that one re-checks this.
        matches:  (otherId,label='Values') => Object.assign(v => {
            const o = document.getElementById(otherId);
            return (o && v === o.value) ? null : `${label} do not match.`;
        }, {watch:otherId}),
        num:      (label='This') => v => v !== '' && !isNaN(+v) ? null : `${label} must be a number.`,
        range:    (min,max,label='This') => v => {
            if (v === '') return null;                 // pair with required() when mandatory
            const n = +v;
            if (isNaN(n))  return `${label} must be a number.`;
            if (n < min)   return `${label} cannot be less than ${min}.`;
            if (n > max)   return `${label} cannot be more than ${max}.`;
            return null;
        },
        // Guards the one invariant api/stations.php enforces server-side
        // that isn't expressible on a single field.
        whole:    (label='This') => v => v === '' || Number.isInteger(+v) ? null : `${label} must be a whole number.`,
        dateBetween: (label='Date') => (v, el) => {
            if (!v) return `${label} is required.`;
            if (el.min && v < el.min) return `${label} cannot be before ${APP.formatDate(el.min)}.`;
            if (el.max && v > el.max) return `${label} cannot be after ${APP.formatDate(el.max)}.`;
            return null;
        },
        // Required only when another field has a certain value.
        requiredIf: (otherId,value,msg) => Object.assign(v =>
            document.getElementById(otherId)?.value === value && !v.trim() ? msg : null, {watch:otherId}),
        notMoreThan: (otherId,label='This',otherLabel='the total') => Object.assign(v => {
            const o = document.getElementById(otherId);
            if (!o || v === '' || o.value === '') return null;
            return (+v <= +o.value) ? null : `${label} cannot exceed ${otherLabel}.`;
        }, {watch:otherId}),
        latitude:  () => v => (v!=='' && +v>=-90  && +v<=90 ) ? null : 'Latitude must be between -90 and 90.',
        longitude: () => v => (v!=='' && +v>=-180 && +v<=180) ? null : 'Longitude must be between -180 and 180.',
    },

    forms: {
        _msgEl(input) {
            let el = document.getElementById(input.id + '-err');
            if (!el) {
                el = document.createElement('div');
                el.id = input.id + '-err';
                el.className = 'field-err';
                el.setAttribute('aria-live','polite');
                // After the field's wrapper, not the input itself. A
                // password field sits inside .pw-wrap next to an
                // absolutely-positioned toggle; inserting the message
                // inside that wrapper made it grow and dragged the icon
                // down over the text.
                (input.closest('.pw-wrap') || input).insertAdjacentElement('afterend', el);
            }
            return el;
        },

        // Trims names, emails and the like. Never a password, which is also
        // type=text while it is being shown.
        _tidy(input) {
            if (input.matches('input[type=text],input[type=email]') && !input.closest('.pw-wrap')) input.value = input.value.trim();
        },

        // Returns the first failing rule's message, or null.
        checkField(input, checks) {
            for (const fn of checks) {
                const msg = fn(input.value, input);
                if (msg) return msg;
            }
            return null;
        },

        showError(input, msg) {
            const el = this._msgEl(input);
            if (msg) {
                el.textContent = msg;
                el.style.display = 'block';
                input.classList.add('is-invalid');
                input.setAttribute('aria-invalid','true');
                input.setAttribute('aria-describedby', el.id);
            } else {
                el.textContent = '';
                el.style.display = 'none';
                input.classList.remove('is-invalid');
                input.removeAttribute('aria-invalid');
                if (input.getAttribute('aria-describedby') === el.id) input.removeAttribute('aria-describedby');
            }
        },

        /* spec: { fieldId: [APP.rules.required(), ...], ... }
           Checks a field when the user leaves it after typing in it, and
           once it has failed, re-checks as they type so the error clears
           the moment it is fixed. Tabbing through an untouched field is
           not an error; submitting reports everything. */
        attach(spec) {
            const api = {
                spec,
                validateAll: () => {
                    let firstBad = null;
                    for (const [id, checks] of Object.entries(spec)) {
                        const input = document.getElementById(id);
                        // Deliberately NOT an offsetParent visibility test: that
                        // reads null for anything inside a display:none ancestor
                        // (and in any unlaid-out context), which made validateAll
                        // skip every field and silently return true. A form with
                        // conditionally-shown fields should attach its own
                        // validator per section instead.
                        if (!input || input.disabled) continue;
                        this._tidy(input);
                        const msg = api.checkField(input, checks);
                        api.showError(input, msg);
                        if (msg && !firstBad) firstBad = input;
                    }
                    if (firstBad) {
                        firstBad.focus({preventScroll:true});
                        firstBad.scrollIntoView({block:'center', behavior:'smooth'});
                        return false;
                    }
                    return true;
                },
                checkField: this.checkField.bind(this),
                showError:  this.showError.bind(this),
                clear: () => Object.keys(spec).forEach(id => {
                    const i = document.getElementById(id);
                    if (i) { api.showError(i, null); delete i.dataset.touched; }
                }),
            };

            Object.entries(spec).forEach(([id, checks]) => {
                const input = document.getElementById(id);
                if (!input || input.dataset.vWired) return;
                input.dataset.vWired = '1';
                const check = () => api.showError(input, api.checkField(input, checks));
                if (checks.some(c => c.isRequired)) input.setAttribute('aria-required','true');
                input.addEventListener('blur', () => {
                    // Stray spaces around a name or email are never intended.
                    this._tidy(input);
                    if (input.dataset.touched) check();
                });
                input.addEventListener('input', () => {
                    input.dataset.touched = '1';
                    if (input.classList.contains('is-invalid')) check();
                });
                input.addEventListener('change', () => { input.dataset.touched = '1'; check(); });
                checks.filter(c => c.watch).forEach(c =>
                    document.getElementById(c.watch)?.addEventListener('input', () => {
                        if (input.dataset.touched && input.value !== '' || input.classList.contains('is-invalid')) check();
                    }));
            });

            return api;
        },

        // Shows or clears the message box at the top of a form.
        banner(id, msg='', ok=false) {
            const box = document.getElementById(id);
            if (!box) return;
            box.textContent = msg;
            box.className = 'alert ' + (msg ? (ok ? 'alert-success' : 'alert-danger') : 'd-none');
        },

        // Adds the parts every form shares: a show/hide button on password
        // fields and a counter on long text that has a limit.
        enhance(root=document) {
            root.querySelectorAll('input[type=password]').forEach(input => {
                if (input.closest('.pw-wrap')) return;
                const wrap = document.createElement('div');
                wrap.className = 'pw-wrap';
                input.replaceWith(wrap);
                wrap.append(input);
                wrap.insertAdjacentHTML('beforeend', '<button type="button" class="pw-toggle" data-click="togglePassword" aria-label="Show password" aria-pressed="false"><i class="bi bi-eye" aria-hidden="true"></i></button>');
            });
            // The password rules, ticked off as they are met. Same rules as
            // api/auth.php and api/users.php.
            root.querySelectorAll('input[data-pw-rules]').forEach(input => {
                const tests = [['At least 8 characters', v => v.length >= 8], ['One uppercase letter', v => /[A-Z]/.test(v)], ['One number', v => /[0-9]/.test(v)]];
                const ul = document.createElement('ul');
                ul.className = 'pw-rules';
                ul.innerHTML = tests.map(([text]) => `<li>${text}</li>`).join('');
                input.closest('.pw-wrap').after(ul);
                const show = () => tests.forEach(([,ok],i) => ul.children[i].classList.toggle('ok', ok(input.value)));
                input.addEventListener('input', show);
                input.form?.addEventListener('reset', () => setTimeout(show));
            });
            root.querySelectorAll('textarea[maxlength]:not([data-no-count])').forEach(input => {
                if (input.dataset.counted) return;
                input.dataset.counted = '1';
                const out = document.createElement('div');
                out.className = 'field-count';
                input.after(out);
                const max = input.maxLength;
                const show = () => {
                    out.textContent = `${input.value.length} / ${max}`;
                    out.classList.toggle('near', input.value.length >= max * .9);
                };
                input.addEventListener('input', show);
                input.closest('.modal')?.addEventListener('show.bs.modal', () => setTimeout(show));
                show();
            });
        }
    },

    tooltips: {
        _opts: {placement:'top', trigger:'hover focus', container:'body',
                delay:{show:350, hide:0}},

        _eligible(el) {
            if (!el.matches || !el.matches('button,a,[role="button"],label,summary')) return false;
            if (el.classList.contains('no-tip')) return false;
            if (typeof bootstrap === 'undefined' || !bootstrap.Tooltip) return false;
            if (bootstrap.Tooltip.getInstance(el)) return false;
            if (el.textContent.trim() !== '') return false;      // has a visible label already
            return !!el.querySelector('i,svg,img');              // and is genuinely an icon
        },

        _wire(el) {
            const label = (el.getAttribute('title') || el.getAttribute('aria-label') || '').trim();
            if (!label) return;
            el.setAttribute('title', label);
            // Icon-only controls announce as unnamed without this.
            if (!el.getAttribute('aria-label')) el.setAttribute('aria-label', label);
            const tip = new bootstrap.Tooltip(el, this._opts);
            // Bootstrap leaves a tooltip visible after the control is
            // clicked (most noticeable on touch, where hover never ends).
            el.addEventListener('click', () => tip.hide());
        },

        scan(root) {
            const scope = root && root.querySelectorAll ? root : document;
            if (scope.matches && this._eligible(scope)) this._wire(scope);
            scope.querySelectorAll('button,a,[role="button"],label,summary')
                 .forEach(el => { if (this._eligible(el)) this._wire(el); });
        },

        // A tooltip outlives its trigger unless explicitly disposed.
        _dispose(node) {
            if (!node.querySelectorAll) return;
            if (typeof bootstrap === 'undefined' || !bootstrap.Tooltip) return;
            const kill = el => { const t = bootstrap.Tooltip.getInstance(el); if (t) t.dispose(); };
            kill(node);
            node.querySelectorAll('[data-bs-original-title],[title]').forEach(kill);
        },

        init() {
            if (typeof bootstrap === 'undefined' || !bootstrap.Tooltip) return;
            this.scan(document);
            APP.labelTables();
            let queued = false;
            new MutationObserver(records => {
                records.forEach(r => r.removedNodes.forEach(n => this._dispose(n)));
                if (queued) return;          // coalesce bursts from innerHTML re-renders
                queued = true;
                requestAnimationFrame(() => { queued = false; this.scan(document); APP.labelTables(); });
            }).observe(document.body, {childList:true, subtree:true});
        }
    },

    statusPill(s) {
        const m={available:'pill-available',busy:'pill-busy',full:'pill-full',maintenance:'pill-maintenance',pending:'pill-pending',confirmed:'pill-confirmed',cancelled:'pill-cancelled',completed:'pill-completed'};
        return `<span class="pill ${m[s]||''}">${s.charAt(0).toUpperCase()+s.slice(1)}</span>`;
    },
    typeBadge(t) {
        const m={'AC':'type-ac','DC':'type-dc','AC/DC':'type-acdc'};
        return `<span class="pill ${m[t]||''}" >${t}</span>`;
    }
};

/* ── Shared handlers and the document listeners ───────────────
   Capture phase, because Leaflet stops some events inside its popups. */
APP.on({
    toggleTheme() { APP.toggleTheme(); },
    togglePassword() {
        const input = this.closest('.pw-wrap').querySelector('input');
        const reveal = input.type === 'password';
        input.type = reveal ? 'text' : 'password';
        this.setAttribute('aria-pressed', String(reveal));
        this.setAttribute('aria-label', reveal ? 'Hide password' : 'Show password');
        this.querySelector('i').className = reveal ? 'bi bi-eye-slash' : 'bi bi-eye';
        input.focus();
    },
    gmaps(lat, lng) { APP.gmaps(lat, lng); },
    waze(lat, lng)  { APP.waze(lat, lng); },
    reloadPage()    { location.reload(); },
    goBack()        { history.back(); },
    // Used by the dashboard, My Bookings and the booking page.
    cancelBooking(id, ref) {
        const btn = this;
        APP.confirm('Cancel booking <b>' + APP.esc(ref) + '</b>? This cannot be undone.', () => APP.withLock(btn, async () => {
            const r = await APP.put(APP.baseUrl + '/api/bookings.php', {booking_id:id, status:'cancelled'});
            if (!r.success) { APP.toast(r.message, 'error'); return; }
            APP.toast('Booking cancelled.', 'success');
            setTimeout(() => location.reload(), 900);
        }, 'Cancelling…'), 'Cancel booking', {ok:'Cancel booking', danger:true});
    }
});
['click','input','change'].forEach(type => document.addEventListener(type, e => {
    const el = e.target.closest?.('[data-' + type + ']');
    if (!el || el.disabled) return;
    if (type === 'click' && el.tagName === 'A') e.preventDefault();
    APP._run(el, el.dataset[type], e);
}, true));
document.addEventListener('submit', async e => {
    const form = e.target;
    if (!form.dataset.submit) return;
    e.preventDefault();
    // One submission at a time: a second click or Enter is ignored until
    // the first one has been answered.
    if (form.dataset.busy) return;
    form.dataset.busy = '1';
    try { await APP._run(form, form.dataset.submit, e); }
    finally { delete form.dataset.busy; }
});
APP.forms.enhance();

/* ── Confirm before signing out ───────────────────────────────
   Signing out is one mis-click away in three places (both sidebars and
   the avatar menu), and on a remembered device it also discards the
   token, so it costs more than it looks like it does.

   Delegated from document rather than bound to each link: the sidebars
   are included per-page and the dropdown is rebuilt by Bootstrap, so
   per-element binding would have to be re-run after every render. This
   catches any logout link, including ones added later. ───────────── */
document.addEventListener('click', e => {
    const link = e.target.closest('a[href*="logout.php"]');
    if (!link || typeof APP === 'undefined' || !APP.confirm) return;
    if (link.dataset.logoutConfirmed === '1') return;   // second pass, let it through
    e.preventDefault();
    APP.confirm(
        'Are you sure you want to sign out?',
        () => { link.dataset.logoutConfirmed = '1'; window.location = link.href; },
        'Sign out'
    );
});

/* ── Sidebar toggle ───────────────────────────────────────────
   Shared by the admin sidebar and the logged-in user sidebar — both
   render a single <aside class="sidebar">, so one handler covers
   either. Pages with no sidebar (login, map, public home) just hide
   the toggle button since there's nothing for it to open.

   Two different behaviors share the same hamburger button:
   - Desktop (≥992px): pins the rail collapsed to icon-only or back to
     full width. Hovering a collapsed rail still reveals it via CSS
     (see .sidebar.collapsed:hover) — the button is for a *persistent*
     choice, hover is for a quick peek. Persisted in localStorage.
   - Mobile (<992px): the sidebar is off-canvas by default; the button
     slides it in/out as an overlay with a backdrop, like before. ─── */
document.addEventListener('DOMContentLoaded', () => {
    const btn      = document.getElementById('sidebar-toggle');
    const sidebar  = document.querySelector('.sidebar');
    const backdrop = document.getElementById('sidebar-backdrop');
    const wrap     = document.querySelector('.admin-wrap, .with-sidebar');
    if (!btn) return;
    if (!sidebar) { btn.style.display = 'none'; return; }

    if (localStorage.getItem('sidebarCollapsed') === '1') {
        sidebar.classList.add('collapsed');
        wrap?.classList.add('collapsed');
    }

    const closeMobile = () => { sidebar.classList.remove('open'); backdrop.classList.remove('open'); btn.setAttribute('aria-expanded','false'); };
    const openMobile  = () => { sidebar.classList.add('open'); backdrop.classList.add('open'); btn.setAttribute('aria-expanded','true'); };

    btn.addEventListener('click', () => {
        if (window.innerWidth < 992) {
            sidebar.classList.contains('open') ? closeMobile() : openMobile();
        } else {
            const collapsed = sidebar.classList.toggle('collapsed');
            wrap?.classList.toggle('collapsed', collapsed);
            localStorage.setItem('sidebarCollapsed', collapsed ? '1' : '0');
        }
    });
    backdrop.addEventListener('click', closeMobile);
    sidebar.querySelectorAll('.sidebar-link').forEach(a => a.addEventListener('click', closeMobile));
});

