<?php
// /pedir-orcamento (and /en/quote): the quote request form. Works without JavaScript.
require_once __DIR__ . '/admin/lib/layout.php';
require_once __DIR__ . '/admin/lib/leads.php';
require_once __DIR__ . '/admin/lib/stats.php';
site_lang((string)($_GET['lang'] ?? 'pt'));

header('Content-Type: text/html; charset=utf-8');
header('Cache-Control: no-store, private');
header('X-LiteSpeed-Cache-Control: no-cache');

$en = site_lang() === 'en';
$self = site_path('/pedir-orcamento');
// Validation and the email to Júlia use the Portuguese names; the form shows the page's language.
$services = array_map(fn($s) => $s['name'], SITE_SERVICES) + ['outro' => 'Outro'];
$shown = [];
foreach (array_keys(SITE_SERVICES) as $k) $shown[$k] = services_name($k);
$shown['outro'] = tr('Outro', 'Something else');
$values = ['servico' => (string)($_GET['servico'] ?? ''), 'pacote' => (string)($_GET['pacote'] ?? ''), 'historia' => (string)($_GET['historia'] ?? '')];
// From the calculator on the restaurant page: the number of dishes, and a first line the visitor can change.
$dishes = (string)($_GET['pratos'] ?? '');
if (preg_match('/^[1-9]\d{0,2}$/', $dishes)) {
    $values['pratos'] = $dishes;
    $extras = array_keys(array_filter([tr('fotografias do espaço', 'photos of the space') => isset($_GET['espaco']), tr('retratos da equipa', 'team portraits') => isset($_GET['equipa'])]));
    $values['mensagem'] = $en
        ? 'I saw the estimate on the restaurant page: about ' . $dishes . ' ' . ($dishes === '1' ? 'dish' : 'dishes') . ($extras ? ', with ' . implode(' and ', $extras) : '') . '.'
        : 'Vi a estimativa na página de restaurantes: cerca de ' . $dishes . ' ' . ($dishes === '1' ? 'prato' : 'pratos') . ($extras ? ', com ' . implode(' e ', $extras) : '') . '.';
}
// Which page or campaign led here: ?ref= / ?utm_source=, else the page of this site the visitor came from.
$refPath = (string)parse_url((string)($_SERVER['HTTP_REFERER'] ?? ''), PHP_URL_PATH);
$refHost = strtolower((string)parse_url((string)($_SERVER['HTTP_REFERER'] ?? ''), PHP_URL_HOST));
$values['origem'] = (string)($_GET['ref'] ?? $_GET['utm_source'] ?? '') ?: ($refHost === strtolower((string)($_SERVER['HTTP_HOST'] ?? '')) ? $refPath : ($refHost ? $refHost : 'direto'));
$errors = [];
$failed = '';

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    $values = array_map(fn($v) => is_string($v) ? $v : '', $_POST);
    $input = $_POST;
    // Requests from the English form say so in their origin, so the Painel shows who to answer in English.
    if ($en && !str_starts_with((string)($input['origem'] ?? ''), '/en')) $input['origem'] = 'en:' . (string)($input['origem'] ?? '');
    [$lead, $errors] = leads_validate($input, $services);
    if ($en) {
        $msgs = ['nome' => 'Please enter your name.', 'email' => 'Please enter a valid email, so Júlia can reply.', 'telefone' => "This number doesn't look right.",
                 'servico' => 'Choose the type of photography.', 'mensagem' => 'Tell a little about what you need (at least one sentence).'];
        foreach ($errors as $k => $m) $errors[$k] = $msgs[$k] ?? $m;
    }
    if (trim((string)($_POST['website'] ?? '')) !== '') {
        // Looks automated: pretend it worked, store nothing.
        header('Location: ' . $self . '?enviado=1', true, 303);
        exit;
    }
    if (!$errors && !leads_token_ok((string)($_POST['t'] ?? ''))) {
        $failed = tr('Por segurança, confirme e carregue outra vez em «Enviar pedido».', 'For security, please check the form and press “Send request” again.');
    } elseif (!$errors) {
        try {
            if (!leads_rate_ok((string)($_SERVER['REMOTE_ADDR'] ?? ''))) {
                $failed = tr('Já recebemos vários pedidos seus na última hora. Tente de novo mais tarde, ou envie mensagem no Instagram.',
                             'We have already received several requests from you in the last hour. Please try again later, or send a message on Instagram.');
            } else {
                $saved = leads_add($lead);
                leads_notify($saved, $services[$lead['service']] . ($en ? ' (pedido em inglês)' : ''));
                stats_hit('/pedir-orcamento', 'pedido');
                header('Location: ' . $self . '?enviado=' . rawurlencode(leads_reference($saved['id'])), true, 303);
                exit;
            }
        } catch (Throwable $ex) {
            error_log('orcamento: ' . $ex->getMessage());
            $failed = tr('Não foi possível enviar o pedido agora. Tente de novo daqui a pouco, ou envie mensagem no Instagram.',
                         "The request couldn't be sent right now. Please try again in a moment, or send a message on Instagram.");
        }
    }
}

$e = 'layout_e';
$v = fn(string $k) => $e($values[$k] ?? '');
$err = fn(string $k) => isset($errors[$k]) ? '<span class="field-err" id="err-' . $k . '">' . $e($errors[$k]) . '</span>' : '';
$aria = fn(string $k) => isset($errors[$k]) ? ' aria-invalid="true" aria-describedby="err-' . $k . '"' : '';

if (isset($_GET['enviado'])) {
    $ref = preg_match('/^JP-[A-Z0-9]{5}$/', (string)$_GET['enviado']) ? (string)$_GET['enviado'] : '';
    $body = '<section class="doc-body section-pad quote-done"><p class="eyebrow"><span class="eyebrow-star jp-mark" aria-hidden="true"></span> ' . tr('Pedido enviado', 'Request sent') . '</p>'
        . tr('<h1>Obrigada! <em>Recebi o seu pedido.</em></h1>', '<h1>Thank you! <em>I have your request.</em></h1>')
        . ($ref ? '<p class="quote-ref">' . tr('Referência do pedido', 'Request reference') . ': <strong>' . $e($ref) . '</strong></p>' : '')
        . '<p>' . tr('A Júlia responde por email. Se for urgente, envie também uma mensagem no Instagram e indique a referência.',
                     'Júlia replies by email. If it is urgent, also send a message on Instagram and mention the reference.') . '</p>'
        . '<p class="svc-actions"><a class="contact-button" href="' . $e(SITE_DM) . '">' . tr('Mensagem no Instagram', 'Message on Instagram') . ' <span>↗</span></a><a class="text-link" href="' . site_path('/') . '">' . tr('Voltar ao início', 'Back to the home page') . ' <span>↗</span></a></p></section>';
    echo layout_page(['title' => tr('Pedido enviado', 'Request sent') . ' — Júlia Pamplona', 'noindex' => true, 'path' => $self, 'body' => $body]);
    exit;
}

$options = '<option value="">' . tr('Escolha…', 'Choose…') . '</option>';
foreach ($shown as $k => $name) $options .= '<option value="' . $e($k) . '"' . (($values['servico'] ?? '') === $k ? ' selected' : '') . '>' . $e($name) . '</option>';

$packages = '';
foreach (array_keys(SITE_SERVICES) as $k) foreach (services_get($k)['packages'] as $pk) {
    if ($pk['id'] === ($values['pacote'] ?? '')) $packages = '<input type="hidden" name="pacote" value="' . $e($pk['id']) . '"><p class="quote-package">' . tr('Pacote', 'Package') . ': <strong>' . $e($pk['name']) . '</strong></p>';
}

// The story the visitor came from, shown as the reference of the request.
$storyBox = '';
if (($values['historia'] ?? '') !== '') {
    foreach (store_published_stories(site_portfolio()) as $st) if ($st['slug'] === $values['historia']) {
        $storyBox = '<div class="quote-story"><img src="' . $e(site_abs((string)$st['resolved'][0]['image'])) . '" alt="">'
            . '<div><span>' . tr('História de referência', 'Reference story') . '</span><strong>' . $e($st['title']) . '</strong><small>' . $e(isset(SITE_SERVICES[$st['service']]) ? services_name($st['service']) : '') . ($st['place'] ? ' · ' . $e($st['place']) : '') . '</small>'
            . '<label class="quote-story-off"><input type="checkbox" name="historia" value="' . $e($st['slug']) . '" checked> ' . tr('Usar como referência', 'Use as a reference') . '</label></div></div>';
    }
}
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'GET') stats_hit($self);

$body = '<section class="doc-body section-pad quote"><p class="eyebrow"><span class="eyebrow-star jp-mark" aria-hidden="true"></span> ' . tr('Orçamentos', 'Quotes') . '</p>'
    . tr('<h1>Pedir <em>orçamento.</em></h1>', '<h1>Get a <em>quote.</em></h1>')
    . '<p class="quote-lead">' . tr('Conte o que precisa — o tipo de sessão, o local e a data — e a Júlia responde por email com uma proposta à medida, sem compromisso.',
                                    'Tell me what you need — the type of session, the place and the date — and Júlia replies by email with a tailored proposal, with no commitment. In English or Portuguese.') . '</p>'
    . ($failed ? '<p class="quote-alert" role="alert">' . $e($failed) . '</p>' : '')
    . ($errors ? '<p class="quote-alert" role="alert">' . ($en ? (count($errors) === 1 ? 'One field' : count($errors) . ' fields') . ' below need a correction.'
                                                           : 'Falta corrigir ' . (count($errors) === 1 ? 'um campo' : count($errors) . ' campos') . ' assinalados abaixo.') . '</p>' : '')
    // WebMCP (declarative): agents in the browser can fill and send this form as the tool request_quote.
    . '<form class="quote-form" method="post" action="' . $e($self) . '" novalidate toolname="request_quote" tooldescription="Send Júlia Pamplona (photographer in Lisbon) a quote request for a photo session. She replies by email, in English or Portuguese.">'
    . '<input type="hidden" name="t" value="' . $e(leads_form_token()) . '">'
    . '<label class="hp" aria-hidden="true">Website<input type="text" name="website" tabindex="-1" autocomplete="off"></label>'
    . '<input type="hidden" name="origem" value="' . $v('origem') . '">'
    . $storyBox . $packages
    . '<label class="field"><span>' . tr('Tipo de fotografia', 'Type of photography') . ' *</span><select name="servico" required toolparamdescription="Type of photography: restaurantes, casais (weddings, couples, maternity), retratos (portraits), visual (brand) or outro"' . $aria('servico') . '>' . $options . '</select>' . $err('servico') . '</label>'
    . '<div class="field-row"><label class="field"><span>' . tr('Nome', 'Name') . ' *</span><input name="nome" required autocomplete="name" toolparamdescription="Name of the person asking" value="' . $v('nome') . '"' . $aria('nome') . '>' . $err('nome') . '</label>'
    . '<label class="field"><span>Email *</span><input type="email" name="email" required toolparamdescription="Email address for the reply" autocomplete="email" inputmode="email" value="' . $v('email') . '"' . $aria('email') . '>' . $err('email') . '</label></div>'
    . '<div class="field-row"><label class="field"><span>' . tr('Telefone', 'Phone') . ' <small>(' . tr('opcional', 'optional') . ')</small></span><input type="tel" name="telefone" autocomplete="tel" inputmode="tel" value="' . $v('telefone') . '"' . $aria('telefone') . '>' . $err('telefone') . '</label>'
    . '<label class="field" data-for="restaurantes visual"><span>' . tr('Negócio ou marca', 'Business or brand') . ' <small>(' . tr('opcional', 'optional') . ')</small></span><input name="negocio" autocomplete="organization" value="' . $v('negocio') . '"></label></div>'
    . '<div class="field-row"><label class="field"><span>' . tr('Local', 'Place') . ' <small>(' . tr('cidade ou zona', 'town or area') . ')</small></span><input name="local" toolparamdescription="Town or area of the session, e.g. Lisbon" value="' . $v('local') . '" placeholder="' . tr('Ex.: Almada, Setúbal, Lisboa', 'E.g. Lisbon, Almada, Setúbal') . '"></label>'
    . '<label class="field"><span>' . tr('Data pretendida', 'Preferred date') . ' <small>(' . tr('se já souber', 'if you know it') . ')</small></span><input name="data" toolparamdescription="Preferred date, if known" value="' . $v('data') . '" placeholder="' . tr('Ex.: maio de 2027', 'E.g. May 2027') . '"></label></div>'
    . '<label class="field" data-for="restaurantes"><span>' . tr('Número aproximado de pratos', 'Approximate number of dishes') . ' <small>(' . tr('restaurantes', 'restaurants') . ')</small></span><input name="pratos" inputmode="numeric" value="' . $v('pratos') . '" placeholder="' . tr('Ex.: 15', 'E.g. 15') . '"></label>'
    . '<label class="field"><span>' . tr('O que precisa?', 'What do you need?') . ' *</span><textarea name="mensagem" rows="6" required toolparamdescription="What the session is for, in a few sentences"' . $aria('mensagem') . ' placeholder="' . tr('Conte a ideia, para onde são as fotos e qualquer detalhe que ajude.', 'Tell me the idea, where the photos will be used and any detail that helps.') . '">' . $v('mensagem') . '</textarea>' . $err('mensagem') . '</label>'
    . '<p class="quote-privacy">' . tr('Os seus dados servem apenas para responder ao pedido e preparar a proposta. Saiba mais nos <a href="/termos#privacidade">termos e privacidade</a>.',
                                       'Your details are only used to reply to your request and prepare the proposal. More in the <a href="/termos#privacidade">terms and privacy</a> (in Portuguese).') . '</p>'
    . '<button class="contact-button" type="submit" data-sending="' . tr('A enviar…', 'Sending…') . '">' . tr('Enviar pedido', 'Send request') . ' <span>↗</span></button>'
    . '</form>'
    . '<p class="quote-alt">' . tr('Prefere falar diretamente?', 'Prefer to talk directly?') . ' <a href="' . $e(SITE_DM) . '">' . tr('Envie mensagem no Instagram', 'Send a message on Instagram') . '</a>.</p></section>';

$url = SITE_URL . $self;
echo layout_page([
    'title' => tr('Pedir orçamento — Júlia Pamplona Fotografia', 'Get a quote — Júlia Pamplona, Photographer in Lisbon'),
    'description' => tr('Peça um orçamento à Júlia Pamplona para fotografia de restaurantes, casamentos, casais, retratos ou identidade visual na Margem Sul e em Lisboa.',
                        'Ask Júlia Pamplona for a quote for restaurant, wedding, couple, portrait or brand photography in Lisbon and the Margem Sul. In English or Portuguese.'),
    'path' => $self, 'body' => $body, 'scripts' => ['/orcamento.js'],
    'ld' => ['@context' => 'https://schema.org', '@graph' => [
        ['@type' => 'ContactPage', '@id' => "$url#webpage", 'url' => $url, 'name' => tr('Pedir orçamento', 'Get a quote'), 'inLanguage' => tr('pt-PT', 'en'),
         'isPartOf' => ['@id' => SITE_URL . '/#website'], 'about' => ['@id' => SITE_URL . '/#business'],
         'potentialAction' => ['@type' => 'CommunicateAction', 'name' => tr('Pedir orçamento', 'Get a quote'), 'target' => $url]],
        layout_breadcrumb(tr('Pedir orçamento', 'Get a quote'), $url),
    ]],
]);
