(() => {
  const openButton = document.querySelector('#open-folder');
  const saveButton = document.querySelector('#save-project');
  const addImagesInput = document.querySelector('#add-images');
  const list = document.querySelector('#project-list');
  const status = document.querySelector('#save-status');
  const folderState = document.querySelector('#folder-state');
  const count = document.querySelector('#project-count');
  const heroSelect = document.querySelector('#hero-image');
  const aboutSelect = document.querySelector('#about-image');
  const categoriesList = document.querySelector('#category-list');
  const pendingFiles = new Map();
  const objectUrls = new Map();
  let projectFolder = null;
  let portfolio = null;
  let heroProjectId = null;
  let aboutProjectId = null;
  let draggedIndex = null;

  const say = (message, tone = '') => {
    status.textContent = message;
    status.className = `save-status${tone ? ` ${tone}` : ''}`;
  };
  const slugify = value => String(value).normalize('NFD').replace(/[\u0300-\u036f]/g, '').toLowerCase().replace(/[^a-z0-9]+/g, '-').replace(/^-|-$/g, '');
  const findProject = id => portfolio.projects.find(project => project.id === id);
  const projectLabel = project => project.title || 'Sem título';

  const imagePreviewUrl = project => {
    const file = pendingFiles.get(project.id);
    if (!file) return project.image || 'assets/favicon.svg';
    const previousUrl = objectUrls.get(project.id);
    if (previousUrl) URL.revokeObjectURL(previousUrl);
    const nextUrl = URL.createObjectURL(file);
    objectUrls.set(project.id, nextUrl);
    return nextUrl;
  };

  const makeField = (labelText, value, onChange, type = 'text') => {
    const label = document.createElement('label');
    label.textContent = labelText;
    const input = document.createElement('input');
    input.type = type;
    input.value = value || '';
    input.addEventListener('input', () => onChange(input.value));
    label.append(input);
    return label;
  };

  const renderProjects = () => {
    if (!portfolio) return;
    count.textContent = String(portfolio.projects.length).padStart(2, '0');
    list.replaceChildren();
    portfolio.projects.forEach((project, index) => {
      const row = document.createElement('article');
      row.className = 'project-row';
      row.draggable = false;
      row.dataset.index = String(index);

      const controls = document.createElement('div');
      controls.className = 'drag-column';
      const handle = document.createElement('button');
      handle.type = 'button';
      handle.className = 'drag-handle';
      handle.textContent = '⠿';
      handle.title = 'Arrasta para reorganizar';
      handle.setAttribute('aria-label', `Mover ${projectLabel(project)} arrastando`);
      handle.draggable = true;
      handle.addEventListener('dragstart', event => {
        draggedIndex = index;
        row.classList.add('dragging');
        event.dataTransfer.effectAllowed = 'move';
        event.dataTransfer.setData('text/plain', String(index));
      });
      handle.addEventListener('dragend', () => {
        draggedIndex = null;
        row.classList.remove('dragging');
        list.querySelectorAll('.project-row').forEach(item => item.classList.remove('drag-over'));
      });
      const move = document.createElement('div');
      move.className = 'move-controls';
      const up = document.createElement('button');
      up.type = 'button'; up.textContent = '↑'; up.disabled = index === 0;
      up.setAttribute('aria-label', `Mover ${projectLabel(project)} para cima`);
      up.addEventListener('click', () => moveProject(index, index - 1));
      const down = document.createElement('button');
      down.type = 'button'; down.textContent = '↓'; down.disabled = index === portfolio.projects.length - 1;
      down.setAttribute('aria-label', `Mover ${projectLabel(project)} para baixo`);
      down.addEventListener('click', () => moveProject(index, index + 1));
      move.append(up, down);
      controls.append(handle, move);

      row.addEventListener('dragover', event => { event.preventDefault(); row.classList.add('drag-over'); });
      row.addEventListener('dragleave', () => row.classList.remove('drag-over'));
      row.addEventListener('drop', event => {
        event.preventDefault(); row.classList.remove('drag-over');
        const from = draggedIndex ?? Number(event.dataTransfer.getData('text/plain'));
        moveProject(from, index);
      });

      const thumbnail = document.createElement('img');
      thumbnail.className = 'project-thumb';
      thumbnail.src = imagePreviewUrl(project);
      thumbnail.alt = project.alt || '';

      const fields = document.createElement('div');
      fields.className = 'project-fields';
      const visibility = document.createElement('label');
      const toggle = document.createElement('input');
      toggle.type = 'checkbox';
      toggle.checked = project.visible !== false;
      toggle.addEventListener('change', () => { project.visible = toggle.checked; });
      visibility.append('Mostrar na galeria', toggle);
      fields.append(visibility);
      fields.append(makeField('Título', project.title, value => { project.title = value; }));
      fields.append(makeField('Legenda', project.note, value => { project.note = value; }));
      fields.append(makeField('Texto alternativo', project.alt, value => { project.alt = value; }));

      const categoryLabel = document.createElement('label');
      categoryLabel.textContent = 'Categoria';
      const category = document.createElement('select');
      category.dataset.categorySelect = 'true';
      portfolio.categories.forEach(item => {
        const option = document.createElement('option');
        option.value = item.id; option.textContent = item.label; option.selected = item.id === project.category;
        category.append(option);
      });
      category.addEventListener('change', () => { project.category = category.value; });
      categoryLabel.append(category);
      fields.append(categoryLabel);

      const layoutLabel = document.createElement('label');
      layoutLabel.textContent = 'Formato';
      const layout = document.createElement('select');
      [['', 'Normal'], ['tall', 'Alto'], ['wide', 'Largo']].forEach(([value, text]) => {
        const option = document.createElement('option'); option.value = value; option.textContent = text; option.selected = (project.layout || '') === value; layout.append(option);
      });
      layout.addEventListener('change', () => { project.layout = layout.value; });
      layoutLabel.append(layout); fields.append(layoutLabel);

      const changeImage = document.createElement('label');
      changeImage.className = 'image-change';
      changeImage.textContent = pendingFiles.has(project.id) ? 'Fotografia pronta para guardar' : 'Trocar fotografia';
      const imageInput = document.createElement('input');
      imageInput.type = 'file'; imageInput.accept = 'image/jpeg,image/png,image/webp,image/gif'; imageInput.hidden = true;
      imageInput.addEventListener('change', () => {
        const file = imageInput.files?.[0];
        if (!file) return;
        pendingFiles.set(project.id, file);
        thumbnail.src = imagePreviewUrl(project);
        changeImage.textContent = 'Fotografia pronta para guardar';
        renderSettings();
      });
      changeImage.append(imageInput);
      fields.append(changeImage);
      const remove = document.createElement('button');
      remove.type = 'button'; remove.className = 'remove-project'; remove.textContent = '×';
      remove.title = 'Retirar esta fotografia do portefólio';
      remove.setAttribute('aria-label', `Retirar ${projectLabel(project)} do portefólio`);
      remove.addEventListener('click', () => {
        const url = objectUrls.get(project.id); if (url) URL.revokeObjectURL(url);
        objectUrls.delete(project.id); pendingFiles.delete(project.id);
        portfolio.projects.splice(index, 1);
        if (!findProject(heroProjectId)) heroProjectId = portfolio.projects[0]?.id || null;
        if (!findProject(aboutProjectId)) aboutProjectId = portfolio.projects[0]?.id || null;
        renderProjects(); renderSettings();
      });

      row.append(controls, thumbnail, fields, remove);
      list.append(row);
    });
  };

  const renderSettings = () => {
    if (!portfolio) return;
    const fillSelect = (select, chosenId, settingName) => {
      select.replaceChildren();
      portfolio.projects.forEach(project => {
        const option = document.createElement('option');
        option.value = project.id;
        option.textContent = projectLabel(project);
        option.selected = project.id === chosenId;
        select.append(option);
      });
      select.disabled = !portfolio.projects.length;
      select.onchange = () => {
        if (settingName === 'hero') heroProjectId = select.value;
        else aboutProjectId = select.value;
      };
    };
    fillSelect(heroSelect, heroProjectId, 'hero');
    fillSelect(aboutSelect, aboutProjectId, 'about');
    categoriesList.replaceChildren();
    portfolio.categories.forEach((category, index) => {
      const row = document.createElement('div'); row.className = 'category-row';
      const input = document.createElement('input'); input.value = category.label; input.setAttribute('aria-label', 'Nome da categoria');
      input.addEventListener('input', () => {
        category.label = input.value;
        list.querySelectorAll('[data-category-select] option').forEach(option => {
          if (option.value === category.id) option.textContent = category.label;
        });
      });
      const remove = document.createElement('button'); remove.type = 'button'; remove.textContent = '×';
      remove.title = 'Remover categoria'; remove.setAttribute('aria-label', `Remover categoria ${category.label}`);
      remove.disabled = portfolio.categories.length <= 1 || portfolio.projects.some(project => project.category === category.id);
      remove.addEventListener('click', () => { portfolio.categories.splice(index, 1); renderProjects(); renderSettings(); });
      row.append(input, remove); categoriesList.append(row);
    });
  };

  const moveProject = (from, to) => {
    if (!Number.isInteger(from) || !Number.isInteger(to) || from < 0 || from >= portfolio.projects.length || to < 0 || to >= portfolio.projects.length || from === to) return;
    const [item] = portfolio.projects.splice(from, 1);
    portfolio.projects.splice(to, 0, item);
    renderProjects(); renderSettings();
  };

  const addImageFiles = files => {
    if (!portfolio) return;
    const defaultCategory = portfolio.categories[0];
    for (const file of files) {
      if (!file.type.startsWith('image/')) continue;
      const base = slugify(file.name.replace(/\.[^.]+$/, '')) || 'fotografia';
      const id = `${base}-${Date.now().toString(36)}-${Math.random().toString(36).slice(2, 6)}`;
      const title = file.name.replace(/\.[^.]+$/, '').replace(/[-_]+/g, ' ');
      const categoryName = defaultCategory?.label || 'Fotografia';
      portfolio.projects.push({ id, title, note: `${categoryName} · Nova fotografia`, category: defaultCategory?.id || '', alt: title, image: '', layout: '' });
      pendingFiles.set(id, file);
    }
    renderProjects(); renderSettings();
    say('Fotografias adicionadas. Edita os detalhes e guarda quando estiver pronto.', 'success');
  };

  function renderCopy(template) {
    const container = document.querySelector('#copy-fields');
    container.replaceChildren();
    portfolio.pageCopy ||= {};
    for (const [section, ...selectors] of portfolioCopyFields) {
      const details = document.createElement('details');
      const summary = document.createElement('summary');
      summary.textContent = section;
      details.append(summary);
      for (const [i, selector] of selectors.entries()) {
        const original = template.querySelector(selector);
        if (!original) continue;
        original.querySelectorAll('br').forEach(node => node.replaceWith('\n'));
        original.querySelectorAll('em').forEach(node => node.replaceWith('*' + node.textContent + '*'));
        const settings = portfolio.pageCopy[selector] ||= {};
        const label = document.createElement('label');
        label.textContent = original.matches('h1,h2,h3') ? 'Título' : 'Texto ' + (i + 1);
        const area = document.createElement('textarea');
        area.value = settings.text ?? original.textContent;
        area.oninput = () => { settings.text = area.value; };
        label.append(area);
        const alignment = document.createElement('label');
        alignment.textContent = 'Alinhamento';
        const select = document.createElement('select');
        for (const [value, name] of [['','Original'],['left','Esquerda'],['center','Centro'],['right','Direita']]) {
          select.add(new Option(name, value));
        }
        select.value = settings.align || '';
        select.onchange = () => { settings.align = select.value; area.style.textAlign = select.value; };
        area.style.textAlign = select.value;
        alignment.append(select);
        details.append(label, alignment);
      }
      container.append(details);
    }
    document.querySelector('#page-copy').hidden = false;
  }

  const openProjectFolder = async () => {
    if (!window.showDirectoryPicker) {
      say('Este editor precisa do Chrome ou Edge aberto por HTTPS para escrever na pasta local.', 'error');
      return;
    }
    try {
      const folder = await window.showDirectoryPicker({ mode: 'readwrite' });
      const indexFile = await folder.getFileHandle('index.html');
      const manifestFile = await folder.getFileHandle('portfolio.json');
      await folder.getDirectoryHandle('assets');
      const data = JSON.parse(await (await manifestFile.getFile()).text());
      if (!Array.isArray(data.projects) || !Array.isArray(data.categories)) throw new Error('portfolio.json não tem a estrutura esperada.');
      projectFolder = folder;
      portfolio = data;
      renderCopy(new DOMParser().parseFromString(await (await indexFile.getFile()).text(), 'text/html'));
      heroProjectId = data.projects.find(project => project.image === data.heroImage)?.id || data.projects[0]?.id || null;
      aboutProjectId = data.projects.find(project => project.image === data.aboutImage)?.id || data.projects[0]?.id || null;
      folderState.textContent = `Pasta pronta: ${folder.name} · index.html, portfolio.json e assets encontrados.`;
      saveButton.disabled = false;
      heroSelect.disabled = false; aboutSelect.disabled = false;
      document.querySelector('#add-category').disabled = false;
      renderProjects(); renderSettings();
      say(`Projeto aberto. ${portfolio.projects.length} fotografias carregadas.`, 'success');
      void indexFile;
    } catch (error) {
      if (error.name === 'AbortError') return;
      say(`Não consegui abrir esta pasta: ${error.message}`, 'error');
    }
  };

  const saveProject = async () => {
    if (!projectFolder || !portfolio) return;
    if (!portfolio.projects.length) { say('Adiciona pelo menos uma fotografia antes de guardar.', 'error'); return; }
    saveButton.disabled = true;
    say('A guardar as imagens e o conteúdo…');
    try {
      const permission = await projectFolder.requestPermission({ mode: 'readwrite' });
      if (permission !== 'granted') throw new Error('Permissão de escrita não concedida.');
      const assets = await projectFolder.getDirectoryHandle('assets', { create: true });
      let written = 0;
      for (const project of portfolio.projects) {
        const file = pendingFiles.get(project.id);
        if (!file) continue;
        const extension = file.name.match(/\.(jpe?g|png|webp|gif)$/i)?.[0].toLowerCase() || '.jpg';
        const filename = `${slugify(project.title).slice(0, 32) || 'fotografia'}-${slugify(project.id).slice(-12) || Math.random().toString(36).slice(2, 8)}${extension}`;
        const handle = await assets.getFileHandle(filename, { create: true });
        const writable = await handle.createWritable();
        await writable.write(file);
        await writable.close();
        project.image = `assets/${filename}`;
        pendingFiles.delete(project.id);
        const url = objectUrls.get(project.id); if (url) URL.revokeObjectURL(url);
        objectUrls.delete(project.id);
        written++;
      }
      const hero = findProject(heroProjectId) || portfolio.projects[0];
      const about = findProject(aboutProjectId) || portfolio.projects[0];
      portfolio.heroImage = hero.image;
      portfolio.heroAlt = hero.alt;
      portfolio.aboutImage = about.image;
      portfolio.aboutAlt = about.alt;
      const manifest = await projectFolder.getFileHandle('portfolio.json', { create: true });
      const output = await manifest.createWritable();
      await output.write(`${JSON.stringify(portfolio, null, 2)}\n`);
      await output.close();
      renderProjects(); renderSettings();
      say(`Guardado. ${written ? `${written} imagen${written === 1 ? '' : 's'} copiada${written === 1 ? '' : 's'} para assets/. ` : ''}Agora envia a pasta atualizada para o GitHub.`, 'success');
    } catch (error) {
      say(`Não foi possível guardar: ${error.message}`, 'error');
    } finally {
      saveButton.disabled = false;
    }
  };

  openButton.addEventListener('click', openProjectFolder);
  saveButton.addEventListener('click', saveProject);
  addImagesInput.addEventListener('change', () => { addImageFiles(addImagesInput.files || []); addImagesInput.value = ''; });
  document.querySelector('#add-category').addEventListener('click', () => {
    const label = window.prompt('Nome da nova categoria:');
    if (!label?.trim()) return;
    let id = slugify(label);
    if (!id) { say('Escolhe um nome com pelo menos uma letra ou número.', 'error'); return; }
    if (portfolio.categories.some(category => category.id === id)) id = `${id}-${Date.now().toString(36)}`;
    portfolio.categories.push({ id, label: label.trim() });
    renderProjects(); renderSettings(); say(`Categoria “${label.trim()}” adicionada.`, 'success');
  });
})();
