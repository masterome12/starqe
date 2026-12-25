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
    // For a value embedded in a single-quoted JS string literal that sits
    // inside a double-quoted onclick="..." attribute, e.g.
    // `onclick="del(${id},'${APP.escJs(name)}')"`. Two layers are needed:
    // backslash/quote-escape so the JS string literal doesn't terminate
    // early, then &/" escape so the surrounding HTML attribute doesn't
    // either (the browser decodes the latter before handing source to
    // the JS parser, so order here matters).
    escJs(v) {
        return String(v ?? '').replace(/\\/g,'\\\\').replace(/'/g,"\\'").replace(/&/g,'&amp;').replace(/"/g,'&quot;');
    },

    /* ── Toast ───────────────────────────────────────────── */
    toast(msg, type='success', ms=4000) {
        let c = document.getElementById('toast-box');
        if (!c) {
            c = document.createElement('div');
            c.id = 'toast-box';
            c.style.cssText = 'position:fixed;bottom:1.2rem;right:1.2rem;z-index:9999;display:flex;flex-direction:column;gap:.5rem';
            // Every success/error confirmation in the app surfaces here, and
            // none of it was announced — a screen-reader user got no feedback
            // that a booking saved or a save failed.
            c.setAttribute('role','status');
            c.setAttribute('aria-live','polite');
            c.setAttribute('aria-atomic','false');
            document.body.appendChild(c);
        }
        const id   = 't' + Date.now();
        const colors= {success:'#31a24c',error:'#e41e3f',warn:'#ffd60a',info:'#0d6efd'};
        const icons = {success:'bi-check-circle-fill',error:'bi-x-circle-fill',warn:'bi-exclamation-triangle-fill',info:'bi-info-circle-fill'};
        const el   = document.createElement('div');
        el.id      = id;
        el.style.cssText = 'background:#fff;border-left:4px solid '+colors[type]+';border-radius:8px;box-shadow:0 4px 16px rgba(0,0,0,.12);padding:.75rem 1rem;display:flex;align-items:center;gap:.6rem;max-width:340px;font-size:.875rem;animation:fadeIn .2s ease';
        // msg is escaped here: callers pass API messages straight through, and
        // those can contain values a user typed.
        el.innerHTML = `<i class="bi ${icons[type]||icons.info}" style="color:${colors[type]};font-size:1rem;flex-shrink:0" aria-hidden="true"></i><span style="flex:1">${this.esc(msg)}</span><button onclick="document.getElementById('${id}').remove()" aria-label="Dismiss notification" style="background:none;border:none;cursor:pointer;color:#65676b;font-size:1rem;padding:0;line-height:1">×</button>`;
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
    confirm(msg, onYes, title='Confirm') {
        const id  = 'cf' + Date.now();
        // This is the gate for every destructive action in the app, so it
        // needs an accessible name (it announced only as "dialog") and the
        // keyboard should land on the action rather than nowhere.
        // NOTE: `msg` may contain intentional markup (callers pass <b>name</b>
        // after running the name through APP.esc themselves) so it is not
        // escaped here; `title` is.
        const html= `<div class="modal fade modal-popup" id="${id}" tabindex="-1" role="dialog" aria-modal="true" aria-labelledby="${id}title"><div class="modal-dialog modal-dialog-centered modal-sm"><div class="modal-content"><div class="modal-header"><h5 class="modal-title" id="${id}title">${this.esc(title)}</h5></div><div class="modal-body"><p class="mb-0">${msg}</p></div><div class="modal-footer gap-2"><button class="btn btn-sm btn-outline-secondary" data-bs-dismiss="modal">Cancel</button><button class="btn btn-sm btn-danger" id="${id}ok">Confirm</button></div></div></div></div>`;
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
                secondaryText=null, onOk=null,
                autoClose=0, onClose=null } = opts;
        const look = {
            success: ['bi-check-circle-fill', 'var(--green-text)', 'var(--green-lite)', 'Success'],
            error:   ['bi-x-circle-fill',     'var(--red)',        '#fbe9e9',           'Something went wrong'],
            info:    ['bi-info-circle-fill',  'var(--blue-text)',  'var(--blue-lite)',  'Notice'],
        }[type] || null;
        const [icon, colour, tint, fallbackTitle] = look || ['bi-info-circle-fill','var(--blue-text)','var(--blue-lite)','Notice'];
        const heading = title || fallbackTitle;
        const id = 'dlg' + Date.now() + Math.floor(Math.random()*1000);

        document.body.insertAdjacentHTML('beforeend', `
<div class="modal fade modal-popup" id="${id}" tabindex="-1" role="dialog" aria-modal="true" aria-labelledby="${id}t">
  <div class="modal-dialog modal-dialog-centered modal-sm">
    <div class="modal-content">
      <div class="modal-body text-center" style="padding:1.6rem 1.4rem 1.1rem">
        <div style="width:54px;height:54px;border-radius:50%;background:${tint};display:flex;align-items:center;justify-content:center;margin:0 auto .9rem">
          <i class="bi ${icon}" aria-hidden="true" style="font-size:1.55rem;color:${colour}"></i>
        </div>
        <h5 class="modal-title" id="${id}t" style="font-size:1.05rem;margin-bottom:.35rem">${this.esc(heading)}</h5>
        <p class="mb-0" style="font-size:.88rem;color:var(--muted)">${this.esc(message)}</p>
      </div>
      <div class="modal-footer" style="border-top:none;justify-content:center;gap:.5rem;padding-top:0;padding-bottom:1.3rem">
        ${secondaryText ? `<button class="btn-outline-g btn" id="${id}no" style="min-width:112px">${this.esc(secondaryText)}</button>` : ''}
        <button class="btn-green btn" id="${id}ok" style="min-width:${secondaryText ? '112' : '120'}px">${this.esc(okText)}</button>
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

        // Which button closed it. A dismissal (backdrop, Escape, the ×)
        // counts as "not the primary action", so onOk only ever runs on a
        // deliberate click.
        let okChosen = false;
        document.getElementById(id+'ok').onclick = () => { okChosen = true; m.hide(); };
        const no = document.getElementById(id+'no');
        if (no) no.onclick = () => m.hide();
        el.addEventListener('shown.bs.modal', () => document.getElementById(id+'ok').focus());
        el.addEventListener('hidden.bs.modal', () => {
            el.remove();
            if (okChosen && onOk) onOk();   // before onClose, which usually navigates
            finish();
        });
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
    errorState(target, msg, retry) {
        const html = (pad) => `<div class="empty" style="padding:${pad}">`
            + `<i class="bi bi-wifi-off"></i>`
            + `<h5>Could not load this data</h5>`
            + `<p style="font-size:.82rem">${this.esc(msg || 'Please check your connection.')}</p>`
            + (retry ? `<button class="btn btn-sm btn-outline-secondary mt-2" onclick="${retry}">Retry</button>` : '')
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
    // Single source of truth for status colors. This object was previously
    // copy-pasted verbatim into map.js, index.php, admin/dashboard.php and
    // admin/stations.php (twice), so a palette change had to be made in
    // several places. Mirrors the --status-* tokens in style.css.
    statusColors: {available:'#31a24c',busy:'#f7b928',full:'#e41e3f',maintenance:'#8a8d91'},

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
        required: (label='This field') => v => v.trim() ? null : `${label} is required.`,
        email:    () => v => /^[^\s@]+@[^\s@]+\.[^\s@]{2,}$/.test(v.trim()) ? null : 'Enter a valid email address.',
        minLen:   (n,label='This') => v => v.length >= n ? null : `${label} must be at least ${n} characters.`,
        maxLen:   (n,label='This') => v => v.length <= n ? null : `${label} must be ${n} characters or fewer.`,
        upper:    () => v => /[A-Z]/.test(v) ? null : 'Include at least one uppercase letter.',
        digit:    () => v => /[0-9]/.test(v) ? null : 'Include at least one number.',
        matches:  (otherId,label='Values') => v => {
            const o = document.getElementById(otherId);
            return (o && v === o.value) ? null : `${label} do not match.`;
        },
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
        notMoreThan: (otherId,label='This',otherLabel='the total') => v => {
            const o = document.getElementById(otherId);
            if (!o || v === '' || o.value === '') return null;
            return (+v <= +o.value) ? null : `${label} cannot exceed ${otherLabel}.`;
        },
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
           Validates on blur, and once a field has failed, re-validates
           as it is typed so the error clears the moment it is fixed —
           rather than nagging on every keystroke before the user has
           had a chance to finish. */
        attach(spec, opts={}) {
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
                        const msg = api.checkField(input, checks);
                        api.showError(input, msg);
                        if (msg && !firstBad) firstBad = input;
                    }
                    if (firstBad) { firstBad.focus(); return false; }
                    return true;
                },
                checkField: this.checkField.bind(this),
                showError:  this.showError.bind(this),
                clear: () => Object.keys(spec).forEach(id => {
                    const i = document.getElementById(id);
                    if (i) api.showError(i, null);
                }),
            };

            Object.entries(spec).forEach(([id, checks]) => {
                const input = document.getElementById(id);
                if (!input || input.dataset.vWired) return;
                input.dataset.vWired = '1';
                input.addEventListener('blur', () => api.showError(input, api.checkField(input, checks)));
                input.addEventListener('input', () => {
                    if (input.classList.contains('is-invalid')) {
                        api.showError(input, api.checkField(input, checks));
                    }
                });
            });

            if (opts.form) {
                const f = typeof opts.form === 'string' ? document.getElementById(opts.form) : opts.form;
                if (f) f.addEventListener('submit', e => {
                    if (!api.validateAll()) { e.preventDefault(); e.stopPropagation(); }
                }, true);
            }
            return api;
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
            let queued = false;
            new MutationObserver(records => {
                records.forEach(r => r.removedNodes.forEach(n => this._dispose(n)));
                if (queued) return;          // coalesce bursts from innerHTML re-renders
                queued = true;
                requestAnimationFrame(() => { queued = false; this.scan(document); });
            }).observe(document.body, {childList:true, subtree:true});
        }
    },

    statusPill(s) {
        const m={available:'pill-available',busy:'pill-busy',full:'pill-full',maintenance:'pill-maintenance',pending:'pill-pending',confirmed:'pill-confirmed',cancelled:'pill-cancelled',completed:'pill-completed'};
        return `<span class="pill ${m[s]||''}">${s.charAt(0).toUpperCase()+s.slice(1)}</span>`;
    },
    typeBadge(t) {
        const m={'AC':'type-ac','DC':'type-dc','AC/DC':'type-acdc'};
        return `<span class="pill ${m[t]||''}" style="font-size:.7rem"><i class="bi bi-lightning-charge me-1"></i>${t}</span>`;
    }
};

/* ── Password reveal toggle ───────────────────────────────────
   Shared so the icon, the aria-pressed state and the label all stay in
   step; this was previously a long inline onclick duplicated per field.
   The icon swaps to a slashed eye while revealed, so its state is not
   carried by the label alone. ─────────────────────────────────────── */
function togglePw(inputId, btn) {
    const input = document.getElementById(inputId);
    if (!input) return;
    const reveal = input.type === 'password';
    input.type = reveal ? 'text' : 'password';
    btn.setAttribute('aria-pressed', reveal ? 'true' : 'false');
    btn.setAttribute('aria-label',   reveal ? 'Hide password' : 'Show password');
    const icon = btn.querySelector('i');
    if (icon) icon.className = reveal ? 'bi bi-eye-slash' : 'bi bi-eye';
    input.focus();
}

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

/* These rules used to be injected into <head> at runtime from here.
   Because the injected <style> landed after style.css in the cascade,
   its copy of .btn-green silently overrode the stylesheet's — so button
   restyles appeared to have no effect. They now live in style.css
   (see "CHARGING TYPE BADGES"), with no duplicate definition. */
