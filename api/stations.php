<?php
require_once '../config/config.php';
header('Content-Type: application/json; charset=UTF-8');

$method = $_SERVER['REQUEST_METHOD'];

if ($method === 'GET') {
    // Single station
    if (!empty($_GET['id'])) {
        $s = dbOne('SELECT '.STATION_COLUMNS.' FROM stations WHERE station_id=?', [intVal($_GET['id'])]);
        if (!$s) { jsonOut(false,'Station not found',null,404); }
        $s['is_favorite'] = isUser() ? isFavorite(currentUserId(),(int)$s['station_id']) : false;
        jsonOut(true,'ok',$s);
    }
    // Nearby
    if (!empty($_GET['nearby'])) {
        $lat = (float)($_GET['lat']??0); $lng = (float)($_GET['lng']??0);
        if (!$lat||!$lng) jsonOut(false,'lat/lng required');
        if (!validLatLng($lat,$lng)) jsonOut(false,'Invalid lat/lng.');
        $rows = dbAll("SELECT ".STATION_COLUMNS.",(ST_Distance_Sphere(geo_point, ST_SRID(POINT(?,?),4326))/1000) AS distance FROM stations HAVING distance<=50 ORDER BY distance LIMIT 10",[$lng,$lat]);
        jsonOut(true,'ok',$rows);
    }
    // Filtered list
    $where=[]; $p=[];
    if (!empty($_GET['status']))  { $where[]='status=?';        $p[]=$_GET['status']; }
    if (!empty($_GET['type']))    { $where[]='charging_type=?'; $p[]=$_GET['type']; }
    if (!empty($_GET['city']))    { $where[]='city LIKE ?';     $p[]='%'.$_GET['city'].'%'; }
    if (!empty($_GET['barangay'])){ $where[]='barangay LIKE ?'; $p[]='%'.$_GET['barangay'].'%'; }
    if (!empty($_GET['q'])) {
        $where[]='(station_name LIKE ? OR address LIKE ? OR city LIKE ? OR barangay LIKE ? OR operator LIKE ?)';
        $s='%'.$_GET['q'].'%'; $p=array_merge($p,[$s,$s,$s,$s,$s]);
    }
    $sql = 'SELECT station_id,station_name,address,city,barangay,latitude,longitude,status,charging_type,power_capacity,available_ports,total_ports,price_per_kwh,operator FROM stations'.($where?' WHERE '.implode(' AND ',$where):'').' ORDER BY station_name';
    $rows = dbAll($sql,$p);
    $favIds = isUser() ? getFavoriteIds(currentUserId()) : [];
    foreach ($rows as &$row) $row['is_favorite'] = in_array($row['station_id'],$favIds);
    jsonOut(true,'ok',$rows);
}

if ($method === 'POST') {
    if (!isAdmin()) jsonOut(false,'Admin only',null,403);
    requireCsrf();
    $d = $_POST;
    if (empty($d['station_name'])||empty($d['city'])||empty($d['latitude'])||empty($d['longitude'])) jsonOut(false,'Required fields missing');
    if (!validLatLng((float)$d['latitude'],(float)$d['longitude'])) jsonOut(false,'Latitude must be -90..90 and longitude -180..180.');
    $id = dbQuery('INSERT INTO stations (station_name,address,city,barangay,latitude,longitude,status,charging_type,power_capacity,available_ports,total_ports,price_per_kwh,operator) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?)',
        [clean($d['station_name']),clean($d['address']??''),clean($d['city']),clean($d['barangay']??''),floatVal($d['latitude']),floatVal($d['longitude']),
         clean($d['status']??'available'),clean($d['charging_type']??'AC'),floatVal($d['power_capacity']??7.4),
         intVal($d['available_ports']??2),intVal($d['total_ports']??2),floatVal($d['price_per_kwh']??12),clean($d['operator']??'')]);
    logHistory(currentUserId(),'STATION_CREATED','Station: '.clean($d['station_name']));
    jsonOut(true,'Station created',['station_id'=>dbLastId()],201);
}

if ($method === 'PUT') {
    if (!isAdmin()) jsonOut(false,'Admin only',null,403);
    parse_str(file_get_contents('php://input'),$d);
    requireCsrf($d);
    $id = intVal($d['station_id']??0);
    if (!$id) jsonOut(false,'station_id required');
    if (!validLatLng((float)($d['latitude']??0),(float)($d['longitude']??0))) jsonOut(false,'Latitude must be -90..90 and longitude -180..180.');
    dbQuery('UPDATE stations SET station_name=?,address=?,city=?,barangay=?,latitude=?,longitude=?,status=?,charging_type=?,power_capacity=?,available_ports=?,total_ports=?,price_per_kwh=?,operator=? WHERE station_id=?',
        [clean($d['station_name']),clean($d['address']),clean($d['city']),clean($d['barangay']??''),floatVal($d['latitude']),floatVal($d['longitude']),
         clean($d['status']),clean($d['charging_type']),floatVal($d['power_capacity']),intVal($d['available_ports']),
         intVal($d['total_ports']),floatVal($d['price_per_kwh']),clean($d['operator']),$id]);
    logHistory(currentUserId(),'STATION_UPDATED','Station #'.$id);
    jsonOut(true,'Station updated');
}

if ($method === 'DELETE') {
    if (!isAdmin()) jsonOut(false,'Admin only',null,403);
    parse_str(file_get_contents('php://input'),$d);
    requireCsrf($d);
    $id = intVal($d['station_id']??$_GET['station_id']??0);
    if (!$id) jsonOut(false,'station_id required');
    dbQuery('DELETE FROM stations WHERE station_id=?',[$id]);
    logHistory(currentUserId(),'STATION_DELETED','Station #'.$id);
    jsonOut(true,'Station deleted');
}
jsonOut(false,'Method not allowed',null,405);
