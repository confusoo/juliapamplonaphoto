// Site: the public pages — texts and colours, the symbol, service pages, testimonials, prices and the restaurant estimator.
/* global portfolioCopyGroups, readPortfolioCopy, PORTFOLIO_MARKS */
import {
  h, icon, state, api, fmt, toast, fail, btn, iconBtn, empty, loading, loadError, pageHead, panel, field, input, textarea, select, toggle,
  enqueue, adopt, sleep, setGuard, confirmDialog, plural, copy,
} from '../core.js';

let root;
const P = () => state.portfolio;

export function mount(el, route) { root = el; show(route); }
export function update(route) { show(route); }
export function unmount() { setGuard(null); }

function show(route) {
  setGuard(null);
  const sub = route.params[0] || '';
  if (sub === 'textos') return textsView();
  if (sub === 'servicos') return servicesView(route.params[1]);
  if (sub === 'testemunhos') return testimonialsView();
  if (sub === 'precos') return pricesView();
  return hub();
}

// ---------- hub ----------
function hub() {
  const p = P();
  const shown = p.projects.filter((x) => x.visible !== false && x.gallery !== false).length;
  const published = (p.stories || []).filter((s) => s.published).length;
  const edited = Object.keys(p.pageCopy && !Array.isArray(p.pageCopy) ? p.pageCopy : {}).length;
  const custom = Object.keys(p.serviceCopy || {}).length;
  const testimonials = (p.testimonials || []).filter((t) => t.visible !== false).length;
  const pk = state.meta?.packages || [];
  const priced = pk.filter((x) => (p.prices || {})[x.id]).length;
  const tiles = [
    ['photo', 'Fotografias', '#/fotos', `${plural(shown, 'fotografia', 'fotografias')} no site`],
    ['book', 'Histórias', '#/historias', published ? `${plural(published, 'publicada', 'publicadas')}` : 'Nenhuma publicada'],
    ['type', 'Textos e cores', '#/site/textos', edited ? `${plural(edited, 'texto mudado', 'textos mudados')}` : 'Textos originais'],
    ['layout', 'Páginas de serviço', '#/site/servicos', custom ? `${plural(custom, 'página com textos teus', 'páginas com textos teus')}` : 'Textos originais'],
    ['quote', 'Testemunhos', '#/site/testemunhos', testimonials ? `${plural(testimonials, 'visível', 'visíveis')}` : 'Ainda nenhum'],
    ['tag', 'Preços e calculadora', '#/site/precos', `${priced} de ${pk.length} pacotes com preço`],
  ];
  root.replaceChildren(
    pageHead('Site', { sub: 'Tudo o que aparece em juliapamplonaphoto.com. As alterações ficam online na hora.', actions: [btn('Ver o site', { ic: 'ext', href: '/', attrs: { target: '_blank', rel: 'noopener' } })] }),
    h('div', { class: 'hub' }, ...tiles.map(([ic, title, href, note]) => h('a', { class: 'hub-tile', href }, h('span', { class: 'hub-ic' }, icon(ic)), h('span', { class: 'hub-text' }, h('strong', {}, title), h('span', {}, note)), icon('chevR')))));
}

// ---------- texts and colours (front page) ----------
const pageCopy = () => {
  if (!P().pageCopy || Array.isArray(P().pageCopy)) P().pageCopy = {};
  return P().pageCopy;
};
function opCopy(key, fields) {
  const copyMap = pageCopy();
  const entry = { ...(copyMap[key] || {}) };
  for (const [k, v] of Object.entries(fields)) { if (v) entry[k] = v; else delete entry[k]; }
  if (Object.keys(entry).length) copyMap[key] = entry; else delete copyMap[key];
  enqueue({ send: () => api('copy', { key, ...fields }) });
}
const toHex = (rgb) => {
  const m = String(rgb).match(/\d+(\.\d+)?/g);
  if (!m || m.length < 3) return '';
  return '#' + m.slice(0, 3).map((n) => Math.round(+n).toString(16).padStart(2, '0')).join('');
};

// The site's original texts and colours, read from index.html itself (rendered off-screen, without its scripts).
let originals = null;
async function loadOriginals() {
  if (originals) return originals;
  const res = await fetch('/index.html', { cache: 'no-cache', credentials: 'same-origin' });
  if (!res.ok) throw new Error('index.html');
  const html = (await res.text()).replace(/<script[\s\S]*?<\/script>/gi, '');
  const frame = h('iframe', { class: 'measure', 'aria-hidden': 'true', tabindex: '-1' });
  frame.srcdoc = html.replace(/\b(href|src)="(?![a-z]+:|\/|#)/gi, '$1="/');
  const loaded = new Promise((r) => frame.addEventListener('load', r, { once: true }));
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
      out[key] = { text: readPortfolioCopy(node), color: toHex(win.getComputedStyle(node).color) || '#17211e', accent: em ? toHex(win.getComputedStyle(em).color) : '' };
    }
  }
  frame.remove();
  return (originals = out);
}

async function textsView() {
  root.replaceChildren(pageHead('Textos e cores', { back: { href: '#/site', label: 'Site' } }), loading('A ler os textos do site…'));
  let base;
  try { base = await loadOriginals(); } catch (e) { root.replaceChildren(pageHead('Textos e cores', { back: { href: '#/site', label: 'Site' } }), loadError(e, textsView)); return; }
  if (!root.isConnected) return;

  const fieldFor = (key, label, kind) => {
    const orig = base[key];
    if (!orig) return null;
    const saved = () => pageCopy()[key] || {};
    const wrap = h('div', { class: 'copy-field' });
    const reset = h('button', { type: 'button', class: 'link-btn' }, 'Repor original');
    if (kind === 'href') {
      const inp = input({ type: 'url', inputmode: 'url', value: saved().href || orig.href, autocomplete: 'off', spellcheck: 'false' });
      const err = h('span', { class: 'field-error', role: 'alert' });
      const commit = () => {
        const v = inp.value.trim();
        if (v && !/^https:\/\/[^\s"'<>]+$/.test(v)) { err.textContent = 'O endereço tem de começar por https://'; return; }
        err.textContent = '';
        const next = v === orig.href ? '' : v;
        if (next !== (saved().href || '')) opCopy(key, { href: next });
        reset.hidden = !saved().href;
      };
      inp.addEventListener('change', commit);
      inp.addEventListener('keydown', (e) => { if (e.key === 'Enter') { e.preventDefault(); inp.blur(); } });
      reset.hidden = !saved().href;
      reset.onclick = () => { if (saved().href) opCopy(key, { href: '' }); inp.value = orig.href; reset.hidden = true; };
      wrap.append(h('div', { class: 'copy-head' }, h('span', { class: 'field-label' }, label), reset), inp, err);
      return wrap;
    }
    function draw() {
      const cur = saved();
      const text = cur.text || orig.text;
      const area = textarea(text, { rows: Math.min(6, Math.max(1, text.split('\n').length + Math.floor(text.length / 46))), maxlength: 1500, 'aria-label': label });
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
        const inp = h('input', { type: 'color', value, 'aria-label': `${title}: ${label}` });
        const dot = h('span', { class: 'dot', style: { background: value } });
        const tag = h('small', {}, cur[which] ? value.toUpperCase() : 'original');
        inp.addEventListener('input', () => { dot.style.background = inp.value; tag.textContent = inp.value.toUpperCase(); });
        inp.addEventListener('change', () => {
          const next = inp.value.toLowerCase() === (fallback || '').toLowerCase() ? '' : inp.value.toLowerCase();
          if (next !== (saved()[which] || '')) opCopy(key, { [which]: next });
          tag.textContent = next ? next.toUpperCase() : 'original';
          syncReset();
        });
        return h('label', { class: 'swatch' }, inp, dot, h('span', {}, title, ' ', tag));
      };
      const accentBox = swatch('accent', 'Cor do itálico', orig.accent || '#718b45');
      accentBox.hidden = !/\*[^*]+\*/.test(text);
      const syncReset = () => { reset.hidden = !['text', 'color', 'accent'].some((k) => saved()[k]); };
      reset.onclick = () => {
        const curNow = saved();
        const clear = Object.fromEntries(Object.keys(curNow).filter((k) => k !== 'align').map((k) => [k, '']));
        if (Object.keys(clear).length) opCopy(key, clear);
        draw();
      };
      syncReset();
      wrap.replaceChildren(h('div', { class: 'copy-head' }, h('span', { class: 'field-label' }, label), reset), area, h('div', { class: 'swatches' }, swatch('color', 'Cor do texto', orig.color), accentBox));
    }
    draw();
    return wrap;
  };

  const groups = portfolioCopyGroups.map((g, i) => {
    const fields = g.fields.map(([key, label, kind]) => fieldFor(key, label, kind)).filter(Boolean);
    if (!fields.length) return null;
    const edited = g.fields.filter(([key]) => pageCopy()[key]).length;
    return h('details', { class: 'fold', open: i === 1 },
      h('summary', {}, h('span', {}, g.name), edited ? h('span', { class: 'chip is-good' }, `${edited} ${edited > 1 ? 'mudados' : 'mudado'}`) : null, icon('chevD')),
      h('div', { class: 'fold-body' }, ...fields));
  }).filter(Boolean);

  root.replaceChildren(
    pageHead('Textos e cores', { back: { href: '#/site', label: 'Site' }, sub: 'Muda qualquer texto da página inicial. Fica guardado na hora: não há botão Guardar.', actions: [btn('Ver o site', { ic: 'ext', href: '/', attrs: { target: '_blank', rel: 'noopener' } })] }),
    h('div', { class: 'tip' }, icon('pencil'), h('p', {}, 'Para ', h('em', {}, 'itálico'), ', põe as palavras entre *asteriscos*. Enter muda de linha. Deixar em branco volta ao texto original.')),
    h('div', { class: 'texts-layout' }, h('div', { class: 'stack' }, ...groups), h('aside', {}, markBox())));
}

// ---------- the site's symbol ----------
const MARK_NAMES = { asterisco: 'Asterisco', asterisco6: 'Asterisco de 6 pontas', brilho: 'Brilho', estrela: 'Estrela', flor: 'Flor', coracao: 'Coração', circulo: 'Círculo', onda: 'Onda', nenhum: 'Nenhum' };
function markBox() {
  const box = h('section', { class: 'panel mark-box', 'aria-labelledby': 'mark-title' });
  const mark = () => (P().mark && !Array.isArray(P().mark) ? P().mark : {});
  const setMark = (fields) => {
    const next = { ...mark() };
    for (const [k, v] of Object.entries(fields)) { if (v && !(k === 'shape' && v === 'nenhum')) next[k] = v; else delete next[k]; }
    if (Object.keys(next).length) P().mark = next; else delete P().mark;
    enqueue({ send: () => api('mark', fields) });
    draw();
  };
  function draw() {
    const cur = mark();
    const shape = cur.shape && cur.shape !== 'asterisco' ? cur.shape : 'nenhum';   // no symbol unless one is chosen
    if (cur.color) box.style.setProperty('--mark-color', cur.color); else box.style.removeProperty('--mark-color');
    const options = PORTFOLIO_MARKS.filter((m) => m !== 'asterisco').map((m) => h('button', { type: 'button', class: 'mark-opt', 'aria-pressed': String(m === shape), 'aria-label': MARK_NAMES[m], title: MARK_NAMES[m], onclick: () => { if (m !== shape) setMark({ shape: m }); } },
      m === 'nenhum' ? h('span', { class: 'mark-none' }, 'Nenhum') : h('i', { class: 'jp-mark', 'data-mark': m })));
    const value = cur.color || '#d2f16a';
    const inp = h('input', { type: 'color', value, 'aria-label': 'Cor do símbolo' });
    const dot = h('span', { class: 'dot', style: { background: cur.color || 'conic-gradient(#d2f16a 0 33%, #f18760 0 66%, #718b45 0)' } });
    const tag = h('small', {}, cur.color ? cur.color.toUpperCase() : 'original');
    inp.addEventListener('input', () => { dot.style.background = inp.value; tag.textContent = inp.value.toUpperCase(); box.style.setProperty('--mark-color', inp.value); });
    inp.addEventListener('change', () => setMark({ color: inp.value.toLowerCase() }));
    box.replaceChildren(
      h('div', { class: 'panel-head' }, h('div', {}, h('h2', { id: 'mark-title' }, 'Símbolo'), h('p', { class: 'panel-sub' }, 'O pequeno símbolo das etiquetas, dos passos e da faixa. Igual em iPhone e Android. Num texto, escreve ✳ e aparece com a forma e a cor daqui.'))),
      h('div', { class: 'mark-opts', role: 'group', 'aria-label': 'Forma do símbolo' }, ...options),
      h('div', { class: 'swatches' },
        h('label', { class: 'swatch' }, inp, dot, h('span', {}, 'Cor do símbolo ', tag)),
        cur.color ? h('button', { type: 'button', class: 'link-btn', onclick: () => setMark({ color: '' }) }, 'Cores originais') : null,
        btn('Copiar ✳', { onclick: () => copy('✳', 'Copiado: cola num texto') })));
  }
  draw();
  return box;
}

// ---------- service pages ----------
const PAIRS = { includes: ['O que inclui', 8, 'Título', 'Texto'], steps: ['Como funciona', 6, 'Passo', 'Texto'], prep: ['Como preparar a sessão', 8, 'Dica', 'Texto'], faq: ['Perguntas frequentes', 14, 'Pergunta', 'Resposta'] };
let serviceData = null;

async function servicesView(slugParam) {
  const head = (sub) => pageHead('Páginas de serviço', { back: { href: '#/site', label: 'Site' }, sub });
  if (!serviceData) {
    root.replaceChildren(head(null), loading());
    try { serviceData = (await api('service_texts')).services; } catch (e) { root.replaceChildren(head(null), loadError(e, () => servicesView(slugParam))); return; }
  }
  const slugs = Object.keys(serviceData);
  const slug = slugs.includes(slugParam) ? slugParam : slugs[0];
  const svc = serviceData[slug];
  const cur = {};
  // An empty `saved` arrives as a JSON array, where `saved.includes` would be Array.prototype.includes: read own keys only.
  const saved = svc.saved && !Array.isArray(svc.saved) ? svc.saved : {};
  for (const k of Object.keys(svc.original)) cur[k] = structuredClone(Object.hasOwn(saved, k) && saved[k] != null ? saved[k] : svc.original[k]);
  const initial = JSON.stringify(cur);
  setGuard(() => (JSON.stringify(cur) !== initial ? 'Há alterações nesta página de serviço que ainda não foram guardadas.' : ''));

  const tabs = h('div', { class: 'tabs', role: 'tablist' }, ...slugs.map((s) => h('a', { role: 'tab', href: `#/site/servicos/${s}`, 'aria-selected': String(s === slug), class: s === slug ? 'is-active' : '' }, serviceData[s].name)));
  const same = (k) => JSON.stringify(cur[k]) === JSON.stringify(svc.original[k]);
  const resetBtn = (k, redraw) => same(k) ? null : h('button', { type: 'button', class: 'link-btn', onclick: () => { cur[k] = structuredClone(svc.original[k]); redraw(); } }, 'Repor original');

  const textField = (k, label, max, hint, rows = 1) => {
    const wrap = h('div', { class: 'copy-field' });
    const draw = () => {
      const el = rows > 1 ? textarea(cur[k], { rows, maxlength: max }) : input({ value: cur[k], maxlength: max });
      el.addEventListener('input', () => { cur[k] = el.value; head2.replaceChildren(h('span', { class: 'field-label' }, label), resetBtn(k, draw) || ''); });
      const head2 = h('div', { class: 'copy-head' }, h('span', { class: 'field-label' }, label), resetBtn(k, draw));
      wrap.replaceChildren(head2, el, hint ? h('span', { class: 'field-hint' }, hint) : '');
    };
    draw();
    return wrap;
  };

  const pairList = (k) => {
    const [title, max, aLabel, bLabel] = PAIRS[k];
    const sec = h('section', { class: 'panel' });
    const draw = () => {
      const list = cur[k];
      sec.replaceChildren(
        h('div', { class: 'panel-head' }, h('div', {}, h('h2', {}, title), h('p', { class: 'panel-sub' }, `${list.length} de ${max}`)), h('div', { class: 'panel-tools' }, resetBtn(k, draw),
          list.length < max ? btn('Juntar', { ic: 'plus', onclick: () => { list.push(['', '']); draw(); sec.querySelector('.pair:last-of-type input')?.focus(); } }) : null)),
        list.length ? h('ol', { class: 'pairs' }, ...list.map((pair, i) => {
          const a = input({ value: pair[0], maxlength: 160, 'aria-label': `${aLabel} ${i + 1}`, placeholder: aLabel });
          const b = textarea(pair[1], { rows: 2, maxlength: 800, 'aria-label': `${bLabel} ${i + 1}`, placeholder: bLabel });
          a.addEventListener('input', () => { pair[0] = a.value; });
          b.addEventListener('input', () => { pair[1] = b.value; });
          a.addEventListener('change', draw); b.addEventListener('change', draw);
          const mv = (d) => { const j = i + d; if (j < 0 || j >= list.length) return; [list[i], list[j]] = [list[j], list[i]]; draw(); };
          return h('li', { class: 'pair' }, h('div', { class: 'pair-fields' }, a, b), h('div', { class: 'pair-tools' },
            iconBtn('up', 'Subir', () => mv(-1), { disabled: i === 0 }), iconBtn('down', 'Descer', () => mv(1), { disabled: i === list.length - 1 }),
            iconBtn('trash', 'Tirar', () => { list.splice(i, 1); draw(); })));
        })) : h('p', { class: 'muted-note' }, 'Sem itens: a página usa os originais.'));
    };
    draw();
    return sec;
  };

  const deliverables = () => {
    const sec = h('section', { class: 'panel' });
    const draw = () => {
      const list = cur.deliverables;
      sec.replaceChildren(
        h('div', { class: 'panel-head' }, h('div', {}, h('h2', {}, 'O que recebe'), h('p', { class: 'panel-sub' }, `${list.length} de 10`)), h('div', { class: 'panel-tools' }, resetBtn('deliverables', draw),
          list.length < 10 ? btn('Juntar', { ic: 'plus', onclick: () => { list.push(''); draw(); sec.querySelector('li:last-child input')?.focus(); } }) : null)),
        list.length ? h('ol', { class: 'pairs' }, ...list.map((item, i) => {
          const a = input({ value: item, maxlength: 160, 'aria-label': `Item ${i + 1}` });
          a.addEventListener('input', () => { list[i] = a.value; });
          a.addEventListener('change', draw);
          return h('li', { class: 'pair' }, h('div', { class: 'pair-fields' }, a), h('div', { class: 'pair-tools' }, iconBtn('trash', 'Tirar', () => { list.splice(i, 1); draw(); })));
        })) : h('p', { class: 'muted-note' }, 'Sem itens: a página usa os originais.'));
    };
    draw();
    return sec;
  };

  const save = btn('Guardar página', { kind: 'ink', onclick: async () => {
    const fields = {};
    for (const k of Object.keys(svc.original)) {
      let v = cur[k];
      if (Array.isArray(v)) v = v.map((x) => (Array.isArray(x) ? x.map((s) => String(s).trim()) : String(x).trim())).filter((x) => (Array.isArray(x) ? x[0] || x[1] : x));
      else v = String(v).trim();
      fields[k] = JSON.stringify(v) === JSON.stringify(svc.original[k]) ? (Array.isArray(v) ? [] : '') : v;
    }
    save.disabled = true;
    try {
      const r = await api('service_copy', { service: slug, fields });
      adopt({ portfolio: r.portfolio });
      serviceData = null;
      setGuard(null);
      toast('Página guardada');
      servicesView(slug);
    } catch (e) {
      save.disabled = false;
      fail(e.data?.error === 'incomplete item' ? { data: { error: 'Há um item com título sem texto (ou texto sem título).' } } : e);
    }
  } });

  root.replaceChildren(
    head('Os textos de cada página de serviço. Em branco ou «Repor original» volta ao texto de origem.'),
    tabs,
    h('div', { class: 'editor-grid' },
      h('div', { class: 'editor-form' },
        h('section', { class: 'panel stack' },
          textField('kicker', 'Linha por cima do título', 120, null),
          textField('h1', 'Título', 160, 'Para itálico, põe palavras entre *asteriscos*.'),
          textField('lead', 'Introdução', 600, 'Duas frases: o que fazes e para quem. Aparece também no Google.', 4)),
        pairList('includes'), pairList('steps'), pairList('prep'), deliverables(), pairList('faq')),
      h('aside', { class: 'editor-side' }, h('div', { class: 'side-sticky stack' },
        h('p', { class: 'side-label' }, svc.name),
        btn('Ver a página', { ic: 'ext', href: svc.path, attrs: { target: '_blank', rel: 'noopener' } }),
        save,
        h('p', { class: 'muted-note' }, 'As perguntas frequentes também vão para o Google (dados estruturados). Responde de forma direta.')))));
}

// ---------- testimonials ----------
function testimonialsView() {
  const list = JSON.parse(JSON.stringify(P().testimonials || []));
  let initial = JSON.stringify(list);
  setGuard(() => (JSON.stringify(list) !== initial ? 'Há testemunhos por guardar.' : ''));
  const services = [['', 'Todas as páginas'], ...Object.entries(state.meta?.services || {}).filter(([k]) => k !== 'outro').map(([k, s]) => [k, s.name])];
  const listEl = h('div', { class: 'stack' });
  const err = h('p', { class: 'form-error', role: 'alert' });
  const draw = () => {
    listEl.replaceChildren(...(list.length ? list.map((t, i) => {
      const quote = textarea(t.quote, { rows: 3, maxlength: 600, placeholder: 'O que o cliente disse, nas palavras dele.', 'aria-label': `Testemunho ${i + 1}` });
      const name = input({ value: t.name, maxlength: 80, placeholder: 'Nome', 'aria-label': 'Nome' });
      const role = input({ value: t.role || '', maxlength: 120, placeholder: 'Ex.: Restaurante O Farol, Seixal', 'aria-label': 'Quem é' });
      const svc = select(services, t.service || '', { 'aria-label': 'Onde aparece' });
      quote.addEventListener('input', () => { t.quote = quote.value; });
      name.addEventListener('input', () => { t.name = name.value; });
      role.addEventListener('input', () => { t.role = role.value; });
      svc.addEventListener('change', () => { t.service = svc.value; });
      const mv = (d) => { const j = i + d; if (j < 0 || j >= list.length) return; [list[i], list[j]] = [list[j], list[i]]; draw(); };
      return h('article', { class: `panel testimonial${t.visible === false ? ' is-hidden' : ''}` },
        h('span', { class: 'quote-mark', 'aria-hidden': 'true' }, '“'),
        h('div', { class: 'stack' }, quote,
          h('div', { class: 'form-grid is-3' }, field('Nome', name), field('Quem é', role), field('Onde aparece', svc))),
        h('div', { class: 'testimonial-tools' },
          toggle('Visível', t.visible !== false, (v) => { t.visible = v; draw(); }),
          h('span', { class: 'grow' }),
          iconBtn('up', 'Subir', () => mv(-1), { disabled: i === 0 }), iconBtn('down', 'Descer', () => mv(1), { disabled: i === list.length - 1 }),
          iconBtn('trash', 'Apagar testemunho', async () => { if (await confirmDialog({ title: 'Apagar este testemunho?' })) { list.splice(i, 1); draw(); } })));
    }) : [empty('Ainda sem testemunhos.', 'Pede a dois ou três clientes uma frase sobre a experiência. Com autorização, aparecem nas páginas de serviço.')]));
  };
  draw();
  const add = btn('Novo testemunho', { ic: 'plus', onclick: () => { list.push({ quote: '', name: '', role: '', service: '', visible: true }); draw(); listEl.querySelector('article:last-child textarea')?.focus(); } });
  const save = btn('Guardar testemunhos', { kind: 'ink', onclick: async () => {
    err.textContent = '';
    save.disabled = true;
    try {
      const r = await api('testimonials', { testimonials: list });
      adopt({ portfolio: r.portfolio });
      list.splice(0, list.length, ...JSON.parse(JSON.stringify(P().testimonials || [])));
      initial = JSON.stringify(list);
      draw();
      toast('Testemunhos guardados');
    } catch (e) {
      err.textContent = { 'quote too short': 'Cada testemunho precisa de pelo menos 10 caracteres.', 'missing name': 'Falta o nome num testemunho.', 'invalid service': 'Escolhe onde aparece cada testemunho.' }[e.data?.error] || e.message;
    } finally { save.disabled = false; }
  } });
  root.replaceChildren(
    pageHead('Testemunhos', { back: { href: '#/site', label: 'Site' }, sub: 'Aparecem nas páginas de serviço: primeiro os desse serviço, depois os de «Todas as páginas».', actions: [add] }),
    h('div', { class: 'banner' }, icon('alert'), h('p', {}, 'Publica só testemunhos reais, com autorização de quem os escreveu. Podes usar só o primeiro nome.')),
    listEl, err, h('div', { class: 'form-actions' }, save));
}

// ---------- prices and the restaurant estimator ----------
function pricesView() {
  const prices = () => P().prices || {};
  const groups = {};
  for (const pk of state.meta?.packages || []) (groups[pk.serviceName] ||= []).push(pk);
  const priceRows = Object.entries(groups).map(([service, list]) => h('section', { class: 'panel' },
    h('div', { class: 'panel-head' }, h('h2', {}, service)),
    h('div', { class: 'price-list' }, ...list.map((pk) => {
      const inp = input({ type: 'number', inputmode: 'numeric', min: '1', step: '1', value: prices()[pk.id] || '', placeholder: 'sob orçamento', 'aria-label': `Preço a partir de: ${pk.name}` });
      inp.addEventListener('change', async () => {
        const v = inp.value.trim();
        if (v && !(Number.isInteger(+v) && +v > 0)) { toast('Escreve só o número, em euros.', { tone: 'err' }); return; }
        try {
          const r = await api('prices', { prices: { [pk.id]: v } });
          adopt({ portfolio: r.portfolio });
          pk.price = v ? +v : null;
          toast(v ? 'Preço guardado' : 'Agora mostra «sob orçamento»');
        } catch (e) { fail(e.data?.error === 'invalid price' ? { data: { error: 'Esse preço não é válido.' } } : e); }
      });
      return h('label', { class: 'price-row' }, h('span', { class: 'price-name' }, h('strong', {}, pk.name), h('span', {}, pk.for)), h('span', { class: 'price-in' }, h('span', {}, 'a partir de'), inp, h('span', {}, '€')));
    }))));

  // Estimator
  const est = (P().serviceCopy?.restaurantes?.estimator) || {};
  const f = Object.fromEntries(['base', 'perDish', 'space', 'team'].map((k) => [k, input({ type: 'number', inputmode: 'numeric', min: '0', step: '1', value: est[k] || '', placeholder: '0' })]));
  const example = h('p', { class: 'estimate-example', 'aria-live': 'polite' });
  const dishes = input({ type: 'range', min: '1', max: '40', value: '12', 'aria-label': 'Pratos no exemplo' });
  const withSpace = h('input', { type: 'checkbox', checked: true });
  const withTeam = h('input', { type: 'checkbox' });
  const calc = () => {
    const n = (k) => Number(f[k].value) || 0;
    const d = Number(dishes.value);
    if (!n('perDish')) { example.replaceChildren(h('span', {}, 'Define o preço por prato para a calculadora aparecer na página de restaurantes.')); return; }
    const total = n('base') + n('perDish') * d + (withSpace.checked ? n('space') : 0) + (withTeam.checked ? n('team') : 0);
    example.replaceChildren(h('span', {}, `${plural(d, 'prato', 'pratos')}${withSpace.checked ? ', espaço' : ''}${withTeam.checked ? ', equipa' : ''}: `), h('strong', {}, `a partir de ${fmt.eur(total)}`));
  };
  [...Object.values(f), dishes, withSpace, withTeam].forEach((el) => el.addEventListener('input', calc));
  calc();
  const saveEst = btn('Guardar calculadora', { kind: 'ink', onclick: async () => {
    saveEst.disabled = true;
    try {
      const r = await api('service_copy', { service: 'restaurantes', fields: { estimator: Object.fromEntries(Object.entries(f).map(([k, el]) => [k, el.value.trim() || 0])) } });
      adopt({ portfolio: r.portfolio });
      toast(Number(f.perDish.value) ? 'Calculadora guardada' : 'Calculadora escondida do site');
    } catch (e) { fail(e.data?.error === 'invalid price' ? { data: { error: 'Usa só números inteiros, em euros.' } } : e); }
    finally { saveEst.disabled = false; }
  } });
  const unit = (el) => h('span', { class: 'with-unit' }, el, h('span', {}, '€'));
  root.replaceChildren(
    pageHead('Preços e calculadora', { back: { href: '#/site', label: 'Site' }, sub: 'Os preços aparecem nas páginas de serviço como «A partir de … €» e no Google. Em branco mostra «Preço sob orçamento».' }),
    h('div', { class: 'editor-grid' },
      h('div', { class: 'editor-form' }, ...priceRows),
      h('aside', { class: 'editor-side' }, h('div', { class: 'side-sticky' }, panel('Calculadora para restaurantes', { sub: 'Na página de restaurantes, o cliente escolhe quantos pratos e vê um valor «a partir de». O pedido de orçamento já chega com o número de pratos.' },
        h('div', { class: 'form-grid' },
          field('Valor base', unit(f.base), { hint: 'Deslocação e preparação.' }), field('Por prato', unit(f.perDish)),
          field('Com espaço e ambiente', unit(f.space)), field('Com retratos da equipa', unit(f.team))),
        h('div', { class: 'estimate-box' },
          h('p', { class: 'side-label' }, 'Exemplo'),
          h('label', { class: 'range-row' }, h('span', {}, 'Pratos'), dishes),
          h('div', { class: 'row-wrap' }, h('label', { class: 'check-inline' }, withSpace, h('span', {}, 'Espaço')), h('label', { class: 'check-inline' }, withTeam, h('span', {}, 'Equipa'))),
          example),
        h('div', { class: 'form-actions' }, saveEst))))));
}
