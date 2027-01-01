<?php
// ============================================================
// STARQE - Geocode proxy (used by map.php's Directions panel to
// resolve a typed start address into coordinates).
//
// Proxied server-side rather than called from the browser so we
// can attach the identifying User-Agent Nominatim's usage policy
// requires, keep the upstream URL out of client code, and apply
// a minimal per-session throttle instead of letting every client
// hit the public endpoint at will.
// ============================================================
require_once '../config/config.php';
header('Content-Type: application/json; charset=UTF-8');

// POST, so the address someone types stays out of the web server's log.
if ($_SERVER['REQUEST_METHOD'] !== 'POST') jsonOut(false,'Method not allowed',null,405);
requireCsrf();

$q = trim(is_string($_POST['q'] ?? null) ? $_POST['q'] : '');
if ($q === '')        jsonOut(false,'Search query required.');
if (mb_strlen($q)>120) jsonOut(false,'Search query is too long.');

// Nominatim's usage policy caps unauthenticated use at ~1 request/second.
$last = $_SESSION['_geocode_last'] ?? 0;
if ((microtime(true) - $last) < 1.0) {
    jsonOut(false,'Searching too fast — please wait a moment and try again.',null,429);
}
$_SESSION['_geocode_last'] = microtime(true);

$url = 'https://nominatim.openstreetmap.org/search?format=json&limit=5&countrycodes=ph&q=' . urlencode($q);
$ctx = stream_context_create(['http' => [
    'header'  => 'User-Agent: STARQE-EV-Locator/1.0 (' . getSettings()['contact_email'] . ")\r\n",
    'timeout' => 6,
]]);

$raw = @file_get_contents($url, false, $ctx);
if ($raw === false) jsonOut(false,'Location search is temporarily unavailable.',null,502);

$results = json_decode($raw, true);
if (!is_array($results)) jsonOut(false,'Location search is temporarily unavailable.',null,502);

$out = array_map(fn($r) => [
    'label' => $r['display_name'],
    'lat'   => (float)$r['lat'],
    'lng'   => (float)$r['lon'],
], array_slice($results, 0, 5));

jsonOut(true,'ok',$out);
