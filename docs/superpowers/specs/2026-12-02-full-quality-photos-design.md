# Full-quality photos + change photo — short design

Date: 2026-12-02 · Status: approved by Gustavo (Approach A; change-photo and cover/Sobre as proposed)

## Intent
- Gustavo uploads camera photos and wants **no visible quality loss**. Today the phone shrinks them to 2000 px / JPEG 0.82 before upload.
- He also wants to **change the photo of an existing card**, not only add or delete cards.

## Approaches
| | | Decision |
|---|---|---|
| **A** | Upload the untouched original; the server (Imagick) makes 1600 px and 3200 px web versions at q90; `srcset` on the site; the original is kept privately | **Chosen** |
| B | Higher in-browser settings (3200 px, q0.92) | Rejected: double compression, colour conversion, no original kept |
| C | Serve originals directly | Ruled out: 10–25 MB per photo for visitors, GPS exposed |

## Design
- **Upload:** the browser sends the original file (no canvas). The server accepts JPEG, PNG, WebP, HEIC/HEIF and TIFF if Imagick can read it, up to **60 MB**.
- **Processing** (`admin/lib/images.php`, Imagick; GD fallback for JPEG/PNG/WebP if Imagick is missing):
  - auto-orient from EXIF
  - keep the ICC colour profile and strip all other metadata (GPS, camera serial)
  - Lanczos resize to a long edge of **1600** and **3200** (never upscale)
  - JPEG **q90**, chroma 4:4:4, progressive
  - Imagick memory capped (256 MB) so very large files spill to disk instead of failing
- **Storage** (data folder):
  - `photos/<hash>-1600.jpg` and `photos/<hash>-3200.jpg`, public through `photo.php`
  - `originals/<hash>.<ext>`, private; included in the backup zip, which is stored uncompressed
- **Card fields:** `image` (1600) and `imageLarge` (3200); old cards without `imageLarge` keep working. The layout (tall/wide) is set by the server from the real dimensions.
- **Front page:** cards get `srcset="1600w, 3200w"` with `sizes`; the lightbox, the cover and "Sobre" use `imageLarge || image`.
- **Change photo:** "Trocar fotografia" in the card sheet. Title, caption, category, position and visibility stay. The toast "Fotografia trocada · Anular" restores the previous photo. The previous photo is kept in `trash/<id>.photo.json`.
- **Cover / Sobre:** "Usar como capa" and "Usar na secção Sobre" in the card sheet set `heroImage`/`aboutImage` (+ alt) from that card. Undo: "Anular" in the toast.
- **Upload UX:**
  - progress per photo, one at a time, retried on connection loss (existing queue)
  - the summary line "A enviar 2 de 5 · 38 MB" while uploading
  - a one-time tip "Para muitas fotos, usa Wi-Fi" when a batch is over 100 MB

## Calls Claude made
- 60 MB cap
- 1600/3200 sizes, q90 and 4:4:4
- originals included in the backup
- a GD fallback in case Imagick is disabled on the server

## Out of scope
- RAW files (CR3/NEF/ARW)
- Cropping or editing inside the dashboard
