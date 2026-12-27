<?php
/**
 * Gives the seeded accounts a password. They are imported locked, so nobody
 * can sign in with something read from the repository.
 *
 *   php tools/set_password.php
 *
 * Only accounts that have no password yet are changed.
 */
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require __DIR__ . '/../config/config.php';

$db = getDB();
$locked = $db->query("SELECT role, email FROM users WHERE password_hash = '!' ORDER BY user_id")->fetchAll();
if (!$locked) { echo "Every account already has a password. Nothing changed.\n"; exit; }

echo 'Password for the ' . count($locked) . ' seeded accounts: ';
$password = rtrim((string)fgets(STDIN), "\r\n");
if (strlen($password) < 8) { fwrite(STDERR, "Use at least 8 characters. Nothing changed.\n"); exit(1); }

$db->prepare("UPDATE users SET password_hash = ? WHERE password_hash = '!'")
   ->execute([password_hash($password, PASSWORD_DEFAULT)]);

echo "Done. You can sign in as:\n";
foreach ($locked as $u) echo "  {$u['role']}: {$u['email']}\n";
