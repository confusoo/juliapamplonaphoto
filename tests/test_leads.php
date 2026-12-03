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

function story_args(array $extra = []): array {
    return $extra + ['title' => 'Rita & João — Fonte da Telha', 'service' => 'casais', 'place' => 'Fonte da Telha', 'intro' => "Uma tarde.\n\nDepois o mar.", 'photos' => ['onde-a-luz', 'perto-sem-pressa', 'nao-existe', 'onde-a-luz'], 'published' => true];
}

function test_story_save_slugifies_and_cleans_photos() {
    $r = store_apply('story_save', story_args());
    eq($r['status'], 200);
    $st = $r['portfolio']['stories'][0];
    eq($st['slug'], 'rita-joao-fonte-da-telha');
    eq($st['photos'], ['onde-a-luz', 'perto-sem-pressa'], 'unknown and repeated photos dropped');
    ok(str_contains($st['intro'], "\n\n"), 'paragraphs kept');
}

function test_story_validation() {
    eq(store_apply('story_save', story_args(['title' => '']))['status'], 422);
    eq(store_apply('story_save', story_args(['service' => 'nada']))['status'], 422);
    eq(store_apply('story_save', story_args(['photos' => ['nao-existe']]))['status'], 422);
    eq(store_apply('story_save', story_args(['slug' => 'Mau Slug!']))['status'], 422);
    store_apply('story_save', story_args());
    eq(store_apply('story_save', story_args(['title' => 'Outra', 'slug' => 'rita-joao-fonte-da-telha']))['status'], 409, 'slug taken');
}

function test_story_edit_rename_and_delete() {
    store_apply('story_save', story_args());
    $r = store_apply('story_save', story_args(['slug' => 'rita-e-joao', 'previous' => 'rita-joao-fonte-da-telha']));
    eq(array_column($r['portfolio']['stories'], 'slug'), ['rita-e-joao']);
    eq(store_apply('story_delete', ['slug' => 'rita-e-joao'])['status'], 200);
    ok(!isset(store_read()['stories']), 'empty list removed');
}

function test_story_drafts_and_hidden_photos_not_public() {
    store_apply('story_save', story_args(['published' => false]));
    eq(store_published_stories(store_read()), []);
    store_apply('story_save', story_args(['title' => 'Publicada', 'photos' => ['onde-a-luz', 'perto-sem-pressa']]));
    store_apply('toggle', ['id' => 'onde-a-luz']);
    $pub = store_published_stories(store_read());
    eq(count($pub), 1);
    eq(array_column($pub[0]['resolved'], 'id'), ['perto-sem-pressa'], 'hidden photo skipped');
    if (!defined('PAINEL_NO_RUN')) define('PAINEL_NO_RUN', true);
    require_once __DIR__ . '/../content.php';
    $public = json_decode(content_json(), true);
    eq(array_column($public['stories'], 'slug'), ['publicada'], 'drafts not in content.php');
}

function test_leads_quote_and_reference() {
    [$lead] = leads_validate(good_form(['historia' => 'rita-e-joao', 'origem' => '/historias/rita-e-joao']), lead_services());
    eq($lead['story'], 'rita-e-joao');
    $a = leads_add($lead);
    ok(leads_set_quote($a['id'], '450'));
    eq(leads_list()[0]['quote'], 450);
    ok(!leads_set_quote($a['id'], '4,5'), 'not a whole number');
    ok(leads_set_quote($a['id'], ''));
    ok(!isset(leads_list()[0]['quote']), 'cleared');
    ok(preg_match('/^JP-[A-Z0-9]{5}$/', leads_reference($a['id'])) === 1);
}

function test_stats_counts_and_sources() {
    require_once __DIR__ . '/../admin/lib/stats.php';
    eq(stats_source(['ref' => 'Instagram-Bio'], '', 'juliapamplonaphoto.com'), 'tag:instagram-bio');
    eq(stats_source([], 'https://l.instagram.com/?u=x', 'juliapamplonaphoto.com'), 'instagram');
    eq(stats_source([], 'https://www.google.pt/', 'juliapamplonaphoto.com'), 'google');
    eq(stats_source([], '', 'juliapamplonaphoto.com'), 'direto');
    $now = 2000000000;
    stats_record('/', null, 'instagram', $now);
    stats_record('/fotografia-restaurantes', null, null, $now);
    stats_record('/pedir-orcamento', 'pedido', null, $now);
    stats_record('/', null, 'google', $now - 40 * 86400);
    $sum = stats_summary(30, $now);
    eq($sum['views'], 2);
    eq($sum['sources'], ['instagram' => 1]);
    eq($sum['events'], ['pedido' => 1]);
}

function test_story_more_photos_and_story_only_uploads() {
    store_apply('story_save', story_args(['title' => 'Mais', 'photos' => ['onde-a-luz']]));
    $r = store_apply('add', sample_story_card('foto-extra-1') + ['gallery' => '0', 'story' => 'mais']);
    eq($r['status'], 200);
    $p = $r['portfolio'];
    eq(end($p['projects'])['id'], 'foto-extra-1', 'story-only photos go to the end');
    eq(end($p['projects'])['gallery'], false);
    eq($p['stories'][0]['more'], ['foto-extra-1'], 'attached to the story');
    // not in the gallery data used by the home page, MCP and service pages
    ok(!in_array('foto-extra-1', array_column(site_photos($p), 'title'), true) && count(site_photos($p)) === 13, 'kept out of site_photos');
    // a later save without it (editor opened before the upload) keeps it
    $r = store_apply('story_save', story_args(['title' => 'Mais', 'slug' => 'mais', 'previous' => 'mais', 'photos' => ['onde-a-luz'], 'more' => []]));
    eq($r['portfolio']['stories'][0]['more'], ['foto-extra-1']);
    $pub = store_published_stories($r['portfolio']);
    eq(array_column($pub[0]['resolvedMore'], 'id'), ['foto-extra-1']);
    // deleting the story removes its own photos, not portfolio ones
    store_apply('story_delete', ['slug' => 'mais']);
    $ids = array_column(store_read()['projects'], 'id');
    ok(!in_array('foto-extra-1', $ids, true) && in_array('onde-a-luz', $ids, true));
}

function test_story_more_validation() {
    $r = store_apply('story_save', story_args(['photos' => ['onde-a-luz'], 'more' => ['onde-a-luz', 'presenca', 'presenca', 'nao-existe']]));
    eq($r['portfolio']['stories'][0]['more'], ['presenca'], 'no repeats, nothing from the main sequence, only real photos');
}

function sample_story_card(string $id): array {
    require_once __DIR__ . '/../admin/lib/site.php';
    return ['id' => $id, 'title' => 'Extra', 'alt' => 'x', 'category' => 'casais', 'image' => 'photo.php?f=' . str_repeat('b', 32) . '.jpg'];
}

function test_mark_shape_and_color() {
    require_once __DIR__ . '/../admin/lib/site.php';
    eq(store_apply('mark', ['shape' => 'emoji'])['status'], 422);
    eq(store_apply('mark', ['color' => 'red'])['status'], 422);
    $r = store_apply('mark', ['shape' => 'flor', 'color' => '#F18760']);
    eq($r['portfolio']['mark'], ['shape' => 'flor', 'color' => '#f18760']);
    eq(site_mark_attrs($r['portfolio']), ['data-mark' => 'flor', 'style' => '--mark-color:#f18760']);
    $r = store_apply('mark', ['shape' => 'asterisco', 'color' => '']);
    ok(!isset($r['portfolio']['mark']), 'back to the default clears it');
    eq(site_mark_attrs($r['portfolio']), []);
}

function test_mark_typed_in_text_becomes_symbol() {
    require_once __DIR__ . '/../admin/lib/site.php';
    $doc = new DOMDocument();
    $doc->loadHTML('<?xml encoding="utf-8"?><p id="x">old</p>');
    $node = $doc->getElementById('x');
    site_write_text($doc, $node, "LUZ ✳ AMOR ✳️ FIM");
    $html = $doc->saveHTML($node);
    eq(substr_count($html, '<i class="jp-mark" aria-hidden="true"></i>'), 2);
    ok(!str_contains($html, '✳'), 'no emoji character left');
}
