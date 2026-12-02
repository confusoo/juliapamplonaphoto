# Painel — phone-first admin dashboard for juliapamplonaphoto.com

Date: 2026-12-02 · Status: draft for approval

## Intent

Gustavo and Júlia want to manage the portfolio's front-page gallery **from a smartphone**: upload photos and add, remove, hide and reorder the gallery cards. User experience is the top priority. It should feel instant and obvious, with nothing to remember (no Save button, no technical steps).

It replaces the two editors in the repo today:

- `/admin/` needs an hPanel folder password, which shows the browser's grey prompt, and it currently only says "No hPanel, protege a pasta…".
- `manage.html` saves to a local folder and needs a Git push afterwards.

Both also suffer from the problem that any GitHub deploy wipes online edits.

## Goals

- Phone-first dashboard at `juliapamplonaphoto.com/admin`, laid out as the sketch Gustavo approved:

  ```
  ┌──────────────────────────┐
  │ j/p.  Painel        ⋯    │
  │ [ ＋ Adicionar fotos ]    │  ← camera roll, several at once
  │ ┌──────┐ Onde a luz…     │
  │ │ foto │ Casais          │
  │ └──────┘ ↑ ↓   👁   🗑   │  ← move, hide/show, delete
  │   …                      │
  └──────────────────────────┘
  ```
- Two accounts (Gustavo, Júlia), each with their own password, a real login page and "keep me signed in" (30 days).
- Every change goes live on the public site in about a second and is confirmed with a small "Feito ✓".
- Content survives every GitHub deploy.
- Secrets never enter the GitHub repo.

## Non-goals (v1)

- Editing page text, or the hero and "Sobre" images. The existing values keep working; they're just not editable yet.
- Managing categories. The existing category list is used as is.
- Email (the domain has no mailbox), 2FA, roles. Both accounts are equal.
- Edit history beyond a one-step undo on delete.

## Anti-goals (a failure even if it "works")

- Any edit lost to a deploy, a second user, a dropped mobile connection or a forgotten Save.
- A browser password pop-up, or any step that needs hPanel, Git or a computer.
- Uploads that are slow on mobile data, or a public site that gets heavier with full camera files.
- Phone photos published with GPS location in their metadata.

## Constraints (found in the project)

- Hostinger Premium shared hosting, PHP (8.x), site served from `public_html` behind Hostinger's CDN. There's no Node runtime and no build step.
- `public_html` is deployed from `confusoo/juliapamplonaphoto` `main` by Hostinger's GitHub auto-deploy. Files tracked by Git are reset on every push.
- Hostinger environment variables exist only for Node.js apps, so PHP secrets live in a server file outside the repo.
- The front page (`script.js`) builds the gallery from `portfolio.json`: `projects[]` (id, title, note, category, alt, image, layout, visible), `categories[]`, `heroImage`/`aboutImage` (+ alt), and `pageCopy` (applied by `page-copy.js`).
- UI language is pt-PT.

## Approaches

| | Approach | Trade-off | Decision |
|---|---|---|---|
| **A** | PHP dashboard on the existing hosting; content in a server folder that deploys never touch; own login | Instant; no new services. Content isn't in Git, so it needs a backup button | **Chosen by Gustavo** |
| B | Each edit committed to GitHub via API, then redeployed | Full history, but 30–60 s per change and a GitHub token on the server | Rejected: too slow, and the token is a risk |
| C | Move to Hostinger Website Builder / WordPress | Editor for free, but loses Júlia's custom design | Ruled out |

## Design (Approach A)

### Where content lives

- **Data folder outside `public_html`**, e.g. `/home/u994880328/domains/juliapamplonaphoto.com/painel-data/`, created by PHP on first run:
  - `portfolio.json`: same schema as today
  - `users.json`: usernames, `password_hash()` hashes, remember-me token hashes, invite token hashes
  - `photos/`: uploaded images
  - `trash/`: recently deleted cards, for undo
  - `login-attempts.json`: for rate limiting
- Because it's outside the web root, it's immune to deploys and can't be fetched directly.
- **First-run seeding:** if the data folder has no `portfolio.json`, copy the repo's `portfolio.json` and reference the existing `assets/` images by their current paths. Nothing visible changes.
- **Serving:**
  - `content.php` returns the live `portfolio.json` with `Cache-Control: no-cache`.
  - `photo.php?f=<name>` streams a file from `photos/` with a strict name whitelist (`[a-f0-9]{32}\.(jpg|webp)`) and `Cache-Control: public, max-age=31536000, immutable`. Names are random and never reused, so the CDN can cache them forever.
- **Front page:** `script.js` fetches `content.php` and falls back to `portfolio.json` if it fails. The repo's `portfolio.json` becomes only the seed and the fallback.

### Accounts and login

- `/admin` shows a full-screen login (pt-PT, the site's fonts and colours): username + password, with "Manter sessão iniciada" ticked by default.
- **Sessions:** PHP session cookie (`Secure`, `HttpOnly`, `SameSite=Lax`), plus a 30-day remember-me token. The token is random and stored hashed, it rotates on use and can be revoked.
- Passwords use `password_hash` (bcrypt/argon2) and are at least 10 characters. Login is rate-limited: 5 failures per account/IP, then a 15-minute wait, with a friendly message.
- **First passwords via invite links.** No password ever travels in chat or Git.
  - Two one-time links (`/admin/convite?t=…`, 72 h validity, stored as hashes). Each opens "Escolhe a tua palavra-passe" and signs the person straight in.
  - Gustavo receives both and forwards Júlia's.
- **Forgot password:** the other person taps "Gerar novo link" for that account in the ⋯ menu. No email needed.
- ⋯ menu: Mudar palavra-passe, Gerar link para \<other user\>, Descarregar cópia de segurança (zip of `portfolio.json` + `photos/`), Ver o site, Terminar sessão.

### The card list (main screen)

- One column of cards in gallery order: thumbnail, title, category, then ↑ ↓ 👁 🗑. Touch targets are at least 44 px. Hidden cards are greyed with a "Escondida" label.
- **＋ Adicionar fotos** opens the camera roll (`<input type=file accept="image/*" multiple>`). The new cards appear at the top immediately, with progress rings, and upload in the background one at a time.
- **Tap a card** to open a bottom sheet with Título, Legenda, Categoria (picker from existing categories) and Texto alternativo. It saves when the field loses focus or the sheet closes. There's no Save button.
- ↑ ↓ move a card one place and save instantly.
- 👁 toggles visibility.
- 🗑 removes the card at once and shows a toast, "Fotografia removida · Anular", for 6 s. Undo restores it from `trash/`. Trash older than 30 days is purged on the next write.
- Status line: "A guardar…" → "Feito ✓"; on failure, "Sem ligação — a tentar de novo" with automatic retry. Unsent changes are queued in memory and the page warns before you leave while any are pending.

### Uploads

- **In the browser,** each photo is decoded, resized to a 2000 px long edge and re-encoded as JPEG at quality 0.82 with `canvas`. This makes ~12 MB phone files about 300–500 KB and **strips EXIF/GPS**. A 600 px thumbnail is made the same way for the dashboard.
- iOS turns HEIC into JPEG when picking through a file input. If a browser can't decode a file, that card says "Formato não suportado" and the rest continue.
- **On the server,** the file is checked with `getimagesize` (JPEG/WebP only), capped at 4 MB, saved under a random name and added to `portfolio.json`.
- **New-card defaults:**
  - title from the file name, cleaned ("IMG_2041" → "Nova fotografia")
  - category = first category
  - `layout` chosen from the aspect ratio: portrait → `tall`, very wide → `wide`, otherwise normal

### API (all under `/admin/api.php`, JSON)

- Every call needs a valid session and a CSRF token (sent as a header, issued at login).
- Each edit is a **small atomic operation** under an exclusive file lock, not a whole-document save, so the two users can't overwrite each other's work:
  - `add`, `update {id, fields}`, `move {id, to}`, `toggle {id}`, `delete {id}`, `undo {id}`
- Every response returns the new full list, so the screen always matches the server. Writes go through a temp file + `rename`.

### Cleanup in the repo

- Delete `admin/save.php`, `admin/index.php`, `admin/editor.js`, `manage.html`, `manage.js`, `manage.css`.
- Update the README.
- Keep `page-copy.js`, because the front page still applies `pageCopy`.
- `robots.txt`: `Disallow: /admin/`.
- `.htaccess`:
  - add `X-Frame-Options: DENY` and `Referrer-Policy: same-origin`
  - deny dotfiles
  - send `no-store` for `/admin/`

## Calls Claude made (for Gustavo to check)

- Data folder outside `public_html` instead of a git-ignored folder inside it. That's safer whatever Hostinger's deploy does with untracked files.
- Invite links instead of choosing passwords in chat, and "the other person resets you" instead of email.
- JPEG 2000 px / q0.82, and layout picked automatically from the aspect ratio.
- 6-second undo on delete instead of a confirmation dialog.
- ↑ ↓ buttons, no drag-and-drop.
- Text, hero/about and categories left out of v1.

- Usernames `gustavo` and `julia`, typed case-insensitively.
- If Hostinger's PHP can't write outside `public_html` (`open_basedir`), the fallback is `public_html/painel-data/` with an `.htaccess` `Require all denied`, listed in `.gitignore`. Verify on the server before building on it.
- Deleting a seed card (image in `assets/`) only removes the card; the image stays in the repo.

## Left to the builder

- Exact visual styling, within the site's existing palette and fonts.
- How the invite tokens first reach the server: upload a one-time file via Hostinger's file-upload API, which PHP imports and deletes on first run. The fallback is a `setup.php` gated by a one-time code.
- PHP tests for the API (auth, rate limit, each operation, locking, path whitelist). Manual phone check on iOS Safari and Android Chrome before handing over.
