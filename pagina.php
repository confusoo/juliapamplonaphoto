<?php
// /sobre and /contacto (and /en/about, /en/contact): standalone pages made from the home page's
// own sections, so the Portuguese ones always carry the texts edited in the Painel.
require_once __DIR__ . '/admin/lib/layout.php';
require_once __DIR__ . '/admin/lib/stats.php';
site_lang((string)($_GET['lang'] ?? 'pt'));

const SITE_PAGES = [
    'sobre' => [
        'pt' => [
            'title' => 'Sobre a Júlia Pamplona — Fotógrafa na Margem Sul e em Lisboa',
            'description' => 'Conheça a Júlia Pamplona, fotógrafa de casais, casamentos, retratos, alimentos e identidade visual na Margem Sul e em Lisboa: como trabalha e perguntas frequentes.',
            'h1' => 'Júlia Pamplona, fotógrafa na Margem Sul e em Lisboa',
            'crumb' => 'Sobre',
        ],
        'en' => [
            'title' => 'About Júlia Pamplona — Photographer in Lisbon, Portugal',
            'description' => 'Meet Júlia Pamplona, a photographer in Lisbon and the Margem Sul for weddings, couples, portraits, restaurants and brands: how she works, in English or Portuguese, and frequently asked questions.',
            'h1' => 'Júlia Pamplona, photographer in Lisbon and the Margem Sul',
            'crumb' => 'About',
        ],
        'sections' => ['sobre', 'processo'],
        'type' => 'AboutPage',
    ],
    'contacto' => [
        'pt' => [
            'title' => 'Contacto e orçamentos — Júlia Pamplona Fotografia',
            'description' => 'Peça o seu orçamento à Júlia Pamplona, fotógrafa na Margem Sul e em Lisboa: formulário de orçamento, mensagem direta no Instagram, Behance e LinkedIn.',
            'h1' => 'Contacto e orçamentos',
            'crumb' => 'Contacto',
        ],
        'en' => [
            'title' => 'Contact and quotes — Júlia Pamplona, Photographer in Lisbon',
            'description' => 'Ask Júlia Pamplona, a photographer in Lisbon and the Margem Sul, for a quote: quote form, Instagram direct message, Behance and LinkedIn. In English or Portuguese.',
            'h1' => 'Contact and quotes',
            'crumb' => 'Contact',
        ],
        'sections' => ['contacto'],
        'type' => 'ContactPage',
    ],
];

$slug = (string)($_GET['p'] ?? '');
if (!isset(SITE_PAGES[$slug])) { http_response_code(404); $slug = ''; }
$path = $slug ? site_path('/' . $slug) : '/';
if ($slug) stats_hit($path);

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
        if ($href === '#contacto') $a->setAttribute('href', site_path('/contacto'));
        elseif ($href === '#sobre') $a->setAttribute('href', site_path('/sobre'));
        elseif (str_starts_with($href, '#')) $a->setAttribute('href', site_path('/') . $href);
    }
    if ($node instanceof DOMElement) $node->removeAttribute('id');
    return $doc->saveHTML($node);
}

header('Content-Type: text/html; charset=utf-8');
header('Cache-Control: no-cache, max-age=0');
header('X-LiteSpeed-Cache-Control: no-cache');

$e = fn($v) => htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8');
$def = SITE_PAGES[$slug] ?? null;
$page = $def ? $def[site_lang()] + ['sections' => $def['sections'], 'type' => $def['type']]
    : ['title' => tr('Página não encontrada', 'Page not found') . ' — Júlia Pamplona', 'description' => '', 'sections' => [], 'type' => 'WebPage', 'crumb' => ''];
$url = SITE_URL . $path;
try {
    $doc = site_dom();
    $body = implode("\n", array_map(fn($id) => page_section_html($doc, $id), $page['sections']));
    if ($slug && $body !== '') $body = '<header class="doc-body doc-head section-pad"><h1>' . $e($page['h1']) . '</h1></header>' . $body;
    if ($slug === 'sobre' && $body !== '') {
        $body .= '<section class="doc-body section-pad" id="perguntas"><h2>' . tr('Perguntas frequentes', 'Frequently asked questions') . '</h2>';
        foreach (site_faq($doc) as [$q, $a]) $body .= '<h3>' . $e($q) . '</h3><p>' . $e($a) . '</p>';
        $body .= '</section>';
    }
    if ($slug === 'contacto' && $body !== '') {
        $info = site_info($doc);
        $body .= '<section class="doc-body section-pad"><h2>' . tr('Contactos', 'Get in touch') . '</h2><dl class="doc-facts">'
            . '<dt>' . tr('Pedir orçamento', 'Get a quote') . '</dt><dd><a href="' . $e(site_path('/pedir-orcamento')) . '">' . tr('Formulário de orçamento', 'Quote form') . '</a> '
            . tr('ou', 'or') . ' <a href="' . $e(SITE_DM) . '">' . tr('mensagem no Instagram', 'a message on Instagram') . '</a></dd>'
            . '<dt>Instagram</dt><dd><a href="' . $e($info['contact']['instagram']) . '" rel="me">@juliapamplona.photo</a></dd>'
            . '<dt>Behance</dt><dd><a href="' . $e(SITE_BEHANCE) . '" rel="me">behance.net/jliamoraes2</a></dd>'
            . '<dt>LinkedIn</dt><dd><a href="' . $e(SITE_LINKEDIN) . '" rel="me">Júlia Pamplona</a></dd>'
            . '<dt>' . tr('Onde fotografa', 'Where she works') . '</dt><dd>' . tr('Margem Sul e Lisboa, Portugal', 'Lisbon and the Margem Sul (Almada, Sesimbra, Setúbal), Portugal') . '</dd>'
            . '<dt>' . tr('Línguas', 'Languages') . '</dt><dd>' . tr('Português e inglês', 'English and Portuguese') . '</dd>'
            . '</dl></section>';
    }
} catch (Throwable $ex) {
    error_log('pagina: ' . $ex->getMessage());
    $body = '';
}
if ($slug && $body === '') { http_response_code(503); }

$ld = [
    '@context' => 'https://schema.org',
    '@graph' => [
        ['@type' => $page['type'], '@id' => "$url#webpage", 'url' => $url, 'name' => $page['title'], 'description' => $page['description'],
         'inLanguage' => tr('pt-PT', 'en'), 'isPartOf' => ['@id' => SITE_URL . '/#website'], 'about' => ['@id' => SITE_URL . '/#business']],
        ...($slug === 'sobre' ? [layout_faq_ld("$url#perguntas", site_faq())] : []),
        ...($slug === 'contacto' ? [['@type' => 'ProfessionalService', '@id' => SITE_URL . '/#business', 'name' => 'Júlia Pamplona Fotografia', 'url' => SITE_URL . '/',
            'contactPoint' => ['@type' => 'ContactPoint', 'contactType' => tr('Orçamentos e marcações', 'Quotes and bookings'), 'url' => SITE_DM, 'availableLanguage' => ['Portuguese', 'English']],
            'sameAs' => site_profiles()]] : []),
        layout_breadcrumb($page['crumb'], $url),
    ],
];
if ($body === '') $body = '<section class="doc-body section-pad"><h1>' . tr('Página não encontrada.', 'Page not found.') . '</h1><p><a class="text-link" href="' . site_path('/') . '">' . tr('Voltar ao início', 'Back to the home page') . '</a></p></section>';
echo layout_page([
    'title' => $page['title'], 'description' => $page['description'], 'path' => $path,
    'noindex' => !$slug, 'ld' => $slug ? $ld : null, 'body' => $body,
]);
