<?php
// Serves a photo uploaded through the Painel. Names are random and never reused,
// so they can be cached forever by browsers and the CDN.
require_once __DIR__ . '/admin/lib/store.php';

function photo_path(string $name): ?string {
    if (!preg_match('/^[a-f0-9]{32}(-1600|-3200)?\.(jpg|webp)$/D', $name) || preg_match('/-\d+\.webp$/', $name)) return null;
    $path = store_dir() . '/photos/' . $name;
    return is_file($path) ? $path : null;
}

if (!defined('PAINEL_NO_RUN')) {
    $path = photo_path((string)($_GET['f'] ?? ''));
    if (!$path) {
        http_response_code(404);
        header('Cache-Control: no-store');
        exit;
    }
    header('Content-Type: ' . (str_ends_with($path, '.webp') ? 'image/webp' : 'image/jpeg'));
    header('Content-Length: ' . filesize($path));
    header('Cache-Control: public, max-age=31536000, immutable');
    header('X-Content-Type-Options: nosniff');
    readfile($path);
}
