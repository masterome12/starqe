<?php
// ============================================================
// STARQE - Single Config File
// Include this at the top of every page
// ============================================================

session_start();

// ── Database ────────────────────────────────────────────────
define('DB_HOST', 'localhost');
define('DB_NAME', 'starqe_db');
define('DB_USER', 'root');
define('DB_PASS', '');          // blank for default WAMP

// ── App Path ────────────────────────────────────────────────
// Change 'starqe' if your folder has a different name
define('APP_FOLDER', 'starqe');
define('BASE_URL',   'http://localhost/' . APP_FOLDER);
define('BASE_PATH',  __DIR__);   // points to /config folder

// ── Timezone ────────────────────────────────────────────────
date_default_timezone_set('Asia/Manila');

// ── PDO Connection ──────────────────────────────────────────
function getDB(): PDO {
    static $pdo = null;
    if ($pdo === null) {
        try {
            $pdo = new PDO(
                'mysql:host=' . DB_HOST . ';dbname=' . DB_NAME . ';charset=utf8mb4',
                DB_USER, DB_PASS,
                [
                    PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
                    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                    PDO::ATTR_EMULATE_PREPARES   => false,
                ]
            );
        } catch (PDOException $e) {
            die('<div style="font-family:sans-serif;padding:2rem;color:red">
                <h2>Database Error</h2>
                <p>' . htmlspecialchars($e->getMessage()) . '</p>
                <p>Check your credentials in <b>config/config.php</b></p>
            </div>');
        }
    }
    return $pdo;
}

// Explicit column list for `stations` — excludes the binary `geo_point`
// generated column, which json_encode() can't serialize (it's not valid
// UTF-8), so any query feeding a JSON response must select columns by
// name instead of using SELECT *.
const STATION_COLUMNS = 'station_id,station_name,address,city,barangay,barangay_id,latitude,longitude,status,charging_type,power_capacity,available_ports,total_ports,price_per_kwh,operator,created_at,updated_at';

// Resolves a free-text city/barangay pair to its barangays.barangay_id,
// case-insensitively. Returns null rather than guessing when there's no
// exact match, so dirty/unmapped input is left for manual review instead
// of being silently attached to the wrong planning unit.
function resolveBarangayId(string $city, ?string $barangay): ?int {
    if (!$barangay) return null;
    $row = dbOne('SELECT barangay_id FROM barangays WHERE LOWER(city)=LOWER(TRIM(?)) AND LOWER(name)=LOWER(TRIM(?))', [$city,$barangay]);
    return $row ? (int)$row['barangay_id'] : null;
}

// ── DB helpers ──────────────────────────────────────────────
function dbQuery(string $sql, array $params = []): PDOStatement {
    $stmt = getDB()->prepare($sql);
    $stmt->execute($params);
    return $stmt;
}
function dbOne(string $sql, array $p = []): ?array {
    $r = dbQuery($sql, $p)->fetch();
    return $r ?: null;
}
function dbAll(string $sql, array $p = []): array {
    return dbQuery($sql, $p)->fetchAll();
}
function dbLastId(): int {
    return (int) getDB()->lastInsertId();
}

// ── Session helpers ─────────────────────────────────────────
function isLoggedIn(): bool   { return !empty($_SESSION['user_id']); }
function isAdmin(): bool      { return isLoggedIn() && ($_SESSION['role'] ?? '') === 'admin'; }
function isUser(): bool       { return isLoggedIn() && in_array($_SESSION['role'] ?? '', ['user','admin']); }
function currentUserId(): int { return (int)($_SESSION['user_id'] ?? 0); }
function currentRole(): string  { return $_SESSION['role']     ?? 'guest'; }
function currentName(): string  { return $_SESSION['fullname'] ?? 'Guest'; }

function requireLogin(): void {
    if (!isLoggedIn()) { redirect('login.php'); }
}
function requireAdmin(): void {
    if (!isAdmin())    { redirect('index.php?msg=unauthorized'); }
}

function setSession(array $user): void {
    session_regenerate_id(true);
    $_SESSION['user_id']  = (int)$user['user_id'];
    $_SESSION['fullname'] = $user['fullname'];
    $_SESSION['email']    = $user['email'];
    $_SESSION['role']     = $user['role'];
    $_SESSION['pic']      = $user['profile_picture'] ?? '';
}
function clearSession(): void {
    session_unset();
    session_destroy();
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
function csrfField(): string {
    return '<input type="hidden" name="csrf" value="' . csrf() . '">';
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
//function intal($v): int   { return (int)filter_var($v, FILTER_SANITIZE_NUMBER_INT); }
//function floatVal($v): float { return (float)filter_var($v, FILTER_SANITIZE_NUMBER_FLOAT, FILTER_FLAG_ALLOW_FRACTION); }
function cleanEmail(?string $v): string { return filter_var(trim((string)$v), FILTER_SANITIZE_EMAIL); }
function validEmail(string $e): bool    { return (bool)filter_var($e, FILTER_VALIDATE_EMAIL); }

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
    ];
    [$cls,$lbl] = $map[$s] ?? ['',ucfirst($s)];
    return "<span class='pill $cls'>$lbl</span>";
}
function getClientIP(): string {
    return $_SERVER['HTTP_CLIENT_IP'] ?? $_SERVER['HTTP_X_FORWARDED_FOR'] ?? $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0';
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
// Renders a breadcrumb trail. Always starts at Home; pass the chain of
// crumbs after it, e.g. breadcrumbs([['label'=>'Admin','url'=>'...'],
// ['label'=>'Stations']]) — omit 'url' on the last one since it's the
// current page and shouldn't be a link.
function breadcrumbs(array $items): string {
    $html = '<nav class="breadcrumbs" aria-label="Breadcrumb"><a href="'.BASE_URL.'/index.php"><i class="bi bi-house-door"></i></a>';
    foreach ($items as $it) {
        $html .= '<i class="bi bi-chevron-right bc-sep"></i>';
        $html .= !empty($it['url'])
            ? '<a href="'.clean($it['url']).'">'.clean($it['label']).'</a>'
            : '<span class="bc-current">'.clean($it['label']).'</span>';
    }
    return $html.'</nav>';
}
function getSettings(): array {
    return dbOne('SELECT * FROM settings LIMIT 1') ?? [
        'site_name'=>'STARQE','contact_email'=>'support@starqe.ph',
        'default_price'=>12,'maintenance_mode'=>0,
        'booking_advance_days'=>7,'max_booking_hours'=>8
    ];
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
