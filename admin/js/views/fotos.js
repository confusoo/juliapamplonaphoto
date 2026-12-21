// Fotografias: the portfolio on the site — upload camera originals, order, hide, describe, choose the cover.
import {
  h, icon, state, api, fmt, toast, btn, iconBtn, empty, pageHead, drawer, field, input, textarea, select, toggle,
  enqueue, afterRun, on, imgSrc, sendFile, trackUpload, plural,
} from '../core.js';

const UNDO_MS = 6000;
let root, gridEl, headSub, dr = null, filter = 'all', off = null;
const uploads = new Map();          // id -> { file, preview, status, progress, error }
const missing = new Set();          // photos the server no longer has
const batch = { total: 0, done: 0, bytes: 0 };

const P = () => state.portfolio;
const projects = () => P().projects.filter((p) => p.gallery !== false); // story-only photos live in their story
const fullIndex = (id) => P().projects.findIndex((p) => p.id === id);
const byId = (id) => P().projects.find((p) => p.id === id);
const categoryLabel = (id) => (P().categories || []).find((c) => c.id === id)?.label || 'Sem categoria';
const newId = () => `foto-${Date.now().toString(36)}-${Math.random().toString(36).slice(2, 6)}`;
const isFeature = (p, which) => { const cur = P()[which === 'hero' ? 'heroImage' : 'aboutImage']; return !!cur && (cur === p.image || cur === p.imageLarge); };

export function mount(el, route) {
  root = el;
  const picker = h('input', { type: 'file', accept: 'image/*', multiple: true, class: 'sr', onchange: (e) => { addFiles(e.target.files); e.target.value = ''; } });
  const add = h('label', { class: 'btn btn-lime' }, picker, icon('upload'), h('span', {}, 'Enviar fotografias'));
  headSub = h('span', {});
  gridEl = h('div', {});
  root.replaceChildren(pageHead('Fotografias', { sub: headSub, actions: [add] }), h('div', { class: 'chips-row' }), gridEl);
  draw();
  off = on('portfolio', () => { draw(); if (dr) drawEditor(dr, dr.photoId); });
  update(route);
}

export function update(route) {
  const id = route.params[0];
  if (id && (!dr || dr.photoId !== id)) openEditor(id);
  if (!id && dr) dr.close();
}

export function unmount() { off?.(); dr?.close(); dr = null; }

function draw(flashId = null) {
  if (!gridEl?.isConnected) return;
  const all = projects();
  const visible = all.filter((p) => p.visible !== false).length;
  headSub.textContent = all.length ? `${visible} no site${all.length - visible ? `, ${all.length - visible} ${all.length - visible === 1 ? 'escondida' : 'escondidas'}` : ''}. Arrasta para mudar a ordem.` : '';
  const cats = P().categories || [];
  const chips = h('div', { class: 'chips', role: 'group', 'aria-label': 'Categoria' },
    ...[['all', 'Todas'], ...cats.map((c) => [c.id, c.label])].map(([k, label]) => h('button', { type: 'button', class: 'chip-btn', 'aria-pressed': String(filter === k), onclick: () => { filter = k; draw(); } },
      label, h('span', { class: 'chip-n' }, String(k === 'all' ? all.length : all.filter((p) => p.category === k).length)))));
  root.querySelector('.chips-row')?.replaceChildren(chips);

  const shown = all.filter((p) => filter === 'all' || p.category === filter);
  const pending = [...uploads.entries()].filter(([id]) => !byId(id)).map(([id, u]) => h('article', { class: 'photo-card is-uploading' },
    h('span', { class: 'photo-thumb' }, h('img', { src: u.preview, alt: '' }), h('span', { class: 'ring', 'data-ring': id }, u.status === 'error' ? '!' : `${Math.round(u.progress * 100)}%`)),
    h('span', { class: 'photo-info' }, h('span', { class: 'photo-title' }, 'Nova fotografia'), h('span', { class: `photo-meta${u.status === 'error' ? ' is-warn' : ''}` }, u.status === 'error' ? u.error : u.progress >= 1 ? 'A preparar as versões para o site…' : 'A enviar…')),
    u.status === 'error' ? h('div', { class: 'photo-tools' }, iconBtn('x', 'Descartar', () => { uploads.delete(id); URL.revokeObjectURL(u.preview); draw(); })) : null));

  let dragId = null;
  const cards = shown.map((p, i) => {
    const hidden = p.visible === false;
    const label = p.title || 'Sem título';
    const src = imgSrc(p.image);
    const card = h('article', { class: `photo-card${hidden ? ' is-hidden' : ''}${p.id === flashId ? ' is-flash' : ''}`, 'data-id': p.id, draggable: 'true' },
      h('a', { class: 'photo-thumb', href: `#/fotos/${encodeURIComponent(p.id)}`, 'aria-label': `Editar ${label}`, draggable: 'false' },
        missing.has(src) ? h('span', { class: 'missing-img' }, icon('alert')) : h('img', { src, alt: '', loading: i > 8 ? 'lazy' : 'eager', decoding: 'async', draggable: 'false',
          onerror: () => { if (!missing.has(src)) { missing.add(src); draw(); } } })),
      h('span', { class: 'photo-info' },
        h('a', { class: 'photo-title', href: `#/fotos/${encodeURIComponent(p.id)}` }, label),
        h('span', { class: 'photo-meta' }, categoryLabel(p.category)),
        h('span', { class: 'photo-tags' },
          isFeature(p, 'hero') ? h('span', { class: 'chip is-good' }, 'Capa') : null,
          isFeature(p, 'about') ? h('span', { class: 'chip is-good' }, 'Sobre') : null,
          hidden ? h('span', { class: 'chip' }, 'Escondida') : null,
          missing.has(src) ? h('span', { class: 'chip is-urgent' }, 'Ficheiro em falta: troca a fotografia') : null,
          !String(p.alt || '').trim() && !hidden ? h('span', { class: 'chip is-warm' }, 'Sem descrição') : null)),
      h('div', { class: 'photo-tools' },
        iconBtn('up', `Subir ${label}`, () => opMove(p.id, shown[i - 1]?.id), { disabled: i === 0 }),
        iconBtn('down', `Descer ${label}`, () => opMove(p.id, shown[i + 1]?.id), { disabled: i === shown.length - 1 }),
        iconBtn(hidden ? 'eyeOff' : 'eye', hidden ? `Mostrar ${label}` : `Esconder ${label}`, () => opToggle(p.id), { 'aria-pressed': String(!hidden) }),
        iconBtn('trash', `Apagar ${label}`, () => opDelete(p.id), { class: 'is-danger' })));
    card.addEventListener('dragstart', (e) => { dragId = p.id; e.dataTransfer.effectAllowed = 'move'; e.dataTransfer.setData('text/plain', p.id); card.classList.add('is-dragging'); });
    card.addEventListener('dragend', () => { card.classList.remove('is-dragging'); dragId = null; });
    card.addEventListener('dragover', (e) => { if (dragId && dragId !== p.id) { e.preventDefault(); card.classList.add('is-target'); } });
    card.addEventListener('dragleave', () => card.classList.remove('is-target'));
    card.addEventListener('drop', (e) => { e.preventDefault(); card.classList.remove('is-target'); if (dragId) opMove(dragId, p.id); });
    return card;
  });
  gridEl.replaceChildren(pending.length || cards.length
    ? h('div', { class: 'photo-grid' }, ...pending, ...cards)
    : empty(filter === 'all' ? 'Ainda não há fotografias.' : 'Nenhuma fotografia nesta categoria.', filter === 'all' ? 'Envia as fotografias originais da câmara: o site prepara as versões para a web.' : ''));
  if (flashId) gridEl.querySelector(`[data-id="${CSS.escape(flashId)}"]`)?.scrollIntoView({ block: 'nearest', behavior: 'smooth' });
}

// ---------- operations (optimistic, then queued) ----------
function opMove(id, targetId) {
  const i = fullIndex(id);
  const to = fullIndex(targetId);
  if (i < 0 || to < 0 || i === to) return;
  const [card] = P().projects.splice(i, 1);
  P().projects.splice(to, 0, card);
  draw(id);
  enqueue({ send: () => api('move', { id, to }) });
}

function opToggle(id) {
  const card = byId(id);
  if (!card) return;
  card.visible = card.visible === false;
  draw();
  enqueue({ send: () => api('toggle', { id }) });
  toast(card.visible === false ? 'Escondida do site' : 'Visível no site', { ms: 1600 });
}

function opDelete(id) {
  const i = fullIndex(id);
  if (i < 0) return;
  const [card] = P().projects.splice(i, 1);
  if (dr?.photoId === id) dr.close();
  draw();
  let undone = false;
  enqueue({ send: () => api('delete', { id }) });
  afterRun(() => toast('Fotografia apagada', { ms: UNDO_MS, action: { label: 'Anular', run: () => {
    if (undone) return;
    undone = true;
    P().projects.splice(Math.min(i, P().projects.length), 0, card);
    draw(id);
    enqueue({ send: () => api('undo', { id }) });
  } } }));
}

function opUpdate(id, fields) {
  const card = byId(id);
  if (!card) return;
  Object.assign(card, fields);
  draw();
  enqueue({ send: () => api('update', { id, fields }) });
}

function opFeature(id, which) {
  const card = byId(id);
  if (!card) return;
  P()[which === 'hero' ? 'heroImage' : 'aboutImage'] = card.imageLarge || card.image;
  draw();
  enqueue({
    send: () => api('set_feature', { id, which }),
    done: () => afterRun(() => toast(which === 'hero' ? 'Agora é a capa do site' : 'Agora está na secção Sobre', {
      ms: UNDO_MS, action: { label: 'Anular', run: () => enqueue({ send: () => api('undo_feature', { which }) }) },
    })),
  });
}

// ---------- uploads (camera originals, untouched; the server makes the web versions) ----------
const batchLabel = (entry) => {
  const pct = Math.round((entry.progress || 0) * 100);
  const n = batch.total > 1 ? `A enviar ${batch.done + 1} de ${batch.total}, ${fmt.mb(batch.bytes)}` : `A enviar ${fmt.mb(entry.file.size)}`;
  return pct >= 100 ? 'A preparar a fotografia…' : `${n}: ${pct}%${batch.bytes > 100 * 1048576 ? ' (melhor com Wi-Fi)' : ''}`;
};

function uploadJob({ action, fields, entry, onDone, onFail }) {
  return {
    label: () => batchLabel(entry),
    send: () => sendFile(action, fields, entry.file, (p) => {
      entry.progress = p;
      const ring = document.querySelector(`[data-ring="${entry.id}"]`);
      if (ring) ring.textContent = p >= 1 ? '…' : `${Math.round(p * 100)}%`;
      toast(batchLabel(entry), { ms: 0 });
    }),
    done: onDone,
    failed: onFail,
  };
}

export function addFiles(fileList) {
  const files = [...fileList];
  if (!files.length) return;
  const max = state.maxUploadMb * 1048576;
  if (batch.done >= batch.total) Object.assign(batch, { total: 0, done: 0, bytes: 0 });
  batch.total += files.length;
  batch.bytes += files.reduce((a, f) => a + f.size, 0);
  const entries = files.map((file) => {
    const id = newId();
    const tooBig = file.size > max;
    const entry = { id, file, preview: URL.createObjectURL(file), status: tooBig ? 'error' : 'waiting', progress: 0, error: tooBig ? `Demasiado grande (máx. ${state.maxUploadMb} MB)` : '' };
    uploads.set(id, entry);
    if (tooBig) batch.done++;
    return entry;
  });
  filter = 'all';
  draw();
  window.scrollTo({ top: 0, behavior: 'smooth' });
  for (const entry of entries.reverse()) {
    if (entry.status === 'error') continue;
    trackUpload(1);
    enqueue(uploadJob({
      action: 'upload', entry, fields: { id: entry.id, title: 'Nova fotografia' },
      onDone: (data) => {
        batch.done++; trackUpload(-1);
        uploads.delete(entry.id);
        URL.revokeObjectURL(entry.preview);
        const card = data.portfolio?.projects.find((p) => p.id === entry.id);
        if (card && fullIndex(entry.id) < 0) P().projects.unshift(card);
        draw(entry.id);
      },
      onFail: (e) => { batch.done++; trackUpload(-1); entry.status = 'error'; entry.error = e.data?.error || 'Não foi possível enviar'; draw(); },
    }));
  }
}

function opReplace(id, file, onState) {
  if (file.size > state.maxUploadMb * 1048576) { toast(`Demasiado grande (máx. ${state.maxUploadMb} MB)`, { tone: 'err' }); return; }
  const entry = { id: `replace-${id}`, file, progress: 0 };
  Object.assign(batch, { total: 1, done: 0, bytes: file.size });
  onState?.('uploading');
  trackUpload(1);
  enqueue(uploadJob({
    action: 'replace', entry, fields: { id },
    onDone: (data) => {
      batch.done = 1; trackUpload(-1);
      const fresh = data.portfolio?.projects.find((p) => p.id === id);
      const i = fullIndex(id);
      if (fresh && i >= 0) P().projects[i] = fresh;
      if (data.portfolio) { P().heroImage = data.portfolio.heroImage; P().aboutImage = data.portfolio.aboutImage; }
      missing.clear();
      onState?.('done');
      draw(id);
      afterRun(() => toast('Fotografia trocada', { ms: UNDO_MS, action: { label: 'Anular', run: () => enqueue({ send: () => api('undo_replace', { id }) }) } }));
    },
    onFail: (e) => { batch.done = 1; trackUpload(-1); onState?.('error', e.data?.error); },
  }));
}

// ---------- editor ----------
function openEditor(id) {
  dr?.close();
  if (!byId(id)) { toast('Esta fotografia já não existe.', { tone: 'err' }); history.replaceState(null, '', '#/fotos'); return; }
  const d = drawer({ title: 'Fotografia', onClose: () => {
    d.flush?.();
    if (dr === d) dr = null;
    if (location.hash.startsWith('#/fotos/')) history.replaceState(null, '', '#/fotos');
  } });
  d.photoId = id;
  dr = d;
  drawEditor(d, id);
}

function drawEditor(d, id) {
  const card = byId(id);
  if (!card) { d.close(); return; }
  if (d.el.contains(document.activeElement) && /^(INPUT|TEXTAREA|SELECT)$/.test(document.activeElement.tagName)) return; // don't redraw under the cursor
  d.setTitle(card.title || 'Fotografia');
  const original = { title: card.title || '', note: card.note || '', category: card.category || '', alt: card.alt || '',
    titleEn: card.titleEn || '', noteEn: card.noteEn || '', altEn: card.altEn || '' };
  const values = { ...original };
  let timer;
  const flush = () => {
    clearTimeout(timer);
    const changed = Object.fromEntries(Object.entries(values).filter(([k, v]) => v !== original[k]));
    if (!Object.keys(changed).length) return;
    Object.assign(original, changed);
    opUpdate(id, changed);
  };
  d.flush = flush;
  const bind = (el, key) => {
    el.addEventListener('input', () => { values[key] = el.value; clearTimeout(timer); timer = setTimeout(flush, 800); });
    el.addEventListener('change', () => { values[key] = el.value; flush(); });
    el.addEventListener('blur', flush);
    return el;
  };
  const photo = h('img', { class: 'editor-photo', src: imgSrc(card.imageLarge || card.image), alt: '' });
  const photoState = h('span', { class: 'photo-state', hidden: true });
  const swap = h('label', { class: 'btn btn-ghost' }, h('input', { type: 'file', accept: 'image/*', class: 'sr', onchange: (e) => {
    const file = e.target.files?.[0];
    e.target.value = '';
    if (!file) return;
    const preview = URL.createObjectURL(file);
    photo.src = preview;
    opReplace(id, file, (phase, error) => {
      photoState.hidden = phase === 'done';
      if (phase === 'uploading') photoState.textContent = 'A enviar…';
      if (phase === 'done') URL.revokeObjectURL(preview);
      if (phase === 'error') { photoState.textContent = error || 'Não foi possível trocar'; photo.src = imgSrc(card.imageLarge || card.image); }
    });
  } }), icon('refresh'), h('span', {}, 'Trocar fotografia'));
  const feature = (which, on, off) => btn(isFeature(card, which) ? on : off, { ic: isFeature(card, which) ? 'check' : 'star', disabled: isFeature(card, which), onclick: () => { opFeature(id, which); drawEditor(d, id); } });
  const cats = select((P().categories || []).map((c) => [c.id, c.label]), values.category);
  const enter = (el) => { el.addEventListener('keydown', (e) => { if (e.key === 'Enter') { e.preventDefault(); el.blur(); } }); return el; };
  d.body.replaceChildren(
    h('div', { class: 'editor-photo-wrap' }, photo, photoState),
    h('div', { class: 'row-wrap' }, swap, feature('hero', 'Capa do site', 'Usar como capa'), feature('about', 'Na secção Sobre', 'Usar na secção Sobre')),
    h('div', { class: 'stack' },
      field('Título', bind(enter(input({ value: values.title, maxlength: 120 })), 'title')),
      field('Legenda', bind(enter(input({ value: values.note, maxlength: 300, placeholder: 'Ex.: Casamento, Costa da Caparica' })), 'note')),
      field('Categoria', bind(cats, 'category'), { hint: 'Decide em que página de serviço a fotografia aparece.' }),
      field('Descrição da imagem', bind(textarea(values.alt, { rows: 3, maxlength: 300, placeholder: 'O que se vê? Ex.: Polvo à lagareiro numa mesa de madeira, com luz de janela.' }), 'alt'),
        { hint: 'Ajuda o Google Imagens e quem usa leitor de ecrã. Uma frase simples chega.', counter: true }),
      h('p', { class: 'muted-note' }, 'Em inglês, para a versão inglesa do site (/en/). Em branco, aparece o texto em português.'),
      field('Título em inglês', bind(enter(input({ value: values.titleEn, maxlength: 120, lang: 'en' })), 'titleEn')),
      field('Legenda em inglês', bind(enter(input({ value: values.noteEn, maxlength: 300, lang: 'en', placeholder: 'Ex.: Wedding, Costa da Caparica' })), 'noteEn')),
      field('Descrição em inglês', bind(textarea(values.altEn, { rows: 2, maxlength: 300, lang: 'en', placeholder: 'Ex.: Octopus with roast potatoes on a wooden table, in window light.' }), 'altEn'), { counter: true }),
      toggle('Mostrar no site', card.visible !== false, () => { opToggle(id); }),
      h('p', { class: 'muted-note' }, `Ficheiro: ${(card.imageLarge || card.image || '').split('/').pop()}`)),
    h('div', { class: 'detail-foot' }, h('button', { type: 'button', class: 'text-danger', onclick: () => { flush(); opDelete(id); } }, icon('trash'), 'Apagar fotografia')));
}
