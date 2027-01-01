<?php
/**
 * Loads storage/online/data.sql into the Postgres database in DATABASE_URL.
 *
 *   php -d extension=pdo_pgsql tools/load-online.php
 *
 * All or nothing, and only into an empty database, so it cannot overwrite
 * what people have done online.
 */
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require __DIR__ . '/../includes/hosted.php';
$url = getenv('DATABASE_URL_UNPOOLED') ?: getenv('DATABASE_URL');
if (!$url) { fwrite(STDERR, "Set DATABASE_URL first.\n"); exit(1); }
$db = pgConnect($url);
if ($db->query("SELECT COUNT(*) FROM pg_tables WHERE schemaname='public'")->fetchColumn() > 0) {
    fwrite(STDERR, "That database already has tables. Nothing changed.\n"); exit(1);
}
$db->exec(file_get_contents(__DIR__ . '/../storage/online/data.sql'));
foreach (['users', 'stations', 'bookings', 'kb_entries'] as $t) echo "$t ", $db->query("SELECT COUNT(*) FROM $t")->fetchColumn(), "\n";
