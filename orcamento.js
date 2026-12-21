// Quote form: show the fields that only matter for some services.
(() => {
  const form = document.querySelector('.quote-form');
  if (!form) return;
  const select = form.querySelector('select[name="servico"]');
  const sync = () => {
    form.querySelectorAll('[data-for]').forEach(el => {
      el.hidden = !el.dataset.for.split(' ').includes(select.value);
    });
  };
  select.addEventListener('change', sync);
  sync();
  form.addEventListener('submit', () => {
    const button = form.querySelector('button[type="submit"]');
    setTimeout(() => { button.disabled = true; button.firstChild.textContent = (button.dataset.sending || 'A enviar…') + ' '; }, 0);
  });
})();
