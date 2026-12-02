# Painel (phone-first admin dashboard) Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** A phone-first dashboard at `/admin` where Gustavo and Júlia log in and upload, edit, hide, reorder and delete gallery cards, with every change live in about a second and immune to GitHub deploys.

**Architecture:** Plain PHP 8 with no framework and no Composer.
- `admin/lib/store.php` owns the content data folder (outside `public_html`) and applies small atomic operations under `flock`.
- `admin/lib/auth.php` owns accounts, sessions, remember-me, invites, rate limiting and CSRF.
- `admin/api.php` is a thin JSON router.
- `content.php` and `photo.php` serve the live data to the public page.
- The UI is one vanilla-JS page (`admin/app.js` + `admin/app.css`).

**Tech Stack:** PHP 8.x (Hostinger shared hosting; 8.3 locally), vanilla JS (ES2020), canvas for client-side resize. Tests are plain PHP scripts run by `tests/run.php`.

**Spec:** `docs/superpowers/specs/2026-12-02-admin-dashboard-design.md`

## Global Constraints

- UI copy in pt-PT. Exact strings: "Painel", "＋ Adicionar fotos", "A guardar…", "Feito ✓", "Sem ligação — a tentar de novo", "Fotografia removida · Anular", "Escondida", "Manter sessão iniciada", "Escolhe a tua palavra-passe", "Formato não suportado", "Gerar novo link".
- Data folder: `dirname($_SERVER['DOCUMENT_ROOT']) . '/painel-data'`. If not writable, fall back to `public_html/painel-data` with `.htaccess` `Require all denied`, listed in `.gitignore`. The path can be overridden by the env `PAINEL_DATA` (tests only).
- Users `gustavo`, `julia`, case-insensitive. Password ≥ 10 chars, `password_hash(PASSWORD_DEFAULT)`.
- Remember-me 30 days, rotated on use. Invites 72 h, single use. Rate limit: 5 failures per user+IP, then a 15-minute lock.
- Cookies are `Secure`, `HttpOnly`, `SameSite=Lax`. Every API write needs the header `X-CSRF-Token`.
- Photos: client-side 2000 px long edge, JPEG q0.82; thumbnail 600 px. Server accepts JPEG/WebP only, ≤ 4 MB, and saves as `[a-f0-9]{32}.(jpg|webp)`.
- `photo.php`: `Cache-Control: public, max-age=31536000, immutable`. `content.php`: `Cache-Control: no-cache`.
- Undo toast 6 s; trash purged after 30 days. Touch targets ≥ 44 px.
- Secrets (hashes, tokens) never in Git.

## Review Focus

1. **Two people editing at once.** One deletes a card while the other edits it. Expect: no crash, the edit returns 404 plus the current list, and the UI refreshes quietly. → Task 1 test `test_update_missing_returns_not_found`.
2. **Upload retried after a dropped connection.** Expect no duplicate card: `add` is idempotent on the client-supplied id. → Task 1 test `test_add_same_id_twice_is_idempotent`.
3. **Crafted photo names** (`../users.json`, `x.php`). Expect 404, never a file outside `photos/`. → Task 3 test `test_photo_name_whitelist`.
4. **Reused or expired invite, or a stolen old remember token.** Expect a refusal and the old token to stop working. → Task 2 tests `test_invite_single_use_and_expiry`, `test_remember_token_rotates`.
5. **Every card deleted or hidden.** Expect the store to allow an empty list and the front page to show its "Ainda não há fotografias…" message. → Task 1 test `test_delete_all_cards_allowed`.

---

### Task 1: Content store

**Files:**
- Create: `admin/lib/store.php`
- Create: `tests/run.php`, `tests/test_store.php`

**Interfaces:**
- Produces:
  - `store_dir(): string` — creates `photos/` and `trash/` if missing
  - `store_read(): array` — seeds from repo `portfolio.json` on first run
  - `store_apply(string $op, array $args): array` — returns `['status'=>int, 'portfolio'=>array]`
  - Ops: `add {id,title,note,category,alt,image,layout}`, `update {id, fields}`, `move {id,to}`, `toggle {id}`, `delete {id}`, `undo {id}`
  - Errors: 404 for an unknown id, 422 for invalid args
- `update` accepts only the fields `title`, `note`, `category`, `alt`, `layout`. `category` must be an existing id.
- `add` inserts at index 0.

- [ ] **Step 1:** Write `tests/run.php`. It sets `PAINEL_DATA` to a fresh temp dir per test file, requires each `tests/test_*.php`, runs every `test_*` function, and exits non-zero on any failure. Helpers: `eq($a,$b)`, `ok($cond)`.
- [ ] **Step 2:** Write the tests in `tests/test_store.php`:
  - `test_seed_copies_repo_portfolio`: 13 projects, first id `onde-a-luz`
  - `test_add_inserts_first`
  - `test_add_same_id_twice_is_idempotent`: count +1 only
  - `test_update_only_allowed_fields`: `image` unchanged after update
  - `test_update_missing_returns_not_found`: 404 + list
  - `test_move_bounds`: `to` is clamped to `[0, n-1]`
  - `test_toggle_visible`: missing `visible` counts as true and becomes false
  - `test_delete_then_undo_restores_position`
  - `test_delete_all_cards_allowed`
  - `test_trash_older_than_30_days_purged`: backdate a trash file's mtime
- [ ] **Step 3:** Run `php tests/run.php`. Expected: FAIL (store.php missing).
- [ ] **Step 4:** Implement `store.php`:
  - `flock(LOCK_EX)` on `painel-data/.lock`
  - write to a temp file and `rename`
  - trash entry = `trash/<id>.json` holding `{project, index, deletedAt}`
- [ ] **Step 5:** Run `php tests/run.php`. Expected: all PASS.
- [ ] **Step 6:** Commit `feat(painel): content store with atomic ops`.

### Task 2: Auth

**Files:**
- Create: `admin/lib/auth.php`
- Create: `tests/test_auth.php`

**Interfaces:**
- Consumes: `store_dir()`
- Produces:
  - `auth_create_invite(string $user): string` — returns a raw token; only `hash('sha256')` is stored
  - `auth_accept_invite(string $token, string $password): ?string` — returns the user or null
  - `auth_login(string $user, string $password, string $ip): array` — returns `['ok'=>bool, 'user'?, 'retryAfter'?]`
  - `auth_issue_remember(string $user): string`
  - `auth_check_remember(string $token): ?array` — returns `['user', 'newToken']`
  - `auth_revoke_remember(string $token): void`
  - `auth_change_password(string $user, string $old, string $new): bool`
  - `auth_csrf_token(): string`
  - `auth_csrf_valid(?string $t): bool`
  - `auth_current_user(): ?string` — session, then remember-cookie fallback (sets the rotated cookie)
  - `auth_start_session(string $user, bool $remember): void`
  - `auth_logout(): void`
- Storage: `users.json` `{users:{gustavo:{hash, remember:[{h,exp}]}}, invites:[{h,user,exp}]}`; `login-attempts.json`.

- [ ] **Step 1:** Write the tests:
  - `test_invite_single_use_and_expiry`: second accept → null; an exp in the past → null
  - `test_password_min_length`: 9 chars → null
  - `test_login_case_insensitive_user`
  - `test_rate_limit_after_five_failures`: 6th attempt even with the correct password → `ok=false`, `retryAfter > 0`; after a backdated 15 min → ok
  - `test_remember_token_rotates`: old token invalid after check
  - `test_revoke_remember`
  - `test_change_password_requires_old`
- [ ] **Step 2:** Run. Expected: FAIL.
- [ ] **Step 3:** Implement. Compare token hashes with `hash_equals`. Session functions are not unit-tested (they need HTTP) and are covered in Task 4's curl checks.
- [ ] **Step 4:** Run. Expected: PASS.
- [ ] **Step 5:** Commit `feat(painel): accounts, invites, remember-me, rate limit`.

### Task 3: Public endpoints + front page

**Files:**
- Create: `content.php`, `photo.php`
- Modify: `script.js` (`loadPortfolio`)
- Test: `tests/test_public.php`

**Interfaces:**
- Consumes: `store_read()`, `store_dir()`
- Produces:
  - `GET /content.php` returns the portfolio JSON
  - `GET /photo.php?f=<name>` returns the image bytes
  - `photo_path(string $f): ?string` — the testable whitelist and resolver, in `photo.php` behind a `PAINEL_NO_RUN` guard

- [ ] **Step 1:** Write the tests:
  - `test_photo_name_whitelist`: `../users.json`, `a.php`, `ABC…jpg` (uppercase), an empty string → null; a valid existing 32-hex `.jpg` → a path inside `photos/`
  - `test_content_matches_store`
- [ ] **Step 2:** Run. Expected: FAIL.
- [ ] **Step 3:** Implement both endpoints. `photo.php` sends `Content-Type` from the extension plus the immutable cache header. In `script.js`, fetch `content.php` with `{cache:'no-cache'}`, fall back to `portfolio.json` on a non-OK response or an exception, and keep the rest unchanged.
- [ ] **Step 4:** Run the tests, then `php -S localhost:8000` and `curl -s localhost:8000/content.php | head -c 200`. Expected: JSON starting `{"`.
- [ ] **Step 5:** Commit `feat(painel): live content and photo endpoints`.

### Task 4: API router + uploads

**Files:**
- Create: `admin/api.php`, `admin/lib/upload.php`
- Test: `tests/test_upload.php`, `tests/http_smoke.sh`

**Interfaces:**
- Consumes: Tasks 1 and 2
- Produces:
  - `POST /admin/api.php?a=<action>`, JSON body (multipart for `upload`)
  - Actions: `login {user,password,remember}`, `invite_accept {token,password}`, `logout`, `me`, `list`, `upload {id, file}`, `add|update|move|toggle|delete|undo`, `change_password {old,new}`, `invite {user}` (returns a link for the other user), `backup` (zip download)
  - Responses: `{ok, portfolio?, user?, csrf?, error?}`
  - `upload_save(array $file): array` — returns `['image'=>'photo.php?f=<name>']` or throws `UploadError` (code 422/413)
- `upload` = `upload_save` then `store_apply('add', …)`.
- Every action except `login` and `invite_accept` needs `auth_current_user()`. Writes need a valid CSRF token, otherwise 403.

- [ ] **Step 1:** Write the tests:
  - `test_upload_rejects_non_image`: a text file → 422
  - `test_upload_rejects_over_4mb` → 413
  - `test_upload_rejects_png`: only jpg/webp → 422
  - `test_upload_saves_random_name`: a small generated JPEG → the name matches the regex and the file exists
- [ ] **Step 2:** Run. Expected: FAIL.
- [ ] **Step 3:** Implement. `move_uploaded_file` is swapped for `rename` when `PAINEL_TEST` is set.
- [ ] **Step 4:** Write `tests/http_smoke.sh` against `php -S`:
  - create an invite via `php -r`
  - accept it → cookie
  - `list` OK
  - a write without CSRF → 403
  - a write with CSRF → OK
  - logout → `list` 401
- [ ] **Step 5:** Run the PHP tests and the smoke script. Expected: PASS.
- [ ] **Step 6:** Commit `feat(painel): JSON API and validated uploads`.

### Task 5: Dashboard UI

**Files:**
- Create: `admin/index.php` (shell: login view, invite view via `?convite=`, main view), `admin/app.js`, `admin/app.css`
- Delete: `admin/save.php`, `admin/editor.js`, old `admin/index.php` content

**Interfaces:**
- Consumes: Task 4 actions
- `index.php` injects only `{csrf, user}` as JSON in a `<script type="application/json" id="boot">`.

- [ ] **Step 1:** Login + invite views. Single column, site fonts and palette (`#101c1b`, DM Sans, Playfair Display), "Manter sessão iniciada" ticked by default, a friendly rate-limit message showing minutes.
- [ ] **Step 2:** Main view per the approved sketch:
  - header "j/p. Painel" + ⋯ menu (Mudar palavra-passe, Gerar link para \<other\>, Descarregar cópia de segurança, Ver o site, Terminar sessão)
  - "＋ Adicionar fotos" (`accept="image/*" multiple`)
  - card rows with ↑ ↓ 👁 🗑 at ≥ 44 px
  - hidden cards greyed + "Escondida"
- [ ] **Step 3:** Bottom sheet on card tap with Título, Legenda, Categoria `<select>` and Texto alternativo. It sends `update` on blur or close, debounced 400 ms.
- [ ] **Step 4:** Upload pipeline:
  - `createImageBitmap` (fallback `<img>`) → canvas 2000 px long edge → `toBlob('image/jpeg', 0.82)`
  - layout: h/w > 1.2 → `tall`; w/h > 1.8 → `wide`; else `''`
  - title "Nova fotografia"
  - client id `foto-<base36 time>-<rand4>`
  - optimistic card at the top with a progress ring, uploaded sequentially
  - a decode failure → that card shows "Formato não suportado"
- [ ] **Step 5:** Action queue:
  - one in-flight request at a time; status line "A guardar…" → "Feito ✓"
  - a network error → "Sem ligação — a tentar de novo", retrying with backoff 1, 2, 4, 8 s (max 30 s)
  - `beforeunload` warning while the queue is non-empty
  - each response's `portfolio` re-renders the list; a 404 re-renders silently
- [ ] **Step 6:** Delete → remove the row and show the toast "Fotografia removida · Anular" for 6 s; Anular → `undo`.
- [ ] **Step 7:** Verify in a browser at a 390×844 viewport against `php -S`: login, add 2 photos, edit a title, move, hide, delete + undo, reload persists, front page reflects the changes. Expected: all work with no console errors.
- [ ] **Step 8:** Commit `feat(painel): phone-first dashboard UI`.

### Task 6: Cleanup, hardening, docs

**Files:**
- Delete: `manage.html`, `manage.js`, `manage.css`
- Modify: `.htaccess`, `robots.txt`, `README.md`, `.gitignore` (add `painel-data/`)

- [ ] **Step 1:** `.htaccess`:
  - add `Header always set X-Frame-Options "DENY"` and `Referrer-Policy "same-origin"`
  - deny `^\.` files except `.well-known`
  - `<If "%{REQUEST_URI} =~ m#^/admin/#">` set `Cache-Control "no-store"`
  - deny `/admin/lib/` and `/tests/`, `/docs/` (`Require all denied`)
- [ ] **Step 2:** `robots.txt` adds `Disallow: /admin/`. The README describes the Painel, invites, backups and that content lives in `painel-data`.
- [ ] **Step 3:** Run `php tests/run.php && bash tests/http_smoke.sh`, and check with `curl -I localhost:8000/manage.html` (expect 404) and `curl -I localhost:8000/admin/lib/store.php`. (Apache rules aren't enforced by `php -S`, so the `.htaccess` deny is also verified on the live site in Task 7.)
- [ ] **Step 4:** Commit `chore(painel): remove old editors, harden headers, docs`.

### Task 7: Ship (needs Gustavo's go-ahead to push to `main`)

- [ ] **Step 1:** Push to `main`; Hostinger auto-deploys.
- [ ] **Step 2:** Verify live:
  - `/content.php` returns JSON
  - the front page shows 13 cards
  - `/admin/lib/store.php` and `/tests/run.php` → 403
  - `/admin` shows the login
  - the data folder location (outside or fallback) is confirmed via the files API or a one-off status in `me`
- [ ] **Step 3:** Create the invites: generate two raw tokens locally, upload `admin/.invites-import.json` (hashes + users + exp) with Hostinger's file-upload API, and have `auth.php` import it into `users.json` and delete it on the next request. Fallback if the upload can't reach Hostinger: a temporary `setup.php` gated by a one-time code shown only to Gustavo.
- [ ] **Step 4:** Send Gustavo both links (`/admin/?convite=<token>`). Gustavo checks on his phone that login works; Júlia uses hers.
