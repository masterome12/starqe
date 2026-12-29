<?php
/** Unit checks of the PHP helpers. Run by tools/qa/run.mjs inside the test copy; prints JSON. */
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
$copy = $argv[1] ?? '';
require $copy . '/config/config.php';
if (DB_NAME !== 'starqe_qa') { fwrite(STDERR, "Refusing to run outside the test copy.\n"); exit(1); }

$out = [];
function t(string $id, string $area, string $title, string $input, string $expected, callable $fn): void {
    global $out;
    try { $got = $fn(); $ok = $got === true; $seen = $ok ? 'As expected.' : 'Got ' . json_encode($got, JSON_UNESCAPED_UNICODE); }
    catch (Throwable $e) { $ok = false; $seen = get_class($e) . ': ' . $e->getMessage(); }
    $out[] = ['id' => $id, 'area' => $area, 'title' => $title, 'steps' => [$input], 'expected' => $expected, 'status' => $ok ? 'pass' : 'fail', 'actual' => $seen];
}
// true, or what came back instead
$is = fn($got, $want) => $got === $want ? true : $got;

t('UT-001', 'Text handling', 'clean() escapes HTML', 'clean("  <b>O\'Brien</b> ")', 'Tags and quotes become entities; outer spaces are removed.', fn() => $is(clean("  <b>O'Brien</b> "), '&lt;b&gt;O&apos;Brien&lt;/b&gt;'));
t('UT-002', 'Text handling', 'sanitize() keeps text but drops control characters', 'sanitize("Caf\u{e9}\x00\x07 ")', '"Café", not HTML-escaped.', fn() => $is(sanitize("Caf\u{e9}\x00\x07 "), "Caf\u{e9}"));
t('UT-003', 'Text handling', 'sanitize() accepts null', 'sanitize(null)', 'Empty text, no error.', fn() => $is(sanitize(null), ''));
t('UT-004', 'Text handling', 'validEmail() accepts real addresses only', 'a@b.co, "abc", "a@b", ""', 'Only the first is valid.', fn() => $is(array_map('validEmail', ['a@b.co', 'abc', 'a@b', '']), [true, false, false, false]));
t('UT-005', 'Text handling', 'csvSafe() defuses spreadsheet formulas', '=1+1, +1, -1, @x, plain', 'The first four get a leading tab; plain text is unchanged.', fn() => $is(array_map('csvSafe', ['=1+1', '+1', '-1', '@x', 'plain']), ["\t=1+1", "\t+1", "\t-1", "\t@x", 'plain']));
t('UT-006', 'Text handling', 'dataArgs() is safe inside an attribute', "dataArgs(5, \"Robinson's \\\"A\\\"\")", 'No raw quote; decodes back to the same values.', function () { $a = dataArgs(5, "Robinson's \"A\""); return !preg_match('/["\']/', $a) && json_decode(html_entity_decode($a, ENT_QUOTES)) === [5, "Robinson's \"A\""] ?: $a; });
t('UT-007', 'Text handling', 'statusPill() escapes unknown values', 'statusPill("<script>")', 'No script tag in the output.', fn() => !str_contains(statusPill('<script>'), '<script>'));

t('UT-010', 'Numbers and time', 'money() formats pesos', 'money(1234.5)', '₱1,234.50', fn() => $is(money(1234.5), '₱1,234.50'));
t('UT-011', 'Numbers and time', 'humanDuration() uses plain units', '1, 45, 61, 600 seconds', '1 second, 45 seconds, 2 minutes, 10 minutes', fn() => $is(array_map('humanDuration', [1, 45, 61, 600]), ['1 second', '45 seconds', '2 minutes', '10 minutes']));
t('UT-012', 'Numbers and time', 'timeAgo() picks the right unit', '5 min, 3 h and 2 days ago', '5m ago, 3h ago, 2d ago', fn() => $is(array_map(fn($s) => timeAgo(date('Y-m-d H:i:s', time() - $s)), [300, 10800, 172800]), ['5m ago', '3h ago', '2d ago']));
t('UT-013', 'Numbers and time', 'validLatLng() enforces the limits', '(90,180), (90.1,0), (0,-180.1)', 'Valid, invalid, invalid.', fn() => $is([validLatLng(90, 180), validLatLng(90.1, 0), validLatLng(0, -180.1)], [true, false, false]));
t('UT-014', 'Numbers and time', 'genRef() makes unique references', '5,000 references', 'All unique, each STQ- plus 8 letters or digits.', function () { $r = []; for ($i = 0; $i < 5000; $i++) $r[] = genRef(); return count(array_unique($r)) === 5000 && !array_filter($r, fn($x) => !preg_match('/^STQ-[0-9A-F]{8}$/', $x)); });
t('UT-015', 'Numbers and time', 'diffFields() lists real changes only', 'price "12.00" to 12 and name A to B', 'Only the name is listed.', fn() => $is(diffFields(['price' => '12.00', 'name' => 'A'], ['price' => 12, 'name' => 'B']), ['name' => ['before' => 'A', 'after' => 'B']]));
t('UT-016', 'Files', 'extFromMime() allows images only', 'image/png, image/svg+xml, text/x-php', 'png, refused, refused', fn() => $is(array_map('extFromMime', ['image/png', 'image/svg+xml', 'text/x-php']), ['png', null, null]));

// ── Booking slots ─────────────────────────────────────────
$uid = (int)dbOne("SELECT user_id FROM users WHERE email='juan@example.com'")['user_id'];
dbQuery("INSERT INTO stations (station_name,address,city,latitude,longitude,total_ports,available_ports) VALUES ('UT slots','x','Pasig',14.5,121,2,2)");
$sid  = dbLastId();
$date = date('Y-m-d', strtotime('+3 days'));
$next = date('Y-m-d', strtotime('+4 days'));
$n = 0;
$book = function (string $d, string $t, int $h, string $st = 'pending') use ($uid, $sid, &$n) {
    dbQuery('INSERT INTO bookings (user_id,station_id,booking_date,booking_time,duration_hours,total_amount,status,reference_no) VALUES (?,?,?,?,?,1,?,?)', [$uid, $sid, $d, $t, $h, $st, 'UT-' . ++$n]);
    return dbLastId();
};
$free  = fn(string $d, string $t, int $h, int $ports, int $skip = 0) => slotHasFreePort($sid, $ports, new DateTime("$d $t"), $h, $skip);
$reset = fn() => dbQuery('DELETE FROM bookings WHERE station_id=?', [$sid]);
t('UT-020', 'Booking slots', 'An empty station is free', '1 port, no bookings', 'Free', fn() => $free($date, '10:00', 1, 1));
t('UT-021', 'Booking slots', 'An overlapping booking takes the only port', '10:00–12:00 booked, ask for 11:00–12:00 with 1 port', 'Not free', function () use ($book, $free, $date) { $book($date, '10:00', 2); return !$free($date, '11:00', 1, 1); });
t('UT-022', 'Booking slots', 'Back-to-back bookings do not clash', '10:00–12:00 booked, ask for 12:00 and for 09:00–10:00', 'Both free', fn() => $free($date, '12:00', 1, 1) && $free($date, '09:00', 1, 1));
t('UT-023', 'Booking slots', 'A second port can be used at the same time', 'Same slot, 2 ports', 'Free', fn() => $free($date, '11:00', 1, 2));
t('UT-024', 'Booking slots', 'Bookings one after another share a port', '10–12 and 12–14 booked, ask for 10–14 with 2 ports', 'Free, because only one port is in use at a time', function () use ($book, $free, $date) { $book($date, '12:00', 2); return $free($date, '10:00', 4, 2); });
t('UT-025', 'Booking slots', 'A booking past midnight blocks the next day', '23:00 for 3 h booked, ask for 01:00 next day, 1 port', 'Not free', function () use ($book, $free, $date, $next, $reset) { $reset(); $book($date, '23:00', 3); return !$free($next, '01:00', 1, 1) && $free($next, '02:00', 1, 1); });
t('UT-026', 'Booking slots', 'Cancelled and completed bookings hold no port', 'Both states in the slot, 1 port', 'Free', function () use ($book, $free, $date, $reset) { $reset(); $book($date, '10:00', 1, 'cancelled'); $book($date, '10:00', 1, 'completed'); return $free($date, '10:00', 1, 1); });
t('UT-027', 'Booking slots', 'A booking does not clash with itself', 'Check a slot while ignoring its own booking', 'Free', function () use ($book, $free, $date, $reset) { $reset(); $id = $book($date, '10:00', 1); return $free($date, '10:00', 1, 1, $id); });
t('UT-028', 'Booking slots', 'canCancel() allows only upcoming active bookings', 'Future pending, future completed, past confirmed', 'Yes, no, no', fn() => $is([canCancel(['status' => 'pending', 'booking_date' => $date, 'booking_time' => '10:00']), canCancel(['status' => 'completed', 'booking_date' => $date, 'booking_time' => '10:00']), canCancel(['status' => 'confirmed', 'booking_date' => '2020-01-01', 'booking_time' => '10:00'])], [true, false, false]));
t('UT-029', 'Booking slots', 'Ended bookings are retired', 'One confirmed and one pending booking from yesterday, one from the future', 'Completed, cancelled, unchanged', function () use ($book, $date, $reset, $is) {
    $reset(); $y = date('Y-m-d', strtotime('-1 day'));
    $a = $book($y, '10:00', 1, 'confirmed'); $b = $book($y, '10:00', 1); $c = $book($date, '10:00', 1);
    dbQuery('UPDATE settings SET last_sweep_at=NULL'); sweepStaleBookings();
    return $is(array_map(fn($id) => dbOne('SELECT status FROM bookings WHERE booking_id=?', [$id])['status'], [$a, $b, $c]), ['completed', 'cancelled', 'pending']);
});
$reset(); dbQuery('DELETE FROM stations WHERE station_id=?', [$sid]);

// ── Sign-in protection ────────────────────────────────────
$mail = 'Unit.Lock@qa.test';
t('UT-030', 'Sign-in protection', 'Six failures do not lock', '6 failures', 'Not locked, 1 attempt left', function () use ($mail, $is) { for ($i = 0; $i < 6; $i++) $f = recordLoginFailure($mail); return $is([$f['locked'], $f['remaining']], [false, 1]); });
t('UT-031', 'Sign-in protection', 'The seventh failure locks for 10 minutes', '1 more failure', 'Locked, 600 seconds', function () use ($mail, $is) { $f = recordLoginFailure($mail); return $is([$f['locked'], $f['seconds'], loginLockState($mail)['locked']], [true, 600, true]); });
t('UT-032', 'Sign-in protection', 'The lock ignores capitals and spaces', 'The same address typed as " unit.lock@QA.test "', 'Still locked', fn() => loginLockState(' unit.lock@QA.test ')['locked']);
t('UT-033', 'Sign-in protection', 'A lock that has ended starts from zero', 'Lock end moved to the past', 'Not locked, 0 attempts', function () use ($mail, $is) { dbQuery('UPDATE login_attempts SET locked_until=? WHERE email_hash=?', [date('Y-m-d H:i:s', time() - 5), loginKey($mail)]); $s = loginLockState($mail); return $is([$s['locked'], $s['attempts']], [false, 0]); });
t('UT-034', 'Sign-in protection', 'The form token must match', 'Right, wrong and empty token', 'Accepted, refused, refused', fn() => $is([verifyCsrf(csrf()), verifyCsrf('x'), verifyCsrf('')], [true, false, false]));
clearLoginFailures($mail);

t('UT-040', 'Areas', 'A barangay is matched whatever its capitals', '"pasig" / "KAPITOLYO"', 'Same id as Pasig / Kapitolyo', fn() => resolveBarangayId('pasig', 'KAPITOLYO') === resolveBarangayId('Pasig', 'Kapitolyo') && resolveBarangayId('Pasig', 'Kapitolyo') !== null);
t('UT-041', 'Areas', 'An unknown barangay is not guessed', '"Pasig" / "Nowhere"', 'No id', fn() => resolveBarangayId('Pasig', 'Nowhere') === null);
echo json_encode($out, JSON_UNESCAPED_UNICODE);
