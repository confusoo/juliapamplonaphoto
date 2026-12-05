<?php
// Client galleries: a private page per session (/galeria/{token}) where the client sees
// the edited photos, marks favourites, sends the selection and downloads the files.
// Photos live in the private data folder (galleries/<id>/) and are only served to
// someone with the link (and the password, when there is one) or to the Painel.
require_once __DIR__ . '/db.php';
require_once __DIR__ . '/upload.php';
require_once __DIR__ . '/leads.php';

const GALLERY_STATUSES = ['rascunho' => 'Rascunho', 'publicada' => 'Publicada', 'arquivada' => 'Arquivada'];
const GALLERY_WEB = 2048;        // long edge shown in the gallery
const GALLERY_THUMB = 720;       // grid
const GALLERY_MAX_PHOTOS = 800;
const GALLERY_UNLOCK_TRIES = 10; // wrong passwords per 15 minutes

function gallery_dir(int $id, string $sub = ''): string {
    $dir = store_dir() . "/galleries/$id" . ($sub !== '' ? "/$sub" : '');
    if (!is_dir($dir)) mkdir($dir, 0750, true);
    return $dir;
}

function gallery_url(string $token): string { return SITE_URL . '/galeria/' . $token; }

/** Where a photo's file is: t (grid), w (viewer) or o (original, as delivered). */
function gallery_file(array $photo, string $size): string {
    $gid = (int)$photo['gallery_id'];
    return match ($size) {
        't' => store_dir() . "/galleries/$gid/t/{$photo['file_key']}.jpg",
        'w' => store_dir() . "/galleries/$gid/w/{$photo['file_key']}.jpg",
        default => store_dir() . "/galleries/$gid/o/{$photo['file_key']}.{$photo['ext']}",
    };
}

/** URL of a photo of a gallery (the public endpoint checks access on every request). */
function gallery_photo_url(string $token, int $photoId, string $size = 't'): string {
    return '/galeria-foto.php?g=' . rawurlencode($token) . '&p=' . $photoId . '&s=' . $size;
}

function gallery_expired(array $r): bool {
    return !empty($r['expires_on']) && substr((string)$r['expires_on'], 0, 10) < gmdate('Y-m-d');
}

function galleries_format(array $r, array $extra = []): array {
    return [
        'id' => (int)$r['id'], 'token' => $r['token'], 'url' => gallery_url($r['token']),
        'created' => db_iso($r['created_at']), 'updated' => db_iso($r['updated_at']), 'createdBy' => $r['created_by'],
        'title' => $r['title'], 'clientId' => $r['client_id'] !== null ? (int)$r['client_id'] : null, 'leadId' => $r['lead_id'],
        'clientName' => $r['client_name'], 'message' => (string)$r['message'], 'hasPassword' => !empty($r['password_hash']),
        'expiresOn' => $r['expires_on'] ? substr((string)$r['expires_on'], 0, 10) : null, 'expired' => gallery_expired($r),
        'allowDownload' => (bool)$r['allow_download'], 'allowFavorites' => (bool)$r['allow_favorites'],
        'coverId' => $r['cover_id'] !== null ? (int)$r['cover_id'] : null, 'status' => $r['status'],
        'views' => (int)$r['views'], 'downloads' => (int)$r['downloads'], 'lastViewed' => db_iso($r['last_viewed_at']),
        'selectionSent' => db_iso($r['selection_sent_at']), 'selectionNote' => (string)$r['selection_note'],
    ] + $extra;
}

function galleries_list(): array {
    $counts = [];
    foreach (db_all('SELECT gallery_id, COUNT(*) AS n, SUM(favorite) AS f, SUM(bytes) AS b FROM gallery_photos GROUP BY gallery_id') as $c) $counts[(int)$c['gallery_id']] = $c;
    // Without a chosen cover, the gallery's first photo (in the client's order) stands in.
    $first = [];
    foreach (db_all('SELECT p.gallery_id, MIN(p.id) AS id FROM gallery_photos p JOIN (SELECT gallery_id, MIN(sort) AS s FROM gallery_photos GROUP BY gallery_id) m ON m.gallery_id = p.gallery_id AND m.s = p.sort GROUP BY p.gallery_id') as $f) $first[(int)$f['gallery_id']] = (int)$f['id'];
    return array_map(function ($r) use ($counts, $first) {
        $c = $counts[(int)$r['id']] ?? null;
        $cover = $r['cover_id'] ?: ($first[(int)$r['id']] ?? null);
        return galleries_format($r, [
            'photos' => (int)($c['n'] ?? 0), 'favorites' => (int)($c['f'] ?? 0), 'sizeMb' => round((float)($c['b'] ?? 0) / 1048576, 1),
            'cover' => $cover ? gallery_photo_url($r['token'], (int)$cover, 't') : null,
        ]);
    }, db_all('SELECT * FROM galleries ORDER BY updated_at DESC LIMIT 500'));
}

function gallery_photo_format(array $p, string $token): array {
    return [
        'id' => (int)$p['id'], 'name' => $p['original_name'], 'width' => (int)$p['width'], 'height' => (int)$p['height'],
        'bytes' => (int)$p['bytes'], 'favorite' => (bool)$p['favorite'], 'favoritedAt' => db_iso($p['favorited_at']),
        'thumb' => gallery_photo_url($token, (int)$p['id'], 't'), 'web' => gallery_photo_url($token, (int)$p['id'], 'w'),
    ];
}

function galleries_get(int $id): ?array {
    $r = db_one('SELECT * FROM galleries WHERE id = ?', [$id]);
    if (!$r) return null;
    $photos = array_map(fn($p) => gallery_photo_format($p, $r['token']), db_all('SELECT * FROM gallery_photos WHERE gallery_id = ? ORDER BY sort, id', [$id]));
    $cover = $r['cover_id'] ?: ($photos[0]['id'] ?? null);
    return galleries_format($r, [
        'photos' => $photos, 'favorites' => count(array_filter($photos, fn($p) => $p['favorite'])),
        'sizeMb' => round(array_sum(array_column($photos, 'bytes')) / 1048576, 1),
        'cover' => $cover ? gallery_photo_url($r['token'], (int)$cover, 't') : null,
    ]);
}

/** Create (no id) or update. Returns [status, gallery|error]. */
function galleries_save(array $in, string $user): array {
    $id = (int)($in['id'] ?? 0);
    $row = [];
    foreach (['title' => 160, 'clientName' => 160] as $k => $max) {
        if (array_key_exists($k, $in) || !$id) $row[$k === 'title' ? 'title' : 'client_name'] = leads_clean((string)($in[$k] ?? ''), $max);
    }
    if (array_key_exists('message', $in) || !$id) $row['message'] = leads_clean((string)($in['message'] ?? ''), 3000, true);
    if (array_key_exists('expiresOn', $in)) {
        $d = (string)$in['expiresOn'];
        if ($d !== '' && !preg_match('/^\d{4}-\d{2}-\d{2}$/', $d)) return [422, 'Data inválida.'];
        $row['expires_on'] = $d ?: null;
    }
    foreach (['allowDownload' => 'allow_download', 'allowFavorites' => 'allow_favorites'] as $k => $col) {
        if (array_key_exists($k, $in)) $row[$col] = $in[$k] ? 1 : 0;
    }
    if (array_key_exists('status', $in)) {
        if (!isset(GALLERY_STATUSES[$in['status']])) return [422, 'Estado inválido.'];
        $row['status'] = $in['status'];
    }
    if (array_key_exists('clientId', $in)) $row['client_id'] = !empty($in['clientId']) && db_val('SELECT 1 FROM clients WHERE id = ?', [(int)$in['clientId']]) ? (int)$in['clientId'] : null;
    if (array_key_exists('leadId', $in)) $row['lead_id'] = preg_match('/^[a-z0-9]{1,32}$/', (string)$in['leadId']) ? (string)$in['leadId'] : null;
    if (array_key_exists('password', $in)) {
        $pw = (string)$in['password'];
        if ($pw === '') $row['password_hash'] = null;
        elseif (mb_strlen($pw) < 4) return [422, 'A palavra-passe da galeria precisa de pelo menos 4 caracteres.'];
        else $row['password_hash'] = password_hash($pw, PASSWORD_DEFAULT);
    }
    if (isset($row['title']) && mb_strlen($row['title']) < 2) return [422, 'Dá um nome à galeria.'];
    if ($id) {
        $cur = db_one('SELECT status, title FROM galleries WHERE id = ?', [$id]);
        if (!$cur) return [404, 'Esta galeria já não existe.'];
        db_update('galleries', $row + ['updated_at' => db_now()], 'id = ?', [$id]);
        if (($row['status'] ?? '') === 'publicada' && $cur['status'] !== 'publicada') {
            activity_log($user, 'galeria_publicada', 'Galeria publicada: ' . ($row['title'] ?? $cur['title']), 'galeria', (string)$id);
            $lead = db_val('SELECT lead_id FROM galleries WHERE id = ?', [$id]);
            if ($lead) leads_event((string)$lead, 'galeria', 'Galeria entregue: ' . ($row['title'] ?? $cur['title']), $user, ['galleryId' => $id]);
        }
    } else {
        $id = (int)db_insert('galleries', $row + ['token' => db_token(16), 'created_at' => db_now(), 'updated_at' => db_now(), 'created_by' => $user, 'status' => $row['status'] ?? 'rascunho']);
        activity_log($user, 'galeria_criada', 'Nova galeria: ' . $row['title'], 'galeria', (string)$id);
    }
    return [200, galleries_get($id)];
}

function galleries_delete(int $id, string $user): bool {
    $t = db_val('SELECT title FROM galleries WHERE id = ?', [$id]);
    if ($t === null) return false;
    db_tx(function () use ($id) {
        db_q('DELETE FROM gallery_photos WHERE gallery_id = ?', [$id]);
        db_q('DELETE FROM galleries WHERE id = ?', [$id]);
    });
    gallery_rmdir(store_dir() . "/galleries/$id");
    activity_log($user, 'galeria_apagada', 'Galeria apagada: ' . $t, 'galeria', (string)$id);
    return true;
}

function gallery_rmdir(string $dir): void {
    if (!is_dir($dir)) return;
    foreach (scandir($dir) ?: [] as $f) {
        if ($f === '.' || $f === '..') continue;
        is_dir("$dir/$f") ? gallery_rmdir("$dir/$f") : @unlink("$dir/$f");
    }
    @rmdir($dir);
}

/** One delivered photo: the file is kept as sent (for downloads); grid and viewer sizes are made from it. */
function gallery_add_photo(int $gid, array $file, string $name = ''): array {
    $g = db_one('SELECT id, token FROM galleries WHERE id = ?', [$gid]);
    if (!$g) throw new UploadError('Esta galeria já não existe.', 404);
    if ((int)db_val('SELECT COUNT(*) FROM gallery_photos WHERE gallery_id = ?', [$gid]) >= GALLERY_MAX_PHOTOS) throw new UploadError('Esta galeria já tem o máximo de ' . GALLERY_MAX_PHOTOS . ' fotografias.', 422);
    $error = $file['error'] ?? UPLOAD_ERR_NO_FILE;
    if (in_array($error, [UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE], true)) throw new UploadError('Fotografia demasiado grande (máximo 60 MB).', 413);
    if ($error !== UPLOAD_ERR_OK || empty($file['tmp_name']) || !is_file($file['tmp_name'])) throw new UploadError('Não chegou nenhuma fotografia.', 422);
    if (filesize($file['tmp_name']) > UPLOAD_MAX_BYTES) throw new UploadError('Fotografia demasiado grande (máximo 60 MB).', 413);
    $ext = upload_detect_ext($file['tmp_name']);
    if (!$ext) throw new UploadError('Formato não suportado.', 422);

    $key = bin2hex(random_bytes(12));
    $orig = gallery_dir($gid, 'o') . "/$key.$ext";
    $moved = getenv('PAINEL_TEST') ? copy($file['tmp_name'], $orig) : move_uploaded_file($file['tmp_name'], $orig);
    if (!$moved) throw new UploadError('Não foi possível guardar a fotografia.', 500);
    @chmod($orig, 0640);
    $web = gallery_dir($gid, 'w') . "/$key.jpg";
    $thumb = gallery_dir($gid, 't') . "/$key.jpg";
    try {
        $dims = images_make($orig, [GALLERY_WEB => $web, GALLERY_THUMB => $thumb], 86);
    } catch (Throwable $e) {
        @unlink($orig); @unlink($web); @unlink($thumb);
        throw $e;
    }
    $name = leads_clean($name !== '' ? $name : (string)($file['name'] ?? ''), 190) ?: "$key.$ext";
    $id = (int)db_insert('gallery_photos', [
        'gallery_id' => $gid, 'created_at' => db_now(), 'file_key' => $key, 'ext' => $ext, 'original_name' => $name,
        'width' => $dims['width'], 'height' => $dims['height'], 'bytes' => (int)filesize($orig),
        'sort' => (int)db_val('SELECT COALESCE(MAX(sort), 0) FROM gallery_photos WHERE gallery_id = ?', [$gid]) + 1,
    ]);
    db_update('galleries', ['updated_at' => db_now()], 'id = ?', [$gid]);
    gallery_zip_clear($gid);
    return gallery_photo_format(db_one('SELECT * FROM gallery_photos WHERE id = ?', [$id]), $g['token']);
}

function gallery_photo_delete(int $gid, int $pid): bool {
    $p = db_one('SELECT * FROM gallery_photos WHERE id = ? AND gallery_id = ?', [$pid, $gid]);
    if (!$p) return false;
    foreach (['t', 'w', 'o'] as $s) @unlink(gallery_file($p, $s));
    db_q('DELETE FROM gallery_photos WHERE id = ?', [$pid]);
    db_q('UPDATE galleries SET cover_id = NULL, updated_at = ? WHERE id = ? AND cover_id = ?', [db_now(), $gid, $pid]);
    gallery_zip_clear($gid);
    return true;
}

/** $ids in the new order (photos not listed keep their place after them). */
function gallery_reorder(int $gid, array $ids): void {
    db_tx(function () use ($gid, $ids) {
        $i = 0;
        foreach ($ids as $pid) db_q('UPDATE gallery_photos SET sort = ? WHERE id = ? AND gallery_id = ?', [++$i, (int)$pid, $gid]);
        db_update('galleries', ['updated_at' => db_now()], 'id = ?', [$gid]);
    });
}

function gallery_set_cover(int $gid, int $pid): bool {
    if (!db_val('SELECT 1 FROM gallery_photos WHERE id = ? AND gallery_id = ?', [$pid, $gid])) return false;
    db_update('galleries', ['cover_id' => $pid, 'updated_at' => db_now()], 'id = ?', [$gid]);
    return true;
}

// ---------- public side ----------
function gallery_row_by_token(string $token): ?array {
    if (!preg_match('/^[A-Za-z0-9_-]{16,40}$/', $token)) return null;
    return db_one('SELECT * FROM galleries WHERE token = ?', [$token]);
}

/** Published and not expired. */
function gallery_is_open(array $g): bool { return $g['status'] === 'publicada' && !gallery_expired($g); }

function gallery_cookie_name(array $g): string { return 'galeria_' . (int)$g['id']; }

/** Changes when the password changes, so an old unlock stops working. */
function gallery_cookie_value(array $g): string { return hash_hmac('sha256', $g['id'] . '|' . (string)$g['password_hash'], db_secret()); }

function gallery_has_access(array $g): bool {
    if (empty($g['password_hash'])) return true;
    return hash_equals(gallery_cookie_value($g), (string)($_COOKIE[gallery_cookie_name($g)] ?? ''));
}

/** Check the password (rate limited per address); remembers the unlock for 30 days in this browser. */
function gallery_unlock(array $g, string $password, string $ip): ?string {
    if (!db_rate_ok('galeria', $ip . '|' . $g['id'], GALLERY_UNLOCK_TRIES, 900)) return 'Demasiadas tentativas. Tente de novo daqui a 15 minutos.';
    if (!password_verify($password, (string)$g['password_hash'])) return 'Palavra-passe incorreta.';
    if (!headers_sent()) {
        setcookie(gallery_cookie_name($g), gallery_cookie_value($g), [
            'expires' => time() + 30 * 86400, 'path' => '/', 'httponly' => true, 'samesite' => 'Lax',
            'secure' => !empty($_SERVER['HTTPS']) || ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https',
        ]);
    }
    $_COOKIE[gallery_cookie_name($g)] = gallery_cookie_value($g);
    return null;
}

/** A visit by the client (once per browser session), not by the Painel. */
function gallery_count_view(array $g): void {
    $c = 'galeria_vista_' . (int)$g['id'];
    if (isset($_COOKIE[$c])) return;
    if (!headers_sent()) setcookie($c, '1', ['path' => '/', 'httponly' => true, 'samesite' => 'Lax']);
    db_update('galleries', ['views' => (int)$g['views'] + 1, 'last_viewed_at' => db_now()], 'id = ?', [$g['id']]);
    if (!$g['last_viewed_at']) activity_log('cliente', 'galeria_vista', ($g['client_name'] ?: 'O cliente') . ' abriu a galeria «' . $g['title'] . '»', 'galeria', (string)$g['id']);
}

function gallery_toggle_favorite(array $g, int $pid, bool $on): bool {
    if (!$g['allow_favorites']) return false;
    return db_q('UPDATE gallery_photos SET favorite = ?, favorited_at = ? WHERE id = ? AND gallery_id = ?', [$on ? 1 : 0, $on ? db_now() : null, $pid, $g['id']])->rowCount() > 0
        || (bool)db_val('SELECT 1 FROM gallery_photos WHERE id = ? AND gallery_id = ?', [$pid, $g['id']]);
}

/** The client finished choosing: Júlia gets an email with the file names (ready for Lightroom). */
function gallery_send_selection(array $g, string $note): int {
    $names = array_column(db_all('SELECT original_name FROM gallery_photos WHERE gallery_id = ? AND favorite = 1 ORDER BY sort, id', [$g['id']]), 'original_name');
    $note = leads_clean($note, 2000, true);
    db_update('galleries', ['selection_sent_at' => db_now(), 'selection_note' => $note], 'id = ?', [$g['id']]);
    $who = $g['client_name'] ?: 'O cliente';
    activity_log('cliente', 'galeria_selecao', "$who escolheu " . count($names) . ' fotografias em «' . $g['title'] . '»', 'galeria', (string)$g['id']);
    if ($g['lead_id']) leads_event((string)$g['lead_id'], 'galeria', 'Seleção enviada: ' . count($names) . ' fotografias', 'cliente', ['galleryId' => (int)$g['id']]);
    $to = (string)(leads_settings()['leadsEmail'] ?? '');
    if ($to !== '') {
        $stems = array_map(fn($n) => pathinfo($n, PATHINFO_FILENAME), $names);
        leads_mail($to, 'Seleção de fotografias — ' . $g['title'],
            "$who escolheu " . count($names) . " fotografias na galeria «{$g['title']}».\n\n" . ($note ? "Mensagem:\n$note\n\n" : '')
            . "Ficheiros (para procurar no Lightroom):\n" . implode(', ', $stems) . "\n\nVer no painel: " . SITE_URL . '/admin/#/galerias/' . $g['id'] . "\n");
    }
    return count($names);
}

function gallery_count_download(array $g, string $what): void {
    db_update('galleries', ['downloads' => (int)$g['downloads'] + 1], 'id = ?', [$g['id']]);
    if ($what === 'zip') activity_log('cliente', 'galeria_download', ($g['client_name'] ?: 'O cliente') . ' descarregou a galeria «' . $g['title'] . '»', 'galeria', (string)$g['id']);
}

function gallery_zip_clear(int $gid): void {
    foreach (glob(store_dir() . "/galleries/$gid/*.zip") ?: [] as $z) @unlink($z);
}

/** All originals in one ZIP (stored, not recompressed: photos are already compressed). Cached until the photos change. */
function gallery_zip(array $g): ?string {
    $photos = db_all('SELECT * FROM gallery_photos WHERE gallery_id = ? ORDER BY sort, id', [$g['id']]);
    if (!$photos) return null;
    $sig = substr(md5(implode(',', array_map(fn($p) => $p['id'] . ':' . $p['original_name'], $photos))), 0, 12);
    $path = gallery_dir((int)$g['id']) . "/todas-$sig.zip";
    if (is_file($path)) return $path;
    gallery_zip_clear((int)$g['id']);
    @set_time_limit(0);
    $tmp = "$path.tmp-" . bin2hex(random_bytes(3));
    $zip = new ZipArchive();
    if ($zip->open($tmp, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) return null;
    $used = [];
    foreach ($photos as $p) {
        $file = gallery_file($p, 'o');
        if (!is_file($file)) continue;
        $name = preg_replace('/[^\w .()-]+/u', '_', $p['original_name']) ?: basename($file);
        $base = $name;
        for ($i = 2; isset($used[strtolower($name)]); $i++) $name = pathinfo($base, PATHINFO_FILENAME) . "-$i." . pathinfo($base, PATHINFO_EXTENSION);
        $used[strtolower($name)] = true;
        $zip->addFile($file, $name);
        $zip->setCompressionName($name, ZipArchive::CM_STORE);
    }
    $zip->close();
    rename($tmp, $path);
    return $path;
}
