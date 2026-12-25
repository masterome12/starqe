/* ── STARQE assistant ────────────────────────────────────────
   Thin client. It renders what api/assistant.php returns and owns no
   business logic of its own: no prices are computed here, no station is
   chosen here, and confirming a proposal posts to api/bookings.php —
   the same endpoint the booking page uses, with the same validation.
   Anything this file got wrong could at worst show a stale card; it can
   never create a booking the server would have rejected. */
(function () {
  'use strict';

  // APP.post() appends the CSRF token from the meta tag itself, so no
  // call below passes one explicitly.
  const BASE = document.querySelector('meta[name="base-url"]').content;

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

  /* Every result is a real <button> or <a> rather than a div with a click
     handler: that is what makes it reachable by Tab, operable by Enter and
     Space, and announced as actionable by a screen reader. */
  function renderCards(list) {
    const wrap = document.createElement('div');
    wrap.className = 'ai-cards';
    list.forEach(s => {
      const sub  = [s.barangay, s.city].filter(Boolean).join(', ');
      // A report row carries its own figure ("3 bookings"); a search
      // result carries a distance. Only one is ever meaningful.
      const end = s.metric
        ? `<span class="ai-card-dist">${APP.esc(s.metric)}</span>`
        : (s.distance === null || s.distance === undefined)
          ? '' : `<span class="ai-card-dist">${(+s.distance).toFixed(1)} km</span>`;
      const b = document.createElement('button');
      b.type = 'button';
      b.className = 'ai-card';
      b.setAttribute('aria-label', 'Book ' + s.station_name);
      b.innerHTML = `
        <span class="ai-card-main">
          <span class="ai-card-name">${APP.esc(s.station_name)}</span>
          <span class="ai-card-sub">${APP.esc(sub)} · ${APP.esc(s.charging_type)} ${+s.power_capacity} kW · ₱${(+s.price_per_kwh).toFixed(2)}/kWh · ${s.available_ports}/${s.total_ports} ports</span>
        </span>
        <span class="ai-card-end">${end}<i class="bi bi-chevron-right ai-card-go" aria-hidden="true"></i></span>`;
      b.onclick = () => bookStation(s);
      wrap.appendChild(b);
    });
    thread.appendChild(wrap);
    scrollDown();
  }

  /* Tapping a station asks the server to build a proposal for that exact
     row. Only the id is sent — never the name, price or distance off the
     card — so a stale card cannot talk the server into the wrong booking
     or an out-of-date price. */
  async function bookStation(s) {
    if (busy) return;
    busy = true; sendBtn.disabled = true;
    toChat();
    bubble('me', APP.esc('Book ' + s.station_name));
    setChips([]);
    const dots = typing();

    const res = await APP.post(BASE + '/api/assistant.php', {
      action: 'book_station',
      station_id: s.station_id,
      when: (searchContext && searchContext.when) || ''
    });
    dots.remove();

    if (!res.success) {
      bubble('bot', fmt(res.message || 'That did not work. Try another station?'));
      setChips(['Find the nearest station']);
    } else {
      if (res.data.reply) bubble('bot', fmt(res.data.reply));
      if (res.data.proposal) renderProposal(res.data.proposal);
      setChips(res.data.chips);
    }
    busy = false; sendBtn.disabled = false;
  }

  /* Bookings link to their own page rather than acting in place. Opening
     a record is a navigation, so it is an <a> with a real href — middle
     click and "open in new tab" keep working. */
  function renderBookings(list) {
    const wrap = document.createElement('div');
    wrap.className = 'ai-cards';
    list.forEach(b => {
      const a = document.createElement('a');
      a.className = 'ai-card';
      a.href = BASE + '/booking.php?ref=' + encodeURIComponent(b.reference_no);
      a.innerHTML = `
        <span class="ai-card-main">
          <span class="ai-card-name">${APP.esc(b.station_name)}</span>
          <span class="ai-card-sub">${APP.esc(prettyWhen(b.booking_date, b.booking_time.slice(0, 5)))} · ${b.duration_hours}h · ${peso(b.total_amount)}</span>
        </span>
        <span class="ai-card-end">
          <span class="ai-badge ai-badge-${APP.esc(b.status)}">${APP.esc(b.status)}</span>
          <i class="bi bi-chevron-right ai-card-go" aria-hidden="true"></i>
        </span>`;
      wrap.appendChild(a);
    });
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
      notes:          'Booked via assistant'
    });

    box.querySelector('.ai-prop-actions').remove();
    if (res.success) {
      const ref = res.data && res.data.reference_no ? res.data.reference_no : '';
      box.querySelector('.ai-prop-note').innerHTML =
        '<i class="bi bi-check-circle text-success me-1"></i>Request sent' + (ref ? ' — reference <b>' + APP.esc(ref) + '</b>' : '') + '.';
      bubble('bot', fmt('Your booking request is in and waiting for approval. ' + (ref ? 'Your reference is **' + ref + '**. ' : '') + 'You can follow it under My Bookings.'));
      setChips(['My bookings', 'Find another station']);
    } else {
      // The server refused — most often the slot filled up between the
      // proposal and the tap. Show its reason verbatim rather than a
      // generic failure, because the reason is what tells the user what
      // to do next.
      box.querySelector('.ai-prop-note').innerHTML =
        '<i class="bi bi-exclamation-triangle-fill text-warning me-1"></i>' + APP.esc(res.message);
      bubble('bot', fmt("That did not go through: " + res.message));
      setChips([
        { label: 'Choose another time', action: 'navigate', url: BASE + '/booking.php?station_id=' + p.station_id },
        'Find another station'
      ]);
    }
    scrollDown();
  }

  /* A chip is either a plain string, which is sent as if typed, or an
     object {label, action}, which dispatches that action directly.

     The distinction matters: a text chip re-enters the intent matcher,
     which has no memory of the turn before it. "Show more stations" as
     text therefore re-ran the original search and returned the same rows
     every time. An action chip carries the context instead. */
  function setChips(list) {
    chipsRow.innerHTML = '';
    (list || []).forEach(c => {
      const b = document.createElement('button');
      b.type = 'button';
      b.className = 'ai-chip';
      b.textContent = typeof c === 'string' ? c : c.label;
      b.onclick = (typeof c === 'string') ? () => send(c) : () => runAction(c);
      chipsRow.appendChild(b);
    });
    chipsRow.style.display = (list && list.length) ? '' : 'none';
  }

  /* Search context from the last station answer: which filters were in
     force and how many rows have been shown. Held here rather than on the
     server so the conversation stays stateless between requests. */
  let searchContext = null;

  async function runAction(chip) {
    const action = chip && chip.action;

    // A chip that opens a page. The URL is checked against our own base
    // rather than followed blindly — a chip is server-supplied, and
    // "navigate wherever this string says" is not a capability this
    // widget needs to hand out.
    if (action === 'navigate') {
      const url = String(chip.url || '');
      if (url.indexOf(BASE) === 0) window.location = url;
      return;
    }

    // A chip whose label is shorter than the question it asks.
    if (action === 'ask') { send(chip.text); return; }

    if (action !== 'more_stations' || busy) return;
    busy = true; sendBtn.disabled = true;
    toChat();
    setChips([]);
    const dots = typing();

    const ctx = searchContext || { filters: {}, offset: 0 };
    const loc = await getLocation();
    const res = await APP.post(BASE + '/api/assistant.php', Object.assign({
      action: 'more_stations',
      offset: ctx.offset || 0,
      lat: loc ? loc.lat : '',
      lng: loc ? loc.lng : ''
    }, ctx.filters || {}));

    dots.remove();
    if (!res.success) {
      bubble('bot', fmt(res.message || 'Could not load more stations.'));
    } else {
      if (res.data.reply) bubble('bot', fmt(res.data.reply));
      if (res.data.cards && res.data.cards.length) renderCards(res.data.cards);
      searchContext = res.data.context || null;
      setChips(res.data.chips);
    }
    busy = false; sendBtn.disabled = false;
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
      prev: searchContext ? JSON.stringify(searchContext) : '',
      lat: loc ? loc.lat : '',
      lng: loc ? loc.lng : ''
    });

    dots.remove();

    if (!res.success) {
      bubble('bot', fmt(res.message || 'Something went wrong. Try again?'));
    } else {
      const d = res.data;
      if (d.reply) bubble('bot', fmt(d.reply));
      if (d.cards && d.cards.length) renderCards(d.cards);
      if (d.bookings && d.bookings.length) renderBookings(d.bookings);
      if (d.proposal) renderProposal(d.proposal);
      // Replaced on a new search, cleared when the answer was not one, so
      // "show more" can never page through a list that is no longer on
      // screen.
      searchContext = d.context || null;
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
