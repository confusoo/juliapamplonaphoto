<?php
// /pedir-orcamento: the quote request form. Works without JavaScript.
require_once __DIR__ . '/admin/lib/layout.php';
require_once __DIR__ . '/admin/lib/leads.php';
require_once __DIR__ . '/admin/lib/stats.php';

header('Content-Type: text/html; charset=utf-8');
header('Cache-Control: no-store, private');
header('X-LiteSpeed-Cache-Control: no-cache');

$services = array_map(fn($s) => $s['name'], SITE_SERVICES) + ['outro' => 'Outro'];
$values = ['servico' => (string)($_GET['servico'] ?? ''), 'pacote' => (string)($_GET['pacote'] ?? ''), 'historia' => (string)($_GET['historia'] ?? '')];
// From the calculator on the restaurant page: the number of dishes, and a first line the visitor can change.
$dishes = (string)($_GET['pratos'] ?? '');
if (preg_match('/^[1-9]\d{0,2}$/', $dishes)) {
    $values['pratos'] = $dishes;
    $extras = array_keys(array_filter(['fotografias do espaço' => isset($_GET['espaco']), 'retratos da equipa' => isset($_GET['equipa'])]));
    $values['mensagem'] = 'Vi a estimativa na página de restaurantes: cerca de ' . $dishes . ' ' . ($dishes === '1' ? 'prato' : 'pratos')
        . ($extras ? ', com ' . implode(' e ', $extras) : '') . '.';
}
// Which page or campaign led here: ?ref= / ?utm_source=, else the page of this site the visitor came from.
$refPath = (string)parse_url((string)($_SERVER['HTTP_REFERER'] ?? ''), PHP_URL_PATH);
$refHost = strtolower((string)parse_url((string)($_SERVER['HTTP_REFERER'] ?? ''), PHP_URL_HOST));
$values['origem'] = (string)($_GET['ref'] ?? $_GET['utm_source'] ?? '') ?: ($refHost === strtolower((string)($_SERVER['HTTP_HOST'] ?? '')) ? $refPath : ($refHost ? $refHost : 'direto'));
$errors = [];
$failed = '';

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    $values = array_map(fn($v) => is_string($v) ? $v : '', $_POST);
    [$lead, $errors] = leads_validate($_POST, $services);
    if (trim((string)($_POST['website'] ?? '')) !== '') {
        // Looks automated: pretend it worked, store nothing.
        header('Location: /pedir-orcamento?enviado=1', true, 303);
        exit;
    }
    if (!$errors && !leads_token_ok((string)($_POST['t'] ?? ''))) {
        $failed = 'Por segurança, confirme e carregue outra vez em «Enviar pedido».';
    } elseif (!$errors) {
        try {
            if (!leads_rate_ok((string)($_SERVER['REMOTE_ADDR'] ?? ''))) {
                $failed = 'Já recebemos vários pedidos seus na última hora. Tente de novo mais tarde, ou envie mensagem no Instagram.';
            } else {
                $saved = leads_add($lead);
                leads_notify($saved, $services[$lead['service']]);
                stats_hit('/pedir-orcamento', 'pedido');
                header('Location: /pedir-orcamento?enviado=' . rawurlencode(leads_reference($saved['id'])), true, 303);
                exit;
            }
        } catch (Throwable $ex) {
            error_log('orcamento: ' . $ex->getMessage());
            $failed = 'Não foi possível enviar o pedido agora. Tente de novo daqui a pouco, ou envie mensagem no Instagram.';
        }
    }
}

$e = 'layout_e';
$v = fn(string $k) => $e($values[$k] ?? '');
$err = fn(string $k) => isset($errors[$k]) ? '<span class="field-err" id="err-' . $k . '">' . $e($errors[$k]) . '</span>' : '';
$aria = fn(string $k) => isset($errors[$k]) ? ' aria-invalid="true" aria-describedby="err-' . $k . '"' : '';

if (isset($_GET['enviado'])) {
    $ref = preg_match('/^JP-[A-Z0-9]{5}$/', (string)$_GET['enviado']) ? (string)$_GET['enviado'] : '';
    $body = '<section class="doc-body section-pad quote-done"><p class="eyebrow"><span class="eyebrow-star jp-mark" aria-hidden="true"></span> Pedido enviado</p>'
        . '<h1>Obrigada! <em>Recebi o seu pedido.</em></h1>'
        . ($ref ? '<p class="quote-ref">Referência do pedido: <strong>' . $e($ref) . '</strong></p>' : '')
        . '<p>A Júlia responde por email. Se for urgente, envie também uma mensagem no Instagram e indique a referência.</p>'
        . '<p class="svc-actions"><a class="contact-button" href="' . $e(SITE_DM) . '">Mensagem no Instagram <span>↗</span></a><a class="text-link" href="/">Voltar ao início <span>↗</span></a></p></section>';
    echo layout_page(['title' => 'Pedido enviado — Júlia Pamplona', 'noindex' => true, 'path' => '/pedir-orcamento', 'body' => $body]);
    exit;
}

$options = '<option value="">Escolha…</option>';
foreach ($services as $k => $name) $options .= '<option value="' . $e($k) . '"' . (($values['servico'] ?? '') === $k ? ' selected' : '') . '>' . $e($name) . '</option>';

$packages = '';
foreach (SITE_SERVICES as $k => $s) foreach ($s['packages'] as $pk) {
    if ($pk['id'] === ($values['pacote'] ?? '')) $packages = '<input type="hidden" name="pacote" value="' . $e($pk['id']) . '"><p class="quote-package">Pacote: <strong>' . $e($pk['name']) . '</strong></p>';
}

// The story the visitor came from, shown as the reference of the request.
$storyBox = '';
if (($values['historia'] ?? '') !== '') {
    foreach (store_published_stories(site_portfolio()) as $st) if ($st['slug'] === $values['historia']) {
        $storyBox = '<div class="quote-story"><img src="' . $e(site_abs((string)$st['resolved'][0]['image'])) . '" alt="">'
            . '<div><span>História de referência</span><strong>' . $e($st['title']) . '</strong><small>' . $e(SITE_SERVICES[$st['service']]['name'] ?? '') . ($st['place'] ? ' · ' . $e($st['place']) : '') . '</small>'
            . '<label class="quote-story-off"><input type="checkbox" name="historia" value="' . $e($st['slug']) . '" checked> Usar como referência</label></div></div>';
    }
}
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'GET') stats_hit('/pedir-orcamento');

$body = '<section class="doc-body section-pad quote"><p class="eyebrow"><span class="eyebrow-star jp-mark" aria-hidden="true"></span> Orçamentos</p>'
    . '<h1>Pedir <em>orçamento.</em></h1>'
    . '<p class="quote-lead">Conte o que precisa — o tipo de sessão, o local e a data — e a Júlia responde por email com uma proposta à medida, sem compromisso.</p>'
    . ($failed ? '<p class="quote-alert" role="alert">' . $e($failed) . '</p>' : '')
    . ($errors ? '<p class="quote-alert" role="alert">Falta corrigir ' . (count($errors) === 1 ? 'um campo' : count($errors) . ' campos') . ' assinalados abaixo.</p>' : '')
    . '<form class="quote-form" method="post" action="/pedir-orcamento" novalidate>'
    . '<input type="hidden" name="t" value="' . $e(leads_form_token()) . '">'
    . '<label class="hp" aria-hidden="true">Website<input type="text" name="website" tabindex="-1" autocomplete="off"></label>'
    . '<input type="hidden" name="origem" value="' . $v('origem') . '">'
    . $storyBox . $packages
    . '<label class="field"><span>Tipo de fotografia *</span><select name="servico" required' . $aria('servico') . '>' . $options . '</select>' . $err('servico') . '</label>'
    . '<div class="field-row"><label class="field"><span>Nome *</span><input name="nome" required autocomplete="name" value="' . $v('nome') . '"' . $aria('nome') . '>' . $err('nome') . '</label>'
    . '<label class="field"><span>Email *</span><input type="email" name="email" required autocomplete="email" inputmode="email" value="' . $v('email') . '"' . $aria('email') . '>' . $err('email') . '</label></div>'
    . '<div class="field-row"><label class="field"><span>Telefone <small>(opcional)</small></span><input type="tel" name="telefone" autocomplete="tel" inputmode="tel" value="' . $v('telefone') . '"' . $aria('telefone') . '>' . $err('telefone') . '</label>'
    . '<label class="field" data-for="restaurantes visual"><span>Negócio ou marca <small>(opcional)</small></span><input name="negocio" autocomplete="organization" value="' . $v('negocio') . '"></label></div>'
    . '<div class="field-row"><label class="field"><span>Local <small>(cidade ou zona)</small></span><input name="local" value="' . $v('local') . '" placeholder="Ex.: Almada, Setúbal, Lisboa"></label>'
    . '<label class="field"><span>Data pretendida <small>(se já souber)</small></span><input name="data" value="' . $v('data') . '" placeholder="Ex.: maio de 2027"></label></div>'
    . '<label class="field" data-for="restaurantes"><span>Número aproximado de pratos <small>(restaurantes)</small></span><input name="pratos" inputmode="numeric" value="' . $v('pratos') . '" placeholder="Ex.: 15"></label>'
    . '<label class="field"><span>O que precisa? *</span><textarea name="mensagem" rows="6" required' . $aria('mensagem') . ' placeholder="Conte a ideia, para onde são as fotos e qualquer detalhe que ajude.">' . $v('mensagem') . '</textarea>' . $err('mensagem') . '</label>'
    . '<p class="quote-privacy">Os seus dados servem apenas para responder ao pedido e preparar a proposta. Saiba mais nos <a href="/termos#privacidade">termos e privacidade</a>.</p>'
    . '<button class="contact-button" type="submit">Enviar pedido <span>↗</span></button>'
    . '</form>'
    . '<p class="quote-alt">Prefere falar diretamente? <a href="' . $e(SITE_DM) . '">Envie mensagem no Instagram</a>.</p></section>';

$url = SITE_URL . '/pedir-orcamento';
echo layout_page([
    'title' => 'Pedir orçamento — Júlia Pamplona Fotografia',
    'description' => 'Peça um orçamento à Júlia Pamplona para fotografia de restaurantes, casamentos, casais, retratos ou identidade visual na Margem Sul e em Lisboa.',
    'path' => '/pedir-orcamento', 'body' => $body, 'scripts' => ['/orcamento.js'],
    'ld' => ['@context' => 'https://schema.org', '@graph' => [
        ['@type' => 'ContactPage', '@id' => "$url#webpage", 'url' => $url, 'name' => 'Pedir orçamento', 'inLanguage' => 'pt-PT',
         'isPartOf' => ['@id' => SITE_URL . '/#website'], 'about' => ['@id' => SITE_URL . '/#business'],
         'potentialAction' => ['@type' => 'CommunicateAction', 'name' => 'Pedir orçamento', 'target' => $url]],
        layout_breadcrumb('Pedir orçamento', $url),
    ]],
]);
