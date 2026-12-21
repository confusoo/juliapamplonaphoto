#!/usr/bin/env node
// Phone-sized end-to-end check of the Painel and the pages clients see, in a real browser.
// Usage: node tests/e2e_phone.js
// Needs php (with GD) and the playwright package with its Chromium. Screenshots go to $E2E_SHOTS
// (default: a temporary folder). Every run starts from an empty data folder.
'use strict';
const { chromium } = require('playwright');
const { spawn, execFileSync } = require('child_process');
const fs = require('fs');
const os = require('os');
const path = require('path');

const REPO = path.dirname(__dirname);
const DATA = fs.mkdtempSync(path.join(os.tmpdir(), 'painel-e2e-'));
const OUT = process.env.E2E_SHOTS || fs.mkdtempSync(path.join(os.tmpdir(), 'painel-e2e-shots-'));
fs.mkdirSync(OUT, { recursive: true });
const PORT = 8200 + Math.floor(Math.random() * 400);
const BASE = `http://localhost:${PORT}`;
const env = { ...process.env, PAINEL_DATA: DATA };
const PASSWORD = 'luz-do-fim-de-tarde';
const PHONE = { viewport: { width: 390, height: 844 }, deviceScaleFactor: 2, isMobile: true, hasTouch: true, locale: 'pt-PT', timezoneId: 'Europe/Lisbon' };

const php = (code) => execFileSync('php', ['-r', code], { cwd: REPO, env }).toString();
const sql = (query, params = []) => JSON.parse(php(`require 'admin/lib/db.php'; echo json_encode(db_all(${JSON.stringify(query)}, json_decode(${JSON.stringify(JSON.stringify(params))}, true)));`));
const sleep = (ms) => new Promise((r) => setTimeout(r, ms));
const results = [];
const errors = [];
let sessionExpired = false; // the first call after the session cookie is gone is refused, then signed in again and retried

function check(name, cond) {
  results.push([name, !!cond]);
  console.log(`${cond ? '  ok   ' : '  FAIL '}${name}`);
}
/** Polls until fn() is truthy (the save queue works in the background), then records the check. */
async function eventually(name, fn, ms = 15000) {
  const end = Date.now() + ms;
  let ok = false;
  while (!ok && Date.now() < end) {
    try { ok = !!(await fn()); } catch { ok = false; }
    if (!ok) await sleep(250);
  }
  check(name, ok);
}
const content = async () => (await fetch(`${BASE}/content.php`, { cache: 'no-store' })).json();
/** Screenshot, and look for values that leaked into the page as text ("null", "undefined", "NaN"). */
async function shot(page, name) {
  await page.screenshot({ path: path.join(OUT, `${name}.png`) });
  const stray = await page.evaluate(() => {
    const out = [];
    const walk = document.createTreeWalker(document.body, NodeFilter.SHOW_TEXT);
    while (walk.nextNode()) if (/^(null|undefined|NaN|\[object Object\])$/.test(walk.currentNode.nodeValue.trim())) out.push(walk.currentNode.parentElement?.className || '?');
    return out;
  });
  if (stray.length) errors.push(`[${name}] stray text in ${stray.join(', ')}`);
}
const count = (page, sel) => page.locator(sel).count();

// No outside requests: the web fonts are replaced by nothing (the system fonts stand in).
const quiet = (ctx) => ctx.route(/^https:\/\/fonts\.(googleapis|gstatic)\.com\//, (r) => r.fulfill({ status: 200, contentType: 'text/css', body: '' }));
function watch(page, tag) {
  page.on('console', (m) => { if (m.type() === 'error' && !/Failed to load resource/.test(m.text())) errors.push(`[${tag}] ${m.text()}`); });
  page.on('pageerror', (e) => errors.push(`[${tag}] ${e.message}`));
  page.on('response', (r) => {
    // The starter content still names one photo whose file was removed: the Painel flags it, by design.
    if (sessionExpired && r.status() === 403 && r.url().includes('/admin/api.php')) return;
    if (r.status() >= 400 && !r.url().endsWith('/assets/bastidores.jpg')) errors.push(`[${tag}] ${r.status()} ${r.url()}`);
  });
}

// Two test photos, made by PHP so nothing else needs installing.
php(`foreach ([['portrait', 3000, 4000, [200, 120, 90]], ['wide', 4000, 1800, [60, 120, 160]]] as [$n, $w, $h, $c]) {
  $im = imagecreatetruecolor($w, $h); imagefill($im, 0, 0, imagecolorallocate($im, ...$c));
  imagefilledellipse($im, intdiv($w, 2), intdiv($h, 2), intdiv($w, 3), intdiv($w, 3), imagecolorallocate($im, 240, 230, 210));
  imagejpeg($im, ${JSON.stringify(OUT)} . "/$n.jpg", 95); }`);
const PORTRAIT = path.join(OUT, 'portrait.jpg');
const WIDE = path.join(OUT, 'wide.jpg');

const server = spawn('php', ['-S', `localhost:${PORT}`, 'tests/router.php'], { cwd: REPO, env, stdio: 'ignore' });

(async () => {
  for (let i = 0; i < 40; i++) { try { await fetch(`${BASE}/content.php`); break; } catch { await sleep(150); } }
  const token = php('require "admin/lib/auth.php"; echo auth_create_invite("julia");').trim();
  const browser = await chromium.launch(process.env.CHROME ? { executablePath: process.env.CHROME } : {});
  const ctx = await browser.newContext({ ...PHONE, serviceWorkers: 'block' });
  await quiet(ctx);
  const page = await ctx.newPage();
  watch(page, 'painel');

  // ---------- invitation ----------
  await page.goto(`${BASE}/admin/?convite=${token}`);
  await page.waitForSelector('h1:has-text("Olá, Júlia.")');
  check('invitation greets Júlia', true);
  await shot(page, '01-invite');
  await page.fill('#new-password', 'curta');
  await page.click('text=Guardar e entrar');
  check('short password explained', (await page.textContent('.form-error')).includes('10 caracteres'));
  await page.fill('#new-password', PASSWORD);
  await page.click('text=Guardar e entrar');
  await page.waitForSelector('.dash');
  check('lands on Início', (await page.textContent('h1')).includes('Júlia'));
  check('invitation link removed from the address bar', !page.url().includes('convite'));
  await shot(page, '02-inicio');

  // ---------- photos on the site ----------
  await page.click('.tabbar a[data-key="site"]');
  await page.click('.hub-tile[href="#/fotos"]');
  await page.waitForSelector('.photo-card');
  check('13 photos listed', (await count(page, '.photo-card')) === 13);
  await page.waitForSelector('.photo-card .chip.is-urgent', { timeout: 5000 }).catch(() => {});
  check('missing file flagged on its card', ((await page.textContent('.photo-card:has(.chip.is-urgent)').catch(() => '')) || '').includes('Ficheiro em falta'));

  await page.setInputFiles('.page-head input[type=file]', [PORTRAIT, WIDE]);
  await page.waitForFunction(() => document.querySelectorAll('.photo-card').length === 15 && !document.querySelector('.photo-card.is-uploading'), null, { timeout: 30000 });
  check('two uploads became photos', true);
  await shot(page, '03-uploaded');
  let data = await content();
  check('first picked photo is on top', data.projects[0].layout === 'tall' && data.projects[1].layout === 'wide');
  const dims = JSON.parse(php(`$o = []; foreach (glob(${JSON.stringify(DATA)} . '/photos/*-3200.jpg') as $f) { $s = getimagesize($f); $o[] = [$s[0], $s[1]]; } sort($o); echo json_encode($o);`));
  check(`3200 px versions made on the server (${JSON.stringify(dims)})`, JSON.stringify(dims) === '[[2400,3200],[3200,1440]]');
  check('1600 px versions made too', fs.readdirSync(path.join(DATA, 'photos')).filter((f) => f.endsWith('-1600.jpg')).length === 2);
  const originals = fs.readdirSync(path.join(DATA, 'originals')).map((f) => fs.statSync(path.join(DATA, 'originals', f)).size).sort((a, b) => a - b);
  const sent = [PORTRAIT, WIDE].map((f) => fs.statSync(f).size).sort((a, b) => a - b);
  check('camera originals kept byte for byte', JSON.stringify(originals) === JSON.stringify(sent));

  // Describe a photo in the editor.
  await page.locator('.photo-card').nth(0).locator('.photo-title').click();
  await page.waitForSelector('dialog.drawer[open] .editor-photo');
  let drawer = page.locator('dialog.drawer[open]');
  await drawer.getByLabel('Título', { exact: true }).fill('Retrato na praia');
  await drawer.getByLabel('Categoria').selectOption('retratos');
  await drawer.getByLabel('Descrição da imagem').fill('Retrato ao fim da tarde, com o mar ao fundo.');
  await shot(page, '04-editor');
  await drawer.locator('.drawer-close').click();
  await eventually('title, category and description saved', async () => {
    const p = (await content()).projects[0];
    return p.title === 'Retrato na praia' && p.category === 'retratos' && p.alt.startsWith('Retrato ao fim');
  });

  // Swap the file of an existing photo, then make it the cover.
  const sixth = page.locator('.photo-card').nth(5);
  const swappedId = await sixth.getAttribute('data-id');
  await sixth.locator('.photo-title').click();
  await page.waitForSelector('dialog.drawer[open] .editor-photo');
  drawer = page.locator('dialog.drawer[open]');
  await drawer.locator('.row-wrap input[type=file]').setInputFiles(PORTRAIT);
  await page.waitForSelector('.toast:has-text("Fotografia trocada")', { timeout: 30000 });
  await drawer.getByRole('button', { name: 'Usar como capa' }).click();
  await page.waitForSelector('.toast:has-text("Agora é a capa do site")', { timeout: 10000 });
  await shot(page, '05-swap');
  await drawer.locator('.drawer-close').click();
  data = await content();
  const swapped = data.projects.find((p) => p.id === swappedId);
  check('file changed on the existing photo', swapped.imageLarge.endsWith('-3200.jpg') && swapped.title !== 'Nova fotografia');
  check('that photo is now the cover', data.heroImage === swapped.imageLarge);
  check('list shows the Capa chip', (await count(page, `.photo-card[data-id="${swappedId}"] .chip:has-text("Capa")`)) === 1);

  // Order, hide, delete and undo.
  await page.getByRole('button', { name: 'Descer Retrato na praia' }).click();
  await page.locator('.photo-card').nth(2).getByRole('button', { name: /^Esconder / }).click();
  await eventually('move and hide saved', async () => { const d = await content(); return d.projects[1].title === 'Retrato na praia' && d.projects[2].visible === false; });
  const before = await count(page, '.photo-card');
  await page.locator('.photo-card').nth(3).getByRole('button', { name: /^Apagar / }).click();
  check('delete removes at once', (await count(page, '.photo-card')) === before - 1);
  await page.waitForSelector('.toast button:has-text("Anular")');
  await shot(page, '06-undo');
  await page.click('.toast button:has-text("Anular")');
  await eventually('undo restores', async () => (await count(page, '.photo-card')) === before && (await content()).projects.length === before);

  // A change made without internet arrives when the connection is back.
  await ctx.setOffline(true);
  await page.locator('.photo-card').nth(4).getByRole('button', { name: /^Esconder / }).click();
  await page.waitForSelector('.toast:has-text("Sem ligação")', { timeout: 15000 });
  await shot(page, '07-offline');
  await ctx.setOffline(false);
  await eventually('offline change delivered after reconnecting', async () => (await content()).projects[4].visible === false, 25000);

  await page.reload();
  await page.waitForSelector('.photo-card');
  check('still signed in after reload', (await count(page, '.photo-card')) === 15);

  // The server session expired but "Manter sessão iniciada" is on: the next edit still saves, without a reload.
  sessionExpired = true;
  await ctx.clearCookies({ name: 'painel' });
  await page.evaluate(() => { window.__marker = 1; });
  await page.locator('.photo-card').nth(6).getByRole('button', { name: /^Esconder / }).click();
  await eventually('edit after the session expired still saved', async () => (await content()).projects[6].visible === false);
  check('no reload after the session expired', (await page.evaluate(() => window.__marker)) === 1);
  sessionExpired = false;

  // ---------- a quote request, answered with a proposal ----------
  const pub = await browser.newContext({ ...PHONE, serviceWorkers: 'block' });
  await quiet(pub);
  const site = await pub.newPage();
  watch(site, 'site');
  await site.goto(`${BASE}/pedir-orcamento?servico=restaurantes`);
  await site.fill('input[name=nome]', 'Beatriz Lopes');
  await site.fill('input[name=email]', 'beatriz@exemplo.pt');
  await site.fill('input[name=negocio]', 'Casa do Largo');
  await site.fill('input[name=pratos]', '16');
  await site.fill('textarea[name=mensagem]', 'Vamos mudar a carta em janeiro e precisamos de fotografias dos pratos novos.');
  await sleep(3200); // the form refuses answers faster than a person types
  await site.click('button:has-text("Enviar pedido")');
  await site.waitForURL(/enviado=JP-/);
  check('site form accepted the request', (await site.textContent('h1')).includes('Obrigada'));

  await page.goto(`${BASE}/admin/#/pedidos`);
  await page.waitForSelector('.row-title:has-text("Casa do Largo")');
  await eventually('new request shows on the Pedidos tab badge', async () => (await page.textContent('.tabbar a[data-key="pedidos"] .badge')) === '1', 5000);
  await shot(page, '08-pedidos');
  await page.click('.row-title:has-text("Casa do Largo")');
  await page.waitForSelector('dialog.drawer[open] .detail-head');
  drawer = page.locator('dialog.drawer[open]');
  check('request opens with its details', /Beatriz Lopes/.test(await drawer.textContent()) && /16/.test(await drawer.textContent()));
  await shot(page, '09-pedido');
  await drawer.locator('.status-select').selectOption('respondido');
  await eventually('status saved', () => sql('SELECT status FROM leads WHERE email = ?', ['beatriz@exemplo.pt'])[0]?.status === 'respondido');

  await drawer.getByRole('link', { name: 'Nova proposta' }).click();
  await page.waitForSelector('.editor-grid');
  check('proposal starts from the request', (await page.getByLabel('Cliente', { exact: true }).inputValue()).includes('Casa do Largo'));
  await page.getByRole('button', { name: 'Linha', exact: true }).click();
  await page.getByLabel('Linha 1: descrição').fill('Sessão de 3 horas no restaurante');
  await page.getByLabel('Linha 1: preço em euros').fill('420');
  check('total follows the lines', (await page.textContent('.totals')).includes('420'));
  await page.getByRole('button', { name: 'Enviar', exact: true }).click();
  await page.waitForSelector('dialog[open] .link-box');
  const local = (url) => url.trim().replace(/^https?:\/\/[^/]+/, BASE); // links name the live site
  const proposalUrl = local(await page.textContent('dialog[open] .link-box'));
  check('saving keeps the editor open, with its address', /#\/propostas\/\d+$/.test(page.url()));
  await shot(page, '10-enviar');
  await page.click('dialog[open] >> text=Já enviei de outra forma');
  await page.waitForSelector('.toast:has-text("Marcada como enviada")');
  check('history shows the proposal as sent', (await page.textContent('.side-history')).includes('Enviada'));

  await site.goto(proposalUrl);
  await site.waitForSelector('text=Aceitar proposta');
  check('client sees the proposal with its total', (await site.textContent('body')).includes('420'));
  await sleep(3200);
  await site.fill('input[name=nome]', 'Beatriz Lopes');
  await site.click('button:has-text("Aceitar proposta")');
  await site.waitForSelector('.prop-thanks');
  check('client accepted the proposal', true);
  await page.goto(`${BASE}/admin/#/propostas`);
  await page.waitForSelector('.pill:has-text("Aceite")');
  check('accepted proposal shows in the list', true);

  // ---------- a client gallery ----------
  await page.click('.tabbar a[data-key="galerias"]');
  await page.click('text=Nova galeria');
  await page.getByLabel('Nome da galeria').fill('Casa do Largo — carta de inverno');
  await page.getByLabel('Cliente', { exact: true }).fill('Beatriz Lopes');
  await page.click('button:has-text("Criar galeria")');
  await page.waitForSelector('.gal-admin');
  await page.setInputFiles('.gal-admin input[type=file]', [PORTRAIT, WIDE]);
  await page.waitForFunction(() => document.querySelectorAll('.gal-admin .thumb-tile:not(.is-uploading)').length === 2 && !document.querySelector('.gal-admin .is-uploading'), null, { timeout: 30000 });
  check('two photos in the gallery', true);
  await page.getByRole('button', { name: 'Publicar' }).click();
  await page.waitForSelector('dialog[open] .link-box');
  const galleryUrl = local(await page.textContent('dialog[open] .link-box'));
  await shot(page, '11-galeria');
  await page.keyboard.press('Escape');

  await site.goto(galleryUrl);
  await site.waitForSelector('.gal-item');
  check('client sees both photos', (await count(site, '.gal-item')) === 2);
  await site.locator('.gal-item').nth(0).locator('.gal-heart').click();
  await site.waitForSelector('[data-fav-count]:has-text("1")');
  await site.click('[data-send]');
  await site.fill('dialog.gal-send textarea', 'A primeira é perfeita para o menu.');
  await site.click('dialog.gal-send button[type=submit]');
  await site.waitForSelector('dialog.gal-send h2:has-text("Seleção enviada")');
  check('client sent the selection', true);
  await page.goto(`${BASE}/admin/#/`);
  await page.waitForSelector('.dash');
  check('Início shows the selection to see', (await page.textContent('.dash')).includes('Seleção recebida'));

  // ---------- sign out and in again ----------
  await page.click('.tab-more');
  await page.click('dialog[open] >> text=Terminar sessão');
  await page.waitForSelector('text=Quem és?');
  await shot(page, '12-login');
  await page.click('.who label:has-text("Júlia")');
  await page.fill('#password', PASSWORD);
  await page.click('button:has-text("Entrar")');
  await page.waitForSelector('.dash');
  check('signing in works', true);

  // ---------- the site shows the changes ----------
  const front = await pub.newPage();
  watch(front, 'front');
  await front.goto(`${BASE}/`);
  await front.waitForSelector('.photo-card');
  await sleep(1200);
  check('front page shows the 12 visible photos', (await count(front, '.photo-card')) === 12);
  check('front page shows the new photos', (await count(front, '.photo-card img[src^="/photo.php"]')) === 3);
  check('new photos have srcset', (await count(front, '.photo-card img[srcset]')) === 3);
  check('cover is the new photo', ((await front.getAttribute('.hero-image', 'src')) || '').includes('photo.php'));

  // ---------- the Painel as an app: installs, and opens without internet ----------
  const app = await browser.newContext({ ...PHONE, storageState: await ctx.storageState() });
  await quiet(app);
  const ap = await app.newPage();
  watch(ap, 'app');
  const manifest = await (await fetch(`${BASE}/admin/manifest.webmanifest`)).json();
  check('manifest names the app', manifest.short_name === 'Painel j/p' && manifest.icons.length >= 3);
  check('manifest icons exist', (await Promise.all(manifest.icons.map((i) => fetch(BASE + i.src).then((r) => r.ok)))).every(Boolean));
  await ap.goto(`${BASE}/admin/`);
  await ap.waitForSelector('.dash');
  await ap.evaluate(() => navigator.serviceWorker.ready.then(() => true));
  await ap.reload();
  await ap.waitForSelector('.dash');
  check('service worker controls the Painel', await ap.evaluate(() => !!navigator.serviceWorker.controller));
  await app.setOffline(true);
  await ap.reload().catch(() => {});
  await ap.waitForSelector('text=Sem ligação à internet', { timeout: 10000 }).catch(() => {});
  check('without internet it opens the offline page', ((await ap.textContent('body').catch(() => '')) || '').includes('Sem ligação à internet'));
  await shot(ap, '13-offline-app');
  await app.setOffline(false);

  await browser.close();
})()
  .catch((e) => { console.error(e); check(`ran to the end (${e.message.split('\n')[0]})`, false); })
  .finally(() => {
    server.kill();
    fs.rmSync(DATA, { recursive: true, force: true });
    check(`no console errors${errors.length ? ': ' + errors.join(' | ') : ''}`, !errors.length);
    const failed = results.filter(([, ok]) => !ok);
    console.log(`\n${results.length - failed.length} passed, ${failed.length} failed. Screenshots: ${OUT}`);
    process.exit(failed.length ? 1 : 0);
  });
