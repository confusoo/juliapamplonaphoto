<?php
require_once __DIR__ . '/../admin/lib/store.php';

// These tests run without PAINEL_DATA, like the live server.
function with_home(callable $fn) {
    $home = sys_get_temp_dir() . '/home-' . bin2hex(random_bytes(4));
    $legacyRoot = sys_get_temp_dir() . '/deploys-' . bin2hex(random_bytes(4));
    mkdir($home); mkdir($legacyRoot);
    $savedData = getenv('PAINEL_DATA');
    putenv('PAINEL_DATA'); putenv("PAINEL_HOME=$home"); putenv("PAINEL_LEGACY_GLOB=$legacyRoot/*/painel-data");
    store_reset_cache();
    try { $fn($home, $legacyRoot); }
    finally { putenv("PAINEL_DATA=$savedData"); putenv('PAINEL_HOME'); putenv('PAINEL_LEGACY_GLOB'); store_reset_cache(); }
}
function legacy(string $root, string $name, array $portfolio, int $mtime): string {
    $dir = "$root/$name/painel-data";
    mkdir("$dir/photos", 0755, true); mkdir("$dir/originals"); mkdir("$dir/trash");
    file_put_contents("$dir/portfolio.json", json_encode($portfolio));
    file_put_contents("$dir/users.json", json_encode(['users' => ['gustavo' => ['hash' => 'h-' . $name, 'remember' => []]], 'invites' => []]));
    file_put_contents("$dir/photos/" . str_repeat('9', 32) . "-1600.jpg", "photo-$name");
    file_put_contents("$dir/originals/" . str_repeat('9', 32) . ".jpg", "orig-$name");
    touch("$dir/portfolio.json", $mtime);
    return $dir;
}

function test_data_dir_lives_in_home_not_next_to_site() {
    with_home(function ($home) {
        eq(store_dir(), "$home/painel-data/juliapamplonaphoto");
    });
}

function test_newest_legacy_data_is_migrated() {
    with_home(function ($home, $root) {
        legacy($root, 'deploy-old', ['aboutImage' => 'old.jpg', 'projects' => [], 'categories' => []], time() - 7200);
        legacy($root, 'deploy-new', ['aboutImage' => 'new.jpg', 'projects' => [], 'categories' => []], time() - 60);
        $dir = store_dir();
        eq(store_read()['aboutImage'], 'new.jpg');
        eq(json_decode(file_get_contents("$dir/users.json"), true)['users']['gustavo']['hash'], 'h-deploy-new', 'accounts migrated');
        eq(file_get_contents("$dir/photos/" . str_repeat('9', 32) . "-1600.jpg"), 'photo-deploy-new', 'photos migrated');
        eq(file_get_contents("$dir/originals/" . str_repeat('9', 32) . ".jpg"), 'orig-deploy-new', 'originals migrated');
        ok(is_file("$dir/.migrated-from"), 'migration recorded');
    });
}

function test_migration_runs_once() {
    with_home(function ($home, $root) {
        legacy($root, 'a', ['aboutImage' => 'a.jpg', 'projects' => [], 'categories' => []], time() - 60);
        store_dir();
        store_apply('add', ['id' => 'foto-x', 'image' => 'photo.php?f=' . str_repeat('1', 32) . '-1600.jpg']);
        legacy($root, 'b', ['aboutImage' => 'b.jpg', 'projects' => [], 'categories' => []], time());
        store_reset_cache();
        store_dir();
        eq(store_read()['aboutImage'], 'a.jpg', 'later legacy folders never overwrite live data');
        eq(store_read()['projects'][0]['id'], 'foto-x');
    });
}

function test_no_legacy_seeds_from_repo() {
    with_home(function () {
        eq(count(store_read()['projects']), 13);
    });
}
