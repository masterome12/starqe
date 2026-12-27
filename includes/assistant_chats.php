<?php
// STARQE assistant — saved conversations.
//
// Every function takes the owner's id and filters on it, so a chat id from
// the browser can never open, extend or delete somebody else's chat.

const AI_CHAT_LOAD = 200;   // newest messages shown when a chat is reopened

// False until the migration has run. The assistant still answers then; it
// just does not remember.
function aiChatsReady(): bool {
    static $ready = null;
    return $ready ??= (bool)dbOne("SHOW TABLES LIKE 'ai_messages'");
}

function aiChatOwned(int $uid, int $chatId): ?array {
    return $chatId > 0 ? dbOne('SELECT chat_id, title FROM ai_chats WHERE chat_id=? AND user_id=?', [$chatId, $uid]) : null;
}

// Stores one exchange and returns the chat it went into. $said is what the
// user wrote or tapped; null when an answer follows without a message.
function aiChatSave(int $uid, int $chatId, ?string $said, array $answer): ?int {
    if ($uid < 1 || !aiChatsReady()) return null;
    $now = date('Y-m-d H:i:s');
    $db  = getDB();
    $db->beginTransaction();
    try {
        if (!aiChatOwned($uid, $chatId)) {
            $title = mb_strimwidth(trim(preg_replace('/\s+/u', ' ', $said ?? 'New chat')), 0, 60, '…', 'UTF-8');
            dbQuery('INSERT INTO ai_chats (user_id,title,created_at,updated_at) VALUES (?,?,?,?)', [$uid, $title, $now, $now]);
            $chatId = dbLastId();
        } else {
            dbQuery('UPDATE ai_chats SET updated_at=? WHERE chat_id=?', [$now, $chatId]);
        }
        if ($said !== null) {
            dbQuery("INSERT INTO ai_messages (chat_id,sender,body,created_at) VALUES (?,'user',?,?)", [$chatId, $said, $now]);
        }
        // Only what a card draws; the rest of a station row is dead weight.
        $keep = array_flip(['station_id', 'station_name', 'barangay', 'city', 'charging_type', 'power_capacity',
                            'price_per_kwh', 'available_ports', 'total_ports', 'distance', 'metric']);
        $answer['cards'] = array_map(fn($c) => array_intersect_key($c, $keep), $answer['cards'] ?? []);
        dbQuery("INSERT INTO ai_messages (chat_id,sender,body,payload,created_at) VALUES (?,'bot',?,?,?)",
            [$chatId, (string)($answer['reply'] ?? ''),
             json_encode(array_filter($answer), JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE), $now]);
        $db->commit();
        return $chatId;
    } catch (Throwable $e) {
        // Losing the record must not lose the answer.
        $db->rollBack();
        error_log('[STARQE] assistant chat not saved: ' . $e->getMessage());
        return null;
    }
}

function aiChatList(int $uid, int $limit = 50): array {
    if (!aiChatsReady()) return [];
    return array_map(fn($c) => ['chat_id' => (int)$c['chat_id'], 'title' => $c['title'], 'when' => timeAgo($c['updated_at'])],
        dbAll("SELECT chat_id, title, updated_at FROM ai_chats WHERE user_id=? ORDER BY updated_at DESC, chat_id DESC LIMIT $limit", [$uid]));
}

function aiChatLatest(int $uid): int {
    if (!aiChatsReady()) return 0;
    return (int)(dbOne('SELECT chat_id FROM ai_chats WHERE user_id=? ORDER BY updated_at DESC, chat_id DESC LIMIT 1', [$uid])['chat_id'] ?? 0);
}

function aiChatLoad(int $uid, int $chatId, bool $isAdmin): ?array {
    if (!aiChatsReady() || !($chat = aiChatOwned($uid, $chatId))) return null;
    $rows = array_reverse(dbAll('SELECT sender, body, payload FROM ai_messages WHERE chat_id=? ORDER BY message_id DESC LIMIT ' . AI_CHAT_LOAD, [$chatId]));
    $last = count($rows) - 1;
    $out  = [];
    foreach ($rows as $i => $r) {
        if ($r['sender'] === 'user') { $out[] = ['sender' => 'user', 'body' => $r['body']]; continue; }
        $a = json_decode((string)$r['payload'], true) ?: ['reply' => $r['body']];
        // An account that has lost admin rights keeps its chats, but not the
        // other people's details that were in them.
        if (!empty($a['admin']) && !$isAdmin) $a = ['reply' => 'This answer was for administrators only.'];
        // A proposal can still be confirmed if nothing came after it, its
        // slot is ahead, and it has not already been booked.
        if (!empty($a['proposal'])) {
            $p = $a['proposal'];
            $a['proposal']['open'] = $i === $last
                && strtotime($p['booking_date'] . ' ' . $p['booking_time']) > time()
                && !dbOne("SELECT 1 FROM bookings WHERE user_id=? AND station_id=? AND booking_date=? AND booking_time=? AND status IN ('pending','confirmed')",
                          [$uid, $p['station_id'], $p['booking_date'], $p['booking_time']]);
        }
        $out[] = ['sender' => 'bot'] + $a;
    }
    return ['chat_id' => (int)$chat['chat_id'], 'title' => $chat['title'], 'messages' => $out];
}

function aiChatDelete(int $uid, int $chatId): bool {
    return aiChatsReady() && dbQuery('DELETE FROM ai_chats WHERE chat_id=? AND user_id=?', [$chatId, $uid])->rowCount() > 0;
}
