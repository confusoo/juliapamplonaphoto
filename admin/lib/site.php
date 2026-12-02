<?php
// The public site as data, for agents and the extra pages: index.html with the
// Painel's texts applied, the live gallery, a Markdown rendering and site facts.
require_once __DIR__ . '/store.php';

const SITE_URL = 'https://juliapamplonaphoto.com';
const SITE_NAME = 'Júlia Pamplona — Fotografia';
const SITE_INSTAGRAM = 'https://www.instagram.com/juliapamplona.photo/';
const SITE_BEHANCE = 'https://www.behance.net/jliamoraes2';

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
/** index.html as a DOM, with the Painel's texts, links and photos applied. */
function site_dom(?array $portfolio = null): DOMDocument {
    $portfolio ??= site_portfolio();
    $html = (string)file_get_contents(store_repo_root() . '/index.html');
    $doc = new DOMDocument();
    libxml_use_internal_errors(true);
    $doc->loadHTML('<?xml encoding="utf-8"?>' . $html, LIBXML_NOERROR | LIBXML_NOWARNING);
    libxml_clear_errors();
    $xp = new DOMXPath($doc);
    foreach ((array)($portfolio['pageCopy'] ?? []) as $selector => $entry) {
        if (!is_array($entry)) continue;
        $query = site_css_to_xpath((string)$selector);
        if (!$query) continue;
        foreach ($xp->query($query) ?: [] as $node) {
            if (isset($entry['text']) && is_string($entry['text']) && trim($entry['text']) !== '') site_write_text($doc, $node, $entry['text']);
            if (isset($entry['href']) && preg_match('#^https://[^\s"\'<>]+$#', (string)$entry['href']) && $node->nodeName === 'a') $node->setAttribute('href', $entry['href']);
        }
    }
    $hero = $xp->query("//img[contains(@class,'hero-image')]")->item(0);
    if ($hero && !empty($portfolio['heroImage'])) { $hero->setAttribute('src', $portfolio['heroImage']); $hero->setAttribute('alt', (string)($portfolio['heroAlt'] ?? $hero->getAttribute('alt'))); }
    $about = $xp->query("//div[contains(@class,'about-image')]/img")->item(0);
    if ($about && !empty($portfolio['aboutImage'])) { $about->setAttribute('src', $portfolio['aboutImage']); $about->setAttribute('alt', (string)($portfolio['aboutAlt'] ?? $about->getAttribute('alt'))); }
    return $doc;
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
            } else $node->appendChild($doc->createTextNode($part));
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
        if (($p['visible'] ?? true) === false) continue;
        if ($category !== '' && ($p['category'] ?? '') !== $category) continue;
        $out[] = [
            'title' => (string)($p['title'] ?? ''),
            'caption' => (string)($p['note'] ?? ''),
            'category' => (string)($p['category'] ?? ''),
            'categoryLabel' => (string)($labels[$p['category'] ?? ''] ?? ''),
            'description' => (string)($p['alt'] ?? ''),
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
        'language' => 'pt-PT',
        'contact' => [
            'preferred' => 'Instagram (mensagem direta)',
            'instagram' => $insta ? $insta->getAttribute('href') : SITE_INSTAGRAM,
            'page' => SITE_URL . '/contacto',
        ],
        'profiles' => [$insta ? $insta->getAttribute('href') : SITE_INSTAGRAM, SITE_BEHANCE],
        'pages' => [
            'home' => SITE_URL . '/', 'about' => SITE_URL . '/sobre', 'contact' => SITE_URL . '/contacto',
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
    $lines[] = '## Perfis';
    $lines[] = '';
    foreach (site_info($doc)['profiles'] as $url) $lines[] = "- $url";
    return site_md_tidy($lines);
}

function site_md_tidy(array $lines): string {
    $text = implode("\n", $lines);
    $text = preg_replace("/\n{3,}/", "\n\n", $text);
    return trim($text) . "\n";
}
