<?php
/* beciportal – the page people open. Signed out: the sign-in card. Signed in: the app (assets/portal.js draws every screen). */
require __DIR__ . '/lib/boot.php';
if (!installed()) { header('Location: install.php'); exit; }
boot_web();
header('Cache-Control: no-store');
$m = me();
$v = fn($f) => @filemtime(__DIR__ . '/assets/' . $f);
$MABI = @file_get_contents(__DIR__ . '/lib/mabi.html') ?: '';
?><!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
<meta name="robots" content="noindex, nofollow">
<meta name="csrf" content="<?= h($_SESSION['csrf']) ?>">
<title>beciportal</title>
<link rel="icon" href="favicon.ico" sizes="48x48"><link rel="icon" type="image/svg+xml" href="favicon.svg">
<meta name="theme-color" content="#121815">
<meta name="color-scheme" content="light dark">
<link rel="preconnect" href="https://fonts.googleapis.com"><link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Inter:opsz,wght@14..32,300..800&display=swap">
<link rel="stylesheet" href="assets/portal.css?v=<?= $v('portal.css') ?>">
</head>
<body>
<?php if (!$m): ?>
<main class="ax">
  <div class="ax-bg" aria-hidden="true"><img src="assets/signin-bg.webp" alt=""></div>
  <div class="ax-card" id="axc">
    <div class="ax-mabi" aria-hidden="true"><?= $MABI ?></div>
    <section id="inBox">
      <h1>Welcome to beciportal</h1>
      <p class="ax-sub">BECI's portal for partner agencies</p>
      <form id="lf" novalidate>
        <div class="ax-f one"><label for="em" class="ax-sr">Email</label><input type="email" id="em" autocomplete="username" placeholder="Email" required spellcheck="false" autofocus></div>
        <div class="ax-f"><label for="pw" class="ax-sr">Password</label><input type="password" id="pw" autocomplete="current-password" placeholder="Password" required spellcheck="false">
          <button type="button" id="eye" class="ax-eye" aria-label="Show password" aria-pressed="false"><svg viewBox="0 0 24 24" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path class="o" d="M2.5 12s3.5-6.5 9.5-6.5 9.5 6.5 9.5 6.5-3.5 6.5-9.5 6.5S2.5 12 2.5 12z"/><circle class="o" cx="12" cy="12" r="3"/><path class="x" d="M4 4l16 16"/></svg></button>
          <button type="submit" class="ax-go" id="go" aria-label="Sign in" disabled><svg class="ar" viewBox="0 0 24 24" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="M5 12h13M13 6l6 6-6 6"/></svg><span class="sp" aria-hidden="true"></span></button></div>
        <p class="ax-msg" id="lm" role="alert"></p>
      </form>
      <p class="ax-help">New partner agency? <button type="button" class="ax-link" id="toUp">Request an account</button><br>Forgot your password? Email <?= h(cfg('support')) ?></p>
    </section>
    <section id="upBox" hidden>
      <h1>Request an account</h1>
      <p class="ax-sub">BECI checks every new agency before it can sign in.</p>
      <form id="uf" class="upf">
        <input type="text" name="agency" placeholder="Agency name" required maxlength="160">
        <input type="text" name="country" placeholder="Country" required maxlength="80">
        <input type="text" name="name" placeholder="Your name" required maxlength="120">
        <input type="email" name="email" placeholder="Email (for signing in)" required>
        <input type="text" name="phone" placeholder="Phone / KakaoTalk / LINE (optional)" maxlength="60">
        <input type="password" name="password" placeholder="Choose a password (8+ characters)" required minlength="8">
        <p class="ax-msg" id="um" role="alert"></p>
        <button class="b p big" type="submit" id="upGo">Send request</button>
      </form>
      <p class="ax-help"><button type="button" class="ax-link" id="toIn">‹ Back to sign in</button></p>
    </section>
  </div>
</main>
<script>
(function(){
  var $=function(i){return document.getElementById(i)}, pw=$('pw'), em=$('em'), go=$('go'), eye=$('eye'), m=$('lm'), c=$('axc');
  var csrf=document.querySelector('meta[name=csrf]').content;
  var post=function(a,b){return fetch('api.php?a='+a,{method:'POST',headers:{'Content-Type':'application/json','X-CSRF':csrf},body:JSON.stringify(b),credentials:'same-origin'}).then(function(r){return r.json()})};
  var upd=function(){ go.disabled=!(pw.value&&em.value); c.classList.remove('bad'); m.textContent=''; };
  pw.addEventListener('input',upd); em.addEventListener('input',upd);
  eye.addEventListener('click',function(){ var on=pw.type==='password'; pw.type=on?'text':'password'; eye.classList.toggle('on',on); eye.setAttribute('aria-pressed',on?'true':'false'); eye.setAttribute('aria-label',on?'Hide password':'Show password'); pw.focus(); });
  $('lf').addEventListener('submit',function(e){ e.preventDefault(); if(go.disabled||go.classList.contains('busy')) return; go.classList.add('busy'); go.disabled=true; m.textContent=''; c.classList.remove('bad');
    var fail=function(t){ go.classList.remove('busy'); go.disabled=false; m.textContent=t; void c.offsetWidth; c.classList.add('bad'); pw.select(); };
    post('login',{email:em.value,password:pw.value}).then(function(d){ if(d.ok){ c.classList.add('ok'); setTimeout(function(){ location.reload(); },380); } else fail(d.err||'Something went wrong.'); }).catch(function(){ fail('No connection. Please try again.'); }); });
  var flip=function(up){ $('inBox').hidden=up; $('upBox').hidden=!up; c.classList.remove('flip'); void c.offsetWidth; c.classList.add('flip'); (up?$('uf').agency:em).focus(); };
  $('toUp').addEventListener('click',function(){flip(true)}); $('toIn').addEventListener('click',function(){flip(false)});
  $('uf').addEventListener('submit',function(e){ e.preventDefault(); var f=e.target, b=$('upGo'); b.disabled=true; $('um').textContent='';
    post('signup',Object.fromEntries(new FormData(f))).then(function(d){ b.disabled=false; if(!d.ok){ $('um').textContent=d.err; return; }
      $('upBox').innerHTML='<h1>Request sent ✓</h1><p class="ax-sub"></p><button type="button" class="b big" onclick="location.reload()">Back to sign in</button>'; $('upBox').querySelector('.ax-sub').textContent=d.msg; })
    .catch(function(){ b.disabled=false; $('um').textContent='No connection. Please try again.'; }); });
})();
</script>
<?php else: ?>
<div class="bar"><div class="in">
  <a class="t" href="#home" aria-label="beciportal home"><img src="assets/logo-light.webp" alt="" width="57" height="34"><span>Portal<small>Partner agencies</small></span></a>
  <nav class="nav" id="nav" aria-label="Sections"></nav>
  <span class="sp"></span>
  <div class="acc"><button class="accb" type="button" id="accBtn" aria-haspopup="menu" aria-expanded="false" aria-controls="accM"><span class="av" id="accAv">?</span><span class="an" id="meChip"></span><svg class="cv" viewBox="0 0 16 16" aria-hidden="true"><path d="M4 6l4 4 4-4" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"/></svg></button>
    <div class="accm" id="accM" role="menu" hidden>
      <div class="acch"><span class="av avbig" id="accAv2">?</span><div><b id="accName"></b><small id="accRole"></small></div></div>
      <button role="menuitem" type="button" data-go="pw">Change my password</button>
      <button role="menuitem" type="button" data-go="help">What can my account do?</button>
      <hr><button role="menuitem" type="button" id="outBtn" class="out">Sign out</button>
    </div></div>
</div><span class="stripe" aria-hidden="true"><i style="background:#008F4A"></i><i style="background:#8f1a23"></i><i style="background:#1f4f9a"></i></span></div>
<main id="view" tabindex="-1"><div class="sk"></div><div class="sk"></div></main>
<nav class="tabbar" id="tabbar" aria-label="Quick sections"></nav>
<button type="button" class="mbfab" id="mbFab" aria-label="Ask Mabi what your account can do"><span class="mbav"><?= $MABI ?></span></button>
<dialog id="dlg" class="sheet"><div id="dlgBody"></div></dialog>
<div id="toast" role="status" aria-live="polite"></div>
<script src="assets/portal.js?v=<?= $v('portal.js') ?>"></script>
<?php endif; ?>
</body>
</html>
