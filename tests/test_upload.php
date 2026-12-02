<?php
require_once __DIR__ . '/../admin/lib/upload.php';

function tmp_file(string $bytes): array {
    $path = tempnam(sys_get_temp_dir(), 'up');
    file_put_contents($path, $bytes);
    return ['tmp_name' => $path, 'error' => UPLOAD_ERR_OK, 'size' => strlen($bytes), 'name' => 'x'];
}
function image_bytes(string $type): string {
    $im = imagecreatetruecolor(40, 30);
    ob_start();
    $type === 'png' ? imagepng($im) : ($type === 'webp' ? imagewebp($im) : imagejpeg($im, null, 80));
    return ob_get_clean();
}
function upload_code(array $file): int {
    try { upload_save($file); return 200; } catch (UploadError $e) { return $e->getCode(); }
}

function test_upload_rejects_non_image() {
    eq(upload_code(tmp_file("<?php echo 'hi';")), 422);
}

function test_upload_rejects_over_60mb() {
    $f = tmp_file(image_bytes('jpg'));
    $f['size'] = 60 * 1024 * 1024 + 1;
    eq(upload_code($f), 413);
    eq(upload_code(['tmp_name' => '', 'error' => UPLOAD_ERR_INI_SIZE, 'size' => 0]), 413);
}

function test_upload_accepts_20mb_original() {
    $f = tmp_file(image_bytes('jpg'));
    $f['size'] = 20 * 1024 * 1024;
    eq(upload_code($f), 200);
}

function test_upload_accepts_png_and_webp() {
    eq(upload_code(tmp_file(image_bytes('png'))), 200);
    eq(upload_code(tmp_file(image_bytes('webp'))), 200);
}

function test_upload_rejects_missing_file() {
    eq(upload_code(['tmp_name' => '', 'error' => UPLOAD_ERR_NO_FILE, 'size' => 0]), 422);
}

function test_upload_saves_random_names() {
    $r = upload_save(tmp_file(image_bytes('jpg')));
    ok(preg_match('/^photo\.php\?f=([a-f0-9]{32})-1600\.jpg$/', $r['image'], $m) === 1, 'image url');
    eq($r['imageLarge'], "photo.php?f={$m[1]}-3200.jpg");
    eq($r['original'], "{$m[1]}.jpg");
}

function test_failed_processing_leaves_nothing() {
    $before = glob(store_dir() . '/originals/*') ?: [];
    upload_code(tmp_file("GIF89a" . str_repeat("\0", 20))); // looks like GIF, cannot decode
    eq(glob(store_dir() . '/originals/*') ?: [], $before);
}
