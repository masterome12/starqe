-- --------------------------------------------------------
-- Correct three malformed station rows
-- --------------------------------------------------------
-- These surfaced through the assistant rather than through a form: it
-- reads station names straight out of this table and says them back in a
-- sentence, so "the closest available station is pasic city hall" put the
-- typo somewhere it could not be ignored.
--
-- Three separate problems:
--
--   43  "Shell tandang sora" in city "quezon city" — casing only.
--   47  "pasic city hall"    — a typo of Pasig in the name. The city
--                              column was already correct, so this never
--                              broke a filter, only the display.
--   67  "sm novaliches" in city "novaliches" — the real one. Novaliches
--                              is a district of Quezon City, not a city
--                              of its own, so it was inflating the
--                              distinct-city count (24 rather than 23)
--                              and splitting Quezon City's stations
--                              across two buckets in every grouped query,
--                              including the coverage planner.
--
-- barangay on 67 is set to NULL rather than left as the empty string it
-- held. The column is nullable and every other unknown barangay in the
-- table is NULL, so an empty string was a second representation of the
-- same thing — and `barangay IS NOT NULL AND barangay<>""` in the
-- assistant's place-name lookup had to test for both.
--
-- barangay_id is deliberately left NULL on 43 and 67: the barangays
-- reference table covers Manila and Pasig only, so there is no Quezon
-- City row to point at and inventing one would break the coverage
-- figures that table feeds.

UPDATE stations SET station_name = 'Shell Tandang Sora', city = 'Quezon City'
 WHERE station_id = 43;

UPDATE stations SET station_name = 'Pasig City Hall'
 WHERE station_id = 47;

UPDATE stations SET station_name = 'SM Novaliches', city = 'Quezon City', barangay = NULL
 WHERE station_id = 67;

-- Any other empty-string barangay, for the same reason as above.
UPDATE stations SET barangay = NULL WHERE barangay = '';
