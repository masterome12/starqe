-- ============================================================
-- STARQE — Index additions supporting this pass's features
-- Run manually in phpMyAdmin (or `mysql starqe_db < this_file`).
-- Not auto-applied: this environment has no live connection to
-- your MySQL instance, so it could not be run for you.
-- ============================================================

-- admin/history.php now filters by action + date range (search/filters
-- feature). Speeds up both.
ALTER TABLE `history`
  ADD INDEX `idx_action_created` (`action`, `created_at`);

-- Booking conflict check (api/bookings.php POST) and the admin bookings
-- list both filter on this pair; currently only single-column indexes
-- exist on station_id and status separately.
ALTER TABLE `bookings`
  ADD INDEX `idx_station_date` (`station_id`, `booking_date`);

-- Recommended (not applied here — needs a decision on whether a
-- cancelled slot should become bookable again): a unique constraint to
-- close the double-booking race condition, where two concurrent requests
-- can both pass the "is this slot free" check before either has written
-- its row. Uncomment once the reusable-after-cancel question is settled:
--
-- ALTER TABLE `bookings`
--   ADD UNIQUE KEY `uq_active_slot` (`station_id`,`booking_date`,`booking_time`);
--   -- ⚠ this would also block re-booking a cancelled slot, since the
--   -- unique key can't see `status`. A generated/virtual column that's
--   -- NULL for cancelled rows is the usual way around that in MySQL 8+:
--   -- ALTER TABLE `bookings` ADD `active_slot` VARCHAR(40)
--   --   GENERATED ALWAYS AS (IF(status IN ('pending','confirmed'),
--   --     CONCAT(station_id,'|',booking_date,'|',booking_time), NULL)) STORED,
--   --   ADD UNIQUE KEY `uq_active_slot` (`active_slot`);
