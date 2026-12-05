<?php
// Daily job, run by Hostinger's cron (hPanel → Avançado → Cron Jobs):
//   /usr/bin/php /home/<user>/domains/juliapamplonaphoto.com/public_html/cron.php
// Imports requests saved during database hiccups, deletes what the privacy policy says must go,
// makes a compressed backup of the data (the newest 14 are kept) and emails Júlia the summary.
// The summary goes out at most once a day, so running the job again is harmless.
//   php cron.php --estado   only reports the database (MySQL or SQLite, row counts) and changes nothing.
//   php cron.php --mysql <base de dados> <utilizador> <palavra-passe> [servidor:porta]
//       connects the site to a MySQL database made in hPanel: tries the connection, saves the
//       settings in the private data folder and copies the existing data across. Run it once
//       (SSH, or a cron job deleted afterwards).
// Command line only: on the web this file answers 404.
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}
require_once __DIR__ . '/admin/lib/panel.php';

if (($argv[1] ?? '') === '--mysql') {
    [$name, $user, $pass] = [$argv[2] ?? '', $argv[3] ?? '', $argv[4] ?? ''];
    [$host, $port] = array_pad(explode(':', $argv[5] ?? '127.0.0.1', 2), 2, '3306');
    if ($name === '' || $user === '' || $pass === '') {
        echo "Uso: php cron.php --mysql <base de dados> <utilizador> <palavra-passe> [servidor:porta]\n";
        exit(2);
    }
    if ($err = db_connect_mysql($name, $user, $pass, $host, (int)$port)) {
        echo $err, "\n";
        exit(1);
    }
    echo 'ligado. base de dados: ', panel_db_line(), "\n";
    exit;
}
if (in_array('--estado', $argv, true)) {
    echo 'base de dados: ', panel_db_line(), "\n";
    exit;
}
foreach (panel_daily() as $line) echo $line, "\n";
