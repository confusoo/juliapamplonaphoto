<?php
// Home page. Served from the server with the Painel's texts, the gallery and the
// structured data already in the HTML, so search engines and AI answers see the
// real content without running JavaScript. index.html is the template (and fallback).
require_once __DIR__ . '/admin/lib/site.php';
require_once __DIR__ . '/admin/lib/stats.php';
$en = ($_GET['lang'] ?? '') === 'en';   // /en/: the same page in English
site_lang($en ? 'en' : 'pt');
stats_hit($en ? '/en/' : '/');

header('Content-Type: text/html; charset=utf-8');
header('Cache-Control: no-cache, must-revalidate');
header('X-LiteSpeed-Cache-Control: no-cache');   // Painel edits must show at once
header('Vary: Accept');
header('Link: ' . ($en ? '' : '</index.md>; rel="alternate"; type="text/markdown", ') . '</llms.txt>; rel="describedby"; type="text/plain", </sitemap.xml>; rel="sitemap"; type="application/xml"');
try {
    echo site_home_html();
} catch (Throwable $e) {
    error_log('index.php: ' . $e->getMessage());
    readfile(__DIR__ . '/index.html');
}
