<?php
require_once __DIR__ . '/../admin/lib/panel.php';

/** Fills an SQLite data folder the way the live site did before MySQL; returns the row counts. */
function db_test_fill_sqlite(string $dir): array {
    $dsn = getenv('PAINEL_DB_DSN');
    $back = getenv('PAINEL_DATA');
    putenv('PAINEL_DB_DSN');
    putenv("PAINEL_DATA=$dir");
    store_reset_cache();
    db_reset();
    $lead = leads_add(['name' => 'Rita Sousa', 'email' => 'rita@example.pt', 'service' => 'restaurantes', 'business' => 'Tasca da Rita', 'message' => 'Fotos do menu novo.'], time() - 86400);
    leads_note($lead['id'], 'Ligou a confirmar a data.', 'julia');
    leads_update($lead['id'], ['status' => 'proposta', 'quote' => 450], 'julia');
    $client = clients_from_lead($lead['id'], 'julia');
    [, $proposal] = proposals_save(['leadId' => $lead['id'], 'clientId' => $client, 'clientName' => 'Tasca da Rita', 'clientEmail' => 'rita@example.pt',
        'title' => 'Carta de inverno', 'items' => [['name' => 'Sessão', 'description' => '', 'qty' => 1, 'price' => 450]]], 'julia');
    [, $gallery] = galleries_save(['title' => 'Tasca da Rita — menu', 'clientName' => 'Rita Sousa', 'clientId' => $client], 'julia');
    stats_record('/', null, 'google', time(), 'mobile');
    stats_record('/pedir-orcamento', 'pedido', null, time());
    settings_set('notify', ['email' => 'avisos@example.pt', 'daily' => true]);
    $counts = [];
    foreach (['leads', 'lead_events', 'clients', 'proposals', 'galleries', 'hits', 'activity', 'settings'] as $t) $counts[$t] = (int)db_val("SELECT COUNT(*) FROM $t");
    db_reset();
    putenv("PAINEL_DATA=$back");
    if ($dsn) putenv("PAINEL_DB_DSN=$dsn");
    store_reset_cache();
    db_reset();
    return [$counts, $lead, $proposal, $gallery];
}

function test_sqlite_rows_move_across_with_their_ids() {
    $old = sys_get_temp_dir() . '/painel-test-old-' . bin2hex(random_bytes(4));
    mkdir($old);
    [$counts, $lead, $proposal, $gallery] = db_test_fill_sqlite($old);
    db_import_sqlite(db(), "$old/painel.sqlite");
    foreach ($counts as $t => $n) eq((int)db_val("SELECT COUNT(*) FROM $t"), $n, "rows in $t");
    $l = db_one('SELECT * FROM leads WHERE id = ?', [$lead['id']]);
    eq($l['status'], 'proposta');
    eq((int)$l['quote'], 450);
    $p = db_one('SELECT * FROM proposals WHERE id = ?', [$proposal['id']]);
    eq($p['token'], $proposal['token'], 'the client link keeps working');
    eq((int)db_val('SELECT id FROM galleries WHERE token = ?', [$gallery['token']]), (int)$gallery['id']);
    eq(settings_get('notify')['email'], 'avisos@example.pt');
    ok(!is_file("$old/painel.sqlite") && is_file("$old/painel.sqlite.migrado"), 'old file set aside, not deleted');

    // New rows continue after the copied ids.
    [, $next] = proposals_save(['clientName' => 'Outro', 'title' => 'Nova'], 'julia');
    ok((int)$next['id'] > (int)$proposal['id'], 'new ids follow the copied ones');

    // A second copy of the same file changes nothing.
    copy("$old/painel.sqlite.migrado", "$old/again.sqlite");
    db_import_sqlite(db(), "$old/again.sqlite");
    eq((int)db_val('SELECT COUNT(*) FROM leads'), $counts['leads']);
    eq((int)db_val('SELECT COUNT(*) FROM lead_events'), $counts['lead_events']);
}

function test_mysql_copies_the_old_file_on_its_first_connection() {
    if (!getenv('PAINEL_DB_DSN')) return; // the automatic copy only happens on MySQL
    $old = sys_get_temp_dir() . '/painel-test-old-' . bin2hex(random_bytes(4));
    mkdir($old);
    [$counts, $lead] = db_test_fill_sqlite($old);
    // As on the live site: painel.sqlite is in the data folder when the MySQL settings arrive.
    foreach (glob("$old/painel.sqlite*") ?: [] as $f) rename($f, store_dir() . '/' . basename($f));
    foreach ($counts as $t => $n) eq((int)db_val("SELECT COUNT(*) FROM $t"), $n, "rows in $t");
    eq(db_one('SELECT name FROM leads WHERE id = ?', [$lead['id']])['name'], 'Rita Sousa');
    ok(!is_file(store_dir() . '/painel.sqlite') && is_file(store_dir() . '/painel.sqlite.migrado'), 'old file set aside');
    // Later connections do not copy again.
    db_reset();
    eq((int)db_val('SELECT COUNT(*) FROM leads'), $counts['leads']);
}

function test_connect_mysql_checks_before_saving() {
    $err = db_connect_mysql('nada', 'ninguem', 'errada', '127.0.0.1', 1);
    ok($err !== null && str_contains($err, 'as definições não mudaram'), (string)$err);
    ok(!is_file(store_dir() . '/db.json'), 'nothing saved');
    $dsn = getenv('PAINEL_DB_DSN');
    if (!$dsn || !str_starts_with($dsn, 'mysql:')) return;
    // With the test MariaDB: the right details are saved, readable by the owner only, and used.
    preg_match('/host=([^;]+)/', $dsn, $h);
    preg_match('/port=(\d+)/', $dsn, $p);
    preg_match('/dbname=([^;]+)/', $dsn, $n);
    eq(db_connect_mysql($n[1], (string)getenv('PAINEL_DB_USER'), (string)getenv('PAINEL_DB_PASS'), $h[1], (int)($p[1] ?? 3306)), null);
    $file = store_dir() . '/db.json';
    eq(json_decode(file_get_contents($file), true)['name'], $n[1]);
    eq(fileperms($file) & 0777, 0600);
    putenv('PAINEL_DB_DSN');
    db_reset();
    try {
        eq(db_driver(), 'mysql', 'the saved settings are used');
    } finally {
        putenv("PAINEL_DB_DSN=$dsn");
        db_reset();
    }
}

function test_sqlite_as_the_database_is_left_alone() {
    if (getenv('PAINEL_DB_DSN')) return; // only meaningful without MySQL
    leads_add(['name' => 'Ana', 'email' => 'ana@example.pt', 'service' => 'casais', 'message' => 'Olá']);
    db_import_sqlite(db());
    ok(is_file(store_dir() . '/painel.sqlite'), 'the working file stays');
    eq((int)db_val('SELECT COUNT(*) FROM leads'), 1);
}
