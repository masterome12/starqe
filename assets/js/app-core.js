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
            document.body.appendChild(c);
        }
        const id   = 't' + Date.now();
        const colors= {success:'#00c070',error:'#ff4444',warn:'#ffd60a',info:'#0d6efd'};
        const icons = {success:'bi-check-circle-fill',error:'bi-x-circle-fill',warn:'bi-exclamation-triangle-fill',info:'bi-info-circle-fill'};
        const el   = document.createElement('div');
        el.id      = id;
        el.style.cssText = 'background:#fff;border-left:4px solid '+colors[type]+';border-radius:8px;box-shadow:0 4px 16px rgba(0,0,0,.12);padding:.75rem 1rem;display:flex;align-items:center;gap:.6rem;max-width:340px;font-size:.875rem;animation:fadeIn .2s ease';
        el.innerHTML = `<i class="bi ${icons[type]||icons.info}" style="color:${colors[type]};font-size:1rem;flex-shrink:0"></i><span style="flex:1">${msg}</span><button onclick="document.getElementById('${id}').remove()" style="background:none;border:none;cursor:pointer;color:#999;font-size:1rem;padding:0;line-height:1">×</button>`;
        c.appendChild(el);
        if (ms > 0) setTimeout(() => el.remove(), ms);
    },

    /* ── Fetch helpers ───────────────────────────────────── */
    async get(url, params={}) {
        try {
            const qs  = new URLSearchParams(params).toString();
            const res = await fetch(qs ? url+'?'+qs : url);
            return await res.json();
        } catch(e) { return {success:false,message:'Network error'}; }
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
        const html= `<div class="modal fade" id="${id}" tabindex="-1"><div class="modal-dialog modal-dialog-centered modal-sm"><div class="modal-content"><div class="modal-header"><h5 class="modal-title">${title}</h5></div><div class="modal-body"><p class="mb-0">${msg}</p></div><div class="modal-footer gap-2"><button class="btn btn-sm btn-outline-secondary" data-bs-dismiss="modal">Cancel</button><button class="btn btn-sm btn-danger" id="${id}ok">Confirm</button></div></div></div></div>`;
        document.body.insertAdjacentHTML('beforeend', html);
        const m = new bootstrap.Modal(document.getElementById(id));
        document.getElementById(id+'ok').onclick = ()=>{ m.hide(); onYes(); };
        document.getElementById(id).addEventListener('hidden.bs.modal', ()=>document.getElementById(id).remove());
        m.show();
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
    statusPill(s) {
        const m={available:'pill-available',busy:'pill-busy',full:'pill-full',maintenance:'pill-maintenance',pending:'pill-pending',confirmed:'pill-confirmed',cancelled:'pill-cancelled',completed:'pill-completed'};
        return `<span class="pill ${m[s]||''}">${s.charAt(0).toUpperCase()+s.slice(1)}</span>`;
    },
    typeBadge(t) {
        const m={'AC':'type-ac','DC':'type-dc','AC/DC':'type-acdc'};
        return `<span class="pill ${m[t]||''}" style="font-size:.7rem"><i class="bi bi-lightning-charge me-1"></i>${t}</span>`;
    }
};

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

/* ── Global style injection for popup btn ──────────────────── */
const _s = document.createElement('style');
_s.textContent = '.btn-green{background:var(--green);color:#fff;border:none;padding:.38rem .85rem;border-radius:6px;font-weight:600;font-size:.8rem;cursor:pointer;display:inline-flex;align-items:center;gap:.3rem;transition:background .2s}.btn-green:hover{background:var(--green-dark);color:#fff}.type-ac{background:rgba(0,192,112,.12);color:#00964f}.type-dc{background:rgba(13,110,253,.12);color:#0d6efd}.type-acdc{background:rgba(255,140,0,.12);color:#e65100}@keyframes fadeIn{from{opacity:0;transform:translateY(8px)}to{opacity:1;transform:translateY(0)}}';
document.head.appendChild(_s);
