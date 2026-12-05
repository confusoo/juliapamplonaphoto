<?php
// Fills a throwaway data folder with a believable month of work, for screenshots and the end-to-end test.
// Every name here is invented. Usage: PAINEL_DATA=/tmp/x PAINEL_TEST=1 php tests/seed_demo.php
if (!getenv('PAINEL_DATA')) { fwrite(STDERR, "Set PAINEL_DATA to a throwaway folder.\n"); exit(1); }
putenv('PAINEL_TEST=1');
require_once __DIR__ . '/../admin/lib/panel.php';
require_once __DIR__ . '/../admin/lib/upload.php';

$now = time();
$day = 86400;
$ago = fn(float $days, int $hour = 11) => strtotime(gmdate('Y-m-d', (int)($now - $days * $day)) . sprintf(' %02d:%02d:00 UTC', $hour, random_int(0, 59)));

// ---------- requests ----------
$leads = [
    ['Tasca do Rio', 'Marta Gonçalves', 'restaurantes', 0.1, 'novo', null, 'Abrimos um menu de outono e precisamos de fotografias para o Instagram e para o site. São cerca de 14 pratos.', '14', 'Seixal'],
    ['', 'Rita e João', 'casais', 0.6, 'novo', null, 'Queríamos uma sessão ao pôr do sol na Fonte da Telha antes do casamento, em maio.', '', 'Fonte da Telha'],
    ['Pastelaria Aurora', 'Helena Faria', 'restaurantes', 3, 'respondido', 380, 'Fotografias da montra e dos bolos para a nova carta.', '22', 'Almada'],
    ['Casa Lusco', 'Pedro Antunes', 'restaurantes', 6, 'proposta', 640, 'Restaurante novo em Setúbal. Pratos, sala e retratos da equipa.', '18', 'Setúbal'],
    ['', 'Inês Rocha', 'retratos', 9, 'marcado', 220, 'Retratos profissionais para o LinkedIn e para o site do consultório.', '', 'Lisboa'],
    ['Mar à Vista', 'Carlos Mendes', 'restaurantes', 16, 'concluido', 520, 'Peixe e marisco para a carta de verão.', '12', 'Sesimbra'],
    ['', 'Sofia e Miguel', 'casais', 24, 'perdido', 450, 'Sessão de noivado em Sintra.', '', 'Sintra'],
    ['Horta da Ana', 'Ana Ribeiro', 'visual', 2, 'respondido', 300, 'Identidade visual para uma loja de produtos biológicos.', '', 'Barreiro'],
];
$ids = [];
foreach ($leads as [$business, $name, $service, $days, $status, $quote, $message, $dishes, $place]) {
    $first = strtolower(preg_replace('/[^a-z]/i', '', explode(' ', iconv('UTF-8', 'ASCII//TRANSLIT', $name))[0]));
    $lead = leads_add([
        'name' => $name, 'email' => "$first@exemplo.pt", 'phone' => '9' . random_int(10000000, 99999999), 'service' => $service,
        'business' => $business, 'place' => $place, 'date' => $days < 5 ? 'próximo mês' : '', 'dishes' => $dishes, 'message' => $message,
        'source' => ['Instagram', 'Google', 'Recomendação', 'Google'][random_int(0, 3)],
    ], $ago($days, $days < 1 ? (int)gmdate('G', $now) : 10));
    $id = $lead['id'];
    $ids[$name] = $id;
    if ($status !== 'novo') {
        leads_replied($id, 'email', 'julia');
        leads_update($id, ['status' => $status], 'julia');
    }
    if ($quote) leads_update($id, ['quote' => $quote], 'julia');
}
leads_update($ids['Helena Faria'], ['followUp' => gmdate('Y-m-d', $now), 'tags' => ['carta nova']], 'julia');
leads_update($ids['Pedro Antunes'], ['followUp' => gmdate('Y-m-d', $now + 2 * $day), 'tags' => ['equipa', 'sala']], 'julia');
leads_update($ids['Ana Ribeiro'], ['followUp' => gmdate('Y-m-d', $now - $day)], 'gustavo');
leads_note($ids['Pedro Antunes'], "Ligou a perguntar se dá para fotografar antes da abertura, dia 12.\nPrefere manhã: a sala tem luz de janela até às 13h.", 'julia');
leads_note($ids['Helena Faria'], 'Quer as fotografias antes do Natal.', 'gustavo');

// ---------- clients, proposals ----------
$pedro = clients_from_lead($ids['Pedro Antunes'], 'julia');
$carlos = clients_from_lead($ids['Carlos Mendes'], 'julia');
$ines = clients_from_lead($ids['Inês Rocha'], 'julia');
clients_save(['id' => $carlos, 'name' => 'Carlos Mendes', 'business' => 'Mar à Vista', 'email' => 'carlos@exemplo.pt', 'city' => 'Sesimbra', 'service' => 'restaurantes', 'notes' => 'Gosta de luz natural. Fecha à segunda-feira.'], 'julia');

$item = fn($name, $price, $desc = '', $qty = 1) => ['name' => $name, 'description' => $desc, 'qty' => $qty, 'price' => $price];
[, $p1] = proposals_save(['leadId' => $ids['Pedro Antunes'], 'clientId' => $pedro, 'clientName' => 'Casa Lusco — Pedro Antunes', 'clientEmail' => 'pedro@exemplo.pt',
    'title' => 'Fotografia da carta e da sala', 'intro' => "Olá Pedro,\n\nObrigada pelo contacto! Aqui fica a proposta para a abertura da Casa Lusco.",
    'items' => [$item('Sessão de 3 horas no restaurante', 380, 'Pratos da carta, com luz natural.'), $item('Fotografias da sala e do ambiente', 160), $item('Retratos da equipa', 100)],
    'discount' => 0, 'validUntil' => gmdate('Y-m-d', $now + 20 * $day)], 'julia');
proposals_mark_sent((int)$p1['id'], 'julia');
proposals_viewed(db_one('SELECT * FROM proposals WHERE id = ?', [$p1['id']]));
proposals_viewed(db_one('SELECT * FROM proposals WHERE id = ?', [$p1['id']]));

[, $p2] = proposals_save(['leadId' => $ids['Carlos Mendes'], 'clientId' => $carlos, 'clientName' => 'Mar à Vista — Carlos Mendes', 'clientEmail' => 'carlos@exemplo.pt',
    'title' => 'Carta de verão', 'intro' => 'Proposta para a carta de verão do Mar à Vista.', 'items' => [$item('Sessão de 2 horas', 300), $item('Pratos', 20, '', 12)],
    'discount' => 20, 'validUntil' => gmdate('Y-m-d', $now + 10 * $day)], 'julia');
proposals_mark_sent((int)$p2['id'], 'julia');
proposals_answer(db_one('SELECT * FROM proposals WHERE id = ?', [$p2['id']]), true, 'Carlos Mendes', 'Combinado! Até quinta.');

proposals_save(['leadId' => $ids['Helena Faria'], 'clientName' => 'Pastelaria Aurora — Helena Faria', 'clientEmail' => 'helena@exemplo.pt',
    'title' => 'Montra e bolos', 'intro' => 'Proposta para a nova carta.', 'items' => [$item('Sessão de 2 horas na pastelaria', 260), $item('Fotografias para redes sociais', 120)],
    'validUntil' => gmdate('Y-m-d', $now + 30 * $day)], 'gustavo');

// ---------- galleries ----------
[, $g1] = galleries_save(['title' => 'Mar à Vista — carta de verão', 'clientName' => 'Carlos Mendes', 'clientId' => $carlos, 'leadId' => $ids['Carlos Mendes'],
    'expiresOn' => gmdate('Y-m-d', $now + 45 * $day), 'allowDownload' => true, 'allowFavorites' => true,
    'message' => 'Aqui estão as fotografias da carta de verão. Escolham as favoritas!'], 'julia');
$assets = __DIR__ . '/../assets';
$photos = [];
foreach (['tarte.jpg', 'edificio-lisboa.jpg', 'retrato-costa.jpg', 'casamento-azul.jpg', 'casal-ouro.jpg', 'retrato-azul.jpg'] as $i => $f) {
    $tmp = tempnam(sys_get_temp_dir(), 'seed');
    copy("$assets/$f", $tmp);
    $photos[] = gallery_add_photo((int)$g1['id'], ['tmp_name' => $tmp, 'name' => sprintf('MAR_%04d.jpg', 120 + $i), 'error' => UPLOAD_ERR_OK, 'size' => filesize($tmp)]);
    @unlink($tmp);
}
galleries_save(['id' => $g1['id'], 'status' => 'publicada'], 'julia');
$row = db_one('SELECT * FROM galleries WHERE id = ?', [$g1['id']]);
gallery_toggle_favorite($row, (int)$photos[0]['id'], true);
gallery_toggle_favorite($row, (int)$photos[3]['id'], true);
gallery_count_view($row);
gallery_send_selection($row, 'Adorámos a primeira e a do polvo!');

[, $g2] = galleries_save(['title' => 'Inês Rocha — retratos', 'clientName' => 'Inês Rocha', 'clientId' => $ines, 'expiresOn' => gmdate('Y-m-d', $now + 60 * $day)], 'julia');

// ---------- visits: 400 days of totals ----------
$pages = ['/' => 40, '/fotografia-restaurantes' => 22, '/casamentos-e-casais' => 14, '/retratos' => 7, '/pedir-orcamento' => 9, '/historias' => 5, '/sobre' => 4];
$sources = ['google' => 9, 'instagram' => 7, 'direto' => 5, 'facebook' => 1, 'tag:instagram-bio' => 2];
for ($d = 400; $d >= 0; $d--) {
    $t = $now - $d * $day;
    $season = 1 + 0.35 * sin($d / 18) + ($d < 30 ? 0.25 : 0);
    foreach ($pages as $page => $w) {
        $n = max(0, (int)round($w * $season * (random_int(60, 140) / 100) / 3));
        for ($k = 0; $k < $n; $k++) stats_record($page, null, null, $t, ['mobile', 'mobile', 'mobile', 'desktop', 'tablet'][random_int(0, 4)]);
    }
    foreach ($sources as $src => $w) {
        $n = max(0, (int)round($w * $season * (random_int(50, 150) / 100) / 2));
        for ($k = 0; $k < $n; $k++) stats_record(array_rand(array_slice($pages, 0, 4, true)), null, $src, $t, random_int(0, 3) ? 'mobile' : 'desktop');
    }
    if (random_int(0, 2) === 0) stats_record('/pedir-orcamento', 'pedido', null, $t);
}
activity_log('gustavo', 'site_copy', 'Mudou o título da página inicial', 'site', '');
echo "Seeded: " . count($leads) . " requests, 3 clients, 3 proposals, 2 galleries, 400 days of visits.\n";
