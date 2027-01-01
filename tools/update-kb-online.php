<?php
/**
 * Copies the assistant's help articles, and the population, size and centre of
 * each planning area, from this computer to the online site.
 *
 *   npx vercel env run -e production -- php -d extension=pdo_pgsql tools/update-kb-online.php
 *
 * Run it from the folder linked to the Vercel project, after changing articles
 * here. It replaces the three article tables in one step, so visitors see
 * either all the old articles or all the new ones. Accounts, stations,
 * bookings and everything else online are left alone.
 * Areas are matched by number, and only their figures change.
 */
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
$url = getenv('DATABASE_URL_UNPOOLED') ?: getenv('DATABASE_URL');
if (!$url) { fwrite(STDERR, "Set DATABASE_URL first.\n"); exit(1); }
// The articles are read from the local MySQL database, as the site does here.
putenv('DATABASE_URL');
unset($_ENV['DATABASE_URL'], $_SERVER['DATABASE_URL']);
require __DIR__ . '/../config/config.php';
if (HOSTED) { fwrite(STDERR, "This must read the local database.\n"); exit(1); }
require __DIR__ . '/../includes/hosted.php';
require __DIR__ . '/../includes/assistant.php';
require __DIR__ . '/kb_index.php';

$new = ['kb_entries'  => dbAll('SELECT kb_id,module,intent,question,answer,admin_only,created_at FROM kb_entries ORDER BY kb_id'),
        'kb_variants' => dbAll('SELECT variant_id,kb_id,question,kind,created_at FROM kb_variants ORDER BY variant_id'),
        'kb_words'    => kbIndexRows()];
if (count($new['kb_entries']) < 1000) { fwrite(STDERR, "Too few articles here. Nothing changed.\n"); exit(1); }

$areas = dbAll('SELECT barangay_id,city,name,population,area_km2,latitude,longitude FROM barangays ORDER BY barangay_id');

$db = pgConnect($url);
$n  = fn(string $t) => (int)$db->query("SELECT COUNT(*) FROM $t")->fetchColumn();
$others = fn() => array_map($n, ['users', 'stations', 'bookings', 'ai_messages']);
foreach (array_keys($new) as $t) echo "$t before: {$n($t)}\n";
$db->beginTransaction();
$before = $others();
$db->exec('DELETE FROM kb_words');
$db->exec('DELETE FROM kb_variants');
$db->exec('DELETE FROM kb_entries');
foreach ($new as $table => $rows) {
    foreach (array_chunk($rows, 500) as $some) {
        $db->exec("INSERT INTO $table (" . implode(',', array_keys($some[0])) . ') VALUES '
            . implode(',', array_map(fn($r) => '(' . implode(',', array_map(fn($v) => $v === null ? 'NULL' : $db->quote((string)$v), $r)) . ')', $some)));
    }
}
foreach (['kb_entries' => 'kb_id', 'kb_variants' => 'variant_id'] as $t => $id) $db->exec("SELECT setval(pg_get_serial_sequence('$t','$id'), (SELECT MAX($id) FROM $t))");
$set = $db->prepare('UPDATE barangays SET name=?, population=?, area_km2=?, latitude=?, longitude=? WHERE barangay_id=? AND city=?');
foreach ($areas as $a) {
    $set->execute([$a['name'], $a['population'], $a['area_km2'], $a['latitude'], $a['longitude'], $a['barangay_id'], $a['city']]);
    if ($set->rowCount() !== 1) { $db->rollBack(); fwrite(STDERR, "{$a['name']}, {$a['city']} is not online under the same number. Nothing changed.\n"); exit(1); }
}
foreach ($new as $t => $rows) if ($n($t) !== count($rows)) { $db->rollBack(); fwrite(STDERR, "$t did not copy fully. Nothing changed.\n"); exit(1); }
if ($others() !== $before) { $db->rollBack(); fwrite(STDERR, "Another table changed. Nothing was saved; run it again.\n"); exit(1); }
$db->commit();
echo count($areas), " planning areas updated\n";
foreach (array_keys($new) as $t) echo "$t now: {$n($t)}\n";
