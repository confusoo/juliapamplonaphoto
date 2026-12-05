// Propostas: write a proposal from a request or a package, send the private link, see when it's opened and answered.
import {
  h, icon, api, state, fmt, toast, fail, btn, iconBtn, pill, empty, loading, loadError, pageHead, sheet, confirmDialog,
  field, input, textarea, select, PROPOSAL_TONE, copy, mailtoUrl, firstName, setGuard, addDays, plural, emit,
} from '../core.js';

let root, ctxRef = null, filter = 'all';

export async function mount(el, route, ctx) {
  root = el; ctxRef = ctx;
  await show(route);
}
export async function update(route) { await show(route); }
export function unmount() { setGuard(null); }

async function show(route) {
  setGuard(null);
  const key = route.params[0];
  if (!key) return listView();
  return editor(key, route.query);
}

// ---------- list ----------
async function listView() {
  root.replaceChildren(pageHead('Propostas', { actions: [btn('Nova proposta', { kind: 'ink', ic: 'plus', href: '#/propostas/nova' })] }), loading());
  let data;
  try { data = await api('proposals'); } catch (e) { root.replaceChildren(loadError(e, listView)); return; }
  const all = data.proposals;
  const statuses = state.meta?.proposalStatuses || {};
  const draw = () => {
    const rows = all.filter((p) => filter === 'all' || p.status === filter);
    const accepted = all.filter((p) => p.status === 'aceite').reduce((a, p) => a + p.total, 0);
    const waiting = all.filter((p) => ['enviada', 'vista'].includes(p.status));
    const chips = h('div', { class: 'chips', role: 'group', 'aria-label': 'Estado' },
      ...[['all', 'Todas'], ...Object.entries(statuses)].map(([k, label]) => h('button', { type: 'button', class: 'chip-btn', 'aria-pressed': String(filter === k), onclick: () => { filter = k; draw(); } },
        label, h('span', { class: 'chip-n' }, String(k === 'all' ? all.length : all.filter((p) => p.status === k).length)))));
    const table = rows.length ? h('div', { class: 'table-wrap' }, h('table', { class: 'table' },
      h('thead', {}, h('tr', {}, h('th', { scope: 'col' }, 'Proposta'), h('th', { scope: 'col' }, 'Estado'), h('th', { scope: 'col', class: 'num' }, 'Total'), h('th', { scope: 'col' }, 'Válida até'), h('th', { scope: 'col' }, 'Atualizada'))),
      h('tbody', {}, ...rows.map((p) => h('tr', { onclick: (e) => { if (!e.target.closest('a')) location.hash = `#/propostas/${p.id}`; } },
        h('td', {}, h('a', { class: 'row-title', href: `#/propostas/${p.id}` }, p.title), h('span', { class: 'row-sub' }, p.clientName || 'Sem cliente')),
        h('td', {}, pill(statuses[p.status] || p.status, PROPOSAL_TONE[p.status]), p.views ? h('span', { class: 'row-sub' }, `aberta ${plural(p.views, 'vez', 'vezes')}`) : null, p.expired ? h('span', { class: 'row-sub is-warn' }, 'expirou') : null),
        h('td', { class: 'num', 'data-label': 'Total' }, fmt.eur(p.total)),
        h('td', { class: 'nowrap', 'data-label': 'Válida até' }, p.validUntil ? fmt.day(p.validUntil) : '—'),
        h('td', { class: 'nowrap', 'data-label': 'Atualizada' }, fmt.rel(p.updated))))))) : empty(all.length ? 'Nenhuma proposta neste estado.' : 'Ainda sem propostas.',
      all.length ? '' : 'Cria uma a partir de um pedido (botão «Nova proposta» no pedido) para vir já preenchida, ou começa aqui.',
      all.length ? null : btn('Nova proposta', { kind: 'ink', ic: 'plus', href: '#/propostas/nova' }));
    root.replaceChildren(
      pageHead('Propostas', { sub: all.length ? `${plural(waiting.length, 'à espera de resposta', 'à espera de resposta')}${accepted ? `, ${fmt.eur(accepted)} aceites` : ''}` : null,
        actions: [btn('Nova proposta', { kind: 'ink', ic: 'plus', href: '#/propostas/nova' })] }),
      all.length ? chips : '', table);
  };
  draw();
}

// ---------- editor ----------
const total = (d) => {
  const sub = d.items.reduce((a, it) => a + (Number(it.qty) || 1) * (Number(it.price) || 0), 0);
  return { sub, discount: Math.min(Number(d.discount) || 0, sub), total: Math.max(0, sub - Math.min(Number(d.discount) || 0, sub)) };
};
const snapshot = (d) => JSON.stringify({ ...d, items: d.items.map(({ name, description, qty, price }) => ({ name, description, qty: Number(qty) || 1, price: Number(price) || 0 })), discount: Number(d.discount) || 0 });

async function editor(key, query) {
  root.replaceChildren(loading());
  let p = null, draft, business;
  try {
    if (key === 'nova') {
      const r = await api('proposal_draft', { leadId: query.get('pedido') || '', clientId: Number(query.get('cliente')) || 0, package: query.get('pacote') || '' });
      draft = r.draft; business = r.business;
    } else {
      const r = await api('proposal_get', { id: Number(key) });
      p = r.proposal; business = r.business;
      draft = { leadId: p.leadId, clientId: p.clientId, clientName: p.clientName, clientEmail: p.clientEmail, title: p.title, intro: p.intro, items: p.items, discount: p.discount, terms: p.terms, validUntil: p.validUntil };
    }
  } catch (e) { root.replaceChildren(loadError(e, () => editor(key, query))); return; }
  draft.items = (draft.items || []).map((it) => ({ ...it }));
  let saved = snapshot(draft); // a new draft only counts as changed once something is typed
  const locked = p && ['aceite', 'recusada'].includes(p.status);
  const dirty = () => !locked && snapshot(draft) !== saved;
  setGuard(() => (dirty() ? 'Há alterações nesta proposta que ainda não foram guardadas.' : ''));

  const statuses = state.meta?.proposalStatuses || {};
  const totalsEl = h('div', { class: 'totals' });
  const preview = h('div', { class: 'paper', 'aria-hidden': 'true' });
  const saveBar = h('div', { class: 'save-bar', hidden: true });

  const sync = () => {
    const t = total(draft);
    totalsEl.replaceChildren(
      t.discount ? h('p', {}, h('span', {}, 'Subtotal'), h('span', {}, fmt.eur(t.sub))) : '',
      t.discount ? h('p', {}, h('span', {}, 'Desconto'), h('span', {}, `−${fmt.eur(t.discount)}`)) : '',
      h('p', { class: 'totals-main' }, h('span', {}, 'Total'), h('strong', {}, fmt.eur(t.total))));
    preview.replaceChildren(
      h('p', { class: 'paper-kicker' }, `Proposta de ${business?.name || 'Júlia Pamplona'}`),
      h('p', { class: 'paper-title' }, draft.title || 'Proposta de fotografia'),
      h('p', { class: 'paper-to' }, draft.clientName ? `Para ${draft.clientName}` : 'Para —'),
      h('ul', { class: 'paper-lines' }, ...draft.items.filter((it) => it.name).map((it) => h('li', {}, h('span', {}, it.name), h('span', {}, (Number(it.price) || 0) * (Number(it.qty) || 1) ? fmt.eur((Number(it.price) || 0) * (Number(it.qty) || 1)) : 'Incluído')))),
      h('p', { class: 'paper-total' }, h('span', {}, 'Total'), h('span', {}, fmt.eur(t.total))));
    saveBar.hidden = !(dirty() || !p); // a new draft can be saved as it is
  };

  const bind = (el, key, num = false) => {
    el.disabled = !!locked;
    el.addEventListener('input', () => { draft[key] = num ? el.value : el.value; sync(); });
    return el;
  };
  const f = {
    clientName: bind(input({ value: draft.clientName || '', maxlength: 160, placeholder: 'Nome ou negócio' }), 'clientName'),
    clientEmail: bind(input({ type: 'email', value: draft.clientEmail || '', maxlength: 160, inputmode: 'email' }), 'clientEmail'),
    title: bind(input({ value: draft.title || '', maxlength: 160 }), 'title'),
    intro: bind(textarea(draft.intro || '', { rows: 6, maxlength: 4000 }), 'intro'),
    discount: bind(input({ type: 'number', min: '0', step: '1', inputmode: 'numeric', value: draft.discount || '', placeholder: '0' }), 'discount', true),
    terms: bind(textarea(draft.terms || '', { rows: 6, maxlength: 6000, placeholder: business?.terms ? '' : 'Ex.: sinal de 30% para reservar a data; o restante no dia da entrega.' }), 'terms'),
    validUntil: bind(input({ type: 'date', value: draft.validUntil || '' }), 'validUntil'),
  };

  // Items
  const itemsEl = h('div', { class: 'items' });
  const drawItems = () => {
    itemsEl.replaceChildren(...draft.items.map((it, i) => {
      const name = input({ value: it.name, maxlength: 120, placeholder: 'Ex.: Sessão de 3 horas', 'aria-label': `Linha ${i + 1}: descrição`, disabled: !!locked });
      const desc = textarea(it.description || '', { rows: 2, maxlength: 600, placeholder: 'Detalhes (opcional)', 'aria-label': `Linha ${i + 1}: detalhes`, disabled: !!locked });
      const qty = input({ type: 'number', min: '1', step: '1', value: it.qty || 1, inputmode: 'numeric', 'aria-label': `Linha ${i + 1}: quantidade`, disabled: !!locked });
      const price = input({ type: 'number', min: '0', step: '1', value: it.price ?? 0, inputmode: 'numeric', 'aria-label': `Linha ${i + 1}: preço em euros`, disabled: !!locked });
      const line = h('span', { class: 'item-total' });
      const paint = () => { const v = (Number(it.qty) || 1) * (Number(it.price) || 0); line.textContent = v ? fmt.eur(v) : 'Incluído'; };
      name.addEventListener('input', () => { it.name = name.value; sync(); });
      desc.addEventListener('input', () => { it.description = desc.value; sync(); });
      qty.addEventListener('input', () => { it.qty = qty.value; paint(); sync(); });
      price.addEventListener('input', () => { it.price = price.value; paint(); sync(); });
      paint();
      const move = (dlt) => { const j = i + dlt; if (j < 0 || j >= draft.items.length) return; [draft.items[i], draft.items[j]] = [draft.items[j], draft.items[i]]; drawItems(); sync(); };
      return h('div', { class: 'item' },
        h('div', { class: 'item-main' }, name, desc),
        h('div', { class: 'item-nums' },
          h('label', {}, h('span', {}, 'Qtd.'), qty),
          h('label', {}, h('span', {}, 'Preço'), h('span', { class: 'with-unit' }, price, h('span', {}, '€'))),
          line),
        locked ? null : h('div', { class: 'item-tools' },
          iconBtn('up', 'Subir linha', () => move(-1), { disabled: i === 0 }),
          iconBtn('down', 'Descer linha', () => move(1), { disabled: i === draft.items.length - 1 }),
          iconBtn('trash', 'Tirar linha', () => { draft.items.splice(i, 1); drawItems(); sync(); })));
    }), draft.items.length ? '' : h('p', { class: 'muted-note' }, 'Ainda sem linhas. Junta um pacote ou uma linha.'));
  };
  drawItems();
  const groups = {};
  for (const pk of state.meta?.packages || []) (groups[pk.serviceName] ||= []).push(pk);
  const pkgSelect = h('select', { 'aria-label': 'Juntar um pacote', disabled: !!locked },
    h('option', { value: '' }, 'Juntar um pacote…'),
    ...Object.entries(groups).map(([g, list]) => h('optgroup', { label: g }, ...list.map((pk) => h('option', { value: pk.id }, `${pk.name}${pk.price ? ` (desde ${fmt.eur(pk.price)})` : ''}`)))));
  pkgSelect.addEventListener('change', async () => {
    const id = pkgSelect.value;
    pkgSelect.value = '';
    if (!id) return;
    try { const r = await api('proposal_item', { package: id }); draft.items.push(r.item); drawItems(); sync(); }
    catch (e) { fail(e); }
  });

  // Status and history (saved proposals), rebuilt on every render so it follows sends and answers.
  const timeline = () => p ? h('ol', { class: 'timeline is-compact' },
    p.answeredAt ? h('li', { class: 'tl-item' }, h('span', { class: 'tl-ic' }, icon(p.status === 'aceite' ? 'check' : 'x')), h('div', { class: 'tl-body' }, h('p', {}, `${p.status === 'aceite' ? 'Aceite' : 'Recusada'} por ${p.answerName}`), p.answerNote ? h('p', { class: 'tl-note' }, p.answerNote) : null, h('p', { class: 'tl-meta' }, fmt.dateTime(p.answeredAt)))) : null,
    p.viewedAt ? h('li', { class: 'tl-item' }, h('span', { class: 'tl-ic' }, icon('eye')), h('div', { class: 'tl-body' }, h('p', {}, `Aberta pelo cliente ${plural(p.views, 'vez', 'vezes')}`), h('p', { class: 'tl-meta' }, `Primeira vez ${fmt.dateTime(p.viewedAt)}`))) : null,
    p.sentAt ? h('li', { class: 'tl-item' }, h('span', { class: 'tl-ic' }, icon('send')), h('div', { class: 'tl-body' }, h('p', {}, 'Enviada'), h('p', { class: 'tl-meta' }, fmt.dateTime(p.sentAt)))) : null,
    h('li', { class: 'tl-item' }, h('span', { class: 'tl-ic' }, icon('doc')), h('div', { class: 'tl-body' }, h('p', {}, 'Criada'), h('p', { class: 'tl-meta' }, fmt.dateTime(p.created))))) : null;

  async function save() {
    const btnEl = saveBar.querySelector('button');
    if (btnEl) btnEl.disabled = true;
    try {
      const body = { ...draft, id: p?.id, items: draft.items.map((it) => ({ ...it, qty: Number(it.qty) || 1, price: Number(it.price) || 0 })), discount: Number(draft.discount) || 0 };
      const r = await api('proposal_save', body);
      saved = snapshot(draft);
      toast('Proposta guardada');
      const created = !p;
      p = r.proposal;
      if (created) {
        // Stay in this editor (a send sheet may be open over it): only the address changes.
        if (ctxRef?.replace) ctxRef.replace(`#/propostas/${p.id}`); else window.history.replaceState(null, '', `#/propostas/${p.id}`);
        render();
      } else sync();
      return p;
    } catch (e) { fail(e); return null; } finally { if (btnEl) btnEl.disabled = false; }
  }
  saveBar.append(h('span', {}, 'Alterações por guardar'), btn('Guardar', { kind: 'lime', onclick: save }));

  const banner = locked
    ? h('div', { class: `banner ${p.status === 'aceite' ? 'is-good' : ''}` }, icon(p.status === 'aceite' ? 'check' : 'alert'),
      h('p', {}, p.status === 'aceite' ? `Aceite por ${p.answerName} a ${fmt.day(p.answeredAt)}. Para mudar valores, faz uma cópia.` : `Recusada a ${fmt.day(p.answeredAt)}. Podes fazer uma cópia para uma nova versão.`),
      btn('Fazer cópia', { onclick: duplicate }))
    : p?.expired ? h('div', { class: 'banner is-warn' }, icon('alert'), h('p', {}, `Esta proposta expirou a ${fmt.day(p.validUntil)}. Muda a data de validade e envia de novo.`))
      : p && ['enviada', 'vista'].includes(p.status) ? h('div', { class: 'banner' }, icon('eye'), h('p', {}, 'O cliente já tem o link: o que guardares aqui aparece logo na página da proposta.')) : null;

  async function duplicate() {
    try { const r = await api('proposal_duplicate', { id: p.id }); toast('Cópia criada'); location.hash = `#/propostas/${r.proposal.id}`; } catch (e) { fail(e); }
  }
  async function ensureSaved() {
    if (!p || dirty()) return save();
    return p;
  }
  async function send() {
    const cur = await ensureSaved();
    if (!cur) return;
    const name = firstName(cur.clientName.split(' — ').pop());
    const msg = `Olá${name ? ' ' + name : ''},\n\nAqui está a proposta «${cur.title}»:\n${cur.url}\n\nPode ver tudo e aceitar diretamente na página. Qualquer dúvida, diga!\n\nAté breve,\n${business?.name || 'Júlia Pamplona'}`;
    const text = textarea(msg, { rows: 9, 'aria-label': 'Mensagem' });
    let dlg;
    const markSent = async () => {
      try { const r = await api('proposal_sent', { id: cur.id }); p = r.proposal; toast('Marcada como enviada'); emit('counts'); render(); } catch (e) { fail(e); }
    };
    dlg = sheet('Enviar a proposta', [
      h('p', { class: 'sheet-text' }, 'O cliente abre a proposta neste link privado e responde lá mesmo. Sabes quando a abre.'),
      h('div', { class: 'link-row' }, h('code', { class: 'link-box' }, cur.url), iconBtn('copy', 'Copiar link', () => copy(cur.url, 'Link copiado'))),
      field('Mensagem', text),
    ], { wide: true, actions: [
      btn('Já enviei de outra forma', { onclick: () => { dlg.close(); markSent(); } }),
      btn('WhatsApp', { ic: 'chat', onclick: () => { window.open(`https://wa.me/?text=${encodeURIComponent(text.value)}`, '_blank', 'noopener'); dlg.close(); markSent(); } }),
      btn('Abrir no email', { kind: 'lime', ic: 'mail', onclick: () => { location.href = mailtoUrl(cur.clientEmail, `Proposta: ${cur.title}`, text.value); dlg.close(); markSent(); } }),
    ] });
  }

  function render() {
    const status = p ? pill(statuses[p.status] || p.status, PROPOSAL_TONE[p.status]) : pill('Por guardar', 'muted');
    const actions = [
      status,
      p ? btn('Pré-visualizar', { ic: 'ext', href: p.url, attrs: { target: '_blank', rel: 'noopener' } }) : null,
      p ? iconBtn('copy', 'Copiar link', () => copy(p.url, 'Link copiado')) : null,
      !locked ? btn(p && p.status !== 'rascunho' ? 'Enviar de novo' : 'Enviar', { kind: 'lime', ic: 'send', onclick: send }) : null,
    ].filter(Boolean);
    const more = p ? h('div', { class: 'editor-more' },
      btn('Fazer cópia', { ic: 'copy', onclick: duplicate }),
      h('button', { type: 'button', class: 'text-danger', onclick: async () => {
        if (!(await confirmDialog({ title: 'Apagar esta proposta?', text: 'O link deixa de funcionar para o cliente. Não dá para desfazer.' }))) return;
        try { await api('proposal_delete', { id: p.id }); setGuard(null); toast('Proposta apagada'); location.hash = '#/propostas'; } catch (e) { fail(e); }
      } }, icon('trash'), 'Apagar proposta')) : null;
    root.replaceChildren(
      pageHead(p ? p.title : 'Nova proposta', { back: { href: '#/propostas', label: 'Propostas' }, sub: p?.clientName || null, actions }),
      banner || '',
      h('div', { class: 'editor-grid' },
        h('div', { class: 'editor-form' },
          h('section', { class: 'panel' }, h('div', { class: 'panel-head' }, h('h2', {}, 'Para quem')),
            h('div', { class: 'form-grid' }, field('Cliente', f.clientName), field('Email', f.clientEmail, { hint: 'Para enviar o link por email.' }))),
          h('section', { class: 'panel' }, h('div', { class: 'panel-head' }, h('h2', {}, 'A proposta')),
            h('div', { class: 'stack' }, field('Título', f.title), field('Introdução', f.intro, { hint: 'Uma linha em branco separa parágrafos.' }))),
          h('section', { class: 'panel' }, h('div', { class: 'panel-head' }, h('h2', {}, 'Valores'), locked ? null : h('div', { class: 'panel-tools' }, pkgSelect, btn('Linha', { ic: 'plus', onclick: () => { draft.items.push({ name: '', description: '', qty: 1, price: 0 }); drawItems(); sync(); itemsEl.querySelector('.item:last-child input')?.focus(); } }))),
            itemsEl,
            h('div', { class: 'items-foot' }, h('label', { class: 'inline-field' }, h('span', {}, 'Desconto'), h('span', { class: 'with-unit' }, f.discount, h('span', {}, '€'))), totalsEl),
            business?.vatNote ? h('p', { class: 'muted-note' }, business.vatNote) : h('p', { class: 'muted-note' }, 'Podes juntar uma nota sobre o IVA em Definições, Negócio.')),
          h('section', { class: 'panel' }, h('div', { class: 'panel-head' }, h('h2', {}, 'Condições')),
            h('div', { class: 'stack' }, field('Condições', f.terms, { hint: 'Sinal, prazos de entrega, deslocações…' }),
              h('div', { class: 'field' }, h('span', { class: 'field-label' }, 'Válida até'), h('div', { class: 'row-wrap' }, f.validUntil,
                ...(locked ? [] : [['15 dias', 15], ['30 dias', 30], ['60 dias', 60]].map(([label, n]) => h('button', { type: 'button', class: 'chip-btn', onclick: () => { f.validUntil.value = addDays(n); draft.validUntil = f.validUntil.value; sync(); } }, label)))))))),
        h('aside', { class: 'editor-side' },
          h('div', { class: 'side-sticky' },
            h('p', { class: 'side-label' }, 'Assim vê o cliente'), preview,
            p ? h('div', { class: 'side-history' }, h('p', { class: 'side-label' }, 'Histórico'), timeline()) : null,
            more))),
      saveBar);
    sync();
  }
  render();
}
