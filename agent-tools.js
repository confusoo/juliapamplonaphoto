// WebMCP: tools an AI agent running in the visitor's browser can use on this page.
// Registered only when the browser offers navigator.modelContext; does nothing otherwise.
const registerAgentTools = (mc) => {

  const INSTAGRAM = 'https://www.instagram.com/juliapamplona.photo/';
  const text = value => ({ content: [{ type: 'text', text: typeof value === 'string' ? value : JSON.stringify(value, null, 2) }] });
  const abs = path => new URL(path, location.origin).href;
  let cache;
  const portfolio = async () => {
    if (cache) return cache;
    const res = await fetch(`/content.php?t=${Date.now()}`).catch(() => null);
    const data = res && res.ok ? await res.json() : await (await fetch('/portfolio.json')).json();
    return (cache = data);
  };
  const instagramUrl = () => document.querySelector('a[href*="instagram.com"]')?.href || INSTAGRAM;

  const tools = [
    {
      name: 'get_photographer_info',
      description: 'Who Júlia Pamplona is, what she photographs (couples and weddings, portraits, food, visual identity), where (Margem Sul and Lisbon, Portugal) and how to book her.',
      inputSchema: { type: 'object', properties: {}, additionalProperties: false },
      annotations: { readOnlyHint: true },
      async execute() {
        const data = await portfolio();
        return text({
          name: 'Júlia Pamplona',
          about: document.querySelector('.about-copy p:nth-of-type(2)')?.textContent.trim(),
          services: (data.categories || []).map(c => c.label),
          areaServed: ['Margem Sul', 'Lisboa', 'Portugal'],
          language: 'pt-PT',
          contact: { preferred: 'Instagram direct message', instagram: instagramUrl(), page: abs('/contacto') },
          pages: { about: abs('/sobre'), contact: abs('/contacto'), terms: abs('/termos'), markdown: abs('/index.md') },
        });
      },
    },
    {
      name: 'list_portfolio',
      description: 'List the photos currently in the portfolio gallery (title, caption, category, description, image URL). Optionally filter by category id.',
      inputSchema: {
        type: 'object',
        properties: { category: { type: 'string', description: 'Category id, e.g. casais, retratos, alimentos, visual. Empty for all.' } },
        additionalProperties: false,
      },
      annotations: { readOnlyHint: true },
      async execute({ category = '' } = {}) {
        const data = await portfolio();
        const labels = Object.fromEntries((data.categories || []).map(c => [c.id, c.label]));
        const photos = (data.projects || [])
          .filter(p => p.visible !== false && p.gallery !== false && (!category || p.category === category))
          .map(p => ({ title: p.title, caption: p.note || '', category: p.category, categoryLabel: labels[p.category] || '', description: p.alt || '', image: abs(p.imageLarge || p.image) }));
        return text({ count: photos.length, photos });
      },
    },
    {
      name: 'show_portfolio_category',
      description: 'Show the visitor one category of the portfolio on the page (scrolls to the gallery and applies the filter).',
      inputSchema: {
        type: 'object',
        properties: { category: { type: 'string', description: 'Category id (casais, retratos, alimentos, visual) or "all".' } },
        required: ['category'],
        additionalProperties: false,
      },
      async execute({ category }) {
        const button = document.querySelector(`.filter[data-filter="${CSS.escape(category === 'all' ? 'all' : category)}"]`);
        if (!button) return text(`Unknown category "${category}". Use list_portfolio to see the categories.`);
        document.querySelector('a[href="#trabalho"]')?.click();
        button.click();
        return text(`Showing "${button.textContent.trim()}" in the gallery.`);
      },
    },
    {
      name: 'contact_photographer',
      description: 'Take the visitor to the contact section, where the button opens Júlia\'s Instagram to send her a message.',
      inputSchema: { type: 'object', properties: {}, additionalProperties: false },
      async execute() {
        const link = document.querySelector('.text-link[href="#contacto"]') || document.querySelector('a[href="#contacto"]');
        if (link) link.click(); else location.hash = 'contacto';
        return text({ instagram: instagramUrl(), note: 'Bookings and questions go through an Instagram direct message.' });
      },
    },
  ];

  try {
    if (typeof mc.registerTool === 'function') tools.forEach(tool => mc.registerTool(tool));
    else mc.provideContext({ tools });
  } catch (error) {
    console.warn('WebMCP tools not registered:', error);
  }
};

// Register at once if the browser (or an agent's extension) already offers navigator.modelContext,
// otherwise again when the page has loaded and shortly after: some agents add it a moment later.
(() => {
  let done = false;
  const tryRegister = () => {
    const mc = navigator.modelContext;
    if (done || !mc || (typeof mc.registerTool !== 'function' && typeof mc.provideContext !== 'function')) return;
    done = true;
    registerAgentTools(mc);
  };
  tryRegister();
  window.addEventListener('load', tryRegister, { once: true });
  [500, 2000].forEach(ms => setTimeout(tryRegister, ms));
})();
