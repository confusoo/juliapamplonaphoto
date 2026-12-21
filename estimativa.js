// Restaurant page calculator: the "a partir de" value follows the number of dishes and the extras.
// The prices come from the Painel (Site → Preços); the server writes the same sum for 12 dishes.
(() => {
  const form = document.querySelector('form[data-estimate]');
  if (!form) return;
  let price;
  try { price = JSON.parse(form.dataset.estimate); } catch { return; }
  const dishes = form.querySelector('input[name="pratos"]');
  const count = form.querySelector('[data-dishes]');
  const out = form.querySelector('output');
  const en = document.documentElement.lang === 'en';
  const nb = ' ';
  const eur = (n) => String(n).replace(/\B(?=(\d{3})+(?!\d))/g, nb) + nb + '€';
  const checked = (name) => !!form.elements[name]?.checked;
  const draw = () => {
    const n = Math.max(1, Number(dishes.value) || 1);
    const total = (price.base || 0) + (price.perDish || 0) * n
      + (checked('espaco') ? price.space || 0 : 0) + (checked('equipa') ? price.team || 0 : 0);
    count.textContent = en ? (n === 1 ? '1 dish' : `${n} dishes`) : (n === 1 ? '1 prato' : `${n} pratos`);
    out.textContent = eur(total);
  };
  form.addEventListener('input', draw);
  form.addEventListener('change', draw);
  draw();
})();
