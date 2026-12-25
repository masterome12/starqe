<?php
/**
 * Does the variant expansion actually improve retrieval?
 *
 *   php tools/test_kb_recall.php
 *
 * Generating 11,000 question forms is only worth the storage if the
 * assistant answers questions it previously could not. This measures
 * that directly: the same probe set is run with the variants table
 * visible and hidden, and the two hit rates are compared.
 *
 * The probes are paraphrases written by hand for this file. None is a
 * stored question and none is a generated variant, so a hit means
 * retrieval generalised rather than recognised its own output.
 */
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require __DIR__ . '/../config/config.php';
require __DIR__ . '/../includes/assistant.php';

// [question as a person might type it, intent it should reach]
$PROBES = [
    ['how to show all logs',                       'history_recent'],
    ['steps to add a station',                     'station_add'],
    ['paano magbook',                              'booking_create'],
    ['is it possible to filter the map',           null],
    ['tell me about the coverage planner',         null],
    ['info on siting optimiser',                   null],
    ['number of stations that are active',         null],
    ['ilan ang users',                             null],
    ['how to export data',                         null],
    ['i need to know booking status',              null],
    ['where to manage stations',                   null],
    ['guide me to add a user',                     null],
    ['help with report generation',                null],
    ['whats the dashboard',                        'dashboard_overview'],
    ['explain live map',                           null],
    ['pwede ba mag cancel',                        null],
    ['what stops me from deleting a station',      null],
    ['total bookings that are cancelled',          null],
    ['which page to see history',                  null],
    ['how come my station is missing',             null],
];

// Noise must stay rejected. Eleven thousand extra rows is eleven
// thousand more chances to match something irrelevant, so this is the
// half of the measurement that can go wrong.
$NOISE = [
    'tell me a joke', 'what is the capital of japan', 'who is the president',
    'whats for lunch', 'asdfghjkl', 'the price of rice in vietnam',
    'my favourite colour is blue', 'sing me a song',
];

// Hit rate alone is too blunt. An answer that arrives with strong
// overlap is stated plainly; a weak one is prefixed with "I am not
// certain this is what you meant". Moving an answer from hedged to
// confident is a real improvement even when the hit rate does not move,
// so all three are measured.
function runSet(array $probes, array $noise): array {
    $hit = 0; $answered = 0; $confident = 0; $ovSum = 0.0; $missed = [];
    foreach ($probes as [$q, $want]) {
        $r = aiKbSearch($q, true);
        if (!$r) { $missed[] = [$q, '(no match)']; continue; }
        $answered++;
        $ovSum += (float)$r['overlap'];
        if ($r['confident']) $confident++;
        if ($want !== null && $r['intent'] !== $want) { $missed[] = [$q, $r['intent'] . ' != ' . $want]; continue; }
        $hit++;
    }
    $false = [];
    foreach ($noise as $q) {
        $r = aiKbSearch($q, true);
        if ($r) $false[] = [$q, $r['intent']];
    }
    return [$hit, $missed, $false, $answered, $confident, $answered ? $ovSum / $answered : 0.0];
}

$report = function (array $r, array $probes, array $noise, bool $detail) {
    [$hit, $miss, $false, $answered, $confident, $avgOv] = $r;
    printf("  answered      %d/%d\n", $answered, count($probes));
    printf("  exact intent  %d/%d (%.0f%%)\n", $hit, count($probes), $hit / count($probes) * 100);
    printf("  confident     %d/%d   avg overlap %.2f\n", $confident, count($probes), $avgOv);
    printf("  noise matched %d/%d\n", count($false), count($noise));
    if ($detail) {
        foreach ($miss  as [$q, $why]) printf("    miss  %-42s %s\n", '"' . $q . '"', $why);
        foreach ($false as [$q, $i])   printf("    FALSE %-42s -> %s\n", '"' . $q . '"', $i);
    }
};

// aiKbHasVariants() caches per process, so "without" has to run in its
// own process. The child is spawned while the table is renamed away and
// reports only its own numbers.
if (in_array('--child', $argv ?? [], true)) {
    $report(runSet($PROBES, $NOISE), $PROBES, $NOISE, false);
    exit(0);
}

echo "== WITH variants ==\n";
$with = runSet($PROBES, $NOISE);
$report($with, $PROBES, $NOISE, true);

$hidden = 'kb_variants_hidden_for_benchmark';
dbQuery("RENAME TABLE `kb_variants` TO `$hidden`");
try {
    echo "\n== WITHOUT variants (1,100 canonical questions only) ==\n";
    $out = shell_exec(escapeshellarg(PHP_BINARY) . ' -d error_reporting="E_ALL & ~E_DEPRECATED" '
                      . escapeshellarg(__FILE__) . ' --child 2>&1');
    echo $out === null ? "  (child run failed)\n" : preg_replace('/^.*(Deprecated|Xdebug).*$\n?/mi', '', $out);
} finally {
    // Always restored, including on failure — leaving the table renamed
    // would silently disable variant retrieval for the whole app.
    dbQuery("RENAME TABLE `$hidden` TO `kb_variants`");
}
echo "\nvariants restored: " . (dbOne("SHOW TABLES LIKE 'kb_variants'") ? "yes\n" : "NO — RESTORE MANUALLY\n");
