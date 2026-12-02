<?php
// Validates and stores one photo uploaded by the Painel (already resized in the browser).
require_once __DIR__ . '/store.php';

const UPLOAD_MAX_BYTES = 4 * 1024 * 1024;
const UPLOAD_TYPES = ['image/jpeg' => 'jpg', 'image/webp' => 'webp'];

class UploadError extends Exception {}

/** @return array{image:string} public URL of the stored photo. Throws UploadError (413/422). */
function upload_save(array $file): array {
    $error = $file['error'] ?? UPLOAD_ERR_NO_FILE;
    if (in_array($error, [UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE], true)) throw new UploadError('Fotografia demasiado grande.', 413);
    if ($error !== UPLOAD_ERR_OK || empty($file['tmp_name']) || !is_file($file['tmp_name'])) throw new UploadError('Não chegou nenhuma fotografia.', 422);
    if (($file['size'] ?? 0) > UPLOAD_MAX_BYTES || filesize($file['tmp_name']) > UPLOAD_MAX_BYTES) throw new UploadError('Fotografia demasiado grande.', 413);

    $info = @getimagesize($file['tmp_name']);
    $ext = UPLOAD_TYPES[$info['mime'] ?? ''] ?? null;
    if (!$ext || ($info[0] ?? 0) < 1 || ($info[1] ?? 0) < 1) throw new UploadError('Formato não suportado.', 422);

    $name = bin2hex(random_bytes(16)) . '.' . $ext;
    $dest = store_dir() . '/photos/' . $name;
    $moved = getenv('PAINEL_TEST') ? rename($file['tmp_name'], $dest) : move_uploaded_file($file['tmp_name'], $dest);
    if (!$moved) throw new UploadError('Não foi possível guardar a fotografia.', 500);
    @chmod($dest, 0644);
    return ['image' => 'photo.php?f=' . $name];
}
