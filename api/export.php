<?php
require_once '../config/config.php';
// Station data is already public on the live map, so export isn't gated
// beyond that — this just makes the same data usable in GIS tools
// (QGIS, ArcGIS) instead of only inside STARQE's own map.

$format = clean($_GET['format'] ?? 'geojson');
$rows = dbAll('SELECT '.STATION_LIST_COLUMNS.' FROM stations ORDER BY station_name');

if ($format === 'csv') {
    header('Content-Type: text/csv; charset=UTF-8');
    header('Content-Disposition: attachment; filename="starqe_stations.csv"');
    $out = fopen('php://output', 'w');
    fputcsv($out, explode(',', STATION_LIST_COLUMNS), ',', '"', '');
    foreach ($rows as $r) csvRow($out, $r);
    fclose($out);
    exit;
}

// GeoJSON — the default, since that's what GIS/planning tools expect.
header('Content-Type: application/geo+json; charset=UTF-8');
header('Content-Disposition: attachment; filename="starqe_stations.geojson"');
echo json_encode([
    'type' => 'FeatureCollection',
    'features' => array_map(fn($r) => [
        'type' => 'Feature',
        'geometry' => ['type' => 'Point', 'coordinates' => [(float)$r['longitude'], (float)$r['latitude']]],
        'properties' => array_diff_key($r, array_flip(['latitude','longitude'])),
    ], $rows),
], JSON_PRETTY_PRINT);
