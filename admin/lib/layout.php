<?php
// Shared head, top bar and footer of the standalone pages (sobre, contacto, serviços, orçamento).
require_once __DIR__ . '/services.php';

function layout_e($s): string { return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); }

/** "/estimativa.js" -> "/estimativa.js?v=…", changing whenever that file changes (they are cached for a week). */
function layout_asset(string $path): string {
    return $path . '?v=' . substr(md5((string)@filemtime(dirname(__DIR__, 2) . $path)), 0, 8);
}

/**
 * $o: title, description, path, body (HTML), ld (array|null), current (path), noindex (bool),
 *     image (absolute URL, for og:image), scripts (list of /paths)
 */
function layout_page(array $o): string {
    $e = 'layout_e';
    $url = SITE_URL . ($o['path'] ?? '/');
    $en = site_lang() === 'en';
    $p = 'site_path';
    $current = $o['current'] ?? ($o['path'] ?? '');
    $cur = fn(string $path) => $current === $path ? ' aria-current="page"' : '';
    $head = '<meta charset="utf-8">'
        . '<meta name="viewport" content="width=device-width, initial-scale=1">'
        . '<meta name="theme-color" content="#101c1b">'
        . '<title>' . $e($o['title']) . '</title>';
    if (!empty($o['noindex'])) {
        $head .= '<meta name="robots" content="noindex">';
    } else {
        $head .= '<meta name="description" content="' . $e($o['description'] ?? '') . '">'
            . '<link rel="canonical" href="' . $e($url) . '">'
            . '<meta property="og:title" content="' . $e($o['title']) . '">'
            . '<meta property="og:description" content="' . $e($o['description'] ?? '') . '">'
            . '<meta property="og:url" content="' . $e($url) . '">'
            . '<meta property="og:type" content="website">'
            . '<meta property="og:locale" content="' . ($en ? 'en_GB' : 'pt_PT') . '">'
            . (site_alternates($o['path'] ?? '/') ? '<meta property="og:locale:alternate" content="' . ($en ? 'pt_PT' : 'en_GB') . '">' . site_hreflang_links($o['path'] ?? '/') : '')
            . '<meta property="og:site_name" content="' . $e(SITE_NAME) . '">'
            . (!empty($o['image']) ? '<meta property="og:image" content="' . $e($o['image']) . '"><meta name="twitter:card" content="summary_large_image">' : '')
            . '<meta name="robots" content="index, follow, max-image-preview:large">';
        if (!empty($o['ld'])) $head .= '<script type="application/ld+json">' . site_json($o['ld']) . '</script>';
    }
    $head .= '<link rel="icon" type="image/svg+xml" href="/assets/favicon.svg">'
        . '<link rel="preconnect" href="https://fonts.googleapis.com"><link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>'
        . '<link href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;600;700&family=Playfair+Display:ital,wght@0,500;0,600;1,500;1,600&display=swap" rel="stylesheet">'
        . '<link rel="stylesheet" href="' . layout_asset('/styles.css') . '">'
        . '<link rel="stylesheet" href="' . layout_asset('/marks.css') . '">';
    $o['scripts'] = array_merge(['/story-transition.js'], $o['scripts'] ?? []);
    foreach ($o['scripts'] ?? [] as $src) $head .= '<script defer src="' . $e(layout_asset($src)) . '"></script>';

    $services = '';
    foreach (array_keys(SITE_SERVICES) as $slug) $services .= '<a href="' . $e(services_path($slug)) . '"' . $cur(services_path($slug)) . '>' . $e(services_name($slug)) . '</a>';

    $mark = '';
    foreach (site_mark_attrs() as $k => $val) $mark .= ' ' . $k . '="' . $e($val) . '"';
    $link = fn(string $pt, string $label, string $class = '') => '<a' . ($class ? ' class="' . $class . '"' : '') . ' href="' . $e($p($pt)) . '"' . $cur($p($pt)) . '>' . $e($label) . '</a>';
    return "<!doctype html>\n<html lang=\"" . ($en ? 'en' : 'pt-PT') . "\"" . $mark . ">\n<head>" . $head . "</head>\n<body class=\"doc\">\n"
        . '<header class="doc-top"><a class="wordmark" href="' . $p('/') . '" aria-label="' . tr('Júlia Pamplona, início', 'Júlia Pamplona, home') . '">j<span>/</span>p<span class="wordmark-dot">.</span></a>'
        . '<nav aria-label="' . tr('Páginas', 'Pages') . '">' . $link('/', tr('Início', 'Home')) . (layout_has_stories() ? '<a href="/historias"' . $cur('/historias') . '>' . tr('Histórias', 'Stories') . '</a>' : '') . $link('/fotografia-restaurantes', tr('Restaurantes', 'Restaurants'))
        . $link('/sobre', tr('Sobre', 'About')) . $link('/contacto', tr('Contacto', 'Contact'))
        . site_lang_switch($o['path'] ?? '/')
        . $link('/pedir-orcamento', tr('Pedir orçamento', 'Get a quote'), 'doc-cta') . '</nav></header>' . "\n"
        . "<main>\n" . $o['body'] . "\n</main>\n"
        . '<footer class="footer"><a class="wordmark" href="' . $p('/') . '">j<span>/</span>p<span class="wordmark-dot">.</span></a>'
        . '<span>' . tr('Fotografia para sentir, hoje e daqui a muito tempo.', 'Photography to feel, today and for a long time to come.') . '</span>'
        . '<div><a href="' . $e(SITE_INSTAGRAM) . '" target="_blank" rel="noreferrer me">Instagram ↗</a><a href="' . $e(SITE_BEHANCE) . '" target="_blank" rel="noreferrer me">Behance ↗</a><a href="' . $e(SITE_LINKEDIN) . '" target="_blank" rel="noreferrer me">LinkedIn ↗</a></div>'
        . '<nav class="footer-links footer-services" aria-label="' . tr('Serviços', 'Services') . '">' . $services . '</nav>'
        . '<nav class="footer-links" aria-label="' . tr('Informação', 'Information') . '">' . $link('/sobre', tr('Sobre', 'About')) . $link('/contacto', tr('Contacto', 'Contact')) . $link('/pedir-orcamento', tr('Pedir orçamento', 'Get a quote'))
        . '<a href="/termos">' . tr('Termos e privacidade', 'Terms and privacy (Portuguese)') . '</a>' . site_lang_switch($o['path'] ?? '/', 'footer-lang') . '</nav>'
        . '<small>© ' . date('Y') . ' Júlia Pamplona</small></footer>'
        . "\n</body>\n</html>\n";
}

/**
 * Private pages for clients (proposals, galleries): never indexed, never cached, no site menu.
 * $o: title, body, class (body class), scripts, wide (bool)
 */
function layout_client_page(array $o): string {
    $e = 'layout_e';
    $mark = '';
    foreach (site_mark_attrs() as $k => $val) $mark .= ' ' . $k . '="' . $e($val) . '"';
    $scripts = '';
    foreach ($o['scripts'] ?? [] as $src) $scripts .= '<script defer src="' . $e(layout_asset($src)) . '"></script>';
    return "<!doctype html>\n<html lang=\"pt-PT\"" . $mark . ">\n<head>"
        . '<meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">'
        . '<meta name="theme-color" content="#17211e"><meta name="robots" content="noindex, nofollow, noarchive">'
        . '<meta name="referrer" content="same-origin">'
        . '<title>' . $e($o['title']) . '</title>'
        . '<link rel="icon" type="image/svg+xml" href="/assets/favicon.svg">'
        . '<link rel="preconnect" href="https://fonts.googleapis.com"><link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>'
        . '<link href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;600;700&family=Playfair+Display:ital,wght@0,500;0,600;1,500;1,600&display=swap" rel="stylesheet">'
        . '<link rel="stylesheet" href="' . layout_asset('/styles.css') . '"><link rel="stylesheet" href="' . layout_asset('/marks.css') . '"><link rel="stylesheet" href="' . layout_asset('/cliente.css') . '">'
        . $scripts . "</head>\n"
        . '<body class="doc client ' . $e($o['class'] ?? '') . '">' . "\n"
        . '<header class="client-top"><a class="wordmark" href="/" aria-label="Júlia Pamplona, início">j<span>/</span>p<span class="wordmark-dot">.</span></a>'
        . ($o['top'] ?? '') . "</header>\n"
        . "<main>\n" . $o['body'] . "\n</main>\n"
        . '<footer class="client-foot"><span>Júlia Pamplona — Fotografia</span><a href="' . $e(SITE_INSTAGRAM) . '" target="_blank" rel="noreferrer">Instagram ↗</a><a href="/">juliapamplonaphoto.com</a></footer>'
        . "\n</body>\n</html>\n";
}

/** "5 de dezembro de 2026" */
function layout_date_pt(string $ymd): string {
    $m = ['janeiro', 'fevereiro', 'março', 'abril', 'maio', 'junho', 'julho', 'agosto', 'setembro', 'outubro', 'novembro', 'dezembro'];
    $t = strtotime(substr($ymd, 0, 10) . ' 12:00 UTC');
    return $t ? (int)gmdate('j', $t) . ' de ' . $m[(int)gmdate('n', $t) - 1] . ' de ' . gmdate('Y', $t) : '';
}

/** Escaped text with line breaks kept. */
function layout_lines(string $text): string { return nl2br(layout_e($text), false); }

function layout_has_stories(): bool {
    static $has = null;
    return $has ??= (bool)store_published_stories(site_portfolio());
}

function layout_breadcrumb(string $name, string $url): array {
    return ['@type' => 'BreadcrumbList', 'itemListElement' => [
        ['@type' => 'ListItem', 'position' => 1, 'name' => tr('Início', 'Home'), 'item' => SITE_URL . site_path('/')],
        ['@type' => 'ListItem', 'position' => 2, 'name' => $name, 'item' => $url],
    ]];
}

function layout_faq_ld(string $id, array $faq): array {
    return ['@type' => 'FAQPage', '@id' => $id, 'mainEntity' => array_map(fn($qa) => ['@type' => 'Question', 'name' => $qa[0], 'acceptedAnswer' => ['@type' => 'Answer', 'text' => $qa[1]]], $faq)];
}

function layout_faq_html(array $faq, ?string $title = null): string {
    $title ??= tr('Perguntas frequentes', 'Frequently asked questions');
    $html = '<section class="doc-body section-pad faq" id="perguntas"><h2>' . layout_e($title) . '</h2>';
    foreach ($faq as [$q, $a]) $html .= '<details><summary><h3>' . layout_e($q) . '</h3></summary><p>' . layout_e($a) . '</p></details>';
    return $html . '</section>';
}
