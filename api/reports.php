<?php
require_once '../config/config.php';
header('Content-Type: application/json; charset=UTF-8');
requireApiLogin();
$method = $_SERVER['REQUEST_METHOD'];
if ($method==='GET') {
    // Map layer feed: pending reports plotted at their station's location,
    // so admins can see where complaints are clustering geographically
    // instead of only as rows in a table.
    if (isAdmin() && !empty($_GET['map'])) {
        jsonOut(true,'ok',dbAll("SELECT r.report_id,r.report_type,r.status,r.remarks,r.created_at,
            s.station_id,s.station_name,s.latitude,s.longitude
            FROM reports r JOIN stations s ON r.station_id=s.station_id
            WHERE r.status='pending' ORDER BY r.created_at DESC"));
    }
    if (isAdmin()) {
        $page=max(1,intVal($_GET['page']??1)); $per=20; $off=($page-1)*$per;
        $w=$p=[];
        if (!empty($_GET['status'])) { $w[]='r.status=?'; $p[]=$_GET['status']; }
        $wc=$w?'WHERE '.implode(' AND ',$w):'';
        $rows=dbAll("SELECT r.*,u.fullname,u.email,s.station_name,s.city FROM reports r JOIN users u ON r.user_id=u.user_id JOIN stations s ON r.station_id=s.station_id $wc ORDER BY r.created_at DESC LIMIT $per OFFSET $off",$p);
        $tot=(int)(dbOne("SELECT COUNT(*) c FROM reports r $wc",$p)['c']??0);
        jsonOut(true,'ok',['reports'=>$rows,'total'=>$tot,'pages'=>ceil($tot/$per)]);
    }
    jsonOut(true,'ok',dbAll('SELECT r.*,s.station_name,s.city FROM reports r JOIN stations s ON r.station_id=s.station_id WHERE r.user_id=? ORDER BY r.created_at DESC',[currentUserId()]));
}
if ($method==='POST') {
    if (!isUser()) jsonOut(false,'Guests cannot report.');
    requireCsrf();
    $sid=intVal($_POST['station_id']??0); $type=clean($_POST['report_type']??''); $rem=sanitize($_POST['remarks']??'');
    if (!$sid||!$type) jsonOut(false,'station_id and report_type required.');
    if (!in_array($type,['full','offline','damaged','wrong_info','other'])) jsonOut(false,'Invalid type.');
    // reports.fk_report_station is enforced, so an unknown id raised a
    // constraint violation instead of a 404. api/favorites.php already
    // checks this the same way.
    if (!dbOne('SELECT 1 FROM stations WHERE station_id=?',[$sid])) jsonOut(false,'Station not found.',null,404);
    if (mb_strlen($rem) > 500) jsonOut(false,'Remarks are too long (max 500 characters).');
    dbQuery('INSERT INTO reports (user_id,station_id,report_type,remarks) VALUES (?,?,?,?)',[currentUserId(),$sid,$type,$rem]);
    $rid=dbLastId(); logHistory(currentUserId(),'REPORT_SUBMITTED',"Report #$rid for station #$sid");
    jsonOut(true,'Report submitted. Thank you!',['report_id'=>$rid],201);
}
if ($method==='PUT') {
    if (!isAdmin()) jsonOut(false,'Admin only',null,403);
    parse_str(file_get_contents('php://input'),$d);
    requireCsrf($d);
    $id=intVal($d['report_id']??0); $status=clean($d['status']??''); $note=sanitize($d['admin_note']??'');
    if (!$id||!in_array($status,['approved','rejected','pending'])) jsonOut(false,'Invalid request.');
    if (mb_strlen($note) > 500) jsonOut(false,'The note is too long (max 500 characters).');
    dbQuery('UPDATE reports SET status=?,admin_note=? WHERE report_id=?',[$status,$note,$id]);
    logHistory(currentUserId(),'REPORT_UPDATED',"Report #$id → $status");
    jsonOut(true,'Report updated.');
}
jsonOut(false,'Method not allowed',null,405);
