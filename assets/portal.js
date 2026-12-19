/* beciportal – the app. It asks api.php for data and draws each screen.
   Screens: Home · Quotation · Room availability · Register student · Students · Invoices
            (staff) Approvals · Agencies · (Super Admin) Rooms & Prices · Users & roles */
(() => {
'use strict';
const CSRF = document.querySelector('meta[name=csrf]').content;
const $ = (s, el = document) => el.querySelector(s);
const $$ = (s, el = document) => [...el.querySelectorAll(s)];
const esc = v => String(v ?? '').replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
const view = $('#view');

/* ---------- talking to the server ---------- */
const VIEW_OK = ['login', 'logout', 'ping', 'sessions', 'sessions_end', 'me', 'username_change', 'profile_save', 'pw_change', 'photo_set', 'photo_del', 'home', 'calendar', 'quote_calc', 'quotes', 'rooms', 'board', 'board_csv', 'holds', 'students', 'student', 'doc', 'invoices', 'agencies', 'csv_template', 'setup', 'mabi', 'mabi_cfg', 'users', 'logs', 'logs_csv', 'activity'];
async function api(a, body, form) {
  if (ME && ME.viewOnly && (!VIEW_OK.includes(a) || (a === 'mabi_cfg' && body && body.do))) throw new Error('View only: this co-developer account can look at everything but not change it.');
  let r, d;
  try {
    r = await fetch('api.php?a=' + a, { method: 'POST', credentials: 'same-origin',
      headers: form ? { 'X-CSRF': CSRF } : { 'Content-Type': 'application/json', 'X-CSRF': CSRF },
      body: form ? body : JSON.stringify(body || {}) });
  } catch (e) { throw new Error('No connection. Please try again.'); }
  try { d = await r.json(); } catch (e) { d = { ok: false, err: 'Something went wrong on the server. Please try again.' }; }
  if (r.status === 401 || r.status === 419) { toast(d.err || 'Please sign in again.'); setTimeout(() => location.reload(), 1200); }
  if (!d.ok) throw new Error(d.err || 'Something went wrong.');
  return d;
}

/* ---------- small helpers ---------- */
const pd = s => { if (!s) return null; const [y, m, d] = String(s).slice(0, 10).split('-').map(Number); return new Date(y, m - 1, d); };
const fd = s => s ? pd(s).toLocaleDateString('en-US', { month: 'short', day: 'numeric', year: 'numeric' }) : '—';
const fds = s => s ? pd(s).toLocaleDateString('en-US', { month: 'short', day: 'numeric' }) : '—';
const usd = n => '$' + Number(n || 0).toLocaleString('en-US', { minimumFractionDigits: Number(n) % 1 ? 2 : 0, maximumFractionDigits: 2 });
const iso = d => `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}-${String(d.getDate()).padStart(2, '0')}`;
const nextMonday = () => { const d = new Date(); d.setDate(d.getDate() + ((8 - d.getDay()) % 7 || 7)); return iso(d); };
const STATUS = { pending: 'Pending approval', confirmed: 'Confirmed', rejected: 'Rejected', enrolled: 'EduCare · active', finished: 'Finished', unpaid: 'Unpaid', paid: 'Paid', overdue: 'Overdue', approved: 'Approved', off: 'Turned off' };
const pill = s => `<span class="st ${esc(s)}">${esc(STATUS[s] || s)}</span>`;
const camp = c => c ? `<span class="cp ${esc(c)}">${esc(c)}</span>` : '—';
const bedPill = n => n <= 0 ? '<span class="st full">Full</span>' : n <= 2 ? `<span class="st lim">Limited · ${n}</span>` : `<span class="st ok">${n} beds free</span>`;
const opts = (list, sel) => list.map(([v, t]) => `<option value="${esc(v)}"${String(v) === String(sel) ? ' selected' : ''}>${esc(t)}</option>`).join('');
const rname = r => r ? (r.campus === 'EOP' && r.building ? r.building.replace(/^EOP /, '') + ' · ' : '') + r.name : '';
const roomsOf = c => B.rooms.filter(r => r.campus === c);
const firstRoom = c => roomsOf(c)[0]?.id || '';
const WEEKS = [1, 2, 3, 4, 5, 6, 8, 10, 12, 16, 20, 24];
const NATS = ['Korea', 'Japan', 'Taiwan', 'China', 'Vietnam', 'Thailand', 'Mongolia', 'Saudi Arabia', 'Türkiye', 'Russia', 'Brazil', 'Other'];
/* pop-up notifications (top right): notify(title, text, kind, link) – kind: ok | err | info | warn */
const NICON = { ok: '<path d="m6 10.3 2.6 2.6L14.2 7"/>', err: '<path d="M10 6v5M10 14h.01"/>', info: '<path d="M10 9v5M10 6h.01"/>', warn: '<path d="M10 6v5M10 14h.01"/>' };
/* pop-up notifications: short and even. Success/info 4 s, errors 7 s. The timer pauses only while a mouse is
   really over it, and never longer than 15 s. The same message twice replaces the first one. At most 3 on screen. */
function notify(title, text = '', kind = 'ok', link = '') {
  let box = $('#notes'); if (!box) { box = document.createElement('div'); box.id = 'notes'; box.setAttribute('aria-live', 'polite'); document.body.appendChild(box); }
  const key = kind + '|' + title + '|' + text;
  [...box.children].forEach(o => { if (o.dataset.key === key && o._close) o._close(true); });
  const n = document.createElement('div'); n.className = 'note-pop ' + kind + (text ? '' : ' one') + (link ? ' lk' : ''); n.dataset.key = key; if (link) { n.tabIndex = 0; }
  n.setAttribute('role', kind === 'err' ? 'alert' : 'status');
  n.innerHTML = `<i aria-hidden="true"><svg viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round">${NICON[kind] || NICON.info}</svg></i><span class="nt"><b></b>${text ? '<small></small>' : ''}${link ? '<em>Tap to open ›</em>' : ''}</span><button type="button" class="nx" aria-label="Close">×</button><span class="np" aria-hidden="true"></span>`;
  n.querySelector('b').textContent = title; if (text) n.querySelector('small').textContent = text;
  const total = kind === 'err' ? 7000 : 4000, bar = n.querySelector('.np');
  let left = total, started = 0, t = 0, gone = false;
  const born = Date.now();
  const close = fast => { if (gone) return; gone = true; clearTimeout(t); clearTimeout(hard); n.classList.add('out'); setTimeout(() => n.remove(), fast ? 150 : 320); };
  n._close = close;
  const run = () => { started = Date.now(); clearTimeout(t); t = setTimeout(close, left); bar.style.transition = `transform ${left}ms linear`; bar.style.transform = 'scaleX(0)'; };
  const pause = () => { if (gone || !started) return; clearTimeout(t); left = Math.max(800, left - (Date.now() - started)); const k = left / total; bar.style.transition = 'none'; bar.style.transform = `scaleX(${k})`; started = 0; };
  const hard = setTimeout(close, 15000);
  n.querySelector('.nx').onclick = e => { e.preventDefault(); e.stopPropagation(); close(); };
  /* the ✕ only closes; anywhere else on a popup with a link opens the page */
  if (link) { const open = e => { if (e.target.closest('.nx')) return; close(true); navTo(link.replace(/^#/, '')); };
    n.addEventListener('click', open); n.addEventListener('keydown', e => { if (e.key === 'Enter' && !e.target.closest('.nx')) open(e); }); }
  n.addEventListener('pointerenter', e => { if (e.pointerType === 'mouse') pause(); });
  n.addEventListener('pointerleave', e => { if (e.pointerType === 'mouse' && !gone) { left = Math.max(left, 1500); run(); } });
  box.prepend(n);
  const live = [...box.children].filter(x => !x.classList.contains('out')); live.slice(3).forEach(x => x._close ? x._close(true) : x.remove());
  requestAnimationFrame(() => requestAnimationFrame(run));
}
/* a date before a field's first allowed day (min) cannot be typed in: it jumps to that day */
document.addEventListener('change', e => { const i = e.target; if (!(i instanceof HTMLInputElement) || i.type !== 'date' || !i.value) return;
  if (i.min && i.value < i.min) { i.value = i.min; toast('Dates in the past cannot be chosen.', 'err'); i.dispatchEvent(new Event('input', { bubbles: true })); }
  else if (i.max && i.value > i.max) { i.value = i.max; i.dispatchEvent(new Event('input', { bubbles: true })); } }, true);
try { window.BP = Object.assign(window.BP || {}, { notify }); } catch (e) {}
/* short messages keep working everywhere: toast(text) = success, toast(text, 'err') = problem */
function toast(t, kind) { const k = kind || (/^(no |not |please|this |only |choose|write|you cannot|your account|wrong|too many|there |the |couldn|could not|unknown)/i.test(t) ? 'err' : 'ok'); notify(t, '', k); }
const debounce = (f, ms = 250) => { let t; return (...a) => { clearTimeout(t); t = setTimeout(() => f(...a), ms); }; };
const store = { get: k => { try { return localStorage.getItem('bp_' + k); } catch (e) { return null; } }, set: (k, v) => { try { localStorage.setItem('bp_' + k, v); } catch (e) {} } };

/* ---------- icons (same line style as Studio) ---------- */
const P = { logs: '<path d="M5 3.5h10a1 1 0 0 1 1 1v11a1 1 0 0 1-1 1H5a1 1 0 0 1-1-1v-11a1 1 0 0 1 1-1z"/><path d="M7 7.5h6M7 10.5h6M7 13.5h3.5"/>', guide: '<path d="M4 4.5c2.2-.9 4.2-.6 6 .9v11c-1.8-1.5-3.8-1.8-6-.9z"/><path d="M16 4.5c-2.2-.9-4.2-.6-6 .9v11c1.8-1.5 3.8-1.8 6-.9z"/>', home: '<path d="M3.5 9.2 10 3.8l6.5 5.4"/><path d="M5.2 8v8h9.6V8"/><path d="M8.3 16v-4.2h3.4V16"/>',
  quote: '<rect x="4" y="2.8" width="12" height="14.4" rx="2"/><path d="M7 6.5h6M7 9.5h6M7 12.5h3.5"/>',
  rooms: '<path d="M2.8 15.5V5.5M2.8 11.5h14.4v4M17.2 11.5V9.8a2 2 0 0 0-2-2H9.5v3.7"/><circle cx="6" cy="9.3" r="1.6"/>',
  register: '<circle cx="8" cy="6.8" r="3"/><path d="M2.8 16.5c.6-3 2.7-4.6 5.2-4.6s4.6 1.6 5.2 4.6"/><path d="M15.5 6.5v5M13 9h5"/>',
  students: '<circle cx="7.3" cy="7" r="2.6"/><path d="M2.5 16c.5-2.7 2.4-4.1 4.8-4.1s4.3 1.4 4.8 4.1"/><circle cx="14" cy="7.6" r="2.1"/><path d="M13.2 11.9c2.1 0 3.7 1.2 4.2 3.6"/>',
  invoices: '<path d="M5 2.8h10v14.4l-2-1.3-1.7 1.3-1.6-1.3-1.7 1.3L6.3 16 5 17.2z"/><path d="M7.5 7h5M7.5 10h5"/>',
  approvals: '<rect x="3.5" y="3.5" width="13" height="13" rx="3"/><path d="m7 10.2 2 2 4-4.4"/>',
  agencies: '<path d="M3 16.5h14M4.5 16.5V7.5L10 4l5.5 3.5v9"/><path d="M8 16.5v-4h4v4M7.5 9.5h.01M12.5 9.5h.01"/>',
  setup: '<circle cx="10" cy="10" r="2.6"/><path d="M10 2.8v2M10 15.2v2M2.8 10h2M15.2 10h2M4.9 4.9l1.4 1.4M13.7 13.7l1.4 1.4M4.9 15.1l1.4-1.4M13.7 6.3l1.4-1.4"/>',
  users: '<circle cx="10" cy="7" r="3.2"/><path d="M3.8 17c.7-3.4 3.1-5.2 6.2-5.2s5.5 1.8 6.2 5.2"/>',
  clock: '<circle cx="10" cy="10" r="7"/><path d="M10 6v4.2l2.8 1.7"/>', check: '<circle cx="10" cy="10" r="7"/><path d="m7 10.2 2 2 4-4.4"/>',
  plane: '<path d="M2.8 11.2 17 4.5l-3.4 11.3-3.6-3.3-2.3 2.6.3-3.9z"/>', card: '<rect x="2.8" y="4.5" width="14.4" height="11" rx="2"/><path d="M2.8 8.2h14.4M5.8 12.3h3"/>',
  bell: '<path d="M10 2.8a4.8 4.8 0 0 0-4.8 4.8v3L3.8 13.5h12.4L14.8 10.6v-3A4.8 4.8 0 0 0 10 2.8z"/><path d="M8 16a2.1 2.1 0 0 0 4 0"/>',
  key: '<circle cx="7" cy="12.5" r="3.5"/><path d="m9.6 10 6.4-6.4M13.6 6l2 2"/>', search: '<circle cx="8.8" cy="8.8" r="5.4"/><path d="m13 13 4 4"/>',
  fold: '<path d="M12 5 7 10l5 5"/>',
  schedule: '<rect x="3" y="4" width="14" height="13" rx="2"/><path d="M3 8h14M7 2.5v3M13 2.5v3M6.5 11.5h2M11.5 11.5h2M6.5 14h2"/>',
  attendance: '<rect x="3.5" y="3" width="13" height="14" rx="2"/><path d="m6.5 8 1.3 1.3L10.5 6.6M6.5 13l1.3 1.3 2.7-2.7M12.5 8.2h1.5M12.5 13.2h1.5"/>',
  level: '<path d="M4 16.5V11M8 16.5V8M12 16.5V5.5M16 16.5V3.5"/>',
  reports: '<path d="M5 2.8h7l3 3v11.4H5z"/><path d="M12 2.8v3h3M7.5 10h5M7.5 13h5"/>',
  exams: '<path d="m13.8 3.6 2.6 2.6-8.3 8.3-3.3.7.7-3.3z"/><path d="M3.5 17h13"/>',
  certs: '<circle cx="10" cy="8" r="4.5"/><path d="m7.3 11.6-1.3 5.4 4-2 4 2-1.3-5.4"/>', plus: '<path d="M10 4v12M4 10h12"/>', up: '<path d="M10 15V5M5.5 9.5 10 5l4.5 4.5"/><path d="M4 16.5h12"/>' };
const ic = (n, cls = 'ni') => `<svg class="${cls}" viewBox="0 0 20 20" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round">${P[n] || ''}</svg>`;

/* ---------- who can see what ---------- */
const NAMES = { board: 'Comprehensive view', logs: 'Logs', profile: 'My Profile', guide: 'Guide', schedule: 'My Schedule', attendance: 'Attendance', level: 'My Level', reports: 'Reports', exams: 'Exams', certs: 'Certificates', home: 'Dashboard', quote: 'Quotation', rooms: 'Room Check', register: 'Registration', students: 'Students', invoices: 'Invoices', approvals: 'Approvals', agencies: 'Agencies', setup: 'Rooms & Prices', users: 'Users & Roles' };
const BAN = { schedule: 'eop', attendance: 'sparta', level: 'city', reports: 'eop', exams: 'sparta', certs: 'city', home: 'city', quote: 'eop', rooms: 'city', register: 'sparta', students: 'eop', invoices: 'city', approvals: 'sparta', agencies: 'eop', setup: 'city', users: 'sparta' };
/* BECI staff who can approve, hold rooms and mark invoices (Marketing Manager only looks) */
const MYC = () => (ME && ME.countries) || [];
const inMyC = c => MYC().some(x => x.toLowerCase() === String(c || '').toLowerCase());
const EXEC = () => ROLE === 'president' || ROLE === 'vp';
const ACTS = () => ['super', 'sales', 'director'].includes(ROLE) || EXEC();
const MENU = {
  agent: ['home', 'quote', 'rooms', 'register', 'students', 'invoices'],
  sales: ['home', 'approvals', 'students', 'invoices', 'agencies', 'rooms', 'quote', 'register', 'setup'],
  president: ['home', 'approvals', 'students', 'invoices', 'agencies', 'rooms', 'quote', 'register', 'setup'],
  vp: ['home', 'approvals', 'students', 'invoices', 'agencies', 'rooms', 'quote', 'register', 'setup'],
  director: ['home', 'approvals', 'students', 'invoices', 'agencies', 'rooms', 'quote', 'register', 'setup'],
  marketing: ['home', 'approvals', 'students', 'invoices', 'agencies', 'rooms', 'quote', 'register', 'setup'],
  super: ['home', 'approvals', 'students', 'invoices', 'agencies', 'rooms', 'quote', 'setup', 'users', 'logs'],
  student: ['home', 'schedule', 'attendance', 'level', 'reports', 'exams', 'certs'] };
/* who registers students is set by the Super Admin in Users & Roles › Role access */
/* the dashboard numbers are used by the start-up notice and the Dashboard: one request for both when they come close together */
let HOMEP = null;
const homeData = () => { if (HOMEP && Date.now() - HOMEP.t < 5000) return HOMEP.p; HOMEP = { t: Date.now(), p: api('home') }; HOMEP.p.catch(() => { HOMEP = null; }); return HOMEP.p; };
const CANREG = () => ROLE !== 'student' && MENU[ROLE].includes('register');
const TABS = { president: ['home', 'approvals', 'students', 'invoices', 'rooms'], vp: ['home', 'approvals', 'students', 'invoices', 'rooms'], student: ['home', 'schedule', 'attendance', 'level', 'reports'], agent: ['home', 'quote', 'register', 'students', 'invoices'], sales: ['home', 'approvals', 'students', 'invoices', 'agencies'], director: ['home', 'approvals', 'students', 'invoices', 'rooms'], marketing: ['home', 'approvals', 'students', 'agencies', 'rooms'], super: ['home', 'approvals', 'students', 'invoices', 'agencies'] };
let B, ME, ROLE, cur = '', counts = {};
/* the address bar always shows just beciportal.com – the open page lives in history state (back/forward work) and survives a reload */
let NAVV = (() => { const h = location.hash.slice(1); if (h) return h; try { return sessionStorage.getItem('bp_view') || 'home'; } catch (e) { return 'home'; } })();
const navTo = (v, replace) => { NAVV = v || 'home'; try { sessionStorage.setItem('bp_view', NAVV); } catch (e) {} try { history[replace ? 'replaceState' : 'pushState']({ v: NAVV }, '', location.pathname + location.search); } catch (e) {} document.dispatchEvent(new Event('bp:nav')); route(); };
const navQ = () => NAVV.split('?')[1];

/* ---------- start ---------- */
async function start() {
  try { B = await api('me'); } catch (e) { view.innerHTML = `<div class="card"><h2>Could not load beciportal</h2><p class="note">${esc(e.message)}</p><button class="b p" onclick="location.reload()">Try again</button></div>`; return; }
  ME = B.me; ROLE = ME.role;
  if (ROLE === 'observer') { ROLE = 'super'; ME.viewOnly = true; document.body.classList.add('viewonly'); $('.top .sp').insertAdjacentHTML('afterend', '<span class="vonly" title="Co-developer: you can look at everything, but not change it">👁 View only</span>'); }
  if (window.I18N && I18N.fromCountry(ME.langCountry)) return;   /* reloads into the account's language */
  if (ROLE !== 'student' && Array.isArray(ME.pages)) { const ok = k => k === 'home' || ME.pages.includes(k); MENU[ROLE] = MENU[ROLE].filter(ok); TABS[ROLE] = (TABS[ROLE] || []).filter(ok); }
  if (ROLE !== 'student' && !MENU[ROLE].includes('guide')) MENU[ROLE].push('guide');
  document.body.classList.toggle('ro-ag', ROLE === 'director'); document.body.classList.toggle('ro-ag2', ROLE === 'marketing');
  const ini = ME.name.trim().charAt(0).toUpperCase() || '?';
  $('#accAv').textContent = $('#accAv2').textContent = ini; setAv();
  $('#meChip').textContent = ME.name.split(' ')[0];
  $('#accName').textContent = ME.name;
  $('#accRole').textContent = ROLE === 'agent' ? 'Agent · ' + (ME.agency || '') : ROLE === 'student' ? 'Student · BECI' : ROLE === 'director' ? 'Campus Director · ' + (ME.campus || '') : ROLE === 'sales' && MYC().length ? 'Sales manager · ' + MYC().join(', ') : ME.roleName;
  $('#meChip').textContent = ROLE === 'agent' ? (ME.agency || ME.name) : ME.name;
  if (B.support) $('#supLink').href = 'mailto:' + B.support;
  if (ROLE === 'student') $('#accM [data-go=un]').hidden = true;
  if (ROLE === 'student' && B.educare) $('#accM [data-go=pw]').hidden = true;
  if (ROLE === 'student') { $('.sbrand b').textContent = 'Student Portal'; $('.sbrand small').textContent = 'BECI International Academy'; $('.ttl').lastChild.textContent = 'Student Portal'; $('#meChip').textContent = nice(ME.name); }
  buildNav();
  themeInit(); idleWatch();
  try { history.replaceState({ v: NAVV }, '', location.pathname + location.search); } catch (e) {}
  addEventListener('popstate', e => { NAV_DIR = -1; NAVV = (e.state && e.state.v) || 'home'; try { sessionStorage.setItem('bp_view', NAVV); } catch (er) {} document.dispatchEvent(new Event('bp:nav')); route(); });
  /* every in-app link (#page) changes page without showing it in the address bar */
  document.addEventListener('click', e => { const a = e.target.closest('a[href^="#"]'); if (!a || a.getAttribute('href').length < 2 || e.ctrlKey || e.metaKey) return; e.preventDefault(); navTo(a.getAttribute('href').slice(1)); }, true);
  route();
  if (ME.mustChange) setTimeout(() => pwSheet(true), 400);
  refreshCounts();
}
function buildNav() {
  const items = MENU[ROLE];
  $('#nav').innerHTML = items.map(k => `<a href="#${k}" data-n="${k}">${ic(k)}<span>${esc(NAMES[k])}</span><em class="cnt" data-c="${k}" hidden></em></a>`).join('');
  { const sb = $('.sbrand small'); if (sb && !sb.querySelector('.verp')) sb.insertAdjacentHTML('beforeend', `<button type="button" class="verp" title="What's new">v${APP_VER}</button>`); sb?.querySelector('.verp')?.addEventListener('click', () => { G_TAB = 'new'; navTo('guide'); }); }
  try { if (localStorage.getItem('bp_wn') !== WN_VER) { const g = $('.snav a[data-n=guide] .cnt'); if (g) { g.textContent = 'New'; g.hidden = false; g.classList.add('newb'); } } } catch (e) {}
  const short = { home: 'Home', students: 'Students', rooms: 'Rooms', register: 'Register', schedule: 'Schedule', level: 'Level' };
  $('#tabbar').innerHTML = TABS[ROLE].map(k => `<button type="button" data-go="${k}">${ic(k, '')}<span>${esc(short[k] || NAMES[k])}</span><em class="tbn" data-c="${k}"></em></button>`).join('');
  document.body.classList.add('hastab');
  const menu = on => { document.body.classList.toggle('menu', on); $('#sdim').hidden = !on; $('#hamb').setAttribute('aria-expanded', String(on)); };
  $('#hamb').addEventListener('click', () => menu(!document.body.classList.contains('menu')));
  $('#sdim').addEventListener('click', () => menu(false));
  $('#nav').addEventListener('click', () => menu(false));
  document.addEventListener('bp:nav', () => menu(false));
}
async function refreshCounts() {
  if (ROLE === 'student') { $('#bellDot').hidden = true; $('#bellL').innerHTML = '<p class="empty">No alerts.</p>'; return; }
  try {
    const d = await homeData();
    counts = ROLE === 'agent' ? { students: 0, invoices: d.overdue } : { approvals: d.stats.pending + d.stats.agenciesPending, invoices: d.overdue };
    $$('.cnt[data-c]:not(.newb), .tbn[data-c]').forEach(el => { const n = counts[el.dataset.c] || 0; el.textContent = n ? String(n) : ''; if (el.classList.contains('cnt')) el.hidden = !n; });
    const T = todos(d);
    $('#bellDot').hidden = !T.some(t => t.n > 0);
    if (!refreshCounts.done) { refreshCounts.done = true; const w = T.filter(t => t.n > 0 && t.go !== 'pw');
      /* the Dashboard already lists these in To-Do & Alerts: the pop-up only appears when you start on another page */
      if (w.length && String(NAVV || 'home').split('?')[0] !== 'home') setTimeout(() => notify(w.length === 1 ? `${w[0].t} (${w[0].n})` : `${w.length} things need you`, w.length === 1 ? '' : w.map(t => `${t.t} (${t.n})`).join(' · '), 'info', '#' + w[0].go), 900); }
    $('#bellL').innerHTML = todoList(T);
  } catch (e) {}
}
function route() {
  let k = NAVV.split('?')[0];
  if (k !== 'profile' && !MENU[ROLE].includes(k) && !(k === 'register' && CANREG()) && !(k === 'board' && ROLE !== 'agent' && MENU[ROLE].includes('rooms'))) k = 'home';
  cur = k;
  if (dlg.open) dlg.close();
  $$('#nav a').forEach(a => a.dataset.n === k ? a.setAttribute('aria-current', 'page') : a.removeAttribute('aria-current'));
  $$('#tabbar button').forEach(b => b.classList.toggle('on', b.dataset.go === k));
  document.title = (window.I18N ? I18N.t(NAMES[k] || 'BECI') : (NAMES[k] || 'BECI')) + ' · BECI Integrated System';
  ENTER = true; navPill();
  /* keep the old page (dimmed) while the new one loads; a placeholder appears only if loading is slow */
  view.classList.add('busy'); clearTimeout(SKT);
  SKT = setTimeout(() => { if (ENTER) { view.innerHTML = '<div class="sk"></div><div class="sk" style="height:260px"></div>'; view.classList.remove('busy'); scrollTo(0, 0); } }, 320);
  ((ROLE === 'student' ? SCREENS['s_' + k] : SCREENS[k]) || SCREENS.home)().catch(e => { clearTimeout(SKT); ENTER = false; view.classList.remove('busy'); view.innerHTML = `<div class="card"><h2>Something went wrong</h2><p class="note">${esc(e.message)}</p><button class="b" onclick="location.reload()">Reload</button></div>`; });
}
const go = k => navTo(k);
const head = (t, p, right = '') => `<header class="ph"><div><h1>${esc(t)}</h1>${p ? `<p>${esc(p)}</p>` : ''}</div>${right ? `<div class="pact">${right}</div>` : ''}</header>`;
/* to-do & alerts: used on the dashboard and in the bell */
function todos(d) {
  const s = d.stats, T = [];
  if (ME.mustChange) T.push({ i: 'key', c: '#7b4fd6', t: 'Choose your own password', n: 1, go: 'pw' });
  if (ROLE !== 'agent') {
    T.push({ i: 'approvals', c: '#e8762c', t: 'Registrations to review', n: s.pending, go: 'approvals' });
    T.push({ i: 'agencies', c: '#7b4fd6', t: 'New agency requests', n: s.agenciesPending, go: 'agencies?pending' });
    T.push({ i: 'rooms', c: '#5b3db5', t: 'Rooms on hold (24 h)', n: s.holds || 0, go: 'rooms' });
  } else {
    T.push({ i: 'clock', c: '#e8762c', t: 'Waiting for BECI approval', n: s.pending, go: 'students?pending' });
  }
  T.push({ i: 'plane', c: '#1f4f9a', t: 'Arriving in the next 14 days', n: d.soon14 || 0, go: 'students?soon' });
  T.push({ i: 'card', c: '#c62828', t: 'Invoices past the due date', n: d.overdue, go: 'invoices?overdue' });
  return T;
}
const todoList = T => T.map(t => `<a class="todo" href="#${t.go === 'pw' ? 'home' : t.go}" ${t.go === 'pw' ? 'data-go="pw"' : ''} style="--c:${t.c}"><i>${ic(t.i, '')}</i><span>${esc(t.t)}</span><b style="${t.n ? '' : 'color:var(--soft)'}">${t.n}</b></a>`).join('');
/* paint a page. A real page change slides in (forward from the right, back from the left);
   a refresh of the same page (after saving, filtering…) just swaps the content without any animation, so nothing blinks. */
let ENTER = false, NAV_DIR = 1, SKT = 0;
const paint = html => {
  clearTimeout(SKT); const enter = ENTER; ENTER = false; view.classList.remove('busy');
  const y = scrollY;
  view.innerHTML = `<div class="vin${enter && !RMO() ? ' enter ' + (NAV_DIR < 0 ? 'back' : 'fwd') : ''}">${html}</div>`;
  if (enter) { scrollTo(0, 0); NAV_DIR = 1; } else if (Math.abs(scrollY - y) > 2) scrollTo(0, y);
};
const RMO = () => matchMedia('(prefers-reduced-motion: reduce)').matches;
/* sidebar: one highlight that glides to the chosen page */
function navPill() {
  const nav = $('#nav'); if (!nav) return; const a = nav.querySelector('a[aria-current=page]');
  let p = nav.querySelector(':scope>.navpill'); const fresh = !p;
  if (!p) { p = document.createElement('i'); p.className = 'navpill'; p.setAttribute('aria-hidden', 'true'); nav.prepend(p); }
  if (!a || !a.offsetHeight) { p.style.opacity = 0; return; }
  if (fresh) p.style.transition = 'none';
  p.style.opacity = 1; p.style.height = a.offsetHeight + 'px'; p.style.width = a.offsetWidth + 'px'; p.style.transform = `translate(${a.offsetLeft}px,${a.offsetTop}px)`;
  nav.classList.add('pillon'); if (fresh) requestAnimationFrame(() => requestAnimationFrame(() => { p.style.transition = ''; }));
}
addEventListener('resize', () => requestAnimationFrame(navPill));

/* ---------- sheet (dialog) ---------- */
const dlg = $('#dlg');
async function copyText(t) {
  try { await navigator.clipboard.writeText(t); return true; } catch (e) {
    const a = document.createElement('textarea'); a.value = t; a.setAttribute('readonly', ''); a.style.cssText = 'position:fixed;opacity:0'; document.body.appendChild(a); a.select();
    let ok = false; try { ok = document.execCommand('copy'); } catch (_) {} a.remove(); if (!ok) toast('Could not copy. Please select the text and copy it.', 'err'); return ok; }
}
function sheet(title, body, foot = '') {
  $('#dlgBody').innerHTML = `<div class="dh"><b>${esc(title)}</b><button type="button" class="x" data-close aria-label="Close">×</button></div><div class="db">${body}</div>${foot ? `<div class="df">${foot}</div>` : ''}`;
  clearTimeout(dlg._ct); dlg.classList.remove('closing'); dlg.style.transform = '';
  if (!dlg.open) dlg.showModal();
  return $('#dlgBody');
}
/* closing slides/fades out first (down on phones, like iOS sheets) */
const closeSheet = () => { if (!dlg.open || dlg.classList.contains('closing')) return; if (RMO()) return dlg.close();
  dlg.classList.add('closing'); clearTimeout(dlg._ct); dlg._ct = setTimeout(() => { dlg.classList.remove('closing'); dlg.style.transform = ''; if (dlg.open) dlg.close(); }, 260); };
dlg.addEventListener('cancel', e => { e.preventDefault(); closeSheet(); });
/* phones: drag the sheet down to close it */
(() => { let y0 = null, dy = 0, t0 = 0;
  dlg.addEventListener('pointerdown', e => { if (!matchMedia('(max-width:640px)').matches || !e.target.closest('.dh') || e.target.closest('button')) return; y0 = e.clientY; dy = 0; t0 = Date.now(); dlg.style.transition = 'none'; });
  addEventListener('pointermove', e => { if (y0 == null) return; dy = Math.max(0, e.clientY - y0); dlg.style.transform = `translateY(${dy}px)`; }, { passive: true });
  addEventListener('pointerup', () => { if (y0 == null) return; y0 = null; dlg.style.transition = ''; const fast = dy > 40 && Date.now() - t0 < 250;
    if (dy > 110 || fast) closeSheet(); else dlg.style.transform = ''; });
})();
dlg.addEventListener('click', e => { if (e.target === dlg || e.target.closest('[data-close]')) closeSheet(); });

/* ---------- light / dark mode ---------- */
const TH_ICON = { auto: '<circle cx="10" cy="10" r="6.5"/><path d="M10 3.5v13a6.5 6.5 0 0 0 0-13z" fill="currentColor"/>', light: '<circle cx="10" cy="10" r="3.4"/><path d="M10 2.5v1.8M10 15.7v1.8M2.5 10h1.8M15.7 10h1.8M4.7 4.7l1.3 1.3M14 14l1.3 1.3M4.7 15.3 6 14M14 6l1.3-1.3"/>', dark: '<path d="M15.8 12.6A6.6 6.6 0 0 1 7.4 4.2a6.6 6.6 0 1 0 8.4 8.4z"/>' };
function themeSet(t) { if (document.startViewTransition && !RMO() && themeSet.ready) { themeSet.ready = false; document.startViewTransition(() => themeSet(t)).finished.finally(() => { themeSet.ready = true; }); return; } const r = document.documentElement; if (!document.startViewTransition) { r.classList.add('thx'); clearTimeout(themeSet.t); themeSet.t = setTimeout(() => r.classList.remove('thx'), 450); } if (t === 'auto') r.removeAttribute('data-theme'); else r.setAttribute('data-theme', t); try { localStorage.setItem('bp_theme', t); } catch (e) {}
  const dark = t === 'dark' || (t === 'auto' && matchMedia('(prefers-color-scheme: dark)').matches); const m = document.querySelector('meta[name=theme-color]'); if (m) m.content = dark ? '#0f1113' : '#ffffff';
  $$('#thm button').forEach(b => b.setAttribute('aria-pressed', b.dataset.t === t)); }
function themeInit() { const box = $('#thm'); if (!box) return; let t = 'auto'; try { t = localStorage.getItem('bp_theme') || 'auto'; } catch (e) {}
  box.innerHTML = [['auto', 'Automatic (follows your device)'], ['light', 'Light'], ['dark', 'Dark']].map(([k, l]) => `<button type="button" data-t="${k}" title="${l}" aria-label="${l}"><svg viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round">${TH_ICON[k]}</svg></button>`).join('');
  box.onclick = e => { let b = e.target.closest('button'); if (!b) return;
    /* on phones only the current mode shows: a tap moves to the next one (auto → light → dark) */
    if (matchMedia('(max-width:640px)').matches) { const order = ['auto', 'light', 'dark'], cur = (box.querySelector('[aria-pressed=true]') || b).dataset.t; b = box.querySelector(`[data-t="${order[(order.indexOf(cur) + 1) % 3]}"]`); }
    themeSet(b.dataset.t); notify(b.title.split(' (')[0] + ' mode', '', 'info'); }; themeSet(t); themeSet.ready = true; }
/* Mabi steps aside while you scroll on a phone */
(() => { let t; addEventListener('scroll', () => { document.body.classList.add('scrolling'); clearTimeout(t); t = setTimeout(() => document.body.classList.remove('scrolling'), 450); }, { passive: true }); })();

/* =================== SCREENS =================== */
const SCREENS = {};

/* ---------- Home ---------- */
SCREENS.home = async () => {
  const d = await homeData(), s = d.stats, bs = d.byStatus;
  const who = ROLE === 'agent' ? ME.agency : ME.name.split(' ')[0];
  const qa = ROLE === 'agent'
    ? [['quote', 'Get a Quotation', 'Tuition & fees', '#1f6fd6'], ['rooms', 'Room Check', 'Open beds', '#7b4fd6'], ['register', 'Student Registration', 'Register a student', '#00873F'], ['students', 'Students', 'All my students', '#e8762c'], ['invoices', 'Invoices', 'View & print', '#c2410c']]
    : ROLE === 'marketing' ? [['approvals', 'Approvals', `${s.pending + s.agenciesPending} waiting`, '#e8762c'], ['students', 'Students', 'All campuses', '#00873F'], ['agencies', 'Agencies', 'Partners', '#7b4fd6'], ['rooms', 'Room Check', 'Open beds', '#0e7490'], ['quote', 'Quotation', 'Prices', '#e8762c'], ['invoices', 'Invoices', 'Overview', '#1f6fd6']]
    : ROLE === 'director' ? [['approvals', 'Approvals', `${s.pending} waiting`, '#e8762c'], ['students', 'Students', 'All campuses', '#00873F'], ['invoices', 'Invoices', 'Payments', '#1f6fd6'], ['rooms', 'Room Check', 'Open beds', '#0e7490'], ['quote', 'Quotation', 'Prices', '#7b4fd6']]
    : [['approvals', 'Approvals', `${s.pending + s.agenciesPending} waiting`, '#e8762c'], ['students', 'Students', 'All agencies', '#00873F'], ['invoices', 'Invoices', 'Payments', '#1f6fd6'], ['agencies', 'Agencies', 'Partners', '#7b4fd6'], ['rooms', 'Room Check', 'Open beds', '#0e7490']].concat(ROLE === 'super' ? [['setup', 'Rooms & Prices', 'Prices & rooms', '#475569']] : []);
  const parts = [['confirmed', 'Confirmed', '#00873F'], ['pending', 'Pending approval', '#f0a030'], ['enrolled', 'From EduCare', '#3d8bfd'], ['rejected', 'Rejected', '#e5484d']];
  const tot = parts.reduce((a, [k]) => a + (bs[k] || 0), 0);
  let acc = 0; const stops = tot ? parts.map(([k, , c]) => { const from = acc; acc += (bs[k] || 0) / tot * 360; return `${c} ${from}deg ${acc}deg`; }).join(',') : 'var(--chip) 0 360deg';
  const T = todos(d), tn = T.reduce((a, t) => a + (t.n ? 1 : 0), 0);
  /* the menu already lists every page: the dashboard only offers the two things agents start most often */
  const main = [CANREG() && `<a class="b p" href="#register">${ic('plus', '')}Register a student</a>`, has('quote') && ROLE === 'agent' && `<a class="b" href="#quote">${ic('quote', '')}Get a quotation</a>`].filter(Boolean).join('');
  paint(head(`Welcome, ${who}! 👋`, new Date(B.today + 'T00:00').toLocaleDateString('en-US', { weekday: 'long', month: 'long', day: 'numeric', year: 'numeric' }), ROLE === 'agent' ? main : '') + `
    <div class="dg3">
      <section class="card"><div class="ch"><h2>Task Overview</h2><a href="#students">View all ›</a></div>
        <div class="donut"><div class="ring" style="background:conic-gradient(${stops})"><div><span><small>Total students</small><b>${tot}</b></span></div></div>
        <div class="dl">${parts.map(([k, t, c]) => `<div style="--c:${c}"><i></i>${esc(t)}<b>${bs[k] || 0}</b></div>`).join('')}</div></div></section>
      <section class="card"><div class="ch"><h2>Recent Requests</h2><a href="#students">View all ›</a></div>
        ${d.recent.length ? `<div class="tw"><table class="t"><thead><tr><th>Date</th><th>Student</th><th>Status</th></tr></thead><tbody>${d.recent.slice(0, 5).map(r => `<tr class="rw" data-stu="${r.id}"><td class="nw">${fds(r.created_at)}</td><td><b>${esc(r.name)}</b><small>${esc(ROLE === 'agent' ? (r.course || '') + ' · ' + r.weeks + ' wks' : r.agency)}</small></td><td>${pill(r.status)}</td></tr>`).join('')}</tbody></table></div>` : `<p class="empty">No requests yet.${ROLE === 'agent' ? ' <a class="lnk" href="#register">Register a student ›</a>' : ''}</p>`}</section>
      <section class="card"><div class="ch"><h2>To-Do &amp; Alerts${tn ? `<span class="cntb">${tn}</span>` : ''}</h2></div>${todoList(T)}</section>
    </div>
    <div class="dg2">
      <section class="card"><div class="ch"><h2>Arriving soon</h2><a href="#students">Students ›</a></div>${(d.upcoming || []).length ? `<div class="tw"><table class="t"><thead><tr><th>Student</th><th>Campus</th><th>Starts</th></tr></thead><tbody>${d.upcoming.slice(0, 6).map(x => `<tr class="rw" data-stu="${x.id}"><td><b>${esc(x.name)}</b><small>${esc(ROLE === 'agent' ? (x.course || '') : x.agency)}</small></td><td>${camp(x.campus)}</td><td class="nw">${fds(x.start_date)} · ${x.weeks} wks</td></tr>`).join('')}</tbody></table></div>` : '<p class="empty">No students arriving soon.</p>'}</section>
      <section class="card"><h2>Key Schedule</h2><div id="calBox"></div></section>
    </div>`);
  calendar(B.today.slice(0, 7), B.today);
};
/* Key Schedule: arrivals (green dot) and departures (orange dot) per day */
async function calendar(ym, sel) {
  const box = $('#calBox'); if (!box) return;
  let d; try { d = await api('calendar', { month: ym }); } catch (e) { box.innerHTML = `<p class="note">${esc(e.message)}</p>`; return; }
  const [y, m] = ym.split('-').map(Number), first = new Date(y, m - 1, 1), start = new Date(y, m - 1, 1 - first.getDay());
  const by = {}; d.arr.forEach(x => (by[x.start_date] = by[x.start_date] || { a: [], d: [] }).a.push(x)); d.dep.forEach(x => (by[x.end_date] = by[x.end_date] || { a: [], d: [] }).d.push(x));
  const cells = []; for (let i = 0; i < 42; i++) { const t = new Date(start); t.setDate(start.getDate() + i); cells.push(t); }
  if (cells.slice(35).every(t => t.getMonth() !== m - 1)) cells.length = 35;
  const day = by[sel] || { a: [], d: [] };
  const mv = k => { const t = new Date(y, m - 1 + k, 1); return iso(t).slice(0, 7); };
  box.innerHTML = `<div class="calh"><button type="button" data-cal="${mv(-1)}" aria-label="Previous month">‹</button><b>${first.toLocaleDateString('en-US', { month: 'long', year: 'numeric' })}</b><button type="button" data-cal="${mv(1)}" aria-label="Next month">›</button></div>
    <div class="cal">${['Su', 'Mo', 'Tu', 'We', 'Th', 'Fr', 'Sa'].map(x => `<span class="h">${x}</span>`).join('')}${cells.map(t => { const k = iso(t), e = by[k]; return `<button type="button" data-day="${k}" class="${t.getMonth() !== m - 1 ? 'o ' : ''}${k === B.today ? 'td ' : ''}${k === sel ? 'on ' : ''}${e && !e.a.length ? 'dep' : ''}" aria-label="${fd(k)}">${t.getDate()}${e ? '<i></i>' : ''}</button>`; }).join('')}</div>
    <div class="cald"><b>${pd(sel).toLocaleDateString('en-US', { month: 'short', day: 'numeric', weekday: 'short' })}</b>
      <div style="--c:var(--lime)"><i></i>Arrivals (${(d.na && d.na[sel]) || day.a.length})${day.a.length ? ': ' + day.a.slice(0, 4).map(x => esc(x.name)).join(', ') + (((d.na && d.na[sel]) || day.a.length) > 4 ? '…' : '') : ''}</div>
      <div style="--c:var(--orange)"><i></i>Departures (${(d.nd && d.nd[sel]) || day.d.length})${day.d.length ? ': ' + day.d.slice(0, 4).map(x => esc(x.name)).join(', ') + (((d.nd && d.nd[sel]) || day.d.length) > 4 ? '…' : '') : ''}</div></div>`;
  box.onclick = e => { const c = e.target.closest('[data-cal]'); if (c) return calendar(c.dataset.cal, c.dataset.cal + '-01'); const b = e.target.closest('[data-day]'); if (b) calendar(b.dataset.day.slice(0, 7), b.dataset.day); };
}

/* ---------- student table (used on several screens) ---------- */
function studentTable(list, compact) {
  if (!list.length) return '<p class="empty">No students yet.</p>';
  const staff = ROLE !== 'agent';
  return `<div class="tw"><table class="t stack"><thead><tr>${compact ? '' : '<th>Reg. no.</th>'}<th>Student</th>${staff ? '<th>Agency</th>' : ''}<th>Campus</th>${compact ? '' : '<th>Course · room</th>'}<th>Period</th><th>Status</th></tr></thead><tbody>
  ${list.map(s => `<tr class="rw" data-stu="${s.id}" data-c="${esc(s.campus || '')}">${compact ? '' : `<td class="nw mono hide-m">${esc(s.no || '—')}</td>`}<td><b>${esc(s.name)}</b>${s.plan && +s.parts > 1 ? `<span class="partb" title="Study plan over more campuses">Part ${s.part} of ${s.parts}</span>` : ''}<small>${esc(s.nationality || (s.source === 'educare' ? 'From EduCare' : ''))}</small></td>
    ${staff ? `<td class="m2">${esc(s.agency)}</td>` : ''}<td class="hide-m">${camp(s.campus)}</td>${compact ? '' : `<td class="m2">${esc(s.course || '—')}${s.room ? ' · ' + esc(s.room) : ''}</td>`}
    <td class="nw m2">${s.start_date ? fds(s.start_date) + ' · ' + s.weeks + ' wks' : '—'}</td><td class="mr">${pill(s.status)}</td></tr>`).join('')}</tbody></table></div>`;
}

/* ---------- Quotation ---------- */
let QS = null;
SCREENS.quote = async () => {
  const q = QS || { campus: 'City', course: B.courses[0]?.id, room: firstRoom('City'), start: nextMonday(), weeks: 8, students: 1 };
  const roomPicks = (c, sel) => roomsOf(c).map(r => `<button type="button" data-v="${r.id}" aria-pressed="${String(r.id) === String(sel)}">${esc(rname(r))}<br><small style="font-weight:600">${r.cap} pax${+r.wk ? ' · ' + usd(r.wk) + '/wk' : ''}</small></button>`).join('') || '<p class="note">No room types for this campus yet (Rooms & Prices).</p>';
  const ql = await api('quotes');
  paint(head('Quotation', 'Price for any campus, course, room and dates.') + `
  <div class="g2"><form class="card" id="qf" novalidate>
    <fieldset class="fs"><legend><i>1</i>Course &amp; accommodation</legend>
      <label class="f">Campus<div class="pick" data-pick="campus">${B.campuses.map(c => `<button type="button" data-v="${c}" aria-pressed="${c === q.campus}">${c}</button>`).join('')}</div></label>
      <label class="f">Course<select name="course">${opts(B.courses.map(c => [c.id, `${c.name} · ${usd(c.wk)}/week`]), q.course)}</select></label>
      <label class="f">Room type<div class="pick" data-pick="room">${roomPicks(q.campus, q.room)}</div></label>
    </fieldset>
    <fieldset class="fs"><legend><i>2</i>Dates &amp; students</legend>
      <div class="fg"><label class="f">Start date<input type="date" name="start" value="${esc(q.start < B.today ? nextMonday() : q.start)}" min="${esc(B.today)}"></label>
      <label class="f">Duration<select name="weeks">${opts(WEEKS.map(w => [w, w + ' weeks']), q.weeks)}</select></label>
      <label class="f">Number of students<input type="number" name="students" min="1" max="30" value="${q.students}"></label></div>
      <div id="qlegs"></div>
      <button type="button" class="addleg" id="qAddLeg"><span>＋</span><span><b>Add another campus after this</b><small>For a study plan like 4 weeks EOP → 4 weeks Sparta → 4 weeks City</small></span></button>
    </fieldset>
    <div class="acts">${ROLE === 'agent' ? '<button class="b p" type="submit">Save quotation</button>' : ''}<button class="b" type="button" id="qPdf">${ic('quote', '')}Save as PDF</button><button class="b" type="button" id="qMail">✉️ Send by email</button>${ROLE === 'agent' ? '<button class="b" type="button" id="q2r">Register this student ›</button>' : ''}</div>
    ${ROLE === 'agent' ? '' : '<p class="note">Agents save quotations to their list. You can still make a PDF or email this estimate.</p>'}
  </form>
  <aside class="card sum" id="qsum"><h2>Estimated price</h2><div id="qout"><div class="sk" style="height:180px"></div></div>
    <p class="note">This is an estimate. The final amount can change with the start date, promotions and availability.</p></aside></div>
  <section class="card" style="margin-top:18px"><h2>Saved quotations</h2>${ql.list.length ? `<div class="tw"><table class="t stack"><thead><tr><th>Quote no.</th>${ROLE !== 'agent' ? '<th>Agency</th>' : ''}<th>Campus</th><th>Course · room</th><th>Start</th><th>Students</th><th class="r">Total</th><th></th></tr></thead><tbody>
    ${ql.list.map(x => `<tr><td class="nw mono hide-m">${esc(x.no)}<small>${fds(x.created_at)}</small></td>${ROLE !== 'agent' ? `<td>${esc(x.agency)}</td>` : ''}<td class="hide-m">${camp(x.campus)}${x.legs ? JSON.parse(x.legs).map(l => ' → ' + camp(l.campus)).join('') : ''}</td><td class="m2">${esc(x.course)} · ${esc(x.room)}</td><td class="nw m2">${fds(x.start_date)} · ${x.weeks} wks</td><td class="hide-m">${x.students}</td><td class="r mr"><b>${usd(x.total)}</b></td>
      <td class="nw m2"><a class="b" href="quote.php?no=${encodeURIComponent(x.no)}" target="_blank" rel="noopener">PDF</a> <button class="b" type="button" data-qmail="${esc(x.no)}">Email</button> ${ROLE === 'agent' ? `<button class="b" type="button" data-fromq='${esc(JSON.stringify({ campus: x.campus, course: x.course_id, room: x.room_type_id, start: x.start_date, weeks: x.weeks, legs: x.legs || '' }))}'>Register</button>` : ''}</td></tr>`).join('')}</tbody></table></div>` : '<p class="empty">No saved quotations yet.</p>'}</section>`);
  view.querySelector('.vin').addEventListener('click', e => { const m = e.target.closest('[data-qmail]'); if (m) quoteMail({ no: m.dataset.qmail }); });
  const f = $('#qf');
  /* more campuses after the first one; each starts the Monday after the one before */
  const QL = (q.legs ? (typeof q.legs === 'string' ? JSON.parse(q.legs) : q.legs) : []).map(x => ({ ...x }));
  const addW = (d, w) => plusDays(d, w * 7);
  const qlStart = i => { let st = addW(f.start.value, +f.weeks.value); for (let k = 0; k < i; k++) st = addW(st, +QL[k].weeks); return st; };
  const drawQL = () => { $('#qlegs').innerHTML = QL.map((L, i) => `<div class="leg" data-i="${i}"><div class="legh"><span class="legn">Part ${i + 2}</span><b>Starts ${esc(fd(qlStart(i)))}</b><small>right after part ${i + 1}</small><button type="button" class="ib legx" data-qrm="${i}" aria-label="Remove part ${i + 2}">✕</button></div>
      <div class="pick" data-pick="qleg" data-i="${i}">${B.campuses.map(c => `<button type="button" data-v="${c}" aria-pressed="${c === L.campus}">${c}</button>`).join('')}</div>
      <div class="fg"><label class="f">Course<select data-qf="course">${opts(B.courses.map(c => [c.id, c.name]), L.course)}</select></label>
      <label class="f">Room type<select data-qf="room">${opts(roomsOf(L.campus).map(r => [r.id, `${rname(r)} (${r.cap} pax)`]), L.room)}</select></label>
      <label class="f">Duration<select data-qf="weeks">${opts(WEEKS.map(w => [w, w + ' weeks']), L.weeks)}</select></label></div><p class="legst" data-qst="${i}"></p></div>`).join('');
    const ab = $('#qAddLeg'); ab.hidden = QL.length >= 4; $('b', ab).textContent = QL.length ? 'Add one more campus' : 'Add another campus after this'; calc(); };
  const read = () => ({ campus: $('[data-pick=campus] [aria-pressed=true]', f)?.dataset.v, room: $('[data-pick=room] [aria-pressed=true]', f)?.dataset.v, course: f.course.value, start: f.start.value, weeks: f.weeks.value, students: f.students.value,
    ...(QL.length ? { legs: JSON.stringify(QL.map(x => ({ campus: x.campus, course: x.course, room: x.room, weeks: +x.weeks }))) } : {}) });
  const calc = debounce(async () => {
    if (!document.body.contains(f)) return;
    const v = read(); QS = v;
    try {
      const r = await api('quote_calc', v), p = r.price, n = Math.max(1, +v.students || 1);
      if (!$('#qout')) return;
      if (QL.length) {
        const res = await Promise.all(QL.map((L, i) => api('quote_calc', { campus: L.campus, course: L.course, room: L.room, start: qlStart(i), weeks: L.weeks, students: n }).catch(e => ({ err: e.message }))));
        if (!$('#qout')) return;
        const rows = [{ c: v.campus, s: v.start, e: r.end, w: +v.weeks, sub: p.tuition + p.room, free: r.free }];
        res.forEach((x, i) => { rows.push({ c: QL[i].campus, s: qlStart(i), e: x.end, w: +QL[i].weeks, sub: x.price ? x.price.tuition + x.price.room : 0, free: x.err ? 0 : x.free, err: x.err });
          const el = $(`[data-qst="${i}"]`); if (el) el.innerHTML = x.err ? `<span class="bad">⚠️ ${esc(x.err)}</span>` : x.free < n ? `<span class="bad">⚠️ Not enough beds in this room type for these dates.</span>` : `<span class="good">✓ ${x.free} bed${x.free === 1 ? '' : 's'} free · ${usd(x.price.tuition + x.price.room)} · ends ${esc(fd(x.end))}</span>`; });
        const per = rows.reduce((a, x) => a + x.sub, 0) + p.fee;
        $('#qout').innerHTML = `<div class="plan">${rows.map((x, i) => `<div class="pl ${x.free >= n && !x.err ? '' : 'bad'}"><span class="pld" style="--cc:var(--${x.c.toLowerCase()})"></span><div><b>Part ${i + 1} · ${camp(x.c)}</b><small>${esc(fd(x.s))} – ${esc(fd(x.e))} · ${x.w} weeks</small></div><b class="plp">${usd(x.sub)}</b></div>`).join('')}</div>
          <div class="ln"><span>Registration fee (once)</span><b>${usd(p.fee)}</b></div>${n > 1 ? `<div class="ln"><span>Per student</span><b>${usd(per)}</b></div><div class="ln"><span>Students</span><b>× ${n}</b></div>` : ''}
          <div class="tot"><span>Total · ${rows.reduce((a, x) => a + x.w, 0)} weeks</span><b>${usd(per * n)}</b></div>`;
        return;
      }
      $('#qout').innerHTML = `<div class="ln"><span>Tuition (${v.weeks} weeks)</span><b>${usd(p.tuition)}</b></div><div class="ln"><span>Accommodation (${v.weeks} weeks)</span><b>${usd(p.room)}</b></div><div class="ln"><span>Registration fee</span><b>${usd(p.fee)}</b></div>
        ${n > 1 ? `<div class="ln"><span>Per student</span><b>${usd(p.per)}</b></div><div class="ln"><span>Students</span><b>× ${n}</b></div>` : ''}
        <div class="tot"><span>Total (USD)</span><b>${usd(p.total)}</b></div><div class="ln"><span>Dates</span><b>${fd(v.start)} – ${fd(r.end)}</b></div>
        <div class="avl">${bedPill(r.free)}<span>${r.free < n ? 'Not enough beds for ' + n + ' student' + (n > 1 ? 's' : '') + ' – try another room or date.' : 'Beds are open for these dates.'}</span></div>`;
    } catch (e) { if ($('#qout')) $('#qout').innerHTML = `<p class="note">${esc(e.message)}</p>`; }
  });
  $('#qAddLeg').onclick = () => { const used = [read().campus, ...QL.map(l => l.campus)], c = B.campuses.find(x => !used.includes(x)) || B.campuses[0];
    QL.push({ campus: c, course: f.course.value, room: firstRoom(c), weeks: 4 }); drawQL(); };
  $('#qlegs').addEventListener('click', e => { const x = e.target.closest('[data-qrm]'); if (x) { QL.splice(+x.dataset.qrm, 1); drawQL(); return; }
    const b = e.target.closest('[data-pick=qleg] button'); if (!b) return; const i = +b.parentNode.dataset.i; QL[i].campus = b.dataset.v; QL[i].room = firstRoom(b.dataset.v); drawQL(); });
  $('#qlegs').addEventListener('change', e => { const el = e.target.closest('[data-qf]'); if (!el) return; e.stopPropagation(); const i = +el.closest('.leg').dataset.i; QL[i][el.dataset.qf] = el.value; el.dataset.qf === 'weeks' ? drawQL() : calc(); });
  f.addEventListener('click', e => { const b = e.target.closest('[data-pick=campus] button, [data-pick=room] button'); if (!b) return; $$('button', b.parentNode).forEach(x => x.setAttribute('aria-pressed', x === b));
    if (b.parentNode.dataset.pick === 'campus') $('[data-pick=room]', f).innerHTML = roomPicks(b.dataset.v, firstRoom(b.dataset.v)); calc(); });
  f.addEventListener('input', calc); f.addEventListener('change', e => { if (QL.length && (e.target === f.start || e.target === f.weeks)) drawQL(); else calc(); }); if (QL.length) drawQL(); else calc();
  f.addEventListener('submit', async e => { e.preventDefault(); try { const r = await api('quote_save', read()); QS = { ...read(), legs: '' }; toast('Quotation ' + r.no + ' saved'); SCREENS.quote(); } catch (er) { toast(er.message, 'err'); } });
  $('#q2r')?.addEventListener('click', () => { REG = read(); go('register'); });
  $('#qPdf').onclick = () => { const v = read(); if (!v.start) return toast('Pick a start date', 'err'); window.open('quote.php?' + new URLSearchParams(v), '_blank', 'noopener'); };
  $('#qMail').onclick = () => quoteMail(read());
};

/* send a quotation by email (saved quote: {no}; estimate: the form values) */
function quoteMail(v) {
  const el = sheet('Send quotation by email', `<form id="qmf" class="fg"><label class="f">Send to<input type="email" name="to" required placeholder="student or agency email" value="${esc(ROLE === 'agent' ? (ME.email && !/@users\.beciportal$/.test(ME.email) ? ME.email : '') : '')}"></label>
    <label class="f"><span>Message <small>(optional)</small></span><textarea name="msg" rows="3" maxlength="1000" placeholder="Hi! Here is your quotation for studying at BECI."></textarea></label></form>
    <p class="note">The email has the full quotation and a link to save it as PDF.</p><p class="note" id="qmm"></p>`,
    '<button class="b" type="button" data-close>Cancel</button><button class="b p" type="button" id="qmGo">Send email</button>');
  $('#qmGo', el).onclick = async () => { const f = $('#qmf', el); if (!f.to.checkValidity()) { f.to.focus(); return; } const b = $('#qmGo', el); b.disabled = true; b.textContent = 'Sending…';
    try { const r = await api('quote_mail', Object.assign({}, v, { to: f.to.value, msg: f.msg.value })); closeSheet(); notify('Quotation sent ✉️', r.msg, 'ok'); }
    catch (e) { $('#qmm', el).textContent = e.message; b.disabled = false; b.textContent = 'Send email'; } };
}

/* ---------- Room Check ---------- */
let RS = null, RC_CAMP = null;
const countUp = (el, to) => { const t0 = performance.now(), from = 0, dur = 700; if (matchMedia('(prefers-reduced-motion: reduce)').matches) { el.textContent = to; return; }
  const step = t => { const k = Math.min(1, (t - t0) / dur), e = 1 - Math.pow(1 - k, 3); el.textContent = Math.round(from + (to - from) * e); if (k < 1) requestAnimationFrame(step); }; requestAnimationFrame(step); };
SCREENS.rooms = async () => {
  const r = RS || { start: nextMonday(), weeks: 8 };
  const staff = ROLE !== 'agent';
  paint(head('Room Check', staff ? 'Free beds at each campus for your dates.' : 'Free beds at each campus for your dates.', (staff ? `<button class="b" type="button" id="boardGo">▦ Comprehensive view</button>` : '') + (ACTS() ? `<button class="b p" type="button" id="holdNew">${ic('rooms', '')}Hold a room</button>` : '')) + `
  <form class="card rcf" id="rf"><label class="f">Check-in date<input type="date" name="start" value="${esc(r.start < B.today ? nextMonday() : r.start)}" min="${esc(B.today)}"></label>
    <label class="f">Duration<select name="weeks">${opts(WEEKS.map(w => [w, w + ' weeks']), r.weeks)}</select></label>
    <div class="rcq"><span class="note">Quick:</span>${[0, 1, 2, 4].map(k => `<button type="button" class="chipb" data-q="${k}">${k ? '+' + k + ' wk' : 'Next Monday'}</button>`).join('')}</div>
    <div class="rcd" id="rh"></div></form>
  <div class="cgrid" id="csum"><div class="sk"></div><div class="sk"></div><div class="sk"></div></div>
  <section class="card" style="margin-top:18px"><div class="ch"><h2 id="rtitle">Room types</h2><div class="legend" style="margin:0"><span style="--c:#9aa7a0">Booked</span>${staff ? '<span style="--c:#7b4fd6">On hold</span>' : ''}<span style="--c:var(--g)">Free</span></div></div><div id="rout"><div class="sk"></div></div></section>
  ${staff ? '<section class="card" style="margin-top:18px"><div class="ch"><h2>Room Holds</h2><span class="note">Each hold lasts 24 hours</span></div><div id="hout"><div class="sk"></div></div></section>' : ''}`);
  const f = $('#rf');
  let D = null;
  const draw = () => {
    if (!D || !$('#rout')) return;
    const tot = c => roomsOf(c).reduce((a, x) => { const g = D.grid[c]?.[x.id] || { free: 0, held: 0, beds: 0 }; a.free += Math.max(0, g.free); a.held += g.held || 0; a.beds += g.beds; return a; }, { free: 0, held: 0, beds: 0 });
    if (!RC_CAMP) RC_CAMP = B.campuses.slice().sort((x, y) => tot(y).free - tot(x).free)[0];
    $('#csum').innerHTML = B.campuses.map((c, i) => { const t = tot(c), used = Math.max(0, t.beds - t.free - t.held), pc = v => t.beds ? (v / t.beds * 100).toFixed(1) : 0;
      return `<button type="button" class="csum ${esc(c)}" data-camp="${c}" aria-pressed="${c === RC_CAMP}" style="animation-delay:${i * 70}ms">
        <span class="cname">${esc(c)} Campus</span><b class="big" data-count="${t.free}">0</b><span class="cfree">Beds free</span>
        <span class="bar3"><i class="u" data-w="${pc(used)}"></i><i class="h" data-w="${pc(t.held)}"></i><i class="f" data-w="${pc(t.free)}"></i></span>
        <span class="cmeta">${t.beds ? Math.round(used / t.beds * 100) + '% booked' : 'No rooms set yet'}${staff && t.held ? ` · ${t.held} on hold` : ''} · ${t.beds} beds</span></button>`; }).join('');
    const list = roomsOf(RC_CAMP), groups = {}; list.forEach(x => (groups[x.building || ''] = groups[x.building || ''] || []).push(x));
    $('#rtitle').innerHTML = camp(RC_CAMP) + ' Room types'; $('#rout').className = 'cz cz-' + RC_CAMP;
    let k = 0;
    $('#rout').innerHTML = Object.entries(groups).map(([gname, rs]) => `${Object.keys(groups).length > 1 || gname ? `<h3 class="rtgh">${esc(gname ? gname.replace(/^EOP /, '') : 'Rooms')}</h3>` : ''}<div class="rkg">${rs.map(x => {
      const g = D.grid[RC_CAMP]?.[x.id] || { free: 0, held: 0, beds: 0, rooms: 0 }, n = Math.max(0, g.free), used = Math.max(0, g.beds - n - (g.held || 0)), pc = v => g.beds ? (v / g.beds * 100).toFixed(1) : 0;
      const st = !g.beds ? ['No rooms', 'off'] : n <= 0 ? ['Full', 'full'] : n <= 2 ? ['Limited', 'lim'] : ['Available', 'ok'];
      return `<div class="rk ${st[1]}" style="animation-delay:${(k++) * 45}ms"><div class="rkh"><b>${esc(x.name)}</b><span class="st ${st[1] === 'off' ? 'off' : st[1] === 'full' ? 'full' : st[1] === 'lim' ? 'lim' : 'ok'}">${st[0]}</span></div>
        <div class="rkn"><b data-count="${n}">0</b><span>Free of ${g.beds} beds</span></div>
        <span class="bar3"><i class="u" data-w="${pc(used)}"></i><i class="h" data-w="${pc(g.held || 0)}"></i><i class="f" data-w="${pc(n)}"></i></span>
        <div class="rkm"><span>${ic('users', '')}${x.cap} per room</span><span>${g.rooms} room${g.rooms == 1 ? '' : 's'}</span>${+x.wk ? `<span>${usd(x.wk)}/wk</span>` : ''}${staff && g.held ? `<span class="held">${g.held} on hold</span>` : ''}</div>
        <div class="rka">${n > 0 ? (ACTS() && (!ME.campus || ME.campus === RC_CAMP) ? `<button class="b hb" type="button" data-hold="${x.id}" data-camp="${RC_CAMP}">Hold 24 h</button>` : '') + (!CANREG() ? '' : `<button class="b ${staff ? '' : 'p'}" type="button" data-rreg='${esc(JSON.stringify({ campus: RC_CAMP, room: x.id, start: RS.start, weeks: RS.weeks }))}'>Register</button>`) : '<span class="note">No beds for these dates</span>'}</div></div>`; }).join('')}</div>`).join('') || '<p class="empty">No room types at this campus.</p>';
    requestAnimationFrame(() => requestAnimationFrame(() => { $$('.bar3 i[data-w]', view).forEach(i => i.style.width = i.dataset.w + '%'); $$('[data-count]', view).forEach(el => countUp(el, +el.dataset.count)); }));
  };
  const load = async () => {
    RS = { start: f.start.value, weeks: f.weeks.value };
    try { D = await api('rooms', RS); if (!$('#rh')) return; $('#rh').innerHTML = `<span class="st ok">${fd(RS.start)} → ${fd(D.end)}</span>`; draw(); }
    catch (e) { if ($('#rout')) $('#rout').innerHTML = `<p class="note">${esc(e.message)}</p>`; }
  };
  f.addEventListener('change', load); load();
  f.addEventListener('click', e => { const q = e.target.closest('[data-q]'); if (!q) return; const d0 = pd(nextMonday()); d0.setDate(d0.getDate() + 7 * +q.dataset.q); f.start.value = iso(d0); load(); });
  view.querySelector('.vin').addEventListener('click', e => {
    const c = e.target.closest('[data-camp]:not([data-hold])'); if (c) { RC_CAMP = c.dataset.camp; draw(); return; }
    const g = e.target.closest('[data-rreg]'); if (g) { REG = JSON.parse(g.dataset.rreg); go('register'); }
  });
  if (!staff) return;
  const loadHolds = async () => {
    try {
      const { list } = await api('holds'); if (!$('#hout')) return;
      $('#hout').innerHTML = list.length ? `<div class="tw"><table class="t stack"><thead><tr><th>Room</th><th>Beds</th><th>Dates</th><th>For</th><th>Ends</th><th></th></tr></thead><tbody>${list.map(h => { const on = h.status === 'active';
        return `<tr class="${on ? '' : 'gone'}"><td>${camp(h.campus)} <b>${esc(rname({ campus: h.campus, building: h.building, name: h.room }))}</b></td><td class="m2">${h.beds} bed${h.beds == 1 ? '' : 's'}</td><td class="nw m2">${fds(h.start_date)} · ${h.weeks} wks</td>
          <td class="m2">${esc(h.agency || '')}${h.note ? `<small>${esc(h.note)}</small>` : ''}<small>By ${esc(h.by_name || '')}</small></td>
          <td class="mr">${on ? `<span class="st hold" data-left="${h.left}">${left(h.left)}</span>` : `<span class="st off">${esc({ expired: 'Expired', released: 'Released', used: 'Registered' }[h.status] || h.status)}</span>`}</td>
          <td class="nw m2">${on ? (CANREG() ? `<button class="b p" type="button" data-hreg='${esc(JSON.stringify({ hold: h.id, campus: h.campus, room: h.room_type_id, start: h.start_date, weeks: h.weeks, agency: h.agency_id }))}'>Register</button> ` : '') + `<button class="b" type="button" data-hrel="${h.id}">Release</button>` : ''}</td></tr>`; }).join('')}</tbody></table></div>`
        : '<p class="empty">No rooms on hold. Use "Hold 24 h" on a room type to keep beds for one day.</p>';
    } catch (e) { if ($('#hout')) $('#hout').innerHTML = `<p class="note">${esc(e.message)}</p>`; }
  };
  loadHolds();
  clearInterval(window.__holdT); window.__holdT = setInterval(() => { if (!$('#hout')) return clearInterval(window.__holdT); let reload = false;
    $$('#hout [data-left]').forEach(el => { const n = Math.max(0, +el.dataset.left - 30); el.dataset.left = n; el.textContent = left(n); if (!n) reload = true; }); if (reload) { load(); loadHolds(); notify('A room hold ended', 'Those beds are free again.', 'info'); } }, 30000);
  const after = () => { load(); loadHolds(); refreshCounts(); };
  $('#boardGo')?.addEventListener('click', () => { if (RC_CAMP) { BD.campus = RC_CAMP; BD.set = 1; } navTo('board'); });
  if ($('#holdNew')) $('#holdNew').onclick = () => holdSheet({ campus: RC_CAMP || 'City', start: RS.start, weeks: RS.weeks }, after);
  view.querySelector('.vin').addEventListener('click', async e => {
    const h = e.target.closest('[data-hold]'); if (h) return holdSheet({ campus: h.dataset.camp, room: h.dataset.hold, start: RS.start, weeks: RS.weeks }, after);
    const r = e.target.closest('[data-hrel]'); if (r) { if (!await confirmSheet('Release this hold?', 'The beds become free for everyone right away.', 'Release')) return; try { toast((await api('hold_release', { id: +r.dataset.hrel })).msg); after(); } catch (er) { toast(er.message, 'err'); } return; }
    const g = e.target.closest('[data-hreg]'); if (g) { REG = JSON.parse(g.dataset.hreg); go('register'); }
  });
};
const left = sec => { sec = Math.max(0, +sec || 0); if (!sec) return 'Ending…'; const h = Math.floor(sec / 3600), m = Math.ceil((sec % 3600) / 60); return (h ? h + 'h ' : '') + (m === 60 ? '59' : m) + 'm left'; };
async function holdSheet(p, done) {
  if (!AGS) AGS = (await api('agencies')).list.filter(a => a.status === 'approved');
  const el = sheet('Hold a room for 24 hours', `<form id="hf" class="fg">
    <label class="f">Campus<select name="campus">${opts((ME.campus ? [ME.campus] : B.campuses).map(c => [c, c + ' Campus']), ME.campus || p.campus)}</select></label>
    <label class="f">Room type<select name="room"></select></label>
    <label class="f">Start date<input type="date" name="start" value="${esc(p.start || nextMonday())}" min="${esc(B.today)}"></label>
    <label class="f">Duration<select name="weeks">${opts(WEEKS.map(w => [w, w + ' weeks']), p.weeks || 8)}</select></label>
    <label class="f">Beds<input type="number" name="beds" min="1" max="40" value="1"></label>
    <label class="f"><span>For agency <small>(optional)</small></span><select name="agency">${opts([['', '—'], ...AGS.map(a => [a.id, a.name])], '')}</select></label>
    <label class="f" style="grid-column:1/-1"><span>Note <small>(student name, reason…)</small></span><input type="text" name="note" maxlength="300"></label></form>
    <div class="avl" id="hav"></div><p class="note">The beds are blocked for everyone for <b>24 hours</b>, then they become free again by themselves. Use <b>Register</b> on the hold to turn it into a registration.</p>`,
    '<button class="b" type="button" data-close>Cancel</button><button class="b p" type="button" id="hGo">Hold for 24 hours</button>');
  const f = $('#hf', el);
  const rooms = sel => { f.room.innerHTML = opts(roomsOf(f.campus.value).map(r => [r.id, `${rname(r)} (${r.cap} pax)`]), sel || firstRoom(f.campus.value)); };
  const chk = debounce(async () => { try { const r = await api('quote_calc', { campus: f.campus.value, course: B.courses[0]?.id, room: f.room.value, start: f.start.value, weeks: f.weeks.value, students: 1 }); $('#hav', el).innerHTML = bedPill(r.free) + `<span>${fd(f.start.value)} – ${fd(r.end)}</span>`; $('#hGo', el).disabled = r.free < (+f.beds.value || 1); } catch (e) { $('#hav', el).textContent = e.message; } });
  rooms(p.room); chk();
  f.campus.onchange = () => { rooms(); chk(); }; f.addEventListener('input', chk); f.addEventListener('change', chk);
  $('#hGo', el).onclick = async () => { try { toast((await api('hold_add', Object.fromEntries(new FormData(f)))).msg); closeSheet(); done && done(); } catch (e) { toast(e.message, 'err'); } };
}

/* ---------- Register student ---------- */
let REG = null, AGS = null;
SCREENS.register = async () => {
  const p = Object.assign({ campus: 'City', course: B.courses[0]?.id, start: nextMonday(), weeks: 8 }, REG || {});
  if (!roomsOf(p.campus).some(r => String(r.id) === String(p.room))) p.room = firstRoom(p.campus);
  const roomOpts = (c, sel) => opts(roomsOf(c).map(r => [r.id, `${rname(r)} (${r.cap} pax)`]), sel);
  if (ROLE !== 'agent' && !AGS) AGS = (await api('agencies')).list.filter(a => a.status === 'approved');
  const ED = p.edit ? p : null;
  paint(head(ED ? 'Edit registration ' + (ED.no || '') : 'Student Registration', ED ? 'Change anything while BECI has not decided yet. Documents you add replace the old ones of the same kind.' : 'BECI reviews every registration. When it is approved, the invoice appears in Invoices.', ED ? '<button class="b" type="button" id="rgCancel">Cancel</button>' : '') + `
  <div class="g2"><form class="card" id="rgf" novalidate>
    ${p.hold ? `<input type="hidden" name="hold" value="${esc(p.hold)}"><div class="avl" style="margin-bottom:14px"><span class="st hold">From a hold</span><span>This registration uses one of the held beds.</span></div>` : ''}
    ${ROLE !== 'agent' ? `<fieldset class="fs"><legend><i>★</i>Agency</legend><label class="f">Register for<select name="agency" required>${opts([['', 'Choose the agency…'], ...AGS.map(a => [a.id, a.name])], p.agency || '')}</select></label></fieldset>` : ''}
    <fieldset class="fs"><legend><i>1</i>Student profile</legend><div class="fg">
      <label class="f"><span>Full name (as on passport) <span class="req">*</span></span><input type="text" name="name" required maxlength="160" autocomplete="off"></label>
      <label class="f"><span>Gender <span class="req">*</span></span><select name="gender">${opts([['F', 'Female'], ['M', 'Male']], 'F')}</select></label>
      <label class="f"><span>Date of birth <span class="req">*</span></span><input type="date" name="dob" required max="${esc(B.today)}"><small class="agen" id="ageNote" aria-live="polite"></small></label>
      <label class="f"><span>Nationality <span class="req">*</span></span><select name="nationality">${opts((ED && ED.nationality && !NATS.includes(ED.nationality) ? [ED.nationality, ...NATS] : NATS).map(n => [n, n]), ED?.nationality || 'Korea')}</select></label>
      <label class="f"><span>Passport no. <span class="req">*</span></span><input type="text" name="passport" required maxlength="40" autocomplete="off"></label></div></fieldset>
    <fieldset class="fs"><legend><i>2</i>Course &amp; accommodation</legend>
      <label class="f"><span>Campus <span class="req">*</span></span><div class="pick" data-pick="campus">${B.campuses.map(c => `<button type="button" data-v="${c}" aria-pressed="${c === p.campus}">${c}</button>`).join('')}</div></label>
      <div class="fg"><label class="f"><span>Course <span class="req">*</span></span><select name="course">${opts(B.courses.map(c => [c.id, c.name]), p.course)}</select></label>
      <label class="f"><span>Room type <span class="req">*</span></span><select name="room">${roomOpts(p.campus, p.room)}</select></label>
      <label class="f"><span>Start date <span class="req">*</span></span><input type="date" name="start" value="${esc(p.start)}" min="${esc(B.today)}"></label>
      <label class="f"><span>Duration <span class="req">*</span></span><select name="weeks">${opts(WEEKS.map(w => [w, w + ' weeks']), p.weeks)}</select></label></div>
      <div id="legs"></div>
      ${ED ? (ED.plan ? `<p class="note legnote">This is part ${ED.part} of a study plan. Profile changes apply to every part. To change campuses or dates, reject the plan and register it again.</p>` : '') : `<button type="button" class="addleg" id="addLeg"><span>＋</span><span><b>Add another campus after this</b><small>For a study plan like 4 weeks EOP → 4 weeks Sparta → 4 weeks City</small></span></button>`}</fieldset>
    <fieldset class="fs"><legend><i>3</i>Emergency contact</legend><div class="fg">
      <label class="f">Name &amp; relationship<input type="text" name="emer_name" maxlength="160" placeholder="e.g. Kim Sooyeon, mother"></label>
      <label class="f">Phone or email<input type="text" name="emer_contact" maxlength="160"></label></div>
      <label class="f"><span>Notes for BECI <small>(optional – roommate, diet, arrival…)</small></span><textarea name="notes" maxlength="1000"></textarea></label></fieldset>
    <fieldset class="fs"><legend><i>4</i>Documents <small style="font-weight:500;color:var(--soft)">PDF, JPG or PNG · up to 8 MB each</small></legend><div class="fg">
      <label class="f"><span>Passport copy ${ED ? '<small>(keep the old one or choose a new file)</small>' : '<span class="req">*</span>'}</span><input type="file" name="doc_passport" accept=".pdf,.jpg,.jpeg,.png" ${ED ? '' : 'required'}></label>
      <label class="f"><span>Application form ${ED ? '<small>(keep the old one or choose a new file)</small>' : '<span class="req">*</span>'}</span><input type="file" name="doc_application" accept=".pdf,.jpg,.jpeg,.png" ${ED ? '' : 'required'}></label>
      <label class="f">Flight itinerary<input type="file" name="doc_flight" accept=".pdf,.jpg,.jpeg,.png"></label>
      <label class="f">Other<input type="file" name="doc_other" accept=".pdf,.jpg,.jpeg,.png"></label></div></fieldset>
  </form>
  <aside class="card sum"><div class="ch"><h2>Registration Status</h2><span class="st pending" id="rstate">Draft</span></div>
    <ul class="chk" id="chk"><li data-k="info">Student information</li><li data-k="pass">Passport details</li><li data-k="course">Course &amp; accommodation</li><li data-k="docs">Required documents</li></ul>
    <h2 style="margin:10px 0 4px">Registration Summary</h2><div id="rsum"></div>
    ${ED && ED.docs.length ? `<h2 style="margin:12px 0 6px">Documents on file</h2><ul class="can">${ED.docs.map(d => `<li>${esc(d.kind)} · ${esc(d.orig_name)}</li>`).join('')}</ul>` : ''}
    <div class="ageban" id="ageBan" role="alert" hidden></div>
    <div class="ageban" id="mixBan" role="alert" hidden></div>
    <button class="b p big" type="button" id="rgo" style="width:100%">${ED ? '💾 Save changes' : ic('register', '') + 'Register student'}</button><p class="note" id="rmsg"></p></aside></div>`);
  REG = null;
  const f = $('#rgf');
  if (ED) { ['name', 'dob', 'passport', 'emer_name', 'emer_contact', 'notes'].forEach(k => { if (f[k] && ED[k] != null) f[k].value = ED[k]; }); if (ED.gender) f.gender.value = ED.gender; if (f.agency && ED.agency) f.agency.value = ED.agency;
    f.start.min = ED.start < B.today ? ED.start : B.today; $('#rgCancel').onclick = () => { navTo('students'); setTimeout(() => studentSheet(ED.edit), 350); }; }
  const campusV = () => $('[data-pick=campus] [aria-pressed=true]', f)?.dataset.v;
  /* ---- study plan: extra parts, each starts the Monday after the previous part ---- */
  const LEGS = [];
  const addWeeks = (d, w) => iso(new Date(new Date(d + 'T00:00').getTime() + w * 7 * 864e5));
  const legStart = i => { let st = addWeeks(f.start.value, +f.weeks.value); for (let k = 0; k < i; k++) st = addWeeks(st, +LEGS[k].weeks); return st; };
  const legHtml = (L, i) => `<div class="leg" data-i="${i}"><div class="legh"><span class="legn">Part ${i + 2}</span><b>Starts ${esc(fd(legStart(i)))}</b><small>right after part ${i + 1}</small><button type="button" class="ib legx" data-rm="${i}" aria-label="Remove part ${i + 2}">✕</button></div>
    <div class="pick" data-pick="leg" data-i="${i}">${B.campuses.map(c => `<button type="button" data-v="${c}" aria-pressed="${c === L.campus}">${c}</button>`).join('')}</div>
    <div class="fg"><label class="f">Course<select data-lf="course">${opts(B.courses.map(c => [c.id, c.name]), L.course)}</select></label>
    <label class="f">Room type<select data-lf="room">${roomOpts(L.campus, L.room)}</select></label>
    <label class="f">Duration<select data-lf="weeks">${opts(WEEKS.map(w => [w, w + ' weeks']), L.weeks)}</select></label></div>
    <p class="legst" data-st="${i}"></p></div>`;
  const drawLegs = () => { const box = $('#legs'); if (!box) return; box.innerHTML = LEGS.map(legHtml).join('');
    const al = $('#addLeg'); if (al) { al.hidden = LEGS.length >= 4; $('b', al).textContent = LEGS.length ? 'Add one more campus' : 'Add another campus after this'; }
    upd(); };
  $('#addLeg')?.addEventListener('click', () => { const used = [campusV(), ...LEGS.map(l => l.campus)]; const c = B.campuses.find(x => !used.includes(x)) || B.campuses[0];
    LEGS.push({ campus: c, course: f.course.value, room: firstRoom(c), weeks: 4 }); drawLegs(); setTimeout(() => $(`.leg[data-i="${LEGS.length - 1}"]`)?.scrollIntoView({ behavior: 'smooth', block: 'center' }), 60); });
  $('#legs').addEventListener('click', e => {
    const x = e.target.closest('[data-rm]'); if (x) { LEGS.splice(+x.dataset.rm, 1); drawLegs(); return; }
    const b = e.target.closest('[data-pick=leg] button'); if (!b) return; const i = +b.parentNode.dataset.i; LEGS[i].campus = b.dataset.v; LEGS[i].room = firstRoom(b.dataset.v); drawLegs(); });
  $('#legs').addEventListener('change', e => { const el = e.target.closest('[data-lf]'); if (!el) return; const i = +el.closest('.leg').dataset.i; LEGS[i][el.dataset.lf] = el.value; if (el.dataset.lf === 'weeks') drawLegs(); else upd(); });
  let free = 1;
  const upd = debounce(async () => {
    if (!document.body.contains(f)) return;
    const v = { campus: campusV(), course: f.course.value, room: f.room.value, start: f.start.value, weeks: f.weeks.value, students: 1 };
    const crs = B.courses.find(c => String(c.id) === v.course), rm = B.rooms.find(r => String(r.id) === v.room);
    let price = '', avl = '', mix = null;
    try { const r = await api('quote_calc', { ...v, nationality: f.nationality.value, gender: f.gender.value, skip: ED ? ED.edit : 0 }); free = r.free; mix = r.mix; price = `<div class="ln"><span>Tuition</span><b>${usd(r.price.tuition)}</b></div><div class="ln"><span>Accommodation</span><b>${usd(r.price.room)}</b></div><div class="ln"><span>Registration fee</span><b>${usd(r.price.fee)}</b></div><div class="tot"><span>Total</span><b>${usd(r.price.per)}</b></div><div class="ln"><span>Dates</span><b>${fds(v.start)} – ${fd(r.end)}</b></div>`; avl = `<div class="avl">${bedPill(r.free)}<span>${r.free < 1 ? 'No beds left – choose another room or date.' : esc(rname(rm)) + ' at ' + esc(v.campus)}</span></div>`; }
    catch (e) { free = 0; avl = `<p class="note">${esc(e.message)}</p>`; }
    if (!$('#rsum')) return;
    let legBad = false;
    if (LEGS.length) {
      /* each extra part: price, free beds, nationality and age */
      const res = await Promise.all(LEGS.map((L, i) => api('quote_calc', { campus: L.campus, course: L.course, room: L.room, start: legStart(i), weeks: L.weeks, students: 1, nationality: f.nationality.value, gender: f.gender.value }).catch(e => ({ err: e.message }))));
      if (!$('#rsum')) return;
      const p1 = await api('quote_calc', v).catch(() => null);
      let tot = p1 ? p1.price.tuition + p1.price.room : 0; const fee = p1 ? p1.price.fee : 0;
      const rows = [{ c: v.campus, s: v.start, w: +v.weeks, crs: crs?.name, rm: rname(rm), sub: tot, ok: (free > 0 || !!p.hold) && !mix && ageFits(v.campus, f.dob.value, v.start) }];
      res.forEach((x, i) => { const L = LEGS[i], st = legStart(i), aok = ageFits(L.campus, f.dob.value, st), ok = !x.err && x.free > 0 && !x.mix && aok; if (!ok) legBad = true;
        const sub = x.price ? x.price.tuition + x.price.room : 0; tot += sub;
        rows.push({ c: L.campus, s: st, w: +L.weeks, crs: B.courses.find(c => String(c.id) === String(L.course))?.name, rm: rname(B.rooms.find(r => String(r.id) === String(L.room))), sub, ok });
        const el = $(`[data-st="${i}"]`); if (el) el.innerHTML = x.err ? `<span class="bad">⚠️ ${esc(x.err)}</span>` : !aok ? `<span class="bad">⚠️ ${esc(L.campus)} accepts ages ${ageText(ageRule(L.campus))}. The student is ${ageOn(f.dob.value, st)} on ${esc(fd(st))}.</span>`
          : x.mix ? `<span class="bad">⚠️ ${esc(x.mix.msg)}</span>` : x.free < 1 ? `<span class="bad">⚠️ No free bed in this room type for these dates – choose another room type.</span>` : `<span class="good">✓ ${x.free} bed${x.free === 1 ? '' : 's'} free · ${usd(sub)} · ends ${esc(fd(x.end))}</span>`; });
      $('#rsum').innerHTML = `<div class="ln"><span>Student</span><b>${esc(f.name.value.toUpperCase() || '—')}</b></div>
        <div class="plan">${rows.map((x, i) => `<div class="pl ${x.ok ? '' : 'bad'}"><span class="pld" style="--cc:var(--${x.c.toLowerCase()})"></span><div><b>Part ${i + 1} · ${camp(x.c)}</b><small>${esc(fd(x.s))} · ${x.w} weeks · ${esc(x.crs || '')} · ${esc(x.rm || '')}</small></div><b class="plp">${usd(x.sub)}</b></div>`).join('')}</div>
        <div class="ln"><span>Registration fee (once)</span><b>${usd(fee)}</b></div><div class="tot"><span>Total · ${rows.reduce((a, x) => a + x.w, 0)} weeks</span><b>${usd(tot + fee)}</b></div>`;
    } else
    $('#rsum').innerHTML = `<div class="ln"><span>Student</span><b>${esc(f.name.value.toUpperCase() || '—')}</b></div><div class="ln"><span>Campus</span><b>${camp(v.campus)}</b></div><div class="ln"><span>Course</span><b>${esc(crs?.name || '')}</b></div><div class="ln"><span>Room</span><b>${esc(rname(rm))}</b></div>${price}${avl}`;
    const age = ageOn(f.dob.value, v.start), rule = ageRule(v.campus), fits = ageFits(v.campus, f.dob.value, v.start);
    const an = $('#ageNote'); if (an) { an.className = 'agen' + (f.dob.value ? (fits ? ' good' : ' bad') : '');
      an.innerHTML = !f.dob.value ? (rule ? `${esc(v.campus)} Campus: ages ${ageText(rule)} only` : '') : fits ? `Age ${age} on the start date${rule ? ` ✓ fits ${esc(v.campus)} (${ageText(rule)})` : ''}`
        : `⚠️ ${esc(v.campus)} Campus accepts students aged ${ageText(rule)}. This student is ${age} on the start date – please choose ${CAMPUSES_OK(v.campus, f.dob.value, v.start)}.`; }
    const ab = $('#ageBan'); if (ab) { ab.hidden = fits; if (!fits) ab.innerHTML = `<b>⚠️ This student cannot register at ${esc(v.campus)} Campus</b><span>${esc(v.campus)} accepts ages ${ageText(rule)}. The student is ${age} on ${esc(fd(v.start))}. Choose ${CAMPUSES_OK(v.campus, f.dob.value, v.start)}, or check the birthday.</span>`; }
    const mb = $('#mixBan'); if (mb) { mb.hidden = !mix; if (mix) mb.innerHTML = `<b>⚠️ Same nationality in this room type</b><span>${esc(mix.msg)}</span>${mix.next ? `<button type="button" class="b" id="mixNext">Use start date ${esc(fd(mix.next))}</button>` : ''}`; }
    $('#mixNext')?.addEventListener('click', () => { f.start.value = mix.next; f.start.dispatchEvent(new Event('change', { bubbles: true })); });
    const ok = { info: !!(f.name.value.trim() && f.dob.value) && fits, pass: !!f.passport.value.trim(), course: (free > 0 || !!p.hold) && !mix && !legBad, docs: ED ? true : !!(f.doc_passport.files.length && f.doc_application.files.length) };
    $$('#chk li').forEach(li => li.classList.toggle('ok', ok[li.dataset.k]));
    const all4 = Object.values(ok).every(Boolean); $('#rstate').textContent = all4 ? 'Ready' : 'Draft'; $('#rstate').className = 'st ' + (all4 ? 'ok' : 'pending');
    $('#rgo').disabled = (free < 1 && !p.hold) || !fits || !!mix || legBad;
    $('#rgo').lastChild.textContent = ED ? 'Save changes' : LEGS.length ? `Register study plan (${LEGS.length + 1} campuses)` : 'Register student';
  }, 200);
  f.addEventListener('click', e => { const b = e.target.closest('[data-pick=campus] button'); if (!b) return; $$('button', b.parentNode).forEach(x => x.setAttribute('aria-pressed', x === b)); f.room.innerHTML = roomOpts(b.dataset.v, firstRoom(b.dataset.v)); upd(); });
  f.addEventListener('input', upd); f.addEventListener('change', e => { if (LEGS.length && (e.target === f.start || e.target === f.weeks)) drawLegs(); else upd(); }); upd();
  if (!ED && p.legs) { try { (typeof p.legs === 'string' ? JSON.parse(p.legs) : p.legs).forEach(x => LEGS.push({ campus: x.campus, course: String(x.course), room: String(x.room), weeks: +x.weeks })); drawLegs(); } catch (e) {} }
  if (ED && ED.plan) { f.start.disabled = true; f.weeks.disabled = true; $$('[data-pick=campus] button', f).forEach(b => b.disabled = true); }
  $('#rgo').addEventListener('click', async () => {
    const miss = $$('[required]', f).find(x => x.type === 'file' ? !x.files.length : !x.value.trim());
    if (miss) { miss.focus(); miss.scrollIntoView({ block: 'center', behavior: 'smooth' }); $('#rmsg').textContent = 'Please fill in every field marked *.'; return; }
    if (!ageFits(campusV(), f.dob.value, f.start.value)) { f.dob.focus(); f.dob.scrollIntoView({ block: 'center', behavior: 'smooth' }); $('#rmsg').textContent = 'The age does not fit this campus.'; return; }
    const fdta = new FormData(f); fdta.set('campus', campusV()); if (ED) fdta.set('edit', ED.edit);
    if (ED && ED.plan) { fdta.set('start', f.start.value); fdta.set('weeks', f.weeks.value); }
    if (LEGS.length) fdta.set('legs', JSON.stringify(LEGS.map(L => ({ campus: L.campus, course: L.course, room: L.room, weeks: L.weeks }))));
    const b = $('#rgo'); b.disabled = true; b.textContent = 'Sending…'; $('#rmsg').textContent = '';
    try { const r = await api('register', fdta, true); toast(r.edited ? `Saved · ${r.no} · still waiting for BECI` : `Registered · ${r.no} · BECI will review it`); refreshCounts(); navTo('students'); setTimeout(() => studentSheet(r.id), 350); }
    catch (e) { $('#rmsg').textContent = e.message; toast(e.message, 'err'); b.disabled = false; b.innerHTML = ED ? '💾 Save changes' : ic('register', '') + 'Register student'; }
  });
};

/* ---------- Students ---------- */
const SF = { q: '', status: '', campus: '', agency: '', country: null, soon: false };
SCREENS.students = async () => {
  const hq = navQ();
  if (hq) { SF.status = ['pending', 'confirmed', 'rejected', 'enrolled', 'finished'].includes(hq) ? hq : ''; SF.soon = hq === 'soon'; if (hq === 'soon') SF.status = 'confirmed'; }
  if (ROLE !== 'agent' && !AGS) AGS = (await api('agencies')).list.filter(a => a.status === 'approved');
  if (SF.country === null) SF.country = MYC().join(',');
  const ctry = [...new Set(AGS ? AGS.map(a => a.country).filter(Boolean) : [])].sort();
  paint(head('Students', ROLE === 'agent' ? 'Everyone your agency registered.' : 'Every registration from every agency.', CANREG() ? `<a class="b p" href="#register">${ic('plus', '')}Register student</a>` : '') + `
  <div class="tool"><label class="search">${ic('search', '')}<input type="search" id="sq" placeholder="Search name or reg. no." value="${esc(SF.q)}"></label>
    <div class="seg" id="sseg">${[['', 'All'], ['pending', 'Pending'], ['confirmed', 'Confirmed'], ['rejected', 'Rejected'], ['enrolled', 'EduCare active'], ['finished', 'Finished']].map(([v, t]) => `<button type="button" data-v="${v}" aria-pressed="${SF.status === v}">${t}</button>`).join('')}</div>
    <select id="scamp" aria-label="Campus">${opts([['', 'All campuses'], ...B.campuses.map(c => [c, c])], SF.campus)}</select>
    ${ROLE !== 'agent' ? `<select id="sctry" aria-label="Country">${opts([['', 'All countries'], ...(MYC().length ? [[MYC().join(','), 'My countries · ' + MYC().join(', ')]] : []), ...ctry.map(c => [c, c])], SF.country)}</select>` : ''}
    ${ROLE !== 'agent' ? `<select id="sag" aria-label="Agency">${opts([['', 'All agencies'], ...AGS.map(a => [a.id, a.name])], SF.agency)}</select>` : ''}</div>
  ${SF.soon ? '<p class="note" style="margin:-6px 0 12px">Showing confirmed students arriving in the next 30 days. <button class="lnk" id="clrSoon">Show all</button></p>' : ''}
  <section class="card"><div id="sout"><div class="sk"></div></div></section>`);
  let seq = 0;
  const load = async () => {
    const my = ++seq;
    try {
      const d = await api('students', { ...SF, limit: 100, offset: 0 });
      if (!$('#sout') || my !== seq) return;
      const all = d.list.slice();
      const draw = () => { $('#sout').innerHTML = `<p class="note" style="margin-bottom:8px">${d.total.toLocaleString()} student${d.total === 1 ? '' : 's'}${all.length < d.total ? ` · showing ${all.length.toLocaleString()}` : ''}</p>` + studentTable(all, false); };
      draw();
      let more = d.more, next = d.next;
      const page = async () => { const x = await api('students', { ...SF, limit: 100, offset: next }); if (my !== seq || !$('#sout')) return; all.push(...x.list); more = x.more; next = x.next;
        const y = scrollY; draw(); scrollTo(0, y); moreRow($('#sout'), more, d.total - all.length, page); };
      moreRow($('#sout'), more, d.total - all.length, page);
    } catch (e) { if (my === seq && $('#sout')) $('#sout').innerHTML = `<p class="note">${esc(e.message)}</p>`; }
  };
  $('#sq').addEventListener('input', debounce(() => { SF.q = $('#sq').value; load(); }, 300));
  $('#sseg').addEventListener('click', e => { const b = e.target.closest('button'); if (!b) return; SF.status = b.dataset.v; SF.soon = false; $$('#sseg button').forEach(x => x.setAttribute('aria-pressed', x === b)); load(); });
  $('#scamp').addEventListener('change', e => { SF.campus = e.target.value; load(); });
  $('#sag')?.addEventListener('change', e => { SF.agency = e.target.value; load(); });
  $('#sctry')?.addEventListener('change', e => { SF.country = e.target.value; load(); });
  $('#clrSoon')?.addEventListener('click', () => { SF.soon = false; SF.status = ''; navTo('students', true); });
  load();
};

/* ---------- Comprehensive view: every room of a campus, week by week, with the students in it ---------- */
/* zoom: 3 months, 6 months (default) or a year of weeks; swipe sideways for the rest */
const BD_Z = { 13: '3 months', 26: '6 months', 52: '1 year' };
let BD = { campus: 'EOP', from: '', weeks: (() => { try { const v = +localStorage.getItem('bp_bdz'); return BD_Z[v] ? v : 26; } catch (e) { return 26; } })(), q: '', type: 0 };
const NATC = { korea: 'KR', korean: 'KR', 'south korea': 'KR', japan: 'JP', japanese: 'JP', china: 'CN', chinese: 'CN', taiwan: 'TW', taiwanese: 'TW', vietnam: 'VN', vietnamese: 'VN', 'viet nam': 'VN', thailand: 'TH', thai: 'TH',
  mongolia: 'MN', mongolian: 'MN', 'saudi arabia': 'SA', saudi: 'SA', 'saudi arabian': 'SA', russia: 'RU', russian: 'RU', brazil: 'BR', brazilian: 'BR', 'türkiye': 'TR', turkey: 'TR', turkish: 'TR', indonesia: 'ID', indonesian: 'ID',
  malaysia: 'MY', malaysian: 'MY', kazakhstan: 'KZ', kazakh: 'KZ', uzbekistan: 'UZ', uzbek: 'UZ', uae: 'AE', emirati: 'AE', 'united arab emirates': 'AE', kuwait: 'KW', kuwaiti: 'KW', oman: 'OM', omani: 'OM', qatar: 'QA', qatari: 'QA',
  myanmar: 'MM', cambodia: 'KH', cambodian: 'KH', laos: 'LA', spain: 'ES', spanish: 'ES', france: 'FR', french: 'FR', germany: 'DE', german: 'DE', italy: 'IT', italian: 'IT', colombia: 'CO', colombian: 'CO', mexico: 'MX', mexican: 'MX',
  chile: 'CL', chilean: 'CL', philippines: 'PH', filipino: 'PH', india: 'IN', indian: 'IN', nepal: 'NP', israel: 'IL', iran: 'IR', iraq: 'IQ', libya: 'LY', yemen: 'YE', jordan: 'JO', egypt: 'EG', 'united states': 'US', usa: 'US', american: 'US', 'hong kong': 'HK', macau: 'MO' };
/* a risky button asks once more by changing its own text (no pop-up dialogs) */
const confirmTwice = (b, txt) => { if (b.dataset.sure) return true; const old = b.textContent; b.dataset.sure = 1; b.textContent = txt; setTimeout(() => { delete b.dataset.sure; b.textContent = old; }, 3500); return false; };
const roomRange = L => { if (L.length > 3 && L.every(x => /^\d+$/.test(x))) { const n = L.map(Number); if (n.every((x, i) => !i || x === n[i - 1] + 1)) return L[0] + '–' + L[L.length - 1]; } return L.length > 8 ? L.slice(0, 8).join(', ') + ' …' : L.join(', '); };
const natCode = n => NATC[String(n || '').trim().toLowerCase()] || String(n || '?').slice(0, 3).toUpperCase();
const dayN = d => Math.round(Date.UTC(+d.slice(0, 4), +d.slice(5, 7) - 1, +d.slice(8, 10)) / 864e5);
const plusDays = (d, n) => new Date((dayN(d) + n) * 864e5).toISOString().slice(0, 10);
const mdy = d => (+d.slice(5, 7)) + '.' + (+d.slice(8, 10));
/* "May 9": where a stay begins or ends outside the weeks on screen */
const bdShort = d => new Date(d + 'T00:00:00').toLocaleDateString('en-US', { month: 'short', day: 'numeric' });
SCREENS.board = async () => {
  if (!BD.from) BD.from = B.today;
  if (ME.campus && ROLE === 'director' && !BD.set) BD.campus = ME.campus;
  paint(head('Comprehensive view', 'Who sleeps in which room, week by week.', `<button class="b" type="button" id="bdMore" aria-label="More">⋯ More</button>`) + `
  <div class="tool bdtool"><div class="seg" id="bdCamp">${B.campuses.map(c => `<button type="button" data-v="${c}" aria-pressed="${BD.campus === c}"><i class="cdot" style="--cc:var(--${c.toLowerCase()})"></i>${c}</button>`).join('')}</div>
    <div class="seg bdzoom" id="bdZoom" role="group" aria-label="How much time to show">${Object.entries(BD_Z).map(([w, t]) => `<button type="button" data-v="${w}" aria-pressed="${BD.weeks === +w}">${t}</button>`).join('')}</div>
    <div class="bdnav"><button class="b" type="button" data-sh="-1" aria-label="Earlier weeks">‹</button><button class="b bdrng" type="button" data-sh="0" title="Back to this week" id="bdRng">This week</button><button class="b" type="button" data-sh="1" aria-label="Later weeks">›</button></div>
    <select id="bdTypes" aria-label="Room type"><option value="">All room types</option></select>
    <label class="search">${ic('search', '')}<input type="search" id="bdQ" placeholder="Find a student" value="${esc(BD.q)}"></label></div>
  <div class="bdleg"><span><i class="lg ok"></i>Confirmed</span><span><i class="lg pend"></i>Waiting</span><span><i class="lg gm"></i>Male room</span><span><i class="lg gf"></i>Female room</span><b id="bdSum"></b></div>
  <section class="card bdcard cz-${esc(BD.campus)}" id="bdCard"><div id="bdOut"><div class="sk"></div></div></section>`);
  const out = $('#bdOut'); let D = null, seq = 0;
  const draw = () => {
    const N = D.weeks.length, from = dayN(D.from), span = N * 7, q = BD.q.trim().toLowerCase();
    const pos = s => { const e = dayN(s.end) + (new Date(s.end + 'T00:00').getDay() === 6 ? 1 : 0), a = Math.max(dayN(s.start), from), z = Math.min(e, from + span - 1); return `left:${(a - from) / span * 100}%;width:${(z - a + 1) / span * 100}%`; };
    const tw = D.weeks.findIndex(w => w.a <= B.today && w.z >= B.today);
    const lanesOf = stays => { const L = []; stays.slice().sort((x, y) => x.start < y.start ? -1 : 1).forEach(s => { let k = 0; while (L[k] && L[k][L[k].length - 1].end >= s.start) k++; (L[k] = L[k] || []).push(s); }); return L; };
    let used = 0, beds = 0, arr = 0, dep = 0;
    const W = D.weeks[tw >= 0 ? tw : 0], wkA = W.a, wkZ = W.z;
    const bar = s => { const hit = q && (s.name.toLowerCase().includes(q) || String(s.nat).toLowerCase().includes(q) || natCode(s.nat).toLowerCase() === q || String(s.agency).toLowerCase().includes(q));
      return `<button type="button" class="bb ${s.status === 'pending' ? 'pend' : 'ok'}${s.clash ? ' clash' : ''}${q ? (hit ? ' hit' : ' dim') : ''}${s.start < D.from ? ' cutl' : ''}${s.end > D.to ? ' cutr' : ''}" style="${pos(s)}" data-bs="${s.id}" title="${esc(`${s.room ? 'Room ' + s.room + ' · ' : ''}${s.name} (${s.g}) · ${s.nat} · ${s.weeks} weeks · ${fd(s.start)} – ${fd(s.end)} · ${s.agency}${s.status === 'pending' ? ' · waiting for approval' : ''}`)}">${s.start < D.from ? `<em class="bbl" aria-hidden="true">${esc(bdShort(s.start))} ←</em>` : ''}<b>${esc(s.name)}</b><span>${esc(natCode(s.nat))} · ${s.weeks}W${s.part ? ' · P' + s.part : ''}</span><span class="bbd">${esc(bdShort(s.start))} – ${esc(bdShort(s.end))}</span>${s.end > D.to ? `<em class="bbr" aria-label="until ${esc(fd(s.end))}">→ ${esc(bdShort(s.end))}</em>` : ''}</button>`; };
    const roomRow = (t, r, loose) => { const L = lanesOf(r.stays), n = Math.max(1, L.length);   // one line per bed in use, not per empty bed
      const now = r.stays.filter(s => s.start <= wkZ && s.end >= wkA).length;
      used += now; r.stays.forEach(s => { if (s.start >= wkA && s.start <= wkZ) arr++; if (s.end >= wkA && s.end <= wkZ) dep++; });
      if (!loose) beds += t.cap;
      return `<div class="bdr${loose ? ' loose' : ''}${r.g ? ' g' + r.g : ''}"><div class="bdn" title="${loose ? 'No room free for these students' : `Room ${esc(r.no)}${r.g ? (r.g === 'F' ? ' · female' : ' · male') : ''} · ${now} of ${t.cap} this week`}"><b>${loose ? '⚠️ Not placed' : esc(r.no)}</b></div>
        <div class="bdt">${Array.from({ length: n }, (_, k) => `<div class="lane${k >= t.cap ? ' over' : ''}">${(L[k] || []).map(s => bar({ ...s, room: loose ? '' : r.no })).join('')}</div>`).join('')}</div></div>`; };
    const named = new Set(D.labels_set || []), shown = D.types.filter(t => !BD.type || t.id === BD.type);
    const gsum = t => { const m = t.rooms.filter(r => r.g === 'M').length, w = t.rooms.filter(r => r.g === 'F').length; return (m ? ` <i class="gtag M">♂ ${m}</i>` : '') + (w ? ` <i class="gtag F">♀ ${w}</i>` : ''); };
    const sections = shown.map(t => `<div class="bdty"><div class="bdn"><span class="bdtn"><b>${esc((t.building ? t.building.replace(/^EOP /, '') + ' · ' : '') + t.name)}</b><small>${t.rooms.length} × ${t.cap} bed${t.cap === 1 ? '' : 's'}${t.held ? ` · ${t.held} on hold` : ''}${t.rooms.length && !named.has(t.id) ? ' · <em class="nonum">no room numbers</em>' : ''}</small>${D.can_edit ? `<button type="button" class="bdedit" data-lab="${t.id}" title="Change the name, beds and rooms of ${esc(t.name)}">Edit rooms</button>` : ''}</span></div><div class="bdtl"></div></div>`
      + t.rooms.map(r => roomRow(t, r)).join('') + (t.loose.length ? roomRow(t, { stays: t.loose }, true) : '')).join('');
    $('#bdTypes').innerHTML = `<option value="">All room types (${D.types.length})</option>` + D.types.map(t => `<option value="${t.id}"${BD.type === t.id ? ' selected' : ''}>${esc((t.building ? t.building.replace(/^EOP /, '') + ' · ' : '') + t.name)} (${t.rooms.length})</option>`).join(''); $('#bdTypes').hidden = D.types.length < 2;
    const nwPx = innerWidth <= 700 ? 70 : 96, avail = Math.max(300, (out.clientWidth || innerWidth - 40) - nwPx), cw = Math.max(N > 30 ? (innerWidth <= 700 ? 22 : 18) : N > 13 ? (innerWidth <= 700 ? 36 : 34) : (innerWidth <= 700 ? 44 : 48), Math.floor(avail / Math.min(N, innerWidth <= 700 ? (N > 30 ? 14 : N > 13 ? 9 : 6) : N)));
    out.innerHTML = D.types.length ? `<div class="bdsc"><div class="bd${cw < 44 ? ' bdc' : ''}${cw < 30 ? ' bdy' : ''}" style="--n:${N};--cw:${cw}px">
      <div class="bdh"><div class="bdn">Room</div><div class="bdw">${D.weeks.map((w, i) => { const d = new Date(w.a + 'T00:00'), newM = !i || w.a.slice(5, 7) !== D.weeks[i - 1].a.slice(5, 7);
        return `<div class="${i === tw ? 'now' : ''}${newM ? ' nm' : ''}" title="${esc(fd(w.a) + ' – ' + fd(w.z))}"><small>${newM ? d.toLocaleDateString('en-US', { month: 'short' }) : '&nbsp;'}</small><b>${d.getDate()}<i class="bdz">–${new Date(plusDays(w.a, 5) + 'T00:00').getDate()}</i></b></div>`; }).join('')}</div></div>
      ${sections}${tw >= 0 ? `<i class="bdnow" style="--i:${tw}"></i>` : ''}</div></div>` : `<p class="empty">No room types at this campus yet.${D.can_edit ? ' Tap ⋯ More › New room type.' : ''}</p>`;
    $('#bdRng').textContent = `${fd(D.from).replace(/, \d{4}$/, '')} – ${fd(D.to)}`;
    $('#bdSum').textContent = D.types.length ? `${tw >= 0 ? 'This week' : 'Week of ' + fd(wkA)}: ${used} of ${beds} beds used · ${arr} arriving · ${dep} leaving` : '';
    if (q) out.querySelector('.bb.hit')?.scrollIntoView({ block: 'center', inline: 'center', behavior: 'smooth' });
  };
  const load = async () => { const my = ++seq;
    try { const d = await api('board', { campus: BD.campus, from: BD.from, weeks: BD.weeks }); if (my !== seq || !$('#bdOut')) return; D = d; BD.from = d.from; draw();
      if (BD.type && !d.types.some(t => t.id === BD.type)) { BD.type = 0; draw(); } }
    catch (e) { if ($('#bdOut')) out.innerHTML = `<p class="note">${esc(e.message)}</p>`; } };
  const csv = () => { location.href = 'api.php?' + new URLSearchParams({ a: 'board_csv', campus: BD.campus, from: BD.from, weeks: BD.weeks }); };
  /* everything that is not used every day lives behind one button */
  $('#bdMore').onclick = () => {
    const el = sheet('More', `<div class="mlist">
      <button type="button" data-m="csv"><span>⤓</span><b>Download for Excel</b><small>${esc(BD.campus)} Campus, the weeks on screen</small></button>
      ${D && D.can_edit ? `<button type="button" data-m="new"><span>＋</span><b>New room type</b><small>At ${esc(BD.campus)} Campus</small></button>` : ''}
      ${D && D.is_super ? `<button type="button" data-m="sheet"><span>📋</span><b>Room list from the room sheet</b><small>Real rooms, types and ♂ / ♀ floors (2026)</small></button>` : ''}
      <button type="button" data-m="back"><span>‹</span><b>Back to Room Check</b><small>Open beds and holds</small></button></div>`);
    el.addEventListener('click', e => { const b = e.target.closest('[data-m]'), w = e.target.closest('#mW button');
      if (w) { BD.weeks = +w.dataset.v; closeSheet(); load(); return; }
      if (!b) return; const m = b.dataset.m; closeSheet();
      setTimeout(() => ({ csv, new: () => typeSheet(null), sheet: sheetRooms, back: () => navTo('rooms') })[m](), 250); });
  };
  $('#bdCamp').onclick = e => { const b = e.target.closest('button'); if (!b) return; BD.campus = b.dataset.v; BD.set = 1; $$('#bdCamp button').forEach(x => x.setAttribute('aria-pressed', x === b)); $('#bdCard').className = 'card bdcard cz-' + BD.campus; out.innerHTML = '<div class="sk"></div>'; load(); };
  $$('[data-sh]').forEach(b => b.onclick = () => { const k = +b.dataset.sh; BD.from = k ? plusDays(BD.from, k * Math.round(BD.weeks / 3) * 7) : B.today; load(); });
  BD.redraw = () => { if (D && $('#bdOut') && cur === 'board') draw(); };
  if (!BD.rz) { BD.rz = 1; let t; addEventListener('resize', () => { clearTimeout(t); t = setTimeout(() => BD.redraw && BD.redraw(), 200); }); }
  $('#bdZoom').onclick = e => { const b = e.target.closest('button'); if (!b) return; BD.weeks = +b.dataset.v; try { localStorage.setItem('bp_bdz', BD.weeks); } catch (x) {} $$('#bdZoom button').forEach(x => x.setAttribute('aria-pressed', x === b)); load(); };
  $('#bdTypes').onchange = e => { if (!D) return; BD.type = +e.target.value || 0; draw(); $('#bdOut .bdsc')?.scrollTo({ top: 0 }); };
  $('#bdQ').addEventListener('input', debounce(() => { BD.q = $('#bdQ').value; if (D) draw(); }, 200));
  out.addEventListener('click', e => { const lb = e.target.closest('[data-lab]'); if (lb && D) { typeSheet(D.types.find(t => t.id === +lb.dataset.lab)); return; }
    const b = e.target.closest('[data-bs]'); if (!b || !D) return;
    let s, t; D.types.forEach(x => [...x.rooms, { no: null, stays: x.loose }].forEach(r => r.stays.forEach(y => { if (y.id === +b.dataset.bs) { s = { ...y, room: r.no }; t = x; } })));
    if (s) bedSheet(s, t); });
  const sheetRooms = async () => {
    let d; try { d = await api('rooms_sheet', {}); } catch (e) { toast(e.message, 'err'); return; }
    const gl = g => g === 'M' ? '<i class="gtag M">♂</i>' : g === 'F' ? '<i class="gtag F">♀</i>' : '';
    const byC = {}; d.plan.forEach(p => (byC[p.campus] = byC[p.campus] || []).push(p));
    const el = sheet('Room list from the room sheet', `<p class="note" style="margin-top:0">This sets the real rooms of all three campuses from the room sheet. Prices stay the same. Students who have not arrived yet are placed again into these rooms.</p>
      ${Object.entries(byC).map(([c, L]) => `<h3 class="gh" style="margin:14px 0 6px">${camp(c)} Campus</h3>${L.map(p => `<div class="rsr"><div><b>${esc((p.building ? p.building.replace(/^EOP /, '') + ' · ' : '') + p.name)}</b><small>${p.rooms.length} room${p.rooms.length === 1 ? '' : 's'} · ${p.cap} bed${p.cap === 1 ? '' : 's'} each${p.was !== null && (p.was !== p.rooms.length || p.cap_was !== p.cap) ? ` · now ${p.was} rooms${p.cap_was !== p.cap ? ', ' + p.cap_was + ' beds' : ''}` : p.id ? '' : ' · new room type'}</small></div>
        <div class="rsn">${p.rooms.map((n, i) => `<span>${esc(n)}${gl(p.g[i])}</span>`).join('')}</div></div>`).join('')}`).join('')}
      <p class="note">EOP Dormitories: 2nd floor male, 3rd and 4th floor female. Mansion: 5th floor male, 6th and 7th floor female. Sparta: 2nd floor male, 3rd floor female. City: 805 and 816 female, 806 male; studios with a blocked second bed are single, 813, 817, 819 and 820 are double. Rooms 719–721 and 321 are empty in 2026 and left out. Taken from the 2026 weeks of the sheet only. You can change any room later with “Edit rooms”.</p>`,
      '<button class="b" type="button" data-close>Cancel</button><button class="b p" type="button" id="rsGo">Apply room list</button>');
    $('#rsGo', el).onclick = async () => { try { toast((await api('rooms_sheet', { do: 'apply' })).msg); closeSheet(); try { B = await api('me'); } catch (e2) {} load(); } catch (e) { toast(e.message, 'err'); } };
  };
  /* one editor per room type: name, beds per room, and its rooms (numbers, ♂ / ♀, add / remove). t = null: a new room type */
  const typeSheet = t => {
    const isNew = !t; t = t || { id: 0, name: '', building: '', cap: 2, wk: 0, rooms: [] };
    const named = !isNew && (D.labels_set || []).includes(t.id);
    const row = (no, g, ph) => `<label><span></span><input type="text" data-li value="${esc(no)}" placeholder="${esc(ph || 'Room no.')}" maxlength="30"><button type="button" class="gsw ${g || 'A'}" data-gi data-g="${g || ''}" title="Who can stay in this room – tap to change">${g === 'M' ? '♂' : g === 'F' ? '♀' : 'All'}</button><button type="button" class="lbx" data-rmr aria-label="Remove this room">✕</button></label>`;
    const el = sheet(isNew ? `New room type · ${BD.campus}` : `${t.name} · ${BD.campus}`, `
      <div class="fg"><label class="f">Room type name<input type="text" id="tyName" value="${esc(t.name)}" placeholder="e.g. Twin" maxlength="80"></label>
        <label class="f">Beds per room<div class="stp tystp"><button type="button" data-cd="-1" aria-label="Fewer beds">−</button><input type="number" id="tyCap" min="1" max="12" value="${t.cap}"><button type="button" data-cd="1" aria-label="More beds">+</button></div></label></div>
      <label class="f">Building <small class="note">(optional)</small><input type="text" id="tyBld" value="${esc(t.building || '')}" placeholder="e.g. EOP Mansion" maxlength="80"></label>
      <div class="tyh"><b>Rooms <em id="tyCnt"></em></b><span class="tyq"><button type="button" class="lnk" data-allg="M">all ♂</button> · <button type="button" class="lnk" data-allg="F">all ♀</button> · <button type="button" class="lnk" data-allg="">all anyone</button></span></div>
      <div class="lbgrid">${t.rooms.map(r => row(named ? r.no : '', r.g, r.no)).join('')}</div>
      <button type="button" class="b" id="lbAdd" style="margin-top:10px">＋ Add a room</button>
      <p class="note">Type the number on each door. Tap ♂ / ♀ / All to set who can stay. A shared room never has male and female students at the same time. Students keep their room when you rename it.${isNew ? ' Set the price in Rooms & Prices.' : ''}</p>`,
      `${isNew ? '' : '<button class="b danger" type="button" id="tyDel">Remove room type</button>'}<button class="b" type="button" data-close>Cancel</button><button class="b p" type="button" id="lbSave">Save</button>`);
    $('#tyDel', el)?.addEventListener('click', async () => { if (!confirmTwice($('#tyDel', el), 'Tap again to remove')) return;
      try { toast((await api('setup_remove', { kind: 'room', id: t.id })).msg); closeSheet(); BD.type = 0; load(); } catch (er) { toast(er.message, 'err'); } });
    const grid = $('.lbgrid', el), cnt = () => { const n = $$('[data-li]', el).length; $('#tyCnt', el).textContent = `${n} room${n === 1 ? '' : 's'} · ${n * (+$('#tyCap', el).value || 1)} beds`; $$('.lbgrid label', el).forEach((l, i) => $('span', l).textContent = i + 1); };
    const setG = (b, g) => { b.dataset.g = g; b.className = 'gsw ' + (g || 'A'); b.textContent = g === 'M' ? '♂' : g === 'F' ? '♀' : 'All'; };
    grid.addEventListener('click', e => { const x = e.target.closest('[data-rmr]'); if (x) { x.closest('label').remove(); cnt(); return; } const g = e.target.closest('[data-gi]'); if (g) setG(g, { '': 'M', M: 'F', F: '' }[g.dataset.g]); });
    $('#lbAdd', el).onclick = () => { const last = $$('[data-li]', el).pop(), v = last ? (last.value.trim() || last.placeholder) : '', m = v.match(/^(\D*?)(\d+)(\D*)$/), lg = last ? last.nextElementSibling.dataset.g : '';
      grid.insertAdjacentHTML('beforeend', row(m ? m[1] + String(+m[2] + 1).padStart(m[2].length, '0') + m[3] : '', lg)); cnt(); $$('[data-li]', el).pop().focus(); };
    $$('[data-allg]', el).forEach(b => b.onclick = () => $$('[data-gi]', el).forEach(x => setG(x, b.dataset.allg)));
    $$('[data-cd]', el).forEach(b => b.onclick = () => { const i = $('#tyCap', el); i.value = Math.max(1, Math.min(12, (+i.value || 1) + +b.dataset.cd)); cnt(); });
    $('#tyCap', el).oninput = cnt; cnt();
    $('#lbSave', el).onclick = async () => {
      const L = $$('[data-li]', el).map(x => x.value.trim() || (x.placeholder !== 'Room no.' ? x.placeholder : '')), Gs = $$('[data-gi]', el).map(x => x.dataset.g);
      if (L.some(x => !x)) { toast('Type a number for every room (or remove the empty one).', 'err'); return; }
      const name = $('#tyName', el).value.trim(); if (!name) { toast('Give the room type a name.', 'err'); return; }
      const b = $('#lbSave', el); b.disabled = true;
      try { const r = await api('setup_item', { kind: 'room', id: t.id || undefined, campus: BD.campus, building: $('#tyBld', el).value.trim(), name, cap: +$('#tyCap', el).value || 1, rooms: L.length, wk: t.wk || 0, active: 1 });
        await api('room_labels', { id: r.id || t.id, labels: L, genders: Gs });
        toast(isNew ? `${name} added` : 'Saved'); closeSheet(); try { B = await api('me'); } catch (e2) {} load(); }
      catch (er) { b.disabled = false; toast(er.message, 'err'); } };
  };
  const bedSheet = (s, t) => {
    const el = sheet(s.name, `<div class="kvs">${[['Nationality', s.nat], ['Gender', s.g === 'F' ? 'Female' : 'Male'], ['Room', s.room ? `${s.room} · ${t.name}` : 'Not placed yet'], ['Stay', `${fd(s.start)} – ${fd(s.end)} (${s.weeks} weeks)`], ['Agency', s.agency], ['Status', s.status === 'pending' ? 'Waiting for approval' : 'Confirmed']].map(([a, b]) => `<div class="kv"><span>${esc(a)}</span><b>${esc(b)}</b></div>`).join('')}</div>
      ${D.can_move && t.rooms.length > 1 ? `<label class="f" style="margin-top:14px">Move to room<select id="bmTo">${opts(t.rooms.map(r => [r.no, r.no + (r.g ? (r.g === 'F' ? ' ♀' : ' ♂') : '') + (r.no === s.room ? ' (now)' : '')]), s.room || '')}</select></label><p class="note">Rooms of the same type only. A full room, or one with the same nationality at the same time, is refused.</p>` : ''}`,
      `<button class="b" type="button" id="bmOpen">Open student</button>${D.can_move && t.rooms.length > 1 ? '<button class="b p" type="button" id="bmGo">Move</button>' : ''}`);
    $('#bmOpen', el).onclick = () => { closeSheet(); setTimeout(() => studentSheet(s.id), 300); };
    $('#bmGo', el)?.addEventListener('click', async () => { const to = $('#bmTo', el).value; if (to === s.room) { closeSheet(); return; }
      try { toast((await api('board_move', { id: s.id, room: to })).msg); closeSheet(); load(); } catch (er) { toast(er.message, 'err'); } });
  };
  load();
};

/* ---------- age on a date, and the campus age limits (Sparta: 18–39) ---------- */
const ageOn = (dob, on) => { if (!dob) return null; const a = new Date(dob + 'T00:00'), b = new Date((on || B.today) + 'T00:00'); let y = b.getFullYear() - a.getFullYear(); if (b.getMonth() < a.getMonth() || (b.getMonth() === a.getMonth() && b.getDate() < a.getDate())) y--; return y; };
const ageRule = c => (B.ageRules || {})[c] || null;
const ageText = r => r[0] && r[1] ? `${r[0]}–${r[1]}` : r[0] ? `${r[0]} or older` : `up to ${r[1]}`;
const CAMPUSES_OK = (c, dob, on) => { const L = B.campuses.filter(x => x !== c && ageFits(x, dob, on)); return L.length ? L.map(x => x + ' Campus').join(' or ') : 'another date'; };
const ageFits = (c, dob, on) => { const r = ageRule(c), a = ageOn(dob, on); return !r || a == null || ((!r[0] || a >= r[0]) && (!r[1] || a <= r[1])); };

/* ---------- paging: "Load more" button that also triggers itself when it comes into view ---------- */
function moreRow(box, more, left, load) {
  box.querySelector('.morew')?.remove(); if (!more) return;
  box.insertAdjacentHTML('beforeend', `<div class="morew"><button class="b" type="button">Load more <em>${left.toLocaleString()} more</em></button></div>`);
  const w = box.querySelector('.morew'), b = w.querySelector('button'); let busy = false;
  const go = async () => { if (busy) return; busy = true; b.disabled = true; b.innerHTML = '<span class="spin"></span> Loading…'; try { await load(); } catch (e) { toast(e.message, 'err'); b.disabled = false; busy = false; b.textContent = 'Try again'; } };
  b.onclick = go;
  if ('IntersectionObserver' in window) { const io = new IntersectionObserver(es => { if (es.some(x => x.isIntersecting)) { io.disconnect(); go(); } }, { rootMargin: '400px' }); io.observe(w); }
}

/* ---------- one student (sheet) ---------- */
async function studentSheet(id) {
  sheet('Student', '<div class="sk"></div>');
  let s;
  try { s = (await api('student', { id })).s; } catch (e) { sheet('Student', `<p class="note">${esc(e.message)}</p>`); return; }
  const staff = ACTS() || ROLE === 'marketing', edu = s.source === 'educare';
  const kv = [['Reg. no.', s.no || '—'], ['Agency', s.agency], ...(edu ? [] : [['Gender', s.gender === 'F' ? 'Female' : 'Male'], ['Date of birth', s.dob ? `${fd(s.dob)} · age ${ageOn(s.dob)}` : '—'], ['Nationality', s.nationality], ['Passport no.', s.passport],
    ['Campus', s.campus + ' Campus'], ['Course', s.course], ['Room', `${staff && s.bed ? 'No. ' + s.bed + ' · ' : ''}${s.room}`], ['Period', `${fd(s.start_date)} – ${fd(s.end_date)} (${s.weeks} wks)`], ['Emergency contact', [s.emer_name, s.emer_contact].filter(Boolean).join(' · ') || '—'], ['Registered', fd(s.created_at)]])];
  const body = `<div class="acts" style="justify-content:space-between"><div><h2 style="margin:0;font-size:22px">${esc(s.name)}</h2>${edu ? '<p class="note">Added from EduCare</p>' : ''}</div>${pill(s.status)}</div>
    ${s.status === 'rejected' && s.reason ? `<div class="why"><b>Reason:</b> ${esc(s.reason)}</div>` : ''}
    ${s.parts && s.parts.length > 1 ? `<div><b style="font-size:14px">Study plan · ${s.parts.length} campuses · ${s.parts.reduce((a, x) => a + +x.weeks, 0)} weeks</b><div class="plan">${s.parts.map(x => `<div class="pl" ${+x.id === +s.id ? 'style="outline:1.5px solid var(--g)"' : `data-goto="${x.id}" role="button" tabindex="0" style="cursor:pointer"`}><span class="pld" style="--cc:var(--${x.campus.toLowerCase()})"></span><div><b>Part ${x.part} · ${esc(x.campus)} Campus</b><small>${esc(fd(x.start_date))} – ${esc(fd(x.end_date))} · ${x.weeks} weeks · ${esc(x.course || '')} · ${esc(x.room || '')}</small></div>${pill(x.status)}</div>`).join('')}</div>${staff && s.status === 'pending' ? '<p class="note">Approving or rejecting decides every part together.</p>' : ''}</div>` : ''}
    <div class="kvs">${kv.map(([a, b]) => `<div class="kv"><span>${esc(a)}</span><b>${esc(b)}</b></div>`).join('')}</div>
    ${s.notes ? `<div><b style="font-size:14px">Notes</b><p class="note" style="white-space:pre-wrap;margin-top:4px">${esc(s.notes)}</p></div>` : ''}
    ${s.docs?.length ? `<div><b style="font-size:14px">Documents</b><div class="docs" style="margin-top:8px">${s.docs.map(d => `<a href="api.php?a=doc&amp;id=${d.id}" target="_blank" rel="noopener">${ic('quote', '')}${esc(d.kind)}<small>${esc(d.orig_name)}</small></a>`).join('')}</div></div>` : ''}
    ${s.price ? (s.parts && s.parts.length > 1 ? `<div class="ln"><span>This part (${esc(s.campus)}, without the fee)</span><b>${usd(s.price.tuition + s.price.room)}</b></div>${s.invoice ? `<div class="tot"><span>Whole plan · invoice ${esc(s.invoice.no)}</span><b>${usd(s.invoice.total)}</b></div>` : ''}` : `<div class="tot"><span>Price</span><b>${usd(s.price.per)}</b></div>`) : ''}
    ${staff && s.status === 'pending' ? `<div class="avl">${bedPill(s.free)}<span>${esc(s.room)} at ${esc(s.campus)} for these dates (without this student)</span></div>
      <label class="f" id="whyBox" hidden>Reason for the agency<textarea id="why" maxlength="500" placeholder="e.g. No rooms for these dates – please choose another start date."></textarea></label>` : ''}`;
  const foot = (s.invoice ? `<a class="b" href="invoice.php?id=${s.invoice.id}" target="_blank" rel="noopener">${ic('invoices', '')}Invoice ${esc(s.invoice.no)}</a>` : '')
    + (s.status === 'pending' && s.source !== 'educare' && CANREG() ? `<button class="b" type="button" id="sEdit">✏️ Edit info</button>` : '')
    + (staff && s.status === 'pending' ? `<button class="b d" type="button" id="rej">Reject</button><button class="b p" type="button" id="apr">Approve &amp; issue invoice</button>` : '')
    + '<button class="b" type="button" data-close>Close</button>';
  const el = sheet(s.no || 'Student', body, foot);
  $('#apr', el)?.addEventListener('click', () => decide(s.id, 'approve'));
  $$('[data-goto]', el).forEach(g => g.addEventListener('click', () => { closeSheet(); setTimeout(() => studentSheet(+g.dataset.goto), 300); }));
  $('#sEdit', el)?.addEventListener('click', () => { closeSheet(); REG = { edit: s.id, no: s.no, plan: s.plan || '', part: s.part || 1, agency: s.agency_id, name: s.name, gender: s.gender, dob: s.dob, nationality: s.nationality, passport: s.passport, campus: s.campus, course: s.course_id, room: s.room_type_id, start: s.start_date, weeks: s.weeks, emer_name: s.emer_name, emer_contact: s.emer_contact, notes: s.notes, docs: s.docs || [] }; go('register'); });
  $('#rej', el)?.addEventListener('click', () => { const w = $('#whyBox', el); if (w.hidden) { w.hidden = false; $('#why', el).focus(); $('#rej', el).textContent = 'Send rejection'; return; } decide(s.id, 'reject', $('#why', el).value); });
}
async function decide(id, d, reason) {
  try { const r = await api('decide', { id, do: d, reason }); toast(r.msg); closeSheet(); refreshCounts(); route(); }
  catch (e) { toast(e.message, 'err'); }
}
view.addEventListener('click', e => {
  const q = e.target.closest('[data-fromq]'); if (q) { REG = JSON.parse(q.dataset.fromq); go('register'); return; }
  const r = e.target.closest('[data-stu]'); if (r && !e.target.closest('button,a')) studentSheet(+r.dataset.stu);
});

/* ---------- Invoices ---------- */
let IF = '';
SCREENS.invoices = async () => {
  const hq = navQ(); if (hq) IF = hq;
  const first = await api('invoices', { tab: IF, limit: 100 });
  const S = first.sum || {}, today = first.today;
  let list = first.list, more = first.more, next = first.next, total = first.total, IQ = '', seq = 0;
  const st = i => i.status === 'unpaid' && i.due_date < today ? 'overdue' : i.status;
  const sum = k => S['s_' + k] || 0;
  const cnt = k => S[k ? 'n_' + k : 'n_all'] || 0;
  const staff = ROLE !== 'agent';
  paint(head('Invoices', staff ? 'Made when a registration is approved. Mark them paid when the money arrives.' : 'Made when BECI approves a registration. Open one to print or save as PDF.') + `
  <div class="kpis" style="grid-template-columns:repeat(3,minmax(0,1fr))">
    <div class="kpi" style="--c:#e8762c"><i>${ic('card', '')}</i><b>${usd(sum('unpaid'))}</b><span>Unpaid</span></div>
    <div class="kpi" style="--c:#c62828"><i>${ic('clock', '')}</i><b>${usd(sum('overdue'))}</b><span>Past due date</span></div>
    <div class="kpi" style="--c:#00873F"><i>${ic('check', '')}</i><b>${usd(sum('paid'))}</b><span>Paid</span></div></div>
  <div class="tool"><div class="seg" id="iseg">${[['', 'All'], ['unpaid', 'Unpaid'], ['overdue', 'Past due'], ['paid', 'Paid']].map(([v, t]) => `<button type="button" data-v="${v}" aria-pressed="${IF === v}">${t}<em>${cnt(v).toLocaleString()}</em></button>`).join('')}</div>
    <label class="search">${ic('search', '')}<input type="search" id="iq" placeholder="Search invoice, student or agency"></label></div>
  <section class="card"><div id="iout"></div></section>`);
  const draw = () => {
    const L = list;
    $('#iout').innerHTML = L.length ? `<div class="tw"><table class="t stack"><thead><tr><th>Invoice no.</th><th>Student</th>${staff ? '<th>Agency</th>' : ''}<th>Issued</th><th>Due</th><th class="r">Amount · status</th><th></th></tr></thead><tbody>
      ${L.map(i => `<tr><td class="nw mono hide-m"><a href="invoice.php?id=${i.id}" target="_blank" rel="noopener">${esc(i.no)}</a></td><td><b>${esc(i.student)}</b><small class="icell">${esc(i.sno)} ${camp(i.campus)}</small></td>${staff ? `<td class="m2">${esc(i.agency)}</td>` : ''}
        <td class="nw hide-m">${fds(i.issue_date)}</td><td class="nw m2">Due ${fd(i.due_date)}</td><td class="r mr"><b>${usd(i.total)}</b><br>${pill(st(i))}</td>
        <td class="nw m2"><a class="b" href="invoice.php?id=${i.id}" target="_blank" rel="noopener">Open</a> ${ACTS() ? `<button class="b" type="button" data-paid="${i.id}" data-p="${i.status === 'paid' ? 0 : 1}">${i.status === 'paid' ? 'Mark unpaid' : 'Mark paid'}</button>` : ''}</td></tr>`).join('')}</tbody></table></div>`
      : `<p class="empty">${cnt('') ? (IQ ? 'No invoice matches.' : 'No invoices with this status.') : 'No invoices yet. They appear when BECI approves a registration.'}</p>`;
    if (L.length) $('#iout').insertAdjacentHTML('afterbegin', `<p class="note" style="margin-bottom:8px">${total.toLocaleString()} invoice${total === 1 ? '' : 's'}${L.length < total ? ` · showing ${L.length.toLocaleString()}` : ''}</p>`);
    moreRow($('#iout'), more, total - list.length, async () => { const my = seq, x = await api('invoices', { tab: IF, q: IQ, limit: 100, offset: next }); if (my !== seq) return; list = list.concat(x.list); more = x.more; next = x.next; const y = scrollY; draw(); scrollTo(0, y); });
  };
  const reload = async () => { const my = ++seq; const x = await api('invoices', { tab: IF, q: IQ, limit: 100 }); if (my !== seq || !$('#iout')) return; list = x.list; more = x.more; next = x.next; total = x.total; draw(); };
  $('#iq').addEventListener('input', debounce(() => { IQ = $('#iq').value.trim(); reload().catch(e => toast(e.message, 'err')); }, 300));
  $('#iseg').addEventListener('click', e => { const b = e.target.closest('button'); if (!b) return; IF = b.dataset.v; $$('#iseg button').forEach(x => x.setAttribute('aria-pressed', x === b)); reload().catch(er => toast(er.message, 'err')); });
  $('#iout').addEventListener('click', async e => { const b = e.target.closest('[data-paid]'); if (!b) return; b.disabled = true; try { const r = await api('invoice_paid', { id: +b.dataset.paid, paid: b.dataset.p === '1' }); toast(r.msg); refreshCounts(); SCREENS.invoices(); } catch (er) { toast(er.message, 'err'); b.disabled = false; } });
  draw();
};

/* ---------- Approvals (staff) ---------- */
let APC = null;
SCREENS.approvals = async () => {
  const [{ list }, ag] = await Promise.all([api('students', { status: 'pending', limit: 500, free: 1 }), ROLE === 'director' ? { list: [] } : api('agencies', { pending: 1 })]);
  if (APC === null) APC = MYC().length > 0;
  const mine = x => !APC || inMyC(x);
  const allPending = list.length; list.splice(0, list.length, ...list.filter(x => mine(x.country)));
  const pa = ROLE === 'director' ? [] : ag.list.filter(a => a.status === 'pending' && mine(a.country));
  paint(head('Approvals', 'Registrations and new agencies waiting for BECI.') + `
  ${MYC().length ? `<div class="tool"><div class="seg" id="apc"><button type="button" data-v="1" aria-pressed="${APC}">My countries · ${esc(MYC().join(', '))}</button><button type="button" data-v="0" aria-pressed="${!APC}">All countries</button></div>${APC && allPending > list.length ? `<span class="note">${allPending - list.length} more in other countries</span>` : ''}</div>` : ''}
  <section class="card"><div class="ch"><h2>Registrations to review</h2><span class="note">${list.length} waiting</span></div><div id="aout">${list.length ? '<div class="sk"></div>' : '<p class="empty">Nothing waiting. All caught up ✓</p>'}</div></section>
  <section class="card" style="margin-top:18px"${ROLE === 'director' ? ' hidden' : ''}><div class="ch"><h2>New agency requests</h2><a href="#agencies">All agencies ›</a></div>
    ${pa.length ? pa.map(a => `<div class="nrow"><i>${ic('agencies', '')}</i><div style="flex:1"><b>${esc(a.name)}</b><small>${[a.country, a.contact, a.email].filter(Boolean).map(esc).join(' · ')}${a.phone ? ' · ' + esc(a.phone) : ''} · asked ${fds(a.created_at)}</small>
      <div class="acts"><button class="b p" type="button" data-ag="${a.id}" data-do="approve">Approve</button><button class="b d" type="button" data-ag="${a.id}" data-do="reject">Reject</button></div></div></div>`).join('') : '<p class="empty">No new requests.</p>'}</section>`);
  if (list.length) {
    const rows = list;   // the list already has course, room and free beds
    $('#aout').innerHTML = `<div class="tw"><table class="t stack"><thead><tr><th>Student</th><th>Agency</th><th>Campus · room</th><th>Start</th><th>Beds</th><th></th></tr></thead><tbody>
      ${rows.map(s => `<tr class="rw" data-stu="${s.id}"><td><b>${esc(s.name)}</b><small>${esc(s.no)} · ${esc(s.course || '')}</small></td><td class="m2">${esc(s.agency)}</td><td class="m2">${camp(s.campus)} ${esc(s.room || '')}</td><td class="nw m2">${fds(s.start_date)} · ${s.weeks} wks</td><td class="mr">${s.free !== undefined ? bedPill(s.free) : ''}</td>
        <td class="nw m2">${!ME.campus || ME.campus === s.campus ? `<button class="b p" type="button" data-apr="${s.id}">Approve</button>` : `<span class="note">${esc(s.campus)} decides</span>`} <button class="b" type="button" data-stu-open="${s.id}">Open</button></td></tr>`).join('')}</tbody></table></div>`;
  }
  view.querySelector('.vin').addEventListener('click', async e => {
    const pc = e.target.closest('#apc button'); if (pc) { APC = pc.dataset.v === '1'; return SCREENS.approvals(); }
    const a = e.target.closest('[data-apr]'); if (a) { a.disabled = true; return decide(+a.dataset.apr, 'approve'); }
    const o = e.target.closest('[data-stu-open]'); if (o) return studentSheet(+o.dataset.stuOpen);
    const g = e.target.closest('[data-ag]'); if (g) { try { const r = await api('agency_decide', { id: +g.dataset.ag, do: g.dataset.do }); toast(r.msg); AGS = null; refreshCounts(); route(); } catch (er) { toast(er.message, 'err'); } }
  });
};

/* ---------- Agencies (staff) ---------- */
let AF = { q: '', st: '', c: null };
SCREENS.agencies = async () => {
  const hq = navQ(); if (hq) AF.st = hq;
  const { list } = await api('agencies');
  if (AF.c === null) AF.c = MYC().join(',');
  const ctry = [...new Set(list.map(a => a.country).filter(Boolean))].sort();
  const cOk = a => !AF.c || AF.c.split(',').some(x => x.toLowerCase() === String(a.country || '').toLowerCase());
  paint(head('Agencies', 'Partner agencies and their students.', `<div class="acts"><button class="b" type="button" id="imp">${ic('up', '')}Import from EduCare</button><button class="b p" type="button" id="addAg">${ic('plus', '')}Add agency</button></div>`) + `
  <div class="tool"><label class="search">${ic('search', '')}<input type="search" id="aq" placeholder="Search agency or country" value="${esc(AF.q)}"></label>
    <select id="actry" aria-label="Country">${opts([['', 'All countries'], ...(MYC().length ? [[MYC().join(','), 'My countries · ' + MYC().join(', ')]] : []), ...ctry.map(c => [c, c])], AF.c)}</select>
    <div class="seg" id="aseg">${[['', 'All'], ['pending', 'New requests'], ['approved', 'Approved'], ['off', 'Turned off']].map(([v, t]) => `<button type="button" data-v="${v}" aria-pressed="${AF.st === v}">${t}<em>${v ? list.filter(a => a.status === v).length : list.length}</em></button>`).join('')}</div></div>
  <section class="card"><div id="agout"></div></section>`);
  const draw = () => {
    const q = AF.q.toLowerCase(), L = list.filter(a => cOk(a) && (!AF.st || a.status === AF.st) && (!q || (a.name + ' ' + a.country).toLowerCase().includes(q)));
    $('#agout').innerHTML = L.length ? `<div class="tw"><table class="t stack"><thead><tr><th>Agency</th><th>Country</th><th>Contact</th><th>Students</th><th>Status</th><th></th></tr></thead><tbody>
      ${L.map(a => `<tr><td><b>${esc(a.name)}</b><small>${a.source === 'educare' ? 'From EduCare' : 'Signed up on beciportal'}</small></td><td class="m2">${esc(a.country || '—')}</td><td class="m2">${a.contact ? esc(a.contact) : a.email ? '' : '—'}${a.email ? `<small>${esc(a.email)}</small>` : ''}</td>
        <td class="m2"><button class="lnk" type="button" data-agst="${a.id}">${a.students} student${a.students == 1 ? '' : 's'}</button>${a.pending > 0 ? ` · <span class="st pending">${a.pending} pending</span>` : ''}</td><td class="mr">${pill(a.status)}</td>
        <td class="nw m2">${a.status === 'pending' ? `<button class="b p" type="button" data-ag="${a.id}" data-do="approve">Approve</button> <button class="b d" type="button" data-ag="${a.id}" data-do="reject">Reject</button>`
          : a.status === 'approved' ? `<button class="b" type="button" data-edit="${a.id}">Edit</button> <button class="b" type="button" data-ag="${a.id}" data-do="off">Turn off</button>` : `<button class="b" type="button" data-ag="${a.id}" data-do="approve">Turn on</button>`}</td></tr>`).join('')}</tbody></table></div>` : '<p class="empty">No agencies match.</p>';
  };
  $('#aq').addEventListener('input', debounce(() => { AF.q = $('#aq').value; draw(); }, 200));
  $('#actry').addEventListener('change', e => { AF.c = e.target.value; draw(); });
  $('#aseg').addEventListener('click', e => { const b = e.target.closest('button'); if (!b) return; AF.st = b.dataset.v; $$('#aseg button').forEach(x => x.setAttribute('aria-pressed', x === b)); draw(); });
  $('#agout').addEventListener('click', async e => {
    const g = e.target.closest('[data-ag]');
    if (g) { if (g.dataset.do === 'off' && !await confirmSheet('Turn off this agency?', 'Its agents are signed out and cannot sign in until you turn it on again. Students and invoices stay.')) return;
      try { const r = await api('agency_decide', { id: +g.dataset.ag, do: g.dataset.do }); toast(r.msg); AGS = null; refreshCounts(); SCREENS.agencies(); } catch (er) { toast(er.message, 'err'); } return; }
    const ed = e.target.closest('[data-edit]'); if (ed) return agencySheet(list.find(a => a.id == ed.dataset.edit));
    const st = e.target.closest('[data-agst]'); if (st) { SF.agency = st.dataset.agst; SF.status = ''; SF.q = ''; go('students'); }
  });
  $('#addAg').addEventListener('click', () => agencySheet({}));
  $('#imp').addEventListener('click', importSheet);
  draw();
};
function agencySheet(a) {
  const el = sheet(a.id ? 'Edit agency' : 'Add agency', `<form id="agf" class="fg"><label class="f">Agency name<input type="text" name="name" required value="${esc(a.name || '')}"></label>
    <label class="f">Country<input type="text" name="country" value="${esc(a.country || '')}"></label><label class="f">Email<input type="email" name="email" value="${esc(a.email || '')}"></label><label class="f">Phone<input type="text" name="phone" value="${esc(a.phone || '')}"></label></form>
    ${a.id ? '' : '<p class="note">The agency is approved right away. Then add its agents in Users &amp; roles (Super Admin).</p>'}`,
    '<button class="b" type="button" data-close>Cancel</button><button class="b p" type="button" id="agSave">Save</button>');
  $('#agSave', el).addEventListener('click', async () => { const f = $('#agf', el); if (!f.name.value.trim()) return f.name.focus();
    try { await api('agency_save', { id: a.id || 0, ...Object.fromEntries(new FormData(f)) }); toast('Saved'); closeSheet(); AGS = null; SCREENS.agencies(); } catch (e) { toast(e.message, 'err'); } });
}
function importSheet() {
  const el = sheet('Import from EduCare', `<p style="margin:0">Export the agency list and student names from EduCare as a <b>CSV file</b> with these columns: <b>agency, country, student</b>.</p>
    <ul class="can"><li>New agencies are added and approved (their agents still need accounts).</li><li>Students are added so their agency can see them (marked "EduCare").</li><li>Names already in beciportal are skipped, so you can import the same file again safely.</li></ul>
    <a class="lnk" href="api.php?a=csv_template">Download an example file</a>
    <label class="f">CSV file<input type="file" id="csv" accept=".csv,text/csv"></label><p class="note" id="impMsg"></p>`,
    '<button class="b" type="button" data-close>Cancel</button><button class="b p" type="button" id="impGo">Import</button>');
  $('#impGo', el).addEventListener('click', async () => { const f = $('#csv', el).files[0]; if (!f) { $('#impMsg', el).textContent = 'Choose the CSV file first.'; return; }
    const fd2 = new FormData(); fd2.append('csv', f); $('#impGo', el).disabled = true;
    try { const r = await api('import_csv', fd2, true); toast(r.msg); closeSheet(); AGS = null; SCREENS.agencies(); } catch (e) { $('#impMsg', el).textContent = e.message; $('#impGo', el).disabled = false; } });
}
function confirmSheet(title, text, yes = 'Yes, continue') {
  return new Promise(res => { const el = sheet(title, `<p style="margin:0">${esc(text)}</p>`, `<button class="b" type="button" id="cNo">Cancel</button><button class="b p" type="button" id="cYes">${esc(yes)}</button>`);
    $('#cNo', el).onclick = () => { closeSheet(); res(false); }; $('#cYes', el).onclick = () => { closeSheet(); res(true); }; });
}

/* ---------- Rooms & Prices (Super Admin) – everything saves by itself ---------- */
let SET_TAB = 'prices', SET_CAMP = 'EOP', SET_DIR_DONE = false;
SCREENS.setup = async () => {
  const d = await api('setup');
  const PM = ROLE !== 'super';   // managers: prices only
  const tabs = PM ? [['prices', 'Prices'], ...(['sales', 'director', 'marketing'].includes(ROLE) ? [['rooms', 'Rooms']] : [])] : [['prices', 'Prices'], ['rooms', 'Rooms'], ['courses', 'Courses'], ['fees', 'Fees & payment'], ['educare', 'EduCare link'], ['mabi', '🦜 Smart Mabi']];
  if (!tabs.some(t => t[0] === SET_TAB)) SET_TAB = 'prices';
  if (PM && SET_TAB === 'educare') SET_TAB = 'rooms';
  if (ROLE === 'director' && ME.campus && !SET_DIR_DONE) { SET_CAMP = ME.campus; SET_DIR_DONE = true; }
  paint(head('Rooms & Prices', PM ? (['sales', 'director', 'marketing'].includes(ROLE) ? `Rooms${ROLE === 'director' ? ' at ' + (ME.campus || 'your') + ' Campus' : ''} and prices for quotations, Room Check and new invoices. Changes save by themselves.` : 'Set the prices used for quotations and new invoices. Changes save by themselves. Rooms, bank details and accounts are changed by the Super Admin.') : 'Rooms, courses and prices for quotations, Room Check and new invoices. Changes save by themselves.', '<span class="saved" id="saveSt">All changes saved ✓</span>') + `
    <div class="tool"><div class="seg" id="stab">${tabs.map(([k, t]) => `<button type="button" data-v="${k}" aria-pressed="${SET_TAB === k}">${esc(t)}</button>`).join('')}</div></div>
    <div id="spane"></div>`);
  /* ---- saving: one item at a time, half a second after the last change ---- */
  const st = $('#saveSt'), timers = {};
  let pending = 0, refreshB = debounce(async () => { try { B = await api('me'); } catch (e) {} }, 800);
  const status = (t, cls) => { st.textContent = t; st.className = 'saved ' + (cls || ''); };
  const saveLater = (key, fn) => { clearTimeout(timers[key]); status('Saving…', 'busy'); timers[key] = setTimeout(async () => { pending++; try { await fn(); pending--; if (!pending) status('All changes saved ✓'); refreshB(); } catch (e) { pending--; status('Not saved – ' + e.message, 'err'); toast(e.message, 'err'); } }, 500); };
  const lock = () => { const P = $('#spane'); if (SET_TAB === 'prices') { P.classList.remove('pricemode', 'roomed'); return; }
    /* sales managers and campus directors set up room types too (directors: their own campus) */
    const roomEd = SET_TAB === 'rooms' && (ROLE === 'sales' || ROLE === 'marketing' || (ROLE === 'director' && SET_CAMP === ME.campus));
    P.classList.toggle('pricemode', PM && !roomEd); P.classList.toggle('roomed', roomEd && PM);
    if (roomEd && PM) { $$('#suDemo, #suSample', P).forEach(b => b.hidden = true); return; }
    if (!PM) return;
    $$('input,textarea,select', P).forEach(i => { const own = ROLE !== 'director' || !i.closest('.rtc') || SET_CAMP === ME.campus; i.disabled = !((i.dataset.f === 'wk' || i.id === 'fee') && own); });
    if (ROLE === 'director' && SET_TAB === 'rooms' && SET_CAMP !== ME.campus) P.insertAdjacentHTML('afterbegin', `<div class="pmnote">🔒 You set up rooms and prices for ${esc(ME.campus)} Campus. Other campuses are shown for reference.</div>`); };
  const pane = () => { $('#spane').className = ''; ({ prices: prices, rooms: rooms, courses: courses, fees: fees, educare: educare, mabi: mabiPane })[SET_TAB](); lock(); };
  $('#stab').onclick = e => { const b = e.target.closest('button'); if (!b) return; SET_TAB = b.dataset.v; $$('#stab button').forEach(x => x.setAttribute('aria-pressed', x === b)); pane(); };

  /* ---- Rooms: one campus at a time, a card per room type, grouped by building ---- */
  function rooms() {
    const list = d.rooms.filter(r => r.campus === SET_CAMP);
    const groups = {}; list.forEach(r => (groups[r.building || ''] = groups[r.building || ''] || []).push(r));
    const beds = list.filter(r => r.active != 0).reduce((a, r) => a + r.rooms * r.cap, 0), nRooms = list.filter(r => r.active != 0).reduce((a, r) => a + +r.rooms, 0);
    const card = r => `<div class="rtc${r.active != 0 ? '' : ' off'}" data-id="${r.id}">
      <div class="rth"><input class="rtn" type="text" data-f="name" value="${esc(r.name)}" aria-label="Room type name" maxlength="80"><label class="sw" title="On / Off"><input type="checkbox" data-f="active" ${r.active != 0 ? 'checked' : ''}><i></i></label></div>
      <div class="rtr"><span>Rooms</span><div class="stp"><button type="button" data-step="rooms" data-d="-1" aria-label="Fewer rooms">−</button><input type="number" data-f="rooms" min="0" max="999" value="${r.rooms}"><button type="button" data-step="rooms" data-d="1" aria-label="More rooms">+</button></div></div>
      <div class="rtr"><span>Beds per room</span><div class="stp"><button type="button" data-step="cap" data-d="-1" aria-label="Fewer beds">−</button><input type="number" data-f="cap" min="1" max="12" value="${r.cap}"><button type="button" data-step="cap" data-d="1" aria-label="More beds">+</button></div></div>
      <div class="rtr rtl"><span>Room numbers</span><input type="text" data-f="labels" value="${esc(r.labels || '')}" placeholder="e.g. 202, 203, 204" aria-label="Room numbers" maxlength="4000"></div>
      <div class="rtr"><span>Price / week</span><label class="usd">$<input type="number" data-f="wk" min="0" step="1" value="${+r.price_week || ''}" placeholder="0"></label></div>
      <div class="rtf"><span data-total>${r.rooms * r.cap} beds</span><span><input type="text" data-f="building" value="${esc(r.building || '')}" placeholder="Building (optional)" aria-label="Building" class="rtbld"><button type="button" class="lnk rm" data-rm="${r.id}">Remove</button></span></div></div>`;
    $('#spane').innerHTML = `<div class="tool"><div class="seg" id="scamp">${B.campuses.map(c => `<button type="button" data-v="${c}" aria-pressed="${SET_CAMP === c}">${c} Campus<em>${d.rooms.filter(r => r.campus === c).length}</em></button>`).join('')}</div>
      <span class="note">${nRooms} rooms · ${beds} beds open at ${esc(SET_CAMP)}</span><span class="tbtns"><button class="b p" type="button" id="suDemo">🧪 Demo data</button><button class="b" type="button" id="suSample">Fill sample rooms &amp; prices</button></span></div>
      ${Object.entries(groups).map(([g, rs]) => `<h3 class="rtgh">${esc(g ? g.replace(/^EOP /, '') : 'Rooms')}</h3><div class="rtg">${rs.map(card).join('')}</div>`).join('') || '<p class="empty">No room types at this campus yet.</p>'}
      <div class="rtg" style="margin-top:14px"><button type="button" class="rtc add" id="addRoom">＋ Add room type<small>at ${esc(SET_CAMP)} Campus</small></button></div>`;
    $('#spane').className = 'cz cz-' + SET_CAMP;
    $('#scamp').onclick = e => { const b = e.target.closest('button'); if (!b) return; SET_CAMP = b.dataset.v; rooms(); lock(); };
    const readCard = el => { const r = d.rooms.find(x => x.id == el.dataset.id), v = k => $(`[data-f=${k}]`, el);
      Object.assign(r, { name: v('name').value, building: v('building').value, rooms: Math.max(0, +v('rooms').value || 0), cap: Math.max(1, +v('cap').value || 1), price_week: Math.max(0, +v('wk').value || 0), active: v('active').checked ? 1 : 0, labels: v('labels').value });
      $('[data-total]', el).textContent = r.rooms * r.cap + ' beds'; el.classList.toggle('off', !r.active); return r; };
    const save = el => { const r = readCard(el); saveLater('r' + r.id, () => api('setup_item', { kind: 'room', id: r.id, campus: r.campus, building: r.building, name: r.name, cap: r.cap, rooms: r.rooms, wk: r.price_week, active: r.active, labels: r.labels })); };
    const P = $('#spane');
    P.oninput = e => { const el = e.target.closest('.rtc[data-id]'); if (el) save(el); };
    P.onchange = e => { const el = e.target.closest('.rtc[data-id]'); if (el) { save(el); if (e.target.dataset.f === 'building') setTimeout(() => { rooms(); lock(); }, 700); } };
    P.onclick = async e => {
      const s = e.target.closest('[data-step]');
      if (s) { const el = s.closest('.rtc'), i = $(`[data-f=${s.dataset.step}]`, el); i.value = Math.max(+i.min || 0, Math.min(+i.max || 999, (+i.value || 0) + +s.dataset.d)); save(el); return; }
      const rm = e.target.closest('[data-rm]');
      if (rm) { if (!await confirmSheet('Remove this room type?', 'If students, quotes or holds already use it, switch it Off instead.', 'Remove')) return;
        try { toast((await api('setup_remove', { kind: 'room', id: +rm.dataset.rm })).msg); d.rooms = d.rooms.filter(r => r.id != rm.dataset.rm); rooms(); lock(); refreshB(); } catch (er) { toast(er.message, 'err'); } return; }
      if (e.target.closest('#addRoom')) { const bld = Object.keys(groups).find(Boolean) || ''; const nr = { campus: SET_CAMP, building: bld, name: 'New room type', cap: 2, rooms: 0, price_week: 0, active: 1 };
        try { const r = await api('setup_item', Object.assign({ kind: 'room', wk: 0 }, nr)); nr.id = r.id; d.rooms.push(nr); rooms(); lock(); refreshB(); const inp = $(`.rtc[data-id="${r.id}"] .rtn`); inp.focus(); inp.select(); } catch (er) { toast(er.message, 'err'); } return; }
      if (e.target.closest('#suDemo')) return demoSheet(d.demo);
      if (e.target.closest('#suSample')) { if (!await confirmSheet('Fill sample rooms & prices?', 'Every room type at every campus gets 10 rooms and a sample weekly price, so rooms show as available. Numbers you already typed (not 0) stay. Good for testing; change them to the real numbers later.', 'Fill sample values')) return;
        try { toast((await api('setup_sample')).msg); B = await api('me'); SCREENS.setup(); } catch (er) { toast(er.message, 'err'); } }
    };
  }

  /* ---- Courses ---- */
  function courses() {
    $('#spane').innerHTML = `<section class="card"><div class="clist">${d.courses.map(c => `<div class="crow${c.active != 0 ? '' : ' off'}" data-id="${c.id}"><input type="text" data-f="name" value="${esc(c.name)}" aria-label="Course name" maxlength="120">
      <label class="usd">$<input type="number" data-f="wk" min="0" value="${+c.price_week || ''}" placeholder="0" aria-label="Price per week"><small>/ week</small></label>
      <label class="sw" title="On / Off"><input type="checkbox" data-f="active" ${c.active != 0 ? 'checked' : ''}><i></i></label><button type="button" class="lnk rm" data-rmc="${c.id}">Remove</button></div>`).join('')}</div>
      <button type="button" class="b" id="addCourse" style="margin-top:12px">＋ Add course</button></section>`;
    const P = $('#spane');
    const save = el => { const c = d.courses.find(x => x.id == el.dataset.id), v = k => $(`[data-f=${k}]`, el);
      Object.assign(c, { name: v('name').value, price_week: Math.max(0, +v('wk').value || 0), active: v('active').checked ? 1 : 0 }); el.classList.toggle('off', !c.active);
      saveLater('c' + c.id, () => api('setup_item', { kind: 'course', id: c.id, name: c.name, wk: c.price_week, active: c.active })); };
    P.oninput = P.onchange = e => { const el = e.target.closest('.crow'); if (el) save(el); };
    P.onclick = async e => {
      const rm = e.target.closest('[data-rmc]');
      if (rm) { if (!await confirmSheet('Remove this course?', 'If students or quotes already use it, switch it Off instead.', 'Remove')) return;
        try { toast((await api('setup_remove', { kind: 'course', id: +rm.dataset.rmc })).msg); d.courses = d.courses.filter(c => c.id != rm.dataset.rmc); courses(); refreshB(); } catch (er) { toast(er.message, 'err'); } return; }
      if (e.target.closest('#addCourse')) { try { const r = await api('setup_item', { kind: 'course', name: 'New course', wk: 0, active: 1 }); d.courses.push({ id: r.id, name: 'New course', price_week: 0, active: 1 }); courses(); refreshB(); const inp = $(`.crow[data-id="${r.id}"] [data-f=name]`); inp.focus(); inp.select(); } catch (er) { toast(er.message, 'err'); } }
    };
  }

  /* ---- Fees & payment ---- */
  /* ---- Prices: every price on one page – registration fee, courses, and the rooms of each campus ---- */
  function prices() {
    const mine = c => ROLE !== 'director' || c === ME.campus;
    const cell = (kind, x, ok) => `<label class="usd pz${ok ? '' : ' ro'}">$<input type="number" min="0" step="1" inputmode="decimal" data-pk="${kind}" data-id="${x.id}" value="${+x.price_week || ''}" placeholder="0"${ok ? '' : ' disabled'} aria-label="Price per week"></label>`;
    const camps = B.campuses.map(c => { const L = d.rooms.filter(r => r.campus === c && r.active != 0); if (!L.length) return '';
      return `<section class="card prc"><h3>${camp(c)} Campus rooms <small>per student per week</small>${mine(c) ? '' : ' <em class="pzlock">🔒 view only</em>'}</h3>
        ${L.map(r => `<div class="prow"><span><b>${esc((r.building ? r.building.replace(/^(EOP |Studio rooms|Semi rooms)/, '').trim() : '') ? r.building.replace(/^EOP /, '') + ' · ' : '')}${esc(r.name)}</b><small>${r.cap} bed${r.cap == 1 ? '' : 's'} per room · ${r.rooms} rooms</small></span>${cell('room', r, mine(c))}</div>`).join('')}</section>`; }).join('');
    $('#spane').innerHTML = `<p class="note" style="margin:0 0 14px">Type a new price and it saves by itself. Prices are used for new quotations, Room Check and new invoices (invoices already sent keep their price).${ROLE === 'director' ? ` You change room prices for ${esc(ME.campus)} Campus.` : ''}</p>
      <div class="prgrid"><section class="card prc"><h3>Registration fee <small>once per student</small></h3><div class="prow"><span><b>Registration fee</b><small>Charged once, also for study plans over more campuses</small></span><label class="usd pz">$<input type="number" min="0" step="1" id="pzFee" value="${+d.fee || ''}" placeholder="0"></label></div></section>
      <section class="card prc"><h3>Courses <small>per student per week</small></h3>${d.courses.filter(c => c.active != 0).map(c => `<div class="prow"><span><b>${esc(c.name)}</b></span>${cell('course', c, true)}</div>`).join('') || '<p class="empty">No courses yet.</p>'}</section>
      ${camps}</div>`;
    $$('[data-pk]').forEach(i => i.oninput = () => { const list = i.dataset.pk === 'course' ? d.courses : d.rooms, x = list.find(y => String(y.id) === i.dataset.id); if (x) x.price_week = i.value;
      saveLater('p' + i.dataset.pk + i.dataset.id, () => api('price_set', { kind: i.dataset.pk, id: +i.dataset.id, wk: +i.value || 0 })); });
    $('#pzFee').oninput = () => { d.fee = $('#pzFee').value; saveLater('fee', () => api('setup_setting', { k: 'reg_fee', v: +d.fee || 0 })); };
  }
  /* ---- Smart Mabi: optional AI key (Super Admin) ---- */
  async function mabiPane() {
    const P = $('#spane'); P.innerHTML = '<div class="sk"></div>';
    let c; try { c = await api('mabi_cfg', {}); } catch (e) { P.innerHTML = `<p class="note">${esc(e.message)}</p>`; return; }
    P.innerHTML = `<section class="card" style="max-width:720px"><h2 style="margin:0 0 4px">🦜 Smart Mabi</h2>
      <p class="note" style="margin:0 0 14px">Without a key, Mabi answers questions about free beds, prices, approvals, arrivals, invoices and the Guide – for free. With a key he also answers any other question, <b>only from the system's data</b> (agents only see their own agency). The key stays on this server and is never shown again.</p>
      <div class="fg"><label class="f">AI service<select id="aiP">${opts([['groq', 'Groq – free plan (key from console.groq.com, starts with gsk_)'], ['claude', 'Claude by Anthropic – paid (key starts with sk-ant-)']], c.provider)}</select></label>
        <label class="f">Key ${c.has_key ? `<span class="st ok">saved · ends with ${esc(c.key_end)}</span>` : '<span class="st off">no key yet</span>'}<input type="password" id="aiK" placeholder="${c.has_key ? 'Leave empty to keep the saved key' : 'Paste the key here'}" autocomplete="off"></label></div>
      <div class="fg"><label class="f">Model <small class="note">(optional)</small><input type="text" id="aiM" value="${esc(c.model)}" placeholder="${esc(c.default_model)}"></label>
        <label class="f">Questions per day – whole team<input type="number" id="aiT" min="10" max="5000" value="${c.team_day}"></label>
        <label class="f">Questions per day – each person<input type="number" id="aiU" min="5" max="1000" value="${c.user_day}"></label></div>
      <p class="note">Used today: ${c.used_today} of ${c.team_day}. The same question gets the saved answer for one day (free).</p>
      <div class="acts"><button class="b p" type="button" id="aiSave">Save</button><button class="b" type="button" id="aiTest">Test Smart Mabi</button>${c.has_key ? '<button class="b danger" type="button" id="aiDel">Remove key</button>' : ''}</div><p id="aiOut" class="note"></p></section>`;
    const body = extra => ({ do: 'save', provider: $('#aiP').value, key: $('#aiK').value, model: $('#aiM').value.trim(), team_day: +$('#aiT').value, user_day: +$('#aiU').value, ...extra });
    $('#aiSave').onclick = async () => { try { await api('mabi_cfg', body()); toast('Smart Mabi saved'); mabiPane(); } catch (e) { toast(e.message, 'err'); } };
    $('#aiTest').onclick = async () => { $('#aiOut').textContent = 'Asking…'; try { if ($('#aiK').value) await api('mabi_cfg', body()); const r = await api('mabi_cfg', { do: 'test' }); $('#aiOut').innerHTML = `<b>${esc(r.msg)}</b> “${esc(r.answer)}”`; } catch (e) { $('#aiOut').textContent = e.message; } };
    $('#aiDel')?.addEventListener('click', async () => { if (!confirmTwice($('#aiDel'), 'Tap again to remove')) return; try { await api('mabi_cfg', body({ remove: 1 })); toast('Key removed'); mabiPane(); } catch (e) { toast(e.message, 'err'); } });
  }
  function fees() {
    $('#spane').innerHTML = `<section class="card"><div class="fg"><label class="f">Registration fee (USD, once per student)<label class="usd">$<input type="number" id="fee" min="0" value="${d.fee}"></label></label>
      ${PM ? '' : `<label class="f">Bank details printed on every invoice<textarea id="bank" rows="6">${esc(d.bank)}</textarea></label>`}</div></section>
      ${PM ? '' : `<section class="card" style="margin-top:18px"><h2 style="margin:0 0 4px">Campus rules</h2><p class="note" style="margin:0 0 12px">Ages count on the course start date (leave empty for no limit). <b>One nationality per room</b>: students of the same nationality never share a room – a shared room type takes at most one student of each nationality per room at the same time. Registration is blocked when a rule does not fit.</p>
        <div class="agegrid">${B.campuses.map(c => { const r = (d.ages || {})[c] || ['', '']; return `<div class="agec" data-c="${c}"><b>${camp(c)}</b><label class="f">From age<input type="number" min="0" max="99" data-a="0" value="${r[0] || ''}" placeholder="none"></label><label class="f">To age<input type="number" min="0" max="99" data-a="1" value="${r[1] || ''}" placeholder="none"></label>
          <label class="mixsw"><span class="sw"><input type="checkbox" data-mix="${c}" ${(d.mix || []).includes(c) ? 'checked' : ''}><i></i></span>One nationality per room</label></div>`; }).join('')}</div></section>`}`;
    $$('[data-mix]').forEach(i => i.onchange = () => { const v = $$('[data-mix]').filter(x => x.checked).map(x => x.dataset.mix); d.mix = v; saveLater('mix', async () => { await api('setup_setting', { k: 'mix_rules', v }); B.mixCampuses = v; }); });
    $$('.agec input').forEach(i => i.oninput = () => { const v = {}; $$('.agec').forEach(c => { const a = +$('[data-a="0"]', c).value || 0, b2 = +$('[data-a="1"]', c).value || 0; if (a || b2) v[c.dataset.c] = [a, b2]; });
      d.ages = v; saveLater('ages', async () => { await api('setup_setting', { k: 'age_rules', v }); B.ageRules = v; }); });
    $('#fee').oninput = () => { d.fee = $('#fee').value; saveLater('fee', () => api('setup_setting', { k: 'reg_fee', v: d.fee })); };
    if ($('#bank')) $('#bank').oninput = () => { d.bank = $('#bank').value; saveLater('bank', () => api('setup_setting', { k: 'bank', v: d.bank })); };
  }

  /* ---- EduCare link ---- */
  function educare() {
    $('#spane').innerHTML = `<section class="card"><div class="ch"><h2>EduCare link</h2>${d.educare.on ? '<span class="st ok">Connected</span>' : '<span class="st off">Not connected</span>'}</div>
      <p class="note" style="margin-bottom:12px">EduCare's read-only API (see EDUCARE-API.md). Students then see their schedule, attendance, level, reports, exams and certificates, and agencies see their active students.</p>
      <div class="fg"><label class="f">EduCare API address<input type="text" id="eduUrl" value="${esc(d.educare.url)}" placeholder="https://becieducare.com/api/beciportal"></label>
      <label class="f">Secret key<input type="password" id="eduKey" placeholder="${d.educare.hasKey ? '•••••••• (saved – leave empty to keep)' : 'Paste the key from EduCare'}" autocomplete="off"></label></div>
      <div class="acts" style="margin-top:12px"><button class="b" type="button" id="eduSave">Save link</button><button class="b" type="button" id="eduTest">Test</button><button class="b p" type="button" id="eduSync">Sync agencies &amp; active students now</button>
      <span class="note">${d.educare.synced ? 'Last sync: ' + esc(d.educare.synced) : 'Not synced yet'}</span></div></section>`;
    const btn = (id, fn) => $(id).onclick = async () => { const b = $(id); b.disabled = true; try { toast((await fn()).msg); } catch (e) { toast(e.message, 'err'); } b.disabled = false; };
    btn('#eduSave', async () => { const r = await api('educare_save', { url: $('#eduUrl').value, key: $('#eduKey').value }); setTimeout(() => SCREENS.setup(), 400); return r; });
    btn('#eduTest', () => api('educare_test'));
    btn('#eduSync', async () => { const r = await api('educare_sync'); setTimeout(() => SCREENS.setup(), 400); return r; });
  }
  pane();
};

/* ---------- Users & roles (Super Admin) ---------- */
SCREENS.users = async () => {
  const d = await api('users');
  const role = (r, c) => `<span class="st ${r === 'agent' ? 'enrolled' : r === 'super' ? 'confirmed' : r === 'student' ? 'off' : r === 'director' ? 'hold' : r === 'marketing' ? 'enrolled' : r === 'president' || r === 'vp' ? 'exec' : r === 'observer' ? 'off' : 'pending'}">${esc({ super: 'Super Admin', president: 'President', vp: 'Vice President', sales: 'Sales manager', marketing: 'Marketing Manager', director: 'Campus Director', agent: 'Agent', student: 'Student', observer: 'Co-developer (view only)' }[r])}${c ? ' · ' + esc(c) : ''}</span>`;
  paint(head('Users & Roles', 'Accounts and what each one can open.', `<button class="b p" type="button" id="addU">${ic('plus', '')}Add account</button>`) + `
  <details class="card rolesbox racc"><summary><span class="gti">${ic('users', '')}</span><span><b>Role access</b><small>Which pages each kind of account can open · tap to change</small></span><i aria-hidden="true">›</i></summary><p class="note" style="margin:12px 18px 0">Switch a page on or off for <b>every account of a role</b>. One account can still be limited with Manage ⋯ › Access.</p>
    <div class="raccg">${Object.keys(d.roleCan).map(r => `<div class="racr" data-role="${r}"><div class="racrh">${role(r)}<button type="button" class="lnk" data-rreset="${r}">Default</button></div>
      ${d.roleCan[r].map(k => `<label class="racp"><span>${esc(d.pageNames[k] || k)}</span><span class="sw"><input type="checkbox" data-rp="${r}" value="${k}" ${(d.rolePages[r] || []).includes(k) ? 'checked' : ''}><i></i></span></label>`).join('')}</div>`).join('')}</div>
    <p class="note" style="margin:10px 18px 16px">Super Admin always has everything. Changes work the next time those accounts open or refresh a page.</p></details>
  <div class="tool"><label class="search">${ic('search', '')}<input type="search" id="uq" placeholder="Search name, username or agency"></label>
    <div class="seg" id="useg">${[['', 'All'], ['staff', 'BECI staff'], ['agent', 'Agents'], ['student', 'Students']].map(([k, t]) => `<button type="button" data-v="${k}" aria-pressed="${k === ''}">${t}<em>${d.list.filter(u => !k || (k === 'staff' ? !['agent', 'student'].includes(u.role) : u.role === k)).length}</em></button>`).join('')}</div></div>
  <section class="card"><div class="tw"><table class="t stack"><thead><tr><th>Name</th><th>Role</th><th>Agency / campus / country</th><th>Last sign-in</th><th>Status</th><th></th></tr></thead><tbody>
    ${d.list.map(u => `<tr data-ur="${['agent', 'student'].includes(u.role) ? u.role : 'staff'}" data-uq="${esc((u.name + ' ' + (u.username || '') + ' ' + (u.agency || '') + ' ' + (u.email || '')).toLowerCase())}"><td><div class="uname"><button type="button" class="avbtn sm" data-ph="${u.id}" aria-label="Photo of ${esc(u.name)}">${avHtml(u)}</button><div><b>${esc(u.name)}</b><small>@${esc(u.username || '')}${u.email && u.email !== u.username ? ' · ' + esc(u.email) : ''}</small></div></div></td><td class="m2">${role(u.role)}</td><td class="m2">${(t => t ? esc(t) : '<span class="dash">—</span>')(u.agency || (u.role === 'director' && u.campus ? u.campus + ' Campus' : '') || (u.role === 'sales' ? (u.country || 'All countries') : '') || (u.educare_id ? 'EduCare ID ' + u.educare_id : ''))}${u.role === 'sales' ? ` <button class="lnk" type="button" data-ctry="${u.id}">Change</button>` : ''}</td><td class="nw hide-m">${u.last_login ? fd(u.last_login) : 'Never'}</td>
      <td class="mr">${u.active == 1 ? (u.must_change == 1 ? '<span class="st pending">Temp password</span>' : '<span class="st ok">On</span>') : '<span class="st off">Off</span>'}</td>
      <td class="m2 uacts">${u.id == ME.id ? '<a class="b" href="#profile">My profile</a>' : `<button class="b" type="button" data-mng="${u.id}">Manage ⋯</button>`}</td></tr>`).join('')}</tbody></table></div><p class="empty" id="uempty" hidden>No account matches.</p></section>`);
  $$('[data-rp]').forEach(i => i.onchange = async () => { const r = i.dataset.rp, pages = $$(`[data-rp="${r}"]:checked`).map(x => x.value);
    try { const x = await api('role_pages', { role: r, pages }); d.rolePages[r] = x.pages; toast(x.msg); } catch (er) { i.checked = !i.checked; toast(er.message, 'err'); } });
  $$('[data-rreset]').forEach(b => b.onclick = async () => { const r = b.dataset.rreset;
    try { const x = await api('role_pages', { role: r, reset: 1 }); d.rolePages[r] = x.pages; $$(`[data-rp="${r}"]`).forEach(i => i.checked = x.pages.includes(i.value)); toast(x.msg.replace('Saved', 'Default pages')); } catch (er) { toast(er.message, 'err'); } });
  const tempSheet = (name, un, t) => {
    const site = location.origin + '/';
    const msg = `Hi ${name}! Here is your BECI Integrated System account.\n\nWebsite: ${site}\nUsername: ${un}\nPassword: ${t}\n\nPlease change your password after you sign in.`;
    const el = sheet('Account ready ✓', `<p style="margin:0">Send these to <b>${esc(name)}</b>. The password is shown only once.</p>
      <div class="cred"><div class="credr"><span>Website</span><b>${esc(site)}</b><button type="button" class="cpy" data-c="${esc(site)}">Copy</button></div>
      <div class="credr"><span>Username</span><b>${esc(un)}</b><button type="button" class="cpy" data-c="${esc(un)}">Copy</button></div>
      <div class="credr"><span>Password</span><b class="mono">${esc(t)}</b><button type="button" class="cpy" data-c="${esc(t)}">Copy</button></div></div>`,
      `<button class="b" type="button" data-close>Done</button><button class="b p" type="button" id="cpyAll">Copy all for sending</button>${navigator.share ? '<button class="b" type="button" id="shrAll">Share…</button>' : ''}`);
    const done = (b, txt) => { b.classList.add('ok'); const o = b.textContent; b.textContent = '✓ Copied'; setTimeout(() => { b.classList.remove('ok'); b.textContent = o; }, 1600); notify('Copied', txt, 'ok'); };
    $$('.cpy', el).forEach(b => b.onclick = async () => { if (await copyText(b.dataset.c)) done(b, b.previousElementSibling.previousElementSibling.textContent + ' copied'); });
    const ca = $('#cpyAll', el); ca.onclick = async () => { if (await copyText(msg)) done(ca, 'Paste it in Messenger, Viber, WhatsApp or email'); };
    const sh = $('#shrAll', el); if (sh) sh.onclick = () => navigator.share({ title: 'BECI Integrated System account', text: msg }).catch(() => {});
  };
  $('#addU').onclick = () => {
    const el = sheet('Add account', `<form id="uf" class="fg"><label class="f">Name<input type="text" name="name" required></label><label class="f">Username (sign-in)<input type="text" name="username" required maxlength="40" autocapitalize="none" spellcheck="false" placeholder="e.g. mina.sales"></label>
      <label class="f"><span>Email <small>(optional)</small></span><input type="email" name="email"></label>
      <label class="f">Role<select name="role">${opts([['agent', 'Agent (partner agency)'], ['president', 'President (BECI)'], ['vp', 'Vice President (BECI)'], ['director', 'Campus Director (BECI)'], ['marketing', 'Marketing Manager (BECI)'], ['sales', 'Sales manager (BECI)'], ['super', 'Super Admin (BECI)'], ['observer', 'Co-developer – sees everything, changes nothing'], ['student', 'Student']], 'agent')}</select></label>
      <label class="f" id="ctW" hidden><span>Countries <small>(optional, e.g. Korea, Japan)</small></span><input type="text" name="country" list="ctryL" placeholder="All countries" autocomplete="off"></label>
      <datalist id="ctryL">${(d.countries || []).map(c => `<option value="${esc(c)}">`).join('')}</datalist>
      <label class="f" id="caW" hidden>Campus<select name="campus">${opts([['', 'Choose the campus…'], ...B.campuses.map(c => [c, c + ' Campus'])], '')}</select></label>
      <label class="f" id="agW">Agency<select name="agency">${opts([['', 'Choose…'], ...d.agencies.map(a => [a.id, a.name])], '')}</select></label>
      <label class="f" id="eidW" hidden>EduCare student ID<input type="text" name="educare_id" placeholder="e.g. SB12-19166-26"></label></form>
      <p class="note">Students usually don't need this: once EduCare is linked they sign in with their EduCare account.</p><p class="note" id="ufm"></p>`,
      '<button class="b" type="button" data-close>Cancel</button><button class="b p" type="button" id="ufGo">Add account</button>');
    const f = $('#uf', el); f.role.onchange = () => { $('#agW', el).hidden = f.role.value !== 'agent'; $('#eidW', el).hidden = f.role.value !== 'student'; $('#caW', el).hidden = f.role.value !== 'director'; $('#ctW', el).hidden = f.role.value !== 'sales'; };
    $('#ufGo', el).onclick = async () => { try { const r = await api('user_add', Object.fromEntries(new FormData(f))); tempSheet(f.name.value, r.username || f.username.value.trim().toLowerCase(), r.temp); SCREENS.users(); } catch (e) { $('#ufm', el).textContent = e.message; } };
  };
  const uh = async e => {
    const mg = e.target.closest('[data-mng]');
    if (mg) { const u = d.list.find(x => x.id == mg.dataset.mng); if (!u) return;
      const acts = [['data-reset', '🔑', 'New password', 'Make a new temporary password and copy the login'],
        ...(u.role !== 'super' && u.role !== 'student' ? [['data-acc', '🧭', 'Page access', u.pages ? u.pages.split(',').length + ' pages switched on' : 'All pages of the role']] : []),
        ...(u.role === 'sales' ? [['data-ctry', '🌏', 'Countries', u.country || 'All countries']] : []),
        ['data-ph', '📷', 'Photo', u.photo ? 'Change or remove the photo' : 'Add a photo'],
        ['data-tog', u.active == 1 ? '⏸️' : '▶️', u.active == 1 ? 'Turn off' : 'Turn on', u.active == 1 ? 'They cannot sign in until you turn it on again' : 'Let them sign in again'],
        ['data-del', '🗑️', 'Delete account', 'Their students, quotations and invoices stay']];
      const el = sheet(u.name, `<div class="mngh">${avHtml(u)}<div><b>@${esc(u.username || '')}</b>${role(u.role, u.role === 'director' ? u.campus : '')}</div></div>
        <div class="mng">${acts.map(([a, i, t, sub]) => `<button type="button" class="mngi${a === 'data-del' ? ' d' : ''}" ${a}="${u.id}"><span>${i}</span><span><b>${t}</b><small>${esc(sub)}</small></span><i aria-hidden="true">›</i></button>`).join('')}</div>`, '<button class="b" type="button" data-close>Close</button>');
      el.onclick = ev => { const t = ev.target.closest('.mngi'); if (!t) return; el.onclick = null; closeSheet(); setTimeout(() => uh({ target: t }), 260); };
      return; }
    const ph = e.target.closest('[data-ph]'); if (ph) { const u = d.list.find(x => x.id == ph.dataset.ph); if (u) photoSheet(u.id == ME.id ? null : u, () => SCREENS.users()); return; }
    const ab = e.target.closest('[data-acc]');
    if (ab) { const u = d.list.find(x => x.id == ab.dataset.acc); if (!u) return;
      const all = d.rolePages[u.role] || [], on = u.pages ? u.pages.split(',') : all.slice();
      const el = sheet('What ' + u.name + ' can see', `<p style="margin:0">Switch pages on or off for this account. The Dashboard is always on. They see the change the next time they open the system.</p>
        <div class="pglist"><label class="pgi lock"><span>${ic('home', '')}Dashboard</span><span class="note">Always on</span></label>
        ${all.map(k => `<label class="pgi"><span>${ic(k === 'register' ? 'plus' : k, '')}${esc(d.pageNames[k] || k)}</span><span class="sw"><input type="checkbox" value="${k}" ${on.includes(k) ? 'checked' : ''}><i></i></span></label>`).join('')}</div>
        <p class="note" style="margin-top:10px">Pages a ${esc(({ president: 'President', vp: 'Vice President', sales: 'Sales manager', director: 'Campus Director', marketing: 'Marketing Manager', agent: 'Agent' })[u.role] || '')} cannot have are not listed.</p>`,
        '<button class="b" type="button" id="pgReset">Reset to role default</button><button class="b p" type="button" id="pgGo">Save</button>');
      const send = async reset => { try { const x = await api('user_pages', { id: u.id, reset: reset ? 1 : 0, pages: $$('.pgi input:checked', el).map(i => i.value) }); closeSheet(); toast(x.msg); SCREENS.users(); } catch (er) { toast(er.message, 'err'); } };
      $('#pgGo', el).onclick = () => send(false); $('#pgReset', el).onclick = () => send(true);
      return; }
    const cb = e.target.closest('[data-ctry]');
    if (cb) { const u = d.list.find(x => x.id == cb.dataset.ctry); if (!u) return;
      const el = sheet('Countries for ' + u.name, `<p style="margin:0">Their Students, Agencies and Approvals open with these countries. They can still switch to all countries. Leave it empty for all countries.</p>
        <label class="f" style="margin-top:12px">Countries<input type="text" id="ctIn" list="ctryL2" value="${esc(u.country || '')}" placeholder="e.g. Korea, Japan" autocomplete="off"></label><datalist id="ctryL2">${(d.countries || []).map(c => `<option value="${esc(c)}">`).join('')}</datalist>
        <div class="chips" style="display:flex;flex-wrap:wrap;gap:6px;margin-top:10px">${(d.countries || []).map(c => `<button type="button" class="chipb" data-addc="${esc(c)}">+ ${esc(c)}</button>`).join('')}</div>`,
        '<button class="b" type="button" data-close>Cancel</button><button class="b p" type="button" id="ctGo">Save</button>');
      el.addEventListener('click', ev => { const c = ev.target.closest('[data-addc]'); if (!c) return; const inp = $('#ctIn', el); const cur = inp.value.split(',').map(x => x.trim()).filter(Boolean); if (!cur.some(x => x.toLowerCase() === c.dataset.addc.toLowerCase())) cur.push(c.dataset.addc); inp.value = cur.join(', '); });
      $('#ctGo', el).onclick = async () => { try { const x = await api('user_country', { id: u.id, country: $('#ctIn', el).value }); closeSheet(); toast(x.msg); SCREENS.users(); } catch (er) { toast(er.message, 'err'); } };
      return; }
    const r = e.target.closest('[data-reset]'); const t = e.target.closest('[data-tog]'); const x0 = e.target.closest('[data-del]');
    if (x0) { const u = d.list.find(x => x.id == x0.dataset.del); if (!u) return;
      if (!await confirmSheet('Delete ' + u.name + '\'s account?', 'They can no longer sign in, and this cannot be undone. Their students, quotations and invoices stay in the portal.' + (u.role === 'agent' ? ' The agency stays too.' : ''), 'Delete account')) return;
      try { const x = await api('user_delete', { id: u.id }); toast(x.msg); SCREENS.users(); } catch (er) { toast(er.message, 'err'); } return; }
    const u = d.list.find(x => x.id == (r || t)?.dataset[r ? 'reset' : 'tog']); if (!u) return;
    if (r) { if (!await confirmSheet('Give ' + u.name + ' a new password?', 'Their old password stops working and they are signed out everywhere.')) return; try { const x = await api('user_reset', { id: u.id }); tempSheet(u.name, u.username || x.username || '', x.temp); SCREENS.users(); } catch (er) { toast(er.message, 'err'); } }
    if (t) { try { const x = await api('user_toggle', { id: u.id }); toast(x.msg); SCREENS.users(); } catch (er) { toast(er.message, 'err'); } }
  };
  view.querySelector('.vin').addEventListener('click', uh);
  let UF = '';
  const uf = () => { const q = ($('#uq').value || '').trim().toLowerCase(); let n = 0;
    $$('tr[data-ur]').forEach(tr => { const on = (!UF || tr.dataset.ur === UF) && (!q || tr.dataset.uq.includes(q)); tr.hidden = !on; if (on) n++; });
    const em = $('#uempty'); if (em) em.hidden = n > 0; };
  $('#uq').addEventListener('input', debounce(uf, 150));
  $('#useg').onclick = e => { const b = e.target.closest('button'); if (!b) return; UF = b.dataset.v; $$('#useg button').forEach(x => x.setAttribute('aria-pressed', x === b)); uf(); };
};

/* =================== STUDENT (data comes live from EduCare) =================== */
let MY = null;
async function my(fresh) { if (!MY || fresh) MY = await api('my', fresh ? { fresh: 1 } : {}); return MY; }
const nice = n => String(n || '').toLowerCase().replace(/(^|[\s-])\S/g, c => c.toUpperCase());
const safeUrl = u => /^https:\/\//i.test(String(u || '')) ? String(u) : '';
function notLinked(d) {
  const t = !d.connected ? ['Not connected yet', 'BECI is connecting beciportal to EduCare. Your schedule, attendance, level, reports, exams and certificates will appear here.']
    : d.missing ? ['Your EduCare account is not linked', 'Please ask BECI to link your account to your EduCare student ID.']
    : ['EduCare is not answering', 'Please try again in a few minutes.'];
  return `<section class="card"><div class="nrow"><i>${ic('clock', '')}</i><div><b>${esc(t[0])}</b><small>${esc(t[1])}</small><button class="b" type="button" data-refresh>Try again</button></div></div></section>`;
}
async function sPage(title, sub, body) {
  const d = await my();
  if (!d.data) { paint(head(title, sub) + notLinked(d)); return null; }
  paint(head(title, sub) + (d.data.stale ? '<p class="note" style="margin:-8px 0 14px">EduCare is not answering right now – showing the last saved copy.</p>' : '') + body(d.data));
  return d.data;
}
const att = (a = {}) => [['Present', a.present, '#00873F'], ['Absent', a.absent, '#e5484d'], ['Late', a.late, '#f0a030'], ['Excused', a.excused, '#1f6fd6']];
const attTiles = a => `<div class="kpis">${att(a).map(([t, n, c]) => `<div class="kpi" style="--c:${c};cursor:default"><b>${n ?? 0}</b><span>${t}</span></div>`).join('')}</div>`;
const pct = a => { const t = (a.present || 0) + (a.absent || 0) + (a.late || 0) + (a.excused || 0); return t ? Math.round(((a.present || 0) + (a.late || 0)) / t * 100) : null; };
const SCALE = [['PF', 'Pre-Foundational', 0], ['F', 'Foundational', 80], ['A1', 'Beginner', 100], ['A1+', 'High Beginner', 110], ['A2', 'Elementary', 120], ['B1', 'Low-Intermediate', 140], ['B1+', 'Intermediate', 150], ['B2', 'High Intermediate', 160], ['C1', 'Advanced', 180], ['C2', 'Expert', 200]];
function levelCard(l = {}) {
  const i = Math.max(0, SCALE.findIndex(x => x[0] === (l.cefr || l.code)));
  return `<div class="lvl"><div class="lvb"><b>${esc(l.cefr || l.code || '—')}</b><span>${esc(l.name || '')}</span></div>
    <div style="flex:1;min-width:0"><div class="lvs">${SCALE.map(([c], j) => `<i class="${j <= i ? 'on' : ''}${j === i ? ' me' : ''}" title="${c}"><em>${c}</em></i>`).join('')}</div>
    <div class="ln" style="margin-top:12px"><span>Average score</span><b>${esc(l.score ?? '—')}</b></div>${l.course_level ? `<div class="ln"><span>Course level</span><b>${esc(l.course_level)}</b></div>` : ''}</div></div>
    ${l.descriptor ? `<p style="margin:14px 0 0">${esc(l.descriptor)}</p>` : ''}`;
}
const listTable = (rows, cols, empty) => rows?.length ? `<div class="tw"><table class="t stack"><thead><tr>${cols.map(c => `<th${c[2] ? ' class="r"' : ''}>${c[0]}</th>`).join('')}</tr></thead><tbody>${rows.map(r => `<tr>${cols.map(c => `<td${c[2] ? ' class="r"' : ''}>${c[1](r)}</td>`).join('')}</tr>`).join('')}</tbody></table></div>` : `<p class="empty">${empty}</p>`;
const openLink = u => safeUrl(u) ? `<a class="b" href="${esc(safeUrl(u))}" target="_blank" rel="noopener">Open</a>` : '';

SCREENS.s_home = async () => {
  const d = await my();
  const first = nice(ME.name.split(' ')[0]);
  if (!d.data) { paint(`<header class="ph"><div><h1>Hello, ${esc(first)}! 👋</h1><p>Welcome to BECI.</p></div></header>` + notLinked(d)); return; }
  const x = d.data, c = x.student?.course || {}, w = x.attendance?.week || {}, p = pct(x.attendance?.overall || w);
  const s0 = c.start ? pd(c.start) : null, s1 = c.end ? pd(c.end) : null, now = pd(B.today);
  const prog = s0 && s1 ? Math.min(100, Math.max(0, Math.round((now - s0) / (s1 - s0) * 100))) : 0;
  const wk = s0 ? Math.min(c.weeks || 99, Math.max(1, Math.ceil((now - s0 + 864e5) / 6048e5))) : null;
  paint(`<header class="ph"><div><h1>Hello, ${esc(first)}! 👋</h1><p>${esc((x.student?.campus || '') + (x.student?.campus ? ' · ' : '') + (c.name || ''))}</p></div></header>
    ${x.stale ? '<p class="note" style="margin:-8px 0 14px">EduCare is not answering right now – showing the last saved copy.</p>' : ''}
    <h2 class="sect">My Course</h2>
    <section class="card" style="margin-bottom:16px"><div class="acts" style="justify-content:space-between"><div><b style="font-size:20px">${esc(c.name || '—')}</b><p class="note">${fd(c.start)} – ${fd(c.end)} · ${esc(c.weeks || '')} weeks${wk ? ` · now in week ${wk}` : ''}</p></div><span class="st ${String(c.status || 'active').toLowerCase() === 'active' ? 'ok' : 'off'}">${esc(c.status || 'Active')}</span></div>
      <div class="bar2"><i style="width:${prog}%"></i></div></section>
    <div class="qa">${[['schedule', 'My Schedule', 'Classes & teachers', '#1f6fd6'], ['attendance', 'Attendance', p != null ? p + '% present' : 'This week', '#00873F'], ['level', 'My Level', x.level?.cefr || '', '#7b4fd6'], ['reports', 'Reports', (x.reports || []).length + ' files', '#e8762c'], ['exams', 'Exams', (x.exams || []).length + ' exams', '#c2410c'], ['certs', 'Certificates', (x.certificates || []).length + ' ready', '#0e7490']]
      .map(([v, t, sub, col]) => `<a href="#${v}" style="--c:${col}">${ic(v, '')}<b>${esc(t)}</b><small>${esc(sub)}<span aria-hidden="true">›</span></small></a>`).join('')}</div>
    <div class="dg2">
      <section class="card"><div class="ch"><h2>My Classes</h2><a href="#schedule">Full schedule ›</a></div>${schedTable((x.schedule || []).slice(0, 6))}</section>
      <div class="stack-y"><section class="card"><div class="ch"><h2>My Level</h2><a href="#level">More ›</a></div>${levelCard(x.level)}</section>
        <section class="card"><div class="ch"><h2>This Week</h2><a href="#attendance">More ›</a></div><div class="dl">${att(w).map(([t, n, col]) => `<div style="--c:${col}"><i></i>${t}<b>${n ?? 0}</b></div>`).join('')}</div></section></div>
    </div>`);
};
const schedTable = rows => listTable(rows, [['Time', r => `<b class="nw">${esc(r.time)}</b>`], ['Class', r => `${esc(r.subject || r.type || '')}${r.type && r.subject ? `<small>${esc(r.type)}</small>` : ''}`], ['Teacher', r => esc(r.teacher || '—')], ['Room', r => esc(r.room || '—')], ['Book', r => esc(r.book || '—')]], 'No classes in your schedule yet.');
SCREENS.s_schedule = async () => { await sPage('My Schedule', 'Your classes, teachers, rooms and books.', x => `<section class="card"><div class="ch"><h2>${esc(x.student?.course?.name || 'Classes')}</h2><button class="b" type="button" onclick="print()">Print</button></div>${schedTable(x.schedule)}</section>`); };
SCREENS.s_attendance = async () => { await sPage('Attendance', 'Your attendance this week and since you started.', x => { const a = x.attendance || {}, w = a.week || {}, o = a.overall || {}, p = pct(o);
  return `<h2 class="sect">This week${w.start ? ` · ${fds(w.start)} – ${fds(w.end)}` : ''}</h2>${attTiles(w)}
  <div class="dg2"><section class="card"><h2>Records</h2>${listTable(a.records, [['Date', r => `<span class="nw">${fd(r.date)}</span>`], ['Class', r => esc(r.class || r.time || '')], ['Status', r => `<span class="st ${({ present: 'ok', absent: 'rejected', late: 'pending', excused: 'enrolled' })[String(r.status).toLowerCase()] || 'off'}">${esc(r.status)}</span>`]], 'No records yet.')}</section>
  <section class="card"><h2>Since I started</h2><div class="donut"><div class="ring" style="background:conic-gradient(var(--g) 0 ${(p || 0) * 3.6}deg, var(--chip) 0)"><div><span><small>Present</small><b>${p ?? '—'}${p != null ? '%' : ''}</b></span></div></div><div class="dl">${att(o).map(([t, n, c]) => `<div style="--c:${c}"><i></i>${t}<b>${n ?? 0}</b></div>`).join('')}</div></div></section></div>`; }); };
SCREENS.s_level = async () => { await sPage('My Level', 'Your English level on the Cambridge scale.', x => `<section class="card" style="margin-bottom:16px">${levelCard(x.level)}</section>
  <section class="card"><h2>Cambridge scale</h2>${listTable(SCALE.slice().reverse(), [['Level', r => `<b>${r[0]}</b>`], ['Name', r => esc(r[1])], ['Score', r => r[2] + '+']], '')}</section>`); };
SCREENS.s_reports = async () => { await sPage('Reports', 'Reports and speaking prescriptions from your teachers. Files are kept for 3 months.', x => `<section class="card">${listTable(x.reports, [['Title', r => `<b>${esc(r.title)}</b>`], ['Date', r => `<span class="nw">${fd(r.date)}</span>`], ['Category', r => esc(r.category || '')], ['', r => openLink(r.url)]], 'No reports yet.')}</section>`); };
SCREENS.s_exams = async () => { await sPage('Exams', 'Your exam results.', x => `<section class="card">${listTable(x.exams, [['Date', r => `<span class="nw">${fd(r.date)}</span>`], ['Exam', r => `<b>${esc(r.title)}</b>`], ['Course', r => esc(r.course || '')], ['Score', r => `<b>${esc(r.score ?? '—')}</b>`, 1], ['', r => openLink(r.url)]], 'No exams yet.')}</section>`); };
SCREENS.s_certs = async () => { await sPage('Certificates', 'Certificates for the courses you finished.', x => (x.certificates || []).length ? `<div class="g3">${x.certificates.map(c => `<section class="card cert"><i>${ic('certs', '')}</i><b>${esc(c.title)}</b><p class="note">${esc(c.course || '')} · ${fd(c.date)}</p>${openLink(c.url)}</section>`).join('')}</div>` : '<section class="card"><p class="empty">Your certificate appears here when you finish your course.</p></section>'); };
view.addEventListener('click', async e => { if (e.target.closest('[data-refresh]')) { MY = null; route(); } });

/* ---------- password + help sheets ---------- */
function unSheet() {
  const el = sheet('Change my username', `<p style="margin:0">You sign in with your username. Now: <b>${esc(ME.username || '')}</b></p>
    <form id="unf" class="fg"><label class="f">New username<input type="text" name="username" value="${esc(ME.username && !ME.username.includes('@') ? ME.username : '')}" autocapitalize="none" spellcheck="false" maxlength="40" placeholder="e.g. bryan" required></label></form>
    <p class="note">3–40 letters or numbers. Dot, dash and underscore are OK, no spaces.</p><p class="note" id="unm"></p>`,
    '<button class="b" type="button" data-close>Cancel</button><button class="b p" type="button" id="unGo">Save username</button>');
  $('#unGo', el).onclick = async () => { try { const v = $('#unf', el).username.value.trim().toLowerCase(); const r = await api('username_change', { username: v }); ME.username = v; toast(r.msg); closeSheet(); } catch (e) { $('#unm', el).textContent = e.message; } };
}
function pwSheet(forced) {
  const el = sheet(forced ? 'Choose your own password' : 'Change my password', `${forced ? '<p style="margin:0">You signed in with a temporary password. Please choose your own now.</p>' : ''}
    <form id="pwf" class="fg"><label class="f">Current password<input type="password" name="old" autocomplete="current-password" required></label><label class="f">New password (8+ characters)<input type="password" name="new" autocomplete="new-password" minlength="8" required></label></form><p class="note" id="pwm"></p>`,
    `${forced ? '' : '<button class="b" type="button" data-close>Cancel</button>'}<button class="b p" type="button" id="pwGo">Save password</button>`);
  $('#pwGo', el).onclick = async () => { try { const r = await api('pw_change', Object.fromEntries(new FormData($('#pwf', el)))); ME.mustChange = false; toast(r.msg); closeSheet(); if (cur === 'home') route(); } catch (e) { $('#pwm', el).textContent = e.message; } };
}
function canList() {
  const can = {
    agent: ['Get a quotation with the price worked out for you', 'Check open beds at EOP, City and Sparta', 'Register students and upload their passport and forms', 'See only your own agency\'s students (including EduCare ones)', 'Open and print invoices once BECI approves'],
    president: ['See every campus: students, agencies, rooms, quotations and invoices', 'Approve or reject registrations and new agencies', 'Hold rooms for 24 hours', 'Mark invoices paid', 'Set course and room prices and the registration fee'],
    vp: ['See every campus: students, agencies, rooms, quotations and invoices', 'Approve or reject registrations and new agencies', 'Hold rooms for 24 hours', 'Mark invoices paid', 'Set course and room prices and the registration fee'],
    sales: ['Set course and room prices and the registration fee', 'Approve or reject new agencies', 'Approve registrations (this issues the invoice) or reject them with a reason', 'See every agency\'s students', 'Mark invoices paid', 'Import agencies and students from EduCare'],
    student: ['See your class schedule, teachers, rooms and books', 'See your attendance this week and since you started', 'See your English level', 'Open your reports, exams and certificates'],
    marketing: ['Approve or reject registrations and new agencies', 'See every campus\'s students and agencies', 'Set prices in Rooms & Prices', 'Check open rooms at EOP, City and Sparta', 'Make quotations (PDF or email)', 'Follow invoices'],
    director: ['See every campus: students, agencies, rooms and invoices', 'Set course prices and your campus\'s room prices', 'Approve registrations for ' + (ME.campus || 'your') + ' Campus', 'Register students for your campus', 'Hold rooms for 24 hours at your campus', 'Follow and mark invoices paid for your campus', 'Make quotations (PDF or email)'],
    super: ['Everything a Sales manager can do', 'Set course prices, room prices, registration fee and bank details', 'Set how many rooms each campus has', 'Add accounts, give new passwords, turn accounts off'] }[ROLE];
  const cant = { student: ['See other students', 'Change anything – your information comes from EduCare'], agent: ['See other agencies', 'Change prices or approve registrations'], sales: ['Change rooms or bank details', 'Add or remove accounts'], president: ['Change rooms or bank details', 'Add or remove accounts (the Super Admin does this)'], vp: ['Change rooms or bank details', 'Add or remove accounts (the Super Admin does this)'], marketing: ['Hold rooms or mark invoices paid', 'Change rooms, bank details or accounts'], director: ['Approve or hold rooms for other campuses', 'Approve agencies, change rooms or add accounts'], super: [] }[ROLE];
  return { can, cant };
}
/* ---------- Mabi: ask about beds, prices, approvals, arrivals, invoices and how-to (Smart Mabi answers the rest) ---------- */
let MB_HIST = [];
function mabiSheet(toggle) {
  const av = `<span class="mbav sm">${$('#mbFab .mbav').innerHTML}</span>`;
  /* suggestions only for the pages this account can use (Role access decides) */
  const ag = ROLE === 'agent', C = ME.campus || 'EOP';
  const chips = [has('approvals') && 'What is waiting for me?', has('rooms') && (ag ? 'Free beds next Monday' : `Free beds at ${C} next week`), has('quote') && (ag ? '8 weeks at Sparta – how much?' : 'Prices for 12 weeks at City'),
    has('students') && (ag ? 'My students arriving soon' : 'Arriving in the next 14 days'), has('invoices') && 'Unpaid invoices', has('register') && 'How do I register a student?',
    has('setup') && 'How do I change prices?', ROLE === 'super' && 'How do I add an account?', 'What can my account do?'].filter(Boolean);
  /* a chat window docked at the bottom right (bottom of the screen on phones) – not a pop-up: the page stays usable */
  let el = $('#mbWin');
  if (el) { el.hidden = toggle ? !el.hidden : false; $('#mbFab').classList.toggle('on', !el.hidden); document.body.classList.toggle('mbopen', !el.hidden); if (!el.hidden) { const q = $('#mbQ', el); if (matchMedia('(pointer:fine)').matches) q.focus(); } return; }
  el = document.createElement('section'); el.className = 'mbwin'; el.id = 'mbWin'; el.setAttribute('role', 'dialog'); el.setAttribute('aria-label', 'Mabi');
  el.innerHTML = `<header class="mbwh">${av}<div><b>Mabi</b><small>Your helper</small></div><button type="button" class="ib mbx" aria-label="Close Mabi">✕</button></header>
    <div class="mbwb"><div class="mbch" id="mbCh"><div class="mbm bot">${av}<div class="mbb" id="mbHi">Hi ${esc((ME.name || '').split(' ')[0])}! I'm Mabi 🦜, your helper. <span class="mbdots"><i></i><i></i><i></i></span></div></div></div></div>
    <div class="mbwf"><div class="mbchips" id="mbChips">${chips.map(c => `<button type="button" class="chipb">${esc(c)}</button>`).join('')}</div>
    <form class="mbin" id="mbIn"><input type="text" id="mbQ" placeholder="Ask Mabi…" autocomplete="off" maxlength="600" aria-label="Ask Mabi"><button class="b p" type="submit" aria-label="Send">➤</button></form></div>`;
  document.body.appendChild(el); $('#mbFab').classList.add('on'); document.body.classList.add('mbopen');
  const closeWin = () => { el.hidden = true; $('#mbFab').classList.remove('on'); document.body.classList.remove('mbopen'); };
  $('.mbx', el).addEventListener('click', closeWin);
  el.addEventListener('keydown', e => { if (e.key === 'Escape') { closeWin(); $('#mbFab').focus(); } });
  const ch = $('#mbCh', el), qi = $('#mbQ', el);
  const add = (who, html) => { ch.insertAdjacentHTML('beforeend', `<div class="mbm ${who}">${who === 'bot' ? av : ''}<div class="mbb">${html}</div></div>`); const box = $('.mbwb', el); requestAnimationFrame(() => box.scrollTo({ top: box.scrollHeight, behavior: 'smooth' })); return ch.lastElementChild; };
  const fmt = t => esc(t).replace(/\*\*(.+?)\*\*/g, '<b>$1</b>').split('\n').map(l => /^\s*[-•*]\s+/.test(l) ? `<li>${l.replace(/^\s*[-•*]\s+/, '')}</li>` : l).join('\n').replace(/(<li>.*?<\/li>\n?)+/gs, m => `<ul>${m.replace(/\n/g, '')}</ul>`).replace(/\n/g, '<br>');
  const answer = r => { let h = fmt(r.text || '');
    if (r.table && r.table.rows && r.table.rows.length) h += `<div class="mbt"><table><thead><tr>${r.table.head.map(x => `<th>${esc(x)}</th>`).join('')}</tr></thead><tbody>${r.table.rows.slice(0, 40).map(rw => `<tr>${rw.map(x => `<td>${esc(String(x))}</td>`).join('')}</tr>`).join('')}</tbody></table></div>`;
    if (r.go && has(r.go[0])) h += `<button type="button" class="lnk mbgo" data-go="${esc(r.go[0])}">${esc(r.go[1])} ›</button>`;
    if (r.src === 'ai') h += '<small class="mbsrc">✨ Smart Mabi · from the system\'s data</small>';
    return h; };
  /* "how do I …" and "what can my account do" are answered from the Guide, right here */
  const guide = q => { const t = q.toLowerCase();
    if (/what can (i|my account)|my access|my pages|내 계정|권한|できること|アクセス|我的帳號|我的账号|權限|权限|tài khoản của tôi|quyền|бүртгэл юу|миний эрх/.test(t)) { const { can, cant } = canList(); return `You are signed in as <b>${esc(ROLE === 'agent' ? 'Agent · ' + (ME.agency || '') : ME.roleName || ROLE)}</b>.<ul>${can.map(x => `<li>${esc(x)}</li>`).join('')}</ul>${cant.length ? `<b>Not with this account</b><ul class="cant">${cant.map(x => `<li>${esc(x)}</li>`).join('')}</ul>` : ''}`; }
    /* other languages: "어떻게 …", "どうやって …", "如何 …", "làm sao …", "яаж …" – match the Guide in that language */
    const HOW = /어떻게|방법|どうやって|方法|やり方|如何|怎麼|怎么|làm sao|làm thế nào|cách|яаж|хэрхэн/;
    if (window.I18N && I18N.lang !== 'en' && HOW.test(t)) {
      const bi = x => { const a = new Set(), y = x.toLowerCase().replace(/[\s.,!?()“”"'–-]+/g, ''); for (let i = 0; i < y.length - 1; i++) a.add(y.slice(i, i + 2)); return a; };
      const qb = bi(t); let bt = null, bs = 0;
      TUTS().forEach(x => { const tb = bi(I18N.t(x.t)); let n = 0; tb.forEach(g => { if (qb.has(g)) n++; }); const sc2 = n / Math.max(3, tb.size) + n * .05; if (n >= 2 && sc2 > bs) { bs = sc2; bt = x; } });
      if (bt) return `<b>${esc(bt.t)}</b><ol>${bt.steps.map(([a, b]) => `<li><b>${esc(a)}</b> – <span>${b}</span></li>`).join('')}</ol><button type="button" class="lnk mbgo" data-go="guide">Open the Guide ›</button>`;
    }
    if (!/\b(how|where|can i|steps|tutorial|guide)\b/.test(t)) return null;
    const words = t.replace(/[^a-z0-9 ]/g, ' ').split(/\s+/).filter(w => w.length > 3 && !['how', 'where', 'what', 'with', 'this', 'that', 'there', 'student', 'students'].includes(w));
    let best = null, sc = 0; TUTS().forEach(x => { const hay = (x.t + ' ' + x.sub + ' ' + x.steps.map(s => s.join(' ')).join(' ')).toLowerCase(); const n = words.filter(w => hay.includes(w)).length + words.filter(w => x.t.toLowerCase().includes(w)).length * 2; if (n > sc) { sc = n; best = x; } });
    if (!best || sc < 2) return null;
    return `<b>${esc(best.t)}</b><ol>${best.steps.map(([a, b]) => `<li><b>${esc(a)}</b> – <span>${b}</span></li>`).join('')}</ol><button type="button" class="lnk mbgo" data-go="guide">Open the Guide ›</button>`; };
  /* "open invoices", "go to room check", "register a student" → a button straight to that page */
  const PG = { register: /regist/, quote: /quot/, approvals: /approv/, invoices: /invoice/, agencies: /agenc/, setup: /rooms & prices|prices?\b|setup|settings/, rooms: /room check|rooms\b|beds?\b|comprehensive/, users: /users?|accounts?|roles?/, logs: /\blogs?\b/, guide: /guide|tutorial|what.?s new/, profile: /profile|password|photo/, students: /students?\b|student list/ };
  const openIntent = q => { const t = q.toLowerCase(); const m = t.match(/^(open|go to|show me|take me to|i want to)\s+(.+)/) || (window.I18N && I18N.lang !== 'en' && (() => { const k = Object.keys(PG).find(k => NAMES[k] && t.includes(I18N.t(NAMES[k]).toLowerCase()) && /열어|열기|보여|가기|開いて|開く|開啟|打开|打開|mở|нээ/.test(t)); return k ? [0, 0, NAMES[k].toLowerCase()] : null; })()) || (/^(register|make a quotation|new quotation)/.test(t) ? [0, 0, t] : null); if (!m) return null;
    const k = Object.keys(PG).find(k => PG[k].test(m[2]) && (k === 'guide' || k === 'profile' || has(k))); if (!k) return null;
    return `Sure – <button type="button" class="lnk mbgo" data-go="${k}">Open ${esc(NAMES[k] || k)} ›</button>`; };
  const ask = async q => { q = q.trim(); if (!q) return; add('me', esc(q)); qi.value = '';
    if (/^(help|hi|hello|hey|what can you do\??|안녕\S*|도움말?|こんにちは|ヘルプ|你好|您好|幫助|帮助|xin chào|chào|giúp|сайн уу|сайн байна уу|тусламж)[!?.！？。]*$/i.test(q)) { add('bot', `I can help with:<ul>${['free beds on any date (“free beds at Sparta on jan 11”)', 'prices and totals (“12 weeks at City”)', has('approvals') ? 'what is waiting for approval' : '', 'who is arriving', has('invoices') ? 'unpaid invoices' : '', '“how do I …” for anything in the system', 'opening a page (“open invoices”)'].filter(Boolean).map(x => `<li>${esc(x)}</li>`).join('')}</ul>`); return; }
    const o = openIntent(q); if (o) { add('bot', o); return; }
    const g = guide(q); if (g) { add('bot', g); MB_HIST.push({ r: 'user', t: q }, { r: 'assistant', t: '(answered from the Guide)' }); return; }
    const wait = add('bot', '<span class="mbdots"><i></i><i></i><i></i></span>');
    try { const r = await api('mabi', { q, hist: MB_HIST.slice(-6), lang: window.I18N ? I18N.lang : 'en' }); wait.querySelector('.mbb').innerHTML = answer(r); MB_HIST.push({ r: 'user', t: q }, { r: 'assistant', t: r.text || '' }); MB_HIST = MB_HIST.slice(-12); }
    catch (e) { wait.querySelector('.mbb').textContent = e.message; } };
  api('mabi', { q: '__today', lang: window.I18N ? I18N.lang : 'en' }).then(t => { const hi = $('#mbHi', el); if (!hi) return;
    hi.innerHTML = `Hi ${esc((ME.name || '').split(' ')[0])}! I'm Mabi 🦜, your helper. You are signed in as <b>${esc(t.role)}</b>.`
      + (t.today.length ? `<div class="mbtd"><b>Today</b>${t.today.map(([x, go]) => `<button type="button" class="mbti" data-go="${go}">${esc(x)} ›</button>`).join('')}</div>` : '<div class="mbtd">Nothing is waiting for you today ✓</div>')
      + '<div style="margin-top:6px">Ask me anything about the system, or tap a question below.</div>'; }).catch(() => { const hi = $('#mbHi', el); if (hi) hi.innerHTML = "Hi! I'm Mabi 🦜 Ask me about beds, prices, approvals, arrivals, invoices – or how to do something here."; });
  $('#mbIn', el).addEventListener('submit', e => { e.preventDefault(); ask(qi.value); });
  $('#mbChips', el).addEventListener('click', e => { const b = e.target.closest('.chipb'); if (b) ask(b.textContent); });
  ch.addEventListener('click', e => { const g = e.target.closest('[data-go]'); if (g) { if (innerWidth < 700) closeWin(); navTo(g.dataset.go); } });
  if (matchMedia('(pointer:fine)').matches) setTimeout(() => qi.focus(), 300);
}
function helpSheet(toggle) {
  if (ROLE !== 'student') return mabiSheet(toggle === true);
  const { can, cant } = canList();
  sheet('What can my account do?', `<div class="acts"><span class="mbav sm">${$('#mbFab .mbav').innerHTML}</span><p style="margin:0">Hi, I'm Mabi! You are signed in as <b>${esc(ROLE === 'agent' ? 'Agent · ' + ME.agency : ROLE === 'student' ? 'Student' : ME.roleName)}</b>.</p></div>
    <ul class="can">${can.map(t => `<li>${esc(t)}</li>`).join('')}</ul>${cant.length ? `<b style="font-size:14px">Not with this account</b><ul class="can cant">${cant.map(t => `<li>${esc(t)}</li>`).join('')}</ul>` : ''}
    <p class="note">Need help? Email ${esc(B.support || '')}</p>`, '<button class="b p" type="button" data-close>Got it</button>');
}


/* =================== DEMO DATA (testing) =================== */
function demoSheet(on) {
  const acc = [['demo.president', 'President'], ['demo.vp', 'Vice President'], ['demo.sales', 'Sales manager · Korea, Japan'], ['demo.marketing', 'Marketing Manager'], ['demo.eop', 'Campus Director · EOP'], ['demo.city', 'Campus Director · City'], ['demo.sparta', 'Campus Director · Sparta'],
    ['demo.agent', 'Agent · Seoul Study Center (Korea)'], ['demo.agent2', 'Agent · Tokyo Bridge Abroad (Japan)'], ['demo.agent3', 'Agent · Saigon English Link (Vietnam)']];
  const el = sheet('🧪 Demo data for testing', `<p style="margin:0">${on ? 'Demo data is in the system now.' : 'Fill the system with sample data so you can try every page.'} Real data is never touched.</p>
    <ul class="can" style="margin-top:10px"><li>Prices for every course and room, and 10 rooms per room type (only where they are still 0)</li><li>10 agencies in 8 countries (2 waiting for approval)</li><li>32 students at EOP, City and Sparta: pending, confirmed, rejected, EduCare active and finished</li><li>Invoices: unpaid, paid and past due</li><li>9 saved quotations and 3 room holds</li></ul>
    <h3 class="gh">Test accounts · password <span class="mono">demo1234</span></h3>
    <div class="cred">${acc.map(([u, t]) => `<div class="credr"><span>${esc(t)}</span><b>${u}</b><button type="button" class="cpy" data-c="${u}">Copy</button></div>`).join('')}</div>
    <p class="note" style="margin-top:10px">Remove demo data deletes these agencies, students, invoices, quotations, holds and test accounts – also anything you add for the demo agencies while testing. Prices stay.</p>`,
    `<button class="b" type="button" data-close>Close</button>${on ? '<button class="b d" type="button" id="dmClr">Remove demo data</button>' : '<button class="b p" type="button" id="dmGo">Fill demo data</button>'}`);
  $$('.cpy', el).forEach(b => b.onclick = async () => { if (await copyText(b.dataset.c)) { b.textContent = '✓'; setTimeout(() => b.textContent = 'Copy', 1200); } });
  const go = $('#dmGo', el); if (go) go.onclick = async () => { go.disabled = true; go.textContent = 'Adding…'; try { const r = await api('demo_fill'); closeSheet(); notify('Demo data added 🎉', r.msg, 'ok'); AGS = null; B = await api('me'); refreshCounts(); SCREENS.setup(); } catch (e) { toast(e.message, 'err'); go.disabled = false; go.textContent = 'Fill demo data'; } };
  const cl = $('#dmClr', el); if (cl) cl.onclick = async () => { if (!await confirmSheet('Remove all demo data?', 'Demo agencies, students, invoices, quotations, holds and test accounts are deleted. Your real data and prices stay.', 'Remove demo data')) return;
    try { const r = await api('demo_clear'); toast(r.msg); AGS = null; refreshCounts(); SCREENS.setup(); } catch (e) { toast(e.message, 'err'); } };
}

/* =================== PROFILE PICTURES =================== */
const avHtml = (u, cls = 'av') => { const n = String(u.name || u.username || '?').trim(); const ini = n.split(/\s+/).slice(0, 2).map(w => w[0] || '').join('').toUpperCase() || '?';
  const url = u.photo && u.photo.startsWith('api.php') ? u.photo : u.photo ? 'api.php?a=avatar&id=' + u.id + '&v=' + encodeURIComponent(u.photo) : '';
  return `<span class="${cls}${url ? ' hasimg' : ''}">${url ? `<img src="${esc(url)}" alt="" loading="lazy">` : esc(ini)}</span>`; };
function setAv() { if (!ME) return; ['#accAv', '#accAv2'].forEach(s => { const el = $(s); if (!el) return; const ini = el.dataset.ini || el.textContent; el.dataset.ini = ini;
  el.classList.toggle('hasimg', !!ME.photo); el.innerHTML = ME.photo ? `<img src="${esc(ME.photo)}" alt="">` : esc(ini); }); }
/* square crop preview in the browser, then the server makes the final 320×320 JPG */
function photoSheet(u, done) {
  const mine = !u || u.id == ME.id; u = u || ME;
  const cur = mine ? ME.photo : (u.photo ? 'api.php?a=avatar&id=' + u.id + '&v=' + encodeURIComponent(u.photo) : '');
  const el = sheet(mine ? 'My photo' : 'Photo of ' + u.name, `<div class="phw"><div class="phprev" id="phPrev">${cur ? `<img src="${esc(cur)}" alt="">` : `<span>${esc(String(u.name || '?').trim().split(/\s+/).slice(0, 2).map(w => w[0]).join('').toUpperCase())}</span>`}</div>
    <p class="note" style="text-align:center;margin:10px 0 0">Square photos look best. JPG, PNG or WebP, up to 6 MB.</p>
    <label class="b" style="justify-self:center;margin-top:10px">📷 Choose photo<input type="file" id="phIn" accept="image/jpeg,image/png,image/webp" hidden></label></div>`,
    `${cur ? '<button class="b d" type="button" id="phDel">Remove</button>' : ''}<button class="b" type="button" data-close>Cancel</button><button class="b p" type="button" id="phGo" disabled>Save photo</button>`);
  let blob = null;
  $('#phIn', el).onchange = async e => { const f = e.target.files[0]; if (!f) return;
    if (f.size > 6 * 1024 * 1024) return toast('The photo is too big (6 MB max).', 'err');
    try { const img = await new Promise((res, rej) => { const i = new Image(); i.onload = () => res(i); i.onerror = rej; i.src = URL.createObjectURL(f); });
      const s = Math.min(img.naturalWidth, img.naturalHeight), c = document.createElement('canvas'); c.width = c.height = 480;
      const x = c.getContext('2d'); x.fillStyle = '#fff'; x.fillRect(0, 0, 480, 480); x.drawImage(img, (img.naturalWidth - s) / 2, (img.naturalHeight - s) / 2, s, s, 0, 0, 480, 480);
      blob = await new Promise(res => c.toBlob(res, 'image/jpeg', .9)); URL.revokeObjectURL(img.src);
      $('#phPrev', el).innerHTML = `<img src="${c.toDataURL('image/jpeg', .8)}" alt="">`; $('#phPrev', el).classList.add('pop'); $('#phGo', el).disabled = false;
    } catch (er) { toast('This photo could not be read.', 'err'); } };
  $('#phGo', el).onclick = async () => { if (!blob) return; const fd = new FormData(); fd.append('photo', blob, 'photo.jpg'); if (!mine) fd.append('id', u.id);
    $('#phGo', el).disabled = true; try { const r = await api('photo_set', fd, true); if (mine) { ME.photo = r.photo; setAv(); } closeSheet(); toast(r.msg); done && done(); } catch (er) { toast(er.message, 'err'); $('#phGo', el).disabled = false; } };
  const del = $('#phDel', el); if (del) del.onclick = async () => { try { const r = await api('photo_del', { id: u.id }); if (mine) { ME.photo = ''; setAv(); } closeSheet(); toast(r.msg); done && done(); } catch (er) { toast(er.message, 'err'); } };
}

/* =================== AUTOMATIC SIGN-OUT (not remembered): 30 min without activity, warning 2 min before =================== */
function idleWatch() {
  if (!ME || ME.remember) return;
  const LIM = (ME.idle || 30) * 60000, WARN = 120000; let last = Date.now(), lastPing = Date.now(), warned = false, tick = 0;
  const act = () => { last = Date.now(); if (warned) return; if (Date.now() - lastPing > 4 * 60000) { lastPing = Date.now(); api('ping').catch(() => {}); } };
  ['pointerdown', 'keydown', 'wheel', 'touchstart', 'scroll'].forEach(e => addEventListener(e, act, { passive: true, capture: true }));
  const out = async () => { clearInterval(tick); try { await api('logout', { why: 'idle' }); } catch (e) {} location.replace(location.pathname); };
  tick = setInterval(() => {
    const left = LIM - (Date.now() - last);
    if (left <= 0) return out();
    if (left <= WARN && !warned) { warned = true;
      const el = sheet('Still there? 👋', `<p style="margin:0">For your safety you will be signed out in <b id="idleT">2:00</b> because nothing happened for a while.</p><p class="note" style="margin-top:8px">Tick <b>Remember me</b> when you sign in on your own device to stay signed in.</p>`,
        '<button class="b" type="button" id="idleOut">Sign out now</button><button class="b p" type="button" id="idleStay">Stay signed in</button>');
      $('#idleStay', el).onclick = async () => { try { await api('ping'); } catch (e) {} last = lastPing = Date.now(); warned = false; closeSheet(); toast('You stay signed in'); };
      $('#idleOut', el).onclick = out; }
    if (warned) { const t = $('#idleT'); if (t) { const s2 = Math.max(0, Math.ceil(left / 1000)); t.textContent = Math.floor(s2 / 60) + ':' + String(s2 % 60).padStart(2, '0'); } }
  }, 1000);
  /* coming back to a sleeping tab after the limit: sign out at once */
  document.addEventListener('visibilitychange', () => { if (document.visibilityState === 'visible' && Date.now() - last > LIM) out(); });
}

/* =================== LOGS (Super Admin only): who did what, when, from which IP and device =================== */
const LOGT = {
  login: ['Signed in', 'ok', 'signin'], logout: ['Signed out', 'off', 'signin'], login_failed: ['Wrong password', 'bad', 'security'], login_locked: ['Blocked: too many tries', 'bad', 'security'],
  password: ['Changed password', 'info', 'security'], username: ['Changed username', 'info', 'security'], sessions_end: ['Signed out other devices', 'info', 'security'],
  profile: ['Updated profile', 'off', 'accounts'], photo: ['Changed photo', 'off', 'accounts'],
  register: ['Registered a student', 'ok', 'students'], register_edit: ['Edited a registration', 'info', 'students'], approve: ['Approved a registration', 'ok', 'students'], reject: ['Rejected a registration', 'bad', 'students'],
  paid: ['Marked invoice paid', 'ok', 'money'], unpaid: ['Marked invoice unpaid', 'warn', 'money'], quote_save: ['Saved a quotation', 'info', 'money'], quote_mail: ['Emailed a quotation', 'info', 'money'],
  hold: ['Held a room (24 h)', 'warn', 'rooms'], hold_release: ['Released a room hold', 'off', 'rooms'],
  user_add: ['Added an account', 'ok', 'accounts'], user_reset: ['New password for someone', 'warn', 'accounts'], user_toggle: ['Turned an account on/off', 'warn', 'accounts'], user_delete: ['Deleted an account', 'bad', 'accounts'],
  user_pages: ['Changed page access', 'info', 'accounts'], user_country: ['Changed countries', 'info', 'accounts'],
  agency_approved: ['Approved an agency', 'ok', 'agencies'], agency_rejected: ['Rejected an agency', 'bad', 'agencies'], agency_off: ['Turned an agency off', 'warn', 'agencies'], agency_save: ['Saved an agency', 'info', 'agencies'],
  import: ['Imported from EduCare', 'info', 'agencies'], educare: ['Changed EduCare link', 'warn', 'setup'], setup: ['Changed Rooms & Prices', 'info', 'setup'], price: ['Changed a price', 'info', 'setup'], demo: ['Demo data', 'off', 'setup'], logs_export: ['Downloaded the logs', 'info', 'security'],
};
const LG = { group: '', when: '7d', q: '', ip: '', user: 0 };
SCREENS.logs = async () => {
  if (ROLE !== 'super') return navTo('home', true);
  const d = await api('logs', { ...LG, limit: 100 });
  const T = d.today || {};
  const groups = [['', 'All'], ['signin', 'Sign-ins'], ['security', 'Security'], ['students', 'Students'], ['money', 'Invoices & quotes'], ['rooms', 'Rooms'], ['accounts', 'Accounts'], ['agencies', 'Agencies'], ['setup', 'Setup']];
  paint(head('Logs', 'Who did what and when, with IP address and device. Only you can see this.', '<button class="b" type="button" id="lgCsv">⬇ Download CSV</button>') + `
    <div class="kpis lgk" style="grid-template-columns:repeat(4,minmax(0,1fr))">
      <div class="kpi" style="--c:#1f6fd6"><i>${ic('logs', '')}</i><b>${(T.n || 0).toLocaleString()}</b><span>Actions today</span></div>
      <div class="kpi" style="--c:#00873F"><i>${ic('users', '')}</i><b>${(T.logins || 0).toLocaleString()}</b><span>Sign-ins today</span></div>
      <div class="kpi" style="--c:#c62828"><i>${ic('clock', '')}</i><b>${(T.failed || 0).toLocaleString()}</b><span>Wrong passwords today</span></div>
      <div class="kpi" style="--c:#7b4fd6"><i>${ic('agencies', '')}</i><b>${(T.ips || 0).toLocaleString()}</b><span>IP addresses today</span></div></div>
    <div class="tool"><label class="search">${ic('search', '')}<input type="search" id="lgq" placeholder="Search name, action, details or IP" value="${esc(LG.q)}"></label>
      <select id="lgw" aria-label="Time">${opts([['today', 'Today'], ['7d', 'Last 7 days'], ['30d', 'Last 30 days'], ['', 'All time']], LG.when)}</select>
      <select id="lgu" aria-label="Person">${opts([['0', 'Everyone'], ...(d.users || []).map(u => [String(u.id), u.name + ' (@' + (u.username || '') + ')'])], String(LG.user || 0))}</select></div>
    <div class="tool"><div class="seg" id="lgg">${groups.map(([k, t]) => `<button type="button" data-v="${k}" aria-pressed="${LG.group === k}">${t}</button>`).join('')}</div>
      ${LG.ip ? `<span class="chipb on" id="lgip">IP ${esc(LG.ip)} ✕</span>` : ''}</div>
    <section class="card"><div id="lgout"></div></section>`);
  let list = d.list, more = d.more, next = d.next, total = d.total, seq = 0;
  const when = t => { const x = new Date(t.replace(' ', 'T')); return `<b>${x.toLocaleTimeString('en', { hour: 'numeric', minute: '2-digit' })}</b><small>${x.toLocaleDateString('en', { month: 'short', day: 'numeric', year: x.getFullYear() !== new Date().getFullYear() ? 'numeric' : undefined })}</small>`; };
  const draw = () => {
    const o = $('#lgout'); if (!o) return;
    o.innerHTML = list.length ? `<p class="note" style="margin-bottom:8px">${total.toLocaleString()} entr${total === 1 ? 'y' : 'ies'}${list.length < total ? ` · showing ${list.length.toLocaleString()}` : ''}</p>
      <div class="tw"><table class="t stack lgt"><thead><tr><th>Time</th><th>Person</th><th>Action</th><th>Details</th><th>IP address · device</th></tr></thead><tbody>
      ${list.map(l => { const t = LOGT[l.what] || [l.what.replace(/_/g, ' '), 'off']; return `<tr class="lg-${t[1]}"><td class="nw">${when(l.created_at)}</td>
        <td><div class="uname">${l.user_id ? avHtml({ id: l.user_id, name: l.name || '?', photo: l.photo }) : '<span class="av lgx">?</span>'}<div><b>${esc(l.name || (l.what.startsWith('login') ? 'Unknown' : 'System'))}</b><small>${l.username ? '@' + esc(l.username) : ''}${l.role ? ' · ' + esc(({ super: 'Super Admin', president: 'President', vp: 'Vice President', sales: 'Sales manager', director: 'Campus Director', marketing: 'Marketing Manager', agent: 'Agent', student: 'Student' })[l.role] || l.role) : ''}</small></div></div></td>
        <td class="m2"><span class="st lgs ${t[1]}">${esc(t[0])}</span></td><td class="m2 lgd">${esc(l.detail || '')}</td>
        <td class="m2">${l.ip ? `<button type="button" class="lnk mono" data-ip="${esc(l.ip)}" title="Show everything from this IP">${esc(l.ip)}</button>` : '<span class="dash">—</span>'}<small>${esc(l.ua || '')}</small></td></tr>`; }).join('')}</tbody></table></div>`
      : `<p class="empty">Nothing found${LG.when === 'today' ? ' today' : ''}.</p>`;
    moreRow(o, more, total - list.length, async () => { const my = seq, x = await api('logs', { ...LG, limit: 100, offset: next }); if (my !== seq) return; list = list.concat(x.list); more = x.more; next = x.next; const y = scrollY; draw(); scrollTo(0, y); });
  };
  const reload = async () => { const my = ++seq; const x = await api('logs', { ...LG, limit: 100 }); if (my !== seq) return; list = x.list; more = x.more; next = x.next; total = x.total; draw(); };
  $('#lgq').addEventListener('input', debounce(() => { LG.q = $('#lgq').value.trim(); reload().catch(e => toast(e.message, 'err')); }, 300));
  $('#lgw').onchange = e => { LG.when = e.target.value; reload().catch(er => toast(er.message, 'err')); };
  $('#lgu').onchange = e => { LG.user = +e.target.value; reload().catch(er => toast(er.message, 'err')); };
  $('#lgg').onclick = e => { const b = e.target.closest('button'); if (!b) return; LG.group = b.dataset.v; $$('#lgg button').forEach(x => x.setAttribute('aria-pressed', x === b)); reload().catch(er => toast(er.message, 'err')); };
  $('#lgout').onclick = e => { const b = e.target.closest('[data-ip]'); if (!b) return; LG.ip = b.dataset.ip; SCREENS.logs(); };
  $('#lgip')?.addEventListener('click', () => { LG.ip = ''; SCREENS.logs(); });
  $('#lgCsv').onclick = () => { const q = new URLSearchParams({ a: 'logs_csv', group: LG.group, when: LG.when, q: LG.q, ip: LG.ip, user: LG.user }); location.href = 'api.php?' + q; };
  draw();
};

/* =================== MY PROFILE: everything about my own account on one page =================== */
SCREENS.profile = SCREENS.s_profile = async () => {
  const edu = ROLE === 'student' && B.educare, realEmail = /@users\.beciportal$/.test(ME.email || '') ? '' : (ME.email || '');
  const extra = [ROLE === 'agent' && ['Agency', ME.agency], ME.campus && ['Campus', ME.campus + ' Campus'], ME.mcountry && ['Countries', ME.mcountry], ME.since && ['Member since', fd(ME.since)]].filter(Boolean);
  paint(head('My Profile', 'Your photo, name, contact email, username and password – all in one place.') + `
  <div class="pf">
    <section class="card pfc"><button type="button" class="pfav" id="pfPh" aria-label="Change my photo">${avHtml(ME, 'av pfbig')}<span>📷 Change photo</span></button>
      <h2 id="pfName">${esc(ME.name)}</h2><span class="st ok">${esc($('#accRole').textContent)}</span>
      <div class="pfkv">${[['Username', '@' + ME.username], ...extra].map(([k, v]) => `<div><span>${esc(k)}</span><b>${esc(v)}</b></div>`).join('')}</div>
      <button class="b" type="button" data-go="help" style="width:100%;margin-top:6px">🔑 What can my account do?</button></section>
    <div class="pfr">
      <form class="card pfs" id="pfInfo"><div class="pfh"><span class="gti">${ic('users', '')}</span><div><h2>Personal details</h2><p class="note">${edu ? 'Your details come from EduCare. Ask BECI to change them.' : 'Shown to BECI staff and on your activity.'}</p></div></div>
        <div class="fg"><label class="f">Full name<input type="text" name="name" maxlength="120" value="${esc(ME.name)}" ${edu ? 'disabled' : 'required'}></label>
        <label class="f"><span>Contact email <small>(optional)</small></span><input type="email" name="email" maxlength="160" value="${esc(realEmail)}" placeholder="name@example.com" ${edu ? 'disabled' : ''}></label></div>
        ${edu ? '' : '<div class="acts"><button class="b p" type="submit" disabled>Save details</button><span class="note pfst"></span></div>'}</form>
      ${ROLE === 'student' ? '' : `<form class="card pfs" id="pfUn"><div class="pfh"><span class="gti">${ic('key', '') || '🔑'}</span><div><h2>Username</h2><p class="note">You sign in with this. 3–40 letters or numbers; dot, dash and underscore are OK.</p></div></div>
        <label class="f">Username<div class="pfin"><span>@</span><input type="text" name="username" maxlength="40" value="${esc(ME.username)}" autocapitalize="none" spellcheck="false" autocomplete="username"></div></label>
        <div class="acts"><button class="b p" type="submit" disabled>Save username</button><span class="note pfst"></span></div></form>`}
      ${edu ? '' : `<form class="card pfs" id="pfPw"><div class="pfh"><span class="gti">🔒</span><div><h2>Password</h2><p class="note">At least 8 characters. You stay signed in on this device.</p></div></div>
        <div class="fg"><label class="f">Current password<input type="password" name="old" autocomplete="current-password" required></label>
        <label class="f">New password<input type="password" name="new" minlength="8" autocomplete="new-password" required></label>
        <label class="f">Repeat new password<input type="password" name="new2" minlength="8" autocomplete="new-password" required></label>
        <div class="pwm" id="pwMeter"><i></i><span></span></div></div>
        <div class="acts"><label class="note pfshow"><input type="checkbox" id="pwShow"> Show passwords</label><span style="flex:1"></span><button class="b p" type="submit" disabled>Change password</button><span class="note pfst"></span></div></form>`}
      <section class="card pfs" id="pfSec"><div class="pfh"><span class="gti">🛡️</span><div><h2>Security</h2><p class="note">Where you are signed in, and how you stay safe.</p></div></div><div id="secOut"><div class="sk" style="height:80px"></div></div></section>
    </div></div>`);
  api('sessions').then(d => { const box = $('#secOut'); if (!box) return;
    box.innerHTML = `<div class="secnow"><span class="secdot ${d.remember ? 'on' : ''}"></span><div><b>This device · ${esc(d.device)}</b><small>${d.remember ? 'Remembered – you stay signed in for 30 days.' : `Signs out by itself after ${d.idle} minutes without activity.`}${d.last ? ' Last sign-in ' + esc(fd(d.last)) + '.' : ''}</small></div></div>
      ${d.list.filter(t => !t.current).length ? `<h3 class="gh" style="margin-top:14px">Other remembered devices</h3>${d.list.filter(t => !t.current).map(t => `<div class="secrow"><span>💻</span><div><b>${esc(t.ua || 'Device')}</b><small>Last used ${esc(fd(t.last_used || t.created_at))} · until ${esc(fd(t.expires_at))}</small></div></div>`).join('')}` : ''}
      <ul class="can sectips"><li>5 wrong passwords lock sign-in for 15 minutes</li><li>Changing your password signs out every other device</li><li>Never share your password – BECI will never ask for it</li></ul>
      <div class="acts"><button class="b" type="button" id="secEnd">Sign out on all other devices</button></div>`;
    $('#secEnd').onclick = async () => { if (!await confirmSheet('Sign out on all other devices?', 'Phones and computers where you are signed in (also remembered ones) are signed out. This device stays signed in.', 'Sign out others')) return;
      try { toast((await api('sessions_end')).msg); SCREENS.profile(); } catch (er) { toast(er.message, 'err'); } };
  }).catch(() => {});
  $('#pfPh').onclick = () => photoSheet(null, () => SCREENS.profile());
  const busy = (f, on, t) => { const b = $('button[type=submit]', f); if (b) b.disabled = on; if (t != null) $('.pfst', f).textContent = t; };
  const watch = (f, ok) => { if (!f) return; const b = $('button[type=submit]', f); f.addEventListener('input', () => { b.disabled = !ok(); $('.pfst', f).textContent = ''; }); };
  const fi = $('#pfInfo'); watch(fi, () => fi.name.value.trim().length > 1 && (fi.name.value.trim() !== ME.name || fi.email.value.trim() !== realEmail));
  fi.onsubmit = async e => { e.preventDefault(); busy(fi, true, 'Saving…'); try { const r = await api('profile_save', { name: fi.name.value, email: fi.email.value });
    ME.name = r.name; ME.email = r.email || ME.email; $('#pfName').textContent = r.name; $('#accName').textContent = r.name; $('#meChip').textContent = ROLE === 'agent' ? (ME.agency || r.name) : r.name.split(' ')[0]; setAv(); busy(fi, true, '✓ Saved'); toast(r.msg); }
    catch (er) { busy(fi, false, ''); toast(er.message, 'err'); } };
  const fu = $('#pfUn'); if (fu) { watch(fu, () => /^[a-z0-9][a-z0-9._-]{2,39}$/i.test(fu.username.value.trim()) && fu.username.value.trim().toLowerCase() !== ME.username);
    fu.onsubmit = async e => { e.preventDefault(); busy(fu, true, 'Saving…'); try { const r = await api('username_change', { username: fu.username.value }); ME.username = fu.username.value.trim().toLowerCase(); fu.username.value = ME.username; busy(fu, true, '✓ Saved'); toast(r.msg); SCREENS.profile(); }
      catch (er) { busy(fu, false, ''); toast(er.message, 'err'); } }; }
  const fp = $('#pfPw'); if (fp) {
    const score = v => [v.length >= 8, v.length >= 12, /[A-Z]/.test(v) && /[a-z]/.test(v), /\d/.test(v), /[^A-Za-z0-9]/.test(v)].filter(Boolean).length;
    watch(fp, () => fp.old.value && fp.new.value.length >= 8 && fp.new.value === fp.new2.value);
    fp.addEventListener('input', () => { const v = fp.new.value, sc = v ? score(v) : 0, m = $('#pwMeter'); m.dataset.s = sc; $('i', m).style.width = sc * 20 + '%';
      $('span', m).textContent = !v ? '' : fp.new2.value && fp.new2.value !== v ? 'The two new passwords are not the same' : ['Too short', 'Weak', 'OK', 'Good', 'Strong', 'Very strong'][sc]; });
    $('#pwShow').onchange = e => $$('input[type=password],input[data-pw]', fp).forEach(i => { i.dataset.pw = 1; i.type = e.target.checked ? 'text' : 'password'; });
    fp.onsubmit = async e => { e.preventDefault(); busy(fp, true, 'Saving…'); try { const r = await api('pw_change', { old: fp.old.value, new: fp.new.value }); fp.reset(); $('#pwMeter i').style.width = 0; $('#pwMeter span').textContent = ''; ME.mustChange = false; busy(fp, true, '✓ Changed'); toast(r.msg); }
      catch (er) { busy(fp, false, ''); toast(er.message, 'err'); } }; }
};

/* =================== GUIDE: tutorials, what's new, my access =================== */
const WN_VER = '1.8';
const has = k => MENU[ROLE].includes(k);
const isMgr = () => ['super', 'sales', 'director', 'marketing'].includes(ROLE);
/* each tutorial: who sees it, where "Show me" goes, what to highlight there, and the steps */
const TUTS = () => [
  { id: 'rooms-add', t: 'Add rooms to a campus', sub: 'Rooms & Prices · Super Admin', ok: ROLE === 'super', go: 'setup', spot: '#addRoom', ic: 'rooms', steps: [
    ['Open Rooms & Prices', 'In the menu, tap <b>Rooms & Prices</b>. The <b>Rooms</b> tab opens first.'],
    ['Choose the campus', 'Tap <b>EOP</b>, <b>City</b> or <b>Sparta</b>. Each campus has its colour: EOP green, Sparta maroon, City navy.'],
    ['Add a room type', 'Scroll down and tap <b>＋ Add room type</b>. A new card appears. Type its name, for example <i>Twin</i> or <i>Studio Single</i>.'],
    ['Group it in a building', 'At the bottom of the card, write the building (for example <i>EOP Mansion</i>). Cards with the same building are shown together.'],
    ['Set rooms, beds and price', 'Use <b>−</b> and <b>+</b> for <b>Rooms</b> (how many rooms of this type) and <b>Beds per room</b>. Type the <b>Price / week</b> in USD.'],
    ['It saves by itself', 'Wait for <b>All changes saved ✓</b> at the top. No save button needed.'],
    ['Check it', 'Open <b>Room Check</b>: the new beds show as free. To hide a room type, switch it <b>Off</b>. Use <b>Remove</b> only if nobody used it yet.']] },
  { id: 'prices', t: 'Change prices', sub: 'Rooms & Prices', ok: has('setup'), go: 'setup', spot: '[data-f=wk]', ic: 'setup', steps: [
    ['Open Rooms & Prices', 'Tap <b>Rooms & Prices</b> in the menu.'],
    ['Room prices', 'On <b>Rooms</b>' + (ROLE === 'super' ? '' : ' (<b>Room prices</b>)') + ', pick the campus and type the new <b>Price / week</b>.' + (ROLE === 'director' ? ' You can change ' + esc(ME.campus || 'your') + ' Campus only.' : '')],
    ['Course prices', 'Open <b>Courses</b> and type the price per week next to each course.'],
    ['Registration fee', 'Open the fee tab and type the one-time registration fee.'],
    ['Done', 'Changes save by themselves. New quotations and new invoices use the new prices. Old invoices do not change.']] },
  { id: 'quote', t: 'Make a quotation (PDF or email)', sub: 'Quotation', ok: has('quote'), go: 'quote', spot: '#qPdf', ic: 'quote', steps: [
    ['Open Quotation', 'Tap <b>Quotation</b> in the menu.'],
    ['Choose', 'Pick the campus, course, room type, start date, weeks and number of students. The price on the right updates at once.'],
    ['Save as PDF', 'Tap <b>Save as PDF</b>, then <b>Print / Save as PDF</b> on the new page.'],
    ['Or send by email', 'Tap <b>Send by email</b>, write the email address and a short message, then send. The student gets a link to open or save the quote.'],
    ...(ROLE === 'agent' ? [['Keep it', 'Tap <b>Save quotation</b> to keep it in your list. Later, tap <b>Register</b> on it to register the student with the same choices.']] : [])] },
  { id: 'roomcheck', t: 'Check open beds' + (ACTS() ? ' and hold a room' : ''), sub: 'Room Check', ok: has('rooms'), go: 'rooms', spot: ACTS() ? '#holdNew' : '.csum', ic: 'rooms', steps: [
    ['Open Room Check', 'Tap <b>Room Check</b>. Choose the check-in date and how many weeks.'],
    ['Pick a campus', 'Each campus card shows how many beds are free. Tap one to see its room types.'],
    ...(ACTS() ? [['Hold beds for 24 hours', 'Tap <b>Hold 24 h</b> on a room type (or <b>Hold a room</b>). Choose beds and, if you know it, the agency. The beds are kept for one day.'],
      ['Use or release the hold', 'In <b>Room holds</b>, tap <b>Register</b> to use the held bed, or <b>Release</b> to free it. After 24 hours it frees itself.']] : [['Register', 'Tap <b>Register</b> on a room type to start a registration with those dates.']])] },
  { id: 'register', t: 'Register a student', sub: 'Registration', ok: has('register'), go: ROLE === 'agent' ? 'register' : 'rooms', ic: 'register', steps: [
    ['Start', ROLE === 'agent' ? 'Tap <b>Registration</b> in the menu (or <b>Register</b> on a quotation or room).' : 'Open <b>Room Check</b> and tap <b>Register</b> on a room type, or <b>Register</b> on a room hold.'],
    ['Student profile', 'Write the name as on the passport, gender, birthday, nationality and passport number.'],
    ['Course and room', 'Pick the campus, course, room type, start date and weeks. You see at once if a bed is free.'],
    ['Documents', 'Upload the passport photo page and forms (PDF or photo).'],
    ['Send', 'Tap <b>Submit</b>. BECI reviews it. When it is approved, the invoice is made automatically.']] },
  { id: 'approve', t: 'Approve registrations and agencies', sub: 'Approvals', ok: has('approvals'), go: 'approvals', ic: 'approvals', steps: [
    ['Open Approvals', 'Tap <b>Approvals</b>. The red number in the menu shows how many are waiting.'],
    ...(MYC().length ? [['Your countries first', 'The list opens with <b>My countries · ' + esc(MYC().join(', ')) + '</b>. Tap <b>All countries</b> to see everyone.']] : []),
    ['Check the student', 'Tap <b>Open</b> to see the profile, documents and free beds.'],
    ['Approve or reject', '<b>Approve</b> confirms the student, keeps the bed and makes the invoice. <b>Reject</b> frees the bed – write the reason for the agency.' + (ROLE === 'director' ? ' You decide for ' + esc(ME.campus || 'your') + ' Campus.' : '')],
    ...(ROLE !== 'director' ? [['New agencies', 'Below, approve or reject agencies that asked for an account.']] : [])] },
  { id: 'invoices', t: ROLE === 'agent' ? 'Open and print invoices' : 'Follow invoices', sub: 'Invoices', ok: has('invoices'), go: 'invoices', ic: 'invoices', steps: [
    ['Open Invoices', 'Tap <b>Invoices</b>. Use the tabs: All, Unpaid, Past due, Paid.'],
    ['Print or PDF', 'Tap <b>Open</b> and print it or save it as PDF.'],
    ...(ACTS() ? [['Mark paid', 'When the money arrives, tap <b>Mark paid</b>.' + (ROLE === 'director' ? ' (Your campus only.)' : '')]] : [])] },
  { id: 'accounts', t: 'Add an account and send the login', sub: 'Users & Roles · Super Admin', ok: has('users'), go: 'users', spot: '#addU', ic: 'users', steps: [
    ['Open Users & Roles', 'Tap <b>Users & Roles</b>, then <b>Add account</b>.'],
    ['Fill in', 'Write the name and a username. Choose the role. A Campus Director needs a campus, an Agent needs an agency, a Sales manager can have countries.'],
    ['Send the login', 'Tap <b>Copy all for sending</b> and paste it into Messenger, Viber or email. The password is shown only once.'],
    ['Choose what they can see', 'Tap <b>Access</b> on their row and switch pages on or off.'],
    ['Later', '<b>New password</b> makes a new temporary password. <b>Turn off</b> blocks sign-in. <b>Delete</b> removes the account (their students and invoices stay).']] },
  { id: 'account', t: 'Your account and the look', sub: 'Everyone', ok: true, ic: 'users', steps: [
    ['Password and username', 'Tap your name at the top right → <b>Change my password</b> or <b>Change my username</b>.'],
    ['Light or dark', 'Use the buttons at the top: ◐ follows your phone or computer, ☀ light, ☾ dark.'],
    ['On your phone', 'The menu is behind ☰ at the top left. The most used pages are in the bar at the bottom.'],
    ['Help', 'Tap Mabi at the bottom right, or email ' + esc(B.support || 'BECI') + '.']] },
].filter(x => x.ok);
/* What's new: versions, newest first. k = new | better | rule | fix */
const RELEASES = [
  { v: '1.8', d: '2026-12-19', t: 'Mabi chat window' },
  { v: '1.7', d: '2026-12-18', t: 'Your language' },
  { v: '1.6', d: '2026-12-18', t: 'Comprehensive room view' },
  { v: '1.5', d: '2026-12-18', t: 'Study plans over more campuses' },
  { v: '1.4', d: '2026-12-18', t: 'Campus rules' },
  { v: '1.3', d: '2026-12-17', t: 'Profile, security and logs' },
  { v: '1.2', d: '2026-12-17', t: 'New name and new look' },
  { v: '1.1', d: '2026-12-17', t: 'More roles and access' },
  { v: '1.0', d: '2026-12-16', t: 'First test version' },
];
const APP_VER = RELEASES[0].v;
const NEWS = () => [
  { v: '1.8', k: 'new', t: 'Mabi chat window, in your language', p: 'Mabi now opens as a chat window at the bottom of the screen, so you can keep working while you ask. He answers in your language too – you can ask in 한국어, 日本語, 中文, Tiếng Việt or Монгол.', ok: true },
  { v: '1.7', k: 'new', t: 'The system in your language', p: 'The language is chosen for you from the country of your agency (Korea → 한국어, Japan → 日本語, Taiwan → 繁體中文, China → 简体中文, Vietnam → Tiếng Việt, Mongolia → Монгол). To change it, tap 🌐 at the top. Names, agencies, courses and rooms stay as written.', ok: true },
  { v: '1.6', k: 'better', t: 'Cleaner and faster', p: 'Shorter page titles and descriptions, no repeated buttons on the Dashboard, “Arriving soon” instead of a second list, every registration gets its number (C-2026-…) at once, and Approvals opens in one step.', ok: ROLE !== 'student' },
  { v: '1.6', k: 'new', t: 'Mabi can answer questions', p: 'Tap Mabi at the bottom right. He greets you with what needs you today, shows questions for your account, opens pages for you (“open invoices”), and answers: free beds on a date, prices and totals (e.g. “8 weeks at Sparta”), what is waiting for approval, who is arriving, unpaid invoices, or “how do I …”. Answers come from the live system.', ok: ROLE !== 'student' },
  { v: '1.6', k: 'new', t: 'Smart Mabi (optional)', p: 'Rooms & Prices › Smart Mabi: add a free Groq key or a Claude key, and Mabi answers any other question too – only from the system’s data, with daily limits.', ok: ROLE === 'super' },
  { v: '1.6', k: 'new', t: 'Role access', p: 'Users & Roles › Role access: switch a page on or off for every account of a role at once – for example Registration for all Campus Directors.', ok: ROLE === 'super' },
  { v: '1.6', k: 'new', t: 'Quotations over more campuses', p: 'In Quotation, tap “Add another campus after this” – like in Registration. The PDF and email show every part with the registration fee once, and “Register” takes all campuses along.', ok: has('quote') },
  { v: '1.6', k: 'new', t: 'All prices on one page', p: 'Rooms & Prices › Prices: registration fee, every course and every room of each campus. Type a price and it saves by itself.', ok: (['sales', 'director', 'marketing', 'super'].includes(ROLE) || EXEC()) && has('setup') },
  { v: '1.6', k: 'new', t: 'Comprehensive view of all rooms', p: 'Room Check › Comprehensive view: every room of a campus, week by week, with each student\'s name, nationality, gender and weeks – like the room sheet. Search, move a student, or download for Excel.', ok: ROLE !== 'agent' && ROLE !== 'student' },
  { v: '1.6', k: 'new', t: 'Set up rooms yourself', p: 'Tap “Edit rooms” on a room type in the comprehensive view: change its name and beds, type the room numbers, mark rooms ♂ / ♀, and add or remove rooms. New room types are under ⋯ More. Directors do this for their own campus.', ok: ['super', 'sales', 'director', 'marketing'].includes(ROLE) },
  { v: '1.6', k: 'better', t: 'Simpler comprehensive view', p: 'One ⋯ More button (download, weeks, new room type). Tap a room type chip to see only those rooms. Tap the dates to go back to this week.', ok: ROLE !== 'agent' && ROLE !== 'student' },
  { v: '1.6', k: 'new', t: 'Room list from the room sheet', p: 'In the comprehensive view, tap “See and apply” to use the real room numbers, room types and male / female floors of all three campuses from the room sheet.', ok: ROLE === 'super' },
  { v: '1.6', k: 'fix', t: 'Notification ✕ only closes', p: 'Tapping ✕ on a notification closes it. Tap the message itself to open the page.', ok: true },
  { v: '1.6', k: 'better', t: 'No meal plan to choose', p: 'Registration no longer asks for a meal plan.', ok: has('register') },
  { v: '1.6', k: 'rule', t: 'Male and female rooms', p: 'Set each room to ♂ male, ♀ female or anyone (like the floors in the room sheet). Students only go to rooms of their gender, and a shared room never has male and female students at the same time.', ok: ROLE !== 'student' },
  { v: '1.6', k: 'better', t: 'Smarter room placing', p: 'Students who have not arrived yet are arranged into the best rooms by themselves, so the nationality rule is kept without extra work. Students already staying, and anyone you moved by hand, keep their room.', ok: ROLE !== 'agent' && ROLE !== 'student' },
  { v: '1.5', k: 'new', t: 'Study plans over more campuses', p: 'For example 4 weeks EOP → 4 weeks Sparta → 4 weeks City. In Registration, tap “Add another campus after this”. Dates follow on by themselves; one approval and one invoice for the whole plan.', ok: has('register') || has('approvals') },
  { v: '1.5', k: 'rule', t: 'Only agents and sales managers register students', p: 'Other accounts still see Room Check, quotations and approvals.', ok: ROLE !== 'student' },
  { v: '1.4', k: 'rule', t: 'One nationality per room (EOP and Sparta)', p: 'Two students of the same nationality never share a room. If no room fits, the form tells you and suggests the first start date that works.', ok: has('register') || has('approvals') || ROLE === 'super' },
  { v: '1.4', k: 'rule', t: 'Sparta Campus: ages 18–39', p: 'The age is counted from the birthday on the start date. Sparta is blocked under 18 and over 39.', ok: has('register') || has('approvals') },
  { v: '1.3', k: 'new', t: 'Logs', p: 'Who did what, when, from which IP and device – with search, filters and CSV download. Only you can see it.', ok: ROLE === 'super' },
  { v: '1.3', k: 'new', t: 'Remember me and automatic sign-out', p: 'Stay signed in for 30 days on your own device. Otherwise you are signed out after 30 minutes without activity, with a warning first.', ok: true },
  { v: '1.3', k: 'new', t: 'My profile', p: 'Photo, name, email, username, password and security on one page. Tap your photo at the top right.', ok: true },
  { v: '1.2', k: 'new', t: 'New name: BECI Integrated System', p: 'One system for agencies, BECI staff and students.', ok: true },
  { v: '1.2', k: 'better', t: 'Campus colours', p: 'EOP green, Sparta maroon and City navy everywhere.', ok: true },
  { v: '1.2', k: 'new', t: 'Light and dark mode', p: 'Choose ◐ auto, ☀ light or ☾ dark at the top.', ok: true },
  { v: '1.2', k: 'better', t: 'Cleaner pages', p: 'Simple titles, smoother tabs and small animations when you tap.', ok: true },
  { v: '1.2', k: 'new', t: 'Quotation as PDF or email', p: 'Save a quotation as PDF or send it by email with one tap.', ok: has('quote') },
  { v: '1.1', k: 'new', t: 'Set prices in Rooms & Prices', p: ROLE === 'director' ? 'Course prices and ' + (ME.campus || 'your') + ' Campus room prices.' : 'Room and course prices and the registration fee.', ok: (['sales', 'director', 'marketing'].includes(ROLE) || EXEC()) && has('setup') },
  { v: '1.1', k: 'better', t: 'Your countries first', p: 'Students, Agencies and Approvals open with ' + MYC().join(', ') + ' first.', ok: MYC().length > 0 },
  { v: '1.1', k: 'new', t: 'Approvals for Marketing', p: 'Approve or reject registrations and new agencies.', ok: ROLE === 'marketing' && has('approvals') },
  { v: '1.1', k: 'new', t: 'You see every campus', p: 'Students, agencies, rooms and invoices of all campuses. You act for ' + (ME.campus || 'your') + ' Campus.', ok: ROLE === 'director' },
  { v: '1.1', k: 'new', t: 'President and Vice President accounts', p: 'Add them in Users & Roles. They see every campus and can approve, hold rooms, mark invoices paid and set prices.', ok: ROLE === 'super' },
  { v: '1.1', k: 'new', t: 'Your leader account', p: 'Every campus: students, agencies, rooms, quotations and invoices. Approve, hold rooms, mark invoices paid and set prices.', ok: EXEC() },
  { v: '1.1', k: 'new', t: 'Campus Director and Marketing Manager roles', p: 'Add them in Users & Roles. Sales managers can also have countries.', ok: ROLE === 'super' },
  { v: '1.1', k: 'new', t: 'Choose what each account sees', p: 'Tap Access on any account and switch pages on or off.', ok: ROLE === 'super' },
  { v: '1.1', k: 'new', t: 'Copy and send logins fast', p: 'After you add an account, tap Copy all. You can also delete accounts.', ok: ROLE === 'super' },
  { v: '1.0', k: 'new', t: 'Hold rooms for 24 hours', p: 'Keep beds for one day while the agency decides. They free themselves after 24 hours.', ok: ACTS() && has('rooms') },
  { v: '1.0', k: 'new', t: 'Sign in with a username', p: 'No email needed. Change your username in My profile.', ok: true },
].filter(x => x.ok);
let G_TAB = 'tut', G_SEL = null, G_Q = '';
const PAGE_DESC = { logs: 'Who did what, when, IP and device', home: 'Your numbers, to-dos and calendar', approvals: 'Approve registrations and agencies', students: 'Every student and their status', invoices: 'Invoices, payments and PDFs', agencies: 'Partner agencies', rooms: 'Open beds and 24-hour holds', quote: 'Prices, PDF and email quotes', register: 'Register a new student', setup: 'Rooms, courses and prices', users: 'Accounts and what they see', guide: 'Help and what is new' };
SCREENS.guide = async () => {
  const q = navQ(); if (q === 'access' || q === 'new' || q === 'tut') G_TAB = q;
  try { localStorage.setItem('bp_wn', WN_VER); } catch (e) {} $('.snav a[data-n=guide] .cnt')?.setAttribute('hidden', '');
  const T = TUTS(), N = NEWS(), { can, cant } = canList();
  if (!T.find(x => x.id === G_SEL)) G_SEL = T[0]?.id;
  paint(head('Guide', 'How to use the system, what is new, and what your account can do.') + `
    <div class="tool"><div class="seg" id="gtab">${[['tut', '📘 Tutorials'], ['new', '✨ What\'s new'], ['access', '🔑 My access']].map(([k, t]) => `<button type="button" data-v="${k}" aria-pressed="${G_TAB === k}">${t}${k === 'new' ? `<em>${N.length}</em>` : ''}</button>`).join('')}</div></div>
    <div id="gout"></div>`);
  const strip = h => h.replace(/<[^>]+>/g, '');
  const panel = () => { const x = T.find(t => t.id === G_SEL); if (!x) return '<p class="empty">Choose a topic.</p>';
    return `<div class="gph"><span class="gti big">${ic(x.ic, '')}</span><div><h2>${esc(x.t)}</h2><p class="note">${esc(x.sub)} · ${x.steps.length} steps · about ${Math.max(1, Math.round(x.steps.length / 2))} min</p></div>
      ${x.go && has(x.go) ? `<button class="b p" type="button" data-show="${x.id}">Show me ›</button>` : ''}</div>
      <ol class="gsteps">${x.steps.map(([h, b], i) => `<li style="animation-delay:${i * 60}ms"><b>${esc(h)}</b><p>${b}</p></li>`).join('')}</ol>
      ${(() => { const i = T.indexOf(x), nx = T[i + 1]; return nx ? `<button class="gnext" type="button" data-sel="${nx.id}"><small>Next topic</small><b>${esc(nx.t)} ›</b></button>` : ''; })()}`; };
  const list = () => { const qq = G_Q.trim().toLowerCase(); const L = T.filter(x => !qq || (x.t + ' ' + x.sub + ' ' + x.steps.map(s => s[0] + ' ' + strip(s[1])).join(' ')).toLowerCase().includes(qq));
    return L.length ? L.map(x => `<button type="button" class="gitem" data-sel="${x.id}" aria-pressed="${x.id === G_SEL}"><span class="gti">${ic(x.ic, '')}</span><span><b>${esc(x.t)}</b><small>${esc(x.sub)} · ${x.steps.length} steps</small></span><i aria-hidden="true">›</i></button>`).join('') : '<p class="empty">No topic matches.</p>'; };
  const draw = () => {
    if (G_TAB === 'tut') {
      $('#gout').innerHTML = `<div class="gwrap"><aside class="gside"><label class="search">${ic('search', '')}<input type="search" id="gq" placeholder="Search the guide…" value="${esc(G_Q)}"></label><div class="glist" id="glist">${list()}</div></aside>
        <section class="card gpanel" id="gpanel">${panel()}</section></div>`;
      $('#gq').addEventListener('input', () => { G_Q = $('#gq').value; $('#glist').innerHTML = list(); });
    }
    if (G_TAB === 'new') {
      const KIND = { new: ['New', 'kn'], better: ['Better', 'kb'], rule: ['Rule', 'kr'], fix: ['Fixed', 'kf'] };
      const rel = RELEASES.map(r => ({ ...r, items: N.filter(n => n.v === r.v) })).filter(r => r.items.length);
      const fdl = d => new Date(d + 'T00:00').toLocaleDateString('en-US', { month: 'short', day: 'numeric', year: 'numeric' });
      $('#gout').innerHTML = rel.length ? `<div class="wn">${rel.map((r, k) => `<section class="wnv${k === 0 ? ' open latest' : ''}">
        <button type="button" class="wnh" aria-expanded="${k === 0}"><span class="wnver">v${esc(r.v)}</span><span class="wnt"><b>${esc(r.t)}</b><small>${fdl(r.d)} · ${r.items.length} change${r.items.length === 1 ? '' : 's'}</small></span>${k === 0 ? '<span class="st ok">Latest</span>' : ''}<span class="wnc" aria-hidden="true">⌄</span></button>
        <div class="wnb"><ul>${r.items.map(n => `<li><span class="wnk ${KIND[n.k][1]}">${KIND[n.k][0]}</span><div><b>${esc(n.t)}</b><p>${esc(n.p)}</p></div></li>`).join('')}</ul></div></section>`).join('')}</div>` : '<p class="empty">Nothing new for your account.</p>';
      $$('.wnh', $('#gout')).forEach(h => h.onclick = () => { const sct = h.parentNode, o = !sct.classList.contains('open'); sct.classList.toggle('open', o); h.setAttribute('aria-expanded', o); });
    }
    if (G_TAB === 'access') $('#gout').innerHTML = `<section class="card gme"><div class="gmeh">${avHtml(ME, 'av gav')}<div><small>Signed in as</small><h2>${esc(ME.name)}</h2><span class="st ok">${esc($('#accRole').textContent)}</span></div></div></section>
      <h3 class="gh">Your pages</h3><div class="gpg">${MENU[ROLE].map((k, i) => `<a href="#${k}" class="gpc card" style="animation-delay:${i * 35}ms"><span class="gti">${ic(k === 'register' ? 'plus' : k, '')}</span><b>${esc(NAMES[k])}</b><small>${esc(PAGE_DESC[k] || '')}</small></a>`).join('')}</div>
      <div class="gcan"><section class="card"><h3>✅ You can</h3><ul class="can">${can.map(t => `<li>${esc(t)}</li>`).join('')}</ul></section>
      ${cant.length ? `<section class="card"><h3>🚫 Not with this account</h3><ul class="can cant">${cant.map(t => `<li>${esc(t)}</li>`).join('')}</ul></section>` : ''}</div>
      <p class="note" style="margin-top:14px">Need another page? Ask the Super Admin${ROLE === 'super' ? ' (that is you – use Access in Users & Roles)' : ''}. Help: ${esc(B.support || '')}</p>`;
  };
  $('#gtab').onclick = e => { const b = e.target.closest('button'); if (!b) return; G_TAB = b.dataset.v; $$('#gtab button').forEach(x => x.setAttribute('aria-pressed', x === b)); draw(); };
  $('#gout').onclick = e => {
    const sl = e.target.closest('[data-sel]');
    if (sl) { G_SEL = sl.dataset.sel; $$('#glist .gitem').forEach(x => x.setAttribute('aria-pressed', x.dataset.sel === G_SEL)); const P = $('#gpanel'); P.innerHTML = panel(); P.classList.remove('swap'); void P.offsetWidth; P.classList.add('swap');
      if (innerWidth < 900 || P.getBoundingClientRect().top < 64) P.scrollIntoView({ behavior: 'smooth', block: 'start' }); return; }
    const b = e.target.closest('[data-show]'); if (!b) return; const t = T.find(x => x.id === b.dataset.show); if (!t) return;
    if (t.id === 'rooms-add') SET_TAB = 'rooms'; if (t.id === 'prices') SET_TAB = 'prices';
    navTo(t.go); if (t.spot) spotlight(t.spot, t.t); };
  draw();
};
/* "Show me": wait for the page, scroll to the thing and pulse it */
function spotlight(sel, title) {
  let n = 0; const tick = () => { const el = [...document.querySelectorAll(sel)].find(x => x.offsetParent); if (!el) { if (++n < 25) return setTimeout(tick, 120); return; }
    el.scrollIntoView({ behavior: 'smooth', block: 'center' }); el.classList.remove('spot'); void el.offsetWidth; el.classList.add('spot'); setTimeout(() => el.classList.remove('spot'), 4200);
    notify('Here it is 👇', title, 'info'); };
  setTimeout(tick, 300);
}

/* ---------- global clicks ---------- */
document.addEventListener('click', e => {
  const g = e.target.closest('[data-go]');
  if (g) { const v = g.dataset.go; closeAcc(); if (v === 'pw') return pwSheet(false); if (v === 'un') return unSheet(); if (v === 'photo') return photoSheet(); if (v === 'help') return helpSheet(); return go(v); }
});
const acc = $('#accBtn'), accM = $('#accM');
const closeAcc = () => { accM.hidden = true; acc.setAttribute('aria-expanded', 'false'); };
acc.addEventListener('click', e => { e.stopPropagation(); const o = accM.hidden; accM.hidden = !o; acc.setAttribute('aria-expanded', String(o)); });
document.addEventListener('click', e => { if (!accM.hidden && !e.target.closest('.acc')) closeAcc(); });
document.addEventListener('keydown', e => { if (e.key === 'Escape') closeAcc(); });
$('#outBtn').addEventListener('click', async () => { try { await api('logout'); } catch (e) {} location.href = './'; });
$('#mbFab').addEventListener('click', () => helpSheet(true));
const bellB = $('#bellBtn'), bellP = $('#bellP');
const closeBell = () => { bellP.hidden = true; bellB.setAttribute('aria-expanded', 'false'); };
bellB.addEventListener('click', e => { e.stopPropagation(); const o = bellP.hidden; bellP.hidden = !o; bellB.setAttribute('aria-expanded', String(o)); if (o) refreshCounts(); });
document.addEventListener('click', e => { if (!bellP.hidden && (!e.target.closest('.bellw') || e.target.closest('.todo'))) closeBell(); });
document.addEventListener('bp:nav', closeBell);

start();
})();

/* ---------- click animations: ripple, sliding tab pill, number bump ---------- */
(() => {
  const SEL = '.b,.seg button,.snav a,.tabbar button,.chipb,.cpy,.qa,.ib,.accb,.stp button';
  document.addEventListener('pointerdown', e => {
    return; /* Apple-style press (CSS :active) is used instead of ripples */
    const t = e.target.closest(SEL); if (!t || matchMedia('(prefers-reduced-motion:reduce)').matches) return;
    const r = t.getBoundingClientRect(), s = Math.max(r.width, r.height) * 2.2, i = document.createElement('span');
    i.className = 'rip'; i.style.cssText = `width:${s}px;height:${s}px;left:${e.clientX - r.left - s / 2}px;top:${e.clientY - r.top - s / 2}px`;
    t.appendChild(i); setTimeout(() => i.remove(), 650);
  }, { passive: true });
  const place = seg => {
    const on = seg.querySelector('button[aria-pressed=true]'); let p = seg.querySelector(':scope>.pill');
    if (!on) { if (p) p.style.opacity = 0; return; }
    if (!p) { p = document.createElement('i'); p.className = 'pill'; seg.prepend(p); p.style.transition = 'none'; }
    p.style.opacity = 1; p.style.width = on.offsetWidth + 'px'; p.style.height = on.offsetHeight + 'px';
    p.style.transform = `translate(${on.offsetLeft}px,${on.offsetTop}px)`; seg.classList.add('ready');
    requestAnimationFrame(() => requestAnimationFrame(() => { p.style.transition = ''; }));
  };
  const all = () => document.querySelectorAll('.seg').forEach(place);
  // when a tab is clicked, slide the pill before the page redraws
  document.addEventListener('click', e => {
    const st = e.target.closest('.stp button'); if (st) { const v = st.parentElement.querySelector('input'); if (v) setTimeout(() => { v.classList.remove('bump'); void v.offsetWidth; v.classList.add('bump'); }, 0); }
    const b = e.target.closest('.seg button'); if (!b) return;
    const seg = b.parentElement, p = seg.querySelector(':scope>.pill');
    if (p) { p.style.width = b.offsetWidth + 'px'; p.style.transform = `translate(${b.offsetLeft}px,${b.offsetTop}px)`; }
  }, true);
  new MutationObserver(ms => {
    let go = false;
    for (const m of ms) {
      if (m.type === 'attributes' && m.target.matches('.seg button')) go = true;
      else if (m.type === 'childList' && [...m.addedNodes].some(n => n.nodeType === 1 && (n.matches('.seg') || n.querySelector('.seg')))) go = true;
      if (m.type === 'childList' && m.target.closest && m.target.closest('.stp')) { const v = m.target.closest('.stp').querySelector('output,input,b'); if (v) { v.classList.remove('bump'); void v.offsetWidth; v.classList.add('bump'); } }
    }
    if (go) requestAnimationFrame(all);
  }).observe(document.body, { subtree: true, childList: true, attributes: true, attributeFilter: ['aria-pressed'] });
  addEventListener('resize', () => requestAnimationFrame(all));
  document.fonts && document.fonts.ready.then(all);
})();
