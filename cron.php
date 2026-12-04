<?php
/* beciportal – hourly job (optional). Hostinger → Advanced → Cron Jobs → PHP: /home/USER/public_html/cron.php  every hour.
   Syncs agencies and active students from EduCare. Only runs from the command line, never from a browser. */
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require __DIR__ . '/lib/boot.php';
date_default_timezone_set(cfg('timezone') ?: 'Asia/Manila');
if (!installed() || !educare_on()) exit(0);
$r = educare_sync();
echo date('Y-m-d H:i') . ' ' . json_encode($r) . "\n";
