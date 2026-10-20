-- --------------------------------------------------------
-- barangays reference table (demand/coverage data model)
-- --------------------------------------------------------
-- Planning-unit lookup for the Pasig/Manila urban-planning use case.
-- Manila's ~900 barangays are too fine-grained to plan against
-- individually, so its rows are its 16 administrative districts instead;
-- Pasig's 30 barangays are used directly. `population`/`area_km2` are
-- approximate figures for demo purposes — swap in official PSA census
-- numbers before using this for a real planning decision.
--
-- This does NOT force stations.barangay into a hard FK: existing rows
-- have inconsistent casing/naming ("manila" vs "Manila" vs "manila
-- city") that would need manual review before a NOT NULL FK could be
-- safely enforced. Instead, stations.barangay_id is a nullable FK that
-- gets backfilled only where it can match with confidence, and new
-- entries are steered towards this table via a <datalist> in the admin
-- UI (see admin/stations.php) rather than hard validation.

CREATE TABLE IF NOT EXISTS `barangays` (
  `barangay_id`      INT UNSIGNED  NOT NULL AUTO_INCREMENT,
  `city`             VARCHAR(100)  NOT NULL,
  `name`             VARCHAR(100)  NOT NULL,
  `population`       INT UNSIGNED  DEFAULT NULL,
  `area_km2`         DECIMAL(6,3)  DEFAULT NULL,
  `ev_registrations` INT UNSIGNED  DEFAULT NULL,
  `created_at`       TIMESTAMP     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`barangay_id`),
  UNIQUE KEY `uq_city_name` (`city`,`name`),
  KEY `idx_city` (`city`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO `barangays` (`city`,`name`,`population`,`area_km2`) VALUES
('Pasig','Bagong Ilog',22000,1.20),
('Pasig','Bagong Katipunan',10500,0.40),
('Pasig','Bambang',15800,0.60),
('Pasig','Buting',12700,0.55),
('Pasig','Caniogan',18900,0.70),
('Pasig','Dela Paz',46000,3.10),
('Pasig','Kalawaan',8200,0.30),
('Pasig','Kapasigan',9100,0.35),
('Pasig','Kapitolyo',16500,0.90),
('Pasig','Malinao',7800,0.25),
('Pasig','Manggahan',78000,5.20),
('Pasig','Maybunga',32000,2.00),
('Pasig','Oranbo',14200,0.60),
('Pasig','Palatiw',19600,0.80),
('Pasig','Pinagbuhatan',58000,3.40),
('Pasig','Pineda',27500,1.50),
('Pasig','Rosario',65000,2.80),
('Pasig','Sagad',8900,0.30),
('Pasig','San Antonio',24500,1.30),
('Pasig','San Joaquin',11200,0.45),
('Pasig','San Jose',10800,0.40),
('Pasig','San Miguel',9700,0.35),
('Pasig','San Nicolas',8600,0.30),
('Pasig','Santa Cruz',10100,0.40),
('Pasig','Santa Lucia',12900,0.50),
('Pasig','Santa Rosa',9400,0.35),
('Pasig','Santolan',33500,2.10),
('Pasig','Sumilang',9300,0.35),
('Pasig','Ugong',48000,2.60),
('Pasig','Pasig Centro (Poblacion)',15000,0.70),
('Manila','Binondo',11000,0.66),
('Manila','Ermita',6800,1.59),
('Manila','Intramuros',4700,0.67),
('Manila','Malate',78000,2.59),
('Manila','Paco',71000,2.78),
('Manila','Pandacan',75000,1.66),
('Manila','Port Area',57000,3.17),
('Manila','Quiapo',24500,0.85),
('Manila','Sampaloc',231000,5.29),
('Manila','San Andres',115000,1.60),
('Manila','San Miguel',13500,1.89),
('Manila','San Nicolas',43000,1.64),
('Manila','Santa Ana',72000,1.76),
('Manila','Santa Cruz',119000,3.07),
('Manila','Santa Mesa',99000,2.60),
('Manila','Tondo',631000,8.67);

-- --------------------------------------------------------
-- stations.barangay_id — soft FK into barangays
-- --------------------------------------------------------
ALTER TABLE `stations`
  ADD COLUMN `barangay_id` INT UNSIGNED DEFAULT NULL AFTER `barangay`,
  ADD KEY `idx_barangay_id` (`barangay_id`),
  ADD CONSTRAINT `fk_station_barangay` FOREIGN KEY (`barangay_id`)
    REFERENCES `barangays` (`barangay_id`) ON DELETE SET NULL;

-- Backfill only exact (case-insensitive) city+barangay matches — never
-- guesses, so rows with dirty/missing data are left NULL for manual
-- review rather than silently mismatched.
UPDATE `stations` s
  JOIN `barangays` b
    ON LOWER(TRIM(s.city)) = LOWER(TRIM(b.city))
   AND LOWER(TRIM(s.barangay)) = LOWER(TRIM(b.name))
  SET s.barangay_id = b.barangay_id
  WHERE s.barangay IS NOT NULL AND s.barangay != '';

-- --------------------------------------------------------
-- history.meta — structured before/after diff for audit trail
-- --------------------------------------------------------
-- `description` stays as the human-readable summary; `meta` holds the
-- machine-readable {"before":{...},"after":{...}} diff so admins can see
-- exactly what changed on a station edit, not just that one happened.
ALTER TABLE `history`
  ADD COLUMN `meta` JSON DEFAULT NULL AFTER `description`;
