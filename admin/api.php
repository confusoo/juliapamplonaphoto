<?php
// JSON API for the Painel. POST /admin/api.php?a=<action> (downloads: GET).
require_once __DIR__ . '/lib/auth.php';
require_once __DIR__ . '/lib/upload.php';
require_once __DIR__ . '/lib/panel.php';

header('Cache-Control: no-store, private');
header('X-LiteSpeed-Cache-Control: no-cache');
header('X-Content-Type-Options: nosniff');

function reply(int $status, array $body): void {
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($body + ['ok' => $status < 300], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

/** [status, data|error] from the library → a reply under $key. */
function reply_result(array $r, string $key): void {
    [$status, $data] = $r;
    $status < 300 ? reply($status, [$key => $data]) : reply($status, ['error' => $data]);
}

function client_ip(): string { return (string)($_SERVER['REMOTE_ADDR'] ?? ''); }

function other_user(string $user): string {
    foreach (array_keys(AUTH_USERS) as $u) if ($u !== $user) return $u;
    return $user;
}

function session_payload(string $user): array {
    $other = other_user($user);
    $portfolio = store_read();
    return [
        'user' => $user,
        'name' => AUTH_USERS[$user],
        'other' => ['user' => $other, 'name' => AUTH_USERS[$other]],
        'csrf' => auth_csrf_token(),
        'portfolio' => $portfolio,
        'meta' => panel_meta($portfolio),
        'imaging' => images_engine(),
        'maxUploadMb' => (int)(UPLOAD_MAX_BYTES / 1048576),
    ];
}

function leads_payload(array $f = []): array {
    $services = array_map(fn($s) => $s['name'], SITE_SERVICES) + ['outro' => 'Outro'];
    $packages = [];
    foreach (SITE_SERVICES as $slug => $s) foreach ($s['packages'] as $pk) $packages[] = ['id' => $pk['id'], 'name' => $pk['name'], 'service' => $s['name'], 'path' => $s['path']];
    return [
        'leads' => leads_list($f),
        'leadsEmail' => (string)(leads_settings()['leadsEmail'] ?? ''),
        'statuses' => LEADS_STATUSES,
        'services' => $services,
        'packages' => $packages,
        'stats' => stats_summary(30),
        'storyTitles' => array_column(store_read()['stories'] ?? [], 'title', 'slug'),
    ];
}

/** A request with everything linked to it: timeline, proposals, galleries, client. */
function lead_full(string $id): ?array {
    $lead = leads_get($id);
    if (!$lead) return null;
    $lead['proposals'] = proposals_list(['lead' => $id]);
    $lead['galleries'] = array_values(array_filter(galleries_list(), fn($g) => $g['leadId'] === $id));
    $lead['client'] = null;
    if ($lead['clientId']) {
        $c = db_one('SELECT * FROM clients WHERE id = ?', [$lead['clientId']]);
        $lead['client'] = $c ? clients_format($c) : null;
    }
    return $lead;
}

function lead_or_404(string $id): array {
    $lead = lead_full($id);
    if (!$lead) reply(404, ['error' => 'Este pedido já não existe.']);
    return $lead;
}

function invite_url(string $token): string {
    $scheme = auth_cookie_secure() ? 'https' : 'http';
    return $scheme . '://' . ($_SERVER['HTTP_HOST'] ?? 'localhost') . '/admin/?convite=' . $token;
}

/** The title of a portfolio card, for the activity log. */
function card_title(array $portfolio, string $id): string {
    $i = store_index($portfolio, $id);
    return $i >= 0 ? (string)($portfolio['projects'][$i]['title'] ?? $id) : $id;
}

function send_download(string $path, string $name, string $type): void {
    header('Content-Type: ' . $type);
    header('Content-Disposition: attachment; filename="' . $name . '"');
    header('Content-Length: ' . filesize($path));
    readfile($path);
    exit;
}

$action = (string)($_GET['a'] ?? '');
$input = str_starts_with($_SERVER['CONTENT_TYPE'] ?? '', 'application/json')
    ? (json_decode((string)file_get_contents('php://input'), true) ?: [])
    : $_POST;
$downloads = ['backup', 'backup_file', 'export'];

try {
    if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST' && !in_array($action, $downloads, true)) reply(405, ['error' => 'Método inválido.']);

    // ---- Actions that don't need a session ----
    if ($action === 'login') {
        $r = auth_login((string)($input['user'] ?? ''), (string)($input['password'] ?? ''), client_ip());
        if (!$r['ok']) {
            $min = isset($r['retryAfter']) ? (int)ceil($r['retryAfter'] / 60) : 0;
            reply($min ? 429 : 401, ['error' => $min
                ? "Demasiadas tentativas. Tenta de novo daqui a $min " . ($min === 1 ? 'minuto' : 'minutos') . '.'
                : 'Nome ou palavra-passe incorretos.']);
        }
        auth_start_session($r['user'], !empty($input['remember']));
        reply(200, session_payload($r['user']));
    }
    if ($action === 'invite_check') {
        $user = auth_invite_user((string)($input['token'] ?? ''));
        $user ? reply(200, ['user' => $user, 'name' => AUTH_USERS[$user]]) : reply(404, ['error' => 'Este link já foi usado ou expirou. Pede um novo.']);
    }
    if ($action === 'invite_accept') {
        $password = (string)($input['password'] ?? '');
        if (mb_strlen($password) < AUTH_MIN_PASSWORD) reply(422, ['error' => 'A palavra-passe precisa de pelo menos ' . AUTH_MIN_PASSWORD . ' caracteres.']);
        $user = auth_accept_invite((string)($input['token'] ?? ''), $password);
        if (!$user) reply(404, ['error' => 'Este link já foi usado ou expirou. Pede um novo.']);
        auth_start_session($user, true);
        reply(200, session_payload($user));
    }

    // ---- Everything else needs a signed-in user ----
    $user = auth_current_user();
    if (!$user) reply(401, ['error' => 'Sessão terminada. Entra de novo.']);

    if ($action === 'me' || $action === 'list') reply(200, session_payload($user));

    if ($action === 'backup') {
        $zipPath = tempnam(sys_get_temp_dir(), 'painel');
        $zip = new ZipArchive();
        $zip->open($zipPath, ZipArchive::OVERWRITE);
        $zip->addFromString('portfolio.json', json_encode(store_read(), JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
        $zip->addFromString('dados.json', json_encode(panel_export(), JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
        @set_time_limit(300);
        foreach (glob(store_dir() . '/originals/*') ?: [] as $file) {   // the camera originals (already compressed: store as-is)
            $zip->addFile($file, 'originais/' . basename($file));
            $zip->setCompressionName('originais/' . basename($file), ZipArchive::CM_STORE);
        }
        foreach (glob(store_dir() . '/photos/*') ?: [] as $photo) {
            if (str_ends_with($photo, '-1600.jpg')) continue;            // the 3200 version and originals are enough
            $zip->addFile($photo, 'site/' . basename($photo));
            $zip->setCompressionName('site/' . basename($photo), ZipArchive::CM_STORE);
        }
        $zip->close();
        header('Content-Type: application/zip');
        header('Content-Disposition: attachment; filename="juliapamplona-copia-' . date('Y-m-d') . '.zip"');
        header('Content-Length: ' . filesize($zipPath));
        readfile($zipPath);
        unlink($zipPath);
        exit;
    }
    if ($action === 'backup_file') {
        $path = panel_backup_path((string)($_GET['name'] ?? ''));
        if (!$path) reply(404, ['error' => 'Cópia não encontrada.']);
        send_download($path, basename($path), 'application/gzip');
    }
    if ($action === 'export') {
        $tmp = tempnam(sys_get_temp_dir(), 'painel');
        file_put_contents($tmp, json_encode(panel_export(), JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
        header('Content-Type: application/json; charset=utf-8');
        header('Content-Disposition: attachment; filename="juliapamplona-dados-' . date('Y-m-d') . '.json"');
        header('Content-Length: ' . filesize($tmp));
        readfile($tmp);
        unlink($tmp);
        exit;
    }

    if (!auth_csrf_valid($_SERVER['HTTP_X_CSRF_TOKEN'] ?? null)) reply(403, ['error' => 'Sessão desatualizada. Recarrega a página.']);

    $id = (string)($input['id'] ?? '');
    switch ($action) {
        // ---- account ----
        case 'logout':
            auth_logout();
            reply(200, []);
        case 'change_password':
            if (mb_strlen((string)($input['new'] ?? '')) < AUTH_MIN_PASSWORD) reply(422, ['error' => 'A nova palavra-passe precisa de pelo menos ' . AUTH_MIN_PASSWORD . ' caracteres.']);
            if (!auth_change_password($user, (string)($input['old'] ?? ''), (string)$input['new'])) reply(422, ['error' => 'A palavra-passe atual não está certa.']);
            activity_log($user, 'palavra_passe', AUTH_USERS[$user] . ' mudou a palavra-passe');
            reply(200, []);
        case 'invite':
            $who = other_user($user);
            reply(200, ['url' => invite_url(auth_create_invite($who)), 'name' => AUTH_USERS[$who]]);

        // ---- dashboard, search, activity, numbers ----
        case 'dashboard':
            reply(200, panel_dashboard());
        case 'counts':
            reply(200, panel_counts());
        case 'service_texts':
            reply(200, ['services' => panel_service_texts()]);
        case 'search':
            reply(200, ['results' => panel_search((string)($input['q'] ?? ''))]);
        case 'activity':
            reply(200, ['activity' => activity_recent((int)($input['limit'] ?? 50), (int)($input['before'] ?? 0))]);
        case 'analytics':
            $days = (int)($input['days'] ?? 30);
            reply(200, stats_report($days) + ['leads' => panel_lead_stats($days)]);

        // ---- portfolio (public content) ----
        case 'upload':
            @set_time_limit(300);
            if (store_index(store_read(), $id) >= 0) reply(200, ['portfolio' => store_read()]); // retried upload: already there
            $saved = upload_save($_FILES['file'] ?? []);
            $r = store_apply('add', [
                'id' => $id,
                'title' => (string)($input['title'] ?? 'Nova fotografia'),
                'alt' => (string)($input['alt'] ?? ''),
                'layout' => $saved['layout'],
                'category' => (string)($input['category'] ?? ''),
                'image' => $saved['image'],
                'imageLarge' => $saved['imageLarge'],
                'gallery' => (string)($input['gallery'] ?? '1'),
                'story' => (string)($input['story'] ?? ''),
            ]);
            if ($r['status'] === 200) activity_log($user, 'foto_adicionada', 'Nova fotografia: ' . card_title($r['portfolio'], $id), 'foto', $id);
            reply($r['status'], ['portfolio' => $r['portfolio'], 'error' => $r['error']]);
        case 'replace':
            @set_time_limit(300);
            if (store_index(store_read(), $id) < 0) reply(404, ['portfolio' => store_read(), 'error' => 'not found']);
            $saved = upload_save($_FILES['file'] ?? []);
            $r = store_apply('replace', ['id' => $id, 'image' => $saved['image'], 'imageLarge' => $saved['imageLarge'], 'layout' => $saved['layout']]);
            if ($r['status'] === 200) activity_log($user, 'foto_substituida', 'Fotografia substituída: ' . card_title($r['portfolio'], $id), 'foto', $id);
            reply($r['status'], ['portfolio' => $r['portfolio'], 'error' => $r['error']]);
        case 'prices':
        case 'story_save':
        case 'story_delete':
        case 'copy':
        case 'mark':
        case 'set_feature':
        case 'undo_feature':
        case 'undo_replace':
        case 'update':
        case 'move':
        case 'toggle':
        case 'delete':
        case 'undo':
        case 'testimonials':
        case 'service_copy':
            $before = store_read();
            $r = store_apply($action, $input);
            if ($r['status'] === 200) {
                $summary = match ($action) {
                    'prices' => 'Preços atualizados',
                    'story_save' => 'História guardada: ' . store_clean_text($input['title'] ?? '', 120),
                    'story_delete' => 'História apagada',
                    'copy' => 'Texto do site editado',
                    'mark' => 'Símbolo do site alterado',
                    'set_feature' => 'Nova foto de ' . (($input['which'] ?? '') === 'about' ? '«Sobre»' : 'capa') . ': ' . card_title($r['portfolio'], $id),
                    'toggle' => (store_index($r['portfolio'], $id) >= 0 && ($r['portfolio']['projects'][store_index($r['portfolio'], $id)]['visible'] ?? true) === false ? 'Fotografia escondida: ' : 'Fotografia mostrada: ') . card_title($r['portfolio'], $id),
                    'delete' => 'Fotografia apagada: ' . card_title($before, $id),
                    'testimonials' => 'Testemunhos atualizados',
                    'service_copy' => 'Texto de serviço editado: ' . (SITE_SERVICES[$input['service'] ?? '']['name'] ?? ''),
                    default => null,
                };
                if ($summary) activity_log_merge($user, 'site_' . $action, $summary, 'site', $id, in_array($action, ['copy', 'mark', 'prices', 'service_copy', 'testimonials'], true) ? 1800 : 0);
            }
            reply($r['status'], ['portfolio' => $r['portfolio'], 'error' => $r['error']]);

        // ---- requests (pedidos) ----
        case 'leads':
            reply(200, leads_payload($input));
        case 'lead_get':
            reply(200, ['lead' => lead_or_404($id)]);
        case 'lead_update':
            $before = leads_get($id);
            if (!$before) reply(404, ['error' => 'Este pedido já não existe.']);
            $fields = array_intersect_key($input, array_flip(['status', 'quote', 'followUp', 'tags', 'clientId']));
            if ($err = leads_update($id, $fields, $user)) reply(422, ['error' => $err]);
            if (isset($fields['status']) && $fields['status'] !== $before['status']) {
                activity_log($user, 'pedido_estado', $before['name'] . ': ' . LEADS_STATUSES[$before['status']] . ' → ' . LEADS_STATUSES[$fields['status']], 'pedido', $id);
            }
            reply(200, ['lead' => lead_or_404($id)]);
        case 'lead_note':
            if (!leads_note($id, (string)($input['text'] ?? ''), $user)) reply(422, ['error' => 'Escreve a nota primeiro.']);
            reply(200, ['lead' => lead_or_404($id)]);
        case 'lead_replied':
            if (!leads_replied($id, (string)($input['channel'] ?? 'email'), $user)) reply(404, ['error' => 'Este pedido já não existe.']);
            $lead = lead_or_404($id);
            activity_log($user, 'pedido_respondido', 'Resposta a ' . $lead['name'] . (($input['channel'] ?? '') === 'whatsapp' ? ' por WhatsApp' : ' por email'), 'pedido', $id);
            reply(200, ['lead' => $lead]);
        case 'lead_to_client':
            $cid = clients_from_lead($id, $user);
            if (!$cid) reply(404, ['error' => 'Este pedido já não existe.']);
            reply(200, ['clientId' => $cid, 'lead' => lead_or_404($id)]);
        case 'lead_status':
            leads_set_status($id, (string)($input['status'] ?? ''), $user)
                ? reply(200, leads_payload()) : reply(422, ['error' => 'Pedido ou estado inválido.'] + leads_payload());
        case 'lead_quote':
            leads_set_quote($id, $input['quote'] ?? '', $user)
                ? reply(200, leads_payload()) : reply(422, ['error' => 'Escreve só o valor, em euros.'] + leads_payload());
        case 'lead_delete':
            $name = (string)db_val('SELECT name FROM leads WHERE id = ?', [$id]);
            if (!leads_delete($id, $user)) reply(404, ['error' => 'Este pedido já não existe.'] + leads_payload());
            activity_log($user, 'pedido_apagado', 'Pedido apagado: ' . $name, 'pedido', $id);
            reply(200, leads_payload());
        case 'leads_email':
            leads_set_email((string)($input['email'] ?? ''))
                ? reply(200, leads_payload()) : reply(422, ['error' => 'Este email não parece certo.'] + leads_payload());

        // ---- clients ----
        case 'clients':
            reply(200, ['clients' => clients_list((string)($input['q'] ?? ''))]);
        case 'client_get':
            $c = clients_get((int)$id);
            $c ? reply(200, ['client' => $c]) : reply(404, ['error' => 'Este cliente já não existe.']);
        case 'client_save':
            reply_result(clients_save($input, $user), 'client');
        case 'client_delete':
            clients_delete((int)$id, $user) ? reply(200, []) : reply(404, ['error' => 'Este cliente já não existe.']);

        // ---- proposals ----
        case 'proposals':
            reply(200, ['proposals' => proposals_list($input), 'business' => crm_business()]);
        case 'proposal_get':
            $p = proposals_get((int)$id);
            $p ? reply(200, ['proposal' => $p, 'business' => crm_business()]) : reply(404, ['error' => 'Esta proposta já não existe.']);
        case 'proposal_draft':
            reply(200, ['draft' => proposals_draft((string)($input['leadId'] ?? ''), (int)($input['clientId'] ?? 0), (string)($input['package'] ?? '')), 'business' => crm_business()]);
        case 'proposal_item':
            $it = proposals_item_for_package((string)($input['package'] ?? ''));
            $it ? reply(200, ['item' => $it]) : reply(404, ['error' => 'Pacote desconhecido.']);
        case 'proposal_save':
            reply_result(proposals_save($input, $user), 'proposal');
        case 'proposal_sent':
            if (!proposals_mark_sent((int)$id, $user)) reply(404, ['error' => 'Esta proposta já não existe.']);
            reply(200, ['proposal' => proposals_get((int)$id)]);
        case 'proposal_duplicate':
            $p = proposals_get((int)$id);
            if (!$p) reply(404, ['error' => 'Esta proposta já não existe.']);
            reply_result(proposals_save(['title' => $p['title'] . ' (cópia)', 'validUntil' => gmdate('Y-m-d', time() + 30 * 86400)] + array_intersect_key($p, array_flip(['leadId', 'clientId', 'clientName', 'clientEmail', 'intro', 'items', 'discount', 'terms'])), $user), 'proposal');
        case 'proposal_delete':
            proposals_delete((int)$id, $user) ? reply(200, []) : reply(404, ['error' => 'Esta proposta já não existe.']);

        // ---- client galleries ----
        case 'galleries':
            reply(200, ['galleries' => galleries_list()]);
        case 'gallery_get':
            $g = galleries_get((int)$id);
            $g ? reply(200, ['gallery' => $g]) : reply(404, ['error' => 'Esta galeria já não existe.']);
        case 'gallery_save':
            reply_result(galleries_save($input, $user), 'gallery');
        case 'gallery_delete':
            galleries_delete((int)$id, $user) ? reply(200, []) : reply(404, ['error' => 'Esta galeria já não existe.']);
        case 'gallery_upload':
            @set_time_limit(300);
            reply(200, ['photo' => gallery_add_photo((int)($input['gallery'] ?? 0), $_FILES['file'] ?? [], (string)($input['name'] ?? ''))]);
        case 'gallery_photo_delete':
            gallery_photo_delete((int)($input['gallery'] ?? 0), (int)($input['photo'] ?? 0)) ? reply(200, []) : reply(404, ['error' => 'Esta fotografia já não existe.']);
        case 'gallery_reorder':
            gallery_reorder((int)($input['gallery'] ?? 0), array_map('intval', (array)($input['ids'] ?? [])));
            reply(200, []);
        case 'gallery_cover':
            gallery_set_cover((int)($input['gallery'] ?? 0), (int)($input['photo'] ?? 0)) ? reply(200, []) : reply(404, ['error' => 'Esta fotografia já não existe.']);

        // ---- settings and system ----
        case 'settings':
            reply(200, panel_settings());
        case 'settings_save':
            if ($err = panel_settings_save($input)) reply(422, ['error' => $err]);
            activity_log($user, 'definicoes', 'Definições alteradas');
            reply(200, panel_settings());
        case 'template_save':
            if (!crm_set_template((string)($input['key'] ?? ''), (string)($input['subject'] ?? ''), (string)($input['body'] ?? ''))) reply(422, ['error' => 'Modelo desconhecido.']);
            reply(200, panel_settings());
        case 'system':
            reply(200, panel_system());
        case 'backup_now':
            $b = panel_backup_now();
            activity_log($user, 'copia', 'Cópia de segurança feita: ' . $b['name']);
            reply(200, ['backup' => $b, 'backups' => panel_backups()]);
    }
    reply(404, ['error' => 'Ação desconhecida.']);
} catch (UploadError $e) {
    reply($e->getCode() ?: 422, ['error' => $e->getMessage()]);
} catch (Throwable $e) {
    error_log('Painel: ' . $e->getMessage() . ' @ ' . $e->getFile() . ':' . $e->getLine());
    reply(500, ['error' => 'Algo correu mal no servidor. Tenta de novo.']);
}
