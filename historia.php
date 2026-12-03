<?php
// /historias (index) and /historias/{slug} (one story): a session told in photographs.
require_once __DIR__ . '/admin/lib/layout.php';
require_once __DIR__ . '/admin/lib/stats.php';

header('Content-Type: text/html; charset=utf-8');
header('Cache-Control: no-cache, max-age=0');
header('X-LiteSpeed-Cache-Control: no-cache');

$e = 'layout_e';
$portfolio = site_portfolio();
$stories = store_published_stories($portfolio);
$slug = (string)($_GET['s'] ?? '');
$img = fn(array $proj) => site_abs((string)(($proj['imageLarge'] ?? '') ?: ($proj['image'] ?? '')));
$small = fn(array $proj) => site_abs((string)($proj['image'] ?? ''));
$label = fn(array $st) => SITE_SERVICES[$st['service']]['name'] ?? '';

// ---------- index ----------
if ($slug === '') {
    stats_hit('/historias');
    $filter = (string)($_GET['servico'] ?? '');
    $used = array_unique(array_column($stories, 'service'));
    $shown = array_values(array_filter($stories, fn($st) => $filter === '' || $st['service'] === $filter));
    $filters = '';
    if (count($used) > 1) {
        $filters = '<nav class="story-filters" aria-label="Filtrar histórias"><a href="/historias"' . ($filter === '' ? ' aria-current="true"' : '') . '>Todas</a>';
        foreach (SITE_SERVICES as $k => $svc) if (in_array($k, $used, true)) $filters .= '<a href="/historias?servico=' . $e($k) . '"' . ($filter === $k ? ' aria-current="true"' : '') . '>' . $e($svc['name']) . '</a>';
        $filters .= '</nav>';
    }
    $cards = '';
    foreach ($shown as $i => $st) {
        $cover = $st['resolved'][0];
        $cards .= '<a class="story-card" href="/historias/' . $e($st['slug']) . '" data-story="' . $e($st['slug']) . '">'
            . '<img src="' . $e($small($cover)) . '" alt="' . $e($cover['alt'] ?? $st['title']) . '"' . ($i > 2 ? ' loading="lazy"' : '') . ' decoding="async">'
            . '<span class="story-card-meta">' . $e($label($st)) . ($st['place'] ? ' / ' . $e($st['place']) : '') . '</span>'
            . '<strong>' . $e($st['title']) . '</strong><span class="story-card-count">' . count($st['resolved']) . ' fotografias</span></a>';
    }
    $body = '<section class="section-pad stories-head"><p class="eyebrow"><span class="eyebrow-star jp-mark" aria-hidden="true"></span> Margem Sul e Lisboa</p>'
        . '<h1>Histórias<em>.</em></h1><p class="svc-lead">Sessões contadas do princípio ao fim: casamentos, casais, retratos e projetos para restaurantes e marcas.</p>' . $filters . '</section>'
        . ($cards ? '<section class="stories-grid" aria-label="Histórias">' . $cards . '</section>'
                  : '<section class="doc-body section-pad"><p>As primeiras histórias estão a ser preparadas. Entretanto, veja o <a href="/#trabalho">portefólio</a>.</p></section>');
    $url = SITE_URL . '/historias';
    echo layout_page([
        'title' => 'Histórias — casamentos, sessões e projetos de Júlia Pamplona',
        'description' => 'Sessões fotográficas contadas do princípio ao fim por Júlia Pamplona: casamentos, casais, retratos e fotografia para restaurantes e marcas na Margem Sul e em Lisboa.',
        'path' => '/historias', 'noindex' => !$stories, 'body' => $body, 'current' => '/historias',
        'image' => $stories ? $img($stories[0]['resolved'][0]) : null,
        'ld' => ['@context' => 'https://schema.org', '@graph' => [
            ['@type' => 'CollectionPage', '@id' => "$url#webpage", 'url' => $url, 'name' => 'Histórias', 'inLanguage' => 'pt-PT', 'isPartOf' => ['@id' => SITE_URL . '/#website'],
             'mainEntity' => ['@type' => 'ItemList', 'itemListElement' => array_map(fn($st, $i) => ['@type' => 'ListItem', 'position' => $i + 1, 'url' => SITE_URL . '/historias/' . $st['slug'], 'name' => $st['title']], $stories, array_keys($stories))]],
            layout_breadcrumb('Histórias', $url),
        ]],
    ]);
    exit;
}

// ---------- one story ----------
$story = null;
foreach ($stories as $st) if ($st['slug'] === $slug) $story = $st;
if (!$story) {
    http_response_code(404);
    echo layout_page(['title' => 'História não encontrada — Júlia Pamplona', 'noindex' => true, 'path' => '/historias',
        'body' => '<section class="doc-body section-pad"><h1>Esta história não está disponível.</h1><p><a class="text-link" href="/historias">Ver todas as histórias <span>↗</span></a></p></section>']);
    exit;
}
stats_hit('/historias/' . $slug);

$photos = $story['resolved'];
$cover = array_shift($photos);
$svc = SITE_SERVICES[$story['service']];
$quote = '/pedir-orcamento?servico=' . rawurlencode($story['service']) . '&historia=' . rawurlencode($story['slug']);
$cta = $story['service'] === 'restaurantes' || $story['service'] === 'visual' ? 'Quero um projeto assim' : 'Quero uma sessão assim';
$url = SITE_URL . '/historias/' . $story['slug'];

$caption = fn(array $p) => ($p['title'] ?? '') && !in_array($p['title'], ['Nova fotografia', 'Fotografia'], true) && $p['title'] !== $story['title'] ? (string)$p['title'] : '';
// Every photo links to its large version: the viewer (story-viewer.js) opens it in place; without JavaScript the link still works.
$figure = fn(array $p, string $class = '') => '<figure' . ($class ? ' class="' . $class . '"' : '') . '><a class="story-zoom" href="' . $e($img($p)) . '" data-full>'
    . '<img src="' . $e($img($p)) . '" alt="' . $e(($p['alt'] ?? '') ?: $story['title']) . '" loading="lazy" decoding="async"></a>'
    . ($caption($p) ? '<figcaption>' . $e($caption($p)) . '</figcaption>' : '') . '</figure>';
$more = $story['resolvedMore'];
$moreHtml = '';
if ($more) {
    $moreHtml = '<section class="story-more section-pad-x" id="mais" aria-labelledby="mais-titulo"><div class="section-kicker"><span id="mais-titulo">MAIS FOTOGRAFIAS</span><span>' . count($more) . ' FOTOGRAFIAS</span></div>'
        . '<div class="story-more-grid" data-more-grid>';
    foreach ($more as $p) {
        $moreHtml .= '<a class="story-zoom" href="' . $e($img($p)) . '" data-full' . ($caption($p) ? ' data-caption="' . $e($caption($p)) . '"' : '') . '>'
            . '<img src="' . $e($small($p)) . '" alt="' . $e(($p['alt'] ?? '') ?: $story['title']) . '" loading="lazy" decoding="async"></a>';
    }
    $moreHtml .= '</div></section>';
}
// Rhythm: a wide frame, then a pair, then a detail — repeated.
$sequence = '';
for ($i = 0, $n = count($photos), $step = 0; $i < $n; $step++) {
    $beat = $step % 3;
    if ($beat === 1 && $i + 1 < $n) { $sequence .= '<div class="story-pair">' . $figure($photos[$i]) . $figure($photos[$i + 1]) . '</div>'; $i += 2; continue; }
    $sequence .= $figure($photos[$i], $beat === 0 ? 'story-wide' : 'story-detail');
    $i++;
}

$intro = '';
foreach (preg_split("/\n{2,}/", trim($story['intro'])) as $para) if (trim($para) !== '') $intro .= '<p>' . nl2br($e(trim($para))) . '</p>';

$body = '<article class="story">'
    . '<p class="story-back section-pad-x"><a href="/historias">← Voltar às histórias</a></p>'
    . '<figure class="story-cover"><a class="story-zoom" href="' . $e($img($cover)) . '" data-full><img src="' . $e($img($cover)) . '" alt="' . $e(($cover['alt'] ?? '') ?: $story['title']) . '" fetchpriority="high" decoding="async"></a></figure>'
    . '<header class="story-head section-pad-x"><p class="eyebrow">' . $e(mb_strtoupper($svc['name'])) . ($story['place'] ? ' / ' . $e(mb_strtoupper($story['place'])) : '') . '</p>'
    . '<h1>' . $e($story['title']) . '</h1>' . ($intro ? '<div class="story-intro">' . $intro . '</div>' : '')
    . '<div class="svc-actions"><a class="contact-button" href="' . $e($quote) . '">' . $e($cta) . ' <span>↗</span></a>'
    . ($more ? '<a class="text-link" href="#mais">Ver mais ' . count($more) . ' fotografias <span>↓</span></a>' : '') . '</div></header>'
    . ($sequence ? '<div class="story-sequence">' . $sequence . '</div>' : '')
    . $moreHtml
    . ($story['note'] ? '<blockquote class="story-note section-pad-x"><p>“' . $e($story['note']) . '”</p><cite>Júlia</cite></blockquote>' : '')
    . '</article>'
    . '<section class="contact svc-cta"><div class="contact-inner"><p class="eyebrow"><span class="eyebrow-star jp-mark" aria-hidden="true"></span> ' . $e($svc['name']) . '</p>'
    . '<h2>Gostou desta <em>história?</em></h2><p class="contact-note">Conte a sua ideia — o pedido já leva esta história como referência.</p>'
    . '<a class="contact-button" href="' . $e($quote) . '">' . $e($cta) . ' <span>↗</span></a>'
    . '<a class="contact-alt" href="' . $e($svc['path']) . '">Ver ' . $e(mb_strtolower($svc['name'])) . ' <span>↗</span></a></div></section>';

$description = mb_substr(trim(preg_replace('/\s+/', ' ', $story['intro'])) ?: ($svc['name'] . ($story['place'] ? ' em ' . $story['place'] : '') . ', fotografado por Júlia Pamplona.'), 0, 160);
$all = array_merge($story['resolved'], $story['resolvedMore']);
echo layout_page([
    'title' => $story['title'] . ' — ' . $svc['name'] . ($story['place'] ? ', ' . $story['place'] : '') . ' | Júlia Pamplona',
    'description' => $description, 'path' => '/historias/' . $story['slug'], 'current' => '/historias',
    'image' => $img($cover), 'body' => $body, 'scripts' => ['/story-viewer.js'],
    'ld' => ['@context' => 'https://schema.org', '@graph' => [
        ['@type' => 'ImageGallery', '@id' => "$url#historia", 'url' => $url, 'name' => $story['title'], 'description' => $description, 'inLanguage' => 'pt-PT',
         'isPartOf' => ['@id' => SITE_URL . '/#website'], 'author' => ['@id' => SITE_URL . '/#julia'], 'about' => ['@id' => SITE_URL . $svc['path'] . '#servico'],
         'dateModified' => $story['updated'] ?? null,
         ...($story['place'] ? ['contentLocation' => ['@type' => 'Place', 'name' => $story['place']]] : []),
         'numberOfItems' => count($all),
         'primaryImageOfPage' => ['@type' => 'ImageObject', 'url' => $img($cover)],
         'associatedMedia' => array_map(fn($p) => ['@type' => 'ImageObject', 'contentUrl' => $img($p), 'description' => ($p['alt'] ?? '') ?: $story['title'],
            'creator' => ['@id' => SITE_URL . '/#julia'], 'creditText' => 'Júlia Pamplona', 'copyrightNotice' => '© Júlia Pamplona', 'license' => SITE_URL . '/termos',
            'acquireLicensePage' => SITE_URL . '/pedir-orcamento'], $all)],
        ['@type' => 'BreadcrumbList', 'itemListElement' => [
            ['@type' => 'ListItem', 'position' => 1, 'name' => 'Início', 'item' => SITE_URL . '/'],
            ['@type' => 'ListItem', 'position' => 2, 'name' => 'Histórias', 'item' => SITE_URL . '/historias'],
            ['@type' => 'ListItem', 'position' => 3, 'name' => $story['title'], 'item' => $url],
        ]],
    ]],
]);
