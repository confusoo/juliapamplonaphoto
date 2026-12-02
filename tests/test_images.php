<?php
require_once __DIR__ . '/../admin/lib/upload.php';

function fixture(int $w, int $h, string $format = 'jpeg', array $exif = []): string {
    $path = sys_get_temp_dir() . '/fx-' . bin2hex(random_bytes(4)) . '.' . ($format === 'jpeg' ? 'jpg' : $format);
    $im = new Imagick();
    $im->newPseudoImage($w, $h, 'gradient:#c87a5a-#3c78a0');
    $im->setImageFormat($format);
    if ($format === 'jpeg') $im->setImageCompressionQuality(95);
    $im->writeImage($path);
    $im->clear();
    if ($exif) {
        $args = '';
        foreach ($exif as $k => $v) $args .= ' ' . escapeshellarg("-$k=$v");
        exec('exiftool -q -overwrite_original -n' . $args . ' ' . escapeshellarg($path));
    }
    return $path;
}
function as_upload(string $path): array {
    return ['tmp_name' => $path, 'error' => UPLOAD_ERR_OK, 'size' => filesize($path), 'name' => basename($path)];
}
function photo_file(string $url): string {
    return store_dir() . '/photos/' . substr($url, strlen('photo.php?f='));
}
function dims(string $file): array { $s = getimagesize($file); return [$s[0], $s[1]]; }
function has_exiftool(): bool { return trim((string)shell_exec('command -v exiftool')) !== ''; }

function test_two_sizes_q90() {
    $r = upload_save(as_upload(fixture(6000, 4000)));
    ok(preg_match('/^photo\.php\?f=[a-f0-9]{32}-1600\.jpg$/', $r['image']) === 1, 'image name');
    ok(preg_match('/^photo\.php\?f=[a-f0-9]{32}-3200\.jpg$/', $r['imageLarge']) === 1, 'large name');
    eq(dims(photo_file($r['image'])), [1600, 1067]);
    eq(dims(photo_file($r['imageLarge'])), [3200, 2133]);
    $im = new Imagick(photo_file($r['imageLarge']));
    eq($im->getImageCompressionQuality(), 90);
    eq($im->getImageProperty('jpeg:sampling-factor'), '1x1,1x1,1x1', '4:4:4 chroma');
    eq($r['layout'], '');
    eq([$r['width'], $r['height']], [6000, 4000]);
}

function test_never_upscale() {
    $r = upload_save(as_upload(fixture(1000, 1500)));
    eq(dims(photo_file($r['image'])), [1000, 1500]);
    eq(dims(photo_file($r['imageLarge'])), [1000, 1500]);
    eq($r['layout'], 'tall');
}

function test_orientation_applied() {
    if (!has_exiftool()) { echo "    (skipped: exiftool)\n"; return; }
    $r = upload_save(as_upload(fixture(4800, 3200, 'jpeg', ['Orientation' => 6])));
    eq(dims(photo_file($r['imageLarge'])), [2133, 3200], 'rotated upright');
    $out = new Imagick(photo_file($r['imageLarge']));
    ok(in_array($out->getImageOrientation(), [0, 1], true), 'no leftover rotation flag');
    eq($r['layout'], 'tall');
}

function test_gps_stripped_icc_kept() {
    if (!has_exiftool()) { echo "    (skipped: exiftool)\n"; return; }
    $src = fixture(4000, 3000, 'jpeg', ['GPSLatitude' => 38.6567, 'GPSLatitudeRef' => 'N', 'GPSLongitude' => 9.2333, 'GPSLongitudeRef' => 'W', 'SerialNumber' => 'CAM12345']);
    $im = new Imagick($src);
    $icc = @file_get_contents('/usr/share/texlive/texmf-dist/tex/generic/colorprofiles/sRGB.icc');
    if (!$icc) { echo "    (skipped: no sRGB.icc)\n"; return; }
    $im->profileImage('icc', $icc);
    $im->writeImage($src);
    $r = upload_save(as_upload($src));
    foreach ([$r['image'], $r['imageLarge']] as $url) {
        $meta = shell_exec('exiftool -s -GPSLatitude -SerialNumber -ProfileDescription ' . escapeshellarg(photo_file($url)));
        ok(strpos($meta, 'GPSLatitude') === false, 'no GPS in public file');
        ok(strpos($meta, 'SerialNumber') === false, 'no serial in public file');
        ok(strpos($meta, 'ProfileDescription') !== false, 'ICC profile kept');
    }
    $orig = store_dir() . '/originals/' . $r['original'];
    ok(strpos((string)shell_exec('exiftool -s -GPSLatitude ' . escapeshellarg($orig)), 'GPSLatitude') !== false, 'original untouched');
}

function test_large_image_processed() {
    $r = upload_save(as_upload(fixture(8000, 6000)));
    eq(dims(photo_file($r['imageLarge'])), [3200, 2400]);
}

function test_rejects_text_file() {
    $p = tempnam(sys_get_temp_dir(), 'tx');
    file_put_contents($p, "<?php echo 1;");
    $code = 0;
    try { upload_save(as_upload($p)); } catch (UploadError $e) { $code = $e->getCode(); }
    eq($code, 422);
}

function test_original_kept_private() {
    $src = fixture(2000, 1000);
    $bytes = file_get_contents($src);
    $r = upload_save(as_upload($src));
    ok(preg_match('/^[a-f0-9]{32}\.jpg$/', $r['original']) === 1, 'original name');
    eq(file_get_contents(store_dir() . '/originals/' . $r['original']), $bytes, 'byte-identical original');
    eq($r['layout'], 'wide');
}

function test_png_and_heic_accepted() {
    $r = upload_save(as_upload(fixture(2400, 1600, 'png')));
    ok(is_file(photo_file($r['imageLarge'])), 'png processed');
    if (!in_array('HEIC', Imagick::queryFormats('HEIC'), true)) { echo "    (skipped: no HEIC)\n"; return; }
    try { $heic = fixture(2400, 1600, 'heic'); (new Imagick($heic))->getImageWidth(); }
    catch (Throwable $e) { echo "    (skipped: this ImageMagick cannot read HEIC)\n"; return; }
    $r = upload_save(as_upload($heic));
    ok(is_file(photo_file($r['imageLarge'])), 'heic processed');
}

function test_photo_whitelist_accepts_sizes() {
    if (!defined('PAINEL_NO_RUN')) define('PAINEL_NO_RUN', true);
    require_once __DIR__ . '/../photo.php';
    $h = str_repeat('ab', 16);
    foreach (["$h-1600.jpg", "$h-3200.jpg", "$h.jpg"] as $n) file_put_contents(store_dir() . "/photos/$n", 'x');
    ok(photo_path("$h-1600.jpg") !== null, '1600');
    ok(photo_path("$h-3200.jpg") !== null, '3200');
    ok(photo_path("$h.jpg") !== null, 'legacy');
    eq(photo_path("$h-999.jpg"), null);
    file_put_contents(store_dir() . "/originals/$h.jpg", 'x');
    eq(photo_path("../originals/$h.jpg"), null, 'originals never served');
}
