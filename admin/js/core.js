// Painel core: state, DOM helper, API client, save queue, toasts, dialogs and formatting.
// No build step, no dependencies — plain ES modules.

export const boot = JSON.parse(document.getElementById('boot')?.textContent || '{}');
export const API = '/admin/api.php';

export const state = {
  user: boot.user || null,
  name: boot.name || '',
  other: boot.other || null,
  csrf: boot.csrf || '',
  portfolio: boot.portfolio || null,
  meta: boot.meta || null,
  maxUploadMb: boot.maxUploadMb || 60,
  imaging: boot.imaging || '',
  counts: { newLeads: 0, todo: 0, urgent: 0 },
};

// ---------- events between modules ----------
const bus = new EventTarget();
export const emit = (type, detail) => bus.dispatchEvent(new CustomEvent(type, { detail }));
export const on = (type, fn) => {
  const handler = (e) => fn(e.detail);
  bus.addEventListener(type, handler);
  return () => bus.removeEventListener(type, handler);
};

export function adopt(data) {
  if (data.csrf) state.csrf = data.csrf;
  if (data.portfolio) { state.portfolio = data.portfolio; emit('portfolio'); }
  if (data.meta) state.meta = data.meta;
  for (const k of ['user', 'name', 'other', 'maxUploadMb', 'imaging']) if (data[k] !== undefined) state[k] = data[k];
}

// ---------- DOM ----------
const PROPS = new Set(['value', 'checked', 'indeterminate']);
export function h(tag, attrs = {}, ...children) {
  const el = document.createElement(tag);
  // A photo whose file is gone shows its frame's placeholder instead of the browser's broken-image icon.
  if (tag === 'img') el.addEventListener('error', () => el.classList.add('is-broken'), { once: true });
  const later = [];
  for (const [k, v] of Object.entries(attrs || {})) {
    if (v === false || v == null) continue;
    if (k.startsWith('on') && typeof v === 'function') el.addEventListener(k.slice(2), v);
    else if (k === 'class') el.className = v;
    else if (k === 'style') for (const [p, val] of Object.entries(v)) { if (val != null) el.style.setProperty(p, val); }
    else if (k === 'html') el.innerHTML = v;
    else if (PROPS.has(k)) later.push([k, v]);
    else el.setAttribute(k, v === true ? '' : v);
  }
  for (const c of children.flat(Infinity)) if (c != null && c !== false) el.append(c.nodeType ? c : String(c));
  for (const [k, v] of later) el[k] = v;
  return el;
}

const ICONS = {
  home: 'M3 10.5 12 3l9 7.5V20a1 1 0 0 1-1 1h-5v-6h-6v6H4a1 1 0 0 1-1-1z',
  inbox: 'M3 13h5l1.5 3h5l1.5-3h5M5.5 5h13l2.5 8v6a1 1 0 0 1-1 1H4a1 1 0 0 1-1-1v-6z',
  users: 'M15.5 20v-1.5a3.5 3.5 0 0 0-3.5-3.5H7a3.5 3.5 0 0 0-3.5 3.5V20M9.5 11a3.5 3.5 0 1 0 0-7 3.5 3.5 0 0 0 0 7M20.5 20v-1.5a3.5 3.5 0 0 0-2.6-3.4M15 4.2a3.5 3.5 0 0 1 0 6.6',
  doc: 'M14 3H7a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h10a2 2 0 0 0 2-2V8zM14 3v5h5M9 13h6M9 17h4',
  images: 'M7 3h12a2 2 0 0 1 2 2v12M3 9a2 2 0 0 1 2-2h10a2 2 0 0 1 2 2v10a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2zM3 18l4-4 3 3 2-2 5 5',
  photo: 'M4 8a2 2 0 0 1 2-2h2l1.5-2h5L16 6h2a2 2 0 0 1 2 2v10a2 2 0 0 1-2 2H6a2 2 0 0 1-2-2zM12 16.5a3.5 3.5 0 1 0 0-7 3.5 3.5 0 0 0 0 7',
  book: 'M5 4h11a3 3 0 0 1 3 3v13H8a3 3 0 0 1-3-3zM5 17a3 3 0 0 1 3-3h11M9 8h6',
  type: 'M5 7V4h14v3M12 4v16M9 20h6',
  layout: 'M4 4h16v6H4zM4 14h7v6H4zM15 14h5v6h-5z',
  quote: 'M6 7h4v4c0 3-1.4 5-4 6M14 7h4v4c0 3-1.4 5-4 6',
  tag: 'M3 12V4a1 1 0 0 1 1-1h8l9 9-9 9zM7.5 7.5h.01',
  chart: 'M4 20V4M4 20h16M8.5 16v-5M13 16V8M17.5 16v-3',
  clock: 'M12 21a9 9 0 1 0 0-18 9 9 0 0 0 0 18M12 7v5l3 2',
  sliders: 'M4 7h9M17 7h3M4 17h3M11 17h9M15 5v4M9 15v4',
  search: 'M11 18a7 7 0 1 0 0-14 7 7 0 0 0 0 14M20 20l-4-4',
  plus: 'M12 5v14M5 12h14',
  x: 'M6 6l12 12M18 6 6 18',
  chevR: 'M9 6l6 6-6 6', chevL: 'M15 6l-6 6 6 6', chevD: 'M6 9l6 6 6-6',
  ext: 'M8 16 16 8M9 8h7v7',
  mail: 'M4 6h16v12H4zM4 7l8 6 8-6',
  chat: 'M20 12a8 8 0 0 1-11.6 7.1L4 20l1-4.2A8 8 0 1 1 20 12',
  phone: 'M5 4h3l2 5-2.5 1.5a11 11 0 0 0 6 6L15 14l5 2v3a1 1 0 0 1-1 1A16 16 0 0 1 4 5a1 1 0 0 1 1-1',
  check: 'M5 12.5l4.5 4.5L19 7',
  trash: 'M4 7h16M10 11v6M14 11v6M6 7l1 13h10l1-13M9 7V4h6v3',
  eye: 'M2 12s3.5-7 10-7 10 7 10 7-3.5 7-10 7S2 12 2 12M12 15a3 3 0 1 0 0-6 3 3 0 0 0 0 6',
  eyeOff: 'M3 3l18 18M10.6 5.1A10 10 0 0 1 12 5c6.5 0 10 7 10 7a17 17 0 0 1-3.2 4.2M6.6 6.6A17 17 0 0 0 2 12s3.5 7 10 7a9.7 9.7 0 0 0 5.4-1.6M9.9 9.9a3 3 0 0 0 4.2 4.2',
  up: 'M12 19V5M6 11l6-6 6 6', down: 'M12 5v14M6 13l6 6 6-6',
  grip: 'M9 6h.01M15 6h.01M9 12h.01M15 12h.01M9 18h.01M15 18h.01',
  download: 'M12 4v11M7 10l5 5 5-5M5 20h14',
  upload: 'M12 16V5M7 10l5-5 5 5M5 20h14',
  star: 'M12 3.5l2.6 5.3 5.9.9-4.3 4.1 1 5.8-5.2-2.7-5.2 2.7 1-5.8L3.5 9.7l5.9-.9z',
  heart: 'M12 20.6s-7.6-4.6-9.4-9.3C1.4 8 3.4 4.6 6.9 4.4c2-.1 3.6 1 5.1 3 1.5-2 3.1-3.1 5.1-3 3.5.2 5.5 3.6 4.3 6.9-1.8 4.7-9.4 9.3-9.4 9.3z',
  copy: 'M9 9h10v11H9zM5 15V4h10',
  link: 'M10 14a4 4 0 0 0 5.7 0l3-3a4 4 0 0 0-5.7-5.7l-1 1M14 10a4 4 0 0 0-5.7 0l-3 3a4 4 0 0 0 5.7 5.7l1-1',
  moon: 'M20 14.5A8 8 0 0 1 9.5 4 8 8 0 1 0 20 14.5',
  sun: 'M12 16a4 4 0 1 0 0-8 4 4 0 0 0 0 8M12 2v2M12 20v2M4.9 4.9l1.4 1.4M17.7 17.7l1.4 1.4M2 12h2M20 12h2M4.9 19.1l1.4-1.4M17.7 6.3l1.4-1.4',
  more: 'M5 12h.01M12 12h.01M19 12h.01',
  logout: 'M15 4h4v16h-4M10 8l-4 4 4 4M6 12h10',
  key: 'M8 20a4 4 0 1 0 0-8 4 4 0 0 0 0 8M10.8 13.2 20 4M16 8l2.5 2.5M18.5 5.5l2 2',
  refresh: 'M20 11a8 8 0 0 0-14.9-3M4 13a8 8 0 0 0 14.9 3M5 3v5h5M19 21v-5h-5',
  calendar: 'M5 5h14v15H5zM5 10h14M9 3v4M15 3v4',
  alert: 'M12 4 2.5 20h19zM12 10v4M12 17h.01',
  pencil: 'M4 20h4L19 9l-4-4L4 16zM13.5 6.5l4 4',
  send: 'M4 12 20 4l-6 16-3-7z',
  board: 'M4 4h4v16H4zM10 4h4v10h-4zM16 4h4v6h-4z',
  list: 'M9 6h11M9 12h11M9 18h11M4.5 6h.01M4.5 12h.01M4.5 18h.01',
  image: 'M4 5h16v14H4zM4 16l5-5 4 4 2-2 5 5M15 9.5h.01',
  globe: 'M12 21a9 9 0 1 0 0-18 9 9 0 0 0 0 18M3 12h18M12 3a14 14 0 0 1 0 18M12 3a14 14 0 0 0 0 18',
  lock: 'M6 11h12v9H6zM8.5 11V8a3.5 3.5 0 0 1 7 0v3',
  note: 'M5 4h14v12l-4 4H5zM15 20v-4h4M9 9h6M9 13h4',
  euro: 'M17 6.5A6.5 6.5 0 1 0 17 17.5M4 10h9M4 14h9',
  keyboard: 'M3 6h18v12H3zM7 10h.01M11 10h.01M15 10h.01M7 14h10',
};
const DOTS = new Set(['grip', 'more']);
export function icon(name, cls = '') {
  const svg = document.createElementNS('http://www.w3.org/2000/svg', 'svg');
  svg.setAttribute('viewBox', '0 0 24 24');
  svg.setAttribute('class', `ic ${cls}`.trim());
  svg.setAttribute('aria-hidden', 'true');
  svg.setAttribute('focusable', 'false');
  const path = document.createElementNS('http://www.w3.org/2000/svg', 'path');
  path.setAttribute('d', ICONS[name] || ICONS.more);
  if (DOTS.has(name)) path.setAttribute('stroke-width', '3');
  svg.append(path);
  return svg;
}

export const imgSrc = (path) => !path ? '/assets/favicon.svg' : /^(https?:|blob:|\/)/.test(path) ? path : '/' + path;
export const sleep = (ms) => new Promise((r) => setTimeout(r, ms));
export const debounce = (fn, ms = 300) => { let t; return (...a) => { clearTimeout(t); t = setTimeout(() => fn(...a), ms); }; };
export const strip = (s) => String(s || '').toLowerCase().normalize('NFD').replace(/[̀-ͯ]/g, '');
export const slugify = (t) => strip(t).replace(/[^a-z0-9]+/g, '-').replace(/^-+|-+$/g, '').slice(0, 60);
export const plural = (n, one, many) => `${n} ${n === 1 ? one : many}`;

// ---------- API ----------
export class ApiError extends Error {
  constructor(status, data) { super(data?.error || (status === 0 ? 'Sem ligação à internet.' : 'Não foi possível concluir.')); this.status = status; this.data = data || {}; }
}

async function post(action, body) {
  let res;
  try {
    res = await fetch(`${API}?a=${encodeURIComponent(action)}`, {
      method: 'POST', credentials: 'same-origin',
      headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': state.csrf },
      body: JSON.stringify(body || {}),
    });
  } catch { throw new ApiError(0, { error: 'Sem ligação à internet.' }); }
  let data = {};
  try { data = await res.json(); } catch { /* not JSON */ }
  if (!res.ok) throw new ApiError(res.status, data);
  return data;
}

/** POST an action. Renews the CSRF token once if the session was renewed elsewhere; a 401 signs out. */
export async function api(action, body = {}) {
  try {
    return await post(action, body);
  } catch (e) {
    if (e.status === 403 && action !== 'me') {
      try { const me = await post('me', {}); adopt(me); return await post(action, body); }
      catch (e2) { if (e2.status === 401) emit('signedout'); throw e2; }
    }
    if (e.status === 401 && !['login', 'invite_check', 'invite_accept'].includes(action)) emit('signedout');
    throw e;
  }
}

/** Multipart upload with progress (XHR). */
export function sendFile(action, fields, file, onProgress) {
  return new Promise((resolve, reject) => {
    const form = new FormData();
    for (const [k, v] of Object.entries(fields || {})) form.set(k, v);
    form.set('file', file, file.name || 'foto.jpg');
    const xhr = new XMLHttpRequest();
    xhr.open('POST', `${API}?a=${encodeURIComponent(action)}`);
    xhr.setRequestHeader('X-CSRF-Token', state.csrf);
    xhr.responseType = 'json';
    if (onProgress) xhr.upload.onprogress = (e) => e.lengthComputable && onProgress(e.loaded / e.total);
    xhr.onload = () => (xhr.status >= 200 && xhr.status < 300) ? resolve(xhr.response || {}) : reject(new ApiError(xhr.status, xhr.response));
    xhr.onerror = () => reject(new ApiError(0, { error: 'Sem ligação à internet.' }));
    xhr.ontimeout = xhr.onerror;
    xhr.timeout = 0; // big originals on slow mobile data can take minutes
    xhr.send(form);
  });
}

// ---------- toasts ----------
let toastEl, toastTimer;
export function toast(text, { tone = 'ok', action = null, ms = 2600 } = {}) {
  if (!toastEl) { toastEl = h('div', { class: 'toast', role: 'status', 'aria-live': 'polite', hidden: true }); document.body.append(toastEl); }
  const open = document.querySelectorAll('dialog[open]');
  const host = open[open.length - 1] || document.body; // modal dialogs sit in the top layer: the toast must be inside
  if (toastEl.parentNode !== host) host.append(toastEl);
  clearTimeout(toastTimer);
  toastEl.className = `toast is-${tone}`;
  toastEl.replaceChildren(h('span', {}, text));
  if (action) toastEl.append(h('button', { type: 'button', onclick: () => { toastEl.hidden = true; action.run(); } }, action.label));
  toastEl.hidden = false;
  if (ms) toastTimer = setTimeout(() => { toastEl.hidden = true; }, ms);
}
export const fail = (e, fallback = 'Não foi possível guardar.') => toast(e?.status === 0 ? 'Sem ligação à internet. Tenta de novo.' : (e?.data?.error || e?.message || fallback), { tone: 'err', ms: 4500 });

// ---------- save queue (portfolio changes): one request at a time, retried when offline ----------
const queue = [];
const afterQueue = [];
let running = false;
export const queueBusy = () => running || queue.length > 0;
export function afterRun(fn) { if (!running && !queue.length) fn(); else afterQueue.push(fn); }

export function enqueue(job) {
  queue.push(job);
  run();
}

async function run() {
  if (running) return;
  running = true;
  emit('saving', true);
  let retry = 1000;
  while (queue.length) {
    const job = queue[0];
    if (job.label) toast(job.label(), { ms: 0 });
    try {
      const data = await job.send();
      queue.shift();
      retry = 1000;
      job.done?.(data);
      if (data?.portfolio && !queue.length) adopt({ portfolio: data.portfolio });
    } catch (e) {
      if (e.status === 0) {
        toast('Sem ligação — a tentar de novo', { tone: 'err', ms: 0 });
        await sleep(retry);
        retry = Math.min(retry * 2, 30000);
        continue;
      }
      queue.shift();
      if (e.status === 401) { queue.length = 0; break; }
      job.failed?.(e);
      if (e.data?.portfolio && !queue.length) adopt({ portfolio: e.data.portfolio });
      if (e.status !== 404) fail(e);
    }
  }
  running = false;
  emit('saving', false);
  if (afterQueue.length) { afterQueue.splice(0).forEach((fn) => fn()); return; }
  if (toastEl && !toastEl.hidden && !toastEl.querySelector('button') && !toastEl.classList.contains('is-err')) toast('Guardado', { ms: 1400 });
}

window.addEventListener('beforeunload', (e) => {
  if (queue.length || uploadsBusy() || guardMessage()) { e.preventDefault(); e.returnValue = ''; }
});

// An editor with unsaved changes registers a guard; the router asks before leaving.
let guardFn = null;
export const setGuard = (fn) => { guardFn = fn; };
export const guardMessage = () => { try { return guardFn?.() || ''; } catch { return ''; } };
let uploadCount = 0;
export const uploadsBusy = () => uploadCount > 0;
export const trackUpload = (d) => { uploadCount = Math.max(0, uploadCount + d); };

// ---------- formatting ----------
const MONTHS = ['jan', 'fev', 'mar', 'abr', 'mai', 'jun', 'jul', 'ago', 'set', 'out', 'nov', 'dez'];
const eurFmt = new Intl.NumberFormat('pt-PT', { style: 'currency', currency: 'EUR', maximumFractionDigits: 0 });
const numFmt = new Intl.NumberFormat('pt-PT');
const toDate = (v) => v instanceof Date ? v : new Date(/^\d{4}-\d{2}-\d{2}$/.test(v || '') ? `${v}T12:00:00` : v);
export const fmt = {
  eur: (n) => eurFmt.format(Number(n) || 0),
  num: (n) => numFmt.format(Number(n) || 0),
  day: (v) => { const d = toDate(v); return isNaN(d) ? '' : `${d.getDate()} ${MONTHS[d.getMonth()]}${d.getFullYear() !== new Date().getFullYear() ? ' ' + d.getFullYear() : ''}`; },
  date: (v) => { const d = toDate(v); return isNaN(d) ? '' : d.toLocaleDateString('pt-PT', { day: 'numeric', month: 'long', year: 'numeric' }); },
  time: (v) => { const d = toDate(v); return isNaN(d) ? '' : d.toLocaleTimeString('pt-PT', { hour: '2-digit', minute: '2-digit' }); },
  dateTime: (v) => { const d = toDate(v); return isNaN(d) ? '' : `${fmt.day(d)}, ${fmt.time(d)}`; },
  rel: (v) => {
    const d = toDate(v);
    if (isNaN(d)) return '';
    const s = (Date.now() - d.getTime()) / 1000;
    if (s < 60) return 'agora mesmo';
    if (s < 3600) return `há ${Math.floor(s / 60)} min`;
    const today = new Date(); today.setHours(0, 0, 0, 0);
    if (d >= today) return `há ${Math.floor(s / 3600)} h`;
    const yesterday = new Date(today.getTime() - 86400000);
    if (d >= yesterday) return `ontem, ${fmt.time(d)}`;
    if (s < 6 * 86400) return `há ${Math.ceil((today - d) / 86400000)} dias`;
    return fmt.day(d);
  },
  hours: (hrs) => hrs == null ? '—' : hrs < 1 ? `${Math.max(1, Math.round(hrs * 60))} min` : hrs < 48 ? `${numFmt.format(Math.round(hrs * 10) / 10)} h` : `${numFmt.format(Math.round(hrs / 24 * 10) / 10)} dias`,
  ymd: (d) => `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}-${String(d.getDate()).padStart(2, '0')}`,
  mb: (bytes) => `${Math.max(1, Math.round(bytes / 1048576))} MB`,
};
export const todayYmd = () => fmt.ymd(new Date());
export const addDays = (n, from = new Date()) => fmt.ymd(new Date(from.getTime() + n * 86400000));

// ---------- small pieces of UI ----------
export function pageHead(title, { sub = null, actions = [], back = null } = {}) {
  return h('header', { class: 'page-head' },
    h('div', { class: 'page-title' },
      back ? h('a', { class: 'back-link', href: back.href }, icon('chevL'), back.label) : null,
      h('h1', {}, title),
      sub ? h('p', { class: 'page-sub' }, sub) : null),
    actions.length ? h('div', { class: 'page-actions' }, ...actions) : null);
}

export function btn(label, { kind = 'ghost', ic = null, href = null, onclick = null, type = 'button', disabled = false, attrs = {}, cls = '' } = {}) {
  const content = [ic ? icon(ic) : null, label ? h('span', {}, label) : null];
  if (href) return h('a', { class: `btn btn-${kind} ${cls}`.trim(), href, ...attrs, onclick }, ...content);
  return h('button', { class: `btn btn-${kind} ${cls}`.trim(), type, disabled, onclick, ...attrs }, ...content);
}

export function iconBtn(ic, label, onclick, attrs = {}) {
  const { class: cls = '', ...rest } = attrs;
  return h('button', { type: 'button', class: `icon-btn ${cls}`.trim(), 'aria-label': label, title: label, onclick, ...rest }, icon(ic));
}

export const pill = (text, tone = '') => h('span', { class: `pill ${tone ? 'is-' + tone : ''}`.trim() }, text);

/** A section of a page: a title row (with an optional link or button) and its content. */
export function panel(title, { action = null, cls = '', sub = null, id = null } = {}, ...children) {
  return h('section', { class: `panel ${cls}`.trim(), id, 'aria-label': typeof title === 'string' ? title : null },
    title ? h('div', { class: 'panel-head' }, h('div', {}, h('h2', {}, title), sub ? h('p', { class: 'panel-sub' }, sub) : null), action) : null,
    ...children);
}

/** Tone of each request status (for pills). */
export const LEAD_TONE = { novo: 'urgent', respondido: 'info', proposta: 'warm', marcado: 'good', concluido: 'done', perdido: 'muted', arquivado: 'muted' };
export const PROPOSAL_TONE = { rascunho: 'muted', enviada: 'info', vista: 'warm', aceite: 'good', recusada: 'muted' };
export const GALLERY_TONE = { rascunho: 'muted', publicada: 'good', arquivada: 'muted' };

export function empty(title, text = '', action = null) {
  return h('div', { class: 'empty' }, h('p', { class: 'empty-title' }, title), text ? h('p', {}, text) : null, action);
}

export const loading = (text = 'A carregar…') => h('div', { class: 'loading', role: 'status' }, h('span', { class: 'spinner', 'aria-hidden': 'true' }), text);

export function loadError(e, retry) {
  return h('div', { class: 'empty is-error' },
    h('p', { class: 'empty-title' }, e?.status === 0 ? 'Sem ligação à internet.' : 'Não foi possível carregar.'),
    h('p', {}, e?.status === 0 ? 'Verifica a ligação e tenta de novo.' : (e?.data?.error || 'Tenta de novo daqui a pouco.')),
    retry ? btn('Tentar de novo', { ic: 'refresh', onclick: retry }) : null);
}

/** A labelled form control. */
export function field(label, control, { hint = null, cls = '', counter = false } = {}) {
  const head = h('span', { class: 'field-label' }, label);
  const wrap = h('label', { class: `field ${cls}`.trim() }, head, control, hint ? h('span', { class: 'field-hint' }, hint) : null);
  if (counter && control.maxLength > 0) {
    const c = h('span', { class: 'field-count' });
    const sync = () => { c.textContent = `${control.value.length}/${control.maxLength}`; };
    control.addEventListener('input', sync);
    sync();
    head.append(c);
  }
  return wrap;
}

export const input = (attrs = {}) => h('input', { type: 'text', ...attrs });
export const textarea = (value = '', attrs = {}) => h('textarea', { rows: 3, ...attrs, value });
export function select(options, value, attrs = {}) {
  return h('select', attrs, ...options.map(([v, label]) => h('option', { value: v, selected: String(v) === String(value) }, label)));
}
export function toggle(label, checked, onchange, hint = null) {
  const box = h('input', { type: 'checkbox', class: 'switch', checked, onchange: (e) => onchange?.(e.target.checked) });
  return h('label', { class: 'toggle-row' }, box, h('span', {}, h('span', { class: 'toggle-label' }, label), hint ? h('span', { class: 'field-hint' }, hint) : null));
}

export async function copy(text, okMessage = 'Copiado') {
  try { await navigator.clipboard.writeText(text); toast(okMessage); return true; }
  catch {
    const ta = h('textarea', { class: 'sr', value: text });
    document.body.append(ta); ta.select();
    let ok = false;
    try { ok = document.execCommand('copy'); } catch { /* ignore */ }
    ta.remove();
    toast(ok ? okMessage : 'Não foi possível copiar — seleciona e copia à mão.', { tone: ok ? 'ok' : 'err' });
    return ok;
  }
}

// ---------- dialogs ----------
function modal(cls, content, { label = '', onClose = null } = {}) {
  const dlg = h('dialog', { class: cls, 'aria-label': label || null });
  dlg.append(...[content].flat());
  dlg.addEventListener('click', (e) => { if (e.target === dlg) dlg.close(); });
  dlg.addEventListener('close', () => { onClose?.(); dlg.remove(); });
  document.body.append(dlg);
  dlg.showModal();
  return dlg;
}

/** A centred dialog (bottom sheet on phones). */
export function sheet(title, content, { wide = false, onClose = null, actions = null } = {}) {
  let dlg;
  const close = iconBtn('x', 'Fechar', () => dlg.close(), { class: 'sheet-close' });
  const body = h('div', { class: 'sheet-body' }, ...[content].flat());
  dlg = modal(`sheet ${wide ? 'is-wide' : ''}`.trim(), [
    h('div', { class: 'sheet-head' }, h('h2', {}, title), close),
    body,
    actions ? h('div', { class: 'sheet-actions' }, ...actions) : null,
  ].filter(Boolean), { label: title, onClose });
  return dlg;
}

export function confirmDialog({ title, text = '', confirm = 'Apagar', tone = 'danger', cancel = 'Cancelar' }) {
  return new Promise((resolve) => {
    let answer = false;
    let dlg;
    const yes = btn(confirm, { kind: tone === 'danger' ? 'danger' : 'ink', onclick: () => { answer = true; dlg.close(); } });
    dlg = sheet(title, text ? h('p', { class: 'sheet-text' }, text) : [], {
      onClose: () => resolve(answer),
      actions: [btn(cancel, { onclick: () => dlg.close() }), yes],
    });
    yes.focus();
  });
}

/** A side panel for details (full screen on phones). Returns { el, body, close, setTitle }. */
export function drawer({ title = '', onClose = null, wide = false } = {}) {
  let dlg;
  const heading = h('h2', { class: 'drawer-title' }, title);
  const close = iconBtn('x', 'Fechar', () => dlg.close(), { class: 'drawer-close' });
  const body = h('div', { class: 'drawer-body' });
  dlg = modal(`drawer ${wide ? 'is-wide' : ''}`.trim(), [h('div', { class: 'drawer-head' }, heading, close), body], { label: title, onClose });
  return { el: dlg, body, close: () => dlg.open && dlg.close(), setTitle: (t) => { heading.textContent = t; dlg.setAttribute('aria-label', t); } };
}

// ---------- contact helpers ----------
export const firstName = (name) => String(name || '').trim().split(/\s+/)[0] || '';
export function fillTemplate(text, lead) {
  const vars = {
    nome: firstName(lead.name), negocio: lead.business || lead.name || '', referencia: lead.ref || '',
    servico: state.meta?.services?.[lead.service]?.name || '', local: lead.place || '', data: lead.date || '',
  };
  return String(text || '').replace(/\{(nome|negocio|referencia|servico|local|data)\}/g, (_, k) => vars[k] || '');
}
export const mailtoUrl = (to, subject, body) => `mailto:${encodeURIComponent(to || '')}?subject=${encodeURIComponent(subject || '')}&body=${encodeURIComponent(body || '')}`;
export function waUrl(phone, text) {
  let n = String(phone || '').replace(/[^0-9+]/g, '');
  if (n.startsWith('00')) n = n.slice(2);
  n = n.replace(/^\+/, '');
  if (/^9\d{8}$/.test(n)) n = '351' + n; // Portuguese mobile without the country code
  return `https://wa.me/${n}?text=${encodeURIComponent(text || '')}`;
}
export const telUrl = (phone) => `tel:${String(phone || '').replace(/[^0-9+]/g, '')}`;

export const serviceName = (slug) => state.meta?.services?.[slug]?.name || (slug ? slug : 'Outro');
export const leadStatus = (s) => state.meta?.leadStatuses?.[s] || s;
export const userName = (u) => state.meta?.users?.[u] || (u === 'cliente' ? 'Cliente' : u || '');
