<?php
require_once __DIR__ . '/../admin/lib/auth.php';

const GOOD_PW = 'luz-do-fim-de-tarde';

function make_user(string $user, string $pw = GOOD_PW): void {
    eq(auth_accept_invite(auth_create_invite($user), $pw), $user);
}

function test_invite_single_use_and_expiry() {
    $t = auth_create_invite('julia');
    eq(auth_accept_invite($t, GOOD_PW), 'julia');
    eq(auth_accept_invite($t, GOOD_PW), null, 'second use refused');

    $old = auth_create_invite('gustavo');
    $db = auth_db();
    foreach ($db['invites'] as &$inv) $inv['exp'] = time() - 1;
    unset($inv);
    auth_db_save($db);
    eq(auth_accept_invite($old, GOOD_PW), null, 'expired refused');
}

function test_invite_only_for_known_users() {
    $threw = false;
    try { auth_create_invite('mallory'); } catch (InvalidArgumentException $e) { $threw = true; }
    ok($threw, 'unknown user rejected');
}

function test_password_min_length() {
    eq(auth_accept_invite(auth_create_invite('julia'), '123456789'), null);
}

function test_new_invite_replaces_old_for_same_user() {
    $a = auth_create_invite('julia');
    $b = auth_create_invite('julia');
    eq(auth_accept_invite($a, GOOD_PW), null, 'older link invalidated');
    eq(auth_accept_invite($b, GOOD_PW), 'julia');
}

function test_login_case_insensitive_user() {
    make_user('julia');
    $r = auth_login('  Julia ', GOOD_PW, '1.2.3.4');
    eq($r['ok'], true);
    eq($r['user'], 'julia');
    eq(auth_login('julia', 'errado-errado', '1.2.3.4')['ok'], false);
    eq(auth_login('nobody', GOOD_PW, '1.2.3.4')['ok'], false);
}

function test_rate_limit_after_five_failures() {
    make_user('julia');
    for ($i = 0; $i < 5; $i++) eq(auth_login('julia', 'errado-errado', '9.9.9.9')['ok'], false);
    $r = auth_login('julia', GOOD_PW, '9.9.9.9');
    eq($r['ok'], false, 'locked even with right password');
    ok(($r['retryAfter'] ?? 0) > 0, 'retryAfter given');
    eq(auth_login('julia', GOOD_PW, '8.8.8.8')['ok'], true, 'other IP unaffected');

    $attempts = auth_attempts();
    foreach ($attempts as &$a) $a['until'] = time() - 1;
    unset($a);
    auth_attempts_save($attempts);
    eq(auth_login('julia', GOOD_PW, '9.9.9.9')['ok'], true, 'unlocked after 15 min');
}

function test_successful_login_clears_failures() {
    make_user('julia');
    for ($i = 0; $i < 4; $i++) auth_login('julia', 'errado-errado', '9.9.9.9');
    eq(auth_login('julia', GOOD_PW, '9.9.9.9')['ok'], true);
    for ($i = 0; $i < 4; $i++) auth_login('julia', 'errado-errado', '9.9.9.9');
    eq(auth_login('julia', GOOD_PW, '9.9.9.9')['ok'], true, 'counter was reset');
}

function test_remember_token_rotates() {
    make_user('gustavo');
    $t1 = auth_issue_remember('gustavo');
    $r = auth_check_remember($t1);
    eq($r['user'], 'gustavo');
    ok($r['newToken'] !== $t1, 'rotated');
    eq(auth_check_remember($t1), null, 'old token dead');
    eq(auth_check_remember($r['newToken'])['user'], 'gustavo');
}

function test_remember_token_expires() {
    make_user('gustavo');
    $t = auth_issue_remember('gustavo');
    $db = auth_db();
    $db['users']['gustavo']['remember'][0]['exp'] = time() - 1;
    auth_db_save($db);
    eq(auth_check_remember($t), null);
}

function test_revoke_remember() {
    make_user('gustavo');
    $t = auth_issue_remember('gustavo');
    auth_revoke_remember($t);
    eq(auth_check_remember($t), null);
}

function test_change_password_requires_old() {
    make_user('julia');
    eq(auth_change_password('julia', 'errado-errado', 'nova-palavra-passe'), false);
    eq(auth_change_password('julia', GOOD_PW, 'curta'), false);
    eq(auth_change_password('julia', GOOD_PW, 'nova-palavra-passe'), true);
    eq(auth_login('julia', 'nova-palavra-passe', '1.1.1.1')['ok'], true);
}

function test_hashes_only_on_disk() {
    $t = auth_create_invite('julia');
    auth_accept_invite($t, GOOD_PW);
    $r = auth_issue_remember('julia');
    $raw = file_get_contents(store_dir() . '/users.json');
    ok(strpos($raw, $t) === false && strpos($raw, $r) === false && strpos($raw, GOOD_PW) === false, 'no raw secrets');
}

function test_import_invites_file() {
    $token = bin2hex(random_bytes(24));
    $file = store_dir() . '/import-test.json';
    file_put_contents($file, json_encode([['user' => 'julia', 'h' => hash('sha256', $token), 'exp' => time() + 3600]]));
    auth_import_invites($file);
    ok(!is_file($file), 'import file deleted');
    eq(auth_accept_invite($token, GOOD_PW), 'julia');
}

function test_same_import_file_never_applied_twice() {
    $token = bin2hex(random_bytes(24));
    $content = json_encode([['user' => 'julia', 'h' => hash('sha256', $token), 'exp' => time() + 3600]]);
    $file = store_dir() . '/import-twice.json';
    file_put_contents($file, $content);
    auth_import_invites($file);
    eq(auth_accept_invite($token, GOOD_PW), 'julia');
    file_put_contents($file, $content);     // a later deploy brings the same file back
    auth_import_invites($file);
    ok(!is_file($file), 'file still removed');
    eq(auth_accept_invite($token, 'outra-palavra-passe'), null, 'used link stays dead');
    eq(auth_login('julia', GOOD_PW, '1.1.1.1')['ok'], true, 'password unchanged');
}
