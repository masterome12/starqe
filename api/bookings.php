<?php
require_once '../config/config.php';
header('Content-Type: application/json; charset=UTF-8');
requireApiLogin();
sweepStaleBookings();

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
    $status = sanitize($_GET['status']??'');
    $w = $status ? 'AND b.status=?' : '';
    // ?active=1: everything still upcoming, whether approved yet or not.
    if (!empty($_GET['active'])) $w .= " AND b.status IN ('pending','confirmed')";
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
    if (mb_strlen($notes) > 500) jsonOut(false,'Notes are too long (max 500 characters).');

    // Validate the shapes before anything reaches a DATE/TIME column —
    // otherwise a value like "99:99" reaches the INSERT and MySQL raises
    // an exception instead of this returning a usable message.
    $dateObj = DateTime::createFromFormat('Y-m-d', $date);
    if (!$dateObj || $dateObj->format('Y-m-d') !== $date) jsonOut(false,'Please choose a valid date.');
    if (!preg_match('/^([01]\d|2[0-3]):([0-5]\d)(:[0-5]\d)?$/',$time)) jsonOut(false,'Please choose a valid time.');
    $time = substr($time,0,5) . ':00';

    // Compare the full start datetime, not just the date: checking the
    // date alone let someone book 00:30 today at 23:00 tonight.
    $start = new DateTime("$date " . substr($time,0,5));
    if ($start < new DateTime()) jsonOut(false,'That time has already passed. Choose a later slot.');

    $s = dbOne('SELECT * FROM stations WHERE station_id=?',[$sid]);
    if (!$s) jsonOut(false,'Station not found.',null,404);
    if ($s['status']==='maintenance') jsonOut(false,'Station is under maintenance.');
    if ($s['status']==='full')        jsonOut(false,'This station is full right now. Please choose another one.');
    $cfg = getSettings();
    if ($dur<1||$dur>$cfg['max_booking_hours']) jsonOut(false,'Duration must be 1–'.$cfg['max_booking_hours'].' hours.');

    // The booking window was previously enforced only as the date input's
    // `max` attribute, so a direct POST could reserve slots years out.
    $advance = max(1,(int)$cfg['booking_advance_days']);
    $limit   = (new DateTime('today'))->modify("+$advance days")->setTime(23,59,59);
    if ($start > $limit) jsonOut(false,"You can only book up to $advance days ahead.");

    // Check and insert as one unit. Locking the station row makes a second
    // request for the same station wait until this one has written its
    // booking; without it, both could see the last port as free. Bookings
    // at other stations are unaffected.
    $db = getDB();
    $db->beginTransaction();
    $locked = dbOne('SELECT total_ports FROM stations WHERE station_id=? FOR UPDATE',[$sid]);
    if (!$locked || !slotHasFreePort($sid, max(1,(int)$locked['total_ports']), $start, $dur)) {
        $db->rollBack();
        jsonOut(false,'All ports at this station are booked for that time. Choose a different slot.');
    }
    $total = round($s['power_capacity']*$s['price_per_kwh']*$dur,2);
    $ref   = genRef('STQ');
    dbQuery('INSERT INTO bookings (user_id,station_id,booking_date,booking_time,duration_hours,total_amount,status,reference_no,notes) VALUES (?,?,?,?,?,?,\'pending\',?,?)',
        [currentUserId(),$sid,$date,$time,$dur,$total,$ref,$notes]);
    $bid = dbLastId();
    $db->commit();
    logHistory(currentUserId(),'BOOKING_CREATED',"Booking $ref at station #$sid");
    $booking = dbOne('SELECT b.*,s.station_name,s.city,s.charging_type FROM bookings b JOIN stations s ON b.station_id=s.station_id WHERE b.booking_id=?',[$bid]);
    jsonOut(true,"Booking request sent and awaiting approval. Ref: $ref",$booking,201);
}

if ($method === 'PUT') {
    parse_str(file_get_contents('php://input'),$d);
    requireCsrf($d);
    $id     = intVal($d['booking_id']??0);
    $status = clean($d['status']??'');
    if (!$id||!$status) jsonOut(false,'booking_id and status required.');
    $b = dbOne('SELECT * FROM bookings WHERE booking_id=?',[$id]);
    if (!$b) jsonOut(false,'Not found.',null,404);
    if (!in_array($status,['pending','confirmed','cancelled','completed'])) jsonOut(false,'Invalid status.');
    if (!isAdmin()) {
        if ((int)$b['user_id']!==currentUserId()) jsonOut(false,'Forbidden',null,403);
        if ($status!=='cancelled') jsonOut(false,'Users may only cancel.');
        // Only a still-active booking can be cancelled. Without this a
        // user could PUT status=cancelled on their own *completed*
        // booking, dropping it out of the revenue totals (which sum
        // 'confirmed'+'completed') and erasing what they were billed.
        if (!in_array($b['status'],['pending','confirmed'])) {
            jsonOut(false,'This booking can no longer be cancelled.',null,409);
        }
    }
    if ($b['status']===$status) jsonOut(true,'Booking already '.$status.'.');
    // Reviving a cancelled or completed booking takes a port again, so it
    // has to pass the same check as a new one.
    $active = ['pending','confirmed'];
    $db = getDB();
    $db->beginTransaction();
    if (in_array($status,$active,true) && !in_array($b['status'],$active,true)) {
        $st = dbOne('SELECT total_ports FROM stations WHERE station_id=? FOR UPDATE',[(int)$b['station_id']]);
        $at = new DateTime($b['booking_date'].' '.$b['booking_time']);
        if (!slotHasFreePort((int)$b['station_id'], max(1,(int)$st['total_ports']), $at, (int)$b['duration_hours'], $id)) {
            $db->rollBack();
            jsonOut(false,'That slot has since been taken, so this booking cannot be reopened.',null,409);
        }
    }
    dbQuery('UPDATE bookings SET status=? WHERE booking_id=?',[$status,$id]);
    $db->commit();
    logHistory(currentUserId(),'BOOKING_STATUS',"Booking #$id → $status");
    jsonOut(true,'Booking updated.');
}
jsonOut(false,'Method not allowed',null,405);
