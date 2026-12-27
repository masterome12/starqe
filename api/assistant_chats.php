<?php
// Saved assistant conversations: list, open, delete, and note what became
// of a booking proposal. Everything is limited to the signed-in account.
require_once '../config/config.php';
require_once '../includes/assistant_chats.php';
header('Content-Type: application/json; charset=UTF-8');
requireApiLogin();
$uid = currentUserId();

if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    if (!isset($_GET['chat_id'])) jsonOut(true, 'ok', aiChatList($uid));
    $chat = aiChatLoad($uid, (int)$_GET['chat_id'], isAdmin());
    if (!$chat) jsonOut(false, 'That chat is no longer here.', null, 404);
    jsonOut(true, 'ok', $chat);
}
if ($_SERVER['REQUEST_METHOD'] !== 'POST') jsonOut(false, 'Method not allowed', null, 405);
requireCsrf();
$chatId = (int)($_POST['chat_id'] ?? 0);

if (($_POST['action'] ?? '') === 'delete') {
    if (!aiChatDelete($uid, $chatId)) jsonOut(false, 'That chat is no longer here.', null, 404);
    jsonOut(true, 'Chat deleted.');
}

// The wording is built here and the booking is looked up, so the saved
// chat can only say something was booked when it was.
if (($_POST['action'] ?? '') === 'outcome') {
    $ref = (string)($_POST['reference_no'] ?? '');
    if ($ref !== '') {
        if (!dbOne('SELECT 1 FROM bookings WHERE reference_no=? AND user_id=?', [$ref, $uid])) jsonOut(false, 'Booking not found.', null, 404);
        $answer = ['reply' => "Your booking request is in and waiting for approval. Your reference is **$ref**. You can follow it under My Bookings.",
                   'chips' => ['My bookings', 'Find another station']];
    } else {
        $answer = ['reply' => 'No problem, nothing was booked. Anything else?', 'chips' => ['Find another station', 'My bookings']];
    }
    if (aiChatOwned($uid, $chatId)) aiChatSave($uid, $chatId, null, $answer);
    jsonOut(true, 'ok', $answer);
}
jsonOut(false, 'Unknown action.', null, 400);
