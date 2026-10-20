-- --------------------------------------------------------
-- barangay + geospatial index for stations
-- --------------------------------------------------------
-- Urban-planning groundwork: lets planners group/filter stations by
-- barangay (the planning unit finer than `city`), and replaces the
-- full-table-scan haversine distance calc in api/stations.php with an
-- indexed spatial lookup.
--
-- `geo_point` is a stored generated column derived from the existing
-- latitude/longitude, so it stays in sync automatically on every
-- INSERT/UPDATE — no app code has to maintain it directly.

ALTER TABLE `stations`
  ADD COLUMN `barangay` VARCHAR(100) DEFAULT NULL AFTER `city`;

ALTER TABLE `stations`
  ADD INDEX `idx_barangay` (`barangay`);

ALTER TABLE `stations`
  ADD COLUMN `geo_point` POINT
    GENERATED ALWAYS AS (ST_SRID(POINT(`longitude`, `latitude`), 4326)) STORED
    NOT NULL SRID 4326
    AFTER `longitude`;

ALTER TABLE `stations`
  ADD SPATIAL INDEX `idx_geo_point` (`geo_point`);
