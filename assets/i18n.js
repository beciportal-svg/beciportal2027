/* beciportal – translation.
   The app is written in English. This file swaps what people see into their language, as the screen is drawn:
   - whole sentences (with their bold words and links) are translated as one, so word order is right,
   - numbers are kept ("{n} beds free" → "빈 침대 {n}개"),
   - dates use the language's own format,
   - names, agencies, courses and rooms (data) stay as they are.
   Translations live in assets/lang/<code>.json. Missing ones simply stay in English. */
(function () {
  const LANGS = { en: 'English', ko: '한국어', ja: '日本語', tw: '繁體中文', zh: '简体中文', vi: 'Tiếng Việt', mn: 'Монгол' };
  const LOC = { en: 'en-US', ko: 'ko-KR', ja: 'ja-JP', tw: 'zh-TW', zh: 'zh-CN', vi: 'vi-VN', mn: 'mn-MN' };
  /* Which language?
     1. the one the person picked with 🌐 (bp_lang), until they pick "Automatic" again
     2. after sign-in: the account's country (agency country; a sales manager's first country) – bp_lang_c
     3. before sign-in: the device's time zone (Seoul → 한국어 …), then the device language
     4. English */
  const CTRY = [[/korea/, 'ko'], [/japan/, 'ja'], [/taiwan|hong ?kong|macau|macao/, 'tw'], [/china|prc/, 'zh'], [/viet/, 'vi'], [/mongol/, 'mn']];
  const TZ = { 'Asia/Seoul': 'ko', 'Asia/Tokyo': 'ja', 'Asia/Taipei': 'tw', 'Asia/Hong_Kong': 'tw', 'Asia/Macau': 'tw', 'Asia/Shanghai': 'zh', 'Asia/Chongqing': 'zh', 'Asia/Harbin': 'zh', 'Asia/Urumqi': 'zh',
    'Asia/Ho_Chi_Minh': 'vi', 'Asia/Saigon': 'vi', 'Asia/Ulaanbaatar': 'mn', 'Asia/Ulan_Bator': 'mn', 'Asia/Hovd': 'mn', 'Asia/Choibalsan': 'mn' };
  const get = k => { try { return localStorage.getItem(k); } catch (e) { return null; } }, put = (k, v) => { try { v == null ? localStorage.removeItem(k) : localStorage.setItem(k, v); } catch (e) {} };
  const device = () => { let z = ''; try { z = Intl.DateTimeFormat().resolvedOptions().timeZone || ''; } catch (e) {} if (TZ[z]) return TZ[z];
    const n = (navigator.language || 'en').toLowerCase(); if (n.startsWith('ko')) return 'ko'; if (n.startsWith('ja')) return 'ja'; if (n.startsWith('vi')) return 'vi'; if (n.startsWith('mn')) return 'mn';
    if (n.startsWith('zh')) return /tw|hk|mo|hant/.test(n) ? 'tw' : 'zh'; return 'en'; };
  const auto = () => { const c = get('bp_lang_c'); return c && LANGS[c] ? c : device(); };
  const pick = () => { const s = get('bp_lang'); return s && LANGS[s] ? s : auto(); };
  const L = pick(); let D = null, P = [], SEP = ', ';
  const I18N = window.I18N = { lang: L, langs: LANGS, manual: !!(get('bp_lang') && LANGS[get('bp_lang')]),
    set(l) { put('bp_lang', l === 'auto' ? null : l); location.reload(); },
    /* called after sign-in with the account's country; true = page reloads into that language */
    fromCountry(c) { c = String(c || '').toLowerCase(); const hit = CTRY.find(([r]) => r.test(c)); const l = hit ? hit[1] : (c ? 'en' : null);
      if (l == null) { if (get('bp_lang_c')) { put('bp_lang_c', null); } return false; }
      if (get('bp_lang_c') === l) return false; put('bp_lang_c', l); if (!I18N.manual && l !== L) { location.reload(); return true; } return false; },
    t: s => s };
  document.documentElement.lang = LOC[L].slice(0, 2) === 'zh' ? LOC[L] : LOC[L].slice(0, 2);
  /* the 🌐 button (sign-in page and top bar) */
  const CODE = { en: 'EN', ko: 'KR', ja: 'JP', tw: 'TW', zh: 'CN', vi: 'VN', mn: 'MN' };
  const AUTO = { en: 'Automatic', ko: '자동', ja: '自動', tw: '自動', zh: '自动', vi: 'Tự động', mn: 'Автомат' };
  const closeAll = () => document.querySelectorAll('.lw .lpop').forEach(p => { p.hidden = true; p.previousElementSibling.setAttribute('aria-expanded', 'false'); });
  const fill = () => document.querySelectorAll('.lw').forEach(w => { if (w.dataset.ok) return; w.dataset.ok = 1;
    const btn = w.querySelector('.lbtn'), pop = w.querySelector('.lpop'); w.querySelector('.lcode').textContent = CODE[L];
    const a = auto(), row = (k, code, label, sub, on) => `<button type="button" role="option" data-l="${k}" aria-selected="${on}"><em>${code}</em><span lang="${LOC[k] ? LOC[k] : LOC[L]}">${label}</span>${sub ? `<small>${sub}</small>` : ''}${on ? '<i aria-hidden="true">✓</i>' : ''}</button>`;
    pop.innerHTML = row('auto', 'A', AUTO[L], CODE[a], !I18N.manual) + '<hr>' + Object.keys(LANGS).map(k => row(k, CODE[k], LANGS[k], '', I18N.manual && k === L)).join('');
    btn.addEventListener('click', e => { e.stopPropagation(); const o = pop.hidden; closeAll(); pop.hidden = !o; btn.setAttribute('aria-expanded', String(o)); if (o) (pop.querySelector('[aria-selected=true]') || pop.firstChild).focus(); });
    pop.addEventListener('click', e => { const b = e.target.closest('[data-l]'); if (!b) return; const k = b.dataset.l;
      if ((k === 'auto' && !I18N.manual) || (k === L && I18N.manual)) return closeAll(); I18N.set(k); });
    pop.addEventListener('keydown', e => { const bs = [...pop.querySelectorAll('button')], i = bs.indexOf(document.activeElement);
      if (e.key === 'ArrowDown' || e.key === 'ArrowUp') { e.preventDefault(); bs[(i + (e.key === 'ArrowDown' ? 1 : bs.length - 1)) % bs.length].focus(); }
      if (e.key === 'Escape') { closeAll(); btn.focus(); } }); });
  document.addEventListener('click', e => { if (!e.target.closest('.lw')) closeAll(); });
  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', fill); else fill();
  if (L === 'en') return;
  const norm = s => s.replace(/\s+/g, ' ').trim();
  const MON = { Jan: 0, Feb: 1, Mar: 2, Apr: 3, May: 4, Jun: 5, Jul: 6, Aug: 7, Sep: 8, Oct: 9, Nov: 10, Dec: 11, January: 0, February: 1, March: 2, April: 3, June: 5, July: 6, August: 7, September: 8, October: 9, November: 10, December: 11 };
  let fmtY = new Intl.DateTimeFormat(LOC[L], { year: 'numeric', month: 'short', day: 'numeric' }), fmtD = new Intl.DateTimeFormat(LOC[L], { month: 'short', day: 'numeric' });
  let fmtM = new Intl.DateTimeFormat(LOC[L], { month: 'short' }), fmtMY = new Intl.DateTimeFormat(LOC[L], { month: 'long', year: 'numeric' });
  let fmtW = new Intl.DateTimeFormat(LOC[L], { weekday: 'long', year: 'numeric', month: 'long', day: 'numeric' }), fmtWS = new Intl.DateTimeFormat(LOC[L], { weekday: 'short', month: 'short', day: 'numeric' });
  /* browsers have no Mongolian dates yet: 2026.12.18 */
  if (L === 'mn') { const WD = ['Ням', 'Даваа', 'Мягмар', 'Лхагва', 'Пүрэв', 'Баасан', 'Бямба'], p2 = n => String(n).padStart(2, '0'), F = f => ({ format: f });
    fmtY = F(d => d.getFullYear() + '.' + p2(d.getMonth() + 1) + '.' + p2(d.getDate())); fmtD = F(d => p2(d.getMonth() + 1) + '.' + p2(d.getDate()));
    fmtM = F(d => (d.getMonth() + 1) + '-р сар'); fmtMY = F(d => d.getFullYear() + ' оны ' + (d.getMonth() + 1) + '-р сар');
    fmtW = F(d => fmtY.format(d) + ', ' + WD[d.getDay()] + ' гараг'); fmtWS = F(d => fmtD.format(d) + ' (' + WD[d.getDay()].slice(0, 3) + ')'); }
  /* "Friday, December 18, 2026" · "Dec 18, 2026" · "Dec 18" · "December 2026" · "Fri, Dec 18" · "Dec" */
  const dates = s => s
    .replace(/\b(Monday|Tuesday|Wednesday|Thursday|Friday|Saturday|Sunday), (January|February|March|April|May|June|July|August|September|October|November|December) (\d{1,2}), (\d{4})\b/g, (m, w, mo, d, y) => fmtW.format(new Date(+y, MON[mo], +d)))
    .replace(/\b(Mon|Tue|Wed|Thu|Fri|Sat|Sun), (Jan|Feb|Mar|Apr|May|Jun|Jul|Aug|Sep|Oct|Nov|Dec) (\d{1,2})\b/g, (m, w, mo, d) => fmtWS.format(new Date(new Date().getFullYear(), MON[mo], +d)))
    .replace(/\b(Jan|Feb|Mar|Apr|May|Jun|Jul|Aug|Sep|Oct|Nov|Dec) (\d{1,2}), (\d{4})\b/g, (m, mo, d, y) => fmtY.format(new Date(+y, MON[mo], +d)))
    .replace(/\b(January|February|March|April|May|June|July|August|September|October|November|December) (\d{4})\b/g, (m, mo, y) => fmtMY.format(new Date(+y, MON[mo], 1)))
    .replace(/\b(Jan|Feb|Mar|Apr|May|Jun|Jul|Aug|Sep|Oct|Nov|Dec) (\d{1,2})\b/g, (m, mo, d) => fmtD.format(new Date(2026, MON[mo], +d)))
    .replace(/^(Jan|Feb|Mar|Apr|May|Jun|Jul|Aug|Sep|Oct|Nov|Dec)$/, (m, mo) => fmtM.format(new Date(2026, MON[mo], 1)));
  /* look up one piece of text: exact, then with numbers as {n}, then patterns with names in them */
  const tr = raw => {
    const s = norm(raw); if (!s || !/[A-Za-z]/.test(s)) return null;
    if (D[s] != null) return D[s];
    const nums = []; const g = s.replace(/\d[\d,.]*/g, m => { nums.push(m); return '{n}'; });
    if (nums.length && D[g] != null) { let i = 0; return D[g].replace(/\{n\}/g, () => nums[i++] ?? ''); }
    for (const [re, out] of P) { const m = s.match(re); if (m) return out.replace(/\{(\d)\}/g, (x, k) => { const v = m[+k] || ''; return tr(v) ?? v; }); }
    /* "Native ESL · Quad Room · Dec 21 · 4 wks": each part on its own (names stay, words and dates change) */
    if (s.includes(' · ')) { let any = false; const out = s.split(' · ').map(x => { const t = tr(x); if (t != null) { any = true; return t; } return x; }).join(' · '); if (any) return out; }
    /* "✨ What's new": a symbol in front */
    const sym = s.match(/^([^\p{L}\p{N}]+?)\s+(.+)$/u); if (sym) { const t = tr(sym[2]); if (t != null) return sym[1] + ' ' + t; }
    /* "Korea, Japan": only when every part is known */
    if (s.includes(', ')) { const ps = s.split(', '), o = ps.map(x => D[x]); if (o.every(x => x != null)) return o.join(SEP); }
    const arr = s.match(/^(.+?)\s*(›|\(\d+\))$/); if (arr) { const t = tr(arr[1]); if (t != null) return t + ' ' + arr[2]; }
    const d = dates(s); return d !== s ? d : null;
  };
  I18N.t = s => tr(s) ?? s;
  const SKIP = 'script,style,textarea,input,code,.notr,[translate=no],.mono,.uname b,.bb b';
  const NOATTR = '.notr,[translate=no]';  /* placeholders of inputs are translated too */
  const BLOCK = /^(DIV|P|UL|OL|LI|TABLE|THEAD|TBODY|TR|TD|TH|SECTION|ARTICLE|HEADER|FOOTER|NAV|ASIDE|FORM|FIELDSET|H1|H2|H3|H4|BUTTON|SELECT|LABEL|DETAILS|SUMMARY|DIALOG|IMG|SVG|INPUT|TEXTAREA)$/;
  const done = new WeakSet();
  /* a "sentence" element: its own text plus inline tags (b, a, i …) only */
  const rich = el => { let txt = false, inl = false; for (const c of el.childNodes) { if (c.nodeType === 3) { if (c.nodeValue.trim()) txt = true; } else if (c.nodeType === 1) { if (BLOCK.test(c.tagName) || c.querySelector('div,p,ul,ol,li,table,button,select,input,svg,img')) return false; inl = true; } } return txt && inl; };
  const walk = root => {
    if (root.nodeType === 3) { tx(root); return; }
    if (root.nodeType !== 1 || root.closest && root.closest(NOATTR)) return;
    const els = [root, ...root.querySelectorAll('*')];
    for (const el of els) {
      if (done.has(el)) continue;
      if (!el.closest(NOATTR)) for (const a of ['placeholder', 'title', 'aria-label']) { const v = el.getAttribute && el.getAttribute(a); if (v) { const t = tr(v); if (t != null && t !== v) el.setAttribute(a, t); } }
      if (el.closest(SKIP)) continue;
      if (rich(el)) { const k = norm(el.innerHTML.replace(/<!---->/g, '')); const t = D[k] != null ? D[k] : (() => { const n = []; const g = k.replace(/(^|>)([^<]*)/g, (m, a, b) => a + b.replace(/\d[\d,.]*/g, x => { n.push(x); return '{n}'; })); if (n.length && D[g] != null) { let i = 0; return D[g].replace(/\{n\}/g, () => n[i++] ?? ''); } return null; })();
        if (t != null) { el.innerHTML = t; done.add(el); el.querySelectorAll('*').forEach(x => done.add(x)); continue; } }
      for (const c of el.childNodes) if (c.nodeType === 3) tx(c);
    }
  };
  const tx = n => { const v = n.nodeValue; if (!v || !/[A-Za-z]/.test(v)) return; const p = n.parentElement; if (p && p.closest(SKIP)) return;
    const t = tr(v); if (t != null && t !== norm(v)) { const lead = v.match(/^\s*/)[0], tail = v.match(/\s*$/)[0]; n.nodeValue = lead + t + tail; } };
  let busy = false; const mo = new MutationObserver(ms => { if (busy || !D) return; busy = true;
    try { for (const m of ms) { if (m.type === 'characterData') tx(m.target); else if (m.type === 'attributes') walk(m.target); else m.addedNodes.forEach(walk); } } finally { mo.takeRecords(); busy = false; } });
  /* load the language, then translate what is on screen and everything drawn later */
  const x = new XMLHttpRequest(); x.open('GET', 'assets/lang/' + L + '.json?v=' + (document.currentScript && document.currentScript.dataset.v || ''), false);
  try { x.send(); if (x.status === 200) { const j = JSON.parse(x.responseText); D = j.t || {}; SEP = j.sep || SEP; P = (j.p || []).map(([r, o]) => [new RegExp('^' + r + '$'), o]); } } catch (e) {}
  if (!D) return;
  const start = () => { busy = true; walk(document.body); busy = false; mo.observe(document.body, { childList: true, subtree: true, characterData: true, attributes: true, attributeFilter: ['placeholder', 'title', 'aria-label'] }); };
  if (document.body) start(); else document.addEventListener('DOMContentLoaded', start);
})();
