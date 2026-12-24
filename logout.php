<?php
require_once 'config/config.php';
if (isLoggedIn()) logHistory(currentUserId(),'LOGOUT','User logged out');
// Drop the remembered-device token too, or "log out" would last only
// until the next page load silently signed the browser back in.
clearRememberToken();
clearSession();
// A fresh session id. Previously session_start() reused the id that was
// just destroyed, so an id captured before logout stayed valid afterwards.
session_start();
session_regenerate_id(true);
setFlash('success','You have been logged out.');
header('Location: '.BASE_URL.'/index.php');
exit;
