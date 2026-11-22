<?php
require_once '../config/config.php';
header('Content-Type: application/json; charset=UTF-8');
if (!isAdmin()) jsonOut(false,'Admin only',null,403);
$method = $_SERVER['REQUEST_METHOD'];
if ($method==='GET') { jsonOut(true,'ok',getSettings()); }
if ($method==='POST') {
    requireCsrf();
    if (!validEmail($_POST['contact_email']??'')) jsonOut(false,'Please enter a valid contact email.');
    $ex = dbOne('SELECT setting_id FROM settings LIMIT 1');
    $d  = [
        'site_name'            => sanitize($_POST['site_name']??'STARQE'),
        'contact_email'        => cleanEmail($_POST['contact_email']??''),
        'default_price'        => floatVal($_POST['default_price']??12),
        'maintenance_mode'     => intVal($_POST['maintenance_mode']??0),
        'booking_advance_days' => intVal($_POST['booking_advance_days']??7),
        'max_booking_hours'    => intVal($_POST['max_booking_hours']??8),
    ];
    if ($ex) {
        dbQuery('UPDATE settings SET site_name=?,contact_email=?,default_price=?,maintenance_mode=?,booking_advance_days=?,max_booking_hours=? WHERE setting_id=?',
            array_merge(array_values($d),[$ex['setting_id']]));
    } else {
        dbQuery('INSERT INTO settings (site_name,contact_email,default_price,maintenance_mode,booking_advance_days,max_booking_hours) VALUES (?,?,?,?,?,?)',array_values($d));
    }
    logHistory(currentUserId(),'SETTINGS_UPDATED','System settings saved');
    jsonOut(true,'Settings saved.');
}
jsonOut(false,'Method not allowed',null,405);
