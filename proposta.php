<?php
// /proposta/{token}: the client reads the proposal and accepts or declines it.
// Only someone with the private link sees it. Júlia's previews (signed in to the Painel) don't count as views.
require_once __DIR__ . '/admin/lib/layout.php';
require_once __DIR__ . '/admin/lib/crm.php';
require_once __DIR__ . '/admin/lib/stats.php';
require_once __DIR__ . '/admin/lib/auth.php';

header('Content-Type: text/html; charset=utf-8');
header('Cache-Control: no-store, private');
header('X-LiteSpeed-Cache-Control: no-cache');
header('X-Robots-Tag: noindex, nofollow, noarchive');

$e = 'layout_e';
$eur = fn(int $n) => number_format($n, 0, ',', ' ') . "\u{00A0}€";

function proposal_unavailable(string $title, string $text, int $code = 404): void {
    http_response_code($code);
    echo layout_client_page(['title' => 'Proposta — Júlia Pamplona', 'class' => 'client-msg', 'body' =>
        '<section class="client-card client-note"><p class="eyebrow"><span class="eyebrow-star jp-mark" aria-hidden="true"></span> Proposta</p>'
        . '<h1>' . layout_e($title) . '</h1><p>' . layout_e($text) . '</p>'
        . '<a class="contact-button" href="' . layout_e(SITE_DM) . '">Falar com a Júlia <span>↗</span></a></section>']);
    exit;
}

try {
    $row = proposals_row_by_token((string)($_GET['t'] ?? ''));
} catch (Throwable $ex) {
    error_log('proposta: ' . $ex->getMessage());
    proposal_unavailable('Volte daqui a pouco.', 'Não foi possível abrir a proposta agora. Tente de novo dentro de alguns minutos.', 503);
}
$admin = isset($_COOKIE['painel']) ? auth_peek_user() : null;
if (!$row || ($row['status'] === 'rascunho' && !$admin)) {
    proposal_unavailable('Esta proposta não está disponível.', 'O link pode ter mudado. Se recebeu este link da Júlia, peça-lhe um novo.');
}

$error = '';
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    if ($admin) {
        $error = 'Pré-visualização: as respostas só contam quando é o cliente a responder.';
    } elseif (!leads_token_ok((string)($_POST['t2'] ?? ''))) {
        $error = 'Por segurança, carregue outra vez no botão.';
    } else {
        $error = (string)proposals_answer($row, ($_POST['answer'] ?? '') === 'aceitar', (string)($_POST['nome'] ?? ''), (string)($_POST['nota'] ?? ''));
        if ($error === '') {
            header('Location: /proposta/' . rawurlencode($row['token']) . '?respondida=1', true, 303);
            exit;
        }
    }
} elseif (!$admin && $row['status'] !== 'rascunho' && !isset($_GET['respondida']) && !stats_is_bot((string)($_SERVER['HTTP_USER_AGENT'] ?? ''))) {
    proposals_viewed($row);
}
$row = proposals_row_by_token($row['token']);
$p = proposals_format($row);
$b = crm_business();

// ---- the document ----
$paras = function (string $text) use ($e): string {
    $out = '';
    foreach (preg_split("/\n{2,}/", trim($text)) as $para) if (trim($para) !== '') $out .= '<p>' . layout_lines(trim($para)) . '</p>';
    return $out;
};
$date = layout_date_pt(substr((string)($row['sent_at'] ?: $row['created_at']), 0, 10));
$meta = '<div><dt>Para</dt><dd>' . $e($p['clientName'] ?: '—') . '</dd></div>'
    . '<div><dt>Data</dt><dd>' . $e($date) . '</dd></div>'
    . ($p['validUntil'] ? '<div><dt>Válida até</dt><dd>' . $e(layout_date_pt($p['validUntil'])) . '</dd></div>' : '')
    . '<div><dt>Referência</dt><dd>P-' . str_pad((string)$p['id'], 4, '0', STR_PAD_LEFT) . '</dd></div>';

$lines = '';
$subtotal = 0;
foreach ($p['items'] as $it) {
    $line = $it['qty'] * $it['price'];
    $subtotal += $line;
    $lines .= '<tr><td><strong>' . $e($it['name']) . '</strong>'
        . ($it['description'] !== '' ? '<span>' . layout_lines($it['description']) . '</span>' : '')
        . ($it['qty'] > 1 ? '<em>' . $it['qty'] . ' × ' . $eur($it['price']) . '</em>' : '')
        . '</td><td class="num">' . ($line > 0 ? $eur($line) : 'Incluído') . '</td></tr>';
}
$foot = '';
if ($p['discount'] > 0) {
    $foot .= '<tr class="prop-sub"><td>Subtotal</td><td class="num">' . $eur($subtotal) . '</td></tr>'
        . '<tr class="prop-sub"><td>Desconto</td><td class="num">−' . $eur(min($p['discount'], $subtotal)) . '</td></tr>';
}
$foot .= '<tr class="prop-total"><td>Total</td><td class="num">' . $eur($p['total']) . '</td></tr>';

// ---- the answer ----
if ($p['status'] === 'aceite') {
    $answer = '<div class="prop-state is-yes" role="status"><span aria-hidden="true">✓</span><div><h2>Proposta aceite</h2>'
        . '<p>Aceite por ' . $e($p['answerName']) . ' a ' . $e(layout_date_pt(substr((string)$row['answered_at'], 0, 10))) . '. A Júlia vai entrar em contacto para combinar os próximos passos.</p>'
        . ($p['answerNote'] !== '' ? '<blockquote>' . layout_lines($p['answerNote']) . '</blockquote>' : '') . '</div></div>';
} elseif ($p['status'] === 'recusada') {
    $answer = '<div class="prop-state" role="status"><span aria-hidden="true">—</span><div><h2>Proposta recusada</h2>'
        . '<p>Obrigada pela resposta. Se mudar de ideias ou quiser outra proposta, é só falar com a Júlia.</p></div></div>';
} elseif ($p['expired']) {
    $answer = '<div class="prop-state" role="status"><span aria-hidden="true">!</span><div><h2>Esta proposta expirou</h2>'
        . '<p>Era válida até ' . $e(layout_date_pt((string)$p['validUntil'])) . '. Peça uma nova à Júlia — responde depressa.</p>'
        . '<a class="text-link" href="' . $e(SITE_DM) . '">Mensagem no Instagram <span>↗</span></a></div></div>';
} else {
    $answer = '<form class="prop-answer quote-form" method="post" action="/proposta/' . $e($row['token']) . '">'
        . '<input type="hidden" name="t2" value="' . $e(leads_form_token()) . '">'
        . '<h2>A sua resposta</h2>'
        . ($error ? '<p class="quote-alert" role="alert">' . $e($error) . '</p>' : '')
        . '<label class="field"><span>O seu nome *</span><input name="nome" required autocomplete="name" value="' . $e((string)($_POST['nome'] ?? '')) . '"></label>'
        . '<label class="field"><span>Mensagem para a Júlia <small>(opcional)</small></span><textarea name="nota" rows="3" placeholder="Uma pergunta, uma data que prefira…">' . $e((string)($_POST['nota'] ?? '')) . '</textarea></label>'
        . '<div class="prop-buttons"><button class="contact-button" type="submit" name="answer" value="aceitar">Aceitar proposta <span>↗</span></button>'
        . '<button class="prop-decline" type="submit" name="answer" value="recusar" formnovalidate>Recusar</button></div>'
        . '<p class="prop-fine">Ao aceitar, confirma o interesse nesta proposta. A Júlia entra em contacto para combinar a marcação.</p></form>';
}
if (isset($_GET['respondida']) && in_array($p['status'], ['aceite', 'recusada'], true)) {
    $answer = '<p class="prop-thanks" role="status">Obrigada! A sua resposta chegou à Júlia.</p>' . $answer;
}

$from = array_filter([$b['name'], $b['email'], $b['phone'], $b['nif'] ? 'NIF ' . $b['nif'] : '', str_replace("\n", ', ', (string)$b['address'])]);
$banner = $admin ? '<div class="client-preview" role="note"><strong>Pré-visualização do Painel.</strong> Só tu vês esta barra; as tuas visitas não contam. Estado: '
    . $e(PROPOSAL_STATUSES[$p['status']] ?? $p['status']) . ($p['views'] ? ', aberta ' . $p['views'] . ($p['views'] === 1 ? ' vez' : ' vezes') : '') . '.</div>' : '';

$body = $banner . '<article class="prop client-card">'
    . '<header class="prop-head"><p class="eyebrow"><span class="eyebrow-star jp-mark" aria-hidden="true"></span> Proposta de ' . $e($b['name']) . '</p>'
    . '<h1>' . $e($p['title']) . '</h1><dl class="prop-meta">' . $meta . '</dl></header>'
    . ($p['intro'] !== '' ? '<section class="prop-intro">' . $paras($p['intro']) . '</section>' : '')
    . '<section class="prop-lines" aria-label="Valores"><table><thead><tr><th>Descrição</th><th class="num">Valor</th></tr></thead><tbody>' . $lines . '</tbody><tfoot>' . $foot . '</tfoot></table>'
    . ($b['vatNote'] !== '' ? '<p class="prop-vat">' . $e($b['vatNote']) . '</p>' : '') . '</section>'
    . ($p['terms'] !== '' ? '<section class="prop-terms"><h2>Condições</h2>' . $paras($p['terms']) . '</section>' : '')
    . '<section class="prop-respond">' . $answer . '</section>'
    . '<footer class="prop-from">' . implode('', array_map(fn($x) => '<span>' . $e($x) . '</span>', $from)) . '</footer>'
    . '</article>';

echo layout_client_page([
    'title' => $p['title'] . ' — Proposta de Júlia Pamplona',
    'class' => 'client-prop',
    'top' => '<button class="client-print" type="button" data-print>Imprimir ou guardar PDF</button>',
    'scripts' => ['/cliente.js'],
    'body' => $body,
]);
