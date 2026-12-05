<?php
require_once __DIR__ . '/../admin/lib/crm.php';
require_once __DIR__ . '/../admin/lib/galleries.php';

function crm_lead(array $extra = []): array {
    return leads_add($extra + ['name' => 'Rita Sousa', 'email' => 'rita@example.pt', 'phone' => '912 345 678', 'service' => 'restaurantes',
        'business' => 'Tasca da Rita', 'place' => 'Almada', 'message' => 'Queremos fotos do menu novo.']);
}
function crm_jpeg(int $w = 1200, int $h = 800, string $name = 'IMG_0001.jpg'): array {
    $path = sys_get_temp_dir() . '/crm-' . bin2hex(random_bytes(4)) . '.jpg';
    $im = new Imagick();
    $im->newPseudoImage($w, $h, 'gradient:#c87a5a-#3c78a0');
    $im->setImageFormat('jpeg');
    $im->writeImage($path);
    $im->clear();
    return ['tmp_name' => $path, 'error' => UPLOAD_ERR_OK, 'size' => filesize($path), 'name' => $name];
}

// ---------- clients ----------
function test_crm_client_validation_and_list() {
    eq(clients_save(['name' => 'R'], 'julia')[0], 422, 'name too short');
    eq(clients_save(['name' => 'Rita', 'email' => 'nope'], 'julia')[0], 422, 'bad email');
    eq(clients_save(['name' => 'Rita', 'phone' => 'abc'], 'julia')[0], 422, 'bad phone');
    [$st, $c] = clients_save(['name' => 'Rita Sousa', 'business' => 'Tasca da Rita', 'email' => 'rita@example.pt', 'service' => 'restaurantes', 'notes' => "Linha 1\nLinha 2"], 'julia');
    eq($st, 200);
    eq($c['business'], 'Tasca da Rita');
    eq($c['notes'], "Linha 1\nLinha 2");
    eq(clients_save(['name' => 'Outro', 'service' => 'inventado'], 'julia')[1]['service'], '', 'unknown service dropped');
    [, $c2] = clients_save(['id' => $c['id'], 'name' => 'Rita S.', 'city' => 'Almada'], 'julia');
    eq($c2['name'], 'Rita S.');
    eq($c2['city'], 'Almada');
    eq(count(clients_list()), 2);
    eq(array_column(clients_list('tasca'), 'id'), [], 'business cleared by the update (not sent)');
    eq(array_column(clients_list('almada'), 'id'), [$c['id']]);
    eq(clients_save(['id' => 9999, 'name' => 'Ninguém'], 'julia')[0], 404);
    eq(activity_recent(10)[0]['action'], 'cliente_criado');
}

function test_crm_client_from_lead_matches_email() {
    $a = crm_lead();
    $b = crm_lead(['email' => 'RITA@example.pt', 'name' => 'Rita']);
    $id = clients_from_lead($a['id'], 'julia');
    ok($id > 0, 'client created');
    eq(clients_from_lead($b['id'], 'julia'), $id, 'same email (any case) → same client');
    eq(clients_from_lead($a['id'], 'julia'), $id, 'already linked');
    $c = clients_get($id);
    eq($c['business'], 'Tasca da Rita');
    eq($c['city'], 'Almada');
    eq(count($c['leads']), 2);
    eq(clients_list()[0]['leads'], 2);
    eq(leads_get($a['id'])['events'][0]['type'], 'cliente');
    eq(clients_from_lead('nada', 'julia'), null);
}

function test_crm_client_delete_unlinks_everything() {
    $l = crm_lead();
    $cid = clients_from_lead($l['id'], 'julia');
    [, $p] = proposals_save(['clientId' => $cid, 'title' => 'Menu'], 'julia');
    [, $g] = galleries_save(['title' => 'Sessão', 'clientId' => $cid], 'julia');
    eq(clients_list()[0]['proposals'], 1);
    eq(clients_list()[0]['galleries'], 1);
    eq(count(clients_get($cid)['galleries']), 1);
    ok(clients_delete($cid, 'julia'));
    ok(!clients_delete($cid, 'julia'), 'second delete');
    eq(leads_get($l['id'])['clientId'], null);
    eq(proposals_get($p['id'])['clientId'], null);
    eq(galleries_get($g['id'])['clientId'], null);
}

// ---------- proposals ----------
function test_crm_proposal_items_and_total() {
    $items = proposals_items_clean([
        ['name' => 'Sessão de pratos', 'qty' => 1, 'price' => '450'],
        ['name' => '  ', 'price' => 99],
        ['name' => 'Foto extra', 'qty' => 0, 'price' => '24,6'],
        ['name' => 'Negativo', 'qty' => 2, 'price' => -50],
        'lixo',
    ]);
    eq(count($items), 3, 'empty name and junk dropped');
    eq($items[1]['qty'], 1, 'qty at least 1');
    eq($items[1]['price'], 25, 'comma decimal rounded');
    eq($items[2]['price'], 0, 'no negative prices');
    eq(proposals_total(['items' => $items, 'discount' => 75]), 400);
    eq(proposals_total(['items' => $items, 'discount' => 9999]), 0, 'never below zero');
    eq(proposals_total(['items' => json_encode($items), 'discount' => 0]), 475, 'row with JSON items');
    eq(count(proposals_items_clean(array_fill(0, 50, ['name' => 'x', 'price' => 1]))), PROPOSAL_MAX_ITEMS);
}

function test_crm_proposal_full_flow() {
    $l = crm_lead();
    [$st, $p] = proposals_save(['leadId' => $l['id'], 'items' => [['name' => 'Sessão', 'price' => 500], ['name' => 'Extra', 'qty' => 2, 'price' => 50]], 'discount' => 100, 'validUntil' => gmdate('Y-m-d', time() + 86400 * 10)], 'julia');
    eq($st, 200);
    eq($p['status'], 'rascunho');
    eq($p['clientName'], 'Tasca da Rita — Rita Sousa', 'filled from the request');
    eq($p['clientEmail'], 'rita@example.pt');
    eq($p['title'], 'Proposta de fotografia');
    eq($p['total'], 500);
    ok(preg_match('/^[A-Za-z0-9_-]{24}$/', $p['token']) === 1, 'unguessable token');
    eq($p['url'], SITE_URL . '/proposta/' . $p['token']);
    eq(proposals_answer(proposals_row_by_token($p['token']), true, 'Rita'), 'Esta proposta ainda não está disponível.', 'draft cannot be answered');

    ok(proposals_mark_sent($p['id'], 'julia'));
    eq(proposals_get($p['id'])['status'], 'enviada');
    eq(leads_get($l['id'])['status'], 'proposta', 'request moves to "Proposta enviada"');

    $row = proposals_row_by_token($p['token']);
    proposals_viewed($row);
    proposals_viewed(proposals_row_by_token($p['token']));
    $seen = proposals_get($p['id']);
    eq($seen['status'], 'vista');
    eq($seen['views'], 2);
    ok($seen['viewedAt'] !== null);

    eq(proposals_answer(proposals_row_by_token($p['token']), true, ' '), 'Escreva o seu nome para confirmar.');
    eq(proposals_answer(proposals_row_by_token($p['token']), true, 'Rita Sousa', 'Combinado!'), null);
    $done = proposals_get($p['id']);
    eq($done['status'], 'aceite');
    eq($done['answerName'], 'Rita Sousa');
    eq($done['answerNote'], 'Combinado!');
    $lead = leads_get($l['id']);
    eq($lead['status'], 'marcado', 'accepted → booked');
    eq($lead['quote'], 500, 'value from the proposal');
    eq(proposals_answer(proposals_row_by_token($p['token']), false, 'Rita'), 'Esta proposta já foi respondida.');
    eq(proposals_save(['id' => $p['id'], 'title' => 'Outra'], 'julia')[0], 409, 'answered proposals are frozen');
    eq(activity_recent(1)[0]['action'], 'proposta_aceite');
    eq(count(proposals_list(['lead' => $l['id']])), 1);
    eq(count(proposals_list(['status' => 'aceite'])), 1);
    eq(count(proposals_list(['status' => 'rascunho'])), 0);
}

function test_crm_proposal_decline_and_expiry() {
    [, $p] = proposals_save(['clientName' => 'Ana', 'items' => [['name' => 'Retrato', 'price' => 200]]], 'julia');
    proposals_mark_sent($p['id'], 'julia');
    eq(proposals_answer(proposals_row_by_token($p['token']), false, '', 'Fica para depois.'), null, 'declining needs no name');
    eq(proposals_get($p['id'])['status'], 'recusada');

    [, $old] = proposals_save(['clientName' => 'Bruno', 'validUntil' => '2020-01-01'], 'julia');
    proposals_mark_sent($old['id'], 'julia');
    ok(proposals_get($old['id'])['expired'], 'expired flag');
    eq(proposals_answer(proposals_row_by_token($old['token']), true, 'Bruno'), 'Esta proposta expirou. Peça uma nova à Júlia.');
    eq(proposals_save(['clientName' => 'X', 'clientEmail' => 'mau'], 'julia')[0], 422);
    eq(proposals_row_by_token('curto'), null);
    eq(proposals_row_by_token(str_repeat('a', 24)), null, 'unknown token');
    ok(proposals_delete($old['id'], 'julia'));
    eq(proposals_get($old['id']), null);
}

function test_crm_business_and_templates() {
    eq(crm_business()['name'], 'Júlia Pamplona Fotografia');
    eq(crm_set_business(['email' => 'mau']), 'Este email não parece certo.');
    eq(crm_set_business(['name' => 'JP Foto', 'email' => 'ola@example.pt', 'terms' => "50% na marcação\nResto na entrega"]), null);
    eq(crm_business()['email'], 'ola@example.pt');
    eq(crm_business()['terms'], "50% na marcação\nResto na entrega");
    $t = crm_templates();
    eq(array_keys($t), ['restaurantes', 'casais', 'retratos', 'visual', 'outro']);
    ok(str_contains($t['restaurantes']['body'], '{referencia}'), 'placeholders in defaults');
    ok(!$t['casais']['custom']);
    ok(crm_set_template('casais', 'Olá {nome}', 'Corpo'));
    eq(crm_templates()['casais'], ['subject' => 'Olá {nome}', 'body' => 'Corpo', 'custom' => true]);
    ok(crm_set_template('casais', '', ''), 'clearing restores the default');
    ok(!crm_templates()['casais']['custom']);
    ok(!crm_set_template('inventado', 'a', 'b'));
}

// ---------- galleries ----------
function test_gallery_save_rules() {
    eq(galleries_save(['title' => 'x'], 'julia')[0], 422, 'title needed');
    eq(galleries_save(['title' => 'Casamento', 'password' => 'abc'], 'julia')[0], 422, 'short password');
    eq(galleries_save(['title' => 'Casamento', 'expiresOn' => 'amanhã'], 'julia')[0], 422, 'bad date');
    eq(galleries_save(['title' => 'Casamento', 'status' => 'pública'], 'julia')[0], 422, 'bad status');
    [$st, $g] = galleries_save(['title' => 'Casamento Ana & Rui', 'clientName' => 'Ana', 'message' => "Olá!\nAqui estão.", 'allowDownload' => true, 'allowFavorites' => true], 'julia');
    eq($st, 200);
    eq($g['status'], 'rascunho');
    ok(!$g['hasPassword']);
    eq($g['message'], "Olá!\nAqui estão.");
    ok(preg_match('/^[A-Za-z0-9_-]{22}$/', $g['token']) === 1, 'unguessable token');
    eq($g['photos'], []);
    $row = gallery_row_by_token($g['token']);
    ok(!gallery_is_open($row), 'draft is closed');
    [, $g] = galleries_save(['id' => $g['id'], 'status' => 'publicada'], 'julia');
    eq($g['title'], 'Casamento Ana & Rui', 'partial update keeps the title');
    ok(gallery_is_open(gallery_row_by_token($g['token'])));
    eq(activity_recent(1)[0]['action'], 'galeria_publicada');
    galleries_save(['id' => $g['id'], 'expiresOn' => '2020-01-01'], 'julia');
    ok(!gallery_is_open(gallery_row_by_token($g['token'])), 'expired is closed');
    eq(galleries_save(['id' => 999, 'title' => 'Nada'], 'julia')[0], 404);
    eq(gallery_row_by_token('../../etc'), null);
}

function test_gallery_password_unlock_and_reset() {
    [, $g] = galleries_save(['title' => 'Retratos', 'password' => 'girassol', 'status' => 'publicada'], 'julia');
    ok($g['hasPassword']);
    $row = gallery_row_by_token($g['token']);
    unset($_COOKIE[gallery_cookie_name($row)]);
    ok(!gallery_has_access($row), 'locked without the cookie');
    eq(gallery_unlock($row, 'errada', '9.9.9.9'), 'Palavra-passe incorreta.');
    eq(gallery_unlock($row, 'girassol', '9.9.9.9'), null);
    ok(gallery_has_access($row), 'unlocked');
    galleries_save(['id' => $g['id'], 'password' => 'outra-palavra'], 'julia');
    ok(!gallery_has_access(gallery_row_by_token($g['token'])), 'new password locks old unlocks');
    galleries_save(['id' => $g['id'], 'password' => ''], 'julia');
    ok(gallery_has_access(gallery_row_by_token($g['token'])), 'no password → open');
    unset($_COOKIE[gallery_cookie_name($row)]);
}

function test_gallery_unlock_is_rate_limited() {
    [, $g] = galleries_save(['title' => 'Retratos', 'password' => 'girassol', 'status' => 'publicada'], 'julia');
    $row = gallery_row_by_token($g['token']);
    for ($i = 0; $i < GALLERY_UNLOCK_TRIES; $i++) gallery_unlock($row, "errada$i", '7.7.7.7');
    ok(str_starts_with((string)gallery_unlock($row, 'girassol', '7.7.7.7'), 'Demasiadas tentativas'), 'blocked even with the right password');
    eq(gallery_unlock($row, 'girassol', '8.8.8.8'), null, 'other address fine');
    unset($_COOKIE[gallery_cookie_name($row)]);
}

function test_gallery_photos_sizes_order_cover_delete() {
    [, $g] = galleries_save(['title' => 'Menu de outono'], 'julia');
    $a = gallery_add_photo($g['id'], crm_jpeg(4000, 3000, 'DSC_0101.jpg'));
    $b = gallery_add_photo($g['id'], crm_jpeg(800, 1200, 'DSC_0102.jpg'));
    $c = gallery_add_photo($g['id'], crm_jpeg(1000, 1000, 'DSC_0103.jpg'));
    eq($a['name'], 'DSC_0101.jpg');
    eq([$a['width'], $a['height']], [4000, 3000], 'original size recorded');
    $row = db_one('SELECT * FROM gallery_photos WHERE id = ?', [$a['id']]);
    eq(array_slice(getimagesize(gallery_file($row, 'w')), 0, 2), [2048, 1536], 'viewer size');
    eq(array_slice(getimagesize(gallery_file($row, 't')), 0, 2), [720, 540], 'grid size');
    eq(array_slice(getimagesize(gallery_file($row, 'o')), 0, 2), [4000, 3000], 'original kept');
    $rowB = db_one('SELECT * FROM gallery_photos WHERE id = ?', [$b['id']]);
    eq(array_slice(getimagesize(gallery_file($rowB, 'w')), 0, 2), [800, 1200], 'never upscaled');
    ok(str_starts_with($a['thumb'], '/galeria-foto.php?g=' . $g['token']), 'photo URLs go through the access check');
    eq(array_column(galleries_get($g['id'])['photos'], 'id'), [$a['id'], $b['id'], $c['id']]);

    gallery_reorder($g['id'], [$c['id'], $a['id'], $b['id']]);
    eq(array_column(galleries_get($g['id'])['photos'], 'id'), [$c['id'], $a['id'], $b['id']]);
    eq(galleries_get($g['id'])['cover'], gallery_photo_url($g['token'], $c['id'], 't'), 'first in order is the default cover');
    eq(galleries_list()[0]['cover'], gallery_photo_url($g['token'], $c['id'], 't'), 'same in the list');
    ok(gallery_set_cover($g['id'], $b['id']));
    ok(!gallery_set_cover($g['id'], 99999), 'photo of no gallery');
    eq(galleries_get($g['id'])['coverId'], $b['id']);

    ok(gallery_photo_delete($g['id'], $b['id']));
    ok(!is_file(gallery_file($rowB, 'o')) && !is_file(gallery_file($rowB, 't')), 'files removed');
    eq(galleries_get($g['id'])['coverId'], null, 'cover cleared');
    eq(galleries_list()[0]['photos'], 2);

    try { gallery_add_photo($g['id'], ['tmp_name' => __FILE__, 'error' => UPLOAD_ERR_OK, 'name' => 'x.php']); ok(false, 'php accepted'); }
    catch (UploadError $e) { eq($e->getMessage(), 'Formato não suportado.'); }
    try { gallery_add_photo(424242, crm_jpeg()); ok(false, 'no gallery'); }
    catch (UploadError $e) { eq($e->getCode(), 404); }
}

function test_gallery_favorites_selection_and_zip() {
    [, $g] = galleries_save(['title' => 'Sessão', 'leadId' => '', 'allowFavorites' => false, 'status' => 'publicada'], 'julia');
    $a = gallery_add_photo($g['id'], crm_jpeg(600, 400, 'IMG_1.jpg'));
    $b = gallery_add_photo($g['id'], crm_jpeg(600, 400, 'IMG_1.jpg'));
    $c = gallery_add_photo($g['id'], crm_jpeg(600, 400, 'IMG_3.jpg'));
    $row = gallery_row_by_token($g['token']);
    ok(!gallery_toggle_favorite($row, $a['id'], true), 'favourites off');
    galleries_save(['id' => $g['id'], 'allowFavorites' => true], 'julia');
    $row = gallery_row_by_token($g['token']);
    ok(gallery_toggle_favorite($row, $a['id'], true));
    ok(gallery_toggle_favorite($row, $c['id'], true));
    ok(gallery_toggle_favorite($row, $c['id'], true), 'idempotent');
    ok(!gallery_toggle_favorite($row, 99999, true), 'photo of another gallery');
    eq(galleries_get($g['id'])['favorites'], 2);
    eq(gallery_send_selection($row, 'Estas duas, por favor.'), 2);
    $after = galleries_get($g['id']);
    ok($after['selectionSent'] !== null);
    eq($after['selectionNote'], 'Estas duas, por favor.');
    eq(activity_recent(1)[0]['action'], 'galeria_selecao');

    $zip = gallery_zip($row);
    ok($zip && is_file($zip), 'zip made');
    $z = new ZipArchive();
    $z->open($zip);
    $names = [];
    for ($i = 0; $i < $z->numFiles; $i++) $names[] = $z->getNameIndex($i);
    $z->close();
    eq($names, ['IMG_1.jpg', 'IMG_1-2.jpg', 'IMG_3.jpg'], 'same names made unique, in gallery order');
    eq(gallery_zip($row), $zip, 'cached');
    gallery_add_photo($g['id'], crm_jpeg(600, 400, 'IMG_4.jpg'));
    ok(!is_file($zip), 'new photo clears the cached zip');
    gallery_count_download($row, 'zip');
    eq(galleries_get($g['id'])['downloads'], 1);
    eq(gallery_zip(gallery_row_by_token(galleries_save(['title' => 'Vazia'], 'julia')[1]['token'])), null, 'empty gallery has no zip');
}

function test_gallery_view_count_and_delete() {
    [, $g] = galleries_save(['title' => 'Sessão', 'clientName' => 'Ana', 'status' => 'publicada'], 'julia');
    gallery_add_photo($g['id'], crm_jpeg(600, 400));
    $row = gallery_row_by_token($g['token']);
    gallery_count_view($row);
    eq(galleries_get($g['id'])['views'], 1);
    eq(activity_recent(1)[0]['action'], 'galeria_vista');
    $dir = store_dir() . '/galleries/' . $g['id'];
    ok(is_dir($dir));
    ok(galleries_delete($g['id'], 'julia'));
    ok(!is_dir($dir), 'files removed');
    eq(galleries_get($g['id']), null);
    eq((int)db_val('SELECT COUNT(*) FROM gallery_photos'), 0);
}
