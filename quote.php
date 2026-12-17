<?php
/* beciportal – a quotation as a printable page (Print → Save as PDF).
   quote.php?no=Q-2026-0001  or  quote.php?campus=…&course=…&room=…&start=…&weeks=…&students=…
   Signed-in agents and BECI staff can open it; a signed link (&s=…) from an email opens without signing in. */
require __DIR__ . '/lib/boot.php';
require __DIR__ . '/lib/quote.php';
if (!installed()) { header('Location: install.php'); exit; }
boot_web();
header('Cache-Control: no-store');
$args = $_GET; unset($args['s']);
$signed = isset($_GET['s']) && hash_equals(quote_sig($args), (string)$_GET['s']);
$m = me();
if (!$signed && (!$m || $m['role'] === 'student' || !in_array('quote', my_pages($m), true))) { header('Location: ./'); exit; }
$q = quote_build($_GET, $signed ? null : $m);
if (is_string($q)) { http_response_code(404); exit(h($q)); }
?><!DOCTYPE html>
<html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><meta name="robots" content="noindex, nofollow">
<title><?= h($q['no'] ?: 'Quotation') ?> · <?= h($q['course']) ?> · BECI</title>
<link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Inter:opsz,wght@14..32,300..800&display=swap">
<style>
body{margin:0;background:#eef2ef;font:15px/1.55 Inter,system-ui,sans-serif;padding:16px}
.bar{display:flex;gap:10px;justify-content:center;margin:6px 0 18px;flex-wrap:wrap}
.b{border:1px solid #d6ded9;background:#fff;border-radius:99px;padding:10px 18px;font:inherit;font-weight:700;cursor:pointer;text-decoration:none;color:#0f1f19}.b.p{background:#00873F;border-color:#00873F;color:#fff}
.pg{background:#fff;border-radius:18px;box-shadow:0 12px 34px rgba(0,0,0,.08);padding:18px;max-width:700px;margin:0 auto}
@media print{body{background:#fff;padding:0}.bar{display:none}.pg{box-shadow:none;padding:0}}
</style></head><body>
<div class="bar"><button class="b p" onclick="print()">Print / Save as PDF</button><?php if ($m && !$signed): ?><a class="b" href="./">Back to beciportal</a><?php endif; ?></div>
<div class="pg"><?= quote_html($q) ?></div>
</body></html>
