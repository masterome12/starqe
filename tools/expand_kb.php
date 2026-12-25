<?php
/**
 * Generate question variants for the knowledge base.
 *
 *   php tools/expand_kb.php --dry --sample=12   inspect output, write nothing
 *   php tools/expand_kb.php                     generate and store
 *
 * Variants are alternative *questions* pointing at an existing answer —
 * never new answers. That distinction is the whole point: 1,100 answers
 * asked ten ways is better recall, while 11,000 answers would be the
 * same information repeated, which is the noise this corpus was already
 * trimmed for.
 *
 * Two generators:
 *
 *   template  rewrites the opening — "How do I X?" also reachable as
 *             "How to X", "Steps to X", "Paano X".
 *
 *   chunk     drops a qualifying noun while leaving the sentence a
 *             subject — "show all history logs" also reachable as "show
 *             all logs". This is the one that matters most in practice:
 *             people shorten.
 */
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require __DIR__ . '/../config/config.php';

$dry    = in_array('--dry', $argv ?? [], true);
$sample = 0;
foreach ($argv ?? [] as $a) if (preg_match('/^--sample=(\d+)$/', $a, $m)) $sample = (int)$m[1];

// Words that may be dropped to shorten a question. Deliberately a fixed
// list rather than "any noun": dropping an arbitrary token produces
// text nobody would type, and a corpus of those is worse than no
// variants at all.
const DROPPABLE = ['history', 'system', 'station', 'booking', 'user', 'report', 'map', 'coverage',
                   'planning', 'charging', 'current', 'available', 'saved', 'account', 'activity'];

// Openings rewritten to equivalent phrasings. The tail of the question
// is reused verbatim, so a rewrite cannot change what is being asked.
function kbTemplates(string $q): array {
    $out = [];
    $l   = mb_strtolower(rtrim(trim($q), '?'));

    // "How many stations are active" cannot become "count of stations are
    // active" — the verb needs a relative pronoun. Handled before the
    // general rules so the quantity forms stay grammatical.
    if (preg_match('/^how many (.+?) (are|is|were|was|have|has) (.+)$/', $l, $m)) {
        foreach (['number of %1$s that %2$s %3$s', 'count of %1$s that %2$s %3$s',
                  'total %1$s that %2$s %3$s', 'how many %1$s %2$s %3$s currently',
                  'ilan ang %1$s na %3$s'] as $f) {
            $out[] = sprintf($f, $m[1], $m[2], $m[3]);
        }
        return $out;
    }

    $rules = [
        '/^how do i (.+)$/'       => ['how to %s', 'how can i %s', 'how do you %s', 'steps to %s',
                                      'what are the steps to %s', 'paano %s', 'paano ako %s', 'guide me to %s'],
        '/^how do (.+)$/'         => ['how to %s', 'how can %s', 'what is the way %s'],
        '/^how can i (.+)$/'      => ['how do i %s', 'how to %s', 'steps to %s', 'paano %s', 'is there a way to %s'],
        '/^can i (.+)$/'          => ['is it possible to %s', 'am i able to %s', 'could i %s',
                                      'do you support %s', 'pwede ba %s', 'is %s supported', 'may i %s'],
        '/^can you (.+)$/'        => ['are you able to %s', 'is it possible to %s', 'could you %s', 'please %s'],
        '/^can a (.+)$/'          => ['is a %s', 'could a %s', 'may a %s'],
        '/^what is the (.+)$/'    => ['whats the %s', 'tell me the %s', 'explain the %s', 'define the %s',
                                      'describe the %s', 'ano ang %s'],
        '/^what is (.+)$/'        => ['whats %s', 'tell me about %s', 'explain %s', 'define %s',
                                      'describe %s', 'ano ang %s'],
        '/^what does (.+)$/'      => ['what do %s', 'explain what %s', 'meaning of %s'],
        '/^what are (.+)$/'       => ['whats %s', 'list %s', 'tell me %s', 'show me %s'],
        '/^why is (.+)$/'         => ['why %s', 'how come %s is', 'reason %s is', 'bakit %s'],
        '/^why does (.+)$/'       => ['why %s', 'how come %s', 'reason %s', 'bakit %s'],
        '/^why are (.+)$/'        => ['why %s', 'how come %s are', 'reason %s are'],
        '/^why can\'?t i (.+)$/'  => ['why cannot i %s', 'why am i unable to %s', 'bakit hindi ko %s',
                                      'what stops me from %s'],
        '/^how many (.+)$/'       => ['number of %s', 'count of %s', 'total %s', 'ilan ang %s', 'how much %s'],
        '/^where do i (.+)$/'     => ['where to %s', 'where can i %s', 'saan %s', 'which page to %s'],
        '/^where can i (.+)$/'    => ['where to %s', 'where do i %s', 'saan %s', 'which page to %s'],
        '/^does the (.+)$/'       => ['do the %s', 'is the %s', 'can the %s'],
        '/^is there (.+)$/'       => ['do you have %s', 'are there %s', 'meron bang %s'],
        '/^what should i (.+)$/'  => ['what do i %s', 'what to %s', 'what must i %s'],
        '/^what happens (.+)$/'   => ['what occurs %s', 'what will happen %s', 'result %s'],
        '/^what if (.+)$/'        => ['what happens if %s', 'suppose %s', 'paano kung %s'],
        '/^how long (.+)$/'       => ['how much time %s', 'duration %s', 'gaano katagal %s'],
        '/^who (.+)$/'            => ['which role %s', 'what account %s', 'sino %s'],
        '/^when (.+)$/'           => ['at what point %s', 'kailan %s'],
    ];
    foreach ($rules as $re => $forms) {
        if (!preg_match($re, $l, $m)) continue;
        foreach ($forms as $f) $out[] = sprintf($f, $m[1]);
        break;   // one opening per question
    }
    return $out;
}

// Shortened forms. A word is only dropped when the remainder still has
// a noun to be about, so "show all history logs" yields "show all logs"
// but "show all logs" yields nothing further.
function kbChunks(string $q): array {
    $words = preg_split('/\s+/', mb_strtolower(rtrim(trim($q), '?')), -1, PREG_SPLIT_NO_EMPTY);
    $nouns = [];
    foreach ($words as $i => $w) if (in_array(rtrim($w, 's'), array_map(fn($d) => rtrim($d, 's'), DROPPABLE), true)) $nouns[] = $i;
    if (count($nouns) < 2) return [];

    $out = [];
    // Drop all but the last qualifying noun, one at a time.
    foreach (array_slice($nouns, 0, -1) as $i) {
        $kept = $words;
        unset($kept[$i]);
        $out[] = implode(' ', $kept);
    }
    return $out;
}

// Content-word form: how a question looks when someone types keywords
// into a chat box instead of a sentence.
function kbKeywords(string $q): ?string {
    // "many" belongs here with the other question words — "many stations
    // active" is not how anyone types a keyword search.
    $stop = array_flip(['how','do','i','can','what','is','the','a','an','to','in','on','of','for','and',
                        'or','it','this','that','with','be','are','does','did','why','where','when','my',
                        'you','your','there','should','if','from','by','at','me','we','us','will','would',
                        'many','much','been','have','has','was','were','who','which','am']);
    $keep = [];
    foreach (preg_split('/\s+/', mb_strtolower(rtrim(trim($q), '?')), -1, PREG_SPLIT_NO_EMPTY) as $w) {
        $w = trim($w, ".,'\"");
        if ($w !== '' && !isset($stop[$w])) $keep[] = $w;
    }
    return count($keep) >= 2 ? implode(' ', array_slice($keep, 0, 6)) : null;
}

$entries = dbAll('SELECT kb_id, question FROM kb_entries ORDER BY kb_id');
$made = 0; $shown = 0; $perEntry = [];

foreach ($entries as $e) {
    $base = mb_strtolower(rtrim(trim($e['question']), '?'));
    $vars = [];

    foreach (kbTemplates($e['question']) as $v) $vars[$v] = 'template';
    foreach (kbChunks($e['question'])    as $v) $vars[$v] = 'chunk';
    // Chunked forms are worth re-templating: "show all logs" should also
    // be reachable as "how to show all logs".
    foreach (array_keys($vars) as $v) {
        if ($vars[$v] !== 'chunk') continue;
        foreach (kbTemplates($v) as $t) if (!isset($vars[$t])) $vars[$t] = 'chunk';
    }
    $kw = kbKeywords($e['question']);
    if ($kw !== null) {
        $vars[$kw] = 'keyword';
        // How the same need gets typed when someone is not phrasing a
        // question at all. Also the safety net for entries whose opening
        // matched no template — without it those answer to one form only.
        foreach (['tell me about ' . $kw, 'i need to know ' . $kw,
                  'help with ' . $kw, 'info on ' . $kw] as $wrapped) {
            if (!isset($vars[$wrapped])) $vars[$wrapped] = 'keyword';
        }
    }

    // Never store a variant identical to the question it came from.
    unset($vars[$base]);

    if ($sample && $shown < $sample && count($vars) >= 4) {
        printf("\n  %s\n", $e['question']);
        foreach ($vars as $v => $kind) printf("    [%-8s] %s\n", $kind, $v);
        $shown++;
    }

    $perEntry[] = count($vars);
    foreach ($vars as $v => $kind) {
        if (mb_strlen($v) > 480) continue;
        if (!$dry) {
            dbQuery('INSERT IGNORE INTO kb_variants (kb_id, question, kind) VALUES (?,?,?)',
                [(int)$e['kb_id'], $v, $kind]);
        }
        $made++;
    }
}

printf("\n%s %d variants across %d entries (avg %.1f, min %d, max %d)\n",
    $dry ? 'would generate' : 'generated', $made, count($entries),
    $made / max(1, count($entries)), min($perEntry), max($perEntry));
printf("corpus would answer to %d distinct question forms\n", $made + count($entries));
if (!$dry) {
    foreach (dbAll('SELECT kind, COUNT(*) c FROM kb_variants GROUP BY kind ORDER BY c DESC') as $k) {
        printf("  %-10s %d\n", $k['kind'], $k['c']);
    }
}
