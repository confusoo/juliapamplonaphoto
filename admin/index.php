<?php
// Painel — phone-first dashboard for juliapamplonaphoto.com
require_once __DIR__ . '/lib/auth.php';
require_once __DIR__ . '/lib/upload.php';

header('Cache-Control: no-store, private');
header('X-LiteSpeed-Cache-Control: no-cache');
header('X-Frame-Options: DENY');
header('Referrer-Policy: same-origin');
header("Content-Security-Policy: default-src 'self'; img-src 'self' blob: data:; style-src 'self' https://fonts.googleapis.com; font-src https://fonts.gstatic.com; connect-src 'self'; frame-ancestors 'none'; base-uri 'none'; form-action 'self'");

$boot = ['user' => null];
try {
    $user = auth_current_user();
    if ($user) {
        $other = array_values(array_diff(array_keys(AUTH_USERS), [$user]))[0] ?? $user;
        $boot = [
            'user' => $user,
            'name' => AUTH_USERS[$user],
            'other' => ['user' => $other, 'name' => AUTH_USERS[$other]],
            'csrf' => auth_csrf_token(),
            'portfolio' => store_read(),
            'maxUploadMb' => (int)(UPLOAD_MAX_BYTES / 1048576),
        ];
    }
} catch (Throwable $e) {
    error_log('Painel: ' . $e->getMessage());
    $boot['error'] = 'O painel não conseguiu arrancar. Tenta de novo daqui a pouco.';
}
$bootJson = json_encode($boot, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP);
$v = substr(md5((string)@filemtime(__DIR__ . '/app.js') . (string)@filemtime(__DIR__ . '/app.css') . (string)@filemtime(__DIR__ . '/../page-copy.js')), 0, 8);
?><!doctype html>
<html lang="pt-PT">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
  <meta name="theme-color" content="#17211e">
  <meta name="robots" content="noindex, nofollow">
  <meta name="apple-mobile-web-app-capable" content="yes">
  <meta name="apple-mobile-web-app-title" content="Painel j/p">
  <title>Painel — Júlia Pamplona</title>
  <link rel="icon" type="image/svg+xml" href="/assets/favicon.svg">
  <link rel="apple-touch-icon" href="/assets/favicon.svg">
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;600;700&family=Playfair+Display:ital,wght@0,500;1,500&display=swap" rel="stylesheet">
  <link rel="stylesheet" href="/admin/app.css?v=<?= $v ?>">
  <link rel="stylesheet" href="/marks.css?v=<?= $v ?>">
  <script type="application/json" id="boot"><?= $bootJson ?></script>
  <script defer src="/page-copy.js?v=<?= $v ?>"></script>
  <script defer src="/admin/app.js?v=<?= $v ?>"></script>
</head>
<body>
  <div id="app" aria-live="polite"></div>
  <noscript><p class="noscript">O painel precisa de JavaScript ligado.</p></noscript>
</body>
</html>
