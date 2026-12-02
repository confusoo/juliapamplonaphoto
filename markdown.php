<?php
// Markdown version of the home page, for agents (GET /index.md, or / with Accept: text/markdown).
require_once __DIR__ . '/admin/lib/site.php';

header('Content-Type: text/markdown; charset=utf-8');
header('Vary: Accept');
header('Cache-Control: no-cache, max-age=0');
header('X-LiteSpeed-Cache-Control: no-cache');
header('Link: <' . SITE_URL . '/>; rel="canonical", <' . SITE_URL . '/llms.txt>; rel="describedby"; type="text/plain"');
header('X-Robots-Tag: noindex'); // the HTML page is the one to index
try {
    echo site_markdown();
} catch (Throwable $e) {
    http_response_code(503);
    echo "# Júlia Pamplona — Fotografia\n\nTemporariamente indisponível. Veja " . SITE_URL . "/\n";
}
