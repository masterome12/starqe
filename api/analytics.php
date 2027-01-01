<?php
require_once '../config/config.php';
header('Content-Type: application/json; charset=UTF-8');
requireApiAdmin();

$period = clean($_GET['period']??'month');
$limit  = match($period) {
    'week' => "AND created_at >= DATE_SUB(NOW(), INTERVAL 7 DAY)",
    'year' => "AND created_at >= DATE_SUB(NOW(), INTERVAL 12 MONTH)",
    default=> "AND created_at >= DATE_SUB(NOW(), INTERVAL 30 DAY)"
};
$grp = match($period) {
    'year' => "DATE_FORMAT(created_at,'%Y-%m')",
    default=> "DATE(created_at)"
};

$month    = 'MONTH(created_at)=MONTH(NOW()) AND YEAR(created_at)=YEAR(NOW())';
$users    = dbOne("SELECT COUNT(*) total, SUM($month) AS month FROM users");
$stations = dbOne("SELECT COUNT(*) total, SUM(status='available') available FROM stations");
$bookings = dbOne("SELECT COUNT(*) total, SUM($month) AS month, SUM(status='pending') pending,
                          SUM(IF(status IN ('confirmed','completed'),total_amount,0)) revenue FROM bookings");

jsonOut(true,'ok',[
    'totals' => [
        'users'              => (int)$users['total'],
        'stations'           => (int)$stations['total'],
        'bookings'           => (int)$bookings['total'],
        'revenue'            => (float)$bookings['revenue'],
        'available_stations' => (int)$stations['available'],
        'new_users_month'    => (int)$users['month'],
        'bookings_month'     => (int)$bookings['month'],
        'pending_reports'    => (int)(dbOne("SELECT COUNT(*) c FROM reports WHERE status='pending'")['c']??0),
        'pending_bookings'   => (int)$bookings['pending'],
    ],
    'revenue_chart'  => dbAll("SELECT $grp period, COALESCE(SUM(total_amount),0) revenue, COUNT(*) count FROM bookings WHERE status IN ('confirmed','completed') $limit GROUP BY $grp ORDER BY period"),
    'station_usage'  => dbAll("SELECT s.station_name, COUNT(b.booking_id) bookings, COALESCE(SUM(b.total_amount),0) revenue FROM bookings b JOIN stations s ON b.station_id=s.station_id WHERE b.status IN ('confirmed','completed') GROUP BY s.station_id ORDER BY bookings DESC LIMIT 10"),
    'peak_hours'     => dbAll("SELECT HOUR(booking_time) AS hour, COUNT(*) count FROM bookings GROUP BY HOUR(booking_time) ORDER BY hour"),
    'station_status' => dbAll("SELECT status, COUNT(*) cnt FROM stations GROUP BY status"),
]);
