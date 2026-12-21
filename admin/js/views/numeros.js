// Números: visits to the site, where they come from, and how many turn into requests.
// Totals only: no cookies, nothing per person.
import { h, icon, api, state, fmt, pageHead, panel, loading, loadError, plural, serviceName, copy } from '../core.js';
import { lineChart, columnChart, barList, statTile, pctChange } from '../charts.js';
import { sourceName } from './inicio.js';

const PERIODS = [[7, '7 dias'], [30, '30 dias'], [90, '90 dias'], [365, '12 meses']];
const DEVICES = { mobile: 'Telemóvel', desktop: 'Computador', tablet: 'Tablet', outro: 'Outro' };
let root, days = 30, loadToken = 0;

export function mount(el) {
  root = el;
  const saved = Number(localStorage.getItem('painel:numeros:dias'));
  days = PERIODS.some(([d]) => d === saved) ? saved : 30;
  load();
}

function setDays(d) {
  days = d;
  localStorage.setItem('painel:numeros:dias', String(d));
  load();
}

export function pageName(p) {
  const fixed = { '/': 'Página inicial', '/pedir-orcamento': 'Pedir orçamento', '/historias': 'Histórias', '/sobre': 'Sobre', '/contacto': 'Contacto',
    '/en/': 'Página inicial (inglês)', '/en/quote': 'Pedir orçamento (inglês)', '/en/about': 'Sobre (inglês)', '/en/contact': 'Contacto (inglês)',
    '/en/restaurant-photography-lisbon': 'Restaurantes (inglês)', '/en/wedding-photographer-lisbon': 'Casamentos e casais (inglês)',
    '/en/portrait-photographer-lisbon': 'Retratos (inglês)', '/en/brand-photography-lisbon': 'Identidade visual (inglês)' };
  if (fixed[p]) return fixed[p];
  const svc = Object.values(state.meta?.services || {}).find((x) => x.path === p);
  if (svc) return svc.name;
  if (p.startsWith('/historias/')) {
    const st = (state.portfolio?.stories || []).find((x) => `/historias/${x.slug}` === p);
    return `História: ${st ? st.title : p.slice(11)}`;
  }
  return p;
}

async function load() {
  const token = ++loadToken;
  const head = pageHead('Números', { sub: 'Visitas ao site e pedidos de orçamento. Só totais: sem cookies e sem guardar quem visita.' });
  root.replaceChildren(head, filters(), loading('A contar…'));
  let d;
  try { d = await api('analytics', { days }); }
  catch (e) { if (token === loadToken) root.replaceChildren(head, filters(), loadError(e, load)); return; }
  if (token !== loadToken || !root.isConnected) return;
  root.replaceChildren(head, filters(), render(d));
}

function filters() {
  return h('div', { class: 'filter-row' },
    h('div', { class: 'segmented', role: 'group', 'aria-label': 'Período' }, ...PERIODS.map(([d, label]) =>
      h('button', { type: 'button', 'aria-pressed': String(d === days), onclick: () => d !== days && setDays(d) }, label))),
    h('span', { class: 'filter-note' }, `Comparado com os ${days === 365 ? '12 meses' : `${days} dias`} anteriores`));
}

/** Weeks instead of days for the long view, so the line stays readable. */
function bucket(series) {
  if (days <= 90) return { rows: series, unit: 'Dia', tipLabel: fmt.date };
  const weeks = [];
  for (let i = 0; i < series.length; i += 7) {
    const chunk = series.slice(i, i + 7);
    weeks.push(chunk.reduce((a, x) => ({ day: a.day, views: a.views + x.views, arrivals: a.arrivals + x.arrivals, requests: a.requests + x.requests }), { day: chunk[0].day, views: 0, arrivals: 0, requests: 0 }));
  }
  return { rows: weeks, unit: 'Semana', tipLabel: (v) => `Semana de ${fmt.day(v)}` };
}

function render(d) {
  const t = d.totals, p = d.previous;
  const period = days === 365 ? 'que nos 12 meses anteriores' : `que nos ${days} dias anteriores`;
  const rate = (a, b) => (b > 0 ? Math.round((a / b) * 1000) / 10 : null);
  const conv = rate(t.requests, t.arrivals);
  const tiles = h('div', { class: 'stats' },
    statTile({ label: 'Páginas vistas', value: fmt.num(t.views), delta: pctChange(t.views, p.views), period }),
    statTile({ label: 'Chegadas ao site', value: fmt.num(t.arrivals), delta: pctChange(t.arrivals, p.arrivals), period, hint: 'Entradas vindas de fora: Google, Instagram, links.' }),
    statTile({ label: 'Abriram o formulário', value: fmt.num(t.formViews), delta: pctChange(t.formViews, p.formViews), period }),
    statTile({ label: 'Pedidos enviados', value: fmt.num(t.requests), delta: pctChange(t.requests, p.requests), period, hint: conv == null ? '' : `${String(conv).replace('.', ',')}% das chegadas` }));

  const b = bucket(d.series);
  const labels = b.rows.map((x) => x.day);
  const opts = { labels, tipLabel: b.tipLabel, rowLabel: b.unit };
  const per = b.unit === 'Dia' ? 'por dia' : 'por semana';
  const traffic = lineChart({ ...opts, title: `Visitas ${per}`, sub: 'Páginas vistas e chegadas ao site', height: 230,
    series: [{ label: 'Páginas vistas', color: 'var(--s1)', values: b.rows.map((x) => x.views) }, { label: 'Chegadas', color: 'var(--s2)', values: b.rows.map((x) => x.arrivals) }] });
  const requests = columnChart({ ...opts, title: `Pedidos ${per}`, sub: 'Enviados pelo formulário do site', label: 'Pedidos', values: b.rows.map((x) => x.requests), height: 140 });

  // From arriving to asking: each step as a share of the arrivals.
  const pct = (n) => (t.arrivals > 0 ? `${String(Math.round((n / t.arrivals) * 1000) / 10).replace('.', ',')}% das chegadas` : '');
  const funnel = barList({ title: 'Da chegada ao pedido', sub: 'Quantos avançam em cada passo', rows: [
    { label: 'Chegaram ao site', value: t.arrivals },
    { label: 'Abriram o formulário', value: t.formViews, note: pct(t.formViews) },
    { label: 'Enviaram o pedido', value: t.requests, note: pct(t.requests) },
  ], emptyText: 'Ainda sem visitas neste período.' });

  const pages = barList({ title: 'Páginas mais vistas', rows: d.pages.slice(0, 10).map((x) => ({ label: pageName(x.name), value: x.n, note: x.name })), emptyText: 'Ainda sem visitas contadas.' });
  const sources = barList({ title: 'De onde chegam', sub: 'Chegadas ao site por origem', rows: d.sources.slice(0, 10).map((x) => ({ label: sourceName(x.name), value: x.n })), emptyText: 'Ainda sem chegadas contadas.' });
  const servicePages = barList({ title: 'Páginas de serviço', sub: 'Páginas vistas', rows: Object.entries(d.servicePages || {}).sort((a, c) => c[1] - a[1]).map(([path, n]) => ({ label: pageName(path), value: n })), emptyText: 'Ainda sem visitas às páginas de serviço.' });
  const devTotal = Object.values(d.devices || {}).reduce((a, n) => a + n, 0);
  const devices = barList({ title: 'Em que aparelho', sub: 'Páginas vistas', rows: Object.entries(d.devices || {}).sort((a, c) => c[1] - a[1]).map(([k, n]) => ({ label: DEVICES[k] || k, value: n, note: devTotal ? `${Math.round((n / devTotal) * 100)}%` : '' })), emptyText: 'Ainda sem dados.' });

  // Requests per service (from the requests themselves, not the visit counter).
  const ls = d.leads || { total: 0, byService: [] };
  const leadRows = ls.byService.length
    ? h('div', { class: 'table-wrap' }, h('table', { class: 'data-table' },
      h('thead', {}, h('tr', {}, h('th', { scope: 'col' }, 'Serviço'), h('th', { scope: 'col', class: 'num' }, 'Pedidos'), h('th', { scope: 'col', class: 'num' }, 'Marcados'), h('th', { scope: 'col', class: 'num' }, 'Valor marcado'))),
      h('tbody', {}, ...ls.byService.map((r) => h('tr', {},
        h('th', { scope: 'row' }, serviceName(r.service)), h('td', { class: 'num' }, fmt.num(r.n)),
        h('td', { class: 'num' }, r.booked ? `${fmt.num(r.booked)} (${Math.round((r.booked / r.n) * 100)}%)` : '0'),
        h('td', { class: 'num' }, r.value ? fmt.eur(r.value) : '—'))))))
    : h('p', { class: 'chart-empty' }, 'Ainda sem pedidos neste período.');

  const landing = d.landing.length
    ? h('div', { class: 'table-wrap' }, h('table', { class: 'data-table' },
      h('thead', {}, h('tr', {}, h('th', { scope: 'col' }, 'Origem'), h('th', { scope: 'col' }, 'Primeira página'), h('th', { scope: 'col', class: 'num' }, 'Chegadas'))),
      h('tbody', {}, ...d.landing.map((r) => h('tr', {}, h('th', { scope: 'row' }, sourceName(r.source)), h('td', {}, pageName(r.page || '/')), h('td', { class: 'num' }, fmt.num(r.n)))))))
    : h('p', { class: 'chart-empty' }, 'Ainda sem chegadas contadas.');

  const tagLink = 'https://juliapamplonaphoto.com/?ref=instagram-bio';
  const tip = h('div', { class: 'tip' }, icon('link'),
    h('div', {},
      h('p', {}, h('strong', {}, 'Para saber o que vem de cada publicação'), ', usa links marcados. Aparecem aqui como «Link marcado».'),
      h('p', { class: 'tip-code' }, h('code', {}, tagLink), h('button', { type: 'button', class: 'link-btn', onclick: () => copy(tagLink, 'Link copiado') }, 'Copiar'))));

  return h('div', { class: 'numbers' },
    tiles,
    h('div', { class: 'grid-2' },
      panel(null, { cls: 'span-wide' }, traffic, requests),
      panel(null, {}, funnel),
      panel('Pedidos por serviço', { sub: `${plural(ls.total, 'pedido', 'pedidos')} neste período, pela data em que chegaram` }, leadRows),
      panel(null, {}, sources),
      panel(null, {}, pages),
      panel(null, {}, servicePages),
      panel(null, {}, devices),
      panel('Por onde entram', { cls: 'span-wide', sub: 'A origem de cada chegada e a primeira página que viram' }, landing)),
    tip,
    h('p', { class: 'muted-note' }, 'Não são contadas as visitas de robôs, as pré-visualizações de links nem as tuas próprias visitas com o Painel aberto.'));
}
