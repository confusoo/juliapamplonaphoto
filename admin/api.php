<?php
// JSON API for the Painel. POST /admin/api.php?a=<action>
require_once __DIR__ . '/lib/auth.php';
require_once __DIR__ . '/lib/upload.php';
require_once __DIR__ . '/lib/leads.php';
require_once __DIR__ . '/lib/services.php';
require_once __DIR__ . '/lib/stats.php';

header('Cache-Control: no-store, private');
header('X-LiteSpeed-Cache-Control: no-cache');
header('X-Content-Type-Options: nosniff');

function reply(int $status, array $body): void {
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($body + ['ok' => $status < 300], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

function client_ip(): string { return (string)($_SERVER['REMOTE_ADDR'] ?? ''); }

function other_user(string $user): string {
    foreach (array_keys(AUTH_USERS) as $u) if ($u !== $user) return $u;
    return $user;
}

function session_payload(string $user): array {
    $other = other_user($user);
    return [
        'user' => $user,
        'name' => AUTH_USERS[$user],
        'other' => ['user' => $other, 'name' => AUTH_USERS[$other]],
        'csrf' => auth_csrf_token(),
        'portfolio' => store_read(),
        'imaging' => images_engine(),
        'maxUploadMb' => (int)(UPLOAD_MAX_BYTES / 1048576),
    ];
}

function leads_payload(): array {
    $services = array_map(fn($s) => $s['name'], SITE_SERVICES) + ['outro' => 'Outro'];
    $packages = [];
    foreach (SITE_SERVICES as $slug => $s) foreach ($s['packages'] as $pk) $packages[] = ['id' => $pk['id'], 'name' => $pk['name'], 'service' => $s['name'], 'path' => $s['path']];
    return [
        'leads' => leads_list(),
        'leadsEmail' => (string)(leads_settings()['leadsEmail'] ?? ''),
        'statuses' => LEADS_STATUSES,
        'services' => $services,
        'packages' => $packages,
        'stats' => stats_summary(30),
        'storyTitles' => array_column(store_read()['stories'] ?? [], 'title', 'slug'),
    ];
}

function invite_url(string $token): string {
    $scheme = auth_cookie_secure() ? 'https' : 'http';
    return $scheme . '://' . ($_SERVER['HTTP_HOST'] ?? 'localhost') . '/admin/?convite=' . $token;
}

$action = (string)($_GET['a'] ?? '');
$input = str_starts_with($_SERVER['CONTENT_TYPE'] ?? '', 'application/json')
    ? (json_decode((string)file_get_contents('php://input'), true) ?: [])
    : $_POST;

try {
    if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST' && $action !== 'backup') reply(405, ['error' => 'Método inválido.']);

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

    if (!auth_csrf_valid($_SERVER['HTTP_X_CSRF_TOKEN'] ?? null)) reply(403, ['error' => 'Sessão desatualizada. Recarrega a página.']);

    switch ($action) {
        case 'logout':
            auth_logout();
            reply(200, []);
        case 'change_password':
            if (mb_strlen((string)($input['new'] ?? '')) < AUTH_MIN_PASSWORD) reply(422, ['error' => 'A nova palavra-passe precisa de pelo menos ' . AUTH_MIN_PASSWORD . ' caracteres.']);
            auth_change_password($user, (string)($input['old'] ?? ''), (string)$input['new'])
                ? reply(200, [])
                : reply(422, ['error' => 'A palavra-passe atual não está certa.']);
        case 'invite':
            $who = other_user($user);
            reply(200, ['url' => invite_url(auth_create_invite($who)), 'name' => AUTH_USERS[$who]]);
        case 'upload':
            @set_time_limit(300);
            $id = (string)($input['id'] ?? '');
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
            reply($r['status'], ['portfolio' => $r['portfolio'], 'error' => $r['error']]);
        case 'replace':
            @set_time_limit(300);
            $id = (string)($input['id'] ?? '');
            if (store_index(store_read(), $id) < 0) reply(404, ['portfolio' => store_read(), 'error' => 'not found']);
            $saved = upload_save($_FILES['file'] ?? []);
            $r = store_apply('replace', ['id' => $id, 'image' => $saved['image'], 'imageLarge' => $saved['imageLarge'], 'layout' => $saved['layout']]);
            reply($r['status'], ['portfolio' => $r['portfolio'], 'error' => $r['error']]);
        case 'prices':
            $r = store_apply('prices', $input);
            reply($r['status'], ['portfolio' => $r['portfolio'], 'error' => $r['error']]);
        case 'story_save':
        case 'story_delete':
            $r = store_apply($action, $input);
            reply($r['status'], ['portfolio' => $r['portfolio'], 'error' => $r['error']]);
        case 'leads':
            reply(200, leads_payload());
        case 'lead_status':
            leads_set_status((string)($input['id'] ?? ''), (string)($input['status'] ?? ''))
                ? reply(200, leads_payload()) : reply(422, ['error' => 'Pedido ou estado inválido.'] + leads_payload());
        case 'lead_quote':
            leads_set_quote((string)($input['id'] ?? ''), $input['quote'] ?? '')
                ? reply(200, leads_payload()) : reply(422, ['error' => 'Escreve só o valor, em euros.'] + leads_payload());
        case 'lead_delete':
            leads_delete((string)($input['id'] ?? '')) ? reply(200, leads_payload()) : reply(404, ['error' => 'Este pedido já não existe.'] + leads_payload());
        case 'leads_email':
            leads_set_email((string)($input['email'] ?? ''))
                ? reply(200, leads_payload()) : reply(422, ['error' => 'Este email não parece certo.'] + leads_payload());
        case 'copy':
        case 'mark':
            $r = store_apply($action, $input);
            reply($r['status'], ['portfolio' => $r['portfolio'], 'error' => $r['error']]);
        case 'set_feature':
        case 'undo_feature':
        case 'undo_replace':
        case 'update':
        case 'move':
        case 'toggle':
        case 'delete':
        case 'undo':
            $r = store_apply($action, $input);
            reply($r['status'], ['portfolio' => $r['portfolio'], 'error' => $r['error']]);
    }
    reply(404, ['error' => 'Ação desconhecida.']);
} catch (UploadError $e) {
    reply($e->getCode() ?: 422, ['error' => $e->getMessage()]);
} catch (Throwable $e) {
    error_log('Painel: ' . $e->getMessage());
    reply(500, ['error' => 'Algo correu mal no servidor. Tenta de novo.']);
}
