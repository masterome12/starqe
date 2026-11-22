<?php
require_once '../config/config.php';
header('Content-Type: application/json; charset=UTF-8');
if (!isLoggedIn()) jsonOut(false,'Login required',null,401);

$method = $_SERVER['REQUEST_METHOD'];

/* ── GET ──────────────────────────────────────────────────── */
if ($method === 'GET') {
    // CSV export
    if (!empty($_GET['export']) && isAdmin()) {
        header('Content-Type: text/csv');
        header('Content-Disposition: attachment; filename="starqe_users_'.date('Ymd').'.csv"');
        $rows = dbAll('SELECT user_id,fullname,email,role,status,created_at FROM users ORDER BY created_at DESC');
        $out  = fopen('php://output','w');
        fputcsv($out,['ID','Full Name','Email','Role','Status','Registered']);
        foreach ($rows as $r) fputcsv($out,array_values($r));
        fclose($out); exit;
    }
    if (!isAdmin()) jsonOut(false,'Admin only',null,403);
    $page = max(1,intVal($_GET['page']??1)); $per=20; $off=($page-1)*$per;
    $q    = clean($_GET['q']??'');
    $w = $q ? "WHERE fullname LIKE ? OR email LIKE ?" : "";
    $p = $q ? ["%$q%","%$q%"] : [];
    $rows = dbAll("SELECT user_id,fullname,email,role,status,profile_picture,created_at FROM users $w ORDER BY created_at DESC LIMIT $per OFFSET $off",$p);
    $tot  = (int)(dbOne("SELECT COUNT(*) c FROM users $w",$p)['c']??0);
    jsonOut(true,'ok',['users'=>$rows,'total'=>$tot,'pages'=>(int)ceil($tot/$per)]);
}

/* ── POST ─────────────────────────────────────────────────── */
if ($method === 'POST') {
    requireCsrf();
    $action = clean($_POST['action']??'');

    // Profile update
    if ($action === 'update_profile') {
        $data=[]; $params=[];
        if (!empty($_POST['fullname'])) { $data[]='fullname=?'; $params[]=sanitize($_POST['fullname']); }
        if (!empty($_POST['email'])) {
            if (!validEmail($_POST['email'])) jsonOut(false,'Invalid email.');
            $data[]='email=?'; $params[]=cleanEmail($_POST['email']);
        }
        if (!empty($data)) {
            $params[]=currentUserId();
            dbQuery('UPDATE users SET '.implode(',',$data).' WHERE user_id=?',$params);
            if (!empty($_POST['fullname'])) $_SESSION['fullname']=sanitize($_POST['fullname']);
        }
        logHistory(currentUserId(),'PROFILE_UPDATED','Profile updated');
        jsonOut(true,'Profile updated successfully.');
    }

    // Change password
    if ($action === 'change_password') {
        $cur  = $_POST['current_password']??'';
        $new  = $_POST['new_password']??'';
        $conf = $_POST['confirm_password']??'';
        $u = dbOne('SELECT * FROM users WHERE user_id=?',[currentUserId()]);
        if (!password_verify($cur,$u['password_hash'])) jsonOut(false,'Current password is incorrect.');
        if (strlen($new)<8) jsonOut(false,'New password must be at least 8 characters.');
        if (!preg_match('/[A-Z]/',$new)) jsonOut(false,'Password needs at least one uppercase letter.');
        if (!preg_match('/[0-9]/',$new)) jsonOut(false,'Password needs at least one number.');
        if ($new!==$conf) jsonOut(false,'Passwords do not match.');
        dbQuery('UPDATE users SET password_hash=? WHERE user_id=?',[password_hash($new,PASSWORD_BCRYPT,['cost'=>12]),currentUserId()]);
        logHistory(currentUserId(),'PASSWORD_CHANGED','Password changed');
        jsonOut(true,'Password updated successfully.');
    }

    // Upload profile picture
    if ($action === 'upload_picture') {
        if (empty($_FILES['profile_picture'])) jsonOut(false,'No file uploaded.');
        $f   = $_FILES['profile_picture'];
        if ($f['error']!==UPLOAD_ERR_OK) jsonOut(false,'Upload error.');
        if ($f['size']>2*1024*1024) jsonOut(false,'File too large. Max 2MB.');
        $fi   = finfo_open(FILEINFO_MIME_TYPE);
        $mime = finfo_file($fi,$f['tmp_name']); finfo_close($fi);
        $ext  = extFromMime($mime); // derived from the sniffed bytes, never the client-supplied filename
        if (!$ext) jsonOut(false,'Invalid file type. Use JPG, PNG, WEBP, or GIF.');
        $fn   = 'profile_'.currentUserId().'_'.time().'.'.$ext;
        $dir  = __DIR__.'/../assets/uploads/profiles/';
        if (!is_dir($dir)) mkdir($dir,0755,true);
        if (!move_uploaded_file($f['tmp_name'],$dir.$fn)) jsonOut(false,'Failed to save file.');
        dbQuery('UPDATE users SET profile_picture=? WHERE user_id=?',[$fn,currentUserId()]);
        $_SESSION['pic']=$fn;
        jsonOut(true,'Profile picture updated.',['url'=>BASE_URL.'/assets/uploads/profiles/'.$fn]);
    }

    jsonOut(false,'Unknown action.');
}

/* ── PUT ──────────────────────────────────────────────────── */
if ($method === 'PUT') {
    if (!isAdmin()) jsonOut(false,'Admin only',null,403);
    parse_str(file_get_contents('php://input'),$d);
    requireCsrf($d);
    $id = intVal($d['user_id']??0);
    if (!$id) jsonOut(false,'user_id required.');
    $data=[]; $params=[];
    if (isset($d['status'])&&in_array($d['status'],['enabled','disabled'])) { $data[]='status=?'; $params[]=$d['status']; }
    if (isset($d['role'])  &&in_array($d['role'],  ['admin','user']))       { $data[]='role=?';   $params[]=$d['role']; }
    if (!empty($d['fullname'])) { $data[]='fullname=?'; $params[]=sanitize($d['fullname']); }
    if (!empty($data)) { $params[]=$id; dbQuery('UPDATE users SET '.implode(',',$data).' WHERE user_id=?',$params); }
    logHistory(currentUserId(),'USER_UPDATED',"User #$id updated by admin");
    jsonOut(true,'User updated.');
}

/* ── DELETE ───────────────────────────────────────────────── */
if ($method === 'DELETE') {
    if (!isAdmin()) jsonOut(false,'Admin only',null,403);
    parse_str(file_get_contents('php://input'),$d);
    requireCsrf($d);
    $id = intVal($d['user_id']??$_GET['user_id']??0);
    if (!$id || $id===currentUserId()) jsonOut(false,'Cannot delete this user.');
    dbQuery('DELETE FROM users WHERE user_id=?',[$id]);
    logHistory(currentUserId(),'USER_DELETED',"User #$id deleted");
    jsonOut(true,'User deleted.');
}

jsonOut(false,'Method not allowed',null,405);
