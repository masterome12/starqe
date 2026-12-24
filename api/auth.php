<?php
require_once '../config/config.php';
header('Content-Type: application/json; charset=UTF-8');
if ($_SERVER['REQUEST_METHOD'] !== 'POST') jsonOut(false,'POST only',null,405);

$action = clean($_POST['action'] ?? '');

// Rate limit login
if ($action === 'login') {
    $key = 'rl_' . md5(getClientIP());
    if (!isset($_SESSION[$key])) $_SESSION[$key] = ['c'=>0,'t'=>time()];
    if (time()-$_SESSION[$key]['t'] > 300) $_SESSION[$key] = ['c'=>0,'t'=>time()];
    $_SESSION[$key]['c']++;
    if ($_SESSION[$key]['c'] > 5) jsonOut(false,'Too many attempts. Wait 5 minutes.',null,429);
}

if ($action === 'login') {
    requireCsrf();
    $email = cleanEmail($_POST['email']??'');
    $pw    = $_POST['password']??'';
    if (!$email||!$pw) jsonOut(false,'Email and password are required.');
    if (!validEmail($email)) jsonOut(false,'Please enter a valid email address.');
    $u = dbOne('SELECT * FROM users WHERE email=?',[$email]);
    // One generic message for "no such account" and "wrong password". The
    // two distinct messages were a free oracle for enumerating which email
    // addresses are registered. The dummy verify keeps the timing of both
    // branches comparable.
    if (!$u) {
        // A real bcrypt hash at the same cost, so a miss spends the same
        // time hashing as a hit and the response time does not reveal
        // whether the address exists.
        password_verify($pw, '$2y$12$R8jODCvtpj/EeSbkQrjdH.5xapv4ojDy54HaP/i4o4U4i.Om/7Nyy');
        jsonOut(false,'Incorrect email or password.');
    }
    if ($u['status']==='disabled') jsonOut(false,'This account is inactive. Contact support.');
    if (!password_verify($pw,$u['password_hash'])) jsonOut(false,'Incorrect email or password.');
    setSession($u);
    unset($_SESSION['rl_'.md5(getClientIP())]);
    // Only on an explicit opt-in. Issued after the password check, so a
    // failed attempt can never mint a token.
    if (!empty($_POST['remember'])) issueRememberToken((int)$u['user_id']);
    logHistory((int)$u['user_id'],'LOGIN','Login from '.getClientIP());
    $redirect = $u['role']==='admin' ? BASE_URL.'/admin/dashboard.php' : BASE_URL.'/dashboard.php';
    jsonOut(true,'Login successful',['role'=>$u['role'],'redirect'=>$redirect]);
}

if ($action === 'register') {
    requireCsrf();
    $name = sanitize($_POST['fullname']??'');
    $email= cleanEmail($_POST['email']??'');
    $pw   = $_POST['password']??'';
    $conf = $_POST['confirm_password']??'';
    if (!$name||!$email||!$pw) jsonOut(false,'All fields are required.');
    if (!validEmail($email)) jsonOut(false,'Invalid email address.');
    if (strlen($pw)<8) jsonOut(false,'Password must be at least 8 characters.');
    if (!preg_match('/[A-Z]/',$pw)) jsonOut(false,'Password needs at least one uppercase letter.');
    if (!preg_match('/[0-9]/',$pw)) jsonOut(false,'Password needs at least one number.');
    if ($pw!==$conf) jsonOut(false,'Passwords do not match.');
    if (dbOne('SELECT 1 FROM users WHERE email=?',[$email])) jsonOut(false,'Email already registered.');
    $hash = password_hash($pw, PASSWORD_BCRYPT, ['cost'=>12]);
    dbQuery('INSERT INTO users (fullname,email,password_hash,role,status) VALUES (?,?,?,?,?)',[$name,$email,$hash,'user','enabled']);
    $uid = dbLastId();
    $u = dbOne('SELECT * FROM users WHERE user_id=?',[$uid]);
    setSession($u);
    logHistory($uid,'REGISTER','New user: '.$email);
    jsonOut(true,'Welcome to STARQE!',['redirect'=>BASE_URL.'/dashboard.php']);
}

if ($action === 'logout') {
    requireCsrf();
    if (isLoggedIn()) logHistory(currentUserId(),'LOGOUT','User logged out');
    clearSession();
    jsonOut(true,'Logged out',['redirect'=>BASE_URL.'/index.php']);
}

if ($action === 'guest') {
    requireCsrf();
    session_regenerate_id(true);
    $_SESSION['role']    = 'guest';
    $_SESSION['fullname']= 'Guest';
    jsonOut(true,'ok',['redirect'=>BASE_URL.'/map.php']);
}

jsonOut(false,'Unknown action',null,400);
