<?php
require_once '../config/config.php';
// Station data is already public on the live map, so export isn't gated
// beyond that — this just makes the same data usable in GIS tools
// (QGIS, ArcGIS) instead of only inside STARQE's own map.

$format = clean($_GET['format'] ?? 'geojson');
$where=[]; $p=[];
if (!empty($_GET['city']))     { $where[]='city=?';     $p[]=$_GET['city']; }
if (!empty($_GET['barangay'])) { $where[]='barangay=?'; $p[]=$_GET['barangay']; }
$wc = $where ? ' WHERE '.implode(' AND ',$where) : '';
$rows = dbAll('SELECT station_id,station_name,address,city,barangay,latitude,longitude,status,charging_type,power_capacity,available_ports,total_ports,price_per_kwh,operator FROM stations'.$wc.' ORDER BY station_name', $p);

if ($format === 'csv') {
    header('Content-Type: text/csv; charset=UTF-8');
    header('Content-Disposition: attachment; filename="starqe_stations.csv"');
    $out = fopen('php://output', 'w');
    fputcsv($out, array_keys($rows[0] ?? ['station_id'=>'','station_name'=>'','address'=>'','city'=>'','barangay'=>'','latitude'=>'','longitude'=>'','status'=>'','charging_type'=>'','power_capacity'=>'','available_ports'=>'','total_ports'=>'','price_per_kwh'=>'','operator'=>'']), ',', '"', '');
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
