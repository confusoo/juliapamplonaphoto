// Every editable text on the front page. Shared by the site (applies the saved
// texts) and the Painel (lists them as fields). The key of each field is its CSS
// selector, which is also the key saved in portfolio.json -> pageCopy.
// Each saved entry can hold text, color (whole text), accent (the *italic* words) and href.
// Elements marked data-keep (arrows ↗, the symbol) stay when a text is replaced.
// A ✳ typed in a text is drawn as the site's symbol (see marks.css).
const portfolioCopyGroups = [
  { name: 'Topo e menu', fields: [
    ['.desktop-nav a:nth-child(1), .mobile-menu a:nth-child(1)', 'Menu: 1.º link'],
    ['.desktop-nav a:nth-child(2), .mobile-menu a:nth-child(2)', 'Menu: 2.º link'],
    ['.desktop-nav a:nth-child(3), .mobile-menu a:nth-child(3)', 'Menu: 3.º link'],
    ['.desktop-nav a:nth-child(4), .mobile-menu a:nth-child(4)', 'Menu: 4.º link'],
    ['.nav-cta', 'Botão do topo'],
    ['.mobile-menu small', 'Rodapé do menu (telemóvel)'],
  ] },
  { name: 'Capa', fields: [
    ['.hero-eyebrow', 'Frase pequena por cima do título'],
    ['#hero-title', 'Título'],
    ['.hero-bottom p', 'Subtítulo'],
    ['.hero-services', 'Linha dos serviços'],
    ['.hero-cta-lime', 'Botão de orçamento'],
    ['.hero-cta-stories', 'Segundo botão'],
    ['.hero-caption span:first-child', 'Legenda em baixo (esquerda)'],
    ['.hero-caption span:last-child', 'Legenda em baixo (direita)'],
    ['.hero-vertical', 'Texto vertical (computador)'],
  ] },
  { name: 'Galeria', fields: [
    ['.intro-section .section-kicker span:first-child', 'Etiqueta da secção (esquerda)'],
    ['.intro-section .section-kicker span:last-child', 'Etiqueta da secção (direita)'],
    ['.intro-copy h2', 'Título'],
    ['.intro-copy p', 'Texto'],
    ['.gallery-foot > span', 'Frase por baixo das fotografias'],
    ['.gallery-foot a', 'Link por baixo das fotografias'],
  ] },
  { name: 'Manifesto', fields: [
    ['.manifesto-inner p', 'Frase grande'],
    ['.manifesto-sub', 'Frase pequena'],
    ['.marquee-track span', 'Faixa em movimento'],
  ] },
  { name: 'Serviços', fields: [
    ['.services .section-kicker span:first-child', 'Etiqueta da secção (esquerda)'],
    ['.services .section-kicker span:last-child', 'Etiqueta da secção (direita)'],
    ['.services-head h2', 'Título'],
    ['.services-head p', 'Texto'],
    ...[1, 2, 3, 4].flatMap(n => [
      ['.service-card:nth-child(' + n + ') h3', 'Serviço ' + n + ': título'],
      ['.service-card:nth-child(' + n + ') p', 'Serviço ' + n + ': texto'],
    ]),
  ] },
  { name: 'Sobre', fields: [
    ['.about .section-kicker span:first-child', 'Etiqueta da secção (esquerda)'],
    ['.about .section-kicker span:last-child', 'Etiqueta da secção (direita)'],
    ['.about-copy h2', 'Título'],
    ['.about-copy p:nth-of-type(1)', '1.º parágrafo'],
    ['.about-copy p:nth-of-type(2)', '2.º parágrafo'],
    ['.about-copy .text-link', 'Link'],
    ['.image-stamp', 'Selo redondo na fotografia'],
  ] },
  { name: 'Processo', fields: [
    ['.process .section-kicker span:first-child', 'Etiqueta da secção (esquerda)'],
    ['.process .section-kicker span:last-child', 'Etiqueta da secção (direita)'],
    ['.process-head h2', 'Título'],
    ['.process-head p', 'Texto'],
    ...[1, 2, 3].flatMap(n => [
      ['.step:nth-child(' + n + ') h3', 'Passo ' + n + ': título'],
      ['.step:nth-child(' + n + ') p', 'Passo ' + n + ': texto'],
    ]),
  ] },
  { name: 'Contacto', fields: [
    ['.contact-inner .eyebrow', 'Etiqueta por cima do título'],
    ['.contact-inner h2', 'Título'],
    ['.contact-note', 'Texto'],
    ['.contact-button', 'Botão'],
    ['.contact-alt', 'Link do formulário'],
    ['.contact-side', 'Texto vertical (computador)'],
  ] },
  { name: 'Rodapé', fields: [
    ['.footer > span', 'Frase'],
    ['.footer div a:nth-child(1)', '1.º link'],
    ['.footer div a:nth-child(2)', '2.º link'],
    ['.footer small', 'Direitos de autor'],
  ] },
  { name: 'Ligações', fields: [
    ['a[href*="instagram.com"]', 'Endereço do Instagram', 'href'],
    ['a[href*="behance.net"]', 'Endereço do Behance', 'href'],
  ] },
];

// Same shape as before ([group, ...selectors]) for anything that still reads it.
const portfolioCopyFields = portfolioCopyGroups.map(g => [g.name, ...g.fields.filter(f => f[2] !== 'href').map(f => f[0])]);

/** The text of an element as the Painel edits it: <br> -> new line, <em> -> *text*. */
function readPortfolioCopy(node) {
  let out = '';
  for (const child of node.childNodes) {
    if (child.nodeType === 3) out += child.textContent;
    else if (child.nodeType !== 1 || child.hasAttribute('data-keep')) continue;
    else if (child.classList.contains('jp-mark')) out += '✳';
    else if (child.tagName === 'BR') out += '\n';
    else if (child.tagName === 'EM') out += '*' + child.textContent + '*';
    else out += child.textContent;
  }
  return out.replace(/[ \t\r\f\v ]+/g, ' ').replace(/ ?\n ?/g, '\n').trim();
}

function portfolioMark() {
  const mark = document.createElement('i');
  mark.className = 'jp-mark';
  mark.setAttribute('aria-hidden', 'true');
  return mark;
}

const PORTFOLIO_MARKS = ['asterisco', 'asterisco6', 'brilho', 'estrela', 'flor', 'coracao', 'circulo', 'onda', 'nenhum'];

/** The symbol chosen in the Painel (shape and colour), on <html>. */
function applyPortfolioMark(mark = {}, root = document.documentElement) {
  const shape = PORTFOLIO_MARKS.includes(mark?.shape) ? mark.shape : '';
  if (shape && shape !== 'asterisco') root.dataset.mark = shape; else delete root.dataset.mark;
  if (/^#[0-9a-f]{6}$/i.test(mark?.color || '')) root.style.setProperty('--mark-color', mark.color);
  else root.style.removeProperty('--mark-color');
}

function writePortfolioCopy(node, text) {
  const kept = [...node.children].filter(c => c.hasAttribute('data-keep'));
  const keptFirst = kept.length && node.firstElementChild === kept[0] && !node.firstChild.textContent.trim();
  const parts = [];
  for (const [i, line] of text.split('\n').entries()) {
    if (i) parts.push(document.createElement('br'));
    for (const part of line.split(/(\*[^*]+\*)/g)) {
      if (part.startsWith('*') && part.endsWith('*') && part.length > 2) {
        const emphasis = document.createElement('em');
        emphasis.textContent = part.slice(1, -1);
        parts.push(emphasis);
      } else if (part) part.split(/(✳\uFE0F?)/).forEach(bit => {     // ✳ in a text becomes the site's symbol
        if (bit.startsWith('✳')) parts.push(portfolioMark());
        else if (bit) parts.push(bit);
      });
    }
  }
  node.replaceChildren(...(kept.length ? (keptFirst ? [...kept, ' ', ...parts] : [...parts, ' ', ...kept]) : parts));
}

function applyPortfolioCopy(settings = {}) {
  if (!settings || typeof settings !== 'object') return;
  for (const [selector, entry] of Object.entries(settings)) {
    if (!entry || typeof entry !== 'object') continue;
    let nodes;
    try { nodes = document.querySelectorAll(selector); } catch { continue; }
    for (const node of nodes) {
      if (typeof entry.text === 'string' && entry.text.trim()) writePortfolioCopy(node, entry.text);
      if (/^#[0-9a-f]{6}$/i.test(entry.color || '')) node.style.color = entry.color;
      if (/^#[0-9a-f]{6}$/i.test(entry.accent || '')) node.querySelectorAll('em').forEach(em => { em.style.color = entry.accent; });
      if (typeof entry.href === 'string' && /^https:\/\/[^\s"'<>]+$/.test(entry.href) && node.tagName === 'A') node.href = entry.href;
      if (['left', 'center', 'right'].includes(entry.align)) {
        node.style.textAlign = entry.align;
        if (node.parentElement.matches('.manifesto-inner')) node.style.justifySelf = 'stretch';
        if (node.parentElement.matches('.hero-bottom')) node.style.flex = '1';
      }
    }
  }
}
