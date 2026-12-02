<?php
// Dev router for `php -S localhost:8000 tests/router.php`: mirrors the .htaccess rewrites and headers.
$path = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
$root = dirname(__DIR__);
$wantsMd = stripos($_SERVER['HTTP_ACCEPT'] ?? '', 'text/markdown') !== false;
if (($path === '/' || $path === '/index.html') && $wantsMd || $path === '/index.md') { require $root . '/markdown.php'; return true; }
if (preg_match('#^/(sobre|contacto)/?$#', $path, $m)) { $_GET['p'] = $m[1]; require $root . '/pagina.php'; return true; }
if (preg_match('#^/termos/?$#', $path)) { header('Content-Type: text/html; charset=utf-8'); readfile($root . '/termos.html'); return true; }
if (preg_match('#^/mcp/?$#', $path)) { require $root . '/mcp.php'; return true; }
if ($path === '/' || $path === '/index.html') {
    header('Link: </index.md>; rel="alternate"; type="text/markdown", </llms.txt>; rel="describedby"; type="text/plain", </sitemap.xml>; rel="sitemap"; type="application/xml"');
    header('Vary: Accept');
    header('Content-Type: text/html; charset=utf-8');
    readfile($root . '/index.html');
    return true;
}
if (str_ends_with($path, '.txt')) { header('Content-Type: text/plain; charset=utf-8'); readfile($root . $path); return true; }
return false;
