// ⌘K: jump anywhere, run an action, or search requests, clients, proposals, galleries, photos and stories.
import { h, icon, api, strip, debounce, imgSrc } from './core.js';

const TYPE = {
  pedido: ['inbox', 'Pedido'], cliente: ['users', 'Cliente'], proposta: ['doc', 'Proposta'],
  galeria: ['images', 'Galeria'], foto: ['photo', 'Fotografia'], historia: ['book', 'História'],
};

let dlg = null;

/** commands: [{ label, hint?, icon, run, keywords? , group }] */
export function openPalette(commands) {
  if (dlg?.open) { dlg.querySelector('input').select(); return; }
  let items = [];
  let active = 0;
  let results = [];
  let seq = 0;

  const inputEl = h('input', { type: 'search', class: 'pal-q', placeholder: 'Procurar ou escrever um comando…', 'aria-label': 'Procurar', autocomplete: 'off', spellcheck: 'false', role: 'combobox', 'aria-expanded': 'true', 'aria-controls': 'pal-list' });
  const list = h('div', { class: 'pal-list', id: 'pal-list', role: 'listbox', 'aria-label': 'Resultados' });
  const status = h('p', { class: 'pal-status', 'aria-live': 'polite' });
  dlg = h('dialog', { class: 'palette', 'aria-label': 'Procurar' },
    h('div', { class: 'pal-top' }, icon('search'), inputEl, h('kbd', {}, 'Esc')),
    list,
    h('div', { class: 'pal-foot' }, status, h('span', {}, h('kbd', {}, '↑'), h('kbd', {}, '↓'), ' para escolher, ', h('kbd', {}, 'Enter'), ' para abrir')));
  dlg.addEventListener('click', (e) => { if (e.target === dlg) dlg.close(); });
  dlg.addEventListener('close', () => { dlg.remove(); dlg = null; });

  const choose = (item) => { dlg.close(); item.run(); };

  function draw() {
    const q = strip(inputEl.value.trim());
    const cmds = commands.filter((c) => !q || strip(`${c.label} ${c.keywords || ''}`).includes(q));
    const groups = [];
    const byGroup = new Map();
    for (const c of cmds) { if (!byGroup.has(c.group)) { byGroup.set(c.group, []); groups.push(c.group); } byGroup.get(c.group).push(c); }
    items = [];
    const nodes = [];
    if (results.length) {
      nodes.push(h('p', { class: 'pal-group' }, 'Resultados'));
      for (const r of results) {
        const [ic, kind] = TYPE[r.type] || ['search', ''];
        items.push({ label: r.title, run: () => { location.hash = r.route; } });
        nodes.push(row(items.length - 1, r.image ? h('img', { src: imgSrc(r.image), alt: '', class: 'pal-thumb', loading: 'lazy' }) : icon(ic), r.title, r.subtitle, kind));
      }
    }
    for (const g of groups) {
      nodes.push(h('p', { class: 'pal-group' }, g));
      for (const c of byGroup.get(g)) { items.push(c); nodes.push(row(items.length - 1, icon(c.icon), c.label, '', c.hint)); }
    }
    if (!items.length) nodes.push(h('p', { class: 'pal-none' }, q.length >= 2 ? 'Nada encontrado.' : 'Escreve pelo menos duas letras.'));
    active = Math.min(active, Math.max(0, items.length - 1));
    list.replaceChildren(...nodes);
    mark();
  }

  function row(i, lead, title, sub, hint) {
    return h('button', { type: 'button', class: 'pal-item', role: 'option', id: `pal-${i}`, 'data-i': i,
      onclick: () => choose(items[i]), onpointermove: () => { if (active !== i) { active = i; mark(false); } } },
      h('span', { class: 'pal-ic' }, lead),
      h('span', { class: 'pal-text' }, h('span', { class: 'pal-t' }, title), sub ? h('span', { class: 'pal-s' }, sub) : null),
      hint ? h('span', { class: 'pal-hint' }, hint) : null);
  }

  function mark(scroll = true) {
    list.querySelectorAll('.pal-item').forEach((el) => {
      const on = Number(el.dataset.i) === active;
      el.classList.toggle('is-active', on);
      el.setAttribute('aria-selected', String(on));
      if (on && scroll) el.scrollIntoView({ block: 'nearest' });
    });
    inputEl.setAttribute('aria-activedescendant', items.length ? `pal-${active}` : '');
  }

  const search = debounce(async (q) => {
    const mine = ++seq;
    if (q.length < 2) { results = []; status.textContent = ''; draw(); return; }
    status.textContent = 'A procurar…';
    try {
      const r = await api('search', { q });
      if (mine !== seq || !dlg) return;
      results = r.results || [];
      status.textContent = results.length ? `${results.length} ${results.length === 1 ? 'resultado' : 'resultados'}` : '';
      active = 0;
      draw();
    } catch { if (mine === seq) status.textContent = 'Sem ligação para procurar.'; }
  }, 160);

  inputEl.addEventListener('input', () => { active = 0; draw(); search(inputEl.value.trim()); });
  inputEl.addEventListener('keydown', (e) => {
    if (e.key === 'ArrowDown') { e.preventDefault(); active = (active + 1) % Math.max(1, items.length); mark(); }
    else if (e.key === 'ArrowUp') { e.preventDefault(); active = (active - 1 + items.length) % Math.max(1, items.length); mark(); }
    else if (e.key === 'Enter') { e.preventDefault(); if (items[active]) choose(items[active]); }
  });

  document.body.append(dlg);
  dlg.showModal();
  draw();
  inputEl.focus();
}
