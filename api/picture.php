<?php
// Profile pictures on a host whose files do not last. Not used on WAMP.
require_once '../config/config.php';
requireApiLogin();
$p = HOSTED ? dbOne('SELECT mime,data FROM profile_pictures WHERE name=?', [(string)($_GET['f'] ?? '')]) : null;
if (!$p) { http_response_code(404); exit; }
header('Content-Type: ' . $p['mime']);
header('X-Content-Type-Options: nosniff');
header('Cache-Control: private, max-age=86400');   // a new picture gets a new name
echo base64_decode($p['data']);
