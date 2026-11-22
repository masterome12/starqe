<?php
require_once '../config/config.php';
header('Content-Type: application/json; charset=UTF-8');
if (!isLoggedIn()) jsonOut(false,'Login required',null,401);

$method = $_SERVER['REQUEST_METHOD'];

if ($method === 'GET') {
    if (!empty($_GET['ref'])) {
        $b = dbOne('SELECT b.*,s.station_name,s.address,s.city,s.charging_type,s.power_capacity,s.price_per_kwh,s.operator,s.latitude,s.longitude FROM bookings b JOIN stations s ON b.station_id=s.station_id WHERE b.reference_no=?',[clean($_GET['ref'])]);
        if (!$b) jsonOut(false,'Not found',null,404);
        if (!isAdmin()&&(int)$b['user_id']!==currentUserId()) jsonOut(false,'Forbidden',null,403);
        jsonOut(true,'ok',$b);
    }
    if (!empty($_GET['id'])) {
        $b = dbOne('SELECT b.*,s.station_name,s.city,s.charging_type,s.power_capacity,s.price_per_kwh FROM bookings b JOIN stations s ON b.station_id=s.station_id WHERE b.booking_id=?',[intVal($_GET['id'])]);
        if (!$b) jsonOut(false,'Not found',null,404);
        if (!isAdmin()&&(int)$b['user_id']!==currentUserId()) jsonOut(false,'Forbidden',null,403);
        jsonOut(true,'ok',$b);
    }
    // The map (SMAP.load()) always wants "my own bookings" as a plain
    // array, regardless of role — an admin is also a station-booking user
    // and the map should show their personal pending booking, not the
    // admin management view. Without this flag, isAdmin() below would
    // route every admin request into the paginated {bookings,total,pages}
    // shape instead, which the map's rendering code can't consume.
    if (isAdmin() && empty($_GET['mine'])) {
        $page = max(1,intVal($_GET['page']??1)); $per=20; $off=($page-1)*$per;
        $w=[]; $p=[];
        if (!empty($_GET['status'])) { $w[]='b.status=?'; $p[]=$_GET['status']; }
        if (!empty($_GET['q'])) { $w[]='(b.reference_no LIKE ? OR u.fullname LIKE ? OR s.station_name LIKE ?)'; $s='%'.$_GET['q'].'%'; $p=array_merge($p,[$s,$s,$s]); }
        $wc = $w ? 'WHERE '.implode(' AND ',$w) : '';
        $rows = dbAll("SELECT b.*,s.station_name,s.city,u.fullname,u.email FROM bookings b JOIN stations s ON b.station_id=s.station_id JOIN users u ON b.user_id=u.user_id $wc ORDER BY b.created_at DESC LIMIT $per OFFSET $off",array_merge($p));
        $tot  = (int)(dbOne("SELECT COUNT(*) c FROM bookings b JOIN stations s ON b.station_id=s.station_id JOIN users u ON b.user_id=u.user_id $wc",$p)['c']??0);
        jsonOut(true,'ok',['bookings'=>$rows,'total'=>$tot,'pages'=>ceil($tot/$per)]);
    }
    $status = clean($_GET['status']??'');
    $w = $status ? 'AND b.status=?' : '';
    $p = $status ? [currentUserId(),$status] : [currentUserId()];
    $rows = dbAll("SELECT b.*,s.station_name,s.city,s.charging_type,s.latitude,s.longitude FROM bookings b JOIN stations s ON b.station_id=s.station_id WHERE b.user_id=? $w ORDER BY b.created_at DESC",$p);
    jsonOut(true,'ok',$rows);
}

if ($method === 'POST') {
    if (!isUser()) jsonOut(false,'Guests cannot book. Please register.');
    requireCsrf();
    $sid  = intVal($_POST['station_id']??0);
    $date = clean($_POST['booking_date']??'');
    $time = clean($_POST['booking_time']??'');
    $dur  = intVal($_POST['duration_hours']??1);
    $notes= sanitize($_POST['notes']??'');
    if (!$sid||!$date||!$time) jsonOut(false,'Station, date, and time are required.');
    if (strtotime($date)<strtotime('today')) jsonOut(false,'Cannot book in the past.');
    $s = dbOne('SELECT * FROM stations WHERE station_id=?',[$sid]);
    if (!$s) jsonOut(false,'Station not found.');
    if ($s['status']==='maintenance') jsonOut(false,'Station is under maintenance.');
    $cfg = getSettings();
    if ($dur<1||$dur>$cfg['max_booking_hours']) jsonOut(false,'Duration must be 1–'.$cfg['max_booking_hours'].' hours.');
    // Slot check
    $conflict = dbOne('SELECT 1 FROM bookings WHERE station_id=? AND booking_date=? AND booking_time=? AND status IN (\'pending\',\'confirmed\')',[$sid,$date,$time]);
    if ($conflict) jsonOut(false,'This slot is already booked. Choose a different time.');
    $total = round($s['power_capacity']*$s['price_per_kwh']*$dur,2);
    $ref   = genRef('STQ');
    dbQuery('INSERT INTO bookings (user_id,station_id,booking_date,booking_time,duration_hours,total_amount,status,reference_no,notes) VALUES (?,?,?,?,?,?,\'pending\',?,?)',
        [currentUserId(),$sid,$date,$time,$dur,$total,$ref,$notes]);
    $bid = dbLastId();
    logHistory(currentUserId(),'BOOKING_CREATED',"Booking $ref at station #$sid");
    $booking = dbOne('SELECT b.*,s.station_name,s.city,s.charging_type FROM bookings b JOIN stations s ON b.station_id=s.station_id WHERE b.booking_id=?',[$bid]);
    jsonOut(true,"Booking confirmed! Ref: $ref",$booking,201);
}

if ($method === 'PUT') {
    parse_str(file_get_contents('php://input'),$d);
    requireCsrf($d);
    $id     = intVal($d['booking_id']??0);
    $status = clean($d['status']??'');
    if (!$id||!$status) jsonOut(false,'booking_id and status required.');
    $b = dbOne('SELECT * FROM bookings WHERE booking_id=?',[$id]);
    if (!$b) jsonOut(false,'Not found.',null,404);
    if (!isAdmin()) {
        if ((int)$b['user_id']!==currentUserId()) jsonOut(false,'Forbidden',null,403);
        if ($status!=='cancelled') jsonOut(false,'Users may only cancel.');
    }
    if (!in_array($status,['pending','confirmed','cancelled','completed'])) jsonOut(false,'Invalid status.');
    dbQuery('UPDATE bookings SET status=? WHERE booking_id=?',[$status,$id]);
    logHistory(currentUserId(),'BOOKING_STATUS',"Booking #$id → $status");
    jsonOut(true,'Booking updated.');
}
jsonOut(false,'Method not allowed',null,405);
