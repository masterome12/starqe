<?php
require_once '../config/config.php';
header('Content-Type: application/json; charset=UTF-8');

$method = $_SERVER['REQUEST_METHOD'];

if ($method === 'GET') {
    // Barangay reference list — powers the admin Barangay datalist and
    // planner-facing coverage views. Small (≈46 rows), safe to return whole.
    if (!empty($_GET['barangays'])) {
        $where=[]; $p=[];
        if (!empty($_GET['city'])) { $where[]='city=?'; $p[]=$_GET['city']; }
        $sql = 'SELECT barangay_id,city,name,population,area_km2,ev_registrations FROM barangays'.($where?' WHERE '.implode(' AND ',$where):'').' ORDER BY city,name';
        jsonOut(true,'ok',dbAll($sql,$p));
    }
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
    $baseSql = 'SELECT station_id,station_name,address,city,barangay,latitude,longitude,status,charging_type,power_capacity,available_ports,total_ports,price_per_kwh,operator FROM stations'.($where?' WHERE '.implode(' AND ',$where):'');

    // Pagination only kicks in when ?page is explicitly passed, so existing
    // callers (public map, home page) keep getting the flat array they
    // already expect; admin UIs that scale with the Pasig/Manila rollout
    // opt in by sending page/per_page.
    if (!empty($_GET['page'])) {
        $page   = max(1, intVal($_GET['page']));
        $perPage= max(1, min(200, intVal($_GET['per_page']??50)));
        $total  = (int)dbOne('SELECT COUNT(*) c FROM stations'.($where?' WHERE '.implode(' AND ',$where):''),$p)['c'];
        $rows   = dbAll($baseSql.' ORDER BY station_name LIMIT '.$perPage.' OFFSET '.(($page-1)*$perPage), $p);
        $favIds = isUser() ? getFavoriteIds(currentUserId()) : [];
        foreach ($rows as &$row) $row['is_favorite'] = in_array($row['station_id'],$favIds);
        jsonOut(true,'ok',['rows'=>$rows,'total'=>$total,'page'=>$page,'per_page'=>$perPage,'pages'=>(int)ceil($total/$perPage)]);
    }

    $rows = dbAll($baseSql.' ORDER BY station_name',$p);
    $favIds = isUser() ? getFavoriteIds(currentUserId()) : [];
    foreach ($rows as &$row) $row['is_favorite'] = in_array($row['station_id'],$favIds);
    jsonOut(true,'ok',$rows);
}

if ($method === 'POST') {
    requireApiAdmin();
    requireCsrf();
    $d = $_POST;
    if (empty($d['station_name'])||empty($d['city'])||empty($d['latitude'])||empty($d['longitude'])) jsonOut(false,'Required fields missing');
    if (!validLatLng((float)$d['latitude'],(float)$d['longitude'])) jsonOut(false,'Latitude must be -90..90 and longitude -180..180.');
    if (isset($d['status']) && !in_array($d['status'],STATION_STATUSES,true))            jsonOut(false,'Invalid status.');
    if (isset($d['charging_type']) && !in_array($d['charging_type'],CHARGING_TYPES,true)) jsonOut(false,'Invalid charging type.');
    if (intVal($d['available_ports']??2) > intVal($d['total_ports']??2)) jsonOut(false,'Available ports cannot exceed total ports.');
    if (mb_strlen((string)($d['station_name']??'')) > 180) jsonOut(false,'Station name is too long (max 180 characters).');
    $city = sanitize($d['city']); $barangay = sanitize($d['barangay']??'');
    $barangayId = resolveBarangayId($city,$barangay);
    $new = ['station_name'=>sanitize($d['station_name']),'address'=>sanitize($d['address']??''),'city'=>$city,'barangay'=>$barangay,
        'latitude'=>floatVal($d['latitude']),'longitude'=>floatVal($d['longitude']),'status'=>sanitize($d['status']??'available'),
        'charging_type'=>sanitize($d['charging_type']??'AC'),'power_capacity'=>floatVal($d['power_capacity']??7.4),
        'available_ports'=>intVal($d['available_ports']??2),'total_ports'=>intVal($d['total_ports']??2),
        'price_per_kwh'=>floatVal($d['price_per_kwh']??12),'operator'=>sanitize($d['operator']??'')];
    dbQuery('INSERT INTO stations (station_name,address,city,barangay,barangay_id,latitude,longitude,status,charging_type,power_capacity,available_ports,total_ports,price_per_kwh,operator) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?)',
        [$new['station_name'],$new['address'],$new['city'],$new['barangay'],$barangayId,$new['latitude'],$new['longitude'],
         $new['status'],$new['charging_type'],$new['power_capacity'],$new['available_ports'],$new['total_ports'],$new['price_per_kwh'],$new['operator']]);
    $id = dbLastId();
    logHistory(currentUserId(),'STATION_CREATED','Station: '.$new['station_name'],['after'=>$new]);
    jsonOut(true,'Station created',['station_id'=>$id],201);
}

if ($method === 'PUT') {
    requireApiAdmin();
    parse_str(file_get_contents('php://input'),$d);
    requireCsrf($d);
    $id = intVal($d['station_id']??0);
    if (!$id) jsonOut(false,'station_id required');
    $before = dbOne('SELECT '.STATION_COLUMNS.' FROM stations WHERE station_id=?',[$id]);
    if (!$before) jsonOut(false,'Station not found',null,404);

    // This is a full-row UPDATE, so every omitted key used to be written
    // back as '' or 0 — a PUT carrying only station_id silently blanked
    // the station's name, address, city, ports and price and still
    // answered "Station updated". Missing keys now fall back to the
    // stored value, and the fields that must be present are required.
    foreach (['station_name','address','city','status','charging_type'] as $req) {
        if (!isset($d[$req]) || trim((string)$d[$req]) === '') {
            jsonOut(false, 'Missing required field: '.$req);
        }
    }
    $val = fn(string $k) => $d[$k] ?? $before[$k];
    if (!in_array($d['status'],STATION_STATUSES,true))      jsonOut(false,'Invalid status.');
    if (!in_array($d['charging_type'],CHARGING_TYPES,true)) jsonOut(false,'Invalid charging type.');

    $city = sanitize($val('city')); $barangay = sanitize($val('barangay'));
    $barangayId = resolveBarangayId($city,$barangay);
    $after = ['station_name'=>sanitize($val('station_name')),'address'=>sanitize($val('address')),'city'=>$city,'barangay'=>$barangay,
        'latitude'=>floatVal($val('latitude')),'longitude'=>floatVal($val('longitude')),'status'=>sanitize($val('status')),
        'charging_type'=>sanitize($val('charging_type')),'power_capacity'=>floatVal($val('power_capacity')),
        'available_ports'=>intVal($val('available_ports')),'total_ports'=>intVal($val('total_ports')),
        'price_per_kwh'=>floatVal($val('price_per_kwh')),'operator'=>sanitize($val('operator'))];
    if (!validLatLng($after['latitude'],$after['longitude'])) jsonOut(false,'Latitude must be -90..90 and longitude -180..180.');
    if ($after['total_ports'] < 0 || $after['available_ports'] < 0) jsonOut(false,'Port counts cannot be negative.');
    if ($after['total_ports'] > 255 || $after['available_ports'] > 255) jsonOut(false,'Port counts cannot exceed 255.');
    if ($after['available_ports'] > $after['total_ports']) jsonOut(false,'Available ports cannot exceed total ports.');
    if ($after['price_per_kwh'] < 0 || $after['power_capacity'] < 0) jsonOut(false,'Price and capacity cannot be negative.');
    dbQuery('UPDATE stations SET station_name=?,address=?,city=?,barangay=?,barangay_id=?,latitude=?,longitude=?,status=?,charging_type=?,power_capacity=?,available_ports=?,total_ports=?,price_per_kwh=?,operator=? WHERE station_id=?',
        [$after['station_name'],$after['address'],$after['city'],$after['barangay'],$barangayId,$after['latitude'],$after['longitude'],
         $after['status'],$after['charging_type'],$after['power_capacity'],$after['available_ports'],
         $after['total_ports'],$after['price_per_kwh'],$after['operator'],$id]);
    $changed = diffFields($before,$after);
    logHistory(currentUserId(),'STATION_UPDATED','Station #'.$id.': '.$after['station_name'], $changed ? ['changed'=>$changed] : null);
    jsonOut(true,'Station updated');
}

if ($method === 'DELETE') {
    requireApiAdmin();
    parse_str(file_get_contents('php://input'),$d);
    requireCsrf($d);
    $id = intVal($d['station_id']??$_GET['station_id']??0);
    if (!$id) jsonOut(false,'station_id required');
    $before = dbOne('SELECT '.STATION_COLUMNS.' FROM stations WHERE station_id=?',[$id]);
    if (!$before) jsonOut(false,'Station not found',null,404);
    // Bookings are deleted along with their station (foreign key cascade),
    // which would silently remove customers' bookings and past revenue.
    if (dbOne('SELECT 1 FROM bookings WHERE station_id=? LIMIT 1',[$id])) {
        jsonOut(false,'This station has bookings, so deleting it would erase those records. Set it to Maintenance instead.',null,409);
    }
    dbQuery('DELETE FROM stations WHERE station_id=?',[$id]);
    logHistory(currentUserId(),'STATION_DELETED','Station #'.$id.($before?': '.$before['station_name']:''), $before ? ['before'=>$before] : null);
    jsonOut(true,'Station deleted');
}
jsonOut(false,'Method not allowed',null,405);
