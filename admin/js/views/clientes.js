// Clientes: one card per client, with their requests, proposals and galleries.
import {
  h, icon, api, state, fmt, toast, fail, btn, pill, empty, loading, loadError, pageHead, drawer, confirmDialog,
  field, input, textarea, select, debounce, serviceName, leadStatus, LEAD_TONE, PROPOSAL_TONE, GALLERY_TONE, plural, telUrl,
} from '../core.js';

let root, listEl, clients = null, q = '', dr = null;

export async function mount(el, route) {
  root = el;
  const search = input({ type: 'search', placeholder: 'Procurar nome, negócio, email, cidade…', 'aria-label': 'Procurar clientes', value: q });
  search.addEventListener('input', debounce(() => { q = search.value.trim(); load(); }, 250));
  listEl = h('div', {}, loading('A carregar os clientes…'));
  root.replaceChildren(
    pageHead('Clientes', { sub: 'Quem já trabalhou contigo ou está a caminho.', actions: [btn('Novo cliente', { kind: 'ink', ic: 'plus', href: '#/clientes/novo' })] }),
    h('div', { class: 'filters' }, h('span', { class: 'search-wrap' }, icon('search'), search)),
    listEl);
  await load();
  update(route);
}

export function update(route) {
  const id = route.params[0];
  if (id && (!dr || dr.key !== id)) openClient(id);
  if (!id && dr) dr.close();
}

export function unmount() { dr?.close(); dr = null; }

async function load() {
  try { clients = (await api('clients', { q })).clients; draw(); }
  catch (e) { listEl.replaceChildren(loadError(e, load)); }
}

function draw() {
  if (!listEl.isConnected) return;
  if (!clients.length) {
    listEl.replaceChildren(empty(q ? 'Nenhum cliente encontrado.' : 'Ainda sem clientes.',
      q ? 'Experimenta outra pesquisa.' : 'Cria uma ficha a partir de um pedido (botão «Criar ficha de cliente») ou aqui, à mão.',
      q ? null : btn('Novo cliente', { kind: 'ink', ic: 'plus', href: '#/clientes/novo' })));
    return;
  }
  listEl.replaceChildren(h('div', { class: 'table-wrap' }, h('table', { class: 'table' },
    h('thead', {}, h('tr', {}, ...['Cliente', 'Contacto', 'Cidade', 'Pedidos', 'Propostas', 'Galerias'].map((t, i) => h('th', { scope: 'col', class: i > 2 ? 'num' : '' }, t)), h('th', { scope: 'col', class: 'num' }, 'Aceite'))),
    h('tbody', {}, ...clients.map((c) => h('tr', { onclick: (e) => { if (!e.target.closest('a')) location.hash = `#/clientes/${c.id}`; } },
      h('td', {}, h('a', { class: 'row-title', href: `#/clientes/${c.id}` }, c.name), c.business ? h('span', { class: 'row-sub' }, c.business) : null),
      h('td', {}, c.email ? h('span', { class: 'row-sub' }, c.email) : null, c.phone ? h('span', { class: 'row-sub' }, c.phone) : null),
      h('td', {}, c.city || '—'),
      h('td', { class: 'num', 'data-label': 'Pedidos' }, String(c.leads)), h('td', { class: 'num', 'data-label': 'Propostas' }, String(c.proposals)), h('td', { class: 'num', 'data-label': 'Galerias' }, String(c.galleries)),
      h('td', { class: 'num', 'data-label': 'Aceite' }, c.value ? fmt.eur(c.value) : '—')))))));
}

async function openClient(key) {
  dr?.close();
  const d = drawer({ title: key === 'novo' ? 'Novo cliente' : 'Cliente', onClose: () => {
    if (dr === d) dr = null;
    if (location.hash.startsWith(`#/clientes/${key}`)) history.replaceState(null, '', '#/clientes');
  } });
  d.key = key;
  dr = d;
  if (key === 'novo') { drawClient(d, null); return; }
  d.body.replaceChildren(loading());
  try {
    const r = await api('client_get', { id: Number(key) });
    if (dr === d) drawClient(d, r.client);
  } catch (e) { if (dr === d) d.body.replaceChildren(loadError(e)); }
}

function drawClient(d, c) {
  const isNew = !c;
  const v = c || { name: '', business: '', email: '', phone: '', city: '', service: '', notes: '' };
  d.setTitle(isNew ? 'Novo cliente' : v.name);
  const f = {
    name: input({ value: v.name, maxlength: 120, autocomplete: 'off', required: true }),
    business: input({ value: v.business || '', maxlength: 160 }),
    email: input({ type: 'email', value: v.email || '', maxlength: 160, inputmode: 'email' }),
    phone: input({ type: 'tel', value: v.phone || '', maxlength: 40, inputmode: 'tel' }),
    city: input({ value: v.city || '', maxlength: 120 }),
    service: select([['', '—'], ...Object.entries(state.meta?.services || {}).filter(([k]) => k !== 'outro').map(([k, s]) => [k, s.name])], v.service || ''),
    notes: textarea(v.notes || '', { rows: 4, maxlength: 5000, placeholder: 'Preferências, datas importantes, como gosta de ser contactado…' }),
  };
  const err = h('p', { class: 'form-error', role: 'alert' });
  const save = btn(isNew ? 'Criar cliente' : 'Guardar', { kind: 'ink', type: 'submit' });
  const form = h('form', { class: 'form-grid', novalidate: true, onsubmit: async (e) => {
    e.preventDefault();
    err.textContent = '';
    save.disabled = true;
    try {
      const r = await api('client_save', { id: c?.id, ...Object.fromEntries(Object.entries(f).map(([k, el]) => [k, el.value])) });
      toast(isNew ? 'Cliente criado' : 'Cliente guardado');
      load();
      if (isNew) { d.key = String(r.client.id); history.replaceState(null, '', `#/clientes/${r.client.id}`); }
      drawClient(d, r.client);
    } catch (ex) { err.textContent = ex.data?.error || ex.message; save.disabled = false; }
  } },
    field('Nome', f.name, { cls: 'span-2' }), field('Negócio', f.business), field('Cidade', f.city),
    field('Email', f.email), field('Telefone', f.phone), field('Serviço principal', f.service),
    field('Notas', f.notes, { cls: 'span-2' }), err, h('div', { class: 'form-actions span-2' }, save));

  if (isNew) { d.body.replaceChildren(form); f.name.focus(); return; }

  const quick = h('div', { class: 'contact-actions' },
    c.email ? btn('Email', { ic: 'mail', href: `mailto:${c.email}` }) : null,
    c.phone ? btn('Ligar', { ic: 'phone', href: telUrl(c.phone) }) : null,
    btn('Nova proposta', { ic: 'doc', href: `#/propostas/nova?cliente=${c.id}` }),
    btn('Nova galeria', { ic: 'images', href: `#/galerias/nova?cliente=${c.id}` }));
  const rows = (items, make, none) => items.length ? h('div', { class: 'linked-list' }, ...items.map(make)) : h('p', { class: 'muted-note' }, none);
  const linked = h('div', { class: 'linked' },
    h('div', { class: 'linked-block' }, h('h4', {}, 'Pedidos'), rows(c.leads, (l) => h('a', { class: 'linked-row', href: `#/pedidos/${l.id}` }, icon('inbox'), h('span', {}, h('strong', {}, serviceName(l.service)), h('span', {}, fmt.day(l.created))), pill(leadStatus(l.status), LEAD_TONE[l.status])), 'Sem pedidos ligados.')),
    h('div', { class: 'linked-block' }, h('h4', {}, 'Propostas'), rows(c.proposals, (p) => h('a', { class: 'linked-row', href: `#/propostas/${p.id}` }, icon('doc'), h('span', {}, h('strong', {}, p.title), h('span', {}, fmt.eur(p.total))), pill(state.meta?.proposalStatuses?.[p.status] || p.status, PROPOSAL_TONE[p.status])), 'Sem propostas.')),
    h('div', { class: 'linked-block' }, h('h4', {}, 'Galerias'), rows(c.galleries, (g) => h('a', { class: 'linked-row', href: `#/galerias/${g.id}` }, icon('images'), h('span', {}, h('strong', {}, g.title), h('span', {}, plural(g.photos, 'fotografia', 'fotografias'))), pill(state.meta?.galleryStatuses?.[g.status] || g.status, GALLERY_TONE[g.status])), 'Sem galerias.')));
  const del = h('button', { type: 'button', class: 'text-danger', onclick: async () => {
    if (!(await confirmDialog({ title: `Apagar a ficha de ${c.name}?`, text: 'Os pedidos, propostas e galerias ficam, só deixam de estar ligados a esta ficha.' }))) return;
    try { await api('client_delete', { id: c.id }); d.close(); load(); toast('Ficha apagada'); } catch (e) { fail(e); }
  } }, icon('trash'), 'Apagar ficha');
  d.body.replaceChildren(
    h('div', { class: 'detail-head' }, h('p', { class: 'detail-kicker' }, h('span', {}, `Cliente desde ${fmt.day(c.created)}`)), h('h3', { class: 'detail-name' }, c.name), c.business ? h('p', { class: 'detail-business' }, c.business) : null),
    quick,
    h('section', { class: 'detail-section' }, linked),
    h('section', { class: 'detail-section' }, h('h4', {}, 'Ficha'), form),
    h('div', { class: 'detail-foot' }, del));
}
