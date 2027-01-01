<?php
// ============================================================
// STARQE - Single Config File
// Include this at the top of every page
// ============================================================

// ── Error display ───────────────────────────────────────────
// Errors are logged, never printed: an uncaught PDOException would
// otherwise dump the failing SQL, its bound parameters, and absolute
// filesystem paths straight into the HTTP response. Flip DEBUG_MODE on
// only on a local machine.
const DEBUG_MODE = false;
error_reporting(E_ALL);
ini_set('display_errors', DEBUG_MODE ? '1' : '0');
ini_set('log_errors', '1');

// Set by a host such as Vercel. On WAMP it is missing and nothing changes.
define('DATABASE_URL', (string)getenv('DATABASE_URL'));
define('HOSTED', str_starts_with(DATABASE_URL, 'postgres'));
if (HOSTED) require __DIR__ . '/../includes/hosted.php';

// Session cookies are hidden from JavaScript and not sent on cross-site
// requests, so a stray XSS or a forged form can't lift or ride the
// session. Must be set before session_start() to take effect.
session_set_cookie_params([
    'httponly' => true,
    'samesite' => 'Lax',
    'secure'   => !empty($_SERVER['HTTPS']),
    'path'     => '/',
]);
session_start();

// No form or API here takes a list, so ?q[]=x is dropped instead of reaching
// code that expects text.
$_GET  = array_filter($_GET, 'is_string');
$_POST = array_filter($_POST, 'is_string');

// ── Database ────────────────────────────────────────────────
define('DB_HOST', 'localhost');
define('DB_NAME', 'starqe_db');
define('DB_USER', 'root');
define('DB_PASS', '');          // blank for default WAMP

// ── App Path ────────────────────────────────────────────────
// Change 'starqe' if your folder has a different name
define('APP_FOLDER', 'starqe');
define('BASE_URL',   HOSTED ? hostedBaseUrl() : 'http://localhost/' . APP_FOLDER);
define('BASE_PATH',  __DIR__);   // points to /config folder

// ── Timezone ────────────────────────────────────────────────
date_default_timezone_set('Asia/Manila');

// ── PDO Connection ──────────────────────────────────────────
// In a rush, MySQL can be full (1040) or Windows out of network ports (2002,
// "Only one usage") for a moment. Those two are worth waiting for; anything
// else, such as a stopped server, fails at once.
function connectDB(): PDO {
    if (HOSTED) return pgConnect(DATABASE_URL);
    for ($wait = 50; ; $wait *= 2) {
        try {
            return new PDO(
                'mysql:host=' . DB_HOST . ';dbname=' . DB_NAME . ';charset=utf8mb4',
                DB_USER, DB_PASS,
                [
                    PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
                    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                    PDO::ATTR_EMULATE_PREPARES   => false,
                ]
            );
        } catch (PDOException $e) {
            $busy = str_contains($e->getMessage(), '[1040]') || str_contains($e->getMessage(), 'Only one usage');
            if (!$busy || $wait > 800) throw $e;
            usleep(($wait + random_int(0, $wait)) * 1000);
        }
    }
}
function getDB(): PDO {
    static $pdo = null;
    if ($pdo === null) {
        try {
            $pdo = connectDB();
        } catch (PDOException $e) {
            // The message names the server and login, so it goes to the
            // error log rather than to visitors.
            error_log('STARQE database connection failed: ' . $e->getMessage());
            if (PHP_SAPI === 'cli') {
                fwrite(STDERR, 'Database connection failed: ' . $e->getMessage() . "\nCheck config/config.php\n");
                exit(1);
            }
            $sorry = 'STARQE is not available right now. Please try again in a few minutes.';
            if (str_contains($_SERVER['SCRIPT_NAME'] ?? '', '/api/')) jsonOut(false, $sorry, null, 503);
            http_response_code(503);
            die('<!DOCTYPE html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>STARQE</title></head>'
                . '<body style="font-family:sans-serif;padding:2rem"><h1>We will be right back</h1><p>' . $sorry . '</p></body></html>');
        }
    }
    return $pdo;
}

// Explicit column list for `stations` — excludes the binary `geo_point`
// generated column, which json_encode() can't serialize (it's not valid
// UTF-8), so any query feeding a JSON response must select columns by
// name instead of using SELECT *.
const STATION_LIST_COLUMNS = 'station_id,station_name,address,city,barangay,latitude,longitude,status,charging_type,power_capacity,available_ports,total_ports,price_per_kwh,operator';
const STATION_COLUMNS = 'station_id,station_name,address,city,barangay,barangay_id,latitude,longitude,status,charging_type,power_capacity,available_ports,total_ports,price_per_kwh,operator,created_at,updated_at';

// Mirrors the ENUM definitions in database/starqe_db.sql. Validate against
// these before writing, so a bad value is a clear 400 instead of a MySQL
// strict-mode exception surfacing as a generic 500.
const STATION_STATUSES = ['available','busy','maintenance','full'];
const CHARGING_TYPES   = ['AC','DC','AC/DC'];
const BOOKING_STATUSES = ['pending','confirmed','cancelled','completed'];

// Resolves a free-text city/barangay pair to its barangays.barangay_id,
// ignoring case, as the columns' collation does. Returns null rather than guessing when there's no
// exact match, so dirty/unmapped input is left for manual review instead
// of being silently attached to the wrong planning unit.
function resolveBarangayId(string $city, ?string $barangay): ?int {
    if (!$barangay) return null;
    $row = dbOne('SELECT barangay_id FROM barangays WHERE city=? AND name=?', [trim($city),trim($barangay)]);
    return $row ? (int)$row['barangay_id'] : null;
}

// ── DB helpers ──────────────────────────────────────────────
function dbQuery(string $sql, array $params = []): PDOStatement {
    $stmt = getDB()->prepare(HOSTED ? pgSql($sql) : $sql);
    $stmt->execute($params);
    if (HOSTED && str_starts_with(ltrim($sql), 'INSERT')) dbLastId((int)filter_var($stmt->fetchColumn(), FILTER_VALIDATE_INT));   // 0 for a text key
    return $stmt;
}
function dbOne(string $sql, array $p = []): ?array {
    $r = dbQuery($sql, $p)->fetch();
    return $r ?: null;
}
function dbAll(string $sql, array $p = []): array {
    return dbQuery($sql, $p)->fetchAll();
}
// True when a save was refused because the value is already there.
function isDuplicate(PDOException $e): bool {
    return ($e->errorInfo[1] ?? 0) === 1062 || ($e->errorInfo[0] ?? '') === '23505';   // MySQL, Postgres
}
// Postgres returns the new id with the insert, and dbQuery() hands it over here.
function dbLastId(?int $new = null): int {
    static $last = 0;
    if ($new !== null) $last = $new;
    return HOSTED ? $last : (int) getDB()->lastInsertId();
}

// ── Session helpers ─────────────────────────────────────────
function isLoggedIn(): bool   { return !empty($_SESSION['user_id']); }
function isAdmin(): bool      { return isLoggedIn() && ($_SESSION['role'] ?? '') === 'admin'; }
function isUser(): bool       { return isLoggedIn() && in_array($_SESSION['role'] ?? '', ['user','admin']); }
function currentUserId(): int { return (int)($_SESSION['user_id'] ?? 0); }
function currentRole(): string  { return $_SESSION['role']     ?? 'guest'; }
function currentName(): string  { return $_SESSION['fullname'] ?? 'Guest'; }

// Re-reads role/status from the database once per request and syncs the
// session to it. Without this, status and role were only ever checked at
// login: disabling an abusive account or demoting an admin had no effect
// until that person happened to log out, so their open tab kept full
// access indefinitely. Returns false if the account is gone or disabled.
function revalidateSession(): bool {
    static $ok = null;
    if ($ok !== null) return $ok;
    if (!isLoggedIn()) return $ok = false;
    $u = dbOne('SELECT role,status,fullname FROM users WHERE user_id=?', [currentUserId()]);
    if (!$u || $u['status'] === 'disabled') {
        clearSession();
        return $ok = false;
    }
    $_SESSION['role']     = $u['role'];
    $_SESSION['fullname'] = $u['fullname'];
    return $ok = true;
}
function requireLogin(): void {
    if (!revalidateSession()) redirect('login.php?msg=session_ended');
}
function requireAdmin(): void {
    requireLogin();
    if (!isAdmin())    { redirect('index.php?msg=unauthorized'); }
}
// JSON equivalent of requireLogin() for api/* endpoints, which answer with
// a status code rather than a redirect.
function requireApiLogin(): void {
    if (!revalidateSession()) {
        jsonOut(false,'Your session has ended. Please sign in again.',null,401);
    }
}
function requireApiAdmin(): void {
    requireApiLogin();
    if (!isAdmin()) jsonOut(false,'Admin only',null,403);
}

function setSession(array $user): void {
    session_regenerate_id(true);
    $_SESSION['user_id']  = (int)$user['user_id'];
    $_SESSION['fullname'] = $user['fullname'];
    $_SESSION['role']     = $user['role'];
    $_SESSION['pic']      = $user['profile_picture'] ?? '';
}
function clearSession(): void {
    session_unset();
    // Expire the cookie too — destroying the server-side store alone left
    // the browser still presenting the same id on the next request.
    if (ini_get('session.use_cookies')) {
        $p = session_get_cookie_params();
        setcookie(session_name(), '', [
            'expires'  => time() - 42000,
            'path'     => $p['path'],
            'domain'   => $p['domain'],
            'secure'   => $p['secure'],
            'httponly' => $p['httponly'],
            'samesite' => $p['samesite'] ?: 'Lax',
        ]);
    }
    session_destroy();
}

// ── "Remember me" ───────────────────────────────────────────
// Selector/validator scheme (see the auth_tokens migration). The cookie
// holds "selector:validator"; the database holds the selector and only a
// hash of the validator, so a dump of the table grants nobody a login.
const REMEMBER_COOKIE = 'starqe_remember';
// Holds only the address, so the login form can pre-fill it after a
// sign-out. The password is never stored by us — see login.php.
const REMEMBER_EMAIL_COOKIE = 'starqe_email';
const REMEMBER_DAYS   = 30;
// How long a token keeps working after it has been replaced. Two tabs
// opened together both send the old cookie; with no grace the slower one
// was signed out and its response deleted the cookie the faster one had
// just been given.
const REMEMBER_GRACE_SECONDS = 60;

function rememberCookieParams(int $expires): array {
    return [
        'expires'  => $expires,
        'path'     => '/',
        'secure'   => !empty($_SERVER['HTTPS']),
        'httponly' => true,          // never readable from JS
        'samesite' => 'Lax',         // not sent on cross-site POSTs
    ];
}

// Issues a fresh token and replaces the cookie. Called on an explicit
// "remember me" login and again on every auto-login, so the secret half
// is never reused.
function issueRememberToken(int $userId): void {
    $selector  = bin2hex(random_bytes(16));
    $validator = bin2hex(random_bytes(32));
    $expiresAt = time() + REMEMBER_DAYS * 86400;

    // Replaced tokens are expired rather than deleted, so clear them here.
    dbQuery('DELETE FROM auth_tokens WHERE user_id=? AND expires_at<?', [$userId, date('Y-m-d H:i:s')]);
    dbQuery('INSERT INTO auth_tokens (user_id,selector,validator_hash,expires_at) VALUES (?,?,?,?)',
        [$userId, $selector, hash('sha256', $validator), date('Y-m-d H:i:s', $expiresAt)]);

    setcookie(REMEMBER_COOKIE, $selector . ':' . $validator, rememberCookieParams($expiresAt));
}

// Drops this device's token (logout). Pass a user id to revoke every token
// that user holds — used after a password change, where any device still
// holding a token must be cut off.
function clearRememberToken(?int $userId = null): void {
    if ($userId !== null) {
        dbQuery('DELETE FROM auth_tokens WHERE user_id=?', [$userId]);
    } elseif (!empty($_COOKIE[REMEMBER_COOKIE])) {
        [$selector] = array_pad(explode(':', $_COOKIE[REMEMBER_COOKIE], 2), 2, '');
        if ($selector !== '') dbQuery('DELETE FROM auth_tokens WHERE selector=?', [$selector]);
    }
    if (isset($_COOKIE[REMEMBER_COOKIE])) {
        unset($_COOKIE[REMEMBER_COOKIE]);
        setcookie(REMEMBER_COOKIE, '', rememberCookieParams(time() - 42000));
    }
}

// Attempts to restore a session from the cookie. Returns true on success.
function tryRememberLogin(): bool {
    if (isLoggedIn() || empty($_COOKIE[REMEMBER_COOKIE])) return false;

    $parts = explode(':', $_COOKIE[REMEMBER_COOKIE], 2);
    if (count($parts) !== 2) { clearRememberToken(); return false; }
    [$selector, $validator] = $parts;
    if ($selector === '' || $validator === '') { clearRememberToken(); return false; }

    // Looked up by selector so the secret is never used as a search key;
    // that keeps the comparison below constant-time.
    $row = dbOne('SELECT token_id,user_id,validator_hash,expires_at FROM auth_tokens WHERE selector=?', [$selector]);
    if (!$row) { clearRememberToken(); return false; }

    if (strtotime($row['expires_at']) < time()) {
        clearRememberToken();
        return false;
    }
    if (!hash_equals($row['validator_hash'], hash('sha256', $validator))) {
        // Right selector, wrong secret: either a forgery or a stale copy
        // of a token that has since rotated. Drop every token this user
        // holds and make them sign in again.
        clearRememberToken((int)$row['user_id']);
        return false;
    }

    // The account must still exist and be enabled — same gate a normal
    // request goes through, so a disabled user can't walk back in.
    $u = dbOne('SELECT * FROM users WHERE user_id=?', [(int)$row['user_id']]);
    if (!$u || ($u['status'] ?? '') === 'disabled') {
        clearRememberToken((int)$row['user_id']);
        return false;
    }

    // Rotate: issue a new token and retire this one, so a copied cookie
    // stops working shortly after the real browser next calls in. LEAST()
    // keeps repeat use inside the grace period from extending it.
    dbQuery('UPDATE auth_tokens SET expires_at=LEAST(expires_at,?) WHERE token_id=?',
        [date('Y-m-d H:i:s', time() + REMEMBER_GRACE_SECONDS), $row['token_id']]);
    setSession($u);
    issueRememberToken((int)$u['user_id']);
    logHistory((int)$u['user_id'], 'LOGIN', 'Signed in automatically (remembered device)');
    return true;
}

// ── Login lockout ───────────────────────────────────────────
// Seven consecutive failures on an address locks it for ten minutes.
// State lives in login_attempts, not the session, so clearing cookies
// between tries no longer resets the counter.
const LOGIN_MAX_ATTEMPTS = 7;
const LOGIN_LOCK_MINUTES = 10;
// A run of failures older than this is treated as unrelated, so three
// typos today and four next week don't add up to a lock.
const LOGIN_ATTEMPT_WINDOW_MINUTES = 30;

function loginKey(string $email): string {
    return hash('sha256', mb_strtolower(trim($email)));
}

// Returns [locked, seconds_remaining, attempts_used]. Called for every
// address, existing or not, so the caller can answer identically either
// way and not leak which addresses are registered.
function loginLockState(string $email): array {
    $row = dbOne('SELECT attempts,locked_until,last_attempt FROM login_attempts WHERE email_hash=?', [loginKey($email)]);
    if (!$row) return ['locked' => false, 'seconds' => 0, 'attempts' => 0];

    if ($row['locked_until'] !== null) {
        $left = strtotime($row['locked_until']) - time();
        if ($left > 0) return ['locked' => true, 'seconds' => $left, 'attempts' => (int)$row['attempts']];
        // Lock served: start again from zero. Keeping the old count meant
        // a single typo right after a lock ended locked the account again.
        return ['locked' => false, 'seconds' => 0, 'attempts' => 0];
    }
    // A streak that went stale is a clean slate too.
    $stale = strtotime($row['last_attempt']) < time() - LOGIN_ATTEMPT_WINDOW_MINUTES * 60;
    return ['locked' => false, 'seconds' => 0, 'attempts' => $stale ? 0 : (int)$row['attempts']];
}

// Records one failure and locks the address once the limit is reached.
// Returns the state after recording, so the caller can tell the user how
// many tries remain.
function recordLoginFailure(string $email): array {
    $state    = loginLockState($email);          // normalises an expired lock / stale streak
    $attempts = $state['attempts'] + 1;
    $lockedAt = $attempts >= LOGIN_MAX_ATTEMPTS
        ? date('Y-m-d H:i:s', time() + LOGIN_LOCK_MINUTES * 60)
        : null;

    dbQuery(
        'INSERT INTO login_attempts (email_hash,attempts,locked_until,last_ip,last_attempt)
         VALUES (?,?,?,?,NOW())
         ON DUPLICATE KEY UPDATE attempts=VALUES(attempts), locked_until=VALUES(locked_until),
                                 last_ip=VALUES(last_ip), last_attempt=NOW()',
        [loginKey($email), $attempts, $lockedAt, getClientIP()]
    );

    return [
        'locked'    => $lockedAt !== null,
        'seconds'   => $lockedAt !== null ? LOGIN_LOCK_MINUTES * 60 : 0,
        'attempts'  => $attempts,
        'remaining' => max(0, LOGIN_MAX_ATTEMPTS - $attempts),
    ];
}

function clearLoginFailures(string $email): void {
    dbQuery('DELETE FROM login_attempts WHERE email_hash=?', [loginKey($email)]);
}

// Wording for a failed attempt. Identical for a registered and an
// unregistered address — the count is kept for both — so it stays out of
// the enumeration business the generic "Incorrect email or password."
// was written to avoid. Warns only once the limit is close, rather than
// advertising the budget from the first try.
function loginFailMessage(array $f): string {
    if (!empty($f['locked'])) {
        return 'Too many failed attempts. This account is locked. Try again in '
             . humanDuration($f['seconds']) . '.';
    }
    $left = $f['remaining'] ?? null;
    if ($left !== null && $left <= 3) {
        return 'Incorrect email or password. ' . $left . ' attempt'
             . ($left === 1 ? '' : 's') . ' left before this account is locked for '
             . LOGIN_LOCK_MINUTES . ' minutes.';
    }
    return 'Incorrect email or password.';
}

// "9 minutes" / "45 seconds" — a bare second count reads badly on a lock
// measured in minutes.
function humanDuration(int $seconds): string {
    if ($seconds <= 60) return max(1,$seconds) . ' second' . ($seconds === 1 ? '' : 's');
    $m = (int)ceil($seconds / 60);
    return $m . ' minute' . ($m === 1 ? '' : 's');
}

// ── CSRF ────────────────────────────────────────────────────
function csrf(): string {
    if (empty($_SESSION['csrf'])) {
        $_SESSION['csrf'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf'];
}
function verifyCsrf(string $token): bool {
    return !empty($_SESSION['csrf']) && hash_equals($_SESSION['csrf'], $token);
}
// Reads the token from POST body, or PUT/DELETE's parsed body ($d), and
// rejects the request with a 403 JSON error if it doesn't match the
// session's token. Call as the first line of every mutating API handler.
function requireCsrf(?array $putData = null): void {
    $token = $_POST['csrf'] ?? ($putData['csrf'] ?? '');
    if (!verifyCsrf((string)$token)) {
        jsonOut(false, 'Your session has expired. Please refresh the page and try again.', null, 403);
    }
}

// ── Sanitize ────────────────────────────────────────────────
// `clean()` HTML-escapes for *output* — use it right where a value is
// printed into an .php template. Never use it on a value before storing
// it: the DB would then hold "Caf&eacute;" instead of "Café", which a
// JSON API response (read by JS, never HTML-decoded) shows to users
// as literal entities, and a second clean() at PHP output time would
// double-escape it again into "Caf&amp;eacute;". Use sanitize() for
// values going into the database instead — it only trims/strips control
// characters, leaving escaping to whichever boundary actually renders
// the value as HTML.
function clean(?string $v): string {
    return htmlspecialchars(trim((string)$v), ENT_QUOTES|ENT_HTML5, 'UTF-8');
}
function sanitize(?string $v): string {
    return trim(preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F]/', '', (string)$v));
}
function cleanEmail(?string $v): string { return filter_var(trim((string)$v), FILTER_SANITIZE_EMAIL); }
function validName(string $n): bool     { return mb_strlen($n) >= 2 && mb_strlen($n) <= 120; }
function validEmail(string $e): bool    { return (bool)filter_var($e, FILTER_VALIDATE_EMAIL); }

// The fields of a PUT or DELETE request, which PHP does not read by itself.
function requestBody(): array {
    parse_str((string)file_get_contents('php://input'), $d);
    return array_filter($d, 'is_string');
}

// ── Utilities ───────────────────────────────────────────────
function redirect(string $page): void {
    header('Location: ' . BASE_URL . '/' . $page);
    exit;
}
function jsonOut(bool $ok, string $msg = '', $data = null, int $code = 200): void {
    http_response_code($code);
    header('Content-Type: application/json; charset=UTF-8');
    echo json_encode(['success' => $ok, 'message' => $msg, 'data' => $data]);
    exit;
}
function genRef(string $prefix = 'STQ'): string {
    return $prefix . '-' . strtoupper(substr(md5(uniqid(mt_rand(), true)), 0, 8));
}
function money(float $v): string { return '₱' . number_format($v, 2); }
function timeAgo(string $d): string {
    $diff = time() - strtotime($d);
    if ($diff < 60)    return $diff . 's ago';
    if ($diff < 3600)  return floor($diff/60)   . 'm ago';
    if ($diff < 86400) return floor($diff/3600)  . 'h ago';
    return floor($diff/86400) . 'd ago';
}
function statusPill(string $s): string {
    $map = [
        'available'=>['pill-available','Available'],
        'busy'     =>['pill-busy','Busy'],
        'full'     =>['pill-full','Full'],
        'maintenance'=>['pill-maintenance','Maintenance'],
        'pending'  =>['pill-pending','Pending'],
        'confirmed'=>['pill-confirmed','Confirmed'],
        'cancelled'=>['pill-cancelled','Cancelled'],
        'completed'=>['pill-completed','Completed'],
        'enabled'  =>['pill-available','Enabled'],
        'disabled' =>['pill-cancelled','Disabled'],
        // Roles — profile.php passes a role through here, which previously
        // fell through to an empty class and rendered as bare text.
        'admin'    =>['pill-confirmed','Admin'],
        'user'     =>['pill-completed','User'],
        'guest'    =>['pill-maintenance','Guest'],
    ];
    [$cls,$lbl] = $map[$s] ?? ['', ucfirst($s)];
    // $lbl falls back to the raw input for unknown values, so escape it.
    return "<span class='pill $cls'>" . clean($lbl) . "</span>";
}
// Only REMOTE_ADDR is trusted. The Client-IP / X-Forwarded-For headers are
// attacker-supplied: preferring them let anyone stamp someone else's
// address onto their own audit-log rows, or overflow history.ip_address
// (VARCHAR(45)) with a long header value and break the INSERT. Behind a
// real reverse proxy, resolve the forwarded header here against a
// hardcoded list of trusted proxy addresses instead.
function getClientIP(): string {
    $ip = HOSTED ? hostedClientIP() : ($_SERVER['REMOTE_ADDR'] ?? '');
    return filter_var($ip, FILTER_VALIDATE_IP) ? $ip : '0.0.0.0';
}
// Excel/Sheets treat a leading = + - @ as a formula, so a user who names
// themselves `=HYPERLINK(...)` gets code execution in the spreadsheet of
// whichever admin opens the export. Prefixing a tab keeps the value
// visible as text while stopping it being parsed as a formula.
function csvSafe($v): string {
    $s = (string)$v;
    return preg_match('/^[=+\-@\t\r]/', $s) ? "\t" . $s : $s;
}
function csvRow($out, array $row): void {
    fputcsv($out, array_map('csvSafe', array_values($row)), ',', '"', '');
}
function validLatLng(float $lat, float $lng): bool {
    return $lat >= -90 && $lat <= 90 && $lng >= -180 && $lng <= 180;
}
// Maps a sniffed MIME type to a safe extension — never trusts the
// client-supplied filename, which can carry a misleading double
// extension (e.g. "photo.php.png") even when the file bytes are valid.
function extFromMime(string $mime): ?string {
    return ['image/jpeg'=>'jpg','image/png'=>'png','image/webp'=>'webp','image/gif'=>'gif'][$mime] ?? null;
}
// Where profile pictures are read from; add the file name.
function pictureUrl(string $name): string {
    return BASE_URL . (HOSTED ? '/api/picture.php?f=' : '/assets/uploads/profiles/') . rawurlencode($name);
}
function hasPicture(?string $name): bool {
    return $name && (HOSTED || file_exists(BASE_PATH . '/../assets/uploads/profiles/' . $name));
}
function logHistory(?int $uid, string $action, string $desc, ?array $meta = null): void {
    dbQuery('INSERT INTO history (user_id,action,description,meta,ip_address) VALUES (?,?,?,?,?)',
        [$uid, $action, $desc, $meta ? json_encode($meta) : null, getClientIP()]);
}
// Returns only the fields that differ between $before and $after, so an
// audit entry shows what actually changed rather than a full row dump.
function diffFields(array $before, array $after): array {
    $changed = [];
    foreach ($after as $k => $v) {
        $old = $before[$k] ?? null;
        // Numeric DB columns (e.g. DECIMAL) round-trip as strings like
        // "14.58000000" — compare numerically when both sides look like
        // numbers, so formatting alone doesn't register as a real change.
        $isSame = is_numeric($old) && is_numeric($v)
            ? (float)$old === (float)$v
            : (string)$old === (string)$v;
        if (!array_key_exists($k,$before) || !$isSame) {
            $changed[$k] = ['before' => $old, 'after' => $v];
        }
    }
    return $changed;
}
// Values for a data-args attribute, read by the event layer in app-core.js:
// data-click="remove" with data-args set to dataArgs($id, $name). They reach
// the handler as data, so a name like "Robinson's" cannot break the script.
function dataArgs(...$values): string {
    return htmlspecialchars(json_encode($values, JSON_UNESCAPED_UNICODE), ENT_QUOTES, 'UTF-8');
}
// URL of a file in assets/, versioned so browsers fetch it again only when
// it changes.
function asset(string $path): string {
    return BASE_URL.'/assets/'.$path.'?v='.(@filemtime(BASE_PATH.'/../assets/'.$path) ?: time());
}
// Renders a breadcrumb trail. Always starts at Home; pass the chain of
// crumbs after it, e.g. breadcrumbs([['label'=>'Admin','url'=>'...'],
// ['label'=>'Stations']]) — omit 'url' on the last one since it's the
// current page and shouldn't be a link.
function breadcrumbs(array $items): string {
    // The home crumb is icon-only: without title/aria-label it announced
    // as an unnamed link on every page, and had no hover label either.
    $html = '<nav class="breadcrumbs" aria-label="Breadcrumb">'
          . '<a href="'.BASE_URL.'/index.php" title="Home" aria-label="Home">'
          . '<i class="bi bi-house-door" aria-hidden="true"></i></a>';
    foreach ($items as $it) {
        $html .= '<i class="bi bi-chevron-right bc-sep" aria-hidden="true"></i>';
        $html .= !empty($it['url'])
            ? '<a href="'.clean($it['url']).'">'.clean($it['label']).'</a>'
            : '<span class="bc-current" aria-current="page">'.clean($it['label']).'</span>';
    }
    return $html.'</nav>';
}
function getSettings(): array {
    static $settings = null;
    return $settings ??= dbOne('SELECT * FROM settings LIMIT 1') ?? [
        'site_name'=>'STARQE','contact_email'=>'support@starqe.ph',
        'default_price'=>12,'maintenance_mode'=>0,
        'booking_advance_days'=>7,'max_booking_hours'=>8
    ];
}
// ── Stale booking sweep ─────────────────────────────────────
// Moves bookings out of the two "still active" statuses once their slot
// has ended, so "upcoming bookings" means upcoming. Without it a booking
// stayed active forever and every such query answered with the past.
//
// Runs lazily off ordinary traffic rather than from cron: this app is
// plain PHP on shared hosting, where a scheduler cannot be relied on. The
// throttle is what makes that affordable — the UPDATEs are skipped
// entirely on all but one request per interval.
//
// Both statements are naturally idempotent: each one's WHERE no longer
// matches the rows it just changed, so a double run is a no-op.
const BOOKING_SWEEP_MINUTES = 5;

function sweepStaleBookings(): void {
    static $doneThisRequest = false;
    if ($doneThisRequest) return;
    $doneThisRequest = true;

    // Claim the slot before doing the work. Two requests arriving together
    // would otherwise both read a stale timestamp and both sweep; the
    // guard in the WHERE means only one UPDATE affects a row, and only
    // that request continues.
    // Interpolated, not bound: MySQL will not accept a placeholder inside
    // an INTERVAL, and this is an int constant rather than user input.
    $mins = (int)BOOKING_SWEEP_MINUTES;
    $claimed = dbQuery(
        "UPDATE settings SET last_sweep_at = NOW()
          WHERE last_sweep_at IS NULL OR last_sweep_at < (NOW() - INTERVAL $mins MINUTE)"
    );
    if ($claimed->rowCount() === 0) return;

    // End of the slot, not the start — ending a booking the moment it
    // begins would retire a session while the car is still plugged in.
    $ended = "ADDTIME(CONCAT(booking_date,' ',booking_time), SEC_TO_TIME(duration_hours*3600)) < NOW()";

    $d = dbQuery("UPDATE bookings SET status='completed' WHERE status='confirmed' AND $ended")->rowCount();
    $g = dbQuery("UPDATE bookings SET status='cancelled' WHERE status='pending'   AND $ended")->rowCount();

    if ($d || $g) {
        // user_id NULL: the system did this, not a person.
        logHistory(null, 'BOOKING_SWEEP',
            "Retired $d confirmed booking(s) to completed and $g unapproved booking(s) to cancelled.");
    }
}

// A customer can cancel until the slot starts. After that the charger was
// held for them, and cancelling would take the booking out of revenue.
function canCancel(array $b): bool {
    return in_array($b['status'], ['pending', 'confirmed'], true)
        && strtotime($b['booking_date'] . ' ' . $b['booking_time']) > time();
}

// ── Slot availability ───────────────────────────────────────
// True if one more booking fits at a station for the whole interval.
//
// Works on full start/end datetimes, so a booking that runs past midnight
// is seen by the next day's requests. Compares the ports against the most
// bookings active at the SAME moment, not the number touching the
// interval: 10-11 and 11-12 use one port between them, not two.
//
// Call inside a transaction holding a FOR UPDATE lock on the station row,
// otherwise two requests can both see the last port as free.
function slotHasFreePort(int $stationId, int $ports, DateTimeInterface $start, int $hours, int $ignoreBookingId = 0): bool {
    $from = $start->getTimestamp();
    $to   = $from + $hours * 3600;
    // The two-day margin only narrows the index range; the exact overlap
    // test is below. Bookings are capped at 24 hours.
    $rows = dbAll(
        "SELECT booking_date,booking_time,duration_hours FROM bookings
          WHERE station_id=? AND booking_date BETWEEN ? AND ? AND booking_id<>?
            AND status IN ('pending','confirmed')",
        [$stationId, date('Y-m-d', $from - 2 * 86400), date('Y-m-d', $to), $ignoreBookingId]
    );
    $events = [];
    foreach ($rows as $r) {
        $s = strtotime($r['booking_date'] . ' ' . $r['booking_time']);
        $e = $s + (int)$r['duration_hours'] * 3600;
        if ($s >= $to || $e <= $from) continue;
        $events[] = [$s, 1];
        $events[] = [$e, -1];
    }
    // Ends sort before starts at the same instant, so back-to-back
    // bookings hand the port over instead of appearing to overlap.
    usort($events, fn($a, $b) => $a[0] <=> $b[0] ?: $a[1] <=> $b[1]);
    $now = $peak = 0;
    foreach ($events as [, $delta]) { $now += $delta; $peak = max($peak, $now); }
    return $peak < $ports;
}

function getFavoriteIds(int $uid): array {
    $rows = dbAll('SELECT station_id FROM favorites WHERE user_id=?', [$uid]);
    return array_column($rows, 'station_id');
}
function isFavorite(int $uid, int $sid): bool {
    return (bool)dbOne('SELECT 1 FROM favorites WHERE user_id=? AND station_id=?', [$uid,$sid]);
}

// ── Flash messages ──────────────────────────────────────────
function setFlash(string $type, string $msg): void {
    $_SESSION['flash'] = ['type'=>$type,'msg'=>$msg];
}
function getFlash(): ?array {
    if (!isset($_SESSION['flash'])) return null;
    $f = $_SESSION['flash'];
    unset($_SESSION['flash']);
    return $f;
}

// ── Global error handling ───────────────────────────────────
// Last line of defence. Any exception that escapes a handler — a
// duplicate-key violation, a bad TIME value, a dropped DB connection —
// lands here instead of printing a fatal-error page containing the SQL,
// its parameters, and server paths. API requests still get well-formed
// JSON so the client's res.json() doesn't choke on an HTML error blob.
function isApiRequest(): bool {
    return str_contains($_SERVER['SCRIPT_NAME'] ?? '', '/api/');
}
set_exception_handler(function (Throwable $e): void {
    error_log('[STARQE] Uncaught ' . get_class($e) . ': ' . $e->getMessage()
        . ' in ' . $e->getFile() . ':' . $e->getLine());
    $msg = DEBUG_MODE ? $e->getMessage() : 'Something went wrong. Please try again.';
    if (isApiRequest()) {
        jsonOut(false, $msg, null, 500);
    }
    http_response_code(500);
    echo '<div style="font-family:system-ui,sans-serif;max-width:40rem;margin:4rem auto;padding:1.5rem;'
       . 'border:1px solid #dddfe2;border-radius:8px"><h2 style="margin:0 0 .5rem;font-size:1.1rem">'
       . 'Something went wrong</h2><p style="color:#65676b;font-size:.9rem">'
       . htmlspecialchars($msg, ENT_QUOTES, 'UTF-8') . '</p></div>';
    exit;
});
// Note: warnings/notices are deliberately NOT promoted to exceptions.
// With display_errors off they're logged instead of printed, so they can
// no longer corrupt a JSON body — and promoting them would turn every
// pre-existing "Undefined array key" in a template into a hard 500.

// ── Maintenance mode ────────────────────────────────────────
// The settings page has always been able to store and display this flag,
// and the admin UI says "Only admins can access" — but nothing ever read
// it, so flipping the switch did nothing and users kept writing to the
// database through a migration. Enforced here, after the helpers are
// defined, so every page and API that includes this file is covered.
//
// Login and the auth API stay reachable, otherwise an admin who toggles
// this while logged out can't get back in to turn it off.
function enforceMaintenanceMode(): void {
    $script = basename($_SERVER['SCRIPT_NAME'] ?? '');
    if (in_array($script, ['login.php', 'logout.php', 'auth.php'], true)) return;

    try {
        $on = (int)(getSettings()['maintenance_mode'] ?? 0) === 1;
    } catch (Throwable $e) {
        return; // never let a settings-read failure lock the whole site
    }
    if (!$on || isAdmin()) return;

    if (isApiRequest()) {
        jsonOut(false, 'STARQE is temporarily down for maintenance. Please try again shortly.', null, 503);
    }
    http_response_code(503);
    header('Retry-After: 3600');
    $site = 'STARQE';
    echo '<!doctype html><html lang="en"><head><meta charset="utf-8">'
       . '<meta name="viewport" content="width=device-width,initial-scale=1">'
       . '<title>Under maintenance — ' . $site . '</title></head>'
       . '<body style="margin:0;font-family:system-ui,-apple-system,sans-serif;background:#f0f2f5;color:#050505">'
       . '<div style="max-width:30rem;margin:18vh auto;padding:2rem;background:#fff;'
       . 'border:1px solid #ced0d4;border-radius:10px;text-align:center">'
       . '<div style="font-size:2.5rem;line-height:1">&#9889;</div>'
       . '<h1 style="font-size:1.25rem;margin:.75rem 0 .5rem">Down for maintenance</h1>'
       . '<p style="color:#65676b;font-size:.9rem;margin:0 0 1.25rem">'
       . $site . ' is being updated right now. Please check back in a little while.</p>'
       . '<a href="' . BASE_URL . '/login.php" style="color:#0b61d1;font-size:.875rem">Admin sign in</a>'
       . '</div></body></html>';
    exit;
}
// Restore a remembered session before anything decides whether the
// caller is signed in. Runs ahead of enforceMaintenanceMode() so a
// remembered admin is still recognised as an admin during maintenance.
tryRememberLogin();

enforceMaintenanceMode();
