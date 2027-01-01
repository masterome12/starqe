<?php
require_once '../config/config.php';
header('Content-Type: application/json; charset=UTF-8');
requireApiLogin();

$method = $_SERVER['REQUEST_METHOD'];

/* ── GET ──────────────────────────────────────────────────── */
if ($method === 'GET') {
    // CSV export
    if (!empty($_GET['export']) && isAdmin()) {
        header('Content-Type: text/csv');
        header('Content-Disposition: attachment; filename="starqe_users_'.date('Ymd').'.csv"');
        $rows = dbAll('SELECT user_id,fullname,email,role,status,created_at FROM users ORDER BY created_at DESC');
        $out  = fopen('php://output','w');
        fputcsv($out,['ID','Full Name','Email','Role','Status','Registered'], ',', '"', '');
        foreach ($rows as $r) csvRow($out,$r);
        fclose($out); exit;
    }
    if (!isAdmin()) jsonOut(false,'Admin only',null,403);
    $page = max(1,intVal($_GET['page']??1)); $per=20; $off=($page-1)*$per;
    // sanitize(), not clean(): clean() HTML-escapes, so searching for
    // "O'Brien" became "O&#039;Brien" and matched no rows. The value is a
    // bound parameter, so escaping buys nothing here anyway.
    $q    = sanitize($_GET['q']??'');
    $w = $q ? "WHERE fullname LIKE ? OR email LIKE ?" : "";
    $p = $q ? ["%$q%","%$q%"] : [];
    $rows = dbAll("SELECT user_id,fullname,email,role,status,profile_picture,created_at FROM users $w ORDER BY created_at DESC LIMIT $per OFFSET $off",$p);
    $tot  = (int)(dbOne("SELECT COUNT(*) c FROM users $w",$p)['c']??0);
    jsonOut(true,'ok',['users'=>$rows,'total'=>$tot,'pages'=>(int)ceil($tot/$per)]);
}

/* ── POST ─────────────────────────────────────────────────── */
if ($method === 'POST') {
    // A body over post_max_size arrives with $_POST and $_FILES both empty,
    // so requireCsrf() below would report "your session has expired" for
    // what is really an oversized upload. CONTENT_LENGTH is still set.
    if (empty($_POST) && empty($_FILES) && (int)($_SERVER['CONTENT_LENGTH'] ?? 0) > 0) {
        jsonOut(false,'That file is too large to upload. Please choose an image under 2MB.',null,413);
    }
    requireCsrf();
    $action = clean($_POST['action']??'');

    // Profile update
    if ($action === 'update_profile') {
        $data=[]; $params=[];
        if (isset($_POST['fullname'])) {
            $name = sanitize($_POST['fullname']);
            if (!validName($name)) jsonOut(false,'Full name must be 2 to 120 characters.');
            $data[]='fullname=?'; $params[]=$name;
        }
        if (!empty($_POST['email'])) {
            if (!validEmail($_POST['email'])) jsonOut(false,'Invalid email.');
            $email = cleanEmail($_POST['email']);
            if (mb_strlen($email) > 180) jsonOut(false,'Email is too long (max 180 characters).');
            // users.email is UNIQUE. Registration already checks this; the
            // profile editor didn't, so saving an address that belonged to
            // another account raised a duplicate-key exception instead of
            // this message.
            if (dbOne('SELECT 1 FROM users WHERE email=? AND user_id<>?',[$email,currentUserId()])) {
                jsonOut(false,'That email is already registered to another account.');
            }
            $data[]='email=?'; $params[]=$email;
        }
        if (!$data) jsonOut(false,'Nothing to update.');
        $params[]=currentUserId();
        // Two people can take the same address at once, after the check above.
        try { dbQuery('UPDATE users SET '.implode(',',$data).' WHERE user_id=?',$params); }
        catch (PDOException $e) {
            if (!isDuplicate($e)) throw $e;
            jsonOut(false,'That email is already registered to another account.');
        }
        if (isset($name)) $_SESSION['fullname']=$name;
        logHistory(currentUserId(),'PROFILE_UPDATED','Profile updated');
        jsonOut(true,'Profile updated successfully.');
    }

    // Change password
    if ($action === 'change_password') {
        $cur  = $_POST['current_password']??'';
        $new  = $_POST['new_password']??'';
        $conf = $_POST['confirm_password']??'';
        $u = dbOne('SELECT * FROM users WHERE user_id=?',[currentUserId()]);
        // The row can be gone if the account was deleted mid-session; without
        // this, $u['password_hash'] warns and password_verify() is handed null.
        if (!$u) { clearSession(); jsonOut(false,'Your account is no longer available.',null,401); }
        if (!password_verify($cur,$u['password_hash'])) jsonOut(false,'Current password is incorrect.');
        if (strlen($new)<8) jsonOut(false,'New password must be at least 8 characters.');
        if (!preg_match('/[A-Z]/',$new)) jsonOut(false,'Password needs at least one uppercase letter.');
        if (!preg_match('/[0-9]/',$new)) jsonOut(false,'Password needs at least one number.');
        if ($new!==$conf) jsonOut(false,'Passwords do not match.');
        dbQuery('UPDATE users SET password_hash=? WHERE user_id=?',[password_hash($new,PASSWORD_BCRYPT,['cost'=>12]),currentUserId()]);
        // Revoke every remembered device. Changing a password is the usual
        // response to a suspected compromise, and it would not actually
        // lock anyone out if their remember-me token still signed them in.
        // The current session survives; this browser is re-issued a token
        // only if it had one.
        $hadToken = !empty($_COOKIE[REMEMBER_COOKIE]);
        clearRememberToken(currentUserId());
        if ($hadToken) issueRememberToken(currentUserId());
        logHistory(currentUserId(),'PASSWORD_CHANGED','Password changed; remembered devices signed out');
        jsonOut(true,'Password updated. Other remembered devices have been signed out.');
    }

    // Upload profile picture
    if ($action === 'upload_picture') {
        if (empty($_FILES['profile_picture'])) jsonOut(false,'Please choose an image to upload.');
        $f   = $_FILES['profile_picture'];
        // The browser sends an empty part with error=4 when nothing was
        // picked, and INI_SIZE when the file beats upload_max_filesize —
        // both used to collapse into a bare "Upload error."
        if ($f['error'] === UPLOAD_ERR_NO_FILE)   jsonOut(false,'Please choose an image to upload.');
        if (in_array($f['error'], [UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE], true)) {
            jsonOut(false,'That file is too large. Please choose an image under 2MB.',null,413);
        }
        if ($f['error'] === UPLOAD_ERR_PARTIAL)   jsonOut(false,'The upload was interrupted. Please try again.');
        if ($f['error'] !== UPLOAD_ERR_OK)        jsonOut(false,'The upload could not be completed. Please try again.');
        if ($f['size'] > 2*1024*1024)             jsonOut(false,'That file is too large. Please choose an image under 2MB.',null,413);
        $fi   = finfo_open(FILEINFO_MIME_TYPE);
        $mime = finfo_file($fi,$f['tmp_name']); finfo_close($fi);
        $ext  = extFromMime($mime); // derived from the sniffed bytes, never the client-supplied filename
        if (!$ext) jsonOut(false,'Invalid file type. Use JPG, PNG, WEBP, or GIF.');
        $fn   = 'profile_'.currentUserId().'_'.time().'.'.$ext;
        if (HOSTED) {
            dbQuery('DELETE FROM profile_pictures WHERE user_id=?',[currentUserId()]);
            dbQuery('INSERT INTO profile_pictures (user_id,name,mime,data) VALUES (?,?,?,?)',
                [currentUserId(),$fn,$mime,base64_encode(file_get_contents($f['tmp_name']))]);
            dbQuery('UPDATE users SET profile_picture=? WHERE user_id=?',[$fn,currentUserId()]);
            $_SESSION['pic']=$fn;
            jsonOut(true,'Profile picture updated.',['url'=>pictureUrl($fn)]);
        }
        $dir  = __DIR__.'/../assets/uploads/profiles/';
        if (!is_dir($dir)) mkdir($dir,0755,true);
        if (!move_uploaded_file($f['tmp_name'],$dir.$fn)) jsonOut(false,'Could not save the image. Please try again.');
        // Remove the file this one replaces, otherwise every re-upload left
        // an orphan in assets/uploads/profiles/ and the directory grew
        // without bound. basename() guards against a stored path escaping
        // the uploads directory.
        $prev = dbOne('SELECT profile_picture FROM users WHERE user_id=?',[currentUserId()]);
        dbQuery('UPDATE users SET profile_picture=? WHERE user_id=?',[$fn,currentUserId()]);
        if (!empty($prev['profile_picture'])) {
            $oldPath = $dir . basename($prev['profile_picture']);
            if ($oldPath !== $dir.$fn && is_file($oldPath)) @unlink($oldPath);
        }
        $_SESSION['pic']=$fn;
        jsonOut(true,'Profile picture updated.',['url'=>pictureUrl($fn)]);
    }

    jsonOut(false,'Unknown action.');
}

/* ── PUT ──────────────────────────────────────────────────── */
if ($method === 'PUT') {
    if (!isAdmin()) jsonOut(false,'Admin only',null,403);
    $d = requestBody();
    requireCsrf($d);
    $id = intVal($d['user_id']??0);
    if (!$id) jsonOut(false,'user_id required.');
    $target = dbOne('SELECT role FROM users WHERE user_id=?',[$id]);
    if (!$target) jsonOut(false,'User not found.',null,404);
    $data=[]; $params=[];
    // An admin editing their own row could disable or demote themselves and
    // be locked out of every admin page on the next request.
    $isSelf = ($id === currentUserId());
    if (isset($d['status'])&&in_array($d['status'],['enabled','disabled'])) {
        if ($isSelf && $d['status']==='disabled') jsonOut(false,'You cannot disable your own account.');
        $data[]='status=?'; $params[]=$d['status'];
    }
    if (isset($d['role'])  &&in_array($d['role'],  ['admin','user'])) {
        if ($isSelf && $d['role']!=='admin') jsonOut(false,'You cannot remove your own admin role.');
        // Never leave the system with no admin at all. Only relevant when
        // the account being edited is an admin losing that role.
        if ($target['role']==='admin' && $d['role']!=='admin' && (int)dbOne("SELECT COUNT(*) c FROM users WHERE role='admin'")['c'] <= 1) {
            jsonOut(false,'At least one admin account must remain.');
        }
        $data[]='role=?';   $params[]=$d['role'];
    }
    if (isset($d['fullname'])) {
        $nm = sanitize($d['fullname']);
        if (!validName($nm)) jsonOut(false,'Full name must be 2 to 120 characters.');
        $data[]='fullname=?'; $params[]=$nm;
    }
    if (!empty($data)) { $params[]=$id; dbQuery('UPDATE users SET '.implode(',',$data).' WHERE user_id=?',$params); }
    logHistory(currentUserId(),'USER_UPDATED',"User #$id updated by admin");
    jsonOut(true,'User updated.');
}

/* ── DELETE ───────────────────────────────────────────────── */
if ($method === 'DELETE') {
    if (!isAdmin()) jsonOut(false,'Admin only',null,403);
    $d = requestBody();
    requireCsrf($d);
    $id = intVal($d['user_id']??$_GET['user_id']??0);
    if (!$id || $id===currentUserId()) jsonOut(false,'Cannot delete this user.');
    // Bookings are deleted along with their user (foreign key cascade),
    // which would silently remove past revenue from every report.
    if (dbOne('SELECT 1 FROM bookings WHERE user_id=? LIMIT 1',[$id])) {
        jsonOut(false,'This user has bookings, so deleting them would erase those records. Disable the account instead.',null,409);
    }
    dbQuery('DELETE FROM users WHERE user_id=?',[$id]);
    logHistory(currentUserId(),'USER_DELETED',"User #$id deleted");
    jsonOut(true,'User deleted.');
}

jsonOut(false,'Method not allowed',null,405);
