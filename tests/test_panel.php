<?php
require_once __DIR__ . '/../admin/lib/panel.php';

function panel_lead(array $extra = [], ?int $now = null): array {
    return leads_add($extra + ['name' => 'Rita Sousa', 'email' => 'rita@example.pt', 'service' => 'restaurantes', 'business' => 'Tasca da Rita',
        'place' => 'Almada', 'message' => 'Queremos fotos do menu novo.'], $now);
}

function test_panel_dashboard_numbers() {
    $now = time();
    $a = panel_lead([], $now - 2 * 86400);
    $b = panel_lead(['name' => 'Ana', 'email' => 'ana@example.pt', 'service' => 'casais'], $now - 3600);
    $c = panel_lead(['name' => 'Bruno', 'email' => 'b@example.pt'], $now - 40 * 86400);
    leads_update($a['id'], ['status' => 'marcado', 'quote' => 600], 'julia');
    leads_update($b['id'], ['quote' => 300], 'julia');
    db_update('leads', ['replied_at' => db_now($now - 86400)], 'id = ?', [$a['id']]);
    stats_record('/', null, 'instagram', $now, 'mobile');
    stats_record('/fotografia-restaurantes', null, null, $now, 'mobile');
    $d = panel_dashboard($now);
    eq($d['kpis']['newLeads'], 2);
    eq($d['kpis']['openLeads'], 3);
    eq($d['kpis']['leads30'], 2);
    eq($d['kpis']['leadsPrev30'], 1);
    eq($d['kpis']['pipeline'], 300, 'only open requests not yet booked');
    eq($d['kpis']['booked90'], 600);
    eq($d['kpis']['conversion90'], 33);
    eq($d['kpis']['replyHours'], 24.0);
    eq($d['kpis']['visits30'], 2);
    eq(count($d['series']), 30);
    eq(end($d['series'])['views'], 2);
    $byDay = array_column($d['series'], 'leads', 'day');
    eq($byDay[gmdate('Y-m-d', $now - 3600)], 1, 'the request of an hour ago, on its day');
    eq($d['pipeline']['marcado'], ['n' => 1, 'value' => 600]);
    eq($d['sources'][0]['name'], 'instagram');
    eq(count($d['leads']), 3, 'open requests listed');
    ok(count($d['activity']) >= 0);
}

function test_panel_todo_order_and_kinds() {
    $now = time();
    $old = panel_lead(['name' => 'Antiga'], $now - 3 * 86400);
    $fresh = panel_lead(['name' => 'Recente'], $now - 600);
    $follow = panel_lead(['name' => 'Seguimento'], $now - 10 * 86400);
    leads_update($follow['id'], ['status' => 'respondido', 'followUp' => gmdate('Y-m-d', $now - 86400)], 'julia');
    [, $p] = proposals_save(['clientName' => 'Café Central', 'title' => 'Menu'], 'julia');
    proposals_mark_sent($p['id'], 'julia');
    db_update('proposals', ['sent_at' => db_now($now - 5 * 86400)], 'id = ?', [$p['id']]);
    [, $g] = galleries_save(['title' => 'Casamento', 'clientName' => 'Ana', 'status' => 'publicada', 'allowFavorites' => true, 'expiresOn' => gmdate('Y-m-d', $now + 3 * 86400)], 'julia');
    gallery_send_selection(gallery_row_by_token($g['token']), '');
    $todo = panel_todo($now);
    $titles = array_column($todo, 'title');
    eq($todo[0]['tone'], 'urgent');
    ok(in_array('Responder a Tasca da Rita — Antiga', $titles, true), 'waiting request');
    ok(in_array('Voltar a falar com Tasca da Rita — Seguimento', $titles, true), 'overdue follow-up');
    ok(in_array('Proposta ainda por abrir: Café Central', $titles, true), 'unopened proposal');
    ok(in_array('Seleção recebida de Ana', $titles, true), 'selection');
    ok(in_array('Galeria expira em breve: Casamento', $titles, true), 'expiring gallery');
    $tones = array_column($todo, 'tone');
    $rank = ['urgent' => 0, 'normal' => 1, 'info' => 2];
    $ranks = array_map(fn($t) => $rank[$t], $tones);
    $sorted = $ranks;
    sort($sorted);
    eq($ranks, $sorted, 'urgent first, info last');
    $fresh = array_values(array_filter($todo, fn($t) => $t['title'] === 'Responder a Tasca da Rita — Recente'))[0];
    eq($fresh['tone'], 'normal', 'under a day is not urgent yet');
    ok(str_starts_with($fresh['route'], '#/pedidos/p'), 'links to the request');
}

function test_panel_health_suggestions() {
    $p = store_read();
    $ids = array_column(panel_health($p), 'id');
    ok(in_array('poucas-fotos', $ids, true), 'one food photo → suggestion');
    ok(in_array('precos', $ids, true));
    ok(in_array('email', $ids, true));
    ok(in_array('testemunhos', $ids, true));
    leads_set_email('julia@example.pt');
    store_apply('testimonials', ['testimonials' => [['quote' => 'As fotos ficaram incríveis, obrigada!', 'name' => 'Rita', 'role' => 'Tasca da Rita']]]);
    $ids = array_column(panel_health(store_read()), 'id');
    ok(!in_array('email', $ids, true));
    ok(!in_array('testemunhos', $ids, true));
    $few = array_values(array_filter(panel_health(store_read()), fn($h) => $h['id'] === 'poucas-fotos'))[0];
    eq($few['services'][0]['slug'], 'restaurantes', 'the thinnest service first');
}

function test_panel_search_everything() {
    $l = panel_lead();
    $cid = clients_from_lead($l['id'], 'julia');
    proposals_save(['leadId' => $l['id'], 'title' => 'Menu de outono'], 'julia');
    galleries_save(['title' => 'Tasca — pratos de outono', 'clientName' => 'Rita'], 'julia');
    $r = panel_search('tasca');
    $types = array_unique(array_column($r, 'type'));
    sort($types);
    eq($types, ['cliente', 'galeria', 'pedido', 'proposta']);
    eq(panel_search('t'), [], 'too short');
    $ref = panel_search(leads_reference($l['id']));
    eq($ref[0]['route'], '#/pedidos/' . $l['id'], 'search by reference JP-XXXXX');
    $photos = panel_search('praia');
    ok(in_array('foto', array_column($photos, 'type'), true), 'portfolio photos found');
    eq(panel_search('100%_x'), [], 'LIKE wildcards are literal');
    ok($cid > 0);
}

function test_panel_settings_and_digest() {
    eq(panel_settings()['digest'], ['daily' => true, 'weekly' => true]);
    eq(panel_settings_save(['leadsEmail' => 'mau']), 'Este email não parece certo.');
    eq(panel_settings_save(['leadsEmail' => 'julia@example.pt', 'digest' => ['daily' => true, 'weekly' => false], 'business' => ['name' => 'JP', 'vatNote' => 'IVA incluído']]), null);
    $s = panel_settings();
    eq($s['leadsEmail'], 'julia@example.pt');
    eq($s['digest'], ['daily' => true, 'weekly' => false]);
    eq($s['business']['vatNote'], 'IVA incluído');
    $monday = strtotime('next monday 08:00 UTC');
    eq(panel_digest_text($monday)['hasNews'], false, 'quiet day');
    panel_lead(['name' => 'Nova'], $monday - 3600);
    $d = panel_digest_text($monday);
    ok($d['hasNews']);
    ok($d['weekly'], 'Mondays include the week');
    ok(str_contains($d['text'], 'Novo pedido:'), 'new request listed');
    ok(str_contains($d['text'], 'A semana no site:'));
    eq(panel_send_digest($monday), 'não enviado', 'tests never send mail');
    settings_set('leadsEmail', '');
    eq(panel_send_digest($monday), 'sem email definido');
}

function test_panel_digest_goes_out_once_a_day() {
    ok(leads_set_email('julia@example.pt'));
    $monday = strtotime('next monday 08:00 UTC');
    panel_lead(['name' => 'Nova'], $monday - 3600);
    $GLOBALS['test_outbox'] = [];
    try {
        eq(panel_send_digest($monday), 'enviado');
        eq(panel_send_digest($monday + 3600), 'já enviado hoje', 'a second run the same day sends nothing');
        eq(count($GLOBALS['test_outbox']), 1);
        eq($GLOBALS['test_outbox'][0]['to'], 'julia@example.pt');
        ok(str_starts_with($GLOBALS['test_outbox'][0]['subject'], 'Resumo da semana'));
        ok(str_contains($GLOBALS['test_outbox'][0]['text'], 'Nova'));
        panel_lead(['name' => 'Outra'], $monday + 86400 - 3600);
        eq(panel_send_digest($monday + 86400), 'enviado', 'the next day sends again');
        eq(count($GLOBALS['test_outbox']), 2);
    } finally {
        unset($GLOBALS['test_outbox']);
    }
}

function test_panel_db_line() {
    panel_lead();
    $line = panel_db_line();
    ok(str_starts_with($line, db_is_mysql() ? 'MySQL' : 'SQLite'), $line);
    ok(str_contains($line, '1 pedidos'), $line);
}

function test_panel_backup_keeps_fourteen_and_exports() {
    panel_lead();
    for ($i = 0; $i < 3; $i++) panel_backup_now();
    $list = panel_backups();
    ok(count($list) >= 1, 'backup listed');
    $path = panel_backup_path($list[0]['name']);
    ok($path !== null);
    $data = json_decode(gzdecode(file_get_contents($path)), true);
    eq(count($data['database']['leads']), 1);
    ok(isset($data['portfolio']['projects']));
    for ($i = 0; $i < 16; $i++) touch(store_dir() . '/backups/dados-2020-01-' . str_pad((string)($i + 1), 2, '0', STR_PAD_LEFT) . '-000000.json.gz');
    panel_backup_now();
    eq(count(panel_backups()), PANEL_BACKUPS_KEEP);
    eq(panel_backup_path('../db.json'), null, 'no path tricks');
    eq(panel_backup_path('dados-2020-01-01-000000.json.gz'), null, 'old ones were removed');
}

function test_panel_daily_job() {
    $old = panel_lead(['name' => 'Muito antigo'], time() - (LEADS_KEEP_DAYS + 5) * 86400);
    db_insert('rate_hits', ['bucket' => 'x', 'k' => 'y', 'created_at' => time() - 3 * 86400]);
    $log = panel_daily();
    ok(str_contains(implode("\n", $log), 'pedidos antigos (privacidade): 1 apagados'), implode(' | ', $log));
    eq(leads_get($old['id']), null);
    eq((int)db_val('SELECT COUNT(*) FROM rate_hits'), 0);
    ok(count(panel_backups()) === 1, 'a backup was made');
    $last = settings_get('cronLastRun');
    ok(!empty($last['at']) && count($last['log']) === count($log), 'last run recorded for Definições');
    foreach ($log as $line) ok(!str_contains($line, 'ERRO'), $line);
}

function test_panel_meta_lists() {
    store_apply('prices', ['prices' => ['restaurantes-menu' => '250']]);
    $m = panel_meta();
    eq(array_keys($m['services']), ['restaurantes', 'casais', 'retratos', 'visual', 'outro']);
    $menu = array_values(array_filter($m['packages'], fn($p) => $p['id'] === 'restaurantes-menu'))[0];
    eq($menu['price'], 250);
    eq($menu['service'], 'restaurantes');
    eq($m['leadStatuses']['respondido'], 'Em conversa');
}

function test_store_testimonials_rules() {
    eq(store_apply('testimonials', ['testimonials' => [['quote' => 'Curto', 'name' => 'Ana']]])['status'], 422, 'quote too short');
    eq(store_apply('testimonials', ['testimonials' => [['quote' => 'Uma frase com tamanho suficiente.', 'name' => 'A']]])['status'], 422, 'name');
    eq(store_apply('testimonials', ['testimonials' => [['quote' => 'Uma frase com tamanho suficiente.', 'name' => 'Ana', 'service' => 'nada']]])['status'], 422, 'service');
    $r = store_apply('testimonials', ['testimonials' => [
        ['quote' => "Fotos  lindas,\nobrigada!", 'name' => 'Rita', 'role' => 'Tasca da Rita, Almada', 'service' => 'restaurantes'],
        ['quote' => '', 'name' => ''],
        ['quote' => 'Foi tudo tão natural, adorámos.', 'name' => 'Ana & Rui', 'visible' => false],
    ]]);
    eq($r['status'], 200);
    $t = $r['portfolio']['testimonials'];
    eq(count($t), 2, 'empty rows dropped');
    eq($t[0]['quote'], 'Fotos lindas, obrigada!', 'spaces tidied');
    ok(preg_match('/^[a-z0-9]{6,16}$/', $t[0]['id']) === 1);
    eq($t[1]['visible'], false);
    eq(count(services_testimonials($r['portfolio'], 'restaurantes')), 1, 'hidden ones are not shown');
    $again = store_apply('testimonials', ['testimonials' => $t]);
    eq($again['portfolio']['testimonials'][0]['id'], $t[0]['id'], 'ids are kept');
    eq(array_key_exists('testimonials', store_apply('testimonials', ['testimonials' => []])['portfolio']), false, 'all removed');
}

function test_store_service_copy_overrides() {
    eq(store_apply('service_copy', ['service' => 'nada', 'fields' => []])['status'], 422);
    eq(store_apply('service_copy', ['service' => 'restaurantes', 'fields' => ['inventado' => 'x']])['status'], 422);
    eq(store_apply('service_copy', ['service' => 'restaurantes', 'fields' => ['faq' => [['Pergunta?', '']]]])['status'], 422, 'half an item');
    eq(store_apply('service_copy', ['service' => 'restaurantes', 'fields' => ['estimator' => ['perDish' => -1]]])['status'], 422);
    $r = store_apply('service_copy', ['service' => 'restaurantes', 'fields' => [
        'lead' => 'Novo texto de abertura.',
        'faq' => [['Fazem bebidas?', 'Sim, também.'], ['', '']],
        'deliverables' => ['Fotos editadas', ''],
        'estimator' => ['base' => '150', 'perDish' => '20', 'space' => 80, 'team' => ''],
    ]]);
    eq($r['status'], 200);
    $s = services_get('restaurantes', $r['portfolio']);
    eq($s['lead'], 'Novo texto de abertura.');
    eq($s['faq'], [['Fazem bebidas?', 'Sim, também.']]);
    eq($s['deliverables'], ['Fotos editadas']);
    eq($s['estimator'], ['base' => 150, 'perDish' => 20, 'space' => 80]);
    eq($s['h1'], SITE_SERVICES['restaurantes']['h1'], 'untouched fields keep the original');
    $r = store_apply('service_copy', ['service' => 'restaurantes', 'fields' => ['lead' => '', 'faq' => [], 'deliverables' => [], 'estimator' => ['perDish' => 0]]]);
    eq(array_key_exists('serviceCopy', $r['portfolio']), false, 'back to the originals');
    eq(services_get('restaurantes', $r['portfolio'])['faq'], SITE_SERVICES['restaurantes']['faq']);
    eq(services_get('casais', $r['portfolio'])['prep'], [], 'services without a guide');
}
