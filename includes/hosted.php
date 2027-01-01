<?php
// Hosting such as Vercel, where the database is Postgres and files do not last.
// config.php loads this only when DATABASE_URL is set; on WAMP it is never used.
//
// Queries are written once, in MySQL's words. pgSql() changes what Postgres
// spells differently, and database/postgres/schema.sql creates the MySQL
// functions it lacks (IF, YEAR, DATE_FORMAT, SUM of a comparison and so on).

// The host ends HTTPS in front of the site and says so in headers it writes itself.
if (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https') $_SERVER['HTTPS'] = 'on';

function hostedBaseUrl(): string {
    $host = $_SERVER['HTTP_X_FORWARDED_HOST'] ?? $_SERVER['HTTP_HOST'] ?? 'localhost';
    if (!preg_match('/^[a-z0-9.-]+(:\d+)?$/i', $host)) $host = 'localhost';
    return (empty($_SERVER['HTTPS']) ? 'http://' : 'https://') . $host;
}
function hostedClientIP(): string {
    return trim(explode(',', $_SERVER['HTTP_X_VERCEL_FORWARDED_FOR'] ?? $_SERVER['HTTP_X_FORWARDED_FOR'] ?? '')[0]);
}

// ── Database ────────────────────────────────────────────────
function pgConnect(string $url): PDO {
    $u = parse_url($url);
    parse_str($u['query'] ?? '', $opt);
    $dsn = sprintf('pgsql:host=%s;port=%d;dbname=%s;sslmode=%s;connect_timeout=15',
        $u['host'] ?? '', $u['port'] ?? 5432, ltrim($u['path'] ?? '', '/'), $opt['sslmode'] ?? 'require');
    return new PDO($dsn, rawurldecode($u['user'] ?? ''), rawurldecode($u['pass'] ?? ''), [
        PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        // One trip per query and nothing left on the server, as a shared
        // connection pool needs.
        (PHP_VERSION_ID >= 80400 ? Pdo\Pgsql::ATTR_DISABLE_PREPARES : PDO::PGSQL_ATTR_DISABLE_PREPARES) => true,
    ]);
}

// What makes a row "the same one", for INSERT ... ON DUPLICATE KEY UPDATE.
const PG_SAME_ROW = ['login_attempts' => 'email_hash', 'php_sessions' => 'id'];

function pgSql(string $sql): string {
    static $done = [];
    if (isset($done[$sql])) return $done[$sql];

    // Text in quotes is set aside so nothing below can change it.
    $kept = [];
    $s = preg_replace_callback("/'(?:[^'\\\\]|''|\\\\.)*'/s", function ($m) use (&$kept) {
        $kept[] = $m[0];
        return "'" . (count($kept) - 1) . "'";
    }, $sql);

    $s = str_replace('`', '"', $s);
    $s = preg_replace('/\bSHOW TABLES LIKE\b/', 'SELECT tablename FROM pg_tables WHERE tablename =', $s);
    $s = preg_replace('/\bST_Distance_Sphere\(geo_point, ST_SRID\(POINT\(\?,\?\),4326\)\)/', 'metres_from(longitude, latitude, ?, ?)', $s);
    $s = preg_replace('/\bNOW\(\)/', 'site_now()', $s);
    $s = preg_replace('/\bCURDATE\(\)/', 'site_now()::date', $s);
    $s = preg_replace('/\bIF\(/', '"if"(', $s);
    $s = preg_replace('/\bINTERVAL (\d+) (MINUTE|HOUR|DAY|MONTH)\b/', "INTERVAL '$1 $2'", $s);
    $s = preg_replace('/\bLIKE\b/', 'ILIKE', $s);

    if (preg_match('/^\s*INSERT (IGNORE )?INTO (\w+)/', $s, $m)) {
        if ($m[1]) {
            $s = preg_replace('/INSERT IGNORE/', 'INSERT', $s, 1) . ' ON CONFLICT DO NOTHING';
        } elseif (preg_match('/^(.*)\bON DUPLICATE KEY UPDATE\b(.*)$/s', $s, $d)) {
            if (!isset(PG_SAME_ROW[$m[2]])) throw new LogicException("Add {$m[2]} to PG_SAME_ROW.");
            $s = $d[1] . 'ON CONFLICT (' . PG_SAME_ROW[$m[2]] . ') DO UPDATE SET '
               . preg_replace('/\bVALUES\((\w+)\)/', 'EXCLUDED.$1', $d[2]);
        }
        $s .= ' RETURNING *';   // the first column is the new id; see dbLastId()
    }
    return $done[$sql] = preg_replace_callback("/'(\\d+)'/", fn($m) => $kept[(int)$m[1]], $s);
}

// ── Sessions ────────────────────────────────────────────────
// Kept in the database: the host runs several copies of the site and throws
// their files away. Only a hash of each id is stored, so a copy of the table
// signs nobody in.
final class DbSessions implements SessionHandlerInterface, SessionUpdateTimestampHandlerInterface {
    private const LIFETIME = 4 * 3600;

    public function open(string $path, string $name): bool { return true; }
    public function close(): bool { return true; }
    public function read(string $id): string { return $this->find($id) ?? ''; }
    public function validateId(string $id): bool { return $this->find($id) !== null; }

    public function write(string $id, string $data): bool {
        // Nothing to remember: not worth a row.
        if ($data === '' && $this->find($id) === null) return true;
        return $this->run('INSERT INTO php_sessions (id,data,seen_at) VALUES (?,?,?)
            ON DUPLICATE KEY UPDATE data=VALUES(data), seen_at=VALUES(seen_at)', [hash('sha256', $id), $data, time()]);
    }
    public function updateTimestamp(string $id, string $data): bool {
        return $this->run('UPDATE php_sessions SET seen_at=? WHERE id=?', [time(), hash('sha256', $id)]);
    }
    public function destroy(string $id): bool {
        return $this->run('DELETE FROM php_sessions WHERE id=?', [hash('sha256', $id)]);
    }
    public function gc(int $max): int|false {
        return $this->run('DELETE FROM php_sessions WHERE seen_at<?', [time() - self::LIFETIME]) ? 0 : false;
    }
    private function find(string $id): ?string {
        return dbOne('SELECT data FROM php_sessions WHERE id=? AND seen_at>=?', [hash('sha256', $id), time() - self::LIFETIME])['data'] ?? null;
    }
    private function run(string $sql, array $p): bool {
        // An error part-way through a booking leaves its transaction open.
        if (getDB()->inTransaction()) getDB()->rollBack();
        dbQuery($sql, $p);
        return true;
    }
}
ini_set('session.use_strict_mode', '1');
ini_set('session.gc_probability', '1');
ini_set('session.gc_divisor', '100');
session_set_save_handler(new DbSessions(), true);
