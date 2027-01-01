<?php
/**
 * Loads the assistant's answers about the Live Map and the Urban Planner.
 *
 *   php tools/import_map_kb.php
 *
 * Run it after tools/import_kb.php and before tools/expand_kb.php. The general
 * import describes pages that may or may not have each feature; this replaces
 * those answers with what STARQE really does and adds new ones. Safe to run
 * again. To change an answer, edit database/seed/map_knowledge.json or
 * database/seed/planner_knowledge.json. Planner answers are for administrators
 * unless they are marked public.
 */
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require __DIR__ . '/../config/config.php';
if (HOSTED) exit("This writes to MySQL. Use tools/update-kb-online.php for the online site.\n");

$db = getDB();
$db->beginTransaction();
foreach (['map' => 'live_map', 'planner' => 'urban_planner'] as $file => $module) {
    $list = json_decode((string)file_get_contents(__DIR__ . "/../database/seed/{$file}_knowledge.json"), true, 16, JSON_THROW_ON_ERROR);
    $new = $forms = 0;
    foreach ($list as $e) {
        $old = dbOne('SELECT kb_id, module, question, admin_only FROM kb_entries WHERE intent=?', [$e['intent']]);
        $question = $e['question'] ?? $old['question'] ?? exit("No question for {$e['intent']}. Run tools/import_kb.php first.\n");
        // An article from the general import keeps its own readers.
        $admin = $file === 'map' || !empty($e['public']) ? 0 : ($old && $old['module'] !== $module ? (int)$old['admin_only'] : 1);
        if ($old) {
            $id = (int)$old['kb_id'];
            dbQuery('UPDATE kb_entries SET question=?, answer=?, admin_only=? WHERE kb_id=?', [$question, $e['answer'], $admin, $id]);
        } else {
            dbQuery('INSERT INTO kb_entries (module,intent,question,answer,admin_only) VALUES (?,?,?,?,?)', [$module, $e['intent'], $question, $e['answer'], $admin]);
            $id = dbLastId();
            $new++;
        }
        foreach ($e['also'] ?? [] as $form) {
            $forms += dbQuery("INSERT IGNORE INTO kb_variants (kb_id,question,kind) VALUES (?,?,'template')", [$id, $form])->rowCount();
        }
    }
    echo count($list), " $file answers: $new new, ", count($list) - $new, " updated. $forms new ways to ask.\n";
}
$db->commit();
