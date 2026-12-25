<?php
require_once '../config/config.php';
header('Content-Type: application/json; charset=UTF-8');
if ($_SERVER['REQUEST_METHOD'] !== 'POST') jsonOut(false,'POST only',null,405);

$action = clean($_POST['action'] ?? '');

if ($action === 'login') {
    requireCsrf();
    $email = cleanEmail($_POST['email']??'');
    $pw    = $_POST['password']??'';
    if (!$email||!$pw) jsonOut(false,'Email and password are required.');
    if (!validEmail($email)) jsonOut(false,'Please enter a valid email address.');

    // Checked before the password is looked at: a correct password must
    // not be accepted during a lock, or the lock would mean nothing.
    // Evaluated for unregistered addresses too, so the response is the
    // same either way and can't be used to probe which accounts exist.
    $lock = loginLockState($email);
    if ($lock['locked']) {
        jsonOut(false,
            'Too many failed attempts. This account is locked. Try again in '
            . humanDuration($lock['seconds']) . '.',
            ['locked_for' => $lock['seconds']], 429);
    }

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
        // Counted even though no such account exists, so an unregistered
        // address behaves identically to a registered one.
        jsonOut(false, loginFailMessage(recordLoginFailure($email)));
    }
    if ($u['status']==='disabled') jsonOut(false,'This account is inactive. Contact support.');
    if (!password_verify($pw,$u['password_hash'])) {
        $f = recordLoginFailure($email);
        if ($f['locked']) {
            logHistory((int)$u['user_id'],'LOGIN_LOCKED',
                'Account locked after '.LOGIN_MAX_ATTEMPTS.' failed attempts from '.getClientIP());
        }
        jsonOut(false, loginFailMessage($f), null, $f['locked'] ? 429 : 200);
    }
    setSession($u);
    // A successful sign-in clears the streak, so the counter only ever
    // reflects *consecutive* failures.
    clearLoginFailures($email);
    // Only on an explicit opt-in. Issued after the password check, so a
    // failed attempt can never mint a token.
    if (!empty($_POST['remember'])) {
        issueRememberToken((int)$u['user_id']);
        // Remember the address (never the password) so the login form can
        // pre-fill it after a sign-out. httponly: only PHP reads it back,
        // so a script on the page can't harvest it.
        setcookie(REMEMBER_EMAIL_COOKIE, $u['email'], [
            'expires'  => time() + REMEMBER_DAYS * 86400,
            'path'     => '/',
            'secure'   => !empty($_SERVER['HTTPS']),
            'httponly' => true,
            'samesite' => 'Lax',
        ]);
    } else {
        // Box left unticked: forget what an earlier sign-in remembered
        // here, or the choice would appear to be ignored.
        clearRememberToken();   // this device only
        setcookie(REMEMBER_EMAIL_COOKIE, '', ['expires'=>time()-3600,'path'=>'/','httponly'=>true,'samesite'=>'Lax']);
    }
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
    if (mb_strlen($name) < 2 || mb_strlen($name) > 120) jsonOut(false,'Full name must be 2 to 120 characters.');
    if (!validEmail($email)) jsonOut(false,'Invalid email address.');
    if (mb_strlen($email) > 180) jsonOut(false,'Email is too long (max 180 characters).');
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
    // Mirrors logout.php — without this, signing out through the API left
    // the remembered-device token live and the next request signed the
    // browser straight back in.
    clearRememberToken();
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
