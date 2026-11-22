<?php
require_once '../config/config.php';
header('Content-Type: application/json; charset=UTF-8');
if (!isAdmin()) jsonOut(false,'Admin only',null,403);

// Coverage-gap view for urban planning: every reference barangay, how
// many stations/ports it has, and station density per 10,000 residents.
// Left-joined from `barangays` (not `stations`) so a barangay with zero
// stations still shows up as a gap, instead of only barangays that
// already have a station appearing in the list.
if (!empty($_GET['coverage'])) {
    $rows = dbAll("SELECT b.barangay_id,b.city,b.name,b.population,b.area_km2,b.ev_registrations,
            COUNT(s.station_id) AS station_count,
            COALESCE(SUM(s.total_ports),0) AS total_ports,
            ROUND(COUNT(s.station_id)/(b.population/10000),3) AS stations_per_10k
        FROM barangays b
        LEFT JOIN stations s ON s.barangay_id = b.barangay_id
        GROUP BY b.barangay_id
        ORDER BY station_count ASC, b.population DESC");

    // Scope counters, so the page can state plainly how much of the
    // network this analysis actually covers. Without this the planner
    // sees "5 stations mapped" against a 41-station network and can't
    // tell whether the rest are gaps, errors, or simply out of scope.
    $totalStations = (int)(dbOne('SELECT COUNT(*) c FROM stations')['c'] ?? 0);
    $inScope       = (int)(dbOne('SELECT COUNT(*) c FROM stations WHERE barangay_id IS NOT NULL')['c'] ?? 0);
    $unassigned    = dbAll("SELECT city, COUNT(*) cnt FROM stations s
        WHERE s.barangay_id IS NULL
          AND EXISTS (SELECT 1 FROM barangays b WHERE LOWER(TRIM(b.city))=LOWER(TRIM(s.city)))
        GROUP BY city");

    jsonOut(true,'ok',[
        'rows'  => $rows,
        'scope' => [
            'total_stations'    => $totalStations,
            'in_scope'          => $inScope,
            'outside_scope'     => $totalStations - $inScope,
            'unassigned_in_city'=> $unassigned,
            'cities'            => array_column(dbAll('SELECT DISTINCT city FROM barangays ORDER BY city'),'city'),
        ],
    ]);
}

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

jsonOut(true,'ok',[
    'totals' => [
        'users'              => (int)(dbOne('SELECT COUNT(*) c FROM users')['c']??0),
        'stations'           => (int)(dbOne('SELECT COUNT(*) c FROM stations')['c']??0),
        'bookings'           => (int)(dbOne('SELECT COUNT(*) c FROM bookings')['c']??0),
        'revenue'            => (float)(dbOne("SELECT COALESCE(SUM(total_amount),0) r FROM bookings WHERE status IN ('confirmed','completed')")['r']??0),
        'available_stations' => (int)(dbOne("SELECT COUNT(*) c FROM stations WHERE status='available'")['c']??0),
        'new_users_month'    => (int)(dbOne("SELECT COUNT(*) c FROM users WHERE MONTH(created_at)=MONTH(NOW()) AND YEAR(created_at)=YEAR(NOW())")['c']??0),
        'bookings_month'     => (int)(dbOne("SELECT COUNT(*) c FROM bookings WHERE MONTH(created_at)=MONTH(NOW()) AND YEAR(created_at)=YEAR(NOW())")['c']??0),
        'pending_reports'    => (int)(dbOne("SELECT COUNT(*) c FROM reports WHERE status='pending'")['c']??0),
        'pending_bookings'   => (int)(dbOne("SELECT COUNT(*) c FROM bookings WHERE status='pending'")['c']??0),
    ],
    'revenue_chart'  => dbAll("SELECT $grp period, COALESCE(SUM(total_amount),0) revenue, COUNT(*) count FROM bookings WHERE status IN ('confirmed','completed') $limit GROUP BY $grp ORDER BY period"),
    'station_usage'  => dbAll("SELECT s.station_name, COUNT(b.booking_id) bookings, COALESCE(SUM(b.total_amount),0) revenue FROM bookings b JOIN stations s ON b.station_id=s.station_id WHERE b.status IN ('confirmed','completed') GROUP BY b.station_id ORDER BY bookings DESC LIMIT 10"),
    'peak_hours'     => dbAll("SELECT HOUR(booking_time) hour, COUNT(*) count FROM bookings GROUP BY HOUR(booking_time) ORDER BY hour"),
    'station_status' => dbAll("SELECT status, COUNT(*) cnt FROM stations GROUP BY status"),
]);
