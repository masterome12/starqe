<?php
require_once '../config/config.php';
header('Content-Type: application/json; charset=UTF-8');
requireApiAdmin();
$method = $_SERVER['REQUEST_METHOD'];
if ($method==='GET') { jsonOut(true,'ok',getSettings()); }
if ($method==='POST') {
    requireCsrf();
    if (!validEmail($_POST['contact_email']??'')) jsonOut(false,'Please enter a valid contact email.');
    // These were only range-limited by the form's min/max attributes. Saving
    // max_booking_hours=0 made api/bookings.php reject every booking with
    // "Duration must be 1-0 hours", and a negative advance window made the
    // date picker refuse every selectable date.
    $name  = sanitize($_POST['site_name'] ?? 'STARQE');
    $price = (float)($_POST['default_price'] ?? 12);
    $days  = (int)($_POST['booking_advance_days'] ?? 7);
    $hours = (int)($_POST['max_booking_hours'] ?? 8);
    if ($name === '')            jsonOut(false,'Site name is required.');
    if (mb_strlen($name) > 100)  jsonOut(false,'Site name is too long (max 100 characters).');
    if (mb_strlen((string)($_POST['contact_email'] ?? '')) > 180) jsonOut(false,'Contact email is too long.');
    if ($price < 0 || $price > 9999)  jsonOut(false,'Default price must be between 0 and 9999.');
    if ($days  < 1 || $days  > 30)    jsonOut(false,'Advance booking window must be 1-30 days.'); // same limit as the form
    if ($hours < 1 || $hours > 24)    jsonOut(false,'Max booking hours must be 1-24.');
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
