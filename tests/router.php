<?php
// Dev router for `php -S localhost:8000 tests/router.php`: mirrors the .htaccess rewrites and headers.
$path = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
$root = dirname(__DIR__);
$wantsMd = stripos($_SERVER['HTTP_ACCEPT'] ?? '', 'text/markdown') !== false;
if (($path === '/' || $path === '/index.html') && $wantsMd || $path === '/index.md') { require $root . '/markdown.php'; return true; }
if (preg_match('#^/(sobre|contacto)/?$#', $path, $m)) { $_GET['p'] = $m[1]; require $root . '/pagina.php'; return true; }
if (preg_match('#^/termos/?$#', $path)) { header('Content-Type: text/html; charset=utf-8'); readfile($root . '/termos.html'); return true; }
$svc = ['/fotografia-restaurantes' => 'restaurantes', '/casamentos-e-casais' => 'casais', '/retratos' => 'retratos', '/identidade-visual' => 'visual'];
if (isset($svc[rtrim($path, '/')])) { $_GET['s'] = $svc[rtrim($path, '/')]; require $root . '/servico.php'; return true; }
if (preg_match('#^/historias(?:/([a-z0-9-]{1,60}))?/?$#', $path, $m)) { if (!empty($m[1])) $_GET['s'] = $m[1]; require $root . '/historia.php'; return true; }
if (preg_match('#^/pedir-orcamento/?$#', $path)) { require $root . '/orcamento.php'; return true; }
if (preg_match('#^/mcp/?$#', $path)) { require $root . '/mcp.php'; return true; }
// English version (/en/…), as in .htaccess.
$en = ['/en/restaurant-photography-lisbon' => ['servico.php', ['s' => 'restaurantes']], '/en/wedding-photographer-lisbon' => ['servico.php', ['s' => 'casais']],
       '/en/portrait-photographer-lisbon' => ['servico.php', ['s' => 'retratos']], '/en/brand-photography-lisbon' => ['servico.php', ['s' => 'visual']],
       '/en/about' => ['pagina.php', ['p' => 'sobre']], '/en/contact' => ['pagina.php', ['p' => 'contacto']], '/en/quote' => ['orcamento.php', []], '/en' => ['index.php', []]];
if (isset($en[rtrim($path, '/')])) { [$file, $q] = $en[rtrim($path, '/')]; $_GET = $q + ['lang' => 'en'] + $_GET; require $root . '/' . $file; return true; }
if (preg_match('#^/proposta/([A-Za-z0-9_-]{16,40})/?$#', $path, $m)) { $_GET['t'] = $m[1]; require $root . '/proposta.php'; return true; }
if (preg_match('#^/galeria/([A-Za-z0-9_-]{16,40})/?$#', $path, $m)) { $_GET['t'] = $m[1]; require $root . '/galeria.php'; return true; }
if (preg_match('#^/admin/js/v[0-9a-f]{8}/([a-z0-9/_-]+\.js)$#', $path, $m) && is_file($root . '/admin/js/' . $m[1])) {
    header('Content-Type: text/javascript; charset=utf-8'); header('Cache-Control: no-cache'); readfile($root . '/admin/js/' . $m[1]); return true;
}
if (str_ends_with($path, '.webmanifest') && is_file($root . $path)) { header('Content-Type: application/manifest+json'); readfile($root . $path); return true; }
if ($path === '/cron.php' || preg_match('#^/(tests|docs|painel-data|admin/lib)(/|$)#', $path) || preg_match('#/\.(?!well-known)#', $path)
    || preg_match('#^/(?!index\.md$).*\.md$#', $path)) { http_response_code(404); return true; }
if ($path === '/sitemap.xml') { require $root . '/sitemap.php'; return true; }
if ($path === '/' || $path === '/index.php') { require $root . '/index.php'; return true; }
if (str_ends_with($path, '.txt')) { header('Content-Type: text/plain; charset=utf-8'); readfile($root . $path); return true; }
return false;
