// Painel — phone-first dashboard. No build step, no dependencies.
(() => {
  'use strict';

  const boot = JSON.parse(document.getElementById('boot').textContent || '{}');
  const app = document.getElementById('app');
  const API = '/admin/api.php';
  const UNDO_MS = 6000;

  const state = {
    user: boot.user || null,
    name: boot.name || '',
    other: boot.other || null,
    csrf: boot.csrf || '',
    portfolio: boot.portfolio || null, // what the screen shows (server state + optimistic changes)
    uploads: new Map(),                 // id -> { file, preview, status, progress, meta }
  };

  // ---------- small helpers ----------
  const h = (tag, attrs = {}, ...children) => {
    const el = document.createElement(tag);
    for (const [k, v] of Object.entries(attrs)) {
      if (v === false || v == null) continue;
      if (k.startsWith('on')) el.addEventListener(k.slice(2), v);
      else if (k === 'class') el.className = v;
      else el.setAttribute(k, v === true ? '' : v);
    }
    for (const c of children.flat()) if (c != null && c !== false) el.append(c.nodeType ? c : String(c));
    return el;
  };
  const brand = () => h('span', { class: 'brand' }, h('span', {}, 'j'), '/p', h('span', {}, '.'));
  const missing = new Set();        // photos the server no longer has (e.g. deleted from GitHub)
  const thumb = (path, attrs = {}) => {
    const src = imgSrc(path);
    if (missing.has(src)) return h('span', { class: 'missing-img', 'aria-hidden': 'true' }, '?');
    return h('img', { src, alt: '', ...attrs, onerror: () => { if (!missing.has(src)) { missing.add(src); renderList(); } } });
  };
  const imgSrc = path => !path ? '/assets/favicon.svg' : /^(https?:|blob:|\/)/.test(path) ? path : '/' + path;
  const categoryLabel = id => (state.portfolio?.categories || []).find(c => c.id === id)?.label || 'Sem categoria';
  const sleep = ms => new Promise(r => setTimeout(r, ms));
  const newId = () => `foto-${Date.now().toString(36)}-${Math.random().toString(36).slice(2, 6)}`;

  class ApiError extends Error {
    constructor(status, data) { super(data?.error || 'Erro'); this.status = status; this.data = data || {}; }
  }

  async function api(action, body = {}, { form = null, onProgress = null } = {}) {
    if (form) {
      // XHR so we can show upload progress.
      return new Promise((resolve, reject) => {
        const xhr = new XMLHttpRequest();
        xhr.open('POST', `${API}?a=${action}`);
        xhr.setRequestHeader('X-CSRF-Token', state.csrf);
        xhr.responseType = 'json';
        if (onProgress) xhr.upload.onprogress = e => e.lengthComputable && onProgress(e.loaded / e.total);
        xhr.onload = () => (xhr.status >= 200 && xhr.status < 300) ? resolve(xhr.response || {}) : reject(new ApiError(xhr.status, xhr.response));
        xhr.onerror = () => reject(new ApiError(0, { error: 'offline' }));
        xhr.ontimeout = xhr.onerror;
        xhr.timeout = 0; // big originals on slow mobile data can take minutes; onerror still catches drops
        xhr.send(form);
      });
    }
    let res;
    try {
      res = await fetch(`${API}?a=${action}`, {
        method: 'POST', credentials: 'same-origin',
        headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': state.csrf },
        body: JSON.stringify(body),
      });
    } catch { throw new ApiError(0, { error: 'offline' }); }
    let data = {};
    try { data = await res.json(); } catch { /* non-JSON */ }
    if (!res.ok) throw new ApiError(res.status, data);
    return data;
  }

  function signedIn(data) {
    Object.assign(state, { user: data.user, name: data.name, other: data.other, csrf: data.csrf, portfolio: data.portfolio });
    if (data.maxUploadMb) boot.maxUploadMb = data.maxUploadMb;
    history.replaceState(null, '', '/admin/');
    renderMain();
  }

  // ---------- status pill ----------
  let statusEl, statusTimer;
  function status(text, tone = 'ok', { action = null, ms = 1600 } = {}) {
    if (!statusEl) { statusEl = h('div', { class: 'status', role: 'status', hidden: true }); document.body.append(statusEl); }
    clearTimeout(statusTimer);
    statusEl.className = `status ${tone}`;
    statusEl.replaceChildren(h('span', {}, text));
    if (action) statusEl.append(h('button', { type: 'button', onclick: action.run }, action.label));
    statusEl.hidden = false;
    if (ms) statusTimer = setTimeout(() => { statusEl.hidden = true; }, ms);
  }

  // ---------- save queue: one request at a time, retries when offline ----------
  const queue = [];
  let running = false;

  function enqueue(job) {
    queue.push(job);
    run();
  }

  async function run() {
    if (running) return;
    running = true;
    let retry = 1000;
    while (queue.length) {
      const job = queue[0];
      status(job.label ? job.label() : 'A guardar…', 'ok', { ms: 0 });
      try {
        const data = await job.send();
        queue.shift();
        retry = 1000;
        job.done?.(data);
        if (data.portfolio && !queue.length) adoptServer(data.portfolio);
      } catch (e) {
        if (e.status === 0) {                       // offline: wait and try the same job again
          status('Sem ligação — a tentar de novo', 'err', { ms: 0 });
          await sleep(retry);
          retry = Math.min(retry * 2, 30000);
          continue;
        }
        if (e.status === 403 && !job.csrfRetried) {   // session renewed by "manter sessão": get the new token, retry once
          job.csrfRetried = true;
          try {
            const me = await api('me');
            state.csrf = me.csrf;
            continue;
          } catch (e2) {
            if (e2.status === 0) continue;             // offline: the retry loop handles it
          }
        }
        queue.shift();
        if (e.status === 401) { queue.length = 0; running = false; renderLogin('A tua sessão terminou. Entra de novo.'); return; }
        if (e.status === 403) { queue.length = 0; running = false; status('Sessão desatualizada — a recarregar…', 'err', { ms: 0 }); setTimeout(() => location.reload(), 1200); return; }
        job.failed?.(e);
        if (e.status === 404) { if (e.data.portfolio && !queue.length) adoptServer(e.data.portfolio); continue; } // someone else already changed it
        if (e.data.portfolio && !queue.length) adoptServer(e.data.portfolio);
        status(e.data.error || 'Não foi possível guardar.', 'err', { ms: 4000 });
        continue;
      }
    }
    running = false;
    if (afterQueue.length) { afterQueue.splice(0).forEach(fn => fn()); return; }
    if (!statusEl?.querySelector('button')) status('Feito ✓', 'ok');
  }

  function adoptServer(portfolio) {
    state.portfolio = portfolio;
    renderList();
  }

  // Coming back to the app (e.g. after Júlia made changes): show the latest list.
  document.addEventListener('visibilitychange', async () => {
    if (document.visibilityState !== 'visible' || !state.user || queue.length || running || state.uploads.size) return;
    try {
      const data = await api('me');
      state.csrf = data.csrf;
      if (!queue.length && !running) adoptServer(data.portfolio);
    } catch (e) {
      if (e.status === 401) renderLogin('A tua sessão terminou. Entra de novo.');
    }
  });

  window.addEventListener('beforeunload', e => {
    const busy = queue.length || [...state.uploads.values()].some(u => u.status !== 'error');
    if (busy) { e.preventDefault(); e.returnValue = ''; }
  });

  // ---------- operations (optimistic, then queued) ----------
  const findIndex = id => state.portfolio.projects.findIndex(p => p.id === id);

  function opMove(id, delta) {
    const i = findIndex(id);
    const to = i + delta;
    if (i < 0 || to < 0 || to >= state.portfolio.projects.length || state.portfolio.projects[to].gallery === false) return;
    const [card] = state.portfolio.projects.splice(i, 1);
    state.portfolio.projects.splice(to, 0, card);
    renderList(id);
    enqueue({ send: () => api('move', { id, to }) });
  }

  function opToggle(id) {
    const card = state.portfolio.projects[findIndex(id)];
    if (!card) return;
    card.visible = card.visible === false;
    renderList();
    enqueue({ send: () => api('toggle', { id }) });
  }

  function opDelete(id) {
    const i = findIndex(id);
    if (i < 0) return;
    const [card] = state.portfolio.projects.splice(i, 1);
    renderList();
    let undone = false;
    enqueue({ send: () => api('delete', { id }) });
    status('Fotografia removida', 'ok', {
      ms: UNDO_MS,
      action: {
        label: 'Anular', run: () => {
          if (undone) return;
          undone = true;
          state.portfolio.projects.splice(Math.min(i, state.portfolio.projects.length), 0, card);
          renderList(id);
          enqueue({ send: () => api('undo', { id }) });
        },
      },
    });
  }

  function opUpdate(id, fields) {
    const card = state.portfolio.projects[findIndex(id)];
    if (!card) return;
    Object.assign(card, fields);
    renderList();
    enqueue({ send: () => api('update', { id, fields }) });
  }

  // ---------- uploads (camera originals, untouched; the server makes the web versions) ----------
  const MAX_UPLOAD = (boot.maxUploadMb || 60) * 1024 * 1024;
  const WIFI_TIP_BYTES = 100 * 1024 * 1024;
  const mb = bytes => `${Math.max(1, Math.round(bytes / 1048576))} MB`;
  const batch = { total: 0, done: 0, bytes: 0 };

  function batchLabel(entry) {
    const pct = Math.round((entry.progress || 0) * 100);
    const n = batch.total > 1 ? `A enviar ${batch.done + 1} de ${batch.total} · ${mb(batch.bytes)}` : `A enviar ${mb(entry.file.size)}`;
    const tip = batch.bytes > WIFI_TIP_BYTES ? ' · melhor com Wi-Fi' : '';
    return pct >= 100 ? 'A preparar a fotografia…' : `${n} · ${pct}%${tip}`;
  }

  async function addFiles(fileList) {
    const files = [...fileList];
    if (!files.length) return;
    const bytes = files.reduce((sum, f) => sum + f.size, 0);
    if (batch.done >= batch.total) Object.assign(batch, { total: 0, done: 0, bytes: 0 });
    batch.total += files.length;
    batch.bytes += bytes;
    const entries = files.map(file => {
      const id = newId();
      const tooBig = file.size > MAX_UPLOAD;
      const entry = { id, file, preview: URL.createObjectURL(file), status: tooBig ? 'error' : 'waiting', progress: 0,
        error: tooBig ? `Demasiado grande (máx. ${boot.maxUploadMb || 60} MB)` : '' };
      state.uploads.set(id, entry);
      if (tooBig) batch.done++;
      return entry;
    });
    renderList();
    window.scrollTo({ top: 0, behavior: 'smooth' });
    for (const entry of entries.reverse()) if (entry.status !== 'error') await uploadOne(entry); // first picked ends on top
  }

  function uploadJob({ action, fields, file, entry, onDone, onFail }) {
    return {
      label: () => batchLabel(entry),
      send: () => {
        const form = new FormData();
        for (const [k, v] of Object.entries(fields)) form.set(k, v);
        form.set('file', file, file.name || 'foto.jpg');
        return api(action, {}, {
          form, onProgress: p => {
            entry.progress = p;
            const ring = document.querySelector(`[data-ring="${entry.id}"]`);
            if (ring) ring.textContent = p >= 1 ? '…' : `${Math.round(p * 100)}%`;
            status(batchLabel(entry), 'ok', { ms: 0 });
          },
        });
      },
      done: onDone,
      failed: onFail,
    };
  }

  function uploadOne(entry) {
    entry.status = 'uploading';
    renderList();
    return new Promise(resolve => {
      enqueue(uploadJob({
        action: 'upload', entry, file: entry.file,
        fields: { id: entry.id, title: 'Nova fotografia' },
        onDone: data => {
          batch.done++;
          state.uploads.delete(entry.id);
          URL.revokeObjectURL(entry.preview);
          if (queue.length) { // more edits pending: keep optimistic state, just insert the new card
            const card = data.portfolio.projects.find(p => p.id === entry.id);
            if (card && findIndex(entry.id) < 0) state.portfolio.projects.unshift(card);
          }
          renderList(entry.id);
          resolve();
        },
        onFail: e => {
          batch.done++;
          entry.status = 'error';
          entry.error = e.data?.error || 'Não foi possível enviar';
          renderList();
          resolve();
        },
      }));
    });
  }

  function opReplace(id, file, onState) {
    if (file.size > MAX_UPLOAD) { status(`Demasiado grande (máx. ${boot.maxUploadMb || 60} MB)`, 'err', { ms: 4000 }); return; }
    const entry = { id: `replace-${id}`, file, progress: 0 };
    Object.assign(batch, { total: 1, done: 0, bytes: file.size });
    onState?.('uploading', entry);
    enqueue(uploadJob({
      action: 'replace', entry, file, fields: { id },
      onDone: data => {
        batch.done = 1;
        if (queue.length) {
          const fresh = data.portfolio.projects.find(p => p.id === id);
          const i = findIndex(id);
          if (fresh && i >= 0) state.portfolio.projects[i] = fresh;
          state.portfolio.heroImage = data.portfolio.heroImage;
          state.portfolio.aboutImage = data.portfolio.aboutImage;
        }
        onState?.('done', entry);
        renderList(id);
        afterRun(() => status('Fotografia trocada', 'ok', { ms: UNDO_MS, action: { label: 'Anular', run: () => {
          enqueue({ send: () => api('undo_replace', { id }) });
        } } }));
      },
      onFail: e => { batch.done = 1; onState?.('error', entry, e.data?.error); },
    }));
  }

  function opFeature(id, which) {
    const card = state.portfolio.projects[findIndex(id)];
    if (!card) return;
    state.portfolio[which === 'hero' ? 'heroImage' : 'aboutImage'] = card.imageLarge || card.image;
    renderList();
    enqueue({
      send: () => api('set_feature', { id, which }),
      done: () => afterRun(() => status(which === 'hero' ? 'Agora é a capa do site' : 'Agora está na secção Sobre', 'ok', {
        ms: UNDO_MS, action: { label: 'Anular', run: () => enqueue({ send: () => api('undo_feature', { which }) }) },
      })),
    });
  }

  // Show a toast once the queue has finished (so "Feito ✓" doesn't replace it).
  const afterQueue = [];
  function afterRun(fn) { afterQueue.push(fn); }

  // ---------- views ----------
  function pwField(id, autocomplete, label) {
    const input = h('input', { id, type: 'password', autocomplete, required: true, minlength: autocomplete === 'new-password' ? 10 : null, enterkeyhint: 'go' });
    const toggle = h('button', { type: 'button', 'aria-label': 'Mostrar palavra-passe', onclick: () => {
      const show = input.type === 'password';
      input.type = show ? 'text' : 'password';
      toggle.textContent = show ? 'Esconder' : 'Mostrar';
    } }, 'Mostrar');
    return h('label', { class: 'field', for: id }, label, h('div', { class: 'pw' }, input, toggle));
  }

  function renderLogin(message = '') {
    document.title = 'Entrar — Painel';
    const remembered = localStorage.getItem('painel:user') || '';
    const err = h('p', { class: 'form-error', role: 'alert' }, message);
    const who = h('fieldset', { class: 'who' }, h('legend', {}, 'Quem és?'),
      ...[['gustavo', 'Gustavo'], ['julia', 'Júlia']].map(([v, label]) =>
        h('label', {}, h('input', { type: 'radio', name: 'user', value: v, checked: v === remembered, required: true }), h('span', {}, label))));
    const pw = pwField('password', 'current-password', 'Palavra-passe');
    const remember = h('input', { type: 'checkbox', checked: true });
    const submit = h('button', { class: 'btn btn-lime', type: 'submit' }, 'Entrar');
    const hiddenUser = h('input', { type: 'text', name: 'username', autocomplete: 'username', class: 'sr', tabindex: '-1', 'aria-hidden': 'true', value: remembered });
    who.addEventListener('change', e => { hiddenUser.value = e.target.value; pw.querySelector('input').focus(); });

    const form = h('form', { novalidate: true, onsubmit: async e => {
      e.preventDefault();
      const user = form.querySelector('input[name=user]:checked')?.value;
      const password = pw.querySelector('input').value;
      if (!user) { err.textContent = 'Escolhe o teu nome.'; return; }
      if (!password) { err.textContent = 'Escreve a tua palavra-passe.'; pw.querySelector('input').focus(); return; }
      submit.disabled = true; submit.textContent = 'A entrar…'; err.textContent = '';
      try {
        const data = await api('login', { user, password, remember: remember.checked });
        localStorage.setItem('painel:user', user);
        signedIn(data);
      } catch (ex) {
        err.textContent = ex.status === 0 ? 'Sem ligação à internet.' : (ex.data.error || 'Não foi possível entrar.');
        submit.disabled = false; submit.textContent = 'Entrar';
        pw.querySelector('input').select();
      }
    } }, hiddenUser, who, pw, h('label', { class: 'check' }, remember, 'Manter sessão iniciada'), err, submit);

    app.replaceChildren(h('section', { class: 'auth' }, brand(),
      h('h1', {}, 'Olá de novo.'), h('p', { class: 'lead' }, 'Entra para gerir as fotografias do site.'), form));
    if (remembered) pw.querySelector('input').focus();
  }

  async function renderInvite(token) {
    document.title = 'Bem-vinda — Painel';
    app.replaceChildren(h('section', { class: 'auth' }, brand(), h('p', { class: 'lead' }, 'A abrir o convite…')));
    let who;
    try { who = await api('invite_check', { token }); }
    catch (ex) {
      app.replaceChildren(h('section', { class: 'auth' }, brand(), h('h1', {}, 'Este link já não serve.'),
        h('p', { class: 'lead' }, ex.status === 0 ? 'Sem ligação à internet. Tenta de novo.' : 'Já foi usado ou expirou. Pede um link novo a quem to enviou — ou entra com a tua palavra-passe.'),
        h('a', { class: 'btn btn-lime', href: '/admin/' }, 'Ir para a entrada')));
      return;
    }
    const err = h('p', { class: 'form-error', role: 'alert' });
    const pw = pwField('new-password', 'new-password', 'Palavra-passe nova');
    const submit = h('button', { class: 'btn btn-lime', type: 'submit' }, 'Guardar e entrar');
    const form = h('form', { novalidate: true, onsubmit: async e => {
      e.preventDefault();
      const password = pw.querySelector('input').value;
      if (password.length < 10) { err.textContent = 'Usa pelo menos 10 caracteres — uma frase curta funciona bem.'; return; }
      submit.disabled = true; submit.textContent = 'A guardar…';
      try {
        const data = await api('invite_accept', { token, password });
        localStorage.setItem('painel:user', data.user);
        signedIn(data);
        status(`Bem-vind${data.user === 'julia' ? 'a' : 'o'}, ${data.name} ✓`, 'ok', { ms: 2500 });
      } catch (ex) {
        err.textContent = ex.status === 0 ? 'Sem ligação à internet.' : (ex.data.error || 'Não foi possível guardar.');
        submit.disabled = false; submit.textContent = 'Guardar e entrar';
      }
    } },
      h('input', { type: 'text', autocomplete: 'username', class: 'sr', tabindex: '-1', 'aria-hidden': 'true', value: who.user }),
      pw, h('p', { class: 'hint' }, 'Pelo menos 10 caracteres. Uma frase curta é fácil de lembrar.'), err, submit);
    app.replaceChildren(h('section', { class: 'auth' }, brand(),
      h('h1', {}, 'Olá, ', h('em', {}, who.name), '.'),
      h('p', { class: 'lead' }, 'Escolhe a tua palavra-passe. Vais ficar com a sessão iniciada neste telemóvel.'), form));
    pw.querySelector('input').focus();
  }

  let listEl;
  function renderMain() {
    document.title = 'Painel — Júlia Pamplona';
    const tab = ['textos', 'pedidos', 'historias'].includes(sessionStorage.getItem('painel:tab')) ? sessionStorage.getItem('painel:tab') : 'fotos';
    const tabs = h('nav', { class: 'tabs', 'aria-label': 'Secções do painel' },
      ...[['fotos', 'Fotos'], ['historias', 'Histórias'], ['pedidos', 'Pedidos'], ['textos', 'Textos']].map(([id, label]) =>
        h('button', { type: 'button', 'aria-pressed': String(tab === id), onclick: () => { sessionStorage.setItem('painel:tab', id); renderMain(); } }, label)));
    const header = h('header', { class: 'top' },
      h('div', { class: 'title' }, brand(), h('strong', {}, 'Painel')),
      h('button', { class: 'icon-btn', type: 'button', 'aria-label': 'Menu', onclick: openMenu }, '⋯'));
    if (tab === 'historias') {
      listEl = null;
      const storiesEl = h('main', { class: 'list texts stories' });
      app.replaceChildren(header, tabs, storiesEl);
      renderStories(storiesEl);
      return;
    }
    if (tab === 'pedidos') {
      listEl = null;
      const leadsEl = h('main', { class: 'list texts leads' }, h('p', { class: 'empty' }, 'A carregar os pedidos…'));
      app.replaceChildren(header, tabs, leadsEl);
      renderLeads(leadsEl);
      return;
    }
    if (tab === 'textos') {
      listEl = null;
      const textsEl = h('main', { class: 'list texts' }, h('p', { class: 'empty' }, 'A carregar os textos do site…'));
      app.replaceChildren(header, tabs, textsEl);
      renderTexts(textsEl);
      return;
    }
    const picker = h('input', { type: 'file', accept: 'image/*', multiple: true, onchange: e => { addFiles(e.target.files); e.target.value = ''; } });
    listEl = h('div', { id: 'cards' });
    app.replaceChildren(header, tabs,
      h('main', { class: 'list' },
        h('label', { class: 'add' }, picker, '＋ Adicionar fotos'),
        listEl));
    renderList();
  }

  // ---------- stories ----------
  const SERVICES = [['restaurantes', 'Restaurantes'], ['casais', 'Casamentos e casais'], ['retratos', 'Retratos'], ['visual', 'Identidade visual']];
  const slugify = t => t.toLowerCase().normalize('NFD').replace(/[\u0300-\u036f]/g, '').replace(/[^a-z0-9]+/g, '-').replace(/^-+|-+$/g, '').slice(0, 60) || 'historia';

  function renderStories(root, editing = null) {
    const stories = state.portfolio.stories || [];
    if (editing) { root.replaceChildren(storyEditor(root, editing === true ? null : editing)); window.scrollTo(0, 0); return; }
    root.replaceChildren(
      h('div', { class: 'tips' },
        h('p', {}, 'Uma história é uma sessão contada em várias fotografias, com o seu próprio link. No site, as fotos de uma história publicada abrem-na.'),
        h('button', { type: 'button', class: 'btn btn-lime', onclick: () => renderStories(root, true) }, '＋ Nova história')),
      ...(stories.length ? stories.map(st => {
        const cover = state.portfolio.projects.find(p => p.id === st.photos[0]);
        return h('button', { type: 'button', class: 'card story-row', onclick: () => renderStories(root, st) },
          h('span', { class: 'thumb' }, thumb(cover?.image)),
          h('span', { class: 'body' },
            h('span', { class: 't' }, st.title),
            h('span', { class: 'c' }, h('span', { class: `tag ${st.published ? 'feat' : ''}` }, st.published ? 'Publicada' : 'Rascunho'), `${st.photos.length} fotos${st.place ? ' · ' + st.place : ''}`)));
      }) : [h('p', { class: 'empty' }, 'Ainda não há histórias.')]));
  }

  function storyEditor(root, story) {
    const isNew = !story;
    const draft = story ? { ...story, photos: [...story.photos], more: [...(story.more || [])] } : { title: '', slug: '', service: 'casais', place: '', intro: '', note: '', photos: [], more: [], published: false };
    const byId = id => state.portfolio.projects.find(p => p.id === id);
    const own = id => byId(id)?.gallery === false;          // uploaded for this story only
    let slugTouched = !isNew;
    const err = h('p', { class: 'form-error', role: 'alert' });
    const field = (label, input, hint) => h('label', { class: 'tf' }, h('span', { class: 'tf-head' }, h('span', {}, label)), input, hint ? h('span', { class: 'hint' }, hint) : null);
    const title = h('input', { type: 'text', value: draft.title, maxlength: 120, placeholder: 'Ex.: Rita & João — Fonte da Telha' });
    const slug = h('input', { type: 'text', value: draft.slug, maxlength: 60, autocapitalize: 'off', spellcheck: 'false' });
    title.addEventListener('input', () => { if (!slugTouched) slug.value = slugify(title.value); });
    slug.addEventListener('input', () => { slugTouched = true; });
    const service = h('select', {}, ...SERVICES.map(([id, label]) => h('option', { value: id, selected: draft.service === id }, label)));
    const place = h('input', { type: 'text', value: draft.place, maxlength: 120, placeholder: 'Ex.: Costa da Caparica' });
    const intro = h('textarea', { rows: 5, maxlength: 1500, placeholder: 'Duas ou três frases sobre a sessão: quem, onde, o que tornou o dia especial.' }, draft.intro);
    const note = h('textarea', { rows: 2, maxlength: 400, placeholder: 'Opcional: uma nota curta da Júlia, em destaque.' }, draft.note);
    const published = h('input', { type: 'checkbox', checked: draft.published });

    const grid = h('div', { class: 'story-picker' });
    const mainCount = h('span', {});
    // Main sequence: gallery photos plus this story's own uploads. Tapping an own photo moves it between the sequence and "Mais fotografias".
    const drawPicker = () => {
      const pool = state.portfolio.projects.filter(p => p.visible !== false && (p.gallery !== false || draft.photos.includes(p.id) || draft.more.includes(p.id)));
      mainCount.textContent = `Fotografias principais (${draft.photos.length})`;
      grid.replaceChildren(...pool.map(p => {
        const n = draft.photos.indexOf(p.id);
        return h('button', { type: 'button', class: `pick ${n >= 0 ? 'on' : ''}`, 'aria-pressed': String(n >= 0), 'aria-label': `${p.title}${n >= 0 ? `, ${n + 1}.ª` : ''}`,
          onclick: () => {
            if (n >= 0) { draft.photos.splice(n, 1); if (own(p.id)) draft.more.unshift(p.id); }
            else { draft.photos.push(p.id); draft.more = draft.more.filter(id => id !== p.id); }
            drawPicker(); drawMore();
          } },
          thumb(p.image), n >= 0 ? h('span', { class: 'pick-n' }, n === 0 ? 'Capa' : String(n + 1)) : own(p.id) ? h('span', { class: 'pick-own' }, 'Só aqui') : null);
      }));
    };

    // "Mais fotografias": uploads straight into the story, shown behind "Ver mais" on the site.
    const moreGrid = h('div', { class: 'story-picker more' });
    const moreCount = h('span', {});
    const pending = new Map();   // upload id -> { preview, progress, error }
    const drawMore = () => {
      moreCount.textContent = `Mais fotografias (${draft.more.length})`;
      const tiles = draft.more.map(id => byId(id)).filter(Boolean).map(p => h('div', { class: 'pick on more-tile' },
        thumb(p.image),
        h('button', { type: 'button', class: 'tile-x', 'aria-label': `Tirar ${p.title} da história`, onclick: () => {
          draft.more = draft.more.filter(x => x !== p.id);
          if (own(p.id)) {                    // only used here: remove the photo itself (can be undone)
            const i = findIndex(p.id);
            const [card] = state.portfolio.projects.splice(i, 1);
            enqueue({ send: () => api('delete', { id: p.id }) });
            status('Fotografia removida', 'ok', { ms: UNDO_MS, action: { label: 'Anular', run: () => {
              state.portfolio.projects.push(card); draft.more.push(card.id); drawMore();
              enqueue({ send: () => api('undo', { id: card.id }) });
            } } });
          }
          drawMore(); drawPicker();
        } }, '×'),
        h('button', { type: 'button', class: 'tile-up', 'aria-label': `Passar ${p.title} para as principais`, onclick: () => {
          draft.more = draft.more.filter(x => x !== p.id); draft.photos.push(p.id); drawMore(); drawPicker();
        } }, '↑')));
      const waiting = [...pending.entries()].map(([id, u]) => h('div', { class: 'pick more-tile' },
        h('img', { src: u.preview, alt: '' }),
        h('span', { class: 'ring', 'data-ring': id }, u.error ? '!' : `${Math.round((u.progress || 0) * 100)}%`)));
      moreGrid.replaceChildren(...tiles, ...waiting);
    };
    const savedSlug = () => story?.slug || draft.savedSlug || '';
    const uploadInput = h('input', { type: 'file', accept: 'image/*', multiple: true, onchange: e => { addToStory(e.target.files); e.target.value = ''; } });
    const uploadLabel = h('label', { class: 'add add-small' }, uploadInput, '＋ Enviar fotografias');
    const uploadHint = h('p', { class: 'hint' });
    const syncUpload = () => {
      const ok = !!savedSlug();
      uploadInput.disabled = !ok;
      uploadLabel.classList.toggle('disabled', !ok);
      uploadHint.textContent = ok ? 'Aparecem só nesta história, no botão “Ver mais fotografias”. Podes enviar várias de uma vez.' : 'Guarda a história primeiro; depois podes enviar fotografias para ela.';
    };
    async function addToStory(files) {
      const slug = savedSlug();
      if (!slug) return;
      for (const file of [...files]) {
        const id = newId();
        if (file.size > MAX_UPLOAD) { status(`${file.name}: demasiado grande (máx. ${boot.maxUploadMb || 60} MB)`, 'err', { ms: 4000 }); continue; }
        const entry = { id, file, preview: URL.createObjectURL(file), progress: 0 };
        pending.set(id, entry);
        drawMore();
        Object.assign(batch, { total: batch.done >= batch.total ? 1 : batch.total + 1, done: batch.done >= batch.total ? 0 : batch.done, bytes: file.size });
        await new Promise(resolve => enqueue(uploadJob({
          action: 'upload', entry, file,
          fields: { id, title: title.value.trim() || 'Fotografia', gallery: '0', story: slug },
          onDone: data => {
            batch.done++;
            pending.delete(id);
            URL.revokeObjectURL(entry.preview);
            const card = data.portfolio.projects.find(p => p.id === id);
            if (card && !byId(id)) state.portfolio.projects.push(card);
            state.portfolio.stories = data.portfolio.stories;
            if (!draft.more.includes(id) && !draft.photos.includes(id)) draft.more.push(id);
            drawMore();
            resolve();
          },
          onFail: ex => { batch.done++; entry.error = ex.data?.error || 'erro'; drawMore(); status('Uma fotografia não foi enviada. Tenta de novo.', 'err', { ms: 4000 }); resolve(); },
        })));
      }
      status('Fotografias enviadas — carrega em Guardar para publicar a ordem.', 'ok', { ms: 3000 });
    }
    drawPicker(); drawMore(); syncUpload();

    const saveBtn = h('button', { type: 'button', class: 'btn btn-ink' }, 'Guardar');
    saveBtn.addEventListener('click', async () => {
      const body = { title: title.value.trim(), slug: slugify(slug.value || title.value), service: service.value, place: place.value.trim(),
        intro: intro.value, note: note.value.trim(), photos: draft.photos, more: draft.more, published: published.checked, previous: savedSlug() };
      if (!body.title) { err.textContent = 'Dá um título à história.'; return; }
      if (!body.photos.length) { err.textContent = 'Escolhe pelo menos uma fotografia (a primeira é a capa).'; return; }
      saveBtn.disabled = true;
      try {
        const r = await api('story_save', body);
        state.portfolio = r.portfolio;
        status(body.published ? 'História publicada' : 'Rascunho guardado');
        if (isNew && !draft.savedSlug) {      // stay to add more photos
          draft.savedSlug = body.slug;
          story = state.portfolio.stories.find(st => st.slug === body.slug) || null;
          syncUpload();
          status('Guardada — já podes enviar mais fotografias.', 'ok', { ms: 3000 });
          return;
        }
        renderStories(root);
      } catch (ex) {
        const why = { 'slug taken': 'Já existe uma história com este endereço.', 'invalid slug': 'O endereço só pode ter letras, números e hífenes.' }[ex.data?.error];
        err.textContent = why || 'Não foi possível guardar. Tenta de novo.';
      } finally { saveBtn.disabled = false; }
    });
    const del = isNew ? null : h('button', { type: 'button', class: 'reset', onclick: async () => {
      if (!confirm(`Apagar a história "${story.title}"? As fotografias ficam no portefólio.`)) return;
      try { const r = await api('story_delete', { slug: story.slug }); state.portfolio = r.portfolio; status('História apagada'); renderStories(root); }
      catch { status('Não foi possível apagar.', 'err', { ms: 4000 }); }
    } }, 'Apagar história');

    return h('div', { class: 'story-edit' },
      h('button', { type: 'button', class: 'btn btn-ghost back', onclick: () => renderStories(root) }, '← Histórias'),
      h('div', { class: 'tgroup' },
        field('Título', title),
        field('Endereço', slug, 'juliapamplonaphoto.com/historias/…'),
        field('Serviço', service),
        field('Local', place),
        field('Texto', intro, 'Uma linha em branco separa parágrafos.'),
        field('Nota em destaque', note),
        h('div', { class: 'tf' },
          h('div', { class: 'tf-head' }, mainCount),
          h('p', { class: 'hint' }, 'A sequência da história. Toca pela ordem em que devem aparecer; a primeira é a capa.'),
          grid),
        h('div', { class: 'tf' },
          h('div', { class: 'tf-head' }, moreCount),
          uploadHint, uploadLabel, moreGrid,
          h('p', { class: 'hint' }, '↑ passa uma foto para a sequência principal. × tira-a da história.')),
        h('label', { class: 'tf check-row' }, published, h('span', {}, 'Publicar no site')),
        h('p', { class: 'hint pad' }, 'Antes de publicar nomes de clientes ou fotos de um negócio, confirma que têm autorização.')),
      err,
      h('div', { class: 'story-actions' }, saveBtn, del,
        story?.published ? h('a', { class: 'btn btn-ghost', href: `/historias/${story.slug}`, target: '_blank', rel: 'noopener' }, '↗ Ver') : null));
  }

  // ---------- quote requests and prices ----------
  async function renderLeads(root) {
    let data;
    try { data = await api('leads'); }
    catch { root.replaceChildren(h('p', { class: 'empty' }, 'Não foi possível carregar os pedidos. Verifica a ligação e tenta de novo.')); return; }
    if (!root.isConnected) return;

    const when = iso => {
      const d = new Date(iso);
      return isNaN(d) ? '' : d.toLocaleString('pt-PT', { day: 'numeric', month: 'short', year: 'numeric', hour: '2-digit', minute: '2-digit' });
    };
    const save = async (action, body, ok) => {
      try { data = await api(action, body); status(ok); draw(); }
      catch (ex) { if (ex.data?.leads) data = ex.data; status(ex.data?.error || 'Não foi possível guardar.', 'err', { ms: 4000 }); draw(); }
    };

    const leadCard = lead => {
      const select = h('select', { 'aria-label': 'Estado do pedido', onchange: e => save('lead_status', { id: lead.id, status: e.target.value }, 'Estado atualizado') },
        ...Object.entries(data.statuses).map(([id, label]) => h('option', { value: id, selected: lead.status === id }, label)));
      const pkg = (data.packages.find(p => p.id === lead.package) || {}).name;
      const facts = [
        ['Telefone', lead.phone && h('a', { href: `tel:${lead.phone.replace(/[^0-9+]/g, '')}` }, lead.phone)],
        ['Pacote', pkg], ['Negócio', lead.business], ['Local', lead.place], ['Data', lead.date], ['Pratos', lead.dishes],
        ['História', lead.story && h('a', { href: `/historias/${lead.story}`, target: '_blank', rel: 'noopener' }, data.storyTitles[lead.story] || lead.story)],
        ['Origem', lead.source],
      ].filter(([, v]) => v);
      const quote = h('input', { type: 'number', inputmode: 'numeric', min: '0', step: '1', value: lead.quote ?? '', placeholder: '—', 'aria-label': 'Valor orçado em euros' });
      quote.addEventListener('change', () => save('lead_quote', { id: lead.id, quote: quote.value.trim() }, 'Valor guardado'));
      const subject = encodeURIComponent(`O seu pedido de orçamento — ${data.services[lead.service] || 'Fotografia'}`);
      return h('details', { class: `tgroup lead ${lead.status === 'novo' ? 'is-new' : ''}` },
        h('summary', {},
          h('span', { class: 'lead-head' }, h('span', {}, lead.name), h('small', {}, `${data.services[lead.service] || lead.service} · ${when(lead.created)}`)),
          h('span', { class: `tag ${lead.status === 'novo' ? 'feat' : ''}` }, data.statuses[lead.status] || lead.status)),
        h('div', { class: 'tf' },
          h('p', { class: 'lead-msg' }, lead.message),
          facts.length ? h('dl', { class: 'lead-facts' }, ...facts.flatMap(([k, v]) => [h('dt', {}, k), h('dd', {}, v)])) : null,
          h('div', { class: 'lead-actions' },
            h('a', { class: 'btn btn-lime', href: `mailto:${lead.email}?subject=${subject}` }, '✉ Responder'),
            h('label', { class: 'lead-status' }, h('span', {}, 'Estado'), select)),
          h('label', { class: 'lead-status lead-quote' }, h('span', {}, 'Valor orçado'), quote, h('span', {}, '€')),
          h('p', { class: 'hint' }, lead.email),
          h('button', { type: 'button', class: 'reset', onclick: () => {
            if (confirm(`Apagar o pedido de ${lead.name}? Não dá para desfazer.`)) save('lead_delete', { id: lead.id }, 'Pedido apagado');
          } }, 'Apagar pedido')));
    };

    const emailBox = () => {
      const input = h('input', { type: 'email', inputmode: 'email', autocomplete: 'email', value: data.leadsEmail, placeholder: 'o.teu@email.com' });
      const commit = () => { if (input.value.trim() !== data.leadsEmail) save('leads_email', { email: input.value.trim() }, input.value.trim() ? 'Email guardado' : 'Email removido'); };
      input.addEventListener('change', commit);
      input.addEventListener('keydown', e => { if (e.key === 'Enter') { e.preventDefault(); input.blur(); } });
      return h('div', { class: 'tf' },
        h('div', { class: 'tf-head' }, h('span', {}, 'Avisar-me por email de cada pedido novo')),
        input,
        h('p', { class: 'hint' }, data.leadsEmail ? 'Cada pedido chega também a este email. Responder ao email responde ao cliente.' : 'Sem email, os pedidos ficam só aqui no Painel.'));
    };

    const pricesBox = () => {
      const prices = state.portfolio.prices || {};
      let service = '';
      const rows = [];
      for (const pk of data.packages) {
        if (pk.service !== service) { service = pk.service; rows.push(h('p', { class: 'price-group' }, service)); }
        const input = h('input', { type: 'number', inputmode: 'numeric', min: '1', step: '1', value: prices[pk.id] || '', placeholder: 'sob orçamento', 'aria-label': `Preço a partir de: ${pk.name}` });
        input.addEventListener('change', async () => {
          const v = input.value.trim();
          if (v && !(Number.isInteger(+v) && +v > 0)) { status('Escreve só o número, em euros.', 'err', { ms: 3000 }); return; }
          try { const r = await api('prices', { prices: { [pk.id]: v } }); state.portfolio = r.portfolio; status('Preço guardado'); }
          catch (ex) { status(ex.data?.error === 'invalid price' ? 'Esse preço não é válido.' : 'Não foi possível guardar.', 'err', { ms: 4000 }); }
        });
        rows.push(h('label', { class: 'price-row' }, h('span', {}, pk.name), h('span', { class: 'price-in' }, 'a partir de', input, '€')));
      }
      return h('details', { class: 'tgroup' },
        h('summary', {}, h('span', {}, 'Preços dos pacotes')),
        h('div', { class: 'tf' }, h('p', { class: 'hint' }, 'Aparece no site como “A partir de … €”. Em branco mostra “Preço sob orçamento”.'), ...rows));
    };

    const statsBox = () => {
      const st = data.stats || { pages: {}, sources: {}, events: {} };
      const formViews = st.pages['/pedir-orcamento'] || 0;
      const sent = st.events.pedido || 0;
      const byService = {};
      const booked = data.leads.filter(l => ['marcado', 'concluido'].includes(l.status));
      data.leads.forEach(l => { byService[l.service] = (byService[l.service] || 0) + 1; });
      const quoted = booked.reduce((sum, l) => sum + (l.quote || 0), 0);
      const sourceName = k => k === 'direto' ? 'Direto ou desconhecido' : k.startsWith('tag:') ? `Link marcado: ${k.slice(4)}` : k;
      const table = (rows, empty) => rows.length
        ? h('dl', { class: 'lead-facts stats-table' }, ...rows.flatMap(([k, v]) => [h('dt', {}, k), h('dd', {}, String(v))]))
        : h('p', { class: 'hint' }, empty);
      return h('details', { class: 'tgroup', open: true },
        h('summary', {}, h('span', {}, 'Números'), h('span', { class: 'tag' }, '30 dias')),
        h('div', { class: 'tf' },
          h('div', { class: 'stats-kpis' },
            h('p', {}, h('strong', {}, String(st.views || 0)), 'páginas vistas'),
            h('p', {}, h('strong', {}, String(formViews)), 'abriram o formulário'),
            h('p', {}, h('strong', {}, String(sent)), 'pedidos enviados'),
            h('p', {}, h('strong', {}, String(booked.length)), `marcados${quoted ? ` · ${quoted.toLocaleString('pt-PT')} €` : ''}`)),
          h('p', { class: 'price-group' }, 'Páginas mais vistas'),
          table(Object.entries(st.pages || {}).slice(0, 8), 'Ainda sem visitas contadas.'),
          h('p', { class: 'price-group' }, 'De onde chegam'),
          table(Object.entries(st.sources || {}).map(([k, v]) => [sourceName(k), v]), 'Ainda sem dados.'),
          h('p', { class: 'price-group' }, 'Pedidos por serviço (todos)'),
          table(Object.entries(byService).map(([k, v]) => [data.services[k] || k, v]), 'Ainda sem pedidos.'),
          h('p', { class: 'hint' }, 'Sem cookies e sem guardar quem visita: só totais. Para saber o que vem de cada publicação, usa links como juliapamplonaphoto.com/?ref=instagram-bio.')));
    };

    function draw() {
      const fresh = data.leads.filter(l => l.status === 'novo').length;
      root.replaceChildren(
        h('div', { class: 'tips' },
          h('p', {}, data.leads.length ? `${data.leads.length} pedido${data.leads.length > 1 ? 's' : ''}${fresh ? ` · ${fresh} novo${fresh > 1 ? 's' : ''}` : ''}` : 'Ainda não há pedidos. Chegam aqui pelo formulário do site.'),
          h('a', { class: 'btn btn-ghost', href: '/pedir-orcamento', target: '_blank', rel: 'noopener' }, '↗ Ver o formulário')),
        ...data.leads.map(leadCard),
        statsBox(),
        h('details', { class: 'tgroup' }, h('summary', {}, h('span', {}, 'Email para os pedidos')), emailBox()),
        pricesBox());
    }
    draw();
  }

  // ---------- page texts and colours ----------
  const pageCopy = () => {
    if (!state.portfolio.pageCopy || Array.isArray(state.portfolio.pageCopy)) state.portfolio.pageCopy = {};
    return state.portfolio.pageCopy;
  };

  function opCopy(key, fields) {
    const copy = pageCopy();
    const entry = { ...(copy[key] || {}) };
    for (const [k, v] of Object.entries(fields)) { if (v) entry[k] = v; else delete entry[k]; }
    if (Object.keys(entry).length) copy[key] = entry; else delete copy[key];
    enqueue({ send: () => api('copy', { key, ...fields }) });
  }

  const toHex = rgb => {
    const m = String(rgb).match(/\d+(\.\d+)?/g);
    if (!m || m.length < 3) return '';
    return '#' + m.slice(0, 3).map(n => Math.round(+n).toString(16).padStart(2, '0')).join('');
  };

  // The site's original texts and colours, read from index.html itself (rendered off-screen,
  // without its scripts), so the Painel never needs its own copy of them.
  let originals = null;
  async function loadOriginals() {
    if (originals) return originals;
    const res = await fetch('/index.html', { cache: 'no-cache', credentials: 'same-origin' });
    if (!res.ok) throw new Error('index.html');
    const html = (await res.text()).replace(/<script[\s\S]*?<\/script>/gi, '');
    const frame = h('iframe', { class: 'measure', 'aria-hidden': 'true', tabindex: '-1' });
    frame.srcdoc = html.replace(/\b(href|src)="(?![a-z]+:|\/|#)/gi, '$1="/'); // site-relative URLs (the Painel's CSP forbids <base>)
    const loaded = new Promise(r => frame.addEventListener('load', r, { once: true }));
    document.body.append(frame);
    await Promise.race([loaded, sleep(4000)]);
    const doc = frame.contentDocument;
    const win = frame.contentWindow;
    const out = {};
    for (const group of portfolioCopyGroups) {
      for (const [key, , kind] of group.fields) {
        const node = doc?.querySelector(key);
        if (!node) continue;
        if (kind === 'href') { out[key] = { href: node.getAttribute('href') || '' }; continue; }
        const em = node.querySelector('em');
        out[key] = {
          text: readPortfolioCopy(node),
          color: toHex(win.getComputedStyle(node).color) || '#17211e',
          accent: em ? toHex(win.getComputedStyle(em).color) : '',
        };
      }
    }
    frame.remove();
    return originals = out;
  }

  async function renderTexts(root) {
    let base;
    try { base = await loadOriginals(); }
    catch { root.replaceChildren(h('p', { class: 'empty' }, 'Não foi possível ler os textos do site. Verifica a ligação e tenta de novo.')); return; }
    if (!root.isConnected) return;

    const field = (key, label, kind) => {
      const orig = base[key];
      if (!orig) return null;
      const saved = () => pageCopy()[key] || {};
      const wrap = h('div', { class: 'tf' });
      const reset = h('button', { type: 'button', class: 'reset', onclick: () => {
        const cur = saved();
        const clear = Object.fromEntries(Object.keys(cur).filter(k => k !== 'align').map(k => [k, '']));
        if (Object.keys(clear).length) opCopy(key, clear);
        draw();
      } }, 'Repor original');

      if (kind === 'href') {
        const input = h('input', { type: 'url', inputmode: 'url', value: saved().href || orig.href, enterkeyhint: 'done', autocomplete: 'off', spellcheck: 'false' });
        const err = h('span', { class: 'tf-err', role: 'alert' });
        const commit = () => {
          const v = input.value.trim();
          if (v && !/^https:\/\/[^\s"'<>]+$/.test(v)) { err.textContent = 'O endereço tem de começar por https://'; return; }
          err.textContent = '';
          const next = v === orig.href ? '' : v;
          if (next !== (saved().href || '')) opCopy(key, { href: next });
          reset.hidden = !saved().href;
        };
        input.addEventListener('change', commit);
        input.addEventListener('keydown', e => { if (e.key === 'Enter') { e.preventDefault(); input.blur(); } });
        reset.hidden = !saved().href;
        reset.onclick = () => { if (saved().href) opCopy(key, { href: '' }); input.value = orig.href; reset.hidden = true; };
        wrap.append(h('div', { class: 'tf-head' }, h('span', {}, label), reset), input, err);
        return wrap;
      }

      function draw() {
        const cur = saved();
        const text = cur.text || orig.text;
        const area = h('textarea', { rows: Math.min(6, Math.max(1, text.split('\n').length + Math.floor(text.length / 38))), maxlength: 1500 }, text);
        let timer;
        const flush = () => {
          clearTimeout(timer);
          const v = area.value.replace(/\s+$/, '');
          const next = v.trim() === '' || v.trim() === orig.text ? '' : v;
          if (next !== (saved().text || '')) { opCopy(key, { text: next }); syncReset(); }
          accentBox.hidden = !/\*[^*]+\*/.test(area.value);
        };
        area.addEventListener('input', () => { clearTimeout(timer); timer = setTimeout(flush, 800); });
        area.addEventListener('change', flush);
        area.addEventListener('blur', () => { if (!area.value.trim()) area.value = orig.text; });

        const swatch = (which, title, fallback) => {
          const value = cur[which] || fallback || '#17211e';
          const input = h('input', { type: 'color', value, 'aria-label': `${title}: ${label}` });
          const dot = h('span', { class: 'dot' });
          dot.style.background = value;
          const tag = h('small', {}, cur[which] ? value.toUpperCase() : 'original');
          input.addEventListener('input', () => { dot.style.background = input.value; tag.textContent = input.value.toUpperCase(); });
          input.addEventListener('change', () => {
            const next = input.value.toLowerCase() === (fallback || '').toLowerCase() ? '' : input.value.toLowerCase();
            if (next !== (saved()[which] || '')) opCopy(key, { [which]: next });
            tag.textContent = next ? next.toUpperCase() : 'original';
            syncReset();
          });
          return h('label', { class: 'swatch' }, input, dot, h('span', {}, title, ' ', tag));
        };
        const accentBox = swatch('accent', 'Cor do itálico', orig.accent || '#718b45');
        accentBox.hidden = !/\*[^*]+\*/.test(text);
        const syncReset = () => { reset.hidden = !['text', 'color', 'accent'].some(k => saved()[k]); };
        syncReset();
        wrap.replaceChildren(
          h('div', { class: 'tf-head' }, h('span', {}, label), reset),
          area,
          h('div', { class: 'swatches' }, swatch('color', 'Cor do texto', orig.color), accentBox));
      }
      draw();
      return wrap;
    };

    const groups = portfolioCopyGroups.map((g, i) => {
      const fields = g.fields.map(([key, label, kind]) => field(key, label, kind)).filter(Boolean);
      if (!fields.length) return null;
      const edited = g.fields.filter(([key]) => pageCopy()[key]).length;
      return h('details', { class: 'tgroup', open: i === 1 },
        h('summary', {}, h('span', {}, g.name), edited ? h('span', { class: 'tag feat' }, `${edited} alterado${edited > 1 ? 's' : ''}`) : null),
        ...fields);
    }).filter(Boolean);

    root.replaceChildren(
      h('div', { class: 'tips' },
        h('p', {}, 'Muda qualquer texto do site. Fica guardado na hora — não há botão Guardar.'),
        h('p', {}, 'Para ', h('em', {}, 'itálico'), ', põe as palavras entre *asteriscos*. Enter muda de linha. Deixar em branco volta ao texto original.'),
        h('a', { class: 'btn btn-ghost', href: '/', target: '_blank', rel: 'noopener' }, '↗ Ver o site')),
      markBox(),
      ...groups);
  }

  // ---------- the site's symbol (✳): shape and colour, same on every phone ----------
  const MARK_NAMES = { asterisco: 'Asterisco', asterisco6: 'Asterisco de 6 pontas', brilho: 'Brilho', estrela: 'Estrela', flor: 'Flor',
    coracao: 'Coração', circulo: 'Círculo', onda: 'Onda', nenhum: 'Nenhum' };
  function markBox() {
    const box = h('section', { class: 'mark-box', 'aria-labelledby': 'mark-title' });
    const mark = () => state.portfolio.mark && !Array.isArray(state.portfolio.mark) ? state.portfolio.mark : {};
    const setMark = fields => {
      const next = { ...mark() };
      for (const [k, v] of Object.entries(fields)) { if (v && !(k === 'shape' && v === 'asterisco')) next[k] = v; else delete next[k]; }
      if (Object.keys(next).length) state.portfolio.mark = next; else delete state.portfolio.mark;
      enqueue({ send: () => api('mark', fields) });
      draw();
    };
    function draw() {
      const cur = mark();
      const shape = cur.shape || 'asterisco';
      if (cur.color) box.style.setProperty('--mark-color', cur.color); else box.style.removeProperty('--mark-color');
      const options = PORTFOLIO_MARKS.map(m => h('button', { type: 'button', class: 'mark-opt', 'aria-pressed': String(m === shape), 'aria-label': MARK_NAMES[m], title: MARK_NAMES[m],
        onclick: () => { if (m !== shape) setMark({ shape: m }); } },
        m === 'nenhum' ? h('span', { class: 'mark-none' }, 'Nenhum') : h('i', { class: 'jp-mark', 'data-mark': m })));
      const value = cur.color || '#d2f16a';
      const input = h('input', { type: 'color', value, 'aria-label': 'Cor do símbolo' });
      const dot = h('span', { class: 'dot' });
      dot.style.background = cur.color || 'conic-gradient(#d2f16a 0 33%, #f18760 0 66%, #718b45 0)';
      const tag = h('small', {}, cur.color ? cur.color.toUpperCase() : 'original');
      input.addEventListener('input', () => { dot.style.background = input.value; tag.textContent = input.value.toUpperCase(); box.style.setProperty('--mark-color', input.value); });
      input.addEventListener('change', () => setMark({ color: input.value.toLowerCase() }));
      const copy = h('button', { type: 'button', class: 'btn btn-ghost mark-copy', onclick: async () => {
        try { await navigator.clipboard.writeText('✳'); copy.textContent = 'Copiado ✓'; } catch { copy.textContent = '✳'; }
        setTimeout(() => { copy.textContent = 'Copiar ✳'; }, 1600);
      } }, 'Copiar ✳');
      box.replaceChildren(
        h('h2', { id: 'mark-title' }, 'Símbolo'),
        h('p', { class: 'hint' }, 'O pequeno símbolo que aparece nas etiquetas, nos passos e na faixa. Fica igual em iPhone e Android. Para o pôr num texto, escreve ✳ — no site aparece com a forma e a cor escolhidas aqui.'),
        h('div', { class: 'mark-opts', role: 'group', 'aria-label': 'Forma do símbolo' }, ...options),
        h('div', { class: 'swatches' },
          h('label', { class: 'swatch' }, input, dot, h('span', {}, 'Cor do símbolo ', tag)),
          cur.color ? h('button', { type: 'button', class: 'reset', onclick: () => setMark({ color: '' }) }, 'Cores originais') : null,
          copy));
    }
    draw();
    return box;
  }

  function renderList(flashId = null) {
    if (!listEl || !state.portfolio) return;
    const projects = state.portfolio.projects.filter(p => p.gallery !== false);   // story-only photos live in their story
    const uploads = [...state.uploads.values()].filter(u => !state.portfolio.projects.some(p => p.id === u.id));
    const visible = projects.filter(p => p.visible !== false).length;
    const rows = [];

    for (const u of uploads) {
      rows.push(h('article', { class: 'card' },
        h('div', { class: 'thumb' }, h('img', { src: u.preview, alt: '' }),
          h('span', { class: 'ring', 'data-ring': u.id }, u.status === 'error' ? '!' : u.status === 'preparing' ? '…' : `${Math.round(u.progress * 100)}%`)),
        h('div', { class: 'body' },
          h('div', { class: 'open' }, h('span', { class: 't' }, 'Nova fotografia'),
            h('span', { class: 'c' }, u.status === 'error'
              ? h('span', { class: 'tag warn' }, u.error)
              : u.status === 'preparing' ? 'A preparar…' : 'A enviar…')),
          u.status === 'error' ? h('div', { class: 'actions' },
            h('button', { type: 'button', 'aria-label': 'Descartar', class: 'del', onclick: () => { state.uploads.delete(u.id); URL.revokeObjectURL(u.preview); renderList(); } }, '🗑')) : null)));
    }

    projects.forEach((p, i) => {
      const hidden = p.visible === false;
      const label = p.title || 'Sem título';
      rows.push(h('article', { class: `card${hidden ? ' hidden-card' : ''}${p.id === flashId ? ' flash' : ''}`, 'data-id': p.id },
        h('button', { class: 'thumb', type: 'button', 'aria-label': `Editar ${label}`, onclick: () => openEditor(p.id) },
          thumb(p.image, { loading: i > 6 ? 'lazy' : 'eager', decoding: 'async' })),
        h('div', { class: 'body' },
          h('button', { class: 'open', type: 'button', onclick: () => openEditor(p.id) },
            h('span', { class: 't' }, label),
            h('span', { class: 'c' }, categoryLabel(p.category),
              hidden ? h('span', { class: 'tag' }, 'Escondida') : null,
              missing.has(imgSrc(p.image)) ? h('span', { class: 'tag warn' }, 'Fotografia em falta — toca para trocar') : null,
              [p.image, p.imageLarge].includes(state.portfolio.heroImage) ? h('span', { class: 'tag feat' }, 'Capa') : null,
              [p.image, p.imageLarge].includes(state.portfolio.aboutImage) ? h('span', { class: 'tag feat' }, 'Sobre') : null)),
          h('div', { class: 'actions' },
            h('button', { type: 'button', 'aria-label': `Subir ${label}`, disabled: i === 0, onclick: () => opMove(p.id, -1) }, '↑'),
            h('button', { type: 'button', 'aria-label': `Descer ${label}`, disabled: i === projects.length - 1, onclick: () => opMove(p.id, 1) }, '↓'),
            h('button', { type: 'button', 'aria-label': hidden ? `Mostrar ${label}` : `Esconder ${label}`, 'aria-pressed': String(!hidden), onclick: () => opToggle(p.id) }, hidden ? '◌' : '👁'),
            h('button', { type: 'button', class: 'del', 'aria-label': `Apagar ${label}`, onclick: () => opDelete(p.id) }, '🗑')))));
    });

    const count = h('p', { class: 'count' }, projects.length
      ? `${visible} no site${projects.length - visible ? ` · ${projects.length - visible} escondida${projects.length - visible > 1 ? 's' : ''}` : ''}`
      : '');
    listEl.replaceChildren(count, ...(rows.length ? rows : [h('p', { class: 'empty' }, 'Ainda não há fotografias. Toca em “Adicionar fotos” para começar.')]));
    if (flashId) listEl.querySelector(`[data-id="${CSS.escape(flashId)}"]`)?.scrollIntoView({ block: 'nearest', behavior: 'smooth' });
  }

  // ---------- sheets ----------
  function sheet(...content) {
    const dlg = h('dialog', { class: 'sheet' }, h('div', { class: 'sheet-inner' }, h('div', { class: 'grabber' }), ...content));
    dlg.addEventListener('click', e => { if (e.target === dlg) dlg.close(); });
    dlg.addEventListener('close', () => dlg.remove());
    document.body.append(dlg);
    dlg.showModal();
    return dlg;
  }

  function openEditor(id) {
    const card = state.portfolio.projects.find(p => p.id === id);
    if (!card) return;
    const original = { title: card.title || '', note: card.note || '', category: card.category || '', alt: card.alt || '' };
    const values = { ...original };
    let timer;
    const flush = () => {
      clearTimeout(timer);
      const changed = Object.fromEntries(Object.entries(values).filter(([k, v]) => v !== original[k]));
      if (!Object.keys(changed).length) return;
      Object.assign(original, changed);
      opUpdate(id, changed);
    };
    const bind = (el, key) => {
      el.addEventListener('input', () => { values[key] = el.value; clearTimeout(timer); timer = setTimeout(flush, 800); });
      el.addEventListener('change', () => { values[key] = el.value; flush(); });
      return el;
    };
    const cats = h('select', {}, ...(state.portfolio.categories || []).map(c => h('option', { value: c.id, selected: c.id === values.category }, c.label)));
    const photo = h('img', { class: 'sheet-photo', src: imgSrc(card.imageLarge || card.image), alt: '' });
    const photoState = h('span', { class: 'photo-state', hidden: true });
    const swapInput = h('input', { type: 'file', accept: 'image/*', class: 'sr', onchange: e => {
      const file = e.target.files?.[0];
      e.target.value = '';
      if (!file) return;
      const preview = URL.createObjectURL(file);
      photo.src = preview;
      opReplace(id, file, (phase, entry, error) => {
        photoState.hidden = phase === 'done';
        if (phase === 'uploading') photoState.textContent = 'A enviar…';
        if (phase === 'done') { URL.revokeObjectURL(preview); refreshFeatures(); }
        if (phase === 'error') { photoState.textContent = error || 'Não foi possível trocar'; photo.src = imgSrc(card.imageLarge || card.image); }
      });
    } });
    const isFeature = which => {
      const cur = state.portfolio[which === 'hero' ? 'heroImage' : 'aboutImage'];
      const c = state.portfolio.projects.find(p => p.id === id) || card;
      return !!cur && (cur === c.image || cur === c.imageLarge);
    };
    const heroBtn = h('button', { class: 'btn btn-ghost', type: 'button', onclick: () => { opFeature(id, 'hero'); refreshFeatures(); } });
    const aboutBtn = h('button', { class: 'btn btn-ghost', type: 'button', onclick: () => { opFeature(id, 'about'); refreshFeatures(); } });
    function refreshFeatures() {
      heroBtn.textContent = isFeature('hero') ? '✓ Capa do site' : 'Usar como capa';
      aboutBtn.textContent = isFeature('about') ? '✓ Secção Sobre' : 'Usar na secção Sobre';
      heroBtn.disabled = isFeature('hero');
      aboutBtn.disabled = isFeature('about');
    }
    refreshFeatures();
    const dlg = sheet(
      h('div', { class: 'photo-wrap' }, photo, photoState,
        h('label', { class: 'swap' }, swapInput, '⇄ Trocar fotografia')),
      h('div', { class: 'row features' }, heroBtn, aboutBtn),
      h('label', { class: 'f' }, 'Título', bind(h('input', { type: 'text', value: values.title, maxlength: 120, enterkeyhint: 'done' }), 'title')),
      h('label', { class: 'f' }, 'Legenda', bind(h('input', { type: 'text', value: values.note, maxlength: 300, placeholder: 'Ex.: Casamento · Costa da Caparica', enterkeyhint: 'done' }), 'note')),
      h('label', { class: 'f' }, 'Categoria', bind(cats, 'category')),
      h('label', { class: 'f' }, 'Descrição para leitores de ecrã', bind(h('textarea', { maxlength: 300, placeholder: 'O que se vê na fotografia?' }, values.alt), 'alt')),
      h('button', { class: 'btn btn-ink', type: 'button', onclick: () => dlg.close() }, 'Fechar'));
    dlg.querySelectorAll('input[type=text]').forEach(i => i.addEventListener('keydown', e => { if (e.key === 'Enter') { e.preventDefault(); i.blur(); flush(); } }));
    dlg.addEventListener('close', flush);
  }

  function openMenu() {
    const dlg = sheet(
      h('h2', {}, state.name),
      h('ul', { class: 'menu-list' },
        h('li', {}, h('a', { href: '/', target: '_blank', rel: 'noopener' }, '↗', 'Ver o site')),
        h('li', {}, h('button', { type: 'button', onclick: () => { dlg.close(); openInvite(); } }, '✉', `Gerar novo link para ${state.other?.name}`)),
        h('li', {}, h('button', { type: 'button', onclick: () => { dlg.close(); openPassword(); } }, '🔑', 'Mudar a minha palavra-passe')),
        h('li', {}, h('a', { href: `${API}?a=backup` }, '⤓', 'Descarregar cópia de segurança')),
        h('li', {}, h('button', { type: 'button', class: 'muted', onclick: logout }, '⎋', 'Terminar sessão'))));
  }

  async function openInvite() {
    let data;
    try { data = await api('invite'); } catch (ex) { status(ex.data?.error || 'Não foi possível criar o link.', 'err', { ms: 4000 }); return; }
    const text = `Olá ${data.name}! Este é o teu link para o painel do site (válido 3 dias): ${data.url}`;
    const actions = [];
    if (navigator.share) actions.push(h('button', { class: 'btn btn-lime', type: 'button', onclick: () => navigator.share({ title: 'Painel do site', text }).catch(() => {}) }, 'Enviar…'));
    actions.push(h('button', { class: 'btn btn-ghost', type: 'button', onclick: async e => {
      try { await navigator.clipboard.writeText(data.url); e.target.textContent = 'Copiado ✓'; } catch { e.target.textContent = 'Seleciona e copia'; }
    } }, 'Copiar link'));
    sheet(h('h2', {}, `Link para ${data.name}`),
      h('p', {}, `Com este link, ${data.name} escolhe uma palavra-passe nova. Funciona uma vez, durante 3 dias.`),
      h('code', { class: 'link-box' }, data.url),
      h('div', { class: 'row' }, ...actions));
  }

  function openPassword() {
    const err = h('p', { class: 'form-error', role: 'alert' });
    const oldF = pwField('old-pw', 'current-password', 'Palavra-passe atual');
    const newF = pwField('new-pw', 'new-password', 'Palavra-passe nova (10+ caracteres)');
    const submit = h('button', { class: 'btn btn-ink', type: 'submit' }, 'Guardar');
    let dlg;
    const form = h('form', { novalidate: true, onsubmit: async e => {
      e.preventDefault();
      submit.disabled = true;
      try {
        await api('change_password', { old: oldF.querySelector('input').value, new: newF.querySelector('input').value });
        dlg.close();
        status('Palavra-passe mudada ✓', 'ok', { ms: 2500 });
      } catch (ex) { err.textContent = ex.status === 0 ? 'Sem ligação à internet.' : ex.data.error; submit.disabled = false; }
    } }, oldF, newF, err, submit);
    dlg = sheet(h('h2', {}, 'Mudar palavra-passe'), form);
    form.querySelectorAll('.field').forEach(f => { f.style.color = 'var(--muted)'; });
  }

  async function logout() {
    try { await api('logout'); } catch { /* signed out locally anyway */ }
    location.href = '/admin/';
  }

  // ---------- start ----------
  const invite = new URLSearchParams(location.search).get('convite');
  if (boot.error) app.replaceChildren(h('section', { class: 'auth' }, brand(), h('h1', {}, 'Ups.'), h('p', { class: 'lead' }, boot.error)));
  else if (invite) renderInvite(invite);
  else if (state.user) renderMain();
  else renderLogin();
})();
