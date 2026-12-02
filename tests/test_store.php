<?php
require_once __DIR__ . '/../admin/lib/store.php';

function sample_card(string $id): array {
    return ['id' => $id, 'title' => 'Nova fotografia', 'note' => '', 'category' => 'casais', 'alt' => 'x', 'image' => 'photo.php?f=' . str_repeat('a', 32) . '.jpg', 'layout' => ''];
}
function ids(array $portfolio): array { return array_column($portfolio['projects'], 'id'); }

function test_seed_copies_repo_portfolio() {
    $p = store_read();
    eq(count($p['projects']), 13);
    eq($p['projects'][0]['id'], 'onde-a-luz');
    ok(is_file(store_dir() . '/portfolio.json'), 'seeded file written');
    ok(is_dir(store_dir() . '/photos') && is_dir(store_dir() . '/trash'), 'subdirs created');
}

function test_add_inserts_first() {
    $r = store_apply('add', sample_card('foto-1'));
    eq($r['status'], 200);
    eq($r['portfolio']['projects'][0]['id'], 'foto-1');
    eq(count($r['portfolio']['projects']), 14);
}

function test_add_same_id_twice_is_idempotent() {
    store_apply('add', sample_card('foto-1'));
    $r = store_apply('add', sample_card('foto-1'));
    eq($r['status'], 200);
    eq(count($r['portfolio']['projects']), 14);
}

function test_add_rejects_bad_id() {
    eq(store_apply('add', sample_card('../x'))['status'], 422);
}

function test_update_only_allowed_fields() {
    $before = store_read()['projects'][0]['image'];
    $r = store_apply('update', ['id' => 'onde-a-luz', 'fields' => ['title' => 'Novo', 'image' => 'evil.jpg', 'category' => 'retratos']]);
    eq($r['status'], 200);
    eq($r['portfolio']['projects'][0]['title'], 'Novo');
    eq($r['portfolio']['projects'][0]['image'], $before);
}

function test_update_rejects_unknown_category() {
    eq(store_apply('update', ['id' => 'onde-a-luz', 'fields' => ['category' => 'nope']])['status'], 422);
}

function test_update_missing_returns_not_found() {
    $r = store_apply('update', ['id' => 'nao-existe', 'fields' => ['title' => 'x']]);
    eq($r['status'], 404);
    eq(count($r['portfolio']['projects']), 13);
}

function test_move_bounds() {
    $r = store_apply('move', ['id' => 'onde-a-luz', 'to' => 99]);
    eq(end($r['portfolio']['projects'])['id'], 'onde-a-luz');
    $r = store_apply('move', ['id' => 'onde-a-luz', 'to' => -5]);
    eq($r['portfolio']['projects'][0]['id'], 'onde-a-luz');
    $r = store_apply('move', ['id' => 'onde-a-luz', 'to' => 2]);
    eq($r['portfolio']['projects'][2]['id'], 'onde-a-luz');
}

function test_toggle_visible() {
    $r = store_apply('toggle', ['id' => 'onde-a-luz']);
    eq($r['portfolio']['projects'][0]['visible'], false);
    $r = store_apply('toggle', ['id' => 'onde-a-luz']);
    eq($r['portfolio']['projects'][0]['visible'], true);
}

function test_delete_then_undo_restores_position() {
    $id = store_read()['projects'][3]['id'];
    $r = store_apply('delete', ['id' => $id]);
    ok(!in_array($id, ids($r['portfolio'])), 'deleted');
    $r = store_apply('undo', ['id' => $id]);
    eq($r['status'], 200);
    eq($r['portfolio']['projects'][3]['id'], $id);
    $again = store_apply('undo', ['id' => $id]); // retried request: no duplicate
    eq($again['status'], 200);
    eq(count(array_keys(ids($again['portfolio']), $id)), 1);
    eq(store_apply('undo', ['id' => 'nunca-existiu'])['status'], 404);
}

function test_delete_all_cards_allowed() {
    foreach (ids(store_read()) as $id) eq(store_apply('delete', ['id' => $id])['status'], 200);
    eq(store_read()['projects'], []);
}

function test_trash_older_than_30_days_purged() {
    store_apply('delete', ['id' => 'onde-a-luz']);
    $file = store_dir() . '/trash/onde-a-luz.json';
    ok(is_file($file), 'trash written');
    touch($file, time() - 31 * 86400);
    store_apply('toggle', ['id' => 'presenca']);
    ok(!is_file($file), 'old trash purged');
}

function test_unknown_op_is_422() {
    eq(store_apply('explode', [])['status'], 422);
}

function new_photo(string $h): array {
    return ['image' => "photo.php?f=$h-1600.jpg", 'imageLarge' => "photo.php?f=$h-3200.jpg"];
}

function test_add_keeps_image_large() {
    $card = sample_card('foto-hq') + ['imageLarge' => 'photo.php?f=' . str_repeat('b', 32) . '-3200.jpg'];
    $r = store_apply('add', $card);
    eq($r['portfolio']['projects'][0]['imageLarge'], $card['imageLarge']);
}

function test_replace_keeps_fields() {
    $before = store_read()['projects'][2];
    $r = store_apply('replace', ['id' => $before['id']] + new_photo(str_repeat('c', 32)));
    eq($r['status'], 200);
    $after = $r['portfolio']['projects'][2];
    eq($after['image'], new_photo(str_repeat('c', 32))['image']);
    eq($after['imageLarge'], new_photo(str_repeat('c', 32))['imageLarge']);
    foreach (['id', 'title', 'note', 'category', 'alt'] as $k) eq($after[$k], $before[$k], $k);
    eq(store_apply('replace', ['id' => 'nao-existe'] + new_photo(str_repeat('c', 32)))['status'], 404);
    eq(store_apply('replace', ['id' => $before['id'], 'image' => ''])['status'], 422);
}

function test_undo_replace() {
    $before = store_read()['projects'][0];
    store_apply('replace', ['id' => $before['id']] + new_photo(str_repeat('d', 32)));
    $r = store_apply('undo_replace', ['id' => $before['id']]);
    eq($r['status'], 200);
    eq($r['portfolio']['projects'][0]['image'], $before['image']);
    ok(!isset($r['portfolio']['projects'][0]['imageLarge']), 'legacy card has no large version again');
    eq(store_apply('undo_replace', ['id' => $before['id']])['status'], 404);
}

function test_replace_updates_feature() {
    $p = store_read();
    $about = $p['aboutImage'];
    $i = array_search($about, array_column($p['projects'], 'image'), true);
    ok($i !== false, 'a card uses the about image');
    $id = $p['projects'][$i]['id'];
    $r = store_apply('replace', ['id' => $id] + new_photo(str_repeat('e', 32)));
    eq($r['portfolio']['aboutImage'], new_photo(str_repeat('e', 32))['imageLarge'], 'Sobre follows the new photo');
    $r = store_apply('undo_replace', ['id' => $id]);
    eq($r['portfolio']['aboutImage'], $about, 'undo restores Sobre too');
}

function test_set_feature_and_undo() {
    $p = store_read();
    $oldHero = $p['heroImage'];
    $card = $p['projects'][5];
    $r = store_apply('set_feature', ['id' => $card['id'], 'which' => 'hero']);
    eq($r['status'], 200);
    eq($r['portfolio']['heroImage'], $card['imageLarge'] ?? $card['image']);
    eq($r['portfolio']['heroAlt'], $card['alt']);
    eq(store_apply('set_feature', ['id' => $card['id'], 'which' => 'footer'])['status'], 422);
    $r = store_apply('undo_feature', ['which' => 'hero']);
    eq($r['status'], 200);
    eq($r['portfolio']['heroImage'], $oldHero);
    eq(store_apply('undo_feature', ['which' => 'hero'])['status'], 404);
}

function test_feature_alt_uses_site_keys() {
    $card = store_read()['projects'][5];
    $r = store_apply('set_feature', ['id' => $card['id'], 'which' => 'about']);
    eq($r['portfolio']['aboutAlt'], $card['alt']);
    ok(!array_key_exists('aboutImageAlt', $r['portfolio']), 'no stray key');
}

function test_copy_sets_text_colors_and_link() {
    $r = store_apply('copy', ['key' => '#hero-title', 'text' => "  Linha um\r\n*dois*  ", 'color' => '#AABBCC', 'accent' => '#112233']);
    eq($r['status'], 200);
    eq($r['portfolio']['pageCopy']['#hero-title'], ['text' => "Linha um\n*dois*", 'color' => '#aabbcc', 'accent' => '#112233']);
    $r = store_apply('copy', ['key' => 'a[href*="instagram.com"]', 'href' => 'https://www.instagram.com/outra/']);
    eq($r['portfolio']['pageCopy']['a[href*="instagram.com"]']['href'], 'https://www.instagram.com/outra/');
    eq(store_read()['pageCopy']['#hero-title']['color'], '#aabbcc', 'saved to disk');
}

function test_copy_empty_values_reset_to_original() {
    store_apply('copy', ['key' => '.contact-note', 'text' => 'Olá', 'color' => '#ffffff']);
    $r = store_apply('copy', ['key' => '.contact-note', 'color' => '']);
    eq($r['portfolio']['pageCopy']['.contact-note'], ['text' => 'Olá'], 'only the colour reset');
    $r = store_apply('copy', ['key' => '.contact-note', 'text' => '   ']);
    ok(!isset($r['portfolio']['pageCopy']['.contact-note']), 'entry removed when nothing is left');
}

function test_copy_keeps_other_fields_of_an_entry() {
    store_apply('copy', ['key' => '.manifesto-sub', 'text' => 'Texto']);
    $r = store_apply('copy', ['key' => '.manifesto-sub', 'accent' => '#00ff00']);
    eq($r['portfolio']['pageCopy']['.manifesto-sub'], ['text' => 'Texto', 'accent' => '#00ff00']);
}

function test_copy_rejects_bad_input() {
    eq(store_apply('copy', ['key' => '', 'text' => 'x'])['status'], 422);
    eq(store_apply('copy', ['key' => '<script>', 'text' => 'x'])['status'], 422);
    eq(store_apply('copy', ['key' => '.x', 'color' => 'red; background:url(x)'])['status'], 422);
    eq(store_apply('copy', ['key' => '.x', 'href' => 'javascript:alert(1)'])['status'], 422);
    eq(store_apply('copy', ['key' => '.x', 'href' => 'http://insecure.example'])['status'], 422);
    ok(empty(store_read()['pageCopy'] ?? []), 'nothing saved');
}

function test_copy_text_is_capped() {
    $r = store_apply('copy', ['key' => '.x', 'text' => str_repeat('a', 5000)]);
    eq(mb_strlen($r['portfolio']['pageCopy']['.x']['text']), 1500);
}
