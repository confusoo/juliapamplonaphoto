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
