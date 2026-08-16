<?php
require_once 'config/config.php';
if (isLoggedIn()) logHistory(currentUserId(),'LOGOUT','User logged out');
clearSession();
session_start();
setFlash('success','You have been logged out.');
header('Location: '.BASE_URL.'/index.php');
exit;
