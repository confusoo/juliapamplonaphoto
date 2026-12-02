<?php
// JSON API for the Painel. POST /admin/api.php?a=<action>
require_once __DIR__ . '/lib/auth.php';
require_once __DIR__ . '/lib/upload.php';

header('Cache-Control: no-store');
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
        foreach (glob(store_dir() . '/photos/*') ?: [] as $photo) $zip->addFile($photo, 'photos/' . basename($photo));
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
            $saved = upload_save($_FILES['file'] ?? []);
            $r = store_apply('add', [
                'id' => (string)($input['id'] ?? ''),
                'title' => (string)($input['title'] ?? 'Nova fotografia'),
                'alt' => (string)($input['alt'] ?? ''),
                'layout' => (string)($input['layout'] ?? ''),
                'category' => (string)($input['category'] ?? ''),
                'image' => $saved['image'],
            ]);
            reply($r['status'], ['portfolio' => $r['portfolio'], 'error' => $r['error']]);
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
