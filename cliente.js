// Client pages: print the proposal; in the gallery, the photo viewer, favourites and sending the selection.
(() => {
  'use strict';
  document.querySelectorAll('[data-print]').forEach((b) => b.addEventListener('click', () => window.print()));

  const dataEl = document.getElementById('gal-data');
  if (!dataEl) return;
  const data = JSON.parse(dataEl.textContent);
  const photos = data.photos;
  const grid = document.querySelector('.gal-grid');
  const base = '/galeria/' + encodeURIComponent(data.token);
  const heart = '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M12 20.6s-7.6-4.6-9.4-9.3C1.4 8 3.4 4.6 6.9 4.4c2-.1 3.6 1 5.1 3 1.5-2 3.1-3.1 5.1-3 3.5.2 5.5 3.6 4.3 6.9-1.8 4.7-9.4 9.3-9.4 9.3z"/></svg>';
  const arrowDown = '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M12 4v12m0 0-5-5m5 5 5-5M5 20h14"/></svg>';

  let toastTimer;
  const toast = (text) => {
    document.querySelector('.gal-toast')?.remove();
    const el = document.createElement('div');
    el.className = 'gal-toast';
    el.setAttribute('role', 'status');
    el.textContent = text;
    (document.querySelector('dialog[open]') || document.body).append(el);
    clearTimeout(toastTimer);
    toastTimer = setTimeout(() => el.remove(), 3800);
  };

  const post = async (action, body) => {
    const r = await fetch(base + '?a=' + action, {
      method: 'POST', credentials: 'same-origin',
      headers: { 'Content-Type': 'application/json', 'X-Requested-With': 'galeria' },
      body: JSON.stringify(body),
    });
    const j = await r.json().catch(() => ({}));
    if (!r.ok) throw new Error(j.error || 'Não foi possível guardar. Verifique a ligação e tente de novo.');
    return j;
  };

  // ---- favourites ----
  const favCount = () => photos.filter((p) => p.fav).length;
  const renderCount = () => {
    const n = favCount();
    document.querySelectorAll('[data-fav-count]').forEach((el) => { el.textContent = n; });
    document.querySelectorAll('[data-fav-word]').forEach((el) => { el.textContent = n === 1 ? 'favorita' : 'favoritas'; });
    const bar = document.querySelector('[data-bar]');
    if (bar) bar.hidden = n === 0;
  };
  const reflect = (i) => {
    const p = photos[i];
    const fig = grid && grid.querySelector('[data-id="' + p.id + '"]');
    if (fig) {
      fig.toggleAttribute('data-fav', p.fav);
      fig.querySelector('.gal-heart')?.setAttribute('aria-pressed', String(p.fav));
    }
    if (viewer.open && current === i) sync();
  };
  const setFav = async (i, on) => {
    if (data.preview) { toast('Pré-visualização: só o cliente pode marcar favoritas.'); return; }
    photos[i].fav = on;
    reflect(i);
    renderCount();
    try {
      await post('favorita', { photo: photos[i].id, on });
    } catch (err) {
      photos[i].fav = !on;
      reflect(i);
      renderCount();
      toast(err.message);
    }
  };
  const pop = (el) => { el.classList.remove('pop'); void el.offsetWidth; el.classList.add('pop'); };

  grid?.addEventListener('click', (e) => {
    const h = e.target.closest('.gal-heart');
    if (h) {
      const i = photos.findIndex((p) => p.id === Number(h.closest('.gal-item').dataset.id));
      pop(h);
      setFav(i, !photos[i].fav);
      return;
    }
    const a = e.target.closest('a[data-open]');
    if (a && !e.metaKey && !e.ctrlKey) { e.preventDefault(); open(Number(a.dataset.open)); }
  });

  const filter = document.querySelector('[data-filter]');
  filter?.addEventListener('click', () => {
    const on = filter.getAttribute('aria-pressed') !== 'true';
    filter.setAttribute('aria-pressed', String(on));
    grid?.classList.toggle('is-favs', on);
    if (on && !favCount()) toast('Ainda não há favoritas. Toque no coração de uma fotografia para a marcar.');
  });

  document.querySelector('[data-zip]')?.addEventListener('click', () => toast('A preparar o ZIP com todas as fotografias. Pode demorar um pouco a começar.'));

  // ---- viewer ----
  const viewer = document.createElement('dialog');
  viewer.className = 'gal-viewer';
  viewer.setAttribute('aria-label', 'Ver fotografia');
  viewer.innerHTML = '<div class="gv-top"><span class="gv-count" aria-live="polite"></span><button class="gv-close" type="button" aria-label="Fechar">×</button></div>'
    + '<figure class="gv-stage"><img alt=""></figure>'
    + '<button class="gv-nav gv-prev" type="button" aria-label="Fotografia anterior">‹</button><button class="gv-nav gv-next" type="button" aria-label="Fotografia seguinte">›</button>'
    + '<div class="gv-bottom">'
    + (data.canFav ? '<button class="gv-btn gv-fav" type="button" aria-pressed="false">' + heart + '<span>Favorita</span></button>' : '')
    + (data.canDl ? '<a class="gv-btn gv-dl" href="#">' + arrowDown + '<span>Descarregar</span></a>' : '')
    + '</div>';
  document.body.append(viewer);
  const img = viewer.querySelector('img');
  const count = viewer.querySelector('.gv-count');
  const favBtn = viewer.querySelector('.gv-fav');
  const dlBtn = viewer.querySelector('.gv-dl');
  let current = 0;
  let pushed = false;

  const shown = () => {
    const onlyFavs = grid?.classList.contains('is-favs');
    const list = photos.map((p, i) => i).filter((i) => !onlyFavs || photos[i].fav);
    return list.length ? list : photos.map((p, i) => i);
  };
  const preload = (i) => { const p = photos[i]; if (p) { const im = new Image(); im.src = p.web; } };
  const sync = () => {
    const p = photos[current];
    const list = shown();
    count.textContent = (list.indexOf(current) + 1) + ' / ' + list.length;
    if (img.dataset.src !== p.web) {
      img.classList.add('is-loading');
      img.dataset.src = p.web;
      img.onload = () => img.classList.remove('is-loading');
      img.src = p.web;
      img.alt = 'Fotografia ' + (current + 1) + ' de ' + photos.length;
    }
    if (favBtn) favBtn.setAttribute('aria-pressed', String(p.fav));
    if (dlBtn && p.dl) { dlBtn.href = p.dl; dlBtn.setAttribute('download', p.name || ''); }
    const k = list.indexOf(current);
    preload(list[(k + 1) % list.length]);
    preload(list[(k - 1 + list.length) % list.length]);
  };
  const open = (i) => {
    current = i;
    sync();
    viewer.showModal();
    if (!pushed) { history.pushState({ galeria: true }, ''); pushed = true; }
  };
  const step = (d) => {
    const list = shown();
    const k = list.indexOf(current);
    current = list[(k + d + list.length) % list.length];
    sync();
  };
  viewer.querySelector('.gv-close').addEventListener('click', () => viewer.close());
  viewer.querySelector('.gv-prev').addEventListener('click', () => step(-1));
  viewer.querySelector('.gv-next').addEventListener('click', () => step(1));
  favBtn?.addEventListener('click', () => { pop(favBtn); setFav(current, !photos[current].fav); });
  dlBtn?.addEventListener('click', () => toast('A descarregar ' + (photos[current].name || 'a fotografia') + '…'));
  viewer.addEventListener('click', (e) => { if (e.target === viewer || e.target.classList.contains('gv-stage')) viewer.close(); });
  viewer.addEventListener('keydown', (e) => {
    if (e.key === 'ArrowRight') { e.preventDefault(); step(1); }
    else if (e.key === 'ArrowLeft') { e.preventDefault(); step(-1); }
    else if ((e.key === 'f' || e.key === 'F') && data.canFav) { setFav(current, !photos[current].fav); }
  });
  // Swipe left and right on phones.
  let startX = null;
  let startY = 0;
  viewer.addEventListener('pointerdown', (e) => { if (e.pointerType !== 'mouse') { startX = e.clientX; startY = e.clientY; } });
  viewer.addEventListener('pointerup', (e) => {
    if (startX === null) return;
    const dx = e.clientX - startX;
    const dy = e.clientY - startY;
    startX = null;
    if (Math.abs(dx) > 50 && Math.abs(dx) > Math.abs(dy) * 1.4) step(dx < 0 ? 1 : -1);
  });
  // The phone's back button closes the viewer instead of leaving the gallery.
  viewer.addEventListener('close', () => {
    if (pushed) { pushed = false; history.back(); }
    grid?.querySelector('[data-id="' + photos[current].id + '"] a')?.focus({ preventScroll: false });
  });
  window.addEventListener('popstate', () => { if (viewer.open) { pushed = false; viewer.close(); } });

  // ---- send the selection ----
  const send = document.querySelector('[data-send]');
  send?.addEventListener('click', () => {
    if (data.preview) { toast('Pré-visualização: só o cliente pode enviar a seleção.'); return; }
    const n = favCount();
    if (!n) { toast('Marque primeiro as favoritas com o coração.'); return; }
    const d = document.createElement('dialog');
    d.className = 'gal-send';
    d.innerHTML = '<form method="dialog"><h2>Enviar seleção</h2>'
      + '<p>A Júlia recebe as suas <strong>' + n + ' ' + (n === 1 ? 'favorita' : 'favoritas') + '</strong>. Pode continuar a mudar as favoritas e enviar de novo.</p>'
      + '<label><span>Mensagem para a Júlia <small>(opcional)</small></span><textarea name="note" maxlength="2000" placeholder="Alguma preferência, fotos para imprimir…"></textarea></label>'
      + '<div class="gs-actions"><button class="gs-cancel" type="button" value="cancel">Cancelar</button><button class="contact-button" type="submit">Enviar seleção <span>↗</span></button></div></form>';
    document.body.append(d);
    d.addEventListener('close', () => d.remove());
    d.querySelector('.gs-cancel').addEventListener('click', () => d.close());
    d.querySelector('form').addEventListener('submit', async (e) => {
      e.preventDefault();
      const btn = d.querySelector('[type=submit]');
      btn.disabled = true;
      d.querySelector('.gs-error')?.remove();
      try {
        const r = await post('selecao', { note: d.querySelector('textarea').value });
        d.querySelector('form').innerHTML = '<h2>Seleção enviada</h2><p>A Júlia recebeu as suas ' + r.count + ' ' + (r.count === 1 ? 'favorita' : 'favoritas') + '. Obrigada!</p>'
          + '<div class="gs-actions"><button class="contact-button" type="button">Fechar</button></div>';
        d.querySelector('.gs-actions button').addEventListener('click', () => d.close());
      } catch (err) {
        btn.disabled = false;
        const p = document.createElement('p');
        p.className = 'gs-error';
        p.setAttribute('role', 'alert');
        p.textContent = err.message;
        d.querySelector('.gs-actions').before(p);
      }
    });
    d.showModal();
    d.querySelector('textarea').focus();
  });
})();
