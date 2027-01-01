<?php
// The word index the assistant searches online, shared by export-online.php
// and update-kb-online.php. InnoDB scores a word as its count in the text
// times the square of log10(all rows / rows with the word).
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }

function kbIndexRows(): array {
    $rows = [];
    foreach (['entry' => "SELECT kb_id id, CONCAT(question,' ',answer) t FROM kb_entries", 'variant' => 'SELECT variant_id id, question t FROM kb_variants'] as $source => $sql) {
        $texts = array_column(dbAll($sql), 't', 'id');
        $count = $in = [];
        foreach ($texts as $id => $t) {
            $count[$id] = array_count_values(aiKbWords($t));
            foreach ($count[$id] as $w => $_) $in[$w] = ($in[$w] ?? 0) + 1;
        }
        foreach ($count as $id => $words) foreach ($words as $w => $n) {
            $rows[] = ['word' => $w, 'source' => $source, 'row_id' => $id, 'weight' => $n * log10(count($texts) / $in[$w]) ** 2];
        }
    }
    return $rows;
}
