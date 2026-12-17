<?php
/* beciportal – demo data for testing. Everything made here is listed in the setting "demo",
   so "Remove demo data" deletes exactly these records and nothing real. */

const DEMO_PASS = 'demo1234';

function demo_ids(): array { return json_decode((string)setting('demo', ''), true) ?: []; }
function demo_on(): bool { return (bool)array_filter(demo_ids()); }

function demo_fill(int $by): array {
    if (demo_on()) fail('Demo data is already there. Remove it first if you want new demo data.');
    $ids = ['agencies' => [], 'users' => [], 'students' => [], 'quotes' => [], 'invoices' => [], 'holds' => []];
    $pdo = db(); $pdo->beginTransaction();
    try {
        /* 1. prices and rooms (only where they are still 0) */
        $roomPrice = ['Master Single' => 300, 'Regular Single' => 250, 'Studio Single' => 300, 'Semi Single' => 260, 'Semi-Master Single' => 280, 'Twin' => 200, 'Studio Twin' => 240, 'Triple' => 180, 'Quad' => 160, 'Studio Quad' => 180, 'Quad Room' => 170, 'Studio Family' => 220];
        foreach (all('SELECT * FROM room_types') as $r)
            q('UPDATE room_types SET rooms = ?, price_week = ?, active = 1 WHERE id = ?', [(int)$r['rooms'] ?: 10, (float)$r['price_week'] ?: ($roomPrice[$r['name']] ?? 200), $r['id']]);
        $coursePrice = ['Native ESL' => 333, 'Intensive ESL' => 320, 'Speaking Guarantee' => 275, 'IELTS Intensive' => 350, 'TOEIC' => 330, 'Lite ESL' => 220];
        foreach (all('SELECT * FROM courses') as $c)
            if (!(float)$c['price_week']) q('UPDATE courses SET price_week = ?, active = 1 WHERE id = ?', [$coursePrice[$c['name']] ?? 300, $c['id']]);
        if (!(float)setting('reg_fee', '0')) setting_set('reg_fee', 120);

        /* 2. agencies */
        $AG = [['Seoul Study Center', 'Korea', 'approved'], ['Hana Education', 'Korea', 'approved'], ['Tokyo Bridge Abroad', 'Japan', 'approved'], ['Taipei Go Abroad', 'Taiwan', 'approved'],
               ['Saigon English Link', 'Vietnam', 'approved'], ['Ulaanbaatar Edu Partners', 'Mongolia', 'approved'], ['Riyadh Pathway', 'Saudi Arabia', 'approved'], ['Moscow Lingua', 'Russia', 'approved'],
               ['Bangkok Study Hub', 'Thailand', 'pending'], ['Beijing Future Study', 'China', 'pending']];
        $agency = [];
        foreach ($AG as $i => [$n, $c, $st]) {
            $slug = strtolower(preg_replace('/[^a-z]+/i', '', $n));
            q('INSERT INTO agencies (name, country, email, phone, status, source, created_at) VALUES (?,?,?,?,?,?,?)', [$n, $c, "$slug@demo.test", '+00 000 ' . (1000 + $i), $st, 'portal', date('Y-m-d H:i:s', strtotime('-' . (70 - $i * 5) . ' days'))]);
            $agency[$n] = $ids['agencies'][] = (int)$pdo->lastInsertId();
        }

        /* 3. a test account for every role (password: demo1234) */
        $hash = password_hash(DEMO_PASS, PASSWORD_DEFAULT);
        $U = [['demo.president', 'Demo President', 'president', null, null, null], ['demo.vp', 'Demo Vice President', 'vp', null, null, null], ['demo.sales', 'Demo Sales Manager', 'sales', null, null, 'Korea, Japan'], ['demo.marketing', 'Demo Marketing Manager', 'marketing', null, null, null],
              ['demo.eop', 'Demo Director EOP', 'director', 'EOP', null, null], ['demo.city', 'Demo Director City', 'director', 'City', null, null], ['demo.sparta', 'Demo Director Sparta', 'director', 'Sparta', null, null],
              ['demo.agent', 'Min-ji Park', 'agent', null, 'Seoul Study Center', null], ['demo.agent2', 'Yuki Tanaka', 'agent', null, 'Tokyo Bridge Abroad', null], ['demo.agent3', 'Nguyen Thi Lan', 'agent', null, 'Saigon English Link', null]];
        $user = [];
        foreach ($U as [$un, $name, $role, $camp, $ag, $ctry]) {
            if (one('SELECT id FROM users WHERE username = ?', [$un])) continue;
            q('INSERT INTO users (name, username, email, role, agency_id, campus, country, hash, must_change, created_at) VALUES (?,?,?,?,?,?,?,?,0,?)',
                [$name, $un, "$un@users.beciportal", $role, $ag ? $agency[$ag] : null, $camp, $ctry, $hash, now()]);
            $user[$un] = $ids['users'][] = (int)$pdo->lastInsertId();
        }

        /* 4. students */
        $rooms = all('SELECT id, campus, cap, rooms FROM room_types WHERE active = 1 AND rooms > 0 ORDER BY id');
        $courses = array_column(all('SELECT id FROM courses WHERE active = 1 ORDER BY id'), 'id');
        if (!$rooms || !$courses) throw new RuntimeException('Add at least one course and one room type first.');
        $people = [
            ['KIM MIN-SEO', 'F', 'Korean', 'Seoul Study Center'], ['LEE JUN-HO', 'M', 'Korean', 'Seoul Study Center'], ['PARK JI-WOO', 'F', 'Korean', 'Hana Education'], ['CHOI DONG-HYUN', 'M', 'Korean', 'Hana Education'],
            ['JUNG HA-EUN', 'F', 'Korean', 'Seoul Study Center'], ['KANG SEO-JUN', 'M', 'Korean', 'Hana Education'], ['SATO HARUTO', 'M', 'Japanese', 'Tokyo Bridge Abroad'], ['SUZUKI YUI', 'F', 'Japanese', 'Tokyo Bridge Abroad'],
            ['TAKAHASHI REN', 'M', 'Japanese', 'Tokyo Bridge Abroad'], ['ITO SAKURA', 'F', 'Japanese', 'Tokyo Bridge Abroad'], ['CHEN YI-TING', 'F', 'Taiwanese', 'Taipei Go Abroad'], ['LIN CHIA-HAO', 'M', 'Taiwanese', 'Taipei Go Abroad'],
            ['WANG HSIN-YI', 'F', 'Taiwanese', 'Taipei Go Abroad'], ['NGUYEN VAN AN', 'M', 'Vietnamese', 'Saigon English Link'], ['TRAN THI MAI', 'F', 'Vietnamese', 'Saigon English Link'], ['LE MINH KHOA', 'M', 'Vietnamese', 'Saigon English Link'],
            ['PHAM THU HA', 'F', 'Vietnamese', 'Saigon English Link'], ['BAT-ERDENE GANBOLD', 'M', 'Mongolian', 'Ulaanbaatar Edu Partners'], ['ANUJIN TSERENDORJ', 'F', 'Mongolian', 'Ulaanbaatar Edu Partners'], ['TEMUULEN BOLD', 'M', 'Mongolian', 'Ulaanbaatar Edu Partners'],
            ['FAISAL AL-OTAIBI', 'M', 'Saudi', 'Riyadh Pathway'], ['NOURA AL-HARBI', 'F', 'Saudi', 'Riyadh Pathway'], ['ABDULLAH AL-QAHTANI', 'M', 'Saudi', 'Riyadh Pathway'], ['IVAN PETROV', 'M', 'Russian', 'Moscow Lingua'],
            ['ANNA SMIRNOVA', 'F', 'Russian', 'Moscow Lingua'], ['DMITRY VOLKOV', 'M', 'Russian', 'Moscow Lingua'], ['YOON SO-HEE', 'F', 'Korean', 'Hana Education'], ['NAKAMURA KAITO', 'M', 'Japanese', 'Tokyo Bridge Abroad'],
            ['HUANG PEI-SHAN', 'F', 'Taiwanese', 'Taipei Go Abroad'], ['DO QUANG HUY', 'M', 'Vietnamese', 'Saigon English Link'], ['OYUNCHIMEG DORJ', 'F', 'Mongolian', 'Ulaanbaatar Edu Partners'], ['ELENA KUZNETSOVA', 'F', 'Russian', 'Moscow Lingua']];
        /* status plan: [status, start in days from today, weeks, invoice] */
        $plan = ['pending', 'pending', 'pending', 'pending', 'pending', 'pending', 'pending',
                 'unpaid', 'unpaid', 'unpaid', 'unpaid', 'unpaid', 'unpaid', 'paid', 'paid', 'paid', 'paid', 'paid', 'paid', 'overdue', 'overdue', 'overdue',
                 'rejected', 'rejected', 'rejected', 'enrolled', 'enrolled', 'enrolled', 'enrolled', 'finished', 'finished', 'finished'];
        $reasons = ['Passport photo is not clear. Please upload it again.', 'No beds left for these dates in this room type.', 'The student chose another school.'];
        $mon = fn(int $d) => date('Y-m-d', strtotime('monday this week', strtotime("+$d days")));
        $rk = 0; $rj = 0;
        foreach ($people as $i => [$name, $g, $nat, $ag]) {
            $kind = $plan[$i % count($plan)];
            [$start, $weeks] = match ($kind) {
                'pending' => [$mon(7 + ($i % 5) * 7), [4, 8, 12, 16][$i % 4]],
                'unpaid' => [$mon(14 + ($i % 6) * 7), [8, 12, 4, 24][$i % 4]],
                'paid' => [$mon(7 + ($i % 4) * 14), [12, 8, 16, 4][$i % 4]],
                'overdue' => [$mon(7 + ($i % 2) * 7), [8, 4][$i % 2]],
                'rejected' => [$mon(21), 8],
                'enrolled' => [$mon(-14 - ($i % 3) * 7), [12, 16, 24][$i % 3]],
                'finished' => [$mon(-120 - ($i % 3) * 14), [8, 12, 4][$i % 3]],
            };
            $room = null;
            for ($t = 0; $t < count($rooms); $t++) { $r = $rooms[($rk + $t) % count($rooms)];
                if (in_array($kind, ['rejected', 'enrolled', 'finished'], true) || free_beds($r['campus'], (int)$r['id'], $start, $weeks) > 0) { $room = $r; $rk += $t + 1; break; } }
            if (!$room) continue;
            $status = in_array($kind, ['unpaid', 'paid', 'overdue'], true) ? 'confirmed' : $kind;
            $created = date('Y-m-d H:i:s', strtotime('-' . (60 - $i) . ' days 10:' . sprintf('%02d', $i) . ':00'));
            q('INSERT INTO students (no, agency_id, source, created_by, name, gender, dob, nationality, passport, campus, course_id, room_type_id, meal, start_date, weeks, end_date, emer_name, emer_contact, notes, status, reason, created_at) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)',
                [next_no('C'), $agency[$ag], 'portal', $by, $name, $g, date('Y-m-d', strtotime('-' . (19 + $i % 15) . ' years -' . ($i * 11) . ' days')), $nat, 'DM' . (4810000 + $i * 137),
                 $room['campus'], $courses[$i % count($courses)], $room['id'], ['3 meals', '2 meals', 'No meals'][$i % 3], $start, $weeks, end_date($start, $weeks),
                 'Parent of ' . ucwords(strtolower($name)), '+00 10 ' . (2000 + $i), $i % 4 === 0 ? 'Demo student – vegetarian meals, please.' : 'Demo student.', $status, $kind === 'rejected' ? $reasons[$rj++ % 3] : '', $created]);
            $sid = $ids['students'][] = (int)$pdo->lastInsertId();
            if ($status === 'confirmed' || $kind === 'enrolled' || $kind === 'finished') {
                $iid = make_invoice($sid); $ids['invoices'][] = $iid;
                $issue = substr($created, 0, 10);
                if ($kind === 'overdue') q("UPDATE invoices SET issue_date = ?, due_date = ? WHERE id = ?", [$issue, date('Y-m-d', strtotime('-' . (3 + $i % 9) . ' days')), $iid]);
                elseif (in_array($kind, ['paid', 'enrolled', 'finished'], true)) q("UPDATE invoices SET issue_date = ?, status = 'paid', paid_at = ? WHERE id = ?", [$issue, date('Y-m-d H:i:s', strtotime($created . ' +5 days')), $iid]);
                else q('UPDATE invoices SET issue_date = ? WHERE id = ?', [$issue, $iid]);
            }
        }

        /* 5. quotations from the agents */
        $qa = [['demo.agent', 'Seoul Study Center'], ['demo.agent2', 'Tokyo Bridge Abroad'], ['demo.agent3', 'Saigon English Link']];
        for ($i = 0; $i < 9; $i++) {
            [$un, $ag] = $qa[$i % 3]; $r = $rooms[($i * 2) % count($rooms)]; $c = $courses[$i % count($courses)]; $w = [4, 8, 12][$i % 3]; $n = $i % 4 === 0 ? 2 : 1; $st = $mon(14 + $i * 7);
            $pr = price((int)$c, (int)$r['id'], $w, $n);
            q('INSERT INTO quotes (no, agency_id, user_id, campus, course_id, room_type_id, start_date, weeks, students, total, created_at) VALUES (?,?,?,?,?,?,?,?,?,?,?)',
                [next_no('Q'), $agency[$ag], $user[$un] ?? null, $r['campus'], $c, $r['id'], $st, $w, $n, $pr['total'], date('Y-m-d H:i:s', strtotime('-' . (20 - $i * 2) . ' days'))]);
            $ids['quotes'][] = (int)$pdo->lastInsertId();
        }

        /* 6. room holds (24 h) */
        foreach ([[0, 2, 'Seoul Study Center', 'Waiting for the parents to decide.', 'demo.sales'], [3, 1, 'Taipei Go Abroad', 'Group of friends – may become 3.', 'demo.city'], [6, 2, null, 'Keep for a walk-in student.', 'demo.eop']] as [$k, $beds, $ag, $note, $un]) {
            $r = $rooms[$k % count($rooms)]; $st = $mon(28); $w = 8;
            if (free_beds($r['campus'], (int)$r['id'], $st, $w) < $beds) continue;
            q('INSERT INTO holds (campus, room_type_id, beds, start_date, weeks, end_date, agency_id, note, created_by, created_at, expires_at, status) VALUES (?,?,?,?,?,?,?,?,?,?,?,?)',
                [$r['campus'], $r['id'], $beds, $st, $w, end_date($st, $w), $ag ? $agency[$ag] : null, $note, $user[$un] ?? $by, now(), date('Y-m-d H:i:s', time() + (6 + $k * 3) * 3600), 'active']);
            $ids['holds'][] = (int)$pdo->lastInsertId();
        }
        setting_set('demo', json_encode($ids));
        $pdo->commit();
    } catch (Throwable $e) { if ($pdo->inTransaction()) $pdo->rollBack(); fail('Demo data could not be added: ' . $e->getMessage()); }
    return ['agencies' => count($ids['agencies']), 'users' => count($ids['users']), 'students' => count($ids['students']), 'quotes' => count($ids['quotes']), 'invoices' => count($ids['invoices']), 'holds' => count($ids['holds'])];
}

function demo_clear(): int {
    $ids = demo_ids(); if (!$ids) return 0;
    $in = fn(array $a) => implode(',', array_map('intval', $a ?: [0]));
    $pdo = db(); $pdo->beginTransaction(); $n = 0;
    try {
        $st = $in($ids['students'] ?? []); $ag = $in($ids['agencies'] ?? []); $us = $in($ids['users'] ?? []);
        foreach (all("SELECT stored FROM documents WHERE student_id IN ($st)") as $d) @unlink(UPLOADS . '/' . basename($d['stored']));
        /* also anything people made while testing with demo agencies or demo students */
        foreach (["DELETE FROM documents WHERE student_id IN ($st) OR student_id IN (SELECT id FROM students WHERE agency_id IN ($ag))",
                  "DELETE FROM invoices WHERE student_id IN ($st) OR agency_id IN ($ag)", "DELETE FROM students WHERE id IN ($st) OR agency_id IN ($ag)",
                  "DELETE FROM quotes WHERE id IN (" . $in($ids['quotes'] ?? []) . ") OR agency_id IN ($ag)", "DELETE FROM holds WHERE id IN (" . $in($ids['holds'] ?? []) . ") OR agency_id IN ($ag)",
                  "DELETE FROM users WHERE id IN ($us) OR agency_id IN ($ag)", "DELETE FROM agencies WHERE id IN ($ag)"] as $sql) $n += $pdo->exec($sql);
        foreach ($ids['users'] ?? [] as $u) @unlink(UPLOADS . '/avatars/u' . (int)$u . '.jpg');
        setting_set('demo', '');
        $pdo->commit();
    } catch (Throwable $e) { if ($pdo->inTransaction()) $pdo->rollBack(); fail('Demo data could not be removed: ' . $e->getMessage()); }
    return $n;
}
