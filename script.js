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
  let allCards = [];
  let visibleCards = [];
  let activePhoto = 0;
  let activeFilter = 'all';

  const closeMenu = () => {
    menuButton.setAttribute('aria-expanded', 'false');
    menuButton.setAttribute('aria-label', 'Abrir menu');
    mobileMenu.classList.remove('open');
    mobileMenu.setAttribute('aria-hidden', 'true');
    document.body.classList.remove('locked');
  };
  menuButton.addEventListener('click', () => {
    const opening = menuButton.getAttribute('aria-expanded') !== 'true';
    menuButton.setAttribute('aria-expanded', String(opening));
    menuButton.setAttribute('aria-label', opening ? 'Fechar menu' : 'Abrir menu');
    mobileMenu.classList.toggle('open', opening);
    mobileMenu.setAttribute('aria-hidden', String(!opening));
    document.body.classList.toggle('locked', opening);
  });
  mobileMenu.querySelectorAll('a').forEach(link => link.addEventListener('click', closeMenu));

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
  const makeCard = (project, categories) => {
    const card = document.createElement('button');
    card.type = 'button';
    card.className = `photo-card reveal${project.layout === 'tall' ? ' card-tall' : ''}${project.layout === 'wide' ? ' card-wide' : ''}`;
    card.dataset.category = project.category;
    card.dataset.title = project.title;
    card.dataset.note = project.note;
    card.setAttribute('aria-label', `${project.title}, ${categories.get(project.category) || project.category}`);

    const image = document.createElement('img');
    image.src = project.image;
    if (project.imageLarge && project.imageLarge !== project.image) {
      image.srcset = `${project.image} 1600w, ${project.imageLarge} 3200w`;
      image.sizes = project.layout === 'wide' ? '(max-width: 760px) 100vw, 66vw' : '(max-width: 760px) 50vw, 33vw';
    }
    card.dataset.large = project.imageLarge || project.image;
    image.alt = project.alt;
    image.loading = 'lazy';
    image.decoding = 'async';
    const overlay = document.createElement('span');
    overlay.className = 'photo-overlay';
    const title = document.createElement('span');
    title.textContent = project.title;
    const note = document.createElement('small');
    note.textContent = project.note;
    overlay.append(title, note);
    const open = document.createElement('span');
    open.className = 'photo-open';
    open.setAttribute('aria-hidden', 'true');
    open.textContent = '↗';
    card.append(image, overlay, open);
    return card;
  };

  const applyFilter = id => {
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
      card.style.transitionDelay = `${Math.min(index * 45, 270)}ms`;
      requestAnimationFrame(() => card.classList.add('in-view'));
    });
    galleryStatus.textContent = visibleCards.length ? '' : 'Ainda não há fotografias nesta categoria.';
  };

  const openPhoto = index => {
    if (!visibleCards.length) return;
    activePhoto = (index + visibleCards.length) % visibleCards.length;
    const card = visibleCards[activePhoto];
    const image = card.querySelector('img');
    lightboxImage.src = card.dataset.large || image.currentSrc || image.src;
    lightboxImage.alt = image.alt;
    lightboxTitle.textContent = card.dataset.title;
    lightboxNote.textContent = card.dataset.note;
    lightbox.classList.add('open');
    lightbox.setAttribute('aria-hidden', 'false');
    document.body.classList.add('locked');
    lightbox.querySelector('.lightbox-close').focus();
  };
  const closePhoto = () => {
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
    const data = await fetchJson(`content.php?t=${Date.now()}`).catch(() => fetchJson('portfolio.json'));
    if (!Array.isArray(data.projects) || !Array.isArray(data.categories)) throw new Error('portfolio.json está num formato inválido.');

    if (data.heroImage) {
      document.querySelector('.hero-image').src = data.heroImage;
      document.querySelector('.hero-image').alt = data.heroAlt || 'Fotografia de destaque de Júlia Pamplona';
    }
    if (data.aboutImage) {
      document.querySelector('.about-image img').src = data.aboutImage;
      document.querySelector('.about-image img').alt = data.aboutAlt || 'Júlia com a câmara durante uma sessão fotográfica';
    }

    applyPortfolioCopy(data.pageCopy);
    data.projects = data.projects.filter(project => project.visible !== false);
    const categories = new Map(data.categories.map(category => [category.id, category.label]));
    filterRow.replaceChildren(makeFilter('all', 'Tudo', data.projects.length), ...data.categories.map(category => makeFilter(category.id, category.label)));
    gallery.replaceChildren(...data.projects.map(project => makeCard(project, categories)));
    allCards = [...gallery.querySelectorAll('.photo-card')];
    allCards.forEach((card, index) => card.addEventListener('click', () => openPhoto(visibleCards.indexOf(card))));
    filterRow.querySelectorAll('.filter').forEach(button => button.addEventListener('click', () => applyFilter(button.dataset.filter)));
    observeReveals(gallery);
    applyFilter(activeFilter);
  };

  lightbox.querySelector('.lightbox-close').addEventListener('click', closePhoto);
  lightbox.querySelector('.lightbox-prev').addEventListener('click', () => openPhoto(activePhoto - 1));
  lightbox.querySelector('.lightbox-next').addEventListener('click', () => openPhoto(activePhoto + 1));
  lightbox.addEventListener('click', event => { if (event.target === lightbox) closePhoto(); });
  window.addEventListener('keydown', event => {
    if (event.key === 'Escape') { closePhoto(); closeMenu(); }
    if (lightbox.classList.contains('open') && event.key === 'ArrowRight') openPhoto(activePhoto + 1);
    if (lightbox.classList.contains('open') && event.key === 'ArrowLeft') openPhoto(activePhoto - 1);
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
    galleryStatus.textContent = `Não foi possível carregar o portefólio: ${error.message}`;
  });
})();

