// Small SVG charts for the Painel: line/area over time, columns, ranked bars, stat tiles.
// Thin marks, hairline grid, one y-axis, a crosshair tooltip, and a table view for every chart.
import { h, icon, fmt } from './core.js';

const NS = 'http://www.w3.org/2000/svg';
const s = (tag, attrs = {}, ...children) => {
  const el = document.createElementNS(NS, tag);
  for (const [k, v] of Object.entries(attrs)) {
    if (v == null || v === false) continue;
    // Colours given as var(--…) go through CSSOM: presentation attributes don't read custom properties everywhere.
    if ((k === 'fill' || k === 'stroke') && String(v).startsWith('var(')) el.style.setProperty(k, v);
    else el.setAttribute(k, v);
  }
  for (const c of children.flat()) if (c != null) el.append(c.nodeType ? c : document.createTextNode(String(c)));
  return el;
};

/** A clean axis maximum and step for 4 or so ticks. */
function niceScale(max, ints = false) {
  if (!(max > 0)) return { max: ints ? 4 : 1, step: ints ? 1 : 0.25 };
  const raw = max / 4;
  const mag = 10 ** Math.floor(Math.log10(raw));
  let step = [1, 2, 2.5, 5, 10].map((m) => m * mag).find((x) => x >= raw) || 10 * mag;
  if (ints) step = Math.max(1, Math.ceil(step));
  return { max: Math.ceil(max / step) * step, step };
}
const tickText = (v) => (v >= 10000 ? new Intl.NumberFormat('pt-PT', { notation: 'compact', maximumFractionDigits: 1 }).format(v) : fmt.num(v));
const dayLabel = (d) => fmt.day(d);

function tableView(columns, rows) {
  return h('table', { class: 'chart-table' },
    h('thead', {}, h('tr', {}, ...columns.map((c, i) => h('th', { scope: 'col', class: i ? 'num' : '' }, c)))),
    h('tbody', {}, ...rows.map((r) => h('tr', {}, ...r.map((c, i) => (i ? h('td', { class: 'num' }, c) : h('th', { scope: 'row' }, c)))))));
}

/** Wraps a chart: title, optional legend, the plot, and a "table" toggle. */
function frame({ title, sub, legend, plot, table }) {
  const tableWrap = h('div', { class: 'chart-table-wrap', hidden: true }, table);
  const toggle = h('button', { type: 'button', class: 'chart-toggle', 'aria-expanded': 'false', onclick: () => {
    const show = tableWrap.hidden;
    tableWrap.hidden = !show;
    plot.hidden = show;
    if (legend) legend.hidden = show;
    toggle.setAttribute('aria-expanded', String(show));
    toggle.textContent = show ? 'Ver gráfico' : 'Ver tabela';
  } }, 'Ver tabela');
  return h('figure', { class: 'chart' },
    h('figcaption', { class: 'chart-head' }, h('span', {}, h('span', { class: 'chart-title' }, title), sub ? h('span', { class: 'chart-sub' }, sub) : null), toggle),
    legend, plot, tableWrap);
}

function tooltipEl() { return h('div', { class: 'chart-tip', role: 'presentation', hidden: true }); }

function placeTip(tip, box, x, y) {
  tip.hidden = false;
  const w = tip.offsetWidth;
  const left = Math.min(Math.max(4, x + 14), box.clientWidth - w - 4);
  const flip = x + 14 + w > box.clientWidth - 4;
  tip.style.setProperty('left', `${flip ? Math.max(4, x - w - 14) : left}px`);
  tip.style.setProperty('top', `${Math.max(0, y)}px`);
}

/** Responsive: draws on first layout and whenever the box width changes. */
function responsive(box, draw) {
  let last = 0;
  const ro = new ResizeObserver(() => {
    const w = Math.round(box.clientWidth);
    if (w && w !== last) { last = w; draw(w); }
  });
  ro.observe(box);
  return ro;
}

/**
 * Lines over days. series: [{ label, color, values }], labels: ['YYYY-MM-DD', …].
 * One series gets a soft area; two or more get a legend and end labels.
 */
export function lineChart({ title, sub = '', labels, series, height = 200, format = fmt.num, tick = dayLabel, tipLabel = fmt.date, rowLabel = 'Dia' }) {
  const box = h('div', { class: 'chart-box', tabindex: '0', role: 'img' });
  const tip = tooltipEl();
  const single = series.length === 1;
  const legend = single ? null : h('ul', { class: 'chart-legend' }, ...series.map((sr) => h('li', {}, h('span', { class: 'key-line', style: { '--c': sr.color } }), sr.label)));
  const total = (sr) => sr.values.reduce((a, b) => a + b, 0);
  box.setAttribute('aria-label', `${title}. ${series.map((sr) => `${sr.label}: ${format(total(sr))} no total`).join('; ')}. A tabela tem os valores de cada ${rowLabel.toLowerCase()}.`);
  let state = { i: -1, xs: [], pad: null };

  function draw(width) {
    const pad = { l: 40, r: single ? 16 : 92, t: 12, b: 26 };
    const W = width, H = height;
    const pw = W - pad.l - pad.r, ph = H - pad.t - pad.b;
    const max = Math.max(1, ...series.flatMap((sr) => sr.values));
    const { max: ymax, step } = niceScale(max, true);
    const n = labels.length;
    const x = (i) => pad.l + (n === 1 ? pw / 2 : (i * pw) / (n - 1));
    const y = (v) => pad.t + ph - (v / ymax) * ph;
    const svg = s('svg', { viewBox: `0 0 ${W} ${H}`, width: W, height: H, class: 'chart-svg', 'aria-hidden': 'true' });
    for (let v = 0; v <= ymax + 1e-9; v += step) {
      svg.append(s('line', { x1: pad.l, x2: W - pad.r, y1: y(v), y2: y(v), class: v === 0 ? 'axis' : 'grid' }));
      svg.append(s('text', { x: pad.l - 8, y: y(v) + 4, class: 'tick', 'text-anchor': 'end' }, tickText(v)));
    }
    const every = Math.max(1, Math.ceil(n / Math.max(2, Math.floor(pw / 74))));
    for (let i = 0; i < n; i += every) svg.append(s('text', { x: x(i), y: H - 6, class: 'tick', 'text-anchor': i === 0 ? 'start' : 'middle' }, tick(labels[i])));
    for (const sr of series) {
      const pts = sr.values.map((v, i) => `${x(i).toFixed(1)},${y(v).toFixed(1)}`);
      if (single) svg.append(s('path', { d: `M${x(0)},${y(0)} L${pts.join(' L')} L${x(n - 1)},${y(0)} Z`, class: 'area', fill: sr.color }));
      svg.append(s('polyline', { points: pts.join(' '), class: 'line', stroke: sr.color }));
    }
    // End dots and labels (labels only when they don't collide).
    const ends = series.map((sr) => ({ sr, v: sr.values[n - 1] || 0, y: y(sr.values[n - 1] || 0) }));
    const collide = ends.some((a, i) => ends.some((b, j) => j > i && Math.abs(a.y - b.y) < 15));
    for (const e of ends) {
      svg.append(s('circle', { cx: x(n - 1), cy: e.y, r: 4, fill: e.sr.color, class: 'dot' }));
      if (!single && !collide) svg.append(s('text', { x: x(n - 1) + 10, y: e.y + 4, class: 'end-label' }, s('tspan', { class: 'end-name' }, `${e.sr.label} `), format(e.v)));
    }
    const cross = s('line', { y1: pad.t, y2: pad.t + ph, class: 'cross', visibility: 'hidden' });
    const marks = s('g', {}, ...series.map((sr) => s('circle', { r: 4, fill: sr.color, class: 'dot', visibility: 'hidden' })));
    svg.append(cross, marks);
    box.replaceChildren(svg, tip);
    state = { i: -1, x, y, n, pad, cross, marks, H };
  }

  function show(i) {
    if (!state.x || i < 0 || i >= state.n) return;
    state.i = i;
    const cx = state.x(i);
    state.cross.setAttribute('x1', cx); state.cross.setAttribute('x2', cx); state.cross.setAttribute('visibility', 'visible');
    [...state.marks.children].forEach((c, k) => { c.setAttribute('cx', cx); c.setAttribute('cy', state.y(series[k].values[i] || 0)); c.setAttribute('visibility', 'visible'); });
    tip.replaceChildren(h('p', { class: 'tip-head' }, tipLabel(labels[i])),
      ...series.map((sr) => h('p', { class: 'tip-row' }, h('span', { class: 'key-line', style: { '--c': sr.color } }), h('strong', {}, format(sr.values[i] || 0)), h('span', {}, sr.label))));
    placeTip(tip, box, cx, 4);
  }
  function hide() {
    tip.hidden = true;
    if (!state.cross) return;
    state.cross.setAttribute('visibility', 'hidden');
    [...state.marks.children].forEach((c) => c.setAttribute('visibility', 'hidden'));
  }
  box.addEventListener('pointermove', (e) => {
    if (!state.x) return;
    const r = box.getBoundingClientRect();
    const px = e.clientX - r.left;
    let best = 0, dist = Infinity;
    for (let i = 0; i < state.n; i++) { const d = Math.abs(state.x(i) - px); if (d < dist) { dist = d; best = i; } }
    show(best);
  });
  box.addEventListener('pointerleave', hide);
  box.addEventListener('focus', () => show(state.i >= 0 ? state.i : labels.length - 1));
  box.addEventListener('blur', hide);
  box.addEventListener('keydown', (e) => {
    if (e.key === 'ArrowRight') { e.preventDefault(); show(Math.min(labels.length - 1, state.i + 1)); }
    if (e.key === 'ArrowLeft') { e.preventDefault(); show(Math.max(0, state.i - 1)); }
  });
  responsive(box, draw);
  const table = tableView([rowLabel, ...series.map((sr) => sr.label)], labels.map((d, i) => [tipLabel(d), ...series.map((sr) => format(sr.values[i] || 0))]));
  return frame({ title, sub, legend, plot: box, table });
}

/** Columns per day (one series). */
export function columnChart({ title, sub = '', labels, values, color = 'var(--s3)', label = 'Total', height = 150, format = fmt.num, tick = dayLabel, tipLabel = fmt.date, rowLabel = 'Dia' }) {
  const box = h('div', { class: 'chart-box', role: 'img' });
  const tip = tooltipEl();
  const sum = values.reduce((a, b) => a + b, 0);
  box.setAttribute('aria-label', `${title}. ${format(sum)} no total. A tabela tem os valores de cada ${rowLabel.toLowerCase()}.`);

  function draw(W) {
    const pad = { l: 40, r: 16, t: 10, b: 26 };
    const H = height, pw = W - pad.l - pad.r, ph = H - pad.t - pad.b;
    const n = values.length;
    const { max: ymax, step } = niceScale(Math.max(1, ...values), true);
    const band = pw / n;
    const bw = Math.max(2, Math.min(24, band - 2));
    const y = (v) => pad.t + ph - (v / ymax) * ph;
    const svg = s('svg', { viewBox: `0 0 ${W} ${H}`, width: W, height: H, class: 'chart-svg' });
    for (let v = 0; v <= ymax + 1e-9; v += step) {
      svg.append(s('line', { x1: pad.l, x2: W - pad.r, y1: y(v), y2: y(v), class: v === 0 ? 'axis' : 'grid', 'aria-hidden': 'true' }));
      svg.append(s('text', { x: pad.l - 8, y: y(v) + 4, class: 'tick', 'text-anchor': 'end', 'aria-hidden': 'true' }, tickText(v)));
    }
    const every = Math.max(1, Math.ceil(n / Math.max(2, Math.floor(pw / 74))));
    for (let i = 0; i < n; i += every) svg.append(s('text', { x: pad.l + band * i + band / 2, y: H - 6, class: 'tick', 'text-anchor': 'middle', 'aria-hidden': 'true' }, tick(labels[i])));
    values.forEach((v, i) => {
      const cx = pad.l + band * i + band / 2;
      const g = s('g', { class: 'col', tabindex: '-1' });
      g.append(s('rect', { x: pad.l + band * i, y: pad.t, width: band, height: ph, class: 'hit' }));
      if (v > 0) {
        const top = y(v), x0 = cx - bw / 2, r = Math.min(4, bw / 2, (pad.t + ph - top));
        g.append(s('path', { class: 'bar', fill: color, d: `M${x0},${pad.t + ph} V${top + r} Q${x0},${top} ${x0 + r},${top} H${x0 + bw - r} Q${x0 + bw},${top} ${x0 + bw},${top + r} V${pad.t + ph} Z` }));
      }
      g.addEventListener('pointerenter', () => {
        tip.replaceChildren(h('p', { class: 'tip-head' }, tipLabel(labels[i])), h('p', { class: 'tip-row' }, h('span', { class: 'key-box', style: { '--c': color } }), h('strong', {}, format(v)), h('span', {}, label)));
        placeTip(tip, box, cx, 4);
        g.classList.add('is-hover');
      });
      g.addEventListener('pointerleave', () => { tip.hidden = true; g.classList.remove('is-hover'); });
      svg.append(g);
    });
    box.replaceChildren(svg, tip);
  }
  responsive(box, draw);
  const table = tableView([rowLabel, label], labels.map((d, i) => [tipLabel(d), format(values[i] || 0)]));
  return frame({ title, sub, legend: null, plot: box, table });
}

/** Ranked horizontal bars (one hue). rows: [{ label, value, note? }]. */
export function barList({ title, sub = '', rows, format = fmt.num, color = 'var(--s1)', emptyText = 'Ainda sem dados.', unit = '' }) {
  const max = Math.max(1, ...rows.map((r) => r.value));
  const list = rows.length
    ? h('ol', { class: 'barlist' }, ...rows.map((r) => h('li', { title: r.note || null },
      h('span', { class: 'bl-label' }, h('span', { class: 'bl-name' }, r.label), r.note ? h('span', { class: 'bl-note' }, r.note) : null),
      h('span', { class: 'bl-track', 'aria-hidden': 'true' }, h('span', { class: 'bl-bar', style: { '--w': `${Math.max(1.5, (r.value / max) * 100)}%`, '--c': color } })),
      h('span', { class: 'bl-value' }, format(r.value), unit))))
    : h('p', { class: 'chart-empty' }, emptyText);
  const head = h('figcaption', { class: 'chart-head' }, h('span', {}, h('span', { class: 'chart-title' }, title), sub ? h('span', { class: 'chart-sub' }, sub) : null));
  return h('figure', { class: 'chart chart-bars' }, head, list);
}

/** label, value (already formatted), delta (number, % or absolute), period text, up-is-good. */
export function statTile({ label, value, delta = null, period = '', goodUp = true, hint = '' }) {
  let d = null;
  if (delta != null && isFinite(delta)) {
    const up = delta > 0, flat = delta === 0;
    const good = flat ? null : (up === goodUp);
    d = h('p', { class: `stat-delta ${flat ? '' : good ? 'is-good' : 'is-bad'}`.trim() },
      flat ? null : icon(up ? 'up' : 'down'),
      h('span', {}, flat ? `Igual ${period}` : `${up ? '+' : '−'}${fmt.num(Math.abs(delta))}% ${period}`));
  }
  return h('div', { class: 'stat' }, h('p', { class: 'stat-label' }, label), h('p', { class: 'stat-value' }, value), d, hint ? h('p', { class: 'stat-hint' }, hint) : null);
}

export const pctChange = (now, before) => (before > 0 ? Math.round(((now - before) / before) * 100) : now > 0 ? null : 0);
