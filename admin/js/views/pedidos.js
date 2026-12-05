// Pedidos: every quote request on a board (drag between stages) or in a list, with the full story in a side panel.
import {
  h, icon, api, state, fmt, toast, fail, btn, iconBtn, pill, empty, loading, loadError, pageHead, drawer, sheet, confirmDialog,
  field, input, textarea, select, debounce, serviceName, leadStatus, userName, LEAD_TONE, PROPOSAL_TONE, GALLERY_TONE,
  fillTemplate, mailtoUrl, waUrl, telUrl, copy, todayYmd, addDays, plural, emit,
} from '../core.js';

const OPEN_COLUMNS = ['novo', 'respondido', 'proposta', 'marcado', 'concluido'];
const CLOSED_COLUMNS = ['perdido', 'arquivado'];
const EVENT_ICON = { nota: 'note', estado: 'refresh', valor: 'euro', seguimento: 'calendar', email: 'mail', whatsapp: 'chat', proposta: 'doc', galeria: 'images', cliente: 'users' };

let root, ctxRef, data = null, boardEl, countsEl, dr = null, templates = null;
const filters = { q: '', service: '', closed: false, list: 'open' };
let view = localStorage.getItem('painel:pedidos:view') || (matchMedia('(max-width: 959px)').matches ? 'list' : 'board');

export async function mount(el, route, ctx) {
  root = el; ctxRef = ctx;
  ctx?.refreshCounts?.(); // the tab badge agrees with the list
  const search = input({ type: 'search', placeholder: 'Procurar nome, email, negócio…', 'aria-label': 'Procurar pedidos', value: filters.q });
  search.addEventListener('input', debounce(() => { filters.q = search.value.trim(); load(); }, 250));
  const service = select([['', 'Todos os serviços'], ...Object.entries(state.meta?.services || {}).map(([k, v]) => [k, v.name])], filters.service, { 'aria-label': 'Filtrar por serviço' });
  service.addEventListener('change', () => { filters.service = service.value; load(); });
  const toggles = h('div', { class: 'seg', role: 'group', 'aria-label': 'Vista' },
    ...[['board', 'Quadro', 'board'], ['list', 'Lista', 'list']].map(([v, label, ic]) => h('button', { type: 'button', 'aria-pressed': String(view === v), onclick: (e) => {
      view = v; localStorage.setItem('painel:pedidos:view', v);
      e.currentTarget.parentNode.querySelectorAll('button').forEach((b) => b.setAttribute('aria-pressed', String(b === e.currentTarget)));
      draw();
    } }, icon(ic), h('span', {}, label))));
  const closed = h('label', { class: 'check-inline' }, h('input', { type: 'checkbox', checked: filters.closed, onchange: (e) => { filters.closed = e.target.checked; draw(); } }), h('span', {}, 'Mostrar fechados'));
  countsEl = h('span', {});
  boardEl = h('div', { class: 'leads-area' }, loading('A carregar os pedidos…'));
  root.replaceChildren(
    pageHead('Pedidos', { sub: countsEl, actions: [toggles, btn('Formulário', { ic: 'ext', href: '/pedir-orcamento', attrs: { target: '_blank', rel: 'noopener' } })] }),
    h('div', { class: 'filters' }, h('span', { class: 'search-wrap' }, icon('search'), search), service, closed),
    boardEl);
  await load();
  if (route.params[0]) openLead(route.params[0]);
}

export function update(route) {
  const id = route.params[0];
  if (id && (!dr || dr.id !== id)) openLead(id);
  if (!id && dr) dr.close();
}

export function unmount() { dr?.close(); dr = null; }

async function load() {
  try {
    data = await api('leads', { q: filters.q, service: filters.service });
    draw();
  } catch (e) {
    if (!data) boardEl.replaceChildren(loadError(e, load)); else fail(e, 'Não foi possível atualizar.');
  }
}

function draw() {
  if (!data || !boardEl.isConnected) return;
  const open = data.leads.filter((l) => (state.meta?.openStatuses || []).includes(l.status)).length;
  const fresh = data.leads.filter((l) => l.status === 'novo').length;
  countsEl.textContent = data.leads.length ? `${plural(open, 'pedido', 'pedidos')} em andamento${fresh ? `, ${plural(fresh, 'novo', 'novos')}` : ''}` : '';
  if (!data.leads.length) {
    boardEl.replaceChildren(empty(filters.q || filters.service ? 'Nenhum pedido encontrado.' : 'Ainda não há pedidos.',
      filters.q || filters.service ? 'Experimenta outra pesquisa.' : 'Os pedidos do formulário do site aparecem aqui, com aviso por email se o definires.',
      filters.q || filters.service ? null : btn('Ver o formulário', { ic: 'ext', href: '/pedir-orcamento', attrs: { target: '_blank', rel: 'noopener' } })));
    return;
  }
  boardEl.replaceChildren(view === 'board' ? board() : list());
}

// ---------- board ----------
function followChip(l) {
  if (!l.followUp) return null;
  const today = todayYmd();
  if (l.followUp < today) return h('span', { class: 'chip is-urgent' }, icon('calendar'), `Lembrete atrasado, ${fmt.day(l.followUp)}`);
  if (l.followUp === today) return h('span', { class: 'chip is-urgent' }, icon('calendar'), 'Lembrete hoje');
  return h('span', { class: 'chip' }, icon('calendar'), `Lembrete ${fmt.day(l.followUp)}`);
}

function card(l) {
  const el = h('article', { class: `lead-card${l.status === 'novo' ? ' is-new' : ''}`, draggable: 'true', 'data-id': l.id },
    h('a', { href: `#/pedidos/${l.id}`, class: 'lead-card-link', draggable: 'false' },
      h('span', { class: 'lc-name' }, l.business || l.name),
      h('span', { class: 'lc-sub' }, l.business ? `${l.name}, ${serviceName(l.service)}` : serviceName(l.service)),
      h('span', { class: 'lc-foot' },
        h('span', { class: 'lc-age' }, fmt.rel(l.created)),
        l.notes ? h('span', { class: 'lc-notes', title: plural(l.notes, 'nota', 'notas') }, icon('note'), String(l.notes)) : null,
        l.quote ? h('span', { class: 'lc-value' }, fmt.eur(l.quote)) : null),
      (l.followUp || l.tags.length) ? h('span', { class: 'lc-chips' }, followChip(l), ...l.tags.map((t) => h('span', { class: 'chip is-tag' }, t))) : null));
  el.addEventListener('dragstart', (e) => { e.dataTransfer.setData('text/plain', l.id); e.dataTransfer.effectAllowed = 'move'; el.classList.add('is-dragging'); });
  el.addEventListener('dragend', () => el.classList.remove('is-dragging'));
  return el;
}

function board() {
  const cols = filters.closed ? [...OPEN_COLUMNS, ...CLOSED_COLUMNS] : OPEN_COLUMNS;
  return h('div', { class: 'board', role: 'list', 'aria-label': 'Pedidos por estado' }, ...cols.map((status) => {
    const leads = data.leads.filter((l) => l.status === status);
    const sum = leads.reduce((a, l) => a + (l.quote || 0), 0);
    const body = h('div', { class: 'col-body' }, ...(leads.length ? leads.map(card) : [h('p', { class: 'col-empty' }, status === 'novo' ? 'Sem pedidos novos.' : 'Arrasta um pedido para aqui.')]));
    const col = h('section', { class: `col col-${status}`, role: 'listitem', 'aria-label': `${leadStatus(status)}: ${leads.length}`, 'data-status': status },
      h('header', { class: 'col-head' }, h('span', { class: `col-dot is-${LEAD_TONE[status]}`, 'aria-hidden': 'true' }), h('h2', {}, leadStatus(status)), h('span', { class: 'col-count' }, String(leads.length)), sum ? h('span', { class: 'col-sum' }, fmt.eur(sum)) : null),
      body);
    col.addEventListener('dragover', (e) => { e.preventDefault(); e.dataTransfer.dropEffect = 'move'; col.classList.add('is-over'); });
    col.addEventListener('dragleave', (e) => { if (!col.contains(e.relatedTarget)) col.classList.remove('is-over'); });
    col.addEventListener('drop', (e) => { e.preventDefault(); col.classList.remove('is-over'); moveLead(e.dataTransfer.getData('text/plain'), status); });
    return col;
  }));
}

async function moveLead(id, status) {
  const lead = data.leads.find((l) => l.id === id);
  if (!lead || lead.status === status) return;
  const before = lead.status;
  lead.status = status;
  draw();
  try {
    const r = await api('lead_update', { id, status });
    mergeLead(r.lead);
    toast(`${lead.business || lead.name}: ${leadStatus(status)}`, { action: { label: 'Anular', run: () => moveLead(id, before) } });
    emit('counts');
  } catch (e) { lead.status = before; draw(); fail(e); }
}

// ---------- list ----------
function list() {
  const chips = [['open', 'Em andamento'], ['all', 'Todos'], ...Object.entries(state.meta?.leadStatuses || {})];
  const open = state.meta?.openStatuses || [];
  const rows = data.leads.filter((l) => filters.list === 'all' || (filters.list === 'open' ? open.includes(l.status) : l.status === filters.list));
  const bar = h('div', { class: 'chips', role: 'group', 'aria-label': 'Estado' }, ...chips.map(([k, label]) => {
    const n = data.leads.filter((l) => k === 'all' || (k === 'open' ? open.includes(l.status) : l.status === k)).length;
    return h('button', { type: 'button', class: 'chip-btn', 'aria-pressed': String(filters.list === k), onclick: () => { filters.list = k; draw(); } }, label, h('span', { class: 'chip-n' }, String(n)));
  }));
  const table = rows.length ? h('div', { class: 'table-wrap' }, h('table', { class: 'table leads-table' },
    h('thead', {}, h('tr', {}, h('th', { scope: 'col' }, 'Pedido'), h('th', { scope: 'col' }, 'Estado'), h('th', { scope: 'col', class: 'num' }, 'Valor'), h('th', { scope: 'col' }, 'Recebido'), h('th', { scope: 'col' }, 'Lembrete'))),
    h('tbody', {}, ...rows.map((l) => h('tr', { class: l.status === 'novo' ? 'is-new' : '', onclick: (e) => { if (!e.target.closest('a')) location.hash = `#/pedidos/${l.id}`; } },
      h('td', {}, h('a', { href: `#/pedidos/${l.id}`, class: 'row-title' }, l.business || l.name), h('span', { class: 'row-sub' }, `${l.business ? l.name + ', ' : ''}${serviceName(l.service)}`)),
      h('td', {}, pill(leadStatus(l.status), LEAD_TONE[l.status])),
      h('td', { class: 'num', 'data-label': 'Valor' }, l.quote ? fmt.eur(l.quote) : '—'),
      h('td', { class: 'nowrap', 'data-label': 'Recebido' }, fmt.rel(l.created)),
      h('td', {}, followChip(l))))))) : empty('Nenhum pedido neste estado.');
  return h('div', {}, bar, table);
}

function mergeLead(full) {
  if (!data || !full) return;
  const i = data.leads.findIndex((l) => l.id === full.id);
  const summary = { ...full };
  delete summary.events; delete summary.proposals; delete summary.galleries; delete summary.client;
  if (i >= 0) data.leads[i] = { ...data.leads[i], ...summary }; else data.leads.unshift(summary);
  draw();
}

// ---------- the side panel ----------
async function openLead(id) {
  if (dr && dr.id === id) return;
  dr?.close();
  const d = drawer({ title: 'Pedido', onClose: () => {
    if (dr === d) dr = null;
    if (location.hash.startsWith(`#/pedidos/${id}`)) history.replaceState(null, '', '#/pedidos');
  } });
  d.id = id;
  dr = d;
  d.body.replaceChildren(loading());
  try {
    const r = await api('lead_get', { id });
    if (dr !== d) return;
    drawLead(d, r.lead);
  } catch (e) {
    if (dr === d) d.body.replaceChildren(loadError(e, () => { dr = null; d.close(); openLead(id); }));
  }
}

async function getTemplates() {
  if (templates) return templates;
  try { templates = (await api('settings')).templates; } catch { templates = {}; }
  return templates;
}

function drawLead(d, lead) {
  const scroll = d.body.scrollTop;
  d.setTitle(lead.business || lead.name);
  const refresh = (r) => { if (r?.lead) { mergeLead(r.lead); drawLead(d, r.lead); } };
  const save = async (fields, ok) => {
    try { const r = await api('lead_update', { id: lead.id, ...fields }); refresh(r); if (ok) toast(ok); if ('status' in fields) emit('counts'); }
    catch (e) { fail(e); drawLead(d, lead); }
  };

  // Heading
  const status = select(Object.entries(state.meta?.leadStatuses || {}), lead.status, { 'aria-label': 'Estado do pedido', class: 'status-select' });
  status.addEventListener('change', () => save({ status: status.value }, `Estado: ${leadStatus(status.value)}`));
  const head = h('div', { class: 'detail-head' },
    h('p', { class: 'detail-kicker' }, h('span', {}, lead.ref), h('span', {}, `recebido ${fmt.dateTime(lead.created)}`)),
    h('h3', { class: 'detail-name' }, lead.name),
    lead.business ? h('p', { class: 'detail-business' }, lead.business) : null,
    h('div', { class: 'detail-status' }, h('label', { class: 'inline-field' }, h('span', {}, 'Estado'), status),
      lead.repliedAt ? h('span', { class: 'muted-note' }, icon('check'), `Respondido ${fmt.rel(lead.repliedAt)}`) : null));

  // Contact
  const actions = h('div', { class: 'contact-actions' },
    btn('Responder por email', { kind: lead.status === 'novo' ? 'lime' : 'ink', ic: 'mail', onclick: () => compose(d, lead, 'email', refresh) }),
    lead.phone ? btn('WhatsApp', { ic: 'chat', onclick: () => compose(d, lead, 'whatsapp', refresh) }) : null,
    lead.phone ? btn('Ligar', { ic: 'phone', href: telUrl(lead.phone) }) : null,
    iconBtn('copy', 'Copiar email', () => copy(lead.email, 'Email copiado')));

  // Facts
  const pkg = (state.meta?.packages || []).find((p) => p.id === lead.package);
  const facts = [
    ['Serviço', serviceName(lead.service)], ['Pacote', pkg?.name], ['Email', h('a', { href: `mailto:${lead.email}` }, lead.email)],
    ['Telefone', lead.phone && h('a', { href: telUrl(lead.phone) }, lead.phone)], ['Local', lead.place], ['Data pretendida', lead.date],
    ['Pratos', lead.dishes], ['História que viu', lead.story && h('a', { href: `/historias/${lead.story}`, target: '_blank', rel: 'noopener' }, state.meta?.storyTitles?.[lead.story] || lead.story)],
    ['Chegou por', lead.source],
  ].filter(([, v]) => v);
  const factsEl = h('dl', { class: 'facts' }, ...facts.flatMap(([k, v]) => [h('dt', {}, k), h('dd', {}, v)]));

  // Deal: value, reminder, tags
  const quote = input({ type: 'number', inputmode: 'numeric', min: '0', step: '1', value: lead.quote ?? '', placeholder: '—', 'aria-label': 'Valor orçado em euros' });
  quote.addEventListener('change', () => save({ quote: quote.value.trim() }, quote.value.trim() ? 'Valor guardado' : 'Valor apagado'));
  const follow = input({ type: 'date', value: lead.followUp || '', 'aria-label': 'Lembrete' });
  follow.addEventListener('change', () => save({ followUp: follow.value }, follow.value ? `Lembrete para ${fmt.day(follow.value)}` : 'Lembrete apagado'));
  const quick = h('div', { class: 'quick' },
    ...[['Amanhã', 1], ['Daqui a 3 dias', 3], ['Daqui a 1 semana', 7]].map(([label, n]) => h('button', { type: 'button', class: 'chip-btn', onclick: () => save({ followUp: addDays(n) }, `Lembrete para ${fmt.day(addDays(n))}`) }, label)),
    lead.followUp ? h('button', { type: 'button', class: 'chip-btn', onclick: () => save({ followUp: '' }, 'Lembrete apagado') }, 'Sem lembrete') : null);
  const tagInput = input({ placeholder: 'Nova etiqueta e Enter', 'aria-label': 'Nova etiqueta', maxlength: 30 });
  tagInput.addEventListener('keydown', (e) => {
    if (e.key !== 'Enter') return;
    e.preventDefault();
    const t = tagInput.value.trim();
    if (t && !lead.tags.includes(t)) save({ tags: [...lead.tags, t] });
  });
  const tags = h('div', { class: 'tags' }, ...lead.tags.map((t) => h('span', { class: 'chip is-tag' }, t,
    h('button', { type: 'button', class: 'chip-x', 'aria-label': `Tirar etiqueta ${t}`, onclick: () => save({ tags: lead.tags.filter((x) => x !== t) }) }, icon('x')))), tagInput);
  const deal = h('div', { class: 'deal' },
    h('label', { class: 'field' }, h('span', { class: 'field-label' }, 'Valor orçado'), h('span', { class: 'with-unit' }, quote, h('span', {}, '€'))),
    h('div', { class: 'field' }, h('label', { class: 'field-label', for: 'lead-follow' }, 'Lembrete para voltar a falar'), follow, quick),
    h('div', { class: 'field' }, h('span', { class: 'field-label' }, 'Etiquetas'), tags));
  follow.id = 'lead-follow';

  // Links: client, proposals, galleries
  const linked = h('div', { class: 'linked' },
    h('div', { class: 'linked-block' }, h('h4', {}, 'Cliente'),
      lead.client
        ? h('a', { class: 'linked-row', href: `#/clientes/${lead.client.id}` }, icon('users'), h('span', {}, h('strong', {}, lead.client.name), lead.client.business ? h('span', {}, lead.client.business) : null), icon('chevR'))
        : btn('Criar ficha de cliente', { ic: 'plus', onclick: async () => {
          try { const r = await api('lead_to_client', { id: lead.id }); refresh(r); toast('Ficha de cliente criada'); } catch (e) { fail(e); }
        } })),
    h('div', { class: 'linked-block' }, h('h4', {}, 'Propostas'),
      ...lead.proposals.map((p) => h('a', { class: 'linked-row', href: `#/propostas/${p.id}` }, icon('doc'), h('span', {}, h('strong', {}, p.title), h('span', {}, fmt.eur(p.total))), pill(state.meta?.proposalStatuses?.[p.status] || p.status, PROPOSAL_TONE[p.status]))),
      btn('Nova proposta', { ic: 'plus', kind: lead.status === 'respondido' && !lead.proposals.length ? 'lime' : 'ghost', href: `#/propostas/nova?pedido=${encodeURIComponent(lead.id)}` })),
    h('div', { class: 'linked-block' }, h('h4', {}, 'Galerias'),
      ...lead.galleries.map((g) => h('a', { class: 'linked-row', href: `#/galerias/${g.id}` }, icon('images'), h('span', {}, h('strong', {}, g.title), h('span', {}, plural(g.photos, 'fotografia', 'fotografias'))), pill(state.meta?.galleryStatuses?.[g.status] || g.status, GALLERY_TONE[g.status]))),
      btn('Nova galeria', { ic: 'plus', href: `#/galerias/nova?pedido=${encodeURIComponent(lead.id)}` })));

  // Notes and history
  const note = textarea('', { rows: 3, placeholder: 'Escrever uma nota (só vocês a veem)…', 'aria-label': 'Nova nota', maxlength: 5000 });
  const addNote = btn('Guardar nota', { kind: 'ink', onclick: async () => {
    if (!note.value.trim()) { note.focus(); return; }
    addNote.disabled = true;
    try { refresh(await api('lead_note', { id: lead.id, text: note.value })); toast('Nota guardada'); }
    catch (e) { fail(e); addNote.disabled = false; }
  } });
  const timeline = h('ol', { class: 'timeline' },
    ...lead.events.map((ev) => h('li', { class: `tl-item is-${ev.type}` },
      h('span', { class: 'tl-ic' }, icon(EVENT_ICON[ev.type] || 'clock')),
      h('div', { class: 'tl-body' }, h('p', { class: ev.type === 'nota' ? 'tl-note' : '' }, ev.body), h('p', { class: 'tl-meta' }, [userName(ev.user), fmt.dateTime(ev.at)].filter(Boolean).join(', '))))),
    h('li', { class: 'tl-item' }, h('span', { class: 'tl-ic' }, icon('inbox')), h('div', { class: 'tl-body' }, h('p', {}, 'Pedido recebido pelo site'), h('p', { class: 'tl-meta' }, fmt.dateTime(lead.created)))));

  const del = h('button', { type: 'button', class: 'text-danger', onclick: async () => {
    if (!(await confirmDialog({ title: `Apagar o pedido de ${lead.name}?`, text: 'O pedido, as notas e o histórico desaparecem. Não dá para desfazer.' }))) return;
    try {
      await api('lead_delete', { id: lead.id });
      data.leads = data.leads.filter((l) => l.id !== lead.id);
      d.close(); draw(); toast('Pedido apagado'); emit('counts');
    } catch (e) { fail(e); }
  } }, icon('trash'), 'Apagar pedido');

  d.body.replaceChildren(
    head, actions, factsEl,
    lead.message ? h('section', { class: 'detail-section' }, h('h4', {}, 'Mensagem'), h('p', { class: 'message' }, lead.message)) : '',
    h('section', { class: 'detail-section' }, h('h4', {}, 'Negócio'), deal),
    h('section', { class: 'detail-section' }, linked),
    h('section', { class: 'detail-section' }, h('h4', {}, 'Notas e histórico'), h('div', { class: 'note-box' }, note, addNote), timeline),
    h('div', { class: 'detail-foot' }, del));
  d.body.scrollTop = scroll;
}

/** Write the reply (from the service's template), then open it in the email app or WhatsApp. */
async function compose(d, lead, channel, refresh) {
  const t = (await getTemplates())[lead.service] || (await getTemplates()).outro || { subject: 'O seu pedido', body: 'Olá {nome},\n\n' };
  const subject = input({ value: fillTemplate(t.subject, lead), 'aria-label': 'Assunto' });
  const body = textarea(fillTemplate(t.body, lead), { rows: 12, 'aria-label': 'Mensagem' });
  let dlg;
  const sent = async () => {
    try { refresh(await api('lead_replied', { id: lead.id, channel })); emit('counts'); } catch { /* the reply itself already left */ }
  };
  const openBtn = channel === 'email'
    ? btn('Abrir no email', { kind: 'lime', ic: 'mail', onclick: () => { location.href = mailtoUrl(lead.email, subject.value, body.value); dlg.close(); sent(); toast('Marcado como respondido'); } })
    : btn('Abrir no WhatsApp', { kind: 'lime', ic: 'chat', onclick: () => { window.open(waUrl(lead.phone, body.value), '_blank', 'noopener'); dlg.close(); sent(); toast('Marcado como respondido'); } });
  dlg = sheet(channel === 'email' ? `Responder a ${lead.name}` : `WhatsApp para ${lead.name}`, [
    h('p', { class: 'sheet-text' }, channel === 'email' ? `Para ${lead.email}. O texto vem do modelo de ${serviceName(lead.service)} (muda-o em Definições).` : `Para ${lead.phone}. Revê o texto antes de enviar.`),
    channel === 'email' ? field('Assunto', subject) : null,
    field('Mensagem', body),
  ].filter(Boolean), { wide: true, actions: [btn('Copiar texto', { ic: 'copy', onclick: () => copy(channel === 'email' ? `${subject.value}\n\n${body.value}` : body.value, 'Texto copiado') }), openBtn] });
}
