// Story pages: "Mais fotografias" opens collapsed, and every photo opens a full-screen
// viewer to browse the whole story (arrows, keys, swipe). Without JavaScript the grid
// shows every photo and each one links to its large version.
(() => {
  const story = document.querySelector('.story');
  if (!story) return;
  const reduce = matchMedia('(prefers-reduced-motion: reduce)').matches;

  // ---- collapse a long "Mais fotografias" ----
  const grid = story.querySelector('[data-more-grid]');
  const FIRST = 12;
  if (grid && grid.children.length > FIRST + 3) {
    const total = grid.children.length;
    grid.classList.add('is-collapsed');
    const button = document.createElement('button');
    button.type = 'button';
    button.className = 'contact-button story-more-btn';
    button.innerHTML = `Ver todas as ${total} fotografias <span>↓</span>`;
    button.setAttribute('aria-expanded', 'false');
    button.addEventListener('click', () => {
      grid.classList.remove('is-collapsed');
      button.remove();
      grid.children[FIRST]?.querySelector('a, img')?.focus?.();
    });
    grid.after(button);
  }

  // ---- viewer ----
  const links = [...story.querySelectorAll('a[data-full]')];
  if (!links.length) return;
  const items = links.map(a => ({ src: a.href, alt: a.querySelector('img')?.alt || '', caption: a.dataset.caption || a.closest('figure')?.querySelector('figcaption')?.textContent || '' }));

  const viewer = document.createElement('div');
  viewer.className = 'story-viewer';
  viewer.setAttribute('role', 'dialog');
  viewer.setAttribute('aria-modal', 'true');
  viewer.setAttribute('aria-label', 'Fotografias da história');
  viewer.hidden = true;
  viewer.innerHTML = `
    <button type="button" class="sv-close" aria-label="Fechar">×</button>
    <button type="button" class="sv-prev" aria-label="Fotografia anterior">‹</button>
    <figure><img alt=""><figcaption><span class="sv-cap"></span><span class="sv-count" aria-live="polite"></span></figcaption></figure>
    <button type="button" class="sv-next" aria-label="Fotografia seguinte">›</button>`;
  document.body.append(viewer);
  const img = viewer.querySelector('img');
  const cap = viewer.querySelector('.sv-cap');
  const count = viewer.querySelector('.sv-count');
  let at = 0;
  let opener = null;

  const preload = i => { const it = items[(i + items.length) % items.length]; if (it) { const im = new Image(); im.src = it.src; } };
  const show = (i, dir = 0) => {
    at = (i + items.length) % items.length;
    const it = items[at];
    if (!reduce && dir) img.animate([{ opacity: 0, transform: `translateX(${dir * 24}px)` }, { opacity: 1, transform: 'none' }], { duration: 220, easing: 'cubic-bezier(.2,.7,.15,1)' });
    img.src = it.src;
    img.alt = it.alt;
    cap.textContent = it.caption;
    count.textContent = `${at + 1} / ${items.length}`;
    preload(at + 1); preload(at - 1);
  };
  const open = (i, from) => {
    opener = from || document.activeElement;
    viewer.hidden = false;
    document.documentElement.classList.add('sv-open');
    show(i);
    if (!reduce) viewer.animate([{ opacity: 0 }, { opacity: 1 }], { duration: 200 });
    viewer.querySelector('.sv-close').focus();
  };
  const close = () => {
    viewer.hidden = true;
    document.documentElement.classList.remove('sv-open');
    opener?.focus?.();
  };

  links.forEach((a, i) => a.addEventListener('click', event => {
    if (event.metaKey || event.ctrlKey || event.shiftKey || event.button) return;
    event.preventDefault();
    open(i, a);
  }));
  viewer.querySelector('.sv-close').addEventListener('click', close);
  viewer.querySelector('.sv-prev').addEventListener('click', () => show(at - 1, -1));
  viewer.querySelector('.sv-next').addEventListener('click', () => show(at + 1, 1));
  viewer.addEventListener('click', event => { if (event.target === viewer || event.target.tagName === 'FIGURE') close(); });
  window.addEventListener('keydown', event => {
    if (viewer.hidden) return;
    if (event.key === 'Escape') close();
    else if (event.key === 'ArrowRight') show(at + 1, 1);
    else if (event.key === 'ArrowLeft') show(at - 1, -1);
    else if (event.key === 'Tab') {               // keep focus inside the viewer
      const f = [...viewer.querySelectorAll('button')];
      const i = f.indexOf(document.activeElement);
      event.preventDefault();
      f[(i + (event.shiftKey ? -1 : 1) + f.length) % f.length].focus();
    }
  });
  // Swipe on phones.
  let x0 = null;
  viewer.addEventListener('pointerdown', e => { x0 = e.clientX; });
  viewer.addEventListener('pointerup', e => {
    if (x0 === null) return;
    const dx = e.clientX - x0;
    x0 = null;
    if (Math.abs(dx) > 50) show(at + (dx < 0 ? 1 : -1), dx < 0 ? 1 : -1);
  });
})();
