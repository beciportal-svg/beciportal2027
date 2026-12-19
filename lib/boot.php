<?php
/* beciportal – shared server code: settings, database, sign-in, security.
   Every page (index.php, api.php, invoice.php, install.php) starts with: require __DIR__ . '/lib/boot.php'; */

declare(strict_types=1);
define('APP', 'beciportal');
define('ROOT', dirname(__DIR__));
define('UPLOADS', ROOT . '/uploads');
const CAMPUSES = ['EOP', 'City', 'Sparta'];
const ROLES = ['super' => 'Super Admin', 'president' => 'President', 'vp' => 'Vice President', 'sales' => 'Sales manager', 'director' => 'Campus Director', 'marketing' => 'Marketing Manager', 'agent' => 'Agent', 'student' => 'Student', 'observer' => 'Co-developer (view only)'];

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
    $t = ['C' => 'students', 'Q' => 'quotes', 'INV' => 'invoices'][$prefix] ?? null;
    $n = (int)setting($k, '0');
    do { $n++; $no = sprintf('%s-%s-%04d', $prefix, $y, $n); } while ($t && val("SELECT 1 FROM $t WHERE no = ?", [$no]));   // never a number that is already used
    setting_set($k, $n);
    return $no;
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
    $GLOBALS['BP_SECURE'] = $secure;
    /* sessions live in a private folder, so the hosting does not end them early (its default is 24 minutes) */
    $sp = UPLOADS . '/sessions'; if (!is_dir($sp)) @mkdir($sp, 0700, true);
    if (is_dir($sp) && is_writable($sp)) { ini_set('session.save_path', $sp); ini_set('session.gc_maxlifetime', (string)(9 * 3600)); }
    ini_set('session.use_strict_mode', '1');
    session_name('beciportal');
    session_set_cookie_params(['lifetime' => 0, 'path' => '/', 'secure' => $secure, 'httponly' => true, 'samesite' => 'Lax']);
    session_start();
    if (empty($_SESSION['csrf'])) $_SESSION['csrf'] = bin2hex(random_bytes(24));
    if (!empty($_SESSION['uid'])) {
        $idle = time() - ($_SESSION['seen'] ?? $_SESSION['at'] ?? 0);
        // not remembered: signed out after 30 minutes without activity, and after 8 hours in any case
        if (empty($_SESSION['rm']) && ($idle > IDLE_MIN * 60 || time() - ($_SESSION['at'] ?? 0) > 8 * 3600)) { $_SESSION = ['csrf' => bin2hex(random_bytes(24)), 'out' => 'idle']; session_regenerate_id(true); }
        else $_SESSION['seen'] = time();
    }
    if (empty($_SESSION['uid'])) remember_login();
}
/* ---------- age limits per campus (Sparta: 18–39). The age counts on the course start date. ---------- */
function age_rules(): array {
    $r = json_decode((string)setting('age_rules', ''), true);
    if (!is_array($r)) $r = ['Sparta' => [18, 39]];
    $out = [];
    foreach (CAMPUSES as $c) if (isset($r[$c]) && is_array($r[$c])) { $lo = (int)($r[$c][0] ?? 0); $hi = (int)($r[$c][1] ?? 0); if ($lo || $hi) $out[$c] = [$lo, $hi]; }
    return $out;
}
function age_on(string $dob, string $on): int { $a = new DateTime($dob); $b = new DateTime($on); return (int)$a->diff($b)->y; }
function age_check(string $campus, string $dob, string $start): ?string {
    $r = age_rules()[$campus] ?? null; if (!$r || !valid_date($dob)) return null;
    $age = age_on($dob, valid_date($start) ? $start : today());
    [$lo, $hi] = $r;
    if (($lo && $age < $lo) || ($hi && $age > $hi))
        return "$campus Campus accepts students aged " . ($lo && $hi ? "{$lo}–{$hi}" : ($lo ? "{$lo} or older" : "up to {$hi}")) . ". This student is $age on the start date. Please choose another campus.";
    return null;
}
/* ---------- one nationality per room (EOP and Sparta) ----------
   The system counts rooms per room type, not room numbers. So the rule is: at any moment a room type can hold at most
   one student of each nationality per room (2 rooms → at most 2 Koreans at the same time, never 2 in one room).
   Single rooms and City Campus are not affected. */
function mix_campuses(): array { $r = json_decode((string)setting('mix_rules', ''), true); return is_array($r) ? array_values(array_intersect(CAMPUSES, $r)) : ['EOP', 'Sparta']; }
function nat_key(string $n): string {
    $n = mb_strtolower(trim($n));
    $map = ['korean' => 'korea', 'south korea' => 'korea', 'republic of korea' => 'korea', 'japanese' => 'japan', 'taiwanese' => 'taiwan', 'chinese' => 'china', 'vietnamese' => 'vietnam', 'viet nam' => 'vietnam',
            'thai' => 'thailand', 'mongolian' => 'mongolia', 'saudi' => 'saudi arabia', 'saudi arabian' => 'saudi arabia', 'russian' => 'russia', 'brazilian' => 'brazil', 'turkish' => 'türkiye', 'turkey' => 'türkiye',
            'filipino' => 'philippines', 'indonesian' => 'indonesia', 'malaysian' => 'malaysia', 'kazakh' => 'kazakhstan', 'uzbek' => 'uzbekistan', 'emirati' => 'uae', 'kuwaiti' => 'kuwait', 'omani' => 'oman', 'qatari' => 'qatar', 'iraqi' => 'iraq', 'libyan' => 'libya', 'colombian' => 'colombia', 'spanish' => 'spain', 'italian' => 'italy', 'french' => 'france', 'german' => 'germany'];
    return $map[$n] ?? $n;
}
/* null = fine; otherwise who blocks it and the first start date that would work */
function nat_conflict(string $campus, int $room, string $start, int $weeks, string $nat, int $skip = 0): ?array {
    $k = nat_key($nat); if ($k === '' || $k === 'other' || !in_array($campus, mix_campuses(), true)) return null;
    $rt = one('SELECT name, cap, rooms FROM room_types WHERE id = ? AND campus = ?', [$room, $campus]);
    if (!$rt || (int)$rt['cap'] < 2) return null;
    $rooms = max(1, (int)$rt['rooms']);
    $rows = array_values(array_filter(all("SELECT id, name, nationality, start_date, end_date FROM students WHERE campus = ? AND room_type_id = ? AND status IN ('pending','confirmed') AND id <> ? AND end_date >= ? ORDER BY start_date LIMIT 2000",
        [$campus, $room, $skip, $start]), fn($r) => nat_key((string)$r['nationality']) === $k));
    $len = $weeks * 7 - 2;
    /* the most students of this nationality there at the same time between $s and $e */
    $peak = function (string $s, string $e) use ($rows): array { $ev = []; $who = [];
        foreach ($rows as $r) { if ($r['start_date'] > $e || $r['end_date'] < $s) continue; $who[] = $r;
            $a = max($s, $r['start_date']); $z = min($e, $r['end_date']); $ev[] = [$a, 1]; $ev[] = [date('Y-m-d', strtotime($z . ' +1 day')), -1]; }
        usort($ev, fn($x, $y) => [$x[0], $x[1]] <=> [$y[0], $y[1]]); $c = 0; $mx = 0; foreach ($ev as $v) { $c += $v[1]; $mx = max($mx, $c); }
        return [$mx, $who]; };
    $end = date('Y-m-d', strtotime("$start +$len days"));
    [$mx, $who] = $peak($start, $end);
    if ($mx < $rooms) return null;
    /* suggest the first later start (the day after one of them leaves) that works for the same number of weeks */
    $next = null; $cands = array_unique(array_map(fn($r) => date('Y-m-d', strtotime($r['end_date'] . ' +1 day')), $rows)); sort($cands);
    foreach ($cands as $c) { if ($c <= $start) continue; if ($peak($c, date('Y-m-d', strtotime("$c +$len days")))[0] < $rooms) { $next = $c; break; } }
    return ['nat' => $nat, 'count' => $mx, 'rooms' => $rooms, 'room' => $rt['name'], 'until' => max(array_map(fn($r) => $r['end_date'], $who)), 'next' => $next];
}
function nat_message(string $campus, array $c): string {
    $d = fn($x) => date('M j, Y', strtotime($x));
    return "$campus Campus does not put two students of the same nationality in one room. {$c['room']} already has {$c['count']} " . ($c['count'] === 1 ? 'student' : 'students') . " from {$c['nat']} in these dates (" . $c['rooms'] . ' ' . ($c['rooms'] === 1 ? 'room' : 'rooms') . '). '
        . ($c['next'] ? 'Choose another room type, or a start date from ' . $d($c['next']) . '.' : 'Choose another room type or campus.');
}
/* ---------- indexes: let the database find rows without reading whole tables ---------- */
const INDEXES = [
    ['students', 'st_agency', 'agency_id, status'], ['students', 'st_rooms', 'campus, room_type_id, status, start_date, end_date'],
    ['students', 'st_status', 'status, start_date'], ['students', 'st_end', 'status, end_date'], ['students', 'st_created', 'created_at'],
    ['students', 'st_name', 'name'], ['students', 'st_plan', 'plan, part'], ['students', 'st_educare', 'educare_id'],
    ['invoices', 'inv_agency', 'agency_id, status'], ['invoices', 'inv_student', 'student_id'], ['invoices', 'inv_status', 'status, due_date'],
    ['holds', 'hd_rooms', 'campus, room_type_id, status'], ['holds', 'hd_expire', 'status, expires_at'],
    ['quotes', 'q_agency', 'agency_id'], ['documents', 'doc_student', 'student_id'], ['users', 'u_agency', 'agency_id'],
    ['activity', 'act_user', 'user_id, what, created_at'], ['activity', 'act_time', 'created_at'], ['tokens', 'tok_user', 'user_id'],
    ['activity', 'act_ip', 'ip'], ['activity', 'act_what', 'what, created_at'],
    ['agencies', 'ag_status', 'status, name'], ['agencies', 'ag_educare', 'educare_id'],
];
function add_indexes(PDO $pdo, string $driver): void {
    foreach (INDEXES as [$t, $name, $cols]) {
        try {
            if ($driver === 'sqlite') { $pdo->exec("CREATE INDEX IF NOT EXISTS $name ON $t ($cols)"); continue; }
            $has = $pdo->prepare('SELECT COUNT(*) FROM information_schema.statistics WHERE table_schema = DATABASE() AND table_name = ? AND index_name = ?');
            $has->execute([$t, $name]);
            if ((int)$has->fetchColumn()) { /* rebuild an old, narrower index of the same name */
                $cnt = $pdo->prepare('SELECT COUNT(*) FROM information_schema.statistics WHERE table_schema = DATABASE() AND table_name = ? AND index_name = ?'); $cnt->execute([$t, $name]);
                if ((int)$cnt->fetchColumn() === count(explode(',', $cols))) continue;
                $pdo->exec("DROP INDEX $name ON $t");
            }
            $pdo->exec("CREATE INDEX $name ON $t ($cols)");
        } catch (Throwable $e) { /* an index that cannot be made is skipped; the system still works */ }
    }
}
/* ---------- remember me: a 30-day token for one device (stored hashed, swapped on every use) ---------- */
const IDLE_MIN = 30; const REMEMBER_DAYS = 30;
function rm_cookie(string $val, int $until): void {
    setcookie('bp_rm', $val, ['expires' => $until, 'path' => '/', 'secure' => !empty($GLOBALS['BP_SECURE']), 'httponly' => true, 'samesite' => 'Lax']);
}
function remember_new(array $u): void {
    ensure_schema();
    $sel = bin2hex(random_bytes(9)); $val = bin2hex(random_bytes(32)); $exp = time() + REMEMBER_DAYS * 86400;
    q('INSERT INTO tokens (user_id, selector, vhash, uv, ua, created_at, expires_at, last_used) VALUES (?,?,?,?,?,?,?,?)',
        [$u['id'], $sel, hash('sha256', $val), (int)$u['v'], device_name(), now(), date('Y-m-d H:i:s', $exp), now()]);
    rm_cookie("$sel:$val", $exp); $_SESSION['rm'] = $sel;
    if (mt_rand(1, 20) === 1) q('DELETE FROM tokens WHERE expires_at < ?', [now()]);
}
function remember_login(): void {
    $c = (string)($_COOKIE['bp_rm'] ?? ''); if (!preg_match('/^([a-f0-9]{18}):([a-f0-9]{64})$/', $c, $mm)) return;
    try { ensure_schema(); $t = one('SELECT * FROM tokens WHERE selector = ?', [$mm[1]]); } catch (Throwable $e) { return; }
    $bad = function () use ($t) { if ($t) q('DELETE FROM tokens WHERE id = ?', [$t['id']]); rm_cookie('', time() - 3600); };
    if (!$t || $t['expires_at'] < now()) { $bad(); return; }
    if (!hash_equals($t['vhash'], hash('sha256', $mm[2]))) { q('DELETE FROM tokens WHERE user_id = ?', [$t['user_id']]); q('UPDATE users SET v = v + 1 WHERE id = ?', [$t['user_id']]); rm_cookie('', time() - 3600); return; } // stolen or old copy: sign out every device of this account
    $u = one('SELECT u.*, a.status AS ast FROM users u LEFT JOIN agencies a ON a.id = u.agency_id WHERE u.id = ?', [$t['user_id']]);
    if (!$u || !(int)$u['active'] || (int)$u['v'] !== (int)$t['uv'] || ($u['role'] === 'agent' && $u['ast'] !== 'approved')) { $bad(); return; }
    session_regenerate_id(true);
    $_SESSION['uid'] = (int)$u['id']; $_SESSION['uv'] = (int)$u['v']; $_SESSION['at'] = time(); $_SESSION['seen'] = time(); $_SESSION['rm'] = $t['selector'];
    $_SESSION['csrf'] = bin2hex(random_bytes(24));
    $val = bin2hex(random_bytes(32)); $exp = strtotime($t['expires_at']);
    q('UPDATE tokens SET vhash = ?, last_used = ?, ua = ? WHERE id = ?', [hash('sha256', $val), now(), device_name(), $t['id']]);
    rm_cookie($t['selector'] . ':' . $val, $exp);
}
function remember_forget(): void {
    if (!empty($_SESSION['rm'])) q('DELETE FROM tokens WHERE selector = ?', [(string)$_SESSION['rm']]);
    $c = (string)($_COOKIE['bp_rm'] ?? ''); if ($c && strpos($c, ':')) q('DELETE FROM tokens WHERE selector = ?', [explode(':', $c)[0]]);
    rm_cookie('', time() - 3600);
}
/* a short, readable device name, e.g. "Chrome on Windows" */
function device_name(): string {
    $a = (string)($_SERVER['HTTP_USER_AGENT'] ?? '');
    $b = preg_match('/Edg\//', $a) ? 'Edge' : (preg_match('/OPR\//', $a) ? 'Opera' : (preg_match('/SamsungBrowser/', $a) ? 'Samsung Internet' : (preg_match('/Chrome\//', $a) ? 'Chrome' : (preg_match('/Firefox\//', $a) ? 'Firefox' : (preg_match('/Safari\//', $a) ? 'Safari' : 'Browser')))));
    $o = preg_match('/iPhone/', $a) ? 'iPhone' : (preg_match('/iPad/', $a) ? 'iPad' : (preg_match('/Android/', $a) ? 'Android' : (preg_match('/Windows/', $a) ? 'Windows' : (preg_match('/Mac OS X/', $a) ? 'Mac' : (preg_match('/Linux/', $a) ? 'Linux' : 'a device')))));
    return "$b on $o";
}
function h($s): string { return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); }

/* ---------- who is signed in ---------- */
function me(): ?array {
    static $m = false;
    if ($m !== false) return $m;
    $m = null;
    if (empty($_SESSION['uid'])) return null;
    $u = one('SELECT u.*, a.name AS agency_name, a.status AS agency_status, a.country AS agency_country FROM users u LEFT JOIN agencies a ON a.id = u.agency_id WHERE u.id = ?', [$_SESSION['uid']]);
    if (!$u || !(int)$u['active'] || (int)$u['v'] !== (int)($_SESSION['uv'] ?? 0)) return null;
    if ($u['role'] === 'agent' && $u['agency_status'] !== 'approved') return null;
    return $m = $u;
}
function is_role(string ...$r): bool { $m = me(); return $m && in_array($m['role'], $r, true); }
function is_staff(): bool { return is_role('super', 'president', 'vp', 'sales', 'director', 'marketing'); }
/* a Campus Director works on one campus only; '' = every campus */
function my_campus(?array $m = null): string { $m = $m ?? me(); return $m && $m['role'] === 'director' ? (string)($m['campus'] ?? '') : ''; }

/* ---------- logins: 5 wrong tries = 15 minutes wait for that device/network ---------- */
/* the visitor's IP. Behind Cloudflare set 'trust_cloudflare' => true in config.php, so the real IP is used (otherwise that header could be faked). */
function ip(): string {
    $ip = (string)($_SERVER['REMOTE_ADDR'] ?? '0');
    if (cfg('trust_cloudflare') && !empty($_SERVER['HTTP_CF_CONNECTING_IP']) && filter_var($_SERVER['HTTP_CF_CONNECTING_IP'], FILTER_VALIDATE_IP)) $ip = $_SERVER['HTTP_CF_CONNECTING_IP'];
    return substr($ip, 0, 64);
}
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
    $_SESSION['uid'] = (int)$u['id']; $_SESSION['uv'] = (int)$u['v']; $_SESSION['at'] = time(); $_SESSION['seen'] = time(); unset($_SESSION['rm'], $_SESSION['out']);
    $_SESSION['csrf'] = bin2hex(random_bytes(24));
    q('UPDATE users SET last_login = ? WHERE id = ?', [now(), $u['id']]);
}

/* ---------- activity log ---------- */
/* every entry keeps who (also their name, in case the account is deleted later), what, the IP address and the device */
function logit(string $what, string $detail = '', ?array $who = null): void {
    $m = $who ?? me();
    try { q('INSERT INTO activity (user_id, name, what, detail, ip, ua, created_at) VALUES (?, ?, ?, ?, ?, ?, ?)', [$m['id'] ?? null, $m['name'] ?? null, $what, mb_substr($detail, 0, 500), ip(), device_name(), now()]); }
    catch (Throwable $e) { q('INSERT INTO activity (user_id, what, detail, created_at) VALUES (?, ?, ?, ?)', [$m['id'] ?? null, $what, mb_substr($detail, 0, 500), now()]); }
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
function free_beds(string $campus, int $room, string $start, int $weeks, int $skip = 0, int $skipHold = 0): int {
    $r = one('SELECT cap, rooms FROM room_types WHERE id = ? AND campus = ?', [$room, $campus]);
    if (!$r) return 0;
    $cap = (int)$r['cap']; $rooms = (int)$r['rooms'];
    $end = end_date($start, $weeks);
    $used = (int)val("SELECT COUNT(*) FROM students WHERE campus = ? AND room_type_id = ? AND status IN ('pending','confirmed') AND id <> ? AND start_date <= ? AND end_date >= ?",
        [$campus, $room, $skip, $end, $start]);
    return $rooms * $cap - $used - held_beds($campus, $room, $start, $weeks, $skipHold);
}
function valid_date(string $d): bool { $t = DateTime::createFromFormat('Y-m-d', $d); return $t && $t->format('Y-m-d') === $d; }

/* ---------- room holds: a manager blocks beds for 24 hours, then they are free again by themselves ---------- */
const HOLD_HOURS = 24;
function held_beds(string $campus, int $room, string $start, int $weeks, int $skip = 0): int {
    ensure_schema();
    return (int)val("SELECT COALESCE(SUM(beds),0) FROM holds WHERE campus = ? AND room_type_id = ? AND status = 'active' AND expires_at > ? AND id <> ? AND start_date <= ? AND end_date >= ?",
        [$campus, $room, now(), $skip, end_date($start, $weeks), $start]);
}
/* adds tables that came after the first install (safe to run often) */
function ensure_schema(): void {
    static $done = false; if ($done) return; $done = true;
    $ver = (int)setting('schema', '1');
    if ($ver >= 16) return;
    $sqlite = cfg('driver') === 'sqlite';
    $id = $sqlite ? 'INTEGER PRIMARY KEY AUTOINCREMENT' : 'INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY'; $ref = $sqlite ? 'INTEGER' : 'INT UNSIGNED';
    $t = $sqlite ? '' : ' ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci';
    if ($ver < 2) db()->exec("CREATE TABLE IF NOT EXISTS holds (id $id, campus VARCHAR(16) NOT NULL, room_type_id $ref NOT NULL, beds INT NOT NULL DEFAULT 1, start_date DATE NOT NULL, weeks INT NOT NULL, end_date DATE NOT NULL, agency_id $ref NULL, note VARCHAR(300) NOT NULL DEFAULT '', created_by $ref NULL, created_at DATETIME NOT NULL, expires_at DATETIME NOT NULL, status VARCHAR(16) NOT NULL DEFAULT 'active')$t");
    if ($ver < 3) { add_username(db(), $sqlite); }
    if ($ver < 4) add_campus(db(), $sqlite);
    if ($ver < 5) add_country(db(), $sqlite);
    if ($ver < 6) add_col(db(), $sqlite, 'users', 'pages', 'VARCHAR(300) NULL');
    if ($ver < 7) add_col(db(), $sqlite, 'users', 'photo', 'VARCHAR(40) NULL');
    if ($ver < 8) db()->exec("CREATE TABLE IF NOT EXISTS tokens (id $id, user_id $ref NOT NULL, selector VARCHAR(32) NOT NULL UNIQUE, vhash VARCHAR(64) NOT NULL, uv INT NOT NULL DEFAULT 1, ua VARCHAR(80) NOT NULL DEFAULT '', created_at DATETIME NOT NULL, expires_at DATETIME NOT NULL, last_used DATETIME NULL)$t");
    if ($ver < 9) { if ($sqlite) foreach (['st_agency', 'st_rooms', 'inv_agency', 'hd_rooms'] as $old) db()->exec("DROP INDEX IF EXISTS $old"); add_indexes(db(), $sqlite ? 'sqlite' : 'mysql'); }
    if ($ver < 10) { foreach ([['name', 'VARCHAR(120) NULL'], ['ip', 'VARCHAR(64) NULL'], ['ua', 'VARCHAR(80) NULL']] as [$c, $ty]) add_col(db(), $sqlite, 'activity', $c, $ty); add_indexes(db(), $sqlite ? 'sqlite' : 'mysql'); }
    if ($ver < 11) { add_col(db(), $sqlite, 'students', 'plan', 'VARCHAR(20) NULL'); add_col(db(), $sqlite, 'students', 'part', 'INT NULL'); add_indexes(db(), $sqlite ? 'sqlite' : 'mysql'); }
    if ($ver < 12) { add_col(db(), $sqlite, 'room_types', 'labels', 'TEXT NULL'); add_col(db(), $sqlite, 'students', 'bed', 'VARCHAR(30) NULL'); }
    if ($ver < 13) add_col(db(), $sqlite, 'students', 'bed_lock', 'SMALLINT NOT NULL DEFAULT 0');
    if ($ver < 14) add_col(db(), $sqlite, 'room_types', 'genders', 'TEXT NULL');
    if ($ver < 15) add_col(db(), $sqlite, 'quotes', 'legs', 'TEXT NULL');
    if ($ver < 16) foreach (all("SELECT id FROM students WHERE (no IS NULL OR no = '') AND source = 'portal' ORDER BY id") as $r) q('UPDATE students SET no = ? WHERE id = ?', [next_no('C'), $r['id']]);   // older registrations get their number too
    setting_set('schema', '16');
}
function add_col(PDO $pdo, bool $sqlite, string $t, string $c, string $type): void {
    $has = $sqlite ? (bool)array_filter($pdo->query("PRAGMA table_info($t)")->fetchAll(PDO::FETCH_ASSOC), fn($x) => $x['name'] === $c)
                   : (bool)$pdo->query("SELECT COUNT(*) FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = '$t' AND column_name = '$c'")->fetchColumn();
    if (!$has) $pdo->exec("ALTER TABLE $t ADD COLUMN $c $type");
}
/* Pages each role can have. The Super Admin can switch pages off (or back on) for one account; Dashboard is always on. */
const PAGES = ['logs' => 'Logs', 'approvals' => 'Approvals', 'students' => 'Students', 'invoices' => 'Invoices', 'agencies' => 'Agencies', 'rooms' => 'Room Check', 'quote' => 'Quotation', 'register' => 'Registration', 'setup' => 'Rooms & Prices', 'users' => 'Users & Roles'];
const ROLE_PAGES = [
    'super' => ['approvals', 'students', 'invoices', 'agencies', 'rooms', 'quote', 'register', 'setup', 'users', 'logs'],
    'president' => ['approvals', 'students', 'invoices', 'agencies', 'rooms', 'quote', 'setup'],
    'vp' => ['approvals', 'students', 'invoices', 'agencies', 'rooms', 'quote', 'setup'],
    'sales' => ['approvals', 'students', 'invoices', 'agencies', 'rooms', 'quote', 'register', 'setup'],
    'director' => ['approvals', 'students', 'invoices', 'agencies', 'rooms', 'quote', 'setup'],
    'marketing' => ['approvals', 'students', 'agencies', 'rooms', 'quote', 'invoices', 'setup'],
    'agent' => ['quote', 'rooms', 'register', 'students', 'invoices'],
    'student' => [],
    /* co-developer: sees every page the Super Admin sees, changes nothing */
    'observer' => ['approvals', 'students', 'invoices', 'agencies', 'rooms', 'quote', 'register', 'setup', 'users', 'logs'],
];
/* pages a role CAN be given (Users & Roles › Role access switches them on or off for the whole role) */
const ROLE_CAN = [
    'agent' => ['quote', 'rooms', 'register', 'students', 'invoices'],
    'president' => ['approvals', 'students', 'invoices', 'agencies', 'rooms', 'quote', 'register', 'setup'],
    'vp' => ['approvals', 'students', 'invoices', 'agencies', 'rooms', 'quote', 'register', 'setup'],
    'sales' => ['approvals', 'students', 'invoices', 'agencies', 'rooms', 'quote', 'register', 'setup'],
    'director' => ['approvals', 'students', 'invoices', 'agencies', 'rooms', 'quote', 'register', 'setup'],
    'marketing' => ['approvals', 'students', 'invoices', 'agencies', 'rooms', 'quote', 'register', 'setup'],
];
/* what every account of a role opens: the Super Admin's role switches, or the role's default */
function role_pages(string $role): array {
    if (!isset(ROLE_CAN[$role])) return ROLE_PAGES[$role] ?? [];
    static $set = null; if ($set === null) { $set = json_decode((string)setting('role_pages', ''), true); if (!is_array($set)) $set = []; }
    return isset($set[$role]) && is_array($set[$role]) ? array_values(array_intersect(ROLE_CAN[$role], $set[$role])) : (ROLE_PAGES[$role] ?? []);
}
function my_pages(?array $m = null): array {
    $m = $m ?? me(); if (!$m) return [];
    $fixed = in_array($m['role'], ['super', 'student', 'observer'], true);
    $all = $fixed ? (ROLE_PAGES[$m['role']] ?? []) : role_pages($m['role']);
    if ($fixed || ($m['pages'] ?? null) === null || $m['pages'] === '') return $all;
    return array_values(array_intersect($all, explode(',', (string)$m['pages'])));
}
/* v5: Sales managers look after one or more countries (e.g. "Korea, Japan") */
function add_country(PDO $pdo, bool $sqlite): void {
    $has = $sqlite ? (bool)array_filter($pdo->query('PRAGMA table_info(users)')->fetchAll(PDO::FETCH_ASSOC), fn($c) => $c['name'] === 'country')
                   : (bool)$pdo->query("SELECT COUNT(*) FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = 'users' AND column_name = 'country'")->fetchColumn();
    if (!$has) $pdo->exec('ALTER TABLE users ADD COLUMN country VARCHAR(200) NULL');
}
function clean_countries(string $s): string {
    $out = [];
    foreach (preg_split('/[,;\/]+/', $s) as $c) { $c = trim(preg_replace('/\s+/', ' ', $c)); if ($c !== '') $out[mb_strtolower($c)] = mb_convert_case(mb_substr($c, 0, 40), MB_CASE_TITLE); }
    return implode(', ', array_slice(array_values($out), 0, 8));
}
/* v4: Campus Director accounts belong to one campus */
function add_campus(PDO $pdo, bool $sqlite): void {
    $has = $sqlite ? (bool)array_filter($pdo->query('PRAGMA table_info(users)')->fetchAll(PDO::FETCH_ASSOC), fn($c) => $c['name'] === 'campus')
                   : (bool)$pdo->query("SELECT COUNT(*) FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = 'users' AND column_name = 'campus'")->fetchColumn();
    if (!$has) $pdo->exec('ALTER TABLE users ADD COLUMN campus VARCHAR(16) NULL');
}
/* v3: people sign in with a username (an old account's username starts as its email) */
function add_username(PDO $pdo, bool $sqlite): void {
    $has = $sqlite ? (bool)array_filter($pdo->query('PRAGMA table_info(users)')->fetchAll(PDO::FETCH_ASSOC), fn($c) => $c['name'] === 'username')
                   : (bool)$pdo->query("SELECT COUNT(*) FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = 'users' AND column_name = 'username'")->fetchColumn();
    if (!$has) $pdo->exec('ALTER TABLE users ADD COLUMN username VARCHAR(160) NULL');
    $pdo->exec('UPDATE users SET username = LOWER(email) WHERE username IS NULL OR username = \'\'');
    $idx = $sqlite ? (bool)$pdo->query("SELECT COUNT(*) FROM sqlite_master WHERE type = 'index' AND name = 'us_username'")->fetchColumn()
                   : (bool)$pdo->query("SELECT COUNT(*) FROM information_schema.statistics WHERE table_schema = DATABASE() AND table_name = 'users' AND index_name = 'us_username'")->fetchColumn();
    if (!$idx) $pdo->exec('CREATE UNIQUE INDEX us_username ON users (username)');
}
/* usernames: 3–40 letters, numbers, dot, dash, underscore (old ones may still be an email) */
function clean_username(string $u): string { return strtolower(trim($u)); }
function valid_username(string $u): bool { return (bool)preg_match('/^[a-z0-9][a-z0-9._-]{2,39}$/', $u); }
/* the users table still needs a unique email; people without one get a hidden placeholder */
function login_email(string $email, string $username): string { $e = strtolower(trim($email)); return filter_var($e, FILTER_VALIDATE_EMAIL) ? $e : $username . '@users.beciportal'; }

/* ---------- EduCare link (read-only API that EduCare provides – see EDUCARE-API.md) ---------- */
function educare_on(): bool { return trim((string)setting('educare_url', '')) !== '' && trim((string)setting('educare_key', '')) !== ''; }
/* call EduCare: returns the decoded JSON, or null when EduCare can't be reached or says no */
function educare(string $method, string $path, ?array $body = null, ?int &$status = null): ?array {
    if (!educare_on() || !function_exists('curl_init')) return null;
    $url = rtrim((string)setting('educare_url'), '/') . '/' . ltrim($path, '/');
    $ch = curl_init($url);
    curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 10, CURLOPT_CONNECTTIMEOUT => 5, CURLOPT_FOLLOWLOCATION => false,
        CURLOPT_HTTPHEADER => ['Accept: application/json', 'Content-Type: application/json', 'Authorization: Bearer ' . setting('educare_key')]]);
    if ($method === 'POST') { curl_setopt($ch, CURLOPT_POST, true); curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($body ?? [])); }
    $raw = curl_exec($ch); $status = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE); curl_close($ch);
    if ($raw === false || $status >= 400) return null;
    $d = json_decode((string)$raw, true);
    return is_array($d) ? $d : null;
}
/* one student's EduCare page (schedule, attendance, level, reports, exams, certificates), kept 10 minutes */
function educare_student(string $id, bool $fresh = false): ?array {
    $dir = UPLOADS . '/cache'; if (!is_dir($dir)) @mkdir($dir, 0700, true);
    $f = $dir . '/edu-' . hash('sha256', $id) . '.json';
    if (!$fresh && is_file($f) && time() - filemtime($f) < 600) { $d = json_decode((string)file_get_contents($f), true); if (is_array($d)) return $d; }
    $d = educare('GET', 'students/' . rawurlencode($id));
    if ($d) @file_put_contents($f, json_encode($d, JSON_UNESCAPED_UNICODE));
    elseif (is_file($f)) { $d = json_decode((string)file_get_contents($f), true); if (is_array($d)) $d['stale'] = true; }   // EduCare down: show the last copy
    return $d;
}

function educare_sync(): array {
    if (!educare_on()) return ['err' => 'Connect EduCare first (Rooms & Prices → EduCare link).'];
    $d = educare('GET', 'agencies?students=active');
    if (!$d || !isset($d['agencies']) || !is_array($d['agencies'])) return ['err' => 'EduCare did not send the agency list.'];
    $newA = 0; $newS = 0; $act = 0; $seen = [];
    db()->beginTransaction();
    foreach ($d['agencies'] as $a) {
        $eid = (string)($a['id'] ?? ''); $name = trim((string)($a['name'] ?? '')); if ($name === '') continue;
        $ag = ($eid !== '' ? one('SELECT id FROM agencies WHERE educare_id = ?', [$eid]) : null) ?: one('SELECT id FROM agencies WHERE LOWER(name) = LOWER(?)', [$name]);
        if ($ag) { $aid = (int)$ag['id']; q('UPDATE agencies SET educare_id = ?, country = CASE WHEN country = \'\' THEN ? ELSE country END WHERE id = ?', [$eid ?: null, mb_substr((string)($a['country'] ?? ''), 0, 80), $aid]); }
        else { q('INSERT INTO agencies (educare_id, name, country, email, status, source, created_at) VALUES (?,?,?,?,?,?,?)', [$eid ?: null, mb_substr($name, 0, 160), mb_substr((string)($a['country'] ?? ''), 0, 80), mb_substr((string)($a['email'] ?? ''), 0, 160), 'approved', 'educare', now()]); $aid = (int)db()->lastInsertId(); $newA++; }
        foreach ((array)($a['students'] ?? []) as $s) {
            $sid = (string)($s['id'] ?? ''); $sn = mb_strtoupper(trim((string)($s['name'] ?? ''))); if ($sid === '' || $sn === '') continue;
            $seen[] = $sid; $act++;
            $start = valid_date((string)($s['start'] ?? '')) ? $s['start'] : null; $end = valid_date((string)($s['end'] ?? '')) ? $s['end'] : null;
            $camp = in_array($s['campus'] ?? '', CAMPUSES, true) ? $s['campus'] : '';
            $weeks = max(0, (int)($s['weeks'] ?? 0));
            if ($ex = one("SELECT id FROM students WHERE educare_id = ? AND source = 'educare'", [$sid]))
                q("UPDATE students SET agency_id = ?, name = ?, nationality = ?, campus = ?, start_date = ?, end_date = ?, weeks = ?, status = 'enrolled' WHERE id = ?", [$aid, mb_substr($sn, 0, 160), mb_substr((string)($s['nationality'] ?? ''), 0, 60), $camp, $start, $end, $weeks, $ex['id']]);
            else { q("INSERT INTO students (agency_id, source, educare_id, name, nationality, campus, start_date, end_date, weeks, status, created_at) VALUES (?,?,?,?,?,?,?,?,?,'enrolled',?)", [$aid, 'educare', $sid, mb_substr($sn, 0, 160), mb_substr((string)($s['nationality'] ?? ''), 0, 60), $camp, $start, $end, $weeks, now()]); $newS++; }
        }
    }
    $done = 0;
    foreach (all("SELECT id, educare_id FROM students WHERE source = 'educare' AND status = 'enrolled' AND educare_id IS NOT NULL") as $r)
        if (!in_array((string)$r['educare_id'], $seen, true)) { q("UPDATE students SET status = 'finished' WHERE id = ?", [$r['id']]); $done++; }
    db()->commit();
    setting_set('educare_synced', now());
    return ['agencies' => count($d['agencies']), 'active' => $act, 'newA' => $newA, 'newS' => $newS, 'done' => $done];
}

/* ---------- invoice: made automatically when a registration is approved ---------- */
/* one invoice per registration. A study plan over several campuses gets ONE invoice (on its first part),
   with tuition and accommodation lines for every part and the registration fee once. */
function make_invoice(int $sid): int {
    $Q = 'SELECT s.*, c.name AS course, r.name AS room, r.building AS bld FROM students s JOIN courses c ON c.id = s.course_id JOIN room_types r ON r.id = s.room_type_id';
    $s = one("$Q WHERE s.id = ?", [$sid]);
    $parts = !empty($s['plan']) ? all("$Q WHERE s.plan = ? AND s.status <> 'rejected' ORDER BY s.part, s.start_date", [$s['plan']]) : [$s];
    if (count($parts) > 1) { $s = $parts[0]; $sid = (int)$s['id']; if ($x = val('SELECT id FROM invoices WHERE student_id = ?', [$sid])) return (int)$x; }
    $lines = []; $sum = 0; $fee = 0; $multi = count($parts) > 1;
    foreach ($parts as $i => $x) {
        $p = price((int)$x['course_id'], (int)$x['room_type_id'], (int)$x['weeks']); $fee = $p['fee'];
        $tag = $multi ? 'Part ' . ($i + 1) . ' · ' : '';
        $lines[] = ["{$tag}Tuition: {$x['course']}, {$x['campus']} Campus ({$x['weeks']} weeks)", $p['tuition']];
        $lines[] = ["{$tag}Accommodation: " . ($x['campus'] === 'EOP' && $x['bld'] ? str_replace('EOP ', '', $x['bld']) . ' · ' : '') . "{$x['room']}, {$x['campus']} Campus ({$x['weeks']} weeks)", $p['room']];
        $sum += $p['tuition'] + $p['room'];
    }
    $lines[] = ['Registration fee (one-time)', $fee];
    $p = ['per' => $sum + $fee];
    $due = date('Y-m-d', strtotime($s['start_date'] . ' -14 days'));
    if ($due < date('Y-m-d', strtotime('+7 days'))) $due = date('Y-m-d', strtotime('+7 days'));
    q('INSERT INTO invoices (no, student_id, agency_id, issue_date, due_date, total, status, lines_json, created_at) VALUES (?,?,?,?,?,?,?,?,?)',
        [next_no('INV'), $sid, $s['agency_id'], today(), $due, $p['per'], 'unpaid', json_encode($lines, JSON_UNESCAPED_UNICODE), now()]);
    return (int)db()->lastInsertId();
}

/* ---------- comprehensive room view: which real room each student sleeps in ----------
   A room type has N rooms. Their numbers come from Rooms & Prices ("202, 203, 204 …"); without numbers they are Room 1, Room 2 …
   Every student gets a room once (saved in students.bed), so the board stays the same week after week.
   Shared rooms at EOP/Sparta never get two students of the same nationality at the same time. */
function room_labels(array $rt): array {
    $n = max(0, (int)$rt['rooms']);
    $l = array_values(array_filter(array_map('trim', preg_split('/[,\n;]+/', (string)($rt['labels'] ?? ''))), 'strlen'));
    $l = array_slice(array_values(array_unique($l)), 0, $n);
    for ($i = count($l) + 1; count($l) < $n; $i++) { $x = (string)$i; if (!in_array($x, $l, true)) $l[] = $x; }
    return $l;
}
/* Places the students of one room type into its rooms.
   Students who already arrived, and students moved by hand, keep their room. Everyone else who has not arrived yet
   is arranged again by start date, so new bookings always get the best fit. $extra = a booking to try (id 0) without saving. */
/* male / female rooms: one letter per room (M, F or empty = anyone), in the same order as the room numbers */
function room_genders(array $rt): array {
    $n = count(room_labels($rt)); $g = array_map(fn($x) => in_array($x = strtoupper(trim($x)), ['M', 'F'], true) ? $x : '', explode(',', (string)($rt['genders'] ?? '')));
    return array_slice(array_pad($g, $n, ''), 0, $n);
}
function place_type(int $typeId, ?array $extra = null, int $skip = 0, bool $save = true): array {
    $rt = one('SELECT * FROM room_types WHERE id = ?', [$typeId]);
    if (!$rt) return ['labels' => [], 'beds' => [], 'clash' => [], 'loose' => []];
    $labels = room_labels($rt); $cap = max(1, (int)$rt['cap']); $today = today(); $G = array_combine($labels, room_genders($rt)) ?: [];
    $mix = $cap > 1 && in_array($rt['campus'], mix_campuses(), true);
    $rows = all("SELECT id, gender, nationality, start_date, end_date, bed, bed_lock FROM students WHERE room_type_id = ? AND status IN ('pending','confirmed') AND end_date >= ? AND id <> ? ORDER BY start_date, id", [$typeId, $today, $skip]);
    if ($extra) $rows[] = ['id' => 0, 'gender' => $extra['gender'] ?? '', 'nationality' => $extra['nat'], 'start_date' => $extra['start'], 'end_date' => $extra['end'], 'bed' => null, 'bed_lock' => 0];
    $by = array_fill_keys($labels, []); $todo = []; $beds = [];
    foreach ($rows as $s) {
        $keep = $s['bed'] !== null && isset($by[$s['bed']]) && ((int)$s['bed_lock'] || $s['start_date'] <= $today);
        if ($keep) { $by[$s['bed']][] = $s; $beds[(int)$s['id']] = $s['bed']; } else $todo[] = $s;
    }
    usort($todo, fn($a, $z) => [$a['start_date'], (int)$a['id'] ?: PHP_INT_MAX] <=> [$z['start_date'], (int)$z['id'] ?: PHP_INT_MAX]);
    $peak = function (array $list, array $s): int { $ev = [];
        foreach ($list as $o) { if ($o['start_date'] > $s['end_date'] || $o['end_date'] < $s['start_date']) continue;
            $ev[] = [max($o['start_date'], $s['start_date']), 1]; $ev[] = [date('Y-m-d', strtotime(min($o['end_date'], $s['end_date']) . ' +1 day')), -1]; }
        usort($ev, fn($x, $y) => $x <=> $y); $c = 0; $mx = 0; foreach ($ev as $v) { $c += $v[1]; $mx = max($mx, $c); } return $mx; };
    $sameNat = function (array $list, array $s) use ($mix): bool { if (!$mix) return false; $k = nat_key((string)$s['nationality']); if ($k === '' || $k === 'other') return false;
        foreach ($list as $o) if ($o['start_date'] <= $s['end_date'] && $o['end_date'] >= $s['start_date'] && nat_key((string)$o['nationality']) === $k) return true; return false; };
    /* the room is for this gender, and a shared room never has a man and a woman at the same time */
    $sex = function (string $l, array $list, array $s) use ($G, $cap): bool { $g = (string)($s['gender'] ?? '');
        if (($G[$l] ?? '') !== '' && $g !== '' && $G[$l] !== $g) return false;
        if ($cap > 1 && $g !== '') foreach ($list as $o) if ($o['start_date'] <= $s['end_date'] && $o['end_date'] >= $s['start_date'] && ($o['gender'] ?? '') !== '' && $o['gender'] !== $g) return false;
        return true; };
    foreach ($todo as $s) {
        $pick = null;
        /* fill the fullest clean room first, so whole rooms stay free for later bookings */
        $best = -1; foreach ($labels as $l) if ($sex($l, $by[$l], $s) && $peak($by[$l], $s) < $cap && !$sameNat($by[$l], $s)) { $n = count(array_filter($by[$l], fn($o) => $o['start_date'] <= $s['end_date'] && $o['end_date'] >= $s['start_date'])); if ($n > $best) { $best = $n; $pick = $l; } }
        if ($pick === null) foreach ($labels as $l) if ($sex($l, $by[$l], $s) && $peak($by[$l], $s) < $cap) { $pick = $l; break; }
        if ($pick !== null) $by[$pick][] = $s;
        $beds[(int)$s['id']] = $pick;
    }
    /* if the quick way left someone without a clean room, search other arrangements (bounded, so it stays fast) */
    $bad = false; foreach ($todo as $s) { $l = $beds[(int)$s['id']]; if ($l === null) { $bad = true; break; } $o = array_values(array_filter($by[$l], fn($x) => $x !== $s)); if ($sameNat($o, $s)) { $bad = true; break; } }
    if ($bad && count($todo) <= 400) {
        $base = array_fill_keys($labels, []); foreach ($rows as $s) { $l = $beds[(int)$s['id']] ?? null; $isTodo = false; foreach ($todo as $t) if ($t === $s) { $isTodo = true; break; } if (!$isTodo && $l !== null) $base[$l][] = $s; }
        $steps = 0; $res = [];
        $dfs = function (int $i, array $cur) use (&$dfs, &$steps, &$res, $todo, $labels, $cap, $peak, $sameNat, $sex, $G): bool {
            if ($i === count($todo)) { $res = $cur; return true; }
            if (++$steps > 30000) return false;
            $s = $todo[$i]; $tried = [];
            foreach ($labels as $l) { $sig = ($G[$l] ?? '') . json_encode(array_map(fn($o) => [$o['start_date'], $o['end_date'], nat_key((string)$o['nationality']), $o['gender'] ?? ''], $cur[$l]));
                if (isset($tried[$sig])) continue; $tried[$sig] = 1;   // identical rooms: try only one of them
                if ($sex($l, $cur[$l], $s) && $peak($cur[$l], $s) < $cap && !$sameNat($cur[$l], $s)) { $cur[$l][] = $s; if ($dfs($i + 1, $cur)) return true; array_pop($cur[$l]); } }
            return false; };
        if ($dfs(0, $base)) { $by = $res; foreach ($res as $l => $list) foreach ($list as $s) $beds[(int)$s['id']] = $l; }
    }
    $clash = []; $loose = [];
    foreach ($beds as $id => $l) { if ($l === null) { $loose[] = $id; continue; }
        $me = null; $others = []; foreach ($by[$l] as $o) { if ((int)$o['id'] === $id) $me = $o; else $others[] = $o; }
        if ($me && $sameNat($others, $me)) $clash[] = $id; }
    if ($save) foreach ($todo as $s) { $id = (int)$s['id']; if ($id && ($beds[$id] ?? null) !== $s['bed']) q('UPDATE students SET bed = ? WHERE id = ?', [$beds[$id], $id]); }
    return ['labels' => $labels, 'beds' => $beds, 'clash' => $clash, 'loose' => $loose];
}
/* null = this booking fits into a real room; otherwise the reason */
function place_check(string $campus, int $typeId, string $start, int $weeks, string $nat, int $skip = 0, string $gender = ''): ?string {
    $p = place_type($typeId, ['gender' => $gender, 'nat' => $nat, 'start' => $start, 'end' => end_date($start, $weeks)], $skip, false);
    if (in_array(0, $p['loose'], true)) {
        $rt = one('SELECT * FROM room_types WHERE id = ?', [$typeId]); $gs = $rt ? room_genders($rt) : [];
        $who = $gender === 'F' ? 'female' : ($gender === 'M' ? 'male' : '');
        if ($who && $gs && (in_array($gender === 'F' ? 'M' : 'F', $gs, true) || (int)$rt['cap'] > 1)) return "No room of this type has a free bed for a $who student for the whole stay (" . (in_array($gender === 'F' ? 'M' : 'F', $gs, true) ? 'some rooms are for ' . ($gender === 'F' ? 'male' : 'female') . ' students only' : 'a shared room is never used by male and female students at the same time') . '). Choose another room type or start date.';
        return 'No room of this type has a free bed for the whole stay. Choose another room type or start date.';
    }
    if (in_array(0, $p['clash'], true)) return "$campus Campus does not put two students of the same nationality in one room, and every room of this type with a free bed already has a student from $nat on these dates. Choose another room type or start date.";
    return null;
}
