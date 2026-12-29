<?php
require_once '../config/config.php';
header('Content-Type: application/json; charset=UTF-8');
requireApiLogin();
if (!isUser()) jsonOut(false,'Login required',null,401);
$method = $_SERVER['REQUEST_METHOD'];
if ($method==='POST') {
    requireCsrf();
    $sid = intVal($_POST['station_id']??0);
    if (!$sid) jsonOut(false,'station_id required.');
    if (!dbOne('SELECT 1 FROM stations WHERE station_id=?',[$sid])) jsonOut(false,'Station not found.',null,404);
    if (dbQuery('DELETE FROM favorites WHERE user_id=? AND station_id=?',[currentUserId(),$sid])->rowCount()) {
        logHistory(currentUserId(),'FAVORITE_REMOVED',"Station #$sid removed from favorites");
        jsonOut(true,'Removed from favorites',['action'=>'removed','station_id'=>$sid]);
    }
    // IGNORE: another tab may have saved it a moment ago.
    dbQuery('INSERT IGNORE INTO favorites (user_id,station_id) VALUES (?,?)',[currentUserId(),$sid]);
    logHistory(currentUserId(),'FAVORITE_ADDED',"Station #$sid added to favorites");
    jsonOut(true,'Added to favorites',['action'=>'added','station_id'=>$sid]);
}
jsonOut(false,'Method not allowed',null,405);
