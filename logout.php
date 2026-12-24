<?php
require_once 'config/config.php';
if (isLoggedIn()) logHistory(currentUserId(),'LOGOUT','User logged out');
clearSession();
// A fresh session id. Previously session_start() reused the id that was
// just destroyed, so an id captured before logout stayed valid afterwards.
session_start();
session_regenerate_id(true);
setFlash('success','You have been logged out.');
header('Location: '.BASE_URL.'/index.php');
exit;
