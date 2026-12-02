# Full-quality photos + change photo Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:executing-plans. Steps use checkbox (`- [ ]`) syntax.

**Goal:** Upload camera originals untouched; the server makes 1600/3200 px q90 versions; cards can change photo and be used as the cover or the "Sobre" image.

**Architecture:**
- `admin/lib/images.php` (Imagick, GD fallback) is called by `admin/lib/upload.php`.
- New store ops: `replace`, `undo_replace`, `set_feature`, `undo_feature`.
- The front page uses `srcset`.

**Tech Stack:** PHP 8.3 + Imagick, vanilla JS. **Spec:** `docs/superpowers/specs/2026-12-02-full-quality-photos-design.md`

## Global Constraints
- Max 60 MB per file. Output JPEG q90, 4:4:4, progressive, long edges 1600 and 3200, never upscaled.
- Keep the ICC profile; strip GPS and all other EXIF from public files. Originals are never public.
- Photo names match `/^[a-f0-9]{32}-(1600|3200)\.jpg$/` or the legacy `/^[a-f0-9]{32}\.(jpg|webp)$/`.
- pt-PT strings: "Trocar fotografia", "Fotografia trocada", "Usar como capa", "Usar na secção Sobre", "Capa do site", "Secção Sobre", "Para muitas fotos, usa Wi-Fi".

## Review Focus
1. **A huge file (50 MP / 40 MB)** must process without a memory error → test `test_large_image_processed`.
2. **A sideways phone photo (EXIF orientation 6)** must come out upright → `test_orientation_applied`.
3. **GPS in the original** must be absent from the public versions but kept in the original → `test_gps_stripped_icc_kept`.
4. **Changing the photo of a card that's also the cover** → the cover follows the new photo → `test_replace_updates_feature`.
5. **A file too large for PHP's limit** (`UPLOAD_ERR_INI_SIZE`) → friendly 413, already covered.

### Task 1: images.php + upload.php
- `images_process(string $src): array` returns `['image'=>'photo.php?f=<h>-1600.jpg', 'imageLarge'=>'photo.php?f=<h>-3200.jpg', 'width'=>int, 'height'=>int, 'original'=>'<h>.<ext>']` and throws `UploadError(422)` on an unreadable file.
- `upload_save(array $file): array` returns that result plus `layout`. The 60 MB cap is enforced there.
- Tests (`tests/test_images.php`), using fixtures generated with Imagick (exif injected with exiftool when available, else skipped):
  - `test_two_sizes_q90`
  - `test_never_upscale` (a 1000 px input gives 1000 px for both)
  - `test_orientation_applied`
  - `test_gps_stripped_icc_kept`
  - `test_large_image_processed` (8000×6000)
  - `test_rejects_text_file`
  - `test_original_kept_private`
  - `test_png_and_heic_accepted` (HEIC skipped if not readable)
- Update `tests/test_upload.php`: PNG is now accepted, the cap is 60 MB.
- `photo.php` whitelist update plus a test.

### Task 2: store ops
- `replace {id, image, imageLarge}`: saves the previous `{image, imageLarge, alt}` to `trash/<id>.photo.json`; updates `heroImage`/`aboutImage` if they pointed at the old image.
- `undo_replace {id}`
- `set_feature {id, which: hero|about}`: saves the previous value to `trash/feature-<which>.json`.
- `undo_feature {which}`
- `add` accepts `imageLarge`.
- Tests: `test_replace_keeps_fields`, `test_undo_replace`, `test_replace_updates_feature`, `test_set_feature_and_undo`.

### Task 3: API + front page
- API: `upload` (now via `images`) and `replace` (multipart: `id`, `file`); `set_feature {id, which}`; `undo_replace`, `undo_feature`.
- `script.js`: `srcset`/`sizes` on cards, lightbox `imageLarge`, hero/about large.
- Smoke test: upload a 6000×4000 JPEG → both sizes served; replace; set_feature hero → `content.php` heroImage updated.

### Task 4: Dashboard UI
- Upload sends the original (remove the canvas resize).
- The batch summary line, and the Wi-Fi tip over 100 MB.
- In the card sheet: "Trocar fotografia" (file input), "Usar como capa", "Usar na secção Sobre", plus labels on the card list ("Capa do site" / "Secção Sobre" tags).
- Undo toasts.
- e2e: replace a photo, set the cover; the front page shows them; a 12 MP upload keeps 3200 px.

### Task 5: Ship
- Push to `main` (already approved by "Merge with main" for this project's flow? No — ask again before pushing).
- Verify live: Imagick present (checked through the `me` payload `imaging: imagick|gd`), sizes generated.
