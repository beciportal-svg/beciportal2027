<?php
/* beciportal – every screen talks to this file: api.php?a=<action>
   Answers are JSON: {ok:true, ...} or {ok:false, err:"message people can read"}.
   Every change needs the X-CSRF header, and every action checks the role on the server. */
require __DIR__ . '/lib/boot.php';
require __DIR__ . '/lib/quote.php';
require __DIR__ . '/lib/demo.php';
boot_web();
header('Cache-Control: no-store');

function out(array $d): void { header('Content-Type: application/json; charset=utf-8'); echo json_encode($d + ['ok' => true], JSON_UNESCAPED_UNICODE); exit; }
function fail(string $m, int $code = 400): void { http_response_code($code); header('Content-Type: application/json; charset=utf-8'); echo json_encode(['ok' => false, 'err' => $m], JSON_UNESCAPED_UNICODE); exit; }
/* need() with no roles = BECI staff and agents only. Students only reach the actions that name 'student'. */
function need(string ...$roles): array { $m = me(); if (!$m) fail('Please sign in again.', 401); if (!$roles) $roles = ['super', 'president', 'vp', 'sales', 'director', 'marketing', 'agent'];
    /* the co-developer reads like the Super Admin (writing is stopped before the switch below) */
    $obs = $m['role'] === 'observer'; if (!in_array($obs ? 'super' : $m['role'], $roles, true)) fail('Your account cannot do this.', 403);
    if ($obs) { $m['role'] = 'super'; $m['observer'] = true; } return $m; }
function str($k, int $max = 160): string { global $IN; return mb_substr(trim((string)($IN[$k] ?? '')), 0, $max); }
function int_($k): int { global $IN; return (int)($IN[$k] ?? 0); }

if (!installed()) fail('beciportal is not set up yet. Open install.php first.', 503);
ensure_schema();

$a = (string)($_GET['a'] ?? '');
$IN = [];
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!hash_equals($_SESSION['csrf'] ?? '', (string)($_SERVER['HTTP_X_CSRF'] ?? ''))) fail('The page expired. Please reload.', 419);
    $IN = str_starts_with((string)($_SERVER['CONTENT_TYPE'] ?? ''), 'application/json') ? (json_decode((string)file_get_contents('php://input'), true) ?: []) : $_POST;
} elseif (!in_array($a, ['doc', 'csv_template', 'avatar', 'logs_csv', 'board_csv'], true)) {
    fail('Use POST.', 405);
}
/* read-only requests release the session at once, so one person's requests run side by side */
if (in_array($a, ['me', 'home', 'calendar', 'students', 'student', 'invoices', 'agencies', 'rooms', 'holds', 'quote_calc', 'quotes', 'users', 'activity', 'setup', 'sessions', 'ping', 'avatar', 'doc', 'my', 'logs'], true)) { me(); session_write_close(); }

/* which students this account may see */
function scope(array $m, string $alias = 's'): array {
    if ($m['role'] === 'agent') return ["$alias.agency_id = ?", [(int)$m['agency_id']]];
    return ['1=1', []];
}
function student_row(int $id, array $m): array {
    [$w, $p] = scope($m);
    $s = one("SELECT s.*, a.name AS agency, c.name AS course, CASE WHEN r.campus = 'EOP' AND r.building <> '' THEN " . (cfg('driver') === 'sqlite' ? "REPLACE(r.building, 'EOP ', '') || ' · ' || r.name" : "CONCAT(REPLACE(r.building, 'EOP ', ''), ' · ', r.name)") . " ELSE r.name END AS room FROM students s JOIN agencies a ON a.id = s.agency_id LEFT JOIN courses c ON c.id = s.course_id LEFT JOIN room_types r ON r.id = s.room_type_id WHERE s.id = ? AND $w", array_merge([$id], $p));
    if (!$s) fail('Student not found.', 404);
    return $s;
}
/* profile pictures: uploads/avatars/u<ID>.jpg, served only to signed-in people */
function photo_url(array $u): string { return !empty($u['photo']) ? 'api.php?a=avatar&id=' . (int)$u['id'] . '&v=' . rawurlencode((string)$u['photo']) : ''; }
function photo_path(int $id): string { return UPLOADS . '/avatars/u' . $id . '.jpg'; }
function boot_data(array $m): array {
    return [
        'me' => ['id' => (int)$m['id'], 'name' => $m['name'], 'username' => $m['username'] ?? $m['email'], 'email' => $m['email'], 'role' => $m['role'], 'roleName' => ROLES[$m['role']], 'campus' => my_campus($m), 'pages' => my_pages($m), 'remember' => !empty($_SESSION['rm']), 'idle' => IDLE_MIN, 'photo' => photo_url($m), 'since' => substr((string)$m['created_at'], 0, 10), 'mcampus' => (string)($m['campus'] ?? ''), 'mcountry' => (string)($m['country'] ?? ''), 'countries' => $m['role'] === 'sales' && !empty($m['country']) ? array_map('trim', explode(',', $m['country'])) : [], 'agency' => $m['agency_name'], 'langCountry' => $m['role'] === 'agent' ? (string)($m['agency_country'] ?? '') : ($m['role'] === 'sales' ? trim(explode(',', (string)($m['country'] ?? ''))[0]) : ''), 'mustChange' => (bool)$m['must_change']],
        'campuses' => CAMPUSES, 'ageRules' => (object)age_rules(), 'mixCampuses' => mix_campuses(),
        'courses' => all('SELECT id, name, price_week AS wk FROM courses WHERE active = 1 ORDER BY sort, id'),
        'rooms' => all('SELECT id, campus, building, name, cap, price_week AS wk FROM room_types WHERE active = 1 ORDER BY sort, id'),
        'fee' => (float)setting('reg_fee', '100'),
        'support' => cfg('support'),
        'today' => today(),
        'educare' => educare_on(),
    ];
}

/* page access set by the Super Admin: an action works only if the account has one of its pages */
const ACTION_PAGES = [
    'decide' => ['approvals', 'students'], 'agency_decide' => ['approvals', 'agencies'], 'agency_save' => ['agencies'], 'import_csv' => ['agencies'], 'csv_template' => ['agencies'],
    'students' => ['students', 'approvals'], 'student' => ['students', 'approvals', 'invoices', 'rooms'], 'doc' => ['students', 'approvals'],
    'invoices' => ['invoices'], 'invoice_paid' => ['invoices'],
    'rooms' => ['rooms', 'register', 'quote'], 'board' => ['rooms'], 'board_csv' => ['rooms'], 'board_move' => ['rooms'], 'room_labels' => ['rooms'], 'rooms_sheet' => ['setup'], 'holds' => ['rooms'], 'hold_add' => ['rooms'], 'hold_release' => ['rooms'],
    'quote_calc' => ['quote', 'rooms', 'register'], 'quote_save' => ['quote'], 'quotes' => ['quote'], 'quote_mail' => ['quote'],
    'register' => ['register'],
    'setup' => ['setup'], 'setup_item' => ['setup'], 'price_set' => ['setup'], 'mabi_cfg' => ['setup'], 'setup_remove' => ['setup'], 'setup_setting' => ['setup'], 'setup_sample' => ['setup'], 'demo_fill' => ['setup'], 'demo_clear' => ['setup'], 'setup_save' => ['setup'],
    'educare_save' => ['setup'], 'educare_sync' => ['setup', 'agencies'], 'educare_test' => ['setup'],
    'logs' => ['logs'], 'logs_csv' => ['logs'], 'users' => ['users'], 'user_add' => ['users'], 'user_reset' => ['users'], 'user_toggle' => ['users'], 'user_delete' => ['users'], 'user_country' => ['users'], 'user_pages' => ['users'], 'role_pages' => ['users'], 'activity' => ['users'],
];
/* Co-developer (view only): sees what the Super Admin sees – Logs and Users & Roles too – and changes nothing.
   Only these actions work for that account; everything else is refused here, on the server. */
const VIEW_ACTIONS = ['login', 'logout', 'ping', 'sessions', 'sessions_end', 'me', 'username_change', 'profile_save', 'pw_change', 'photo_set', 'photo_del', 'avatar',
    'home', 'calendar', 'quote_calc', 'quotes', 'rooms', 'board', 'board_csv', 'holds', 'students', 'student', 'doc', 'invoices', 'agencies', 'csv_template',
    'setup', 'mabi', 'mabi_cfg', 'users', 'logs', 'logs_csv', 'activity'];
if (($mo = me()) && $mo['role'] === 'observer') {
    $own = !in_array($a, ['photo_set', 'photo_del'], true) || in_array((int)($_POST['id'] ?? $IN['id'] ?? 0), [0, (int)$mo['id']], true);
    if (!in_array($a, VIEW_ACTIONS, true) || !$own || ($a === 'mabi_cfg' && str('do') !== '') || ($a === 'rooms_sheet'))
        fail('This is a view-only account (co-developer): you can look at everything, but not change it.', 403);
}
if (isset(ACTION_PAGES[$a]) && ($mm = me()) && $mm['role'] !== 'student' && !array_intersect(ACTION_PAGES[$a], my_pages($mm))) fail('This page is switched off for your account. Ask the Super Admin.', 403);

switch ($a) {

/* ---------------- sign in / out ---------------- */
case 'login':
    if ($w = login_blocked()) { logit('login_locked', 'username: ' . mb_substr(clean_username(str('username') ?: str('email')), 0, 60), ['id' => null, 'name' => null]); fail("Too many wrong tries. Please wait $w minutes.", 429); }
    ensure_schema();
    $login = clean_username(str('username') !== '' ? str('username') : str('email')); $pw = (string)($IN['password'] ?? '');
    $u = one('SELECT u.*, a.status AS ast FROM users u LEFT JOIN agencies a ON a.id = u.agency_id WHERE u.username = ? OR u.email = ? ORDER BY CASE WHEN u.username = ? THEN 0 ELSE 1 END LIMIT 1', [$login, $login, $login]);
    /* students: EduCare checks the password (same account as EduCare), then beciportal remembers who they are */
    if ((!$u || $u['role'] === 'student') && educare_on()) {
        $r = educare('POST', 'login', ['username' => $login, 'password' => $pw]);
        if ($r && !empty($r['ok']) && !empty($r['student']['id'])) {
            $sid = (string)$r['student']['id'];
            $ex = one("SELECT * FROM users WHERE educare_id = ? AND role = 'student'", [$sid]) ?: ($u ?: null);
            if ($ex && !(int)$ex['active']) fail('This account is turned off. Please contact BECI.');
            if ($ex) q('UPDATE users SET name = ?, educare_id = ? WHERE id = ?', [mb_substr((string)($r['student']['name'] ?? $ex['name']), 0, 120), $sid, $ex['id']]);
            else q('INSERT INTO users (name, username, email, role, educare_id, hash, created_at) VALUES (?,?,?,?,?,?,?)', [mb_substr((string)($r['student']['name'] ?? 'Student'), 0, 120), $login, login_email($login, preg_replace('/[^a-z0-9._-]/', '', $login) ?: 'student' . time()), 'student', $sid, password_hash(bin2hex(random_bytes(16)), PASSWORD_DEFAULT), now()]);
            login_ok(one("SELECT * FROM users WHERE educare_id = ? AND role = 'student'", [$sid]));
            out([]);
        }
        if (!$u) { login_fail(); logit('login_failed', 'username: ' . mb_substr($login, 0, 60), ['id' => null, 'name' => null]); fail('Wrong username or password.'); }
    }
    if (!$u || !password_verify($pw, $u['hash'])) { login_fail(); logit('login_failed', 'username: ' . mb_substr($login, 0, 60), $u ? ['id' => (int)$u['id'], 'name' => $u['name']] : ['id' => null, 'name' => null]); fail('Wrong username or password.'); }
    if ($u['role'] === 'agent' && $u['ast'] === 'pending') fail('Your agency is waiting for BECI to approve it. We will email you.');
    if (!(int)$u['active'] || ($u['role'] === 'agent' && $u['ast'] !== 'approved')) fail('This account is turned off. Please contact BECI.');
    login_ok($u);
    if (!empty($IN['remember'])) remember_new($u);
    logit('login', !empty($IN['remember']) ? 'Remember me on (30 days)' : '');
    out([]);

case 'logout':
    if (me()) logit('logout', str('why') === 'idle' ? 'after 30 minutes without activity' : '');
    remember_forget();
    $_SESSION = ['csrf' => bin2hex(random_bytes(24))] + (str('why') === 'idle' ? ['out' => 'idle'] : []); session_regenerate_id(true);
    out([]);

case 'ping':   // keeps an active page signed in (activity without other requests)
    need('super', 'sales', 'president', 'vp', 'director', 'marketing', 'agent', 'student');
    out([]);

case 'sessions':   // remembered devices of my account
    $m = need('super', 'sales', 'president', 'vp', 'director', 'marketing', 'agent', 'student');
    $list = all('SELECT selector, ua, created_at, last_used, expires_at FROM tokens WHERE user_id = ? AND expires_at > ? AND uv = ? ORDER BY last_used DESC', [$m['id'], now(), (int)$m['v']]);
    foreach ($list as &$t) { $t['current'] = ($t['selector'] === ($_SESSION['rm'] ?? '')); unset($t['selector']); }
    out(['list' => $list, 'remember' => !empty($_SESSION['rm']), 'idle' => IDLE_MIN, 'device' => device_name(), 'last' => $m['last_login']]);

case 'sessions_end':   // sign out on all other devices (this one stays)
    $m = need('super', 'sales', 'president', 'vp', 'director', 'marketing', 'agent', 'student');
    q('UPDATE users SET v = v + 1 WHERE id = ?', [$m['id']]); $_SESSION['uv'] = (int)$m['v'] + 1;
    q('DELETE FROM tokens WHERE user_id = ? AND selector <> ?', [$m['id'], (string)($_SESSION['rm'] ?? '')]);
    q('UPDATE tokens SET uv = ? WHERE user_id = ?', [(int)$m['v'] + 1, $m['id']]);
    logit('sessions_end', 'signed out on all other devices');
    out(['msg' => 'Signed out on all other devices. This device stays signed in.']);

case 'signup':
    ensure_schema();
    $agency = str('agency'); $email = strtolower(str('email')); $pw = (string)($IN['password'] ?? ''); $un = clean_username(str('username'));
    if ($agency === '' || str('name') === '' || str('country') === '') fail('Please fill in every field.');
    if (!valid_username($un)) fail('Choose a username: 3–40 letters or numbers (dot, dash and underscore are OK, no spaces).');
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) fail('Please enter a valid email, so BECI can contact you.');
    if (strlen($pw) < 8) fail('The password needs at least 8 characters.');
    if (one('SELECT id FROM users WHERE username = ?', [$un])) fail('This username is taken. Please choose another one.');
    if (one('SELECT id FROM users WHERE email = ?', [$email])) fail('This email already has an account.');
    db()->beginTransaction();
    q('INSERT INTO agencies (name, country, email, phone, status, source, created_at) VALUES (?,?,?,?,?,?,?)', [$agency, str('country', 80), $email, str('phone', 60), 'pending', 'portal', now()]);
    $aid = (int)db()->lastInsertId();
    q('INSERT INTO users (name, username, email, role, agency_id, hash, created_at) VALUES (?,?,?,?,?,?,?)', [str('name', 120), $un, $email, 'agent', $aid, password_hash($pw, PASSWORD_DEFAULT), now()]);
    db()->commit();
    out(['msg' => 'Thank you! BECI will review your request and email you when your account is ready.']);

case 'me':
    $m = need('super', 'sales', 'president', 'vp', 'director', 'marketing', 'agent', 'student');
    if (!empty($m['observer'])) { $m['role'] = 'observer'; }   // the screen shows the co-developer as view only
    out(boot_data($m));

case 'username_change':
    $m = need('super', 'sales', 'president', 'vp', 'director', 'marketing', 'agent');
    ensure_schema();
    $un = clean_username(str('username'));
    if (!valid_username($un)) fail('Choose a username: 3–40 letters or numbers (dot, dash and underscore are OK, no spaces).');
    if (one('SELECT id FROM users WHERE username = ? AND id <> ?', [$un, $m['id']])) fail('This username is taken.');
    q('UPDATE users SET username = ? WHERE id = ?', [$un, $m['id']]);
    logit('username', 'changed own username');
    out(['msg' => 'Username changed. Use "' . $un . '" next time you sign in.']);

case 'profile_save':   // My profile: own name and contact email
    $m = need('super', 'sales', 'president', 'vp', 'director', 'marketing', 'agent', 'student');
    if ($m['role'] === 'student' && educare_on()) fail('Your details come from EduCare. Please ask BECI to change them.');
    $name = trim(preg_replace('/\s+/', ' ', str('name', 120)));
    if (mb_strlen($name) < 2) fail('Please write your name.');
    $em = strtolower(str('email', 160));
    if ($em !== '' && !filter_var($em, FILTER_VALIDATE_EMAIL)) fail('Please write a valid email, or leave it empty.');
    $email = $em !== '' ? $em : ($m['username'] ?: 'user' . $m['id']) . '@users.beciportal';
    if (one('SELECT id FROM users WHERE email = ? AND id <> ?', [$email, $m['id']])) fail('This email is used by another account.');
    q('UPDATE users SET name = ?, email = ? WHERE id = ?', [$name, $email, $m['id']]);
    logit('profile', 'updated own profile');
    out(['msg' => 'Profile saved', 'name' => $name, 'email' => $em]);

case 'pw_change':
    $m = need('super', 'sales', 'president', 'vp', 'director', 'marketing', 'agent', 'student');
    if ($m['role'] === 'student' && educare_on()) fail('Students change their password in EduCare.');
    if (!password_verify((string)($IN['old'] ?? ''), $m['hash'])) fail('Your current password is not right.');
    $new = (string)($IN['new'] ?? '');
    if (strlen($new) < 8) fail('The new password needs at least 8 characters.');
    q('UPDATE users SET hash = ?, must_change = 0, v = v + 1 WHERE id = ?', [password_hash($new, PASSWORD_DEFAULT), $m['id']]);
    $_SESSION['uv'] = (int)$m['v'] + 1;
    q('DELETE FROM tokens WHERE user_id = ? AND selector <> ?', [$m['id'], (string)($_SESSION['rm'] ?? '')]); q('UPDATE tokens SET uv = ? WHERE user_id = ?', [(int)$m['v'] + 1, $m['id']]);
    logit('password', 'changed own password');
    out(['msg' => 'Password changed.']);

/* ---------------- home ---------------- */
case 'home':
    $m = need();
    [$w, $p] = scope($m);
    $cnt = fn($extra, $pp = []) => (int)val("SELECT COUNT(*) FROM students s WHERE $w AND s.source = 'portal' $extra", array_merge($p, $pp));
    [$wi, $pi] = $m['role'] === 'agent' ? ['agency_id = ?', [(int)$m['agency_id']]] : ['1=1', []];
    $stats = [
        'total' => (int)val("SELECT COUNT(*) FROM students s WHERE $w", $p),
        'pending' => $cnt("AND s.status = 'pending'"),
        'confirmed' => $cnt("AND s.status = 'confirmed'"),
        'soon' => $cnt("AND s.status = 'confirmed' AND s.start_date BETWEEN ? AND ?", [today(), date('Y-m-d', strtotime('+30 days'))]),
        'unpaid' => (int)val("SELECT COUNT(*) FROM invoices WHERE $wi AND status = 'unpaid'", $pi),
        'unpaidSum' => (float)val("SELECT COALESCE(SUM(total),0) FROM invoices WHERE $wi AND status = 'unpaid'", $pi),
        'agenciesPending' => is_role('super', 'sales', 'president', 'vp', 'marketing') ? (int)val("SELECT COUNT(*) FROM agencies WHERE status = 'pending'") : 0,
        'holds' => is_staff() ? (ensure_schema() ?: (int)val("SELECT COUNT(*) FROM holds WHERE status = 'active' AND expires_at > ?", [now()])) : 0,
    ];
    $up = all("SELECT s.id, s.no, s.name, s.campus, s.start_date, s.weeks, s.status, a.name AS agency, c.name AS course FROM students s JOIN agencies a ON a.id = s.agency_id LEFT JOIN courses c ON c.id = s.course_id
        WHERE $w AND s.source = 'portal' AND s.status IN ('pending','confirmed') AND s.start_date >= ? ORDER BY s.start_date LIMIT 6", array_merge($p, [today()]));
    $recent = all("SELECT s.id, s.no, s.name, s.campus, s.start_date, s.weeks, s.status, s.created_at, a.name AS agency, c.name AS course FROM students s JOIN agencies a ON a.id = s.agency_id LEFT JOIN courses c ON c.id = s.course_id
        WHERE $w AND s.source = 'portal' ORDER BY s.id DESC LIMIT 6", $p);
    $overdue = (int)val("SELECT COUNT(*) FROM invoices WHERE $wi AND status = 'unpaid' AND due_date < ?", array_merge($pi, [today()]));
    $by = []; foreach (all("SELECT s.status, COUNT(*) AS n FROM students s WHERE $w GROUP BY s.status", $p) as $r) $by[$r['status']] = (int)$r['n'];
    $soon14 = $cnt("AND s.status IN ('pending','confirmed') AND s.start_date BETWEEN ? AND ?", [today(), date('Y-m-d', strtotime('+14 days'))]);
    $list = all("SELECT s.id, s.no, s.name, s.source, s.nationality, s.campus, s.start_date, s.weeks, s.status, a.name AS agency, c.name AS course, r.name AS room FROM students s JOIN agencies a ON a.id = s.agency_id LEFT JOIN courses c ON c.id = s.course_id LEFT JOIN room_types r ON r.id = s.room_type_id WHERE $w ORDER BY s.id DESC LIMIT 6", $p);
    out(['stats' => $stats, 'upcoming' => $up, 'recent' => $recent, 'overdue' => $overdue, 'byStatus' => (object)$by, 'soon14' => $soon14, 'list' => $list]);

case 'calendar':   // arrivals and departures in one month (Key Schedule)
    $m = need();
    [$w, $p] = scope($m);
    $ym = preg_match('/^\d{4}-\d{2}$/', str('month')) ? str('month') : date('Y-m');
    $from = date('Y-m-d', strtotime("$ym-01 -7 days")); $to = date('Y-m-d', strtotime("$ym-01 +1 month +7 days"));
    $base = "SELECT s.id, s.name, s.campus, s.start_date, s.end_date FROM students s WHERE $w AND s.status IN ('pending','confirmed')";
    $trim = function (array $rows, string $k) { $keep = []; $n = [];
        foreach ($rows as $r) { $d = $r[$k]; $n[$d] = ($n[$d] ?? 0) + 1; if ($n[$d] <= 5) $keep[] = ['id' => (int)$r['id'], 'name' => $r['name'], 'start_date' => $r['start_date'], 'end_date' => $r['end_date']]; }
        return [$keep, $n]; };
    [$arr, $na] = $trim(all("$base AND s.start_date BETWEEN ? AND ? ORDER BY s.start_date, s.name", array_merge($p, [$from, $to])), 'start_date');
    [$dep, $nd] = $trim(all("$base AND s.end_date BETWEEN ? AND ? ORDER BY s.end_date, s.name", array_merge($p, [$from, $to])), 'end_date');
    out(['arr' => $arr, 'dep' => $dep, 'na' => $na, 'nd' => $nd]);

/* ---------------- quotations ---------------- */
case 'quote_calc':
case 'quote_save':
    $m = need('agent', 'super', 'sales', 'president', 'vp', 'director', 'marketing');
    $campus = str('campus'); $course = int_('course'); $room = int_('room'); $start = str('start'); $weeks = max(1, min(52, int_('weeks'))); $n = max(1, min(30, int_('students') ?: 1));
    if (!in_array($campus, CAMPUSES, true) || !valid_date($start) || !one('SELECT id FROM courses WHERE id = ? AND active = 1', [$course]) || !one('SELECT id FROM room_types WHERE id = ? AND campus = ? AND active = 1', [$room, $campus])) fail('Please choose campus, course, room and start date.');
    if ($start < today()) fail('The start date is in the past. Please choose today or a later date.');
    $pr = price($course, $room, $weeks, $n);
    $free = free_beds($campus, $room, $start, $weeks, int_('skip'));
    $mix = str('nationality') !== '' ? nat_conflict($campus, $room, $start, $weeks, str('nationality', 60), int_('skip')) : null;
    $pc = !$mix && str('nationality') !== '' ? place_check($campus, $room, $start, $weeks, str('nationality', 60), int_('skip'), str('gender', 1)) : null;
    if ($a === 'quote_calc') out(['price' => $pr, 'free' => $free, 'end' => end_date($start, $weeks), 'mix' => $mix ? ['msg' => nat_message($campus, $mix), 'next' => $mix['next'], 'count' => $mix['count'], 'rooms' => $mix['rooms']] : ($pc ? ['msg' => $pc, 'next' => null] : null)]);
    if ($m['role'] !== 'agent') fail('Only agents save quotations.');
    require_once __DIR__ . '/lib/quote.php';
    $qb = quote_build(['campus' => $campus, 'course' => $course, 'room' => $room, 'start' => $start, 'weeks' => $weeks, 'students' => $n, 'legs' => $IN['legs'] ?? ''], $m);
    if (is_string($qb)) fail($qb);
    $no = next_no('Q');
    q('INSERT INTO quotes (no, agency_id, user_id, campus, course_id, room_type_id, start_date, weeks, students, total, legs, created_at) VALUES (?,?,?,?,?,?,?,?,?,?,?,?)',
        [$no, $m['agency_id'], $m['id'], $campus, $course, $room, $start, $weeks, $n, $qb['price']['total'], $qb['legs'] ?: null, now()]);
    logit('quote_save', $no);
    out(['no' => $no]);

case 'quote_mail':   // email a quotation (saved or estimate) – uses the hosting's mail (PHP mail())
    $m = need('agent', 'super', 'sales', 'president', 'vp', 'director', 'marketing');
    $to = strtolower(str('to'));
    if (!filter_var($to, FILTER_VALIDATE_EMAIL)) fail('Please enter a valid email address.');
    if ((int)val("SELECT COUNT(*) FROM activity WHERE user_id = ? AND what = 'quote_mail' AND created_at > ?", [$m['id'], date('Y-m-d H:i:s', time() - 3600)]) >= 20) fail('You sent many emails in the last hour. Please wait a little.');
    $q = quote_build($IN, $m);
    if (is_string($q)) fail($q);
    $host = preg_replace('/[^a-z0-9.-]/i', '', preg_replace('/:\d+$/', '', $_SERVER['HTTP_HOST'] ?? 'beciportal.com'));
    $from = cfg('mail_from') ?: ('noreply@' . preg_replace('/^www\./', '', $host));
    $subject = 'BECI quotation' . ($q['no'] ? ' ' . $q['no'] : '') . ' – ' . $q['course'] . ', ' . $q['p']['campus'] . ' Campus, ' . $q['p']['weeks'] . ' weeks';
    $html = '<!DOCTYPE html><html><body style="margin:0;padding:20px;background:#f3f6f4">' . quote_html($q, true, str('msg', 1000)) . '</body></html>';
    $headers = implode("\r\n", ['MIME-Version: 1.0', 'Content-Type: text/html; charset=UTF-8', 'From: BECI Portal <' . $from . '>', 'Reply-To: ' . (filter_var(cfg('support'), FILTER_VALIDATE_EMAIL) ? cfg('support') : $from), 'X-Mailer: beciportal']);
    $ok = function_exists('mail') && @mail($to, '=?UTF-8?B?' . base64_encode($subject) . '?=', $html, $headers, '-f' . $from);
    if (!$ok) fail('The email could not be sent from this hosting. Use "Save as PDF" and attach it, or ask BECI to turn on email for beciportal.com.');
    logit('quote_mail', ($q['no'] ?: 'estimate') . " to $to");
    out(['msg' => "Sent to $to"]);

case 'quotes':
    $m = need();
    [$w, $p] = $m['role'] === 'agent' ? ['q.agency_id = ?', [(int)$m['agency_id']]] : ['1=1', []];
    out(['list' => all("SELECT q.*, a.name AS agency, c.name AS course, r.name AS room FROM quotes q JOIN agencies a ON a.id = q.agency_id JOIN courses c ON c.id = q.course_id JOIN room_types r ON r.id = q.room_type_id WHERE $w ORDER BY q.id DESC LIMIT 100", $p)]);

/* ---------------- rooms ---------------- */
case 'rooms':
    need();
    $start = str('start'); $weeks = max(1, min(52, int_('weeks')));
    if (!valid_date($start)) fail('Choose a check-in date.');
    if ($start < today()) fail('The check-in date is in the past. Please choose today or a later date.');
    $grid = [];
    foreach (all('SELECT id, campus, rooms, cap FROM room_types WHERE active = 1 ORDER BY sort, id') as $r)
        $grid[$r['campus']][$r['id']] = ['free' => free_beds($r['campus'], (int)$r['id'], $start, $weeks), 'held' => held_beds($r['campus'], (int)$r['id'], $start, $weeks), 'rooms' => (int)$r['rooms'], 'beds' => (int)$r['rooms'] * (int)$r['cap']];
    out(['grid' => $grid, 'end' => end_date($start, $weeks)]);

/* ---------------- comprehensive room view (staff only: it shows every agency's students) ---------------- */
case 'board':
case 'board_csv':
    if ($a === 'board_csv') $IN = $_GET;
    $m = need('super', 'president', 'vp', 'sales', 'director', 'marketing');
    $campus = str('campus'); if (!in_array($campus, CAMPUSES, true)) $campus = 'EOP';
    $from = str('from'); if (!valid_date($from)) $from = today();
    $from = date('Y-m-d', strtotime($from . ' -' . ((int)date('N', strtotime($from)) - 1) . ' days'));   // the Monday of that week
    $nw = max(4, min(53, int_('weeks') ?: 26));
    $to = date('Y-m-d', strtotime("$from +" . ($nw * 7 - 1) . ' days'));
    $types = all('SELECT * FROM room_types WHERE campus = ? AND active = 1 ORDER BY building, sort, id', [$campus]);
    /* everyone who is in a room these weeks, plus anyone whose stay touches theirs (for fair placing) */
    $win = all("SELECT MIN(start_date) a, MAX(end_date) z FROM students WHERE campus = ? AND status IN ('pending','confirmed') AND start_date <= ? AND end_date >= ?", [$campus, $to, $from])[0] ?? null;
    $lo = $win && $win['a'] ? min($win['a'], $from) : $from; $hi = $win && $win['z'] ? max($win['z'], $to) : $to;
    $rows = all("SELECT s.id, s.name, s.gender, s.nationality, s.room_type_id, s.start_date, s.end_date, s.weeks, s.status, s.bed, s.plan, s.part, a.name AS agency FROM students s JOIN agencies a ON a.id = s.agency_id
        WHERE s.campus = ? AND s.status IN ('pending','confirmed') AND s.start_date <= ? AND s.end_date >= ? ORDER BY s.start_date, s.id", [$campus, $hi, $lo]);
    $byType = []; foreach ($rows as $r) $byType[(int)$r['room_type_id']][] = $r;
    $out = []; $all = 0; $used = 0;
    foreach ($types as $t) {
        $pl = place_type((int)$t['id']); $labels = $pl['labels'];
        $beds = []; foreach ($byType[(int)$t['id']] ?? [] as $r) $beds[(int)$r['id']] = array_key_exists((int)$r['id'], $pl['beds']) ? $pl['beds'][(int)$r['id']] : $r['bed'];
        $clash = array_flip($pl['clash']);
        $gs = room_genders($t); $rooms = array_map(fn($l, $g) => ['no' => $l, 'g' => $g, 'stays' => []], $labels, $gs); $ix = array_flip($labels); $loose = [];
        foreach ($byType[(int)$t['id']] ?? [] as $r) {
            if ($r['start_date'] > $to || $r['end_date'] < $from) continue;
            $st = ['id' => (int)$r['id'], 'name' => $r['name'], 'g' => $r['gender'], 'nat' => $r['nationality'], 'start' => $r['start_date'], 'end' => $r['end_date'], 'weeks' => (int)$r['weeks'], 'status' => $r['status'], 'agency' => $r['agency'], 'part' => $r['plan'] ? (int)$r['part'] : null, 'clash' => isset($clash[(int)$r['id']])];
            $b = $beds[(int)$r['id']] ?? null;
            if ($b !== null && isset($ix[$b])) $rooms[$ix[$b]]['stays'][] = $st; else $loose[] = $st;
        }
        $all += count($labels) * (int)$t['cap'];
        $out[] = ['id' => (int)$t['id'], 'name' => $t['name'], 'wk' => (float)$t['price_week'], 'building' => $t['building'], 'cap' => (int)$t['cap'], 'rooms' => $rooms, 'loose' => $loose, 'held' => held_beds($campus, (int)$t['id'], $from, $nw)];
    }
    $weeks = []; for ($i = 0; $i < $nw; $i++) { $wa = date('Y-m-d', strtotime("$from +" . ($i * 7) . ' days')); $weeks[] = ['a' => $wa, 'z' => date('Y-m-d', strtotime("$wa +6 days"))]; }
    if ($a === 'board_csv') {
        /* the same grid as the room sheet: one line per room, one column per week, names and nationality in the cells */
        header('Content-Type: text/csv; charset=utf-8'); header("Content-Disposition: attachment; filename=\"rooms-$campus-$from.csv\"");
        $o = fopen('php://output', 'w'); fwrite($o, "\xEF\xBB\xBF");
        fputcsv($o, array_merge(['Room', 'Type', 'Bed'], array_map(fn($w) => date('n.j', strtotime($w['a'])) . '~' . date('n.j', strtotime($w['z'])), $weeks)));
        foreach ($out as $t) foreach (array_merge($t['rooms'], $t['loose'] ? [['no' => 'Not placed', 'stays' => $t['loose']]] : []) as $r) {
            $lanes = []; usort($r['stays'], fn($x, $y) => $x['start'] <=> $y['start']);
            foreach ($r['stays'] as $s) { $k = 0; while (isset($lanes[$k]) && end($lanes[$k])['end'] >= $s['start']) $k++; $lanes[$k][] = $s; }
            for ($k = 0; $k < max($t['cap'], count($lanes)); $k++) {
                $line = [$r['no'] . (($r['g'] ?? '') === 'M' ? ' (male)' : (($r['g'] ?? '') === 'F' ? ' (female)' : '')), ($t['building'] ? $t['building'] . ' · ' : '') . $t['name'], $k + 1];
                foreach ($weeks as $w) { $c = ''; foreach ($lanes[$k] ?? [] as $s) if ($s['start'] <= $w['z'] && $s['end'] >= $w['a']) $c = "{$s['name']} ({$s['g']}) {$s['nat']} {$s['weeks']}W" . ($s['status'] === 'pending' ? ' – waiting' : ''); $line[] = $c; }
                fputcsv($o, $line);
            }
        }
        exit;
    }
    session_write_close();
    out(['campus' => $campus, 'from' => $from, 'to' => $to, 'weeks' => $weeks, 'types' => $out, 'is_super' => $m['role'] === 'super', 'can_edit' => in_array($m['role'], ['super', 'sales', 'marketing'], true) || ($m['role'] === 'director' && $m['campus'] === $campus), 'labels_set' => array_values(array_map(fn($t) => (int)$t['id'], array_filter($types, fn($t) => trim((string)$t['labels']) !== ''))), 'can_move' => in_array($m['role'], ['super', 'sales', 'director', 'president', 'vp'], true) && ($m['role'] !== 'director' || $m['campus'] === $campus)]);

case 'rooms_sheet':   // see (do = '') or apply (do = 'apply') the room list from the BECI room sheet
    $m = need('super');
    require_once __DIR__ . '/lib/roomsheet.php';
    $norm = fn($x) => strtolower(preg_replace('/[^a-z]/i', '', (string)$x));
    $plan = [];
    foreach (ROOM_SHEET as [$c, $bld, $name, $cap, $rooms]) {
        $t = null; foreach (all('SELECT * FROM room_types WHERE campus = ?', [$c]) as $x) if ($norm($x['name']) === $norm($name) && $norm($x['building']) === $norm($bld)) { $t = $x; break; }
        $plan[] = ['campus' => $c, 'building' => $bld, 'name' => $name, 'cap' => $cap, 'rooms' => array_keys($rooms), 'g' => array_values($rooms), 'id' => $t ? (int)$t['id'] : null, 'was' => $t ? (int)$t['rooms'] : null, 'cap_was' => $t ? (int)$t['cap'] : null];
    }
    if (str('do') !== 'apply') out(['plan' => $plan]);
    db()->beginTransaction();
    foreach ($plan as $p) {
        $labels = implode(', ', array_map('strval', $p['rooms'])); $gs = implode(',', $p['g']);
        if ($p['id']) q('UPDATE room_types SET cap = ?, rooms = ?, labels = ?, genders = ?, active = 1 WHERE id = ?', [$p['cap'], count($p['rooms']), $labels, $gs, $p['id']]);
        else q('INSERT INTO room_types (campus, building, name, cap, price_week, rooms, labels, genders, active, sort) VALUES (?,?,?,?,0,?,?,?,1,?)', [$p['campus'], $p['building'], $p['name'], $p['cap'], count($p['rooms']), $labels, $gs, (int)val('SELECT COALESCE(MAX(sort),0)+1 FROM room_types')]);
    }
    /* students not yet arrived get placed again into the real rooms */
    q("UPDATE students SET bed = NULL, bed_lock = 0 WHERE start_date > ?", [today()]);
    db()->commit();
    logit('setup', 'room list applied from the room sheet (' . count($plan) . ' room types)');
    out(['msg' => 'Room list applied: ' . array_sum(array_map(fn($p) => count($p['rooms']), $plan)) . ' rooms in ' . count($plan) . ' room types']);

case 'room_labels':   // the real room numbers of a room type (202, 203 …)
    $m = need('super', 'sales', 'director', 'marketing');
    $t = one('SELECT * FROM room_types WHERE id = ?', [int_('id')]); if (!$t) fail('Room type not found.', 404);
    if ($m['role'] === 'director' && $m['campus'] !== $t['campus']) fail('You can only change rooms at your campus.', 403);
    $L = array_map(fn($x) => mb_substr(trim((string)$x), 0, 30), is_array($IN['labels'] ?? null) ? $IN['labels'] : []);
    if (count($L) > 999) fail('Too many rooms.');
    if (in_array('', $L, true)) fail('A room number is empty.');
    if (count(array_unique(array_map('mb_strtolower', $L))) !== count($L)) fail('Each room number can be used once.');
    $old = room_labels($t);
    $GS = array_map(fn($x) => in_array($x = strtoupper(trim((string)$x)), ['M', 'F'], true) ? $x : '', is_array($IN['genders'] ?? null) ? $IN['genders'] : []);
    $GS = array_slice(array_pad($GS, count($L), ''), 0, count($L));
    $old = array_slice($old, 0, count($L));
    q('UPDATE room_types SET labels = ?, genders = ?, rooms = ? WHERE id = ?', [implode(', ', $L) ?: null, implode(',', $GS), count($L), $t['id']]);
    foreach ($old as $i => $o) if ($o !== $L[$i]) q('UPDATE students SET bed = ? WHERE room_type_id = ? AND bed = ?', ["\x01" . $L[$i], $t['id'], $o]);   // students keep their room when it is renamed
    q("UPDATE students SET bed = SUBSTR(bed, 2) WHERE room_type_id = ? AND bed LIKE ?", [$t['id'], "\x01%"]);
    logit('room_numbers', "{$t['campus']} {$t['name']}: " . implode(', ', array_map(fn($l, $g) => $l . ($g ? " ($g)" : ''), $L, $GS)));
    out(['msg' => 'Room numbers saved']);

case 'board_move':
    $m = need('super', 'sales', 'director', 'president', 'vp');
    $s = one("SELECT s.*, r.cap, r.rooms, r.labels, r.campus AS rc FROM students s JOIN room_types r ON r.id = s.room_type_id WHERE s.id = ? AND s.status IN ('pending','confirmed')", [int_('id')]);
    if (!$s) fail('Student not found.', 404);
    if ($m['role'] === 'director' && $m['campus'] !== $s['campus']) fail('You can only move students at your campus.', 403);
    $to = str('room', 30); $labels = room_labels(['rooms' => $s['rooms'], 'labels' => $s['labels']]);
    if (!in_array($to, $labels, true)) fail('Choose a room of this room type.');
    $mates = all("SELECT id, name, nationality, start_date, end_date FROM students WHERE room_type_id = ? AND bed = ? AND id <> ? AND status IN ('pending','confirmed') AND start_date <= ? AND end_date >= ?", [$s['room_type_id'], $to, $s['id'], $s['end_date'], $s['start_date']]);
    $ev = []; foreach ($mates as $o) { $ev[] = [max($o['start_date'], $s['start_date']), 1]; $ev[] = [date('Y-m-d', strtotime(min($o['end_date'], $s['end_date']) . ' +1 day')), -1]; }
    usort($ev, fn($x, $y) => $x <=> $y); $c = 0; $mx = 0; foreach ($ev as $v) { $c += $v[1]; $mx = max($mx, $c); }
    if ($mx >= (int)$s['cap']) fail("Room $to is full on some of these dates.");
    $rg = room_genders(['rooms' => $s['rooms'], 'labels' => $s['labels'], 'genders' => val('SELECT genders FROM room_types WHERE id = ?', [$s['room_type_id']])])[array_search($to, $labels, true)] ?? '';
    if ($rg !== '' && $rg !== $s['gender']) fail("Room $to is for " . ($rg === 'F' ? 'female' : 'male') . ' students only.');
    if ((int)$s['cap'] > 1) foreach ($mates as $o) { $og = val('SELECT gender FROM students WHERE id = ?', [$o['id']]); if ($og && $og !== $s['gender']) fail("Room $to has {$o['name']} on these dates – a room is never shared by male and female students."); }
    $k = nat_key((string)$s['nationality']);
    if ((int)$s['cap'] > 1 && in_array($s['campus'], mix_campuses(), true) && $k !== '' && $k !== 'other')
        foreach ($mates as $o) if (nat_key((string)$o['nationality']) === $k) fail("Room $to already has {$o['name']} from {$o['nationality']} on these dates. {$s['campus']} Campus does not put two students of the same nationality in one room.");
    q('UPDATE students SET bed = ?, bed_lock = 1 WHERE id = ?', [$to, $s['id']]);
    logit('room_move', "{$s['name']} → room $to ({$s['campus']})");
    out(['msg' => "{$s['name']} moved to room $to"]);

/* ---------------- room holds (Sales manager, Super Admin) ---------------- */
case 'holds':
    $m = need('super', 'sales', 'president', 'vp', 'director', 'marketing');
    ensure_schema();
    q("UPDATE holds SET status = 'expired' WHERE status = 'active' AND expires_at <= ?", [now()]);
    $list = all("SELECT h.*, r.name AS room, r.building, r.cap, a.name AS agency, u.name AS by_name FROM holds h JOIN room_types r ON r.id = h.room_type_id LEFT JOIN agencies a ON a.id = h.agency_id LEFT JOIN users u ON u.id = h.created_by
        WHERE (h.status = 'active' OR h.expires_at > ?) ORDER BY CASE h.status WHEN 'active' THEN 0 ELSE 1 END, h.expires_at", [date('Y-m-d H:i:s', strtotime('-3 days'))]);
    foreach ($list as &$h) $h['left'] = $h['status'] === 'active' ? max(0, strtotime($h['expires_at']) - time()) : 0;
    out(['list' => $list, 'hours' => HOLD_HOURS]);

case 'hold_add':
    $m = need('super', 'sales', 'president', 'vp', 'director');
    ensure_schema();
    $campus = str('campus'); $room = int_('room'); $start = str('start'); $weeks = max(1, min(52, int_('weeks'))); $beds = max(1, min(40, int_('beds') ?: 1));
    if (!in_array($campus, CAMPUSES, true) || !valid_date($start) || !one('SELECT id FROM room_types WHERE id = ? AND campus = ? AND active = 1', [$room, $campus])) fail('Choose campus, room type and dates.');
    if (my_campus($m) && $campus !== my_campus($m)) fail('You can hold rooms at ' . my_campus($m) . ' Campus only.');
    if ($start < today()) fail('The start date is in the past.');
    $free = free_beds($campus, $room, $start, $weeks);
    if ($free < $beds) fail($free > 0 ? "Only $free bed(s) are free for these dates." : 'No beds are free for these dates.');
    $aid = int_('agency') ?: null;
    if ($aid && !one('SELECT id FROM agencies WHERE id = ?', [$aid])) $aid = null;
    $exp = date('Y-m-d H:i:s', time() + HOLD_HOURS * 3600);
    q('INSERT INTO holds (campus, room_type_id, beds, start_date, weeks, end_date, agency_id, note, created_by, created_at, expires_at, status) VALUES (?,?,?,?,?,?,?,?,?,?,?,?)',
        [$campus, $room, $beds, $start, $weeks, end_date($start, $weeks), $aid, str('note', 300), $m['id'], now(), $exp, 'active']);
    logit('hold', "$campus room #$room · $beds bed(s) · $start · until $exp");
    out(['msg' => "Held $beds bed(s) until " . date('M j, g:i A', strtotime($exp))]);

case 'hold_release':
    $m = need('super', 'sales', 'president', 'vp', 'director');
    ensure_schema();
    $h = one("SELECT * FROM holds WHERE id = ? AND status = 'active'", [int_('id')]);
    if (!$h) fail('This hold has already ended.');
    if (my_campus($m) && $h['campus'] !== my_campus($m)) fail('This hold is at another campus.');
    q("UPDATE holds SET status = 'released' WHERE id = ?", [$h['id']]);
    logit('hold_release', 'hold #' . $h['id']);
    out(['msg' => 'Hold released · the beds are free again']);

/* ---------------- registration (with document upload) ---------------- */
case 'register':
    $m = need('agent', 'super', 'sales', 'director', 'marketing', 'president', 'vp');   // who registers is set in Users & Roles › Role access (page 'register')
    $aid = $m['role'] === 'agent' ? (int)$m['agency_id'] : int_('agency');
    /* edit: a registration can be changed while it is still pending */
    $eid = int_('edit'); $old = null;
    if ($eid) { $old = student_row($eid, $m);
        if ($old['status'] !== 'pending') fail('This registration was already decided by BECI, so it cannot be changed now.');
        if ($m['role'] === 'agent' || !$aid) $aid = (int)$old['agency_id']; }
    if (!one("SELECT id FROM agencies WHERE id = ? AND status = 'approved'", [$aid])) fail('Choose the agency for this student.');
    $f = ['name' => mb_strtoupper(str('name', 160)), 'gender' => str('gender', 1), 'dob' => str('dob'), 'nat' => str('nationality', 60), 'pass' => strtoupper(str('passport', 40)),
          'campus' => str('campus'), 'course' => int_('course'), 'room' => int_('room'), 'meal' => str('meal', 40), 'start' => str('start'), 'weeks' => max(1, min(52, int_('weeks')))];
    if ($old && !empty($old['plan'])) { $f['campus'] = $old['campus']; $f['start'] = $old['start_date']; $f['weeks'] = (int)$old['weeks']; }   // a plan part keeps its campus and dates
    if ($f['name'] === '' || $f['pass'] === '' || $f['nat'] === '' || !in_array($f['gender'], ['M', 'F'], true) || !valid_date($f['dob'])) fail('Please fill in the student profile and passport.');
    if (!in_array($f['campus'], CAMPUSES, true) || !valid_date($f['start']) || !one('SELECT id FROM courses WHERE id = ? AND active = 1', [$f['course']]) || !one('SELECT id FROM room_types WHERE id = ? AND campus = ? AND active = 1', [$f['room'], $f['campus']])) fail('Please choose a room type of this campus.');
    if (my_campus($m) && $f['campus'] !== my_campus($m)) fail('You can register students for ' . my_campus($m) . ' Campus only.');
    if ($f['start'] < today() && !($old && $old['start_date'] === $f['start'])) fail('The start date is in the past.');
    if ($f['dob'] > today()) fail('The date of birth cannot be in the future.');
    if ($ageErr = age_check($f['campus'], $f['dob'], $f['start'])) fail($ageErr);
    if ($mx = nat_conflict($f['campus'], (int)$f['room'], $f['start'], (int)$f['weeks'], $f['nat'], (int)$eid)) fail(nat_message($f['campus'], $mx));
    if (($e = place_check($f['campus'], (int)$f['room'], $f['start'], (int)$f['weeks'], $f['nat'], (int)$eid, $f['gender']))) fail($e);
    /* a study plan over more campuses: every next part starts the Monday after the previous one ends */
    $legs = [];
    if (!$eid) {
        $raw = json_decode((string)($IN['legs'] ?? '[]'), true); $raw = is_array($raw) ? array_slice($raw, 0, 5) : [];
        $nextStart = date('Y-m-d', strtotime($f['start'] . ' +' . ((int)$f['weeks'] * 7) . ' days'));
        foreach ($raw as $k => $L) {
            $n = $k + 2; $c = (string)($L['campus'] ?? ''); $co = (int)($L['course'] ?? 0); $ro = (int)($L['room'] ?? 0); $wk = max(1, min(52, (int)($L['weeks'] ?? 0)));
            if (!in_array($c, CAMPUSES, true) || !one('SELECT id FROM courses WHERE id = ? AND active = 1', [$co]) || !one('SELECT id FROM room_types WHERE id = ? AND campus = ? AND active = 1', [$ro, $c])) fail("Part $n: please choose campus, course and room.");
            if (free_beds($c, $ro, $nextStart, $wk) < 1) fail("Part $n ($c Campus): no free bed in this room type for these dates. Choose another room type.");
            if ($e = age_check($c, $f['dob'], $nextStart)) fail("Part $n: $e");
            if ($mx = nat_conflict($c, $ro, $nextStart, $wk, $f['nat'])) fail("Part $n: " . nat_message($c, $mx));
            if ($e = place_check($c, $ro, $nextStart, $wk, $f['nat'], 0, $f['gender'])) fail("Part $n: $e");
            $legs[] = ['campus' => $c, 'course' => $co, 'room' => $ro, 'weeks' => $wk, 'start' => $nextStart];
            $nextStart = date('Y-m-d', strtotime($nextStart . ' +' . ($wk * 7) . ' days'));
        }
    }
    /* registering from a hold: that hold's bed is used for this student */
    $hold = null;
    if (!$eid && ($hid = int_('hold')) && in_array($m['role'], ['super', 'sales', 'president', 'vp', 'director'], true)) {
        ensure_schema();
        $hold = one("SELECT * FROM holds WHERE id = ? AND status = 'active' AND expires_at > ? AND campus = ? AND room_type_id = ?", [$hid, now(), $f['campus'], $f['room']]);
    }
    if (free_beds($f['campus'], $f['room'], $f['start'], $f['weeks'], $eid, $hold ? (int)$hold['id'] : 0) < 1) fail('No beds left in this room type for these dates. Try another room or date.');
    // documents: passport copy and application form are required
    $kinds = ['passport' => 'Passport copy', 'application' => 'Application form', 'flight' => 'Flight itinerary', 'other' => 'Other'];
    $ok = ['application/pdf' => 'pdf', 'image/jpeg' => 'jpg', 'image/png' => 'png'];
    $files = [];
    foreach ($kinds as $k => $label) {
        $u = $_FILES["doc_$k"] ?? null;
        if (!$u || $u['error'] === UPLOAD_ERR_NO_FILE) { if (!$eid && in_array($k, ['passport', 'application'], true)) fail("Please attach the $label."); continue; }
        if ($u['error'] !== UPLOAD_ERR_OK) fail("The $label did not upload. Please try again.");
        if ($u['size'] > 8 * 1024 * 1024) fail("The $label is bigger than 8 MB.");
        $mime = (new finfo(FILEINFO_MIME_TYPE))->file($u['tmp_name']);
        if (!isset($ok[$mime])) fail("The $label must be a PDF, JPG or PNG.");
        $files[] = [$k, $label, $u, $mime, $ok[$mime]];
    }
    db()->beginTransaction();
    if ($eid) {
        $no = $old['no']; $sid = $eid;
        q('UPDATE students SET agency_id = ?, name = ?, gender = ?, dob = ?, nationality = ?, passport = ?, campus = ?, course_id = ?, room_type_id = ?, meal = ?, start_date = ?, weeks = ?, end_date = ?, emer_name = ?, emer_contact = ?, notes = ? WHERE id = ? AND status = ?',
            [$aid, $f['name'], $f['gender'], $f['dob'], $f['nat'], $f['pass'], $f['campus'], $f['course'], $f['room'], $f['meal'], $f['start'], $f['weeks'], end_date($f['start'], $f['weeks']), str('emer_name', 160), str('emer_contact', 160), str('notes', 1000), $eid, 'pending']);
        foreach ($files as [$k, $label]) foreach (all('SELECT id, stored FROM documents WHERE student_id = ? AND kind = ?', [$eid, $label]) as $d) { @unlink(UPLOADS . '/' . basename($d['stored'])); q('DELETE FROM documents WHERE id = ?', [$d['id']]); }
    } else {
        $no = next_no('C');   // every registration gets its number at once (C-2026-…)
        q('INSERT INTO students (no, agency_id, source, created_by, name, gender, dob, nationality, passport, campus, course_id, room_type_id, meal, start_date, weeks, end_date, emer_name, emer_contact, notes, status, created_at) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)',
            [$no, $aid, 'portal', $m['id'], $f['name'], $f['gender'], $f['dob'], $f['nat'], $f['pass'], $f['campus'], $f['course'], $f['room'], $f['meal'], $f['start'], $f['weeks'], end_date($f['start'], $f['weeks']), str('emer_name'), str('emer_contact'), str('notes', 1000), 'pending', now()]);
    $sid = (int)db()->lastInsertId();
        if ($legs) {
            $plan = 'P' . $sid;   // the plan key: P + the id of its first part
            q('UPDATE students SET plan = ?, part = 1 WHERE id = ?', [$plan, $sid]);
            foreach ($legs as $k => $L)
                q('INSERT INTO students (no, plan, part, agency_id, source, created_by, name, gender, dob, nationality, passport, campus, course_id, room_type_id, meal, start_date, weeks, end_date, emer_name, emer_contact, notes, status, created_at) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)',
                    [next_no('C'), $plan, $k + 2, $aid, 'portal', $m['id'], $f['name'], $f['gender'], $f['dob'], $f['nat'], $f['pass'], $L['campus'], $L['course'], $L['room'], $f['meal'], $L['start'], $L['weeks'], end_date($L['start'], $L['weeks']), str('emer_name', 160), str('emer_contact', 160), str('notes', 1000), 'pending', now()]);
        }
    }
    foreach ($files as [$k, $label, $u, $mime, $ext]) {
        $stored = bin2hex(random_bytes(16)) . '.' . $ext;
        if (!move_uploaded_file($u['tmp_name'], UPLOADS . '/' . $stored)) { db()->rollBack(); fail('Could not save the documents. Please try again.'); }
        q('INSERT INTO documents (student_id, kind, orig_name, stored, size, mime, uploaded_by, created_at) VALUES (?,?,?,?,?,?,?,?)', [$sid, $label, mb_substr(basename($u['name']), 0, 200), $stored, (int)$u['size'], $mime, $m['id'], now()]);
    }
    if ($hold) q("UPDATE holds SET status = CASE WHEN beds <= 1 THEN 'used' ELSE status END, beds = beds - 1 WHERE id = ?", [$hold['id']]);
    db()->commit();
    if ($eid && ((int)$old['room_type_id'] !== (int)$f['room'] || $old['campus'] !== $f['campus'] || $old['start_date'] !== $f['start'] || (int)$old['weeks'] !== (int)$f['weeks'])) q('UPDATE students SET bed = NULL, bed_lock = 0 WHERE id = ?', [$eid]);
    if ($eid && !empty($old['plan'])) q("UPDATE students SET agency_id = ?, name = ?, gender = ?, dob = ?, nationality = ?, passport = ?, emer_name = ?, emer_contact = ?, notes = ? WHERE plan = ? AND id <> ? AND status = 'pending'",
        [$aid, $f['name'], $f['gender'], $f['dob'], $f['nat'], $f['pass'], str('emer_name', 160), str('emer_contact', 160), str('notes', 1000), $old['plan'], $eid]);
    logit($eid ? 'register_edit' : 'register', "$no {$f['name']}" . ($legs ? ' · plan of ' . (count($legs) + 1) . ' parts' : ''));
    out(['id' => $sid, 'no' => $no, 'edited' => (bool)$eid]);

/* ---------------- students ---------------- */
case 'students':
    $m = need();
    [$w, $p] = scope($m);
    $sql = "SELECT s.id, s.no, s.room_type_id, s.plan, s.part, (SELECT COUNT(*) FROM students x WHERE x.plan = s.plan) AS parts, s.name, s.source, s.nationality, s.campus, s.start_date, s.end_date, s.weeks, s.status, a.name AS agency, a.country, c.name AS course, r.name AS room FROM students s JOIN agencies a ON a.id = s.agency_id LEFT JOIN courses c ON c.id = s.course_id LEFT JOIN room_types r ON r.id = s.room_type_id WHERE $w";
    if (is_staff() && ($cs = array_values(array_filter(array_map('trim', explode(',', str('country', 300))))))) { $sql .= ' AND LOWER(a.country) IN (' . implode(',', array_fill(0, count($cs), '?')) . ')'; foreach ($cs as $c) $p[] = mb_strtolower($c); }
    if (($t = str('q')) !== '') { $sql .= ' AND (s.name LIKE ? OR s.no LIKE ? OR a.name LIKE ?)'; array_push($p, "%$t%", "%$t%", "%$t%"); }
    if (in_array($c = str('campus'), CAMPUSES, true)) { $sql .= ' AND s.campus = ?'; $p[] = $c; }
    if (in_array($st = str('status'), ['pending', 'confirmed', 'rejected', 'enrolled', 'finished'], true)) { $sql .= ' AND s.status = ?'; $p[] = $st; }
    if (is_staff() && ($ag = int_('agency'))) { $sql .= ' AND s.agency_id = ?'; $p[] = $ag; }
    $order = ' ORDER BY s.id DESC';
    if (!empty($IN['soon'])) { $sql .= " AND s.status = 'confirmed' AND s.start_date BETWEEN ? AND ?"; array_push($p, today(), date('Y-m-d', strtotime('+30 days'))); $order = ' ORDER BY s.start_date, s.id'; }
    /* paging: 100 at a time (up to 500), with the real total */
    $lim = max(1, min(500, int_('limit') ?: 100)); $off = max(0, int_('offset'));
    $total = (int)val('SELECT COUNT(*) FROM (' . $sql . ') x', $p);
    $list = all($sql . $order . " LIMIT $lim OFFSET $off", $p);
    if (!empty($IN['free'])) foreach ($list as &$x) if ($x['status'] === 'pending') { $x['free'] = free_beds($x['campus'], (int)$x['room_type_id'], $x['start_date'], (int)$x['weeks'], (int)$x['id']); }
    unset($x);
    out(['list' => $list, 'total' => $total, 'more' => $off + count($list) < $total, 'next' => $off + count($list)]);

case 'student':
    $m = need();
    $s = student_row(int_('id'), $m);
    $first = (int)$s['id'];
    if (!empty($s['plan'])) {
        $s['parts'] = all('SELECT s.id, s.no, s.part, s.campus, s.start_date, s.end_date, s.weeks, s.status, c.name AS course, r.name AS room FROM students s LEFT JOIN courses c ON c.id = s.course_id LEFT JOIN room_types r ON r.id = s.room_type_id WHERE s.plan = ? ORDER BY s.part, s.start_date', [$s['plan']]);
        $first = (int)($s['parts'][0]['id'] ?? $s['id']);
    }
    $s['docs'] = all('SELECT id, kind, orig_name, size, created_at FROM documents WHERE student_id = ?', [$first]);
    $s['invoice'] = one('SELECT id, no, total, status FROM invoices WHERE student_id = ?', [$first]);
    if ($s['course_id']) $s['price'] = price((int)$s['course_id'], (int)$s['room_type_id'], (int)$s['weeks']);
    if (is_staff() && $s['status'] === 'pending') $s['free'] = free_beds($s['campus'], (int)$s['room_type_id'], $s['start_date'], (int)$s['weeks'], (int)$s['id']);
    out(['s' => $s]);

case 'doc':   // GET api.php?a=doc&id=… – opens a document for people allowed to see the student
    $m = need();
    $d = one('SELECT * FROM documents WHERE id = ?', [(int)($_GET['id'] ?? 0)]);
    if (!$d) fail('Not found.', 404);
    student_row((int)$d['student_id'], $m);
    $path = UPLOADS . '/' . basename($d['stored']);
    if (!is_file($path)) fail('The file is missing.', 404);
    header('Content-Type: ' . $d['mime']);
    header('Content-Length: ' . filesize($path));
    header('Content-Disposition: inline; filename="' . rawurlencode($d['orig_name']) . '"');
    readfile($path); exit;

case 'avatar':   // GET api.php?a=avatar&id=…
    if (!me()) { http_response_code(401); exit; }
    $f = photo_path((int)($_GET['id'] ?? 0));
    if (!is_file($f)) { http_response_code(404); exit; }
    header('Content-Type: image/jpeg'); header('Content-Length: ' . filesize($f)); header('Cache-Control: private, max-age=604800'); header('X-Content-Type-Options: nosniff');
    readfile($f); exit;

case 'photo_set':   // upload a profile picture (own, or anyone's for the Super Admin)
    $m = need('super', 'sales', 'president', 'vp', 'director', 'marketing', 'agent', 'student');
    $id = (int)($_POST['id'] ?? 0) ?: (int)$m['id'];
    if ($id !== (int)$m['id'] && $m['role'] !== 'super') fail('You can change only your own photo.', 403);
    $u = one('SELECT id, name FROM users WHERE id = ?', [$id]); if (!$u) fail('Not found.', 404);
    $up = $_FILES['photo'] ?? null;
    if (!$up || $up['error'] !== UPLOAD_ERR_OK) fail('Please choose a photo.');
    if ($up['size'] > 6 * 1024 * 1024) fail('The photo is too big (6 MB max).');
    $info = @getimagesize($up['tmp_name']);
    if (!$info || !in_array($info[2], [IMAGETYPE_JPEG, IMAGETYPE_PNG, IMAGETYPE_WEBP, IMAGETYPE_GIF], true)) fail('Please use a JPG, PNG or WebP photo.');
    if (!function_exists('imagecreatefromstring')) fail('This hosting cannot process photos (PHP GD is off).');
    $src = @imagecreatefromstring((string)file_get_contents($up['tmp_name'])); if (!$src) fail('This photo could not be read.');
    $w = imagesx($src); $h = imagesy($src); $s = min($w, $h); $N = 320;
    $dst = imagecreatetruecolor($N, $N); imagefill($dst, 0, 0, imagecolorallocate($dst, 255, 255, 255));
    imagecopyresampled($dst, $src, 0, 0, (int)(($w - $s) / 2), (int)(($h - $s) / 2), $N, $N, $s, $s);
    if (!is_dir(UPLOADS . '/avatars')) mkdir(UPLOADS . '/avatars', 0755, true);
    imagejpeg($dst, photo_path($id), 86); imagedestroy($src); imagedestroy($dst);
    $v = substr(bin2hex(random_bytes(6)), 0, 10);
    q('UPDATE users SET photo = ? WHERE id = ?', [$v, $id]);
    logit('photo', 'user #' . $id);
    out(['msg' => 'Photo saved', 'photo' => photo_url(['id' => $id, 'photo' => $v])]);

case 'photo_del':
    $m = need('super', 'sales', 'president', 'vp', 'director', 'marketing', 'agent', 'student');
    $id = int_('id') ?: (int)$m['id'];
    if ($id !== (int)$m['id'] && $m['role'] !== 'super') fail('You can change only your own photo.', 403);
    @unlink(photo_path($id)); q('UPDATE users SET photo = NULL WHERE id = ?', [$id]);
    out(['msg' => 'Photo removed']);

case 'decide':   // approve or reject a registration
    $m = need('super', 'sales', 'president', 'vp', 'director', 'marketing');
    $s = student_row(int_('id'), $m);
    if ($s['status'] !== 'pending') fail('This registration was already decided.');
    if (my_campus($m) && $s['campus'] !== my_campus($m)) fail('This student is at ' . $s['campus'] . ' Campus. Only that campus (or the Sales manager) can decide.');
    /* a study plan over several campuses is decided as one: all parts together */
    $parts = !empty($s['plan']) ? all("SELECT * FROM students WHERE plan = ? AND status = 'pending' ORDER BY part", [$s['plan']]) : [$s];
    $pn = count($parts) > 1 ? ' (study plan, ' . count($parts) . ' parts)' : '';
    if (str('do') === 'approve') {
        foreach ($parts as $x) if (free_beds($x['campus'], (int)$x['room_type_id'], $x['start_date'], (int)$x['weeks'], (int)$x['id']) < 1) fail("There are not enough beds at {$x['campus']} Campus for {$x['start_date']}. Add rooms in Rooms & Prices or reject.");
        db()->beginTransaction();
        foreach ($parts as $x) q("UPDATE students SET status = 'confirmed', decided_by = ?, decided_at = ? WHERE id = ?", [$m['id'], now(), $x['id']]);
        $iid = make_invoice((int)$parts[0]['id']);
        db()->commit();
        logit('approve', "{$s['no']} {$s['name']}$pn");
        out(['invoice' => $iid, 'msg' => "{$s['name']} confirmed$pn · invoice issued"]);
    }
    $why = str('reason', 500);
    if ($why === '') fail('Please write the reason for the agency.');
    foreach ($parts as $x) q("UPDATE students SET status = 'rejected', reason = ?, decided_by = ?, decided_at = ? WHERE id = ?", [$why, $m['id'], now(), $x['id']]);
    logit('reject', "{$s['no']} {$s['name']}$pn: $why");
    out(['msg' => "{$s['name']} rejected$pn · the beds are free again"]);

/* ---------------- invoices ---------------- */
case 'invoices':
    $m = need();
    [$w, $p] = $m['role'] === 'agent' ? ['i.agency_id = ?', [(int)$m['agency_id']]] : ['1=1', []];
    $T = today();
    /* totals and counts for every invoice, not only the ones on screen */
    $sum = one("SELECT COUNT(*) AS n_all,
        SUM(CASE WHEN i.status = 'unpaid' THEN 1 ELSE 0 END) AS n_unpaid, SUM(CASE WHEN i.status = 'unpaid' THEN i.total ELSE 0 END) AS s_unpaid,
        SUM(CASE WHEN i.status = 'unpaid' AND i.due_date < ? THEN 1 ELSE 0 END) AS n_overdue, SUM(CASE WHEN i.status = 'unpaid' AND i.due_date < ? THEN i.total ELSE 0 END) AS s_overdue,
        SUM(CASE WHEN i.status = 'paid' THEN 1 ELSE 0 END) AS n_paid, SUM(CASE WHEN i.status = 'paid' THEN i.total ELSE 0 END) AS s_paid FROM invoices i WHERE $w", array_merge([$T, $T], $p));
    $f = $w; $fp = $p;
    $tab = str('tab');
    if ($tab === 'unpaid' || $tab === 'paid') { $f .= ' AND i.status = ?'; $fp[] = $tab; }
    if ($tab === 'overdue') { $f .= " AND i.status = 'unpaid' AND i.due_date < ?"; $fp[] = $T; }
    $from = "FROM invoices i JOIN students s ON s.id = i.student_id JOIN agencies a ON a.id = i.agency_id WHERE $f";
    if (($q = str('q')) !== '') { $from .= ' AND (i.no LIKE ? OR s.name LIKE ? OR s.no LIKE ? OR a.name LIKE ?)'; array_push($fp, "%$q%", "%$q%", "%$q%", "%$q%"); }
    $lim = max(1, min(500, int_('limit') ?: 100)); $off = max(0, int_('offset'));
    $total = (int)val("SELECT COUNT(*) $from", $fp);
    $list = all("SELECT i.id, i.no, i.issue_date, i.due_date, i.total, i.status, s.name AS student, s.no AS sno, s.campus, a.name AS agency $from ORDER BY i.id DESC LIMIT $lim OFFSET $off", $fp);
    out(['list' => $list, 'total' => $total, 'more' => $off + count($list) < $total, 'next' => $off + count($list), 'sum' => array_map('floatval', $sum ?: []), 'today' => $T]);

case 'invoice_paid':
    $m = need('super', 'sales', 'president', 'vp', 'director');
    $i = one('SELECT * FROM invoices WHERE id = ?', [int_('id')]);
    if (!$i || (my_campus($m) && val('SELECT campus FROM students WHERE id = ?', [$i['student_id']]) !== my_campus($m))) fail('Invoice not found.', 404);
    $paid = !empty($IN['paid']);
    q('UPDATE invoices SET status = ?, paid_at = ? WHERE id = ?', [$paid ? 'paid' : 'unpaid', $paid ? now() : null, $i['id']]);
    logit($paid ? 'paid' : 'unpaid', $i['no']);
    out(['msg' => $i['no'] . ($paid ? ' marked as paid' : ' marked as unpaid')]);

/* ---------------- agencies (staff) ---------------- */
case 'agencies':
    need('super', 'sales', 'president', 'vp', 'director', 'marketing');
    $list = all("SELECT a.*, COALESCE(sc.n, 0) AS students, COALESCE(sc.p, 0) AS pending, COALESCE(uc.n, 0) AS users, uc.contact FROM agencies a
        LEFT JOIN (SELECT agency_id, COUNT(*) AS n, SUM(CASE WHEN status = 'pending' THEN 1 ELSE 0 END) AS p FROM students GROUP BY agency_id) sc ON sc.agency_id = a.id
        LEFT JOIN (SELECT agency_id, COUNT(*) AS n, MIN(name) AS contact FROM users WHERE agency_id IS NOT NULL GROUP BY agency_id) uc ON uc.agency_id = a.id
        " . (!empty($IN['pending']) ? "WHERE a.status = 'pending' " : '') . "ORDER BY CASE a.status WHEN 'pending' THEN 0 ELSE 1 END, a.name");
    out(['list' => $list]);

case 'agency_decide':
    $m = need('super', 'sales', 'president', 'vp', 'marketing');
    $ag = one('SELECT * FROM agencies WHERE id = ?', [int_('id')]);
    if (!$ag) fail('Agency not found.', 404);
    $st = str('do') === 'approve' ? 'approved' : (str('do') === 'off' ? 'off' : 'rejected');
    q('UPDATE agencies SET status = ? WHERE id = ?', [$st, $ag['id']]);
    if ($st !== 'approved') q('UPDATE users SET v = v + 1 WHERE agency_id = ?', [$ag['id']]);   // signs their agents out
    logit('agency_' . $st, $ag['name']);
    out(['msg' => $ag['name'] . ' · ' . $st]);

case 'agency_save':
    $m = need('super', 'sales', 'president', 'vp');
    $name = str('name'); if ($name === '') fail('Write the agency name.');
    if ($id = int_('id')) q('UPDATE agencies SET name = ?, country = ?, email = ?, phone = ? WHERE id = ?', [$name, str('country', 80), str('email'), str('phone', 60), $id]);
    else q('INSERT INTO agencies (name, country, email, phone, status, source, created_at) VALUES (?,?,?,?,?,?,?)', [$name, str('country', 80), str('email'), str('phone', 60), 'approved', 'portal', now()]);
    logit('agency_save', $name);
    out(['msg' => 'Saved']);

/* EduCare import: a CSV with columns  agency, country, student  (student may be empty).
   New agencies are added as approved; students are added as "enrolled" so agents can see them. */
case 'csv_template':
    need('super', 'sales', 'president', 'vp');
    header('Content-Type: text/csv; charset=utf-8'); header('Content-Disposition: attachment; filename="educare-import.csv"');
    echo "agency,country,student\nABC Education,Korea,KIM MINJUN\nABC Education,Korea,LEE SOOYEON\nSakura Study,Japan,\n"; exit;

case 'import_csv':
    $m = need('super', 'sales', 'president', 'vp');
    $u = $_FILES['csv'] ?? null;
    if (!$u || $u['error'] !== UPLOAD_ERR_OK) fail('Choose the CSV file exported from EduCare.');
    if ($u['size'] > 5 * 1024 * 1024) fail('The file is bigger than 5 MB.');
    $fh = fopen($u['tmp_name'], 'r'); $head = fgetcsv($fh) ?: [];
    $head = array_map(fn($x) => strtolower(trim(preg_replace('/^\xEF\xBB\xBF/', '', (string)$x))), $head);
    $ia = array_search('agency', $head, true); $ic = array_search('country', $head, true); $is = array_search('student', $head, true);
    if ($ia === false) fail('The first row must have the column names: agency, country, student');
    $newA = 0; $newS = 0; $seen = 0;
    db()->beginTransaction();
    while (($r = fgetcsv($fh)) !== false) {
        $an = trim((string)($r[$ia] ?? '')); if ($an === '') continue; $seen++;
        $ag = one('SELECT id FROM agencies WHERE LOWER(name) = LOWER(?)', [$an]);
        if (!$ag) { q('INSERT INTO agencies (name, country, status, source, created_at) VALUES (?,?,?,?,?)', [mb_substr($an, 0, 160), mb_substr(trim((string)($ic !== false ? ($r[$ic] ?? '') : '')), 0, 80), 'approved', 'educare', now()]); $aid = (int)db()->lastInsertId(); $newA++; }
        else $aid = (int)$ag['id'];
        $sn = $is !== false ? mb_strtoupper(trim((string)($r[$is] ?? ''))) : '';
        if ($sn !== '' && !one('SELECT id FROM students WHERE agency_id = ? AND UPPER(name) = ?', [$aid, $sn])) {
            q("INSERT INTO students (agency_id, source, name, status, created_at) VALUES (?, 'educare', ?, 'enrolled', ?)", [$aid, mb_substr($sn, 0, 160), now()]); $newS++;
        }
    }
    db()->commit(); fclose($fh);
    logit('import', "EduCare CSV: $seen rows, $newA new agencies, $newS new students");
    out(['msg' => "Imported $seen rows · $newA new agencies · $newS new students"]);

/* ---------------- student: my EduCare page ---------------- */
case 'my':
    $m = need('student');
    if (!educare_on()) out(['connected' => false]);
    if (!$m['educare_id']) out(['connected' => true, 'missing' => true]);
    $d = educare_student((string)$m['educare_id'], !empty($IN['fresh']));
    if (!$d) out(['connected' => true, 'down' => true]);
    out(['connected' => true, 'data' => $d]);

case 'educare_save':
    need('super');
    $url = trim(str('url', 300));
    if ($url !== '' && !preg_match('~^https://~i', $url)) fail('The EduCare link must start with https://');
    setting_set('educare_url', $url);
    if (($k = trim((string)($IN['key'] ?? ''))) !== '') setting_set('educare_key', mb_substr($k, 0, 300));
    if (!empty($IN['clear'])) { setting_set('educare_url', ''); setting_set('educare_key', ''); }
    logit('educare', 'link saved');
    out(['msg' => 'Saved']);

/* agencies + their ACTIVE students from EduCare (replaces the CSV import once the API is ready).
   New agencies are added; students no longer active in EduCare are marked 'finished'. Also run by cron.php every hour. */
case 'educare_sync':
    need('super', 'sales', 'president', 'vp');
    $r = educare_sync();
    if (isset($r['err'])) fail($r['err']);
    out(['msg' => "Synced from EduCare · {$r['agencies']} agencies · {$r['active']} active students ({$r['newA']} new agencies, {$r['newS']} new students, {$r['done']} finished)"]);

case 'educare_test':
    need('super');
    if (!educare_on()) fail('Add the EduCare link and key first.');
    $st = 0; $r = educare('GET', 'ping', null, $st);
    if (!$r || empty($r['ok'])) fail($st === 401 || $st === 403 ? 'EduCare said the key is wrong.' : 'EduCare did not answer (code ' . $st . '). Check the link.');
    out(['msg' => 'Connected to EduCare ✓' . (!empty($r['name']) ? ' (' . $r['name'] . ')' : '')]);

/* ---------------- Rooms & Prices (Super Admin) ---------------- */
case 'setup':
    $m = need('super', 'sales', 'president', 'vp', 'director', 'marketing');
    if ($m['role'] !== 'super') out(['courses' => all('SELECT * FROM courses ORDER BY sort, id'), 'rooms' => all('SELECT * FROM room_types ORDER BY sort, id'), 'fee' => (float)setting('reg_fee', '100'), 'bank' => '', 'educare' => null]);
    out(['courses' => all('SELECT * FROM courses ORDER BY sort, id'), 'rooms' => all('SELECT * FROM room_types ORDER BY sort, id'),
         'fee' => (float)setting('reg_fee', '100'), 'bank' => (string)setting('bank', ''), 'demo' => demo_on(), 'ages' => (object)age_rules(), 'mix' => mix_campuses(),
         'educare' => ['url' => (string)setting('educare_url', ''), 'hasKey' => trim((string)setting('educare_key', '')) !== '', 'on' => educare_on(), 'synced' => setting('educare_synced', '')]]);

/* Rooms & Prices saves one thing at a time (automatic saving in the app) */
case 'setup_item':
    $m = need('super', 'sales', 'president', 'vp', 'director', 'marketing');
    $id = int_('id'); $kind = str('kind');
    /* sales managers, marketing managers and campus directors also set up room types (directors: their own campus) */
    $roomEd = $kind === 'room' && in_array($m['role'], ['sales', 'director', 'marketing'], true);
    if ($roomEd && $m['role'] === 'director') {
        if ($id && ($x = one('SELECT campus FROM room_types WHERE id = ?', [$id])) && $x['campus'] !== $m['campus']) fail("You set up rooms for {$m['campus']} Campus only.", 403);
        if (str('campus') !== $m['campus']) fail("You set up rooms for {$m['campus']} Campus only.", 403);
    }
    if ($m['role'] !== 'super' && !$roomEd) {   // other managers change prices only
        $wk = max(0, (float)($IN['wk'] ?? 0));
        if ($kind === 'course') { if (!one('SELECT id FROM courses WHERE id = ?', [$id])) fail('Course not found.', 404); q('UPDATE courses SET price_week = ? WHERE id = ?', [$wk, $id]); logit('price', "course #$id = $wk"); out(['id' => $id]); }
        if ($kind === 'room') { $r = one('SELECT id, campus FROM room_types WHERE id = ?', [$id]); if (!$r) fail('Room type not found.', 404);
            if (my_campus($m) && $r['campus'] !== my_campus($m)) fail('You set room prices for ' . my_campus($m) . ' Campus only.');
            q('UPDATE room_types SET price_week = ? WHERE id = ?', [$wk, $id]); logit('price', "room #$id = $wk"); out(['id' => $id]); }
        fail('Unknown item.');
    }
    if ($kind === 'course') {
        $name = str('name', 120); $wk = max(0, (float)($IN['wk'] ?? 0)); $on = !empty($IN['active']) ? 1 : 0;
        if ($id) { if (!one('SELECT id FROM courses WHERE id = ?', [$id])) fail('Course not found.', 404); q('UPDATE courses SET name = ?, price_week = ?, active = ? WHERE id = ?', [$name !== '' ? $name : 'Course', $wk, $on, $id]); }
        else { q('INSERT INTO courses (name, price_week, active, sort) VALUES (?,?,?,?)', [$name !== '' ? $name : 'New course', $wk, $on, (int)val('SELECT COALESCE(MAX(sort),0)+1 FROM courses')]); $id = (int)db()->lastInsertId(); }
        out(['id' => $id]);
    }
    if ($kind === 'room') {
        $camp = str('campus'); if (!in_array($camp, CAMPUSES, true)) fail('Choose a campus.');
        $name = str('name', 80); $bld = str('building', 80); $cap = max(1, min(12, int_('cap') ?: 1)); $rooms = max(0, min(999, int_('rooms'))); $wk = max(0, (float)($IN['wk'] ?? 0)); $on = !empty($IN['active']) ? 1 : 0;
        if (!$id) logit('setup', "room type added: $camp " . ($bld ? "$bld · " : '') . ($name ?: 'New room type'));
        if ($id) { if (!one('SELECT id FROM room_types WHERE id = ?', [$id])) fail('Room type not found.', 404); q('UPDATE room_types SET campus = ?, building = ?, name = ?, cap = ?, rooms = ?, price_week = ?, active = ? WHERE id = ?', [$camp, $bld, $name !== '' ? $name : 'Room', $cap, $rooms, $wk, $on, $id]);
            if (array_key_exists('labels', $IN)) q('UPDATE room_types SET labels = ? WHERE id = ?', [mb_substr(trim((string)$IN['labels']), 0, 4000) ?: null, $id]); }
        else { q('INSERT INTO room_types (campus, building, name, cap, rooms, price_week, active, sort) VALUES (?,?,?,?,?,?,?,?)', [$camp, $bld, $name !== '' ? $name : 'New room type', $cap, $rooms, $wk, $on, (int)val('SELECT COALESCE(MAX(sort),0)+1 FROM room_types')]); $id = (int)db()->lastInsertId(); }
        out(['id' => $id]);
    }
    fail('Unknown item.');

/* ---------------- Mabi, the helper ---------------- */
case 'mabi':
    $m = need();
    require_once __DIR__ . '/lib/mabi.php';
    mb_lang(str('lang', 5) ?: 'en');
    if (str('q') === '__today') out(mabi_today($m));
    $q = str('q', 1500); if ($q === '') fail('Ask me something.');
    session_write_close();
    if (empty($IN['smart']) && ($r = mabi_builtin($q, $m))) out($r + ['src' => 'data']);
    $hist = is_array($IN['hist'] ?? null) ? $IN['hist'] : [];
    $r = mabi_ai($q, $m, $hist);
    if (($r['err'] ?? '') === 'nokey') out(['text' => mt('nokey', [], "I can answer questions about free beds, prices, approvals, arrivals and invoices – and \"how do I …\" questions from the Guide. Try one of the buttons below.") . ($m['role'] === 'super' ? ' For any other question, add a Smart Mabi key in Rooms & Prices › Smart Mabi.' : ''), 'src' => 'help', 'smart' => false]);
    if (($r['err'] ?? '') === 'ai') { logit('mabi_error', $r['detail']); out(['text' => mt('aierr', [], 'Smart Mabi could not answer right now. Please try again in a moment, or ask me about beds, prices, approvals, arrivals or invoices.'), 'src' => 'help']); }
    logit('mabi', mb_substr($q, 0, 120));
    out($r);

case 'mabi_cfg':   // Super Admin: Smart Mabi settings (the key never comes back to the browser)
    need('super');
    require_once __DIR__ . '/lib/mabi.php';
    $c = mabi_cfg();
    if (str('do') === 'save') {
        $p = str('provider'); if (in_array($p, ['groq', 'claude'], true)) $c['provider'] = $p;
        if (array_key_exists('key', $IN) && trim((string)$IN['key']) !== '') $c['key'] = trim((string)$IN['key']);
        if (!empty($IN['remove'])) $c['key'] = '';
        $c['model'] = str('model', 80);
        $c['team_day'] = max(10, min(5000, int_('team_day') ?: 300)); $c['user_day'] = max(5, min(1000, int_('user_day') ?: 40));
        mabi_cfg_save($c); logit('setup', 'Smart Mabi settings saved (' . $c['provider'] . ($c['key'] ? ', key set' : ', no key') . ')');
    }
    if (str('do') === 'test') { $r = mabi_ai('Say hello in one short sentence and tell me how many room types there are.', need('super'));
        if (isset($r['err'])) fail($r['err'] === 'nokey' ? 'Add a key first.' : 'The AI did not answer: ' . ($r['detail'] ?? '')); out(['msg' => 'Smart Mabi works ✓', 'answer' => $r['text']]); }
    $f = UPLOADS . '/ai-use.json'; $use = is_file($f) ? (json_decode((string)file_get_contents($f), true) ?: []) : [];
    out(['provider' => $c['provider'], 'has_key' => $c['key'] !== '', 'key_end' => $c['key'] !== '' ? substr($c['key'], -4) : '', 'model' => $c['model'], 'default_model' => mabi_model(['provider' => $c['provider'], 'model' => '']), 'team_day' => (int)$c['team_day'], 'user_day' => (int)$c['user_day'], 'used_today' => ($use['day'] ?? '') === today() ? (int)($use['team'] ?? 0) : 0]);

case 'price_set':   // one price: a course or a room type, USD per week (Prices tab)
    $m = need('super', 'sales', 'president', 'vp', 'director', 'marketing');
    $id = int_('id'); $wk = max(0, min(100000, round((float)($IN['wk'] ?? 0), 2)));
    if (str('kind') === 'course') { $c = one('SELECT name FROM courses WHERE id = ?', [$id]); if (!$c) fail('Course not found.', 404);
        q('UPDATE courses SET price_week = ? WHERE id = ?', [$wk, $id]); logit('price', "course {$c['name']} = $wk/week"); out(['ok' => true]); }
    $r = one('SELECT campus, name, building FROM room_types WHERE id = ?', [$id]); if (!$r) fail('Room type not found.', 404);
    if ($m['role'] === 'director' && $r['campus'] !== $m['campus']) fail("You set room prices for {$m['campus']} Campus only.", 403);
    q('UPDATE room_types SET price_week = ? WHERE id = ?', [$wk, $id]); logit('price', "{$r['campus']} " . ($r['building'] ? "{$r['building']} · " : '') . "{$r['name']} = $wk/week"); out(['ok' => true]);

case 'setup_remove':
    $m = need('super', 'sales', 'director', 'marketing');
    $id = int_('id');
    if ($m['role'] !== 'super') {
        if (str('kind') !== 'room') fail('Your account cannot do this.', 403);
        $x = one('SELECT campus FROM room_types WHERE id = ?', [$id]); if (!$x) fail('Room type not found.', 404);
        if ($m['role'] === 'director' && $x['campus'] !== $m['campus']) fail("You set up rooms for {$m['campus']} Campus only.", 403);
    }
    if (str('kind') === 'course') {
        if (val('SELECT COUNT(*) FROM students WHERE course_id = ?', [$id]) || val('SELECT COUNT(*) FROM quotes WHERE course_id = ?', [$id])) fail('This course is used by students or quotes – switch it Off instead.');
        q('DELETE FROM courses WHERE id = ?', [$id]); logit('setup', "course #$id removed"); out(['msg' => 'Course removed']);
    }
    ensure_schema();
    if (val('SELECT COUNT(*) FROM students WHERE room_type_id = ?', [$id]) || val('SELECT COUNT(*) FROM quotes WHERE room_type_id = ?', [$id]) || val('SELECT COUNT(*) FROM holds WHERE room_type_id = ?', [$id])) fail('This room type is used by students, quotes or holds – switch it Off instead.');
    q('DELETE FROM room_types WHERE id = ?', [$id]); logit('setup', "room type #$id removed"); out(['msg' => 'Room type removed']);

case 'setup_setting':
    $m = need('super', 'sales', 'president', 'vp', 'director', 'marketing');
    $k = str('k');
    if ($m['role'] !== 'super' && $k !== 'reg_fee') fail('Your account cannot do this.', 403);
    if ($k === 'reg_fee') setting_set('reg_fee', max(0, (float)($IN['v'] ?? 0)));
    elseif ($k === 'bank') setting_set('bank', mb_substr((string)($IN['v'] ?? ''), 0, 1000));
    elseif ($k === 'mix_rules') { $v = array_values(array_intersect(CAMPUSES, (array)($IN['v'] ?? []))); setting_set('mix_rules', json_encode($v)); logit('setup', 'one nationality per room: ' . ($v ? implode(', ', $v) : 'off')); }
    elseif ($k === 'age_rules') { $v = []; foreach (CAMPUSES as $c) { $x = $IN['v'][$c] ?? null; if (!is_array($x)) continue; $lo = max(0, min(99, (int)($x[0] ?? 0))); $hi = max(0, min(99, (int)($x[1] ?? 0)));
        if ($lo && $hi && $lo > $hi) fail("$c: the lowest age is higher than the highest age."); if ($lo || $hi) $v[$c] = [$lo, $hi]; }
        setting_set('age_rules', json_encode($v)); logit('setup', 'age limits: ' . ($v ? implode(', ', array_map(fn($c, $r) => "$c {$r[0]}–{$r[1]}", array_keys($v), $v)) : 'none')); }
    else fail('Unknown setting.');
    out([]);

/* testing: give every room type rooms and a sample price (only where they are still 0) */
case 'setup_sample':
    need('super');
    $price = ['Master Single' => 300, 'Regular Single' => 250, 'Studio Single' => 300, 'Semi Single' => 260, 'Semi-Master Single' => 280, 'Twin' => 200, 'Studio Twin' => 240, 'Triple' => 180, 'Quad' => 160, 'Studio Quad' => 180, 'Quad Room' => 170];
    $n = 0;
    foreach (all('SELECT * FROM room_types') as $r) {
        $rooms = (int)$r['rooms'] ?: 10;
        $wk = (float)$r['price_week'] ?: ($price[$r['name']] ?? 200);
        q('UPDATE room_types SET rooms = ?, price_week = ?, active = 1 WHERE id = ?', [$rooms, $wk, $r['id']]); $n++;
    }
    foreach (all('SELECT id, price_week FROM courses') as $c) if (!(float)$c['price_week']) q('UPDATE courses SET price_week = 300 WHERE id = ?', [$c['id']]);
    logit('setup', 'sample rooms & prices filled');
    out(['msg' => "Done: $n room types now have rooms and prices. You can change any number below."]);

case 'demo_fill':   // testing: agencies, students, invoices, quotes, holds, test accounts and prices
    $m = need('super');
    $r = demo_fill((int)$m['id']);
    logit('demo', 'demo data added');
    out(['msg' => "Demo data added: {$r['agencies']} agencies, {$r['students']} students, {$r['invoices']} invoices, {$r['quotes']} quotations, {$r['holds']} room holds, {$r['users']} test accounts.", 'pass' => DEMO_PASS]);

case 'demo_clear':
    need('super');
    $n = demo_clear();
    logit('demo', 'demo data removed');
    out(['msg' => $n ? 'Demo data removed. Your own data and the prices stay.' : 'There is no demo data.']);

case 'setup_save':
    need('super');
    db()->beginTransaction();
    foreach ((array)($IN['courses'] ?? []) as $i => $c) {
        $name = mb_substr(trim((string)($c['name'] ?? '')), 0, 120); $wk = max(0, (float)($c['wk'] ?? 0)); $on = !empty($c['active']) ? 1 : 0;
        if (!empty($c['id'])) q('UPDATE courses SET name = ?, price_week = ?, active = ?, sort = ? WHERE id = ?', [$name ?: 'Course', $wk, $on, $i, (int)$c['id']]);
        elseif ($name !== '') q('INSERT INTO courses (name, price_week, active, sort) VALUES (?,?,?,?)', [$name, $wk, $on, $i]);
    }
    foreach ((array)($IN['rooms'] ?? []) as $i => $r) {
        $camp = in_array($r['campus'] ?? '', CAMPUSES, true) ? $r['campus'] : 'EOP';
        $name = mb_substr(trim((string)($r['name'] ?? '')), 0, 80); $bld = mb_substr(trim((string)($r['building'] ?? '')), 0, 80);
        $wk = max(0, (float)($r['wk'] ?? 0)); $cap = max(1, min(12, (int)($r['cap'] ?? 1))); $n = max(0, (int)($r['rooms'] ?? 0)); $on = !empty($r['active']) ? 1 : 0;
        if (!empty($r['id'])) q('UPDATE room_types SET campus = ?, building = ?, name = ?, cap = ?, price_week = ?, rooms = ?, active = ?, sort = ? WHERE id = ?', [$camp, $bld, $name ?: 'Room', $cap, $wk, $n, $on, $i, (int)$r['id']]);
        elseif ($name !== '') q('INSERT INTO room_types (campus, building, name, cap, price_week, rooms, active, sort) VALUES (?,?,?,?,?,?,?,?)', [$camp, $bld, $name, $cap, $wk, $n, $on, $i]);
    }
    setting_set('reg_fee', max(0, (float)($IN['fee'] ?? 0)));
    setting_set('bank', mb_substr((string)($IN['bank'] ?? ''), 0, 1000));
    db()->commit();
    logit('setup', 'prices / rooms saved');
    out(['msg' => 'Saved. Quotes, room availability and new invoices use these now.']);

/* ---------------- users & roles (Super Admin) ---------------- */
case 'users':
    need('super');
    ensure_schema();
    out(['list' => all('SELECT u.id, u.name, u.username, CASE WHEN u.email LIKE \'%@users.beciportal\' THEN \'\' ELSE u.email END AS email, u.role, u.campus, u.country, u.pages, u.photo, u.educare_id, u.active, u.must_change, u.last_login, a.name AS agency FROM users u LEFT JOIN agencies a ON a.id = u.agency_id ORDER BY CASE u.role WHEN \'super\' THEN 0 WHEN \'president\' THEN 1 WHEN \'vp\' THEN 1 WHEN \'sales\' THEN 1 WHEN \'director\' THEN 2 WHEN \'marketing\' THEN 3 WHEN \'agent\' THEN 4 ELSE 5 END, a.name, u.name'),
         'agencies' => all("SELECT id, name FROM agencies WHERE status = 'approved' ORDER BY name"), 'rolePages' => array_combine(array_keys(ROLE_PAGES), array_map('role_pages', array_keys(ROLE_PAGES))), 'roleCan' => ROLE_CAN, 'roleDefault' => ROLE_PAGES, 'pageNames' => PAGES, 'countries' => array_column(all("SELECT DISTINCT country FROM agencies WHERE country <> '' ORDER BY country"), 'country')]);

case 'user_add':
    $m = need('super');
    ensure_schema();
    $un = clean_username(str('username')); $role = str('role'); $email = login_email(str('email'), $un);
    if (str('name') === '' || !isset(ROLES[$role])) fail('Write the name and choose the role.');
    if (!valid_username($un)) fail('Choose a username: 3–40 letters or numbers (dot, dash and underscore are OK, no spaces).');
    if (one('SELECT id FROM users WHERE username = ?', [$un])) fail('This username is taken.');
    if (one('SELECT id FROM users WHERE email = ?', [$email])) fail('This email already has an account.');
    $aid = $role === 'agent' ? int_('agency') : null;
    if ($role === 'agent' && !one('SELECT id FROM agencies WHERE id = ?', [$aid])) fail('Choose the agency for this agent.');
    $camp = $role === 'director' ? str('campus') : null;
    if ($role === 'director' && !in_array($camp, CAMPUSES, true)) fail('Choose the campus for this Campus Director.');
    $ctry = $role === 'sales' ? (clean_countries(str('country', 300)) ?: null) : null;
    $eid = $role === 'student' ? str('educare_id', 60) : null;
    if ($role === 'student' && $eid === '') fail('Write the student ID from EduCare (e.g. SB12-19166-26).');
    $tmp = substr(str_replace(['+', '/', '='], '', base64_encode(random_bytes(9))), 0, 10);
    q('INSERT INTO users (name, username, email, role, agency_id, campus, country, educare_id, hash, must_change, created_at) VALUES (?,?,?,?,?,?,?,?,?,1,?)', [str('name', 120), $un, $email, $role, $aid, $camp, $ctry, $eid, password_hash($tmp, PASSWORD_DEFAULT), now()]);
    logit('user_add', "$un ($role)");
    out(['temp' => $tmp, 'username' => $un]);

case 'user_reset':
    $m = need('super');
    $u = one('SELECT * FROM users WHERE id = ?', [int_('id')]); if (!$u) fail('Not found.', 404);
    $tmp = substr(str_replace(['+', '/', '='], '', base64_encode(random_bytes(9))), 0, 10);
    q('UPDATE users SET hash = ?, must_change = 1, v = v + 1 WHERE id = ?', [password_hash($tmp, PASSWORD_DEFAULT), $u['id']]);
    logit('user_reset', $u['email']);
    out(['temp' => $tmp, 'username' => $u['username'] ?? '']);

case 'user_toggle':
    $m = need('super');
    $u = one('SELECT * FROM users WHERE id = ?', [int_('id')]); if (!$u) fail('Not found.', 404);
    if ((int)$u['id'] === (int)$m['id']) fail('You cannot turn off your own account.');
    if ($u['role'] === 'super' && (int)$u['active'] && (int)val("SELECT COUNT(*) FROM users WHERE role = 'super' AND active = 1") < 2) fail('At least one Super Admin must stay on.');
    q('UPDATE users SET active = ?, v = v + 1 WHERE id = ?', [(int)$u['active'] ? 0 : 1, $u['id']]);
    logit('user_toggle', $u['email']);
    out(['msg' => $u['name'] . ((int)$u['active'] ? ' turned off' : ' turned on')]);

case 'user_country':   // which countries a Sales manager looks after
    need('super');
    $u = one("SELECT * FROM users WHERE id = ? AND role = 'sales'", [int_('id')]); if (!$u) fail('Not found.', 404);
    $c = clean_countries(str('country', 300));
    q('UPDATE users SET country = ? WHERE id = ?', [$c ?: null, $u['id']]);
    logit('user_country', ($u['username'] ?? $u['email']) . ': ' . ($c ?: 'all countries'));
    out(['msg' => $u['name'] . ($c ? ' · ' . $c : ' · all countries'), 'country' => $c]);

case 'role_pages':   // switch a page on or off for every account of a role
    need('super');
    $role = str('role'); if (!isset(ROLE_CAN[$role])) fail('This role always has its full set of pages.');
    $set = json_decode((string)setting('role_pages', ''), true); if (!is_array($set)) $set = [];
    if (!empty($IN['reset'])) unset($set[$role]);
    else $set[$role] = array_values(array_intersect(ROLE_CAN[$role], array_map('strval', (array)($IN['pages'] ?? []))));
    setting_set('role_pages', json_encode($set));
    logit('role_pages', ROLES[$role] . ': ' . (isset($set[$role]) ? (implode(', ', $set[$role]) ?: 'nothing') : 'default'));
    out(['msg' => 'Saved for every ' . ROLES[$role] . ' account', 'pages' => $set[$role] ?? ROLE_PAGES[$role]]);

case 'user_pages':   // which pages one account can open ('' = everything its role has)
    need('super');
    $u = one('SELECT * FROM users WHERE id = ?', [int_('id')]); if (!$u) fail('Not found.', 404);
    if (in_array($u['role'], ['super', 'student'], true)) fail('Super Admin and student accounts always have their full set of pages.');
    $all = role_pages($u['role']);
    $want = array_values(array_intersect($all, array_map('strval', (array)($IN['pages'] ?? []))));
    $val = empty($IN['reset']) && count($want) !== count($all) ? implode(',', $want) : null;
    q('UPDATE users SET pages = ?, v = v WHERE id = ?', [$val, $u['id']]);
    logit('user_pages', ($u['username'] ?? $u['email']) . ': ' . ($val ?? 'role default'));
    out(['msg' => $u['name'] . ($val === null ? ' · all ' . ROLES[$u['role']] . ' pages' : ' · ' . count($want) . ' of ' . count($all) . ' pages')]);

case 'user_delete':   // remove an account for good (their students, quotes and invoices stay)
    $m = need('super');
    $u = one('SELECT * FROM users WHERE id = ?', [int_('id')]); if (!$u) fail('Not found.', 404);
    if ((int)$u['id'] === (int)$m['id']) fail('You cannot delete your own account.');
    if ($u['role'] === 'super' && (int)val("SELECT COUNT(*) FROM users WHERE role = 'super' AND active = 1 AND id <> ?", [$u['id']]) < 1) fail('At least one Super Admin must stay.');
    @unlink(photo_path((int)$u['id']));
    q('DELETE FROM users WHERE id = ?', [$u['id']]);
    logit('user_delete', ($u['username'] ?? $u['email']) . ' (' . $u['role'] . ')');
    out(['msg' => $u['name'] . ' deleted']);

/* ---------------- logs (Super Admin only) ---------------- */
case 'logs':
case 'logs_csv':
    $m = need('super');
    if ($m['role'] !== 'super') fail('Only the Super Admin can see the logs.', 403);
    $G = [ 'signin' => ['login', 'logout'], 'security' => ['login_failed', 'login_locked', 'password', 'sessions_end', 'username', 'user_reset', 'user_toggle'],
           'students' => ['register', 'register_edit', 'approve', 'reject'], 'money' => ['paid', 'unpaid', 'quote_save', 'quote_mail'],
           'rooms' => ['hold', 'hold_release'], 'accounts' => ['user_add', 'user_reset', 'user_toggle', 'user_delete', 'user_pages', 'user_country', 'photo', 'profile'],
           'agencies' => ['agency_approved', 'agency_rejected', 'agency_off', 'agency_save', 'import', 'educare'], 'setup' => ['setup', 'price', 'demo'] ];
    $IN = $a === 'logs_csv' ? $_GET : $IN;
    $w = '1=1'; $p = [];
    if (isset($G[$g = (string)($IN['group'] ?? '')])) { $w .= ' AND l.what IN (' . implode(',', array_fill(0, count($G[$g]), '?')) . ')'; array_push($p, ...$G[$g]); }
    $since = ['today' => date('Y-m-d 00:00:00'), '7d' => date('Y-m-d H:i:s', strtotime('-7 days')), '30d' => date('Y-m-d H:i:s', strtotime('-30 days'))][(string)($IN['when'] ?? '')] ?? null;
    if ($since) { $w .= ' AND l.created_at >= ?'; $p[] = $since; }
    if (($ipq = trim((string)($IN['ip'] ?? ''))) !== '') { $w .= ' AND l.ip = ?'; $p[] = mb_substr($ipq, 0, 64); }
    if (($uid = (int)($IN['user'] ?? 0))) { $w .= ' AND l.user_id = ?'; $p[] = $uid; }
    if (($q = trim((string)($IN['q'] ?? ''))) !== '') { $w .= ' AND (l.detail LIKE ? OR l.what LIKE ? OR l.ip LIKE ? OR u.name LIKE ? OR l.name LIKE ? OR u.username LIKE ?)'; array_push($p, ...array_fill(0, 6, '%' . mb_substr($q, 0, 80) . '%')); }
    $from = "FROM activity l LEFT JOIN users u ON u.id = l.user_id WHERE $w";
    $cols = 'l.id, l.user_id, l.what, l.detail, l.ip, l.ua, l.created_at, COALESCE(u.name, l.name) AS name, u.username, u.role, u.photo';
    if ($a === 'logs_csv') {
        header('Content-Type: text/csv; charset=utf-8'); header('Content-Disposition: attachment; filename="beci-logs-' . date('Y-m-d') . '.csv"'); header('Cache-Control: no-store');
        $o = fopen('php://output', 'w'); fwrite($o, "\xEF\xBB\xBF"); fputcsv($o, ['Time', 'Name', 'Username', 'Role', 'Action', 'Details', 'IP address', 'Device']);
        foreach (all("SELECT $cols $from ORDER BY l.id DESC LIMIT 50000", $p) as $r) fputcsv($o, [$r['created_at'], $r['name'] ?? '', $r['username'] ?? '', $r['role'] ? (ROLES[$r['role']] ?? $r['role']) : '', $r['what'], $r['detail'], $r['ip'] ?? '', $r['ua'] ?? '']);
        logit('logs_export', 'downloaded logs as CSV'); exit;
    }
    $lim = max(1, min(200, int_('limit') ?: 100)); $off = max(0, int_('offset'));
    $total = (int)val("SELECT COUNT(*) $from", $p);
    $list = all("SELECT $cols $from ORDER BY l.id DESC LIMIT $lim OFFSET $off", $p);
    foreach ($list as &$r) $r['photo'] = $r['photo'] ? photo_url(['id' => $r['user_id'], 'photo' => $r['photo']]) : '';
    unset($r);
    $day = date('Y-m-d 00:00:00');
    $today = one("SELECT COUNT(*) AS n, SUM(CASE WHEN what = 'login' THEN 1 ELSE 0 END) AS logins, SUM(CASE WHEN what IN ('login_failed','login_locked') THEN 1 ELSE 0 END) AS failed, COUNT(DISTINCT ip) AS ips FROM activity WHERE created_at >= ?", [$day]);
    out(['list' => $list, 'total' => $total, 'more' => $off + count($list) < $total, 'next' => $off + count($list), 'today' => array_map('intval', $today ?: []),
         'users' => $off ? [] : all('SELECT id, name, username FROM users ORDER BY name')]);

case 'activity':
    need('super');
    out(['list' => all('SELECT l.*, u.name FROM activity l LEFT JOIN users u ON u.id = l.user_id ORDER BY l.id DESC LIMIT 200')]);

default:
    fail('Unknown action.', 404);
}
