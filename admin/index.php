<?php
// Painel — the studio's dashboard for juliapamplonaphoto.com.
// One HTML shell; the app is plain ES modules in admin/js, served under a versioned
// path (/admin/js/v<hash>/…) so a new deploy never mixes old and new modules.
require_once __DIR__ . '/lib/auth.php';
require_once __DIR__ . '/lib/upload.php';
require_once __DIR__ . '/lib/panel.php';

header('Cache-Control: no-store, private');
header('X-LiteSpeed-Cache-Control: no-cache');
header('X-Frame-Options: DENY');
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: same-origin');
header('Permissions-Policy: camera=(), microphone=(), geolocation=(), payment=()');
header("Content-Security-Policy: default-src 'self'; script-src 'self'; img-src 'self' blob: data:; style-src 'self' https://fonts.googleapis.com; font-src https://fonts.gstatic.com; connect-src 'self'; worker-src 'self'; manifest-src 'self'; frame-src 'self'; frame-ancestors 'none'; base-uri 'none'; form-action 'self'; object-src 'none'");

/** A short hash of everything the browser loads, so each deploy gets fresh URLs. */
function painel_version(): string {
    $files = [__DIR__ . '/app.css', __DIR__ . '/../page-copy.js', __DIR__ . '/../marks.css'];
    $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator(__DIR__ . '/js', FilesystemIterator::SKIP_DOTS));
    foreach ($it as $f) if ($f->isFile() && $f->getExtension() === 'js') $files[] = $f->getPathname();
    sort($files);
    $sig = '';
    foreach ($files as $f) $sig .= $f . ':' . (string)@filemtime($f) . ':' . (string)@filesize($f) . ';';
    return substr(md5($sig), 0, 8);
}

/** The photo on the front page of the site, at web size, for the sign-in screen. */
function painel_hero(array $portfolio): string {
    $hero = (string)($portfolio['heroImage'] ?? '');
    if ($hero === '' || preg_match('#^[a-z]+:#i', $hero)) return '';
    return str_replace('-3200.jpg', '-1600.jpg', $hero);
}

$boot = ['user' => null];
try {
    $portfolio = store_read();
    $boot['hero'] = painel_hero($portfolio);
    $user = auth_current_user();
    if ($user) {
        $other = array_values(array_diff(array_keys(AUTH_USERS), [$user]))[0] ?? $user;
        $boot = [
            'user' => $user,
            'name' => AUTH_USERS[$user],
            'other' => ['user' => $other, 'name' => AUTH_USERS[$other]],
            'csrf' => auth_csrf_token(),
            'portfolio' => $portfolio,
            'meta' => panel_meta($portfolio),
            'imaging' => images_engine(),
            'maxUploadMb' => (int)(UPLOAD_MAX_BYTES / 1048576),
        ];
    } else {
        $boot['meta'] = ['users' => AUTH_USERS];
    }
} catch (Throwable $e) {
    error_log('Painel: ' . $e->getMessage());
    $boot = ['user' => null, 'error' => 'O painel não conseguiu arrancar. Tenta de novo daqui a pouco.'];
}
$bootJson = json_encode($boot, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT);
$v = painel_version();
$theme = in_array($_COOKIE['painel_tema'] ?? '', ['light', 'dark'], true) ? $_COOKIE['painel_tema'] : '';
$themeColor = $theme === 'dark' ? '#131c19' : '#f0f3eb';
?><!doctype html>
<html lang="pt-PT"<?= $theme ? ' data-theme="' . $theme . '"' : '' ?>>
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
  <meta name="theme-color" content="<?= $themeColor ?>">
  <meta name="color-scheme" content="light dark">
  <meta name="robots" content="noindex, nofollow">
  <meta name="apple-mobile-web-app-capable" content="yes">
  <meta name="mobile-web-app-capable" content="yes">
  <meta name="apple-mobile-web-app-status-bar-style" content="default">
  <meta name="apple-mobile-web-app-title" content="Painel j/p">
  <meta name="format-detection" content="telephone=no">
  <title>Painel — Júlia Pamplona</title>
  <link rel="icon" type="image/svg+xml" href="/assets/favicon.svg">
  <link rel="apple-touch-icon" href="/admin/icons/apple-touch-icon.png">
  <link rel="manifest" href="/admin/manifest.webmanifest">
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=DM+Sans:opsz,wght@9..40,400;9..40,500;9..40,600;9..40,700&family=Playfair+Display:ital,wght@0,500;1,500&display=swap">
  <link rel="stylesheet" href="/admin/app.css?v=<?= $v ?>">
  <link rel="stylesheet" href="/marks.css?v=<?= $v ?>">
  <link rel="modulepreload" href="/admin/js/v<?= $v ?>/core.js">
  <script type="application/json" id="boot"><?= $bootJson ?></script>
  <script defer src="/page-copy.js?v=<?= $v ?>"></script>
  <script type="module" src="/admin/js/v<?= $v ?>/main.js"></script>
</head>
<body>
  <div id="app"></div>
  <noscript><p class="noscript">O Painel precisa de JavaScript ligado.</p></noscript>
</body>
</html>
