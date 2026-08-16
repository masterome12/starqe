<?php
require_once '../config/config.php';
header('Content-Type: application/json; charset=UTF-8');
if (!isUser()) jsonOut(false,'Login required',null,401);
$method = $_SERVER['REQUEST_METHOD'];
if ($method==='GET') {
    jsonOut(true,'ok',dbAll('SELECT f.*,s.station_name,s.address,s.city,s.status,s.charging_type,s.available_ports,s.total_ports,s.price_per_kwh,s.latitude,s.longitude,s.operator FROM favorites f JOIN stations s ON f.station_id=s.station_id WHERE f.user_id=? ORDER BY f.created_at DESC',[currentUserId()]));
}
if ($method==='POST') {
    $sid = intVal($_POST['station_id']??0);
    if (!$sid) jsonOut(false,'station_id required.');
    $ex = dbOne('SELECT favorite_id FROM favorites WHERE user_id=? AND station_id=?',[currentUserId(),$sid]);
    if ($ex) { dbQuery('DELETE FROM favorites WHERE user_id=? AND station_id=?',[currentUserId(),$sid]); jsonOut(true,'Removed from favorites',['action'=>'removed']); }
    dbQuery('INSERT INTO favorites (user_id,station_id) VALUES (?,?)',[currentUserId(),$sid]);
    jsonOut(true,'Added to favorites',['action'=>'added']);
}
jsonOut(false,'Method not allowed',null,405);
