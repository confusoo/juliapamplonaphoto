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

function test_upload_rejects_over_4mb() {
    $f = tmp_file(image_bytes('jpg'));
    $f['size'] = 4 * 1024 * 1024 + 1;
    eq(upload_code($f), 413);
    eq(upload_code(['tmp_name' => '', 'error' => UPLOAD_ERR_INI_SIZE, 'size' => 0]), 413);
}

function test_upload_rejects_png() {
    eq(upload_code(tmp_file(image_bytes('png'))), 422);
}

function test_upload_rejects_missing_file() {
    eq(upload_code(['tmp_name' => '', 'error' => UPLOAD_ERR_NO_FILE, 'size' => 0]), 422);
}

function test_upload_saves_random_name() {
    $r = upload_save(tmp_file(image_bytes('jpg')));
    ok(preg_match('/^photo\.php\?f=([a-f0-9]{32})\.jpg$/', $r['image'], $m) === 1, 'image url');
    ok(is_file(store_dir() . '/photos/' . $m[1] . '.jpg'), 'file stored');
    $w = upload_save(tmp_file(image_bytes('webp')));
    ok(str_ends_with($w['image'], '.webp'), 'webp kept');
}
