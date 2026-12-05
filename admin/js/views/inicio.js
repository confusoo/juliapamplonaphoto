// Início: what needs attention today, the month in numbers, and what happened lately.
import { h, icon, api, state, fmt, panel, pill, btn, loading, loadError, empty, serviceName, leadStatus, userName, LEAD_TONE, plural } from '../core.js';
import { lineChart, columnChart, barList, pctChange } from '../charts.js';

let root;

export async function mount(el, route, ctx) {
  root = el;
  root.replaceChildren(loading('A preparar o teu dia…'));
  let d;
  try { d = await api('dashboard'); }
  catch (e) { root.replaceChildren(loadError(e, () => mount(el, route, ctx))); return; }
  if (!root.isConnected) return;
  root.replaceChildren(render(d, ctx));
}

function greeting() {
  const hr = new Date().getHours();
  return hr < 6 ? 'Boa noite' : hr < 13 ? 'Bom dia' : hr < 20 ? 'Boa tarde' : 'Boa noite';
}

/** "Tens 2 pedidos por responder e 1 seleção de galeria para ver." */
function summary(d) {
  const t = d.todo;
  const count = (fn) => t.filter(fn).length;
  const parts = [];
  const leads = count((x) => x.kind === 'responder');
  const reminders = count((x) => x.kind === 'lembrete');
  const proposals = count((x) => x.kind === 'proposta');
  const selections = count((x) => x.kind === 'galeria' && x.tone !== 'info');
  const expiring = count((x) => x.kind === 'galeria' && x.tone === 'info');
  if (leads) parts.push(`${plural(leads, 'pedido', 'pedidos')} por responder`);
  if (reminders) parts.push(`${plural(reminders, 'lembrete', 'lembretes')} para hoje`);
  if (proposals) parts.push(`${plural(proposals, 'proposta', 'propostas')} para acompanhar`);
  if (selections) parts.push(`${selections === 1 ? 'uma seleção de galeria' : `${selections} seleções de galeria`} para ver`);
  if (expiring) parts.push(`${expiring === 1 ? 'uma galeria' : `${expiring} galerias`} a expirar`);
  if (!parts.length) return d.kpis.openLeads ? `Está tudo respondido. Tens ${plural(d.kpis.openLeads, 'pedido', 'pedidos')} em andamento.` : 'Está tudo em dia. Bom momento para mostrar trabalho novo no site.';
  const last = parts.pop();
  return `Tens ${parts.length ? parts.join(', ') + ' e ' : ''}${last}.`;
}

function render(d, ctx) {
  const k = d.kpis;
  const head = h('header', { class: 'dash-head' },
    h('div', {},
      h('p', { class: 'dash-date' }, new Date().toLocaleDateString('pt-PT', { weekday: 'long', day: 'numeric', month: 'long' })),
      h('h1', { class: 'dash-hello' }, `${greeting()}, ${state.name}.`),
      h('p', { class: 'dash-summary' }, summary(d))),
    h('div', { class: 'page-actions' },
      btn('Procurar', { ic: 'search', onclick: () => ctx.palette() }),
      btn('Ver o site', { ic: 'ext', href: '/', attrs: { target: '_blank', rel: 'noopener' } })));

  // ---- to do ----
  let nextMarked = false;
  const todo = d.todo.length
    ? h('ul', { class: 'todo' }, ...d.todo.slice(0, 8).map((t) => {
      const next = !nextMarked && t.tone !== 'info';
      if (next) nextMarked = true;
      return h('li', { class: `todo-item is-${t.tone}${next ? ' is-next' : ''}` },
        h('a', { href: t.route },
          h('span', { class: 'todo-dot', 'aria-hidden': 'true' }),
          h('span', { class: 'todo-text' }, h('span', { class: 'todo-title' }, t.title), h('span', { class: 'todo-detail' }, t.detail)),
          h('span', { class: 'todo-when' }, t.tone === 'urgent' ? h('span', { class: 'sr' }, 'Urgente. ') : null, fmt.rel(t.at)),
          next ? h('span', { class: 'todo-go' }, 'Abrir') : icon('chevR')));
    }))
    : empty('Nada pendente.', 'Quando chegar um pedido, uma resposta a uma proposta ou uma seleção de galeria, aparece aqui.');

  // ---- the numbers, as a ledger ----
  const leadsDelta = k.leads30 - k.leadsPrev30;
  const visitsDelta = pctChange(k.visits30, k.visitsPrev30);
  const rows = [
    ['Pedidos nos últimos 30 dias', fmt.num(k.leads30), k.leadsPrev30 || k.leads30 ? `${leadsDelta > 0 ? '+' : leadsDelta < 0 ? '−' : ''}${Math.abs(leadsDelta)} que nos 30 dias anteriores` : ''],
    ['Pedidos em andamento', fmt.num(k.openLeads), k.newLeads ? `${plural(k.newLeads, 'novo', 'novos')} por responder` : 'Nenhum por responder'],
    ['Em negociação', fmt.eur(k.pipeline), 'Soma dos valores orçados em aberto'],
    ['Marcado nos últimos 90 dias', fmt.eur(k.booked90), ''],
    ['Pedidos que viram sessão', k.conversion90 == null ? '—' : `${k.conversion90}%`, 'Últimos 90 dias'],
    ['Tempo até à primeira resposta', fmt.hours(k.replyHours), 'Mediana, últimos 90 dias'],
    ['Páginas vistas no site', fmt.num(k.visits30), visitsDelta == null ? '' : `${visitsDelta > 0 ? '+' : visitsDelta < 0 ? '−' : ''}${Math.abs(visitsDelta)}% que nos 30 dias anteriores`],
  ];
  const ledger = h('dl', { class: 'ledger' }, ...rows.map(([label, value, note]) => h('div', { class: 'ledger-row' },
    h('dt', {}, label, note ? h('span', { class: 'ledger-note' }, note) : null), h('dd', {}, value))));

  // ---- charts ----
  const labels = d.series.map((x) => x.day);
  const charts = h('div', { class: 'dash-charts' },
    lineChart({ title: 'Páginas vistas por dia', sub: 'Últimos 30 dias', labels, series: [{ label: 'Páginas vistas', color: 'var(--s1)', values: d.series.map((x) => x.views) }], height: 170 }),
    columnChart({ title: 'Pedidos por dia', sub: 'Pedidos de orçamento recebidos', labels, values: d.series.map((x) => x.leads), label: 'Pedidos', height: 120 }));
  const sources = barList({ title: 'De onde chegam as visitas', sub: 'Últimos 30 dias', rows: d.sources.map((x) => ({ label: sourceName(x.name), value: x.n })), emptyText: 'Ainda sem visitas contadas.' });

  // ---- open requests ----
  const leads = d.leads.length
    ? h('ul', { class: 'mini-list' }, ...d.leads.map((l) => h('li', {}, h('a', { href: `#/pedidos/${l.id}` },
      h('span', { class: 'mini-main' }, h('strong', {}, l.business ? `${l.business}` : l.name), h('span', {}, l.business ? `${l.name}, ${serviceName(l.service)}` : serviceName(l.service))),
      h('span', { class: 'mini-side' }, pill(leadStatus(l.status), LEAD_TONE[l.status]), l.quote ? h('span', { class: 'mini-value' }, fmt.eur(l.quote)) : null)))))
    : empty('Sem pedidos em andamento.');

  const health = d.health.length
    ? h('ul', { class: 'health' }, ...d.health.map((x) => h('li', {}, h('a', { href: x.route },
      h('span', { class: 'health-text' }, h('strong', {}, x.title), h('span', {}, x.detail)), icon('chevR')))))
    : empty('O site está em forma.', 'Descrições, preços, testemunhos e histórias: tudo no sítio.');

  const activity = d.activity.length
    ? h('ul', { class: 'feed' }, ...d.activity.slice(0, 8).map((a) => h('li', {},
      h('span', { class: 'avatar is-small', 'aria-hidden': 'true' }, userName(a.user).slice(0, 1) || '·'),
      h('span', { class: 'feed-text' }, h('span', {}, a.summary), h('span', { class: 'feed-meta' }, `${userName(a.user)}, ${fmt.rel(a.at)}`)))))
    : empty('Ainda sem atividade.');

  return h('div', { class: 'dash' }, head,
    h('div', { class: 'dash-grid' },
      panel('Para fazer', { cls: 'span-7', sub: d.todo.length ? `${plural(d.todo.length, 'coisa', 'coisas')} à tua espera` : null }, todo),
      panel('Este mês', { cls: 'span-5' }, ledger),
      panel('Visitas e pedidos', { cls: 'span-8' }, charts),
      panel(null, { cls: 'span-4' }, sources),
      panel('Pedidos em andamento', { cls: 'span-4', action: h('a', { class: 'panel-link', href: '#/pedidos' }, 'Ver todos') }, leads),
      panel('Melhorar o site', { cls: 'span-4' }, health),
      panel('Atividade recente', { cls: 'span-4', action: h('a', { class: 'panel-link', href: '#/atividade' }, 'Ver tudo') }, activity)));
}

export function sourceName(k) {
  if (!k || k === 'direto') return 'Direto ou desconhecido';
  if (k.startsWith('tag:')) return `Link marcado: ${k.slice(4)}`;
  return k;
}
