# Phone-sized end-to-end check (Playwright + Chromium, Pillow). Usage: python3 tests/e2e_phone.py
import json, os, subprocess, sys, time, urllib.request
from playwright.sync_api import sync_playwright

REPO = os.path.dirname(os.path.dirname(os.path.abspath(__file__)))
DATA = '/tmp/painel-e2e'
OUT = '/tmp/painel-e2e-shots'
subprocess.run(['rm', '-rf', DATA]); os.makedirs(OUT, exist_ok=True)
from PIL import Image as _I
_I.new('RGB', (3000, 4000), (200, 120, 90)).save(f'{OUT}/portrait.jpg', quality=95)
_I.new('RGB', (4000, 1800), (60, 120, 160)).save(f'{OUT}/wide.jpg', quality=95)
env = dict(os.environ, PAINEL_DATA=DATA)
server = subprocess.Popen(['php', '-S', 'localhost:8200'], cwd=REPO, env=env, stdout=subprocess.DEVNULL, stderr=subprocess.DEVNULL)
time.sleep(1)
token = subprocess.check_output(['php', '-r', 'require "admin/lib/auth.php"; echo auth_create_invite("julia");'], cwd=REPO, env=env).decode()
BASE = 'http://localhost:8200'
errors, results = [], []

def check(name, cond):
    results.append((name, bool(cond)))
    print(('  ok   ' if cond else '  FAIL ') + name)

try:
    with sync_playwright() as p:
        browser = p.chromium.launch(executable_path=os.environ.get('CHROME'), args=['--no-sandbox'])
        ctx = browser.new_context(viewport={'width': 390, 'height': 844}, device_scale_factor=2, is_mobile=True, has_touch=True, locale='pt-PT', bypass_csp=True)
        page = ctx.new_page()
        page.on('console', lambda m: m.type == 'error' and 'INTERNET_DISCONNECTED' not in m.text and '403' not in m.text and errors.append(m.text))
        page.on('pageerror', lambda e: errors.append(str(e)))

        page.goto(f'{BASE}/admin/?convite={token}')
        page.wait_for_selector('text=Olá,')
        check('invite greets Júlia', 'Júlia' in page.inner_text('h1'))
        page.screenshot(path=f'{OUT}/1-invite.png')
        page.fill('#new-password', 'curta')
        page.click('text=Guardar e entrar')
        check('short password explained', '10 caracteres' in page.inner_text('.form-error'))
        page.fill('#new-password', 'luz-do-fim-de-tarde')
        page.click('text=Guardar e entrar')
        page.wait_for_selector('.card')
        check('lands on card list with 13 cards', page.locator('.card').count() == 13)
        check('invite link removed from address bar', 'convite' not in page.url)
        page.screenshot(path=f'{OUT}/2-list.png')

        page.set_input_files('.add input[type=file]', [f'{OUT}/portrait.jpg', f'{OUT}/wide.jpg'])
        page.wait_for_function('document.querySelectorAll(".card").length === 15 && !document.querySelector(".ring")', timeout=20000)
        page.wait_for_selector('text=Feito ✓')
        check('two uploads became cards', page.locator('.card').count() == 15)
        page.screenshot(path=f'{OUT}/3-uploaded.png')
        data = json.load(urllib.request.urlopen(f'{BASE}/content.php'))
        first, second = data['projects'][0], data['projects'][1]
        check('first picked photo is on top', first['layout'] == 'tall' and second['layout'] == 'wide')
        photos = sorted(os.listdir(f'{DATA}/photos'))
        sizes = [os.path.getsize(f'{DATA}/photos/{f}') for f in photos]
        check(f'photos resized before upload ({sizes} bytes)', len(photos) == 2 and max(sizes) < 400_000)
        from PIL import Image
        dims = [Image.open(f'{DATA}/photos/{f}').size for f in photos]
        check(f'long edge 2000px ({dims})', all(max(d) == 2000 for d in dims))

        page.locator('.card').nth(0).locator('.open').click()
        page.wait_for_selector('dialog.sheet[open]'); time.sleep(0.6)
        page.screenshot(path=f'{OUT}/4-editor.png')
        page.fill('dialog input[type=text] >> nth=0', 'Retrato na praia')
        page.select_option('dialog select', 'retratos')
        page.click('dialog >> text=Fechar')
        page.wait_for_selector('text=Feito ✓')
        data = json.load(urllib.request.urlopen(f'{BASE}/content.php'))
        check('title + category saved', data['projects'][0]['title'] == 'Retrato na praia' and data['projects'][0]['category'] == 'retratos')

        page.locator('.card').nth(0).get_by_role('button', name='Descer Retrato na praia').click()
        page.locator('.card').nth(2).get_by_role('button', name='Esconder', exact=False).click()
        page.wait_for_selector('text=Feito ✓')
        data = json.load(urllib.request.urlopen(f'{BASE}/content.php'))
        check('move saved', data['projects'][1]['title'] == 'Retrato na praia')
        check('hide saved', data['projects'][2].get('visible') is False)

        before = page.locator('.card').count()
        page.locator('.card').nth(3).locator('.del').click()
        check('delete removes at once', page.locator('.card').count() == before - 1)
        page.wait_for_selector('text=Anular')
        page.screenshot(path=f'{OUT}/5-undo.png')
        page.click('text=Anular')
        page.wait_for_selector('text=Feito ✓')
        check('undo restores', page.locator('.card').count() == before)

        ctx.set_offline(True)
        page.locator('.card').nth(4).get_by_role('button', name='Esconder', exact=False).click()
        page.wait_for_selector('text=Sem ligação — a tentar de novo')
        page.screenshot(path=f'{OUT}/6-offline.png')
        ctx.set_offline(False)
        page.wait_for_selector('text=Feito ✓', timeout=15000)
        data = json.load(urllib.request.urlopen(f'{BASE}/content.php'))
        check('offline change delivered after reconnect', data['projects'][4].get('visible') is False)

        page.reload()
        page.wait_for_selector('.card')
        check('still signed in after reload', page.locator('.card').count() == 15)

        # Server session expired (PHP default 24 min) but "Manter sessão iniciada" is on:
        # the next edit must still save, without a reload.
        ctx.clear_cookies(name='painel')
        page.evaluate('window.__marker = 1')
        page.locator('.card').nth(6).get_by_role('button', name='Esconder', exact=False).click()
        page.wait_for_selector('text=Feito ✓', timeout=10000)
        data = json.load(urllib.request.urlopen(f'{BASE}/content.php'))
        check('edit after session expiry still saved', data['projects'][6].get('visible') is False)
        check('no reload after session expiry', page.evaluate('window.__marker') == 1)

        page.click('[aria-label=Menu]')
        page.screenshot(path=f'{OUT}/7-menu.png')
        page.click('text=Terminar sessão')
        page.wait_for_selector('text=Quem és?')
        check('logout shows login', True)
        page.screenshot(path=f'{OUT}/8-login.png')
        page.click('.who label:has-text("Júlia")')
        page.fill('#password', 'luz-do-fim-de-tarde')
        page.click('button:has-text("Entrar")')
        page.wait_for_selector('.card')
        check('login works', True)

        front = browser.new_context(viewport={'width': 390, 'height': 844}).new_page()
        front.on('pageerror', lambda e: errors.append('front: ' + str(e)))
        front.goto(f'{BASE}/')
        front.wait_for_selector('.photo-card')
        time.sleep(1.5)
        check('front page shows 12 visible cards', front.locator('.photo-card').count() == 12)
        check('front page shows new photo', front.locator('.photo-card img[src^="photo.php"]').count() == 2)
        browser.close()
finally:
    server.terminate()

check(f'no console errors {errors}', not errors)
failed = [n for n, ok in results if not ok]
print(f'\n{len(results) - len(failed)} passed, {len(failed)} failed')
sys.exit(1 if failed else 0)
