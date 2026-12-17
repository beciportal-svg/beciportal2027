<?php
/* beciportal – one invoice as a printable page (Print → Save as PDF). invoice.php?id=… */
require __DIR__ . '/lib/boot.php';
if (!installed()) { header('Location: install.php'); exit; }
boot_web();
header('Cache-Control: no-store');
$m = me();
if (!$m || $m['role'] === 'student' || !in_array('invoices', my_pages($m), true)) { header('Location: ./'); exit; }
$i = one('SELECT i.*, s.name AS student, s.no AS sno, s.campus, s.start_date, s.end_date, a.name AS agency, a.email AS aemail, a.country FROM invoices i JOIN students s ON s.id = i.student_id JOIN agencies a ON a.id = i.agency_id WHERE i.id = ?', [(int)($_GET['id'] ?? 0)]);
if (!$i || ($m['role'] === 'agent' && (int)$i['agency_id'] !== (int)$m['agency_id'])) { http_response_code(404); exit('Invoice not found.'); }
$lines = json_decode($i['lines_json'], true) ?: [];
$d = fn($x) => $x ? date('M j, Y', strtotime($x)) : '—';
$usd = fn($n) => '$' . number_format((float)$n, 2);
?><!DOCTYPE html>
<html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><meta name="robots" content="noindex, nofollow">
<title><?= h($i['no']) ?> · <?= h($i['student']) ?></title>
<link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Inter:opsz,wght@14..32,300..800&display=swap">
<style>
body{margin:0;background:#eef2ef;font:14.5px/1.55 Inter,system-ui,sans-serif;color:#0f1f19}
.pg{max-width:820px;margin:24px auto;background:#fff;border-radius:18px;box-shadow:0 12px 34px rgba(0,0,0,.08);overflow:hidden}
.stripe{display:flex;height:5px}.stripe i{flex:1}
.in{padding:36px 44px}
.hd{display:flex;justify-content:space-between;align-items:flex-start;gap:20px;flex-wrap:wrap}
.hd img{height:46px;background:#121815;border-radius:10px;padding:6px 10px}
h1{margin:0;font-size:30px;letter-spacing:-.02em}
.st{display:inline-block;margin-top:6px;font-weight:800;font-size:11px;letter-spacing:.05em;padding:4px 10px;border-radius:99px;text-transform:uppercase}
.st.unpaid{background:#fff3d6;color:#8a5d00}.st.paid{background:#e3f2ea;color:#00873F}
.mut{color:#5a6a63;font-size:13px}
.two{display:grid;grid-template-columns:1fr 1fr;gap:20px;margin:28px 0}
.two b{display:block}.kv{display:flex;justify-content:space-between;gap:10px}.kv span{color:#5a6a63}
table{width:100%;border-collapse:collapse;margin-top:6px}th{text-align:left;font-size:12px;color:#5a6a63;font-weight:700;padding:10px 0;border-bottom:1.5px solid #0f1f19}
td{padding:12px 0;border-bottom:1px solid #e2e9e3}.r{text-align:right;white-space:nowrap}
.tot{display:flex;justify-content:flex-end;align-items:center;gap:24px;margin-top:16px;font-size:16px}.tot b{font-size:28px;color:#00873F;letter-spacing:-.02em}
.bank{white-space:pre-line;background:#f3f6f4;border-radius:14px;padding:14px 16px;margin-top:26px;font-size:13.5px}
.bar{display:flex;gap:10px;justify-content:center;margin:18px}.b{border:1px solid #d6ded9;background:#fff;border-radius:99px;padding:10px 18px;font:inherit;font-weight:700;cursor:pointer;text-decoration:none;color:#0f1f19}.b.p{background:#00873F;border-color:#00873F;color:#fff}
@media(max-width:600px){.in{padding:24px 20px}.two{grid-template-columns:1fr}}
@media print{body{background:#fff}.pg{box-shadow:none;margin:0;border-radius:0;max-width:none}.bar{display:none}}
</style></head><body>
<div class="bar"><button class="b p" onclick="print()">Print / Save as PDF</button><a class="b" href="./#invoices">Back to beciportal</a></div>
<div class="pg"><span class="stripe"><i style="background:#008F4A"></i><i style="background:#8f1a23"></i><i style="background:#1f4f9a"></i></span><div class="in">
  <div class="hd"><div><img src="assets/logo-light.webp" alt="BECI"><p class="mut" style="margin:8px 0 0"><?= h(cfg('school')) ?><br><?= h(cfg('address')) ?><br><?= h(cfg('support')) ?></p></div>
    <div style="text-align:right"><h1>Invoice</h1><span class="st <?= h($i['status']) ?>"><?= h($i['status']) ?></span></div></div>
  <div class="two">
    <div><span class="mut">Bill to</span><b><?= h($i['agency']) ?></b><span class="mut"><?= h($i['country']) ?><?= $i['aemail'] ? ' · ' . h($i['aemail']) : '' ?></span>
      <p style="margin:10px 0 0">Student: <b style="display:inline"><?= h($i['student']) ?></b> (<?= h($i['sno']) ?>)<br><?= h($i['campus']) ?> Campus · <?= $d($i['start_date']) ?> – <?= $d($i['end_date']) ?></p></div>
    <div><div class="kv"><span>Invoice no.</span><b><?= h($i['no']) ?></b></div><div class="kv"><span>Issued</span><b><?= $d($i['issue_date']) ?></b></div><div class="kv"><span>Due</span><b><?= $d($i['due_date']) ?></b></div><?php if ($i['paid_at']): ?><div class="kv"><span>Paid</span><b><?= $d($i['paid_at']) ?></b></div><?php endif; ?></div>
  </div>
  <table><thead><tr><th>Description</th><th class="r">Amount (USD)</th></tr></thead><tbody>
  <?php foreach ($lines as $l): ?><tr><td><?= h($l[0]) ?></td><td class="r"><?= $usd($l[1]) ?></td></tr><?php endforeach; ?>
  </tbody></table>
  <div class="tot"><span>Total due</span><b><?= $usd($i['total']) ?></b></div>
  <?php if (trim((string)setting('bank', '')) !== ''): ?><div class="bank"><b>Payment details</b><br><?= h(setting('bank')) ?></div><?php endif; ?>
  <p class="mut" style="margin-top:22px">Please write the invoice number <?= h($i['no']) ?> on your remittance. Thank you for sending your students to BECI.</p>
</div></div>
</body></html>
