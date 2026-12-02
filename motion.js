// Page transitions: text lines rising from a mask, photo curtains, parallax and the
// manifesto lighting up word by word. Everything is transform/opacity/clip-path only,
// and nothing runs for visitors who ask their device for reduced motion.
(() => {
  const reduce = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
  const root = document.documentElement;
  const start = performance.now();
  window.siteMotion = { prepareText() {}, enabled: !reduce };
  if (reduce) return;
  root.classList.add('motion');

  const el = (tag, cls) => { const n = document.createElement(tag); n.className = cls; return n; };

  // Wrap each <br>-separated line in a mask so it can slide up into view.
  const splitLines = node => {
    if (!node || node.dataset.split) return;
    const groups = [[]];
    for (const child of [...node.childNodes]) {
      if (child.nodeName === 'BR') groups.push([]);
      else groups[groups.length - 1].push(child);
    }
    const lines = groups.filter(g => g.some(n => n.textContent.trim())).map((group, i) => {
      const line = el('span', 'line');
      const inner = el('span', 'line-inner');
      inner.style.setProperty('--i', i);
      inner.append(...group);
      line.append(inner);
      return line;
    });
    node.replaceChildren(...lines);
    node.dataset.split = '1';
    node.classList.add('lines');
  };

  // Wrap every word (inside <em> too) so the manifesto can light up as it scrolls by.
  const words = [];
  const splitWords = node => {
    if (!node || node.dataset.split) return;
    const walk = parent => {
      for (const child of [...parent.childNodes]) {
        if (child.nodeType === 1) { walk(child); continue; }
        if (child.nodeType !== 3 || !child.textContent.trim()) continue;
        const frag = document.createDocumentFragment();
        for (const part of child.textContent.split(/(\s+)/)) {
          if (!part) continue;
          if (/^\s+$/.test(part)) { frag.append(part); continue; }
          const w = el('span', 'w');
          w.textContent = part;
          words.push(w);
          frag.append(w);
        }
        child.replaceWith(frag);
      }
    };
    walk(node);
    node.dataset.split = '1';
    node.classList.add('scrub');
  };

  // Called by script.js once the Painel's texts are on the page (they replace the HTML).
  window.siteMotion.prepareText = () => {
    const hero = document.querySelector('#hero-title');
    // The hero lines wait for the intro curtain; if the content arrived late, don't wait twice.
    hero?.style.setProperty('--d', `${Math.max(0, 1500 - (performance.now() - start))}ms`);
    splitLines(hero);
    document.querySelectorAll('.intro-copy h2, .about-copy h2, .process-head h2, .contact-inner h2').forEach(splitLines);
    splitWords(document.querySelector('.manifesto-inner p'));
    onScroll();
  };

  // About photo: a frame that clips the curtain and the parallax (the round stamp stays outside).
  const aboutImg = document.querySelector('.about-image img');
  if (aboutImg) {
    const frame = el('span', 'media-frame');
    aboutImg.replaceWith(frame);
    frame.append(aboutImg);
  }

  const hero = document.querySelector('.hero');
  const heroContent = document.querySelector('.hero-content');
  const manifesto = document.querySelector('.manifesto-inner p');
  const aboutFrame = document.querySelector('.about-image');
  let queued = false;
  let lastY = window.scrollY, speed = 1, settle;
  const marquee = document.querySelector('.marquee-track')?.getAnimations?.()[0] || null;

  function onScroll() {
    if (queued) return;
    queued = true;
    requestAnimationFrame(() => {
      queued = false;
      const vh = window.innerHeight;
      const y = window.scrollY;
      if (y < vh * 1.2) {
        // The cover stays put while the next section slides over it like a card on a stack.
        const p = Math.min(1, y / vh);
        hero?.style.setProperty('--stack', p.toFixed(4));
        if (heroContent) {
          heroContent.style.translate = `0 ${(y * -.12).toFixed(1)}px`;
          heroContent.style.opacity = String(Math.max(0, 1 - y / (vh * .75)).toFixed(3));
        }
      }
      if (aboutImg && aboutFrame) {
        const r = aboutFrame.getBoundingClientRect();
        if (r.bottom > 0 && r.top < vh) {
          const p = (r.top + r.height / 2 - vh / 2) / (vh / 2 + r.height / 2); // -1 … 1
          aboutImg.style.translate = `0 ${(p * 7).toFixed(2)}%`;
        }
      }
      // Marquee: speeds up with the scroll, and runs backwards when scrolling up.
      if (marquee) {
        const v = y - lastY;
        speed += ((v === 0 ? 1 : Math.sign(v) * Math.min(6, 1 + Math.abs(v) / 14)) - speed) * .35;
        marquee.playbackRate = speed;
        clearTimeout(settle);
        settle = setTimeout(() => { speed = 1; marquee.playbackRate = 1; }, 180);
      }
      lastY = y;
      if (manifesto && words.length) {
        const r = manifesto.getBoundingClientRect();
        const p = Math.min(1, Math.max(0, (vh * .88 - r.top) / (vh * .5 + r.height)));
        const lit = Math.round(p * words.length);
        words.forEach((w, i) => w.classList.toggle('on', i < lit));
      }
    });
  }
  window.addEventListener('scroll', onScroll, { passive: true });
  window.addEventListener('resize', onScroll, { passive: true });

  // ---------- desktop only: "Ver" cursor on photos, magnetic buttons ----------
  if (!window.matchMedia('(pointer: fine)').matches) return;
  root.classList.add('fine-pointer');
  const cursor = el('div', 'photo-cursor');
  cursor.setAttribute('aria-hidden', 'true');
  cursor.innerHTML = '<span>Ver</span>';
  document.body.append(cursor);
  let cx = -100, cy = -100, tx = -100, ty = -100, raf = 0;
  const follow = () => {
    cx += (tx - cx) * .22; cy += (ty - cy) * .22;
    cursor.style.translate = `${cx.toFixed(1)}px ${cy.toFixed(1)}px`;
    raf = Math.abs(tx - cx) + Math.abs(ty - cy) > .3 ? requestAnimationFrame(follow) : 0;
  };
  document.addEventListener('pointermove', e => {
    tx = e.clientX; ty = e.clientY;
    if (cx < -50) { cx = tx; cy = ty; }
    cursor.classList.toggle('on', !!e.target.closest?.('.photo-card'));
    if (!raf) raf = requestAnimationFrame(follow);
  }, { passive: true });
  document.addEventListener('pointerleave', () => cursor.classList.remove('on'));
  window.addEventListener('scroll', () => cursor.classList.remove('on'), { passive: true });

  // Buttons lean towards the pointer, then spring back.
  document.querySelectorAll('.contact-button, .nav-cta, .round-link, .text-link, .gallery-foot a').forEach(btn => {
    const pull = btn.classList.contains('contact-button') ? .32 : .22;
    btn.addEventListener('pointermove', e => {
      const r = btn.getBoundingClientRect();
      btn.style.translate = `${((e.clientX - r.left - r.width / 2) * pull).toFixed(1)}px ${((e.clientY - r.top - r.height / 2) * pull).toFixed(1)}px`;
    });
    btn.addEventListener('pointerleave', () => { btn.style.translate = ''; });
    btn.classList.add('magnetic');
  });
})();
