<?php
// Receives one camera original: stores it privately, then makes the web versions.
require_once __DIR__ . '/images.php';

const UPLOAD_MAX_BYTES = 60 * 1024 * 1024;
const UPLOAD_EXTENSIONS = ['JPEG' => 'jpg', 'PNG' => 'png', 'WEBP' => 'webp', 'HEIC' => 'heic', 'HEIF' => 'heic', 'TIFF' => 'tif', 'GIF' => 'gif'];

/** @return array{image:string,imageLarge:string,width:int,height:int,layout:string,original:string} */
function upload_save(array $file): array {
    $error = $file['error'] ?? UPLOAD_ERR_NO_FILE;
    if (in_array($error, [UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE], true)) throw new UploadError('Fotografia demasiado grande (máximo 60 MB).', 413);
    if ($error !== UPLOAD_ERR_OK || empty($file['tmp_name']) || !is_file($file['tmp_name'])) throw new UploadError('Não chegou nenhuma fotografia.', 422);
    if (($file['size'] ?? 0) > UPLOAD_MAX_BYTES || filesize($file['tmp_name']) > UPLOAD_MAX_BYTES) throw new UploadError('Fotografia demasiado grande (máximo 60 MB).', 413);

    $ext = upload_detect_ext($file['tmp_name']);
    if (!$ext) throw new UploadError('Formato não suportado.', 422);

    $hash = bin2hex(random_bytes(16));
    $originals = store_dir() . '/originals';
    if (!is_dir($originals)) mkdir($originals, 0750, true);
    $original = "$originals/$hash.$ext";
    $moved = getenv('PAINEL_TEST') ? copy($file['tmp_name'], $original) : move_uploaded_file($file['tmp_name'], $original);
    if (!$moved) throw new UploadError('Não foi possível guardar a fotografia.', 500);
    @chmod($original, 0640);

    try {
        $result = images_process($original, $hash);
    } catch (Throwable $e) {
        @unlink($original);
        foreach (IMAGES_SIZES as $s) @unlink(images_out($hash, $s));
        throw $e;
    }
    return $result + ['original' => "$hash.$ext"];
}

function upload_detect_ext(string $path): ?string {
    if (class_exists('Imagick')) {
        try {
            $probe = new Imagick();
            $probe->pingImage($path . '[0]');
            $format = strtoupper($probe->getImageFormat());
            $probe->clear();
            return UPLOAD_EXTENSIONS[$format] ?? null;
        } catch (Throwable $e) {
            return null;
        }
    }
    $info = @getimagesize($path);
    return ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp', 'image/gif' => 'gif'][$info['mime'] ?? ''] ?? null;
}
