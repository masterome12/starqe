-- Official population, and better sizes and centre points, for the 46 areas
-- the Urban Planner uses. Replaces the approximate figures seeded with the
-- table. Safe to run twice.
--
-- population  2020 Census of Population and Housing (PSA).
--   Pasig: its 30 barangays, which add up to the city's 803,159.
--   Manila: its 16 districts, which add up to the city's 1,846,513. The census
--   counts Santa Mesa inside Sampaloc and San Andres inside Santa Ana, so each
--   is taken out of the larger one here.
--   Read from philatlas.com (Pasig) and the PSA table quoted on Wikipedia (Manila).
--   The 2024 census gives city totals only: Pasig 853,050, Manila 1,902,590.
-- latitude, longitude  The middle of the boundary on OpenStreetMap (ODbL).
--   Where it has no boundary, the point on philatlas.com. Five Manila districts
--   keep their earlier point, as the boundary found includes water or differs
--   too much in size. Many Pasig points were 1 to 3 km off before.
-- area_km2  OpenStreetMap boundary or the Wikipedia table for each city.
--
-- "Pasig Centro (Poblacion)" is not one of Pasig's barangays. Santo Tomas,
-- which lies there, was missing.

UPDATE barangays SET name='Santo Tomas' WHERE city='Pasig' AND name='Pasig Centro (Poblacion)';

UPDATE barangays SET population=20491, area_km2=0.661, latitude=14.601152, longitude=120.975385 WHERE city='Manila' AND name='Binondo';
UPDATE barangays SET population=19189, area_km2=1.589, latitude=14.583000, longitude=120.982000 WHERE city='Manila' AND name='Ermita';
UPDATE barangays SET population=6103, area_km2=0.673, latitude=14.590000, longitude=120.975000 WHERE city='Manila' AND name='Intramuros';
UPDATE barangays SET population=99257, area_km2=2.596, latitude=14.568367, longitude=120.990585 WHERE city='Manila' AND name='Malate';
UPDATE barangays SET population=79839, area_km2=2.787, latitude=14.585451, longitude=120.995914 WHERE city='Manila' AND name='Paco';
UPDATE barangays SET population=84769, area_km2=1.660, latitude=14.590431, longitude=121.006182 WHERE city='Manila' AND name='Pandacan';
UPDATE barangays SET population=72605, area_km2=3.153, latitude=14.592000, longitude=120.965000 WHERE city='Manila' AND name='Port Area';
UPDATE barangays SET population=29846, area_km2=0.847, latitude=14.598574, longitude=120.986028 WHERE city='Manila' AND name='Quiapo';
UPDATE barangays SET population=277013, area_km2=5.137, latitude=14.609615, longitude=120.998061 WHERE city='Manila' AND name='Sampaloc';
UPDATE barangays SET population=133727, area_km2=1.680, latitude=14.571255, longitude=121.005887 WHERE city='Manila' AND name='San Andres';
UPDATE barangays SET population=18599, area_km2=0.914, latitude=14.595372, longitude=120.992464 WHERE city='Manila' AND name='San Miguel';
UPDATE barangays SET population=42957, area_km2=1.639, latitude=14.601000, longitude=120.973000 WHERE city='Manila' AND name='San Nicolas';
UPDATE barangays SET population=69871, area_km2=1.694, latitude=14.584459, longitude=121.012229 WHERE city='Manila' AND name='Santa Ana';
UPDATE barangays SET population=126735, area_km2=3.090, latitude=14.620228, longitude=120.984502 WHERE city='Manila' AND name='Santa Cruz';
UPDATE barangays SET population=111292, area_km2=2.610, latitude=14.597020, longitude=121.015030 WHERE city='Manila' AND name='Santa Mesa';
UPDATE barangays SET population=654220, area_km2=8.651, latitude=14.615000, longitude=120.968000 WHERE city='Manila' AND name='Tondo';
UPDATE barangays SET population=20344, area_km2=1.228, latitude=14.566099, longitude=121.069400 WHERE city='Pasig' AND name='Bagong Ilog';
UPDATE barangays SET population=879, area_km2=0.020, latitude=14.558604, longitude=121.074797 WHERE city='Pasig' AND name='Bagong Katipunan';
UPDATE barangays SET population=20801, area_km2=0.384, latitude=14.554800, longitude=121.078500 WHERE city='Pasig' AND name='Bambang';
UPDATE barangays SET population=10348, area_km2=0.277, latitude=14.554753, longitude=121.068197 WHERE city='Pasig' AND name='Buting';
UPDATE barangays SET population=28086, area_km2=0.970, latitude=14.570643, longitude=121.079257 WHERE city='Pasig' AND name='Caniogan';
UPDATE barangays SET population=19804, area_km2=1.013, latitude=14.615612, longitude=121.096341 WHERE city='Pasig' AND name='Dela Paz';
UPDATE barangays SET population=32145, area_km2=1.095, latitude=14.549478, longitude=121.087530 WHERE city='Pasig' AND name='Kalawaan';
UPDATE barangays SET population=4774, area_km2=0.162, latitude=14.563054, longitude=121.075097 WHERE city='Pasig' AND name='Kapasigan';
UPDATE barangays SET population=9203, area_km2=0.951, latitude=14.571053, longitude=121.060027 WHERE city='Pasig' AND name='Kapitolyo';
UPDATE barangays SET population=4817, area_km2=0.280, latitude=14.558000, longitude=121.076000 WHERE city='Pasig' AND name='Malinao';
UPDATE barangays SET population=88078, area_km2=2.815, latitude=14.603279, longitude=121.095428 WHERE city='Pasig' AND name='Manggahan';
UPDATE barangays SET population=45555, area_km2=1.575, latitude=14.576212, longitude=121.089301 WHERE city='Pasig' AND name='Maybunga';
UPDATE barangays SET population=3267, area_km2=0.470, latitude=14.575949, longitude=121.065252 WHERE city='Pasig' AND name='Oranbo';
UPDATE barangays SET population=27499, area_km2=0.242, latitude=14.563100, longitude=121.084800 WHERE city='Pasig' AND name='Palatiw';
UPDATE barangays SET population=163598, area_km2=3.351, latitude=14.549451, longitude=121.097817 WHERE city='Pasig' AND name='Pinagbuhatan';
UPDATE barangays SET population=19499, area_km2=0.614, latitude=14.565934, longitude=121.059688 WHERE city='Pasig' AND name='Pineda';
UPDATE barangays SET population=73979, area_km2=3.744, latitude=14.589642, longitude=121.093954 WHERE city='Pasig' AND name='Rosario';
UPDATE barangays SET population=6036, area_km2=0.107, latitude=14.565487, longitude=121.078657 WHERE city='Pasig' AND name='Sagad';
UPDATE barangays SET population=11727, area_km2=0.734, latitude=14.582583, longitude=121.061390 WHERE city='Pasig' AND name='San Antonio';
UPDATE barangays SET population=13823, area_km2=0.468, latitude=14.551484, longitude=121.076590 WHERE city='Pasig' AND name='San Joaquin';
UPDATE barangays SET population=1814, area_km2=0.092, latitude=14.560424, longitude=121.074464 WHERE city='Pasig' AND name='San Jose';
UPDATE barangays SET population=40199, area_km2=1.545, latitude=14.567845, longitude=121.091116 WHERE city='Pasig' AND name='San Miguel';
UPDATE barangays SET population=2602, area_km2=0.304, latitude=14.563100, longitude=121.078100 WHERE city='Pasig' AND name='San Nicolas';
UPDATE barangays SET population=5610, area_km2=0.073, latitude=14.563200, longitude=121.078800 WHERE city='Pasig' AND name='Santa Cruz';
UPDATE barangays SET population=43749, area_km2=1.846, latitude=14.583637, longitude=121.101539 WHERE city='Pasig' AND name='Santa Lucia';
UPDATE barangays SET population=1015, area_km2=0.163, latitude=14.557804, longitude=121.070323 WHERE city='Pasig' AND name='Santa Rosa';
UPDATE barangays SET population=12904, area_km2=0.104, latitude=14.564300, longitude=121.080400 WHERE city='Pasig' AND name='Santo Tomas';
UPDATE barangays SET population=57933, area_km2=2.022, latitude=14.615025, longitude=121.086484 WHERE city='Pasig' AND name='Santolan';
UPDATE barangays SET population=4334, area_km2=0.107, latitude=14.556931, longitude=121.073474 WHERE city='Pasig' AND name='Sumilang';
UPDATE barangays SET population=28737, area_km2=3.780, latitude=14.583689, longitude=121.073310 WHERE city='Pasig' AND name='Ugong';
