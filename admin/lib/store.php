<?php
// Content store for the Painel.
// Lives outside the web root so GitHub deploys never touch it. Every write is a
// small operation applied under an exclusive lock and saved atomically.

const STORE_ID_PATTERN = '/^[a-z0-9][a-z0-9-]{0,79}$/';
const STORE_EDITABLE = ['title', 'note', 'category', 'alt', 'layout'];
const STORE_LAYOUTS = ['', 'tall', 'wide'];
const STORE_TRASH_DAYS = 30;
const STORE_FEATURES = ['hero' => 'heroImage', 'about' => 'aboutImage'];

/** heroImage -> heroAlt, aboutImage -> aboutAlt (the keys script.js reads). */
function store_alt_key(string $imageKey): string { return str_replace('Image', 'Alt', $imageKey); }

$GLOBALS['store_dir_cache'] = null;

function store_reset_cache(): void { $GLOBALS['store_dir_cache'] = null; }

function store_repo_root(): string { return dirname(__DIR__, 2); }

const STORE_SITE = 'juliapamplonaphoto';

/** The hosting account's home folder: the same no matter where a deploy puts the site. */
function store_home(): string {
    if (getenv('PAINEL_HOME')) return rtrim(getenv('PAINEL_HOME'), '/');
    if (function_exists('posix_getpwuid') && function_exists('posix_geteuid')) {
        $home = posix_getpwuid(posix_geteuid())['dir'] ?? '';
        if ($home && is_dir($home)) return rtrim($home, '/');
    }
    return rtrim((string)(getenv('HOME') ?: dirname(store_repo_root(), 3)), '/');
}

/** Absolute path of the data folder; creates it (and photos/, originals/, trash/) if missing. */
function store_dir(): string {
    if ($GLOBALS['store_dir_cache']) return $GLOBALS['store_dir_cache'];
    $candidates = getenv('PAINEL_DATA')
        ? [getenv('PAINEL_DATA')]
        : [store_home() . '/painel-data/' . STORE_SITE,       // outside every deploy folder
           store_repo_root() . '/painel-data'];                // last resort, denied by .htaccess
    foreach ($candidates as $dir) {
        if (!is_dir($dir) && !@mkdir($dir, 0750, true)) continue;
        if (!is_writable($dir)) continue;
        if (!getenv('PAINEL_DATA')) store_migrate_legacy($dir);
        foreach (['photos', 'originals', 'trash'] as $sub) if (!is_dir("$dir/$sub")) @mkdir("$dir/$sub", 0750);
        if (str_starts_with($dir, store_repo_root() . '/') && !is_file("$dir/.htaccess")) {
            file_put_contents("$dir/.htaccess", "Require all denied\n");
        }
        return $GLOBALS['store_dir_cache'] = $dir;
    }
    throw new RuntimeException('Painel: no writable data folder');
}

/** Where earlier versions kept the data: next to whichever folder a deploy used. */
function store_legacy_dirs(): array {
    if (getenv('PAINEL_LEGACY_GLOB')) return glob(getenv('PAINEL_LEGACY_GLOB'), GLOB_ONLYDIR) ?: [];
    $repo = store_repo_root();
    $home = store_home();
    $patterns = [dirname($repo) . '/painel-data', dirname($repo, 2) . '/*/painel-data', dirname($repo, 3) . '/*/*/painel-data',
                 "$home/domains/*/painel-data", "$home/domains/*/*/painel-data", "$home/*/painel-data"];
    $dirs = [];
    foreach ($patterns as $pattern) foreach (glob($pattern, GLOB_ONLYDIR) ?: [] as $d) $dirs[realpath($d) ?: $d] = true;
    return array_keys($dirs);
}

/** First run in the stable folder: copy the newest earlier data (accounts, cards, photos) across, once. */
function store_migrate_legacy(string $dir): void {
    if (is_file("$dir/portfolio.json") || is_file("$dir/.migrated-from")) return;
    $best = null; $bestTime = -1;
    foreach (store_legacy_dirs() as $old) {
        if ((realpath($old) ?: $old) === (realpath($dir) ?: $dir) || !is_file("$old/portfolio.json")) continue;
        $t = max(filemtime("$old/portfolio.json"), is_file("$old/users.json") ? filemtime("$old/users.json") : 0);
        if ($t > $bestTime) { $best = $old; $bestTime = $t; }
    }
    if ($best) {
        store_copy_tree($best, $dir);
        error_log("Painel: migrated data from $best");
    }
    file_put_contents("$dir/.migrated-from", ($best ?? 'none') . "\n");
}

function store_copy_tree(string $from, string $to): void {
    foreach (scandir($from) ?: [] as $name) {
        if ($name === '.' || $name === '..' || $name === '.lock' || $name === '.auth-lock' || $name === '.htaccess') continue;
        $src = "$from/$name"; $dst = "$to/$name";
        if (is_dir($src)) { if (!is_dir($dst)) mkdir($dst, 0750, true); store_copy_tree($src, $dst); }
        elseif (!is_file($dst)) { copy($src, $dst); touch($dst, filemtime($src)); }
    }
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
            array_unshift($p['projects'], [
                'id' => $id,
                'title' => store_clean_text($args['title'] ?? 'Nova fotografia', 120) ?: 'Nova fotografia',
                'note' => store_clean_text($args['note'] ?? ''),
                'category' => $category,
                'alt' => store_clean_text($args['alt'] ?? ''),
                'image' => $image,
                'imageLarge' => (string)($args['imageLarge'] ?? '') ?: $image,
                'layout' => $layout,
                'visible' => true,
            ]);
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
                $p['projects'][$i][$key] = $key === 'title' ? store_clean_text($value, 120) : store_clean_text($value);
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
