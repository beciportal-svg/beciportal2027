<?php
/* beciportal – hourly job (optional). Hostinger → Advanced → Cron Jobs → PHP: /home/USER/public_html/cron.php  every hour.
   Syncs agencies and active students from EduCare. Only runs from the command line, never from a browser. */
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require __DIR__ . '/lib/boot.php';
date_default_timezone_set(cfg('timezone') ?: 'Asia/Manila');
if (!installed() || !educare_on()) exit(0);
$r = educare_sync();
echo date('Y-m-d H:i') . ' ' . json_encode($r) . "\n";

/* housekeeping: keep the database small and fast */
try {
    q('DELETE FROM activity WHERE created_at < ?', [date('Y-m-d H:i:s', strtotime('-13 months'))]);
    q('DELETE FROM tokens WHERE expires_at < ?', [now()]);
    q('DELETE FROM attempts WHERE until < ?', [date('Y-m-d H:i:s', time() - 86400)]);
    q("UPDATE holds SET status = 'expired' WHERE status = 'active' AND expires_at < ?", [now()]);
    foreach (glob(UPLOADS . '/cache/*') ?: [] as $f) if (is_file($f) && filemtime($f) < time() - 86400) @unlink($f);
} catch (Throwable $e) { fwrite(STDERR, 'housekeeping: ' . $e->getMessage() . "\n"); }

