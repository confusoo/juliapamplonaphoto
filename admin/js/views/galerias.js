// Galerias: private online galleries to deliver a session — upload, order, share, and see the client's favourites.
import {
  h, icon, api, state, fmt, toast, fail, btn, iconBtn, pill, empty, loading, loadError, pageHead, sheet, confirmDialog,
  field, input, textarea, toggle, GALLERY_TONE, copy, sendFile, trackUpload, addDays, plural, firstName, mailtoUrl, emit,
} from '../core.js';

const CONCURRENCY = 3;
let root, g = null, tab = 'fotos';
const passwords = {}; // set in this session, so the share message can include it

export async function mount(el, route) { root = el; await show(route); }
export async function update(route) { await show(route); }

async function show(route) {
  const key = route.params[0];
  if (!key) return listView();
  if (key === 'nova') return createView(route.query);
  tab = ['fotos', 'selecao', 'definicoes'].includes(route.params[1]) ? route.params[1] : 'fotos';
  if (g && String(g.id) === key && root.querySelector('.gal-admin')) { drawTabs(); return; }
  return detail(Number(key));
}

// ---------- list ----------
async function listView() {
  g = null;
  root.replaceChildren(pageHead('Galerias', { actions: [btn('Nova galeria', { kind: 'ink', ic: 'plus', href: '#/galerias/nova' })] }), loading());
  let list;
  try { list = (await api('galleries')).galleries; } catch (e) { root.replaceChildren(loadError(e, listView)); return; }
  const statuses = state.meta?.galleryStatuses || {};
  const cards = list.map((x) => h('a', { class: 'gal-card', href: `#/galerias/${x.id}` },
    h('span', { class: 'gal-cover' }, x.cover ? h('img', { src: x.cover, alt: '', loading: 'lazy', decoding: 'async' }) : icon('images')),
    h('span', { class: 'gal-info' },
      h('span', { class: 'gal-title' }, x.title),
      h('span', { class: 'gal-client' }, x.clientName || 'Sem cliente'),
      h('span', { class: 'gal-stats' },
        pill(statuses[x.status] || x.status, x.expired ? 'muted' : GALLERY_TONE[x.status]),
        h('span', {}, plural(x.photos, 'foto', 'fotos')),
        x.favorites ? h('span', { class: 'with-ic' }, icon('heart'), String(x.favorites)) : null,
        x.views ? h('span', { class: 'with-ic' }, icon('eye'), String(x.views)) : null),
      x.expired ? h('span', { class: 'gal-note is-warn' }, `Expirou a ${fmt.day(x.expiresOn)}`)
        : x.selectionSent ? h('span', { class: 'gal-note is-good' }, `Seleção recebida ${fmt.rel(x.selectionSent)}`)
          : x.expiresOn ? h('span', { class: 'gal-note' }, `Até ${fmt.day(x.expiresOn)}`) : null)));
  root.replaceChildren(
    pageHead('Galerias', { sub: list.length ? 'Entrega as sessões numa página privada: o cliente vê, escolhe favoritas e descarrega.' : null, actions: [btn('Nova galeria', { kind: 'ink', ic: 'plus', href: '#/galerias/nova' })] }),
    list.length ? h('div', { class: 'gal-grid-admin' }, ...cards)
      : empty('Ainda sem galerias.', 'Cria uma galeria, arrasta as fotografias editadas e envia o link ao cliente. Pode ter palavra-passe e data para expirar.', btn('Nova galeria', { kind: 'ink', ic: 'plus', href: '#/galerias/nova' })));
}

// ---------- create ----------
async function createView(query) {
  g = null;
  const leadId = query.get('pedido') || '';
  const clientId = Number(query.get('cliente')) || 0;
  let who = '';
  try {
    if (leadId) { const l = (await api('lead_get', { id: leadId })).lead; who = l.business || l.name; }
    else if (clientId) { const c = (await api('client_get', { id: clientId })).client; who = c.business || c.name; }
  } catch { /* create without the link */ }
  const title = input({ value: who ? `Sessão — ${who}` : '', maxlength: 160, placeholder: 'Ex.: Rita & João — Fonte da Telha', required: true });
  const client = input({ value: who, maxlength: 160, placeholder: 'Nome do cliente' });
  const err = h('p', { class: 'form-error', role: 'alert' });
  const submit = btn('Criar galeria', { kind: 'ink', type: 'submit' });
  const form = h('form', { class: 'panel narrow stack', novalidate: true, onsubmit: async (e) => {
    e.preventDefault();
    submit.disabled = true;
    try {
      const r = await api('gallery_save', { title: title.value, clientName: client.value, leadId, clientId: clientId || null, expiresOn: addDays(60) });
      toast('Galeria criada: agora junta as fotografias');
      location.replace(`#/galerias/${r.gallery.id}`);
    } catch (ex) { err.textContent = ex.data?.error || ex.message; submit.disabled = false; }
  } },
    field('Nome da galeria', title, { hint: 'O cliente vê este nome no topo da galeria.' }),
    field('Cliente', client),
    h('p', { class: 'muted-note' }, 'Fica em rascunho e disponível durante 60 dias depois de publicada (podes mudar).'),
    err, h('div', { class: 'form-actions' }, submit));
  root.replaceChildren(pageHead('Nova galeria', { back: { href: '#/galerias', label: 'Galerias' } }), form);
  title.focus();
}

// ---------- detail ----------
async function detail(id) {
  root.replaceChildren(loading());
  try { g = (await api('gallery_get', { id })).gallery; } catch (e) { root.replaceChildren(loadError(e, () => detail(id))); return; }
  drawDetail();
}

let tabsEl, bodyEl, headEl;
function drawDetail() {
  headEl = h('div', {});
  tabsEl = h('div', { class: 'tabs', role: 'tablist', 'aria-label': 'Galeria' });
  bodyEl = h('div', { class: 'gal-body' });
  root.replaceChildren(h('div', { class: 'gal-admin' }, headEl, tabsEl, bodyEl));
  drawHead();
  drawTabs();
}

function drawHead() {
  const statuses = state.meta?.galleryStatuses || {};
  const published = g.status === 'publicada';
  const publish = btn(published ? 'Despublicar' : 'Publicar', { kind: published ? 'ghost' : 'lime', ic: published ? 'eyeOff' : 'check', onclick: async () => {
    if (!published && !g.photos.length) { toast('Junta primeiro as fotografias.', { tone: 'err' }); return; }
    await saveFields({ status: published ? 'rascunho' : 'publicada' }, published ? 'Galeria em rascunho' : 'Galeria publicada');
    if (!published) share();
  } });
  headEl.replaceChildren(
    pageHead(g.title, { back: { href: '#/galerias', label: 'Galerias' }, sub: g.clientName || null, actions: [
      pill(g.expired ? 'Expirada' : statuses[g.status] || g.status, g.expired ? 'muted' : GALLERY_TONE[g.status]),
      btn('Ver como cliente', { ic: 'ext', href: g.url, attrs: { target: '_blank', rel: 'noopener' } }),
      btn('Partilhar', { ic: 'send', onclick: share }),
      publish] }),
    h('dl', { class: 'gal-facts' },
      ...[
        ['Fotografias', fmt.num(g.photos.length), g.sizeMb ? `${fmt.num(g.sizeMb)} MB` : ''],
        ['Favoritas', fmt.num(g.favorites)],
        ['Visitas', g.views ? fmt.num(g.views) : 'Ainda não aberta', g.views && g.lastViewed ? `a última ${fmt.rel(g.lastViewed)}` : ''],
        ['Descargas', fmt.num(g.downloads)],
        ['Disponível até', g.expiresOn ? fmt.date(g.expiresOn) : 'Sem data'],
        ['Acesso', g.hasPassword ? 'Com palavra-passe' : 'Só com o link'],
      ].map(([k, v, note]) => h('div', {}, h('dt', {}, k), h('dd', {}, v, note ? h('small', {}, note) : '')))));
}

function drawTabs() {
  const tabs = [['fotos', `Fotografias (${g.photos.length})`], ['selecao', `Seleção (${g.favorites})`], ['definicoes', 'Definições']];
  tabsEl.replaceChildren(...tabs.map(([k, label]) => h('a', { role: 'tab', href: `#/galerias/${g.id}${k === 'fotos' ? '' : '/' + k}`, 'aria-selected': String(tab === k), class: tab === k ? 'is-active' : '' }, label)));
  bodyEl.replaceChildren(tab === 'selecao' ? selection() : tab === 'definicoes' ? settings() : photos());
}

async function saveFields(fields, ok) {
  try {
    const r = await api('gallery_save', { id: g.id, ...fields });
    g = r.gallery;
    drawHead(); drawTabs();
    if (ok) toast(ok);
    emit('counts');
    return true;
  } catch (e) { fail(e); return false; }
}

// ---------- photos: upload, order, cover ----------
const uploads = []; // { id, file, preview, progress, error, galleryId }
let pumping = 0;

function photos() {
  const picker = h('input', { type: 'file', accept: 'image/jpeg,image/png,image/webp,image/heic,image/heif', multiple: true, class: 'sr', onchange: (e) => { addFiles(e.target.files); e.target.value = ''; } });
  const drop = h('label', { class: 'dropzone' }, picker, icon('upload'),
    h('span', { class: 'drop-title' }, 'Arrasta as fotografias para aqui'),
    h('span', { class: 'drop-sub' }, `ou carrega para escolher. JPEG das fotos editadas, até ${state.maxUploadMb} MB cada.`));
  ['dragenter', 'dragover'].forEach((ev) => drop.addEventListener(ev, (e) => { if ([...e.dataTransfer.types].includes('Files')) { e.preventDefault(); drop.classList.add('is-over'); } }));
  ['dragleave', 'drop'].forEach((ev) => drop.addEventListener(ev, () => drop.classList.remove('is-over')));
  drop.addEventListener('drop', (e) => { if (e.dataTransfer.files.length) { e.preventDefault(); addFiles(e.dataTransfer.files); } });

  const grid = h('div', { class: 'thumbs', role: 'list', 'aria-label': 'Fotografias da galeria' });
  const coverId = g.coverId || g.photos[0]?.id;
  let dragId = null;
  const tiles = g.photos.map((p, i) => {
    const tile = h('figure', { class: `thumb-tile${p.id === coverId ? ' is-cover' : ''}`, role: 'listitem', draggable: 'true', 'data-id': p.id },
      h('img', { src: p.thumb, alt: p.name, loading: 'lazy', decoding: 'async', width: p.width, height: p.height }),
      h('figcaption', {}, p.name),
      p.favorite ? h('span', { class: 'tile-badge is-fav', title: 'Favorita do cliente' }, icon('heart')) : null,
      p.id === coverId ? h('span', { class: 'tile-badge is-cover' }, 'Capa') : null,
      h('div', { class: 'tile-tools' },
        iconBtn('chevL', 'Mover para trás', () => move(i, i - 1), { disabled: i === 0 }),
        iconBtn('chevR', 'Mover para a frente', () => move(i, i + 1), { disabled: i === g.photos.length - 1 }),
        iconBtn('star', 'Usar como capa', async () => { try { await api('gallery_cover', { gallery: g.id, photo: p.id }); g.coverId = p.id; drawTabs(); toast('Nova capa'); } catch (e) { fail(e); } }),
        iconBtn('trash', 'Apagar fotografia', async () => {
          if (!(await confirmDialog({ title: 'Apagar esta fotografia?', text: `${p.name} sai da galeria.` }))) return;
          try { await api('gallery_photo_delete', { gallery: g.id, photo: p.id }); g.photos = g.photos.filter((x) => x.id !== p.id); g.favorites = g.photos.filter((x) => x.favorite).length; drawHead(); drawTabs(); toast('Fotografia apagada'); } catch (e) { fail(e); }
        })));
    tile.addEventListener('dragstart', (e) => { dragId = p.id; e.dataTransfer.effectAllowed = 'move'; e.dataTransfer.setData('text/plain', String(p.id)); tile.classList.add('is-dragging'); });
    tile.addEventListener('dragend', () => { tile.classList.remove('is-dragging'); dragId = null; });
    tile.addEventListener('dragover', (e) => { if (dragId && dragId !== p.id) { e.preventDefault(); tile.classList.add('is-target'); } });
    tile.addEventListener('dragleave', () => tile.classList.remove('is-target'));
    tile.addEventListener('drop', (e) => {
      e.preventDefault(); tile.classList.remove('is-target');
      const from = g.photos.findIndex((x) => x.id === dragId);
      if (from >= 0) move(from, i);
    });
    return tile;
  });
  const pending = uploads.filter((u) => u.galleryId === g.id).map((u) => h('figure', { class: `thumb-tile is-uploading${u.error ? ' is-error' : ''}`, role: 'listitem' },
    h('img', { src: u.preview, alt: '' }),
    h('figcaption', {}, u.error || u.file.name),
    h('span', { class: 'tile-progress', 'data-up': u.id }, h('span', { style: { '--p': `${Math.round(u.progress * 100)}%` } })),
    u.error ? h('div', { class: 'tile-tools is-visible' },
      iconBtn('refresh', 'Tentar de novo', () => { u.error = ''; u.progress = 0; pump(); drawTabs(); }),
      iconBtn('x', 'Descartar', () => { uploads.splice(uploads.indexOf(u), 1); URL.revokeObjectURL(u.preview); drawTabs(); })) : null));
  grid.append(...pending, ...tiles);
  const left = uploads.filter((u) => u.galleryId === g.id && !u.error).length;
  return h('div', { class: 'stack' },
    drop,
    left ? h('p', { class: 'upload-status', role: 'status' }, `A enviar ${plural(left, 'fotografia', 'fotografias')}… Podes continuar a trabalhar noutras secções.`) : null,
    g.photos.length || pending.length ? h('p', { class: 'muted-note' }, 'Arrasta para mudar a ordem. A estrela escolhe a capa.') : null,
    grid);
}

async function move(from, to) {
  if (to < 0 || to >= g.photos.length || from === to) return;
  const [p] = g.photos.splice(from, 1);
  g.photos.splice(to, 0, p);
  drawTabs();
  try { await api('gallery_reorder', { gallery: g.id, ids: g.photos.map((x) => x.id) }); } catch (e) { fail(e); }
}

function addFiles(list) {
  const max = state.maxUploadMb * 1048576;
  let skipped = 0;
  for (const file of [...list]) {
    if (!/^image\//.test(file.type) && !/\.(jpe?g|png|webp|heic|heif)$/i.test(file.name)) { skipped++; continue; }
    const u = { id: `${Date.now()}-${Math.random().toString(36).slice(2, 7)}`, file, preview: URL.createObjectURL(file), progress: 0, error: file.size > max ? `Demasiado grande (máx. ${state.maxUploadMb} MB)` : '', galleryId: g.id };
    uploads.push(u);
  }
  if (skipped) toast(`${plural(skipped, 'ficheiro ignorado', 'ficheiros ignorados')}: só fotografias.`, { tone: 'err' });
  drawTabs();
  pump();
}

function pump() {
  while (pumping < CONCURRENCY) {
    const u = uploads.find((x) => !x.error && !x.started);
    if (!u) break;
    u.started = true;
    pumping++;
    trackUpload(1);
    sendFile('gallery_upload', { gallery: u.galleryId, name: u.file.name }, u.file, (p) => {
      u.progress = p;
      const bar = document.querySelector(`[data-up="${u.id}"] span`);
      if (bar) bar.style.setProperty('--p', `${Math.round(p * 100)}%`);
    }).then((r) => {
      uploads.splice(uploads.indexOf(u), 1);
      URL.revokeObjectURL(u.preview);
      if (g && g.id === u.galleryId) { g.photos.push(r.photo); g.sizeMb = Math.round((g.sizeMb + r.photo.bytes / 1048576) * 10) / 10; }
    }).catch((e) => {
      u.started = false;
      u.error = e.status === 0 ? 'Sem ligação: tenta de novo' : (e.data?.error || 'Não foi possível enviar');
    }).finally(() => {
      pumping--;
      trackUpload(-1);
      if (g && root.querySelector('.gal-admin') && tab === 'fotos') { drawHead(); drawTabs(); }
      if (!uploads.some((x) => !x.error)) { if (uploads.length) toast('Algumas fotografias não foram enviadas.', { tone: 'err' }); else toast('Fotografias enviadas'); }
      pump();
    });
  }
}

// ---------- the client's selection ----------
function selection() {
  const favs = g.photos.filter((p) => p.favorite);
  if (!g.allowFavorites) return empty('Esta galeria não tem seleção.', 'Liga «O cliente pode escolher favoritas» em Definições.');
  if (!favs.length) return empty('Ainda sem favoritas.', 'Quando o cliente marcar fotografias com o coração, aparecem aqui, com os nomes dos ficheiros prontos a copiar.');
  const names = favs.map((p) => p.name);
  const base = names.map((n) => n.replace(/\.[a-z0-9]+$/i, ''));
  return h('div', { class: 'stack' },
    g.selectionSent
      ? h('div', { class: 'banner is-good' }, icon('heart'), h('div', {}, h('p', {}, `${g.clientName || 'O cliente'} enviou a seleção ${fmt.rel(g.selectionSent)}: ${plural(favs.length, 'fotografia', 'fotografias')}.`), g.selectionNote ? h('blockquote', {}, g.selectionNote) : null))
      : h('div', { class: 'banner' }, icon('heart'), h('p', {}, `${plural(favs.length, 'favorita marcada', 'favoritas marcadas')}. O cliente ainda não carregou em «Enviar seleção».`)),
    h('div', { class: 'row-wrap' },
      btn('Copiar nomes (um por linha)', { ic: 'copy', onclick: () => copy(names.join('\n'), 'Nomes copiados') }),
      btn('Copiar para o Lightroom', { ic: 'copy', onclick: () => copy(base.join(', '), 'Copiado: cola no filtro de texto do Lightroom') })),
    h('div', { class: 'thumbs' }, ...favs.map((p) => h('figure', { class: 'thumb-tile' }, h('img', { src: p.thumb, alt: p.name, loading: 'lazy' }), h('figcaption', {}, p.name), h('span', { class: 'tile-badge is-fav' }, icon('heart'))))));
}

// ---------- settings ----------
function settings() {
  const f = {
    title: input({ value: g.title, maxlength: 160 }),
    clientName: input({ value: g.clientName || '', maxlength: 160 }),
    message: textarea(g.message || '', { rows: 5, maxlength: 3000, placeholder: 'Uma mensagem para o cliente, no topo da galeria. Ex.: Foi um dia lindo! Escolham as vossas favoritas até ao fim do mês.' }),
    expiresOn: input({ type: 'date', value: g.expiresOn || '' }),
  };
  let allowDownload = g.allowDownload, allowFavorites = g.allowFavorites;
  const pw = input({ type: 'text', autocomplete: 'off', maxlength: 100, placeholder: g.hasPassword ? 'Escreve uma nova para mudar' : 'Sem palavra-passe', spellcheck: 'false' });
  const removePw = g.hasPassword ? h('label', { class: 'check-inline' }, h('input', { type: 'checkbox' }), h('span', {}, 'Tirar a palavra-passe')) : null;
  const err = h('p', { class: 'form-error', role: 'alert' });
  const save = btn('Guardar', { kind: 'ink', type: 'submit' });
  const form = h('form', { class: 'panel stack', novalidate: true, onsubmit: async (e) => {
    e.preventDefault();
    const fields = { title: f.title.value, clientName: f.clientName.value, message: f.message.value, expiresOn: f.expiresOn.value, allowDownload, allowFavorites };
    if (removePw?.querySelector('input').checked) fields.password = '';
    else if (pw.value.trim()) { fields.password = pw.value.trim(); passwords[g.id] = fields.password; }
    save.disabled = true;
    err.textContent = '';
    const ok = await saveFields(fields, 'Definições guardadas');
    if (!ok) save.disabled = false;
  } },
    h('div', { class: 'form-grid' }, field('Nome da galeria', f.title), field('Cliente', f.clientName)),
    field('Mensagem para o cliente', f.message),
    h('div', { class: 'form-grid' },
      h('div', { class: 'field' }, h('span', { class: 'field-label' }, 'Disponível até'), f.expiresOn,
        h('div', { class: 'quick' }, ...[['30 dias', 30], ['60 dias', 60], ['90 dias', 90], ['1 ano', 365]].map(([label, n]) => h('button', { type: 'button', class: 'chip-btn', onclick: () => { f.expiresOn.value = addDays(n); } }, label)),
          h('button', { type: 'button', class: 'chip-btn', onclick: () => { f.expiresOn.value = ''; } }, 'Sem data'))),
      h('div', { class: 'field' }, h('span', { class: 'field-label' }, 'Palavra-passe'), pw, removePw, h('span', { class: 'field-hint' }, 'Opcional. Sem ela, entra quem tiver o link (que é privado e difícil de adivinhar).'))),
    toggle('O cliente pode descarregar', allowDownload, (v) => { allowDownload = v; }, 'Fotografia a fotografia ou tudo num ZIP.'),
    toggle('O cliente pode escolher favoritas', allowFavorites, (v) => { allowFavorites = v; }, 'Com o coração; no fim envia-te a seleção.'),
    err, h('div', { class: 'form-actions' }, save));
  const del = h('section', { class: 'panel danger-zone' }, h('div', { class: 'panel-head' }, h('div', {}, h('h2', {}, 'Apagar galeria'), h('p', { class: 'panel-sub' }, 'Apaga as fotografias desta galeria do servidor. O link deixa de funcionar.'))),
    btn('Apagar galeria', { kind: 'danger', ic: 'trash', onclick: async () => {
      if (!(await confirmDialog({ title: `Apagar «${g.title}»?`, text: `${plural(g.photos.length, 'fotografia é apagada', 'fotografias são apagadas')} do servidor. Não dá para desfazer.` }))) return;
      try { await api('gallery_delete', { id: g.id }); toast('Galeria apagada'); location.hash = '#/galerias'; } catch (e) { fail(e); }
    } }));
  return h('div', { class: 'stack' }, form, del);
}

// ---------- share ----------
function share() {
  const name = firstName(g.clientName);
  const pwLine = g.hasPassword ? `\nPalavra-passe: ${passwords[g.id] || '(a que combinámos)'}\n` : '';
  const until = g.expiresOn ? `\nA galeria fica disponível até ${fmt.date(g.expiresOn)}.` : '';
  const msg = `Olá${name ? ' ' + name : ''},\n\nAs fotografias estão prontas! Pode vê-las, escolher as favoritas${g.allowDownload ? ' e descarregar tudo' : ''} aqui:\n${g.url}\n${pwLine}${until}\n\nAté breve,\nJúlia`;
  const text = textarea(msg, { rows: 10, 'aria-label': 'Mensagem' });
  let dlg;
  dlg = sheet('Partilhar a galeria', [
    g.status !== 'publicada' ? h('div', { class: 'banner is-warn' }, icon('alert'), h('p', {}, 'A galeria ainda está em rascunho: publica-a para o cliente a conseguir abrir.')) : null,
    h('div', { class: 'link-row' }, h('code', { class: 'link-box' }, g.url), iconBtn('copy', 'Copiar link', () => copy(g.url, 'Link copiado'))),
    field('Mensagem', text),
  ].filter(Boolean), { wide: true, actions: [
    btn('Copiar mensagem', { ic: 'copy', onclick: () => copy(text.value, 'Mensagem copiada') }),
    btn('WhatsApp', { ic: 'chat', onclick: () => { window.open(`https://wa.me/?text=${encodeURIComponent(text.value)}`, '_blank', 'noopener'); dlg.close(); } }),
    btn('Email', { kind: 'lime', ic: 'mail', onclick: () => { location.href = mailtoUrl('', g.title, text.value); dlg.close(); } }),
  ] });
}
