<?php
// /galeria/{token}: the client's private gallery — see the photos, mark favourites,
// send the selection to Júlia and download everything.
require_once __DIR__ . '/admin/lib/layout.php';
require_once __DIR__ . '/admin/lib/galleries.php';
require_once __DIR__ . '/admin/lib/stats.php';
require_once __DIR__ . '/admin/lib/auth.php';

header('Cache-Control: no-store, private');
header('X-LiteSpeed-Cache-Control: no-cache');
header('X-Robots-Tag: noindex, nofollow, noarchive');

$e = 'layout_e';
$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
$action = (string)($_GET['a'] ?? '');

function gallery_json(int $status, array $body): void {
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($body + ['ok' => $status < 300], JSON_UNESCAPED_UNICODE);
    exit;
}

function gallery_message(string $title, string $text, int $code = 200): void {
    http_response_code($code);
    header('Content-Type: text/html; charset=utf-8');
    echo layout_client_page(['title' => 'Galeria — Júlia Pamplona', 'class' => 'client-msg', 'body' =>
        '<section class="client-card client-note"><p class="eyebrow"><span class="eyebrow-star jp-mark" aria-hidden="true"></span> Galeria</p>'
        . '<h1>' . layout_e($title) . '</h1><p>' . layout_e($text) . '</p>'
        . '<a class="contact-button" href="' . layout_e(SITE_DM) . '">Falar com a Júlia <span>↗</span></a></section>']);
    exit;
}

try {
    $g = gallery_row_by_token((string)($_GET['t'] ?? ''));
} catch (Throwable $ex) {
    error_log('galeria: ' . $ex->getMessage());
    gallery_message('Volte daqui a pouco.', 'Não foi possível abrir a galeria agora. Tente de novo dentro de alguns minutos.', 503);
}
if (!$g) gallery_message('Esta galeria não existe.', 'O link pode ter mudado. Se recebeu este link da Júlia, peça-lhe um novo.', 404);
$admin = isset($_COOKIE['painel']) ? auth_peek_user() : null;
if (!$admin && !gallery_is_open($g)) {
    gallery_expired($g) && $g['status'] === 'publicada'
        ? gallery_message('Esta galeria já expirou.', 'Esteve disponível até ' . layout_date_pt((string)$g['expires_on']) . '. Se precisa das fotografias, fale com a Júlia.', 410)
        : gallery_message('Esta galeria não está disponível.', $g['status'] === 'rascunho' ? 'A galeria ainda está a ser preparada. Volte em breve!' : 'Fale com a Júlia se precisar das fotografias.', 404);
}

// ---- password ----
if (!$admin && !gallery_has_access($g)) {
    $err = '';
    if ($method === 'POST' && $action === 'entrar') {
        $err = (string)gallery_unlock($g, (string)($_POST['palavra'] ?? ''), (string)($_SERVER['REMOTE_ADDR'] ?? ''));
        if ($err === '') {
            header('Location: /galeria/' . rawurlencode($g['token']), true, 303);
            exit;
        }
    }
    if ($method === 'POST' && $action !== 'entrar') gallery_json(403, ['error' => 'Entre primeiro com a palavra-passe.']);
    header('Content-Type: text/html; charset=utf-8');
    echo layout_client_page(['title' => $g['title'] . ' — Galeria · Júlia Pamplona', 'class' => 'client-msg', 'body' =>
        '<form class="client-card client-note gal-gate quote-form" method="post" action="/galeria/' . $e($g['token']) . '?a=entrar">'
        . '<p class="eyebrow"><span class="eyebrow-star jp-mark" aria-hidden="true"></span> Galeria privada</p>'
        . '<h1>' . $e($g['title']) . '</h1><p>Esta galeria tem palavra-passe. Encontra-a na mensagem da Júlia.</p>'
        . ($err ? '<p class="quote-alert" role="alert">' . $e($err) . '</p>' : '')
        . '<label class="field"><span>Palavra-passe</span><input type="password" name="palavra" required autocomplete="current-password" autofocus></label>'
        . '<button class="contact-button" type="submit">Ver fotografias <span>↗</span></button></form>']);
    exit;
}

// ---- actions from the page ----
if ($method === 'POST') {
    $in = json_decode((string)file_get_contents('php://input'), true) ?: [];
    if (($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '') !== 'galeria') gallery_json(400, ['error' => 'Pedido inválido.']);
    if ($admin) gallery_json(403, ['error' => 'Pré-visualização: só o cliente pode escolher e enviar.']);
    if ($action === 'favorita') {
        if (!gallery_toggle_favorite($g, (int)($in['photo'] ?? 0), !empty($in['on']))) gallery_json(404, ['error' => 'Não foi possível guardar.']);
        gallery_json(200, ['favorites' => (int)db_val('SELECT COUNT(*) FROM gallery_photos WHERE gallery_id = ? AND favorite = 1', [$g['id']])]);
    }
    if ($action === 'selecao') {
        if (!$g['allow_favorites']) gallery_json(403, ['error' => 'Esta galeria não tem seleção.']);
        gallery_json(200, ['count' => gallery_send_selection($g, (string)($in['note'] ?? ''))]);
    }
    gallery_json(404, ['error' => 'Ação desconhecida.']);
}
if ($action === 'zip') {
    if (!$g['allow_download']) gallery_message('Descargas desligadas.', 'Esta galeria é só para ver. Fale com a Júlia se precisar dos ficheiros.', 403);
    $zip = gallery_zip($g);
    if (!$zip) gallery_message('Ainda sem fotografias.', 'Esta galeria ainda não tem fotografias para descarregar.', 404);
    if (!$admin) gallery_count_download($g, 'zip');
    $name = store_slugify($g['title']) . '.zip';
    header('Content-Type: application/zip');
    header('Content-Disposition: attachment; filename="' . $name . '"');
    header('Content-Length: ' . filesize($zip));
    readfile($zip);
    exit;
}

// ---- the gallery ----
if (!$admin && !stats_is_bot((string)($_SERVER['HTTP_USER_AGENT'] ?? ''))) gallery_count_view($g);
$photos = db_all('SELECT * FROM gallery_photos WHERE gallery_id = ? ORDER BY sort, id', [$g['id']]);
$count = count($photos);
$favs = count(array_filter($photos, fn($p) => (int)$p['favorite'] === 1));
$bytes = array_sum(array_map(fn($p) => (int)$p['bytes'], $photos));
$canFav = (bool)$g['allow_favorites'];
$canDl = (bool)$g['allow_download'];
$heart = '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M12 20.6s-7.6-4.6-9.4-9.3C1.4 8 3.4 4.6 6.9 4.4c2-.1 3.6 1 5.1 3 1.5-2 3.1-3.1 5.1-3 3.5.2 5.5 3.6 4.3 6.9-1.8 4.7-9.4 9.3-9.4 9.3z"/></svg>';

$grid = '';
foreach ($photos as $i => $p) {
    $ratio = $p['height'] > 0 ? round($p['width'] / $p['height'], 4) : 1.5;
    $grid .= '<figure class="gal-item" data-id="' . (int)$p['id'] . '"' . ((int)$p['favorite'] ? ' data-fav' : '') . ' style="--r:' . $ratio . '">'
        . '<a href="' . $e(gallery_photo_url($g['token'], (int)$p['id'], 'w')) . '" data-open="' . $i . '">'
        . '<img src="' . $e(gallery_photo_url($g['token'], (int)$p['id'], 't')) . '" width="' . (int)$p['width'] . '" height="' . (int)$p['height'] . '" alt="Fotografia ' . ($i + 1) . ' de ' . $count . '"' . ($i > 7 ? ' loading="lazy"' : '') . ' decoding="async"></a>'
        . ($canFav ? '<button class="gal-heart" type="button" aria-pressed="' . ((int)$p['favorite'] ? 'true' : 'false') . '" aria-label="Favorita: fotografia ' . ($i + 1) . '">' . $heart . '</button>' : '')
        . '</figure>';
}
$data = [
    'token' => $g['token'], 'canFav' => $canFav, 'canDl' => $canDl, 'preview' => (bool)$admin,
    'selectionSent' => db_iso($g['selection_sent_at']),
    'photos' => array_map(fn($p) => [
        'id' => (int)$p['id'], 'w' => (int)$p['width'], 'h' => (int)$p['height'], 'name' => $p['original_name'], 'fav' => (int)$p['favorite'] === 1,
        'web' => gallery_photo_url($g['token'], (int)$p['id'], 'w'),
        'dl' => $canDl ? gallery_photo_url($g['token'], (int)$p['id'], 'o') . '&dl=1' : null,
    ], $photos),
];
$message = '';
foreach (preg_split("/\n{2,}/", trim((string)$g['message'])) as $para) if (trim($para) !== '') $message .= '<p>' . layout_lines(trim($para)) . '</p>';
$sizeMb = $bytes > 0 ? max(1, (int)round($bytes / 1048576)) : 0;

$banner = $admin ? '<div class="client-preview" role="note"><strong>Pré-visualização do Painel.</strong> Só tu vês esta barra; as tuas visitas não contam e os corações ficam só para o cliente.'
    . ($g['status'] !== 'publicada' ? ' Esta galeria ainda não está publicada.' : '') . '</div>' : '';
$body = $banner . '<section class="gal-hero">'
    . '<p class="eyebrow"><span class="eyebrow-star jp-mark" aria-hidden="true"></span> Galeria privada</p>'
    . '<h1>' . $e($g['title']) . '</h1>'
    . '<p class="gal-meta"><span>' . $count . ' ' . ($count === 1 ? 'fotografia' : 'fotografias') . '</span>' . ($g['expires_on'] ? '<span>Disponível até ' . $e(layout_date_pt((string)$g['expires_on'])) . '</span>' : '') . '</p>'
    . ($message ? '<div class="gal-message">' . $message . '</div>' : '')
    . '<div class="gal-actions">'
    . ($canDl && $count ? '<a class="contact-button" href="/galeria/' . $e($g['token']) . '?a=zip" data-zip>Descarregar todas <small>' . $sizeMb . ' MB</small> <span>↓</span></a>' : '')
    . ($canFav ? '<button class="gal-filter" type="button" aria-pressed="false" data-filter>' . $heart . ' Favoritas <b data-fav-count>' . $favs . '</b></button>' : '')
    . '</div>'
    . ($canFav ? '<p class="gal-hint">Toque no coração para marcar as favoritas. No fim, envie a seleção à Júlia.</p>' : '')
    . '</section>'
    . ($count ? '<section class="gal-grid" aria-label="Fotografias">' . $grid . '</section>' : '<p class="gal-empty">As fotografias estão a caminho.</p>')
    . ($canFav ? '<div class="gal-bar" data-bar' . ($favs ? '' : ' hidden') . '><span>' . $heart . ' <b data-fav-count>' . $favs . '</b> <span data-fav-word>' . ($favs === 1 ? 'favorita' : 'favoritas') . '</span></span>'
        . '<button class="contact-button" type="button" data-send>Enviar seleção <span>↗</span></button></div>' : '')
    . '<script type="application/json" id="gal-data">' . json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP) . '</script>';

header('Content-Type: text/html; charset=utf-8');
echo layout_client_page([
    'title' => $g['title'] . ' — Galeria · Júlia Pamplona',
    'class' => 'client-gal',
    'scripts' => ['/cliente.js'],
    'body' => $body,
]);
