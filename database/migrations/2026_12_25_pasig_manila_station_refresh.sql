-- --------------------------------------------------------
-- Pasig City + City of Manila EV station refresh
-- --------------------------------------------------------
-- The planning scope (Pasig + Manila) held only 5 stations, two of which
-- were test rows, so the Coverage Planner reported 41 of 46 planning
-- units as zero-station gaps largely for want of data rather than for
-- want of chargers.
--
-- PROVENANCE — read before relying on this for a siting decision:
--   * Station name, address, barangay, operator and connector type are
--     taken from public charging-network listings for Pasig and Manila
--     (expressway.ph station directory, cross-checked against operator
--     and city announcements, December 2026).
--   * Coordinates were resolved by geocoding each address through
--     Nominatim/OpenStreetMap — the same service api/geocode.php already
--     proxies — not estimated by hand. Each result was checked to land
--     in the barangay the listing names; those that could not be
--     resolved confidently were left out rather than approximated.
--   * power_capacity, available_ports, total_ports and price_per_kwh are
--     NOT sourced. The listings publish connector type but not reliable
--     per-site capacity or tariffs, so these carry schema-shaped
--     defaults and should be treated as placeholders until confirmed
--     with each operator.
--
-- Everything is INSERT-only apart from one casing normalisation; no
-- existing row is deleted, and the two pre-existing real stations
-- (Robinsons Galleria, Shell Ortigas) are left untouched.

-- 'manila' and 'Manila' both exist as free text, which splits every
-- GROUP BY city and defeats the barangay join. Normalise before adding.
UPDATE `stations` SET `city` = 'Manila' WHERE LOWER(TRIM(`city`)) = 'manila';
UPDATE `stations` SET `city` = 'Pasig'  WHERE LOWER(TRIM(`city`)) = 'pasig';

-- --------------------------------------------------------
-- PASIG CITY
-- --------------------------------------------------------
INSERT INTO `stations`
 (`station_name`,`address`,`city`,`barangay`,`latitude`,`longitude`,`status`,`charging_type`,`power_capacity`,`available_ports`,`total_ports`,`price_per_kwh`,`operator`)
VALUES
 ('SM City East Ortigas','Level 3 Multi-Level Parking, Ortigas Ave. Ext.','Pasig','Santa Lucia',14.58758600,121.10494600,'available','AC',7.40,2,2,12.00,'SM Supermalls'),
 ('SM Center Pasig','Carpark Entrance 4, Basement, Ortigas East','Pasig','Ugong',14.58490700,121.07728900,'available','AC',7.40,2,2,12.00,'SM Supermalls'),
 ('ArcoVia City','Ground Level Open Parking, ArcoVia Showroom','Pasig','Ugong',14.57736400,121.07578200,'available','AC',7.40,2,2,12.00,'Megaworld'),
 ('AC Mobility Hub - Ayala Malls The 30th','B1 and Ground Floor Parking, 30 Meralco Avenue','Pasig','Ugong',14.58071800,121.06513900,'available','AC/DC',50.00,2,4,18.00,'AC Mobility'),
 ('AC Mobility Hub - Ayala Malls Feliz','5F Parking, Marcos Highway cor. J.P. Rizal','Pasig','Dela Paz',14.61893400,121.09495500,'available','AC',7.40,2,2,14.00,'AC Mobility'),
 ('AC Mobility Hub - Landers Superstore Arcovia','GF, 99 Eulogio Rodriguez Jr. Ave','Pasig','Ugong',14.57853700,121.07744800,'available','AC',7.40,2,2,14.00,'AC Mobility'),
 ('Shell Recharge - Estancia Mall','Basement Parking West Wing, Meralco Ave, Capitol Commons','Pasig','Oranbo',14.57606300,121.06297000,'available','AC',22.00,2,2,16.00,'Shell Recharge'),
 ('AC Mobility Hub - Portico Phase 1','B1, Sandstone Tower, Portico, Capitol Commons','Pasig','Oranbo',14.57593700,121.06350300,'available','AC',7.40,2,2,14.00,'AC Mobility'),
 ('RBC Ortigas','B1 Tower 1, Rockwell Business Center, Ortigas Ave.','Pasig','Ugong',14.58896700,121.06613900,'available','AC',7.40,2,2,12.00,'Rockwell'),
 -- Opened Oct/Nov 2026: four AC pods, free to the public 24/7, city-run.
 ('Pasig City Public EV Charging Hub','West Bank Road, Barangay Manggahan','Pasig','Manggahan',14.59811800,121.09160500,'available','AC',7.40,4,4,0.00,'Pasig City Government');

-- --------------------------------------------------------
-- CITY OF MANILA
-- --------------------------------------------------------
INSERT INTO `stations`
 (`station_name`,`address`,`city`,`barangay`,`latitude`,`longitude`,`status`,`charging_type`,`power_capacity`,`available_ports`,`total_ports`,`price_per_kwh`,`operator`)
VALUES
 ('SM City Manila','3rd Level Carpark, San Marcelino cor. A. Villegas St.','Manila','Ermita',14.58945100,120.98386500,'available','AC',7.40,2,2,12.00,'SM Supermalls'),
 ('AC Mobility Hub - Kartilya ng Katipunan','Ground Floor, Arroceros St. cor. C.M. Palma St.','Manila','Ermita',14.59432700,120.98185100,'available','AC/DC',50.00,2,4,18.00,'AC Mobility'),
 ('AC Mobility Hub - ETY Building','3F, 484 Quintin Paredes St.','Manila','Binondo',14.59680000,120.97668100,'available','AC',7.40,2,2,14.00,'AC Mobility'),
 ('AC Mobility Hub - BYD Chinatown','GF, Juan Luna St., Plaza Lorenzo Ruiz','Manila','Binondo',14.60050500,120.97368000,'available','DC',60.00,2,2,22.00,'AC Mobility'),
 ('Lucky Chinatown Mall','5F Parking, Reina Regente St.','Manila','Binondo',14.60310300,120.97346800,'available','AC',7.40,2,2,12.00,'Megaworld'),
 ('Solarius EV - Lyf Malate','2F Parking, Malvar cor. Vasquez St.','Manila','Malate',14.57453200,120.98867200,'available','AC',7.40,2,2,14.00,'Solarius'),
 ('Voltai CF España','2240 España Blvd','Manila','Sampaloc',14.61496200,120.99852500,'available','AC',7.40,2,2,12.00,'Voltai');

-- --------------------------------------------------------
-- Attach every in-scope station to its planning unit.
-- Same nearest-centroid-within-city rule as the 2026-11-22 migration,
-- so the Coverage Planner picks the new rows up. Only fills rows still
-- unassigned, so it is safe to re-run and preserves manual corrections.
-- --------------------------------------------------------
UPDATE `stations` s
  SET s.barangay_id = (
        SELECT b.barangay_id FROM `barangays` b
        WHERE LOWER(TRIM(b.city)) = LOWER(TRIM(s.city))
          AND LOWER(TRIM(b.name)) = LOWER(TRIM(s.barangay))
        LIMIT 1)
  WHERE s.barangay_id IS NULL
    AND s.barangay IS NOT NULL AND s.barangay <> '';

-- Anything in scope still unmatched (a barangay spelled differently from
-- the reference table) falls back to the nearest centroid in its city.
UPDATE `stations` s
  SET s.barangay_id = (
        SELECT b.barangay_id FROM `barangays` b
        WHERE LOWER(TRIM(b.city)) = LOWER(TRIM(s.city))
          AND b.latitude IS NOT NULL
        ORDER BY ST_Distance_Sphere(s.geo_point, ST_SRID(POINT(b.longitude, b.latitude), 4326))
        LIMIT 1)
  WHERE s.barangay_id IS NULL
    AND EXISTS (SELECT 1 FROM `barangays` b2
                WHERE LOWER(TRIM(b2.city)) = LOWER(TRIM(s.city)) AND b2.latitude IS NOT NULL);
