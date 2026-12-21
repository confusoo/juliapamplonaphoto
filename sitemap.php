<?php
// sitemap.xml, with the portfolio photos as image entries (Google Images).
require_once __DIR__ . '/admin/lib/site.php';
header('Content-Type: application/xml; charset=utf-8');
header('Cache-Control: no-cache, max-age=0');
header('X-LiteSpeed-Cache-Control: no-cache');
$e = fn($s) => htmlspecialchars((string)$s, ENT_XML1 | ENT_QUOTES, 'UTF-8');
$data = @filemtime(store_dir() . '/portfolio.json') ?: time();
$home = date('Y-m-d', max($data, (int)@filemtime(__DIR__ . '/index.html')));
$pages = [
    ['/', $home, 'weekly', '1.0'],
    ['/fotografia-restaurantes', $home, 'weekly', '0.9'],
    ['/casamentos-e-casais', $home, 'monthly', '0.8'],
    ['/retratos', $home, 'monthly', '0.8'],
    ['/identidade-visual', $home, 'monthly', '0.8'],
    ['/sobre', $home, 'monthly', '0.8'],
    ['/contacto', $home, 'monthly', '0.8'],
    ['/pedir-orcamento', $home, 'monthly', '0.7'],
    ['/en/', $home, 'weekly', '1.0'],
    ['/en/restaurant-photography-lisbon', $home, 'weekly', '0.9'],
    ['/en/wedding-photographer-lisbon', $home, 'monthly', '0.8'],
    ['/en/portrait-photographer-lisbon', $home, 'monthly', '0.8'],
    ['/en/brand-photography-lisbon', $home, 'monthly', '0.8'],
    ['/en/about', $home, 'monthly', '0.8'],
    ['/en/contact', $home, 'monthly', '0.8'],
    ['/en/quote', $home, 'monthly', '0.7'],
    ['/termos', date('Y-m-d', (int)@filemtime(__DIR__ . '/termos.html') ?: time()), 'yearly', '0.3'],
];
$stories = store_published_stories(site_portfolio());
if ($stories) $pages[] = ['/historias', $home, 'weekly', '0.9'];
foreach ($stories as $st) $pages[] = ['/historias/' . $st['slug'], substr((string)($st['updated'] ?? ''), 0, 10) ?: $home, 'monthly', '0.8', array_merge($st['resolved'], $st['resolvedMore'])];
echo '<?xml version="1.0" encoding="UTF-8"?>' . "\n";
echo '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9" xmlns:image="http://www.google.com/schemas/sitemap-image/1.1" xmlns:xhtml="http://www.w3.org/1999/xhtml">' . "\n";
foreach ($pages as $row) {
    [$path, $mod, $freq, $prio] = $row;
    echo "  <url>\n    <loc>" . $e(SITE_URL . $path) . "</loc>\n    <lastmod>$mod</lastmod>\n    <changefreq>$freq</changefreq>\n    <priority>$prio</priority>\n";
    // Each page and its translation point at each other (hreflang).
    if ($alt = site_alternates($path)) {
        foreach ([['pt-PT', $alt['pt']], ['en', $alt['en']], ['x-default', $alt['pt']]] as [$hl, $p]) echo '    <xhtml:link rel="alternate" hreflang="' . $hl . '" href="' . $e(SITE_URL . $p) . "\"/>\n";
    }
    if ($path === '/' || $path === '/en/') {
        try { $photos = site_photos(); } catch (Throwable $t) { $photos = []; }
        $portfolio = site_portfolio();
        $extra = array_filter([$portfolio['heroImage'] ?? '', $portfolio['aboutImage'] ?? '']);
        $seen = [];
        foreach (array_merge(array_map(fn($x) => site_abs($x), $extra), array_column($photos, 'image')) as $img) {
            if (isset($seen[$img])) continue;
            $seen[$img] = true;
            echo "    <image:image><image:loc>" . $e($img) . "</image:loc></image:image>\n";
        }
    }
    foreach ($row[4] ?? [] as $proj) echo "    <image:image><image:loc>" . $e(site_abs((string)(($proj['imageLarge'] ?? '') ?: $proj['image']))) . "</image:loc></image:image>\n";
    echo "  </url>\n";
}
echo "</urlset>\n";
