<?php
/* Mabi – the portal helper.
   1. Answers common questions for free, straight from live portal data (beds, prices, approvals, arrivals, invoices).
   2. With a Smart Mabi key (Super Admin › Rooms & Prices › Smart Mabi) he also answers free questions –
      only from the facts below, never invented. Agents only ever get their own agency's data.
   The key is stored in uploads/ai.json on the server (never in GitHub).
   He answers in the person's language (lib/mabi_lang.php). */
require_once __DIR__ . '/mabi_lang.php';

function mabi_cfg(): array {
    $f = UPLOADS . '/ai.json';
    $c = is_file($f) ? json_decode((string)file_get_contents($f), true) : null;
    return is_array($c) ? $c + ['provider' => 'groq', 'key' => '', 'model' => '', 'team_day' => 300, 'user_day' => 40] : ['provider' => 'groq', 'key' => '', 'model' => '', 'team_day' => 300, 'user_day' => 40];
}
function mabi_cfg_save(array $c): void {
    $f = UPLOADS . '/ai.json';
    file_put_contents($f, json_encode($c, JSON_PRETTY_PRINT), LOCK_EX); @chmod($f, 0600);
}
function mabi_model(array $c): string {
    if ($c['model'] !== '') return $c['model'];
    return $c['provider'] === 'claude' ? 'claude-haiku-5-5' : 'openai/gpt-oss-120b';
}

/* next Monday (or this Monday if today is Monday) */
function mabi_monday(string $d = ''): string { $t = strtotime($d ?: today()); $n = (int)date('N', $t); return date('Y-m-d', $n === 1 ? $t : strtotime('next monday', $t)); }

/* a date written in the question: "2027-01-11", "jan 11", "11 jan", "next week", "next month" */
function mabi_date(string $q): ?string {
    if (preg_match('/\b(20\d\d)-(\d\d)-(\d\d)\b/', $q, $m)) return "$m[1]-$m[2]-$m[3]";
    $mo = 'jan|feb|mar|apr|may|jun|jul|aug|sep|oct|nov|dec';
    if (preg_match("/\\b($mo)[a-z]*\\.?\\s+(\\d{1,2})\\b/", $q, $m) || preg_match("/\\b(\\d{1,2})\\s+($mo)[a-z]*\\b/", $q, $x) && ($m = [0, $x[2], $x[1]])) {
        $t = strtotime("$m[1] $m[2] " . date('Y')); if ($t < strtotime(today())) $t = strtotime("$m[1] $m[2] " . (date('Y') + 1)); return date('Y-m-d', $t);
    }
    /* 1월 11일 · 1月11日 · 11/1 (vi) · 1-р сарын 11 */
    if (preg_match('/(\d{1,2})\s*(?:월|月|-р сарын)\s*(\d{1,2})/u', $q, $m) || (mb_lang() === 'vi' && preg_match('/\b(\d{1,2})\/(\d{1,2})\b/', $q, $x) && ($m = [0, $x[2], $x[1]]))) {
        $mm = (int)$m[1]; $dd = (int)$m[2]; if ($mm >= 1 && $mm <= 12 && $dd >= 1 && $dd <= 31) { $y = (int)date('Y'); $d = sprintf('%04d-%02d-%02d', $y, $mm, $dd); if ($d < today()) $d = sprintf('%04d-%02d-%02d', $y + 1, $mm, $dd); return $d; }
    }
    if (preg_match('/다음\s*달|来月|下個月|下个月|tháng sau|tháng tới|ирэх сар/u', $q)) return date('Y-m-01', strtotime('first day of next month'));
    if (preg_match('/다음\s*주|来週|下週|下周|tuần sau|tuần tới|ирэх долоо/u', $q)) return date('Y-m-d', strtotime('next monday'));
    if (str_contains($q, 'next month')) return date('Y-m-01', strtotime('first day of next month'));
    if (str_contains($q, 'next week')) return date('Y-m-d', strtotime('next monday'));
    return null;
}
function mabi_campus(string $q): ?string { foreach (CAMPUSES as $c) if (preg_match('/\b' . strtolower($c) . '\b/', $q)) return $c;
    foreach (['Sparta' => '스파르타|スパルタ|斯巴達|斯巴达|спарта', 'City' => '시티|シティ|城市|сити', 'EOP' => '이오피'] as $c => $re) if (in_array($c, CAMPUSES, true) && preg_match("/$re/iu", $q)) return $c; return null; }
function mabi_weeks(string $q): ?int { return preg_match('/\b(\d{1,2})\s*(w|wk|wks|week|weeks)\b/', $q, $m) || preg_match('/(\d{1,2})\s*(주|週|周|tuần|долоо|д\/х|7 хоног)/u', $q, $m) ? max(1, min(52, (int)$m[1])) : null; }

/* the facts Mabi may use – limited to what this account may see */
function mabi_facts(array $m): array {
    $ag = $m['role'] === 'agent'; $w = $ag ? 's.agency_id = ' . (int)$m['agency_id'] : '1=1'; $wi = $ag ? 'i.agency_id = ' . (int)$m['agency_id'] : '1=1';
    $mon = mabi_monday();
    $f = ['today' => today(), 'you' => ['name' => $m['name'], 'role' => ROLES[$m['role']] ?? $m['role'], 'agency' => $ag ? ($m['agency_name'] ?? '') : null, 'campus' => $m['campus'] ?? null],
          'pages' => my_pages($m),
          'rules' => ['Sparta Campus ages ' . json_encode(age_rules()), 'One nationality per room at: ' . implode(', ', mix_campuses()), 'Rooms can be male-only or female-only; a shared room never mixes male and female at the same time',
                      'Courses start on Mondays; a stay ends on the Saturday', 'Registration fee is charged once per student, also for study plans over more campuses', 'BECI approves every registration; an invoice is made when it is approved'],
          'registration_fee' => (float)setting('reg_fee', '100'),
          'courses' => array_map(fn($c) => ['course' => $c['name'], 'usd_per_week' => (float)$c['price_week']], all('SELECT name, price_week FROM courses WHERE active = 1 ORDER BY sort, id'))];
    $rooms = all('SELECT id, campus, building, name, cap, rooms, price_week FROM room_types WHERE active = 1 ORDER BY campus, sort, id');
    $f['rooms'] = []; $f['free_beds_4_weeks_from'] = [];
    $starts = [$mon, date('Y-m-d', strtotime("$mon +7 days")), date('Y-m-d', strtotime("$mon +14 days")), date('Y-m-d', strtotime("$mon +28 days"))];
    foreach ($rooms as $r) {
        $label = $r['campus'] . ' · ' . ($r['campus'] === 'EOP' && $r['building'] ? str_replace('EOP ', '', $r['building']) . ' · ' : '') . $r['name'];
        $f['rooms'][] = ['room' => $label, 'beds_per_room' => (int)$r['cap'], 'rooms' => (int)$r['rooms'], 'usd_per_week' => (float)$r['price_week']];
        foreach ($starts as $s) $f['free_beds_4_weeks_from'][$s][$label] = free_beds($r['campus'], (int)$r['id'], $s, 4);
    }
    $f['students'] = ['waiting_for_approval' => (int)val("SELECT COUNT(*) FROM students s WHERE $w AND s.status = 'pending'"),
                      'confirmed' => (int)val("SELECT COUNT(*) FROM students s WHERE $w AND s.status = 'confirmed'"),
                      'arriving_next_14_days' => all("SELECT s.name, s.nationality, s.campus, s.start_date, s.weeks FROM students s WHERE $w AND s.status = 'confirmed' AND s.start_date BETWEEN ? AND ? ORDER BY s.start_date LIMIT 15", [today(), date('Y-m-d', strtotime('+14 days'))]),
                      'staying_now' => (int)val("SELECT COUNT(*) FROM students s WHERE $w AND s.status = 'confirmed' AND s.start_date <= ? AND s.end_date >= ?", [today(), today()])];
    $f['invoices'] = ['unpaid' => (int)val("SELECT COUNT(*) FROM invoices i WHERE $wi AND i.status <> 'paid'"), 'unpaid_usd' => (float)val("SELECT COALESCE(SUM(total),0) FROM invoices i WHERE $wi AND i.status <> 'paid'")];
    if (!$ag) $f['agencies_waiting'] = (int)val("SELECT COUNT(*) FROM agencies WHERE status = 'pending'");
    return $f;
}

/* Mabi's greeting: what this account is and what needs it today */
function mabi_today(array $m): array {
    $ag = $m['role'] === 'agent'; $w = $ag ? 's.agency_id = ' . (int)$m['agency_id'] : '1=1'; $wi = $ag ? 'i.agency_id = ' . (int)$m['agency_id'] : '1=1'; $pg = my_pages($m); $L = [];
    $pend = (int)val("SELECT COUNT(*) FROM students s WHERE $w AND s.status = 'pending'");
    $arr = (int)val("SELECT COUNT(*) FROM students s WHERE $w AND s.status = 'confirmed' AND s.start_date BETWEEN ? AND ?", [today(), date('Y-m-d', strtotime('+14 days'))]);
    $over = (int)val("SELECT COUNT(*) FROM invoices i WHERE $wi AND i.status <> 'paid' AND i.due_date < ?", [today()]);
    $unp = (int)val("SELECT COUNT(*) FROM invoices i WHERE $wi AND i.status <> 'paid'");
    if ($ag) {
        if ($pend) $L[] = ["$pend of your registration" . ($pend === 1 ? ' is' : 's are') . ' waiting for BECI', 'students'];
        if ($arr) $L[] = ["$arr of your students arrive in the next 14 days", 'students'];
        if ($over) $L[] = ["$over invoice" . ($over === 1 ? ' is' : 's are') . ' past the due date', 'invoices']; elseif ($unp) $L[] = ["$unp invoice" . ($unp === 1 ? '' : 's') . ' not paid yet', 'invoices'];
    } else {
        if ($pend && in_array('approvals', $pg, true)) $L[] = ["$pend registration" . ($pend === 1 ? '' : 's') . ' to review', 'approvals'];
        $agw = (int)val("SELECT COUNT(*) FROM agencies WHERE status = 'pending'"); if ($agw && in_array('approvals', $pg, true)) $L[] = ["$agw new agenc" . ($agw === 1 ? 'y' : 'ies') . ' waiting', 'approvals'];
        if ($arr && in_array('students', $pg, true)) $L[] = ["$arr student" . ($arr === 1 ? '' : 's') . ' arriving in the next 14 days', 'students'];
        if ($over && in_array('invoices', $pg, true)) $L[] = ["$over invoice" . ($over === 1 ? '' : 's') . ' past the due date', 'invoices'];
        $h = (int)val("SELECT COUNT(*) FROM holds WHERE status = 'active' AND expires_at > ?", [now()]); if ($h && in_array('rooms', $pg, true)) $L[] = ["$h room hold" . ($h === 1 ? '' : 's') . ' open (24 h)', 'rooms'];
    }
    return ['role' => ($ag ? 'Agent · ' . ($m['agency_name'] ?? '') : (ROLES[$m['role']] ?? $m['role']) . ($m['role'] === 'director' && $m['campus'] ? ' · ' . $m['campus'] : '')), 'today' => $L];
}

/* free answers for the questions people ask most */
function mabi_builtin(string $q, array $m): ?array {
    $q = mb_strtolower($q); $ag = $m['role'] === 'agent'; $w = $ag ? 's.agency_id = ' . (int)$m['agency_id'] : '1=1';
    $camp = mabi_campus($q); $when = mabi_date($q); $wk = mabi_weeks($q) ?? 4;
    /* beds */
    if ((preg_match('/\b(bed|beds|room|rooms|vacan\w*|availab\w*|free|open)\b/', $q) || mb_has('beds', $q)) && !preg_match('/\b(price|cost|how much|fee)\b/', $q) && !mb_has('price', $q)) {
        $st = mabi_monday($when ?: ''); $rows = [];
        foreach (all('SELECT id, campus, building, name FROM room_types WHERE active = 1' . ($camp ? ' AND campus = ?' : '') . ' ORDER BY campus, sort, id', $camp ? [$camp] : []) as $r)
            $rows[] = [$r['campus'], ($r['campus'] === 'EOP' && $r['building'] ? str_replace('EOP ', '', $r['building']) . ' · ' : '') . $r['name'], free_beds($r['campus'], (int)$r['id'], $st, $wk)];
        if (!$rows) return null;
        $tot = array_sum(array_column($rows, 2));
        $where = $camp ? mt('campus', ['c' => $camp], "$camp Campus") : mt('allc', [], 'All campuses');
        return ['text' => mt('beds', ['where' => $where, 'n' => $tot, 'w' => $wk, 'd' => mb_date($st)], $where . ": $tot free bed" . ($tot === 1 ? '' : 's') . ' for ' . $wk . ' weeks from ' . date('M j, Y', strtotime($st)) . '.'),
                'table' => ['head' => [mt('h_campus', [], 'Campus'), mt('h_room', [], 'Room type'), mt('h_free', [], 'Free beds')], 'rows' => $rows], 'go' => ['rooms', mt('go_rooms', [], 'Open Room Check')]];
    }
    /* prices: with a number of weeks, the real totals (course + room + fee) for each room type */
    if ((preg_match('/\b(price|prices|cost|how much|fee|fees|tuition|total)\b/', $q) || mb_has('price', $q) || mb_has('total', $q)) && mabi_weeks($q)) {
        $cs = all('SELECT id, name FROM courses WHERE active = 1 ORDER BY sort, id'); if (!$cs) return null; $co = $cs[0];
        foreach ($cs as $c) if (str_contains($q, mb_strtolower($c['name']))) { $co = $c; break; }
        $rows = [];
        foreach (all('SELECT id, campus, building, name FROM room_types WHERE active = 1' . ($camp ? ' AND campus = ?' : '') . ' ORDER BY campus, sort, id', $camp ? [$camp] : []) as $r) {
            $pr = price((int)$co['id'], (int)$r['id'], $wk); $rows[] = [$r['campus'], ($r['campus'] === 'EOP' && $r['building'] ? str_replace('EOP ', '', $r['building']) . ' · ' : '') . $r['name'], '$' . number_format($pr['per'])]; }
        return ['text' => mt('tot', ['course' => $co['name'], 'w' => $wk, 'at' => $camp ? mt('tot_at', ['c' => $camp], '') : '', 'ex' => $cs[1]['name'] ?? $co['name']], "$wk weeks of {$co['name']}" . ($camp ? " at $camp Campus" : '') . ', per student, with the registration fee. Other courses: say the course name, e.g. "' . ($cs[1]['name'] ?? $co['name']) . ' 8 weeks".'),
                'table' => ['head' => [mt('h_campus', [], 'Campus'), mt('h_room', [], 'Room type'), mt('h_total', [], 'Total')], 'rows' => $rows], 'go' => ['quote', mt('go_quote', [], 'Make a quotation')]];
    }
    /* prices */
    if (preg_match('/\b(price|prices|cost|how much|fee|fees|tuition)\b/', $q) || mb_has('price', $q)) {
        $rows = []; foreach (all('SELECT name, price_week FROM courses WHERE active = 1 ORDER BY sort, id') as $c) $rows[] = [mt('course', [], 'Course'), $c['name'], '$' . number_format((float)$c['price_week']) . mt('week', [], '/week')];
        foreach (all('SELECT campus, building, name, price_week FROM room_types WHERE active = 1' . ($camp ? ' AND campus = ?' : '') . ' ORDER BY campus, sort, id', $camp ? [$camp] : []) as $r)
            $rows[] = [$r['campus'], ($r['campus'] === 'EOP' && $r['building'] ? str_replace('EOP ', '', $r['building']) . ' · ' : '') . $r['name'], '$' . number_format((float)$r['price_week']) . mt('week', [], '/week')];
        $fee = number_format((float)setting('reg_fee', '100'));
        return ['text' => mt('prices', ['fee' => $fee], 'Prices per student per week. The registration fee is $' . $fee . ', once per student. For an exact total with dates, use Quotation.'),
                'table' => ['head' => ['', mt('h_what', [], 'What'), mt('h_price', [], 'Price')], 'rows' => $rows], 'go' => ['quote', mt('go_quote', [], 'Make a quotation')]];
    }
    /* waiting for approval */
    if (preg_match('/\b(pending|approv\w*|waiting|review)\b/', $q) || mb_has('pend', $q)) {
        $n = (int)val("SELECT COUNT(*) FROM students s WHERE $w AND s.status = 'pending'");
        $L = all("SELECT s.name, s.campus, s.start_date FROM students s WHERE $w AND s.status = 'pending' ORDER BY s.created_at LIMIT 8");
        $a = $ag ? 0 : (int)val("SELECT COUNT(*) FROM agencies WHERE status = 'pending'");
        return ['text' => mt('pend', ['n' => $n, 'ag' => $a ? mt('pend_ag', ['a' => $a], '') : ''], "$n registration" . ($n === 1 ? '' : 's') . ' waiting for BECI' . ($a ? " · $a new agenc" . ($a === 1 ? 'y' : 'ies') . ' waiting' : '') . '.'),
                'table' => $L ? ['head' => [mt('h_student', [], 'Student'), mt('h_campus', [], 'Campus'), mt('h_starts', [], 'Starts')], 'rows' => array_map(fn($x) => [$x['name'], $x['campus'], mb_date($x['start_date'], false)], $L)] : null,
                'go' => in_array('approvals', my_pages($m), true) ? ['approvals', mt('go_appr', [], 'Open Approvals')] : ['students', mt('go_stud', [], 'Open Students')]];
    }
    /* arrivals */
    if (preg_match('/\b(arriv\w*|coming|check.?in|starting|start)\b/', $q) || mb_has('arr', $q)) {
        $to = date('Y-m-d', strtotime(str_contains($q, 'month') || mb_has('month', $q) ? '+30 days' : '+14 days'));
        $L = all("SELECT s.name, s.nationality, s.campus, s.start_date, s.weeks FROM students s WHERE $w AND s.status = 'confirmed' AND s.start_date BETWEEN ? AND ?" . ($camp ? ' AND s.campus = ?' : '') . ' ORDER BY s.start_date LIMIT 30', array_merge([today(), $to], $camp ? [$camp] : []));
        return ['text' => mt('arr', ['n' => count($L), 'at' => $camp ? mt('arr_at', ['c' => $camp], '') : '', 'd' => mb_date($to, false)], count($L) . ' confirmed student' . (count($L) === 1 ? '' : 's') . ' arriving' . ($camp ? " at $camp" : '') . ' until ' . date('M j', strtotime($to)) . '.'),
                'table' => $L ? ['head' => [mt('h_student', [], 'Student'), mt('h_from', [], 'From'), mt('h_campus', [], 'Campus'), mt('h_starts', [], 'Starts')], 'rows' => array_map(fn($x) => [$x['name'], $x['nationality'], $x['campus'], mb_date($x['start_date'], false) . ' · ' . mt('wk', ['n' => $x['weeks']], $x['weeks'] . 'w')], $L)] : null, 'go' => ['students', mt('go_stud', [], 'Open Students')]];
    }
    /* invoices */
    if (preg_match('/\b(invoice\w*|unpaid|payment\w*|paid|owe)\b/', $q) || mb_has('inv', $q)) {
        $wi = $ag ? 'i.agency_id = ' . (int)$m['agency_id'] : '1=1';
        $n = (int)val("SELECT COUNT(*) FROM invoices i WHERE $wi AND i.status <> 'paid'"); $sum = (float)val("SELECT COALESCE(SUM(total),0) FROM invoices i WHERE $wi AND i.status <> 'paid'");
        $over = (int)val("SELECT COUNT(*) FROM invoices i WHERE $wi AND i.status <> 'paid' AND i.due_date < ?", [today()]);
        return ['text' => mt('inv', ['n' => $n, 'sum' => number_format($sum), 'o' => $over ? mt('inv_o', ['o' => $over], '') : ''], "$n unpaid invoice" . ($n === 1 ? '' : 's') . ', $' . number_format($sum) . ' in total' . ($over ? " – $over past the due date" : '') . '.'), 'go' => ['invoices', mt('go_inv', [], 'Open Invoices')]];
    }
    return null;
}

/* Smart Mabi: ask the AI, only with the facts; cached and limited per day */
function mabi_ai(string $q, array $m, array $hist = []): array {
    $c = mabi_cfg(); if ($c['key'] === '') return ['err' => 'nokey'];
    $day = today(); $f = UPLOADS . '/ai-use.json'; $use = is_file($f) ? (json_decode((string)file_get_contents($f), true) ?: []) : [];
    if (($use['day'] ?? '') !== $day) $use = ['day' => $day, 'team' => 0, 'u' => []];
    if ($use['team'] >= (int)$c['team_day']) return ['text' => mt('lim_team', [], 'Smart Mabi has answered many questions today. Please try again tomorrow, or ask me about beds, prices, approvals, arrivals or invoices.')];
    if (($use['u'][$m['id']] ?? 0) >= (int)$c['user_day']) return ['text' => mt('lim_user', [], 'You asked Smart Mabi many questions today. Please try again tomorrow.')];
    $facts = mabi_facts($m);
    $ck = hash('sha256', mb_lang() . '|' . $m['role'] . '|' . ($m['agency_id'] ?? '') . '|' . mb_strtolower(trim($q)) . '|' . json_encode($facts) . '|' . json_encode($hist));
    $cf = UPLOADS . '/ai-cache.json'; $cache = is_file($cf) ? (json_decode((string)file_get_contents($cf), true) ?: []) : [];
    if (isset($cache[$ck]) && $cache[$ck]['t'] > time() - 86400) return ['text' => $cache[$ck]['a'], 'src' => 'ai'];
    $sys = "You are Mabi, the friendly parrot helper of the BECI Integrated System (APIBECI International Academy, Baguio City, Philippines; campuses EOP, Sparta and City). "
         . "Answer the user's question using ONLY the facts in the JSON below. If the facts do not contain the answer, say so briefly and suggest which page of the system to open. Never invent names, numbers, prices or dates. "
         . "Keep answers short (2-6 sentences or a short list), plain words, no markdown tables. Money is in USD. The user is: " . $facts['you']['role'] . ". "
         . "Always answer in " . MB_LANGS[mb_lang()] . " (the language the user chose), whatever language the question is in; keep names of people, agencies, courses, rooms and campuses exactly as written in the facts.\nFACTS:\n" . json_encode($facts, JSON_UNESCAPED_UNICODE);
    $msgs = []; foreach (array_slice($hist, -6) as $h) if (in_array($h['r'] ?? '', ['user', 'assistant'], true) && is_string($h['t'] ?? null)) $msgs[] = ['role' => $h['r'], 'content' => mb_substr($h['t'], 0, 1500)];
    $msgs[] = ['role' => 'user', 'content' => mb_substr($q, 0, 1500)];
    $model = mabi_model($c);
    if ($c['provider'] === 'claude') { $url = 'https://api.anthropic.com/v1/messages'; $hd = ['x-api-key: ' . $c['key'], 'anthropic-version: 2023-06-01'];
        $body = ['model' => $model, 'max_tokens' => 700, 'system' => $sys, 'messages' => $msgs]; }
    else { $url = 'https://api.groq.com/openai/v1/chat/completions'; $hd = ['Authorization: Bearer ' . $c['key']];
        $body = ['model' => $model, 'max_tokens' => 700, 'temperature' => 0.2, 'messages' => array_merge([['role' => 'system', 'content' => $sys]], $msgs)]; }
    $ch = curl_init($url);
    curl_setopt_array($ch, [CURLOPT_POST => true, CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 30, CURLOPT_HTTPHEADER => array_merge(['Content-Type: application/json'], $hd), CURLOPT_POSTFIELDS => json_encode($body)]);
    $res = curl_exec($ch); $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE); curl_close($ch);
    $j = json_decode((string)$res, true);
    $a = $c['provider'] === 'claude' ? ($j['content'][0]['text'] ?? null) : ($j['choices'][0]['message']['content'] ?? null);
    if ($code !== 200 || !is_string($a) || trim($a) === '') {
        $why = $code === 0 ? 'this server could not reach ' . ($c['provider'] === 'claude' ? 'Anthropic' : 'Groq') . ' (internet or firewall)' : ($code === 401 || $code === 403 ? 'the key was not accepted – check that it is copied fully' : ($code === 429 ? 'too many questions right now – try again in a minute' : ($code === 404 ? 'the model name is wrong – leave Model empty' : 'error ' . $code)));
        return ['err' => 'ai', 'detail' => $why . (is_string($j['error']['message'] ?? null) ? ' (' . mb_substr($j['error']['message'], 0, 140) . ')' : '')];
    }
    $a = trim($a);
    $use['team']++; $use['u'][$m['id']] = ($use['u'][$m['id']] ?? 0) + 1; file_put_contents($f, json_encode($use), LOCK_EX);
    $cache = array_filter($cache, fn($x) => $x['t'] > time() - 86400); $cache[$ck] = ['t' => time(), 'a' => $a];
    if (count($cache) > 500) $cache = array_slice($cache, -500, null, true);
    file_put_contents($cf, json_encode($cache), LOCK_EX);
    return ['text' => $a, 'src' => 'ai'];
}
