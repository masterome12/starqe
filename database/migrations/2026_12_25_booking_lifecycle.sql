-- --------------------------------------------------------
-- Retire bookings once their slot has passed
-- --------------------------------------------------------
-- Nothing ever moved a booking out of 'pending' or 'confirmed'. Those two
-- statuses mean "still active", so a booking stayed active forever and
-- every query that asked for upcoming bookings answered with the past.
-- At the time of writing, four of the six active bookings had already
-- ended — the assistant was telling one user they had "2 upcoming
-- bookings" when both were months behind them.
--
-- What this does and does not fix, stated plainly, because the
-- distinction matters:
--
--   FIXES   past bookings presenting as upcoming, on the dashboard, in
--           My Bookings and in the assistant.
--
--   FIXES   a user being offered Cancel on a booking from last May.
--
--   DOES NOT make revenue more accurate. Revenue sums 'confirmed' plus
--           'completed', so a confirmed booking that becomes completed
--           contributes exactly the same amount as before. The figure
--           only becomes true when a session is confirmed to have
--           happened, and nothing in this system talks to the charger —
--           there is no telemetry to confirm it with. Treat booked
--           revenue as booked, not earned.
--
-- Two transitions:
--
--   confirmed -> completed   the booking was approved and its window has
--                            passed. This is an assumption that the
--                            session went ahead; see the caveat above.
--
--   pending   -> cancelled   the window passed without anyone approving
--                            it, so it never became a real reservation.
--                            'cancelled' is the only non-completed
--                            terminal state the enum offers; adding an
--                            'expired' value would be more precise but
--                            would change a column that six queries
--                            filter on, which is a larger change than
--                            this problem warrants.
--
-- The comparison is against the END of the slot (start + duration), not
-- the start. Ending a booking the moment it begins would retire a
-- session while the car is still plugged in.

ALTER TABLE settings
  ADD COLUMN last_sweep_at DATETIME NULL DEFAULT NULL
  COMMENT 'Last run of the stale-booking sweep; throttles it to one run per few minutes';

-- Backfill. Same two statements the runtime sweep runs, applied once to
-- the rows that accumulated before it existed.
UPDATE bookings
   SET status = 'completed'
 WHERE status = 'confirmed'
   AND ADDTIME(CONCAT(booking_date, ' ', booking_time), SEC_TO_TIME(duration_hours * 3600)) < NOW();

UPDATE bookings
   SET status = 'cancelled'
 WHERE status = 'pending'
   AND ADDTIME(CONCAT(booking_date, ' ', booking_time), SEC_TO_TIME(duration_hours * 3600)) < NOW();

-- One audit row for the backfill itself, so the status changes are not
-- silent. user_id is NULL: the system did this, not a person.
INSERT INTO history (user_id, action, description)
VALUES (NULL, 'BOOKING_SWEEP_BACKFILL',
        'Retired bookings whose slot had already ended: confirmed to completed, pending to cancelled.');
