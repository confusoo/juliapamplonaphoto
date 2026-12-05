<?php
// Daily job, run by Hostinger's cron (hPanel → Avançado → Cron Jobs):
//   /usr/bin/php /home/<user>/domains/juliapamplonaphoto.com/public_html/cron.php
// Imports requests saved during database hiccups, deletes what the privacy policy says must go,
// makes a compressed backup of the data (the newest 14 are kept) and emails Júlia the summary.
// The summary goes out at most once a day, so running the job again is harmless.
//   php cron.php --estado   only reports the database (MySQL or SQLite, row counts) and changes nothing.
// Command line only: on the web this file answers 404.
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}
require_once __DIR__ . '/admin/lib/panel.php';

if (in_array('--estado', $argv, true)) {
    echo 'base de dados: ', panel_db_line(), "\n";
    exit;
}
foreach (panel_daily() as $line) echo $line, "\n";
