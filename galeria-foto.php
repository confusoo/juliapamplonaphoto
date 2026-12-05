<?php
// One photo of a client gallery: g = gallery link token, p = photo id, s = t (grid) | w (viewer) | o (original).
// Checked on every request: the gallery is open (and unlocked), or the Painel is looking.
require_once __DIR__ . '/admin/lib/galleries.php';
require_once __DIR__ . '/admin/lib/auth.php';

header('X-Robots-Tag: noindex, nofollow');
header('X-Content-Type-Options: nosniff');

function gallery_photo_fail(int $code): void {
    http_response_code($code);
    header('Cache-Control: no-store');
    exit;
}

$size = in_array($_GET['s'] ?? 't', ['t', 'w', 'o'], true) ? (string)($_GET['s'] ?? 't') : 't';
try {
    $g = gallery_row_by_token((string)($_GET['g'] ?? ''));
    if (!$g) gallery_photo_fail(404);
    $admin = isset($_COOKIE['painel']) ? auth_peek_user() : null;
    if (!$admin && (!gallery_is_open($g) || !gallery_has_access($g))) gallery_photo_fail(403);
    if (!$admin && $size === 'o' && !$g['allow_download']) gallery_photo_fail(403);
    $photo = db_one('SELECT * FROM gallery_photos WHERE id = ? AND gallery_id = ?', [(int)($_GET['p'] ?? 0), $g['id']]);
} catch (Throwable $e) {
    error_log('galeria-foto: ' . $e->getMessage());
    gallery_photo_fail(503);
}
if (!$photo) gallery_photo_fail(404);
$file = gallery_file($photo, $size);
if (!is_file($file)) gallery_photo_fail(404);

$etag = '"' . $photo['file_key'] . '-' . $size . '"';
header('ETag: ' . $etag);
header('Cache-Control: private, max-age=86400');
if (trim((string)($_SERVER['HTTP_IF_NONE_MATCH'] ?? '')) === $etag && empty($_GET['dl'])) {
    http_response_code(304);
    exit;
}
$types = ['jpg' => 'image/jpeg', 'png' => 'image/png', 'webp' => 'image/webp', 'heic' => 'image/heic', 'tif' => 'image/tiff', 'gif' => 'image/gif'];
header('Content-Type: ' . ($size === 'o' ? ($types[$photo['ext']] ?? 'application/octet-stream') : 'image/jpeg'));
header('Content-Length: ' . filesize($file));
if (!empty($_GET['dl'])) {
    $name = (string)$photo['original_name'];
    $ascii = preg_replace('/[^A-Za-z0-9._-]+/', '_', $name) ?: ('foto.' . $photo['ext']);
    header('Content-Disposition: attachment; filename="' . $ascii . '"; filename*=UTF-8\'\'' . rawurlencode($name));
    if (!$admin) gallery_count_download($g, 'foto');
}
readfile($file);
