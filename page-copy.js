const portfolioCopyFields = [
  ['Capa', '#hero-title', '.hero-bottom p'],
  ['Galeria', '.intro-copy h2', '.intro-copy p', '.gallery-foot > span'],
  ['Manifesto', '.manifesto-inner p', '.manifesto-sub'],
  ['Sobre', '.about-copy h2', '.about-copy p:nth-of-type(1)', '.about-copy p:nth-of-type(2)'],
  ['Processo', '.process-head h2', '.process-head p'],
  ...[1, 2, 3].map(n => ['Passo ' + n, '.step:nth-child(' + n + ') h3', '.step:nth-child(' + n + ') p']),
  ['Contacto', '.contact-inner h2', '.contact-note']
];

function applyPortfolioCopy(settings = {}) {
  for (const [, ...selectors] of portfolioCopyFields) {
    for (const selector of selectors) {
      const node = document.querySelector(selector);
      const entry = settings[selector];
      if (!node || !entry) continue;
      if (typeof entry.text === 'string') {
        node.replaceChildren();
        for (const [i, line] of entry.text.split('\n').entries()) {
          if (i) node.append(document.createElement('br'));
          for (const part of line.split(/(\*[^*]+\*)/g)) {
            if (part.startsWith('*') && part.endsWith('*') && part.length > 2) {
              const emphasis = document.createElement('em');
              emphasis.textContent = part.slice(1, -1);
              node.append(emphasis);
            } else node.append(part);
          }
        }
      }
      if (['left', 'center', 'right'].includes(entry.align)) {
        node.style.textAlign = entry.align;
        if (node.parentElement.matches('.manifesto-inner')) node.style.justifySelf = 'stretch';
        if (node.parentElement.matches('.hero-bottom')) node.style.flex = '1';
      }
    }
  }
}
