<?php
// One service page: /fotografia-restaurantes, /casamentos-e-casais, /retratos, /identidade-visual.
// Texts come from admin/lib/services.php, with the edits made in the Painel (Site → Serviços) on top.
require_once __DIR__ . '/admin/lib/layout.php';
require_once __DIR__ . '/admin/lib/stats.php';
site_lang((string)($_GET['lang'] ?? 'pt'));   // /en/… pages

header('Content-Type: text/html; charset=utf-8');
header('Cache-Control: no-cache, max-age=0');
header('X-LiteSpeed-Cache-Control: no-cache');

$slug = (string)($_GET['s'] ?? '');
if (!isset(SITE_SERVICES[$slug])) {
    http_response_code(404);
    echo layout_page(['title' => tr('Página não encontrada', 'Page not found') . ' — Júlia Pamplona', 'noindex' => true, 'path' => '/',
        'body' => '<section class="doc-body section-pad"><h1>' . tr('Página não encontrada.', 'Page not found.') . '</h1><p><a class="text-link" href="' . site_path('/') . '">' . tr('Voltar ao início', 'Back to the home page') . '</a></p></section>']);
    exit;
}

$portfolio = site_portfolio();
$s = services_get($slug, $portfolio);
stats_hit($s['path']);
$e = 'layout_e';
$url = services_url($slug);
$photos = array_slice(site_photos($portfolio, $s['category']), 0, 9);
$quote = site_path('/pedir-orcamento') . '?servico=' . rawurlencode($slug);
$business = ['@id' => SITE_URL . '/#business'];
$scripts = [];

// ---- body ----
$body = '<section class="svc-hero section-pad"><p class="eyebrow"><span class="eyebrow-star jp-mark" aria-hidden="true"></span> ' . $e($s['kicker']) . '</p>'
    . '<h1>' . services_em($s['h1']) . '</h1>'
    . '<p class="svc-lead">' . $e($s['lead']) . '</p>'
    . '<div class="svc-actions"><a class="contact-button" href="' . $e($quote) . '">' . tr('Pedir orçamento', 'Get a quote') . ' <span>↗</span></a>'
    . '<a class="text-link" href="' . $e(SITE_DM) . '">' . tr('Ou envie mensagem no Instagram', 'Or send a message on Instagram') . ' <span>↗</span></a></div></section>';

if ($photos) {
    $body .= '<section class="svc-gallery" data-count="' . min(count($photos), 3) . '" aria-label="' . tr('Exemplos de trabalho', 'Examples of work') . '">';
    foreach ($photos as $i => $p) {
        $body .= '<figure><img src="' . $e($p['image']) . '" alt="' . $e($p['description'] ?: $p['title']) . '"' . ($i > 2 ? ' loading="lazy"' : '') . ' decoding="async">'
            . '<figcaption>' . $e($p['title']) . ($p['caption'] ? ' <small>' . $e($p['caption']) . '</small>' : '') . '</figcaption></figure>';
    }
    $body .= '</section>';
}

$body .= '<section class="section-pad svc-block"><div class="section-kicker"><span>' . tr('O QUE INCLUI', 'WHAT IS INCLUDED') . '</span><span>' . $e(mb_strtoupper($s['name'])) . '</span></div><div class="svc-includes">';
foreach ($s['includes'] as [$t, $d]) $body .= '<article><h2>' . $e($t) . '</h2><p>' . $e($d) . '</p></article>';
$body .= '</div></section>';

$offers = [];
if ($s['packages']) {
    $body .= '<section class="section-pad svc-block svc-packages-wrap" id="pacotes"><div class="section-kicker"><span>' . tr('PACOTES', 'PACKAGES') . '</span><span>' . tr('À MEDIDA DE CADA PROJETO', 'TAILORED TO EACH PROJECT') . '</span></div><div class="svc-packages">';
    foreach ($s['packages'] as $pk) {
        $price = services_price($portfolio, $pk['id']);
        $body .= '<article class="svc-package"><h3>' . $e($pk['name']) . '</h3><p class="svc-for">' . $e($pk['for']) . '</p><ul>';
        foreach ($pk['items'] as $it) $body .= '<li>' . $e($it) . '</li>';
        $body .= '</ul><p class="svc-price">' . ($price ? tr('A partir de', 'From') . ' <strong>' . $e(number_format($price, 0, ',', ' ')) . ' €</strong>' : tr('Preço <strong>sob orçamento</strong>', 'Price <strong>on request</strong>')) . '</p>'
            . '<a class="text-link" href="' . $e($quote . '&pacote=' . rawurlencode($pk['id'])) . '">' . tr('Pedir orçamento', 'Get a quote') . ' <span>↗</span></a></article>';
        $offer = ['@type' => 'Offer', 'name' => $pk['name'], 'description' => $pk['for'] . ' ' . implode('; ', $pk['items']) . '.', 'url' => $url . '#pacotes',
                  'seller' => $business, 'availability' => 'https://schema.org/InStock'];
        if ($price) $offer['priceSpecification'] = ['@type' => 'PriceSpecification', 'minPrice' => $price, 'priceCurrency' => 'EUR'];
        $offers[] = $offer;
    }
    $body .= '</div><p class="svc-note">' . tr('Cada orçamento é feito à medida: conte o que precisa e recebe uma proposta clara, sem compromisso.', 'Every quote is tailored: tell me what you need and you will receive a clear proposal, with no commitment.') . '</p></section>';
}

// The calculator (restaurants): shown once a price per dish is set in the Painel (Site → Preços).
// Without JavaScript it still works as a form that opens the quote request with the number of dishes.
$est = is_array($s['estimator']) ? $s['estimator'] : [];
if (!empty($est['perDish'])) {
    $start = 12;
    $extras = [['espaco', 'space', tr('Espaço e ambiente', 'Space and atmosphere')], ['equipa', 'team', tr('Retratos da equipa', 'Team portraits')]];
    $boxes = '';
    $inputs = ['est-pratos'];
    $formula = [!empty($est['base']) ? services_eur($est['base']) . tr(' de base (deslocação e preparação)', ' base (travel and setup)') : null, services_eur($est['perDish']) . tr(' por prato', ' per dish')];
    $specs = [];
    if (!empty($est['base'])) $specs[] = ['@type' => 'PriceSpecification', 'name' => tr('Valor base (deslocação e preparação)', 'Base (travel and setup)'), 'price' => $est['base'], 'priceCurrency' => 'EUR'];
    $specs[] = ['@type' => 'UnitPriceSpecification', 'name' => tr('Por prato', 'Per dish'), 'price' => $est['perDish'], 'priceCurrency' => 'EUR', 'unitText' => tr('prato', 'dish')];
    foreach ($extras as [$name, $k, $label]) {
        if (empty($est[$k])) continue;
        $boxes .= '<label><input type="checkbox" id="est-' . $name . '" name="' . $name . '" value="1"> ' . $e($label) . ' <small>+' . services_eur($est[$k]) . '</small></label>';
        $inputs[] = "est-$name";
        $formula[] = mb_strtolower($label) . ' +' . services_eur($est[$k]);
        $specs[] = ['@type' => 'PriceSpecification', 'name' => $label, 'price' => $est[$k], 'priceCurrency' => 'EUR'];
    }
    $body .= '<section class="section-pad svc-block" id="estimativa"><div class="section-kicker"><span>' . tr('ESTIMATIVA', 'ESTIMATE') . '</span><span>' . tr('VALOR DE REFERÊNCIA', 'GUIDE PRICE') . '</span></div>'
        . '<form class="estimate" method="get" action="' . site_path('/pedir-orcamento') . '" data-estimate="' . $e(json_encode(array_map('intval', $est))) . '">'
        . '<input type="hidden" name="servico" value="' . $e($slug) . '">'
        . '<div class="estimate-controls">' . tr('<h2>Quanto pode <em>custar?</em></h2>', '<h2>How much could it <em>cost?</em></h2>') . ''
        . '<label class="estimate-dishes" for="est-pratos"><span>' . tr('Quantos pratos quer fotografar?', 'How many dishes do you want photographed?') . '</span><strong data-dishes>' . $start . tr(' pratos', ' dishes') . '</strong></label>'
        . '<input id="est-pratos" type="range" name="pratos" min="1" max="40" step="1" value="' . $start . '">'
        . '<div class="estimate-scale" aria-hidden="true"><span>1</span><span>40</span></div>'
        . ($boxes ? '<fieldset class="estimate-extras"><legend>' . tr('Juntar à sessão', 'Add to the session') . '</legend>' . $boxes . '</fieldset>' : '')
        . '</div><div class="estimate-result"><div><p>' . tr('A partir de', 'From') . '</p>'
        . '<output for="' . implode(' ', $inputs) . '" aria-live="polite">' . services_eur(services_estimate($est, $start)) . '</output>'
        . '<p class="estimate-formula">' . $e(implode(', ', array_filter($formula))) . tr('. Valor indicativo: a proposta final é feita à medida.', '. A guide price: the final proposal is tailored to you.') . '</p></div>'
        . '<button class="contact-button" type="submit">' . tr('Pedir orçamento com estes dados', 'Get a quote with these details') . ' <span>↗</span></button></div></form></section>';
    $offers[] = ['@type' => 'Offer', 'name' => tr('Sessão à medida: estimativa por número de pratos', 'Tailored session: estimate by number of dishes'), 'url' => $url . '#estimativa', 'seller' => $business,
                 'availability' => 'https://schema.org/InStock', 'priceSpecification' => $specs];
    $scripts[] = '/estimativa.js';
}

if (!empty($s['steps'])) {
    $body .= '<section class="process section-pad"><div class="section-kicker"><span>' . tr('COMO FUNCIONA', 'HOW IT WORKS') . '</span><span>' . tr('SIMPLES, DO INÍCIO AO FIM', 'SIMPLE, FROM START TO FINISH') . '</span></div><div class="steps">';
    foreach ($s['steps'] as $i => [$t, $d]) $body .= '<article class="step"><span>0' . ($i + 1) . '</span><div><h3>' . $e($t) . '</h3><p>' . $e($d) . '</p></div><i class="jp-mark" aria-hidden="true"></i></article>';
    $body .= '</div></section>';
}

// Before the session (what helps) and after it (what the client receives).
if ($s['prep'] || $s['deliverables']) {
    $body .= '<section class="section-pad svc-block" id="preparar"><div class="section-kicker"><span>' . tr('PREPARAÇÃO', 'PREPARATION') . '</span><span>' . tr('TUDO O QUE AJUDA', 'EVERYTHING THAT HELPS') . '</span></div><div class="svc-prep">';
    if ($s['prep']) {
        $body .= '<div><h2>' . tr('Como preparar a sessão', 'How to prepare for the session') . '</h2><ul class="svc-checklist">';
        foreach ($s['prep'] as [$t, $d]) $body .= '<li><h3>' . $e($t) . '</h3><p>' . $e($d) . '</p></li>';
        $body .= '</ul></div>';
    }
    if ($s['deliverables']) {
        $body .= '<div class="svc-deliver"><h2>' . tr('O que recebe', 'What you receive') . '</h2><ul>';
        foreach ($s['deliverables'] as $d) $body .= '<li>' . $e($d) . '</li>';
        $body .= '</ul><a class="text-link" href="' . $e($quote) . '">' . tr('Pedir orçamento', 'Get a quote') . ' <span>↗</span></a></div>';
    }
    $body .= '</div></section>';
}

// Words of clients (Site → Testemunhos): this service's first, then the general ones.
$words = services_testimonials($portfolio, $slug);
if ($words) {
    $body .= '<section class="section-pad svc-block" aria-label="' . tr('Testemunhos', 'Testimonials') . '"><div class="section-kicker"><span>' . tr('TESTEMUNHOS', 'TESTIMONIALS') . '</span><span>' . tr('PALAVRAS DE CLIENTES', 'WORDS FROM CLIENTS') . '</span></div><div class="svc-quotes">';
    foreach ($words as $t) {
        $body .= '<figure' . (site_lang() === 'en' ? ' lang="pt-PT"' : '') . '><blockquote><p>' . $e($t['quote']) . '</p></blockquote><figcaption><strong>' . $e($t['name']) . '</strong>'
            . ($t['role'] !== '' ? '<span>' . $e($t['role']) . '</span>' : '') . '</figcaption></figure>';
    }
    $body .= '</div></section>';
}

$body .= layout_faq_html($s['faq']);

$others = '';
foreach (array_keys(SITE_SERVICES) as $k) if ($k !== $slug) { $o = services_get($k, $portfolio); $others .= '<a href="' . $e(services_path($k)) . '"><strong>' . $e($o['name']) . '</strong><span>' . $e($o['short']) . '</span></a>'; }
$body .= '<section class="contact svc-cta"><div class="contact-inner"><p class="eyebrow"><span class="eyebrow-star jp-mark" aria-hidden="true"></span> ' . tr('PRÓXIMO PASSO', 'NEXT STEP') . '</p>'
    . tr('<h2>Vamos falar sobre <em>o seu projeto.</em></h2><p class="contact-note">Conte o que precisa e recebe uma proposta à medida.</p>', '<h2>Let\'s talk about <em>your project.</em></h2><p class="contact-note">Tell me what you need and you will receive a tailored proposal.</p>')
    . '<a class="contact-button" href="' . $e($quote) . '">' . tr('Pedir orçamento', 'Get a quote') . ' <span>↗</span></a></div></section>'
    . '<section class="section-pad svc-others" aria-label="' . tr('Outros serviços', 'Other services') . '"><div class="section-kicker"><span>' . tr('OUTROS SERVIÇOS', 'OTHER SERVICES') . '</span><span>' . tr('MARGEM SUL · LISBOA', 'LISBON · MARGEM SUL') . '</span></div><div class="svc-others-list">' . $others . '</div></section>';

// ---- structured data ----
$ld = ['@context' => 'https://schema.org', '@graph' => [
    ['@type' => 'Service', '@id' => "$url#servico", 'name' => $s['name'], 'serviceType' => $s['name'], 'description' => $s['description'], 'url' => $url,
     'provider' => $business,
     'areaServed' => [['@type' => 'City', 'name' => 'Lisboa', 'alternateName' => 'Lisbon'], ['@type' => 'Place', 'name' => 'Margem Sul']],
     'availableChannel' => ['@type' => 'ServiceChannel', 'serviceUrl' => SITE_URL . $quote, 'availableLanguage' => ['Portuguese', 'English']],
     ...($offers ? ['hasOfferCatalog' => ['@type' => 'OfferCatalog', 'name' => $s['name'], 'itemListElement' => $offers]] : []),
     ...($photos ? ['image' => array_column(array_slice($photos, 0, 4), 'image')] : [])],
    ['@type' => 'WebPage', '@id' => "$url#webpage", 'url' => $url, 'name' => $s['title'], 'description' => $s['description'], 'inLanguage' => tr('pt-PT', 'en'),
     'isPartOf' => ['@id' => SITE_URL . '/#website'], 'about' => ['@id' => "$url#servico"],
     ...($photos ? ['primaryImageOfPage' => ['@type' => 'ImageObject', 'url' => $photos[0]['image']]] : [])],
    layout_faq_ld("$url#perguntas", $s['faq']),
    layout_breadcrumb($s['name'], $url),
]];

echo layout_page([
    'title' => $s['title'], 'description' => $s['description'], 'path' => $s['path'],
    'image' => $photos[0]['image'] ?? null, 'ld' => $ld, 'body' => $body, 'scripts' => $scripts,
]);
