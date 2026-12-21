(() => {
  const reduceMotion = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
  const menuButton = document.querySelector('.menu-toggle');
  const mobileMenu = document.querySelector('.mobile-menu');
  const gallery = document.querySelector('.gallery');
  const filterRow = document.querySelector('#filters');
  const galleryStatus = document.querySelector('#gallery-status');
  const lightbox = document.querySelector('.lightbox');
  const lightboxImage = lightbox.querySelector('img');
  const lightboxTitle = lightbox.querySelector('figcaption span');
  const lightboxNote = lightbox.querySelector('figcaption small');
  // The English home (/en/) uses the same script: its words, and category names by id.
  const EN = document.documentElement.lang === "en";
  const words = EN
    ? { open: "Open menu", close: "Close menu", all: "All", story: "Story", empty: "No photographs in this category yet.", failed: "The portfolio could not be loaded: ", heroAlt: "Featured photograph by Júlia Pamplona", aboutAlt: "Júlia with her camera during a photo session" }
    : { open: "Abrir menu", close: "Fechar menu", all: "Tudo", story: "História", empty: "Ainda não há fotografias nesta categoria.", failed: "Não foi possível carregar o portefólio: ", heroAlt: "Fotografia de destaque de Júlia Pamplona", aboutAlt: "Júlia com a câmara durante uma sessão fotográfica" };
  const categoryEn = { casais: "Couples", retratos: "Portraits", alimentos: "Food", visual: "Brand" };
  const categoryLabel = category => (EN && categoryEn[category.id]) || category.label;
  // Photo texts: the English ones from the Painel; captions without one are translated word by word (as in i18n.php).
  const noteWords = { Casais: 'Couples', Casal: 'Couple', Casamento: 'Wedding', Retrato: 'Portrait', Retratos: 'Portraits', Alimentos: 'Food', Maternidade: 'Maternity',
    Bastidores: 'Behind the scenes', 'Olhar editorial': 'Editorial', 'Hora dourada': 'Golden hour', 'Ao ar livre': 'Outdoors', 'Em casa': 'At home', Estúdio: 'Studio',
    Exterior: 'Outdoors', 'História real': 'A real story', Lisboa: 'Lisbon', Londres: 'London', Restaurante: 'Restaurant', 'Identidade visual': 'Brand' };
  // Photo paths in the content are relative ("assets/…", "photo.php?f=…"): from the root, they also work under /en/.
  const fromRoot = src => (!src || /^(https?:|\/|data:|blob:)/.test(src) ? src : `/${src}`);
  const photoText = (project, key) => {
    const pt = project[key] || '';
    if (!EN) return pt;
    if ((project[`${key}En`] || '').trim()) return project[`${key}En`].trim();
    return key === 'note' && pt ? pt.split('·').map(part => noteWords[part.trim()] || part.trim()).join(' · ') : pt;
  };
  let allCards = [];
  let visibleCards = [];
  let activePhoto = 0;
  let activeFilter = 'all';

  const closeMenu = () => {
    menuButton.setAttribute('aria-expanded', 'false');
    menuButton.setAttribute('aria-label', words.open);
    mobileMenu.classList.remove('open');
    mobileMenu.setAttribute('aria-hidden', 'true');
    document.body.classList.remove('locked');
  };
  menuButton.addEventListener('click', () => {
    const opening = menuButton.getAttribute('aria-expanded') !== 'true';
    menuButton.setAttribute('aria-expanded', String(opening));
    menuButton.setAttribute('aria-label', opening ? words.close : words.open);
    mobileMenu.classList.toggle('open', opening);
    mobileMenu.setAttribute('aria-hidden', String(!opening));
    document.body.classList.toggle('locked', opening);
  });
  mobileMenu.querySelectorAll('a').forEach(link => link.addEventListener('click', closeMenu));

  // ---------- smooth in-page navigation ----------
  // Eased scrolling driven by JS (CSS smooth scrolling is too quick, and some phones ignore it).
  // Links to #contacto land with the Instagram button centred, then the button calls for a tap.
  const contactButton = document.querySelector('.contact-button');
  const easeInOut = t => (t < .5 ? 4 * t * t * t : 1 - Math.pow(-2 * t + 2, 3) / 2);
  const headerOffset = () => parseFloat(getComputedStyle(document.documentElement).scrollPaddingTop) || 0;
  let scrollRun = 0;

  const targetFor = hash => {
    if (hash === '#top' || hash === '#') return () => 0;
    const section = document.getElementById(decodeURIComponent(hash.slice(1)));
    if (!section) return null;
    if (section.id === 'contacto' && contactButton) {
      return () => {
        const r = contactButton.getBoundingClientRect();
        return window.scrollY + r.top + r.height / 2 - window.innerHeight / 2;
      };
    }
    return () => window.scrollY + section.getBoundingClientRect().top - headerOffset();
  };

  const smoothScroll = (target, done) => {
    const run = ++scrollRun;
    const startY = window.scrollY;
    const maxY = () => document.documentElement.scrollHeight - window.innerHeight;
    const clampY = y => Math.max(0, Math.min(maxY(), y));
    if (reduceMotion) { window.scrollTo(0, clampY(target())); done?.(); return; }
    const distance = Math.abs(clampY(target()) - startY);
    const duration = Math.min(1600, Math.max(800, distance * .55));
    const cancel = () => { scrollRun++; };
    const stopOn = ['wheel', 'touchstart', 'keydown'];
    stopOn.forEach(type => window.addEventListener(type, cancel, { passive: true, once: true }));
    const cleanup = () => stopOn.forEach(type => window.removeEventListener(type, cancel));
    document.documentElement.classList.add('js-scrolling');
    const t0 = performance.now();
    const step = now => {
      if (run !== scrollRun) { cleanup(); document.documentElement.classList.remove('js-scrolling'); return; }
      const t = Math.min(1, (now - t0) / duration);
      // The target is measured every frame, so photos loading on the way don't make it miss.
      window.scrollTo(0, startY + (clampY(target()) - startY) * easeInOut(t));
      if (t < 1) { requestAnimationFrame(step); return; }
      cleanup();
      document.documentElement.classList.remove('js-scrolling');
      done?.();
    };
    requestAnimationFrame(step);
  };

  const callAttention = () => {
    if (!contactButton) return;
    contactButton.classList.remove('nudge');
    void contactButton.offsetWidth; // restart the animation if it is already playing
    contactButton.classList.add('nudge');
  };
  contactButton?.addEventListener('animationend', event => {
    if (event.animationName === 'nudge-pop') contactButton.classList.remove('nudge');
  });

  document.addEventListener('click', event => {
    const link = event.target.closest('a[href^="#"]');
    if (!link || event.defaultPrevented || event.button !== 0 || event.metaKey || event.ctrlKey || event.shiftKey) return;
    const hash = link.getAttribute('href');
    const target = targetFor(hash);
    if (!target) return;
    event.preventDefault();
    const toContact = hash === '#contacto';
    if (hash !== '#top' && location.hash !== hash) history.pushState(null, '', hash);
    if (hash === '#top' && location.hash) history.pushState(null, '', location.pathname + location.search);
    smoothScroll(target, () => {
      if (toContact) {
        callAttention();
        if (event.detail === 0) contactButton.focus({ preventScroll: true }); // keyboard users land on the button
      } else if (hash !== '#top') {
        const section = document.getElementById(hash.slice(1));
        section.setAttribute('tabindex', '-1');
        section.focus({ preventScroll: true });
      }
    });
  });

  // A soft, repeating glow while the Instagram button is on screen.
  if (contactButton && 'IntersectionObserver' in window && !reduceMotion) {
    new IntersectionObserver(([entry]) => contactButton.classList.toggle('is-live', entry.isIntersecting), { threshold: .6 })
      .observe(contactButton);
  }

  const progress = document.createElement('div');
  progress.className = 'scroll-progress';
  progress.setAttribute('aria-hidden', 'true');
  document.body.append(progress);
  let ticking = false;
  window.addEventListener('scroll', () => {
    if (ticking) return;
    ticking = true;
    requestAnimationFrame(() => {
      const range = document.documentElement.scrollHeight - window.innerHeight;
      progress.style.transform = `scaleX(${range > 0 ? window.scrollY / range : 0})`;
      ticking = false;
    });
  }, { passive: true });

  let revealObserver;
  if ('IntersectionObserver' in window && !reduceMotion) {
    revealObserver = new IntersectionObserver(entries => entries.forEach(entry => {
      if (entry.isIntersecting) {
        entry.target.classList.add('in-view');
        revealObserver.unobserve(entry.target);
      }
    }), { threshold: 0.12, rootMargin: '0px 0px -35px 0px' });
  }
  const observeReveals = root => {
    const items = root.querySelectorAll('.reveal');
    if (!revealObserver) items.forEach(item => item.classList.add('in-view'));
    else items.forEach(item => revealObserver.observe(item));
  };
  observeReveals(document);

  const makeFilter = (id, label, count) => {
    const button = document.createElement('button');
    button.className = `filter${id === 'all' ? ' active' : ''}`;
    button.type = 'button';
    button.dataset.filter = id;
    button.setAttribute('aria-pressed', String(id === 'all'));
    button.append(document.createTextNode(label));
    if (id === 'all') {
      const amount = document.createElement('span');
      amount.textContent = String(count);
      button.append(' ', amount);
    }
    return button;
  };
  const makeCard = (project, categories, storyOf = new Map()) => {
    const story = storyOf.get(project.id);
    const card = document.createElement(story ? 'a' : 'button');
    if (story) { card.href = `/historias/${story}`; card.dataset.story = story; } else card.type = 'button';
    card.className = `photo-card reveal${project.layout === 'tall' ? ' card-tall' : ''}${project.layout === 'wide' ? ' card-wide' : ''}`;
    card.dataset.category = project.category;
    card.dataset.title = photoText(project, 'title');
    card.dataset.note = photoText(project, 'note');
    card.setAttribute('aria-label', `${photoText(project, 'title')}, ${categories.get(project.category) || project.category}`);

    const image = document.createElement('img');
    image.src = fromRoot(project.image);
    if (project.imageLarge && project.imageLarge !== project.image) {
      image.srcset = `${fromRoot(project.image)} 1600w, ${fromRoot(project.imageLarge)} 3200w`;
      image.sizes = project.layout === 'wide' ? '(max-width: 760px) 100vw, 66vw' : '(max-width: 760px) 50vw, 33vw';
    }
    card.dataset.large = fromRoot(project.imageLarge || project.image);
    image.alt = photoText(project, 'alt');
    image.loading = 'lazy';
    image.decoding = 'async';
    const overlay = document.createElement('span');
    overlay.className = 'photo-overlay';
    const title = document.createElement('span');
    title.textContent = photoText(project, 'title');
    const note = document.createElement('small');
    note.textContent = photoText(project, 'note');
    overlay.append(title, note);
    const open = document.createElement('span');
    open.className = 'photo-open';
    open.setAttribute('aria-hidden', 'true');
    open.textContent = '↗';
    card.append(image, overlay, open);
    if (story) {
      const tag = document.createElement('span');
      tag.className = 'photo-story-tag';
      tag.textContent = words.story;
      card.append(tag);
    }
    return card;
  };

  let filterTimer;
  const applyFilter = (id, { animate = false } = {}) => {
    if (animate && window.siteMotion?.enabled && id !== activeFilter) {
      // Fade the current photos out, then uncover the new set (the gallery keeps its height meanwhile).
      clearTimeout(filterTimer);
      gallery.style.minHeight = `${gallery.offsetHeight}px`;
      gallery.classList.add('leaving');
      filterTimer = setTimeout(() => {
        gallery.classList.remove('leaving');
        applyFilter(id);
        setTimeout(() => { gallery.style.minHeight = ''; }, 900);
      }, 260);
      activeFilter = id;
      filterRow.querySelectorAll('.filter').forEach(button => button.classList.toggle('active', button.dataset.filter === id));
      return;
    }
    activeFilter = id;
    filterRow.querySelectorAll('.filter').forEach(button => {
      const active = button.dataset.filter === id;
      button.classList.toggle('active', active);
      button.setAttribute('aria-pressed', String(active));
    });
    visibleCards = allCards.filter(card => id === 'all' || card.dataset.category === id);
    allCards.forEach(card => card.classList.toggle('filtered-out', !visibleCards.includes(card)));
    visibleCards.forEach((card, index) => {
      card.classList.remove('in-view');
      card.style.transitionDelay = `${Math.min(index * 70, 420)}ms`;
      requestAnimationFrame(() => requestAnimationFrame(() => card.classList.add('in-view')));
      setTimeout(() => { card.style.transitionDelay = ''; }, 1800); // so hover effects aren't delayed later
    });
    galleryStatus.textContent = visibleCards.length ? '' : words.empty;
  };

  // ---------- photo viewer transitions ----------
  const motionOn = () => window.siteMotion?.enabled;
  const ease = 'cubic-bezier(.77,0,.18,1)';
  // Where an object-fit: contain image is actually drawn inside its box.
  const drawnRect = (img, ratio) => {
    const box = img.getBoundingClientRect();
    if (!ratio || !box.width || !box.height) return box;
    const w = Math.min(box.width, box.height * ratio);
    const h = w / ratio;
    return { left: box.left + (box.width - w) / 2, top: box.top + (box.height - h) / 2, width: w, height: h };
  };
  const onScreen = r => r.bottom > 0 && r.top < window.innerHeight && r.width > 0;
  const flyGhost = (src, from, to, { duration = 750, fadeOut = false } = {}) => {
    const ghost = document.createElement('img');
    ghost.className = 'lightbox-ghost';
    ghost.src = src;
    ghost.alt = '';
    document.body.append(ghost);
    const frame = r => ({ left: `${r.left}px`, top: `${r.top}px`, width: `${r.width}px`, height: `${r.height}px` });
    const anim = ghost.animate([{ ...frame(from), opacity: 1 }, { ...frame(to), opacity: fadeOut ? 0 : 1 }], { duration, easing: ease, fill: 'forwards' });
    return anim.finished.catch(() => {}).then(() => ghost);
  };
  let zoomRun = 0;

  const openPhoto = (index, direction = 0) => {
    if (!visibleCards.length) return;
    const wasOpen = lightbox.classList.contains('open');
    activePhoto = (index + visibleCards.length) % visibleCards.length;
    const card = visibleCards[activePhoto];
    const image = card.querySelector('img');
    const large = card.dataset.large || image.currentSrc || image.src;
    const run = ++zoomRun;
    if (motionOn() && !wasOpen && image.complete && image.naturalWidth) {
      // Fly the photo from its card to its place in the viewer, then load the full-size file.
      const from = image.getBoundingClientRect();
      const ratio = image.naturalWidth / image.naturalHeight;
      lightboxImage.src = image.currentSrc || image.src;
      lightbox.classList.add('zooming');
      lightboxImage.decode().catch(() => {}).then(() => requestAnimationFrame(() => {
        if (run !== zoomRun) return;
        flyGhost(image.currentSrc || image.src, from, drawnRect(lightboxImage, ratio)).then(ghost => {
          if (run === zoomRun) lightbox.classList.remove('zooming');
          requestAnimationFrame(() => ghost.remove());
          const full = new Image();
          full.onload = () => { if (run === zoomRun) lightboxImage.src = large; };
          full.src = large;
        });
      }));
    } else {
      lightboxImage.src = large;
      if (motionOn() && wasOpen && direction) {
        lightboxImage.animate([{ opacity: 0, transform: `translateX(${direction * 48}px) scale(.98)` }, { opacity: 1, transform: 'none' }],
          { duration: 520, easing: 'cubic-bezier(.16,1,.3,1)' });
      }
    }
    lightboxImage.alt = image.alt;
    lightboxTitle.textContent = card.dataset.title;
    lightboxNote.textContent = card.dataset.note;
    lightbox.classList.add('open');
    lightbox.setAttribute('aria-hidden', 'false');
    document.body.classList.add('locked');
    lightbox.querySelector('.lightbox-close').focus();
  };
  const closePhoto = () => {
    if (!lightbox.classList.contains('open')) return;
    const card = visibleCards[activePhoto];
    const thumb = card?.querySelector('img');
    if (motionOn() && thumb && lightboxImage.naturalWidth) {
      // Fly back into the card if it's on screen, otherwise just fade.
      const to = card.getBoundingClientRect();
      const from = drawnRect(lightboxImage, lightboxImage.naturalWidth / lightboxImage.naturalHeight);
      const run = ++zoomRun;
      if (onScreen(to)) {
        lightbox.classList.add('zooming');
        flyGhost(lightboxImage.currentSrc || lightboxImage.src, from, to, { duration: 650 }).then(ghost => {
          lightbox.classList.remove('zooming');
          ghost.animate([{ opacity: 1 }, { opacity: 0 }], { duration: 180 }).finished.then(() => ghost.remove());
          if (run === zoomRun) lightboxImage.src = '';
        });
        lightbox.classList.remove('open');
        lightbox.setAttribute('aria-hidden', 'true');
        document.body.classList.remove('locked');
        return;
      }
    }
    lightbox.classList.remove('open');
    lightbox.setAttribute('aria-hidden', 'true');
    document.body.classList.remove('locked');
    lightboxImage.src = '';
  };

  const loadPortfolio = async () => {
    const fetchJson = async url => {
      const response = await fetch(url, { cache: 'no-cache' });
      if (!response.ok) throw new Error(`${url} não foi encontrado.`);
      return response.json();
    };
    // Live content from the Painel; the repo's portfolio.json is only a fallback.
    // The query string makes every visit skip any CDN/page cache, so dashboard edits show at once.
    const data = await fetchJson(`/content.php?t=${Date.now()}`).catch(() => fetchJson('/portfolio.json'));
    if (!Array.isArray(data.projects) || !Array.isArray(data.categories)) throw new Error('portfolio.json está num formato inválido.');

    if (data.heroImage) {
      document.querySelector('.hero-image').src = fromRoot(data.heroImage);
      document.querySelector('.hero-image').alt = (!EN && data.heroAlt) || words.heroAlt;
    }
    if (data.aboutImage) {
      document.querySelector('.about-image img').src = fromRoot(data.aboutImage);
      document.querySelector('.about-image img').alt = (!EN && data.aboutAlt) || words.aboutAlt;
    }

    if (!EN) applyPortfolioCopy(data.pageCopy);   // texts edited in the Painel are Portuguese
    applyPortfolioMark(data.mark);
    window.siteMotion?.prepareText();
    data.projects = data.projects.filter(project => project.visible !== false && project.gallery !== false);
    const categories = new Map(data.categories.map(category => [category.id, categoryLabel(category)]));
    filterRow.replaceChildren(makeFilter('all', words.all, data.projects.length), ...data.categories.map(category => makeFilter(category.id, categoryLabel(category))));
    const storyOf = new Map();
    (data.stories || []).forEach(story => (story.photos || []).forEach(id => { if (!storyOf.has(id)) storyOf.set(id, story.slug); }));
    gallery.replaceChildren(...data.projects.map(project => makeCard(project, categories, storyOf)));
    allCards = [...gallery.querySelectorAll('.photo-card')];
    // Photos that belong to a story open it (a normal link); the others open the lightbox.
    allCards.forEach(card => { if (!card.dataset.story) card.addEventListener('click', () => openPhoto(visibleCards.indexOf(card))); });
    filterRow.querySelectorAll('.filter').forEach(button => button.addEventListener('click', () => applyFilter(button.dataset.filter, { animate: true })));
    observeReveals(gallery);
    applyFilter(activeFilter);
  };

  lightbox.querySelector('.lightbox-close').addEventListener('click', closePhoto);
  lightbox.querySelector('.lightbox-prev').addEventListener('click', () => openPhoto(activePhoto - 1, -1));
  lightbox.querySelector('.lightbox-next').addEventListener('click', () => openPhoto(activePhoto + 1, 1));
  lightbox.addEventListener('click', event => { if (event.target === lightbox) closePhoto(); });
  window.addEventListener('keydown', event => {
    if (event.key === 'Escape') { closePhoto(); closeMenu(); }
    if (lightbox.classList.contains('open') && event.key === 'ArrowRight') openPhoto(activePhoto + 1, 1);
    if (lightbox.classList.contains('open') && event.key === 'ArrowLeft') openPhoto(activePhoto - 1, -1);
  });

  if (!reduceMotion && matchMedia('(pointer: fine)').matches) {
    const hero = document.querySelector('.hero');
    const heroImage = document.querySelector('.hero-image');
    hero.addEventListener('pointermove', event => {
      const rect = hero.getBoundingClientRect();
      const x = (event.clientX - rect.left) / rect.width - .5;
      const y = (event.clientY - rect.top) / rect.height - .5;
      heroImage.style.transform = `scale(1.025) translate(${x * -9}px, ${y * -7}px)`;
    });
    hero.addEventListener('pointerleave', () => { heroImage.style.transform = 'scale(1)'; });
  }

  loadPortfolio().catch(error => {
    window.siteMotion?.prepareText();
    galleryStatus.textContent = words.failed + error.message;
  });
})();

