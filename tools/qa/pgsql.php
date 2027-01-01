<?php
// Runs SQL from stdin on the Postgres test database and prints rows as the mysql command does.
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require __DIR__ . '/../../includes/hosted.php';
$db = pgConnect(getenv('DATABASE_URL'));
$last = 0;
foreach (preg_split('/;\s*(?=\S|$)/', stream_get_contents(STDIN), -1, PREG_SPLIT_NO_EMPTY) as $sql) {
    if (trim($sql) === '') continue;
    if (preg_match('/^\s*SELECT LAST_INSERT_ID\(\)/', $sql)) { echo "$last\n"; continue; }
    $rows = $db->query(pgSql($sql))->fetchAll(PDO::FETCH_NUM);
    if (preg_match('/^\s*INSERT/', $sql)) { $last = $rows[0][0] ?? 0; continue; }
    foreach ($rows as $r) echo implode("\t", array_map(fn($v) => $v ?? 'NULL', $r)), "\n";
}
