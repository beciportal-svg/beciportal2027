<?php
/* beciportal – the page people open. Signed out: the sign-in card. Signed in: the app (assets/portal.js draws every screen). */
require __DIR__ . '/lib/boot.php';
if (!installed()) { header('Location: install.php'); exit; }
boot_web();
header('Cache-Control: no-store');
$m = me();
$v = fn($f) => @filemtime(__DIR__ . '/assets/' . $f);
$lv = max(array_map('filemtime', glob(__DIR__ . '/assets/lang/*.json') ?: [__FILE__]));
/* language picker (filled by assets/i18n.js) */
$LBTN = '<div class="lw" translate="no"><button type="button" class="lbtn" aria-haspopup="listbox" aria-expanded="false" aria-label="Language"><svg viewBox="0 0 20 20" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="1.6"><circle cx="10" cy="10" r="7.2"/><path d="M2.8 10h14.4M10 2.8c2.1 2.2 3 4.6 3 7.2s-.9 5-3 7.2c-2.1-2.2-3-4.6-3-7.2s.9-5 3-7.2z"/></svg><b class="lcode"></b></button><div class="lpop" role="listbox" hidden></div></div>';
$MABI = @file_get_contents(__DIR__ . '/lib/mabi.html') ?: '';
?><!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
<meta name="robots" content="noindex, nofollow">
<meta name="csrf" content="<?= h($_SESSION['csrf']) ?>">
<title>BECI Integrated System</title>
<link rel="icon" href="favicon.ico" sizes="48x48"><link rel="icon" type="image/svg+xml" href="favicon.svg">
<meta name="theme-color" content="#ffffff">
<meta name="color-scheme" content="light dark">
<link rel="preconnect" href="https://fonts.googleapis.com"><link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Inter:opsz,wght@14..32,300..800&display=swap">
<script src="assets/i18n.js?v=<?= $v('i18n.js') ?>" data-v="<?= $lv ?>"></script>
<link rel="stylesheet" href="assets/portal.css?v=<?= $v('portal.css') ?>">
<script>try{var t=localStorage.getItem('bp_theme');if(t==='dark'||t==='light')document.documentElement.setAttribute('data-theme',t)}catch(e){}
/* html.lt = the page is in light mode right now (for the light sidebar and the black logo) */
(function(){var r=document.documentElement,q=matchMedia('(prefers-color-scheme: dark)');function s(){var a=r.getAttribute('data-theme');r.classList.toggle('lt',a?a==='light':!q.matches)}s();try{q.addEventListener('change',s)}catch(e){q.addListener(s)}new MutationObserver(s).observe(r,{attributes:true,attributeFilter:['data-theme']})})();</script>
</head>
<body>
<?php if (!$m): ?>
<main class="ax">
  <div class="ax-lang"><?= $LBTN ?></div>
  <div class="ax-bg" aria-hidden="true"><img src="assets/signin-bg.webp" alt=""></div>
  <div class="ax-card" id="axc">
    <div class="ax-mabi" aria-hidden="true"><?= $MABI ?></div>
    <section id="inBox">
      <h1>BECI Integrated System <span class="beta">Beta</span></h1>
      <p class="ax-sub">One system for partner agencies, BECI staff and students</p>
      <form id="lf" novalidate>
        <div class="ax-f one"><label for="em" class="ax-sr">Username</label><input type="text" id="em" autocomplete="username" placeholder="Username" required spellcheck="false" autocapitalize="none" autocorrect="off" autofocus></div>
        <div class="ax-f"><label for="pw" class="ax-sr">Password</label><input type="password" id="pw" autocomplete="current-password" placeholder="Password" required spellcheck="false">
          <button type="button" id="eye" class="ax-eye" aria-label="Show password" aria-pressed="false"><svg viewBox="0 0 24 24" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path class="o" d="M2.5 12s3.5-6.5 9.5-6.5 9.5 6.5 9.5 6.5-3.5 6.5-9.5 6.5S2.5 12 2.5 12z"/><circle class="o" cx="12" cy="12" r="3"/><path class="x" d="M4 4l16 16"/></svg></button>
          <button type="submit" class="ax-go" id="go" aria-label="Sign in" disabled><svg class="ar" viewBox="0 0 24 24" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="M5 12h13M13 6l6 6-6 6"/></svg><span class="sp" aria-hidden="true"></span></button></div>
        <label class="ax-rm"><input type="checkbox" id="rm"><span class="ax-box" aria-hidden="true"></span><span>Remember me on this device <small>30 days · don't tick on a shared computer</small></span></label>
        <p class="ax-msg" id="lm" role="alert"><?= !empty($_SESSION['out']) && $_SESSION['out'] === 'idle' ? 'You were signed out after 30 minutes without activity. Please sign in again.' : '' ?></p><?php unset($_SESSION['out']); ?>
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
    post('login',{username:em.value.trim(),password:pw.value,remember:document.getElementById('rm').checked?1:0}).then(function(d){ if(d.ok){ c.classList.add('ok'); setTimeout(function(){ location.reload(); },180); } else fail(d.err||'Something went wrong.'); }).catch(function(){ fail('No connection. Please try again.'); }); });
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
  <div class="sbrand"><img class="lgd" src="assets/logo-white.webp" alt="Beci" width="420" height="310" loading="lazy"><img class="lgl" src="assets/logo-black.webp" alt="Beci" width="420" height="310" loading="lazy"><b>Integrated System</b><small></small></div>
  <nav class="snav" id="nav" aria-label="Sections"></nav>
  <svg class="mtn" viewBox="0 0 260 240" preserveAspectRatio="xMidYMax slice" aria-hidden="true"><defs>
<linearGradient id="h1" x1="0" y1="0" x2="0" y2="1"><stop offset="0" stop-color="#2f6286"/><stop offset="1" stop-color="#163d5e"/></linearGradient>
<linearGradient id="h2" x1="0" y1="0" x2="0" y2="1"><stop offset="0" stop-color="#1d4a6c"/><stop offset="1" stop-color="#0f3150"/></linearGradient>
<linearGradient id="h3" x1="0" y1="0" x2="0" y2="1"><stop offset="0" stop-color="#113553"/><stop offset="1" stop-color="#0a243d"/></linearGradient>
<linearGradient id="h4" x1="0" y1="0" x2="0" y2="1"><stop offset="0" stop-color="#0a2540"/><stop offset="1" stop-color="#061a2e"/></linearGradient>
<linearGradient id="mist" x1="0" y1="0" x2="0" y2="1"><stop offset="0" stop-color="#bcd9ef" stop-opacity="0"/><stop offset=".5" stop-color="#bcd9ef" stop-opacity=".18"/><stop offset="1" stop-color="#bcd9ef" stop-opacity="0"/></linearGradient>
<radialGradient id="moon" cx=".5" cy=".5" r=".5"><stop offset="0" stop-color="#fff6d8" stop-opacity=".95"/><stop offset=".35" stop-color="#ffe9a8" stop-opacity=".35"/><stop offset="1" stop-color="#ffe9a8" stop-opacity="0"/></radialGradient></defs>
<g class="stars"><circle cx="84.2" cy="15.5" r="0.5" class="st1"/><circle cx="213.5" cy="11.2" r="0.5" class="st3"/><circle cx="55.8" cy="10.5" r="1" class="st1"/><circle cx="62.6" cy="45.9" r="0.5" class="st3"/><circle cx="32.2" cy="21.0" r="0.5" class="st3"/><circle cx="152.2" cy="7.8" r="0.6" class="st1"/><circle cx="144.7" cy="14.1" r="1" class="st1"/><circle cx="140.6" cy="47.4" r="0.6" class="st1"/><circle cx="151.2" cy="52.6" r="0.8" class="st1"/><circle cx="142.4" cy="8.8" r="0.5" class="st3"/><circle cx="53.5" cy="55.7" r="1" class="st2"/><circle cx="121.1" cy="74.2" r="0.8" class="st2"/><circle cx="64.6" cy="17.7" r="0.6" class="st1"/><circle cx="149.4" cy="43.9" r="0.8" class="st3"/><circle cx="116.7" cy="50.3" r="0.5" class="st1"/><circle cx="133.1" cy="16.5" r="0.8" class="st1"/><circle cx="242.7" cy="36.0" r="0.5" class="st3"/><circle cx="149.0" cy="70.5" r="0.8" class="st2"/><circle cx="180.8" cy="49.2" r="1" class="st1"/><circle cx="218.4" cy="75.8" r="1" class="st3"/><circle cx="172.7" cy="8.6" r="0.8" class="st3"/><circle cx="150.3" cy="55.8" r="1" class="st2"/><circle cx="186.3" cy="71.4" r="0.8" class="st1"/><circle cx="244.6" cy="31.0" r="0.5" class="st2"/><circle cx="15.3" cy="62.4" r="0.6" class="st3"/><circle cx="64.4" cy="33.7" r="1" class="st1"/></g>
<circle cx="178" cy="62" r="24" fill="url(#moon)"/><circle cx="178" cy="62" r="6" fill="#fff4d2" opacity=".9"/>
<path d="M0 105.5 L4 103.7 L8 102.4 L12 101.8 L16 101.7 L20 102.1 L24 102.8 L28 103.7 L32 104.8 L36 105.8 L40 106.6 L44 107.3 L48 107.8 L52 108.0 L56 108.1 L60 108.1 L64 108.1 L68 108.2 L72 108.5 L76 109.0 L80 109.7 L84 110.7 L88 111.8 L92 113.1 L96 114.4 L100 115.6 L104 116.6 L108 117.3 L112 117.6 L116 117.4 L120 116.9 L124 116.1 L128 114.9 L132 113.7 L136 112.5 L140 111.4 L144 110.7 L148 110.5 L152 110.7 L156 111.5 L160 112.9 L164 114.7 L168 117.0 L172 119.5 L176 122.1 L180 124.7 L184 127.1 L188 129.2 L192 131.0 L196 132.3 L200 133.2 L204 133.7 L208 133.9 L212 133.9 L216 133.7 L220 133.6 L224 133.4 L228 133.4 L232 133.4 L236 133.5 L240 133.6 L244 133.6 L248 133.5 L252 133.1 L256 132.3 L260 131.2 V240 H0Z" fill="url(#h1)" opacity="0.8"/><path d="M32.7 94.9 L34.0 99.3 L33.3 99.3 L34.6 102.9 L33.5 102.9 L35.1 106.3 L30.3 106.3 L31.9 102.9 L30.8 102.9 L32.1 99.3 L31.4 99.3Z M40.6 97.5 L41.8 101.5 L41.1 101.5 L42.3 104.9 L41.3 104.9 L42.8 108.0 L38.4 108.0 L39.9 104.9 L38.8 104.9 L40.1 101.5 L39.4 101.5Z M70.5 98.8 L71.7 102.9 L71.0 102.9 L72.3 106.4 L71.2 106.4 L72.8 109.7 L68.2 109.7 L69.7 106.4 L68.6 106.4 L69.9 102.9 L69.2 102.9Z M98.0 102.7 L99.6 108.0 L98.7 108.0 L100.3 112.5 L98.9 112.5 L100.9 116.7 L95.0 116.7 L97.0 112.5 L95.6 112.5 L97.3 108.0 L96.3 108.0Z M103.6 107.7 L104.8 111.5 L104.1 111.5 L105.3 114.7 L104.3 114.7 L105.8 117.7 L101.5 117.7 L103.0 114.7 L101.9 114.7 L103.1 111.5 L102.5 111.5Z M111.4 104.4 L113.1 110.0 L112.1 110.0 L113.9 114.8 L112.4 114.8 L114.5 119.3 L108.2 119.3 L110.4 114.8 L108.9 114.8 L110.6 110.0 L109.6 110.0Z M143.5 101.0 L144.8 105.3 L144.0 105.3 L145.3 108.8 L144.2 108.8 L145.8 112.1 L141.1 112.1 L142.7 108.8 L141.6 108.8 L142.9 105.3 L142.2 105.3Z M179.0 113.8 L180.3 118.2 L179.6 118.2 L180.9 121.9 L179.8 121.9 L181.4 125.5 L176.5 125.5 L178.2 121.9 L177.0 121.9 L178.4 118.2 L177.6 118.2Z M185.3 118.3 L186.6 122.4 L185.9 122.4 L187.1 125.9 L186.0 125.9 L187.6 129.2 L183.0 129.2 L184.6 125.9 L183.5 125.9 L184.8 122.4 L184.0 122.4Z M260.4 119.4 L261.9 124.4 L261.0 124.4 L262.6 128.6 L261.3 128.6 L263.1 132.6 L257.6 132.6 L259.5 128.6 L258.2 128.6 L259.7 124.4 L258.8 124.4Z" fill="#1f4d70" opacity="0.8"/>
<rect class="mist m1" x="-260" y="118" width="780" height="40" fill="url(#mist)"/>
<path d="M0 146.5 L4 146.5 L8 146.4 L12 146.4 L16 146.7 L20 147.1 L24 147.8 L28 148.6 L32 149.4 L36 150.1 L40 150.6 L44 150.8 L48 150.7 L52 150.3 L56 149.7 L60 149.1 L64 148.5 L68 148.3 L72 148.4 L76 149.1 L80 150.2 L84 151.9 L88 154.0 L92 156.3 L96 158.6 L100 160.7 L104 162.5 L108 163.7 L112 164.4 L116 164.5 L120 164.0 L124 163.2 L128 162.0 L132 160.7 L136 159.5 L140 158.3 L144 157.3 L148 156.5 L152 155.8 L156 155.0 L160 154.2 L164 153.2 L168 151.9 L172 150.4 L176 148.6 L180 146.7 L184 144.8 L188 143.1 L192 141.7 L196 140.8 L200 140.4 L204 140.5 L208 141.3 L212 142.4 L216 143.8 L220 145.2 L224 146.5 L228 147.5 L232 148.1 L236 148.1 L240 147.7 L244 146.9 L248 145.7 L252 144.5 L256 143.3 L260 142.3 V240 H0Z" fill="url(#h2)" opacity="1"/><path d="M29.6 136.2 L31.3 141.7 L30.4 141.7 L32.1 146.3 L30.6 146.3 L32.7 150.7 L26.6 150.7 L28.7 146.3 L27.2 146.3 L28.9 141.7 L27.9 141.7Z M81.4 132.4 L83.8 140.3 L82.4 140.3 L84.9 147.0 L82.8 147.0 L85.8 153.3 L77.0 153.3 L80.0 147.0 L77.9 147.0 L80.3 140.3 L78.9 140.3Z M101.6 146.9 L103.6 153.2 L102.5 153.2 L104.4 158.5 L102.7 158.5 L105.1 163.5 L98.2 163.5 L100.5 158.5 L98.8 158.5 L100.8 153.2 L99.7 153.2Z M102.7 149.7 L104.3 155.0 L103.4 155.0 L105.0 159.5 L103.6 159.5 L105.6 163.6 L99.8 163.6 L101.7 159.5 L100.4 159.5 L102.0 155.0 L101.1 155.0Z M103.3 146.5 L105.4 153.3 L104.2 153.3 L106.3 159.0 L104.5 159.0 L107.1 164.3 L99.6 164.3 L102.1 159.0 L100.3 159.0 L102.4 153.3 L101.2 153.3Z M118.4 152.1 L120.0 157.4 L119.1 157.4 L120.7 161.8 L119.3 161.8 L121.3 165.9 L115.5 165.9 L117.5 161.8 L116.1 161.8 L117.7 157.4 L116.8 157.4Z M125.0 147.4 L127.1 154.1 L125.9 154.1 L128.0 159.7 L126.2 159.7 L128.7 165.0 L121.4 165.0 L123.9 159.7 L122.1 159.7 L124.2 154.1 L123.0 154.1Z M145.9 141.7 L147.9 148.3 L146.8 148.3 L148.8 153.8 L147.0 153.8 L149.5 159.0 L142.3 159.0 L144.7 153.8 L143.0 153.8 L145.0 148.3 L143.9 148.3Z M159.4 136.2 L161.9 144.0 L160.5 144.0 L162.9 150.6 L160.8 150.6 L163.8 156.8 L155.1 156.8 L158.0 150.6 L156.0 150.6 L158.4 144.0 L157.0 144.0Z M171.5 134.8 L173.6 141.6 L172.4 141.6 L174.5 147.4 L172.7 147.4 L175.3 152.7 L167.8 152.7 L170.3 147.4 L168.5 147.4 L170.6 141.6 L169.4 141.6Z M178.4 135.6 L180.0 140.7 L179.1 140.7 L180.7 145.1 L179.3 145.1 L181.2 149.1 L175.5 149.1 L177.5 145.1 L176.1 145.1 L177.7 140.7 L176.8 140.7Z M194.3 128.2 L196.0 133.8 L195.0 133.8 L196.7 138.5 L195.2 138.5 L197.3 142.9 L191.2 142.9 L193.3 138.5 L191.8 138.5 L193.5 133.8 L192.5 133.8Z M226.3 133.0 L228.1 139.1 L227.1 139.1 L229.0 144.3 L227.3 144.3 L229.6 149.1 L222.9 149.1 L225.2 144.3 L223.6 144.3 L225.5 139.1 L224.4 139.1Z M229.4 131.9 L231.5 138.7 L230.3 138.7 L232.5 144.5 L230.6 144.5 L233.2 149.9 L225.6 149.9 L228.2 144.5 L226.4 144.5 L228.5 138.7 L227.3 138.7Z M250.7 126.8 L253.1 134.6 L251.7 134.6 L254.1 141.2 L252.0 141.2 L255.0 147.4 L246.3 147.4 L249.3 141.2 L247.2 141.2 L249.6 134.6 L248.2 134.6Z M251.1 129.1 L253.2 135.9 L252.0 135.9 L254.1 141.6 L252.3 141.6 L254.8 146.9 L247.4 146.9 L249.9 141.6 L248.1 141.6 L250.2 135.9 L249.0 135.9Z" fill="#143e5f" opacity="1"/>
<rect class="mist m2" x="-260" y="156" width="780" height="34" fill="url(#mist)"/>
<path d="M0 186.4 L4 186.3 L8 186.3 L12 186.5 L16 187.1 L20 188.1 L24 189.5 L28 191.1 L32 192.6 L36 194.0 L40 194.9 L44 195.1 L48 194.8 L52 193.7 L56 192.1 L60 190.2 L64 188.2 L68 186.2 L72 184.6 L76 183.3 L80 182.3 L84 181.7 L88 181.2 L92 180.7 L96 180.2 L100 179.4 L104 178.6 L108 177.7 L112 177.0 L116 176.4 L120 176.3 L124 176.6 L128 177.4 L132 178.5 L136 179.8 L140 181.1 L144 182.1 L148 182.8 L152 182.9 L156 182.5 L160 181.6 L164 180.5 L168 179.3 L172 178.2 L176 177.6 L180 177.4 L184 177.7 L188 178.4 L192 179.5 L196 180.7 L200 182.0 L204 183.1 L208 183.9 L212 184.7 L216 185.3 L220 185.9 L224 186.7 L228 187.7 L232 189.0 L236 190.5 L240 192.1 L244 193.6 L248 194.8 L252 195.5 L256 195.6 L260 195.0 V240 H0Z" fill="url(#h3)" opacity="1"/><path d="M26.9 175.7 L28.9 182.1 L27.8 182.1 L29.8 187.6 L28.1 187.6 L30.5 192.7 L23.3 192.7 L25.8 187.6 L24.1 187.6 L26.1 182.1 L24.9 182.1Z M34.6 171.3 L37.6 180.9 L35.9 180.9 L38.9 189.0 L36.3 189.0 L39.9 196.6 L29.3 196.6 L32.9 189.0 L30.4 189.0 L33.3 180.9 L31.6 180.9Z M51.0 174.9 L53.5 183.2 L52.1 183.2 L54.6 190.1 L52.5 190.1 L55.6 196.6 L46.4 196.6 L49.5 190.1 L47.4 190.1 L49.9 183.2 L48.4 183.2Z M75.9 160.5 L78.9 170.3 L77.2 170.3 L80.3 178.6 L77.6 178.6 L81.3 186.4 L70.4 186.4 L74.1 178.6 L71.5 178.6 L74.6 170.3 L72.8 170.3Z M79.6 164.9 L81.9 172.5 L80.6 172.5 L82.9 178.8 L80.9 178.8 L83.8 184.8 L75.4 184.8 L78.2 178.8 L76.2 178.8 L78.6 172.5 L77.2 172.5Z M92.9 164.4 L95.1 171.4 L93.9 171.4 L96.0 177.3 L94.2 177.3 L96.8 182.8 L89.1 182.8 L91.7 177.3 L89.8 177.3 L92.0 171.4 L90.8 171.4Z M123.1 157.2 L125.7 165.5 L124.2 165.5 L126.8 172.5 L124.5 172.5 L127.7 179.1 L118.5 179.1 L121.6 172.5 L119.4 172.5 L122.0 165.5 L120.5 165.5Z M124.3 157.7 L126.8 165.9 L125.4 165.9 L127.9 172.8 L125.7 172.8 L128.8 179.2 L119.7 179.2 L122.8 172.8 L120.7 172.8 L123.2 165.9 L121.7 165.9Z M124.7 156.5 L127.5 165.2 L125.9 165.2 L128.6 172.6 L126.3 172.6 L129.6 179.5 L119.9 179.5 L123.2 172.6 L120.9 172.6 L123.6 165.2 L122.0 165.2Z M126.8 157.1 L129.5 165.7 L127.9 165.7 L130.6 173.0 L128.3 173.0 L131.6 179.8 L122.0 179.8 L125.3 173.0 L123.0 173.0 L125.7 165.7 L124.1 165.7Z M134.4 157.5 L137.3 166.9 L135.6 166.9 L138.5 174.8 L136.0 174.8 L139.6 182.2 L129.2 182.2 L132.7 174.8 L130.2 174.8 L133.1 166.9 L131.5 166.9Z M168.3 157.8 L171.2 167.0 L169.5 167.0 L172.4 174.8 L169.9 174.8 L173.4 182.1 L163.2 182.1 L166.7 174.8 L164.2 174.8 L167.1 167.0 L165.4 167.0Z M180.9 161.4 L183.1 168.3 L181.9 168.3 L184.0 174.1 L182.2 174.1 L184.7 179.6 L177.1 179.6 L179.7 174.1 L177.9 174.1 L180.0 168.3 L178.8 168.3Z M181.5 161.0 L183.7 168.1 L182.4 168.1 L184.6 174.1 L182.7 174.1 L185.4 179.7 L177.6 179.7 L180.2 174.1 L178.3 174.1 L180.5 168.1 L179.3 168.1Z M194.4 162.3 L196.8 170.0 L195.4 170.0 L197.8 176.6 L195.8 176.6 L198.7 182.7 L190.1 182.7 L193.0 176.6 L191.0 176.6 L193.4 170.0 L192.0 170.0Z M196.9 159.2 L199.8 168.6 L198.2 168.6 L201.1 176.6 L198.6 176.6 L202.1 184.0 L191.7 184.0 L195.2 176.6 L192.7 176.6 L195.7 168.6 L194.0 168.6Z M199.2 165.7 L201.3 172.6 L200.1 172.6 L202.2 178.4 L200.4 178.4 L203.0 183.9 L195.4 183.9 L198.0 178.4 L196.1 178.4 L198.3 172.6 L197.0 172.6Z M241.0 173.7 L243.5 181.8 L242.1 181.8 L244.6 188.7 L242.4 188.7 L245.5 195.1 L236.5 195.1 L239.6 188.7 L237.4 188.7 L239.9 181.8 L238.5 181.8Z M251.1 174.3 L254.0 183.4 L252.4 183.4 L255.2 191.1 L252.8 191.1 L256.2 198.3 L246.1 198.3 L249.5 191.1 L247.1 191.1 L249.9 183.4 L248.3 183.4Z M258.1 171.7 L261.2 181.9 L259.4 181.9 L262.6 190.5 L259.9 190.5 L263.7 198.6 L252.4 198.6 L256.2 190.5 L253.5 190.5 L256.7 181.9 L254.9 181.9Z" fill="#0c2d4a" opacity="1"/>
<path d="M0 206.8 L4 207.7 L8 208.5 L12 209.0 L16 209.2 L20 209.2 L24 209.3 L28 209.4 L32 209.8 L36 210.4 L40 211.1 L44 211.7 L48 212.0 L52 212.0 L56 211.6 L60 211.0 L64 210.4 L68 210.1 L72 210.2 L76 210.9 L80 212.2 L84 213.7 L88 215.4 L92 216.9 L96 218.0 L100 218.5 L104 218.6 L108 218.3 L112 217.8 L116 217.4 L120 217.0 L124 216.7 L128 216.4 L132 216.0 L136 215.2 L140 214.1 L144 212.7 L148 211.1 L152 209.6 L156 208.5 L160 207.8 L164 207.8 L168 208.3 L172 209.1 L176 210.0 L180 210.7 L184 211.1 L188 210.9 L192 210.4 L196 209.7 L200 208.9 L204 208.4 L208 208.1 L212 208.1 L216 208.2 L220 208.4 L224 208.5 L228 208.4 L232 208.1 L236 207.8 L240 207.7 L244 208.0 L248 208.9 L252 210.2 L256 212.0 L260 214.0 V240 H0Z" fill="url(#h4)" opacity="1"/><path d="M17.6 181.2 L21.3 193.3 L19.2 193.3 L22.9 203.5 L19.7 203.5 L24.3 213.0 L10.9 213.0 L15.4 203.5 L12.2 203.5 L16.0 193.3 L13.8 193.3Z M23.4 185.2 L26.6 195.6 L24.8 195.6 L28.0 204.3 L25.2 204.3 L29.1 212.5 L17.6 212.5 L21.5 204.3 L18.8 204.3 L22.0 195.6 L20.2 195.6Z M47.9 194.4 L50.3 202.0 L48.9 202.0 L51.3 208.4 L49.2 208.4 L52.1 214.4 L43.7 214.4 L46.6 208.4 L44.5 208.4 L46.9 202.0 L45.5 202.0Z M86.5 187.6 L90.1 199.3 L88.1 199.3 L91.7 209.2 L88.6 209.2 L93.0 218.5 L80.0 218.5 L84.4 209.2 L81.3 209.2 L85.0 199.3 L82.9 199.3Z M88.3 194.3 L91.1 203.5 L89.5 203.5 L92.3 211.2 L89.9 211.2 L93.3 218.4 L83.2 218.4 L86.6 211.2 L84.2 211.2 L87.1 203.5 L85.4 203.5Z M89.7 191.7 L92.9 202.2 L91.1 202.2 L94.3 211.1 L91.5 211.1 L95.5 219.4 L83.9 219.4 L87.8 211.1 L85.0 211.1 L88.3 202.2 L86.4 202.2Z M122.0 190.4 L125.5 201.8 L123.5 201.8 L127.0 211.4 L124.0 211.4 L128.3 220.4 L115.7 220.4 L120.0 211.4 L116.9 211.4 L120.5 201.8 L118.5 201.8Z M122.6 197.9 L125.1 206.1 L123.6 206.1 L126.2 212.9 L124.0 212.9 L127.1 219.4 L118.1 219.4 L121.1 212.9 L119.0 212.9 L121.5 206.1 L120.0 206.1Z M125.4 194.9 L128.3 204.3 L126.6 204.3 L129.5 212.2 L127.0 212.2 L130.5 219.6 L120.2 219.6 L123.7 212.2 L121.2 212.2 L124.1 204.3 L122.5 204.3Z M158.2 183.0 L161.5 193.8 L159.6 193.8 L163.0 202.9 L160.1 202.9 L164.2 211.5 L152.2 211.5 L156.3 202.9 L153.4 202.9 L156.7 193.8 L154.8 193.8Z M189.8 191.0 L192.4 199.5 L190.9 199.5 L193.6 206.7 L191.3 206.7 L194.5 213.4 L185.1 213.4 L188.3 206.7 L186.0 206.7 L188.7 199.5 L187.2 199.5Z M207.8 181.1 L211.4 192.7 L209.3 192.7 L212.9 202.6 L209.8 202.6 L214.2 211.8 L201.3 211.8 L205.7 202.6 L202.6 202.6 L206.2 192.7 L204.1 192.7Z M212.7 185.9 L215.7 195.5 L214.0 195.5 L216.9 203.5 L214.4 203.5 L218.0 211.1 L207.4 211.1 L211.0 203.5 L208.5 203.5 L211.4 195.5 L209.7 195.5Z M257.2 188.3 L260.4 198.8 L258.6 198.8 L261.8 207.6 L259.0 207.6 L263.0 215.9 L251.4 215.9 L255.3 207.6 L252.5 207.6 L255.8 198.8 L253.9 198.8Z" fill="#071d33" opacity="1"/>
</svg>
  <a class="ssup" id="supLink" href="#"><svg viewBox="0 0 24 24" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M4 14v-2a8 8 0 0 1 16 0v2"/><rect x="3" y="13.5" width="4" height="6" rx="1.6"/><rect x="17" y="13.5" width="4" height="6" rx="1.6"/><path d="M19 19.5a3 3 0 0 1-3 2.5h-2.5"/></svg><span><b>Partner Support</b><small id="supMail"><?= h(cfg('support')) ?></small></span><i aria-hidden="true">›</i></a>
</aside>
<div class="sdim" id="sdim" hidden></div>
<div class="mainc">
  <header class="top">
    <button type="button" class="ib hamb" id="hamb" aria-label="Open menu" aria-controls="side" aria-expanded="false"><svg viewBox="0 0 20 20" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round"><path d="M3.5 6h13M3.5 10h13M3.5 14h13"/></svg></button>
    <a class="ttl" href="#home"><span class="ttlb">BECI</span>Integrated System</a><span class="beta" title="Early version for testing">Beta</span>
    <span class="sp"></span>
 <?= $LBTN ?>
    <div class="thm" id="thm" role="group" aria-label="Light or dark mode"></div>
    <div class="bellw"><button type="button" class="ib" id="bellBtn" aria-label="To-do and alerts" aria-expanded="false" aria-controls="bellP"><svg viewBox="0 0 20 20" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"><path d="M10 2.8a4.8 4.8 0 0 0-4.8 4.8v3L3.8 13.5h12.4L14.8 10.6v-3A4.8 4.8 0 0 0 10 2.8z"/><path d="M8 16a2.1 2.1 0 0 0 4 0"/></svg><i class="bdot" id="bellDot" hidden></i></button>
      <div class="bellp" id="bellP" hidden><div class="bellh"><b>To-do &amp; alerts</b><a href="#home" class="lnk">Dashboard ›</a></div><div id="bellL"></div></div></div>
    <span class="tsep" aria-hidden="true"></span>
    <div class="acc"><button class="accb" type="button" id="accBtn" aria-haspopup="menu" aria-expanded="false" aria-controls="accM"><span class="av" id="accAv">?</span><span class="an" id="meChip"></span><svg class="cv" viewBox="0 0 16 16" aria-hidden="true"><path d="M4 6l4 4 4-4" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"/></svg></button>
      <div class="accm" id="accM" role="menu" hidden>
        <div class="acch"><button type="button" class="avbtn" data-go="profile" aria-label="My profile"><span class="av avbig" id="accAv2">?</span><i aria-hidden="true">📷</i></button><div><b id="accName"></b><small id="accRole"></small></div></div>
        <button role="menuitem" type="button" data-go="profile"><span aria-hidden="true">👤</span>My profile</button>
        <button role="menuitem" type="button" data-go="help"><span aria-hidden="true">🔑</span>What can my account do?</button>
        <hr><button role="menuitem" type="button" id="outBtn" class="out">Sign out</button>
      </div></div>
  </header>
  <main id="view" tabindex="-1"><div class="sk"></div><div class="sk"></div></main>
</div></div>
<nav class="tabbar" id="tabbar" aria-label="Quick sections"></nav>
<button type="button" class="mbfab" id="mbFab" aria-label="Ask Mabi"><span class="mbav"><?= $MABI ?></span></button>
<dialog id="dlg" class="sheet"><div id="dlgBody"></div></dialog>
<div id="toast" role="status" aria-live="polite"></div>
<script src="assets/portal.js?v=<?= $v('portal.js') ?>"></script>
<?php endif; ?>
</body>
</html>
