<?php
// Visit counts for the Painel's "Números": per day, page and source. No cookies,
// no IP addresses, nothing per person — only totals. Bots are not counted.
require_once __DIR__ . '/store.php';

const STATS_KEEP_DAYS = 400;
const STATS_BOTS = '/bot|crawl|spider|slurp|preview|facebookexternalhit|embedly|curl|wget|python|http|headless|lighthouse|monitor|scan/i';

/** Where the visit came from: ?ref= / ?utm_source=, else the other site's host, else "direto". */
function stats_source(array $get, string $referer, string $host): string {
    $tag = (string)($get['ref'] ?? $get['utm_source'] ?? '');
    if ($tag !== '') return 'tag:' . substr(strtolower(preg_replace('/[^a-zA-Z0-9._-]/', '', $tag)), 0, 30);
    $from = strtolower((string)parse_url($referer, PHP_URL_HOST));
    if ($from === '' || $from === strtolower($host) || $from === 'www.' . strtolower($host)) return 'direto';
    foreach (['instagram' => 'instagram', 'google' => 'google', 'facebook' => 'facebook', 'linkedin' => 'linkedin', 'behance' => 'behance', 'bing' => 'bing', 'chatgpt' => 'chatgpt', 'perplexity' => 'perplexity'] as $needle => $name) {
        if (str_contains($from, $needle)) return $name;
    }
    return substr(preg_replace('/^www\./', '', $from), 0, 40);
}

/** Count one page view (call from public pages). Never throws. */
function stats_hit(string $page, ?string $event = null): void {
    try {
        if (getenv('PAINEL_NO_STATS')) return;
        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'GET' && $event === null) return;
        $ua = (string)($_SERVER['HTTP_USER_AGENT'] ?? '');
        if ($ua === '' || preg_match(STATS_BOTS, $ua)) return;
        if (($_SERVER['HTTP_PURPOSE'] ?? '') === 'prefetch' || ($_SERVER['HTTP_SEC_PURPOSE'] ?? '') !== '' ) return;
        $internal = strtolower((string)parse_url((string)($_SERVER['HTTP_REFERER'] ?? ''), PHP_URL_HOST)) === strtolower((string)($_SERVER['HTTP_HOST'] ?? ''));
        stats_record($page, $event, $internal ? null : stats_source($_GET, (string)($_SERVER['HTTP_REFERER'] ?? ''), (string)($_SERVER['HTTP_HOST'] ?? '')));
    } catch (Throwable $e) {
        error_log('stats: ' . $e->getMessage());
    }
}

/** $source null = a click from another page of the site (not a new arrival). */
function stats_record(string $page, ?string $event, ?string $source, ?int $now = null): void {
    $now ??= time();
    $day = gmdate('Y-m-d', $now);
    $page = substr(preg_replace('#[^a-z0-9/_-]#', '', strtolower($page)), 0, 80) ?: '/';
    $lock = fopen(store_dir() . '/.stats.lock', 'c');
    if (!$lock || !flock($lock, LOCK_EX)) return;
    try {
        $path = store_dir() . '/stats.json';
        $data = json_decode((string)@file_get_contents($path), true);
        if (!is_array($data)) $data = [];
        $d = &$data[$day];
        if ($event) $d['events'][$event] = ($d['events'][$event] ?? 0) + 1;
        else {
            $d['pages'][$page] = ($d['pages'][$page] ?? 0) + 1;
            if ($source !== null) $d['sources'][$source] = ($d['sources'][$source] ?? 0) + 1;
        }
        unset($d);
        $cut = gmdate('Y-m-d', $now - STATS_KEEP_DAYS * 86400);
        foreach (array_keys($data) as $k) if ($k < $cut) unset($data[$k]);
        store_write_json($path, $data);
    } finally {
        flock($lock, LOCK_UN);
        fclose($lock);
    }
}

/** Totals for the last $days days. */
function stats_summary(int $days = 30, ?int $now = null): array {
    $now ??= time();
    $data = json_decode((string)@file_get_contents(store_dir() . '/stats.json'), true);
    $data = is_array($data) ? $data : [];
    $from = gmdate('Y-m-d', $now - ($days - 1) * 86400);
    $sum = ['days' => $days, 'views' => 0, 'arrivals' => 0, 'pages' => [], 'sources' => [], 'events' => []];
    foreach ($data as $day => $d) {
        if ($day < $from) continue;
        foreach ($d['pages'] ?? [] as $k => $n) { $sum['pages'][$k] = ($sum['pages'][$k] ?? 0) + $n; $sum['views'] += $n; }
        foreach ($d['sources'] ?? [] as $k => $n) { $sum['sources'][$k] = ($sum['sources'][$k] ?? 0) + $n; $sum['arrivals'] += $n; }
        foreach ($d['events'] ?? [] as $k => $n) $sum['events'][$k] = ($sum['events'][$k] ?? 0) + $n;
    }
    arsort($sum['pages']);
    arsort($sum['sources']);
    $sum['pages'] = array_slice($sum['pages'], 0, 15, true);
    $sum['sources'] = array_slice($sum['sources'], 0, 12, true);
    return $sum;
}
