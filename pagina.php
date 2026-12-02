<?php
// /sobre and /contacto: standalone pages made from the home page's own sections,
// so they always carry the texts edited in the Painel.
require_once __DIR__ . '/admin/lib/site.php';

const SITE_PAGES = [
    'sobre' => [
        'title' => 'Sobre a Júlia — Júlia Pamplona Fotografia',
        'description' => 'Quem é a Júlia Pamplona, fotógrafa de casais, retratos, alimentos e identidade visual na Margem Sul e em Lisboa, e como trabalha.',
        'sections' => ['sobre', 'processo'],
        'type' => 'AboutPage',
        'crumb' => 'Sobre',
    ],
    'contacto' => [
        'title' => 'Contacto — Júlia Pamplona Fotografia',
        'description' => 'Como falar com a Júlia Pamplona para marcar uma sessão fotográfica na Margem Sul ou em Lisboa.',
        'sections' => ['contacto'],
        'type' => 'ContactPage',
        'crumb' => 'Contacto',
    ],
];

$slug = (string)($_GET['p'] ?? '');
if (!isset(SITE_PAGES[$slug])) { http_response_code(404); $slug = ''; }

function page_section_html(DOMDocument $doc, string $id): string {
    $xp = new DOMXPath($doc);
    $node = $id === 'processo'
        ? $xp->query("//section[contains(concat(' ',@class,' '),' process ')]")->item(0)
        : $xp->query("//*[@id='$id']")->item(0);
    if (!$node) return '';
    foreach ($xp->query('.//*[@class]', $node) as $el) {                  // static page: no reveal animations
        $el->setAttribute('class', trim(preg_replace('/\breveal\b/', '', $el->getAttribute('class'))));
    }
    foreach ($xp->query('.//img', $node) as $img) {
        $src = $img->getAttribute('src');
        if ($src !== '' && !preg_match('#^(https?:|/)#', $src)) $img->setAttribute('src', '/' . $src);
        $img->removeAttribute('loading');
    }
    foreach ($xp->query('.//a[@href]', $node) as $a) {
        $href = $a->getAttribute('href');
        if ($href === '#contacto') $a->setAttribute('href', '/contacto');
        elseif ($href === '#sobre') $a->setAttribute('href', '/sobre');
        elseif (str_starts_with($href, '#')) $a->setAttribute('href', '/' . $href);
    }
    if ($node instanceof DOMElement) $node->removeAttribute('id');
    return $doc->saveHTML($node);
}

header('Content-Type: text/html; charset=utf-8');
header('Cache-Control: no-cache, max-age=0');
header('X-LiteSpeed-Cache-Control: no-cache');

$page = SITE_PAGES[$slug] ?? ['title' => 'Página não encontrada — Júlia Pamplona', 'description' => '', 'sections' => [], 'type' => 'WebPage', 'crumb' => ''];
$url = SITE_URL . '/' . $slug;
try {
    $doc = site_dom();
    $body = implode("\n", array_map(fn($id) => page_section_html($doc, $id), $page['sections']));
    if ($slug === 'contacto' && $body !== '') {
        $info = site_info($doc);
        $e = fn($v) => htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8');
        $body .= '<section class="doc-body section-pad"><h2>Contactos</h2><dl class="doc-facts">'
            . '<dt>Instagram (mensagens diretas)</dt><dd><a href="' . $e($info['contact']['instagram']) . '" rel="me">@juliapamplona.photo</a></dd>'
            . '<dt>Portefólio no Behance</dt><dd><a href="' . $e(SITE_BEHANCE) . '" rel="me">behance.net/jliamoraes2</a></dd>'
            . '<dt>Onde fotografa</dt><dd>Margem Sul e Lisboa, Portugal</dd>'
            . '<dt>Línguas</dt><dd>Português</dd>'
            . '</dl></section>';
    }
} catch (Throwable $e) {
    error_log('pagina: ' . $e->getMessage());
    $body = '';
}
if ($slug && $body === '') { http_response_code(503); }

$ld = [
    '@context' => 'https://schema.org',
    '@graph' => [
        ['@type' => $page['type'], '@id' => "$url#webpage", 'url' => $url, 'name' => $page['title'], 'description' => $page['description'],
         'inLanguage' => 'pt-PT', 'isPartOf' => ['@id' => SITE_URL . '/#website'], 'about' => ['@id' => SITE_URL . '/#business']],
        ['@type' => 'BreadcrumbList', 'itemListElement' => [
            ['@type' => 'ListItem', 'position' => 1, 'name' => 'Início', 'item' => SITE_URL . '/'],
            ['@type' => 'ListItem', 'position' => 2, 'name' => $page['crumb'], 'item' => $url],
        ]],
    ],
];
$h = fn($s) => htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8');
?><!doctype html>
<html lang="pt-PT">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <meta name="theme-color" content="#101c1b">
  <title><?= $h($page['title']) ?></title>
<?php if ($slug): ?>
  <meta name="description" content="<?= $h($page['description']) ?>">
  <link rel="canonical" href="<?= $h($url) ?>">
  <meta property="og:title" content="<?= $h($page['title']) ?>">
  <meta property="og:description" content="<?= $h($page['description']) ?>">
  <meta property="og:url" content="<?= $h($url) ?>">
  <meta property="og:type" content="website">
  <script type="application/ld+json"><?= json_encode($ld, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG) ?></script>
<?php else: ?>
  <meta name="robots" content="noindex">
<?php endif; ?>
  <link rel="icon" type="image/svg+xml" href="/assets/favicon.svg">
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;600;700&family=Playfair+Display:ital,wght@0,500;0,600;1,500;1,600&display=swap" rel="stylesheet">
  <link rel="stylesheet" href="/styles.css?v=<?= substr(md5((string)@filemtime(__DIR__ . '/styles.css')), 0, 8) ?>">
</head>
<body class="doc">
  <header class="doc-top">
    <a class="wordmark" href="/" aria-label="Júlia Pamplona, início">j<span>/</span>p<span class="wordmark-dot">.</span></a>
    <nav aria-label="Páginas"><a href="/">Início</a><a href="/sobre"<?= $slug === 'sobre' ? ' aria-current="page"' : '' ?>>Sobre</a><a href="/contacto"<?= $slug === 'contacto' ? ' aria-current="page"' : '' ?>>Contacto</a></nav>
  </header>
  <main>
<?php if ($body !== ''): ?>
<?= $body ?>
<?php else: ?>
    <section class="doc-body section-pad"><h1>Página não encontrada.</h1><p><a class="text-link" href="/">Voltar ao início</a></p></section>
<?php endif; ?>
  </main>
  <footer class="footer"><a class="wordmark" href="/">j<span>/</span>p<span class="wordmark-dot">.</span></a><span>Fotografia para sentir, hoje e daqui a muito tempo.</span><div><a href="<?= $h(SITE_INSTAGRAM) ?>" target="_blank" rel="noreferrer">Instagram ↗</a><a href="<?= $h(SITE_BEHANCE) ?>" target="_blank" rel="noreferrer">Behance ↗</a></div><nav class="footer-links" aria-label="Informação"><a href="/sobre">Sobre</a><a href="/contacto">Contacto</a><a href="/termos">Termos e privacidade</a></nav><small>© 2026 Júlia Pamplona</small></footer>
</body>
</html>
