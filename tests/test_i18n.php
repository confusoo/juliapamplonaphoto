<?php
// The English version of the site (/en/).
require_once __DIR__ . '/../admin/lib/services.php';

function test_every_home_translation_still_matches_the_template() {
    $html = (string)file_get_contents(__DIR__ . '/../index.html');
    foreach (array_keys(SITE_HOME_EN) as $pt) ok(str_contains($html, $pt), "index.html no longer contains: $pt");
}

function test_english_home_page() {
    site_lang('en');
    try { $html = site_home_html(); } finally { site_lang('pt'); }
    ok(str_contains($html, '<html lang="en"'), 'lang=en');
    ok(str_contains($html, 'href="https://juliapamplonaphoto.com/en/"'), 'canonical /en/');
    ok(str_contains($html, 'hreflang="pt-PT"') && str_contains($html, 'hreflang="x-default"'), 'hreflang');
    ok(str_contains($html, 'Photographer in Lisbon'), 'English title and words');
    ok(str_contains($html, 'src="/script.js'), 'scripts load from the root under /en/');
    foreach (['Pedir orçamento', 'Vamos conversar', 'Gosto de gente', 'Contas-me a ideia', 'href="/sobre"', 'href="/pedir-orcamento"'] as $pt) ok(!str_contains($html, $pt), "Portuguese left: $pt");
    ok(str_contains($html, 'Couples · Margem Sul'), 'captions translated word by word');
    $ld = json_decode(preg_replace('#^.*<script type="application/ld\+json">(.*?)</script>.*$#s', '$1', $html), true);
    eq($ld['@graph'][3]['inLanguage'], 'en');
    eq($ld['@graph'][0]['knowsLanguage'], ['pt', 'en']);
}

function test_portuguese_home_links_to_english() {
    $html = site_home_html();
    ok(str_contains($html, '<html lang="pt-PT"'));
    ok(str_contains($html, 'hreflang="en" href="https://juliapamplonaphoto.com/en/"'), 'hreflang to English');
    ok(str_contains($html, 'class="lang-switch" href="/en/"'), 'EN switch');
    ok(str_contains($html, 'Gosto de gente'), 'still Portuguese');
}

function test_english_services_keep_ids_and_prices() {
    $portfolio = site_portfolio();
    $portfolio['serviceCopy']['restaurantes'] = ['lead' => 'Texto editado no Painel', 'estimator' => ['base' => 100, 'perDish' => 20]];
    site_lang('en');
    try {
        foreach (array_keys(SITE_SERVICES) as $slug) {
            $en = services_get($slug, $portfolio);
            eq(array_column($en['packages'], 'id'), array_column(SITE_SERVICES[$slug]['packages'], 'id'), "$slug package ids");
            ok(str_starts_with($en['path'], '/en/'), "$slug path");
            eq(services_path($slug), $en['path']);
            ok($en['faq'] && $en['includes'], "$slug texts");
        }
        $r = services_get('restaurantes', $portfolio);
        ok(!str_contains($r['lead'], 'Painel'), 'Portuguese edits stay on the Portuguese page');
        eq($r['estimator']['perDish'], 20, 'calculator prices are shared');
    } finally { site_lang('pt'); }
    eq(services_get('restaurantes', $portfolio)['lead'], 'Texto editado no Painel');
}

function test_alternates_and_paths() {
    eq(site_alternates('/sobre'), ['pt' => '/sobre', 'en' => '/en/about']);
    eq(site_alternates('/en/quote'), ['pt' => '/pedir-orcamento', 'en' => '/en/quote']);
    eq(site_alternates('/historias'), null);
    eq(site_note_en('Casamento · Lisboa'), 'Wedding · Lisbon');
    eq(site_photo_text(['note' => 'Retrato · Exterior', 'noteEn' => 'Portrait, by the sea'], 'note'), 'Retrato · Exterior', 'Portuguese page');
    site_lang('en');
    try {
        eq(site_photo_text(['note' => 'Retrato · Exterior', 'noteEn' => 'Portrait, by the sea'], 'note'), 'Portrait, by the sea');
        eq(site_photo_text(['title' => 'Presença'], 'title'), 'Presença', 'no English title: the Portuguese one');
        eq(site_path('/contacto'), '/en/contact');
    } finally { site_lang('pt'); }
}

function test_photo_english_fields_are_saved() {
    $r = store_apply('update', ['id' => 'onde-a-luz', 'fields' => ['titleEn' => 'Where the light finds us', 'altEn' => "Couple\nat sunset", 'nope' => 'x']]);
    eq($r['status'], 200);
    $p = array_values(array_filter(store_read()['projects'], fn($x) => $x['id'] === 'onde-a-luz'))[0];
    eq($p['titleEn'], 'Where the light finds us');
    eq($p['altEn'], 'Couple at sunset', 'cleaned like the Portuguese texts');
    ok(!isset($p['nope']));
}
