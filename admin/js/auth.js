// Sign in, accept an invitation, change password, invitation link for the other person.
import { h, api, adopt, state, boot, toast, sheet, btn, copy, imgSrc } from './core.js';

const brand = () => h('span', { class: 'brand', 'aria-label': 'j/p.' }, 'j', h('span', { class: 'brand-slash' }, '/'), 'p', h('span', { class: 'brand-dot' }, '.'));

function pwField(id, autocomplete, label) {
  const input = h('input', { id, type: 'password', autocomplete, required: true, minlength: autocomplete === 'new-password' ? 10 : null, enterkeyhint: 'go' });
  const toggle = h('button', { type: 'button', class: 'pw-toggle', 'aria-controls': id, onclick: () => {
    const show = input.type === 'password';
    input.type = show ? 'text' : 'password';
    toggle.textContent = show ? 'Esconder' : 'Mostrar';
  } }, 'Mostrar');
  return h('label', { class: 'auth-field', for: id }, h('span', {}, label), h('span', { class: 'pw' }, input, toggle));
}

function authShell(...content) {
  // On a computer the sign-in sits beside the photo on the front page of the site.
  const photo = boot.hero ? { '--auth-photo': `url("${imgSrc(boot.hero).replace(/["\\]/g, '')}")` } : null;
  return h('main', { class: 'auth', style: photo },
    h('section', { class: 'auth-card' }, brand(), ...content),
    h('p', { class: 'auth-foot' }, 'Painel de juliapamplonaphoto.com'));
}

export function renderLogin(root, onSignedIn, message = '') {
  document.title = 'Entrar — Painel';
  const remembered = localStorage.getItem('painel:user') || '';
  const err = h('p', { class: 'form-error', role: 'alert' }, message);
  const people = Object.entries(state.meta?.users || { gustavo: 'Gustavo', julia: 'Júlia' });
  const who = h('fieldset', { class: 'who' }, h('legend', {}, 'Quem és?'),
    ...people.map(([v, label]) => h('label', {}, h('input', { type: 'radio', name: 'user', value: v, checked: v === remembered, required: true }), h('span', {}, label))));
  const pw = pwField('password', 'current-password', 'Palavra-passe');
  const pwInput = pw.querySelector('input');
  const remember = h('input', { type: 'checkbox', checked: true });
  const submit = h('button', { class: 'btn btn-lime btn-lg', type: 'submit' }, 'Entrar');
  const hiddenUser = h('input', { type: 'text', name: 'username', autocomplete: 'username', class: 'sr', tabindex: '-1', 'aria-hidden': 'true', value: remembered });
  who.addEventListener('change', (e) => { hiddenUser.value = e.target.value; pwInput.focus(); });

  const form = h('form', { class: 'auth-form', novalidate: true, onsubmit: async (e) => {
    e.preventDefault();
    const user = form.querySelector('input[name=user]:checked')?.value;
    if (!user) { err.textContent = 'Escolhe o teu nome.'; return; }
    if (!pwInput.value) { err.textContent = 'Escreve a tua palavra-passe.'; pwInput.focus(); return; }
    submit.disabled = true; submit.textContent = 'A entrar…'; err.textContent = '';
    try {
      const data = await api('login', { user, password: pwInput.value, remember: remember.checked });
      localStorage.setItem('painel:user', user);
      adopt(data);
      onSignedIn();
    } catch (ex) {
      err.textContent = ex.status === 0 ? 'Sem ligação à internet.' : (ex.data.error || 'Não foi possível entrar.');
      submit.disabled = false; submit.textContent = 'Entrar';
      pwInput.select();
    }
  } }, hiddenUser, who, pw, h('label', { class: 'check' }, remember, h('span', {}, 'Manter sessão iniciada neste aparelho')), err, submit);

  root.replaceChildren(authShell(h('h1', {}, 'Olá de novo.'), h('p', { class: 'auth-lead' }, 'Entra para gerir o site, os pedidos e as galerias.'), form));
  if (remembered) pwInput.focus();
}

export async function renderInvite(root, token, onSignedIn) {
  document.title = 'Bem-vinda — Painel';
  root.replaceChildren(authShell(h('p', { class: 'auth-lead' }, 'A abrir o convite…')));
  let who;
  try { who = await api('invite_check', { token }); }
  catch (ex) {
    root.replaceChildren(authShell(h('h1', {}, 'Este link já não serve.'),
      h('p', { class: 'auth-lead' }, ex.status === 0 ? 'Sem ligação à internet. Tenta de novo.' : 'Já foi usado ou expirou. Pede um link novo a quem to enviou, ou entra com a tua palavra-passe.'),
      h('a', { class: 'btn btn-lime btn-lg', href: '/admin/' }, 'Ir para a entrada')));
    return;
  }
  const err = h('p', { class: 'form-error', role: 'alert' });
  const pw = pwField('new-password', 'new-password', 'Palavra-passe nova');
  const submit = h('button', { class: 'btn btn-lime btn-lg', type: 'submit' }, 'Guardar e entrar');
  const form = h('form', { class: 'auth-form', novalidate: true, onsubmit: async (e) => {
    e.preventDefault();
    const password = pw.querySelector('input').value;
    if (password.length < 10) { err.textContent = 'Usa pelo menos 10 caracteres. Uma frase curta funciona bem.'; return; }
    submit.disabled = true; submit.textContent = 'A guardar…';
    try {
      const data = await api('invite_accept', { token, password });
      localStorage.setItem('painel:user', data.user);
      adopt(data);
      history.replaceState(null, '', '/admin/');
      onSignedIn();
      toast(`Bem-vind${data.user === 'julia' ? 'a' : 'o'}, ${data.name}`);
    } catch (ex) {
      err.textContent = ex.status === 0 ? 'Sem ligação à internet.' : (ex.data.error || 'Não foi possível guardar.');
      submit.disabled = false; submit.textContent = 'Guardar e entrar';
    }
  } },
    h('input', { type: 'text', autocomplete: 'username', class: 'sr', tabindex: '-1', 'aria-hidden': 'true', value: who.user }),
    pw, h('p', { class: 'auth-hint' }, 'Pelo menos 10 caracteres. Uma frase curta é fácil de lembrar.'), err, submit);
  root.replaceChildren(authShell(h('h1', {}, `Olá, ${who.name}.`),
    h('p', { class: 'auth-lead' }, 'Escolhe a tua palavra-passe. A sessão fica iniciada neste aparelho.'), form));
  pw.querySelector('input').focus();
}

export function openPassword() {
  const err = h('p', { class: 'form-error', role: 'alert' });
  const oldF = pwField('old-pw', 'current-password', 'Palavra-passe atual');
  const newF = pwField('new-pw', 'new-password', 'Palavra-passe nova (10 ou mais caracteres)');
  const submit = h('button', { class: 'btn btn-ink', type: 'submit' }, 'Mudar palavra-passe');
  let dlg;
  const form = h('form', { class: 'stack', novalidate: true, onsubmit: async (e) => {
    e.preventDefault();
    submit.disabled = true;
    try {
      await api('change_password', { old: oldF.querySelector('input').value, new: newF.querySelector('input').value });
      dlg.close();
      toast('Palavra-passe mudada');
    } catch (ex) { err.textContent = ex.status === 0 ? 'Sem ligação à internet.' : ex.data.error; submit.disabled = false; }
  } }, h('input', { type: 'text', autocomplete: 'username', class: 'sr', tabindex: '-1', 'aria-hidden': 'true', value: state.user }), oldF, newF, err, submit);
  dlg = sheet('Mudar palavra-passe', form);
  oldF.querySelector('input').focus();
}

export async function openInvite() {
  let data;
  try { data = await api('invite'); } catch (ex) { toast(ex.data?.error || 'Não foi possível criar o link.', { tone: 'err' }); return; }
  const text = `Olá ${data.name}! Este é o teu link para o Painel do site (válido 3 dias): ${data.url}`;
  const actions = [btn('Copiar link', { ic: 'copy', onclick: () => copy(data.url, 'Link copiado') })];
  if (navigator.share) actions.unshift(btn('Enviar…', { kind: 'lime', ic: 'send', onclick: () => navigator.share({ title: 'Painel do site', text }).catch(() => {}) }));
  sheet(`Link para ${data.name}`, [
    h('p', { class: 'sheet-text' }, `Com este link, ${data.name} escolhe uma palavra-passe nova. Funciona uma vez, durante 3 dias.`),
    h('code', { class: 'link-box' }, data.url),
  ], { actions });
}

export async function logout() {
  try { await api('logout'); } catch { /* signed out locally anyway */ }
  try { for (const k of await caches.keys()) if (k.startsWith('painel')) await caches.delete(k); } catch { /* no caches */ }
  location.href = '/admin/';
}
