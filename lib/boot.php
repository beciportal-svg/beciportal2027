<?php
/* beciportal – shared server code: settings, database, sign-in, security.
   Every page (index.php, api.php, invoice.php, install.php) starts with: require __DIR__ . '/lib/boot.php'; */

declare(strict_types=1);
define('APP', 'beciportal');
define('ROOT', dirname(__DIR__));
define('UPLOADS', ROOT . '/uploads');
const CAMPUSES = ['EOP', 'City', 'Sparta'];
const ROLES = ['super' => 'Super user', 'sales' => 'Sales manager', 'agent' => 'Agent'];

/* ---------- settings (config.php is made once by install.php and is never put in GitHub) ---------- */
function cfg(?string $k = null) {
    static $c = null;
    if ($c === null) $c = is_file(ROOT . '/config.php') ? (require ROOT . '/config.php') : [];
    return $k === null ? $c : ($c[$k] ?? null);
}
function installed(): bool { return is_file(ROOT . '/config.php'); }

/* ---------- database: MySQL on Hostinger (SQLite only for testing on a computer) ---------- */
function db(): PDO {
    static $pdo = null;
    if ($pdo) return $pdo;
    $c = cfg();
    if (($c['driver'] ?? 'mysql') === 'sqlite') {
        $pdo = new PDO('sqlite:' . $c['sqlite']);
        $pdo->exec('PRAGMA foreign_keys = ON');
    } else {
        $pdo = new PDO("mysql:host={$c['db_host']};dbname={$c['db_name']};charset=utf8mb4", $c['db_user'], $c['db_pass']);
    }
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
    $pdo->setAttribute(PDO::ATTR_EMULATE_PREPARES, false);
    return $pdo;
}
function q(string $sql, array $p = []): PDOStatement { $s = db()->prepare($sql); $s->execute($p); return $s; }
function one(string $sql, array $p = []) { $r = q($sql, $p)->fetch(); return $r === false ? null : $r; }
function all(string $sql, array $p = []): array { return q($sql, $p)->fetchAll(); }
function val(string $sql, array $p = []) { $v = q($sql, $p)->fetchColumn(); return $v === false ? null : $v; }
function now(): string { return date('Y-m-d H:i:s'); }
function today(): string { return date('Y-m-d'); }
function setting(string $k, $def = null) { $v = val('SELECT v FROM settings WHERE k = ?', [$k]); return $v === null ? $def : $v; }
function setting_set(string $k, $v): void {
    if (one('SELECT k FROM settings WHERE k = ?', [$k])) q('UPDATE settings SET v = ? WHERE k = ?', [(string)$v, $k]);
    else q('INSERT INTO settings (k, v) VALUES (?, ?)', [$k, (string)$v]);
}

/* next number like C-2027-0442 or INV-2027-0052, counted per year */
function next_no(string $prefix): string {
    $y = date('Y'); $k = "seq_{$prefix}_{$y}";
    $n = (int)setting($k, '0') + 1; setting_set($k, $n);
    return sprintf('%s-%s-%04d', $prefix, $y, $n);
}

/* ---------- security headers + session ---------- */
function boot_web(): void {
    date_default_timezone_set(cfg('timezone') ?: 'Asia/Manila');
    header('X-Frame-Options: DENY');
    header('X-Content-Type-Options: nosniff');
    header('Referrer-Policy: same-origin');
    header('X-Robots-Tag: noindex, nofollow');
    header('Permissions-Policy: camera=(), microphone=(), geolocation=()');
    $secure = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');
    session_name('beciportal');
    session_set_cookie_params(['lifetime' => 0, 'path' => '/', 'secure' => $secure, 'httponly' => true, 'samesite' => 'Lax']);
    session_start();
    if (empty($_SESSION['csrf'])) $_SESSION['csrf'] = bin2hex(random_bytes(24));
    // signed out after 8 hours
    if (!empty($_SESSION['uid']) && time() - ($_SESSION['at'] ?? 0) > 8 * 3600) { $_SESSION = []; session_regenerate_id(true); }
}
function h($s): string { return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); }

/* ---------- who is signed in ---------- */
function me(): ?array {
    static $m = false;
    if ($m !== false) return $m;
    $m = null;
    if (empty($_SESSION['uid'])) return null;
    $u = one('SELECT u.*, a.name AS agency_name, a.status AS agency_status FROM users u LEFT JOIN agencies a ON a.id = u.agency_id WHERE u.id = ?', [$_SESSION['uid']]);
    if (!$u || !(int)$u['active'] || (int)$u['v'] !== (int)($_SESSION['uv'] ?? 0)) return null;
    if ($u['role'] === 'agent' && $u['agency_status'] !== 'approved') return null;
    return $m = $u;
}
function is_role(string ...$r): bool { $m = me(); return $m && in_array($m['role'], $r, true); }
function is_staff(): bool { return is_role('super', 'sales'); }

/* ---------- logins: 5 wrong tries = 15 minutes wait for that device/network ---------- */
function ip(): string { return substr($_SERVER['REMOTE_ADDR'] ?? '0', 0, 64); }
function login_blocked(): int {
    $r = one('SELECT n, until FROM attempts WHERE ip = ?', [ip()]);
    if ($r && $r['until'] && strtotime($r['until']) > time()) return (int)ceil((strtotime($r['until']) - time()) / 60);
    return 0;
}
function login_fail(): void {
    $r = one('SELECT n FROM attempts WHERE ip = ?', [ip()]);
    $n = ($r ? (int)$r['n'] : 0) + 1;
    $until = $n >= 5 ? date('Y-m-d H:i:s', time() + 900) : null;
    if ($r) q('UPDATE attempts SET n = ?, until = ? WHERE ip = ?', [$n >= 5 ? 0 : $n, $until, ip()]);
    else q('INSERT INTO attempts (ip, n, until) VALUES (?, ?, ?)', [ip(), $n, $until]);
}
function login_ok(array $u): void {
    q('DELETE FROM attempts WHERE ip = ?', [ip()]);
    session_regenerate_id(true);
    $_SESSION['uid'] = (int)$u['id']; $_SESSION['uv'] = (int)$u['v']; $_SESSION['at'] = time();
    $_SESSION['csrf'] = bin2hex(random_bytes(24));
    q('UPDATE users SET last_login = ? WHERE id = ?', [now(), $u['id']]);
}

/* ---------- activity log ---------- */
function logit(string $what, string $detail = ''): void {
    $m = me();
    q('INSERT INTO activity (user_id, what, detail, created_at) VALUES (?, ?, ?, ?)', [$m['id'] ?? null, $what, mb_substr($detail, 0, 500), now()]);
}

/* ---------- money + rooms ---------- */
function price(int $course, int $room, int $weeks, int $n = 1): array {
    $c = (float)val('SELECT price_week FROM courses WHERE id = ?', [$course]);
    $r = (float)val('SELECT price_week FROM room_types WHERE id = ?', [$room]);
    $fee = (float)setting('reg_fee', '100');
    $t = $c * $weeks; $a = $r * $weeks; $per = $t + $a + $fee;
    return ['tuition' => $t, 'room' => $a, 'fee' => $fee, 'per' => $per, 'total' => $per * max(1, $n)];
}
/* a stay of N weeks runs from the start date (Monday) to the Friday/Saturday of the last week */
function end_date(string $start, int $weeks): string { return date('Y-m-d', strtotime($start . ' +' . ($weeks * 7 - 2) . ' days')); }
/* open beds for a campus + room type between two dates (pending and confirmed students hold a bed) */
function free_beds(string $campus, int $room, string $start, int $weeks, int $skip = 0): int {
    $r = one('SELECT cap, rooms FROM room_types WHERE id = ? AND campus = ?', [$room, $campus]);
    if (!$r) return 0;
    $cap = (int)$r['cap']; $rooms = (int)$r['rooms'];
    $end = end_date($start, $weeks);
    $used = (int)val("SELECT COUNT(*) FROM students WHERE campus = ? AND room_type_id = ? AND status IN ('pending','confirmed') AND id <> ? AND start_date <= ? AND end_date >= ?",
        [$campus, $room, $skip, $end, $start]);
    return $rooms * $cap - $used;
}
function valid_date(string $d): bool { $t = DateTime::createFromFormat('Y-m-d', $d); return $t && $t->format('Y-m-d') === $d; }

/* ---------- invoice: made automatically when a registration is approved ---------- */
function make_invoice(int $sid): int {
    $s = one('SELECT s.*, c.name AS course, r.name AS room, r.building AS bld FROM students s JOIN courses c ON c.id = s.course_id JOIN room_types r ON r.id = s.room_type_id WHERE s.id = ?', [$sid]);
    $p = price((int)$s['course_id'], (int)$s['room_type_id'], (int)$s['weeks']);
    $lines = [
        ["Tuition: {$s['course']} ({$s['weeks']} weeks)", $p['tuition']],
        ["Accommodation: " . ($s['campus'] === 'EOP' && $s['bld'] ? str_replace('EOP ', '', $s['bld']) . ' · ' : '') . "{$s['room']}, {$s['campus']} Campus ({$s['weeks']} weeks)", $p['room']],
        ['Registration fee (one-time)', $p['fee']],
    ];
    $due = date('Y-m-d', strtotime($s['start_date'] . ' -14 days'));
    if ($due < date('Y-m-d', strtotime('+7 days'))) $due = date('Y-m-d', strtotime('+7 days'));
    q('INSERT INTO invoices (no, student_id, agency_id, issue_date, due_date, total, status, lines_json, created_at) VALUES (?,?,?,?,?,?,?,?,?)',
        [next_no('INV'), $sid, $s['agency_id'], today(), $due, $p['per'], 'unpaid', json_encode($lines, JSON_UNESCAPED_UNICODE), now()]);
    return (int)db()->lastInsertId();
}
