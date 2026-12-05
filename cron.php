<?php
// Daily job, run by Hostinger's cron (hPanel → Avançado → Cron Jobs):
//   /usr/bin/php /home/<user>/domains/juliapamplonaphoto.com/public_html/cron.php
// Imports requests saved during database hiccups, deletes what the privacy policy says must go,
// makes a compressed backup of the data (the newest 14 are kept) and emails Júlia the summary.
// Command line only: on the web this file answers 404.
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}
require_once __DIR__ . '/admin/lib/panel.php';

foreach (panel_daily() as $line) echo $line, "\n";
