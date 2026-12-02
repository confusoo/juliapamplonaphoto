<?php
if (!defined('PAINEL_NO_RUN')) define('PAINEL_NO_RUN', true);
require_once __DIR__ . '/../photo.php';
require_once __DIR__ . '/../content.php';

function test_photo_name_whitelist() {
    $good = str_repeat('ab', 16) . '.jpg';
    file_put_contents(store_dir() . '/photos/' . $good, 'x');
    file_put_contents(store_dir() . '/users.json', '{}');
    eq(photo_path('../users.json'), null);
    eq(photo_path('a.php'), null);
    eq(photo_path(strtoupper(str_repeat('ab', 16)) . '.jpg'), null);
    eq(photo_path(''), null);
    eq(photo_path(str_repeat('ab', 16) . '.jpg/../../users.json'), null);
    eq(photo_path(str_repeat('cd', 16) . '.jpg'), null, 'valid name but missing file');
    eq(photo_path($good), store_dir() . '/photos/' . $good);
    eq(photo_path(str_repeat('ab', 16) . '.webp'), null);
}

function test_content_matches_store() {
    store_apply('toggle', ['id' => 'onde-a-luz']);
    $json = content_json();
    $data = json_decode($json, true);
    eq($data['projects'][0]['visible'], false);
    eq(count($data['projects']), 13);
}
