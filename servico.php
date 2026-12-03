<?php
// One service page: /fotografia-restaurantes, /casamentos-e-casais, /retratos, /identidade-visual.
require_once __DIR__ . '/admin/lib/layout.php';
require_once __DIR__ . '/admin/lib/stats.php';

header('Content-Type: text/html; charset=utf-8');
header('Cache-Control: no-cache, max-age=0');
header('X-LiteSpeed-Cache-Control: no-cache');

$slug = (string)($_GET['s'] ?? '');
if (!isset(SITE_SERVICES[$slug])) {
    http_response_code(404);
    echo layout_page(['title' => 'Página não encontrada — Júlia Pamplona', 'noindex' => true, 'path' => '/',
        'body' => '<section class="doc-body section-pad"><h1>Página não encontrada.</h1><p><a class="text-link" href="/">Voltar ao início</a></p></section>']);
    exit;
}

$s = SITE_SERVICES[$slug];
stats_hit($s['path']);
$e = 'layout_e';
$url = services_url($slug);
$portfolio = site_portfolio();
$photos = array_slice(site_photos($portfolio, $s['category']), 0, 9);
$quote = '/pedir-orcamento?servico=' . rawurlencode($slug);

// ---- body ----
$body = '<section class="svc-hero section-pad"><p class="eyebrow"><span class="eyebrow-star jp-mark" aria-hidden="true"></span> ' . $e($s['kicker']) . '</p>'
    . '<h1>' . services_em($s['h1']) . '</h1>'
    . '<p class="svc-lead">' . $e($s['lead']) . '</p>'
    . '<div class="svc-actions"><a class="contact-button" href="' . $e($quote) . '">Pedir orçamento <span>↗</span></a>'
    . '<a class="text-link" href="' . $e(SITE_DM) . '">Ou envie mensagem no Instagram <span>↗</span></a></div></section>';

if ($photos) {
    $body .= '<section class="svc-gallery" data-count="' . min(count($photos), 3) . '" aria-label="Exemplos de trabalho">';
    foreach ($photos as $i => $p) {
        $body .= '<figure><img src="' . $e($p['image']) . '" alt="' . $e($p['description'] ?: $p['title']) . '"' . ($i > 2 ? ' loading="lazy"' : '') . ' decoding="async">'
            . '<figcaption>' . $e($p['title']) . ($p['caption'] ? ' <small>' . $e($p['caption']) . '</small>' : '') . '</figcaption></figure>';
    }
    $body .= '</section>';
}

$body .= '<section class="section-pad svc-block"><div class="section-kicker"><span>O QUE INCLUI</span><span>' . $e(mb_strtoupper($s['name'])) . '</span></div><div class="svc-includes">';
foreach ($s['includes'] as [$t, $d]) $body .= '<article><h2>' . $e($t) . '</h2><p>' . $e($d) . '</p></article>';
$body .= '</div></section>';

$offers = [];
if ($s['packages']) {
    $body .= '<section class="section-pad svc-block svc-packages-wrap" id="pacotes"><div class="section-kicker"><span>PACOTES</span><span>À MEDIDA DE CADA PROJETO</span></div><div class="svc-packages">';
    foreach ($s['packages'] as $pk) {
        $price = services_price($portfolio, $pk['id']);
        $body .= '<article class="svc-package"><h3>' . $e($pk['name']) . '</h3><p class="svc-for">' . $e($pk['for']) . '</p><ul>';
        foreach ($pk['items'] as $it) $body .= '<li>' . $e($it) . '</li>';
        $body .= '</ul><p class="svc-price">' . ($price ? 'A partir de <strong>' . $e(number_format($price, 0, ',', ' ')) . ' €</strong>' : 'Preço <strong>sob orçamento</strong>') . '</p>'
            . '<a class="text-link" href="' . $e($quote . '&pacote=' . rawurlencode($pk['id'])) . '">Pedir orçamento <span>↗</span></a></article>';
        $offer = ['@type' => 'Offer', 'name' => $pk['name'], 'description' => $pk['for'] . ' ' . implode('; ', $pk['items']) . '.', 'url' => $url . '#pacotes',
                  'seller' => ['@id' => SITE_URL . '/#business'], 'availability' => 'https://schema.org/InStock'];
        if ($price) $offer['priceSpecification'] = ['@type' => 'PriceSpecification', 'minPrice' => $price, 'priceCurrency' => 'EUR'];
        $offers[] = $offer;
    }
    $body .= '</div><p class="svc-note">Cada orçamento é feito à medida: conte o que precisa e recebe uma proposta clara, sem compromisso.</p></section>';
}

if (!empty($s['steps'])) {
    $body .= '<section class="process section-pad"><div class="section-kicker"><span>COMO FUNCIONA</span><span>SIMPLES, DO INÍCIO AO FIM</span></div><div class="steps">';
    foreach ($s['steps'] as $i => [$t, $d]) $body .= '<article class="step"><span>0' . ($i + 1) . '</span><div><h3>' . $e($t) . '</h3><p>' . $e($d) . '</p></div><i class="jp-mark" aria-hidden="true"></i></article>';
    $body .= '</div></section>';
}

$body .= layout_faq_html($s['faq']);

$others = '';
foreach (SITE_SERVICES as $k => $o) if ($k !== $slug) $others .= '<a href="' . $e($o['path']) . '"><strong>' . $e($o['name']) . '</strong><span>' . $e($o['short']) . '</span></a>';
$body .= '<section class="contact svc-cta"><div class="contact-inner"><p class="eyebrow"><span class="eyebrow-star jp-mark" aria-hidden="true"></span> PRÓXIMO PASSO</p>'
    . '<h2>Vamos falar sobre <em>o seu projeto.</em></h2><p class="contact-note">Conte o que precisa e recebe uma proposta à medida.</p>'
    . '<a class="contact-button" href="' . $e($quote) . '">Pedir orçamento <span>↗</span></a></div></section>'
    . '<section class="section-pad svc-others" aria-label="Outros serviços"><div class="section-kicker"><span>OUTROS SERVIÇOS</span><span>MARGEM SUL · LISBOA</span></div><div class="svc-others-list">' . $others . '</div></section>';

// ---- structured data ----
$ld = ['@context' => 'https://schema.org', '@graph' => [
    ['@type' => 'Service', '@id' => "$url#servico", 'name' => $s['name'], 'serviceType' => $s['name'], 'description' => $s['description'], 'url' => $url,
     'provider' => ['@id' => SITE_URL . '/#business'],
     'areaServed' => [['@type' => 'Place', 'name' => 'Margem Sul'], ['@type' => 'City', 'name' => 'Lisboa']],
     'availableChannel' => ['@type' => 'ServiceChannel', 'serviceUrl' => SITE_URL . $quote],
     ...($offers ? ['hasOfferCatalog' => ['@type' => 'OfferCatalog', 'name' => $s['name'], 'itemListElement' => $offers]] : []),
     ...($photos ? ['image' => array_column(array_slice($photos, 0, 4), 'image')] : [])],
    ['@type' => 'WebPage', '@id' => "$url#webpage", 'url' => $url, 'name' => $s['title'], 'description' => $s['description'], 'inLanguage' => 'pt-PT',
     'isPartOf' => ['@id' => SITE_URL . '/#website'], 'about' => ['@id' => "$url#servico"],
     ...($photos ? ['primaryImageOfPage' => ['@type' => 'ImageObject', 'url' => $photos[0]['image']]] : [])],
    layout_faq_ld("$url#perguntas", $s['faq']),
    layout_breadcrumb($s['name'], $url),
]];

echo layout_page([
    'title' => $s['title'], 'description' => $s['description'], 'path' => $s['path'],
    'image' => $photos[0]['image'] ?? null, 'ld' => $ld, 'body' => $body,
]);
