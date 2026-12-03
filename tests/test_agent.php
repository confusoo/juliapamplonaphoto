<?php
if (!defined('PAINEL_NO_RUN')) define('PAINEL_NO_RUN', true);
require_once __DIR__ . '/../admin/lib/site.php';
require_once __DIR__ . '/../mcp.php';

function test_css_to_xpath_covers_page_copy_selectors() {
    $doc = site_dom();
    $xp = new DOMXPath($doc);
    $js = file_get_contents(__DIR__ . '/../page-copy.js');
    preg_match_all("/\\['([^']+)', '[^']+'(?:, 'href')?\\]/", $js, $m);
    $selectors = $m[1];
    ok(count($selectors) > 40, 'read the field list from page-copy.js');
    $selectors[] = '.step:nth-child(2) h3';   // built in a loop in page-copy.js
    $selectors[] = '.service-card:nth-child(2) h3';
    foreach ($selectors as $sel) {
        $q = site_css_to_xpath($sel);
        ok($q !== null, "converts $sel");
        ok($xp->query($q)->length > 0, "finds $sel in index.html");
    }
    eq($xp->query(site_css_to_xpath('.marquee-track span'))->length, 2, 'both marquee copies');
    eq(site_text($xp->query(site_css_to_xpath('.about-copy p:nth-of-type(2)'))->item(0)) !== '', true);
    eq(site_css_to_xpath('div:has(p)'), null, 'unsupported selectors are skipped');
}

function test_painel_texts_reach_markdown_and_pages() {
    store_apply('copy', ['key' => '#hero-title', 'text' => "Luz que fica\n*para sempre*"]);
    store_apply('copy', ['key' => '.contact-button', 'text' => 'Escreve-me']);
    store_apply('copy', ['key' => 'a[href*="instagram.com"]', 'href' => 'https://www.instagram.com/outra.conta/']);
    $md = site_markdown();
    ok(str_contains($md, '## Luz que fica *para sempre*'), 'hero title from the Painel');
    ok(str_contains($md, '[Escreve-me](https://www.instagram.com/outra.conta/)'), 'button text kept, link replaced');
    ok(!str_contains($md, 'O que se sente'), 'default title replaced');
    eq(site_info()['contact']['instagram'], 'https://www.instagram.com/outra.conta/');
}

function test_markdown_lists_visible_photos_only() {
    store_apply('toggle', ['id' => 'presenca']);
    $md = site_markdown();
    ok(str_contains($md, '**Onde a luz nos encontra**'), 'gallery listed');
    ok(!str_contains($md, '**Presença**'), 'hidden photo left out');
    ok(str_contains($md, 'https://juliapamplonaphoto.com/assets/casal-praia.jpg'), 'absolute image URLs');
    eq(count(site_photos(null, 'retratos')), 3);
}

function test_mcp_initialize_list_and_call() {
    $init = mcp_handle(['jsonrpc' => '2.0', 'id' => 1, 'method' => 'initialize', 'params' => ['protocolVersion' => '2025-03-26']]);
    eq($init['result']['protocolVersion'], '2025-03-26');
    eq($init['result']['serverInfo']['name'], 'juliapamplonaphoto');
    eq(mcp_handle(['jsonrpc' => '2.0', 'method' => 'notifications/initialized']), null);
    $list = mcp_handle(['jsonrpc' => '2.0', 'id' => 2, 'method' => 'tools/list']);
    eq(array_column($list['result']['tools'], 'name'), ['get_photographer_info', 'list_portfolio', 'get_page']);
    $call = mcp_handle(['jsonrpc' => '2.0', 'id' => 3, 'method' => 'tools/call', 'params' => ['name' => 'list_portfolio', 'arguments' => ['category' => 'alimentos']]]);
    eq($call['result']['structuredContent']['count'], 1);
    eq($call['result']['structuredContent']['photos'][0]['title'], 'Feito para partilhar');
    $info = mcp_handle(['jsonrpc' => '2.0', 'id' => 4, 'method' => 'tools/call', 'params' => ['name' => 'get_photographer_info']]);
    ok(in_array('Retratos', $info['result']['structuredContent']['services'], true), 'services from categories');
    $page = mcp_handle(['jsonrpc' => '2.0', 'id' => 5, 'method' => 'tools/call', 'params' => ['name' => 'get_page', 'arguments' => ['section' => 'contact']]]);
    ok(str_contains($page['result']['content'][0]['text'], 'Vamos falar no Instagram'), 'contact section');
    eq(mcp_handle(['jsonrpc' => '2.0', 'id' => 6, 'method' => 'tools/call', 'params' => ['name' => 'delete_everything']])['error']['code'], -32602);
    eq(mcp_handle(['jsonrpc' => '2.0', 'id' => 7, 'method' => 'nope'])['error']['code'], -32601);
}
