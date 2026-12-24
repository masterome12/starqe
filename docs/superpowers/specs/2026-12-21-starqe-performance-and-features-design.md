# STARQE — Performance, Integrity & Feature Enhancement

**Date:** 2026-12-21
**Status:** Draft — awaiting review
**Context:** Real deployment pending. Priorities span speed, user-facing
features, admin efficiency, and correctness/hardening. Scope deliberately
held to six enhancements plus a test harness.

---

## 1. Background

STARQE is an EV charging station locator and booking platform for the
Philippines: plain PHP 8.4 + MySQL 8.4, no framework, no build step,
served by WAMP. Roughly 5,100 lines. Front-end libraries load from CDN.

A four-role review (system analyst, software engineer, QA, project
manager) audited the working tree on 2026-12-21. The codebase is in
good shape — PDO prepared statements throughout, CSRF on mutations,
per-request session revalidation, a timing-safe login path. The findings
below are about scale, integrity under concurrency, and gaps that only
matter once real users arrive.

### Constraints

These are fixed and every design decision below respects them:

- Plain PHP + MySQL. No framework, no Composer, no npm, no build step.
- Runs on WAMP on Windows. **No daemons and no guaranteed cron** — any
  recurring work must be triggerable from inside a normal web request.
- Preserve the existing security posture rather than replacing it.
- InnoDB is available (foreign keys are already in use), so transactions
  and row locking are on the table.

---

## 2. Goals and non-goals

**Goals**

1. Remove the scaling wall that makes the map re-download the whole
   station table every three minutes.
2. Make booking correct under concurrency, and stop abandoned bookings
   from permanently consuming port capacity.
3. Close the login brute-force hole.
4. Give users a reason to come back: they learn what happened to their
   booking.
5. Cut the repetitive work on both sides — rebooking for users, bulk
   status handling for admins.
6. Establish a regression net so the above can ship safely.

**Non-goals for this pass**

- Ratings and reviews, vehicle profiles, waitlists.
- Splitting `config/config.php` (real debt, but refactoring 430 lines of
  working security-critical code buys no user-visible value right now).
- Connector types (CCS2 / CHAdeMO / Type 2). Flagged as the most
  important *functional* gap for an actual launch, but deferred — it is
  a schema + admin UI + filter UI change and would crowd out the six.

---

## 3. Enhancement 1 — DB-backed login rate limiter

**Severity: Critical.**

### Problem

`api/auth.php:10-14` stores the attempt counter in `$_SESSION`, keyed on
a hash of the client IP:

```php
$key = 'rl_' . md5(getClientIP());
if (!isset($_SESSION[$key])) $_SESSION[$key] = ['c'=>0,'t'=>time()];
```

The counter lives in the attacker's own session. Discarding the session
cookie between requests yields a fresh counter every time, so the limit
stops a confused human and nothing else. For a deployment facing the
public internet this is effectively **no** brute-force protection.

### Design

A new table, checked before the password comparison:

```sql
CREATE TABLE IF NOT EXISTS `login_attempts` (
  `id`         INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `ip_address` VARCHAR(45)  NOT NULL,
  `email`      VARCHAR(180) DEFAULT NULL,
  `attempted_at` TIMESTAMP  NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_ip_time`    (`ip_address`, `attempted_at`),
  KEY `idx_email_time` (`email`, `attempted_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
```

Two independent windows, both over the last 15 minutes:

- **Per IP:** 15 failures → locked out. Catches spraying across many
  accounts from one host.
- **Per email:** 5 failures → that account is locked. Catches a
  distributed attack on one high-value account.

Rules:

- Only **failures** are recorded. A successful login deletes that
  email's rows, so a legitimate user is never penalised for one typo
  followed by a correct entry.
- The rate-limit rejection must be returned **before** `password_verify`
  runs, and must use the same generic message as a wrong password, so it
  does not become a new account-existence oracle.
- Rows older than 24h are deleted by the lazy sweep (§4), keeping the
  table small without cron.

### Files touched

- `database/migrations/2026_12_21_enhancements.sql` — new table
- `api/auth.php` — replace the session counter

### Acceptance criteria

- 6 failed logins for one email from different sessions and cleared
  cookies → the 6th is rejected with HTTP 429.
- A correct password after 4 failures succeeds and clears the counter.
- The 429 response body is indistinguishable from a wrong-password body
  apart from the status code.

---

## 4. Enhancement 2 — Booking integrity

**Severity: High.** Two defects, one coherent fix.

### Problem A — the double-booking race

`api/bookings.php:85-92` counts overlapping bookings, compares against
`total_ports`, then INSERTs as a separate statement. Two concurrent
requests both read a count below the limit before either writes, and the
station is overbooked.

### Why the existing proposal is wrong

`database/migrations/2026_08_16_add_indexes.sql` sketches a fix: a
generated column with a UNIQUE key on
`(station_id, booking_date, booking_time)`.

**This must not be implemented as written.** A station serves
`total_ports` cars simultaneously, so several bookings at the same
timestamp are *legitimate*. That unique key would cap every station at
one booking per slot regardless of how many ports it has — turning a
concurrency bug into a far more visible functional bug. The note's own
caveat about cancelled rows is a secondary problem; the port-count flaw
is the disqualifying one.

### Design A — serialise on the station row

Wrap the check and the insert in one transaction, taking a row lock on
the parent station first:

```
BEGIN
  SELECT total_ports FROM stations WHERE station_id = ? FOR UPDATE
  -- re-run the existing overlap count, unchanged, inside the txn
  -- if overlaps >= ports  -> ROLLBACK, return the "slot full" message
  INSERT INTO bookings ...
COMMIT
```

The `FOR UPDATE` lock serialises concurrent bookings **for the same
station only** — bookings at different stations stay fully parallel. The
existing overlap SQL is correct and is reused verbatim; the fix is
purely about where it runs. This respects `total_ports` properly, needs
no schema change, and handles the cancelled-slot case for free.

`getDB()` must have `PDO::ATTR_ERRMODE => ERRMODE_EXCEPTION` (it does),
and the handler needs a `try/catch` that rolls back and rethrows so the
global exception handler still reports cleanly.

### Problem B — stale bookings hold ports forever

The overlap query counts `status IN ('pending','confirmed')`
(`api/bookings.php:87`) and nothing ever ages a booking out. A user who
books 09:00 Tuesday and never arrives blocks that port **permanently** —
the slot is consumed for all time. On a real deployment this degrades
capacity monotonically.

### Design B — lazy expiry sweep

Add `expired` to the `bookings.status` ENUM. A sweep flips any
`pending` booking whose end time (`booking_date` + `booking_time` +
`duration_hours`) is more than a grace period (default 2h, stored in
`settings`) in the past:

```sql
UPDATE bookings
   SET status = 'expired'
 WHERE status = 'pending'
   AND TIMESTAMP(booking_date, booking_time)
       + INTERVAL (duration_hours * 60 + ?) MINUTE < NOW()
```

Because there is no cron, this runs **lazily**: a `maybeSweep()` helper
in `config/config.php` checks a `last_sweep_at` column on `settings` and
does nothing unless 10+ minutes have elapsed. At most one request per
ten minutes pays the cost, and the work is a single indexed UPDATE. The
same helper prunes `login_attempts` rows older than 24h.

`confirmed` bookings are deliberately **not** swept — a confirmed
booking that went unused is a billing/no-show question for an admin to
resolve, not something to silently void.

### Files touched

- `database/migrations/2026_12_21_enhancements.sql` — ENUM value,
  `settings.last_sweep_at`, `settings.expiry_grace_hours`
- `api/bookings.php` — transaction wrapper
- `config/config.php` — `maybeSweep()`
- `admin/bookings.php`, `bookings.php`, `config.php::statusPill()` —
  render the new `expired` status

### Acceptance criteria

- Two simultaneous POSTs for the last free port at one station: exactly
  one succeeds, the other gets the "all ports booked" message. Verified
  by a concurrent test (§9).
- A station with `total_ports = 4` still accepts 4 bookings at the same
  time.
- A pending booking whose slot ended 3h ago becomes `expired` and its
  port is bookable again.
- A booking that ended 30 minutes ago is left alone (inside grace).

---

## 5. Enhancement 3 — Viewport station API + HTTP caching

**This is the single biggest speed win.**

### Problem

- `api/stations.php:57` returns every row with no `LIMIT`.
- `map.js:37` polls that endpoint every 180s, and `map.js:46` requests
  the unfiltered list, so the client re-downloads the entire station
  table forever, whether or not anything changed.
- `api/stations.php:28` ("nearby") computes `ST_Distance_Sphere` for
  **every row** and filters with `HAVING`. `HAVING` runs after the scan,
  so the existing spatial index on `geo_point` is never consulted.
- `api/stations.php:53,59` tags favourites with `in_array()` inside the
  row loop — O(n·m).
- `api/stations.php:35` filters `city LIKE '%x%'`; the leading wildcard
  defeats `idx_city`.

### Design

**Bounding-box parameter (opt-in).** Following the precedent already set
by pagination at `stations.php:47`, bbox is opt-in so existing callers
(`index.php`, admin pages) keep receiving the flat array they expect.
When `bbox=minLng,minLat,maxLng,maxLat` is present:

```sql
WHERE MBRContains(
        ST_SRID(ST_MakeEnvelope(POINT(?,?), POINT(?,?)), 4326),
        geo_point)
```

`MBRContains` against the existing SPATIAL index is an index range scan
rather than a table scan.

> **Axis-order gotcha.** For SRID 4326 MySQL treats the first coordinate
> as *latitude* unless told otherwise, while the existing `nearby` query
> at `stations.php:28` binds `[$lng, $lat]`. Whatever convention that
> query actually relies on in practice is the one the bbox query must
> match — getting this backwards returns zero rows silently rather than
> erroring. The implementation step must verify against real data before
> the query is considered done, not assume.

`map.js` sends the current
`map.getBounds()`, padded ~20% so a small pan doesn't immediately
refetch, and refetches on `moveend` (debounced via the existing
`APP.debounce`, already available at `app-core.js:144`).

**Fix `nearby` to prefilter.** Keep the precise `ST_Distance_Sphere`
ordering, but add an `MBRContains` envelope of the search radius in the
`WHERE` so the index narrows the candidate set before any trigonometry.
Same results, index-backed.

**ETag / 304.** Build a weak validator from a cheap aggregate over the
same filter — `MAX(updated_at)` and `COUNT(*)` — hashed with the
normalised query parameters:

```php
$etag = 'W/"' . md5($maxUpdated . '|' . $count . '|' . $paramSig) . '"';
if (($_SERVER['HTTP_IF_NONE_MATCH'] ?? '') === $etag) {
    http_response_code(304);
    exit;
}
header('ETag: ' . $etag);
header('Cache-Control: private, max-age=0, must-revalidate');
```

In the steady state the 3-minute poll becomes a 304 with an empty body
instead of a full payload. `fetch()` handles this transparently, but
`APP.get()` must be taught to return a sentinel on 304 so `map.js` can
skip re-rendering entirely — which also removes the current wasted
re-render of unchanged markers.

**O(n) favourites.** `$favSet = array_flip($favIds);` then
`isset($favSet[$row['station_id']])`.

**Trailing-wildcard city match.** `city LIKE 'x%'` uses `idx_city`.
Free-text search keeps the leading wildcard on the `q` parameter only,
where it is genuinely needed.

### Files touched

- `api/stations.php` — bbox, nearby prefilter, ETag, array_flip, LIKE
- `assets/js/map.js` — send bbox, refetch on `moveend`, honour 304
- `assets/js/app-core.js` — `APP.get` surfaces 304
- `database/migrations/2026_12_21_enhancements.sql` — index on
  `stations(city)` confirmed, composite where needed

### Acceptance criteria

- With the map over Metro Manila, the response contains only stations
  within the padded viewport, not all 40+.
- A second identical poll with no data change returns **304** with an
  empty body.
- Editing a station's status invalidates the ETag and the next poll
  returns 200 with fresh data.
- `EXPLAIN` on the bbox query shows a spatial index range scan, not
  `ALL`.
- `index.php` and admin pages are byte-for-byte unaffected.

---

## 6. Enhancement 4 — Notifications

### Problem

There is no notification mechanism anywhere in the codebase — the only
`notification` string in the repo is an ARIA attribute. A user books,
receives one toast, and then never hears anything again. When an admin
confirms, cancels, or completes their booking, they find out by
remembering to check.

### Design

```sql
CREATE TABLE IF NOT EXISTS `notifications` (
  `notification_id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `user_id`    INT UNSIGNED NOT NULL,
  `type`       ENUM('booking','station','system') NOT NULL DEFAULT 'system',
  `title`      VARCHAR(160) NOT NULL,
  `body`       VARCHAR(500) DEFAULT NULL,
  `link`       VARCHAR(255) DEFAULT NULL,
  `read_at`    TIMESTAMP NULL DEFAULT NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`notification_id`),
  KEY `idx_user_unread` (`user_id`, `read_at`, `created_at`),
  CONSTRAINT `fk_notif_user` FOREIGN KEY (`user_id`)
    REFERENCES `users`(`user_id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
```

A `notify(int $userId, string $type, string $title, ?string $body, ?string $link)`
helper in `config/config.php`, called from the points where state
already changes:

- `api/bookings.php` PUT → booking confirmed / cancelled / completed
- the expiry sweep (§4) → "your booking expired"
- `api/stations.php` PUT → when a station goes to `maintenance`, notify
  every user who has it favourited (bounded, indexed query)

**UI.** A bell in the navbar, inserted before the existing avatar
dropdown at `includes/header.php:50`, rendered only for logged-in
non-guest users. Unread count fetched on page load; dropdown lists the
10 most recent; clicking one marks it read and follows `link`. A "mark
all read" action. New `api/notifications.php` with `GET` (list +
unread count), `PUT` (mark read / mark all read) — CSRF enforced on the
mutation, ownership checked on every row.

Polling reuses the same ETag discipline as §5 rather than adding a
second always-on poll: the unread count is cheap and conditional.

### Acceptance criteria

- Admin confirms a booking → that user's bell shows 1 unread with a
  working link to the booking.
- A user cannot read or mark read another user's notification (403).
- Marking all read zeroes the badge without a page reload.
- Guests never see the bell.

---

## 7. Enhancement 5 — One-tap rebooking

### Problem

Every booking starts from zero: find the station, open it, pick date,
time, duration, submit. For a commuter charging at the same station
several times a week this is pure repetition, and it is the most
frequent action in the product.

### Design

A **"Book again"** control on each row in `bookings.php` and on the
dashboard's recent-bookings list. It links to
`booking.php?station_id=…&rebook=<booking_id>`, and `booking.php`
prefills duration and notes from that booking, with the date defaulting
to **today** (or the next day still inside the booking window) and the
time defaulting to the same time-of-day.

Crucially the prefilled form is still a normal booking submission — it
goes through the identical validation and the §4 transaction. Nothing
about the integrity path is bypassed. The rebook parameter is a UI
convenience only, and ownership is verified before prefilling (a user
may only rebook from their own booking).

An optional second step, if it stays cheap: remember the user's last
duration in `localStorage` so a fresh booking also starts from a sane
default.

### Acceptance criteria

- "Book again" on a past booking opens a form with station, duration and
  notes already filled.
- Passing another user's `booking_id` prefills nothing (and does not
  leak that booking's details).
- A rebooked slot that is full is rejected by the same overlap check.

---

## 8. Enhancement 6 — Admin bulk actions + auto-confirm

### Problem

`admin/bookings.php:64` exposes one status button per row. Confirming
twenty bookings is twenty clicks and twenty round-trips. Nothing
transitions automatically, so an admin is a required participant in
every single booking's lifecycle.

### Design

**Bulk actions.** A checkbox per row plus a header select-all, and a
toolbar offering Confirm / Cancel / Complete on the selection. One
`PUT` to `api/bookings.php` carrying `booking_ids[]` and a target
status, applied inside a transaction, returning per-row results so a
partial failure is reported honestly rather than silently swallowed.
The existing per-row validation (legal transitions, admin-only
transitions) is applied to each row unchanged — bulk is a loop over the
same rules, not a bypass. Capped at 100 rows per request.

**Auto-confirm.** A new boolean in `settings`, off by default. When on,
a booking that passes validation is created directly as `confirmed`
rather than `pending`, and the user is notified (§6). This removes the
admin from the happy path entirely while leaving them in control of
cancellations and exceptions. Surfaced in `admin/settings.php` with
copy explaining the trade-off.

### Acceptance criteria

- Selecting 10 pending bookings and choosing Confirm issues one request
  and updates all 10.
- A selection mixing valid and invalid transitions reports exactly which
  rows failed and why; valid ones still apply.
- A non-admin calling the bulk endpoint gets 403.
- With auto-confirm on, a new booking is created `confirmed` and the
  user receives a notification.

---

## 9. Cross-cutting — test harness

Shipping the above into a real deployment without a regression net is
not defensible. There is currently no test suite.

`tools/check.sh` already exists in the working tree (untracked) and
performs static checks: PHP lint, inline-JS syntax, unescaped
interpolation, `clean()`-into-SQL, label/`for` pairing. That work is
complementary and should be kept — this adds **behavioural** tests
alongside it.

### Design

A dependency-free PHP harness, run with the WAMP CLI binary:

```
tools/tests/run.php          # runner: discovers and executes test files
tools/tests/lib.php          # assert helpers, HTTP client over cURL
tools/tests/test_booking.php
tools/tests/test_auth.php
tools/tests/test_stations.php
```

Run via:

```
C:\wamp64\bin\php\php8.4.15\php.exe tools/tests/run.php
```

No Composer, no PHPUnit. Assertions are plain functions; the runner
reports pass/fail counts and exits non-zero on failure so `check.sh` can
call it.

Tests hit the **live local app over HTTP** (logging in the same way this
session verified the app), because the value is in the request path —
session handling, CSRF, role gates — not in isolated units. They run
against a dedicated `starqe_test_db` seeded from
`database/starqe_db.sql`, selected by an env var so a test run can never
touch development data.

### Highest-value cases, in order

1. **Booking overlap + concurrency** — the §4 fix. Includes firing
   parallel requests at the last free port and asserting exactly one
   wins.
2. **Auth and role gates** — anonymous, guest, user, admin against every
   `api/*.php` method; ownership checks (user A cannot read user B's
   booking or notification).
3. **CSRF enforcement** — every mutating endpoint rejects a missing and
   a wrong token.
4. **Validation boundaries** — past dates, dates beyond
   `booking_advance_days`, `duration` at 0 / 1 / max / max+1, malformed
   times, lat/lng limits, over-long strings.
5. **Rate limiter** — §3, including that a success clears the counter.

### Acceptance criteria

- `run.php` exits 0 on a clean tree and non-zero when any assertion
  fails.
- The concurrency test reliably reproduces the double-booking race
  against the *unfixed* code and passes against the fixed code.
- No test writes to the development database.

---

## 10. Migration strategy

One new migration, `database/migrations/2026_12_21_enhancements.sql`,
following the existing additive convention and runnable in filename
order after the two existing migrations:

1. `login_attempts` table (§3)
2. `bookings.status` ENUM gains `expired` (§4)
3. `settings` gains `last_sweep_at`, `expiry_grace_hours`,
   `auto_confirm_bookings` (§4, §8)
4. `notifications` table (§6)
5. Index review for the bbox and sweep queries (§5, §4)

Every statement is additive. No column is dropped and no existing row is
rewritten, so the migration is safe to apply to a populated database and
the previous code keeps running against the new schema until the new
code is deployed.

---

## 11. Risks

| Risk | Mitigation |
|---|---|
| `FOR UPDATE` introduces lock contention or deadlocks | Lock is on one station row, taken in a consistent order, held for microseconds. Load-test the concurrency case in §9. |
| Viewport fetching changes the station list's meaning (in-view only) | Intended for the map, but confirm with the user; keep a "show all" affordance if the list is expected to be global. |
| ETag computed from `MAX(updated_at)` misses deletions | `COUNT(*)` is included in the hash specifically to catch deletes. |
| Lazy sweep adds latency to an unlucky request | One indexed UPDATE, at most once per 10 minutes. Measure; move behind a manually-run script if it ever shows. |
| Notification fan-out on station maintenance | Bounded by the favourites index; cap per-event fan-out and log if exceeded. |
| Scope creep across six items | Each is independently shippable and independently revertable; land them in the order listed. |

---

## 12. Out of scope (recorded for later)

- **Connector types (CCS2 / CHAdeMO / Type 2)** — the most important
  functional gap for a real Philippine launch. A driver cannot
  physically use an incompatible port, and `charging_type` only models
  AC/DC. Should be the next pass.
- Ratings and reviews; vehicle profiles; station waitlist.
- Splitting `config/config.php` (430 lines, mixed responsibilities).
- Public `api/stations.php` GET has no auth gate — intentional for the
  map, but worth revisiting alongside per-IP throttling once bbox
  limits payload size.
