-- ============================================================
-- STARQE — Luzon EV charging station update
-- Scope: Luzon, Philippines only. Run manually against starqe_db
-- (phpMyAdmin, or `mysql starqe_db < this_file`). Not auto-applied —
-- this environment has no live connection to your MySQL instance.
--
-- METHODOLOGY & LIMITATIONS (read before running)
-- ─────────────────────────────────────────────────────────────
-- Sourced from public news coverage and operator statements found via
-- web search (sources cited per row below). This is NOT a live feed —
-- aggregator sites that claim ~800 nationwide locations (Expressway.PH,
-- Shell's own station locator) render as interactive JS maps with no
-- scrapable station list, so they could not be pulled into this script.
-- What's here is a smaller, defensible set of specific, named stations
-- that actual news articles confirmed, not an exhaustive sync.
--
-- Coordinates for new rows are estimated from the named town/landmark
-- (this session has no geocoding execution access) — precise enough
-- for map display and proximity search, but verify/fine-tune via the
-- admin panel's "click map to set coordinates" picker before treating
-- them as exact. Flagged per-row below as VERIFIED (news cited exact
-- specs) vs ESTIMATED (town-level location, specs inferred from the
-- operator's typical deployment, not confirmed for this exact site).
-- ============================================================


-- ── 1. Fix an existing data bug — not sourced externally, self-evident ──
-- Both rows are named "NLEX Hub" / operator "NLEX Corp" but their own
-- address field places them on the *South* Luzon Expressway. NLEX and
-- SLEX are different, separately operated expressways in reality — this
-- is an internal contradiction in the original seed data, corrected here.

UPDATE `stations` SET
  `station_name` = 'SLEX Hub - South Luzon',
  `operator`     = 'SLEX / South Luzon Tollway'
WHERE `station_name` = 'NLEX Hub - South Luzon' AND `city` = 'Paranaque';

UPDATE `stations` SET
  `station_name` = 'SLEX Hub - Sta. Rosa',
  `operator`     = 'SLEX / South Luzon Tollway'
WHERE `station_name` = 'NLEX Hub - SLEX Sta. Rosa' AND `city` = 'Sta. Rosa';


-- ── 2. Duplicate check ──────────────────────────────────────
-- No duplicate station_name+city or overlapping-coordinate pairs were
-- found among the existing Luzon rows — nothing to remove here. (The
-- non-Luzon rows — Cebu City and Davao City — are out of this task's
-- stated scope and were left untouched.)


-- ── 3. New verified Luzon stations ──────────────────────────
INSERT INTO `stations`
  (`station_name`,`address`,`city`,`latitude`,`longitude`,`status`,`charging_type`,`power_capacity`,`available_ports`,`total_ports`,`price_per_kwh`,`operator`)
VALUES

-- VERIFIED — Shell Recharge, SLEX Mamplasan (Biñan/Sto. Tomas boundary,
-- Laguna), northbound. 2×180kW DC (CCS2) + 2×22kW AC, 24/7, ₱35/kWh DC.
-- Source: visor.ph, speed.ph, PlugShare (plugshare.com/location/478456)
('Shell Recharge - SLEX Mamplasan', 'Shell Mamplasan, SLEX Northbound', 'Binan', 14.28600000, 121.07300000, 'available', 'AC/DC', 180.00, 4, 4, 35.00, 'Shell Recharge'),

-- VERIFIED — Shell Recharge, TPLEX Rosario Exit, La Union. 2×180kW DC
-- + 2×22kW AC. Source: topgear.com.ph, Shell PH media release 2023.
('Shell Recharge - TPLEX Rosario', 'TPLEX Rosario Exit', 'Rosario', 16.34000000, 120.34500000, 'available', 'AC/DC', 180.00, 4, 4, 35.00, 'Shell Recharge'),

-- VERIFIED — Petron Power Up, NLEX KM23 Marilao, Bulacan (northbound).
-- 2×60kW DC CCS2, 24/7, ₱25/kWh. Source: carguide.ph, 2nernation.com,
-- PlugShare (plugshare.com/location/703734).
('Petron Power Up - NLEX Marilao', 'Petron KM23 NLEX Northbound', 'Marilao', 14.75800000, 120.95200000, 'available', 'DC', 60.00, 2, 2, 25.00, 'Petron Power Up'),

-- ESTIMATED — ACMobility + Shell fast-charging hub, NLEX Mexico,
-- Pampanga (both directions operate as one site for this record).
-- Exact kW/pricing not published in coverage found — using AC Mobility's
-- typical highway DC fast-charger spec as a placeholder; verify via
-- Evro app. Source: topgear.com.ph, tribune.net.ph (Jul 2026).
('AC Mobility / Shell - NLEX Mexico Hub', 'Shell Mexico, NLEX (both directions)', 'Mexico', 15.07000000, 120.73000000, 'available', 'DC', 60.00, 2, 2, 22.00, 'AC Mobility / Shell'),

-- ESTIMATED — ACMobility, PTT Lucena, Quezon province (near the Lucena
-- City government complex). kW/pricing not published; placeholder DC
-- fast-charger spec, verify via Evro app.
-- Source: bworldonline.com, topgear.com.ph, autodeal.com.ph (Dec 2025).
('AC Mobility - PTT Lucena', 'PTT Lucena, near City Government Complex', 'Lucena City', 13.93300000, 121.61500000, 'available', 'DC', 60.00, 2, 2, 20.00, 'AC Mobility'),

-- ESTIMATED — Shell/AC Mobility, Subic, Zambales. Charger type/kW not
-- published in coverage found; placeholder AC spec (Shell's common
-- destination-site config), verify via Evro app.
('Shell Recharge - Subic', 'Shell Station, Subic', 'Subic', 14.87830000, 120.21830000, 'available', 'AC', 22.00, 2, 2, 28.00, 'Shell Recharge'),

-- ESTIMATED — Shell/AC Mobility, Mangaldan, Pangasinan. Same caveat.
('Shell Recharge - Mangaldan', 'Shell Station, Mangaldan', 'Mangaldan', 16.06670000, 120.43330000, 'available', 'AC', 22.00, 2, 2, 28.00, 'Shell Recharge'),

-- ESTIMATED — Shell/AC Mobility, Alaminos, Pangasinan. Same caveat.
('Shell Recharge - Alaminos', 'Shell Station, Alaminos', 'Alaminos', 16.15500000, 119.98200000, 'available', 'AC', 22.00, 2, 2, 28.00, 'Shell Recharge'),

-- VERIFIED (mall/site identity) — Shell Recharge, Robinsons Place
-- Manila, Ermita. 2×22kW AC. Source: mb.com.ph (May 2024).
('Shell Recharge - Robinsons Manila', 'Robinsons Place Manila, Ermita', 'Manila', 14.58130000, 120.98220000, 'available', 'AC', 22.00, 2, 2, 28.00, 'Shell Recharge'),

-- VERIFIED (mall/site identity) — Shell Recharge, Robinsons Magnolia,
-- New Manila, QC. 2×22kW AC. Source: mb.com.ph (May 2024).
('Shell Recharge - Robinsons Magnolia', 'Robinsons Magnolia, Aurora Blvd', 'Quezon City', 14.61980000, 121.05000000, 'available', 'AC', 22.00, 2, 2, 28.00, 'Shell Recharge'),

-- ESTIMATED (site identity confirmed, exact coords approximate) — Shell
-- Recharge, Greenhills Shopping Center, San Juan. 4×22kW AC (Missouri
-- wing per source). Source: mb.com.ph (May 2024).
('Shell Recharge - Greenhills', 'Greenhills Shopping Center', 'San Juan', 14.60200000, 121.03200000, 'available', 'AC', 22.00, 4, 4, 28.00, 'Shell Recharge')

;

-- ── 4. Flagged for manual review — NOT modified ─────────────
-- These operator names in the existing seed data (`EVIDA Charging`,
-- `Charge & Go`, `ChargeNow PH`) did not surface in current public
-- coverage searched for this update. That is not proof they're wrong —
-- small/local operators are under-covered by national news — so
-- nothing was changed. Recommend confirming these four specifically via
-- the Evro app or PlugShare before your next data review:
--   • EVIDA Charging - Ayala Ave        (Makati)
--   • EVIDA - SM North EDSA             (Quezon City)
--   • EVIDA - The Podium                (Mandaluyong)
--   • Charge & Go - Market Market       (Taguig)
-- `ChargeNow - SM Lanang` and `AC Mobility - Abreeza Mall` are in Davao
-- City — outside this task's Luzon scope, left untouched either way.
