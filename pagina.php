<?php
// /sobre and /contacto: standalone pages made from the home page's own sections,
// so they always carry the texts edited in the Painel.
require_once __DIR__ . '/admin/lib/layout.php';
require_once __DIR__ . '/admin/lib/stats.php';

const SITE_PAGES = [
    'sobre' => [
        'title' => 'Sobre a Júlia Pamplona — Fotógrafa na Margem Sul e em Lisboa',
        'description' => 'Conheça a Júlia Pamplona, fotógrafa de casais, casamentos, retratos, alimentos e identidade visual na Margem Sul e em Lisboa: como trabalha e perguntas frequentes.',
        'h1' => 'Júlia Pamplona, fotógrafa na Margem Sul e em Lisboa',
        'sections' => ['sobre', 'processo'],
        'type' => 'AboutPage',
        'crumb' => 'Sobre',
    ],
    'contacto' => [
        'title' => 'Contacto e orçamentos — Júlia Pamplona Fotografia',
        'description' => 'Peça o seu orçamento à Júlia Pamplona, fotógrafa na Margem Sul e em Lisboa: formulário de orçamento, mensagem direta no Instagram, Behance e LinkedIn.',
        'h1' => 'Contacto e orçamentos',
        'sections' => ['contacto'],
        'type' => 'ContactPage',
        'crumb' => 'Contacto',
    ],
];

$slug = (string)($_GET['p'] ?? '');
if (!isset(SITE_PAGES[$slug])) { http_response_code(404); $slug = ''; }
if ($slug) stats_hit('/' . $slug);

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
    if ($slug && $body !== '') $body = '<header class="doc-body doc-head section-pad"><h1>' . htmlspecialchars($page['h1'], ENT_QUOTES, 'UTF-8') . '</h1></header>' . $body;
    if ($slug === 'sobre' && $body !== '') {
        $faq = site_faq($doc);
        $body .= '<section class="doc-body section-pad" id="perguntas"><h2>Perguntas frequentes</h2>';
        foreach ($faq as [$q, $a]) $body .= '<h3>' . htmlspecialchars($q, ENT_QUOTES, 'UTF-8') . '</h3><p>' . htmlspecialchars($a, ENT_QUOTES, 'UTF-8') . '</p>';
        $body .= '</section>';
    }
    if ($slug === 'contacto' && $body !== '') {
        $info = site_info($doc);
        $e = fn($v) => htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8');
        $body .= '<section class="doc-body section-pad"><h2>Contactos</h2><dl class="doc-facts">'
            . '<dt>Pedir orçamento</dt><dd><a href="/pedir-orcamento">Formulário de orçamento</a> ou <a href="' . $e(SITE_DM) . '">mensagem no Instagram</a></dd>'
            . '<dt>Instagram</dt><dd><a href="' . $e($info['contact']['instagram']) . '" rel="me">@juliapamplona.photo</a></dd>'
            . '<dt>Behance</dt><dd><a href="' . $e(SITE_BEHANCE) . '" rel="me">behance.net/jliamoraes2</a></dd>'
            . '<dt>LinkedIn</dt><dd><a href="' . $e(SITE_LINKEDIN) . '" rel="me">Júlia Pamplona</a></dd>'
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
        ...($slug === 'sobre' ? [['@type' => 'FAQPage', '@id' => "$url#perguntas", 'mainEntity' => array_map(fn($qa) => ['@type' => 'Question', 'name' => $qa[0], 'acceptedAnswer' => ['@type' => 'Answer', 'text' => $qa[1]]], site_faq())]] : []),
        ...($slug === 'contacto' ? [['@type' => 'ProfessionalService', '@id' => SITE_URL . '/#business', 'name' => 'Júlia Pamplona Fotografia', 'url' => SITE_URL . '/',
            'contactPoint' => ['@type' => 'ContactPoint', 'contactType' => 'Orçamentos e marcações', 'url' => SITE_DM, 'availableLanguage' => ['Portuguese']],
            'sameAs' => [SITE_INSTAGRAM, SITE_BEHANCE, SITE_LINKEDIN]]] : []),
        ['@type' => 'BreadcrumbList', 'itemListElement' => [
            ['@type' => 'ListItem', 'position' => 1, 'name' => 'Início', 'item' => SITE_URL . '/'],
            ['@type' => 'ListItem', 'position' => 2, 'name' => $page['crumb'], 'item' => $url],
        ]],
    ],
];
if ($body === '') $body = '<section class="doc-body section-pad"><h1>Página não encontrada.</h1><p><a class="text-link" href="/">Voltar ao início</a></p></section>';
echo layout_page([
    'title' => $page['title'], 'description' => $page['description'], 'path' => '/' . $slug,
    'noindex' => !$slug, 'ld' => $slug ? $ld : null, 'body' => $body,
]);
