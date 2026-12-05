// Histórias: a session told in several photos, with its own page on the site.
import {
  h, icon, state, api, toast, fail, btn, iconBtn, empty, pageHead, field, input, textarea, select, toggle, pill,
  enqueue, imgSrc, sendFile, trackUpload, slugify, confirmDialog, setGuard, on, plural, fmt,
} from '../core.js';

let root, off = null;
const P = () => state.portfolio;
const byId = (id) => P().projects.find((p) => p.id === id);
const services = () => Object.entries(state.meta?.services || {}).filter(([k]) => k !== 'outro').map(([k, s]) => [k, s.name]);

let ctxRef = null;
export function mount(el, route, ctx) { root = el; ctxRef = ctx; show(route); }
export function update(route) { show(route); }
export function unmount() { off?.(); off = null; setGuard(null); }

function show(route) {
  off?.(); off = null;
  setGuard(null);
  const key = route.params[0];
  if (!key) { listView(); off = on('portfolio', listView); return; }
  const story = key === 'nova' ? null : (P().stories || []).find((s) => s.slug === key);
  if (key !== 'nova' && !story) { root.replaceChildren(pageHead('História', { back: { href: '#/historias', label: 'Histórias' } }), empty('Esta história já não existe.')); return; }
  editor(story);
}

function listView() {
  const stories = P().stories || [];
  root.replaceChildren(
    pageHead('Histórias', { sub: 'Uma sessão contada em várias fotografias, com o seu próprio endereço. Ótimo para o Google e para quem está a decidir.', actions: [btn('Nova história', { kind: 'ink', ic: 'plus', href: '#/historias/nova' })] }),
    stories.length ? h('div', { class: 'story-list' }, ...stories.map((st) => {
      const cover = byId(st.photos[0]);
      return h('a', { class: 'story-row', href: `#/historias/${encodeURIComponent(st.slug)}` },
        h('span', { class: 'story-cover' }, cover ? h('img', { src: imgSrc(cover.image), alt: '', loading: 'lazy' }) : icon('book')),
        h('span', { class: 'story-text' }, h('span', { class: 'story-title' }, st.title),
          h('span', { class: 'story-meta' }, [plural(st.photos.length + (st.more || []).length, 'fotografia', 'fotografias'), st.place, state.meta?.services?.[st.service]?.name].filter(Boolean).join(', '))),
        pill(st.published ? 'Publicada' : 'Rascunho', st.published ? 'good' : 'muted'), icon('chevR'));
    })) : empty('Ainda não há histórias.', 'Escolhe as fotografias de uma sessão, escreve duas ou três frases e publica.', btn('Nova história', { kind: 'ink', ic: 'plus', href: '#/historias/nova' })));
}

function editor(story) {
  const isNew = !story;
  const draft = story ? { ...story, photos: [...story.photos], more: [...(story.more || [])] } : { title: '', slug: '', service: 'casais', place: '', intro: '', note: '', photos: [], more: [], published: false };
  const own = (id) => byId(id)?.gallery === false; // uploaded for this story only
  let slugTouched = !isNew;
  let savedSlug = story?.slug || '';
  const snap = () => JSON.stringify([title.value, slug.value, service.value, place.value, intro.value, note.value, draft.photos, draft.more, published]);
  const err = h('p', { class: 'form-error', role: 'alert' });
  const title = input({ value: draft.title, maxlength: 120, placeholder: 'Ex.: Rita & João, Fonte da Telha' });
  const slug = input({ value: draft.slug, maxlength: 60, autocapitalize: 'off', spellcheck: 'false' });
  title.addEventListener('input', () => { if (!slugTouched) slug.value = slugify(title.value); });
  slug.addEventListener('input', () => { slugTouched = true; });
  const service = select(services(), draft.service);
  const place = input({ value: draft.place, maxlength: 120, placeholder: 'Ex.: Costa da Caparica' });
  const intro = textarea(draft.intro, { rows: 6, maxlength: 1500, placeholder: 'Duas ou três frases sobre a sessão: quem, onde, o que tornou o dia especial.' });
  const note = textarea(draft.note, { rows: 2, maxlength: 400, placeholder: 'Opcional: uma nota curta da Júlia, em destaque.' });
  let published = !!draft.published;
  let saved = null;

  // Main sequence: tap in order; the first is the cover.
  const grid = h('div', { class: 'picker' });
  const mainCount = h('span', {});
  const drawPicker = () => {
    const pool = P().projects.filter((p) => p.visible !== false && (p.gallery !== false || draft.photos.includes(p.id) || draft.more.includes(p.id)));
    mainCount.textContent = `Fotografias principais (${draft.photos.length})`;
    grid.replaceChildren(...pool.map((p) => {
      const n = draft.photos.indexOf(p.id);
      return h('button', { type: 'button', class: `pick${n >= 0 ? ' is-on' : ''}`, 'aria-pressed': String(n >= 0), 'aria-label': `${p.title}${n >= 0 ? `, ${n + 1}.ª` : ''}`,
        onclick: () => {
          if (n >= 0) { draft.photos.splice(n, 1); if (own(p.id)) draft.more.unshift(p.id); }
          else { draft.photos.push(p.id); draft.more = draft.more.filter((id) => id !== p.id); }
          drawPicker(); drawMore();
        } },
        h('img', { src: imgSrc(p.image), alt: '', loading: 'lazy' }),
        n >= 0 ? h('span', { class: 'pick-n' }, n === 0 ? 'Capa' : String(n + 1)) : own(p.id) ? h('span', { class: 'pick-own' }, 'Só aqui') : null);
    }));
  };

  // "Mais fotografias": uploads straight into the story, behind "Ver mais" on the site.
  const moreGrid = h('div', { class: 'picker is-more' });
  const moreCount = h('span', {});
  const pending = new Map();
  const drawMore = () => {
    moreCount.textContent = `Mais fotografias (${draft.more.length})`;
    const tiles = draft.more.map(byId).filter(Boolean).map((p) => h('div', { class: 'pick is-on' },
      h('img', { src: imgSrc(p.image), alt: '', loading: 'lazy' }),
      h('span', { class: 'pick-tools' },
        iconBtn('up', `Passar ${p.title} para as principais`, () => { draft.more = draft.more.filter((x) => x !== p.id); draft.photos.push(p.id); drawMore(); drawPicker(); }),
        iconBtn('x', `Tirar ${p.title} da história`, () => {
          draft.more = draft.more.filter((x) => x !== p.id);
          if (own(p.id)) { // only used here: remove the photo itself (can be undone)
            const i = P().projects.findIndex((x) => x.id === p.id);
            const [card] = P().projects.splice(i, 1);
            enqueue({ send: () => api('delete', { id: p.id }) });
            toast('Fotografia removida', { ms: 6000, action: { label: 'Anular', run: () => {
              P().projects.push(card); draft.more.push(card.id); drawMore();
              enqueue({ send: () => api('undo', { id: card.id }) });
            } } });
          }
          drawMore(); drawPicker();
        }))));
    const waiting = [...pending.entries()].map(([id, u]) => h('div', { class: 'pick' }, h('img', { src: u.preview, alt: '' }), h('span', { class: 'ring', 'data-ring': id }, u.error ? '!' : `${Math.round((u.progress || 0) * 100)}%`)));
    moreGrid.replaceChildren(...tiles, ...waiting);
  };
  const uploadInput = h('input', { type: 'file', accept: 'image/*', multiple: true, class: 'sr', onchange: (e) => { addToStory(e.target.files); e.target.value = ''; } });
  const uploadLabel = h('label', { class: 'btn btn-ghost' }, uploadInput, icon('upload'), h('span', {}, 'Enviar fotografias'));
  const uploadHint = h('p', { class: 'field-hint' });
  const syncUpload = () => {
    uploadInput.disabled = !savedSlug;
    uploadLabel.classList.toggle('is-disabled', !savedSlug);
    uploadHint.textContent = savedSlug ? 'Aparecem só nesta história, no botão «Ver mais fotografias». Podes enviar várias de uma vez.' : 'Guarda a história primeiro; depois podes enviar fotografias só para ela.';
  };
  async function addToStory(files) {
    if (!savedSlug) return;
    for (const file of [...files]) {
      if (file.size > state.maxUploadMb * 1048576) { toast(`${file.name}: demasiado grande (máx. ${state.maxUploadMb} MB)`, { tone: 'err' }); continue; }
      const id = `foto-${Date.now().toString(36)}-${Math.random().toString(36).slice(2, 6)}`;
      const u = { preview: URL.createObjectURL(file), progress: 0 };
      pending.set(id, u);
      drawMore();
      trackUpload(1);
      try {
        const data = await sendFile('upload', { id, title: title.value.trim() || 'Fotografia', gallery: '0', story: savedSlug }, file, (p) => {
          u.progress = p;
          const ring = document.querySelector(`[data-ring="${id}"]`);
          if (ring) ring.textContent = p >= 1 ? '…' : `${Math.round(p * 100)}%`;
        });
        pending.delete(id);
        URL.revokeObjectURL(u.preview);
        const card = data.portfolio.projects.find((p) => p.id === id);
        if (card && !byId(id)) P().projects.push(card);
        P().stories = data.portfolio.stories;
        if (!draft.more.includes(id) && !draft.photos.includes(id)) draft.more.push(id);
      } catch (e) { u.error = true; fail(e, 'Uma fotografia não foi enviada.'); }
      finally { trackUpload(-1); drawMore(); }
    }
    toast('Fotografias enviadas: carrega em Guardar para publicar a ordem.');
  }
  drawPicker(); drawMore(); syncUpload();

  const saveBtn = btn(isNew ? 'Guardar rascunho' : 'Guardar', { kind: 'ink', onclick: save });
  async function save() {
    const body = { title: title.value.trim(), slug: slugify(slug.value || title.value), service: service.value, place: place.value.trim(),
      intro: intro.value, note: note.value.trim(), photos: draft.photos, more: draft.more, published, previous: savedSlug };
    if (!body.title) { err.textContent = 'Dá um título à história.'; title.focus(); return; }
    if (!body.photos.length) { err.textContent = 'Escolhe pelo menos uma fotografia (a primeira é a capa).'; return; }
    err.textContent = '';
    saveBtn.disabled = true;
    try {
      const r = await api('story_save', body);
      state.portfolio = r.portfolio;
      saved = snap();
      const first = !savedSlug;
      savedSlug = body.slug;
      slug.value = body.slug;
      syncUpload();
      toast(published ? 'História publicada' : 'Rascunho guardado');
      if (first || (story && story.slug !== body.slug)) { setGuard(null); const to = `#/historias/${encodeURIComponent(body.slug)}`; if (ctxRef?.replace) ctxRef.replace(to); else history.replaceState(null, '', to); }
      viewLink.hidden = !published;
      viewLink.href = `/historias/${body.slug}`;
    } catch (ex) {
      const why = { 'slug taken': 'Já existe uma história com este endereço.', 'invalid slug': 'O endereço só pode ter letras, números e hífenes.' }[ex.data?.error];
      err.textContent = why || ex.message;
    } finally { saveBtn.disabled = false; }
  }
  const viewLink = h('a', { class: 'btn btn-ghost', href: `/historias/${draft.slug}`, target: '_blank', rel: 'noopener', hidden: !story?.published }, icon('ext'), h('span', {}, 'Ver no site'));
  const del = isNew ? null : h('button', { type: 'button', class: 'text-danger', onclick: async () => {
    if (!(await confirmDialog({ title: `Apagar a história «${story.title}»?`, text: 'As fotografias ficam no portefólio.' }))) return;
    try { const r = await api('story_delete', { slug: savedSlug }); state.portfolio = r.portfolio; setGuard(null); toast('História apagada'); location.hash = '#/historias'; }
    catch (e) { fail(e, 'Não foi possível apagar.'); }
  } }, icon('trash'), 'Apagar história');

  root.replaceChildren(
    pageHead(isNew ? 'Nova história' : story.title, { back: { href: '#/historias', label: 'Histórias' }, actions: [viewLink] }),
    h('div', { class: 'editor-grid is-story' },
      h('div', { class: 'editor-form' },
        h('section', { class: 'panel stack' },
          field('Título', title),
          h('div', { class: 'form-grid' }, field('Endereço', slug, { hint: 'juliapamplonaphoto.com/historias/…' }), field('Serviço', service)),
          field('Local', place),
          field('Texto', intro, { hint: 'Uma linha em branco separa parágrafos.' }),
          field('Nota em destaque', note)),
        h('section', { class: 'panel' }, h('div', { class: 'panel-head' }, h('div', {}, h('h2', {}, mainCount), h('p', { class: 'panel-sub' }, 'A sequência da história. Toca pela ordem em que devem aparecer; a primeira é a capa.'))), grid),
        h('section', { class: 'panel' }, h('div', { class: 'panel-head' }, h('div', {}, h('h2', {}, moreCount), uploadHint), uploadLabel), moreGrid)),
      h('aside', { class: 'editor-side' }, h('div', { class: 'side-sticky stack' },
        toggle('Publicar no site', published, (v) => { published = v; }, 'Antes de publicar nomes de clientes ou fotos de um negócio, confirma que têm autorização.'),
        err, saveBtn, del))));
  saved = snap();
  setGuard(() => (saved !== null && snap() !== saved ? 'Há alterações nesta história que ainda não foram guardadas.' : ''));
  if (isNew) title.focus();
}
