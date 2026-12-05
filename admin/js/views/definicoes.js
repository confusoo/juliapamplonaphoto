// Definições: account, look, notifications, business details, reply templates and the system behind the site.
import {
  h, icon, api, state, fmt, toast, fail, btn, pageHead, panel, field, input, textarea, toggle, loading, loadError,
  setGuard, confirmDialog, serviceName, fillTemplate,
} from '../core.js';
import { openPassword, openInvite, logout } from '../auth.js';

const SECTIONS = [
  ['conta', 'Conta', 'key'], ['aparencia', 'Aparência', 'sun'], ['avisos', 'Avisos por email', 'mail'],
  ['negocio', 'Dados do negócio', 'euro'], ['modelos', 'Modelos de resposta', 'note'], ['sistema', 'Sistema e cópias', 'sliders'],
];
let root, ctxRef, settings = null;

export function mount(el, route, ctx) { root = el; ctxRef = ctx; settings = null; show(route); }
export function update(route) { show(route); }
export function unmount() { setGuard(null); }

function show(route) {
  setGuard(null);
  const sec = SECTIONS.some(([k]) => k === route.params[0]) ? route.params[0] : 'conta';
  const nav = h('nav', { class: 'subnav', 'aria-label': 'Definições' }, ...SECTIONS.map(([k, label, ic]) =>
    h('a', { href: `#/definicoes/${k}`, class: k === sec ? 'is-active' : '', 'aria-current': k === sec ? 'page' : null }, icon(ic), h('span', {}, label))));
  const body = h('div', { class: 'settings-body' });
  root.replaceChildren(pageHead('Definições'), h('div', { class: 'settings' }, nav, body));
  ({ conta, aparencia, avisos, negocio, modelos, sistema })[sec](body);
}

async function withSettings(body, fn) {
  if (!settings) {
    body.replaceChildren(loading());
    try { settings = await api('settings'); } catch (e) { body.replaceChildren(loadError(e, () => withSettings(body, fn))); return; }
  }
  if (body.isConnected) fn(settings);
}

// ---------- account ----------
function conta(body) {
  const other = state.other;
  body.replaceChildren(
    panel('A tua conta', { sub: `Tens a sessão iniciada como ${state.name}.` },
      h('div', { class: 'action-list' },
        h('button', { type: 'button', class: 'action-row', onclick: openPassword }, icon('key'), h('span', {}, h('strong', {}, 'Mudar palavra-passe'), h('span', {}, 'Pede a atual e a nova.')), icon('chevR')),
        other ? h('button', { type: 'button', class: 'action-row', onclick: openInvite }, icon('send'), h('span', {}, h('strong', {}, `Link de acesso para ${other.name}`), h('span', {}, `Para ${other.name} escolher uma palavra-passe nova. Funciona uma vez, durante 3 dias.`)), icon('chevR')) : null,
        h('button', { type: 'button', class: 'action-row', onclick: logout }, icon('logout'), h('span', {}, h('strong', {}, 'Terminar sessão'), h('span', {}, 'Neste aparelho.')), icon('chevR')))),
    panel('Atalhos de teclado', { sub: 'No computador, para ir mais depressa.' },
      h('dl', { class: 'keys' }, ...[
        ['⌘ K ou Ctrl K', 'Procurar e ir para qualquer sítio'], ['/', 'Procurar'], ['N', 'Novo (pedido, cliente, proposta ou galeria, conforme a página)'],
        ['G depois I', 'Ir para o início'], ['G depois P', 'Ir para os pedidos'], ['?', 'Ver todos os atalhos'],
      ].map(([k, v]) => h('div', {}, h('dt', {}, ...k.split(' ').map((x) => (['ou', 'depois'].includes(x) ? ` ${x} ` : h('kbd', {}, x)))), h('dd', {}, v))))));
}

// ---------- look ----------
function aparencia(body) {
  const cur = ctxRef.themeNow();
  const opts = [['auto', 'Automático', 'Segue o aparelho: claro de dia, escuro à noite se o telemóvel estiver assim.'], ['light', 'Claro', ''], ['dark', 'Escuro', 'Mais confortável à noite e a ver fotografias.']];
  body.replaceChildren(panel('Aparência', { sub: 'Só muda o Painel, não o site.' },
    h('div', { class: 'radio-cards', role: 'radiogroup', 'aria-label': 'Tema' }, ...opts.map(([v, label, hint]) => h('label', { class: 'radio-card' },
      h('input', { type: 'radio', name: 'theme', value: v, checked: v === cur, onchange: () => { ctxRef.setTheme(v); toast(`Tema: ${label.toLowerCase()}`, { ms: 1200 }); } }),
      h('span', { class: `theme-swatch is-${v}`, 'aria-hidden': 'true' }),
      h('span', {}, h('strong', {}, label), hint ? h('span', {}, hint) : null))))));
}

// ---------- notifications ----------
function avisos(body) {
  withSettings(body, (s) => {
    const email = input({ type: 'email', value: s.leadsEmail, autocomplete: 'email', inputmode: 'email', placeholder: 'nome@exemplo.com' });
    let daily = s.digest.daily, weekly = s.digest.weekly;
    const err = h('p', { class: 'form-error', role: 'alert' });
    const save = btn('Guardar avisos', { kind: 'ink', type: 'submit' });
    const form = h('form', { class: 'stack', novalidate: true, onsubmit: async (e) => {
      e.preventDefault(); err.textContent = ''; save.disabled = true;
      try { settings = await api('settings_save', { leadsEmail: email.value.trim(), digest: { daily, weekly } }); toast('Avisos guardados'); }
      catch (ex) { err.textContent = ex.data?.error || ex.message; }
      finally { save.disabled = false; }
    } },
    field('Email para os avisos', email, { hint: 'Recebe aqui cada pedido novo, as respostas às propostas, as seleções das galerias e os resumos. Em branco usa o email do site.' }),
    toggle('Resumo diário', daily, (v) => { daily = v; }, 'Por volta das 7h, só nos dias em que há novidades.'),
    toggle('Resumo à segunda-feira', weekly, (v) => { weekly = v; }, 'A semana que passou e o que está pendente.'),
    err, h('div', { class: 'form-actions' }, save));
    body.replaceChildren(panel('Avisos por email', {}, form));
  });
}

// ---------- business ----------
function negocio(body) {
  withSettings(body, (s) => {
    const b = s.business;
    const f = {
      name: input({ value: b.name, maxlength: 120, autocomplete: 'organization' }),
      email: input({ type: 'email', value: b.email, maxlength: 160, autocomplete: 'email', inputmode: 'email' }),
      phone: input({ type: 'tel', value: b.phone, maxlength: 40, autocomplete: 'tel', inputmode: 'tel' }),
      nif: input({ value: b.nif, maxlength: 20, inputmode: 'numeric' }),
      address: textarea(b.address, { rows: 2, maxlength: 300, autocomplete: 'street-address' }),
      vatNote: input({ value: b.vatNote, maxlength: 200, placeholder: 'Ex.: IVA incluído à taxa legal em vigor.' }),
      terms: textarea(b.terms, { rows: 9, maxlength: 6000, placeholder: 'Ex.: Reserva da data com 30% de sinal. Entrega das fotografias editadas até 10 dias úteis depois da sessão.' }),
    };
    const initial = JSON.stringify(Object.fromEntries(Object.entries(f).map(([k, el]) => [k, el.value])));
    const current = () => JSON.stringify(Object.fromEntries(Object.entries(f).map(([k, el]) => [k, el.value])));
    setGuard(() => (current() !== initial ? 'Há dados do negócio por guardar.' : ''));
    const err = h('p', { class: 'form-error', role: 'alert' });
    const save = btn('Guardar dados do negócio', { kind: 'ink', type: 'submit' });
    const form = h('form', { class: 'stack', novalidate: true, onsubmit: async (e) => {
      e.preventDefault(); err.textContent = ''; save.disabled = true;
      try {
        settings = await api('settings_save', { business: Object.fromEntries(Object.entries(f).map(([k, el]) => [k, el.value.trim()])) });
        setGuard(null);
        toast('Dados do negócio guardados');
        negocio(body);
      } catch (ex) { err.textContent = ex.data?.error || ex.message; save.disabled = false; }
    } },
    h('div', { class: 'form-grid' },
      field('Nome do negócio', f.name), field('NIF', f.nif),
      field('Email', f.email), field('Telefone', f.phone)),
    field('Morada', f.address, { hint: 'Aparece no cabeçalho das propostas. Pode ficar em branco.' }),
    field('Nota sobre o IVA', f.vatNote, { hint: 'Aparece por baixo do total de cada proposta.', counter: true }),
    field('Condições habituais', f.terms, { hint: 'Entram em cada proposta nova. Podes ajustá-las em cada proposta antes de enviar.' }),
    err, h('div', { class: 'form-actions' }, save));
    body.replaceChildren(panel('Dados do negócio', { sub: 'Usados nas propostas que envias aos clientes.' }, form));
  });
}

// ---------- reply templates ----------
const VARS = [['{nome}', 'Primeiro nome'], ['{negocio}', 'Negócio'], ['{servico}', 'Serviço'], ['{referencia}', 'Referência'], ['{local}', 'Local'], ['{data}', 'Data pretendida']];
let templateKey = 'restaurantes';

function modelos(body) {
  withSettings(body, (s) => {
    const keys = Object.keys(s.templates);
    if (!keys.includes(templateKey)) templateKey = keys[0];
    const t = s.templates[templateKey];
    const subject = input({ value: t.subject, maxlength: 200, 'aria-label': 'Assunto' });
    const text = textarea(t.body, { rows: 14, maxlength: 6000, 'aria-label': 'Mensagem' });
    let lastFocus = text;
    subject.addEventListener('focus', () => { lastFocus = subject; });
    text.addEventListener('focus', () => { lastFocus = text; });
    const sample = { name: 'Ana Marques', business: templateKey === 'casais' ? '' : 'Tasca do Rio', ref: 'JP-2512-0042', service: templateKey, place: 'Seixal', date: 'março' };
    const preview = h('div', { class: 'mail-preview', 'aria-live': 'polite' });
    const paint = () => preview.replaceChildren(h('p', { class: 'mail-subject' }, fillTemplate(subject.value, sample)), h('p', { class: 'mail-body' }, fillTemplate(text.value, sample)));
    subject.addEventListener('input', paint);
    text.addEventListener('input', paint);
    paint();
    setGuard(() => (subject.value !== t.subject || text.value !== t.body ? 'Há um modelo por guardar.' : ''));
    const insert = (v) => {
      const el = lastFocus;
      const a = el.selectionStart ?? el.value.length, z = el.selectionEnd ?? a;
      el.setRangeText(v, a, z, 'end');
      el.focus();
      paint();
    };
    const persist = async (subj, txt, okMsg) => {
      try {
        settings = await api('template_save', { key: templateKey, subject: subj, body: txt });
        setGuard(null);
        toast(okMsg);
        modelos(body);
      } catch (ex) { fail(ex); }
    };
    const tabs = h('div', { class: 'tabs', role: 'tablist' }, ...keys.map((k) => h('button', {
      type: 'button', role: 'tab', 'aria-selected': String(k === templateKey), class: k === templateKey ? 'is-active' : '',
      onclick: async () => {
        if (k === templateKey) return;
        if ((subject.value !== t.subject || text.value !== t.body) && !(await confirmDialog({ title: 'Mudar sem guardar?', text: 'As alterações a este modelo perdem-se.', confirm: 'Mudar sem guardar' }))) return;
        templateKey = k; modelos(body);
      },
    }, k === 'outro' ? 'Outros pedidos' : serviceName(k), s.templates[k].custom ? h('span', { class: 'tab-dot', title: 'Modelo teu' }) : null)));
    body.replaceChildren(panel('Modelos de resposta', { sub: 'O texto que aparece já escrito quando respondes a um pedido por email ou WhatsApp. Podes sempre mudar antes de enviar.' },
      tabs,
      h('div', { class: 'template-grid' },
        h('div', { class: 'stack' },
          field('Assunto do email', subject),
          field('Mensagem', text),
          h('div', { class: 'var-chips' }, h('span', { class: 'field-hint' }, 'Inserir:'), ...VARS.map(([v, label]) => h('button', { type: 'button', class: 'chip', onclick: () => insert(v), title: `Insere ${v}` }, label))),
          h('div', { class: 'form-actions' },
            t.custom ? btn('Repor o original', { onclick: async () => { if (await confirmDialog({ title: 'Repor o modelo original?', text: 'O teu texto para este serviço é substituído pelo original.', confirm: 'Repor original', tone: 'ink' })) persist('', '', 'Modelo original reposto'); } }) : null,
            btn('Guardar modelo', { kind: 'ink', onclick: () => persist(subject.value.trim(), text.value.trim(), 'Modelo guardado') }))),
        h('aside', { class: 'stack' }, h('p', { class: 'side-label' }, 'Assim chega, com um pedido de exemplo'), preview))));
  });
}

// ---------- system ----------
const TABLES = { leads: 'Pedidos', lead_events: 'Notas e histórico', clients: 'Clientes', proposals: 'Propostas', galleries: 'Galerias', gallery_photos: 'Fotografias das galerias', hits: 'Linhas de visitas', activity: 'Atividade' };

async function sistema(body) {
  body.replaceChildren(loading('A verificar o servidor…'));
  let s;
  try { s = await api('system'); } catch (e) { body.replaceChildren(loadError(e, () => sistema(body))); return; }
  if (!body.isConnected) return;
  const mysql = s.db.driver === 'mysql';
  const facts = (rows) => h('dl', { class: 'facts' }, ...rows.filter(Boolean).map(([k, v]) => h('div', {}, h('dt', {}, k), h('dd', {}, v))));

  const cronAt = s.cron?.at ? new Date(s.cron.at) : null;
  const cronLate = !cronAt || Date.now() - cronAt.getTime() > 36 * 3600 * 1000;
  const cronLog = s.cron?.log || [];
  const cronPanel = panel('Tarefa diária', { sub: 'Todas as manhãs: limpa dados antigos, faz uma cópia de segurança e envia o resumo por email.' },
    h('p', { class: `status-line ${cronLate ? 'is-warn' : 'is-good'}` }, icon(cronLate ? 'alert' : 'check'),
      h('span', {}, cronAt ? `Última vez: ${fmt.dateTime(cronAt)} (${fmt.rel(cronAt)})` : 'Ainda não correu.')),
    cronLate ? h('p', { class: 'muted-note' }, 'Na Hostinger, em Avançado e depois Cron Jobs, deve existir uma tarefa diária com o comando php e o caminho de cron.php.') : null,
    cronLog.length ? h('details', { class: 'log' }, h('summary', {}, 'Ver o registo'), h('ul', {}, ...cronLog.map((l) => h('li', { class: /ERRO/.test(l) ? 'is-err' : '' }, l)))) : null);

  const list = h('ul', { class: 'backup-list' });
  const drawBackups = (items) => list.replaceChildren(...(items.length ? items.map((b) => h('li', {},
    h('span', {}, h('strong', {}, fmt.dateTime(b.at)), h('span', {}, `${fmt.num(b.sizeKb)} KB`)),
    btn('Descarregar', { ic: 'download', href: `/admin/api.php?a=backup_file&name=${encodeURIComponent(b.name)}`, attrs: { download: b.name } })))
    : [h('li', { class: 'is-empty' }, 'Ainda sem cópias. A primeira é feita amanhã de manhã, ou agora com o botão.')]));
  drawBackups(s.backups);
  const now = btn('Fazer cópia agora', { ic: 'refresh', onclick: async () => {
    now.disabled = true;
    try { const r = await api('backup_now'); drawBackups(r.backups); toast('Cópia feita'); }
    catch (e) { fail(e, 'Não foi possível fazer a cópia.'); }
    finally { now.disabled = false; }
  } });

  body.replaceChildren(
    h('div', { class: 'grid-2' },
      panel('Base de dados', { sub: mysql ? 'MySQL na Hostinger, no mesmo servidor do site.' : 'Base de dados local de reserva (SQLite).' },
        !mysql ? h('p', { class: 'status-line is-warn' }, icon('alert'), h('span', {}, 'O site não encontrou a ligação ao MySQL e está a usar a reserva. Os dados continuam guardados.')) : h('p', { class: 'status-line is-good' }, icon('check'), h('span', {}, 'Ligada')),
        facts([[mysql ? 'MySQL' : 'SQLite', s.db.server || '—'], ['Tamanho', `${String(s.db.sizeMb).replace('.', ',')} MB`], ...Object.entries(s.db.tables).map(([k, n]) => [TABLES[k] || k, fmt.num(n)])])),
      panel('Servidor', {},
        facts([['PHP', s.php], ['Servidor web', s.server || '—'], ['Fotografias', s.imaging === 'imagick' ? 'Imagick (melhor qualidade)' : s.imaging === 'gd' ? 'GD' : s.imaging || '—'], ['Envio de email', s.mail ? 'Disponível' : 'Indisponível']]),
        h('p', { class: 'muted-note' }, 'Espaço ocupado'),
        facts([['Fotografias do site', `${fmt.num(s.storage.photosMb)} MB`], ['Galerias de clientes', `${fmt.num(s.storage.galleriesMb)} MB`], ['Cópias de segurança', `${fmt.num(s.storage.backupsMb)} MB`], s.storage.freeGb != null ? ['Livre no servidor', `${String(s.storage.freeGb).replace('.', ',')} GB`] : null])),
      cronPanel,
      panel('Cópias de segurança', { sub: 'As 14 últimas cópias diárias dos pedidos, clientes, propostas, galerias e textos do site. Ficam numa pasta privada do servidor.', action: now }, list,
        h('div', { class: 'form-actions is-start' },
          btn('Tudo, com fotografias (ZIP)', { ic: 'download', href: '/admin/api.php?a=backup' }),
          btn('Só os dados (JSON)', { ic: 'download', href: '/admin/api.php?a=export' })))));
}
