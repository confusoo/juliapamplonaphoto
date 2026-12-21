<?php
// Content store for the Painel.
// Lives outside the web root so GitHub deploys never touch it. Every write is a
// small operation applied under an exclusive lock and saved atomically.

const STORE_ID_PATTERN = '/^[a-z0-9][a-z0-9-]{0,79}$/';
// titleEn, noteEn, altEn: the same texts for the English site (/en/); empty = the Portuguese ones.
const STORE_EDITABLE = ['title', 'note', 'category', 'alt', 'layout', 'titleEn', 'noteEn', 'altEn'];
const STORE_LAYOUTS = ['', 'tall', 'wide'];
const STORE_TRASH_DAYS = 30;
const STORE_FEATURES = ['hero' => 'heroImage', 'about' => 'aboutImage'];
const STORE_COPY_MAX_KEYS = 200;
const STORE_COLOR_PATTERN = '/^#[0-9a-f]{6}$/';
const STORE_MARKS = ['asterisco', 'asterisco6', 'brilho', 'estrela', 'flor', 'coracao', 'circulo', 'onda', 'nenhum'];   // same list as page-copy.js

/** heroImage -> heroAlt, aboutImage -> aboutAlt (the keys script.js reads). */
function store_alt_key(string $imageKey): string { return str_replace('Image', 'Alt', $imageKey); }

$GLOBALS['store_dir_cache'] = null;

function store_reset_cache(): void { $GLOBALS['store_dir_cache'] = null; }

function store_repo_root(): string { return dirname(__DIR__, 2); }

/** Absolute path of the data folder; creates it (and photos/, trash/) if missing. */
function store_dir(): string {
    if ($GLOBALS['store_dir_cache']) return $GLOBALS['store_dir_cache'];
    $candidates = [];
    if (getenv('PAINEL_DATA')) {
        $candidates[] = getenv('PAINEL_DATA');
    } else {
        $candidates[] = dirname(store_repo_root()) . '/painel-data';  // outside public_html
        $candidates[] = store_repo_root() . '/painel-data';           // fallback inside, denied by .htaccess
    }
    foreach ($candidates as $dir) {
        if (!is_dir($dir) && !@mkdir($dir, 0750, true)) continue;
        if (!is_writable($dir)) continue;
        foreach (['photos', 'originals', 'trash'] as $sub) if (!is_dir("$dir/$sub")) @mkdir("$dir/$sub", 0750);
        if (str_starts_with($dir, store_repo_root() . '/') && !is_file("$dir/.htaccess")) {
            file_put_contents("$dir/.htaccess", "Require all denied\n");
        }
        return $GLOBALS['store_dir_cache'] = $dir;
    }
    throw new RuntimeException('Painel: no writable data folder');
}

function store_write_json(string $path, $data): void {
    $tmp = $path . '.tmp-' . bin2hex(random_bytes(4));
    $json = json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    if ($json === false || file_put_contents($tmp, $json) === false || !rename($tmp, $path)) {
        @unlink($tmp);
        throw new RuntimeException("Painel: could not write $path");
    }
}

/** Current portfolio; seeds from the repo's portfolio.json on first run. */
function store_read(): array {
    $path = store_dir() . '/portfolio.json';
    if (!is_file($path)) {
        $seed = json_decode((string)@file_get_contents(store_repo_root() . '/portfolio.json'), true);
        if (!is_array($seed)) $seed = ['projects' => [], 'categories' => []];
        store_write_json($path, $seed);
    }
    $data = json_decode((string)file_get_contents($path), true);
    if (!is_array($data)) throw new RuntimeException('Painel: portfolio.json is corrupt');
    $data['projects'] = array_values($data['projects'] ?? []);
    $data['categories'] = $data['categories'] ?? [];
    return $data;
}

function store_index(array $portfolio, $id): int {
    foreach ($portfolio['projects'] as $i => $p) if (($p['id'] ?? null) === $id) return $i;
    return -1;
}

function store_category_ok(array $portfolio, $id): bool {
    return in_array($id, array_column($portfolio['categories'], 'id'), true);
}

function store_clean_text($value, int $max = 300): string {
    return mb_substr(trim(preg_replace('/[\x00-\x1F\x7F]+/u', ' ', (string)$value)), 0, $max);
}

function store_purge_trash(): void {
    foreach (glob(store_dir() . '/trash/*.json') ?: [] as $file) {
        if (filemtime($file) < time() - STORE_TRASH_DAYS * 86400) @unlink($file);
    }
}

/**
 * Apply one operation. Returns ['status' => int, 'portfolio' => array, 'error' => ?string].
 * Ops: add, update, move, toggle, delete, undo.
 */
function store_apply(string $op, array $args): array {
    $lock = fopen(store_dir() . '/.lock', 'c');
    if (!$lock || !flock($lock, LOCK_EX)) return ['status' => 503, 'portfolio' => store_read(), 'error' => 'busy'];
    try {
        $p = store_read();
        [$status, $error] = store_mutate($p, $op, $args);
        if ($status === 200) {
            store_write_json(store_dir() . '/portfolio.json', $p);
            store_purge_trash();
        }
        return ['status' => $status, 'portfolio' => $p, 'error' => $error];
    } finally {
        flock($lock, LOCK_UN);
        fclose($lock);
    }
}

/** Mutates $p in place. Returns [status, error]. */
function store_mutate(array &$p, string $op, array $args): array {
    if ($op === 'undo_feature') return store_undo_feature($p, (string)($args['which'] ?? ''));
    if ($op === 'copy') return store_set_copy($p, $args);
    if ($op === 'prices') return store_set_prices($p, $args);
    if ($op === 'mark') return store_set_mark($p, $args);
    if ($op === 'story_save') return store_story_save($p, $args);
    if ($op === 'story_delete') return store_story_delete($p, (string)($args['slug'] ?? ''));
    if ($op === 'testimonials') return store_set_testimonials($p, $args);
    if ($op === 'service_copy') return store_set_service_copy($p, $args);
    $id = $args['id'] ?? null;
    if (!is_string($id) || !preg_match(STORE_ID_PATTERN, $id)) return [422, 'invalid id'];
    $i = store_index($p, $id);

    switch ($op) {
        case 'add':
            if ($i >= 0) return [200, null]; // idempotent retry
            $image = (string)($args['image'] ?? '');
            if ($image === '') return [422, 'missing image'];
            $category = store_category_ok($p, $args['category'] ?? null) ? $args['category'] : ($p['categories'][0]['id'] ?? '');
            $layout = in_array($args['layout'] ?? '', STORE_LAYOUTS, true) ? ($args['layout'] ?? '') : '';
            $only = isset($args['gallery']) && in_array($args['gallery'], [false, 0, '0', 'false'], true);
            $new = [
                'id' => $id,
                'title' => store_clean_text($args['title'] ?? 'Nova fotografia', 120) ?: 'Nova fotografia',
                'note' => store_clean_text($args['note'] ?? ''),
                'category' => $category,
                'alt' => store_clean_text($args['alt'] ?? ''),
                'image' => $image,
                'imageLarge' => (string)($args['imageLarge'] ?? '') ?: $image,
                'layout' => $layout,
                'visible' => true,
            ] + ($only ? ['gallery' => false] : []);
            // Photos uploaded for a story only live at the end, out of the gallery's order.
            if ($only) $p['projects'][] = $new; else array_unshift($p['projects'], $new);
            if ($only && ($story = (string)($args['story'] ?? '')) !== '') store_story_attach($p, $story, $id);
            return [200, null];

        case 'replace':
            if ($i < 0) return [404, 'not found'];
            $image = (string)($args['image'] ?? '');
            if ($image === '') return [422, 'missing image'];
            $large = (string)($args['imageLarge'] ?? '') ?: $image;
            $card = &$p['projects'][$i];
            $old = ['image' => $card['image'] ?? '', 'imageLarge' => $card['imageLarge'] ?? null, 'layout' => $card['layout'] ?? '', 'features' => []];
            foreach (STORE_FEATURES as $which => $key) {
                if (in_array($p[$key] ?? null, array_filter([$old['image'], $old['imageLarge']]), true)) {
                    $old['features'][$which] = ['image' => $p[$key], 'alt' => $p[store_alt_key($key)] ?? ''];
                    $p[$key] = $large;
                }
            }
            store_write_json(store_dir() . "/trash/$id.photo.json", $old + ['replacedAt' => time()]);
            $card['image'] = $image;
            $card['imageLarge'] = $large;
            if (in_array($args['layout'] ?? null, STORE_LAYOUTS, true)) $card['layout'] = $args['layout'];
            return [200, null];

        case 'undo_replace':
            if ($i < 0) return [404, 'not found'];
            $file = store_dir() . "/trash/$id.photo.json";
            if (!is_file($file)) return [404, 'nothing to undo'];
            $old = json_decode((string)file_get_contents($file), true);
            if (!is_array($old) || empty($old['image'])) return [404, 'nothing to undo'];
            $card = &$p['projects'][$i];
            $card['image'] = $old['image'];
            if ($old['imageLarge']) $card['imageLarge'] = $old['imageLarge']; else unset($card['imageLarge']);
            $card['layout'] = $old['layout'] ?? '';
            foreach ($old['features'] ?? [] as $which => $f) {
                $key = STORE_FEATURES[$which] ?? null;
                if ($key) { $p[$key] = $f['image']; $p[store_alt_key($key)] = $f['alt']; }
            }
            unlink($file);
            return [200, null];

        case 'set_feature':
            if ($i < 0) return [404, 'not found'];
            $key = STORE_FEATURES[$args['which'] ?? ''] ?? null;
            if (!$key) return [422, 'invalid feature'];
            $card = $p['projects'][$i];
            store_write_json(store_dir() . '/trash/feature-' . $args['which'] . '.json', ['image' => $p[$key] ?? '', 'alt' => $p[store_alt_key($key)] ?? '', 'at' => time()]);
            $p[$key] = ($card['imageLarge'] ?? '') ?: $card['image'];
            $p[store_alt_key($key)] = $card['alt'] ?? '';
            return [200, null];

        case 'update':
            if ($i < 0) return [404, 'not found'];
            $fields = is_array($args['fields'] ?? null) ? $args['fields'] : [];
            foreach ($fields as $key => $value) {
                if (!in_array($key, STORE_EDITABLE, true)) continue;
                if ($key === 'category' && !store_category_ok($p, $value)) return [422, 'unknown category'];
                if ($key === 'layout' && !in_array($value, STORE_LAYOUTS, true)) return [422, 'invalid layout'];
                $p['projects'][$i][$key] = in_array($key, ['title', 'titleEn'], true) ? store_clean_text($value, 120) : store_clean_text($value);
            }
            return [200, null];

        case 'move':
            if ($i < 0) return [404, 'not found'];
            $to = max(0, min(count($p['projects']) - 1, (int)($args['to'] ?? $i)));
            $card = array_splice($p['projects'], $i, 1)[0];
            array_splice($p['projects'], $to, 0, [$card]);
            return [200, null];

        case 'toggle':
            if ($i < 0) return [404, 'not found'];
            $p['projects'][$i]['visible'] = ($p['projects'][$i]['visible'] ?? true) === false;
            return [200, null];

        case 'delete':
            if ($i < 0) return [404, 'not found'];
            $card = array_splice($p['projects'], $i, 1)[0];
            store_write_json(store_dir() . "/trash/$id.json", ['project' => $card, 'index' => $i, 'deletedAt' => time()]);
            return [200, null];

        case 'undo':
            $file = store_dir() . "/trash/$id.json";
            if ($i >= 0) return [200, null];
            if (!is_file($file)) return [404, 'nothing to undo'];
            $entry = json_decode((string)file_get_contents($file), true);
            if (!is_array($entry['project'] ?? null)) return [404, 'nothing to undo'];
            $at = max(0, min(count($p['projects']), (int)$entry['index']));
            array_splice($p['projects'], $at, 0, [$entry['project']]);
            unlink($file);
            return [200, null];
    }
    return [422, 'unknown op'];
}

function store_undo_feature(array &$p, string $which): array {
    $key = STORE_FEATURES[$which] ?? null;
    if (!$key) return [422, 'invalid feature'];
    $file = store_dir() . "/trash/feature-$which.json";
    if (!is_file($file)) return [404, 'nothing to undo'];
    $old = json_decode((string)file_get_contents($file), true);
    unlink($file);
    if (!is_array($old)) return [404, 'nothing to undo'];
    $p[$key] = $old['image'];
    $p[store_alt_key($key)] = $old['alt'];
    return [200, null];
}

/**
 * Page texts (pageCopy), keyed by the CSS selector page-copy.js lists.
 * Args: key, and any of text, color, accent, href. An empty value means "back to the original".
 */
function store_set_copy(array &$p, array $args): array {
    $key = $args['key'] ?? null;
    if (!is_string($key) || $key === '' || strlen($key) > 200 || preg_match('/[\x00-\x1F\x7F<>{}]/', $key)) return [422, 'invalid key'];
    $copy = is_array($p['pageCopy'] ?? null) ? $p['pageCopy'] : [];
    $entry = is_array($copy[$key] ?? null) ? $copy[$key] : [];
    if (!isset($copy[$key]) && count($copy) >= STORE_COPY_MAX_KEYS) return [422, 'too many texts'];

    if (array_key_exists('text', $args)) {
        $text = str_replace(["\r\n", "\r"], "\n", (string)$args['text']);
        $text = preg_replace('/[\x00-\x09\x0B-\x1F\x7F]+/u', ' ', $text);
        $text = mb_substr(trim(preg_replace('/[ \t]*\n[ \t]*/', "\n", $text)), 0, 1500);
        if ($text === '') unset($entry['text']); else $entry['text'] = $text;
    }
    foreach (['color', 'accent'] as $field) {
        if (!array_key_exists($field, $args)) continue;
        $color = strtolower(trim((string)$args[$field]));
        if ($color === '') unset($entry[$field]);
        elseif (preg_match(STORE_COLOR_PATTERN, $color)) $entry[$field] = $color;
        else return [422, 'invalid color'];
    }
    if (array_key_exists('href', $args)) {
        $href = trim((string)$args['href']);
        if ($href === '') unset($entry['href']);
        elseif (strlen($href) <= 300 && preg_match('#^https://[^\s"\'<>]+$#', $href)) $entry['href'] = $href;
        else return [422, 'invalid link'];
    }

    if ($entry) $copy[$key] = $entry; else unset($copy[$key]);
    if ($copy) $p['pageCopy'] = $copy; else unset($p['pageCopy']);
    return [200, null];
}

/** The site's symbol: shape (STORE_MARKS) and colour ('' = each place keeps its own). */
function store_set_mark(array &$p, array $args): array {
    $mark = is_array($p['mark'] ?? null) ? $p['mark'] : [];
    if (array_key_exists('shape', $args)) {
        $shape = (string)$args['shape'];
        if (!in_array($shape, STORE_MARKS, true)) return [422, 'invalid shape'];
        if ($shape === 'asterisco') unset($mark['shape']); else $mark['shape'] = $shape;
    }
    if (array_key_exists('color', $args)) {
        $color = strtolower(trim((string)$args['color']));
        if ($color === '') unset($mark['color']);
        elseif (preg_match(STORE_COLOR_PATTERN, $color)) $mark['color'] = $color;
        else return [422, 'invalid color'];
    }
    if ($mark) $p['mark'] = $mark; else unset($p['mark']);
    return [200, null];
}

/** Starting prices of the service packages (whole euros; 0 or empty = "sob orçamento"). */
function store_set_prices(array &$p, array $args): array {
    require_once __DIR__ . '/services.php';
    $valid = services_package_ids();
    $prices = is_array($p['prices'] ?? null) ? $p['prices'] : [];
    foreach ((array)($args['prices'] ?? []) as $id => $value) {
        if (!in_array($id, $valid, true)) return [422, 'invalid package'];
        $value = is_string($value) ? trim($value) : $value;
        if ($value === '' || $value === null || $value === 0 || $value === '0') { unset($prices[$id]); continue; }
        if (!is_numeric($value) || (int)$value != $value || (int)$value < 1 || (int)$value > 100000) return [422, 'invalid price'];
        $prices[$id] = (int)$value;
    }
    if ($prices) $p['prices'] = $prices; else unset($p['prices']);
    return [200, null];
}

const STORE_TESTIMONIALS_MAX = 30;

/** Words of clients (published with their permission). args: testimonials [{id?, quote, name, role, service, visible}]. */
function store_set_testimonials(array &$p, array $args): array {
    require_once __DIR__ . '/services.php';
    $out = [];
    foreach (array_slice((array)($args['testimonials'] ?? []), 0, STORE_TESTIMONIALS_MAX) as $t) {
        if (!is_array($t)) continue;
        $quote = mb_substr(trim((string)preg_replace('/\s+/u', ' ', (string)($t['quote'] ?? ''))), 0, 600);
        $name = store_clean_text($t['name'] ?? '', 80);
        if ($quote === '' && $name === '') continue;
        if (mb_strlen($quote) < 10) return [422, 'quote too short'];
        if (mb_strlen($name) < 2) return [422, 'missing name'];
        $service = (string)($t['service'] ?? '');
        if ($service !== '' && !isset(SITE_SERVICES[$service])) return [422, 'invalid service'];
        $out[] = [
            'id' => preg_match('/^[a-z0-9]{6,16}$/', (string)($t['id'] ?? '')) ? (string)$t['id'] : bin2hex(random_bytes(4)),
            'quote' => $quote, 'name' => $name, 'role' => store_clean_text($t['role'] ?? '', 120),
            'service' => $service, 'visible' => ($t['visible'] ?? true) !== false,
        ];
    }
    if ($out) $p['testimonials'] = $out; else unset($p['testimonials']);
    return [200, null];
}

const STORE_SERVICE_TEXTS = ['kicker' => 120, 'h1' => 160, 'lead' => 600];
const STORE_SERVICE_PAIRS = ['includes' => 8, 'steps' => 6, 'faq' => 14, 'prep' => 8];   // lists of [title, text]

/**
 * Texts of a service page edited in the Painel. args: service, fields {kicker, h1, lead, includes, steps,
 * faq, prep, deliverables, estimator}. An empty field goes back to the original text.
 */
function store_set_service_copy(array &$p, array $args): array {
    require_once __DIR__ . '/services.php';
    $slug = (string)($args['service'] ?? '');
    if (!isset(SITE_SERVICES[$slug])) return [422, 'invalid service'];
    $all = is_array($p['serviceCopy'] ?? null) ? $p['serviceCopy'] : [];
    $cur = is_array($all[$slug] ?? null) ? $all[$slug] : [];
    $long = fn($v, int $max) => mb_substr(trim((string)preg_replace('/\s+/u', ' ', (string)$v)), 0, $max);
    foreach ((is_array($args['fields'] ?? null) ? $args['fields'] : []) as $k => $v) {
        if (isset(STORE_SERVICE_TEXTS[$k])) {
            $text = $long($v, STORE_SERVICE_TEXTS[$k]);
            if ($text === '') unset($cur[$k]); else $cur[$k] = $text;
        } elseif (isset(STORE_SERVICE_PAIRS[$k])) {
            $list = [];
            foreach (array_slice(is_array($v) ? $v : [], 0, STORE_SERVICE_PAIRS[$k]) as $pair) {
                if (!is_array($pair)) continue;
                [$a, $b] = [store_clean_text($pair[0] ?? '', 160), $long($pair[1] ?? '', 800)];
                if ($a === '' && $b === '') continue;
                if ($a === '' || $b === '') return [422, 'incomplete item'];
                $list[] = [$a, $b];
            }
            if ($list) $cur[$k] = $list; else unset($cur[$k]);
        } elseif ($k === 'deliverables') {
            $list = array_values(array_filter(array_map(fn($x) => store_clean_text($x, 160), array_slice(is_array($v) ? $v : [], 0, 10))));
            if ($list) $cur[$k] = $list; else unset($cur[$k]);
        } elseif ($k === 'estimator') {
            // "A partir de" calculator (restaurants): base + per dish, + space, + team. Hidden without a price per dish.
            $e = [];
            foreach (['base', 'perDish', 'space', 'team'] as $f) {
                $n = $v[$f] ?? 0;
                if ($n === '' || $n === null) $n = 0;
                if (!is_numeric($n) || (int)$n != $n || (int)$n < 0 || (int)$n > 100000) return [422, 'invalid price'];
                if ((int)$n) $e[$f] = (int)$n;
            }
            if (!empty($e['perDish'])) $cur['estimator'] = $e; else unset($cur['estimator']);
        } else {
            return [422, 'unknown field'];
        }
    }
    if ($cur) $all[$slug] = $cur; else unset($all[$slug]);
    if ($all) $p['serviceCopy'] = $all; else unset($p['serviceCopy']);
    return [200, null];
}

const STORE_STORY_SLUG = '/^[a-z0-9](?:[a-z0-9-]{0,58}[a-z0-9])?$/';
const STORE_STORY_MAX_PHOTOS = 40;    // main sequence
const STORE_STORY_MAX_MORE = 200;     // "Mais fotografias"

/** Add an uploaded photo to a story's "Mais fotografias". */
function store_story_attach(array &$p, string $slug, string $id): void {
    foreach ($p['stories'] ?? [] as $i => $st) {
        if (($st['slug'] ?? '') !== $slug) continue;
        $more = (array)($st['more'] ?? []);
        if (!in_array($id, $more, true) && !in_array($id, (array)($st['photos'] ?? []), true) && count($more) < STORE_STORY_MAX_MORE) $more[] = $id;
        $p['stories'][$i]['more'] = $more;
    }
}

/** "Andréia & Sérgio — Fonte da Telha" -> "andreia-sergio-fonte-da-telha" */
function store_slugify(string $text): string {
    $t = mb_strtolower($text, 'UTF-8');
    $t = strtr($t, ['á'=>'a','à'=>'a','â'=>'a','ã'=>'a','ä'=>'a','é'=>'e','è'=>'e','ê'=>'e','ë'=>'e','í'=>'i','ì'=>'i','î'=>'i','ï'=>'i',
        'ó'=>'o','ò'=>'o','ô'=>'o','õ'=>'o','ö'=>'o','ú'=>'u','ù'=>'u','û'=>'u','ü'=>'u','ç'=>'c','ñ'=>'n']);
    $t = trim((string)preg_replace('/[^a-z0-9]+/', '-', $t), '-');
    return substr($t, 0, 60) ?: 'historia';
}

/**
 * Create or update a story. args: slug (existing, optional), title, service, place, intro, note,
 * photos (ordered project ids), published, previous (slug being edited, when the slug changes).
 */
function store_story_save(array &$p, array $args): array {
    require_once __DIR__ . '/services.php';
    $title = store_clean_text($args['title'] ?? '', 120);
    if ($title === '') return [422, 'missing title'];
    $slug = (string)($args['slug'] ?? '') ?: store_slugify($title);
    if (!preg_match(STORE_STORY_SLUG, $slug)) return [422, 'invalid slug'];
    $service = (string)($args['service'] ?? '');
    if (!isset(SITE_SERVICES[$service])) return [422, 'invalid service'];
    $ids = array_column($p['projects'], 'id');
    $photos = [];
    foreach ((array)($args['photos'] ?? []) as $id) {
        if (is_string($id) && in_array($id, $ids, true) && !in_array($id, $photos, true)) $photos[] = $id;
    }
    $more = [];
    foreach ((array)($args['more'] ?? []) as $id) {
        if (is_string($id) && in_array($id, $ids, true) && !in_array($id, $photos, true) && !in_array($id, $more, true)) $more[] = $id;
    }
    if (!$photos) return [422, 'no photos'];
    if (count($photos) > STORE_STORY_MAX_PHOTOS) return [422, 'too many photos'];
    if (count($more) > STORE_STORY_MAX_MORE) return [422, 'too many photos'];
    $intro = mb_substr(trim(str_replace("\r", '', (string)($args['intro'] ?? ''))), 0, 1500);
    $intro = (string)preg_replace('/[\x00-\x09\x0B-\x1F\x7F]+/u', ' ', $intro);
    $story = [
        'slug' => $slug,
        'title' => $title,
        'service' => $service,
        'place' => store_clean_text($args['place'] ?? '', 120),
        'intro' => $intro,
        'note' => store_clean_text($args['note'] ?? '', 400),
        'photos' => $photos,
        'more' => $more,
        'published' => !empty($args['published']),
        'updated' => gmdate('c'),
    ];
    $stories = is_array($p['stories'] ?? null) ? array_values($p['stories']) : [];
    $previous = (string)($args['previous'] ?? '');
    $at = -1;
    foreach ($stories as $i => $st) {
        if ($previous !== '' && ($st['slug'] ?? '') === $previous) $at = $i;
        elseif (($st['slug'] ?? '') === $slug) return [409, 'slug taken'];   // a new story, or a rename onto another
    }
    if ($previous !== '' && $at < 0) return [404, 'not found'];
    if ($at >= 0) {
        // Photos uploaded into the story while it was being edited (not yet in this save).
        foreach ((array)($stories[$at]['more'] ?? []) as $id) {
            $isOwn = ($p['projects'][store_index($p, $id)]['gallery'] ?? true) === false;
            if ($isOwn && !in_array($id, $story['photos'], true) && !in_array($id, $story['more'], true) && !in_array($id, (array)($args['removed'] ?? []), true)) $story['more'][] = $id;
        }
        $stories[$at] = $story;
    } else array_unshift($stories, $story);
    $p['stories'] = $stories;
    return [200, null];
}

function store_story_delete(array &$p, string $slug): array {
    $stories = is_array($p['stories'] ?? null) ? $p['stories'] : [];
    $left = array_values(array_filter($stories, fn($st) => ($st['slug'] ?? '') !== $slug));
    if (count($left) === count($stories)) return [404, 'not found'];
    $gone = array_values(array_filter($stories, fn($st) => ($st['slug'] ?? '') === $slug))[0];
    $stillUsed = [];
    foreach ($left as $st) $stillUsed = array_merge($stillUsed, (array)($st['photos'] ?? []), (array)($st['more'] ?? []));
    foreach (array_merge((array)($gone['photos'] ?? []), (array)($gone['more'] ?? [])) as $id) {
        $i = store_index($p, $id);
        if ($i >= 0 && ($p['projects'][$i]['gallery'] ?? true) === false && !in_array($id, $stillUsed, true)) store_mutate($p, 'delete', ['id' => $id]);
    }
    if ($left) $p['stories'] = $left; else unset($p['stories']);
    return [200, null];
}

/** Published stories with their photos resolved (missing or hidden photos skipped). */
function store_published_stories(array $p): array {
    $byId = [];
    foreach ($p['projects'] as $proj) if (($proj['visible'] ?? true) !== false) $byId[$proj['id']] = $proj;
    $out = [];
    foreach ((array)($p['stories'] ?? []) as $st) {
        if (empty($st['published'])) continue;
        $photos = array_values(array_filter(array_map(fn($id) => $byId[$id] ?? null, (array)($st['photos'] ?? []))));
        $more = array_values(array_filter(array_map(fn($id) => $byId[$id] ?? null, (array)($st['more'] ?? []))));
        if ($photos) $out[] = $st + ['resolved' => $photos, 'resolvedMore' => $more];
    }
    return $out;
}
