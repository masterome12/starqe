-- --------------------------------------------------------
-- barangay centroids + spatial assignment of existing stations
-- --------------------------------------------------------
-- Problem this fixes: stations.barangay_id was only ever backfilled by
-- exact city+barangay *text* match, and no seeded station has a
-- barangay string at all — so every station stayed unassigned and the
-- Coverage Planner reported all 46 planning units as "Zero-Station
-- Gaps". Pasig and Manila do have stations, so that read as a far worse
-- coverage picture than reality.
--
-- Fix: give each planning unit a representative centroid, then assign
-- each station to the nearest centroid *within its own city* using the
-- existing spatial index.
--
-- ⚠ These centroids are approximate representative points, not official
-- boundary data — same caveat as the population/area figures seeded
-- alongside them. They are good enough to rank coverage gaps, but a
-- real planning decision should load official PSA/barangay boundary
-- polygons and switch the assignment below to ST_Contains().

ALTER TABLE `barangays`
  ADD COLUMN `latitude`  DECIMAL(10,8) DEFAULT NULL AFTER `area_km2`,
  ADD COLUMN `longitude` DECIMAL(11,8) DEFAULT NULL AFTER `latitude`;

-- Pasig (30 barangays)
UPDATE `barangays` SET latitude=14.57450000, longitude=121.06800000 WHERE city='Pasig' AND name='Bagong Ilog';
UPDATE `barangays` SET latitude=14.57060000, longitude=121.08300000 WHERE city='Pasig' AND name='Bagong Katipunan';
UPDATE `barangays` SET latitude=14.56800000, longitude=121.07600000 WHERE city='Pasig' AND name='Bambang';
UPDATE `barangays` SET latitude=14.55400000, longitude=121.07900000 WHERE city='Pasig' AND name='Buting';
UPDATE `barangays` SET latitude=14.56600000, longitude=121.08400000 WHERE city='Pasig' AND name='Caniogan';
UPDATE `barangays` SET latitude=14.58900000, longitude=121.09800000 WHERE city='Pasig' AND name='Dela Paz';
UPDATE `barangays` SET latitude=14.55600000, longitude=121.08800000 WHERE city='Pasig' AND name='Kalawaan';
UPDATE `barangays` SET latitude=14.56400000, longitude=121.07900000 WHERE city='Pasig' AND name='Kapasigan';
UPDATE `barangays` SET latitude=14.57000000, longitude=121.05900000 WHERE city='Pasig' AND name='Kapitolyo';
UPDATE `barangays` SET latitude=14.56900000, longitude=121.08000000 WHERE city='Pasig' AND name='Malinao';
UPDATE `barangays` SET latitude=14.60800000, longitude=121.09300000 WHERE city='Pasig' AND name='Manggahan';
UPDATE `barangays` SET latitude=14.57700000, longitude=121.08800000 WHERE city='Pasig' AND name='Maybunga';
UPDATE `barangays` SET latitude=14.57400000, longitude=121.06500000 WHERE city='Pasig' AND name='Oranbo';
UPDATE `barangays` SET latitude=14.56400000, longitude=121.07200000 WHERE city='Pasig' AND name='Palatiw';
UPDATE `barangays` SET latitude=14.55700000, longitude=121.09900000 WHERE city='Pasig' AND name='Pinagbuhatan';
UPDATE `barangays` SET latitude=14.56900000, longitude=121.07000000 WHERE city='Pasig' AND name='Pineda';
UPDATE `barangays` SET latitude=14.59300000, longitude=121.08700000 WHERE city='Pasig' AND name='Rosario';
UPDATE `barangays` SET latitude=14.57900000, longitude=121.07900000 WHERE city='Pasig' AND name='Sagad';
UPDATE `barangays` SET latitude=14.57600000, longitude=121.06200000 WHERE city='Pasig' AND name='San Antonio';
UPDATE `barangays` SET latitude=14.56000000, longitude=121.07700000 WHERE city='Pasig' AND name='San Joaquin';
UPDATE `barangays` SET latitude=14.56300000, longitude=121.08100000 WHERE city='Pasig' AND name='San Jose';
UPDATE `barangays` SET latitude=14.56600000, longitude=121.07900000 WHERE city='Pasig' AND name='San Miguel';
UPDATE `barangays` SET latitude=14.56500000, longitude=121.08000000 WHERE city='Pasig' AND name='San Nicolas';
UPDATE `barangays` SET latitude=14.56600000, longitude=121.08100000 WHERE city='Pasig' AND name='Santa Cruz';
UPDATE `barangays` SET latitude=14.58800000, longitude=121.08400000 WHERE city='Pasig' AND name='Santa Lucia';
UPDATE `barangays` SET latitude=14.56700000, longitude=121.08200000 WHERE city='Pasig' AND name='Santa Rosa';
UPDATE `barangays` SET latitude=14.60200000, longitude=121.08100000 WHERE city='Pasig' AND name='Santolan';
UPDATE `barangays` SET latitude=14.56800000, longitude=121.08200000 WHERE city='Pasig' AND name='Sumilang';
UPDATE `barangays` SET latitude=14.58300000, longitude=121.07000000 WHERE city='Pasig' AND name='Ugong';
UPDATE `barangays` SET latitude=14.56500000, longitude=121.07900000 WHERE city='Pasig' AND name='Pasig Centro (Poblacion)';

-- Manila (16 administrative districts)
UPDATE `barangays` SET latitude=14.60000000, longitude=120.97400000 WHERE city='Manila' AND name='Binondo';
UPDATE `barangays` SET latitude=14.58300000, longitude=120.98200000 WHERE city='Manila' AND name='Ermita';
UPDATE `barangays` SET latitude=14.59000000, longitude=120.97500000 WHERE city='Manila' AND name='Intramuros';
UPDATE `barangays` SET latitude=14.57000000, longitude=120.99000000 WHERE city='Manila' AND name='Malate';
UPDATE `barangays` SET latitude=14.58300000, longitude=120.99500000 WHERE city='Manila' AND name='Paco';
UPDATE `barangays` SET latitude=14.59300000, longitude=121.00000000 WHERE city='Manila' AND name='Pandacan';
UPDATE `barangays` SET latitude=14.59200000, longitude=120.96500000 WHERE city='Manila' AND name='Port Area';
UPDATE `barangays` SET latitude=14.59900000, longitude=120.98400000 WHERE city='Manila' AND name='Quiapo';
UPDATE `barangays` SET latitude=14.61000000, longitude=120.99500000 WHERE city='Manila' AND name='Sampaloc';
UPDATE `barangays` SET latitude=14.57400000, longitude=120.99600000 WHERE city='Manila' AND name='San Andres';
UPDATE `barangays` SET latitude=14.59900000, longitude=120.99300000 WHERE city='Manila' AND name='San Miguel';
UPDATE `barangays` SET latitude=14.60100000, longitude=120.97300000 WHERE city='Manila' AND name='San Nicolas';
UPDATE `barangays` SET latitude=14.58400000, longitude=121.00900000 WHERE city='Manila' AND name='Santa Ana';
UPDATE `barangays` SET latitude=14.61000000, longitude=120.98200000 WHERE city='Manila' AND name='Santa Cruz';
UPDATE `barangays` SET latitude=14.59900000, longitude=121.01300000 WHERE city='Manila' AND name='Santa Mesa';
UPDATE `barangays` SET latitude=14.61500000, longitude=120.96800000 WHERE city='Manila' AND name='Tondo';

-- --------------------------------------------------------
-- Assign each in-scope station to its nearest planning unit.
-- Scoped to a matching city so a Pasig station can never be pulled into
-- a Manila district just because a centroid happens to sit closer.
-- Only fills rows that are still unassigned, so re-running is safe and
-- any manual correction an admin makes later is preserved.
-- --------------------------------------------------------
UPDATE `stations` s
  SET s.barangay_id = (
        SELECT b.barangay_id FROM `barangays` b
        WHERE LOWER(TRIM(b.city)) = LOWER(TRIM(s.city))
          AND b.latitude IS NOT NULL
        ORDER BY ST_Distance_Sphere(s.geo_point, ST_SRID(POINT(b.longitude, b.latitude), 4326))
        LIMIT 1),
      s.barangay = (
        SELECT b.name FROM `barangays` b
        WHERE LOWER(TRIM(b.city)) = LOWER(TRIM(s.city))
          AND b.latitude IS NOT NULL
        ORDER BY ST_Distance_Sphere(s.geo_point, ST_SRID(POINT(b.longitude, b.latitude), 4326))
        LIMIT 1)
  WHERE s.barangay_id IS NULL
    AND EXISTS (SELECT 1 FROM `barangays` b2
                WHERE LOWER(TRIM(b2.city)) = LOWER(TRIM(s.city)) AND b2.latitude IS NOT NULL);
