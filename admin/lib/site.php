<?php
// The public site as data, for agents and the extra pages: index.html with the
// Painel's texts applied, the live gallery, a Markdown rendering and site facts.
require_once __DIR__ . '/store.php';
require_once __DIR__ . '/i18n.php';

const SITE_URL = 'https://juliapamplonaphoto.com';
const SITE_NAME = 'Júlia Pamplona — Fotografia';
const SITE_INSTAGRAM = 'https://www.instagram.com/juliapamplona.photo/';
const SITE_BEHANCE = 'https://www.behance.net/jliamoraes2';
const SITE_LINKEDIN = 'https://www.linkedin.com/in/j%C3%BAlia-pamplona-831181206';
const SITE_DM = 'https://ig.me/m/juliapamplona.photo';   // opens an Instagram direct message
// The Google Business Profile, once it exists (its share link, e.g. https://maps.app.goo.gl/…): added to sameAs.
const SITE_GOOGLE_PROFILE = '';
const SITE_TITLE = 'Júlia Pamplona — Fotógrafa de casais, casamentos e retratos na Margem Sul e Lisboa';
const SITE_DESCRIPTION = 'Fotografia de casais, casamentos, retratos, alimentos e identidade visual na Margem Sul e em Lisboa. Fotografias naturais, com sentimento. Peça o seu orçamento.';

function site_abs(string $path): string {
    if ($path === '' || preg_match('#^https?://#', $path)) return $path;
    return SITE_URL . '/' . ltrim($path, '/');
}

// ---------- a tiny CSS selector -> XPath converter (enough for page-copy.js keys) ----------
function site_css_to_xpath(string $selector): ?string {
    $parts = [];
    foreach (explode(',', $selector) as $one) {
        $one = trim($one);
        if ($one === '') return null;
        $xp = '';
        $axis = '//';
        $tokens = preg_split('/(\s*>\s*|\s+)/', $one, -1, PREG_SPLIT_DELIM_CAPTURE | PREG_SPLIT_NO_EMPTY);
        foreach ($tokens as $tok) {
            if (trim($tok) === '>') { $axis = '/'; continue; }
            if (trim($tok) === '') { $axis = '//'; continue; }
            if (!preg_match('/^([a-z][a-z0-9]*|\*)?((?:[#.][\w-]+|\[[a-z-]+(?:[*^$]?="[^"]*")?\]|:(?:first-child|last-child|nth-child\(\d+\)|nth-of-type\(\d+\)))*)$/i', $tok, $m)) return null;
            $tag = $m[1] !== '' ? strtolower($m[1]) : '*';
            $preds = [];
            preg_match_all('/#([\w-]+)|\.([\w-]+)|\[([a-z-]+)(?:([*^$]?)="([^"]*)")?\]|:(first-child|last-child|nth-child\((\d+)\)|nth-of-type\((\d+)\))/i', $m[2], $all, PREG_SET_ORDER);
            foreach ($all as $p) {
                if (($p[1] ?? '') !== '') $preds[] = "@id='{$p[1]}'";
                elseif (($p[2] ?? '') !== '') $preds[] = "contains(concat(' ',normalize-space(@class),' '),' {$p[2]} ')";
                elseif (($p[3] ?? '') !== '') {
                    $attr = '@' . $p[3];
                    $val = str_replace("'", '', $p[5] ?? '');
                    $preds[] = match ($p[4] ?? '') {
                        '*' => "contains($attr,'$val')",
                        '^' => "starts-with($attr,'$val')",
                        '$' => "substring($attr, string-length($attr) - " . (strlen($val) - 1) . ")='$val'",
                        default => isset($p[5]) ? "$attr='$val'" : $attr,
                    };
                } elseif (($p[6] ?? '') === 'first-child') $preds[] = 'not(preceding-sibling::*)';
                elseif (($p[6] ?? '') === 'last-child') $preds[] = 'not(following-sibling::*)';
                elseif (($p[7] ?? '') !== '') $preds[] = 'count(preceding-sibling::*)=' . ((int)$p[7] - 1);
                elseif (($p[8] ?? '') !== '') {
                    if ($tag === '*') return null;
                    $preds[] = "count(preceding-sibling::$tag)=" . ((int)$p[8] - 1);
                }
            }
            $xp .= $axis . $tag . implode('', array_map(fn($q) => "[$q]", $preds));
            $axis = '//';
        }
        $parts[] = $xp;
    }
    return implode(' | ', $parts);
}

// ---------- the page ----------
/** index.html as a DOM, with the Painel's texts, links and photos applied (in English: the texts of i18n.php). */
function site_dom(?array $portfolio = null): DOMDocument {
    $portfolio ??= site_portfolio();
    $en = site_lang() === 'en';
    $html = (string)file_get_contents(store_repo_root() . '/index.html');
    if ($en) $html = strtr($html, SITE_HOME_EN);
    $doc = new DOMDocument();
    libxml_use_internal_errors(true);
    $doc->loadHTML('<?xml encoding="utf-8"?>' . $html, LIBXML_NOERROR | LIBXML_NOWARNING);
    libxml_clear_errors();
    $xp = new DOMXPath($doc);
    foreach (($en ? [] : (array)($portfolio['pageCopy'] ?? [])) as $selector => $entry) {
        if (!is_array($entry)) continue;
        $query = site_css_to_xpath((string)$selector);
        if (!$query) continue;
        foreach ($xp->query($query) ?: [] as $node) {
            if (isset($entry['text']) && is_string($entry['text']) && trim($entry['text']) !== '') site_write_text($doc, $node, $entry['text']);
            if (isset($entry['href']) && preg_match('#^https://[^\s"\'<>]+$#', (string)$entry['href']) && $node->nodeName === 'a') $node->setAttribute('href', $entry['href']);
        }
    }
    $hero = $xp->query("//img[contains(@class,'hero-image')]")->item(0);
    if ($hero && !empty($portfolio['heroImage'])) { $hero->setAttribute('src', $portfolio['heroImage']); if (!$en) $hero->setAttribute('alt', (string)($portfolio['heroAlt'] ?? $hero->getAttribute('alt'))); }
    $about = $xp->query("//div[contains(@class,'about-image')]/img")->item(0);
    if ($about && !empty($portfolio['aboutImage'])) { $about->setAttribute('src', $portfolio['aboutImage']); if (!$en) $about->setAttribute('alt', (string)($portfolio['aboutAlt'] ?? $about->getAttribute('alt'))); }
    return $doc;
}

function site_mark_node(DOMDocument $doc): DOMElement {
    $i = $doc->createElement('i');
    $i->setAttribute('class', 'jp-mark');
    $i->setAttribute('aria-hidden', 'true');
    return $i;
}

/** <html> attributes for the symbol chosen in the Painel (see marks.css). */
function site_mark_attrs(?array $portfolio = null): array {
    $mark = (array)(($portfolio ?? site_portfolio())['mark'] ?? []);
    $attrs = [];
    if (in_array($mark['shape'] ?? '', STORE_MARKS, true) && $mark['shape'] !== 'asterisco') $attrs['data-mark'] = $mark['shape'];
    if (preg_match(STORE_COLOR_PATTERN, (string)($mark['color'] ?? ''))) $attrs['style'] = '--mark-color:' . $mark['color'];
    return $attrs;
}

/** Same rules as page-copy.js: new line -> <br>, *words* -> <em>, [data-keep] children stay. */
function site_write_text(DOMDocument $doc, DOMElement $node, string $text): void {
    $kept = [];
    foreach (iterator_to_array($node->childNodes) as $child) {
        if ($child instanceof DOMElement && $child->hasAttribute('data-keep')) $kept[] = $child;
    }
    $keptFirst = $kept && $node->firstChild === $kept[0];
    while ($node->firstChild) $node->removeChild($node->firstChild);
    if ($keptFirst) { foreach ($kept as $k) $node->appendChild($k); $node->appendChild($doc->createTextNode(' ')); }
    foreach (explode("\n", $text) as $i => $line) {
        if ($i) $node->appendChild($doc->createElement('br'));
        foreach (preg_split('/(\*[^*]+\*)/', $line, -1, PREG_SPLIT_DELIM_CAPTURE | PREG_SPLIT_NO_EMPTY) as $part) {
            if (strlen($part) > 2 && $part[0] === '*' && str_ends_with($part, '*')) {
                $em = $doc->createElement('em');
                $em->appendChild($doc->createTextNode(substr($part, 1, -1)));
                $node->appendChild($em);
            } else foreach (preg_split('/(✳\x{FE0F}?)/u', $part, -1, PREG_SPLIT_DELIM_CAPTURE | PREG_SPLIT_NO_EMPTY) as $bit) {
                if (str_starts_with($bit, '✳')) $node->appendChild(site_mark_node($doc));   // ✳ in a text = the site's symbol
                else $node->appendChild($doc->createTextNode($bit));
            }
        }
    }
    if ($kept && !$keptFirst) { $node->appendChild($doc->createTextNode(' ')); foreach ($kept as $k) $node->appendChild($k); }
}

/** The live portfolio; the repo's copy if the data folder can't be read. */
function site_portfolio(): array {
    try { return store_read(); }
    catch (Throwable $e) {
        $seed = json_decode((string)@file_get_contents(store_repo_root() . '/portfolio.json'), true);
        return is_array($seed) ? $seed : ['projects' => [], 'categories' => []];
    }
}

/** Visible gallery photos, with category labels and absolute URLs. */
function site_photos(?array $portfolio = null, string $category = ''): array {
    $portfolio ??= site_portfolio();
    $labels = array_column($portfolio['categories'] ?? [], 'label', 'id');
    $out = [];
    foreach ($portfolio['projects'] ?? [] as $p) {
        if (($p['visible'] ?? true) === false || ($p['gallery'] ?? true) === false) continue;
        if ($category !== '' && ($p['category'] ?? '') !== $category) continue;
        $out[] = [
            'title' => site_photo_text($p, 'title'),
            'caption' => site_photo_text($p, 'note'),
            'category' => (string)($p['category'] ?? ''),
            'categoryLabel' => site_category_label((string)($p['category'] ?? ''), (string)($labels[$p['category'] ?? ''] ?? '')),
            'description' => site_photo_text($p, 'alt'),
            'image' => site_abs((string)(($p['imageLarge'] ?? '') ?: ($p['image'] ?? ''))),
        ];
    }
    return $out;
}

function site_text(?DOMNode $node): string {
    if (!$node) return '';
    return trim(preg_replace('/\s+/u', ' ', str_replace("\u{a0}", ' ', $node->textContent)));
}

/** Facts about the business, for agents (MCP, WebMCP). */
function site_info(?DOMDocument $doc = null): array {
    $doc ??= site_dom();
    $xp = new DOMXPath($doc);
    $first = fn(string $css) => site_text($xp->query(site_css_to_xpath($css))->item(0));
    $insta = $xp->query(site_css_to_xpath('a[href*="instagram.com"]'))->item(0);
    $portfolio = site_portfolio();
    return [
        'name' => 'Júlia Pamplona',
        'business' => SITE_NAME,
        'description' => $first('.about-copy p:nth-of-type(2)') ?: 'Fotógrafa na Margem Sul e em Lisboa.',
        'tagline' => $first('#hero-title'),
        'services' => array_values(array_column($portfolio['categories'] ?? [], 'label')),
        'areaServed' => ['Margem Sul', 'Lisboa', 'Portugal'],
        'language' => ['pt-PT', 'en'],
        'languages' => 'Sessions and quotes in Portuguese or English',
        'contact' => [
            'preferred' => 'Formulário de orçamento no site ou mensagem direta no Instagram',
            'quoteForm' => SITE_URL . '/pedir-orcamento',
            'instagram' => $insta ? $insta->getAttribute('href') : SITE_INSTAGRAM,
            'directMessage' => SITE_DM,
            'behance' => SITE_BEHANCE,
            'page' => SITE_URL . '/contacto',
        ],
        'profiles' => site_profiles(),
        'englishPages' => array_map(fn($p) => SITE_URL . $p, SITE_EN_PATHS),
        'servicePages' => site_service_pages(),
        'stories' => array_map(fn($st) => ['title' => $st['title'], 'place' => $st['place'], 'url' => SITE_URL . '/historias/' . $st['slug'], 'photos' => count($st['resolved'])], store_published_stories($portfolio)),
        'quoteForm' => SITE_URL . '/pedir-orcamento',
        'pages' => [
            'home' => SITE_URL . '/', 'about' => SITE_URL . '/sobre', 'contact' => SITE_URL . '/contacto', 'quote' => SITE_URL . '/pedir-orcamento',
            'terms' => SITE_URL . '/termos', 'markdown' => SITE_URL . '/index.md', 'llms' => SITE_URL . '/llms.txt',
        ],
        'photoCount' => count(site_photos($portfolio)),
    ];
}

// ---------- Markdown ----------
function site_md_inline(DOMNode $node, bool $breaks = true): string {
    $out = '';
    foreach ($node->childNodes as $c) {
        if ($c instanceof DOMText) { $out .= preg_replace('/\s+/u', ' ', str_replace("\u{a0}", ' ', $c->textContent)); continue; }
        if (!$c instanceof DOMElement || $c->hasAttribute('data-keep') || $c->getAttribute('aria-hidden') === 'true') continue;
        $tag = $c->nodeName;
        if ($tag === 'br') $out .= $breaks ? "  \n" : ' ';
        elseif ($tag === 'em') $out .= '*' . trim(site_md_inline($c, $breaks)) . '*';
        elseif ($tag === 'a') $out .= ($out !== '' && !preg_match('/\s$/u', $out) ? ' ' : '') . site_md_link($c);
        else $out .= site_md_inline($c, $breaks);
    }
    return $out;
}

function site_md_link(DOMElement $a): string {
    $href = $a->getAttribute('href');
    if ($href === '#top' || $href === '#') $href = '/';
    elseif (str_starts_with($href, '#')) $href = '/' . $href;
    return '[' . trim(site_md_inline($a, false)) . '](' . site_abs($href) . ')';
}

function site_md_blocks(DOMNode $node, array &$lines): void {
    foreach ($node->childNodes as $c) {
        if (!$c instanceof DOMElement) continue;
        $class = ' ' . $c->getAttribute('class') . ' ';
        if ($c->getAttribute('aria-hidden') === 'true' || in_array($c->nodeName, ['script', 'style', 'button', 'nav'], true)) continue;
        if (preg_match('/ (marquee|lightbox|filter-row|gallery-status|contact-orbit|round-link|hero-vertical|image-stamp|manifesto-mark) /', $class)) continue;
        if (str_contains($class, ' gallery ')) {
            foreach (site_photos() as $p) {
                $lines[] = '- **' . $p['title'] . '**' . ($p['caption'] ? ' — ' . $p['caption'] : '') . ($p['categoryLabel'] ? " ({$p['categoryLabel']})" : '');
                $lines[] = '  ![' . ($p['description'] ?: $p['title']) . '](' . $p['image'] . ')';
            }
            $lines[] = '';
            continue;
        }
        switch ($c->nodeName) {
            case 'h1': $lines[] = '# ' . trim(site_md_inline($c, false)); $lines[] = ''; break;
            case 'h2': $lines[] = '## ' . trim(site_md_inline($c, false)); $lines[] = ''; break;
            case 'h3': $lines[] = '### ' . trim(site_md_inline($c, false)); $lines[] = ''; break;
            case 'p': case 'small': $t = trim(site_md_inline($c)); if ($t !== '') { $lines[] = $t; $lines[] = ''; } break;
            case 'img': if ($c->getAttribute('src')) { $lines[] = '![' . $c->getAttribute('alt') . '](' . site_abs($c->getAttribute('src')) . ')'; $lines[] = ''; } break;
            case 'a': $lines[] = site_md_link($c); $lines[] = ''; break;
            default:
                if (preg_match('/ (section-kicker|hero-caption) /', $class)) {
                    $bits = [];
                    foreach ($c->childNodes as $s) if ($s instanceof DOMElement && site_text($s) !== '') $bits[] = site_text($s);
                    if ($bits) { $lines[] = '_' . implode(' · ', $bits) . '_'; $lines[] = ''; }
                } elseif ($c->nodeName === 'span' && trim($c->textContent) !== '') { $lines[] = trim(site_md_inline($c)); $lines[] = ''; }
                else site_md_blocks($c, $lines);
        }
    }
}

/** Markdown of one part of the page (a section), or the whole page. */
function site_markdown(?string $sectionId = null): string {
    $doc = site_dom();
    $xp = new DOMXPath($doc);
    $lines = [];
    if ($sectionId) {
        $node = $xp->query("//*[@id='$sectionId']")->item(0);
        if ($node) site_md_blocks($node, $lines);
        return site_md_tidy($lines);
    }
    $title = site_text($xp->query('//title')->item(0));
    $desc = $xp->query("//meta[@name='description']")->item(0)?->getAttribute('content') ?? '';
    $lines[] = "# $title";
    $lines[] = '';
    if ($desc) { $lines[] = "> $desc"; $lines[] = ''; }
    $lines[] = 'Site: ' . SITE_URL . '/ · Sobre: ' . SITE_URL . '/sobre · Contacto: ' . SITE_URL . '/contacto · Termos: ' . SITE_URL . '/termos';
    $lines[] = '';
    $main = $xp->query('//main')->item(0);
    $mdLines = [];
    if ($main) {
        foreach ($main->childNodes as $section) {
            if (!$section instanceof DOMElement) continue;
            $chunk = [];
            site_md_blocks($section, $chunk);
            // The hero's title is the page's real h1; demote it under the page title.
            $chunk = array_map(fn($l) => preg_match('/^#{1,2} /', $l) ? '#' . $l : $l, $chunk);
            if (array_filter($chunk, 'strlen')) { $mdLines[] = '---'; $mdLines[] = ''; array_push($mdLines, ...$chunk); }
        }
    }
    array_push($lines, ...$mdLines);
    $lines[] = '---';
    $lines[] = '';
    $lines[] = '## Perguntas frequentes';
    $lines[] = '';
    foreach (site_faq($doc) as [$q, $ans]) { $lines[] = "### $q"; $lines[] = ''; $lines[] = $ans; $lines[] = ''; }
    $lines[] = '## Contacto e perfis';
    $lines[] = '';
    $lines[] = '- Pedir orçamento (mensagem direta no Instagram): ' . SITE_DM;
    foreach (site_info($doc)['profiles'] as $url) $lines[] = "- $url";
    return site_md_tidy($lines);
}

function site_md_tidy(array $lines): string {
    $text = implode("\n", $lines);
    $text = preg_replace("/\n{3,}/", "\n\n", $text);
    return trim($text) . "\n";
}


// ---------- SEO: FAQ, JSON-LD, server-rendered home page ----------
/** Questions people (and AI answers) ask, answered only with what the site and profiles say. */
/** name => URL of each service page. */
function site_service_pages(): array {
    require_once __DIR__ . '/services.php';
    $out = [];
    foreach (SITE_SERVICES as $svc) $out[$svc['name']] = SITE_URL . $svc['path'];
    return $out;
}

function site_faq(?DOMDocument $doc = null): array {
    $doc ??= site_dom();
    $xp = new DOMXPath($doc);
    $t = fn(string $css) => site_text($xp->query(site_css_to_xpath($css))->item(0));
    $steps = [];
    foreach ([1, 2, 3] as $n) {
        $h = $t(".step:nth-child($n) h3");
        $p = $t(".step:nth-child($n) p");
        if ($h) $steps[] = rtrim($h, '.') . ($p ? ': ' . lcfirst(rtrim($p, '.')) : '');
    }
    if (site_lang() === 'en') {
        return [
            ['What kind of photography does Júlia Pamplona do?',
             'Restaurant and food photography, weddings, couple and maternity sessions, personal portraits and professional headshots, and brand photography for small businesses — always with a natural, spontaneous eye.'],
            ['Where does she work?', 'In Lisbon and the Margem Sul (the south bank of the Tagus, including Almada, Sesimbra and Setúbal), Portugal. Sessions happen on location; weddings elsewhere in Portugal on request.'],
            ['Does Júlia speak English?', 'Yes. Júlia works with clients in English and in Portuguese, from the first message to the final gallery.'],
            ['How do I ask for a quote or book a session?',
             'Fill in the form at ' . SITE_URL . '/en/quote or send a direct message on Instagram to @juliapamplona.photo (' . SITE_DM . '). Tell her the idea, the date and the place, and Júlia replies with a quote.'],
            ['How much does a session cost?', 'Every session is quoted individually, depending on what you need. Ask for a quote with the type of session, the place and the date; for restaurants, the approximate number of dishes.'],
            ['How does a photo session work?', $steps ? implode('. ', $steps) . '.' : 'It starts with a conversation about the idea, then the place and the light are chosen together, and on the day Júlia guides when it helps.'],
            ['Where can I see more of her work?', 'On Instagram (@juliapamplona.photo) and Behance (behance.net/jliamoraes2).'],
        ];
    }
    $services = array_column(site_portfolio()['categories'] ?? [], 'label');
    return [
        ['Que tipo de fotografia faz a Júlia Pamplona?',
         'Fotografia de ' . mb_strtolower(implode(', ', array_slice($services, 0, -1)) . ' e ' . end($services)) . ' — incluindo sessões de casal, casamentos, maternidade e retratos, sempre com um olhar natural e espontâneo.'],
        ['Onde fotografa?', 'Na Margem Sul e em Lisboa, Portugal.'],
        ['A Júlia também trabalha em inglês?', 'Sim. A Júlia trabalha com clientes em português e em inglês. O site tem uma versão em inglês: ' . SITE_URL . '/en/'],
        ['Como peço um orçamento ou marco uma sessão?',
         'Preencha o formulário em ' . SITE_URL . '/pedir-orcamento ou envie uma mensagem direta no Instagram para @juliapamplona.photo (' . SITE_DM . '). Conte a ideia, a data e o local, e a Júlia responde com o orçamento.'],
        ['Como decorre uma sessão fotográfica?', $steps ? implode('. ', $steps) . '.' : 'Começa numa conversa sobre a ideia, depois escolhe-se o lugar e a luz, e no dia a Júlia guia quando é preciso.'],
        ['Onde posso ver mais trabalho da Júlia?', 'No Instagram (@juliapamplona.photo) e no Behance (behance.net/jliamoraes2).'],
    ];
}

/** Instagram, Behance, LinkedIn and, once set, the Google Business Profile. */
function site_profiles(): array {
    return array_values(array_filter([SITE_INSTAGRAM, SITE_BEHANCE, SITE_LINKEDIN, SITE_GOOGLE_PROFILE]));
}

/** The business, Júlia, the site and the home page (in the language of the page). */
function site_jsonld(?array $portfolio = null): array {
    $portfolio ??= site_portfolio();
    $en = site_lang() === 'en';
    $B = SITE_URL;
    $home = $B . site_path('/');
    $profiles = site_profiles();
    $hero = site_abs((string)($portfolio['heroImage'] ?? 'assets/casal-praia.jpg'));
    $images = [];
    foreach (array_slice(site_photos($portfolio), 0, 40) as $p) {
        $images[] = [
            '@type' => 'ImageObject', 'contentUrl' => $p['image'], 'url' => $p['image'],
            'name' => $p['title'], 'caption' => trim($p['title'] . ($p['caption'] ? ' — ' . $p['caption'] : '')),
            'description' => $p['description'] ?: $p['title'],
            'creator' => ['@id' => "$B/#julia"], 'creditText' => 'Júlia Pamplona', 'copyrightNotice' => '© Júlia Pamplona',
            'copyrightHolder' => ['@id' => "$B/#julia"], 'license' => "$B/termos", 'acquireLicensePage' => $B . site_path('/contacto'),
        ];
    }
    require_once __DIR__ . '/services.php';
    $services = [];
    foreach (array_keys(SITE_SERVICES) as $slug) {
        $svc = services_get($slug, $portfolio);
        $url = services_url($slug);
        $services[] = ['@type' => 'Offer', 'url' => $url, 'itemOffered' => ['@type' => 'Service', '@id' => "$url#servico", 'name' => $svc['name'],
            'description' => $svc['description'], 'url' => $url, 'areaServed' => ['Lisboa', 'Margem Sul']]];
    }
    $areas = [['@type' => 'City', 'name' => 'Lisboa', 'alternateName' => 'Lisbon'], ['@type' => 'Place', 'name' => 'Margem Sul'],
              ['@type' => 'City', 'name' => 'Almada'], ['@type' => 'City', 'name' => 'Sesimbra'], ['@type' => 'City', 'name' => 'Setúbal'], ['@type' => 'Country', 'name' => 'Portugal']];
    $title = $en ? SITE_TITLE_EN : SITE_TITLE;
    $desc = $en ? SITE_DESCRIPTION_EN : SITE_DESCRIPTION;
    return ['@context' => 'https://schema.org', '@graph' => [
        ['@type' => 'ProfessionalService', '@id' => "$B/#business", 'name' => 'Júlia Pamplona Fotografia',
         'alternateName' => ['Júlia Pamplona Photography', 'Júlia Pamplona - Fotografia', 'juliapamplona.photo'],
         'description' => $desc, 'slogan' => $en ? 'Photography with feeling' : 'Fotografia com sentimento', 'url' => "$B/", 'logo' => "$B/assets/favicon.svg", 'image' => $hero,
         'founder' => ['@id' => "$B/#julia"], 'employee' => ['@id' => "$B/#julia"],
         'address' => ['@type' => 'PostalAddress', 'addressLocality' => 'Lisboa', 'addressRegion' => 'Lisboa', 'addressCountry' => 'PT'],
         'areaServed' => $areas,
         'knowsLanguage' => ['pt', 'en'], 'priceRange' => $en ? 'Quote on request' : 'Sob orçamento', 'currenciesAccepted' => 'EUR',
         'contactPoint' => ['@type' => 'ContactPoint', 'contactType' => $en ? 'Quotes and bookings' : 'Orçamentos e marcações', 'url' => $B . site_path('/pedir-orcamento'), 'availableLanguage' => ['Portuguese', 'English']],
         'potentialAction' => ['@type' => 'CommunicateAction', 'name' => $en ? 'Get a quote' : 'Pedir orçamento', 'target' => $B . site_path('/pedir-orcamento')],
         'sameAs' => $profiles,
         'hasOfferCatalog' => ['@type' => 'OfferCatalog', 'name' => $en ? 'Photo sessions' : 'Sessões fotográficas', 'itemListElement' => $services]],
        ['@type' => 'Person', '@id' => "$B/#julia", 'name' => 'Júlia Pamplona', 'jobTitle' => $en ? 'Photographer' : 'Fotógrafa', 'worksFor' => ['@id' => "$B/#business"],
         'url' => $B . site_path('/sobre'), 'sameAs' => $profiles, 'knowsLanguage' => ['pt', 'en'],
         'knowsAbout' => $en
            ? ['Restaurant photography', 'Food photography', 'Wedding photography', 'Couple photography', 'Portrait photography', 'Brand photography']
            : ['Fotografia de restaurantes', 'Fotografia de comida', 'Fotografia de casamento', 'Fotografia de casal', 'Retrato', 'Identidade visual']],
        ['@type' => 'WebSite', '@id' => "$B/#website", 'url' => "$B/", 'name' => 'Júlia Pamplona — Fotografia', 'inLanguage' => ['pt-PT', 'en'], 'publisher' => ['@id' => "$B/#business"]],
        ['@type' => 'WebPage', '@id' => "$home#webpage", 'url' => $home, 'name' => $title, 'description' => $desc, 'inLanguage' => $en ? 'en' : 'pt-PT',
         'isPartOf' => ['@id' => "$B/#website"], 'about' => ['@id' => "$B/#business"], 'primaryImageOfPage' => ['@type' => 'ImageObject', 'url' => $hero],
         'hasPart' => ['@id' => "$home#trabalho"]],
        ['@type' => 'ImageGallery', '@id' => "$home#trabalho", 'name' => $en ? 'Portfolio of Júlia Pamplona' : 'Portefólio de Júlia Pamplona', 'url' => "$home#trabalho", 'isPartOf' => ['@id' => "$home#webpage"],
         'author' => ['@id' => "$B/#julia"], 'copyrightHolder' => ['@id' => "$B/#julia"], 'associatedMedia' => $images],
    ]];
}

function site_json(array $data): string {
    return json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG);
}

/** The home page for crawlers: Painel texts applied, gallery and JSON-LD filled in. */
function site_home_html(): string {
    $portfolio = site_portfolio();
    $doc = site_dom($portfolio);
    $xp = new DOMXPath($doc);
    $set = function (string $query, string $attr, string $value) use ($xp) { foreach ($xp->query($query) as $n) $n->setAttribute($attr, $value); };
    foreach (site_mark_attrs($portfolio) as $k => $val) $doc->documentElement->setAttribute($k, $val);
    $en = site_lang() === 'en';
    $pageTitle = $en ? SITE_TITLE_EN : SITE_TITLE;
    $pageDesc = $en ? SITE_DESCRIPTION_EN : SITE_DESCRIPTION;
    $title = $xp->query('//title')->item(0);
    if ($title) $title->nodeValue = $pageTitle;
    $set("//meta[@name='description']", 'content', $pageDesc);
    $set("//meta[@property='og:title']", 'content', $pageTitle);
    $set("//meta[@property='og:description']", 'content', $pageDesc);
    $set("//meta[@name='twitter:title']", 'content', $pageTitle);
    $set("//meta[@name='twitter:description']", 'content', $pageDesc);
    site_home_languages($doc, $xp);
    if (!empty($portfolio['heroImage'])) {
        $hero = site_abs($portfolio['heroImage']);
        $set("//meta[@property='og:image']", 'content', $hero);
        $set("//meta[@name='twitter:image']", 'content', $hero);
        $set("//link[@rel='preload'][@as='image']", 'href', '/' . ltrim($portfolio['heroImage'], '/'));
    }
    foreach ($xp->query("//script[@type='application/ld+json']") as $ld) $ld->nodeValue = '';
    $ld = $xp->query("//script[@type='application/ld+json']")->item(0);
    if ($ld) $ld->appendChild($doc->createTextNode(site_json(site_jsonld($portfolio))));

    // Stories: gallery photos that belong to one open it; the nav and hero point to them.
    $storyOf = [];
    $stories = store_published_stories($portfolio);
    foreach ($stories as $st) foreach ($st['resolved'] as $proj) $storyOf[$proj['id']] ??= $st['slug'];
    if (!$stories) {
        foreach (iterator_to_array($xp->query('//a[@data-stories-link]')) as $a) $a->parentNode->removeChild($a);
    } else {
        $cta = $xp->query("//a[contains(concat(' ',@class,' '),' hero-cta-stories ')]")->item(0);
        if ($cta && empty($portfolio['pageCopy']['.hero-cta-stories'])) {
            $cta->setAttribute('href', '/historias');
            $cta->firstChild->nodeValue = tr('Ver histórias ', 'See the stories ');
            $keep = $xp->query('.//*[@data-keep]', $cta)->item(0);
            if ($keep) $keep->nodeValue = '↗';
        }
    }

    // Gallery cards in the HTML itself (script.js rebuilds them with the same markup).
    $gallery = $xp->query("//*[@id='gallery']")->item(0);
    if ($gallery) {
        $labels = [];
        foreach ($portfolio['categories'] ?? [] as $c) $labels[$c['id'] ?? ''] = site_category_label((string)($c['id'] ?? ''), (string)($c['label'] ?? ''));
        foreach ($portfolio['projects'] ?? [] as $i => $p) {
            if (($p['visible'] ?? true) === false || ($p['gallery'] ?? true) === false) continue;
            $story = $storyOf[$p['id'] ?? ''] ?? null;
            $card = $doc->createElement($story ? 'a' : 'button');
            if ($story) { $card->setAttribute('href', '/historias/' . $story); $card->setAttribute('data-story', $story); }
            else $card->setAttribute('type', 'button');
            $card->setAttribute('class', 'photo-card reveal' . (($p['layout'] ?? '') === 'tall' ? ' card-tall' : '') . (($p['layout'] ?? '') === 'wide' ? ' card-wide' : ''));
            $card->setAttribute('aria-label', site_photo_text($p, 'title') . ', ' . ($labels[$p['category'] ?? ''] ?? ''));
            $img = $doc->createElement('img');
            $img->setAttribute('src', (string)($p['image'] ?? ''));
            $img->setAttribute('alt', site_photo_text($p, 'alt'));
            $img->setAttribute('loading', $i < 2 ? 'eager' : 'lazy');
            $img->setAttribute('decoding', 'async');
            $overlay = $doc->createElement('span');
            $overlay->setAttribute('class', 'photo-overlay');
            $overlay->appendChild($doc->createElement('span'))->appendChild($doc->createTextNode(site_photo_text($p, 'title')));
            $overlay->appendChild($doc->createElement('small'))->appendChild($doc->createTextNode(site_photo_text($p, 'note')));
            $card->appendChild($img);
            $card->appendChild($overlay);
            if ($story) {
                $tag = $doc->createElement('span', tr('História', 'Story'));
                $tag->setAttribute('class', 'photo-story-tag');
                $card->appendChild($tag);
            }
            $gallery->appendChild($card);
        }
    }
    // Styles and scripts carry a version from their own file, so a published change reaches browsers at once
    // (they keep these files for a week).
    foreach ($xp->query('//link[@rel="stylesheet"][@href] | //script[@src]') as $n) {
        $attr = $n->hasAttribute('src') ? 'src' : 'href';
        $file = ltrim((string)parse_url($n->getAttribute($attr), PHP_URL_PATH), '/');
        if ($file !== '' && !str_contains($file, '..') && preg_match('/\.(css|js)$/', $file) && is_file(store_repo_root() . '/' . $file)) {
            $n->setAttribute($attr, (str_starts_with($n->getAttribute($attr), '/') ? '/' : '') . $file . '?v=' . substr(md5((string)filemtime(store_repo_root() . '/' . $file)), 0, 8));
        }
    }
    if ($en) site_root_paths($xp);
    foreach (iterator_to_array($doc->childNodes) as $n) if ($n instanceof DOMProcessingInstruction) $doc->removeChild($n);
    return "<!doctype html>\n" . $doc->saveHTML($doc->documentElement) . "\n";
}

/** Both languages in the home page head: hreflang, canonical and og:url/og:locale; in English, absolute asset paths. */
function site_home_languages(DOMDocument $doc, DOMXPath $xp): void {
    $en = site_lang() === 'en';
    $path = site_path('/');
    $head = $xp->query('//head')->item(0);
    if (!$head) return;
    foreach ($xp->query("//link[@rel='canonical']") as $n) $n->setAttribute('href', SITE_URL . $path);
    foreach ($xp->query("//meta[@property='og:url']") as $n) $n->setAttribute('content', SITE_URL . $path);
    foreach ($xp->query("//meta[@property='og:locale']") as $n) $n->setAttribute('content', $en ? 'en_GB' : 'pt_PT');
    $alt = $doc->createElement('meta');
    $alt->setAttribute('property', 'og:locale:alternate');
    $alt->setAttribute('content', $en ? 'pt_PT' : 'en_GB');
    $head->appendChild($alt);
    foreach ([['pt-PT', '/'], ['en', '/en/'], ['x-default', '/']] as [$lang, $href]) {
        $link = $doc->createElement('link');
        $link->setAttribute('rel', 'alternate');
        $link->setAttribute('hreflang', $lang);
        $link->setAttribute('href', SITE_URL . $href);
        $head->appendChild($link);
    }
    if (!$en) return;
    foreach ($xp->query("//meta[@property='og:image:alt']") as $n) $n->setAttribute('content', 'Couple embracing at sunset by the sea, photographed by Júlia Pamplona');
    foreach (iterator_to_array($xp->query("//link[@type='text/markdown']")) as $n) $n->parentNode->removeChild($n);   // the Markdown is Portuguese
}

/** Under /en/, paths like "styles.css", "assets/…" and "photo.php?f=…" must start at the root. */
function site_root_paths(DOMXPath $xp): void {
    foreach ($xp->query('//*[@src or @href]') as $n) foreach (['src', 'href'] as $attr) {
        $v = $n->getAttribute($attr);
        if ($v !== '' && !preg_match('#^(https?:|/|\#|mailto:|data:)#', $v)) $n->setAttribute($attr, '/' . $v);
    }
}
