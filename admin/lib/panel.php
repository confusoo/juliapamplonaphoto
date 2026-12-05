<?php
// What the Painel shows: the dashboard (numbers and things to do), global search,
// settings, system status and backups. The API (admin/api.php) and the daily job
// (cron.php) both use these.
require_once __DIR__ . '/crm.php';
require_once __DIR__ . '/galleries.php';
require_once __DIR__ . '/stats.php';
require_once __DIR__ . '/auth.php';

const PANEL_BACKUPS_KEEP = 14;
const PANEL_ACTIVITY_KEEP_DAYS = 400;

/** A stored UTC datetime as a Unix time. */
function panel_ts($dt): int { return $dt ? (int)strtotime(substr((string)$dt, 0, 19) . ' UTC') : 0; }

/** Lists the Painel needs everywhere: statuses, services, packages (with prices), people. */
function panel_meta(?array $portfolio = null): array {
    $p = $portfolio ?? store_read();
    $packages = [];
    foreach (SITE_SERVICES as $slug => $s) foreach ($s['packages'] as $pk) {
        $packages[] = ['id' => $pk['id'], 'name' => $pk['name'], 'for' => $pk['for'], 'items' => $pk['items'], 'service' => $slug,
            'serviceName' => $s['name'], 'path' => $s['path'], 'price' => services_price($p, $pk['id'])];
    }
    $services = [];
    foreach (SITE_SERVICES as $slug => $s) $services[$slug] = ['name' => $s['name'], 'path' => $s['path'], 'category' => $s['category']];
    $services['outro'] = ['name' => 'Outro', 'path' => '', 'category' => ''];
    return [
        'leadStatuses' => LEADS_STATUSES, 'openStatuses' => LEADS_OPEN,
        'proposalStatuses' => PROPOSAL_STATUSES, 'galleryStatuses' => GALLERY_STATUSES,
        'services' => $services, 'packages' => $packages, 'users' => AUTH_USERS,
        'storyTitles' => array_column($p['stories'] ?? [], 'title', 'slug'),
    ];
}

// ---------- dashboard ----------
function panel_dashboard(?int $now = null): array {
    $now ??= time();
    $today = gmdate('Y-m-d', $now);
    $ago = fn(int $days) => db_now($now - $days * 86400);
    $int = fn(string $sql, array $p = []) => (int)db_val($sql, $p);
    $open = "'" . implode("', '", LEADS_OPEN) . "'";

    // Of the requests of the last 90 days, how many were booked; and how fast the first answer came.
    $recent = db_all('SELECT status, created_at, replied_at FROM leads WHERE created_at >= ?', [$ago(90)]);
    $won = count(array_filter($recent, fn($r) => in_array($r['status'], ['marcado', 'concluido'], true)));
    $hours = [];
    foreach ($recent as $r) if ($r['replied_at']) $hours[] = max(0, (panel_ts($r['replied_at']) - panel_ts($r['created_at'])) / 3600);
    sort($hours);
    $median = $hours ? $hours[intdiv(count($hours), 2)] : null;

    $report = stats_report(30, $now);
    $kpis = [
        'newLeads' => $int("SELECT COUNT(*) FROM leads WHERE status = 'novo'"),
        'openLeads' => $int("SELECT COUNT(*) FROM leads WHERE status IN ($open)"),
        'leads30' => $int('SELECT COUNT(*) FROM leads WHERE created_at >= ?', [$ago(30)]),
        'leadsPrev30' => $int('SELECT COUNT(*) FROM leads WHERE created_at >= ? AND created_at < ?', [$ago(60), $ago(30)]),
        'pipeline' => $int("SELECT COALESCE(SUM(quote), 0) FROM leads WHERE status IN ('novo', 'respondido', 'proposta') AND quote IS NOT NULL"),
        'booked90' => $int("SELECT COALESCE(SUM(quote), 0) FROM leads WHERE status IN ('marcado', 'concluido') AND created_at >= ?", [$ago(90)]),
        'conversion90' => $recent ? (int)round(100 * $won / count($recent)) : null,
        'replyHours' => $median === null ? null : round($median, 1),
        'visits30' => $report['totals']['views'], 'visitsPrev30' => $report['previous']['views'],
        'arrivals30' => $report['totals']['arrivals'],
        'formViews30' => $report['totals']['formViews'],
    ];

    $perDay = [];
    foreach (db_all('SELECT DATE(created_at) AS d, COUNT(*) AS n FROM leads WHERE created_at >= ? GROUP BY DATE(created_at)', [$ago(30)]) as $r) $perDay[substr((string)$r['d'], 0, 10)] = (int)$r['n'];
    $series = array_map(fn($s) => ['day' => $s['day'], 'views' => $s['views'], 'leads' => $perDay[$s['day']] ?? 0], $report['series']);

    $pipeline = [];
    foreach (db_all('SELECT status, COUNT(*) AS n, COALESCE(SUM(quote), 0) AS v FROM leads GROUP BY status') as $r) $pipeline[$r['status']] = ['n' => (int)$r['n'], 'value' => (int)$r['v']];

    return [
        'kpis' => $kpis,
        'series' => $series,
        'pipeline' => $pipeline,
        'todo' => panel_todo($now),
        'health' => panel_health(),
        'activity' => activity_recent(12),
        'leads' => array_slice(leads_list(['open' => true]), 0, 6),
        'sources' => array_slice($report['sources'], 0, 5),
        'today' => $today,
    ];
}

/** Things that need Júlia today, most urgent first. tone: urgent | normal | info. */
function panel_todo(?int $now = null): array {
    $now ??= time();
    $today = gmdate('Y-m-d', $now);
    $open = "'" . implode("', '", LEADS_OPEN) . "'";
    $todo = [];
    $who = fn(array $r) => trim(($r['business'] ?? '') !== '' ? $r['business'] . ' — ' . $r['name'] : (string)$r['name']);

    foreach (db_all("SELECT id, name, business, service, created_at FROM leads WHERE status = 'novo' ORDER BY created_at LIMIT 10") as $r) {
        $h = ($now - panel_ts($r['created_at'])) / 3600;
        $todo[] = ['kind' => 'responder', 'tone' => $h >= 24 ? 'urgent' : 'normal', 'title' => 'Responder a ' . $who($r),
            'detail' => (SITE_SERVICES[$r['service']]['name'] ?? 'Pedido') . ', ' . leads_reference($r['id']), 'at' => db_iso($r['created_at']),
            'route' => '#/pedidos/' . $r['id']];
    }
    foreach (db_all("SELECT id, name, business, follow_up FROM leads WHERE follow_up IS NOT NULL AND follow_up <= ? AND status IN ($open) ORDER BY follow_up LIMIT 10", [$today]) as $r) {
        $d = substr((string)$r['follow_up'], 0, 10);
        $todo[] = ['kind' => 'lembrete', 'tone' => $d < $today ? 'urgent' : 'normal', 'title' => 'Voltar a falar com ' . $who($r),
            'detail' => $d < $today ? 'Lembrete de ' . date('d/m', strtotime($d)) : 'Lembrete para hoje', 'at' => $d . 'T09:00:00Z', 'route' => '#/pedidos/' . $r['id']];
    }
    foreach (db_all("SELECT id, title, client_name, sent_at FROM proposals WHERE status = 'enviada' AND sent_at <= ? ORDER BY sent_at LIMIT 6", [db_now($now - 3 * 86400)]) as $r) {
        $todo[] = ['kind' => 'proposta', 'tone' => 'normal', 'title' => 'Proposta ainda por abrir' . ($r['client_name'] ? ': ' . $r['client_name'] : ''),
            'detail' => '«' . $r['title'] . '» — talvez valha a pena reenviar o link.', 'at' => db_iso($r['sent_at']), 'route' => '#/propostas/' . $r['id']];
    }
    foreach (db_all("SELECT id, title, client_name, viewed_at FROM proposals WHERE status = 'vista' AND viewed_at <= ? ORDER BY viewed_at LIMIT 6", [db_now($now - 4 * 86400)]) as $r) {
        $todo[] = ['kind' => 'proposta', 'tone' => 'normal', 'title' => 'Dar seguimento à proposta' . ($r['client_name'] ? ' de ' . $r['client_name'] : ''),
            'detail' => 'Aberta há ' . max(1, (int)floor(($now - panel_ts($r['viewed_at'])) / 86400)) . ' dias, ainda sem resposta.', 'at' => db_iso($r['viewed_at']), 'route' => '#/propostas/' . $r['id']];
    }
    foreach (db_all("SELECT id, title, client_name, valid_until FROM proposals WHERE status IN ('enviada', 'vista') AND valid_until IS NOT NULL AND valid_until >= ? AND valid_until <= ? LIMIT 6", [$today, gmdate('Y-m-d', $now + 3 * 86400)]) as $r) {
        $todo[] = ['kind' => 'proposta', 'tone' => 'normal', 'title' => 'Proposta expira em breve' . ($r['client_name'] ? ': ' . $r['client_name'] : ''),
            'detail' => 'Válida até ' . date('d/m', strtotime(substr((string)$r['valid_until'], 0, 10))) . '.', 'at' => substr((string)$r['valid_until'], 0, 10) . 'T09:00:00Z', 'route' => '#/propostas/' . $r['id']];
    }
    foreach (db_all('SELECT id, title, client_name, selection_sent_at FROM galleries WHERE selection_sent_at IS NOT NULL AND selection_sent_at >= ? ORDER BY selection_sent_at DESC LIMIT 6', [db_now($now - 14 * 86400)]) as $r) {
        $n = (int)db_val('SELECT COUNT(*) FROM gallery_photos WHERE gallery_id = ? AND favorite = 1', [$r['id']]);
        $todo[] = ['kind' => 'galeria', 'tone' => 'normal', 'title' => 'Seleção recebida' . ($r['client_name'] ? ' de ' . $r['client_name'] : ''),
            'detail' => "$n fotografias escolhidas em «{$r['title']}».", 'at' => db_iso($r['selection_sent_at']), 'route' => '#/galerias/' . $r['id'] . '/selecao'];
    }
    foreach (db_all("SELECT id, title, expires_on FROM galleries WHERE status = 'publicada' AND expires_on IS NOT NULL AND expires_on >= ? AND expires_on <= ? LIMIT 6", [$today, gmdate('Y-m-d', $now + 7 * 86400)]) as $r) {
        $todo[] = ['kind' => 'galeria', 'tone' => 'info', 'title' => 'Galeria expira em breve: ' . $r['title'],
            'detail' => 'Disponível até ' . date('d/m', strtotime(substr((string)$r['expires_on'], 0, 10))) . '. Avisa o cliente para descarregar.', 'at' => substr((string)$r['expires_on'], 0, 10) . 'T09:00:00Z', 'route' => '#/galerias/' . $r['id']];
    }
    $rank = ['urgent' => 0, 'normal' => 1, 'info' => 2];
    usort($todo, fn($a, $b) => [$rank[$a['tone']], $a['at']] <=> [$rank[$b['tone']], $b['at']]);
    return $todo;
}

/** Suggestions that make the site work better (shown on the dashboard until done). */
function panel_health(?array $portfolio = null): array {
    $p = $portfolio ?? store_read();
    $out = [];
    $shown = array_filter($p['projects'], fn($x) => ($x['visible'] ?? true) !== false && ($x['gallery'] ?? true) !== false);
    $noAlt = count(array_filter($shown, fn($x) => trim((string)($x['alt'] ?? '')) === ''));
    if ($noAlt) $out[] = ['id' => 'alt', 'title' => $noAlt === 1 ? '1 fotografia sem descrição' : "$noAlt fotografias sem descrição",
        'detail' => 'A descrição ajuda o Google Imagens e quem usa leitor de ecrã.', 'route' => '#/fotos'];
    $few = [];
    foreach (SITE_SERVICES as $slug => $s) {
        $n = count(array_filter($shown, fn($x) => ($x['category'] ?? '') === $s['category']));
        if ($n < 6) $few[] = ['slug' => $slug, 'name' => $s['name'], 'n' => $n];
    }
    if ($few) {
        usort($few, fn($a, $b) => $a['n'] <=> $b['n']);
        $out[] = ['id' => 'poucas-fotos', 'title' => 'Poucas fotografias em ' . implode(', ', array_map(fn($f) => $f['name'] . ' (' . $f['n'] . ')', $few)),
            'detail' => 'Cada página de serviço mostra até 9 fotografias; com 6 ou mais fica muito mais convincente.', 'route' => '#/fotos', 'services' => $few];
    }
    $missing = array_values(array_filter(services_package_ids(), fn($id) => services_price($p, $id) === null));
    if ($missing) $out[] = ['id' => 'precos', 'title' => count($missing) === 1 ? '1 pacote sem preço «a partir de»' : count($missing) . ' pacotes sem preço «a partir de»',
        'detail' => 'Um preço de referência filtra pedidos e aparece no Google.', 'route' => '#/site/precos', 'packages' => $missing];
    if (!leads_settings()) $out[] = ['id' => 'email', 'title' => 'Falta o email para avisos de pedidos', 'detail' => 'Sem ele, os pedidos só aparecem no Painel.', 'route' => '#/definicoes'];
    if (empty($p['testimonials'])) $out[] = ['id' => 'testemunhos', 'title' => 'Ainda sem testemunhos no site', 'detail' => 'Duas ou três frases de clientes (com autorização) dão muita confiança.', 'route' => '#/site/testemunhos'];
    if (!store_published_stories($p)) $out[] = ['id' => 'historias', 'title' => 'Ainda sem histórias publicadas', 'detail' => 'Uma história conta uma sessão do início ao fim — ótimo para o Google e para quem decide.', 'route' => '#/historias'];
    return $out;
}

/** The small numbers the Painel shows on its icon and menu (cheap enough to ask for often). */
/** Requests received in the last $days days: per service, with how many became sessions and their value. */
function panel_lead_stats(int $days = 30, ?int $now = null): array {
    $days = max(7, min(365, $days));
    $now ??= time();
    $by = [];
    $total = 0;
    foreach (db_all('SELECT service, status, quote FROM leads WHERE created_at >= ?', [db_now($now - $days * 86400)]) as $r) {
        $k = isset(SITE_SERVICES[$r['service']]) ? (string)$r['service'] : 'outro';
        $by[$k] ??= ['service' => $k, 'n' => 0, 'booked' => 0, 'value' => 0];
        $by[$k]['n']++;
        $total++;
        if (in_array($r['status'], ['marcado', 'concluido'], true)) { $by[$k]['booked']++; $by[$k]['value'] += (int)$r['quote']; }
    }
    $by = array_values($by);
    usort($by, fn($a, $b) => [$b['n'], $b['value']] <=> [$a['n'], $a['value']]);
    return ['total' => $total, 'byService' => $by];
}

function panel_counts(?int $now = null): array {
    $todo = panel_todo($now);
    return [
        'newLeads' => (int)db_val("SELECT COUNT(*) FROM leads WHERE status = 'novo'"),
        'todo' => count($todo),
        'urgent' => count(array_filter($todo, fn($t) => $t['tone'] === 'urgent')),
    ];
}

/** Each service page's texts: the originals (from the code) and what was changed in the Painel. */
function panel_service_texts(?array $portfolio = null): array {
    $p = $portfolio ?? store_read();
    $out = [];
    foreach (SITE_SERVICES as $slug => $s) {
        $saved = is_array($p['serviceCopy'][$slug] ?? null) ? $p['serviceCopy'][$slug] : [];
        $original = [];
        foreach (['kicker', 'h1', 'lead', 'includes', 'steps', 'prep', 'deliverables', 'faq'] as $k) $original[$k] = $s[$k] ?? ($k === 'kicker' || $k === 'h1' || $k === 'lead' ? '' : []);
        $out[$slug] = ['name' => $s['name'], 'path' => $s['path'], 'original' => $original, 'saved' => (object)$saved];
    }
    return $out;
}

// ---------- search (⌘K) ----------
function panel_search(string $q, ?array $portfolio = null): array {
    $q = trim($q);
    if (mb_strlen($q) < 2) return [];
    $like = db_like($q);
    $out = [];
    $leadRows = db_all('SELECT id, name, business, status, service FROM leads WHERE name LIKE ? OR business LIKE ? OR email LIKE ? OR phone LIKE ? OR message LIKE ? OR place LIKE ? ORDER BY created_at DESC LIMIT 6', array_fill(0, 6, $like));
    if (preg_match('/^jp-?([a-z0-9]{3,5})$/i', $q, $m)) {
        $leadRows = array_merge(db_all('SELECT id, name, business, status, service FROM leads WHERE id LIKE ? LIMIT 3', ['%' . strtolower($m[1])]), $leadRows);
    }
    $seen = [];
    foreach ($leadRows as $r) {
        if (isset($seen[$r['id']])) continue;
        $seen[$r['id']] = true;
        $out[] = ['type' => 'pedido', 'title' => $r['name'] . ($r['business'] ? ' — ' . $r['business'] : ''),
            'subtitle' => (LEADS_STATUSES[$r['status']] ?? $r['status']) . ', ' . (SITE_SERVICES[$r['service']]['name'] ?? 'Outro') . ', ' . leads_reference($r['id']), 'route' => '#/pedidos/' . $r['id']];
    }
    foreach (db_all('SELECT id, name, business, city FROM clients WHERE name LIKE ? OR business LIKE ? OR email LIKE ? OR phone LIKE ? OR city LIKE ? ORDER BY updated_at DESC LIMIT 5', array_fill(0, 5, $like)) as $r) {
        $out[] = ['type' => 'cliente', 'title' => $r['name'] . ($r['business'] ? ' — ' . $r['business'] : ''), 'subtitle' => $r['city'] ?: 'Cliente', 'route' => '#/clientes/' . $r['id']];
    }
    foreach (db_all('SELECT id, title, client_name, status FROM proposals WHERE title LIKE ? OR client_name LIKE ? OR client_email LIKE ? ORDER BY updated_at DESC LIMIT 5', array_fill(0, 3, $like)) as $r) {
        $out[] = ['type' => 'proposta', 'title' => $r['title'], 'subtitle' => implode(', ', array_filter([(string)$r['client_name'], PROPOSAL_STATUSES[$r['status']] ?? ''])), 'route' => '#/propostas/' . $r['id']];
    }
    foreach (db_all('SELECT id, title, client_name, status FROM galleries WHERE title LIKE ? OR client_name LIKE ? ORDER BY updated_at DESC LIMIT 5', array_fill(0, 2, $like)) as $r) {
        $out[] = ['type' => 'galeria', 'title' => $r['title'], 'subtitle' => implode(', ', array_filter([(string)$r['client_name'], GALLERY_STATUSES[$r['status']] ?? ''])), 'route' => '#/galerias/' . $r['id']];
    }
    $p = $portfolio ?? store_read();
    $needle = mb_strtolower($q);
    $hit = fn(...$fields) => (bool)array_filter($fields, fn($f) => str_contains(mb_strtolower((string)$f), $needle));
    $n = 0;
    foreach ($p['projects'] as $x) {
        if ($n >= 5 || !$hit($x['title'] ?? '', $x['alt'] ?? '', $x['note'] ?? '')) continue;
        $out[] = ['type' => 'foto', 'title' => (string)($x['title'] ?? ''), 'subtitle' => (string)($x['note'] ?? ''), 'route' => '#/fotos/' . $x['id'], 'image' => (string)($x['image'] ?? '')];
        $n++;
    }
    foreach ($p['stories'] ?? [] as $s) {
        if (!$hit($s['title'] ?? '', $s['place'] ?? '', $s['intro'] ?? '')) continue;
        $out[] = ['type' => 'historia', 'title' => (string)$s['title'], 'subtitle' => (string)($s['place'] ?? ''), 'route' => '#/historias/' . $s['slug']];
    }
    return $out;
}

// ---------- settings ----------
function panel_settings(): array {
    return [
        'leadsEmail' => (string)(leads_settings()['leadsEmail'] ?? ''),
        'digest' => panel_digest_settings(),
        'business' => crm_business(),
        'templates' => crm_templates(),
    ];
}

/** Email summaries: daily (only on days with something new) and/or the Monday summary. */
function panel_digest_settings(): array {
    $d = (array)settings_get('digest', []);
    return ['daily' => (bool)($d['daily'] ?? true), 'weekly' => (bool)($d['weekly'] ?? true)];
}

/** Saves the settings the request carries. Returns an error message or null. */
function panel_settings_save(array $in): ?string {
    if (array_key_exists('leadsEmail', $in) && !leads_set_email((string)$in['leadsEmail'])) return 'Este email não parece certo.';
    if (is_array($in['digest'] ?? null)) settings_set('digest', ['daily' => !empty($in['digest']['daily']), 'weekly' => !empty($in['digest']['weekly'])]);
    if (is_array($in['business'] ?? null) && ($err = crm_set_business($in['business']))) return $err;
    return null;
}

// ---------- system and backups ----------
function panel_dir_mb(string $dir): float {
    if (!is_dir($dir)) return 0.0;
    $bytes = 0;
    $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS));
    foreach ($it as $f) if ($f->isFile()) $bytes += $f->getSize();
    return round($bytes / 1048576, 1);
}

function panel_system(): array {
    $dir = store_dir();
    $free = @disk_free_space($dir);
    return [
        'db' => db_info(),
        'php' => PHP_VERSION,
        'server' => (string)($_SERVER['SERVER_SOFTWARE'] ?? ''),
        'imaging' => images_engine(),
        'storage' => [
            'photosMb' => panel_dir_mb("$dir/photos") + panel_dir_mb("$dir/originals"),
            'galleriesMb' => panel_dir_mb("$dir/galleries"),
            'backupsMb' => panel_dir_mb("$dir/backups"),
            'freeGb' => $free !== false ? round($free / 1073741824, 1) : null,
        ],
        'cron' => settings_get('cronLastRun'),
        'backups' => panel_backups(),
        'mail' => function_exists('mail'),
    ];
}

/** Everything in the database (and the public content) as one array. */
function panel_export(): array {
    $tables = [];
    foreach (['leads', 'lead_events', 'clients', 'proposals', 'galleries', 'gallery_photos', 'activity', 'settings'] as $t) {
        $tables[$t] = db_all("SELECT * FROM $t");
    }
    return ['exported' => gmdate('c'), 'site' => SITE_URL, 'database' => $tables, 'portfolio' => store_read()];
}

/** A compressed copy of the data in the private folder; the newest PANEL_BACKUPS_KEEP are kept. */
function panel_backup_now(): array {
    $dir = store_dir() . '/backups';
    if (!is_dir($dir)) mkdir($dir, 0750, true);
    $name = 'dados-' . gmdate('Y-m-d-His') . '.json.gz';
    $json = json_encode(panel_export(), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    if ($json === false || file_put_contents("$dir/$name", gzencode($json, 6)) === false) throw new RuntimeException('backup failed');
    @chmod("$dir/$name", 0600);
    $all = glob("$dir/dados-*.json.gz") ?: [];
    rsort($all);
    foreach (array_slice($all, PANEL_BACKUPS_KEEP) as $old) @unlink($old);
    return ['name' => $name, 'sizeKb' => (int)ceil(filesize("$dir/$name") / 1024)];
}

function panel_backups(): array {
    $all = glob(store_dir() . '/backups/dados-*.json.gz') ?: [];
    rsort($all);
    return array_map(fn($f) => ['name' => basename($f), 'at' => gmdate('c', filemtime($f)), 'sizeKb' => (int)ceil(filesize($f) / 1024)], $all);
}

function panel_backup_path(string $name): ?string {
    if (!preg_match('/^dados-\d{4}-\d{2}-\d{2}-\d{6}\.json\.gz$/', $name)) return null;
    $path = store_dir() . "/backups/$name";
    return is_file($path) ? $path : null;
}

// ---------- the daily job (cron.php) ----------
/** Housekeeping, backup and the email summary. Returns log lines. */
function panel_daily(?int $now = null): array {
    $now ??= time();
    $log = [];
    $step = function (string $name, callable $fn) use (&$log) {
        try { $log[] = "$name: " . $fn(); }
        catch (Throwable $e) { $log[] = "$name: ERRO " . $e->getMessage(); error_log("cron $name: " . $e->getMessage()); }
    };
    $step('base de dados', fn() => panel_db_line());
    $step('pedidos guardados durante falhas', fn() => leads_import_spool() . ' importados');
    $step('pedidos antigos (privacidade)', fn() => leads_expire($now) . ' apagados');
    $step('visitas antigas', fn() => stats_expire($now) . ' linhas apagadas');
    $step('atividade antiga', fn() => db_q('DELETE FROM activity WHERE created_at < ?', [db_now($now - PANEL_ACTIVITY_KEEP_DAYS * 86400)])->rowCount() . ' linhas apagadas');
    $step('limites de tentativas', fn() => db_q('DELETE FROM rate_hits WHERE created_at < ?', [$now - 86400])->rowCount() . ' linhas apagadas');
    $step('zips de galerias', function () use ($now) {
        $n = 0;
        foreach (glob(store_dir() . '/galleries/*/*.zip') ?: [] as $z) if (filemtime($z) < $now - 7 * 86400 && @unlink($z)) $n++;
        return "$n apagados";
    });
    $step('cópia de segurança', function () { $b = panel_backup_now(); return $b['name'] . ' (' . $b['sizeKb'] . ' KB)'; });
    $step('resumo por email', fn() => panel_send_digest($now));
    settings_set('cronLastRun', ['at' => gmdate('c', $now), 'log' => $log]);
    return $log;
}

/** The email summary: daily when something happened, plus a fuller one on Mondays. */
function panel_digest_text(?int $now = null): array {
    $now ??= time();
    $since = db_now($now - 86400);
    $lines = [];
    $new = db_all('SELECT id, name, business, service FROM leads WHERE created_at >= ? ORDER BY created_at', [$since]);
    if ($new) {
        $lines[] = count($new) === 1 ? 'Novo pedido:' : count($new) . ' novos pedidos:';
        foreach ($new as $r) $lines[] = '— ' . $r['name'] . ($r['business'] ? ' (' . $r['business'] . ')' : '') . ' · ' . (SITE_SERVICES[$r['service']]['name'] ?? 'Outro');
        $lines[] = '';
    }
    $todo = array_values(array_filter(panel_todo($now), fn($t) => $t['tone'] !== 'info'));
    if ($todo) {
        $lines[] = 'Para hoje:';
        foreach (array_slice($todo, 0, 10) as $t) $lines[] = '— ' . $t['title'] . ' (' . $t['detail'] . ')';
        $lines[] = '';
    }
    $clients = array_column(db_all("SELECT summary FROM activity WHERE by_user = 'cliente' AND created_at >= ? ORDER BY id", [$since]), 'summary');
    if ($clients) {
        $lines[] = 'Clientes:';
        foreach ($clients as $c) $lines[] = '— ' . $c;
        $lines[] = '';
    }
    $weekly = gmdate('N', $now) === '1';
    if ($weekly) {
        $r = stats_report(7, $now);
        $leads7 = (int)db_val('SELECT COUNT(*) FROM leads WHERE created_at >= ?', [db_now($now - 7 * 86400)]);
        $lines[] = 'A semana no site:';
        $lines[] = '— ' . $r['totals']['views'] . ' visitas (semana anterior: ' . $r['previous']['views'] . ')';
        $lines[] = '— ' . $leads7 . ' ' . ($leads7 === 1 ? 'pedido' : 'pedidos') . ' de orçamento';
        if ($r['sources']) $lines[] = '— Origem principal: ' . $r['sources'][0]['name'];
        $lines[] = '';
    }
    return ['hasNews' => (bool)($new || $todo || $clients), 'weekly' => $weekly, 'text' => implode("\n", $lines)];
}

function panel_send_digest(?int $now = null): string {
    $now ??= time();
    $to = (string)(leads_settings()['leadsEmail'] ?? '');
    if ($to === '') return 'sem email definido';
    // At most one summary a day, however many times the job runs.
    $today = gmdate('Y-m-d', $now);
    if (settings_get('digestSentOn') === $today) return 'já enviado hoje';
    $s = panel_digest_settings();
    $d = panel_digest_text($now);
    if (!(($s['daily'] && $d['hasNews']) || ($s['weekly'] && $d['weekly']))) return 'nada a enviar';
    $subject = ($d['weekly'] ? 'Resumo da semana' : 'Resumo do dia') . ' — Painel Júlia Pamplona';
    $body = "Bom dia!\n\n" . $d['text'] . "Abrir o painel: " . SITE_URL . "/admin/\n\n(Para deixar de receber, desliga os resumos em Definições.)\n";
    if (!leads_mail($to, $subject, $body)) return 'não enviado';
    settings_set('digestSentOn', $today);
    return 'enviado';
}

/** The database in one line, for the cron output in hPanel. */
function panel_db_line(): string {
    $i = db_info();
    $t = $i['tables'];
    $kind = $i['driver'] === 'mysql' ? trim('MySQL ' . $i['server']) : 'SQLite (ficheiro na pasta privada)';
    return "$kind, {$t['leads']} pedidos, {$t['clients']} clientes, {$t['proposals']} propostas, {$t['galleries']} galerias, "
        . "{$t['hits']} linhas de visitas, {$i['sizeMb']} MB";
}
