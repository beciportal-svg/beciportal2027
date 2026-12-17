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
<meta name="theme-color" content="#ffffff">
<meta name="color-scheme" content="light dark">
<link rel="preconnect" href="https://fonts.googleapis.com"><link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Inter:opsz,wght@14..32,300..800&family=Dancing+Script:wght@700&display=swap">
<link rel="stylesheet" href="assets/portal.css?v=<?= $v('portal.css') ?>">
<script>try{var t=localStorage.getItem('bp_theme');if(t==='dark'||t==='light')document.documentElement.setAttribute('data-theme',t)}catch(e){}</script>
</head>
<body>
<?php if (!$m): ?>
<main class="ax">
  <div class="ax-bg" aria-hidden="true"><img src="assets/signin-bg.webp" alt=""></div>
  <div class="ax-card" id="axc">
    <div class="ax-mabi" aria-hidden="true"><?= $MABI ?></div>
    <section id="inBox">
      <h1>Welcome to beciportal <span class="beta">Beta</span></h1>
      <p class="ax-sub">BECI's portal for partner agencies</p>
      <form id="lf" novalidate>
        <div class="ax-f one"><label for="em" class="ax-sr">Username</label><input type="text" id="em" autocomplete="username" placeholder="Username" required spellcheck="false" autocapitalize="none" autocorrect="off" autofocus></div>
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
        <input type="text" name="username" placeholder="Choose a username (for signing in)" required minlength="3" maxlength="40" autocapitalize="none" spellcheck="false" pattern="[A-Za-z0-9][A-Za-z0-9._-]{2,39}" title="3–40 letters or numbers; dot, dash and underscore are OK">
        <input type="email" name="email" placeholder="Email (so BECI can contact you)" required>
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
    post('login',{username:em.value.trim(),password:pw.value}).then(function(d){ if(d.ok){ c.classList.add('ok'); setTimeout(function(){ location.reload(); },380); } else fail(d.err||'Something went wrong.'); }).catch(function(){ fail('No connection. Please try again.'); }); });
  var flip=function(up){ $('inBox').hidden=up; $('upBox').hidden=!up; c.classList.remove('flip'); void c.offsetWidth; c.classList.add('flip'); (up?$('uf').agency:em).focus(); };
  $('toUp').addEventListener('click',function(){flip(true)}); $('toIn').addEventListener('click',function(){flip(false)});
  $('uf').addEventListener('submit',function(e){ e.preventDefault(); var f=e.target, b=$('upGo'); b.disabled=true; $('um').textContent='';
    post('signup',Object.fromEntries(new FormData(f))).then(function(d){ b.disabled=false; if(!d.ok){ $('um').textContent=d.err; return; }
      $('upBox').innerHTML='<h1>Request sent ✓</h1><p class="ax-sub"></p><button type="button" class="b big" onclick="location.reload()">Back to sign in</button>'; $('upBox').querySelector('.ax-sub').textContent=d.msg; })
    .catch(function(){ b.disabled=false; $('um').textContent='No connection. Please try again.'; }); });
})();
</script>
<?php else: ?>
<div class="shell">
<aside class="side" id="side" aria-label="Menu">
  <div class="sbrand"><img src="assets/logo-light.webp" alt="Api Beci International Language Academy" width="120" height="72"><b>Agency Portal</b><small>B2B Partner System</small></div>
  <nav class="snav" id="nav" aria-label="Sections"></nav>
  <svg class="mtn" viewBox="0 0 260 190" preserveAspectRatio="xMidYMax slice" aria-hidden="true"><defs>
    <linearGradient id="m1" x1="0" y1="0" x2="0" y2="1"><stop offset="0" stop-color="#3f6f93"/><stop offset="1" stop-color="#1b4466"/></linearGradient>
    <linearGradient id="m2" x1="0" y1="0" x2="0" y2="1"><stop offset="0" stop-color="#245375"/><stop offset="1" stop-color="#0e3150"/></linearGradient>
    <linearGradient id="m3" x1="0" y1="0" x2="0" y2="1"><stop offset="0" stop-color="#0f3352"/><stop offset="1" stop-color="#06213a"/></linearGradient>
    <linearGradient id="mist" x1="0" y1="0" x2="0" y2="1"><stop offset="0" stop-color="#9cc3e0" stop-opacity="0"/><stop offset=".6" stop-color="#9cc3e0" stop-opacity=".16"/><stop offset="1" stop-color="#9cc3e0" stop-opacity="0"/></linearGradient></defs>
    <path d="M0 96 L38 74 L62 82 L104 46 L128 58 L150 50 L196 80 L222 70 L260 88 V190 H0Z" fill="url(#m1)" opacity=".75"/>
    <rect x="0" y="80" width="260" height="44" fill="url(#mist)"/>
    <path d="M0 122 L26 108 L44 114 L70 96 L92 106 L118 92 L146 110 L172 100 L206 118 L232 108 L260 120 V190 H0Z" fill="url(#m2)"/>
    <path d="M0 148 L18 140 L30 146 L48 132 L60 140 L84 128 L100 138 L126 130 L150 144 L176 134 L196 146 L224 136 L260 150 V190 H0Z" fill="url(#m3)"/>
    </svg>
  <a class="ssup" id="supLink" href="#"><svg viewBox="0 0 24 24" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M4 14v-2a8 8 0 0 1 16 0v2"/><rect x="3" y="13.5" width="4" height="6" rx="1.6"/><rect x="17" y="13.5" width="4" height="6" rx="1.6"/><path d="M19 19.5a3 3 0 0 1-3 2.5h-2.5"/></svg><span><b>Partner Support</b><small id="supMail"><?= h(cfg('support')) ?></small></span><i aria-hidden="true">›</i></a>
</aside>
<div class="sdim" id="sdim" hidden></div>
<div class="mainc">
  <header class="top">
    <button type="button" class="ib hamb" id="hamb" aria-label="Open menu" aria-controls="side" aria-expanded="false"><svg viewBox="0 0 20 20" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round"><path d="M3.5 6h13M3.5 10h13M3.5 14h13"/></svg></button>
    <a class="ttl" href="#home">Agency Portal</a><span class="beta" title="Early version for testing">Beta</span>
    <span class="sp"></span>
    <div class="thm" id="thm" role="group" aria-label="Light or dark mode"></div>
    <div class="bellw"><button type="button" class="ib" id="bellBtn" aria-label="To-do and alerts" aria-expanded="false" aria-controls="bellP"><svg viewBox="0 0 20 20" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"><path d="M10 2.8a4.8 4.8 0 0 0-4.8 4.8v3L3.8 13.5h12.4L14.8 10.6v-3A4.8 4.8 0 0 0 10 2.8z"/><path d="M8 16a2.1 2.1 0 0 0 4 0"/></svg><i class="bdot" id="bellDot" hidden></i></button>
      <div class="bellp" id="bellP" hidden><div class="bellh"><b>To-do &amp; alerts</b><a href="#home" class="lnk">Dashboard ›</a></div><div id="bellL"></div></div></div>
    <span class="tsep" aria-hidden="true"></span>
    <div class="acc"><button class="accb" type="button" id="accBtn" aria-haspopup="menu" aria-expanded="false" aria-controls="accM"><span class="av" id="accAv">?</span><span class="an" id="meChip"></span><svg class="cv" viewBox="0 0 16 16" aria-hidden="true"><path d="M4 6l4 4 4-4" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"/></svg></button>
      <div class="accm" id="accM" role="menu" hidden>
        <div class="acch"><span class="av avbig" id="accAv2">?</span><div><b id="accName"></b><small id="accRole"></small></div></div>
        <button role="menuitem" type="button" data-go="un">Change my username</button>
        <button role="menuitem" type="button" data-go="pw">Change my password</button>
        <button role="menuitem" type="button" data-go="help">What can my account do?</button>
        <hr><button role="menuitem" type="button" id="outBtn" class="out">Sign out</button>
      </div></div>
  </header>
  <main id="view" tabindex="-1"><div class="sk"></div><div class="sk"></div></main>
</div></div>
<nav class="tabbar" id="tabbar" aria-label="Quick sections"></nav>
<button type="button" class="mbfab" id="mbFab" aria-label="Ask Mabi what your account can do"><span class="mbav"><?= $MABI ?></span></button>
<dialog id="dlg" class="sheet"><div id="dlgBody"></div></dialog>
<div id="toast" role="status" aria-live="polite"></div>
<script src="assets/portal.js?v=<?= $v('portal.js') ?>"></script>
<?php endif; ?>
</body>
</html>
