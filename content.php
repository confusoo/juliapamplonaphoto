<?php
// Live gallery content for the public page (written by the Painel).
require_once __DIR__ . '/admin/lib/store.php';

function content_json(): string {
    $data = store_read();
    // Drafts stay in the Painel; the public page only needs published stories.
    $data['stories'] = array_values(array_map(fn($st) => array_diff_key($st, ['resolved' => 1, 'resolvedMore' => 1]), store_published_stories($data)));
    if (!$data['stories']) unset($data['stories']);
    return json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
}

if (!defined('PAINEL_NO_RUN')) {
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store, max-age=0');
    header('X-LiteSpeed-Cache-Control: no-cache'); // Hostinger's LiteSpeed page cache ignores plain no-cache
    try {
        echo content_json();
    } catch (Throwable $e) {
        http_response_code(503);
        echo '{"error":"unavailable"}';
    }
}
