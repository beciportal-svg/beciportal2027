<?php
/* beciportal – one-time setup. Open https://your-domain/install.php once, fill in the form, done.
   It creates the database tables, the starting prices and rooms, the Super user, and config.php.
   After that this page refuses to run again (delete config.php only if you really want to start over). */
require __DIR__ . '/lib/boot.php';
boot_web();

function schema(string $driver): array {
    $id = $driver === 'sqlite' ? 'INTEGER PRIMARY KEY AUTOINCREMENT' : 'INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY';
    $ref = $driver === 'sqlite' ? 'INTEGER' : 'INT UNSIGNED';
    $t = $driver === 'sqlite' ? '' : ' ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci';
    return [
        "CREATE TABLE settings (k VARCHAR(64) NOT NULL PRIMARY KEY, v TEXT)$t",
        "CREATE TABLE agencies (id $id, educare_id VARCHAR(60) NULL, name VARCHAR(160) NOT NULL, country VARCHAR(80) NOT NULL DEFAULT '', email VARCHAR(160) NOT NULL DEFAULT '', phone VARCHAR(60) NOT NULL DEFAULT '', status VARCHAR(16) NOT NULL DEFAULT 'pending', source VARCHAR(16) NOT NULL DEFAULT 'portal', created_at DATETIME NOT NULL)$t",
        "CREATE TABLE users (id $id, name VARCHAR(120) NOT NULL, email VARCHAR(160) NOT NULL UNIQUE, role VARCHAR(16) NOT NULL, agency_id $ref NULL REFERENCES agencies(id), educare_id VARCHAR(60) NULL, hash VARCHAR(255) NOT NULL, must_change SMALLINT NOT NULL DEFAULT 0, active SMALLINT NOT NULL DEFAULT 1, v INT NOT NULL DEFAULT 1, last_login DATETIME NULL, created_at DATETIME NOT NULL)$t",
        "CREATE TABLE courses (id $id, name VARCHAR(120) NOT NULL, price_week DECIMAL(10,2) NOT NULL DEFAULT 0, active SMALLINT NOT NULL DEFAULT 1, sort INT NOT NULL DEFAULT 0)$t",
        "CREATE TABLE room_types (id $id, campus VARCHAR(16) NOT NULL, name VARCHAR(80) NOT NULL, building VARCHAR(80) NOT NULL DEFAULT '', cap INT NOT NULL DEFAULT 1, price_week DECIMAL(10,2) NOT NULL DEFAULT 0, rooms INT NOT NULL DEFAULT 0, active SMALLINT NOT NULL DEFAULT 1, sort INT NOT NULL DEFAULT 0)$t",
        "CREATE TABLE quotes (id $id, no VARCHAR(20) NOT NULL UNIQUE, agency_id $ref NOT NULL REFERENCES agencies(id), user_id $ref NULL, campus VARCHAR(16) NOT NULL, course_id $ref NOT NULL, room_type_id $ref NOT NULL, start_date DATE NOT NULL, weeks INT NOT NULL, students INT NOT NULL DEFAULT 1, total DECIMAL(10,2) NOT NULL, created_at DATETIME NOT NULL)$t",
        "CREATE TABLE students (id $id, no VARCHAR(20) NULL UNIQUE, agency_id $ref NOT NULL REFERENCES agencies(id), source VARCHAR(16) NOT NULL DEFAULT 'portal', educare_id VARCHAR(60) NULL, created_by $ref NULL, name VARCHAR(160) NOT NULL, gender VARCHAR(1) NOT NULL DEFAULT '', dob DATE NULL, nationality VARCHAR(60) NOT NULL DEFAULT '', passport VARCHAR(40) NOT NULL DEFAULT '', campus VARCHAR(16) NOT NULL DEFAULT '', course_id $ref NULL, room_type_id $ref NULL, meal VARCHAR(40) NOT NULL DEFAULT '', start_date DATE NULL, weeks INT NOT NULL DEFAULT 0, end_date DATE NULL, emer_name VARCHAR(160) NOT NULL DEFAULT '', emer_contact VARCHAR(160) NOT NULL DEFAULT '', notes TEXT, status VARCHAR(16) NOT NULL DEFAULT 'pending', reason VARCHAR(500) NOT NULL DEFAULT '', decided_by $ref NULL, decided_at DATETIME NULL, created_at DATETIME NOT NULL)$t",
        "CREATE TABLE documents (id $id, student_id $ref NOT NULL REFERENCES students(id), kind VARCHAR(40) NOT NULL, orig_name VARCHAR(200) NOT NULL, stored VARCHAR(80) NOT NULL, size INT NOT NULL, mime VARCHAR(60) NOT NULL, uploaded_by $ref NULL, created_at DATETIME NOT NULL)$t",
        "CREATE TABLE invoices (id $id, no VARCHAR(20) NOT NULL UNIQUE, student_id $ref NOT NULL REFERENCES students(id), agency_id $ref NOT NULL REFERENCES agencies(id), issue_date DATE NOT NULL, due_date DATE NOT NULL, total DECIMAL(10,2) NOT NULL, status VARCHAR(16) NOT NULL DEFAULT 'unpaid', paid_at DATETIME NULL, lines_json TEXT NOT NULL, created_at DATETIME NOT NULL)$t",
        "CREATE TABLE holds (id $id, campus VARCHAR(16) NOT NULL, room_type_id $ref NOT NULL REFERENCES room_types(id), beds INT NOT NULL DEFAULT 1, start_date DATE NOT NULL, weeks INT NOT NULL, end_date DATE NOT NULL, agency_id $ref NULL, note VARCHAR(300) NOT NULL DEFAULT '', created_by $ref NULL, created_at DATETIME NOT NULL, expires_at DATETIME NOT NULL, status VARCHAR(16) NOT NULL DEFAULT 'active')$t",
        "CREATE TABLE activity (id $id, user_id $ref NULL, what VARCHAR(60) NOT NULL, detail VARCHAR(500) NOT NULL DEFAULT '', created_at DATETIME NOT NULL)$t",
        "CREATE TABLE attempts (ip VARCHAR(64) NOT NULL PRIMARY KEY, n INT NOT NULL DEFAULT 0, until DATETIME NULL)$t",
        "CREATE INDEX st_agency ON students (agency_id)",
        "CREATE INDEX st_rooms ON students (campus, room_type_id, status)",
        "CREATE INDEX inv_agency ON invoices (agency_id)",
    ];
}

$err = ''; $done = false;
if (installed()) { $err = 'beciportal is already set up. To start over, delete config.php in File Manager first (this does not delete the database).'; }
elseif ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $f = fn($k) => trim((string)($_POST[$k] ?? ''));
    if (!hash_equals($_SESSION['csrf'], $f('csrf'))) $err = 'The page expired. Reload and try again.';
    elseif (!filter_var($f('email'), FILTER_VALIDATE_EMAIL)) $err = 'Enter a valid email for the Super user.';
    elseif (strlen($f('pass')) < 10) $err = 'The Super user password needs at least 10 characters.';
    elseif ($f('pass') !== $f('pass2')) $err = 'The two passwords are not the same.';
    else {
        $driver = $f('driver') === 'sqlite' ? 'sqlite' : 'mysql';
        $c = ['driver' => $driver, 'db_host' => $f('db_host') ?: 'localhost', 'db_name' => $f('db_name'), 'db_user' => $f('db_user'), 'db_pass' => (string)($_POST['db_pass'] ?? ''),
              'sqlite' => ROOT . '/uploads/test.sqlite', 'timezone' => 'Asia/Manila', 'school' => 'APIBECI International Academy', 'address' => '43 Amparo Heights, Camp 7, Baguio City, Philippines', 'support' => $f('support') ?: 'partner@beciedu.com'];
        try {
            $pdo = $driver === 'sqlite' ? new PDO('sqlite:' . $c['sqlite']) : new PDO("mysql:host={$c['db_host']};dbname={$c['db_name']};charset=utf8mb4", $c['db_user'], $c['db_pass']);
            $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
            $pdo->beginTransaction();
            foreach (schema($driver) as $sql) $pdo->exec($sql);
            $ins = fn($sql, $p) => $pdo->prepare($sql)->execute($p);
            $ins('INSERT INTO settings (k, v) VALUES (?, ?)', ['reg_fee', '100']);
            $ins('INSERT INTO settings (k, v) VALUES (?, ?)', ['schema', '2']);
            $ins('INSERT INTO settings (k, v) VALUES (?, ?)', ['bank', "Bank: (add BECI's bank name)\nAccount name: APIBECI International Academy\nAccount no.: (add)\nSWIFT: (add)"]);
            foreach ([['Native ESL', 300], ['Intensive ESL', 320], ['Speaking Guarantee', 275], ['IELTS Intensive', 350], ['TOEIC', 330], ['Lite ESL', 220]] as $i => $r)
                $ins('INSERT INTO courses (name, price_week, sort) VALUES (?, ?, ?)', [$r[0], $r[1], $i]);
            /* room types as on beciedu.com – prices and number of rooms are set in Admin setup */
            $rt = [['EOP', 'EOP Dormitories', 'Regular Single', 1], ['EOP', 'EOP Dormitories', 'Twin', 2], ['EOP', 'EOP Dormitories', 'Triple', 3], ['EOP', 'EOP Dormitories', 'Quad', 4],
                   ['EOP', 'EOP Mansion', 'Master Single', 1], ['EOP', 'EOP Mansion', 'Regular Single', 1], ['EOP', 'EOP Mansion', 'Twin', 2], ['EOP', 'EOP Mansion', 'Triple', 3], ['EOP', 'EOP Mansion', 'Quad', 4],
                   ['City', 'Studio rooms', 'Studio Single', 1], ['City', 'Studio rooms', 'Studio Twin', 2], ['City', 'Studio rooms', 'Studio Quad', 4],
                   ['City', 'Semi rooms', 'Semi Single', 1], ['City', 'Semi rooms', 'Semi-Master Single', 1],
                   ['Sparta', '', 'Quad Room', 4]];
            foreach ($rt as $i => $r) $ins('INSERT INTO room_types (campus, building, name, cap, price_week, rooms, sort) VALUES (?, ?, ?, ?, 0, 0, ?)', [$r[0], $r[1], $r[2], $r[3], $i]);
            $ins('INSERT INTO users (name, email, role, hash, must_change, created_at) VALUES (?, ?, ?, ?, 0, ?)',
                [$f('name') ?: 'Super user', strtolower($f('email')), 'super', password_hash($f('pass'), PASSWORD_DEFAULT), date('Y-m-d H:i:s')]);
            $pdo->commit();
            $php = "<?php\n/* beciportal settings – made by install.php. Keep this file private: never put it in GitHub. */\nreturn " . var_export($c, true) . ";\n";
            if (file_put_contents(ROOT . '/config.php', $php) === false) throw new RuntimeException('Could not write config.php – check folder permissions.');
            @chmod(ROOT . '/config.php', 0600);
            $done = true;
        } catch (Throwable $e) {
            if (isset($pdo) && $pdo->inTransaction()) $pdo->rollBack();
            $err = 'Could not finish setup: ' . $e->getMessage();
        }
    }
}
?><!DOCTYPE html>
<html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><meta name="robots" content="noindex, nofollow">
<title>Set up beciportal</title><link rel="icon" type="image/svg+xml" href="favicon.svg">
<link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Inter:opsz,wght@14..32,300..800&display=swap">
<link rel="stylesheet" href="assets/portal.css">
</head><body>
<main class="ax"><div class="ax-bg" aria-hidden="true"><img src="assets/signin-bg.webp" alt=""></div>
<div class="ax-card wide">
  <div class="ax-mabi" aria-hidden="true"><?= @file_get_contents(__DIR__ . '/lib/mabi.html') ?></div>
  <h1><?= $done ? 'beciportal is ready' : 'Set up beciportal' ?></h1>
  <?php if ($done): ?>
    <p class="ax-sub">The database, starting prices and your Super user account are ready.</p>
    <a class="b p big" href="./">Go to sign in</a>
    <p class="ax-help">Next: sign in → Admin setup → set your real prices and the number of rooms per campus.</p>
  <?php elseif (installed()): ?>
    <p class="ax-msg"><?= h($err) ?></p><a class="b" href="./">Go to sign in</a>
  <?php else: ?>
  <form method="post" class="inst" autocomplete="off">
    <input type="hidden" name="csrf" value="<?= h($_SESSION['csrf']) ?>">
    <p class="ax-sub">Fill this in once. The database details are in Hostinger → Databases → MySQL Databases.</p>
    <label class="f">Database type<select name="driver"><option value="mysql">MySQL (Hostinger)</option><option value="sqlite">SQLite (testing on a computer only)</option></select></label>
    <div class="g2f"><label class="f">Database host<input type="text" name="db_host" value="localhost"></label>
    <label class="f">Database name<input type="text" name="db_name" placeholder="u123456_beciportal"></label>
    <label class="f">Database user<input type="text" name="db_user" placeholder="u123456_portal"></label>
    <label class="f">Database password<input type="password" name="db_pass"></label></div>
    <hr>
    <div class="g2f"><label class="f">Your name<input type="text" name="name" required placeholder="e.g. Bryan"></label>
    <label class="f">Your email (sign-in)<input type="text" name="email" required></label>
    <label class="f">Password (10+ characters)<input type="password" name="pass" required minlength="10"></label>
    <label class="f">Password again<input type="password" name="pass2" required minlength="10"></label></div>
    <label class="f">Support email shown to agencies<input type="text" name="support" value="partner@beciedu.com"></label>
    <?php if ($err): ?><p class="ax-msg"><?= h($err) ?></p><?php endif; ?>
    <button class="b p big" type="submit">Set up beciportal</button>
  </form>
  <?php endif; ?>
</div></main>
</body></html>
