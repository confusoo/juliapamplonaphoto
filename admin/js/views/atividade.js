// Atividade: everything that happened in the Painel and on the client pages, newest first.
import { h, icon, api, state, fmt, pageHead, loading, loadError, empty, btn, userName } from '../core.js';

const PAGE = 60;
const FILTERS = [['', 'Tudo'], ['pedido', 'Pedidos e clientes'], ['proposta', 'Propostas'], ['galeria', 'Galerias'], ['site', 'Site'], ['clientes', 'Feito pelos clientes']];
const TYPE_ICON = { pedido: 'inbox', cliente: 'users', proposta: 'doc', galeria: 'images', foto: 'photo', site: 'globe' };
const SITE_ROUTE = { site_copy: '#/site/textos', site_mark: '#/site/textos', site_prices: '#/site/precos', site_testimonials: '#/site/testemunhos', site_service_copy: '#/site/servicos', site_story_save: '#/historias', site_story_delete: '#/historias' };

let root, items = [], done = false, filter = '', busy = false;

export async function mount(el) {
  root = el;
  items = []; done = false; filter = '';
  root.replaceChildren(pageHead('Atividade'), loading());
  await more(true);
}

async function more(first = false) {
  if (busy || done) return;
  busy = true;
  try {
    const last = items[items.length - 1];
    const r = await api('activity', { limit: PAGE, before: last ? last.id : 0 });
    items.push(...r.activity);
    done = r.activity.length < PAGE;
  } catch (e) {
    busy = false;
    if (first) { root.replaceChildren(pageHead('Atividade'), loadError(e, () => mount(root))); return; }
    throw e;
  }
  busy = false;
  if (root.isConnected) draw();
}

function routeFor(a) {
  if (/_apagad[oa]$/.test(a.action) || a.action === 'site_delete') return null;
  if (a.type === 'pedido' && a.target) return `#/pedidos/${a.target}`;
  if (a.type === 'cliente' && a.target) return `#/clientes/${a.target}`;
  if (a.type === 'proposta' && a.target) return `#/propostas/${a.target}`;
  if (a.type === 'galeria' && a.target) return `#/galerias/${a.target}${a.action === 'galeria_selecao' ? '/selecao' : ''}`;
  if (a.type === 'foto' || (a.type === 'site' && ['site_toggle', 'site_set_feature', 'site_update', 'site_move'].includes(a.action))) {
    return a.target && (state.portfolio?.projects || []).some((p) => p.id === a.target) ? `#/fotos/${a.target}` : '#/fotos';
  }
  if (a.action === 'site_story_save' && a.target && (state.portfolio?.stories || []).some((s) => s.slug === a.target)) return `#/historias/${a.target}`;
  return SITE_ROUTE[a.action] || (a.action === 'definicoes' ? '#/definicoes' : a.action === 'copia' ? '#/definicoes/sistema' : null);
}

const matches = (a) => !filter
  || (filter === 'clientes' ? a.user === 'cliente'
    : filter === 'pedido' ? ['pedido', 'cliente'].includes(a.type)
      : filter === 'site' ? ['site', 'foto'].includes(a.type)
        : a.type === filter);

function dayTitle(iso) {
  const d = new Date(iso);
  const today = new Date(); today.setHours(0, 0, 0, 0);
  const that = new Date(d); that.setHours(0, 0, 0, 0);
  const diff = Math.round((today - that) / 86400000);
  if (diff === 0) return 'Hoje';
  if (diff === 1) return 'Ontem';
  return d.toLocaleDateString('pt-PT', { weekday: 'long', day: 'numeric', month: 'long', ...(d.getFullYear() !== today.getFullYear() ? { year: 'numeric' } : {}) });
}

function row(a) {
  const route = routeFor(a);
  const byClient = a.user === 'cliente';
  const content = [
    h('span', { class: `feed-ic${byClient ? ' is-client' : ''}`, 'aria-hidden': 'true' }, icon(byClient ? 'eye' : TYPE_ICON[a.type] || 'clock')),
    h('span', { class: 'feed-text' }, h('span', {}, a.summary), h('span', { class: 'feed-meta' }, `${byClient ? 'Cliente' : userName(a.user)}, ${fmt.time(a.at)}`)),
    route ? icon('chevR') : null,
  ];
  return h('li', {}, route ? h('a', { href: route, class: 'feed-link' }, ...content) : h('div', { class: 'feed-link' }, ...content));
}

function draw() {
  const shown = items.filter(matches);
  const groups = [];
  for (const a of shown) {
    const title = dayTitle(a.at);
    if (!groups.length || groups[groups.length - 1].title !== title) groups.push({ title, list: [] });
    groups[groups.length - 1].list.push(a);
  }
  const chips = h('div', { class: 'chips', role: 'group', 'aria-label': 'Mostrar' }, ...FILTERS.map(([k, label]) =>
    h('button', { type: 'button', class: 'chip', 'aria-pressed': String(k === filter), onclick: () => { filter = k; draw(); } }, label)));
  const moreBtn = done ? null : btn('Ver mais antigas', { onclick: async () => {
    moreBtn.disabled = true;
    try { await more(); } catch { moreBtn.disabled = false; }
  } });
  root.replaceChildren(
    pageHead('Atividade', { sub: 'O que tu, a outra pessoa do Painel e os teus clientes fizeram. Fica guardado durante 13 meses.' }),
    chips,
    groups.length
      ? h('div', { class: 'activity' }, ...groups.map((g) => h('section', { class: 'activity-day' }, h('h2', { class: 'day-title' }, g.title), h('ul', { class: 'feed is-full' }, ...g.list.map(row)))))
      : empty(items.length ? 'Nada deste tipo nas entradas carregadas.' : 'Ainda sem atividade.', items.length && !done ? 'Carrega entradas mais antigas para procurar mais.' : ''),
    moreBtn ? h('div', { class: 'load-more' }, moreBtn) : null);
}
