<?php
/**
 * Import the assistant knowledge base from CSV.
 *
 *   php tools/import_kb.php <path-to-csv> [--dry]
 *
 * Idempotent: rows are keyed on `intent`, so re-running updates in place
 * rather than duplicating the corpus. Kept as a script rather than a
 * one-off INSERT dump so the import is repeatable when the source file
 * is revised — 1,100 rows is not something to re-key by hand.
 */
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require __DIR__ . '/../config/config.php';

$path = $argv[1] ?? '';
$dry  = in_array('--dry', $argv ?? [], true);
if ($path === '' || !is_readable($path)) {
    fwrite(STDERR, "usage: php tools/import_kb.php <path-to-csv> [--dry]\n");
    exit(1);
}

// Modules that are planning or account-administration areas. Entries in
// these are withheld from non-admin accounts, which otherwise could read
// a walkthrough of a screen they cannot open.
const KB_ADMIN_MODULES = ['users', 'siting_optimiser', 'coverage_planner'];

$fh = fopen($path, 'r');
if (!$fh) { fwrite(STDERR, "could not open $path\n"); exit(1); }

$header = fgetcsv($fh, 0, ',', '"', '\\');
// Excel writes a UTF-8 BOM ahead of the first header cell, which would
// otherwise make the column name "\xEF\xBB\xBFmodule" and never match.
if ($header) $header[0] = preg_replace('/^\xEF\xBB\xBF/', '', $header[0]);
$cols = array_flip(array_map(fn($h) => strtolower(trim((string)$h)), $header ?: []));
foreach (['module', 'intent', 'question', 'answer'] as $need) {
    if (!isset($cols[$need])) { fwrite(STDERR, "missing column: $need\n"); exit(1); }
}

$ok = 0; $skipped = 0; $seen = [];
while (($r = fgetcsv($fh, 0, ',', '"', '\\')) !== false) {
    $module   = trim((string)($r[$cols['module']]   ?? ''));
    $intent   = trim((string)($r[$cols['intent']]   ?? ''));
    $question = trim((string)($r[$cols['question']] ?? ''));
    $answer   = trim((string)($r[$cols['answer']]   ?? ''));
    if ($module === '' || $intent === '' || $question === '' || $answer === '') { $skipped++; continue; }

    // The source is expected to key every row uniquely. A repeat means
    // the later row silently replaces the earlier one, which is worth
    // reporting rather than absorbing.
    if (isset($seen[$intent])) { fwrite(STDERR, "duplicate intent: $intent\n"); }
    $seen[$intent] = true;

    // sanitize() stores raw text; escaping happens at output, the same
    // rule the rest of the app follows.
    if (!$dry) {
        dbQuery(
            'INSERT INTO kb_entries (module,intent,question,answer,admin_only) VALUES (?,?,?,?,?)
             ON DUPLICATE KEY UPDATE module=VALUES(module), question=VALUES(question),
                                     answer=VALUES(answer), admin_only=VALUES(admin_only)',
            [sanitize($module), sanitize($intent), sanitize($question), sanitize($answer),
             in_array($module, KB_ADMIN_MODULES, true) ? 1 : 0]
        );
    }
    $ok++;
}
fclose($fh);

printf("%s %d entries (%d skipped)\n", $dry ? 'would import' : 'imported', $ok, $skipped);
if (!$dry) {
    $n = (int)(dbOne('SELECT COUNT(*) c FROM kb_entries')['c'] ?? 0);
    $a = (int)(dbOne('SELECT COUNT(*) c FROM kb_entries WHERE admin_only=1')['c'] ?? 0);
    printf("table now holds %d rows (%d admin-only)\n", $n, $a);
    foreach (dbAll('SELECT module, COUNT(*) c FROM kb_entries GROUP BY module ORDER BY module') as $m) {
        printf("  %-22s %d\n", $m['module'], $m['c']);
    }
}
