<?php
// Visit counts for the Painel's "Números": per day, page, source and kind of device.
// No cookies, no IP addresses, nothing per person — only totals. Bots, link previews
// and the Painel's own users (Júlia, Gustavo) are not counted.
require_once __DIR__ . '/db.php';

const STATS_KEEP_DAYS = 800;
const STATS_BOTS = '/bot|crawl|spider|slurp|preview|facebookexternalhit|embedly|curl|wget|python|http|headless|lighthouse|monitor|scan/i';
// Apps that open a link only to draw its preview (a proposal sent by WhatsApp is not "seen" yet).
const STATS_PREVIEWS = '/whatsapp|telegram|slack|discord|skype|teams|outlook|iframely|vkshare|google-safety|googleimageproxy|yahoo|applebot|embed|okhttp|go-http|java\//i';

function stats_is_bot(string $ua): bool {
    return $ua === '' || preg_match(STATS_BOTS, $ua) === 1 || preg_match(STATS_PREVIEWS, $ua) === 1;
}

/** Where the visit came from: ?ref= / ?utm_source=, else the other site's host, else "direto". */
function stats_source(array $get, string $referer, string $host): string {
    $tag = (string)($get['ref'] ?? $get['utm_source'] ?? '');
    if ($tag !== '') return 'tag:' . substr(strtolower(preg_replace('/[^a-zA-Z0-9._-]/', '', $tag)), 0, 30);
    $from = strtolower((string)parse_url($referer, PHP_URL_HOST));
    if ($from === '' || $from === strtolower($host) || $from === 'www.' . strtolower($host)) return 'direto';
    foreach (['instagram' => 'instagram', 'google' => 'google', 'facebook' => 'facebook', 'linkedin' => 'linkedin', 'behance' => 'behance', 'bing' => 'bing', 'chatgpt' => 'chatgpt', 'perplexity' => 'perplexity', 'pinterest' => 'pinterest', 'whatsapp' => 'whatsapp', 'tiktok' => 'tiktok'] as $needle => $name) {
        if (str_contains($from, $needle)) return $name;
    }
    return substr(preg_replace('/^www\./', '', $from), 0, 40);
}

function stats_device(string $ua): string {
    if (preg_match('/iPad|Tablet|PlayBook|Silk|Kindle/i', $ua) || (stripos($ua, 'Android') !== false && stripos($ua, 'Mobile') === false)) return 'tablet';
    if (preg_match('/Mobi|iPhone|iPod|Android|IEMobile|Opera Mini/i', $ua)) return 'mobile';
    return 'desktop';
}

/** Count one page view or event (call from public pages). Never throws. */
function stats_hit(string $page, ?string $event = null): void {
    try {
        if (getenv('PAINEL_NO_STATS')) return;
        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'GET' && $event === null) return;
        $ua = (string)($_SERVER['HTTP_USER_AGENT'] ?? '');
        if (stats_is_bot($ua)) return;
        if (($_SERVER['HTTP_PURPOSE'] ?? '') === 'prefetch' || ($_SERVER['HTTP_SEC_PURPOSE'] ?? '') !== '') return;
        if (isset($_COOKIE['painel']) || isset($_COOKIE['painel_lembrar'])) return;   // Júlia or Gustavo looking at the site
        $internal = strtolower((string)parse_url((string)($_SERVER['HTTP_REFERER'] ?? ''), PHP_URL_HOST)) === strtolower((string)($_SERVER['HTTP_HOST'] ?? ''));
        stats_record($page, $event, $internal ? null : stats_source($_GET, (string)($_SERVER['HTTP_REFERER'] ?? ''), (string)($_SERVER['HTTP_HOST'] ?? '')), null, stats_device($ua));
    } catch (Throwable $e) {
        error_log('stats: ' . $e->getMessage());
    }
}

/** $source null = a click from another page of the site (not a new arrival). */
function stats_record(string $page, ?string $event, ?string $source, ?int $now = null, string $device = ''): void {
    $day = gmdate('Y-m-d', $now ?? time());
    $page = substr(preg_replace('#[^a-z0-9/_-]#', '', strtolower($page)), 0, 120) ?: '/';
    $device = in_array($device, ['mobile', 'tablet', 'desktop'], true) ? $device : '';
    if ($event) {
        db_bump('hits', ['day' => $day, 'kind' => 'event', 'name' => substr(preg_replace('/[^a-z0-9_-]/', '', strtolower($event)), 0, 40), 'extra' => $page, 'device' => $device]);
        return;
    }
    db_bump('hits', ['day' => $day, 'kind' => 'view', 'name' => $page, 'extra' => '', 'device' => $device]);
    if ($source !== null) db_bump('hits', ['day' => $day, 'kind' => 'arrival', 'name' => substr($source, 0, 120), 'extra' => $page, 'device' => $device]);
}

function stats_expire(?int $now = null): int {
    return db_q('DELETE FROM hits WHERE day < ?', [gmdate('Y-m-d', ($now ?? time()) - STATS_KEEP_DAYS * 86400)])->rowCount();
}

/** Totals for the last $days days (kept for older callers). */
function stats_summary(int $days = 30, ?int $now = null): array {
    $now ??= time();
    $from = gmdate('Y-m-d', $now - ($days - 1) * 86400);
    $sum = ['days' => $days, 'views' => 0, 'arrivals' => 0, 'pages' => [], 'sources' => [], 'events' => []];
    foreach (db_all('SELECT kind, name, SUM(n) AS n FROM hits WHERE day >= ? GROUP BY kind, name', [$from]) as $r) {
        $n = (int)$r['n'];
        if ($r['kind'] === 'view') { $sum['pages'][$r['name']] = $n; $sum['views'] += $n; }
        elseif ($r['kind'] === 'arrival') { $sum['sources'][$r['name']] = $n; $sum['arrivals'] += $n; }
        elseif ($r['kind'] === 'event') $sum['events'][$r['name']] = $n;
    }
    arsort($sum['pages']);
    arsort($sum['sources']);
    $sum['pages'] = array_slice($sum['pages'], 0, 15, true);
    $sum['sources'] = array_slice($sum['sources'], 0, 12, true);
    return $sum;
}

/**
 * Everything "Números" draws for the last $days days, plus the period before for comparison.
 * series: one entry per day {day, views, arrivals, requests}.
 */
function stats_report(int $days = 30, ?int $now = null): array {
    $days = max(7, min(365, $days));
    $now ??= time();
    $from = gmdate('Y-m-d', $now - ($days - 1) * 86400);
    $prevFrom = gmdate('Y-m-d', $now - (2 * $days - 1) * 86400);
    $series = [];
    for ($i = $days - 1; $i >= 0; $i--) {
        $d = gmdate('Y-m-d', $now - $i * 86400);
        $series[$d] = ['day' => $d, 'views' => 0, 'arrivals' => 0, 'requests' => 0];
    }
    foreach (db_all('SELECT day, kind, name, SUM(n) AS n FROM hits WHERE day >= ? GROUP BY day, kind, name', [$from]) as $r) {
        $d = substr((string)$r['day'], 0, 10);
        if (!isset($series[$d])) continue;
        if ($r['kind'] === 'view') $series[$d]['views'] += (int)$r['n'];
        elseif ($r['kind'] === 'arrival') $series[$d]['arrivals'] += (int)$r['n'];
        elseif ($r['kind'] === 'event' && $r['name'] === 'pedido') $series[$d]['requests'] += (int)$r['n'];
    }
    $top = fn(string $kind, string $col, int $limit) => array_map(fn($r) => ['name' => $r['k'], 'n' => (int)$r['n']],
        db_all("SELECT $col AS k, SUM(n) AS n FROM hits WHERE kind = ? AND day >= ? GROUP BY $col ORDER BY n DESC LIMIT $limit", [$kind, $from]));
    $totals = function (string $a, ?string $b = null) {
        $p = $b ? [$a, $b] : [$a];
        $rows = db_all('SELECT kind, name, SUM(n) AS n FROM hits WHERE day >= ?' . ($b ? ' AND day < ?' : '') . ' GROUP BY kind, name', $p);
        $t = ['views' => 0, 'arrivals' => 0, 'requests' => 0, 'formViews' => 0];
        foreach ($rows as $r) {
            if ($r['kind'] === 'view') { $t['views'] += (int)$r['n']; if ($r['name'] === '/pedir-orcamento' || $r['name'] === '/en/quote') $t['formViews'] += (int)$r['n']; }
            elseif ($r['kind'] === 'arrival') $t['arrivals'] += (int)$r['n'];
            elseif ($r['kind'] === 'event' && $r['name'] === 'pedido') $t['requests'] += (int)$r['n'];
        }
        return $t;
    };
    $landing = array_map(fn($r) => ['source' => $r['name'], 'page' => $r['extra'], 'n' => (int)$r['n']],
        db_all("SELECT name, extra, SUM(n) AS n FROM hits WHERE kind = 'arrival' AND day >= ? GROUP BY name, extra ORDER BY n DESC LIMIT 12", [$from]));
    $devices = [];
    foreach (db_all("SELECT device, SUM(n) AS n FROM hits WHERE kind = 'view' AND day >= ? GROUP BY device", [$from]) as $r) $devices[$r['device'] ?: 'outro'] = (int)$r['n'];
    $events = [];
    foreach (db_all("SELECT name, SUM(n) AS n FROM hits WHERE kind = 'event' AND day >= ? GROUP BY name", [$from]) as $r) $events[$r['name']] = (int)$r['n'];
    $servicePages = [];
    foreach (db_all("SELECT name, SUM(n) AS n FROM hits WHERE kind = 'view' AND day >= ? AND name IN ('/fotografia-restaurantes', '/casamentos-e-casais', '/retratos', '/identidade-visual') GROUP BY name", [$from]) as $r) $servicePages[$r['name']] = (int)$r['n'];
    return [
        'days' => $days,
        'series' => array_values($series),
        'totals' => $totals($from),
        'previous' => $totals($prevFrom, $from),
        'pages' => $top('view', 'name', 15),
        'sources' => $top('arrival', 'name', 12),
        'landing' => $landing,
        'devices' => $devices,
        'events' => $events,
        'servicePages' => $servicePages,
    ];
}
