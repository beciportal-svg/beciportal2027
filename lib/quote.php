<?php
/* beciportal – one quotation: worked out on the server, shown as a printable page (quote.php) and sent by email.
   A quote can be a saved one (Q-2026-0001) or an estimate from the Quotation form. Links in emails are signed,
   so the student can open them without an account, and nobody can change the numbers in the link. */

function app_secret(): string {
    $s = (string)setting('app_secret', '');
    if ($s === '') { $s = bin2hex(random_bytes(32)); setting_set('app_secret', $s); }
    return $s;
}
function quote_sig(array $p): string { ksort($p); return substr(hash_hmac('sha256', http_build_query($p), app_secret()), 0, 32); }

/* more campuses after the first one: [{campus, course, room, weeks}], each starting the Monday after the one before.
   Returns the clean list (for saving / links) or an error message. */
function quote_legs($raw, string $start, int $weeks) {
    $L = is_array($raw) ? $raw : json_decode((string)$raw, true); if (!is_array($L)) return [];
    $out = []; $next = date('Y-m-d', strtotime("$start +" . ($weeks * 7) . ' days'));
    foreach (array_slice(array_values($L), 0, 4) as $k => $x) {
        $c = (string)($x['campus'] ?? ''); $co = (int)($x['course'] ?? 0); $ro = (int)($x['room'] ?? 0); $wk = max(1, min(52, (int)($x['weeks'] ?? 0)));
        if (!in_array($c, CAMPUSES, true) || !one('SELECT id FROM courses WHERE id = ?', [$co]) || !one('SELECT id FROM room_types WHERE id = ? AND campus = ?', [$ro, $c])) return 'Part ' . ($k + 2) . ': please choose campus, course and room.';
        $out[] = ['campus' => $c, 'course' => $co, 'room' => $ro, 'weeks' => $wk, 'start' => $next];
        $next = date('Y-m-d', strtotime("$next +" . ($wk * 7) . ' days'));
    }
    return $out;
}

/* $in: ['no' => …] or ['campus','course','room','start','weeks','students'];  $m: signed-in user or null (signed link) */
function quote_build(array $in, ?array $m) {
    if (!empty($in['no'])) {
        $q = one('SELECT q.*, a.name AS agency FROM quotes q JOIN agencies a ON a.id = q.agency_id WHERE q.no = ?', [(string)$in['no']]);
        if (!$q || ($m && $m['role'] === 'agent' && (int)$q['agency_id'] !== (int)$m['agency_id'])) return 'Quotation not found.';
        $p = ['campus' => $q['campus'], 'course' => (int)$q['course_id'], 'room' => (int)$q['room_type_id'], 'start' => $q['start_date'], 'weeks' => (int)$q['weeks'], 'students' => (int)$q['students']];
        $rawLegs = (string)($q['legs'] ?? '');
        $no = $q['no']; $date = substr($q['created_at'], 0, 10); $agency = $q['agency'];
    } else {
        $p = ['campus' => (string)($in['campus'] ?? ''), 'course' => (int)($in['course'] ?? 0), 'room' => (int)($in['room'] ?? 0), 'start' => (string)($in['start'] ?? ''),
              'weeks' => max(1, min(52, (int)($in['weeks'] ?? 1))), 'students' => max(1, min(30, (int)($in['students'] ?? 1)))];
        $no = null; $date = substr((string)($in['date'] ?? today()), 0, 10); if (!valid_date($date)) $date = today();
        $agency = $m && $m['role'] === 'agent' ? (string)$m['agency_name'] : (string)($in['agency'] ?? '');
        $rawLegs = $in['legs'] ?? '';
    }
    if (!in_array($p['campus'], CAMPUSES, true) || !valid_date($p['start'])) return 'Please choose campus, course, room and start date.';
    if (!$no && $p['start'] < today()) return 'The start date is in the past. Please choose today or a later date.';
    $c = one('SELECT name FROM courses WHERE id = ?', [$p['course']]); $r = one('SELECT name, building, cap FROM room_types WHERE id = ? AND campus = ?', [$p['room'], $p['campus']]);
    if (!$c || !$r) return 'Please choose campus, course, room and start date.';
    $room = ($p['campus'] === 'EOP' && $r['building'] ? str_replace('EOP ', '', $r['building']) . ' · ' : '') . $r['name'];
    /* every campus of the plan, with its own dates and price; the registration fee is counted once */
    $legs = quote_legs($rawLegs, $p['start'], $p['weeks']); if (is_string($legs)) return $legs;
    $price = price($p['course'], $p['room'], $p['weeks'], $p['students']);
    $parts = [['campus' => $p['campus'], 'course' => $c['name'], 'room' => $room, 'cap' => (int)$r['cap'], 'start' => $p['start'], 'end' => end_date($p['start'], $p['weeks']), 'weeks' => $p['weeks'], 'price' => $price]];
    foreach ($legs as $x) {
        $cn = (string)val('SELECT name FROM courses WHERE id = ?', [$x['course']]); $rx = one('SELECT name, building, cap FROM room_types WHERE id = ?', [$x['room']]);
        $parts[] = ['campus' => $x['campus'], 'course' => $cn, 'room' => ($x['campus'] === 'EOP' && $rx['building'] ? str_replace('EOP ', '', $rx['building']) . ' · ' : '') . $rx['name'], 'cap' => (int)$rx['cap'],
                    'start' => $x['start'], 'end' => end_date($x['start'], $x['weeks']), 'weeks' => $x['weeks'], 'price' => price($x['course'], $x['room'], $x['weeks'], $p['students'])];
    }
    if (count($parts) > 1) {
        $tu = array_sum(array_map(fn($x) => $x['price']['tuition'], $parts)); $ro = array_sum(array_map(fn($x) => $x['price']['room'], $parts)); $fee = $price['fee'];
        $price = ['tuition' => $tu, 'room' => $ro, 'fee' => $fee, 'per' => $tu + $ro + $fee, 'total' => ($tu + $ro + $fee) * $p['students']];
    }
    $legsJson = $legs ? json_encode(array_map(fn($x) => ['campus' => $x['campus'], 'course' => $x['course'], 'room' => $x['room'], 'weeks' => $x['weeks']], $legs)) : '';
    return ['parts' => $parts, 'legs' => $legsJson, 'no' => $no, 'date' => $date, 'agency' => $agency, 'p' => $p, 'course' => $c['name'], 'room' => $room, 'cap' => (int)$r['cap'],
            'end' => end($parts)['end'], 'weeks_all' => array_sum(array_map(fn($x) => $x['weeks'], $parts)), 'price' => $price, 'valid' => date('Y-m-d', strtotime($date . ' +14 days'))];
}
/* link anyone can open (signed) */
function quote_link(array $q): string {
    $host = $_SERVER['HTTP_HOST'] ?? 'beciportal.com';
    $args = $q['no'] ? ['no' => $q['no']] : $q['p'] + ['date' => $q['date'], 'agency' => $q['agency']] + ($q['legs'] ? ['legs' => $q['legs']] : []);
    return 'https://' . $host . '/quote.php?' . http_build_query($args + ['s' => quote_sig($args)]);
}

/* the quotation itself – $email: inline styles for mail apps */
function quote_html(array $q, bool $email = false, string $msg = ''): string {
    $d = fn($x) => date('M j, Y', strtotime($x)); $usd = fn($n) => '$' . number_format((float)$n, ((float)$n == (int)$n) ? 0 : 2);
    $p = $q['p']; $pr = $q['price']; $n = $p['students'];
    $td = 'padding:10px 0;border-bottom:1px solid #e2e9e3;'; $mut = 'color:#5a6a63;';
    $multi = count($q['parts']) > 1;
    $rows = [];
    if ($multi) { foreach ($q['parts'] as $i => $x) { $t = 'Part ' . ($i + 1) . ' · ' . $x['campus'] . ' Campus, ' . $d($x['start']) . ' – ' . $d($x['end']);
            $rows[] = ["$t<br><span style=\"$mut\">Tuition: " . h($x['course']) . " ({$x['weeks']} weeks)</span>", $x['price']['tuition'], 1];
            $rows[] = ["<span style=\"$mut\">Accommodation: " . h($x['room']) . " ({$x['weeks']} weeks)</span>", $x['price']['room'], 1]; }
        $rows[] = ['Registration fee (one-time)', $pr['fee']]; }
    else $rows = [["Tuition: {$q['course']} ({$p['weeks']} weeks)", $pr['tuition']], ["Accommodation: {$q['room']}, {$p['campus']} Campus ({$p['weeks']} weeks)", $pr['room']], ['Registration fee (one-time)', $pr['fee']]];
    $h = '<div style="font-family:Inter,Segoe UI,Arial,sans-serif;color:#0f1f19;max-width:640px;margin:0 auto">';
    if ($msg !== '') $h .= '<p style="white-space:pre-line;font-size:15px;line-height:1.55">' . h($msg) . '</p>';
    $h .= '<div style="background:#0b2f4c;color:#fff;border-radius:16px 16px 0 0;padding:20px 24px"><div style="font-size:13px;opacity:.8">APIBECI International Academy · Baguio City</div><div style="font-size:26px;font-weight:800;margin-top:4px">Quotation' . ($q['no'] ? ' ' . h($q['no']) : '') . '</div></div>';
    $h .= '<div style="border:1px solid #e2e9e3;border-top:0;border-radius:0 0 16px 16px;padding:20px 24px">';
    $h .= '<table style="width:100%;border-collapse:collapse;font-size:14.5px;margin-bottom:14px">';
    foreach ($multi ? [['Date', $d($q['date'])], ['Valid until', $d($q['valid'])], ...($q['agency'] !== '' ? [['Agency', h($q['agency'])]] : []),
              ['Study plan', implode(' → ', array_map(fn($x) => h($x['campus']) . ' ' . $x['weeks'] . 'w', $q['parts']))], ['Dates', $d($p['start']) . ' – ' . $d($q['end']) . ' · ' . $q['weeks_all'] . ' weeks'], ['Students', (string)$n]]
            : [['Date', $d($q['date'])], ['Valid until', $d($q['valid'])], ...($q['agency'] !== '' ? [['Agency', h($q['agency'])]] : []), ['Campus', h($p['campus']) . ' Campus'], ['Course', h($q['course'])],
              ['Room', h($q['room']) . ' (' . $q['cap'] . ' per room)'], ['Dates', $d($p['start']) . ' – ' . $d($q['end']) . ' · ' . $p['weeks'] . ' weeks'], ['Students', (string)$n]] as [$k, $v])
        $h .= '<tr><td style="padding:5px 0;' . $mut . 'width:38%">' . $k . '</td><td style="padding:5px 0;font-weight:600">' . $v . '</td></tr>';
    $h .= '</table><table style="width:100%;border-collapse:collapse;font-size:14.5px"><tr><th style="text-align:left;' . $td . $mut . 'font-size:12px">Description</th><th style="text-align:right;' . $td . $mut . 'font-size:12px">Per student (USD)</th></tr>';
    foreach ($rows as $row) { [$k, $v] = $row; $h .= '<tr><td style="' . $td . '">' . (!empty($row[2]) ? $k : h($k)) . '</td><td style="' . $td . 'text-align:right;white-space:nowrap">' . $usd($v) . '</td></tr>'; }
    if ($n > 1) $h .= '<tr><td style="' . $td . '">Per student</td><td style="' . $td . 'text-align:right">' . $usd($pr['per']) . '</td></tr><tr><td style="' . $td . '">Students</td><td style="' . $td . 'text-align:right">× ' . $n . '</td></tr>';
    $h .= '</table><div style="display:flex;justify-content:space-between;align-items:center;background:#e3f2ea;border-radius:12px;padding:14px 16px;margin-top:14px"><b style="font-size:15px">Total (USD)</b><b style="font-size:26px;color:#00873F">' . $usd($pr['total']) . '</b></div>';
    $h .= '<p style="' . $mut . 'font-size:12.5px;margin:14px 0 0">This is an estimate, valid for 14 days. The final amount can change with the start date, promotions and room availability. BECI confirms every registration.</p>';
    if ($email) $h .= '<p style="margin:18px 0 0"><a href="' . h(quote_link($q)) . '" style="display:inline-block;background:#00873F;color:#fff;text-decoration:none;font-weight:700;padding:11px 18px;border-radius:99px">Open / save as PDF</a></p>';
    $h .= '<p style="' . $mut . 'font-size:12.5px;margin:16px 0 0">' . h(cfg('school') ?: 'APIBECI International Academy') . ' · ' . h(cfg('address') ?: 'Baguio City') . ' · ' . h(cfg('support') ?: '') . '</p></div></div>';
    return $h;
}
