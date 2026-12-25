/* ── STARQE assistant ────────────────────────────────────────
   Thin client. It renders what api/assistant.php returns and owns no
   business logic of its own: no prices are computed here, no station is
   chosen here, and confirming a proposal posts to api/bookings.php —
   the same endpoint the booking page uses, with the same validation.
   Anything this file got wrong could at worst show a stale card; it can
   never create a booking the server would have rejected. */
(function () {
  'use strict';

  const BASE = document.querySelector('meta[name="base-url"]').content;
  const CSRF = document.querySelector('meta[name="csrf"]').content;

  const stage    = document.getElementById('ai-stage');
  const thread   = document.getElementById('ai-thread');
  const chipsRow = document.getElementById('ai-chips');
  const input    = document.getElementById('ai-input');
  const sendBtn  = document.getElementById('ai-send');
  const notice   = document.getElementById('ai-notice');

  const NOTICE_KEY = 'starqe_ai_notice_dismissed';
  let busy = false;

  /* ── Location ───────────────────────────────────────────── */
  /* Asked for on the first send rather than on page load: a permission
     prompt before the user has typed anything reads as an ambush. A
     refusal is a normal outcome — the server ranks by price instead. */
  let locCache;
  function getLocation() {
    if (locCache !== undefined) return Promise.resolve(locCache);
    if (!navigator.geolocation) { locCache = null; return Promise.resolve(null); }
    return new Promise(resolve => {
      let settled = false;
      const done = v => { if (!settled) { settled = true; locCache = v; resolve(v); } };
      navigator.geolocation.getCurrentPosition(
        p => done({ lat: p.coords.latitude, lng: p.coords.longitude }),
        () => done(null),
        { timeout: 6000, maximumAge: 300000 }
      );
      // Belt and braces: some browsers never fire either callback when a
      // prompt is dismissed rather than answered.
      setTimeout(() => done(null), 6500);
    });
  }

  /* ── Rendering ──────────────────────────────────────────── */
  /* Escape first, then apply the small amount of formatting the server
     uses. Doing it in this order means **…** can never smuggle markup —
     any < or & in a station name is already inert by the time we get
     here. */
  function fmt(text) {
    return APP.esc(text)
      .replace(/\*\*(.+?)\*\*/g, '<strong>$1</strong>')
      .replace(/\n/g, '<br>');
  }

  function toChat() {
    if (!stage.classList.contains('is-chat')) stage.classList.add('is-chat');
  }

  function bubble(cls, html) {
    const d = document.createElement('div');
    d.className = 'ai-msg ' + cls;
    d.innerHTML = html;
    thread.appendChild(d);
    scrollDown();
    return d;
  }

  function scrollDown() { thread.scrollTop = thread.scrollHeight; }

  function typing() {
    const d = document.createElement('div');
    d.className = 'ai-msg bot ai-typing';
    d.setAttribute('aria-label', 'Assistant is typing');
    d.innerHTML = '<i></i><i></i><i></i>';
    thread.appendChild(d);
    scrollDown();
    return d;
  }

  function renderCards(list) {
    const wrap = document.createElement('div');
    wrap.className = 'ai-cards';
    wrap.innerHTML = list.map(s => {
      const sub = [s.barangay, s.city].filter(Boolean).join(', ');
      const dist = s.distance === null || s.distance === undefined
        ? '' : `<div class="ai-card-dist">${(+s.distance).toFixed(1)} km</div>`;
      return `<div class="ai-card">
          <div class="ai-card-main">
            <div class="ai-card-name">${APP.esc(s.station_name)}</div>
            <div class="ai-card-sub">${APP.esc(sub)} · ${APP.esc(s.charging_type)} · ₱${(+s.price_per_kwh).toFixed(2)}/kWh · ${s.available_ports}/${s.total_ports} ports</div>
          </div>${dist}
        </div>`;
    }).join('');
    thread.appendChild(wrap);
    scrollDown();
  }

  function peso(n) { return '₱' + (+n).toLocaleString('en-PH', { minimumFractionDigits: 2, maximumFractionDigits: 2 }); }

  function prettyWhen(date, time) {
    const d = new Date(date + 'T' + time + ':00');
    if (isNaN(d)) return date + ' ' + time;
    return d.toLocaleDateString('en-PH', { month: 'short', day: 'numeric' }) + ', ' +
           d.toLocaleTimeString('en-PH', { hour: 'numeric', minute: '2-digit' });
  }

  function renderProposal(p) {
    const box = document.createElement('div');
    box.className = 'ai-proposal';
    const where = [p.place, p.distance != null ? p.distance.toFixed(1) + ' km away' : ''].filter(Boolean).join(' · ');
    box.innerHTML = `
      <div class="ai-prop-hd"><i class="bi bi-calendar-check"></i>Review before booking</div>
      <div class="ai-prop-bd">
        <div class="ai-prop-name">${APP.esc(p.station_name)}</div>
        <div class="ai-prop-addr">${APP.esc(p.address)}${where ? ' — ' + APP.esc(where) : ''}</div>
        <dl class="ai-prop-grid">
          <div><dt>When</dt><dd>${APP.esc(prettyWhen(p.booking_date, p.booking_time))}</dd></div>
          <div><dt>Duration</dt><dd>${p.duration_hours}h</dd></div>
          <div><dt>Charger</dt><dd>${APP.esc(p.charging_type)} · ${(+p.power_capacity).toFixed(1)} kW</dd></div>
          <div><dt>Rate</dt><dd>${peso(p.price_per_kwh)}/kWh</dd></div>
        </dl>
        <div class="ai-prop-total"><span>Estimated total</span><b>${peso(p.estimate)}</b></div>
        <p class="ai-prop-note">Nothing is reserved until you tap Confirm. The slot is re-checked at that point, so it can still be taken by someone else first.</p>
      </div>
      <div class="ai-prop-actions">
        <button class="btn btn-outline-secondary" data-act="cancel">Not now</button>
        <button class="btn btn-green" data-act="confirm"><i class="bi bi-check2 me-1"></i>Confirm booking</button>
      </div>`;
    thread.appendChild(box);
    scrollDown();

    box.querySelector('[data-act="cancel"]').onclick = () => {
      box.querySelector('.ai-prop-actions').remove();
      box.querySelector('.ai-prop-note').textContent = 'Cancelled — nothing was booked.';
      bubble('bot', 'No problem. Anything else?');
      setChips(['Find another station', 'My bookings']);
    };
    box.querySelector('[data-act="confirm"]').onclick = () => confirmBooking(p, box);
  }

  async function confirmBooking(p, box) {
    const btn = box.querySelector('[data-act="confirm"]');
    if (btn.disabled) return;
    btn.disabled = true;
    btn.innerHTML = '<span class="spin-sm"></span>Booking…';

    const res = await APP.post(BASE + '/api/bookings.php', {
      station_id:     p.station_id,
      booking_date:   p.booking_date,
      booking_time:   p.booking_time,
      duration_hours: p.duration_hours,
      notes:          'Booked via assistant',
      csrf:           CSRF
    });

    box.querySelector('.ai-prop-actions').remove();
    if (res.success) {
      const ref = res.data && res.data.reference_no ? res.data.reference_no : '';
      box.querySelector('.ai-prop-note').innerHTML =
        '<i class="bi bi-check-circle-fill text-success me-1"></i>Booked' + (ref ? ' — reference <b>' + APP.esc(ref) + '</b>' : '') + '.';
      bubble('bot', fmt('Done. ' + (ref ? 'Your reference is **' + ref + '**. ' : '') + 'You can see it under My Bookings.'));
      setChips(['My bookings', 'Find another station']);
    } else {
      // The server refused — most often the slot filled up between the
      // proposal and the tap. Show its reason verbatim rather than a
      // generic failure, because the reason is what tells the user what
      // to do next.
      box.querySelector('.ai-prop-note').innerHTML =
        '<i class="bi bi-exclamation-triangle-fill text-warning me-1"></i>' + APP.esc(res.message);
      bubble('bot', fmt("That did not go through: " + res.message));
      setChips(['Find another station', 'Try a different time']);
    }
    scrollDown();
  }

  function setChips(list) {
    chipsRow.innerHTML = '';
    (list || []).forEach(label => {
      const b = document.createElement('button');
      b.type = 'button';
      b.className = 'ai-chip';
      b.textContent = label;
      b.onclick = () => send(label);
      chipsRow.appendChild(b);
    });
    chipsRow.style.display = (list && list.length) ? '' : 'none';
  }

  /* ── Send ───────────────────────────────────────────────── */
  async function send(text) {
    text = (text || '').trim();
    if (!text || busy) return;
    busy = true;
    sendBtn.disabled = true;

    toChat();
    bubble('me', APP.esc(text));
    input.value = '';
    autoGrow();
    setChips([]);
    const dots = typing();

    const loc = await getLocation();
    const res = await APP.post(BASE + '/api/assistant.php', {
      message: text,
      lat: loc ? loc.lat : '',
      lng: loc ? loc.lng : '',
      csrf: CSRF
    });

    dots.remove();

    if (!res.success) {
      bubble('bot', fmt(res.message || 'Something went wrong. Try again?'));
    } else {
      const d = res.data;
      if (d.reply) bubble('bot', fmt(d.reply));
      if (d.cards && d.cards.length) renderCards(d.cards);
      if (d.proposal) renderProposal(d.proposal);
      setChips(d.chips);
    }

    busy = false;
    sendBtn.disabled = false;
    input.focus();
  }

  /* ── Composer behaviour ─────────────────────────────────── */
  function autoGrow() {
    input.style.height = 'auto';
    input.style.height = Math.min(input.scrollHeight, 160) + 'px';
  }

  input.addEventListener('input', autoGrow);
  input.addEventListener('keydown', e => {
    // Enter sends; Shift+Enter is a newline. Left alone on narrow
    // screens, where Enter should insert a line break as it does in
    // every other mobile text field.
    if (e.key === 'Enter' && !e.shiftKey && window.innerWidth > 575) {
      e.preventDefault();
      send(input.value);
    }
  });
  sendBtn.addEventListener('click', () => send(input.value));

  document.querySelectorAll('[data-ai-send]').forEach(el => {
    el.addEventListener('click', () => send(el.getAttribute('data-ai-send')));
  });

  /* ── Notice ─────────────────────────────────────────────── */
  if (notice) {
    try { if (localStorage.getItem(NOTICE_KEY) === '1') notice.style.display = 'none'; } catch (_) {}
    notice.querySelector('button').onclick = () => {
      notice.style.display = 'none';
      try { localStorage.setItem(NOTICE_KEY, '1'); } catch (_) {}
    };
  }

  autoGrow();
})();
