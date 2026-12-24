<?php
require_once '../config/config.php';
header('Content-Type: application/json; charset=UTF-8');
requireApiLogin();
if (!isUser()) jsonOut(false,'Login required',null,401);
$method = $_SERVER['REQUEST_METHOD'];
if ($method==='GET') {
    jsonOut(true,'ok',dbAll('SELECT f.*,s.station_name,s.address,s.city,s.status,s.charging_type,s.available_ports,s.total_ports,s.price_per_kwh,s.latitude,s.longitude,s.operator FROM favorites f JOIN stations s ON f.station_id=s.station_id WHERE f.user_id=? ORDER BY f.created_at DESC',[currentUserId()]));
}
if ($method==='POST') {
    requireCsrf();
    $sid = intVal($_POST['station_id']??0);
    if (!$sid) jsonOut(false,'station_id required.');
    if (!dbOne('SELECT 1 FROM stations WHERE station_id=?',[$sid])) jsonOut(false,'Station not found.',null,404);
    $ex = dbOne('SELECT favorite_id FROM favorites WHERE user_id=? AND station_id=?',[currentUserId(),$sid]);
    if ($ex) {
        dbQuery('DELETE FROM favorites WHERE user_id=? AND station_id=?',[currentUserId(),$sid]);
        logHistory(currentUserId(),'FAVORITE_REMOVED',"Station #$sid removed from favorites");
        jsonOut(true,'Removed from favorites',['action'=>'removed','station_id'=>$sid]);
    }
    dbQuery('INSERT INTO favorites (user_id,station_id) VALUES (?,?)',[currentUserId(),$sid]);
    logHistory(currentUserId(),'FAVORITE_ADDED',"Station #$sid added to favorites");
    jsonOut(true,'Added to favorites',['action'=>'added','station_id'=>$sid]);
}
jsonOut(false,'Method not allowed',null,405);
