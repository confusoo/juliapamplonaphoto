// Painel: the shell (navigation, ⌘K, shortcuts, theme, offline app) and the router.
import { boot, state, h, icon, api, adopt, on, toast, sheet, iconBtn, confirmDialog, guardMessage, setGuard, queueBusy, uploadsBusy } from './core.js';
import { renderLogin, renderInvite, openPassword, openInvite, logout } from './auth.js';
import { openPalette } from './palette.js';

const app = document.getElementById('app');
const VERSION = (import.meta.url.match(/\/v([0-9a-f]{8})\//) || [])[1] || 'dev';

const VIEWS = {
  inicio: () => import('./views/inicio.js'),
  pedidos: () => import('./views/pedidos.js'),
  clientes: () => import('./views/clientes.js'),
  propostas: () => import('./views/propostas.js'),
  galerias: () => import('./views/galerias.js'),
  fotos: () => import('./views/fotos.js'),
  historias: () => import('./views/historias.js'),
  site: () => import('./views/site.js'),
  numeros: () => import('./views/numeros.js'),
  atividade: () => import('./views/atividade.js'),
  definicoes: () => import('./views/definicoes.js'),
};

const NAV = [
  { key: 'inicio', label: 'Início', icon: 'home', short: 'i' },
  { key: 'pedidos', label: 'Pedidos', icon: 'inbox', short: 'p', badge: () => state.counts.newLeads },
  { key: 'clientes', label: 'Clientes', icon: 'users', short: 'c' },
  { key: 'propostas', label: 'Propostas', icon: 'doc', short: 'o' },
  { key: 'galerias', label: 'Galerias', icon: 'images', short: 'a' },
  { group: 'Site' },
  { key: 'fotos', label: 'Fotografias', icon: 'photo', short: 'f' },
  { key: 'historias', label: 'Histórias', icon: 'book', short: 'h' },
  { key: 'site/textos', label: 'Textos', icon: 'type', short: 't' },
  { key: 'site/servicos', label: 'Serviços', icon: 'layout', short: 's' },
  { key: 'site/testemunhos', label: 'Testemunhos', icon: 'quote' },
  { key: 'site/precos', label: 'Preços', icon: 'tag', short: 'e' },
  { group: 'Estúdio' },
  { key: 'numeros', label: 'Números', icon: 'chart', short: 'n' },
  { key: 'atividade', label: 'Atividade', icon: 'clock' },
  { key: 'definicoes', label: 'Definições', icon: 'sliders', short: 'd' },
];
const TABS = [
  { key: 'inicio', label: 'Início', icon: 'home', match: ['inicio'] },
  { key: 'pedidos', label: 'Pedidos', icon: 'inbox', match: ['pedidos', 'clientes', 'propostas'], badge: () => state.counts.newLeads },
  { key: 'galerias', label: 'Galerias', icon: 'images', match: ['galerias'] },
  { key: 'site', label: 'Site', icon: 'globe', match: ['site', 'fotos', 'historias'] },
];

// ---------- theme ----------
const THEMES = ['auto', 'light', 'dark'];
const themeNow = () => (THEMES.includes(localStorage.getItem('painel:theme')) ? localStorage.getItem('painel:theme') : 'auto');
function applyTheme(t = themeNow()) {
  const root = document.documentElement;
  if (t === 'auto') delete root.dataset.theme; else root.dataset.theme = t;
  const dark = t === 'dark' || (t === 'auto' && matchMedia('(prefers-color-scheme: dark)').matches);
  document.querySelector('meta[name=theme-color]')?.setAttribute('content', dark ? '#131c19' : '#f0f3eb');
  document.cookie = `painel_tema=${t}; path=/admin; max-age=31536000; samesite=lax${location.protocol === 'https:' ? '; secure' : ''}`;
}
export function setTheme(t) { localStorage.setItem('painel:theme', t); applyTheme(t); }
const isDark = () => document.documentElement.dataset.theme === 'dark' || (!document.documentElement.dataset.theme && matchMedia('(prefers-color-scheme: dark)').matches);
const toggleTheme = () => { setTheme(isDark() ? 'light' : 'dark'); toast(isDark() ? 'Tema escuro' : 'Tema claro', { ms: 1200 }); };
applyTheme();
matchMedia('(prefers-color-scheme: dark)').addEventListener('change', () => applyTheme());

// ---------- shell ----------
let viewEl, sideNav, tabBar, topTitle;
const brand = () => h('span', { class: 'brand', 'aria-hidden': 'true' }, 'j', h('span', { class: 'brand-slash' }, '/'), 'p', h('span', { class: 'brand-dot' }, '.'));
const hrefFor = (key) => `#/${key}`;

function buildShell() {
  document.title = 'Painel — Júlia Pamplona';
  sideNav = h('nav', { class: 'side-nav', 'aria-label': 'Secções' },
    ...NAV.map((n) => n.group
      ? h('p', { class: 'side-group' }, n.group)
      : h('a', { href: hrefFor(n.key), 'data-key': n.key }, icon(n.icon), h('span', { class: 'side-label' }, n.label), n.badge ? h('span', { class: 'badge', hidden: true }) : null)));
  const who = h('button', { type: 'button', class: 'side-user', onclick: openAccount, 'aria-label': `Conta de ${state.name}` },
    h('span', { class: 'avatar', 'aria-hidden': 'true' }, (state.name || '?').slice(0, 1)), h('span', {}, h('strong', {}, state.name), h('small', {}, 'Conta e sessão')));
  const side = h('aside', { class: 'side' },
    h('a', { class: 'side-brand', href: '#/', 'aria-label': 'Painel, início' }, brand(), h('span', {}, 'Painel')),
    h('button', { type: 'button', class: 'side-search', onclick: palette }, icon('search'), h('span', {}, 'Procurar'), h('kbd', {}, navigator.platform.includes('Mac') ? '⌘K' : 'Ctrl K')),
    sideNav,
    h('div', { class: 'side-foot' }, who, iconBtn('moon', 'Mudar tema', toggleTheme, { class: 'side-theme' })));

  topTitle = h('span', { class: 'top-title' });
  const top = h('header', { class: 'topbar' },
    h('a', { class: 'top-brand', href: '#/', 'aria-label': 'Início' }, brand()),
    topTitle,
    iconBtn('search', 'Procurar', palette),
    h('button', { type: 'button', class: 'avatar-btn', 'aria-label': 'Conta', onclick: openAccount }, h('span', { class: 'avatar' }, (state.name || '?').slice(0, 1))));

  tabBar = h('nav', { class: 'tabbar', 'aria-label': 'Secções' },
    ...TABS.map((t) => h('a', { href: hrefFor(t.key), 'data-key': t.key }, h('span', { class: 'tab-ic' }, icon(t.icon), t.badge ? h('span', { class: 'badge', hidden: true }) : null), h('span', {}, t.label))),
    h('button', { type: 'button', class: 'tab-more', onclick: openMore }, h('span', { class: 'tab-ic' }, icon('more')), h('span', {}, 'Mais')));

  viewEl = h('main', { class: 'view', id: 'view', tabindex: '-1' });
  const saving = h('div', { class: 'saving-dot', hidden: true, title: 'A guardar…', 'aria-hidden': 'true' });
  on('saving', (busy) => { saving.hidden = !busy; });
  app.replaceChildren(h('div', { class: 'shell' }, side, h('div', { class: 'main-col' }, top, viewEl), tabBar, saving));
}

function setActive(section, sub) {
  const key = section === 'site' && sub ? `site/${sub}` : section;
  sideNav.querySelectorAll('a').forEach((a) => {
    const on = a.dataset.key === key;
    a.classList.toggle('is-active', on);
    if (on) a.setAttribute('aria-current', 'page'); else a.removeAttribute('aria-current');
  });
  tabBar.querySelectorAll('a').forEach((a) => {
    const t = TABS.find((x) => x.key === a.dataset.key);
    const on = t.match.includes(section);
    a.classList.toggle('is-active', on);
    if (on) a.setAttribute('aria-current', 'page'); else a.removeAttribute('aria-current');
  });
  const nav = NAV.find((n) => n.key === key) || NAV.find((n) => n.key === section);
  topTitle.textContent = nav?.label || (section === 'site' ? 'Site' : '');
}

function paintCounts() {
  const n = state.counts.newLeads;
  document.querySelectorAll('.badge').forEach((b) => { b.hidden = !n; b.textContent = n > 9 ? '9+' : String(n); });
  document.title = `${n ? `(${n}) ` : ''}Painel — Júlia Pamplona`;
  if ('setAppBadge' in navigator) (n ? navigator.setAppBadge(n) : navigator.clearAppBadge()).catch(() => {});
}

let countsAt = 0;
async function refreshCounts() {
  countsAt = Date.now();
  try { state.counts = await api('counts'); paintCounts(); } catch { /* next time */ }
}

// ---------- router ----------
const current = { section: null, mod: null, hash: '' };
const ctx = {
  go: (hash) => { location.hash = hash; },
  // A view that changes its own address without reloading (a draft saved for the first time) tells the router.
  replace: (hash) => { history.replaceState(null, '', hash); current.hash = location.hash; },
  palette: () => palette(), refreshCounts, setTheme, themeNow, toggleTheme,
};

function parse() {
  const raw = location.hash.replace(/^#\/?/, '');
  const [path, qs] = raw.split('?');
  const parts = path.split('/').filter(Boolean).map((p) => { try { return decodeURIComponent(p); } catch { return p; } });
  return { section: parts[0] || 'inicio', params: parts.slice(1), query: new URLSearchParams(qs || ''), hash: location.hash || '#/' };
}

let routing = Promise.resolve();
function route() { routing = routing.then(doRoute, doRoute); }

async function doRoute() {
  const r = parse();
  if (!VIEWS[r.section]) { location.replace('#/'); return; }
  const leavingSection = current.section && current.section !== r.section;
  const msg = guardMessage();
  if (msg && current.hash && r.hash !== current.hash && (leavingSection || !current.mod?.update)) {
    const ok = await confirmDialog({ title: 'Sair sem guardar?', text: msg, confirm: 'Sair sem guardar' });
    if (!ok) { history.replaceState(null, '', current.hash); return; }
    setGuard(null);
  }
  setActive(r.section, r.params[0]);
  if (leavingSection && Date.now() - countsAt > 15000) refreshCounts(); // badges stay fresh while moving around
  if (current.section === r.section && current.mod?.update) {
    current.hash = r.hash;
    await current.mod.update(r, ctx);
    return;
  }
  current.mod?.unmount?.();
  setGuard(null);
  let mod;
  try { mod = await VIEWS[r.section](); }
  catch (e) {
    viewEl.replaceChildren(h('div', { class: 'empty is-error' }, h('p', { class: 'empty-title' }, 'Não foi possível abrir esta secção.'), h('p', {}, 'Recarrega a página para ir buscar a versão mais recente.')));
    return;
  }
  Object.assign(current, { section: r.section, mod, hash: r.hash });
  viewEl.replaceChildren();
  viewEl.className = `view view-${r.section}`;
  await mod.mount(viewEl, r, ctx);
  if (leavingSection) { window.scrollTo(0, 0); viewEl.focus({ preventScroll: true }); }
}

// ---------- ⌘K, account, more ----------
function commands() {
  const nav = NAV.filter((n) => !n.group).map((n) => ({ group: 'Ir para', label: n.label, icon: n.icon, hint: n.short ? `g ${n.short}` : '', run: () => { location.hash = hrefFor(n.key); } }));
  return [
    { group: 'Ações', label: 'Nova proposta', icon: 'doc', keywords: 'criar orçamento', run: () => { location.hash = '#/propostas/nova'; } },
    { group: 'Ações', label: 'Nova galeria para um cliente', icon: 'images', keywords: 'criar entregar fotos', run: () => { location.hash = '#/galerias/nova'; } },
    { group: 'Ações', label: 'Novo cliente', icon: 'users', keywords: 'criar ficha', run: () => { location.hash = '#/clientes/novo'; } },
    { group: 'Ações', label: 'Enviar fotografias para o site', icon: 'upload', keywords: 'portefólio adicionar', run: () => { location.hash = '#/fotos'; } },
    { group: 'Ações', label: 'Nova história', icon: 'book', keywords: 'criar sessão', run: () => { location.hash = '#/historias/nova'; } },
    ...nav,
    { group: 'Outros', label: 'Ver o site', icon: 'ext', run: () => window.open('/', '_blank', 'noopener') },
    { group: 'Outros', label: isDark() ? 'Mudar para tema claro' : 'Mudar para tema escuro', icon: isDark() ? 'sun' : 'moon', keywords: 'aparência escuro claro noite', run: toggleTheme },
    { group: 'Outros', label: 'Atalhos de teclado', icon: 'keyboard', hint: '?', run: openShortcuts },
    { group: 'Outros', label: 'Mudar a minha palavra-passe', icon: 'key', run: openPassword },
    { group: 'Outros', label: 'Terminar sessão', icon: 'logout', keywords: 'sair', run: logout },
  ];
}
function palette() { openPalette(commands()); }

function openAccount() {
  let dlg;
  const item = (ic, label, run, attrs = {}) => h('li', {}, h(attrs.href ? 'a' : 'button', { type: attrs.href ? null : 'button', ...attrs, onclick: () => { dlg.close(); run?.(); } }, icon(ic), h('span', {}, label)));
  dlg = sheet(state.name, h('ul', { class: 'menu-list' },
    item('ext', 'Ver o site', null, { href: '/', target: '_blank', rel: 'noopener' }),
    item('send', `Gerar novo link para ${state.other?.name || 'a outra pessoa'}`, openInvite),
    item('key', 'Mudar a minha palavra-passe', openPassword),
    item(isDark() ? 'sun' : 'moon', isDark() ? 'Tema claro' : 'Tema escuro', toggleTheme),
    item('keyboard', 'Atalhos de teclado', openShortcuts),
    item('sliders', 'Definições', () => { location.hash = '#/definicoes'; }),
    item('logout', 'Terminar sessão', logout, { class: 'is-muted' })));
}

function openMore() {
  let dlg;
  const links = [
    ['users', 'Clientes', '#/clientes'], ['doc', 'Propostas', '#/propostas'], ['chart', 'Números', '#/numeros'],
    ['clock', 'Atividade', '#/atividade'], ['sliders', 'Definições', '#/definicoes'],
  ];
  dlg = sheet('Mais', [
    h('ul', { class: 'menu-list' }, ...links.map(([ic, label, href]) => h('li', {}, h('a', { href, onclick: () => dlg.close() }, icon(ic), h('span', {}, label))))),
    h('ul', { class: 'menu-list' },
      h('li', {}, h('a', { href: '/', target: '_blank', rel: 'noopener', onclick: () => dlg.close() }, icon('ext'), h('span', {}, 'Ver o site'))),
      h('li', {}, h('button', { type: 'button', onclick: () => { dlg.close(); toggleTheme(); } }, icon(isDark() ? 'sun' : 'moon'), h('span', {}, isDark() ? 'Tema claro' : 'Tema escuro'))),
      h('li', {}, h('button', { type: 'button', class: 'is-muted', onclick: logout }, icon('logout'), h('span', {}, 'Terminar sessão')))),
  ]);
}

function openShortcuts() {
  const rows = [
    ['⌘K ou /', 'Procurar e comandos'], ['?', 'Esta lista'], ['Esc', 'Fechar janelas'],
    ...NAV.filter((n) => n.short).map((n) => [`g ${n.short}`, `Ir para ${n.label}`]),
    ['n', 'Criar novo (propostas, galerias, clientes, histórias)'],
  ];
  sheet('Atalhos de teclado', h('dl', { class: 'shortcuts' }, ...rows.flatMap(([k, v]) => [h('dt', {}, ...k.split(' ').map((x, i) => [i ? ' ' : '', x === 'ou' ? 'ou' : h('kbd', {}, x)])), h('dd', {}, v)])));
}

// ---------- keyboard ----------
let pendingG = 0;
function onKey(e) {
  if ((e.metaKey || e.ctrlKey) && e.key.toLowerCase() === 'k') { e.preventDefault(); palette(); return; }
  const t = e.target;
  if (e.metaKey || e.ctrlKey || e.altKey || t.isContentEditable || /^(INPUT|TEXTAREA|SELECT)$/.test(t.tagName) || document.querySelector('dialog[open]')) return;
  if (e.key === '/') { e.preventDefault(); palette(); return; }
  if (e.key === '?') { e.preventDefault(); openShortcuts(); return; }
  if (pendingG && Date.now() - pendingG < 1200) {
    pendingG = 0;
    const n = NAV.find((x) => x.short === e.key.toLowerCase());
    if (n) { e.preventDefault(); location.hash = hrefFor(n.key); }
    return;
  }
  if (e.key === 'g') { pendingG = Date.now(); return; }
  if (e.key === 'n') {
    const target = { propostas: '#/propostas/nova', galerias: '#/galerias/nova', clientes: '#/clientes/novo', historias: '#/historias/nova' }[current.section];
    if (target) { e.preventDefault(); location.hash = target; }
  }
}

// ---------- staying fresh ----------
async function onVisible() {
  if (document.visibilityState !== 'visible' || !state.user) return;
  refreshCounts();
  if (queueBusy() || uploadsBusy()) return;
  try { const me = await api('me'); if (!queueBusy()) adopt(me); } catch { /* signed out is handled by api() */ }
}

function registerWorker() {
  if (!('serviceWorker' in navigator) || location.protocol !== 'https:' && location.hostname !== 'localhost' && location.hostname !== '127.0.0.1') return;
  navigator.serviceWorker.register(`/admin/sw.js?v=${VERSION}`, { scope: '/admin/' }).catch(() => {});
}

// ---------- start ----------
let started = false;
function startApp() {
  buildShell();
  paintCounts();
  if (!started) {
    started = true;
    window.addEventListener('hashchange', route);
    document.addEventListener('keydown', onKey);
    document.addEventListener('visibilitychange', onVisible);
    setInterval(() => { if (document.visibilityState === 'visible') refreshCounts(); }, 120000);
    on('signedout', () => { state.user = null; renderLogin(app, startApp, 'A tua sessão terminou. Entra de novo.'); });
    on('counts', refreshCounts);
  }
  current.section = null; current.mod = null;
  route();
  refreshCounts();
  registerWorker();
}

const invite = new URLSearchParams(location.search).get('convite');
if (boot.error) app.replaceChildren(h('main', { class: 'auth' }, h('section', { class: 'auth-card' }, brand(), h('h1', {}, 'Ups.'), h('p', { class: 'auth-lead' }, boot.error))));
else if (invite) renderInvite(app, invite, startApp);
else if (state.user) startApp();
else renderLogin(app, startApp);
