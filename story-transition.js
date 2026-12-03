// The photo a visitor picks grows into the story cover (cross-document View Transitions,
// where the browser supports them; elsewhere the links simply load the page).
(() => {
  const KEY = 'jp:story';
  const NAME = 'story-cover';
  const clear = () => document.querySelectorAll('[data-vt]').forEach(el => { el.style.viewTransitionName = ''; el.removeAttribute('data-vt'); });
  const mark = img => { if (!img) return; clear(); img.style.viewTransitionName = NAME; img.setAttribute('data-vt', ''); };

  document.addEventListener('click', event => {
    const link = event.target.closest('a[data-story]');
    if (!link || event.defaultPrevented || event.metaKey || event.ctrlKey || event.shiftKey || event.button) return;
    try { sessionStorage.setItem(KEY, link.dataset.story); } catch { /* private mode */ }
    mark(link.querySelector('img'));
  });

  // Coming back from a story: the cover shrinks into the photo it came from.
  window.addEventListener('pagereveal', event => {
    let slug = null;
    try { slug = sessionStorage.getItem(KEY); } catch { /* ignore */ }
    if (!event.viewTransition || !slug || document.querySelector('.story-cover')) return;
    const img = document.querySelector(`a[data-story="${CSS.escape(slug)}"] img`);
    if (!img) return;
    mark(img);
    event.viewTransition.finished.finally(clear);
  });
  window.addEventListener('pageshow', event => { if (event.persisted) setTimeout(clear, 600); });
})();
