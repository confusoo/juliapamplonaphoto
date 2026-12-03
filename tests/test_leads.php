<?php
require_once __DIR__ . '/../admin/lib/leads.php';
require_once __DIR__ . '/../admin/lib/services.php';

function lead_services(): array { return array_map(fn($s) => $s['name'], SITE_SERVICES) + ['outro' => 'Outro']; }
function good_form(array $extra = []): array {
    return $extra + ['nome' => 'Rita Sousa', 'email' => 'rita@example.pt', 'telefone' => '+351 912 345 678', 'servico' => 'restaurantes',
        'negocio' => 'Tasca da Rita', 'local' => 'Almada', 'pratos' => '15', 'mensagem' => "Queremos fotos do menu novo.\nSão cerca de 15 pratos."];
}

function test_leads_valid_form_passes() {
    [$lead, $errors] = leads_validate(good_form(), lead_services());
    eq($errors, []);
    eq($lead['service'], 'restaurantes');
    eq($lead['dishes'], '15');
    ok(str_contains($lead['message'], "\n"), 'keeps line breaks in the message');
}

function test_leads_missing_fields_are_reported() {
    [, $errors] = leads_validate(['servico' => 'nada'], lead_services());
    eq(array_keys($errors), ['nome', 'email', 'servico', 'mensagem']);
}

function test_leads_email_header_injection_rejected() {
    [, $errors] = leads_validate(good_form(['email' => "a@b.pt\r\nBcc: x@y.z"]), lead_services());
    ok(isset($errors['email']), 'newline in email rejected');
}

function test_leads_dishes_only_for_restaurants() {
    [$lead] = leads_validate(good_form(['servico' => 'casais']), lead_services());
    eq($lead['dishes'], '');
}

function test_leads_token_timing_and_signature() {
    $now = 2000000000;
    $t = leads_form_token($now);
    ok(!leads_token_ok($t, $now + 1), 'too fast');
    ok(leads_token_ok($t, $now + 20), 'normal');
    ok(!leads_token_ok($t, $now + 90000), 'expired after a day');
    ok(!leads_token_ok(($now - 100) . substr($t, 10), $now), 'tampered time');
    ok(!leads_token_ok('junk', $now), 'junk');
}

function test_leads_rate_limit_per_address() {
    $now = 2000000000;
    for ($i = 0; $i < LEADS_RATE_MAX; $i++) ok(leads_rate_ok('1.2.3.4', $now + $i), "request $i allowed");
    ok(!leads_rate_ok('1.2.3.4', $now + 10), 'sixth blocked');
    ok(leads_rate_ok('5.6.7.8', $now + 10), 'other address fine');
    ok(leads_rate_ok('1.2.3.4', $now + 3700), 'allowed again after an hour');
    ok(!str_contains((string)file_get_contents(store_dir() . '/leads-rate.json'), '1.2.3.4'), 'address itself not stored');
}

function test_leads_add_status_delete() {
    [$lead] = leads_validate(good_form(), lead_services());
    $a = leads_add($lead);
    $b = leads_add(['name' => 'Outro'] + $lead);
    eq(array_column(leads_list(), 'id'), [$b['id'], $a['id']]);
    eq(leads_list()[0]['status'], 'novo');
    ok(leads_set_status($a['id'], 'respondido'));
    ok(!leads_set_status($a['id'], 'inventado'), 'unknown status');
    eq(leads_list()[1]['status'], 'respondido');
    ok(leads_delete($a['id']));
    ok(!leads_delete($a['id']), 'already gone');
    eq(count(leads_list()), 1);
}

function test_leads_never_in_public_portfolio() {
    [$lead] = leads_validate(good_form(), lead_services());
    leads_add($lead);
    leads_set_email('julia@example.pt');
    $public = json_encode(store_read(), JSON_UNESCAPED_UNICODE);
    ok(!str_contains($public, 'rita@example.pt') && !str_contains($public, 'julia@example.pt'), 'not in content.php data');
}

function test_leads_old_requests_expire() {
    [$lead] = leads_validate(good_form(), lead_services());
    leads_add($lead, 1000000000);
    leads_add($lead, 1000000000 + (LEADS_KEEP_DAYS + 1) * 86400);
    eq(count(leads_list()), 1);
}

function test_leads_settings_email_validated() {
    ok(!leads_set_email('não é email'));
    ok(leads_set_email('julia@example.pt'));
    eq(leads_settings()['leadsEmail'], 'julia@example.pt');
    ok(leads_set_email(''));
    ok(!isset(leads_settings()['leadsEmail']), 'cleared');
}

function test_prices_set_and_clear() {
    $r = store_apply('prices', ['prices' => ['restaurantes-menu' => '250', 'retratos-pessoal' => 120]]);
    eq($r['status'], 200);
    eq($r['portfolio']['prices'], ['restaurantes-menu' => 250, 'retratos-pessoal' => 120]);
    eq(services_price($r['portfolio'], 'restaurantes-menu'), 250);
    $r = store_apply('prices', ['prices' => ['restaurantes-menu' => '']]);
    eq($r['portfolio']['prices'], ['retratos-pessoal' => 120]);
    eq(services_price($r['portfolio'], 'restaurantes-menu'), null);
}

function test_prices_rejects_bad_input() {
    eq(store_apply('prices', ['prices' => ['nao-existe' => '10']])['status'], 422);
    eq(store_apply('prices', ['prices' => ['restaurantes-menu' => '12.5']])['status'], 422);
    eq(store_apply('prices', ['prices' => ['restaurantes-menu' => '-3']])['status'], 422);
    eq(store_apply('prices', ['prices' => ['restaurantes-menu' => 'abc']])['status'], 422);
}

function test_services_have_unique_package_ids_and_paths() {
    $ids = services_package_ids();
    eq(count($ids), count(array_unique($ids)));
    $paths = array_column(SITE_SERVICES, 'path');
    eq(count($paths), count(array_unique($paths)));
    foreach (SITE_SERVICES as $s) ok(mb_strlen($s['description']) <= 200, $s['name'] . ': meta description short enough');
}
